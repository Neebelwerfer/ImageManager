# UI, pages and controls (research notes, 2026-12-17; read from code, never rendered)

## Look and feel
Tailwind (+ @tailwindcss/forms), dark-mode toggle (`js/darkmode.js`), grey/slate palette, Figtree font from bunny.net. Layouts: `layouts/app` (navbar on top, optional header bar, footer "Image Manager v0.0.1"), `layouts/collection` and `layouts/manage` (left collapsible sidebar + content), `layouts/admin`, `layouts/guest`. Navbar: Admin (if admin), Collection, Manage, Upload, an **Uploads** dropdown (live list of in-progress/completed uploads), user menu (profile, logout). Pages navigate with `wire:navigate` (SPA-like). Modals via wire-elements/modal (`$dispatch('openModal', {component, arguments})`).
Alpine.js (bundled with Livewire) holds client state: `multiSelect(entangle selectedImages)`, `collectionShow(entangle count, gridView)`, `upload(url)`.
Largely inline utility classes copy-pasted per view; no shared button/card styling beyond `x-button`, `x-grid`, `x-section`, `x-grid.image-card`. Many views are 100+ lines of markup; the Livewire components hold the logic.

## Pages
| Route | Component | What it does |
|---|---|---|
| `/` | `home.blade` | Welcome, three big links: Collection / Manage / Upload. Footer prints Laravel version (leftover). |
| `/login` | Volt `pages.auth.login` | Login; rate-limited 5 tries, logs failed attempts. |
| `/profile` | `profile.blade` | Breeze forms (name/email, password, delete account) + login activity list. |
| `/collection/images` | `Collection\Images` | Grid of all own+shared images (20/page), tag search box, "Edit" mode = multi-select with Select all / Options (add to category, add to album, share, delete). Only **delete** is implemented; category/album/share bulk actions are stubs. Card click -> `collection/images/{uuid}`. |
| `/collection/categories`, `/collection/albums` | `Collection\Categories`, `Collection\Albums` | Grid of cards (cover = first image, cached 1h), name filter (live), "create" button opens modal. Card -> `collection/{categories|albums}/{id}`. |
| `/collection/{type}/{id?}` | `Collection\Show\Collection` (uses `Concerns\EndlessGrid`) | Grid OR single-image viewer for one category/album, toggled with Grid/Single buttons; Back, tag search, Edit/multi-select, "edit collection" modal, "details" modal for current image, next/previous crossing page boundaries. State in URL (`?grid=&i=&tags=`). |
| `/collection/images/{uuid}` | `ImageShow` | Single image at fixed 1920x1080 + Details modal + Back. Access: owner or shared. |
| `/upload` | `Upload` | File input (multiple images), progress bar, chunked XHR upload (`js/Images/Upload.js`), then redirects to the process page. |
| `/upload/{ulid}` | `Upload\ProcessMultiple` | Wizard: shows image N of M with `ProcessImage` form (category, tags + personal flag, traits, albums), duplicate viewer (`DuplicateImages`), accept/remove, multi-select delete, Finalize / Cancel, live state via Echo. |
| `/manage` | `Manage` | Stub page: three bullet items with empty hrefs and empty counts. |
| `/manage/albums|categories|traits` | `Manage\*` | Create by name (validated, per-user unique), list owned + shared, image counts, delete. Traits: create via modal, edit default value modal, delete. |
| `/manage/tags` | `Manage\Tags` | BROKEN: references non-existent `ImageTag`, `TagService::create/delete`. Not in sidebar. |
| `/manage/images` | route with `null` action | BROKEN route definition. |
| `/admin`, `/admin/users` | `Admin\Dashboard`, `Admin\Users` | Counts, disk usage (images/originals/temp/livewire-tmp), memory, purge soft-deleted images, purge livewire tmp; create users. `is_admin` gate via `EnsureUserIsAdmin`. |

## Modals (app/Livewire/Modal)
Image: `Details` (tags, category, albums, traits, delete; since M11 step 6 tag changes are not broadcast), `AddTag`, `CreateRelationClassification` (create category/album), `SharedDetails`. Manage: `Share`, `SharedDetails`, `EditCollection` (rename/delete), `CreateTrait` (dispatches queued job `CreateTrait` that also back-fills existing images), `EditTraitValue`. Search: `AddTrait` (unused, feature commented out). Upload: `AddTrait`, `EditRelations`. Error: `SimpleErrorMessage`.

## Controls to know about
- Tag search: space-separated words, `-word` excludes, substring match, positives are OR.
- Single viewer keys/buttons: previous/next only via buttons (no keyboard handling found in `collectionShow.js`, 10 lines).
- Selecting: `MultiSelect.js` (36 lines) toggles `selectedImages[uuid]` bools, select all/none.
- Image delete: soft-delete, hard-deleted by scheduler within ~10 min.
- Image display uses `<img src="/images/{uuid}">` and `/thumbnail/{uuid}`, served by `ImageController` (plain files streamed since M14) (see authorisation bug in decisions.md).

## UI weak spots worth planning around
Livewire `Image` component names are inverted (`vertical` set when width > height). `alt="{{ $image->name }}"` (no such column). Fixed pixel sizes in several views (grid card 256x300, thumb 255x290, single 1920x1080) so it is not responsive. Footer on home shows Laravel branding/version. Several buttons exist with no behaviour (bulk add to category/album/share, `/manage` page).
