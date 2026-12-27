# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [8.6.2] - 2026-12-27

### Changed

- The tag search is one control: the box, Search and the button that clears it are joined, as tall as each other however many rows the chosen tags take, and the outline that marks the search in use goes round all three. The media page's "Add tags" box and its Add button are joined the same way.
- The button that clears the search says "Clear all" and is filled, where it was a bare cross set apart from the search. On a phone it is still a cross.
- With no tag chosen, Search is a quiet end to the box, where it was a bright button faded to gray.

### Fixed

- The outline round the tag search, and round any button in the top bars, stays inside its bar. The search's lay over the Search button and the bar above it.

### Security

- Carbon, the PHP date library, is updated to 3.17.0, which fixes two ways a long made-up date or duration could tie up the server (GHSA-5cvh-686p-h46c, GHSA-3hfg-7jjg-93f8).

## [8.6.1] - 2026-12-24

Needs a one-time step at deploy (docs/ops.md, Upgrading to 8.6.1).

### Security

- Pictures and videos are opened in a closed-off process of their own, which can't reach the network, the gallery's settings, its database or the other pictures. A file made to attack the tools that read it finds nothing there to take. This covers uploads, the nightly ingest and rebuilds.

## [8.6.0] - 2026-12-24

### Added

- A command, `gallery:locations`, lists the photos whose files say where they were taken. It gives each one's id and file name, never the place, and changes nothing.

### Changed

- Sign-up is closed when the `GALLERY_ALLOW_SIGNUP` setting is missing, where it was open. Set it to `true` to have sign-up open; a gallery that sets it already works as before.

### Security

- Only an upload may send the server more than 1 MB. Any other request that large is refused before the gallery reads it.
- A file in the media folder can't run as code, whatever kind of PHP file its name says it is.

## [8.5.4] - 2026-12-22

Needs a one-time step at deploy (docs/ops.md, Host setup).

### Changed

- The server runs on PHP 8.6.

### Fixed

- Adding the same tag to a picture, or the same picture to a list, twice at the same moment no longer fails with a server error.
- A saved search can't be renamed to nothing, or left with no search in it.
- A number too large to be an id, sent to the API, is refused as such, not answered with a server error.
- The API refuses an empty password for an account. An admin's request with one left the account with no password to sign in with.
- The API refuses input its document rules out where it guessed at it: a list of ids with something else in it, an empty `limit` or `offset`, a value of the wrong kind. The document says what the API takes more closely.

## [8.5.3] - 2026-12-20

### Security

- The gallery's answers no longer name PHP or its version.
- Each deploy ends by checking that the gallery's code still belongs to root and its settings, database and stored files are closed to the server's other accounts, and says what to fix if either has drifted.

## [8.5.2] - 2026-12-19

### Changed

- The server keeps three days of daily database backups instead of 28. Older ones are kept off the server.

### Fixed

- Moving through a page by keyboard, a message no longer covers the button or field in focus.

### Security

- A deploy no longer copies the live database and the media to the developer's machine, and the gallery is developed on made-up data. A copy taken to look into a problem has its passwords, passkeys and sign-ins cleared before it leaves the server.
- Passwords are hashed with three passes instead of one, so a stolen hash takes three times the work to guess. An account's hash is replaced the next time it signs in with its password.

## [8.5.1] - 2026-12-18

### Security

- The gallery runs as an account of its own, so a break-in at another site on the same server can't reach its database, media or keys, nor one here reach theirs.
- The site can no longer change its own code, which belongs to root.
- Nothing in the media folder runs as code or changes how the server treats it.

## [8.5.0] - 2026-12-18

### Changed

- Anyone may still tag, 300 times an hour and 1,000 a day for one visitor, and at most 50 tags at a time. An admin's tagging isn't counted.
- The API (8.1.0) refuses more than 50 tags in one request, and tells only an admin why a Danbooru import failed.

### Security

- One visitor could take the tags off every picture in the gallery, as fast as the site would answer.
- A visitor who isn't signed in no longer leaves a session in the database with each request, and expired cache entries are deleted every ten minutes, so repeated requests can't fill the disk.
- A failed tag import no longer shows the server's own error text to whoever asks.
- A deploy installs the PHP packages without running any package's own code, plugins included.
- The cached configuration, which holds the app's secrets, can be read only by the site's own accounts.

## [8.4.0] - 2026-12-15

### Added

- The media page has breadcrumbs again, one line over the picture, leading back to where it was opened from: Media, Media and the search, or Favorites. Reached from Random or a shared link, they lead to Media.

### Changed

- The navigation bar is a gray band, and the page on screen is a tab in the page's own color, so the navigation and the search bar under it read apart: the search bar sits on the page's own background, since it acts on the page. The buttons in the band have darker outlines, to stand out from its gray as clearly as elsewhere.
- The arrows that sort the Tags and Users tables are drawn in the text color, where they were a lighter gray: the component kit, now 0.27.1, draws them in its highlight color, which here is the text's.
- A trail of breadcrumbs ends at its last crumb, with no slash after it: over a media search, "Media" where it was "Media /", and over Tag Categories, Danbooru Import Rules and a tag's own page, "Tags".

