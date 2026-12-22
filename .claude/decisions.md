# Decisions and open items

## Decided
- 2026-12-17: Priority is fundamentals (upload, view, organise, search, security of file access) before any sharing work. Sharing is frozen.

## Open (owner decides) — status as of 2026-12-18
(The sharing questions below were answered: sharing stays, albums only, see the plan. Still open: the stack question and what "done for v1" means.)
- Is the heavy stack intended to stay (Postgres + Redis + Reverb + Meilisearch + pgAdmin)? Scout/Meilisearch is installed but unused.
- Should sharing be removed/parked on a branch until the basics are done? It touches 3 extra tables, 3 extra columns and 3 jobs.
- What is the minimum "done" for v1? (Suggest: upload with duplicate check, browse/grid, tags, categories, albums, text search, delete.)

## Known issues (found by READING code on 2026-12-17; later ones were confirmed or fixed in M0-M2, see the milestone sections below)
Security / correctness:
1. `ImageController::getImage/getThumbnail/getTempImage`: `redirect()->back();` is not returned, so the owner check does nothing. Any logged-in user can fetch any image by uuid. `getTempImage` also reads `$image->owner_id` / `->format`, but `ImageUpload` uses `user_id` / `extension`. Shared images would be blocked by the owner check if it worked.
2. `ImageService::canDeleteImage` uses `=` (assignment) instead of `==`; always true for any user.
3. `UploadController::uploadImages` wraps `Concurrency::run` in `DB::beginTransaction`; the closures run in other processes, so the transaction does not cover them. Also `uploadStart` returns the ulid in a response header.
4. `Image::traits()` is `hasMany(...)->withPivot(...)` (pivot is invalid on hasMany); `ImageService::removeCategory` calls `$image->categories()` but the model defines `category()`.
5. `ProcessMultipleImages`: after the loop uses `$image->owner_id` (undefined if there are no uploads); `json_decode($imageUpload->data)` while the column is jsonb (check casts).
Hygiene:
6. Dead/missing imports: `App\Repository\*`, `App\DTO\ImageUploadDTO`, `App\Jobs\Upload\ProcessImage`, `App\Models\ImageTag` do not exist.
7. Migration `down()` order violates FKs (images dropped before image_traits; image_uploads before upload_errors).
8. `README.md` is empty; `Command description` placeholder in `UpdateImages`; `UpdateImages` is a one-off migration that should be removed once run.
9. No tests for any of the app code.

