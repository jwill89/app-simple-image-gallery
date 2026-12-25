# Gallery

A self-hosted personal media gallery for images, GIFs, and videos, with a
Danbooru-style tagging system. It supports tag categories and implications,
include/exclude tag search, automatic tag importing from Danbooru, perceptual
duplicate detection, accounts with favorite lists, blocked tags and saved
searches, and admin-gated uploads.

> - **[AGENTS.md](AGENTS.md)** — in-depth architecture, data model, and conventions.
> - **API reference** — the live contract is the OpenAPI 3.1 spec at `/api/openapi.json`
>   ([backend/openapi.json](backend/openapi.json) in the repo), browsable at **`/api/docs`** (Swagger UI).
> - **[CONTRIBUTING.md](CONTRIBUTING.md)** — how to report a bug and submit a change.
> - **[CHANGELOG.md](CHANGELOG.md)** — release history.

---

## Features

- **Unified media** — images, animated GIFs, and videos in one browsable grid,
  with pagination or infinite scroll.
- **Tagging** — categories (with colors and descriptions) and **implications**
  (tag A auto-applies tag B, transitively).
- **Search** — filter by multiple tags, including exclusions (`-tag`).
- **Danbooru import** — auto-fetch tags by MD5 hash with an IQDB visual-similarity
  fallback; import rules are editable in the UI.
- **Duplicate detection** — perceptual hashing (LSH → Hamming), then a worst-region comparison
  that tells re-saved copies from variants.
- **Uploads** — any number of files at once (sent in batches the server accepts), with the
  outcome of each file and of its Danbooru lookup.
- **Nightly ingest** — files dropped into the media folder are added every night.
- **Accounts** — sign-up (which you open or close) and login by username and password, with Cloudflare Turnstile to keep bots out, or by passkey. An account keeps favorites in lists of its own, hides media carrying the tags it blocks, and saves searches. Without one, favorites stay in the browser.
- **Admin actions** — uploads, deletes, tag management, the duplicate scan and the Users page
  belong to admin accounts.
- **PWA caching** — a service worker caches thumbnails and prefetches the next page.

## Tech stack

