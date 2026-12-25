# Gallery backend (Laravel)

The gallery's API and SPA shell, as a Laravel 13 app. It replaced a Slim app in 5.0.0, matching
its API (version 4) first and then moving it to API 5 ([docs/laravel-migration.md](../docs/laravel-migration.md)
has how, and every deliberate difference). The tests replay the requests recorded from the Slim
app (`tests/Fixtures/contract/`), so nothing else drifts from what they recorded. Architecture
and conventions are in [AGENTS.md](../AGENTS.md).

## Local setup

```bash
composer setup            # install, create .env from .env.example, generate APP_KEY
php artisan db:seed       # make the database and fill it with made-up data (= task db:seed)
```

Fill in the `GALLERY_*` values between the two; `.env.example` says what each is. The database is `database/database.sqlite` unless `DB_DATABASE` in `.env` names another, by its absolute path (`database/gallery.db` is gitignored too), and never one another app is using. The seed draws its own pictures into the media folder, links `public/media` to it, and prints how to sign in. It refuses, changing nothing, when the database or the media folder already holds anything: move that away first, or name others in `.env`.

Every path outside `/api` is the SPA shell (`SpaController`): the built `index.html` with
the page's link-preview tags. It reads `resources/spa/index.html`, which the deploy copies
from `../frontend/dist/`; copy it there yourself to try the shell locally. In development
the Vite dev server serves the SPA instead.

## Checks

CI's `backend` job runs each of these:

```bash
composer audit
composer lint             # PHP CS Fixer, PER Coding Style 3.0 (composer lint:fix applies)
composer rector:check     # PHP 8.6 idioms, dead code, Laravel rules (composer rector applies)
composer analyze          # Larastan, level 8 + strict and deprecation rules
composer docs:check       # rebuild openapi.json from the #[OAS\*] attributes; fails if it changes
composer test:coverage    # Pest, then the coverage floor (94% of lines, 86% of methods)
```

The style, Rector and PHPStan settings start from shared-tooling's `lint/php` (the `shared/`
submodule at the repo root), and the coverage floor is its `test/php/coverage-check.php`.

## Commands and background work

Maintenance is Artisan commands. Most queue a job per file or item, which a queue worker
(`php artisan queue:work`) runs; each job logs its result.

```bash
php artisan gallery:ingest                # add the files in the media folder's root, drop items whose files are gone
php artisan gallery:ingest --import-tags  # ...and import Danbooru tags for each new image
php artisan gallery:import-tags [id]      # a Danbooru import for every item, or one; rate-limited
php artisan gallery:regenerate thumbnails # or fingerprints, or metadata: rebuild from each item's file
php artisan gallery:dupes                 # scan for duplicates; --max-distance, --max-region-diff, --tune
php artisan gallery:locations             # list the photos whose files hold location data, never the place
php artisan gallery:check-reader          # does the media reader answer, and do its tools work? (production)
```

`routes/console.php` schedules the ingest every night at midnight, in `GALLERY_SCHEDULE_TIMEZONE`; cron runs `php artisan schedule:run` every minute. Thumbnails and video metadata need `ffmpeg` and `ffprobe` on the path. In production a service of its own runs them (`media-reader`); locally the app does.
