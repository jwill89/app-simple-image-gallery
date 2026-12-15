# Plan: moving onto the component kit, and off Bulma

Written 2026-12-01 against shared-components-vue v0.16.1, from the Gallery's code. The kit's own plan, and the order every app moves in, is shared-components-vue's `PLAN.md`; this file covers only what is the Gallery's. It closes the Layout departure in AGENTS.md, which ends "on the move onto the component kit".

Rollout complete, 2026-12-14.

All eight steps are done: the kit, v0.24.0, is installed and themed, every screen is built from it and laid out by `layout.css` on `style.css`'s own reset, and Bulma is gone. v0.24.0 fixed the kit faults step 7 found, and the Gallery's stand-ins for them are gone. Nothing is left for the kit to do for the Gallery: the lightbox's pinch, the last item, was already in the kit. The owner confirmed the Gallery as the next app to move on 2026-12-14.

## Why the Gallery goes early

- **Bulma is most of every page's stylesheet.** `main.ts` imports `bulma/css/bulma.min.css` whole: the built stylesheet is 724 KB (75 KB gzipped), and 678 KB of it is Bulma, for the 117 of its classes the templates name. With Bulma gone and the kit's 138 KB in its place, it falls under 190 KB, about 32 KB gzipped. It is render-blocking CSS on every page, the gallery's grid included (performance.md).
- **About a dozen wrappers go.** AppDialog, AppMenu and AppMenuItem, ThemeMenu, AppTooltip, ToastContainer and its store, PaginationBar, TagMultiSelect, AppAlert, EmptyState, LoadingSpinner, PageHeader and AppBreadcrumb, TurnstileWidget, AccountPasskeys and `usePasskeys.ts`. Several were the copies the kit started from, so the Gallery takes back its own work, kept in one place.
- **A menu item becomes a link.** AppMenuItem calls `router.push`, which can't open in a new tab; KitMenuItem's `to` draws a link through the app's RouterLink.
- **Its tests are nearly ready.** The 18 Vitest specs name about ten classes, two of them on parts the kit replaces, and the end-to-end suite finds things by role and name, "never by a Bulma class, so they hold when the component kit replaces Bulma" (AGENTS.md). It already runs axe's AAA rules in both schemes.

## Bulma: what it does today, and what takes its place

Measured from the templates and scripts (69 files, specs left out):

| What the Gallery uses Bulma for | Classes, files | After |
| --- | --- | --- |
| Buttons, fields and form controls, tags, menus, dropdowns | 20 classes in 26 files (`button` 19, `input` 13, `help` 13, `field` 12, `label` 11, `is-loading` 11, `tag` 10, `control` 10, …) | The kit's components |
| A grid and the page's frame | 23 in 20 (`section` 17, `container` 15, `is-fullwidth` 7, `box` 5, `columns`, `level`, `card`) | The Gallery's layout stylesheet |
| Type | 16 in 18 (`has-text-centered` 12, `title` 9, `has-text-danger` 7, `has-text-grey` 7, `is-size-7`, `content`) | The layout stylesheet's type helpers, read from `--t-*` and the semantic colors |
| Spacing | 19 in 17 (`mb-3`, `mt-4`, `mt-3`, …) | Its space helpers, on `--sp-*` |
| Tables | 4 in 5 (`table`, `is-hoverable`, `is-striped`, `table-container`) | KitDataTable where it is a list of records; a table class of its own for the rest |
| The navbar and breadcrumb | `navbar`, `navbar-brand`, `navbar-burger`, `breadcrumb` | AppNavbar keeps its markup on its own classes; the crumbs go into KitPageHeader |

`style.css` holds about 127 overrides of Bulma's classes (1,342 lines), which go with the classes they override, and Bulma's theme, which reads `data-theme` on `<html>` as `tokens.css` does, goes with Bulma. The Gallery's own CSS reads none of Bulma's variables, so nothing else depends on it.