### Removed

- The media page's "What the tag colors mean" panel. Its tags are listed under their categories' names, which say what the colors did.

### Fixed

- Choosing a place from the phone's menu panel puts focus on the new page, as reaching a page any other way does, where it went back to the Menu button.

## [8.3.0] - 2026-12-15

### Changed

- The top of the page is two bars, each with one job. The navigation bar, on every page, holds Media, Random, Tags and Favorites, drawn as buttons with the page on screen lit and underlined, then Blur, the theme and the account at its right. Blur shows only on pages with pictures, and has its name back. On a phone the four places open in a panel from the side, behind a Menu button.
- The search bar, under it on the media listings alone, holds the tag search, then a button that clears it, the saved searches, and at its right how many items to show. Every button in the two bars except the four places has a border.
- The items with no tags are a search term, "untagged", in place of a button of their own: typing its first letters offers it first in the list. It stands alone, so picking it takes the chosen tags away, and picking a tag after it takes it away.
- The tags chosen in the search, under a media item's "Add tags" and under the Account page's "Block a tag", sit inside the box again, in their categories' colors. The search's Search button and the media item's Add are joined to the box's end, with no list arrow; the Account page's box has no button, since each tag picked or removed takes effect at once. Search has its name beside its magnifier, and stays grayed out until a tag is chosen.
- Breadcrumbs have their icons again. The "Gallery" crumb that led every page is gone: a page's crumbs show only the page it sits under.

### Fixed

- Pressing Enter in an empty tag search runs the search again, where it added the first tag in the list ("!"). The same Enter on the media page's and the Account page's tag pickers no longer picks that tag either.
- Enter in a tag picker picks the first match even when the mouse has left the list.
- A tag picker says "Searching…" from the first letter typed, where it said "No matching tags" until the search began.

## [8.2.0] - 2026-12-14

### Changed

- The ring around whatever has keyboard focus is darker on light pages and lighter on dark ones, so it stands out more.
- Notifications show at the top right, under the navigation bar, and say what happened first, then why.
- A page that couldn't load says why, with a "Try again" button, in place of a notification and a message that gave no reason.
- Dialogs send on Enter from any field, put Cancel before the button that acts, and say what is missing when that button is pressed too early, where it used to be grayed out.
- Deleting or removing something asks in one kind of dialog everywhere, naming what goes.
- A page's breadcrumbs show only where it sits under another page, and each is a link: Tags over its categories, import rules and implications, Media over a search.
- Removing several tags from a media item shows one notification, whose Undo puts them all back.
- The Upload page's summary keeps the reason Danbooru tags couldn't be fetched, which only the notification gave.
- Buttons, fields, menus and pagination are 44 pixels tall or wide, the size WCAG's AAA level asks for, so they are easier to press; busy rows take a little more room.
- Every tag picker searches as you type and offers the closest names first: the exact one, then those that start with what you typed, then those that contain it.
- Password fields have a button that shows what you typed.
- The Tags page keeps its search, order and page in the address, so reloading, going back or sharing the link opens the same view.
- A table's actions are buttons at the end of each row, in place of a menu.
- The Upload page refuses a file that is too large or of a kind the gallery doesn't take as soon as it is chosen, saying why, instead of when the upload runs.
- A category's color is chosen from a set of options the arrow keys move through.
- The full-size view zooms into a picture, up to four times, under a pinch, a double tap or a double click, or a trackpad's pinch, and a drag moves the zoomed picture; its Full size button shows the picture at its own size.
- File sizes and the day an account joined are written as the rest of the pages write them, in the page's language: "3.4 MB", "512 bytes", "Dec 14, 2026".
- Pages load less styling: the stylesheet every page downloads is about a quarter of its old size compressed (20 KB, down from 86 KB), now that the old CSS framework, Bulma, is gone.

### Fixed

- Removing a tag the server refused to remove no longer says it was removed, with an Undo.
- Undo after removing a tag can't tag the wrong item: its notification goes when you leave the item, where it used to stay and tag the next one.
- Favorites that couldn't load say so, where the page read "No favorites yet."
- On the Duplicates page, each checkbox and "Not a Duplicate" button tells a screen reader which item or pair it is for.
- On the Upload page, the heading over the chosen files no longer skips a level after the page's title.
- A tag's remove button names the tag to a screen reader ("Remove cat"), where it said only "delete".

## [8.1.0] - 2026-12-13

### Changed

- Adopted the shared American English standard: the app's text now reads color (the tag legend, the privacy and accessibility pages, and tag categories).

### Fixed

- A passkey added in Safari on an iPhone or iPad signs in, where some were refused every time. One already refused stays so until it is removed and added again.

### Security

- Passkey sign-in, request handling, links and email take their libraries' latest security fixes.

## [8.0.1] - 2026-11-16

### Changed

- A video's thumbnail is picked from frames already scaled down, so making one takes far less memory: 136 MB in place of 1.2 GB for a 4K video, with the same frame chosen.
- The queue worker's memory is capped at 976M (`MemoryMax=`), twice its heaviest measured job; past it, the worker is stopped and restarted rather than the site running out of memory.