## Suggested next step
Get the app running locally, then write feature tests for: upload -> duplicate check -> finalise, image access authorisation (fix #1 first), delete.

## More known issues from the UI/model research pass (2026-12-17, read-only, unverified)
10. Livewire `Manage\Albums/Categories/Traits::delete($id)` look up by id without an owner check; any logged-in user can delete another user's album/category/trait by calling the action. `Collection\Show::images()` also does not itself scope by owner (relies on `mount()` check).
11. `Tags::sortTags` with only negative tags runs `orWhereDoesntHave('tags')` at the top level: likely returns untagged images of all users. Tokens containing `-` anywhere are treated as negative.
12. Upload events use a public Reverb channel (`upload.{userId}`); channels.php does not authorise it.
13. `Manage\Tags` page and `manage/images` route are broken (non-existent classes / null action). `/manage` is a stub.
14. `TraitTypes` enum has time/datetime but the DB enum on `traits.type` does not.
15. `ProcessUpload` intra-batch dedupe: `continue` in the inner loop does not skip, so duplicates are deleted but the hash is still recorded.
16. `Upload`/`ImageUpload` prune 30 min after creation (not last activity): a long edit session can lose files.
17. Bulk actions in collection views (add to category/album, share) are stubs. `Image::albums()` etc. fine, but `Album::tags()`/`ImageCategory::tags()` use wrong keys (`image_id`).
18. `User::shared_resources()` references missing `SharedResources`; `OwnerOnly` scope unused.

## Where the research lives
`.claude/notes/01-domain-and-data.md` (models, storage, upload state machine, sharing) and `.claude/notes/02-ui-and-controls.md` (pages, controls, modals, UI weak spots).
Not yet reviewed in detail: `resources/js/Images/*` beyond Upload.js, modal views, profile/auth views, Volt login page, `.devcontainer`, `config/*` customisations, `public/svgs`.

## Branch investigation (2026-12-17, remote branches only; no local copies)
- `origin/HandleMultipleImages` (28 commits, last 2025-03-01): already in main via squash PR #6 (main's tree differs from it in only 6 small files, and main is newer). Obsolete; safe to ignore/delete when the owner decides.
- `origin/UpdateEditingUploadedImages` (14 commits, 2025-03-03..04, based on current main, not merged): reworks the upload review page (`ProcessMultiple` 284 lines, `ProcessImage` slimmed, own Alpine modal system `Modal.js`/`ModalManagement.js`/`simple-modal`, add-tag modal, collection-selection modal, per-image save/discard, multiselect fixes). Removes `ImageUpload` states (deletes the row instead of Done/Error), removes the per-user hash cache in `compareHashes`, stores category/tags/albums in a new shape in `data` JSON, deletes `.devcontainer/devcontainer.json` and `DuplicateImages`/`TempImage` components. Touches no sharing code. Needs a merge/rebase decision, not yet tested.

## Decisions 2026-12-17 (owner: Jakob)
- Sharing is to be REMOVED, not parked (git history keeps it). Multi-user accounts stay; every query becomes owner-only.
- The owner's real data lives in a WSL copy running branch `UpdateEditingUploadedImages` (so that branch is the newest line of work). This repo has no real data; the WSL `.env`/DB is not accessible from here and we do not touch it.
- Schema changes go in NEW migrations (drop sharing tables/columns), never edits of old ones, so the WSL database can be upgraded safely.
- Open: merge `UpdateEditingUploadedImages` into main before starting the sharing removal (owner to approve the git operation). Note that branch edited an old upload migration in place (see below), so the WSL schema may differ from a fresh migrate.

## M0 results (2026-12-17, branch `untangle`, not yet committed/accepted)
Test environment: Sail stack under COMPOSE_PROJECT_NAME=imagemanager-untangle (ports app 8081, db 5433, redis 6380; own volumes `imagemanager-untangle_sail-*`; the real-data volume `imagedb_sail-pgsql` is not attached). Started with `docker compose up -d --no-deps pgsql redis laravel.test`; tests: `docker compose exec -T -u sail laravel.test php artisan test`. `.env` is local and git-ignored. Dependencies installed with composer in WSL (vendor/ is git-ignored). First full run ~30 s.
Baseline: 25 passed, 9 skipped (each skip names its reason).
- Confirmed by running: issue #1 (a stranger gets HTTP 200 for another user's /images and /thumbnail).
- Confirmed by code only: issue #2 (canDeleteImage uses `=`).
- NEW bug found and fixed: `ProcessMultipleImages` reused `$data` as loop variable, so albums chosen at upload were silently never attached when the image had tags (regression from the merged branch). Test: UploadFinaliseTest.
- Stale Breeze tests updated (app redirects to `home`, not `dashboard`; navbar not navigation); register/password-reset tests skipped (features disabled). `VerifyEmailController` and the profile form redirected to the non-existent `dashboard` route: fixed.
- Removed dead imports/methods: missing classes, `ImageUpload::setState`, `ImageService::removeCategory`, `Album::tags`/`ImageCategory::tags`; fixed `Image::traits()`; added `HasFactory` to `Traits`; removed routes `manage/images` and `manage/tags`.
- Left for later (outside the delete permission): `app/Livewire/Manage/Tags.php` + its view are now unrouted dead code (references missing `ImageTag`); `TraitTypes` enum is unused; sharing-related missing imports (`SharedResources`) go away in M1.
- Not verified: browser behaviour, Vite build, Reverb, upload via the real XHR path, the upload review page.
- Issue #19 (found by owner testing, 2026-12-17): on the upload review page the collection-selection modal's "Create category/album" button dispatches `modalOpen {name:'add-tag'}` (copy-paste, `collection-selection.blade.php:39`), and the list does not reload after creating. Unfinished feature from the merged branch. Workaround: create in /manage/categories|albums first. Planned: fix with the upload work in M1 (T1.6) unless the owner asks earlier.
- Perf (2026-12-17): the Windows bind mount made PHP ~100x slower per file; fixed locally with `docker-compose.override.yml` (git-excluded) mounting vendor, node_modules, storage/framework, bootstrap/cache as Docker volumes. Pages 0.1 s, suite 8.5 s. After a fresh clone: start the stack, `chown` those volumes to `sail`, `composer install`, `npm install`, then restart the container.

## M0 review (1 opus reviewer, 2026-12-17)
Fixed in M0:
- #20 Album ids on finalise: the multi-select review page stores albums as a list, the job used the array key as the album id (wrong album or failed upload). Job now reads `$albumData['id']`; the dedupe check in `ProcessMultiple` uses `array_column`. New test `test_finalise_adds_album_from_list_shaped_data`.

Not fixed now (recorded, owner = main session unless noted):
- #21 `TraitTypes` enum (time, datetime) vs DB enum on `traits.type` lacks them: choosing those types fails on insert. Plan T0.2 listed it; do it early in M1 (new guarded migration or drop the enum cases).
- #22 `ImageService::canDeleteImage` assigns `$image->owner_id = $user->id` (bug #2) and so also mutates the in-memory model; callers (e.g. `Collection/Images.php:72`) then hold the wrong owner. Fix in T1.3. `ImageDeleteTest` owner test is weak until then (uses `forceDelete`, passes for any user): rewrite to call `deleteImage()` and assert `trashed()` and file state. The `deleting` hook already removes files on soft delete, so soft-deleted images are unrecoverable.
- #23 Upload review never saves traits (`getProcessedData` writes no `traits` key); the job's traits loop is dead. M3 replaces this.
- #24 Dead code still naming removed things: `Manage\Tags` (missing `ImageTag`), `layout/navigation.blade.php` and `welcome/navigation.blade.php` use `route('dashboard')`. Delete in M1 T1.1 only if the owner allows (outside granted delete list).
- #25 `WritesImageFiles` writes to the real `local` disk, not a temp path; `ImageDeleteTest` has no tearDown. Harmless (random uuids).
- Test gaps: finalise tests do not cover category or traits; owner file-fetch test asserts only status 200.

## M1 results (2026-12-17, branch untangle)
Built: T1.1 old sharing removed (code, views, buttons, tables/columns via guarded migration `2026_12_17_000001_drop_per_image_sharing`; `shared_collections` kept for M2). T1.2 `Image::ownedBy/visibleTo` (owner-only for now), Album/Category `owned`. T1.3 `/images`, `/thumbnail`, `/temp` return 404 for non-owners (bugs #1 fixed; temp used wrong column `owner_id`, real one is `user_id`); `canDeleteImage` fixed (#2, #22). T1.4 owner checks: `ImageShow`, `Details` (404), `EditCollection`, `EditTraitValue`, Manage Albums/Categories/Traits deletes, `Collection::images`, upload complete/cancel, `ProcessMultiple` upload lookups, services (`addTag`, `removeTag`, `AlbumService`, `CategoryService`). T1.5 `Tags::sortTags` rewritten (whole names, case-insensitive, no OR that can escape the scope); `Tags::prunable` removed. T1.6 (narrowed) category/album/trait ids checked in `ProcessMultipleImages`; broadcast channels now private and authorised (`upload.{userId}`, `Image.{uuid}`). T1.7 "Unsorted only" checkbox on the images page (`?unsorted=1`).
Also fixed: #21 `TraitTypes` enum aligned with the DB; `ImageShow`/`Details` crashed with 500 instead of 404 (typed property assigned null); `Upload\AddTrait` called missing `Traits::personalOrGlobal()`.
Not done in M1 (by plan or for M3): dedupe bug, upload transaction, prune timing, issue #19 (all replaced by M3). `Manage\Tags` page (dead) not deleted (outside granted delete list).
Tests: 60 passed, 6 skipped (disabled Breeze features). Not checked: Echo/Reverb private channels in a browser, the upload UI after the changes, `Collection::traitSelected` flow.

## M1 review (1 opus reviewer, 2026-12-17)
Fixed: (1) migration now deletes rows with `shared_image` set before dropping the column, since dropping the FK removes the cascade (otherwise a sharee's tags/traits/album links stayed attached to the owner's images); (2) `Collection\Albums::getImageFromAlbum` and `Categories::getImageFromCategory` were callable from the browser with any id and returned another user's image record, now 404 unless owner; (3) migration uses `dropColumn` and `DROP TABLE ... CASCADE`, which tolerate drifted constraint names; (4) channel test now calls the auth callbacks for owner and stranger; (5) dead events use channel `image-upload.*`, which no rule authorises; (6) tests strengthened (removeTag, CategoryService, AlbumService::removeImage, untagged other-user image in search, Livewire thumbnail methods) and a migration test rebuilds the old shape and checks the result, also when run twice.
Deviation: `ImageAccess` class not built in M1 (see plan T1.2); it arrives in T2.2.
Tests: 65 passed, 6 skipped. Not checked: Reverb and `/broadcasting/auth` in a browser, the migration against the real WSL schema, the upload UI after the changes.

## M1 change after demo (2026-12-17)
Tag search is partial again (D2 reversed by Jakob): case-insensitive substring via `ilike`, `%`/`_` typed by the user are literal, `-term` excludes tags containing the term, several positive terms = any of them. Scope is still only AND-ed, so it cannot show another user's images. Tests: 66 passed, 6 skipped.

## M1.5 T1.8 findings (from the owner's screenshots in .claude/Images, 2026-12-17; markup not yet read)
Owner may strike items. Numbers are used in the chat.
Cross-cutting
- A1 Modal footer buttons touch each other (Close/Show Image, Add/Cancel, Close/Create album). No gap.
- A2 Buttons are styled in many different ways (x-button and hand-written classes in grey, teal, red, green, dark "None"); dark text on green/red has weak contrast. One shared button component with variants fixes this.
- A3 Panels keep their full-page height with a visible border and empty space (categories list, collection grid), even with one item.
- A4 Toolbars use a different width than the content: "Edit Collection" and "Details" sit at the far screen edge while the content column is centred; Tags, Options and the grid have three different left edges.
Top bar
- B1 Bar content is inset in a centred column; user menu and day/night toggle should sit at the far right.
- B2 "Upload Image" is a plain link like Collection and Manage; it should look like the primary action. "Uploads" (status) is a bordered box in a different style and easy to confuse with it.
Image details modal
- C1 Tags and Albums lists grow without limit; with many tags or albums the modal grows tall. Needs wrapping chips or a scroll area, and a max height with scroll on the modal.
- C2 Large empty area under the info text next to the picture; lists start far below.
- C3 Button row and "Added/Updated" footer are cramped.
Add Tag modal
- D1 "Personal?" checkbox is small and not aligned with its label; Add/Cancel touch (A1). Rename to "Shareable" (see plan note: this inverts the meaning, belongs with M2 T2.3).
Selection modals (album, category)
- E1 Titles are lowercase ("album", "category").
- E2 Entries sit top-left in a mostly empty box; the "None" button floats at the bottom in a different style.
Category and collection views
- F1 List page: cards fine; thumbnail sits in a black box with padding; name bar under it is fine.
- F2 Collection page: Search/Edit buttons are bottom-aligned away from the Tags label; Back / Grid / Single toolbar is far from the content column.
- F3 Single view: the side arrow strips are a lighter blue-grey than the black picture area; "Details" at the far edge.
Noted, not alignment (for M3): the Uploads panel shows "Images: 0" for a finished upload (its rows are deleted at finalise) and names uploads by ULID.
No phone-width screenshots yet.

## M1.5 changelog (2026-12-17, desktop only, theme kept; not yet accepted)
- Shared `x-button` now has variants (default, primary, success, danger); success/danger use white text. Modal footers have a gap between buttons (A1, A2).
- Modals: content scrolls above 75% of the screen height; titles are capitalised (E1).
- Image details modal: tags and albums are wrapping chips in a scroll area (max ~7 rem), the info column no longer leaves a gap, Edit/Add buttons are small and aligned with their headings, footer spacing fixed (C1-C3). The album "x" button called a method that did not exist; `removeAlbum` added (owner-only).
- Add Tag modal: checkbox sits in line with its label, Add/Cancel use the shared buttons (D1; label still "Personal?" until M2).
- Selection modals: entries in a 3-column grid with a height limit instead of a fixed 5x4 box; "None", Close and Create use the shared button (E2).
- Top bar: full width, so the Uploads button, theme menu and user menu sit at the right edge; "Upload Image" is an indigo button, "Uploads" status button matches the rest (B1, B2).
- Grid panels no longer stretch to full page height (A3). Search/Edit buttons align with the Tags input; Edit Collection has the same side margin as Back (F2, A4 partly).
- Not done: F3 (side arrow strips in Single view: they look like deliberate click areas), full alignment of toolbar and content column (A4: needs a layout change I can't judge without seeing it), `collection-selection` "Create" button still opens Add Tag (issue #19, M3).
- Tests: 69 passed, 6 skipped. New: modal render tests. Frontend rebuilt (`npm run build` in the container). Not checked: how it looks (no browser); the single-image view, upload review page and manage pages were not touched.
- (M1.5, after review of screenshots) The single-image page (`/collection/images/{uuid}`) now enlarges the picture on click, same as the collection grid; click or Escape closes. Details modal and top bar accepted by Jakob.
- (M1.5) Single-image page: Back and Details are now one toolbar row with the shared button style (Back left, Details right).

## WSL copy check (2026-12-18)
Jakob supplied a dump of the WSL database (`.claude/imagedb-copy.dump`, git-excluded, contains user emails and password hashes; delete after M2). Restored into a throwaway database `realcopy` inside the `imagemanager-untangle` Postgres only (never the real container).
- Copy had 7 migrations recorded; the only one pending in the repo was `2026_12_17_000001_drop_per_image_sharing`. It ran cleanly on the copy.
- Schema after the migration vs a fresh migrate: all 133 columns identical, constraints identical apart from how Postgres prints CHECK clauses. No schema drift found on this copy (C3 reduced).
- Data in the copy is tiny: 2 users, 1 tag, 1 album, 2 categories, 0 images, no shared rows. It cannot exercise the M2 tag/role conversion; V9 (synthetic old-shape data) carries that test.

## M2 album sharing (2026-12-18)
**Changelog (what changed)**
- New migration `2026_12_18_000001`: `shared_collections` becomes `album_shares` (album_id FK, role viewer/contributor/manager, one row per album+person). Old view->viewer, edit->contributor; category shares, shares to the owner, repeats and orphans are dropped. Tags that differ by case are merged and lowercased; `image_tags.personal` dropped. Run on the WSL copy and on synthetic old-shape data (V9).
- Roles: `AlbumRole` (viewer, contributor, manager, owner) map to `AlbumAbility`; code asks for abilities. `ImageAccess` answers role/ability; `AlbumService` does every album action (add/remove image, rename, delete, share, change role, remove, leave) with the ability check. No access = 404, no right = refusal.
- `Image::visibleTo` now = own images + images in albums I own or am shared into. Image files, Details and the image page follow it.
- Screens: albums page lists mine and a "Shared with me" section with owner name and email; album page has a "People" modal (invite by email + role, change role, remove, leave); Edit Collection only for those who may rename, Delete only for the owner; "Include shared images" toggle on the Images page (off by default).
- Details modal: read-only for non-owners (no tag field, no delete, no category/traits); owner types tags in an inline field with suggestions from tags on images they can see. Tags are global lowercase. The add-tag modal remains only in the upload flow, without "Personal?".
- 100 tests pass, 6 skipped (disabled Breeze features).

**Review (2 agents: sonnet breaker, opus fit; 1 round)** — confirmed and fixed: owner's category name shown to participants; tag-suggestion button built JS from the tag name (fixed with `@js`, and my first fix used the wrong attribute quotes, caught by a test); a viewer could probe which emails have accounts (ability now checked before lookup); stale cached album thumbnail could name an image that left the album; forged role gave a 500; `scopeAddableBy` hard-coded role names; dead `ImageAccess::canSee`; no separate "Shared with me" section; weak/misnamed tests (leave, double share, assertRefused accepting DB errors). Rejected: no minimum tag length (plan says rules as today); contributor removes "own" vs "added" images (identical, only owners add); table name differs from the plan's `shared_collections` (harmless). Shared emails are visible to every participant, as decided (name + email of owner); participants also see each other's emails in the People modal: **open question for Jakob**.
**Added during build, not in the plan before:** demoting a participant to viewer removes the images they added from the album (same as leaving), because a viewer cannot hold contributions. **For Jakob to confirm.**
**Not checked:** how it looks in a browser; Reverb/live tag updates for sharees; the old add-tag modal still has only min:1 rules (as before).
Test note: two agents running the suite at once on the same test DB can fail each other; run suites one at a time.

### M2 acceptance feedback (2026-12-18)
- Confirmed by Jakob: demotion to viewer removes the images they added; every participant sees every participant's name and email.
- Tag entry is a modal again (Add next to Tags opens a modal with the text field and suggestions); the inline field is gone. The same modal serves the upload review and hands back `{id, name}` (before it sent only `id`, which that page could not read).
- Details modal widened to `5xl`. Cause of the narrow modal: Tailwind did not scan the package's width classes, so `xl:max-w-5xl` etc. were missing from the CSS; `tailwind.config.js` now scans the package files.
- Tag rules (Jakob, 2026-12-18): no spaces, 3 to 50 characters, lowercase; enforced in `TagService` (modal and direct calls). Tags that already exist with shorter names are left alone.
- Tags are stored lowercase but displayed with a capital first letter (Details, Add Tag suggestions, upload review, manage tags).

## Final whole-result review (2026-12-18; 2 agents: sonnet breaker, opus fit; 1 round)
No access-control hole found (read of every route, controller, service, job, Livewire component, channel and both 2026_12 migrations).
**Fixed:** the upload review page still uses the older Alpine tag modal, so tag rules were only enforced at finalise (a 51-character tag made that image fail); the rules now apply when the tag is picked (`ProcessImage::tagSelected`), and the earlier note that "the same modal serves the upload review" was wrong. Existing tags that break the new rules can be reused again (the rules apply to new names only). Tag names reject any whitespace and a leading `-` (a dash means "exclude" in search). The People modal no longer crashes if access disappears while it is open. Stale lines in CLAUDE.md, the plan status and this file corrected.
**Not changed, owner decides or M3:**
- DECIDED by Jakob (2026-12-18, contract change): soft delete keeps the files for a 1-day grace period (`Image::SOFT_DELETE_GRACE_DAYS`). Files are removed only on force delete. The scheduler force-deletes images soft-deleted more than 1 day ago (checked hourly). The admin dashboard button stays as a manual purge. No undo button yet: restoring is not in the app. Planned as M4 "Recently deleted view" in `Plan-Sharing.md` (future, needs a short interview). Fixes the unrecoverable-delete part of issue #22.
- Upload pruning at 30 minutes can remove an upload still under review, and upload endpoints have no size/type/count limits (M3).
- `CollectionView::delete` has an inverted condition and can read `owner_id` on null (UI refresh only, not a security hole); `ProcessMultipleImages` reads `$image->owner_id` after the loop (undefined for an empty upload); a second upload queued behind a running duplicate scan is dropped (unique job id = user id). All M3 or cleanup.
- Inviting by email reveals whether an address has an account to anyone who may invite (owner and managers). Accepted: sharing already shows emails.
- Dead code (`Manage\Tags`, `manage/tags.blade.php`, `layout/navigation.blade.php`, `welcome/navigation.blade.php`) deleted on 2026-12-18 with the owner's OK.
- Test gaps named by the reviewer, to add when touched: `ImageShow` delete by a sharee, foreign ids into Details `albumSelected`/`categorySelected`, `Manage\Traits::deleteTrait` by a stranger, traits hidden from sharees, duplicate detection (V2), an M2 run-twice migration test.
**Never checked:** a browser, Reverb/Echo private channels, real uploads, the real data at scale. Issues #7 (migration `down()` order), #8, #17, #25 have no owner yet.

## 2026-12-20 M3 T3.1 hash experiment (28 real photos, 24 same-art copies; Firefox and Chrome; Sail PHP 8.3, GD 2.3.3)
Scratch scripts and results lived in the session scratchpad (not in the repo); photos only read from `.claude/Images` (git-excluded).
- **SHA-256 (Exact):** browser value equals PHP `hash_file` for 28 of 28 files. Needs a secure context (localhost was).
- **Browser hash vs the stored PHP hash, same photo: not usable.** Even the best browser variant median 95%, 14 of 28 photos below 95, worst 79 to 85. Cause: different shrink filters (browser canvas vs GD), 4000px straight down to 16x16.
- **Today's PHP hash on full-size originals misses same-art copies:** PHP vs PHP, 6 of 24 copies below 95 (lowest 93.0). Its corner blend (50% of the top-left 16x16 original pixels) adds resolution-dependent noise.
- **Rotation:** Firefox ignored `imageOrientation: 'none'` and handed over upright pictures for all 12 photos with a rotation tag. Code must not depend on browser rotation behaviour. Default handling (`from-image`) gave upright thumbnails in Firefox and Chrome.
- **Winner: hash the 256px thumbnail on the SERVER with a clean 16x16 average hash (no corner blend).** Browser thumbnail vs server (Imagick) thumbnail, same photo: min 95.7, median 99.6, 0 of 28 below 95. Same art in other resolutions (thumbnail vs thumbnail): 0 of 24 below 95 (min 95.7 to 96.1) for stepwise browser thumbnails and for server thumbnails. Firefox vs Chrome thumbnails of the same photo: min 96.5, median 99.6. Cross-browser same art: min 96.5.
- **The project's current hash call on thumbnails is worse** (4 of 24 below 95 even on server thumbnails): the corner blend matters.
- **False alarms at default 95:** none among 378 pairs of different photos. Closest different pair 93.4 (a near-identical scene, `104757/104813`). Margins are small on both sides (same art >= 95.7, look-alike <= 93.4), so the percentage must stay user-settable.
- **Thumbnail cost:** browser webp (quality 0.8) about 9 KB median (server Imagick version 58 KB); made in a median 13 ms (Firefox) / 33 ms (Chrome), max 125 ms. Stepwise halving is slightly better than one jump and smaller in Firefox.
- **Limits of this test:** 28 JPEGs from one phone (plus one panorama), 6 originals resized (half, quarter, eighth, heavy JPEG compression). Not tested: crops, edits, PNG/WebP/HEIC sources, Safari, very large libraries.
- **Data note:** `images.image_hash` is `text NOT NULL`; existing rows hold the old (corner blend, full-size) hashes. A new hash type must not be compared with them.

## 2026-12-21/22 M3 browser-side upload: what was built and decided
Tasks T3.1 to T3.7 are built and committed on `untangle` (`T3.2` 88c9847, `T3.3` 656688a, `T3.4` 7734145, `T3.5` a0bfd1f, `T3.6` b81030f, grid fix ae8f023, `T3.7` removal). T3.8 is these docs. Review and acceptance are still to come.
- **Design as built:** no server staging. The browser decodes, makes the 256px webp thumbnail when a file is added and the scaled copy right before sending; up to `UPLOAD_CONCURRENCY` (3) requests run at once, one image per request, with a UUID made by the browser so a retry cannot create a copy. The server validates from the bytes (type, size, dimensions), computes SHA-256 and the visual hash itself and stores in one transaction with a per-user lock. Contract and numbers: the plan's Contract section and `notes/04-upload-new-structure.md`.
- **Contract change (2026-12-21, Jakob):** a duplicate answer (409) carries `matches`, every hit at or above the threshold, best first, not capped; `existing` and `score` stay as the best hit. Concurrency comes from `.env` (`UPLOAD_CONCURRENCY`, at least 1, no maximum).
- **UI decisions (2026-12-21, Jakob):** one page, no edit mode (click a card to select); one bar with Add images and the selection tools; Upload is a split button with a cogwheel (Upload settings: duplicate check Off/Exact/Confidence and the percentage); details panel per card (hover button) listing category, tags and albums, each with a × while unsent; a duplicate card opens a review modal that shows the new image and a thumbnail of every match, with Skip / Upload anyway; own small modal for adding a tag (no suggestions yet).
- **Process rule (2026-12-21, Jakob):** after a review list, discuss it item by item before building; iterate the milestone until accepted (added to the `build-iterative` skill).
- **Bugs found by driving the page in a real browser (all fixed, with tests where code could be tested):** Alpine proxied the queue so its private methods failed (queue now lives outside Alpine); a down Reverb made every upload with a tag a 500 because the tag broadcast threw inside the upload (new images no longer announce tags, `ImageService::addTag(..., announce: false)`); the old modal component teleports into the first `div.fixed`, which my overlays were catching (own overlays use an inline position); `Modal.js` never removed its `document` listeners, so after in-app navigation one click opened several copies and left the dimmed backdrop behind (fixed, Node tests); the collection grid had 5 fixed columns holding 256px cards and overlapped below about 2500px window width (columns are now exactly one card wide, `w-7/12` became `w-10/12`).
- **Removed in T3.7 (deletion exemption used once):** `UploadController`, the 4 jobs, `ImageProcessed` and `FoundDuplicates`, models `Upload`/`ImageUpload`/`UploadErrors`, `UploadStates`, old Livewire review pages and views, `Upload.js`, the upload card, the unused `AddTrait` upload modal, plus (approved on 2026-12-22) the "Uploads" dropdown, the `temp/{uuid}` route and four dead `ImageService` helpers; guarded migration `2026_12_22_000001` drops the three staging tables (no restore on rollback, git has the old migration). `EditRelations` and `CollectionSelection` modals stay (still used).
- **Measured, not decided:** an upload needs about 5 times the original's size in PHP memory (40 MB original = about 218 MB). Fine on Sail (no limit); a server with PHP's default 128M needs a lower original cap (`UploadLimits::ORIGINAL_MAX_BYTES`, about 15 MB) or more memory.
- **Known, not changed:** the home page `/` logs `Cannot redefine property: $persist` (it loads Livewire's Alpine and `app.js`'s Alpine); `sapientpro/image-comparator` is unused; the Confidence check scans every hashed image the user owns on each upload (fine for hundreds, untested at tens of thousands); the duplicate lock race (two look-alikes at once) is covered by a per-user lock that is not tested automatically; light mode, Firefox, Safari and phones were not looked at; tag suggestions are missing in the upload page's tag modal; the details panel's × removes one value from one card only.
- **Still open for the owner:** keep traits at all; whether the Scout/Meilisearch stack stays; the image-page back button; issues #7, #8, #17, #25; M4 (recently deleted view) needs a short interview; a later milestone for downloading originals; optional later steps: rebuild hashes of old images from stored thumbnails, a staging table for flagged duplicates.

## M3 review round 1 (2026-12-22; 3 reviewers; fixes chosen by Jakob)
- **Fixed:** stale CSRF token after logging in again (Continue now reloads the page in the background for the new token, or says "Still logged out"); original side cap 32767 px (Postgres smallint), was 65535 and gave a 500; a thumbnail with a webp header but a broken body is a 422, not a 500; another user's upload winning the race for the same id gives the `id` 422, not a 500; the dead hash-cache clears are gone; tag length counts characters (code points) in the browser like the server; a removed card no longer leaks its thumbnail URL; docs brought in line with the code.
- **B (Jakob):** the category/album picker on the upload page is sorted by name, 12 per page with Prev/Next, and Create works (small modal, same duplicate-name rule as the manage pages; the new entry is selected at once).
- **C (Jakob):** Retry only where resending can help (network error, 5xx, 429); a refusal (422 and other 4xx) shows its reason only.
- **D (Jakob):** `storage/app/temp` is unused since M3 (the old pipeline staged uploads there). It can be emptied by hand on the real install; nothing was deleted by Claude. The admin dashboard no longer shows it.
- **E (Jakob):** the browser refuses files over 40 MB and known wrong types before decoding (limits passed from `UploadLimits`), and skips a file byte-identical to another in the same batch ("Identical to another image in this batch"; SHA-256 only for files of equal size). The server's checks are unchanged.
- **Dropped (Jakob):** flat-image hash edge case, lock scope/performance, 128M memory cap, junk bodies with valid headers, rotated PNG/WebP/AVIF dimensions, filename storage, restore vs duplicate, stalled-connection timeout, stacked-modal cleanup.

## 2026-12-22 M3 accepted
Jakob accepted M3 after the careful review (1 cold Sonnet review, Opus breaker and fit reviews, 1 Opus fix round, then checks in headless Chrome). Bugs found later while using the page are for later work, and what was tested is acceptable for now. Accepted with the known gaps listed above (Firefox, Safari, phones, light mode, 128M memory, lock scope, junk bodies with valid headers, rotated PNG/WebP/AVIF sizes, flat-image hash matches, the `$persist` Alpine error on `/`). Next: M4 (recently deleted view with restore) needs a short interview first.

## 2026-12-22 after M3 acceptance
- Removed the unused `sapientpro/image-comparator` package and the unused `storage/app/temp` folder (throwaway stack only; on the real install it can be emptied by hand).
- Fixed the `Cannot redefine property: $persist` error on the home page: it lacked `@livewireScriptConfig` (and the modal host), so Livewire injected a second Alpine. It now matches the app layout.
- Plan: added M5 Collections (groups of albums, needs its own interview) and M6 Traits (decide whether to keep them) as future milestones, not approved.

## 2026-12-22 M4 Recently deleted view (built; review and acceptance still to do)
- Interview answers (Jakob): Restore and Delete now per selection (no Empty all); show time left; restore without album links the owner may no longer use (named in a note); button on the Images page; admin "delete soft-deleted" button stays as it is (it ignores the grace period and removes every user's deleted images: a known risk for other users' restorable images). Review level: 1 Opus breaker, 1 fix round.
- Built: `DeletedImageService`, `Livewire\Collection\Deleted`, route `collection.deleted` (placed before the catch-all collection route), owner-only `deleted.thumbnail` route, `Image::restorable()` and `purgeableAt()`.
- Found while testing: a malformed id sent to the restore or delete action reached Postgres and would have been a 500; the service now ignores anything that is not a UUID (test).
- Time-left text: minutes up to 60, then whole hours rounded down from the minutes left (rounding to the nearest hour promised 24 h for an image deleted 27 minutes ago).
- Checked in headless Chrome with 3 synthetic images (removed afterwards): delete through the Details modal, list with real thumbnails, Restore, Delete now with confirm, Images-page button. The console errors "show is not defined" / "Could not find Livewire component" appear in the existing Details-modal delete step, not on the new page (not changed).
- Not checked: phones, light mode, Firefox and Safari; paging beyond 50 in a browser; two tabs restoring the same image at once.
- Note for Jakob: a photo of yours (3000x4000) was soft-deleted at 00:05 on 2026-12-22 in the test stack; it is listed on the new page and will be purged after 1 day unless restored. I did not touch it.

### M4 review round 1 (1 Opus breaker; fixes by the lead, no fix agent needed)
Checked and sound: no other user, sharee or guest can see, restore, delete or detect someone else's deleted image; a deleted image is invisible on every normal route; restore cannot get around the album rules.
Fixed: an emptied page past page 1 showed "Nothing deleted recently." while images remained (stale cached list); a restore in one tab could be undone by Delete now / the purge / the admin button in another (rows are now locked and re-checked before removal); the cached thumbnail outlived Delete now; two tabs restoring the same image could hit a trait-row unique key; time-left text rounded up; more than 1000 ids in an action are ignored; weak tests replaced (frozen clock for the grace limit, page step-back, cache).
Decided (Jakob): a deleted album gives no note (its links are gone); changing page clears the selection.
Checked in headless Chrome with 105 throwaway rows (removed): Select all, page change clears the selection, Select all on page 2 restores exactly page 2's 50 images, notice shows. Admin button unchanged in effect; it now skips an image restored while it runs.

## 2026-12-22 M4 accepted
Jakob accepted M4 after the breaker review (1 Opus agent, 1 round) and a try-out. Open: M5 Collections (groups of albums) and M6 Traits each need their own interview; merging `untangle` to `main` and pushing wait for Jakob; issues #7, #8, #17, #25 still have no owner; a download-originals milestone is not planned yet; the admin "delete soft-deleted" button still ignores the grace period (Jakob's call).

## 2026-12-22 M5 Folders: built (review and acceptance still to do)
Built on `untangle` in five commits: T5.1-T5.3 `abb5c45`, T5.4 `13d8adf`, iteration 1.2 `5adaf40`, T5.5 `6cb4714`, T5.6 `6f70053`. What was decided (Jakob): albums become folders; a root folder is today's album; only roots are shared and a sharee sees the whole tree; roots stay roots (never move, never become subfolders); an image can be in several folders; owner and managers create, rename, move and delete any subfolder whoever made it, only the owner deletes a root; contributors file their own images anywhere in the tree; deleting a folder deletes its subfolders after a confirm with the count, images are never deleted; depth cap 6; no `created_by`; screens say Folder, code stays Album.
Decided during the build (Jakob): the left bar holds the folder tree with a + on each row (no counts, no "New folder" button in the bar); "Edit folder" became "Manage folder" with rename, Move to..., People and Delete; search above the grid covers the open folder and everything below it; one shared paging bar at the bottom of every paged page; the pickers on the upload page and image Details are a tree with a filter box, a "Shared with me" section and a + to create inside a folder.
Checked: 255 PHP and 37 Node tests pass; headless Chrome at 1400 px: creating a subfolder in a folder with images (the old bug), zoom stays open on arrow keys and the overlay no longer scrolls, Manage folder > Move, the upload picker (open, filter, create inside) and the Details picker (pick adds the folder). Throwaway folders were removed each time; Jakob's folders Prag and Test and the 121 images were not changed.
Not checked: phones, light mode, Firefox, Safari, two people editing the same tree at once (only simulated in tests), the Folders page layout by eye.
Open: the M5 review round (cold Sonnet, then Opus breaker and Opus fit, then Opus fix) and Jakob's acceptance; merging and pushing `untangle`; M6 Traits needs its own interview; issues #7, #8, #17, #25 have no owner.

### M5 review round 1 (2026-12-22; 3 reviewers + 1 fix agent; fixes agreed by Jakob)
Reviewers: a cold Sonnet review of the diff, an Opus breaker and an Opus fit reviewer. Together they found (the per-reviewer split is in the lead's session, not repeated here): tree changes raced (move/create/rename checked stale models, no lock) and rename used the loaded parent; names that look the same but differ in case form, spaces or invisible characters could sit side by side; the Manage modal trusted a hydrated model (404/500 when deleted in another tab, swappable property); a forged Leave on a subfolder gave a 500; demotion left links of trashed images; folder paths cost queries per level per card; tests that could not fail (ids that never exist, the same assertion for every role, bare `Exception` refusals); "album" left in user-visible text; folders with the same name could not be told apart in the upload chips, Details and the restore notice; Move to... listed targets that are always refused; the subfolder People note had no way to the root; an empty folder with only subfolders said nothing about them; stale plan and doc lines.
Fixed: tree changes run in a transaction with the root row locked and re-read the folder after the lock (`AlbumService::inLockedTree`); `createRoot` insert and root_id in one transaction; names are cleaned (NFC, zero-width characters removed, all Unicode spaces/controls trimmed) and compared in PHP with `mb_strtolower` (index unchanged); `EditCollection` keeps only the locked id and re-reads the category (owner scope) or folder each time, with "This folder/category no longer exists." instead of a 500; `Participants::leave` goes through the same error handling; demotion/removal also detaches trashed images; one-query path maps (`AlbumService::parentPaths` / `fullPaths`) replace `Album::parentPathLabel`; paths shown in upload chips, picker results, Details and the restore notice; `AlbumService::movableTargets` (same rule as `move`) feeds Move to...; root link in the People note; empty-folder text; wording "folder" everywhere on screen; "Images are not deleted."; tests now assert the exact refusal message, and the name rule is tested with the unique index dropped.
Not fixed, by design or known limit: the migration skips the sibling-name index when existing names clash (by design, the service rule applies); the left-bar tree and the picker load all folders at once (known limit, fine up to a few hundred folders); PostgreSQL `lower()` and PHP `mb_strtolower` may still differ for exotic characters beyond the cleaning above (known limit; the PHP check is the stricter one); the half-run migration test covers a table without subfolders (a real half-run happened before any subfolder could exist).
Livewire: upgraded from 3.5.20 to 3.8.15 with `composer update livewire/livewire` (only that package changed in `composer.lock`). The first try with `--with-dependencies` also lifted symfony/console to 7.4, which Laravel 11.42 cannot run (`package:discover` failed); it was reverted to the saved files and redone without that flag. wire-elements/modal 2.0.12 unchanged.

## 2026-12-22 M5 accepted
Jakob accepted M5 (Folders) after review round 1 (3 reviewers, 1 fix agent) and the browser checks, including the second-person, delete-confirm and upload-into-subfolder steps of V32. Open: merging `untangle` to `main` and pushing wait for Jakob; M6 Traits needs its own interview; issues #7, #8, #17 and #25 have no owner; not checked: phones, light mode, Firefox, Safari, two people editing one tree at the same moment (only simulated).

## 2026-12-22 M6 Ratings instead of Traits (built; review and acceptance still to do)
Decided (Jakob): Traits are removed completely (the idea of custom fields like ratings could not be made to work with sharing); the two tables are dropped with no export, so a database whose trait values matter must be copied first. In their place: a personal rating per person and image (`image_ratings`, 1 to 5 whole stars, click the same star again to clear), set only in the image Details modal. Details also shows "Average 4.3 · 3 ratings" from 2 raters on, counting only people who can see the image right now (owner and everyone with any role on a folder tree that holds it, viewers too). Nobody sees another person's number. Left out for later (Jakob): filter and sort by rating (they wait for the sorting work), ratings on cards, rating on the upload page, bulk rating.
Built on `untangle`: T6.1 removal (UI, code, uses, tests, guarded migration `2026_12_22_000003_drop_traits`), T6.2 `image_ratings` migration + `RatingService`, T6.3 Details stars and average. Deleted with Jakob's permission: the Manage Traits page and modals, `TraitService`, the models, the job, the DTOs, the enum, the factory, the Trait view components and the trait search modal.
Checked: 294 PHP tests pass (6 skipped), 39 Node tests pass; a mutation check showed the "lost access stops counting" test fails when the role check is broken (the first version of that test did not, and was strengthened). Headless Chrome at 1400 px with a second user as viewer: stars set, change and clear; the viewer rates; the owner sees "Average 4.0 · 2 ratings"; Manage menu, upload page and Details show nothing about Traits; `/manage/traits` is a 404. Throwaway folder, ratings and user removed afterwards; Jakob's Prag and Test and the 121 images were not changed.
Not checked: how the stars row looks by eye (only DOM text), phones, light mode, Firefox, Safari, two people rating at the same moment (a unique index guards it, not tested in parallel).
Open: the M6 review (light: 1 Opus breaker, 1 fix round) and Jakob's acceptance; merging and pushing `untangle`; issues #7, #8, #17, #25 have no owner.

### M6 review round 1 (2026-12-22; 1 Opus breaker; light round chosen by Jakob; fixes by the lead, no fix agent)
Clean: the counting query (checked against `Image::visibleTo`), authorisation of `set`/`clear`/`rate`, concurrency (unique index, `updateOrCreate`), the Traits removal (no leftover references, `down()` matches the old tables).
Fixed: (a) Details kept showing the average and count after the person lost access while the modal was open; `rating()` now checks `RatingService::canSee` on every render and shows nothing if access is gone; (b) the "no Traits" test for Details and the upload page could not fail (an owner with no traits); it is replaced by checks that the old files, views and route are gone, which fail on the old code; (c) added tests for opening Details without access, for the summary after access is lost, for a manager, for access through a second tree, and for a folder owner rating someone else's image filed in their folder. A mutation check (guard removed) makes the new access test fail. 301 PHP tests pass.
Accepted limit (Jakob, 2026-12-22, raised again by the breaker): with 2 raters the average reveals the other person's exact rating (average x 2 minus your own), and watching the average change as people rate extends this to about 5 raters. Jakob accepted this for family and friends. A later option: show the average only from 3 raters (hides only the simplest case) or drop the average.
Noted: the local `vendor` class map was stale after the Traits files were deleted; `composer dump-autoload` in Sail refreshed it (vendor is not in git).

## 2026-12-22 M6 accepted
Jakob accepted M6 (Ratings instead of Traits) after the light review round (1 Opus breaker) and a try-out. Open: merging `untangle` to `main` and pushing wait for Jakob; the look of the Details rating row gets its own pass later; filter and sort by rating wait for the sorting work; the two-rater average limit is accepted; issues #7, #8, #17, #25 have no owner; not checked: phones, light mode, Firefox, Safari.
