# Plan: private-first ImageManager with album sharing

Depth: medium. Status: **approved. M0 (efafbff), M1 (edbb486), M1.5 (9c3c8c7) and M2 (438abf2) accepted and committed on `untangle`. Final whole-result review done (see decisions.md). M3 (browser-side upload) is interviewed, written below and APPROVED for building by Jakob (2026-12-19). M4 still needs a short interview.**
Owner: Jakob. Branch for the work: `untangle` (local only).

## Goal
ImageManager is a self-hosted image library for a few people. By default every image is private to its owner ("my eyes only"). An owner can share an **album** with another user with a role (viewer, contributor or manager). Tags are plain labels on an image (everyone who can see an image sees its tags; privacy comes from which albums you share), categories and traits stay private to their owner, and seeing an image never copies or hands over private metadata. First the basics (access control, upload, browse, tags, albums, delete) are made correct and tested (M0, M1); then album sharing is rebuilt on a much simpler model (M2). The old per-image sharing code is removed.

## Non-goals and out of bounds
- Not in scope: sharing categories, sharing single images outside an album, sharees adding tags/categories/traits to someone else's image, public links, comments, any other new feature.
- Not touched: login/Breeze auth flow, admin dashboard, upload Alpine JS except where a task says so, the two-modal-system situation (accepted risk C6).
- The owner's WSL database and `.env` are never touched from here. Schema changes only by NEW migrations, guarded (`hasTable`/`hasColumn`) so they tolerate schema drift on the WSL copy.

## Use cases
- **U1 Private by default.** I upload an image; no one else can see it, fetch its file, or find it. Failure: another logged-in user requests `/images/{uuid}`, `/thumbnail/{uuid}` or `/temp/{uuid}` and gets 404.
- **U2 Upload and organise.** I upload 20 images, resolve a duplicate, add tags/category/albums, finalise; they appear in my collection. Failure: one image fails, the rest still finish and the error is shown. Failure: tampered category/album/trait ids (not mine) are rejected for that image only.
- **U3 Tag search.** I search `dog -cat`; I get only my matching images. Failure: a search never returns another user's images, even with only negative terms or empty input.
- **U4 Delete and edit.** Only the owner can delete or edit an image, album, category or trait, from any entry point (action, modal, event). Failure: another user triggering any of them is refused.
- **U5 Share an album (viewer).** I share album "Holiday" with my sister as viewer. She sees it under "Shared with me" with my name and email, opens it, sees the images and all their tags, not my categories or traits. She cannot add, remove, delete, tag or edit anything. She can leave the album. Failure: she requests an image not in an album shared with her and gets 404.
- **U6 Contributor and manager.** A contributor can add images she owns to the album and remove images she added. A manager can also remove anyone's images from the album, rename it, and invite, remove or change the role of participants (including inviting other managers). Only the album owner deletes the album, and the owner cannot be removed or demoted. No role can delete or tag another person's image. Failure: a contributor removes someone else's image, renames the album or changes who it is shared with; a manager deletes the album or removes the owner; anyone attaches an image they do not own.
- **U7 Search scope.** My image search shows my images only; an "Include shared images" toggle adds images from albums shared with me. Failure: images from an album that is no longer shared disappear immediately.
- **U8 Tags on shared images.** Tags are plain labels on an image. Everyone who can see an image sees all its tags and can search by them; only the image owner adds or removes tags. Failure: a sharee sees or finds tags on images outside albums shared with her, or can change tags on my image.
- **U12 Tag entry.** When I press Add next to the tags of my image, a modal opens with one text field; I type and get suggestions from tags on images I can see (mine and those in albums shared with me); a new name creates the tag. Failure: suggestions include tags that exist only on images I cannot see.
- **U9 Stop sharing.** I stop sharing; she loses access at once; her images that she had added to my album leave it.
- **U10 Unsorted view.** I can list my images that are in no album (a query, not an album). Images may stay standalone.
- **U11 Aligned views.** Pages and modals look tidy at desktop width: things line up, spacing is consistent, nothing overflows. Phone width is not a goal. Failure: a page has overlapping, clipped or misaligned elements, or a fix changes behaviour.

- **U13 Upload many (M3).** On one page I add many images; the browser decodes each, makes a thumbnail, and shows a card. I select one or many and set category, tags and albums with one toolbar. I click Upload; the browser makes the scaled copy and sends the images, at most 3 at a time, each card showing its own progress, green when done, red when failed. Failure: a file the browser cannot read shows "This file type is not supported" and is never sent; one failed image does not stop the others.
- **U14 Duplicates (M3, changed 2026-12-21).** Duplicates are caught during the upload itself, by the server, with no separate check step. A "Duplicate check" setting next to the Upload button has three modes: Off, Exact (same file bytes, SHA-256) and Confidence (visual match with a percentage field; default Confidence 95; no rotation option). It is sent with every upload request. A match is not stored: its card turns yellow with "Looks like <link to the existing image>" and two buttons, Skip and Upload anyway (resends with a force flag); "Skip all duplicates" handles the rest. Images in the same batch are checked against each other (a per-user lock around compare-and-save). Confidence is meant to catch the same art in a different resolution or quality; it does not catch crops, other aspect ratios or heavy edits. Failure: a match is stored without being flagged, a flagged image is stored, Exact flags a different file, or the check sees another user's image.
- **U15 Retry and interruption (M3).** A failed image shows its reason and a Retry button; retrying never creates a second copy. If I leave the page with unsent images the browser warns me; unsent images are lost, sent ones stay. Failure: a retry after a lost response makes two images; a failure leaves a row or files behind.
- **U16 The server does not trust the browser (M3).** A request with the wrong file type, wrong dimensions, too large a file, a bad hash, someone else's category or album, a rule-breaking tag, or no login is refused and creates nothing. Failure: any such request creates an image or a file.