### Fixed

- Closing the passkey prompt, or the passkey offer in the username field timing out, no longer shows the browser's "The operation either timed out or was not allowed" message on the sign-in or Account page.

## [8.0.0] - 2026-11-16

### Added

- A color scheme choice in the navbar: match the device, light or dark, remembered in this browser.
- A Privacy page, linked from the footer, saying what the gallery keeps and what it loads from elsewhere.
- An Accessibility page, linked from the footer: the WCAG 2.2 level the gallery's pages are built to, and a statement of partial conformance for the videos, which come from elsewhere without captions.
- A "Skip to content" link at the top of every page; after moving to another page, the keyboard starts at its content.
- The `GALLERY_CSP_REPORT_ONLY` setting turns the Content-Security-Policy to report-only without a deploy.

### Changed

- Needs steps at deploy (docs/ops.md, Upgrading to 8.0.0).
- The API is at 8.0.0, and a 7.x client needs changing for it:
  - Every error is an RFC 9457 problem details body (`application/problem+json`), named by its `type`. A failed validation answers 422, malformed JSON 400, a conflict 409, and a missing Turnstile token 403.
  - JSON fields, query parameters and path parameters are camelCase.
  - `GET /media` is the one media listing (`tags`, `untagged`, `limit` with `offset` or `cursor`), with the total in `X-Total-Count`; `/media/page`, `/media/untagged` and `/media/with-tags` are gone. `GET /tags` takes the Tags page's paging, filter and sort, and `/tags/display` is gone. A list's media pages by `limit` and `offset`.
  - `PUT /tags/{tagId}` and `PUT /tag-categories/{categoryId}` are gone, since `PATCH` does the same, and a tag mapping is changed with `PATCH`.
  - A value over a limit, such as more than 100 items a page, is refused instead of cut down.
  - Times are RFC 3339 in UTC (`2026-11-16T09:18:09Z`) instead of Unix seconds.
- The API reference at `/api/docs` is Swagger UI, served from the site's own files.
- Colors are retuned so all text reaches AAA contrast in light and dark, and focus rings are solid.
- Each animation follows the device's reduce-motion setting on its own; the page fade and loading spinners keep their place without moving.
- Page titles name the page first, then "Gallery".
- The navbar underlines the current page as well as lighting it.
- The gallery's settings all start with `GALLERY_`: the Danbooru, duplicate-scan, Turnstile and schedule settings are renamed.
- The deploy needs a `ServiceUser` setting, and takes the site's name and address from the `ServerName` and `SiteUrl` settings in place of `-PublicHost`.
- The queue worker runs under an account of its own, at the lowest CPU and disk priority.
- Each deploy brings a copy of the media folder on the dev machine up to date, the thumbnails left out.
- A missing file under `/assets/`, `/media/full/` or `/media/thumbs/` answers 404 instead of the gallery's page.

### Removed

- The Slim app's leftover tables are dropped from the database.

### Fixed

- A message stayed on screen for only a few seconds even while you were reading or using it; it now waits while the pointer or keyboard is on it, and one with Undo stays until you use or close it.
- The media page had no main heading for screen readers, and the account page's headings skipped a level.
- Opening `/media` no longer redirects to `/media/` first.
- A new list came back from the API with an empty `isDefault` instead of `false`.
- A path with a trailing slash no longer redirects: `/tags/` shows the same page as `/tags`.

### Security

- Every page is served under an enforced Content-Security-Policy with a fresh nonce, and every response says `Referrer-Policy: same-origin`.
- The site sends HSTS, and Apache takes each visitor's address from Cloudflare, so the rate limits count each visitor rather than each Cloudflare server.
- The queue worker runs under systemd's hardening, writing only to the app's storage, the database and the media.

## [7.3.0] - 2026-11-11

### Changed

- The deploy setting for the Laravel app's folder on the droplet is `WebRoot` (`$DeployWebRoot`, `DEPLOY_WEB_ROOT`, `-WebRoot`) instead of `AppRoot`.
- The site's Apache configuration is one vhost file, `<site>.conf`, holding the port-80 redirect and the https site. A deploy installs it, disables certbot's separate `-le-ssl` site, and puts both back if the deploy fails.
- Needs a one-time step at deploy (docs/ops.md, Upgrading to 7.3.0).

## [7.2.0] - 2026-11-11

### Added

- The Apache VirtualHosts, the queue worker's unit and the scheduler's cron file are kept in the repository. Every deploy installs them where they differ from the server's, once Apache accepts the vhosts, and puts the previous files back if the deploy fails.
- The API is at 7.1.0, which documents the session cookie's new name and the two new `403` answers below.

### Changed