**The layout stylesheet** (`layout.css`) is the standards' other choice beside Tailwind: one stylesheet of object and helper classes (css.md, With object classes), written from what the templates use and no more, on the Gallery's own tokens. A page frame and its width; a stack, a cluster and a grid that wraps at the widths the columns use today; the type helpers; a short space scale. AGENTS.md's Layout departure then becomes the line that says the Gallery lays out with object classes.

**Each template changes once.** A screen moves to the kit's components and from Bulma's layout classes to `layout.css` in the same step. Bulma comes out when no template names it, and ESLint refuses `bulma` from then on (packages.md).

## Colors

`kit-theme.css`, unlayered on `:root` beside `tokens.css`. The build lowers `light-dark()` to variables switched on `:root`, so each kit token takes the scheme in force, and a dialog or toast at the end of `<body>` still reads it.

| Kit token | The Gallery's |
| --- | --- |
| `surface`, `surface-raised`, `surface-sunken` | `--surface-0`, `--surface-1`, `--surface-2` |
| `text`, `text-muted` | `--text-1`, `--text-2` |
| `accent`, `on-accent` | `--text-1`, `--surface-0` |
| `focus-ring` | `--link` |
| `danger`, `on-danger` | `--danger`, `--danger-fg` |
| `success`, `warning`, `info` | `--success`, `--warning`, `--info` |
| `control-border`, `hairline` | `--border-strong`, `--border` |

Measured with the kit's `pairRatio()`, this passes all 81 of the kit's pairs in both schemes. Three choices in it:

- **The accent is the text color** (decided 2026-12-01). The Gallery's chrome carries no color on purpose ("the artwork carries the color", `tokens.css`), and its primary button is already a `--text-1` fill with `--surface-0` words. Pointed at `--link` instead, the kit's quiet buttons fall to 6.6 to 6.9:1 over their hovers, and the chrome gains a color it has never had.
- **The focus ring is the link color.** The kit holds its ring to 7:1, and `--focus` reads 5.6:1 on the page in the light scheme and 6.7:1 on `--surface-2` in the dark. `--link` passes on every surface in both. The Gallery's own `--focus` becomes `var(--link)` too, so one ring shows everywhere (decided 2026-12-01).
- **Muted text is `--text-2`.** `--text-3` misses four of the kit's alert pairs by a hair in the light scheme (6.97 to 6.99:1).

Danger is already one color for words and fills, with `--danger-fg` on it, as the kit's is, so its danger buttons look as they do today. The tag palette (`--tag-*`, TagBadge, TagCategoryLegend) and `--fav` stay the Gallery's: the kit's badge is for state, and the category hues never are.

## Shapes, type and sizes

- `--kit-radius-sm: var(--r-sm)` (3 px), `--kit-radius-md: var(--r-md)` (5 px).
- `--kit-font-body: var(--font-sans)`, `--kit-font-code: var(--font-mono)`; the kit's type sizes take the Gallery's `--t-*` scale and its spaces the `--sp-*` scale, so the kit's components read at the Gallery's density.
- **Controls grow to 44 px.** Bulma's buttons here are 34 px, 28 small. The kit lays every control out at the standards' 44 px target; a small one (`is-small` in 13 files) keeps a 44 px press area with its fill drawn smaller inside. Dense rows grow a little.
- `--kit-toast-inset-top: var(--navbar-h)`, so a toast clears the fixed navbar.

## The cascade

- `layers.css`, imported first, orders the layers: `@layer base, kit;`. Bulma, Font Awesome's stylesheet and `style.css` are imported into `base`, in that order, so Bulma's button and link resets, its minireset and every element rule sit under the kit.
- **`style.css` goes into `base` with Bulma, not over it** (found in step 4; the plan had left its overrides unlayered). Bulma's heavier selectors win some of the contests between the two today, so lifting `style.css` over Bulma would have changed what shows: the stripes, hover and headings of every table, the corners of the joined Previous and Next buttons, a tag's size on a media item's page, the wide pages above 1408 px. The text color helpers would have gone Bulma's way instead, since layers turn `!important` around. In one layer the two meet as they always have.
- Components' scoped styles, `layout.css` and the tokens stay unlayered, over both. One scoped rule loses to a heavier Bulma selector and is written in `@layer base` to keep losing to it: the Account page's 48rem width (`AccountView`), which has only ever held below 1216 px.
- `App.vue` already hands the page's nonce to Reka's `ConfigProvider`, which the kit's Select needs for its own `<style>`. That reaches the kit only while both use one copy of Reka UI, so the Gallery holds it at the kit's exact version (AGENTS.md §10).

