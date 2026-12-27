# Upload: the structure now (designed in the M3 interview 2026-12-19, duplicates revised 2026-12-21, built and the old pipeline removed 2026-12-22)

This is what exists. `03-upload-current-structure.md` describes the pipeline it replaced. The plan (`Plan-Sharing.md`, U13-U16 and Contract) is the authority where this file differs.

**Files:** page `app/Livewire/UploadImages.php` + `resources/views/livewire/upload-images.blade.php`; JS `resources/js/Images/{ImageProcessor,UploadQueue,UploadChecks,BatchCopies,UploadPage}.js`; picker `app/Livewire/Modal/Upload/CollectionSelection.php` + its view; server `app/Http/Controllers/ImageUploadController.php`, `app/Http/Requests/StoreUploadedImageRequest.php`, `app/Services/{ImageUploadService,DuplicateFinder,ImageHasher}.php`, `app/Support/{UploadLimits,UploadedImageData}.php`, `app/Support/Enums/DuplicateMode.php`, `config/upload.php`; tests `tests/Feature/{UploadImageEndpointTest,UploadPageTest,UploadCollectionSelectionTest,UploadConfigTest,ImageDuplicateHashesMigrationTest,DropOldUploadTablesMigrationTest}.php`, `tests/Unit/ImageHasherTest.php`, `tests/Js/*.test.js`.

**Differences from the first design, all agreed:** the URL is `POST upload/image` (not `media/upload`); the 409 answer also carries `matches`, every hit best first, not capped; there is no edit mode, the page selects on click; the duplicate card opens a review modal with thumbnails of every match; Upload settings sit behind a cogwheel on the Upload button.

## The flow in one picture

```
BROWSER (one Alpine page, replaces /upload and /upload/{ulid})        SERVER
---------------------------------------------------------------------------------------
ADD images (click "Add images", any number; there is no drop area)
  per file, before decoding: over 60 MB (40 MB before M15) -> red card "This file is larger than 60 MB"; a known type that
    is not allowed -> red card "This file type is not supported" (an empty type is left to the decoder)
  byte-identical to a file already in the list (only files of equal size are hashed, SHA-256 in the
    browser) -> grey "Identical to another image in this batch", never sent
  per image, two at a time:
    decode (upright) -> 256px webp thumbnail (stepwise halving)
    - cannot decode -> red card "This file type is not supported", never uploaded
  card = thumbnail from the browser, library size (256x300) in the page's own flex list (not <x-grid>)

EDIT (click cards to select one or many; ONE bar for both)
  Set category / Add album -> the category/album picker (sorted by name, 12 per page with Prev/Next,
    Create opens a small modal; the new entry is selected at once)
  Add tag -> an inline tag modal on the page; Remove -> drops the cards; values are kept in the page
SETTING next to Upload:  Duplicate check = Off | Exact | Confidence [95]%   (default Confidence 95)

UPLOAD click -> list locks (no add or remove)
  queue, a size budget since M15 (UPLOAD_BUDGET_POINTS, default 6: small images 3 at once, medium 2, big 1; before M15 `UPLOAD_CONCURRENCY`, 3 requests), one image per request:
    make the scaled webp copy (max 1920x1080 or 1080x1920), then send
    POST upload/image (multipart): original, scaled, thumbnail, id (UUID v4 made by the browser),
                                   category id, tag names, album ids, dup_mode, dup_percent, force
                                                                   ---------->
                                                                    validate (below)
                                                                    ONE transaction, per-user lock:
                                                                      Exact: SHA-256 of the original
                                                                      Confidence: clean 16x16 hash of
                                                                      the received thumbnail
                                                                      compare with the user's images
                                                                      - no match (or force): store the
                                                                        image row, relations, three
                                                                        encrypted files, hashes
                                                                      - match, no force: store NOTHING,
                                                                        answer 409 + best match + all matches + score
                  <---------- 201 created, 200 already_done (this user's id already exists = retry safe),
                              or 409 duplicate, or a refusal with a reason
  card: progress bar while sending; green = done; red + reason = failed, with Retry only where resending
        can help (network error, 5xx, 429; not for a 422 or another refusal);
        yellow = "Possible duplicate (n)" with Review (modal: this upload and a thumbnail of every match),
        Skip and Upload anyway (resends with force); "Skip all duplicates"
  logged out (401/419): the queue pauses; Continue reloads the page in the background for the new CSRF
        token and resumes, or says "Still logged out"
  leaving the page while images are unsent -> browser warning; unsent images are lost, sent stay
END: summary "10 uploaded, 1 failed, 2 duplicates skipped", link to Images
```