- Needs a one-time step at deploy (docs/ops.md, Upgrading to 7.2.0).
- Sessions are kept in the gallery's database, found by a hash of their id, instead of in files. Everyone signs in again once; a browser kept signed in does so by itself.
- On https the session cookie is named `__Host-gallery-session`, so only this host can set it.
- An IPv6 visitor is counted by its /64 by the sign-in, sign-up and request limits, instead of by its single address.
- An admin can't remove their own admin role or delete their own account: the Users and Account pages don't offer either, and the API answers `403 OwnAdminRole` or `403 OwnAdminAccount`. Another admin does either from the Users page.
- `task deploy` ships the newest release tagged on main, built in a checkout of its own, so a commit made after the release no longer stops it and nothing uncommitted reaches the site.
- Deploying a release the droplet already runs does nothing unless `-Force` is given. `-SkipBuild` goes with `-Preview` alone.
- The deploy takes the database snapshot before it swaps the new code in, so the migration is the first thing the new code runs.

### Fixed

- Signing in with a username that doesn't exist took about twice as long as with one that does.

### Security

- Passwords are hashed with argon2id (64 MiB). An account's older hash is replaced the next time it signs in with its password.
- A copy of the database holds no session ids: they are stored as hashes.

## [7.1.0] - 2026-11-07

### Added

- A daily database backup on the droplet: a timer saves a compressed, integrity-checked copy of the database every day and keeps 28 days.
- The deploy pulls a copy of the live database to the local one, keeping the three previous local copies; `-NoDbPull` skips it.

### Changed

- Icons ship with the app instead of loading from Font Awesome's CDN on every page view, and the `FONTAWESOME_KIT_ID` setting is gone.
- Every database backup on the droplet is compressed. The snapshot taken before a migration is integrity-checked and gzipped, five are kept, and a failed migration prints the command that restores it.
- In the dev server, reloading a gallery page such as `/media/1/40` loads the app, since only the media files are proxied; `GALLERY_BACKEND_URL` points the proxy at another backend.
- The first page appears without fading in. Pages still fade from one to the next.

### Fixed

- Every page has a `main` landmark around its content, so a screen reader can jump to it.
- The search box's icon-only buttons are named "Search" and "Clear search".
- The sign-in and sign-up pages each have a level-one heading, which looks as before.
- Muted text is darker, reaching 4.5:1 contrast on every light surface.
- A link inside a sentence is underlined, so it doesn't depend on color alone.

## [7.0.1] - 2026-11-06

### Changed

- Adopted the shared lint, test, CI and deploy standards.
- The deploy sends one archive, which the host checks by SHA-256 and file count before anything changes. After the swap it fetches `/api/media/count` and `/` from outside and puts the previous code back if either fails.

## [7.0.0] - 2026-11-03

### Added

- Passkeys: the Account page adds, renames and removes them (the password first), and the login page signs in with one. A passkey sign-in skips Turnstile and counts against the login limit.
- API: `POST /auth/passkey/options` and `POST /auth/passkey` to sign in; `GET|POST /account/passkeys`, `POST /account/passkeys/options` and `PATCH|DELETE /account/passkeys/{passkey_id}`.

### Changed

- Breaking: a browser signs in with a session cookie (HttpOnly, `SameSite=Lax`) that the page's scripts can't read, instead of a token kept in browser storage. Everyone signs in again.
- Breaking: the HTTP contract moves to 7.0.0, with no bearer tokens. `POST /auth/login` and `POST /auth/register` answer `{ user }` and set the cookie, `GET /auth/session` replaces `GET /auth/me`, and `DELETE /auth/session` replaces `DELETE /auth/token`.
- Breaking: a write the browser doesn't mark `Sec-Fetch-Site: same-origin` is `403 ForbiddenOrigin`.
- Sessions are files, set by `SESSION_DRIVER`, `SESSION_LIFETIME` and `SESSION_EXPIRE_ON_CLOSE`; the cookie is Secure whenever `APP_URL` is https. Passkeys belong to `APP_URL`'s host, so it must be the address people use.
- "Keep me signed in" is a 30-day remember cookie; without it, the browser is signed out when it closes.

### Security

- No script on the page can read the login. The token had sat in browser storage, readable by every script on the page, and worked from any machine for up to 30 days.
- Signing in starts a new session id, so one planted beforehand signs no one in.
- A new password replaces the account's remember cookies and ends its other sessions at their next request.

## [6.0.0] - 2026-11-03

### Added

- Accounts: anyone can sign up with a username and password, behind Cloudflare Turnstile when its keys are set, limited to 5 accounts an hour per IP.
- "Keep me signed in": a login lasts 30 days instead of one.
- Favorite lists: the heart is the default "Favorites" list, an account can make others, and a media page adds to them. Signing in moves the browser's favorites into the account.
- Blocked tags: media carrying one leaves the account's listings, counts, searches and random picks.
- Saved searches, from the navbar's bookmark menu.
- An Account page for blocked tags, saved searches, a new password and deleting the account.
- A Users page for admins: make or unmake admins, set a password, delete an account. There is always one admin left.
- A `gallery:user` command makes accounts and admins and sets passwords.
- API: `POST /auth/register`, `GET /auth/me`, `GET /auth/config`, `/lists`, `/account/blocked-tags`, `/saved-searches` and `/users`.

### Changed

