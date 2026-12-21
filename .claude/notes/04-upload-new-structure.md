# Upload: the new structure (design agreed in the M3 interview, 2026-12-19; duplicates revised 2026-12-21)

Compare with `03-upload-current-structure.md`. Nothing here is built yet. The plan (`Plan-Sharing.md`, U13-U16 and Contract) is the authority where this file differs.

## The flow in one picture

```
BROWSER (one Alpine page, replaces /upload and /upload/{ulid})        SERVER
---------------------------------------------------------------------------------------
ADD images (click or drop, any number)
  per image, one at a time:
    decode (upright) -> 256px webp thumbnail (stepwise halving)
    - cannot decode -> red card "This file type is not supported", never uploaded
  card = thumbnail from the browser, library look (256x300, <x-grid>)

EDIT (select one or many; ONE toolbar for both)
  Set category / Add tag / Add to album / Remove  -> existing modals, values kept in the page
SETTING next to Upload:  Duplicate check = Off | Exact | Confidence [95]%   (default Confidence 95)

UPLOAD click -> list locks (no add or remove)
  queue, 3 requests at once by default (UPLOAD_CONCURRENCY), one image per request:
    make the scaled webp copy (max 1920x1080 or 1080x1920), then send
    POST media/upload (multipart): original, scaled, thumbnail, id (UUID v4 made by the browser),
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
                  <---------- 200 (also when this user's id already exists = retry safe)
                              or 409 duplicate, or a refusal with a reason
  card: progress bar while sending; green = done; red + reason + Retry = failed;
        yellow = "Looks like <image>" with Skip / Upload anyway (resends with force); "Skip all duplicates"
  leaving the page while images are unsent -> browser warning; unsent images are lost, sent stay
END: summary "10 uploaded, 1 failed, 2 duplicates skipped", link to Images
```

## What the server checks per request (no pixel decoding of the full image, so a small server is enough)
- Logged in; the id is a well-formed UUID v4; an id that exists and is yours = already done; an id that exists and is someone else's = generic refusal; the existence check includes soft-deleted images.
- File type read from the bytes, never from name or browser claim: original = known image type; scaled and thumbnail = webp.
- Size caps: original 40 MB, scaled 8 MB, thumbnail 512 KB.
- Width, height and format are read from the files. Scaled fits 1920x1080 (or 1080x1920); thumbnail within 256.
- Metadata through the existing rules: category and traits must be the user's, tags through `TagService` (3-50 chars, lowercase, no spaces), albums through `AlbumService` (role must allow adding; own images only).
- Duplicate check from `dup_mode` and `dup_percent`; the server computes every hash itself (the browser sends none).
- Not checked: that the scaled copy really comes from the original (accepted: only the owner sees it).

## Stored result (as today, plus two columns)
`images` row (uuid, owner, width, height, format, `image_hash` from the thumbnail, new nullable `original_sha256`), `images/a/b/c/d/<sha1(uuid)>` (scaled webp), `.thumbnail` sibling (now the browser's thumbnail), `originalImages/...` (original bytes), all encrypted with `Crypt`; the user's hash cache is cleared. A migration makes `image_hash` nullable and clears the old values (made by another function from full-size originals).

## Kept, changed, removed

| | Kept | Changed | Removed |
|---|---|---|---|
| Server | `ImageService` storage helpers, `TagService`, `CategoryService`, `AlbumService`, image file routes and access rules | new `media/upload` (one image, with the duplicate check); new clean hash function | `UploadController` start/complete/cancel, 4 jobs, `ImageProcessed` and `FoundDuplicates` events, `Upload`/`ImageUpload`/`UploadErrors` models and tables, `UploadStates`, prune schedule for uploads, `upload.*` channel |
| Browser | existing tag, album and category modals, multiselect behaviour, `<x-grid>` | `Upload.js` is replaced by processing + queue modules | Livewire `ProcessMultiple` and `ProcessImage`, 3 blades, `upload-image-card` |
| Behaviour | image rules, duplicate threshold default 95 | duplicates are caught by the server during the upload, with Skip / Upload anyway; edits happen before upload, not saved to the server twice | the orange "edited" state, Save / Save All / Discard, per-image editor with Previous / Next, the pre-upload duplicate review |

## Risks we know about (see the plan's Concerns for the full list)
1. The hash is measured only on 28 JPEGs from one phone; crops, other formats and Safari are untested; margins are thin (copies at least 95.7, closest look-alike 93.4), so the percentage stays editable.
2. Browser thumbnails may differ from today's server thumbnails (colour, sharpness, 9 KB vs 58 KB); to be looked at in T3.3.
3. Big batches: memory and freezing; mitigated by processing one image at a time.
4. HEIC/RAW refused for now.
5. Nobody has tested this in a browser yet; browser code has no automated tests except pure logic.
6. A duplicate's files are sent before the server refuses it (accepted; a pre-announce step could be added later).
