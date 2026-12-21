# Upload: the structure BEFORE M3 (history; removed in M3 T3.7 on 2026-12-22, see `04-upload-new-structure.md` for what exists now)

> Everything described below was deleted. Kept as a record of why M3 was done; file names and routes here no longer exist.

(Originally: read 2026-12-19, branch `untangle` @ 6979a43)

Purpose: shared picture of how upload works today, so the M3 design can be talked through before any building. Read-only research; nothing here changes code.

## The flow in one picture

```
BROWSER (Alpine `upload`, resources/js/Images/Upload.js)          SERVER
------------------------------------------------------------------------------------------
1 pick files (input, accept="image/*")
2 POST media/upload/start ----------------------------------->  UploadController::uploadStart
                                                                 creates `uploads` row (ulid)
                          <--- ulid in a response HEADER
3 POST media/upload (ulid header, 20 files per request,
  sent one request after another, one big progress bar) ------>  UploadController::uploadImages
                                                                 per file (via Concurrency::run,
                                                                 inside ONE DB transaction):
                                                                   - hash the original (16x16, PHP)
                                                                   - read dimensions, size
                                                                   - 256px webp thumbnail (Imagick)
                                                                   - write encrypted original and
                                                                     thumbnail to temp/<uuid>[.thumbnail]
                                                                   - insert `image_uploads` row
4 POST media/upload/complete -------------------------------->  dispatches a job CHAIN on Redis:
                                                                   ProcessUpload
                                                                   -> CheckUploadForDuplicates
                          <--- review-page url in a HEADER
5 Livewire navigates to upload/{ulid}  (ProcessMultiple)
                                                                 ProcessUpload: broadcasts newUpload,
                                                                   deletes images that are >=99% like
                                                                   another image in the same batch
                                                                 CheckUploadForDuplicates: compares each
                                                                   hash with ALL of the user's images
                                                                   (>95%), stores matches in
                                                                   image_uploads.duplicates, sets
                                                                   upload state `waiting`, broadcasts
                                                                   stateUpdated over Reverb
6 REVIEW PAGE (Livewire ProcessMultiple + ProcessImage, Alpine multiselect)
  - cards show the ORIGINAL via GET temp/{uuid} (full size)
  - red border = duplicates, orange = edited but not saved
  - edit one image (category, tags, albums) or a multiselection
  - Save writes the metadata JSON to image_uploads.data
  - Finalize refuses while any image is red or orange
7 Finalize -------------------------------------------------->  ProcessMultipleImages job (queue)
                                                                 per image, own DB transaction:
                                                                   - create `images` row
                                                                   - category / traits / tags / albums
                                                                     through the services (ownership and
                                                                     rules checked here)
                                                                   - decrypt original, scale to max
                                                                     1920x1080 (or 1080x1920), webp (GD)
                                                                   - write images/a/b/c/d/<sha1> encrypted
                                                                   - move thumbnail next to it
                                                                   - move original to originalImages/...
                                                                   - delete the image_uploads row
                                                                 on error: rollback, delete files, write
                                                                 `upload_errors` row, go on with the rest
                                                                 whole upload state -> done, or back to
                                                                 `waiting` if any image failed
8 Reverb pushes state changes; page shows DONE / processing spinner
```

Clean-up: cancel button -> `CleanupUpload` job. Scheduler prunes `uploads` and `image_uploads` older than 30 minutes (every 15 min / daily), by `created_at`.

## Pieces, by kind

| Kind | What | Where |
|---|---|---|
| Browser JS | file input, 20-per-request chunking, one progress bar, leave-page confirm, cancel | `resources/js/Images/Upload.js`, `livewire/upload.blade.php` |
| Controller | start, upload files, complete, cancel (4 routes, all `auth`) | `app/Http/Controllers/UploadController.php`, `routes/upload.php` |
| Jobs | `ProcessUpload`, `CheckUploadForDuplicates`, `ProcessMultipleImages`, `CleanupUpload` | `app/Jobs/Upload/` |
| Staging tables | `uploads` (ulid, state), `image_uploads` (uuid, hash, extension, `duplicates` json, `data` json), `upload_errors` | models `Upload`, `ImageUpload`, `Upload\UploadErrors` |
| Review UI | page `ProcessMultiple` (375 lines), per-image `ProcessImage`, three blades, Alpine `multiSelect` and `manageImages`, modals `Modal/Upload/*` (category/album picker, trait, relations) | `app/Livewire/Upload/`, `resources/views/livewire/upload/` |
| Realtime | Reverb private channel `upload.{userId}`; events `newUpload`, `stateUpdated`, `uploadDeleted` | `Upload` model, jobs, `routes/channels.php` |
| Shared logic | hash (`createImageHash`), duplicate compare (`compareHashes`, per-user cache), `storeImageAndThumbnail`, add tag/trait, `TagService`, `CategoryService`, `AlbumService` | `app/Services/` |

## What the finalise step guarantees (must survive any redesign)

1. The image row, its files and its relations are created together per image; a failure removes the files and leaves the other images alone.
2. Category and traits must belong to the uploader (`findOrFail` on owned scope).
3. Tags go through `TagService::getOrCreate` (lowercase, 3-50 chars, no spaces) and are added only by the image owner.
4. Albums go through `AlbumService::addImage` (the album role must allow adding; only own images).
5. Stored: scaled webp (max 1920x1080 / 1080x1920), thumbnail, original; all encrypted with `Crypt`, path split by the first 4 uuid characters, name = sha1(uuid).
6. Row fields: uuid, owner, width, height, image_hash, format (file extension).
7. The user's cached hash list (`image-hashes.user-{id}`) is cleared after finalising.

## Things in the current code worth knowing (for the design talk)

- **No validation on the file itself.** `accept="image/*"` is browser-only. The server takes the client's file extension as the format, with no size, type or count limit.
- **The server does the heavy work twice:** at arrival (hash, thumbnail, dimensions, encrypt original) and at finalise (decrypt, scale, encrypt again). Between them the original sits encrypted in `temp/`.
- **Cards show the full-size original** (`temp/{uuid}`), not the thumbnail the server already made.
- **State lives in four places:** `uploads.state`, `image_uploads.data/duplicates`, Livewire component arrays (`images`, `imagesSnapshot`, `selectedImages`), and Alpine. Reverb keeps them in sync.
- **Edits are saved to the server twice** (Save per image, then Finalize reads them back), which is why orange/red blocking exists.
- **Known bugs here** (issue numbers in `decisions.md`): in-batch duplicate removal does not skip the image (`continue` in the inner loop); a second upload behind a running duplicate scan is dropped (`ShouldBeUnique` by user); the 30-minute prune counts from creation, not last activity; `ProcessMultipleImages` reads `$image->owner_id` after the loop (undefined for an empty upload); the old `traits` field is never filled by the review page (always `[]`).

## Questions the new design has to answer (we go through these together)

1. Is there any server-side staging left, or does one request per image create the final image directly?
2. What does one request carry (original, scaled copy, thumbnail, hash, dimensions, tags, albums, category) and how is it validated?
3. How are retries made safe (same image sent twice)?
4. Where do duplicates get decided, and what does the user choose when one is found?
5. What happens to the review page (selection, multiselect edit) now that it lives entirely in the browser?
6. What is removed (tables, jobs, Reverb events, prune, Livewire review components) and in what order?