- Breaking: an admin is an account with the admin role, replacing the shared admin password (`GALLERY_ADMIN_PASSWORD` is gone). Everyone signs in again.
- Breaking: the HTTP contract moves to 6.0.0. `POST /auth/login` takes `{ username, password, remember? }` and answers `401 InvalidCredentials` or `400 MissingCredentials`, and the admin's routes refuse other accounts with `403 Forbidden`.
- New settings: `GALLERY_ALLOW_SIGNUP` (on unless `false`) and `CLOUDFLARE_TURNSTILE_SITEKEY` / `CLOUDFLARE_TURNSTILE_SECRET` (no secret, no bot check).

### Fixed

- Rate limits counted per Cloudflare server, not per visitor, so everyone behind one shared a limit and a few wrong passwords could lock out a whole region.

### Security

- `public/` refuses every dotfile.
- Changing a password signs out the account's other logins.

## [5.0.0] - 2026-11-03

### Added

- Uploads of any number of files: the upload page sends them in batches of at most 20 files and 100 MB, where PHP had silently dropped every file past the 20th. A file the server never answered for is marked failed, and a file over 100 MB isn't sent.
- The upload page says when tags are missing: a warning that stays until dismissed when Danbooru tags couldn't be fetched (with the reason), a notice for files Danbooru has no post for, and both counts in the upload summary.
- `DANBOORU_USER_ID`: Danbooru requests name the account in their User-Agent, as Danbooru asks of API clients; its firewall had started blocking the server's requests without it.
- `503 DanbooruBlocked`: Danbooru's firewall refusing the server is reported as that, with Cloudflare's Ray ID, instead of as rejected credentials.
- The nightly ingest runs on a schedule.
- HTTP caching: the public reads send an `ETag` and answer `304 Not Modified` while nothing has changed.
- Tag search: `GET /tags?search=…` gives the best matches (the name itself, then names starting with it, then names containing it); `?names=…` and `?ids=…` look tags up. The app searches as you type instead of downloading every tag at start.
- Cursor paging: `GET /media?cursor=…` continues a listing, and every numbered page gives the `next_cursor` to continue from. Infinite scroll uses it, so items added while you scroll no longer repeat ones already shown.
- `PATCH /tags/{id}` and `PATCH /tag-categories/{id}` for partial edits.
- `GET /media/{id}?include=tags` returns an item with its tags in one request.
- `DELETE /auth/token` revokes the token sent, and logging out calls it.
- A failed validation lists every broken field under `errors`, and the tag form shows the field's message.

### Changed

- Breaking: the backend is Laravel 13, replacing Slim 4; `public/` is the DocumentRoot, with the code, `.env` and data beside it. It needs a queue worker and a per-minute scheduler, and the maintenance scripts are `gallery:*` Artisan commands (`ingest`, `import-tags`, `regenerate`, `dupes`).
- Breaking: settings move to a Laravel `.env`, with the new `GALLERY_MEDIA_PATH`, `GALLERY_DUPES_PATH` and `SCHEDULE_TIMEZONE`. Everyone logs in once more.
- Breaking: the HTTP contract moves to 5.0.0. `GET /tags/display` is a page, `{ items, total, current_page, total_pages }`, taking `page`, `per_page`, `search`, `sort`, `direction` and `ids`.
- Breaking: `POST /media` answers once files are stored and queues thumbnails and Danbooru lookups. With `fetch_tags`, each file reports `tags_status` or `tags_error`, `GET /media/tag-imports?ids=…` reports each lookup, and `tags_found`, `tags_applied`, `tags_method` and `total_tags_applied` are gone.
- Breaking: a path id names a record or the request is a 404 with the resource's code (`MediaNotFound`, `TagNotFound` and so on), and a non-numeric id is `404 NotFound`. A `PUT` changes only the fields it sends, and `POST /media/{id}/danbooru-tags` no longer returns `all_tags`.
- Errors are always `{ error, message }`: an unknown `/api` path is `404 NotFound`, a wrong method `405 MethodNotAllowed`, a CORS preflight `204`. Renaming a tag onto an existing name is `400 TagAlreadyExists`, and dismissing a pair with an unknown id `404 MediaNotFound` (both were 500s).
- The ingest handles one file at a time, so a bad file fails alone, and it refuses to remove anything when it finds none of the gallery's files, which is what a wrong media path looks like.
- The login throttle is 10 attempts per 5 minutes (it had been about 10 a minute).
- The Tags page searches, sorts and pages on the server, and the upload page reports each queued Danbooru lookup as it finishes.
- Only server errors (5xx) are logged. Deploys install no dev packages on the server.
- The droplet runs Apache's event MPM with PHP-FPM: thumbnails Cloudflare hasn't cached load about 13 times faster, and API requests no longer wait behind them.

### Fixed