## Context (code after merge, main @ 7a1dc8e)
Laravel 11 + Livewire 3, Postgres/Redis/Reverb/Meilisearch in Sail. Untested, no runnable baseline yet; only the Breeze tests exist and only `UserFactory`. Old sharing: `shared_images`, `shared_source`, `shared_collections` (type, resource_id), `is_shared` flags, `shared_image` FK columns on image_tags/album_images/image_traits, jobs `ShareCategoryImages`/`StopSharingCategory`, `SharedResourceService`, sharing modals, `ownedOrShared` scopes. Tags are global with a unique name; `image_tags.personal` is per image. Details: `.claude/notes/`, known issues: `.claude/decisions.md`.

## Contract
- **Access function** `ImageAccess` (name may change): `albumRole(User, Album): none|viewer|contributor|manager|owner` and `canSee(User, Image): bool`. Image visible to a user = they own it, OR it is in an album they own, OR it is in an album shared with them. Per-image actions (delete, tag, category, traits, rename) are owner-of-image only. Album actions are checked as abilities that each role maps to (code asks "may this user add images?", not "is this user a contributor?", so finer permissions can be added later without a redesign): viewer = see, leave; contributor = viewer + add own images + remove images they added; manager = contributor + remove anyone's images, rename, invite/remove/change roles; owner = manager + delete the album, cannot be removed or demoted.
- **Scopes**: `Image::ownedBy($user)`, `Image::visibleTo($user)` replace `owned/shared/ownedOrShared`. Used by controllers, Livewire (actions, modal `mount()`, event listeners, page `mount()`), queries, jobs.
- **Errors**: unauthorised access to another user's file or record returns 404.
- **Tables (new migrations)**
  - M1: drop `shared_images`, `shared_source`, the `shared_image` columns, `is_shared` columns. Keep `image_tags.personal` and the album rows of `shared_collections` until M2 converts them.
  - M2: `shared_collections` becomes albums only: delete category rows; add `album_id` (FK albums, cascade) filled from `resource_id`; drop `type`, `resource_id`, `shared_by_user_id`; `level` renamed `role` in {viewer, contributor, manager} (old view -> viewer, old edit -> contributor); unique (album_id, shared_with_user_id). `tags` stay global: names stored lowercase and unique (tags differing only by case are merged); the `image_tags.personal` column is dropped (nothing will read it).
  - Tag data conversion: lowercase and merge tags that differ only by case (repoint their `image_tags` rows, skip duplicates); drop `image_tags.personal`. No per-user split. Sharee-added tags and traits were already deleted by the M1 migration. Existing individual-image shares are dropped (accepted).
- **Search**: terms match part of a tag name (partial), case-insensitive; `-term` excludes tags whose name contains the term; several positive terms = any of them. Positive and negative terms match tags on images the viewer can see (own images, plus images in albums shared with them). Traits are never visible to sharees; trait search covers own images only.
- **Sharing rules**: `role` must be viewer|contributor|manager; no sharing with yourself or twice; unknown email shows "User not found" (accepted). A participant's images leave the album when their share ends or they leave (their images stay theirs). Only images you own can be attached to an album. Only the image owner adds or removes tags on an image. Tags are no longer auto-pruned (`Tags::prunable` and its schedule removed).
- **Channels**: `upload.*` and `Image.{uuid}` broadcast channels are authorised (private) or removed. (M3 removes the `upload.*` channel with the old pipeline.)
- **Upload (M3)**, design in `.claude/notes/04-upload-new-structure.md`:
  - No staging on the server. One request per image: `POST media/upload` (multipart: `original`, `scaled`, `thumbnail`, `id`, `category`, `tags`, `albums`, `dup_mode`, `dup_percent`, `force`). There is no hash list endpoint and the browser sends no hash.
  - `id` is a UUID v4 made by the browser and becomes the image uuid. Same id from the same owner (soft-deleted included) = already done, answer success, create nothing. An id that belongs to someone else = generic refusal.
  - Server checks: logged in; file type from bytes (original any known image type; scaled and thumbnail webp); caps original 40 MB, scaled 8 MB, thumbnail 512 KB; width, height, format read from the files; scaled fits 1920x1080 or 1080x1920; thumbnail within 256; category and traits the user's own; tags via `TagService`; albums via `AlbumService`. No pixel decoding. One transaction; on any error no row and no files remain.
  - Stored result is unchanged (image row, scaled webp, thumbnail, original, all encrypted, same paths); the user's hash cache is cleared.
  - Traits are not part of the upload. Not checked: that the scaled copy is made from the original (accepted).
  - Duplicates (changed 2026-12-21): on each upload request the server decides, inside the transaction and after taking a per-user lock (`pg_advisory_xact_lock`), using `dup_mode` (off|exact|confidence) and `dup_percent` (1-100, default 95). Exact: SHA-256 of the received original, computed by the server (`hash_file`) and compared with the user's `images.original_sha256`. Confidence: the server computes the visual hash from the received thumbnail with a clean 16x16 average hash (shrink to 16x16, grey, 1 if above the floor of the mean; no corner blend; a new function in `ImageService`; the old `createImageHash` is no longer used for uploads) and compares it position by position with the user's `images.image_hash`; a match is a score of at least `dup_percent`. The browser computes no hash and no SHA-256. A match without `force=1` stores nothing and answers 409 with `existing` (the closest match's uuid) and `score`, plus `matches`: every match at or above the threshold, best first, each `{uuid, score}`, not capped (changed 2026-12-21 during T3.4; always the caller's own images). Guarded migration: `images.original_sha256` nullable; `images.image_hash` made nullable and ALL old values cleared (they were made by another function from full-size originals and must not be compared), so old images have no duplicate data and are never matched; rebuilding them from stored thumbnails is an optional later command. Measured basis: `.claude/decisions.md` (2026-12-20).
  - Removed in M3: `UploadController` start/complete/cancel, the four upload jobs and two upload events, models `Upload`/`ImageUpload`/`UploadErrors` and their tables, `UploadStates`, the upload prune schedule, the Livewire review components and their views, `Upload.js`, `x-grid.upload-card`.

