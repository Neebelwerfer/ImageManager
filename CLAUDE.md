# ImageManager

Self-hosted, multi-user image library: upload, tag, categorise, group into albums, search, share.
Owner works solo and is prone to scope creep (started sharing before the basics were solid).
**Rule for this repo: finish and verify the fundamentals before touching sharing or new features.**
See `.claude/decisions.md` for decisions, open questions and the known-issues list, and `.claude/notes/` for detailed research (01 domain/data/storage/upload flow, 02 UI pages and controls). This is research only so far: nothing has been run or changed in the app code.

## Stack
Laravel 11 (PHP 8.2+), Livewire 3 + Volt, wire-elements/modal, Tailwind, Vite. Breeze auth (register/reset routes are commented out; users made via `php artisan` `MakeUser` command).
Postgres (jsonb used), Redis queue, Reverb websockets, Meilisearch (Scout installed but no model uses `Searchable` yet).
Dev environment: Laravel Sail (`docker-compose.yml`) / `.devcontainer`. Intervention Image (gd + imagick), `sapientpro/image-comparator` for perceptual-hash duplicate detection.

## Layout
- `app/Services/` — domain logic (Image, Category, Album, Tag, Trait). Registered as singletons in `ImageProvider`.
- `app/Livewire/` — UI. `Collection/*` = browsing, `Manage/*` = CRUD pages, `Modal/*` = wire-elements modals, `Upload*` = upload flow.
- `app/Jobs/Upload/` — upload pipeline: `ProcessUpload` -> `CheckUploadForDuplicates` (chained) -> user resolves in UI -> `ProcessMultipleImages` writes final Image rows + files. `CleanupUpload` cancels.
- `routes/`: `web.php` (+ `upload.php`, `images.php`, `auth.php`); scheduler in `routes/console.php` (hard-deletes soft-deleted images every 10 min, prunes stale uploads).
- `app/Console/Commands/` — `MakeUser`, `UpdateImages` (one-off storage migration).

## Data model (database/migrations)
`images` (uuid pk, owner, category, perceptual hash, soft deletes) · `image_categories` (one per image) · `albums` + `album_images` · `tags` (global, unique name) + `image_tags` (pivot has `personal`) · `traits` (typed custom fields per user) + `image_traits`.
Sharing: the old per-image model (`shared_images`, `shared_source`, `shared_image` FKs, `is_shared` flags) was dropped in M1 (migration `2026_12_17_000001`). Only `shared_collections` remains, unused until M2 rebuilds album sharing. Until then every image, album, category and trait is owner-only (`Image::ownedBy/visibleTo`, `Album::owned`, 404 for others).
Upload staging: `uploads` (ulid), `image_uploads`, `upload_errors`.

## Storage
All files are encrypted with `Crypt` and stored on the `local` disk, path split by first 4 uuid chars: `images/a/b/c/d/<sha1(uuid)>` (webp, scaled to 1920x1080 max), `.thumbnail` sibling, `originalImages/...` (original bytes), `temp/` during upload.

## Verification status
M0 baseline exists on branch `untangle`: Breeze tests (updated) plus feature tests for image file access, upload finalise and delete. Skipped tests name the known bug they wait for (see `.claude/decisions.md`). M1 added owner-only access tests, tag search, Unsorted filter, upload tamper checks and a page-render smoke test (60 pass). Livewire modals are only partly covered.

## Conventions
Follow the user's global rules: say how work is verified before building it; report what passed/failed/not checked; names include units; prefer the simple version.

## Running the project (test stack, verified 2026-12-17)
Docker Desktop must be running. From the repo root (Git Bash or any shell):
`docker compose up -d --no-deps pgsql redis laravel.test` then
`docker compose exec -T -u sail laravel.test php artisan test`.
`.env` (git-ignored) sets `COMPOSE_PROJECT_NAME=imagemanager-untangle` so this stack has its own volumes and never touches the owner's real data (stopped `imagedb_*` containers/volumes in WSL). In Git Bash prefix commands that contain `/tmp/...` paths with `MSYS_NO_PATHCONV=1`. Active plan: `.claude/Plan-Sharing.md`. Work branch: `untangle`.