- After an upload, the files kept for a retry showed other files' statuses.
- The upload page advertised 500 MB per file; the server accepts 100 MB.
- Infinite scroll's thumbnails arrived slowly when they weren't cached. The service worker prefetches only the size the cards use, shares a download between the prefetch and the page, and no longer slows scrolling by listing its whole cache after each download.
- Deploys took the site down for 10–20 seconds, with 75 fatal errors in one deploy. The new code is built beside the live code and swapped in by renames.
- A deploy's service worker reached browsers up to two hours late, because Cloudflare cached `/sw.js` like any `.js` file. It is sent with `Cache-Control: no-cache`.
- The API docs said `POST /tags/{id}/migrate` deletes the source tag; it keeps it (`DELETE /tags/{id}/migrate-to/{target_id}` deletes).

### Security

- Login tokens are stored hashed, expire after 24 hours and are pruned daily.
- Only `public/` is served; a file put in the old flat webroot was reachable unless a rule blocked it.
- Every response, the SPA's pages included, carries `X-Frame-Options` and `X-Content-Type-Options`.

## [4.0.0] - 2026-08-05

### Added

- Feedback has two homes: a toast reports the outcome of a finished action, and an alert states a condition and stays in place while you act on it. An import failure keeps its explanation in the dialog you retry from, and the upload page keeps a summary of the last run.
- Click-to-zoom on media: the image on a detail page opens a full-bleed lightbox, with keyboard and Escape support.
- A position indicator for infinite scroll: a pinned pill showing where you are in the collection (`1,240 of 5,282`), how much has loaded, and a way back to the top.
- Thumbnail prefetch during infinite scroll: each batch warms the next one, as paging already did.
- Tooltips on icon-only controls, replacing `title`, which never appears on touch and can't be reached by keyboard.

### Changed

- Breaking: `category_short` is removed from tag categories, along with the `a:artist name` shortcut it served; the HTTP contract moves to 4.0.0. `POST` and `PUT /tag-categories` no longer accept it.
- Breaking: tag category colors are hue names (rose, amber, emerald, sky, neutral and so on) rather than Bulma's state names, so a tag chip and the delete button are no longer the same red. Each category keeps its look.
- The media grid fills the row: 6 columns instead of 5 at 1280px, and 2 instead of 1 on a phone, with no dead gutter.
- The navbar does less: blur is a toggle at every width, items per page and infinite scroll are one "view mode" select, and Upload, Duplicates and sign-out are in an account menu. Search survives on mobile.
- Each page declares which navbar controls it supports: Duplicates gains the blur toggle, and Favorites and the 404 page lose the items-per-page and infinite-scroll controls, which did nothing there.
- Dialogs, menus, tag search, toasts, pagination and tooltips are built on Reka UI, with focus trapping and Escape handling.
- Page titles share one header and a type scale from 11px to 25px. The spacing above the first thumbnail drops from 250px to about 140px on desktop and from 302px to about 136px on a phone.
- The breadcrumb is part of the page header, and the last crumb is the title.
- The Tags page is usable on a phone: below 768px the table becomes a list. Each tag row has one overflow menu instead of three buttons.
- Media metadata is a definition list, so the date isn't clipped and the MD5 copy button stays on screen at 375px.
- The tag help panel is a color legend.
- Toasts show severity as a stripe in the shared semantic colors.
- Deploys snapshot the database before migrating (five kept).

### Fixed

- A Danbooru import reported every failure as "not found". It now says why (`500 DanbooruAuthFailed`, `429 DanbooruRateLimited`, `503 DanbooruUnreachable` or `503 DanbooruUnavailable`), and a real miss is still `404`.
- Toasts raised from inside a dialog could not be dismissed.
- Infinite scroll stalled on tall viewports, ending in a spinner with nothing left to scroll.
- Tag search didn't filter.
- Dropdown surfaces rendered unstyled: transparent, unbordered and behind other content.
- Five non-interactive navbar cells lit up on hover as if they were links.
- The tag search box had a different background and typeface from every other input.

### Security

- Fixed a command-injection flaw (CVE-2026-67434) in a PHP lint tool that had been installed on the server, and a build-time-only advisory (GHSA-2v37-7h3g-55p8).

## [3.3.0] - 2026-07-03

### Added

- Infinite scroll reflects your position in the URL: the address updates to the page whose items are at the top of the viewport, so the spot is shareable.
- Toggling infinite scroll keeps your place: turning it off drops you on the page you were viewing, and turning it on resumes from that page. You can scroll up to earlier pages or down to later ones from wherever you started.
- Returning from a media item restores your place: Back from a detail page returns you to the same items and scroll position.
- Random media has a clean `/random/media/:id/tags` route, highlights Random in the navbar, shows a Gallery → Random → Media #ID breadcrumb, and offers a New Random Media button in place of Back.
- Six new category colors: `blue`, `green`, `yellow`, `sky`, `fuchsia` and `slate`.
- The sortable headers on the Tags list are buttons with `aria-sort` state, reachable without a mouse.

### Changed

- The tag-management section (Tags, Categories, Import Rules) uses the wider content container (up to 1500px), and every table scrolls horizontally within its own container on small screens.
- On the Tags list, tag names are category-colored pills and the category is bold text; the default sort is media count, most-used first.
- Buttons use one accent palette, with no outlined "ghost" styles, including the navbar login and logout buttons.
- Cross-links such as media counts are router links, keyboard-focusable and openable in a new tab, and icon-only action buttons have `aria-label`s.
- The Tag Categories table drops its Color column, since the category-name pill shows the color.
- The blur, infinite-scroll and items-per-page navbar controls are hidden on pages with no browsable grid: the tag-management section, Upload and Duplicates.
- Action columns are right-aligned in every tag-section table.