## Approach (hard-to-reverse decisions)
- Share albums only; access derived at query time, nothing copied. Rejected: per-image share rows with sources.
- Tags are global lowercase labels on images; everyone who can see an image sees its tags; privacy is decided by which albums you share (changed 2026-12-18 by Jakob). Rejected: per-user tags with a visibility flag (needed a flag, a toggle, a conversion and special search rules, and the owner deleting a shared tag made it vanish for both anyway). If private tags on shared images are missed later, a per-use "hide from sharees" flag can be added as a small new column.
- Categories owner-private. Rejected: shareable categories.
- Partial (substring), case-insensitive tag matching, as before but case-insensitive. Rejected: whole-name only (D2, reversed 2026-12-17 by Jakob: typing `lan` must find `landscape`). Privacy does not depend on the match type: a search only ever sees tags the viewer may see.
- Remove old sharing outright via guarded new migrations; git history is the archive. Rejected: parking on a branch.
- Images may be standalone; no forced albums.
- Upload (M3): the browser does the work, the server only validates and stores; no staging. Rejected: keeping staging tables and jobs with a lighter pipeline (the complexity is the problem); server-side conversion fallback for HEIC/RAW (brings back the heavy server path); a JavaScript HEIC decoder (big dependency); server-made ids (a lost response makes retries create copies); saving drafts across a reload (more storage rules than it earns).
- Upload timing (revised 2026-12-21): only the 256px thumbnail at add (cards show it, adding stays fast); the scaled copy one image at a time right before sending (memory). The browser makes no hash. Rejected: everything at add (holds every scaled copy in memory); hashing in the browser (needs a JavaScript hash and a per-browser test run, the server cannot verify it, and it cannot be rebuilt later).
- Duplicates (2026-12-21): caught during the upload by the server, from the files it receives; the visual hash is made by PHP from the thumbnail (measured, see decisions.md). Rejected: a separate Check button and endpoint with thumbnails sent before the upload (a second request type, found too complicated by the owner); automatic flagging on add; hashing in the browser; dropping detection; Exact only; a rotation toggle; the old hash function (corner blend, worse on thumbnails). Cost accepted: a duplicate's files are sent before the server refuses it; a pre-announce step could be added later without changing the compare logic.

## Concerns
- C1 Nothing runnable or tested. -> T0.1, V0.
- C2 WSL data conversion (tag names merged by case, `personal` dropped, individual shares dropped). -> T2.1, V9; owner runs it on a copy of the WSL DB first. Accepted loss: individual-image shares. Owner: Jakob.
- C3 WSL schema may differ from a fresh migrate (upload migration was edited in place). Accepted risk, reduced by guarded migrations. Owner: Jakob.
- C4 Search leaking tags or other users' images. -> T1.5, V3, V8.
- C5 Upload rewrite untested, dead `ImageUploadStates` refs, tampered ids in finalise. -> T0.2, T1.6, V2.
- C6 Two modal systems. Accepted risk, no change.
- C7 Livewire entry points trust client ids (modal mounts, event listeners, public arrays). -> T1.4, V4, V5.
- C8 Public broadcast channels. -> T1.6.
- C9 Tests need real encrypted files and Postgres. -> T0.1.
- C10 (M3) The visual hash must find the same art in other resolutions without false alarms. -> measured in T3.1 (done 2026-12-20, decisions.md): PHP hash of the thumbnail, 0 of 24 copies below 95, closest different pair 93.4; margins are thin, so the percentage stays editable. Not tested: crops, other formats, Safari, large libraries. Owner: Jakob.
- C17 (M3) removed 2026-12-21: the browser no longer computes a SHA-256, so the secure-context problem does not apply.
- C11 (M3) Browser output may differ from today's server output (rotation, colours, quality). -> T3.3 side-by-side check with the owner.
- C12 (M3) Big batches freeze or crash the tab. -> one image at a time, release memory; test a big batch (about 300) in T3.6.
- C13 (M3) The server trusts the browser. -> T3.2 validation and tests, V13.
- C14 (M3) A retry or failure leaves two copies or leftover files. -> browser-made id, one transaction, cleanup, V14.
- C15 (M3) Browser code cannot be tested by me in a browser. -> pure logic tested with Node's test runner; the owner runs the real browser check (V15). Accepted risk.
- C16 (M3) Removing the old pipeline breaks something that still uses it. -> T3.7 reference search, `route:list`, full suite.

## Unknowns and guesses
Places where I picked something you did not decide. `guess` = still mine, tell me to change it; `confirmed` = you decided. Add a line whenever a guess is made.

