#!/usr/bin/env pwsh
#Requires -Version 7.4

<#
.SYNOPSIS
    Build and deploy the Gallery (Laravel backend + Vue SPA) to the DigitalOcean droplet.

.DESCRIPTION
    Built on the shared SharedDeploy module: one archive, one held SSH connection,
    one remote run.

    The droplet runs the Laravel app from the gallery's domain folder (WebRoot),
    whose public/ is Apache's DocumentRoot. The database, media and duplicate
    reports sit beside the code in that folder (db/, media/, dupes/, at the paths
    its .env names). A deploy ships and replaces code only, and never touches
    those.

    What ships is the newest release: the newest tag CI made on main for
    frontend/package.json's version (the tags are fetched first), checked out into a
    folder of its own, with npm ci from its lockfile, and built and packed from there.
    Commits after it, an update of the shared submodule or work not yet released, are
    not part of it, and neither is anything uncommitted. -Preview ships the working
    tree instead. The host records the release each deploy leaves running; when that
    is already this release, nothing is done (-Force deploys it again).

    Steps, on one SSH connection held for the whole run:
      1. Build the frontend (vue-tsc + vite) -> frontend/dist.
      2. Stage and pack the payload, code only, as one archive:
           from backend/  -> app/, bootstrap/ (not its cache), config/, database/
                             (not a local database), public/, routes/, artisan,
                             media-reader, composer.json, composer.lock, openapi.json
           from frontend/ -> dist/* into public/, except index.html, which goes to
                             resources/spa/index.html, where the SPA shell reads it;
                             package.json, whose version the app reports
           from deploy/   -> the vhost, the PHP-FPM pool, the queue worker's unit, the
                             media reader's two and the scheduler's cron file, filled in
                             with this machine's settings (Expand-DeployTemplate)
         Never .env, storage/, vendor/ or bootstrap/cache/.
      3. Upload the archive.
      4. On the host, in one remote run, once the archive's SHA-256 and file count check:
           - check that the site's account is there, with a group of its own, that it can
             read .env and owns each folder the site writes, that Apache can open the
             media, and that the media reader's account is there and can't open .env, or
             stop with the live code untouched,
           - build the new code whole in .deploy-next: unpacked, vendor/ copied from
             the live code (if it is root's throughout), composer install --no-dev
                                                          (skip with -SkipComposer),
             the public/media link made, all of it root's,
           - snapshot the database next to it in .backups/, compressed and
             integrity-checked (Backup-RemoteDatabase), keeping
             the five most recent                          (skip with -NoBackup),
           - install the vhost as /etc/apache2/sites-available/<ServerName>.conf, retire
             any other enabled site serving the name (certbot's -le-ssl file), and let
             Apache's configtest and a trial on a copy of its config say it takes the
             change, or the deploy stops here with the live code untouched
             (Switch-RemoteItemSet -Vhost),
           - swap the code in by renames, moving the previous code to .deploy-backup
             (kept afterwards unless -NoBackup); the site runs the old code or the
             new, never a half-replaced folder,
           - stop the queue worker, then, as the site's account:
             php artisan migrate --force                   (skip with -SkipMigrate),
             first because the new code needs its tables to serve a request;
             package:discover, optimize, after which bootstrap/cache is root's again.
             Neither storage/ nor the .env file is touched,
           - install the PHP-FPM pool, the scheduler's cron file, the worker's unit and
             the media reader's where they differ from the live ones; the pool must answer,
             and the worker start on the new code and stay active (Install-HostConfig),
           - reload Apache if the vhost changed.
         If a step fails before the swap, the live code was never touched; after it,
         the previous code, vhost, pool, units and cron file are put back and the worker
         restarted on the previous code automatically. The database is NOT rolled back
         automatically: the failure trap fires on any non-zero exit, including after a
         migration has already succeeded, so reverting data could discard media uploaded
         during the deploy. A failed migration prints the snapshot path and the exact
         restore command.
      5. Have the media reader read a sample on the host (artisan gallery:check-reader), then
         check the site from here, through Cloudflare: the API answers, and / names this
         build's entry script. If any of them fails, the previous code, vhost, pool, units and
         cron file go back (the database stays as it is), unless -NoBackup left nothing to go
         back to. Once all pass, the host records the release.
      6. Check the daily backup (Install-BackupTimer): a systemd timer that runs as
         the site's account at 10:00 UTC and copies the database with VACUUM INTO to
         db/backups/gallery-YYYY-MM-DD.db.gz, integrity-checked and compressed, keeping
         3 days. Those sit apart from step 4's snapshots in db/.backups/. If the timer
         is already as it should be, nothing changes; if it is new or changed, it runs
         once first, and a failed run puts the previous timer back.
         This runs only once the site checks pass, so a deploy that rolled back doesn't
         change it.
      7. Check owners and modes (Test-RemotePermission): the code, and every folder above
         it, the web root among them, must be root's alone, and .env, storage/, db/ and the
         cached config closed to every account but the site's own. A failure says what to
         fix; the release stays.

    A deploy fetches none of the live data. -PullDb does, to look into a problem nothing
    else shows, and deploys nothing: SharedDeploy's Copy-LiveDatabase takes a snapshot of
    the database on the host, clears its secrets there with scripts/blank-live-copy.sql,
    and downloads it into this user's temp folder, outside the repo. task db:clean
    deletes it.

    The first deploy to a new WebRoot needs its .env created there first, since the
    archive never carries one (it holds the app key, the database path and the
    secrets); this script refuses to run without it.

    The server files are installed by this script and nowhere else: a change to the
    vhost, the pool, a unit or the cron file is made in deploy/ and ships with the next deploy.

    Uses PuTTY's plink (0.85 or later) so the DigitalOcean .ppk key works directly.
    It runs in batch mode, so a passphrase-protected .ppk must be loaded into
    Pageant first:
        pageant.exe "<KeyPath>"   (enter the passphrase once per Windows session).

    The droplet runs `ufw limit ssh` (drops the IP after ~6 connections in 30s); the
    whole deploy rides one held connection, plus one only if it drops and reconnects.

.PARAMETER VpsHost
    Droplet IP/hostname. Resolved from -VpsHost, then $env:DEPLOY_VPS_HOST, then scripts/deploy.config.ps1 ($DeployVpsHost).
.PARAMETER VpsUser
    SSH user. Resolved from -VpsUser, then $env:DEPLOY_VPS_USER, then $DeployVpsUser.
.PARAMETER KeyPath
    PuTTY .ppk private key. Resolved from -KeyPath, then $env:DEPLOY_KEY_PATH, then $DeployKeyPath.
.PARAMETER WebRoot
    The Laravel app's folder on the host (its public/ is the DocumentRoot). Resolved from -WebRoot, then $env:DEPLOY_WEB_ROOT, then $DeployWebRoot.
.PARAMETER CertName
    The vhost's certificate: its folder's name under /etc/letsencrypt/live, one whose certificate covers ServerName. Resolved from -CertName, then $env:DEPLOY_CERT_NAME, then $DeployCertName.
.PARAMETER ServerAdmin
    The address the vhost gives as ServerAdmin. Resolved from -ServerAdmin, then $env:DEPLOY_SERVER_ADMIN, then $DeployServerAdmin.
.PARAMETER ServerName
    The site's public host name, which the vhost serves and takes its file name from. Resolved from -ServerName, then $env:DEPLOY_SERVER_NAME, then $DeployServerName; gallery.mathdad.me if none is set.
.PARAMETER SiteUrl
    The site's address as visitors reach it, which the smoke check fetches. Resolved from -SiteUrl, then $env:DEPLOY_SITE_URL, then $DeploySiteUrl; https://<ServerName> if none is set.
.PARAMETER ServiceUser
    The account the site runs as on the host, with a group of its own. Resolved from -ServiceUser, then $env:DEPLOY_SERVICE_USER, then $DeployServiceUser. The media reader's account is this name with -media after it.
.PARAMETER HealthUrl
    The API address the smoke check fetches besides the site. Default: <SiteUrl>/api/media/count.
.PARAMETER SkipBuild
    With -Preview, deploy the existing frontend/dist without rebuilding. A release is
    always built from its tag.
.PARAMETER Force
    Deploy the release even when the host already runs it.
.PARAMETER SkipComposer
    Don't run `composer install` on the host.
.PARAMETER SkipMigrate
    Don't run database migrations on the host.
.PARAMETER NoBackup
    Don't keep the previous code, vhost, pool, units and cron file once the deploy succeeds (they are still put back on a failure), or snapshot the database. The daily backup is unaffected.
.PARAMETER PullDb
    Deploy nothing: fetch a copy of the live database, its secrets cleared on the host first,
    into live-copies/<this folder's name> in this user's temp folder, replacing the one before
    it. It needs no release, build or clean tree. task db:pull runs it.
.PARAMETER Preview
    Deploy the working tree as it is, uncommitted changes included, stamped
    preview-<date-time>. Without it the deploy ships only the newest release.

.EXAMPLE
    .\scripts\deploy.ps1                       # full build + deploy + composer + migrate
.EXAMPLE
    .\scripts\deploy.ps1 -Force                # the release again, though the host runs it
.EXAMPLE
    .\scripts\deploy.ps1 -SkipMigrate -SkipComposer   # code-only push
.EXAMPLE
    .\scripts\deploy.ps1 -PullDb               # a copy of the live database, and no deploy
#>
[CmdletBinding()]
param(
    # Server-specific settings are NOT baked into this (tracked) script. Each is
    # resolved from its -param, then $env:DEPLOY_*, then the untracked
    # scripts/deploy.config.ps1. See deploy.config.example.ps1.
    [string]$VpsHost,
    [string]$VpsUser,
    [string]$KeyPath,
    [string]$WebRoot,
    [string]$CertName,
    [string]$ServerAdmin,
    [string]$ServerName,
    [string]$SiteUrl,
    [string]$ServiceUser,
    [string]$HealthUrl,
    [switch]$SkipBuild,
    [switch]$Force,
    [switch]$SkipComposer,
    [switch]$SkipMigrate,
    [switch]$NoBackup,
    [switch]$PullDb,
    [switch]$Preview
)

$ErrorActionPreference = 'Stop'
$PSNativeCommandUseErrorActionPreference = $false
Import-Module (Join-Path $PSScriptRoot '..\shared\deploy\pwsh\SharedDeploy.psd1') -Force
trap { Close-DeployConnection; Write-Host "`nERROR: $($_.Exception.Message)" -ForegroundColor Red; exit 1 }

$given = @{
    VpsHost = $VpsHost; VpsUser = $VpsUser; KeyPath = $KeyPath; WebRoot = $WebRoot; CertName = $CertName
    ServerAdmin = $ServerAdmin; ServerName = $ServerName; SiteUrl = $SiteUrl; ServiceUser = $ServiceUser
}
$settings = Resolve-DeploySetting -ConfigPath (Join-Path $PSScriptRoot 'deploy.config.ps1') -Value $given `
    -Required VpsHost, VpsUser, KeyPath, WebRoot, CertName, ServerAdmin, ServiceUser `
    -Default @{ ServerName = 'gallery.mathdad.me' }
$webRoot = $settings.WebRoot.TrimEnd('/')
$serverName = $settings.ServerName.ToLowerInvariant()
$serviceUser = $settings.ServiceUser
$siteUrl = if ($settings.SiteUrl) { $settings.SiteUrl.TrimEnd('/') } else { "https://$serverName" }
if (-not $HealthUrl) { $HealthUrl = "$siteUrl/api/media/count" }
# These go into the server files and the host's shell as they are.
if ($webRoot -notmatch '^/[A-Za-z0-9._/-]+$') { throw "WebRoot '$webRoot' must be an absolute path of letters, digits, . _ - and /." }
if ($serviceUser -notmatch '^[a-z_][a-z0-9_-]{0,25}$') { throw "ServiceUser '$serviceUser' must be an account name of at most 26 characters: lower-case letters, digits, _ and -." }
# The media reader's account, which opens the media files and can open nothing else of the site's.
$readerUser = "$serviceUser-media"

$repoRoot = Split-Path $PSScriptRoot -Parent
# What the host records as running, for the next deploy to compare with.
$record = 'gallery'

# The live database: the one the host's .env names. Needs the connection open.
function Get-LiveDatabase {
    $line = Invoke-Remote (Format-RemoteScript -Value @{ ENV = "$webRoot/.env" } -Template @'
echo "database=$(grep -E '^DB_DATABASE=' '__ENV__' | head -n 1 | cut -d= -f2- | sed -e 's/^"//' -e 's/"$//')"
'@) | Where-Object { $_ -match '^database=.' } | Select-Object -First 1
    if ($line) { $line -replace '^database=', '' }
}

if ($PullDb) {
    $blank = Get-Content -Raw -LiteralPath (Join-Path $PSScriptRoot 'blank-live-copy.sql')
    try {
        $null = $settings | Open-DeployConnection
        $database = Get-LiveDatabase
        if (-not $database) { throw "$webRoot/.env names no DB_DATABASE, so there is no database to copy." }
        # The snapshot is made as the site's account, so anything sqlite3 leaves in the
        # database's folder is its.
        $null = Copy-LiveDatabase -Database $database -Project $repoRoot -Owner $serviceUser -Blank $blank
    } finally {
        Close-DeployConnection
    }
    return
}

# The code, by its top-level entries: what the archive carries, and vendor/, which the
# host builds beside it. The new set is built whole and swapped in by renames, so the
# site runs either the old code or the new: never a half-replaced folder, which would
# fail every request while composer install, the migration and optimize ran.
$fromBackend = 'app', 'bootstrap', 'config', 'database', 'public', 'routes', 'artisan', 'media-reader', 'composer.json', 'composer.lock', 'openapi.json'
$shipped = @($fromBackend) + 'resources', 'package.json'
$code = @($shipped) + 'vendor'

# The server files: templates in deploy/, filled in for this host and packed in the
# archive's deploy/ folder. The module installs each where it differs from the live one.
$vhostFile = 'apache-vhost.conf'
$unitFiles = 'gallery-queue.service', 'gallery-media.socket', 'gallery-media@.service'
$cronFile = 'gallery-scheduler.cron'
$poolFile = 'php-fpm.conf'
$hostValues = @{
    SERVER_NAME  = $serverName
    SERVER_ADMIN = $settings.ServerAdmin
    WEB_ROOT     = $webRoot
    CERT_NAME    = $settings.CertName
    SERVICE_USER = $serviceUser
    READER_USER  = $readerUser
}
$worker = 'gallery-queue'
# What starts the worker on the code in place after a rollback: systemd's start limit is
# cleared first, since a failed release's restarts may have used it up.
$restartWorker = "systemctl reset-failed $worker 2>/dev/null || true; systemctl restart $worker || true"

# Only a release ships: the newest tag CI made for frontend/package.json's version.
# -Preview ships the tree as it is, stamped preview-<date-time>.
if ($Preview) {
    $version = 'preview-' + (Get-Date -Format 'yyyyMMdd-HHmm')
    Write-Warning "Preview: deploying the working tree untagged, as $version."
} else {
    if ($SkipBuild) { throw 'A release is always built from its tag; -SkipBuild goes with -Preview only.' }
    $release = Get-DeployRelease -Path $repoRoot
    $version = $release.Tag
}

Write-Host "Deploying Gallery $version -> $($settings.VpsUser)@$($settings.VpsHost):$webRoot" -ForegroundColor Yellow

# 3. The host's steps. They run from WebRoot, with $stage (.deploy-next), $backup
# (.deploy-backup) and $bundle (the unpacked upload) set by the module.

# Before anything changes: the site's account, what it must write and read, the media Apache
# serves, and the media reader's account, which must be shut out of the site. The storage
# folders a first deploy lacks are made here.
$checks = Format-RemoteScript -Value @{ SERVICE_USER = $serviceUser; READER_USER = $readerUser } -Template @'
if [ ! -f .env ]; then echo "$root/.env is missing. Create it from .env.example before the first deploy (docs/ops.md, Host setup)." >&2; exit 2; fi
service_user='__SERVICE_USER__'
if ! id -u "$service_user" >/dev/null 2>&1; then
  echo "The site's account $service_user does not exist on the host. Create it first (docs/ops.md, Host setup); nothing was changed." >&2
  exit 3
fi
if [ "$(id -gn "$service_user")" != "$service_user" ]; then
  echo "The site's account $service_user must have a group of its own as its primary group, not $(id -gn "$service_user"), which other sites share (docs/ops.md, Upgrading to 8.5.1); nothing was changed." >&2
  exit 3
fi
# Read, not `test -r`: some systems' test ignores an account's further groups.
if ! runuser -u "$service_user" -- head -c 1 .env >/dev/null 2>&1; then
  echo "The site's account $service_user cannot read $root/.env (docs/ops.md, Upgrading to 8.5.1); nothing was changed." >&2
  exit 3
fi
for d in storage storage/app storage/framework storage/framework/cache storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs; do
  [ -d "$d" ] || install -d -o "$service_user" -g "$service_user" -m 750 "$d"
done
env_value() { grep -E "^$1=" .env | head -n 1 | cut -d= -f2- | sed -e 's/^"//' -e 's/"$//'; }
db_file=$(env_value DB_DATABASE)
media_dir=$(env_value GALLERY_MEDIA_PATH)
if [ "$(readlink -f "$(dirname "${db_file:-/nonexistent/db}")")" != "$(readlink -f db)" ]; then
  echo "DB_DATABASE in $root/.env is not in $root/db, the folder the queue worker's unit lets it write; nothing was changed." >&2
  exit 3
fi
if [ "$(readlink -f "${media_dir:-$root/storage/app/media}")" != "$(readlink -f media)" ]; then
  echo "GALLERY_MEDIA_PATH in $root/.env is not $root/media, the folder the queue worker's unit lets it write; nothing was changed." >&2
  exit 3
fi
not_own=
for d in storage storage/logs storage/framework/cache/data db media media/full media/thumbs "$db_file"; do
  [ "$(stat -c %U "$d" 2>/dev/null)" = "$service_user" ] || not_own="$not_own $d"
done
if [ -n "$not_own" ]; then
  echo "These are missing or not $service_user's, and the site writes them:$not_own. See docs/ops.md, Upgrading to 8.5.1; nothing was changed." >&2
  exit 3
fi
if ! runuser -u www-data -- ls media/thumbs >/dev/null 2>&1; then
  echo "Apache (www-data) cannot open $root/media/thumbs, which it serves (docs/ops.md, Host setup); nothing was changed." >&2
  exit 3
fi
reader_user='__READER_USER__'
if ! id -u "$reader_user" >/dev/null 2>&1; then
  echo "The media reader's account $reader_user does not exist on the host. Create it first (docs/ops.md, Host setup); nothing was changed." >&2
  exit 3
fi
if [ "$(id -Gn "$reader_user")" != "$reader_user" ]; then
  echo "The media reader's account $reader_user must be in a group of its own and no other, not $(id -Gn "$reader_user") (docs/ops.md, Host setup); nothing was changed." >&2
  exit 3
fi
for f in .env "$db_file"; do
  if runuser -u "$reader_user" -- head -c 1 "$f" >/dev/null 2>&1; then
    echo "The media reader's account $reader_user can read $f, which is the site's own (docs/ops.md, Host setup); nothing was changed." >&2
    exit 3
  fi
done
'@

if ($SkipComposer) {
    $composer = "echo '==> -SkipComposer: skipping composer install'"
} else {
    # This runs as root, so nothing in a package may run: --no-plugins (composer.json's
    # allow-plugins names three, all for development) and --no-scripts. The one script the app
    # needs, package:discover, boots it, which needs the live .env and storage/, so it runs
    # after the swap, as the site's account.
    $composer = @'
echo '==> composer install (no dev packages)'
composer install --working-dir="$stage" --no-dev --no-interaction --prefer-dist --optimize-autoloader --no-plugins --no-scripts
'@
}

if ($SkipMigrate) {
    $snapshot = ''
    $migrate = "echo '==> -SkipMigrate: skipping database migrations'"
} else {
    # Snapshot the database before anything can modify it (Backup-RemoteDatabase):
    # sqlite3 .backup, which is WAL-aware where a plain `cp gallery.db` would miss
    # whatever is still in the -wal file, PRAGMA integrity_check, then gzip, to
    # db/.backups/gallery-<UTC time>.db.gz. The newest five stay, counting any
    # uncompressed gallery-<time>.db copies already in the folder, so those age out.
    # A failed snapshot stops the deploy before the code is swapped. It is taken before
    # the swap, not after, so that the migration is the first thing the new code does:
    # until it has run, the new code lacks the tables it needs.
    #
    # The snapshot is deliberately NOT restored by the failure trap, which fires on
    # *any* non-zero exit, including after a successful migration: rolling the database
    # back would discard media uploaded during the deploy window. Rolling data back is a
    # decision, so the path and command are printed.
    if ($NoBackup) {
        $snapshot = @'
echo '==> -NoBackup: skipping database snapshot'
snapshot=""
'@
    } else {
        $snapshot = @'
DB=$(grep -E '^DB_DATABASE=' .env | head -n 1 | cut -d= -f2- | sed -e 's/^"//' -e 's/"$//')
echo '==> snapshotting the database before migrating'
'@ + "`n" + (Backup-RemoteDatabase -DatabaseVariable 'DB' -SnapshotPrefix '.backups/gallery-' -SnapshotSuffix '.db' -Keep 5)
    }
    $migrate = @'
echo '==> php artisan migrate'
if ! artisan migrate --force --no-interaction; then
  echo 'The migrations failed.' >&2
  if [ -n "$snapshot" ]; then
    echo "  Restore the database from $snapshot with:" >&2
    echo "    $snapshot_restore" >&2
  fi
  exit 5
fi
'@
}

# The pre-swap step ends with the database snapshot: one that fails stops the deploy with
# the live code untouched. The vhost goes in after it, from the module, still before the swap.
$prepare = Format-RemoteScript -Value @{ CHECKS = $checks; COMPOSER = $composer; SNAPSHOT = $snapshot } -Template @'
__CHECKS__
export COMPOSER_ALLOW_SUPERUSER=1
mkdir -p "$stage/bootstrap/cache"
rm -f "$stage"/bootstrap/cache/*.php
# Composer starts from the live vendor/, so it only applies what changed. One that is not
# root's throughout could have been changed by the account that owns it, and is built afresh.
if [ -d vendor ] && [ -z "$(find vendor ! -user root -print -quit)" ]; then cp -a vendor "$stage/vendor"; fi
# The link Apache serves the media through, there the moment the new public/ is in.
ln -sfn "$root/media" "$stage/public/media"
__COMPOSER__
# The site's account reads the code and can change none of it.
chown -R root:root "$stage"
chmod -R u=rwX,go=rX "$stage"
__SNAPSHOT__
'@

# After the swap: the worker stops, so no job runs on old code against the new schema;
# the migration runs first, then the rest of artisan, all as the site's account so nothing in
# storage/ is left to root; then the PHP-FPM pool, the cron file and the units go in where
# they differ and the worker starts on the new code (Install-HostConfig, which puts the files
# back and fails the deploy if the pool doesn't answer or the worker doesn't stay up). The
# media reader needs no restart: each of its runs starts on the code in place.
$hostConfig = Install-HostConfig -AsStep -Name 'gallery' -PhpPool "deploy/$poolFile" -PhpVersion '8.6' `
    -CronFile "deploy/$cronFile" -CronName 'gallery-scheduler' -Unit ($unitFiles | ForEach-Object { "deploy/$_" }) -Service $worker -NoBackup:$NoBackup
$afterSwap = Format-RemoteScript -Value @{ WORKER = $worker; SERVICE_USER = $serviceUser; MIGRATE = $migrate; HOST_CONFIG = $hostConfig } -Template @'
artisan() { runuser -u '__SERVICE_USER__' -- php artisan "$@"; }
echo '==> stopping the queue worker'
systemctl stop __WORKER__ 2>/dev/null || true
# The account owns bootstrap/cache only while artisan writes it: the app runs what is in it.
chown -R '__SERVICE_USER__:__SERVICE_USER__' bootstrap/cache
__MIGRATE__
artisan package:discover --ansi
echo '==> optimize'
# Config, routes and events; the app has no Blade views to cache. The cached config holds .env's
# secrets, so it is closed to the host's other accounts from the start.
( umask 077; artisan optimize --except=views )
chown -R 'root:__SERVICE_USER__' bootstrap/cache
chmod -R u=rwX,g=rX,o= bootstrap/cache
# A .env that still names the file driver works, but keeps sessions where the new code no
# longer expects them. The config was just cached, so this is what the site now runs.
if ! artisan config:show session.driver 2>/dev/null | tr -d '\r' | grep -Eq '[. ]database[[:space:]]*$'; then
  echo 'WARNING: sessions are not in the database. Set SESSION_DRIVER=database in .env, then deploy again with -Force, which caches the config.' >&2
fi
echo '==> server files: PHP-FPM pool, scheduler cron, queue worker, media reader'
__HOST_CONFIG__
'@

$tree = $null
$archive = $null
try {
    $connection = $settings | Open-DeployConnection
    # A preview builds the working tree; a release, its tag checked out on its own.
    $build = $repoRoot
    if (-not $Preview) {
        $live = Get-DeployedRelease -Name $record
        if ($live -eq $version -and -not $Force) {
            Write-Ok "$version is already running on the host; nothing to deploy. (A version pushed since goes out once CI tags it; -Force deploys this one again.)"
            return
        }
        $after = if ($release.Since) { "; the $($release.Since) commit(s) on main after it are not part of it" } else { '' }
        Write-Step "Releasing $version (the host runs $(if ($live) { $live } else { 'a release not recorded' }))$after"
        $tree = New-ReleaseTree -Path $repoRoot -Tag $version -Npm 'frontend'
        $build = $tree
    }
    $backendDir = Join-Path $build 'backend'
    $frontendDir = Join-Path $build 'frontend'
    $distDir = Join-Path $frontendDir 'dist' # vite outDir is frontend/dist

    # 1. Build the frontend
    if ($SkipBuild) {
        Write-Step 'Skipping frontend build (-SkipBuild); using existing dist/'
    } else {
        Invoke-NpmBuild -Path $frontendDir -Output (Join-Path $distDir 'index.html')
    }
    $indexHtml = Join-Path $distDir 'index.html'
    if (-not (Test-Path -LiteralPath $indexHtml)) {
        throw 'frontend/dist/index.html is missing - nothing to deploy. (Run without -SkipBuild.)'
    }
    # The bundle this build's index.html loads, which / must name once the deploy is live.
    $entry = [regex]::Match((Get-Content -Raw -LiteralPath $indexHtml), '<script[^>]+src="(/assets/[^"]+\.js)"').Groups[1].Value
    if (-not $entry) { throw 'frontend/dist/index.html loads no /assets/ script, so the smoke check could not tell this build from the last.' }

    # 2. Stage and pack the payload (code only; never data)
    Write-Step 'Packing the deploy...'
    $stage = Join-Path ([IO.Path]::GetTempPath()) ('gallery-deploy-{0}' -f [guid]::NewGuid())
    New-Item -ItemType Directory -Path $stage | Out-Null
    try {
        foreach ($p in $fromBackend) {
            $source = Join-Path $backendDir $p
            if (-not (Test-Path $source)) { throw "Expected path missing: backend/$p" }
            Copy-Item -Path $source -Destination $stage -Recurse
        }
        # What a local run leaves behind: cached config and package lists (they name
        # dev packages the host doesn't install), a local database, the media link.
        Get-ChildItem (Join-Path $stage 'bootstrap/cache') -Filter '*.php' | Remove-Item -Force
        Get-ChildItem (Join-Path $stage 'database') -File | Where-Object { $_.Name -match '^gallery\.db|\.sqlite' } | Remove-Item -Force
        foreach ($link in @('public/media', 'public/storage')) {
            $path = Join-Path $stage $link
            if (Test-Path $path) { Remove-Item $path -Recurse -Force }
        }
        # The built SPA: assets into public/, its index.html where SpaController reads it.
        Get-ChildItem $distDir | Where-Object { $_.Name -ne 'index.html' } | Copy-Item -Destination (Join-Path $stage 'public') -Recurse
        New-Item -ItemType Directory -Path (Join-Path $stage 'resources/spa') | Out-Null
        Copy-Item $indexHtml (Join-Path $stage 'resources/spa/index.html')
        # The release's version, read by the app from beside it.
        Copy-Item (Join-Path $frontendDir 'package.json') (Join-Path $stage 'package.json')

        # The server files, filled in for this host; a placeholder left unfilled stops
        # the deploy here.
        foreach ($file in @($vhostFile, $cronFile, $poolFile) + $unitFiles) {
            $null = Expand-DeployTemplate -Path (Join-Path $build "deploy/$file") -Value $hostValues -Destination (Join-Path $stage "deploy/$file")
        }

        $archive = Compress-DeployArchive -Root $stage -Item (@($shipped) + 'deploy')
    } finally {
        Remove-Item $stage -Recurse -Force -ErrorAction SilentlyContinue
    }
    Write-Ok ('{0} files, {1:N1} MB, one archive' -f $archive.FileCount, ((Get-Item $archive.Path).Length / 1MB))

    Write-Step 'Uploading...'
    $upload = Invoke-Upload -Path $archive.Path -Destination 'gallery-deploy.tgz' -Activity 'Uploading the Gallery' -FileCount $archive.FileCount
    if (-not $upload.Ok) { throw "Upload failed; the live site is untouched.`n$($upload.Err)" }

    Write-Step 'Running the deploy on the host (checks -> code -> composer -> snapshot -> vhost -> swap -> migrate -> optimize -> pool, cron, worker and media reader)...'
    Switch-RemoteItemSet -Archive 'gallery-deploy.tgz' -Sha256 $archive.Sha256 -ExpectedFileCount $archive.FileCount `
        -Root $webRoot -Item $code -Prepare $prepare -AfterSwap $afterSwap -OnRestore $restartWorker `
        -Vhost "deploy/$vhostFile" -ServerName $serverName -NoBackup:$NoBackup

    # The previous code and vhost go back, then the pool, units and cron file, and the worker
    # restarts on the previous code; the database stays as it is, as above.
    $rollback = {
        Invoke-RemoteStep -FailureMessage 'Putting the previous release back failed on the host' -Script @(
            Restore-RemoteItemSet -AsScript -Root $webRoot -Item $code -ServerName $serverName
            Restore-HostConfig -AsScript -Name 'gallery' -Service $worker
        )
    }

    # The media reader has to open a file under its hardening, or no upload would be read. Its
    # socket is started first, in case someone stopped it: a unit that didn't change isn't.
    Write-Step 'Checking the media reader...'
    try {
        $null = Invoke-Remote (Format-RemoteScript -Value @{ ROOT = $webRoot; SERVICE_USER = $serviceUser } -Template @'
systemctl start gallery-media.socket
cd '__ROOT__' && runuser -u '__SERVICE_USER__' -- php artisan gallery:check-reader
'@)
    } catch {
        $reason = "The media reader failed its check: $($_.Exception.Message)"
        if ($NoBackup) { throw "$reason The new release stays live, since -NoBackup kept nothing to go back to." }
        & $rollback
        throw "$reason The previous release was put back."
    }

    Write-Step "Checking $siteUrl..."
    if ($NoBackup) {
        # Nothing was kept to go back to.
        Invoke-SmokeCheck -Url $HealthUrl -SiteUrl $siteUrl -EntryScript $entry -Attempts 3 -DelaySeconds 2 -NoRollback
    } else {
        Invoke-SmokeCheck -Url $HealthUrl -SiteUrl $siteUrl -EntryScript $entry -Attempts 3 -DelaySeconds 2 -Rollback $rollback
    }
    # Only a deploy that stayed is recorded; a preview's stamp makes the next release go out.
    Set-DeployedRelease -Name $record -Release $version

    # From here the new code is live and stays.
    $database = Get-LiveDatabase
    if (-not $database) { throw "The Gallery is deployed and live, but $webRoot/.env names no DB_DATABASE, so its daily backup was not checked." }

    # The daily copies go in db/backups/, apart from the deploy's snapshots in db/.backups/.
    Write-Step 'Checking the daily backup...'
    try {
        Install-BackupTimer -Name 'gallery' -Database $database -Owner $serviceUser -Description 'Gallery daily database backup' -Keep 3
    } catch {
        throw "The Gallery is deployed and live, but its daily backup is not: $($_.Exception.Message)"
    }

    # Owners and modes, so one that drifts shows at the next deploy. media/ is Apache's to
    # serve, so it is neither.
    Write-Step 'Checking owners and modes...'
    try {
        Test-RemotePermission -RootOwned ($code | ForEach-Object { "$webRoot/$_" }) `
            -Private "$webRoot/.env", "$webRoot/storage", "$webRoot/db", "$webRoot/bootstrap/cache"
    } catch {
        throw "The Gallery is deployed and live, but its owners-and-modes check failed: $($_.Exception.Message)"
    }
} finally {
    Close-DeployConnection
    if ($archive) { Remove-Item -LiteralPath $archive.Path -ErrorAction SilentlyContinue }
    if ($tree) { Remove-ReleaseTree -Path $tree -Repository $repoRoot }
}

Write-Host "`n[OK] Gallery deployed to $($connection.Target):$webRoot" -ForegroundColor Green
if (-not $NoBackup) {
    Write-Host "     Previous code kept at $webRoot/.deploy-backup" -ForegroundColor DarkGray
}
Write-Host '     SPA assets are content-hashed and the service worker auto-updates; no manual cache bust needed.' -ForegroundColor DarkGray