### Fixed

- Blurred thumbnails no longer cut off at the tile edges.
- Deleting a Danbooru import rule asks in a dialog instead of the browser's native `confirm()`.

## [3.2.0] - 2026-07-03

### Added

- Tags on the media page link to that tag's filtered gallery listing.
- The "Current Tags" list is grouped into labeled sections (Artist, Source, General, Meta and so on), ordered by category sort order and alphabetized within each.
- A copy button for the MD5 hash.
- Toasts can carry an Undo action, used when removing a tag.

### Changed

- The media detail page uses a wider content container (up to 1500px) so the image and details panel fill large displays.
- Toolbar buttons are solid throughout, and the less-used, more-destructive Fetch Tags and Delete actions are in an overflow (⋯) menu. Fetch Tags has a cloud-download icon.
- Removing a tag no longer asks for confirmation: it removes immediately and offers an Undo toast. The remove (×) target on each tag is larger.
- The Favorite button shows its state: a neutral outline heart ("Favorite") when unset, and a solid pink button with a filled heart ("Favorited") once favorited.
- The add-tags search field has a lighter surface and a visible border.
- The infinite-scroll and items-per-page controls are hidden on the single-item detail view, where they have no effect.
- The media image carries descriptive `alt` text.

### Fixed

- The admin overflow menu rendered as two mismatched background shades; its panel and items share one surface.

## [3.1.0] - 2026-07-03

### Added

- A jump-to-page field in the pagination bar: type a page number and press Enter, and an out-of-range entry goes to the last page. It shows only with more than 5 pages.
- Infinite scroll is a navbar toggle, remembered like the blur toggle, instead of an option inside the items-per-page dropdown. Enabling it disables the items-per-page selector.
- The Upload page shows the gallery's current item count.

### Changed

- The media grid uses a wider content container on large displays (up to 2200px).
- Gallery thumbnail cards are keyboard-navigable (focusable, Enter or Space to open) and carry descriptive `alt` text.
- The Favorite (heart) button's hit target is 44×44px, with higher contrast.
- Pagination meets WCAG AA: the current page, disabled Previous and Next, and the ellipsis all clear 4.5:1 contrast.
- Navbar toggles and icon-only controls (blur, infinite scroll, untagged filter) have `aria-label` and `aria-pressed` state.

### Removed

- The "Media — Page X of Y" header row above the gallery and the always-visible total item count on the gallery view.

### Fixed

- `perPage=0` URLs fall back to the default page size instead of reaching the API with an invalid value.

## [3.0.0] - 2026-07-01

### Added

- An OpenAPI 3.1 specification at `GET /api/openapi.json` and an interactive API reference (Scalar) at `GET /api/docs`.
- `GET /api/version` reports the running application and API versions.
- The footer shows the app version and links to the API docs.

### Changed

- Breaking: the HTTP API is a hybrid REST-RPC design. Reads return `200`, creates `201` with the created resource, updates `200` with the updated resource, and deletes `204`. Nearly every endpoint's path, verb or status changed:
  - Listings keep path-based pagination: `GET /media/page/{page}[/{per_page}]`, `/media/untagged/{page}[/{per_page}]` and `/media/with-tags/{tag_list}/{page}[/{per_page}]`.
  - Tags are a resource: `POST|PUT|DELETE /tags[/{id}]`. Migrate-then-delete is `DELETE /tags/{id}/migrate-to/{target_id}`, and `POST /tags/{id}/migrate` moves usages.
  - Categories and implications are `/tag-categories` and `/tag-implications`; media tagging nests under media (`GET|PATCH|DELETE /media/{id}/tags[/{tag_id}]`, `POST /media/{id}/danbooru-tags`).
  - Upload is `POST /media` (multipart) and bulk delete is `POST /media/bulk-delete`. Danbooru rules are `/danbooru/category-mappings` and `/danbooru/tag-mappings`.
  - `GET /media/total` (a bare integer) is `GET /media/count` (`{ count }`).

### Removed

- The action-in-URL endpoints (`/tags/add`, `/tags/edit/{id}`, `/tags/delete`, `/upload/media`, `/duplicates/dismiss` and the rest) and the unpaginated `/media/page`, `/media/with-tags` and `/media/untagged` routes.

### Security

- A public write is matched by its exact method and path, so a public sub-route can't widen a protected one.

## [2.0.2] - 2026-06-30

No user-visible changes.

## [2.0.0] - 2026-06-28

A complete rewrite as a Vue 3 single-page app on a PHP API, replacing the original jQuery and server-rendered version. This is the first release under semantic versioning.

### Added

