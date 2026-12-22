# ImageManager

Self-hosted, multi-user image library: upload, tag, categorise, group into albums, search, share.
Owner works solo and is prone to scope creep (started sharing before the basics were solid).
**Rule for this repo: finish and verify the fundamentals before touching sharing or new features.**
See `.claude/decisions.md` for decisions, open questions and the known-issues list, and `.claude/notes/` for detailed research (01 domain/data/storage, 02 UI pages and controls, 03 the removed server-side upload pipeline (history), 04 the current upload structure). Milestones M0 to M2 are accepted on branch `untangle`; M3 (browser-side upload) is built and committed there and waits for its review and the owner's acceptance (see Verification status). The plan is `.claude/Plan-Sharing.md`.

## Stack
Laravel 11 (PHP 8.2+), Livewire 3 + Volt, wire-elements/modal, Tailwind, Vite. Breeze auth (register/reset routes are commented out; users made via `php artisan` `MakeUser` command).
Postgres (jsonb used), Redis queue, Reverb websockets, Meilisearch (Scout installed but no model uses `Searchable` yet).
Dev environment: Laravel Sail (`docker-compose.yml`) / `.devcontainer`. Intervention Image (gd + imagick). `sapientpro/image-comparator` is still in `composer.json` but no code uses it since M3 (removal is the owner's call).

## Layout
- `app/Services/` — domain logic (Image, Category, Album, Tag, Trait). Registered as singletons in `ImageProvider`. Upload (autowired, not singletons): `ImageUploadService` (one transaction per image), `DuplicateFinder`, `ImageHasher` (clean 16x16 average hash); named limits in `app/Support/UploadLimits.php`.
- `app/Livewire/` — UI. `Collection/*` = browsing, `Manage/*` = CRUD pages, `Modal/*` = wire-elements modals, `UploadImages` = the upload page.
- Upload (M3): the browser does the work, the server validates and stores, nothing is staged. Page `GET /upload` (`UploadImages`, `resources/views/livewire/upload-images.blade.php`), endpoint `POST /upload/image` (one image per request, `ImageUploadController` + `StoreUploadedImageRequest`). JS in `resources/js/Images/`: `ImageProcessor.js` (decode, thumbnail, scaled copy; size maths), `UploadQueue.js` (browser-free queue logic: concurrency, retry, duplicates, login pause), `UploadChecks.js` (tag rules, size/type pre-check, CSRF token from HTML), `BatchCopies.js` (identical files inside one batch), `UploadPage.js` (Alpine glue). Parallel requests come from `UPLOAD_CONCURRENCY` in `.env` via `config/upload.php` (default 3, at least 1, no maximum). Details: `.claude/notes/04-upload-new-structure.md`.
- Gotchas: the old `simple-modal` component teleports into the first `body div.fixed`, so overlays on the upload page use an inline `style="position: fixed"`, never the class `fixed`. Tailwind scans only Blade files, not `resources/js`: a class used only in a JS string must also appear in a Blade file.
- `routes/`: `web.php` (+ `upload.php`, `images.php`, `auth.php`); scheduler in `routes/console.php` (force-deletes images soft-deleted over 1 day ago, checked hourly).
- `app/Console/Commands/` — `MakeUser`, `UpdateImages` (one-off storage migration).

## Data model (database/migrations)
`images` (uuid pk, owner, category, `image_hash` = visual hash of the thumbnail (nullable; old images have none), `original_sha256` (nullable), soft deletes) · `image_categories` (one per image) · `albums` + `album_images` · `tags` (global, unique name) + `image_tags` (pivot has `added_by`) · `traits` (typed custom fields per user) + `image_traits`.
Sharing (M2): only albums are shareable. `album_shares` holds one role per person and album (viewer, contributor, manager); the owner is `albums.owner_id`. `AlbumRole` maps to `AlbumAbility`; `ImageAccess` answers role/ability and `AlbumService` checks the ability on every album action (no access = 404, no right = refusal). `Image::visibleTo` = own images + images in albums I own or am shared into. Categories and traits are owner-private. Tags are global lowercase labels (3-50 chars, no spaces, shown capitalised); only the image owner adds or removes them. Leaving, removal or demotion to viewer takes that person's images out of the album.
Duplicate check (M3): only against the caller's own non-deleted images that have the hash; Exact = SHA-256 of the received original, Confidence = share of equal positions of the 256-bit hash (default 95%, 50 to 100). Old images are never matched. The old staging tables (`uploads`, `image_uploads`, `upload_errors`) were dropped by a migration.

## Storage
All files are encrypted with `Crypt` and stored on the `local` disk, path split by first 4 uuid chars: `images/a/b/c/d/<sha1(uuid)>` (webp, scaled to 1920x1080 max), `.thumbnail` sibling, `originalImages/...` (original bytes). The `.thumbnail` file is the browser's 256px webp. Upload writes the three files itself and removes them again if anything fails.

## Verification status
M0 baseline exists on branch `untangle`: Breeze tests (updated) plus feature tests for image file access and delete. The 6 skipped tests are Breeze features that are disabled on purpose (registration, password reset). M1 added owner-only access tests, tag search, Unsorted filter, upload tamper checks and a page-render smoke test. M2 added role tests, screen tests and migration tests. M3 added endpoint, hash, duplicate, migration and page tests plus Node tests (`npm run test:js`: size maths, queue, modal). The M3 review round 1 added picker, dimension, broken-thumbnail, id-race and pre-check tests. Current state: 165 PHP tests pass, 6 skipped for disabled Breeze features; 31 Node tests pass. Livewire modals are only partly covered by tests. Claude checked the upload page, the collection grids and the modals in headless Chrome (puppeteer-core, driven from the session scratchpad, not part of the repo) against the test stack; the owner ran 14 and 120 real photos through the page. Not checked: Firefox, Safari, phones, light mode, 300 images at once, the real scheduler, Reverb with real clients. Known and unchanged: the home page `/` logs `Cannot redefine property: $persist` (Alpine starts twice there).

## Conventions
Planning rules (agreed 2026-12-18, also in the `build-iterative` skill): before building, list the choices the plan does not pin down with a recommendation and ask once; describe or sketch anything the owner will see before building it; name additions that are not in the plan and build them only if the owner says so; record guesses in the plan's "Unknowns and guesses" section; end every demo with the open decisions and guesses.
Follow the user's global rules: say how work is verified before building it; report what passed/failed/not checked; names include units; prefer the simple version.

## Running the project (test stack, verified 2026-12-17)
Docker Desktop must be running. From the repo root (Git Bash or any shell):
`docker compose up -d --no-deps pgsql redis laravel.test` then
`docker compose exec -T -u sail laravel.test php artisan test` (one suite at a time). JavaScript logic tests: `npm run test:js` on the host. After changing `resources/js` or Blade classes, rebuild the assets the test stack serves: `docker compose exec -T -u sail laravel.test sh -c 'cd /var/www/html && npx vite build'`. Photos for experiments live in `.claude/Images` (git-excluded, read in place only, never copied or committed).
`.env` (git-ignored) sets `COMPOSE_PROJECT_NAME=imagemanager-untangle` so this stack has its own volumes and never touches the owner's real data (stopped `imagedb_*` containers/volumes in WSL). In Git Bash prefix commands that contain `/tmp/...` paths with `MSYS_NO_PATHCONV=1`. Active plan: `.claude/Plan-Sharing.md`. Work branch: `untangle`.
