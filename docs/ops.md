# Operations

The runbook for the live gallery, `gallery.mathdad.me`: what the droplet needs, what is backed up and how it comes back, what to check after a deploy, the steps a release needs, and where the logs are. How a deploy works is in [AGENTS.md](../AGENTS.md#deploy-to-the-digitalocean-droplet); the Slim-to-Laravel move is in [laravel-migration.md](laravel-migration.md).

Paths on the droplet are written as placeholders, filled from the deploy settings in `scripts/deploy.config.ps1`: `<web root>` (`WebRoot`), `<cert>` (`CertName`), `<admin address>` (`ServerAdmin`) and `<service user>` (`ServiceUser`, the account the site runs as). The site's name and address are the `ServerName` and `SiteUrl` settings, `gallery.mathdad.me` and `https://gallery.mathdad.me` unless set.

## Host setup

The gallery is a PHP site on the shared host: Apache serves `<web root>/public`, sending its PHP to a PHP-FPM pool of the gallery's own, so it has no port and no `AppPort` setting. The pool, the queue worker (a systemd service), the scheduler (a cron file) and the daily backup all run as one account no other site uses. The media reader, which opens the media files with ffmpeg and GD, runs as a second one that can open nothing of the site's. Run as root; every command is safe to run again.

```bash
W='<web root>'
SU='<service user>'

# PHP 8.6 with the extensions the app uses (exif, fileinfo, openssl and sodium come with php8.6-common), SQLite, ffmpeg.
apt-get install -y php8.6-fpm php8.6-cli php8.6-bcmath php8.6-curl php8.6-gd php8.6-intl php8.6-mbstring php8.6-sqlite3 php8.6-xml php8.6-zip sqlite3 ffmpeg
# Plain `php` runs the deploy's artisan commands, the queue worker and the scheduler.
update-alternatives --set php /usr/bin/php8.6

# Apache: TLS, headers (HSTS), the visitor's address from Cloudflare, rewrites, expiry headers, HTTP/2.
a2enmod ssl headers remoteip rewrite expires http2 proxy_fcgi
[ -s /etc/apache2/cloudflare-ips.txt ] || { curl -fsS https://www.cloudflare.com/ips-v4; echo; curl -fsS https://www.cloudflare.com/ips-v6; echo; } > /etc/apache2/cloudflare-ips.txt

# PHP-FPM's pools share one cache of compiled files; this has it check that a pool's account may read a file before handing it over.
grep -qs '^opcache.validate_permission=1' /etc/php/8.6/fpm/conf.d/99-site-accounts.ini || { echo 'opcache.validate_permission=1' > /etc/php/8.6/fpm/conf.d/99-site-accounts.ini && systemctl restart php8.6-fpm; }
systemctl enable --now php8.6-fpm

# The site's account: a locked system account with a group of its own, no home and no shell.
id -u "$SU" >/dev/null 2>&1 || useradd --system --user-group --no-create-home --home-dir /nonexistent --shell /usr/sbin/nologin "$SU"
# The media reader's account, the same but in none of the site's groups.
id -u "$SU-media" >/dev/null 2>&1 || useradd --system --user-group --no-create-home --home-dir /nonexistent --shell /usr/sbin/nologin "$SU-media"

# The site's folder, root's, and the folder it sits in. What the site writes is its account's, closed to the rest; the media, which
# Apache serves itself, is open to Apache's group too, and setgid, so each new file is.
install -d -o root -g root -m 755 "$(dirname "$W")" "$W"
for d in storage storage/app storage/framework storage/framework/cache storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs dupes; do
  [ -d "$W/$d" ] || install -d -o "$SU" -g "$SU" -m 750 "$W/$d"
done
[ -d "$W/db" ] || install -d -o "$SU" -g "$SU" -m 700 "$W/db"
for d in media media/full media/thumbs; do
  [ -d "$W/$d" ] || install -d -o "$SU" -g www-data -m 2750 "$W/$d"
done

# The database, in WAL mode, 600.
[ -f "$W/db/gallery.db" ] || runuser -u "$SU" -- sqlite3 "$W/db/gallery.db" 'pragma journal_mode=wal;'
chmod 600 "$W/db/gallery.db"

# .env: from backend/.env.example (copy its text into the file), then fill in the values for the host. The site reads it and can't change it.
[ -f "$W/.env" ] || install -o root -g "$SU" -m 640 /dev/null "$W/.env"
# If APP_KEY is empty: php -r 'echo "base64:".base64_encode(random_bytes(32)).PHP_EOL;' prints one to put in.

# The shared certificate must cover the site's name, for 30 days at least.
openssl x509 -in /etc/letsencrypt/live/<cert>/fullchain.pem -noout -ext subjectAltName | grep -E 'DNS:(gallery\.mathdad\.me|\*\.mathdad\.me)'
openssl x509 -in /etc/letsencrypt/live/<cert>/fullchain.pem -noout -checkend 2592000
```

DNS: `gallery.mathdad.me`, proxied by Cloudflare (Full (strict) to the origin's certificate).

The deploy config names `VpsHost`, `VpsUser`, `KeyPath`, `WebRoot`, `CertName`, `ServerAdmin` and `ServiceUser`; `ServerName` and `SiteUrl` are optional. `ServiceUser` is at most 26 characters, since the media reader's account is that name with `-media` after it. The deploy refuses to run until the accounts and the folders above are in place.

Who writes what: the code is root's, so nothing that gets into the site can change it. `<service user>`, which PHP-FPM's pool, the scheduler, the queue worker and the backup run as, owns `storage/`, `db/`, `media/` and `dupes/` and nothing else. Laravel's cached config and routes (`bootstrap/cache`) are code to the app, so the account owns that folder only while the deploy has artisan fill it; after a change to `.env`, `task deploy -- -Force` caches it again. Any other artisan command runs as `sudo -u '<service user>' php artisan …` from `<web root>`. `<service user>-media` owns nothing and can read the code alone, which everyone on the host can: not `.env`, the database, the media, the cache or the logs.

The media reader's memory, for the heaviest files: 482 MB for a 60 MP image, measured on 2026-12-24 under the unit on a test machine, and 136 MB of ffmpeg's own for the thumbnail of the largest video (2160×3840), measured on the droplet on 2026-11-17 (UTC). Its `MemoryMax=976M` is twice the image's peak, for each of the two files it may have open at once. A video's frames are scaled before ffmpeg's `thumbnail` filter, which holds 100 of them: at full size that video took 1,226 MB, and gave the same frame (37.5 dB PSNR between the two).

The queue worker's memory: 142 MB, measured on 2026-12-24 on the same test machine, adding and rebuilding files of up to 100 MB; `MemoryMax=288M` is twice that. Measure both on the droplet after a week of use, and again when their work changes: `journalctl -u gallery-queue --since -7d -o cat | grep -o '[0-9.]*[KMG] memory peak' | sort -h | tail -n 1`, and the same with `-u 'gallery-media@*'`.

### The server files

The Apache vhost, the PHP-FPM pool, the queue worker's unit, the media reader's two and the scheduler's cron file are templates in `deploy/`. Every deploy fills in their host values with `Expand-DeployTemplate` and installs each where it differs from the live one:

| Template | Installed as | By |
| --- | --- | --- |
| `deploy/apache-vhost.conf` | `/etc/apache2/sites-available/gallery.mathdad.me.conf`, enabled | `Switch-RemoteItemSet -Vhost`, before the code is swapped in |
| `deploy/php-fpm.conf` | `/etc/php/8.6/fpm/pool.d/gallery.conf` | `Install-HostConfig`, after the swap; PHP-FPM must accept it and answer on `/run/php/gallery.sock` |
| `deploy/gallery-queue.service` | `/etc/systemd/system/gallery-queue.service` | `Install-HostConfig`, after the swap; the worker restarts on the new code and must stay active |
| `deploy/gallery-media.socket` | `/etc/systemd/system/gallery-media.socket`, enabled | `Install-HostConfig`, after the swap; the media reader must then read a sample (`php artisan gallery:check-reader`) |
| `deploy/gallery-media@.service` | `/etc/systemd/system/gallery-media@.service`, one run for each file | `Install-HostConfig`, after the swap |
| `deploy/gallery-scheduler.cron` | `/etc/cron.d/gallery-scheduler` | `Install-HostConfig`, after the swap |

The vhost is one file for the site: the port-80 redirect and the https site, which sends HSTS and takes the visitor's address from Cloudflare's `CF-Connecting-IP` (`mod_remoteip`, trusting only the ranges in `/etc/apache2/cloudflare-ips.txt`). The deploy disables every other enabled site that serves the name, such as certbot's `-le-ssl` file, tries the change on a copy of Apache's config first, and refuses, changing nothing, if Apache would. The pool's, units' and cron file's previous copies are kept in `/var/lib/shared-deploy/gallery`. A deploy that fails afterwards, or whose check of the media reader or the site fails, puts the previous code, vhost, pool, units and cron file back.

**The media reader.** The app never opens a media file with ffmpeg or GD itself: it sends the file to `/run/gallery-media.sock`, which only the site's account may open, and systemd starts a run of `php media-reader` for it, two at most at once. A run has no network, none of the site's folders, no sight of the other run and a time limit of 330 seconds, and what it answers is checked before the site takes it, so a file made to take over one of those tools gets nothing. A deploy starts the socket if it was stopped, and restarts it if its unit changed; after a rollback of such a change, run `systemctl restart gallery-media.socket`. A changed `gallery-media@.service` has the deploy print `Failed to try-restart … missing the instance name`, which is harmless: the next file's run starts from the new unit. The unit puts the reader in `batch.slice` with the host's other background work; where the host sets no limits for that slice, it changes nothing.

Nobody edits these files on the droplet: the next deploy replaces them. A change goes into the template.

## Backups

| What | How | Where | Kept |
| --- | --- | --- | --- |
| The database, daily | `gallery-backup.timer` (installed by the deploy's `Install-BackupTimer`), 10:00 UTC, as `<service user>`: `VACUUM INTO`, `PRAGMA integrity_check`, gzip | `<web root>/db/backups/gallery-YYYY-MM-DD.db.gz` | 3 days |
| The database, before each deploy's migration | `Backup-RemoteDatabase`: `sqlite3 .backup`, checked, gzip | `<web root>/db/.backups/gallery-<UTC time>.db.gz` | the newest 5 |

Older copies of the database, and the media (the originals and the ingest folder), come from the owner's own copy off the host. A deploy copies nothing off it.

A host-only folder up to 250 MB is archived on the host daily (`Install-BackupTimer -Folder`); a larger one is only in the copy off the host.

| Folder | Size, measured 2026-11-16 | Kind |
| --- | --- | --- |
| `<web root>/media/full` | 9.4 GB, 5372 files | host-only, over 250 MB: the owner's own copy off the host |
| `<web root>/media`, its top (the ingest folder) | 0 files | host-only while a file waits for the midnight ingest: in the same copy |
| `<web root>/media/thumbs` | 98 MB, 10718 files | not host-only: `php artisan gallery:regenerate thumbnails` rebuilds it |
| `<web root>/dupes` | 41 KB, 280 files | not host-only: a scan writes its report again from the database |

The database was 22 MB, its daily copies 52 MB and the deploy's snapshots 46 MB (2026-11-16).

## Restore steps

The database, from a daily copy (or a deploy snapshot in `db/.backups/`, or an older daily copy from the owner's own copy off the host, put in `db/backups/` first, the same way):

```bash
cd <web root>
sudo -u '<service user>' php artisan down
systemctl stop gallery-queue
rm -f db/gallery.db-wal db/gallery.db-shm
gunzip -c db/backups/gallery-YYYY-MM-DD.db.gz > db/gallery.db    # keeps the file's owner and mode
systemctl start gallery-queue
sudo -u '<service user>' php artisan up
```

The originals, from the owner's own copy off the host: put its `media` folder, with `full/` in it, in an empty folder on the dev machine, `<restore folder>` below. Pack and send it on the deploy's connection (PowerShell, from the checkout):

```powershell
Import-Module .\shared\deploy\pwsh\SharedDeploy.psd1
$s = Resolve-DeploySetting -ConfigPath .\scripts\deploy.config.ps1 -Value @{} -Required VpsHost, VpsUser, KeyPath
& (Resolve-TarTool) --format=pax -czf media-restore.tar.gz -C '<restore folder>' media
$null = $s | Open-DeployConnection
try { $null = Invoke-Upload -Path media-restore.tar.gz -Destination 'media-restore.tar.gz' } finally { Close-DeployConnection }
```

Then on the host:

```bash
cd <web root>
sudo -u '<service user>' php artisan down
systemctl stop gallery-queue
mkdir /root/media-restore && tar -xzf ~/media-restore.tar.gz -C /root/media-restore
mv media/full media/full.before-restore
mv /root/media-restore/media/full media/full
chown -R '<service user>':www-data media/full
find media/full -type d -exec chmod 2750 {} + ; find media/full -type f -exec chmod 640 {} +
systemctl start gallery-queue
sudo -u '<service user>' php artisan up
sudo -u '<service user>' php artisan gallery:regenerate thumbnails   # only if the thumbnails went too
```

The thumbnails: `sudo -u '<service user>' php artisan gallery:regenerate thumbnails`. The duplicate reports: run a scan (the Duplicates page, or `sudo -u '<service user>' php artisan gallery:dupes`).

## Restore drill

The owner decided on 2026-11-15 that no drill is run on the host. When one is wanted, it runs on the dev machine, against copies:

1. Fetch the newest daily copy (`ls <web root>/db/backups | tail -n 1` on the host) with `Get-File '<web root>/db/backups/gallery-YYYY-MM-DD.db.gz' "$env:TEMP\drill\gallery.db.gz"` on a deploy connection, opened as in Restore steps.
2. Decompress it (`gunzip -k`, in WSL or Git Bash). `sqlite3 gallery.db 'pragma integrity_check'` prints `ok`, and `select count(*) from media` matches `https://gallery.mathdad.me/api/media/count`, less what was added since that day.
3. Count the files of `media/full` in the owner's own copy off the host against the host's `find <web root>/media/full -type f | wc -l`, and compare three files' `Get-FileHash` with the host's `sha256sum <web root>/media/full/<name>`.
4. Write the date here.

Last drill on the host: none, by the owner's decision of 2026-11-15.

## Looking into a live problem

Development runs on made-up data (`task db:seed`). For a problem only the live data shows, `task db:pull` takes a copy of the database on the host, clears its secrets there (`scripts/blank-live-copy.sql`: sessions, passwords, remember tokens, passkeys and queued jobs) and downloads it to `<temp folder>\live-copies\Simple Image Gallery\gallery.db`. It still holds the accounts' names, lists and searches, so it stays in that folder, and goes as soon as the problem is understood.

To run the gallery on it, in a terminal of its own, from `backend/`:

```powershell
$copy = Join-Path $env:TEMP 'live-copies\Simple Image Gallery'
$env:DB_DATABASE = "$copy\gallery.db"
# Media and reports of its own, and no cached answer left behind in storage/.
$env:GALLERY_MEDIA_PATH = "$copy\media"
$env:GALLERY_DUPES_PATH = "$copy\dupes"
$env:CACHE_STORE = 'array'
php artisan gallery:user <name> --password   # nobody's password works on the copy: give an account one
php artisan serve --no-reload                # so that the server takes these settings over .env's
```

`task dev` in another terminal serves the pages on it, with `GALLERY_BACKEND_URL` set to `http://127.0.0.1:8000`. The pictures aren't part of the copy, so the cards show the placeholder. Stop the server before `task db:clean`, which deletes the whole folder.

## Production-only checks

After every deploy, in a fresh browser tab with the console open:

- The gallery loads with no console errors, among them no "Refused to …" line from the Content-Security-Policy. Sign in, and Application → Cookies shows `__Host-gallery-session`, Secure and HttpOnly. The sign-in page draws Cloudflare's Turnstile check.
- `/api/docs` draws the API reference.
- `curl -sI https://gallery.mathdad.me/ | grep -iE 'strict-transport-security|content-security-policy|referrer-policy'` shows `max-age=31536000`, a policy with a nonce, and `same-origin`, and `curl -sI https://gallery.mathdad.me/ | grep -ci '^x-content-type-options'` prints `1`: Apache adds the header for its own files and must not repeat it on the app's answers.
- An upload (as an admin) of a picture and of a video each get their thumbnail within a minute: the media reader ran ffmpeg and GD under its hardening.
- On the host: `systemctl is-active gallery-queue` is `active`, `ps -o user= -p "$(systemctl show -p MainPID --value gallery-queue)"` and, while a page loads, `ps -C php-fpm8.6 -o user=,cmd= | grep 'pool gallery'` show `<service user>`, and `journalctl -u gallery-queue -n 30` shows no errors. `systemctl is-active gallery-media.socket` is `active`, and `journalctl -t gallery-media -n 30` shows no errors.
- `tail -n 3 /var/log/apache2/access.log`, after loading a page, shows your own address, not a Cloudflare one.
- `curl -s -o /dev/null -w '%{http_code}\n' https://gallery.mathdad.me/assets/missing.js` is 404, and so is `/media/thumbs/` (no listing).
- `ls /etc/apache2/sites-enabled | grep gallery` lists one site; `stat -c '%a %U:%G' /etc/cron.d/gallery-scheduler` is `644 root:root`.

### When the policy blocks something

If the live site breaks because the Content-Security-Policy refuses something (a blank page, Turnstile not drawing, a console line "Refused to …"), switch the policy to report-only first, then fix it: set `GALLERY_CSP_REPORT_ONLY=true` in `<web root>/.env` and run `task deploy -- -Force` (the config is cached, and only a deploy can write it). The browser then reports what it would refuse and refuses nothing. Fix the cause in code, set it back to `false` and deploy.

## Upgrading to 8.6.1

The media files are read by the media reader, a service with an account of its own. On the droplet, as root, once, before `task deploy` (it refuses, changing nothing, until the account is there):

```bash
u=$(sed -n 's/^user *= *//p' /etc/php/8.6/fpm/pool.d/gallery.conf)
id -u "$u-media" >/dev/null 2>&1 || useradd --system --user-group --no-create-home --home-dir /nonexistent --shell /usr/sbin/nologin "$u-media"
```

The deploy installs and checks the rest. 8.6.0 doesn't use the account, so a rollback needs nothing.

## Upgrading to 8.5.1

The site moves from the account every site shared (www-data) to its own: the queue worker's, `<service user>`, which the PHP-FPM pool, the scheduler and the backup now use too. The code becomes root's. Every block below starts with the site's own values: fill them in each time. In order:

1. **On the droplet, as root, just before `task deploy`.** The deploy refuses, changing nothing, until this is done. 8.5.0 keeps working with it, and goes on working if the deploy rolls back. After a rollback, the previous release's daily backup can't write its folder until a deploy goes through, so don't leave it like that overnight. Every line is safe to run again; the first run keeps the previous owners and modes.

   ```bash
   W='<web root>'
   SU='<service user>'
   K=/root/gallery-8.5.1-before
   if [ -d "$W" ] && [ ! -e "$K" ]; then
     install -d -m 700 "$K"
     find "$W" -path "$W/vendor" -prune -o -printf '%m %u:%g %p\n' | gzip -9 > "$K/modes.txt.gz"
   fi

   # PHP-FPM's shared cache checks each pool's right to a file (every PHP site needs this once).
   echo 'opcache.validate_permission=1' > /etc/php/8.5/fpm/conf.d/99-site-accounts.ini && systemctl restart php8.5-fpm

   # The account gets a group of its own, and keeps www-data's until step 3.
   getent group "$SU" >/dev/null || groupadd --system "$SU"
   usermod -g "$SU" -a -G www-data "$SU"

   # What the site writes becomes the account's. The group stays www-data's, which 8.5.0 writes through.
   chown -R "$SU:www-data" "$W/storage" "$W/db" "$W/media" "$W/dupes"
   find "$W/storage" "$W/db" "$W/dupes" -type d ! -name '.backups' ! -name backups ! -path "$W/storage/framework/cache/data/*" -exec chmod g+rwxs {} +
   ```

2. `task deploy`. The site answers with errors for a few seconds while it moves from one account to the other. `vendor/` is built afresh this once, since www-data could have changed it, so this deploy takes longer.

3. **On the droplet, once the [production-only checks](#production-only-checks) pass.** This closes the site's files to www-data, so to every other site. After it, going back to 8.5.0 needs step 1's `chown` again and `.env` given to www-data's group.

   ```bash
   W='<web root>'
   SU='<service user>'
   gpasswd -d "$SU" www-data
   chown root:"$SU" "$W/.env" && chmod 640 "$W/.env"
   chown -R "$SU:$SU" "$W/storage" "$W/db" "$W/dupes" && chown -R "$SU:www-data" "$W/media"
   chmod 00750 "$W/storage" "$W/dupes" && chmod 00700 "$W/db"
   find "$W/media" -type d -exec chmod 2750 {} + ; find "$W/media" -type f -exec chmod 640 {} +
   # The previous code's cached config holds the keys too.
   chown root:root "$W/.deploy-backup" && chmod 700 "$W/.deploy-backup"
   systemctl restart gallery-queue && systemctl reload php8.5-fpm
   # The account is shut in and the others out: each of these says "Permission denied".
   runuser -u www-data -- cat "$W/.env" >/dev/null
   runuser -u www-data -- ls "$W/db" >/dev/null
   runuser -u "$SU" -- touch "$W/app/x"
   ```

4. Check that an upload, a thumbnail and a tag edit still work on the site. The next morning, `systemctl status gallery-backup` shows the backup ran.

5. Once every PHP site on the host has an account of its own: `chown root:root <folder>`, with the folder that holds every site's (`<web root>`'s parent). Until then the separation isn't whole: Apache's user, www-data, may open the gallery's PHP-FPM socket, and so may a site that still runs as www-data. Leave Apache's own PHP setup and the shared pool in place: without them, a site whose vhost names no pool would send its PHP source to visitors.

## Upgrading to 8.0.0

The API moves to 8.0.0 (its clients change with it, and the SPA ships with it). The queue worker moves to an account of its own, hardened; the folders it shares with PHP-FPM become group-writable; the vhost gains HSTS and takes the visitor's address from Cloudflare; several settings are renamed; the deploy copies the media to the dev machine. In order:

1. **On the droplet, as root, just before `task deploy`.** The deploy refuses to run until the account and the folder modes hold. 7.3.0 keeps working with all of it, so it can run any time, but run it again right before the deploy: 7.3.0 keeps making cache and log files 644 and cache folders 755, which the new worker can neither write nor change. Every line is safe to run again; the first run keeps the previous modes and `.env` in `/root/gallery-8.0.0-before/`.

   ```bash
   W='<web root>'
   SU='<service user>'
   K=/root/gallery-8.0.0-before

   # What changes, kept once: every mode under storage, db and media, and .env.
   if [ ! -e "$K" ]; then
     install -d -m 700 "$K"
     { find "$W" -maxdepth 0 -printf '%m %u:%g %p\n'; find "$W/storage" "$W/db" "$W/media" -printf '%m %u:%g %p\n'; } | gzip -9 > "$K/modes.txt.gz"
     cp -p "$W/.env" "$K/env"
   fi

   # The worker's account: locked, no home, no shell, www-data its primary group.
   id -u "$SU" >/dev/null 2>&1 || useradd --system --gid www-data --no-create-home --home-dir /nonexistent --shell /usr/sbin/nologin "$SU"
   passwd -S "$SU"    # the second field is L: locked

   # The site's folder: root's, writable by no one else (it was 777).
   chown root:root "$W" && chmod 755 "$W"

   # storage/: setgid, group-writable. The file cache's folders and files exactly 0770, as the app makes them:
   # 00770, since chmod 770 keeps a folder's setgid bit, and the app re-chmods a folder whose mode differs,
   # which fails when the worker meets one PHP-FPM made.
   chown -R www-data:www-data "$W/storage"
   find "$W/storage" -type d -exec chmod 2775 {} +
   find "$W/storage" -type f -exec chmod 664 {} +
   find "$W/storage/framework/cache/data" -mindepth 1 -type d -exec chmod 00770 {} +
   find "$W/storage/framework/cache/data" -type f -exec chmod 770 {} +

   # The database: its folder closed to others (it was 777); the file and its -wal and -shm 660 (they were 755).
   chown www-data:www-data "$W/db" && chmod 2770 "$W/db"
   for f in "$W/db/gallery.db" "$W/db/gallery.db-wal" "$W/db/gallery.db-shm"; do if [ -e "$f" ]; then chown www-data:www-data "$f"; chmod 660 "$f"; fi; done
   chmod 700 "$W/db/.backups" && find "$W/db/.backups" -type f -exec chmod 600 {} +

   # The media: setgid, group-writable folders; files 664 (most were 755).
   chown -R www-data:www-data "$W/media"
   find "$W/media" -type d -exec chmod 2775 {} +
   find "$W/media" -type f -exec chmod 664 {} +

   # .env: each renamed setting added under its new name beside the old one, its value copied, never shown.
   [ -z "$(tail -c 1 "$W/.env")" ] || printf '\n' >> "$W/.env"
   for old in CLOUDFLARE_TURNSTILE_SITEKEY CLOUDFLARE_TURNSTILE_SECRET DANBOORU_LOGIN DANBOORU_API_KEY DANBOORU_USER_ID DUPLICATE_MAX_DISTANCE DUPLICATE_MAX_REGION_DIFF SCHEDULE_TIMEZONE; do
     new="GALLERY_${old#CLOUDFLARE_}"
     grep -qE "^$new=" "$W/.env" || grep -E "^$old=" "$W/.env" | head -n 1 | sed "s/^$old=/$new=/" >> "$W/.env"
   done
   ```

   Apache needs nothing new: `mod_remoteip` and `mod_headers` are loaded and `/etc/apache2/cloudflare-ips.txt` is there (checked 2026-11-16). Without them the deploy would stop before changing anything. The block first ran on the droplet on 2026-11-16: the account, every mode above and the settings' new names are in place, and the previous modes and `.env` are in `/root/gallery-8.0.0-before/`. What's left is the run just before the deploy.

2. **The settings' new names** go into `<web root>/.env` beside the old ones, through the block above. 7.3.0 reads only the old names and 8.0.0 only the new, so both work until the cleanup in step 7 takes the old ones out, and a rollback needs nothing put back. A setting under its old name alone is ignored by 8.0.0 without a word: Turnstile would switch off, Danbooru would read as not configured, the duplicate scan would use its defaults and the schedule would run in UTC. Rename them in your local `backend/.env` too.

   | Was | Now |
   | --- | --- |
   | `CLOUDFLARE_TURNSTILE_SITEKEY` | `GALLERY_TURNSTILE_SITEKEY` |
   | `CLOUDFLARE_TURNSTILE_SECRET` | `GALLERY_TURNSTILE_SECRET` |
   | `DANBOORU_LOGIN` | `GALLERY_DANBOORU_LOGIN` |
   | `DANBOORU_API_KEY` | `GALLERY_DANBOORU_API_KEY` |
   | `DANBOORU_USER_ID` | `GALLERY_DANBOORU_USER_ID` |
   | `DUPLICATE_MAX_DISTANCE` | `GALLERY_DUPLICATE_MAX_DISTANCE` |
   | `DUPLICATE_MAX_REGION_DIFF` | `GALLERY_DUPLICATE_MAX_REGION_DIFF` |
   | `SCHEDULE_TIMEZONE` | `GALLERY_SCHEDULE_TIMEZONE` |

   `GALLERY_CSP_REPORT_ONLY` is new and off unless set (When the policy blocks something). The deploy runs `optimize`, which caches the renamed values.

3. **On the dev machine:** `$DeployServiceUser = '<service user>'` in `scripts/deploy.config.ps1` (done 2026-11-16). `-PublicHost` is gone: the site's name is the `ServerName` setting, `gallery.mathdad.me` unless set.

4. **Push to `main` and let CI tag the release, then `task deploy`.** Besides the release:
   - the migrations drop the Slim app's leftover tables (`auth_tokens`, `rate_limits`, `phinx_migrations`) and rewrite the stored times as RFC 3339 text, after the deploy's snapshot;
   - the vhost is replaced (HSTS, the visitor's address from Cloudflare, no folder listings) and Apache reloads;
   - the cron file and the worker's unit are replaced, and the worker restarts as `<service user>`.

5. **Check it** with the production-only checks above.

6. **The worker's memory cap,** once it has done heavy work: queue a rebuild that decodes the largest originals (`sudo -u www-data php artisan gallery:regenerate fingerprints`), let it finish, then read the highest peak of its hourly runs with `journalctl -u gallery-queue --since today -o cat | grep -o '[0-9.]*[KMG] memory peak' | sort -h | tail -n 1`. Set `MemoryMax=` in `deploy/gallery-queue.service` to twice it, rounded up to a multiple of 16M, record the peak, the cap and the date under Host setup, and ship it with the next release. Done on 2026-11-17 (UTC) by rebuilding the heaviest image, video and GIF one by one (Host setup has the numbers); the cap, 976M, ships in 8.0.1 with the thumbnailer scaling before ffmpeg's `thumbnail` filter.

7. **A few days later, clean up** what nothing uses any more. Check it first, then:

   ```bash
   W='<web root>'
   rm -rf "$W/.deploy-host"     # the previous deploys' unit and cron copies; the deploy keeps them in /var/lib/shared-deploy/gallery now
   # The settings' old names, which 8.0.0 doesn't read.
   sed -i -E '/^(CLOUDFLARE_TURNSTILE_SITEKEY|CLOUDFLARE_TURNSTILE_SECRET|DANBOORU_LOGIN|DANBOORU_API_KEY|DANBOORU_USER_ID|DUPLICATE_MAX_DISTANCE|DUPLICATE_MAX_REGION_DIFF|SCHEDULE_TIMEZONE)=/d' "$W/.env"
   stat -c '%a %U:%G' "$W/.env"    # 640 www-data:www-data
   rm -rf /root/gallery-8.0.0-before   # step 1's copy of the previous modes and .env
   ```

   The Slim app as it last ran (`<web root>/slim-rollback`) and the vhost files that pointed Apache at it (`<web root>/backups/rollback-vhosts`) were deleted on 2026-11-16, before this release. The rest of `<web root>/backups/`, its `ROLLBACK.txt` and the pre-cutover backup, was deleted on 2026-12-20.

If the deploy fails, it puts the previous code, vhost, unit and cron file back by itself, and the worker restarts on the previous code. The database stays as the migrations left it, and 7.3.0 can't read the times the migration rewrote: if the deploy rolled back after its migration ran (a failed smoke check, or the worker not staying up), put the database back from the snapshot with the command the deploy printed (Restore steps), accepting that an upload made in those minutes goes with it. The account, the folder modes and the settings' new names do no harm to 7.3.0, which still finds the old names beside them.

## Upgrading to 7.3.0

The deploy setting for the Laravel app's folder on the droplet is `WebRoot` (`$DeployWebRoot` in `scripts/deploy.config.ps1`, `DEPLOY_WEB_ROOT`, `-WebRoot`); it was `AppRoot`. Rename it in `scripts/deploy.config.ps1`. Until it is renamed the deploy stops before it connects, naming the setting.

The Apache configuration is one vhost file now, where it was two (a port-80 file and certbot's `-le-ssl` file). The deploy does the change; nothing is done by hand for it.

## Upgrading to 7.2.0

The first deploy after 7.1.0 does this, whichever release it ships. Sessions move from files to the database, the session cookie is renamed, passwords move to argon2id, and the server files start shipping. `scripts/deploy.config.ps1` must already hold every setting `scripts/deploy.config.example.ps1` lists; the deploy stops before it connects if one is missing. The droplet's `.env` must say `SESSION_DRIVER=database`, with `APP_URL` the `https://` address people use and `SESSION_DOMAIN`, `SESSION_COOKIE` and `SESSION_SECURE_COOKIE` empty and `SESSION_PATH=/`, which is what gives the cookie its `__Host-` name. In order:

1. **Push to `main` and let CI tag the release.** The deploy ships the newest tag, never a commit: wait for the run on `main` to finish green, and `git fetch --tags && git tag --sort=-creatordate` lists the new `v<version>` first.

2. **Deploy** with `task deploy`. The migration creates the `sessions` table; everyone signs in again once, because the old sessions were files and the cookie has a new name, and a browser that was kept signed in signs itself back in.

3. **Check it,** in a fresh browser tab with the console open: sign in, and look under Application → Cookies for `__Host-gallery-session`, marked Secure and HttpOnly. On the droplet, `sqlite3 <web root>/db/gallery.db "select substr(password, 1, 31) from users where username = 'your-username'"`, after that sign-in, starts `$argon2id$v=19$m=65536,t=1,p=4$`. With `p=1` PHP's argon2 comes from libsodium, which has one lane: the hash is still argon2id at 64 MiB, and nothing needs doing.

4. **A few days later, clean up** the old session files and the retired site's file:

   ```bash
   find <web root>/storage/framework/sessions -type f -delete
   rm /etc/apache2/sites-available/gallery.mathdad.me-le-ssl.conf
   sqlite3 <web root>/db/gallery.db "select count(*) from users where password like '\$2y\$%'"
   ```

   The count is the accounts still on bcrypt: those that have not signed in with their password since the deploy. Nothing needs doing about them.

## Rolling back

The deploy's own rollback puts back the code (from `<web root>/.deploy-backup`), the vhost (`/etc/apache2/sites-available/gallery.mathdad.me.conf.old`, its `.rollback` record, and any site it disabled), and the pool, unit and cron file (`/var/lib/shared-deploy/gallery`: the `*.old` copies and the `rollback` record), and restarts the worker on the previous code. When that didn't happen, do the same by hand from the checkout, in PowerShell:

```powershell
Import-Module .\shared\deploy\pwsh\SharedDeploy.psd1
$s = Resolve-DeploySetting -ConfigPath .\scripts\deploy.config.ps1 -Value @{} -Required VpsHost, VpsUser, KeyPath, WebRoot -Default @{ ServerName = 'gallery.mathdad.me' }
$null = $s | Open-DeployConnection
try {
    Invoke-RemoteStep -Script @(
        Restore-RemoteItemSet -AsScript -Root $s.WebRoot -ServerName $s.ServerName -Item app, bootstrap, config, database, public, routes, artisan, media-reader, composer.json, composer.lock, openapi.json, resources, package.json, vendor
        Restore-HostConfig -AsScript -Name gallery -Service gallery-queue
    )
} finally { Close-DeployConnection }
```

It needs the previous copies, so it can't follow a `-NoBackup` deploy. The database stays as the migrations left it; to put it back, use the snapshot's command the deploy printed, the same as Restore steps with `db/.backups/gallery-<UTC time>.db.gz`.

## Logs

- The app (PHP-FPM, the worker, the scheduler's commands): `<web root>/storage/logs/laravel.log`.
- The queue worker: `journalctl -u gallery-queue` (each hourly run's `Consumed … memory peak` line on exit, and anything it prints).
- The media reader: `journalctl -t gallery-media` for what a run printed, and `journalctl -u 'gallery-media@*'` for how each ended (its memory peak, a time limit reached, a tool the kernel stopped). `sudo -u '<service user>' php artisan gallery:check-reader`, from `<web root>`, says whether it answers and which of its tools work.
- The scheduler: cron's own lines, `journalctl -u cron | grep gallery` (the schedule's output goes to `/dev/null`; its work logs to `laravel.log`).
- The daily backup: `journalctl -t gallery-backup`, and `systemctl list-timers gallery-backup.timer`.
- Apache: `/var/log/apache2/error.log` and `access.log`, with PHP's errors in the error log as `[proxy_fcgi:error] … AH01071: Got error 'PHP message: …'` lines; PHP-FPM's own `/var/log/php8.6-fpm.log`.