## Tests

- **The admin screens got their end-to-end tests first** (step 3), since no spec reached Upload, Duplicates or Users. `e2e/server/prepare.ts` seeds an admin in the run's throwaway database, and `upload.spec.ts`, `duplicates.spec.ts` and `users.spec.ts` sign in as them, check each screen with axe's AAA rules in both schemes, its dialogs included, and run its flow: a picture uploaded, a duplicate deleted or marked as not one, an account's role changed and changed back.
- **They must pass unchanged on the kit's screens**, so a screen that moves keeps the names they find: "Select media #3", "Not a Duplicate: media #3 and #4", "Open media #3 full size", "Delete Selected (1)", "Upload 1 …", "Make admin" and "Remove admin". The drop zone is found by the word "drop" in its button's name, which the kit's own words have too.
- The `.file-item`, `.file-list`, `.help` and `button.is-primary` queries move to role and name as their screens move.

## Steps

1. Ship the uncommitted release. **Done:** v8.0.0 and v8.0.1 on 2026-11-16, then v8.1.0.
2. Vue to 3.5.46 or later and Reka UI to 2.12.0, the kit's. **Done** in v8.1.0: Vue 3.5.47 and Reka UI 2.12.0 are installed.
3. The admin end-to-end specs, green on today's screens. **Done** 2026-12-14.
4. `layers.css` with Bulma in `base`; install the kit from its release file; `kit-theme.css` with its spec (every kit token set, each from a Gallery token); `e2e/contrast.spec.ts` runs the kit's `TOKEN_PAIRS` in both schemes; `--focus` points at `--link`; the kit's `style.css`; the confirm and lightbox hosts. Nothing on screen changes yet but the ring's color. **Done** 2026-12-14, with v0.23.1: 437 views of the pages, their dialogs and menus were compared before and after, by computed styles and by picture, at 390 and 1280 px in both schemes and at 1600 px in the light one. Until Bulma goes, every page loads both: the built stylesheet is 827 KB (86 KB gzipped), and the entry script is 10 KB larger gzipped.
   - **The toast host moved to step 6**, where it takes `ToastContainer`'s place. Mounted beside it, every page has two landmarks named "Notifications (F8)", one always empty, and axe refuses them.
5. `layout.css`, empty to start; it grows as screens move. **Done** with step 4.
6. The shared pieces, everywhere at once: the dialogs, toasts (KitToastHost mounted as ToastContainer goes), alerts and states, the spinner, the page header and its crumbs, the tooltip, the skip link. **Done** 2026-12-14; AGENTS.md §8 says how each is used. The end-to-end specs passed unchanged, and the pages, dialogs, menus and toasts were looked over beside their old pictures at 390 and 1280 px in both schemes. What step 7 finds waiting:
   - The fields inside the dialogs still wear Bulma's classes, so a dialog's own buttons are 44 px tall and its fields 34.
   - On a phone the navbar is two rows, taller than `--navbar-h`, so a toast covers its second row.
   - `style.css` holds three rules only for the kit's sake: headings' bold, an `svg`'s own size, and no Bulma margin between a dialog's fields. The first two go with Bulma in step 8, the last once the dialogs' fields are the kit's.
   - A crumb with a short name sits about 10 px in from the title under it: the kit centers it in a 44 px press area. That is the kit's to change. **Fixed** in v0.24.0.