- A single-page app with pagination and infinite scroll.
- A unified media model: images, animated GIFs and videos in one browsable grid.
- Tags with categories (colors, descriptions, sort order) and tag implications: applying a tag also applies the tags it implies.
- Tag search with include and exclude filters (`+tag` / `-tag`).
- Danbooru integration: tags imported by MD5 hash, with an IQDB visual-similarity fallback, and import rules (category and tag-name mappings) editable in the UI.
- Duplicate detection by perceptual hashing, with a review and dismiss page.
- Favorites, kept in the browser's `localStorage`.
- Admin sign-in with a shared password, exchanged for a 24-hour bearer token; it gates uploads and deletes.
- Multi-file uploads.
- Media width, height, duration and file size, read at ingest and backfillable for existing items.
- Open Graph and Twitter Card tags for link previews.
- A service worker that caches thumbnails and static assets and prefetches the next page's thumbnails.
- Server-side caching of hot reads.
- Rate limiting: a per-IP limit on all requests and a stricter one on login.
- A PowerShell deploy script that builds, uploads, installs and migrates, with an automatic rollback snapshot.

### Removed

- The original jQuery frontend.

### Security

- State-changing API routes need a bearer token, except a deliberate public allowlist: anyone may add and remove tags, and `POST /media/by-ids` is a batched read.
- Login is refused entirely while `GALLERY_ADMIN_PASSWORD` is unset, and attempts are throttled per IP.
- State-changing requests are checked against an `Origin` / `Referer` allowlist.
- Direct web access to `.env`, the SQLite database, logs, cache, `vendor/` and raw source is blocked.

## Pre-2.0.0

Before 2.0.0 the gallery was a jQuery and server-rendered PHP app, never versioned. It browsed images and videos, had a first tagging system with a tag page and sorting by tag name, and imported media with a cron script.

[Unreleased]: https://github.com/jwill89/app-simple-image-gallery/compare/v8.6.2...HEAD
[8.6.2]: https://github.com/jwill89/app-simple-image-gallery/compare/v8.6.1...v8.6.2
[8.6.1]: https://github.com/jwill89/app-simple-image-gallery/compare/v8.6.0...v8.6.1
[8.6.0]: https://github.com/jwill89/app-simple-image-gallery/compare/v8.5.4...v8.6.0
[8.5.4]: https://github.com/jwill89/app-simple-image-gallery/compare/v8.5.3...v8.5.4
[8.5.3]: https://github.com/jwill89/app-simple-image-gallery/compare/v8.5.2...v8.5.3
[8.5.2]: https://github.com/jwill89/app-simple-image-gallery/compare/v8.5.1...v8.5.2
[8.5.1]: https://github.com/jwill89/app-simple-image-gallery/compare/v8.5.0...v8.5.1
[8.5.0]: https://github.com/jwill89/app-simple-image-gallery/compare/v8.4.0...v8.5.0
[8.4.0]: https://github.com/jwill89/app-simple-image-gallery/compare/v8.3.0...v8.4.0
[8.3.0]: https://github.com/jwill89/app-simple-image-gallery/compare/v8.2.0...v8.3.0
[8.2.0]: https://github.com/jwill89/app-simple-image-gallery/compare/v8.1.0...v8.2.0
[8.1.0]: https://github.com/jwill89/app-simple-image-gallery/compare/v8.0.1...v8.1.0
[8.0.1]: https://github.com/jwill89/app-simple-image-gallery/compare/v8.0.0...v8.0.1
[8.0.0]: https://github.com/jwill89/app-simple-image-gallery/compare/v7.3.0...v8.0.0
[7.3.0]: https://github.com/jwill89/app-simple-image-gallery/compare/v7.2.0...v7.3.0
[7.2.0]: https://github.com/jwill89/app-simple-image-gallery/compare/v7.1.0...v7.2.0
[7.1.0]: https://github.com/jwill89/app-simple-image-gallery/compare/v7.0.1...v7.1.0
[7.0.1]: https://github.com/jwill89/app-simple-image-gallery/compare/v7.0.0...v7.0.1
[7.0.0]: https://github.com/jwill89/app-simple-image-gallery/compare/v6.0.0...v7.0.0
[6.0.0]: https://github.com/jwill89/app-simple-image-gallery/compare/v5.0.0...v6.0.0
[5.0.0]: https://github.com/jwill89/app-simple-image-gallery/compare/v4.0.0...v5.0.0
[4.0.0]: https://github.com/jwill89/app-simple-image-gallery/compare/v3.3.0...v4.0.0
[3.3.0]: https://github.com/jwill89/app-simple-image-gallery/compare/v3.2.0...v3.3.0
[3.2.0]: https://github.com/jwill89/app-simple-image-gallery/compare/v3.1.0...v3.2.0
[3.1.0]: https://github.com/jwill89/app-simple-image-gallery/compare/v3.0.0...v3.1.0
[3.0.0]: https://github.com/jwill89/app-simple-image-gallery/compare/v2.0.2...v3.0.0
[2.0.2]: https://github.com/jwill89/app-simple-image-gallery/compare/v2.0.0...v2.0.2
[2.0.0]: https://github.com/jwill89/app-simple-image-gallery/releases/tag/v2.0.0
