# Domain, models and storage (research notes, 2026-12-17; read from code, nothing run)

## Concepts
- **Image** (uuid pk, soft delete): owner, width/height, perceptual hash string, format, optional single **category**, many **tags**, many **albums**, many **trait values**.
- **Category**: per-user, exactly one per image (`images.category_id`). **Album**: per-user, many-to-many (`album_images`, records `added_by`).
- **Tag**: GLOBAL (unique name, not per user), name normalised with `Str::apa(trim)`. Pivot `image_tags.personal` = tag only meaningful to the adder; `added_by`. `Tags` is `Prunable` (orphan tags removed by `model:prune`).
- **Trait**: per-user typed custom field (integer/float/text/boolean/date; enum `TraitTypes` also lists time/datetime which the DB enum does NOT allow). Has min/max/default. `image_traits` holds value per (image, trait, owner), unique on that triple. `ImageTraitDTO` (Livewire Wireable) wraps one while editing; `SearchTraitDTO` unused in practice (trait search UI is commented out).
- **User**: Breeze + `is_admin`. `LoginActivity` records failed/successful logins (pruned after 30 days). Users are created by admin UI (`Admin\Users`) or `php artisan user:make`; public register is disabled.

## Tables (database/migrations)
users, cache, jobs (stock) · albums, image_categories, images, traits, image_traits, tags, album_images, image_tags · login_activity · shared_collections, shared_images, shared_source (+ `is_shared` on images/albums/categories, + `shared_image` FK on image_tags/album_images/image_traits) · uploads (ulid), image_uploads (uuid, jsonb `duplicates`, jsonb `data`), upload_errors.
`image_uploads.data` JSON shape: `{category:int|null, tags:{name:personal}, traits:{trait_id:value}, albums:[id], dimensions:{width,height}}`.

## Model scopes and helpers
`Image::owned/shared/ownedOrShared($userId)`, same trio on `Album` and `ImageCategory` (shared via `shared_collections` where type matches). `OwnerOnly` global scope exists but is applied nowhere. `Image::getImagePath/getThumbnailPath/getOriginalImagePath` build `images/a/b/c/d/<sha1(uuid)>[.thumbnail]` (first 4 chars of uuid = directory levels). `Image::deleting` hook deletes the 3 files (today on force delete only; the hash-cache clear it also did was removed in the M3 review, nothing read that cache any more). Scheduler force-deletes soft-deleted images every 10 min (so "soft delete" is effectively a 10 min undo window with no UI for it).
`Tags::sortTags(query, "a b -c")`: space separated; token containing `-` anywhere is negative (so hyphenated tags are misparsed); LIKE %x% match; positives OR-ed together (not AND). When there are no positive tags it runs `orWhereDoesntHave('tags')` at top level, which likely leaks untagged images from other users (unverified).

## Storage and processing
- Everything is `Crypt`-encrypted on disk (`local` disk, `storage/app`). Decryption on every request; thumbnails additionally cached decrypted in the cache store for 1h.
- (Old pipeline, removed in M3; `storage/app/temp` is unused since then, see `04-upload-new-structure.md`.) Upload lands in `temp/<imageUploadUuid>` (encrypted original) + `temp/<uuid>.thumbnail` (256px webp). On finalise: original moved to `originalImages/...`, scaled webp (max 1920x1080 / 1080x1920) written to `images/...`, thumbnail moved alongside.
- Duplicate detection: `sapientpro/image-comparator` 16x16 hash -> binary string; `compareHashes` threshold 95 against a per-user cached list (1h) of own+shared images (O(n) per upload image). Intra-upload dedupe in `ProcessUpload` uses threshold 99 (its `continue` is inside the inner loop, so it does not skip the image; duplicates are deleted but the hash is still added).

## Upload state machine
`Upload.state`: uploading -> waiting -> processing -> done (back to waiting on error). `ImageUpload.state`: waiting -> foundDuplicates | processing -> done | error.
Flow: browser `POST media/upload/start` (ulid returned in a response HEADER) -> chunks of 20 files `POST media/upload` with `ulid` header (XHR with progress) -> `POST media/upload/complete` -> chain `ProcessUpload` (+ `CheckUploadForDuplicates`) -> state `waiting`, UI at `upload/{ulid}` lets user edit metadata per image, resolve duplicates, then `finalizeUpload` -> `ProcessMultipleImages` (one DB transaction per image; failures recorded in `upload_errors`, upload goes back to `waiting`).
Stale uploads/image_uploads are pruned after 30 min (`created_at`, not last activity: a long editing session can lose its files).
Realtime (history; Reverb and the whole upload pipeline were removed in M3 and M11): Reverb. `Broadcast::on('upload.{userId}')` is an unauthenticated PUBLIC channel carrying ulid/state (channels.php only authorises `App.Models.User.{id}`).

## Sharing (frozen; documented only so it can be removed or finished deliberately)
Share image / album / category to another user by email with level view|edit. Category share runs a queued job that creates `shared_images` rows per image and `shared_source` rows saying why it is shared (image/category/album) so un-sharing one source does not remove another. Album sharing creates only a `shared_collections` row (image fan-out is commented out). Sharing also gives the recipient default values for ALL their traits on each shared image. Shared tags/albums/traits reference `shared_image`. Half implemented; `StopSharingCategory`, `SharedWithList` and `SharedDetails` modals exist. `User::shared_resources()` points at a non-existent `SharedResources` model.

## UPDATE after merging UpdateEditingUploadedImages (main @ 7a1dc8e)
The upload section above describes the OLD flow. Now:
- `image_uploads.state` column and the `ImageUploadStates` enum are gone (enum file deleted but still imported in `CheckUploadForDuplicates`, `ProcessMultipleImages`, `ProcessMultiple`, `ImageUpload` where `setState(ImageUploadStates)` has a dead signature). Duplicates are now just "`duplicates` json is non-null". A finished image's `ImageUpload` row is deleted instead of marked done.
- `image_uploads.data` JSON shape changed: `category` is `[]` or `{id,name}`, `tags` is `{id:{name,personal}}`, `albums` is `{id:{...}}`, plus `size`. `ProcessMultipleImages` was updated to match.
- `compareHashes` no longer caches the per-user hash list.
- `ProcessMultiple` Livewire page grew to ~370 lines (per-image save/discard, save all, multi-select category/album via `CollectionSelection` modal, delete duplicates/images). Own Alpine modal system (`js/Images/Modal.js`, `ModalManagement.js`, `components/simple-modal`, `components/modal/add-tag`) now coexists with wire-elements/modal: two modal systems.
- `DuplicateImages` and `TempImage` Livewire components removed (`components/upload/show-duplicates` replaces the former).
- Known issues 15/16 in decisions.md still apply; re-verify the rest against this code before relying on line-level details.