- **Backend:** PHP 8.6, [Laravel 13](https://laravel.com/) (Eloquent, the session guard, the database queue and scheduler), SQLite (WAL).
- **Frontend:** Vue 3 + TypeScript, Pinia, Vue Router, Vite, and the component kit ([shared-components-vue](https://github.com/jwill89/shared-components-vue)) for every screen.
- **Media tooling:** `ffmpeg`/`ffprobe` (thumbnails, video metadata), PHP GD +
  `intervention/imagehash` (fingerprinting / duplicate detection).

## Requirements

- PHP **8.6+** with `pdo_sqlite`, `curl`, `fileinfo`, `mbstring`, and **GD** (WebP, ideally AVIF)
  extensions. `composer install` refuses to run without them.
- `ffmpeg` and `ffprobe` on the system `PATH` (thumbnails and video metadata).
- Apache with `mod_rewrite`, serving the app's `public/` folder.
- A queue worker, the media reader's service and a cron entry for the scheduler (see [Background work](#background-work)).
- [Composer](https://getcomposer.org/) and [Node.js](https://nodejs.org/) **26+** (for building
  the frontend).

## Setup

1. **Install the backend** (the Laravel app lives in `backend/`)

   ```bash
   cd backend
   composer setup           # composer install, .env from .env.example, APP_KEY
   ```

2. **Configure the environment** — fill in `backend/.env` (every key is described in
   `.env.example`):

   ```dotenv
   # The address people use. Over https, the session cookie is Secure and named __Host-gallery-session;
   # passkeys belong to its host.
   APP_URL=https://gallery.example.com

   # The SQLite database: an absolute path.
   DB_DATABASE=/var/www/gallery.example.com/db/gallery.db

   # Whether anyone may make an account: "true" opens sign-up, and it is closed while this is
   # "false" or missing. Admins come from `php artisan gallery:user`, never from sign-up.
   GALLERY_ALLOW_SIGNUP=true

   # Optional, recommended: Cloudflare Turnstile keys, the bot check on sign-up and login.
   # With no secret, nothing is checked.
   GALLERY_TURNSTILE_SITEKEY=0x4AAAAAAA...
   GALLERY_TURNSTILE_SECRET=0x4AAAAAAA...

   # Comma-separated list of allowed origins (CORS + CSRF check).
   GALLERY_ALLOWED_ORIGINS=https://gallery.example.com

   # Public base URL — required for the Danbooru IQDB fallback.
   GALLERY_URL=https://gallery.example.com

   # Where the media files and duplicate reports live (defaults: under storage/app).
   GALLERY_MEDIA_PATH=/var/www/gallery.example.com/media
   GALLERY_DUPES_PATH=/var/www/gallery.example.com/dupes

   # Optional: Danbooru API credentials for automatic tag importing. Danbooru asks API
   # clients to name the account in their User-Agent, so the user ID is needed too.
   GALLERY_DANBOORU_LOGIN=your-danbooru-username
   GALLERY_DANBOORU_API_KEY=your-danbooru-api-key
   GALLERY_DANBOORU_USER_ID=123456
   ```

   Real environment variables take precedence over `.env`.

3. **Create the database** (from `backend/`):

   ```bash
   php artisan migrate
   php artisan storage:link   # public/media → GALLERY_MEDIA_PATH
   php artisan gallery:user yourname --admin   # your admin account; asks for its password
   ```

4. **Build the frontend**

   ```bash
   cd frontend
   npm install
   npm run build            # outputs to frontend/dist
   ```

   Copy `frontend/dist/*` into `backend/public/`, except `index.html`, which goes to
   `backend/resources/spa/index.html`, where the SPA shell reads it. The deploy script does this.

5. **Serve** `backend/public/` with Apache (PHP 8.6, `AllowOverride All`, `FollowSymLinks`),
   preferably the event MPM with PHP-FPM: under prefork, each process sits out a request's
   keep-alive, and thumbnails queue. Its `.htaccess` serves real files (the built SPA, media) and
   sends everything else to Laravel: `/api` to the API, and every other path to the SPA shell,
   which adds each page's link-preview tags. PHP's upload limits are in `public/.user.ini`, which
   PHP-FPM reads; `.htaccess` repeats them for mod_php.

## Background work

- **Queue worker** — ingests, Danbooru imports and rebuilds run as queued jobs. Keep one worker
  running as the web server's user, under systemd or Supervisor:

  ```bash
  php artisan queue:work --tries=3 --max-time=3600
  ```

- **Media reader** — with `APP_ENV=production`, uploads, ingests and rebuilds have each file read by a service of its own, so a file made to attack ffmpeg or GD can't reach the site's settings or data. It needs systemd: fill in the accounts and the path in `deploy/gallery-media.socket` and `deploy/gallery-media@.service`, install both in `/etc/systemd/system/`, enable the socket, and run `php artisan gallery:check-reader`. Without it, nothing can be uploaded or ingested. Elsewhere the app reads the files itself.

- **Scheduler** — the nightly ingest. Add a cron entry for the same user:

  ```cron
  * * * * * cd /path/to/backend && php artisan schedule:run >> /dev/null 2>&1
  ```

  The repository's own deploy installs all of these from `deploy/`, as it does the Apache vhost.

## Development

```bash
cd backend && php artisan db:seed   # once: a local database of made-up data; prints how to sign in (= task db:seed)
cd backend && composer dev          # php artisan serve, http://localhost:8000
cd frontend && npm run dev          # Vite, http://localhost:5173
```

The seed makes and migrates the database `backend/.env` names, draws its own pictures, and fills every page. It refuses a database or media folder that already holds anything, and any `APP_ENV` but `local`.

The Vite dev server proxies `/api` and `/media` to `http://localhost`
(`frontend/vite.config.ts`), so serve the backend there, or point the proxy at `:8000`.

### API contract & generated types

The API is a **REST** interface described by an **OpenAPI 3.1** spec (generated from PHP
attributes) and browsable via **Swagger UI** at `/api/docs`. It speaks camelCase JSON, pages
with `limit` and `offset` (or a cursor), and answers every error as RFC 9457 problem details. After
changing any backend route or response shape, regenerate the spec and the frontend
types and commit both (CI enforces they stay in sync):

```bash
cd backend  && composer docs      # → backend/openapi.json
cd frontend && npm run gen:types  # → frontend/src/types/api.generated.ts (openapi-typescript)
```

Frontend code imports domain types from `frontend/src/types` and endpoint paths
from `frontend/src/api/endpoints.ts` — never the generated file directly.

## Deploying

The app is deployed to the DigitalOcean droplet with [`scripts/deploy.ps1`](scripts/deploy.ps1)
(PowerShell and PuTTY `plink`, on shared-tooling's SharedDeploy module, using the DigitalOcean
`.ppk` key; host, user, key and web root come from the untracked `scripts/deploy.config.ps1`).
`task deploy` runs it, passing flags after `--`:

```powershell
task deploy                                   # build the SPA, push the code, composer install, migrate
task deploy -- -Force                         # the release again, though the droplet runs it
task deploy -- -SkipComposer -SkipMigrate     # code-only push
task deploy -- -Preview                       # try the working tree, untagged
```

It ships only a release: the newest tag CI made for `frontend/package.json`'s version, built in a checkout of its own.
Raise the version, push, and deploy once CI has tagged it; `-Preview` is for trying a build first.

It ships the code only — never `.env`, `storage/`, `vendor/`, the database or the media. On
the host it:

1. builds the new code beside the live one (`composer install --no-dev` included), then swaps it
   in by renames, so the site never runs a half-replaced folder; the previous code goes to
   `.deploy-backup/`, put back if a later step fails (kept afterwards unless `-NoBackup`);
2. snapshots the database, compressed, and runs the migrations;
3. links the media folder and caches the config, routes and events;
4. restarts the queue worker.

Then it fetches the API and the home page from outside, and puts the previous code back if either fails. Once both pass, it checks the daily backup timer, which copies the database to `db/backups/` every day and keeps 3 days. The whole deploy is one upload over one held SSH connection, and fetches none of the live data: `task db:pull` does, with the database's secrets cleared, to look into a live problem, and `task db:clean` deletes that copy.

If a passphrase-protected key is used, load it into Pageant first (`pageant.exe <key>`).

## Adding & maintaining media

Drop new files into the media folder's root (`GALLERY_MEDIA_PATH`); the scheduler ingests them
at midnight. To ingest now, or run the other maintenance commands (from `backend/`, as the web
server's user):

```bash
php artisan gallery:ingest                 # add dropped files, remove items whose files are gone
php artisan gallery:ingest --import-tags   # … and import each new image's Danbooru tags
php artisan gallery:import-tags [id]       # import Danbooru tags for every item, or one
php artisan gallery:dupes                  # scan for duplicates → dupes/dupes-YYYY-MM-DD.json
php artisan gallery:dupes --tune --max-distance=8 --max-region-diff=off  # calibrate the scan
php artisan gallery:regenerate thumbnails  # or fingerprints, or metadata: rebuild from the files
php artisan gallery:locations              # list the photos whose files hold location data; changes nothing
php artisan gallery:check-reader           # does the media reader answer, and do its tools work?
```

The ingest, the imports and the rebuilds are queued, and the queue worker does them.

## Database migrations

The schema lives in `backend/database/migrations/`. To change it (from `backend/`):

```bash
php artisan make:migration add_something_useful   # scaffold a migration
php artisan migrate                               # apply
php artisan migrate:rollback                      # revert the last batch
```

Do **not** edit a migration that has already run in production — add a new one.

## Security notes

- Make the admin account with `php artisan gallery:user <name> --admin`, which asks for the
  password rather than taking it on the command line. Sign-up never makes an admin, and there is
  always one admin left. An admin can't remove their own admin role or delete their own account;
  another admin does either from the Users page.
- Set the Turnstile keys on a public site. Sign-up is open only while `GALLERY_ALLOW_SIGNUP` is set to `true`: set it to `false`, or leave it out, if you don't want new accounts.
- The gallery keeps and serves each original exactly as it came, EXIF data included. `php artisan gallery:locations` lists the photos that hold location data, so you can decide about each.
- Keep `GALLERY_ALLOWED_ORIGINS` tight — it backs CORS, the CSRF origin check and the origins
  passkeys answer from. State-changing requests with no `Origin`/`Referer` are rejected, and so
  is any the browser doesn't mark same-origin.
- Set `APP_URL` to the address people use, over https: it makes the session cookie Secure and
  names it `__Host-gallery-session`, and passkeys belong to its host.
- A browser signs in with an HttpOnly session cookie, which the page's scripts can't read. It
  lasts until the browser closes, or 30 days with "keep me signed in"; a new password signs the
  account out everywhere else. Sessions are rows of the database, stored under a hash of their id.
- Passwords are hashed with argon2id (64 MiB, three passes). An account's older hash is replaced the next time it signs in with its password.
- Login is rate-limited (10 attempts / 5 minutes per visitor, passkey sign-ins included), and
  sign-up (5 accounts an hour per visitor), on top of the global request limiter (120 a minute per
  visitor). Anyone may tag, 300 times an hour and 1,000 a day per visitor; an admin's tagging isn't
  counted. A visitor is an IPv4 address, or an IPv6 client's /64. Behind Cloudflare, the address
  is the visitor's: only Cloudflare's own addresses are trusted to say who it is.
- Serve only `backend/public/`; the `.env`, the code and the data sit outside it.
- `backend/.env` and the database are gitignored and must never be committed.

## License

See [LICENSE](LICENSE).