| Item | My guess | Affects | Status |
|---|---|---|---|
| Tag length | min 3 (from the plan), **max 50 (mine)** | Add tag modal, upload review | guess (max) |
| Old tags that break the rules (e.g. `ok`) | stay usable everywhere; rules apply to new names only | AddTag modal, upload review | guess |
| Tag suggestion count | 8 | tag modal | guess |
| Details modal width | `5xl` (you asked for "a decent amount wider") | Details modal | guess (exact size) |
| Grace period before final delete | 1 day | soft delete | confirmed |
| Purge schedule | checked hourly | scheduler | guess |
| Admin "delete soft-deleted" button | still deletes at once, ignoring the grace period | admin dashboard | guess |
| Who can tell an email has an account | owner and managers (error on unknown email) | People modal | guess (you asked for the failure; the reveal is a side effect) |
| Upload pruning | stale uploads removed after 30 minutes (unchanged) | upload flow, replaced in M3 | guess |
| Back button on the image page | always goes to the Images list | image page | undecided |
| Traits | stay private; keep at all? | traits | open (you, later) |
| Upload size caps (M3) | original 40 MB, scaled 8 MB, thumbnail 512 KB (named constants) | upload endpoint, Sail PHP/web limits | guess |
| Parallel uploads (M3) | default 3 at a time, set by `UPLOAD_CONCURRENCY` in `.env` through `config/upload.php` (at least 1, no upper limit), passed to the page when it renders; tune later | upload queue | guess (Jakob: fine, conservative; env setting asked for 2026-12-21) |
| Images per upload page (M3) | no cap; test about 300, add one only if the tab struggles | upload page | guess |
| Duplicate check scope (M3) | compares with the user's own images that have a hash (new uploads) and with the batch itself; old images are not compared | duplicate check | guess |
| Duplicate check (M3) | during the upload, on the server; setting Off / Exact / Confidence next to Upload; default Confidence 95, editable before every upload; no rotation; crops and other aspect ratios are not caught | upload page, endpoint | confirmed (Jakob 2026-12-21) |
| Upload endpoint details (M3 T3.2) | new URL `POST upload/image` (old routes stay until T3.7); duplicates compare with the caller's own non-deleted images; width/height = the original's upright size (header + EXIF orientation), as today; `dup_percent` accepted 50 to 100; new services stand alone (`ImageHasher`, `DuplicateFinder`, `ImageUploadService`, `UploadLimits`), old `createImageHash` untouched until T3.7; Sail PHP already allows 100M posts; memory use is about 5x the original size (measured 2026-12-21: 40 MB original = about 218 MB peak, because the file is read and encrypted in memory), fine on Sail (no PHP memory limit) but a server with the PHP default of 128M would need a lower original cap or more memory | upload endpoint | confirmed (Jakob 2026-12-21, all five as recommended); memory note is a measurement, decision open for deployment |
| Flagged duplicates are not stored (M3) | a match stores nothing; Upload anyway resends the files. A separate staging table (not a state on `images`) could later hold flagged uploads so Upload anyway needs no resend; cost would be cleanup plus confirm/discard endpoints | duplicate check | confirmed to start refusing (Jakob 2026-12-21); staging table = possible later |
| Old image hashes (M3) | cleared by a migration; no rebuild command for now | duplicate check | confirmed (Jakob 2026-12-21) |
| Unreadable files (M3) | refused with "This file type is not supported"; HEIC/RAW may become their own milestone | upload page | confirmed |
| Download of originals | separate later milestone (originals are kept; no route or button exists today) | image page | confirmed (later) |
| Roles | managers may invite managers; only the owner deletes the album; demotion to viewer removes their images; everyone sees every participant | album roles | confirmed |
| Tag display | first letter capitalised, stored lowercase | all tag views | confirmed |

## Autonomy
Demo and acceptance at each milestone. Stop and ask when: a use case or the contract must change; a task is blocked twice; a check cannot pass; something out of bounds would be touched; a git operation not listed under Permissions is needed.

## Permissions
Exemptions beyond `~/.claude/CLAUDE.md`:
- Create branch `untangle` and commit to it after each accepted milestone (no push, no merge to main without asking).
- Delete files this plan removes: the old sharing models, services, jobs, modals, views, enums, `SharedWithList`, `Support/Shared/*`, and `Tags::prunable`. Nothing else.
- Run `php artisan migrate` and tests only against a throwaway test DB in Sail with its own COMPOSE_PROJECT_NAME, never against the owner's WSL data.
- M3 only, at task T3.7 (not earlier): delete the old upload files listed under Contract "Removed in M3", and add a guarded migration that drops `uploads`, `image_uploads` and `upload_errors`. Nothing else. Commit to `untangle` after each accepted M3 task group (still no push, no merge to `main`).
- M3 only: the owner's real photos for T3.1 are read from a folder the owner names; they are never copied into the repo or committed.