7. Screen by screen, the public pages first and the admin last: buttons, fields and form controls onto the kit, layout and type onto `layout.css`, each screen's flow green before and after. The menus and ThemeMenu onto KitMenu, PaginationBar onto KitPagination, TagMultiSelect onto KitCombobox with its own search, the passkeys onto `usePasskeys()` and KitPasskeyList, AppLightbox onto KitLightbox (which zooms a picture under a pinch, a double tap or click, or a trackpad's pinch), the heart onto KitIconButton's `pressed`, Turnstile onto KitTurnstileWidget, and UploadView's file input onto KitFileField with its drop zone. **Done** 2026-12-14. The end-to-end specs passed unchanged, and every screen, with its dialogs and menus open, was looked over beside its old pictures at 390 and 1280 px in both schemes, the phone's dark one with reduced motion, and the gallery at 320, 768, 900, 1024, 1100 and 1600 px. A probe measured every control's target on each: only links inside a sentence, which 2.5.5 exempts, are under 44 px. While Bulma still loads, the built stylesheet is 823 KB (86 KB gzipped) and the entry script 669 KB (202 KB gzipped). AGENTS.md's Layout departure went, since the pages now lay out with object classes; what is left of Bulma is §14's one item. What step 8 finds waiting:
   - `style.css` still holds Bulma's overrides, which no template's class reaches now, and four rules for the kit's sake: headings' bold and an `svg`'s own size, which go with Bulma, and a menu item that is a link taking the text's color and a tag chip or `code` keeping its own width in a phone's stacked table cell, which go once the kit does them itself. **Fixed** in v0.24.0, and the last two removed. Since the kit's cards now start what a cell holds at the card's left, `layout.css`'s `.row-actions` keeps a row's buttons at the card's end itself (`justify-self: end`), where they were.
   - The kit's to change, and to report to it: KitCombobox with `search` highlights its first option only when its list goes from empty to some, so `useTagSearch` empties it between searches; a KitMenuItem that is a link sets no color; a short crumb sits about 10 px in from the title (from step 6); the size and date formats it shows aren't exported, so the Gallery keeps its own; and KitDataTable's count reads "0 tags" beside a failed load. **Fixed** in v0.24.0, 2026-12-14: `useTagSearch` hands over each answer as it comes, `e2e/search.spec.ts` checks that Enter picks the first match of the latest, and UploadView, MediaTagsView and UsersView write sizes and days with the kit's `formatBytes()` and `formatDay()`, the counts with `formatCount()`.
   - The lightbox's pinch. **Done** with step 7: the kit has had it since v0.17.0. Checked 2026-12-14 in the end-to-end setup: a two-finger pinch on a 390 px touch screen and a trackpad's pinch at 1280 px zoom the picture four times, a double tap or double click two and a half times and back, and the page itself stays at its own scale. The media page opens the lightbox with its one picture, so there is no other to swipe to.
8. Bulma comes out with its last class; ESLint refuses `bulma`; `style.css`'s overrides of it are deleted; AGENTS.md's §14 item closes, its Styling row and file layout lose their mention of Bulma, and its note that `.notification` is left unstyled goes with Bulma. **Done** 2026-12-14. Bulma's reset and element rules were what the pages were drawn on, so `style.css` keeps a reset of its own in their place, on the tokens: the same margins, list style, box sizing, heading sizes, plain buttons and table cells, with the headings' 650 and no rule for an `svg`'s size, since nothing now sets one. Every computed style on every screen of step 7's run was compared before and after, in both schemes at 390 and 1280 px: two things changed on purpose. A table's row heading takes the page's text color, where Bulma gave it its own, and plain links and buttons lose Bulma's 0.3 s color change and draw the one focus ring, offset 2 px, where Bulma's sat 1 px out. The built stylesheet fell from 823 KB to 140 KB (86 KB to 20 KB gzipped); the entry script is unchanged.

These stay the Gallery's: GalleryCard with its infinite scroll and the service worker's thumbnails, TagBadge and TagCategoryLegend, TagSearchInput, the comparison in DuplicatesView, UploadView's queue (on KitFileField), AppNavbar, AppFooter, ErrorBoundary, SignInGate, StatRow and the Swagger UI page.

## Decisions for the owner

None open. Decided 2026-12-01:

- **The kit's accent is the text color**, `--text-1` with `--surface-0` on it, as the primary button is today, rather than the link color.
- **One focus ring:** the Gallery's own `--focus` takes the link color, as the kit's ring does, so one ring shows everywhere at 7:1.
