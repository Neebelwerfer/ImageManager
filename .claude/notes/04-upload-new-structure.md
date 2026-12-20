# Upload: the new structure (design agreed in the M3 interview, 2026-12-19)

Compare with `03-upload-current-structure.md`. Nothing here is built yet.

## The flow in one picture

```
BROWSER (one Alpine page, replaces /upload and /upload/{ulid})        SERVER
---------------------------------------------------------------------------------------
open page ------------------ GET media/hashes ------------------>  returns uuid + hash of the
                                                                    user's OWN images only
                  <---------- hash list kept in memory

ADD images (click or drop, any number)
  per image, one at a time:
    decode -> hash (256 bits) -> 256px webp thumbnail
    - cannot decode -> red card "This file type is not supported", never uploaded
    - hash like a library image or another image in the list -> yellow card, link to the
      existing image; stays in the list unless removed ("Remove duplicates" button)
  card = thumbnail from the browser, library look (256x300, <x-grid>)

EDIT (select one or many; ONE toolbar for both)
  Set category / Add tag / Add to album / Remove  -> existing modals, values kept in the page

UPLOAD click -> list locks (no add or remove)
  queue, at most 3 requests at once, one image per request:
    make the scaled webp copy (max 1920x1080 or 1080x1920), then send
    POST media/upload (multipart): original, scaled, thumbnail, id (UUID v4 made by the browser),
                                   hash, category id, tag names, album ids   ---------->
                                                                    validate (below), then in ONE
                                                                    transaction: image row, tags,
                                                                    category, albums, three encrypted
                                                                    files; on any error nothing is left
                  <---------- 200 (also when the id was already created by this user = retry safe)
                              or a refusal with a reason
  card: progress bar while sending, green when done, red + reason + Retry when failed
  leaving the page while images are unsent -> browser warning; unsent images are lost, sent stay
END: summary "10 uploaded, 1 failed", link to Images
```

## What the server checks per request (no pixel decoding, so a small server is enough)
- Logged in; the id is a well-formed UUID v4; an id that exists and is yours = already done; an id that exists and is someone else's = generic refusal; the existence check includes soft-deleted images.
- File type read from the bytes, never from name or browser claim: original = known image type; scaled and thumbnail = webp.
- Size caps: original 40 MB, scaled 8 MB, thumbnail 512 KB.
- Width, height and format are read from the files. Scaled fits 1920x1080 (or 1080x1920); thumbnail within 256.
- Hash is exactly 256 characters of 0 and 1.
- Metadata through the existing rules: category and traits must be the user's, tags through `TagService` (3-50 chars, lowercase, no spaces), albums through `AlbumService` (role must allow adding; own images only).
- Not checked: that the scaled copy really comes from the original (accepted: only the owner sees it).

## Stored result (unchanged from today)
`images` row (uuid, owner, width, height, image_hash, format), `images/a/b/c/d/<sha1(uuid)>` (scaled webp), `.thumbnail` sibling, `originalImages/...` (original bytes), all encrypted with `Crypt`; the user's hash cache is cleared.

## Kept, changed, removed

| | Kept | Changed | Removed |
|---|---|---|---|
| Server | `ImageService` storage helpers, `TagService`, `CategoryService`, `AlbumService`, image file routes and access rules | new `media/upload` (one image) and `media/hashes` | `UploadController` start/complete/cancel, 4 jobs, `ImageProcessed` and `FoundDuplicates` events, `Upload`/`ImageUpload`/`UploadErrors` models and tables, `UploadStates`, prune schedule for uploads, `upload.*` channel |
| Browser | existing tag, album and category modals, multiselect behaviour, `<x-grid>` | `Upload.js` is replaced by processing + queue modules | Livewire `ProcessMultiple` and `ProcessImage`, 3 blades, `upload-image-card` |
| Behaviour | duplicate threshold 95, image rules | duplicates are flagged when images are added, not after upload; edits happen before upload, not saved to the server twice | the orange "edited" state, Save / Save All / Discard, per-image editor with Previous / Next |

## Risks we know about (see the plan's Concerns for the full list)
1. Browser hash vs PHP hash may disagree (first experiment, T3.1).
2. Browser output may differ from today's server output (rotation, colours, quality).
3. Big batches: memory and freezing; mitigated by processing one image at a time.
4. HEIC/RAW refused for now.
5. Nobody has tested this in a browser yet; browser code has no automated tests except pure logic.
6. The hash list is fetched when the page opens, so a duplicate uploaded in another tab meanwhile is not seen (accepted: one uploader per page).