## Model usage
Build in the main session (default model). Reviews use opus ("strongest" = opus, see `~/.claude/CLAUDE.md`): 1 reviewer for M0 and M1, none for M1.5 (visual only; the owner's eye is the check), 2 (breaker + fit) for M2 because access control is security critical; 1 review-fix round per milestone; final whole-result review with 2 agents. The setup is confirmed with the owner before each launch. Per milestone (agreed with Jakob, changeable before it starts): M3: careful (cold review by the default model on the diff only, then breaker and fit reviewers on opus in parallel, then 1 opus agent fixes confirmed findings, 1 review-fix round); M4: to be agreed. Plan review is done (1 agent, 15 findings, all handled).

## Tasks
**M0 Runnable baseline** (C1, C5, C9)
- T0.1 Sail on WSL with its own COMPOSE_PROJECT_NAME; `phpunit.xml` uses pgsql testing DB; add factories (Image, Album, Category, Tag, Trait); helper that writes real encrypted image files to a temp path. Check V0.
- T0.2 Remove dead refs and fix cheap known issues: missing classes, `ImageUploadStates`, broken `manage/images` route and `Manage\Tags`, `Image::traits()`, `removeCategory`, `Album::tags/ImageCategory::tags` keys, `TraitTypes` enum vs DB. Check: app boots, `route:list` works, V0.
- T0.3 Baseline tests for upload->finalise, delete, image fetch. Known-bug tests are written and marked skipped with the issue number until fixed.

**M1 Owner-only and correct** (U1–U4, U10)
- T1.1 Remove old sharing (code, views, buttons, per-image tables/columns per Contract). Check: V1, no references remain (grep).
- T1.2 `ownedBy/visibleTo` scopes (owner-only for now). `ImageAccess` (album levels) moves to T2.2: with owner-only access the scopes are the single rule and a class with one answer would be dead code.
- T1.3 Fix `getImage/getThumbnail/getTempImage` (404 for non-owner) and `canDeleteImage`. Check V1.
- T1.4 Owner checks on every Livewire entry point: actions, modal `mount()` (`EditCollection`, `Details`, `CreateRelationClassification`), `ImageShow::mount/delete`, Manage deletes, `Collection::images`. Check V4.
- T1.5 Rewrite tag search per Contract (partial, case-insensitive, scoped); remove tag pruning. Check V3.
- T1.6 Upload security only: ownership validation of category/album/trait ids in `ProcessMultipleImages`; authorise or remove public channels. Check V2. (Dedupe bug, transaction, prune timing and issue #19 are not fixed here: M3 replaces that code. Pull one forward only if the owner needs it sooner.)
- T1.7 "Unsorted" view. Check V10.

**M1.5 Visual alignment** (U11; after M1 so the pages are final before they are polished, before M2 so the new sharing UI is built on aligned layouts)
- T1.8 Walk every page and modal at desktop width and list the alignment problems (phone layout is out of scope: the app is not built for phones) (spacing, grid and card sizes, button rows, form fields, modal widths, headers). Output: a short list in `.claude/decisions.md`; the owner may strike items.
- T1.9 Fix the listed items with Tailwind class and layout changes only. No new features, no behaviour changes, no new colours or redesign, no JS changes unless an item cannot be fixed otherwise. Where the same layout is repeated on several pages, use one shared component or class instead of per-page tweaks.
- T1.10 Re-walk the same pages; the list is empty or the remaining items are accepted by the owner. Check V11. Full test suite stays green.

**M2 Album sharing** (U5–U9)
- T2.1 Migrations and data conversion per Contract. Check V9.
- T2.2 `ImageAccess` (album roles and abilities)/`visibleTo` with albums; share service with validation; Share modal (invite by email, role, change role, remove); "Shared with me" (owner name+email); leave album; "Include shared images" toggle. Check V5, V6, V7.
- T2.3 Tags on shared images: sharees see and search all tags of images they can see; adding/removing tags stays owner-only. One tag modal (text field with suggestions, reused by the upload flow) (tags on images the user can see; typing a new name creates it; rules: no spaces, 3 to 50 characters (named constants in `TagService`), stored lowercase) replaces the old add-tag modal's name field and its "Personal?" box; the "Personal?" checkbox is removed there (the upload review keeps its old modal until M3, without the checkbox). `TagService::getOrCreate` lowercases. Check V8, V12.
- T2.4 Role actions: contributors add own images and remove images they added; managers remove any image, rename, manage participants; owner-only album delete; remove a participant's images from the album when their share ends or they leave. Check V6.

**M3 Browser-side upload** (U13-U16; C10-C16; interviewed 2026-12-19; written, approved 2026-12-19). Review level: careful. Build style: guided, T3.1, T3.3, T3.4 and T3.5 are done together with Jakob (explain, show options, he decides, then build). Design: `.claude/notes/04-upload-new-structure.md`; current structure: `.claude/notes/03-upload-current-structure.md`. Tasks are re-evaluated as we go.
- T3.1 Hash experiment (together). DONE 2026-12-20, results in `.claude/decisions.md`: the visual hash is made by PHP from the 256px thumbnail (clean average hash), not in the browser; tested with Firefox and Chrome. V16 passed.
- T3.2 Server endpoint. `POST media/upload` (one image) with validation per Contract and the duplicate check (Exact and Confidence, per-user lock, 409 with the existing image's uuid and score, `force`), the clean hash function, the guarded migration (`images.original_sha256` nullable; `images.image_hash` nullable and cleared), one transaction, cleanup on failure, named constants for the caps; raise Sail PHP/web server size limits. Server tests. Check V13, V14, V17.
- T3.3 Image processing in the browser (together). Decode and 256px thumbnail at add (stepwise halving, upright, webp at about 0.8 quality); the scaled copy right before upload; no hash and no SHA-256 in the browser; an unsupported file gives "This file type is not supported". Check: processed samples are accepted by the endpoint; side-by-side look at the output (C11).
- T3.4 Upload queue (together). Default 3 at once (`UPLOAD_CONCURRENCY`, at least 1, no maximum), per-image progress, retry, failures do not stop others, leave-page warning, unsent images lost. Check: Node tests of the queue logic.
- T3.5 The upload page (together). The agreed sketch: add area, selection (Ctrl/Shift), one toolbar for category/tag/album/remove using the existing modals, library-style cards, a "Duplicate check" setting next to Upload (Off / Exact / Confidence with a percentage field, default Confidence 95), yellow duplicate cards with Skip and Upload anyway, "Skip all duplicates", progress, green/red, Retry, summary. Check: real browser run (V15).
- T3.6 Switch over. Point the `upload` route at the new page; run the real browser check with about 300 images. Check V15.
- T3.7 Remove the old path (deletion exemption, see Permissions) and drop the three staging tables with a guarded migration. Check: no references remain, `route:list` works, full suite green (V18).
- T3.8 Docs: `CLAUDE.md`, `decisions.md`, notes, the Unknowns table.
Not in M3: traits in upload, HEIC/RAW support, downloading originals, saving drafts across reloads, resumable single-file uploads, anything on the image page, Images list, sharing rules, login or admin.

**M4 Recently deleted view (FUTURE; not approved for building until it has a short interview)**
Why: soft delete keeps files for `Image::SOFT_DELETE_GRACE_DAYS` (1 day) but nothing in the app can restore an image, so the grace period protects nothing yet.
Idea (Jakob): a "Recently deleted" view listing the owner's soft-deleted images, with restore.
Open questions, to settle before M4 starts:
- Restore only, or also "delete now" per image? Owner: Jakob.
- Show how long each image has left before it is purged? Owner: Jakob.
- Does a restored image return to its albums, tags and category? (The rows stay during the grace period, so it can; confirm and test, including images in shared albums.) Owner: Jakob.
- Only the image owner sees and restores their deleted images (no role may). Proposed, to confirm.
- Fits the same page style as Images/Albums; no new nav concepts beyond one entry.
- Known traps for M4 (from the opus code review): the admin "delete soft-deleted" button ignores the grace period; traits created while an image was deleted have no rows for it (`CreateTrait` skips deleted images), so a restored image needs them backfilled; never add `withTrashed()` to `Image::visibleTo` (file routes rely on the soft-delete scope).

## Verification
- V0 `php artisan test` runs in Sail against a throwaway Postgres DB; baseline green with skipped known-bug tests listed. Fails if the app cannot boot.
- V1 B requests A's `/images`, `/thumbnail`, `/temp` and gets 404; A gets 200 (U1).
- V2 Upload 3 images incl. one duplicate -> review -> finalise; images appear; a forced failure leaves the others done; tampered category/album/trait ids are rejected per image (U2).
- V3 Search `a -b`, only `-b`, empty, odd case; never returns another user's image (U3).
- V4 B cannot delete or edit A's image, album, category or trait via action, modal mount or event; includes opening the edit modal for A's album (U4).
- V5 View share: B sees the album's images, owner name/email, all tags; cannot fetch images outside the album; cannot delete or tag; cannot fire `deleteImage` (U5).
- V6 Roles: viewer cannot add, remove, rename or reshare; contributor adds own images, removes only images she added, cannot remove others' images, rename or reshare; manager removes any image, renames, invites/removes/changes roles, cannot delete the album or remove the owner; nobody attaches an image they do not own or deletes/tags another's image; invalid role, self-share and double share refused (U6).
- V7 Search toggle: off = own only, on = plus shared; unshare removes immediately and removes the participant's images from the album (also when she leaves) (U7, U9).
- V8 Tags on shared images: a sharee sees and finds tags only on images in albums shared with her; after unsharing they vanish from her results; she cannot add or remove tags on my image; names differing only by case are one tag; traits never shown (U8, C4).
- V12 Suggestions: typing a few letters offers tags from my images and images shared with me, never tags that exist only on images I cannot see; a new name creates a lowercase tag (U12).
- V9 Migration: migrate to just before the M2 migrations, seed old-shape data (tags differing only by case, personal flags, category and album share rows, sharee-added tags), run the rest, assert the Contract's conversion rules. Does not cover WSL drift (C3).
- V10 Unsorted view lists only my images in no album (U10).
- V11 Every page and modal listed in T1.8 re-walked at desktop width: no overlap or clipping; `git diff` of M1.5 shows only view/CSS/layout files and no PHP logic; test suite still green (U11). Judged by eye by the owner; not automated.
- V13 (M3) The endpoint refuses, and creates nothing for: no login, a text file named `.jpg`, scaled or thumbnail not webp, over-size files, scaled or thumbnail dimensions too big, a hash that is not 256 zeros and ones, someone else's category or album, a rule-breaking tag (U16).
- V14 (M3) A valid request creates exactly one image with its three files, tags, category and albums; the same id again creates nothing and answers success; another owner's id is refused generically; a deliberate failure leaves no row and no files (U15).
- V15 (M3) Real browser run by the owner with me: about 30 images including an unreadable file (a HEIC if available), a corrupt file and a duplicate; upload; network cut mid-way and Retry; closing the tab warns; then about 300 images for memory. Not automated (U13, U14, U15).
- V16 (M3) DONE 2026-12-20 (decisions.md): server hash of the thumbnail; same photo browser vs server thumbnail min 95.7; same art 0 of 24 below 95; Firefox vs Chrome min 96.5; no false alarm at 95 among 378 pairs (C10).
- V17 (M3) The server stores the SHA-256 and visual hash it computed itself and ignores any client value; Exact flags the same file twice and does not flag a re-scaled copy; Confidence flags a re-scaled copy and not a different photo; a match without `force` stores nothing and answers 409 naming only the caller's own image; with `force` it stores; two look-alike images sent in one batch: the second is flagged (per-user lock); old images without a hash are never matched (U14, U1).
- V18 (M3) After removal: no reference to the removed classes, routes, tables or events; `route:list` works; full suite green (C16). Queue logic passes its Node tests (U13).
- Manual per milestone: owner clicks through upload, browse, album create, tag, share and view as a second user in another browser profile.
- Hidden checks: none (builder is the main session).
- Not checked: Reverb at runtime, large uploads, hash-comparison performance, browser compatibility, the real WSL data.

## Decisions and open questions
- 2026-12-17 Jakob: sharing stays, rebuilt; albums only; metadata belongs to its creator; tags per user with one visibility flag, private by default; categories owner-private; tags not global. Feature branch merged into main (7a1dc8e).
- 2026-12-17 Jakob: tests in Sail on WSL (Postgres); branch `untangle`, local; sharee sees owner name+email; 404 not 403; no forced albums, Unsorted view instead.
- 2026-12-17 Jakob: accepted D1 (contributor, album owner and sharees see contributed images; contributor's images leave when share ends), D2 (whole-name case-insensitive tag matching; REVERSED below), D3 (sharees never see traits), D4 (tag conversion rules, sharee-added metadata dropped), and loss of existing individual-image shares.
- 2026-12-17 Plan review done (1 reviewer, 15 findings, all triaged and merged above).
- 2026-12-17 Jakob: add milestone M1.5 (visual alignment only) between M1 and M2. Scope kept to alignment so it cannot grow into a redesign.
- 2026-12-17 Jakob: tag search must allow partial matching. D2 reversed: partial, case-insensitive. Contract, Approach and T1.5 updated. (Process note: D2 was accepted inside a bundle of four decisions; contract changes that alter existing behaviour are now called out on their own.)
- 2026-12-17 Jakob: M1.5 is desktop only, keeps the existing theme; the "Personal?" -> "Shareable" tag label waits for M2 T2.3 (inverts meaning and default).
- DONE 2026-12-18: M1 migration run on a copy of the WSL DB, no schema drift (see decisions.md). The M2 migration is re-run on the same copy after T2.1; the copy has almost no data, so V9 carries the conversion test.
- 2026-12-17 Jakob: approved the plan; accepted M0; M0 gets 1 opus reviewer; added M3 (browser-side upload, future) and narrowed T1.6 to security only.
- OPEN (Jakob, before M3): keep originals or not.
- 2026-12-18 Jakob: D1 re-confirmed on its own (a sharee's images leave the album when the share ends; nothing is deleted).
- 2026-12-18 Jakob: D3 re-confirmed on its own (sharees never see traits; traits stay private).
- OPEN (Jakob, later, not blocking M2): decide whether to keep traits at all. Until then traits stay as they are (owner-only, hidden from sharees); no new trait work.
- 2026-12-18 Jakob: tags become global labels on images, visible to everyone who can see the image; no per-user tags, no visibility flag (supersedes the 2026-12-17 tag-per-user decision and D4's conversion rules). Suggestions come from tags on images the user can see; tag entry becomes an inline text field with suggestions. Trigger: a shared tag the owner removes vanishes for both anyway.
- 2026-12-18 Jakob: album roles are viewer, contributor, manager (+ owner), as an ability table; contributors remove only images they added; managers may invite other managers; only the owner deletes the album. Replaces view/edit levels.

- 2026-12-18 Jakob (final review close-out): soft delete now keeps files for a 1-day grace period (was: files gone at once); scheduler purges hourly past the window. A "Recently deleted" view with restore is planned as M4 (future). Dead code (`Manage\Tags`, two `navigation.blade.php` views, `manage/tags.blade.php`) deleted. Upload limits wait for M3. Inviting an unknown email already fails.

- 2026-12-18 Jakob (during M2 acceptance): demoting someone to viewer removes the images they added (confirmed). Everyone in an album may see every participant's name and email (confirmed). **Tag entry changed back to a modal:** the Add button next to Tags opens a modal with the text field and suggestions (not an inline field in the details). The Details modal is made clearly wider (5xl).

- 2026-12-19 Jakob (M3 interview, goal): move image processing to the browser because (1) server-side processing of many images is slow and the job chain is complex, (2) client processing allows smarter multi-image upload, (2.1) a smaller server suffices. Known downside: the client must process every image correctly and with the right strategy. M3 review level proposed: careful (not yet confirmed).
- 2026-12-19 Jakob (M3 interview, flow): 1 open Upload Images; 2 add 1..many images to a list; 3 every image starts with an orange border (needs attention; today orange = edited-not-saved, red = duplicate); 4 select an image and Save/Approve; 5 multiselect works for approve and for tags, albums and categories; 6 when all are approved, Upload sends them. Alternative to decide: images approved by default and the user just clicks Upload. Thumbnails made at Upload click (list is then locked, no add/remove), not at add time (Jakob's lean). A progress bar shows during upload. Open: send in batches or one at a time.
- 2026-12-19 Jakob (M3 interview): CHANGED: images are always treated as ready, no orange 'needs attention' state; the user decides when to click Upload. Progress is shown per image card (a bar on the card), border green when uploaded and red when failed, no single big bar. Sending: leaning to one image per request with a cap on parallel requests (cap number open). Open: what happens when the user closes the page or something else interrupts the upload.
- 2026-12-19 Jakob (M3 interview): interruption = warn before leaving while images are unsent; unsent images are lost, sent ones stay (no browser-side storage of drafts).
- 2026-12-19 Jakob (M3 interview): duplicates: the browser computes the hash (no point faking it, saves uploading); the server is not the authority. To prove before building on it: JS hash vs PHP hash on the same real images must agree within the 95 percent threshold (spike, early in M3). Uploads send three files per image: original, scaled copy, thumbnail (so the original can be downloaded later). Finding: originals are stored today but no route or button can download them; download would be a new feature.
- 2026-12-19 Jakob (M3 interview): originals are kept (answers the old OPEN question). Download of the original is a separate later milestone (M5 candidate), not in M3.
- 2026-12-19 Jakob (M3 interview): agreed: failed image = red card with reason and Retry, successes stay; at most 3 uploads at once (tunable later). Wants a more collaborative build of M3 to gain intimate knowledge of how upload works (mode to be chosen).
- 2026-12-19 Jakob (M3 interview): build style: first an overview of the CURRENT upload structure, then design the NEW structure together, then talk implementation (no building before the design is agreed).
- 2026-12-19 Jakob (M3 design): no server-side staging. The client carries the work; the server only checks that each request is proper, then creates the final image. Overview of the current structure is in .claude/notes/03-upload-current-structure.md.
- 2026-12-19 Jakob (M3 design): one request per image carrying original, scaled copy, thumbnail, hash and metadata (category, tags, albums; no traits). Server validates from the files themselves (type from bytes, width/height/format read from the files, size caps per file, scaled fits 1920x1080 box, thumbnail within 256, hash is 256 chars of 0/1) and reuses the finalise rules for category/tag/album. Image id: made by the browser (UUID v4, server checks format); same id from same owner = already done (retry safe, check includes soft-deleted); id of another owner = generic refusal. Accepted: server cannot prove the scaled copy matches the original.
- 2026-12-19 Jakob (M3 design): duplicates are detected when images are ADDED to the list (against the library hashes and the other images in the list), so a duplicate card is flagged and linked to the existing image before the user presses Upload and can be removed first. Consequence: hashing happens at add-time; the thumbnail/scaled-copy timing is being re-decided.
- 2026-12-19 Jakob (M3 design): at add-time the browser makes the hash and the 256px thumbnail (cards show the thumbnail); the scaled copy is made one image at a time right before its upload and then released (memory).
- 2026-12-19 Jakob (M3 design): the upload page is one page replacing /upload and /upload/{ulid}: add area, one toolbar acting on the selection (1 or many; replaces the big per-image editor), cards, per-card progress, green/red result, Retry for failed, summary at the end. Duplicate cards are flagged (yellow) with a link to the existing image, stay in the list and upload unless removed; a Remove duplicates button. Cards copy the look of the library card (256x300, border, shadow, blue when selected, <x-grid> wrapper, existing multiselect) but show the browser-made thumbnail; old upload-image-card is removed.
- 2026-12-19 Jakob (M3 design): files the browser cannot read (HEIC, RAW, corrupt) are refused on the card with the message 'This file type is not supported'; no server fallback, no browser HEIC decoder (may return as its own milestone).
- 2026-12-19 Jakob (M3 design): removal order agreed (new endpoint, then browser pieces together, then switch route, last remove the old path with a deletion exemption and a guarded drop migration). Limits agreed: original 40 MB, scaled copy 8 MB, thumbnail 512 KB, 3 parallel uploads; scaled copy and thumbnail must be webp (checked from bytes). No cap on images per page (guess; test with ~300 images, add one only if the tab struggles).
- 2026-12-19 Jakob (M3 plan written): M3 interviewed and written into the plan: use cases U13-U16, upload contract, concerns C10-C16, unknowns, permissions (delete exemption only at T3.7), careful review, guided build for T3.1/T3.3/T3.4/T3.5, checks V13-V18, tasks T3.1-T3.8 (to be re-evaluated as we go). Not approved for building until Jakob says so. 'Keep originals' answered: yes; download of originals is a later milestone.
- 2026-12-19 Jakob: approved M3 for building, starting with T3.1; plan and notes 03/04 committed to untangle.
- 2026-12-20 Jakob (M3, duplicates changed; plan updated before code): detection becomes an on-demand 'Check for duplicates' button with a modal: Exact match (SHA-256 of the file; new nullable column images.original_sha256, filled by the server; no backfill, the owner has little data) and Confidence (visual hash with a percentage field, default 95, no rotation option). Reason: the owner gets the same art in different resolutions, which Exact cannot catch. Replaces 'flag at add time'. T3.1 now also tests same-art-different-resolution pairs (made by downscaling photos in .claude/Images, which is git-excluded). Plan Unknowns, contract, concerns C10/C17, tasks and checks V16/V17 updated.

- 2026-12-21 Jakob (M3, duplicates changed again; plan updated before code): the separate "Check for duplicates" step is dropped as too complicated. Duplicates are caught during the upload by the server: Duplicate check setting Off/Exact/Confidence next to Upload (default Confidence 95), a match is not stored and its card shows Skip / Upload anyway. The visual hash is made by PHP from the thumbnail the server receives (T3.1 measurements, decisions.md); the browser computes no hash and no SHA-256. Old image hashes are cleared by a migration (no rebuild now).
- 2026-12-21 Jakob: keep refusing flagged duplicates (store nothing) to start; a staging table for them is a possible later step.
- 2026-12-21 Jakob (M3 T3.4): (a) concurrency comes from `UPLOAD_CONCURRENCY` in `.env` via `config/upload.php`, minimum 1, no maximum; (b) CONTRACT CHANGE to the T3.2 409 answer: new `matches` list with every match at or above the threshold, sorted best first, no cap; `existing` stays as the best match. Card states: waiting, sending, done, failed, duplicate, skipped; a 422 fails the card without automatic retry; 401/419 pauses the whole queue; retry is manual only.
