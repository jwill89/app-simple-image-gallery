import { tmpdir } from 'node:os'
import { join, resolve } from 'node:path'

/**
 * Where the end-to-end run serves the Gallery as production does: the Laravel app behind
 * PHP's built-in server, answering every page through its own routing (SpaController,
 * with the built index.html and its Content-Security-Policy) and serving the build's
 * files from a public folder of its own, on a throwaway database holding the backend's
 * contract fixture (30 media, 16 tags).
 */
export const SITE_PORT = 4181
export const SITE_URL = `http://127.0.0.1:${String(SITE_PORT)}`

/** What a write carries to pass the API's origin checks, as the browser sends it. */
export const SAME_ORIGIN = { Origin: SITE_URL, 'Sec-Fetch-Site': 'same-origin' }

export const FRONTEND_DIR = resolve(import.meta.dirname, '..')
export const BACKEND_DIR = resolve(FRONTEND_DIR, '../backend')
export const DATA_DIR = join(tmpdir(), 'gallery-e2e')
export const DATABASE = join(DATA_DIR, 'gallery.db')

/** The build (`vite build`), whose files the server's public folder gets. */
export const DIST_DIR = join(FRONTEND_DIR, 'dist')
/** The server's document root: the build's files, and a front controller for the rest. */
export const PUBLIC_DIR = join(DATA_DIR, 'public')
/** Where the app reads the built index.html from (config gallery.spa_index), as on the droplet. */
export const SPA_INDEX = join(BACKEND_DIR, 'resources/spa/index.html')
/**
 * The run's settings as Laravel caches them, which it does on the droplet too: without it
 * each request reads .env and every config file again, half its time. By its path in the
 * backend, the only way Laravel takes one on every system.
 */
export const CONFIG_CACHE = 'storage/framework/config.php'
/** Laravel's router for PHP's built-in server: a real file as it is, anything else to the app. */
export const SERVER_ROUTER = join(
  BACKEND_DIR,
  'vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php',
)

/** The fixture's thumbnails, for the pairs a duplicate scan compares. */
export const FIXTURE_THUMBNAILS = join(BACKEND_DIR, 'tests/Fixtures/media/thumbs')
/** One of them, served for every thumbnail the pages ask for. */
export const THUMBNAIL = join(FIXTURE_THUMBNAILS, 'dupe-a1@2x.webp')
/** A duplicate scan's report on the fixture's media, for the Duplicates page to open on. */
export const SCAN_REPORT = join(BACKEND_DIR, 'tests/Fixtures/dupes/dupes-2026-10-30.json')
/** Files to upload: a small picture, and a text file named as one. */
export const UPLOADS = join(BACKEND_DIR, 'tests/Fixtures/uploads')

/**
 * The run's admin, whom prepare.ts adds to the throwaway database, since sign-up never
 * makes one. The account exists nowhere else.
 */
export const ADMIN = { username: 'e2e-admin', password: 'correct horse battery' }

/**
 * What the Laravel app runs with, on top of backend/.env (real environment variables win
 * over it). APP_ENV names no .env file, so backend/.env is the one read.
 */
export const backendEnv: Record<string, string> = {
  // Xdebug, where the machine's PHP loads it, makes each request take three times as long.
  XDEBUG_MODE: 'off',
  APP_ENV: 'e2e',
  APP_DEBUG: 'false',
  APP_URL: SITE_URL,
  APP_CONFIG_CACHE: CONFIG_CACHE,
  DB_CONNECTION: 'sqlite',
  DB_DATABASE: DATABASE,
  // The rate limiters count in the cache. An array store forgets between requests, so
  // sign-ups from earlier runs can't trip the limit of five an hour.
  CACHE_STORE: 'array',
  QUEUE_CONNECTION: 'sync',
  SESSION_DRIVER: 'database',
  // Into the server's own log (playwright.config.ts), not the development one.
  LOG_CHANNEL: 'stderr',
  // Passwords hashed as lightly as the backend's own tests hash them.
  ARGON_MEMORY: '1024',
  ARGON_THREADS: '1',
  ARGON_TIME: '1',
  GALLERY_ALLOW_SIGNUP: 'true',
  GALLERY_ALLOWED_ORIGINS: SITE_URL,
  GALLERY_URL: SITE_URL,
  GALLERY_MEDIA_PATH: join(DATA_DIR, 'media'),
  GALLERY_DUPES_PATH: join(DATA_DIR, 'dupes'),
  // The duplicate scan's own cutoffs, whatever backend/.env tunes them to.
  GALLERY_DUPLICATE_MAX_DISTANCE: '',
  GALLERY_DUPLICATE_MAX_REGION_DIFF: '',
  // The policy enforced, whatever backend/.env says.
  GALLERY_CSP_REPORT_ONLY: 'false',
  // Turnstile off, as in local development, and no Danbooru account.
  GALLERY_TURNSTILE_SITEKEY: '',
  GALLERY_TURNSTILE_SECRET: '',
  GALLERY_DANBOORU_LOGIN: '',
  GALLERY_DANBOORU_API_KEY: '',
}