## What the server checks per request (no pixel decoding of the full image, so a small server is enough)
- Logged in; the id is a well-formed UUID v4; an id that exists and is yours = already done; an id that exists and is someone else's = generic refusal; the existence check includes soft-deleted images.
- File type read from the bytes, never from name or browser claim: original = known image type; scaled and thumbnail = webp.
- Size caps: original 60 MB (40 MB before M15), scaled 8 MB, thumbnail 512 KB.
- Width, height and format are read from the files. Scaled fits 1920x1080 (or 1080x1920); thumbnail within 256.
- Width and height of the original at most 32767 px (Postgres smallint); the thumbnail must decode (a broken body is a 422, not a 500).
- Metadata through the existing rules: category must be the user's (traits are not part of upload), tags through `TagService` (3-50 chars, lowercase, no spaces), albums through `AlbumService` (role must allow adding; own images only).
- Duplicate check from `dup_mode` and `dup_percent`; the server computes every hash itself (the browser sends none).
- Not checked: that the scaled copy really comes from the original (accepted: only the owner sees it).

## Stored result (as today, plus two columns)
`images` row (uuid, owner, width, height, format, `image_hash` from the thumbnail, new nullable `original_sha256`), `images/a/b/c/d/<sha1(uuid)>` (scaled webp), `.thumbnail` sibling (now the browser's thumbnail), `originalImages/...` (original bytes), (M14: plain files since; they were encrypted with `Crypt` when this note was written). A migration makes `image_hash` nullable and clears the old values (made by another function from full-size originals).

## Kept, changed, removed

| | Kept | Changed | Removed |
|---|---|---|---|
| Server | `TagService`, `CategoryService`, `AlbumService`, image file routes and access rules | new `upload/image` (one image, with the duplicate check); new clean hash function (`ImageHasher`); the dead `ImageService` storage/hash helpers were removed too | `UploadController` start/complete/cancel, 4 jobs, `ImageProcessed` and `FoundDuplicates` events, `Upload`/`ImageUpload`/`UploadErrors` models and tables, `UploadStates`, prune schedule for uploads, `upload.*` channel |
| Browser | the category/album picker modal (now sorted, paged, with Create) | `Upload.js` is replaced by processing + queue modules; cards sit in the page's own flex list and tags use an inline modal (not `<x-grid>` or the old tag modal) | Livewire `ProcessMultiple` and `ProcessImage`, 3 blades, `upload-image-card` |
| Behaviour | image rules, duplicate threshold default 95 | duplicates are caught by the server during the upload, with Skip / Upload anyway; edits happen before upload, not saved to the server twice | the orange "edited" state, Save / Save All / Discard, per-image editor with Previous / Next, the pre-upload duplicate review |

(The Removed column was carried out in T3.7.)

## Risks we know about (see the plan's Concerns for the full list)
1. The hash is measured only on 28 JPEGs from one phone; crops, other formats and Safari are untested; margins are thin (copies at least 95.7, closest look-alike 93.4), so the percentage stays editable.
2. Browser thumbnails may differ from today's server thumbnails (colour, sharpness, 9 KB vs 58 KB); to be looked at in T3.3.
3. Big batches: memory and freezing; mitigated by processing one image at a time.
4. HEIC/RAW refused for now.
5. Browser code is tested only as pure logic (Node) plus manual runs: Claude drove the page in headless Chrome and the owner ran 14 and 120 real photos. Firefox, Safari, phones and light mode are unchecked.
6. A duplicate's files are sent before the server refuses it (accepted; a pre-announce step could be added later).
