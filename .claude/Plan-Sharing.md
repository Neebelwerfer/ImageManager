# Plan: private-first ImageManager with album sharing

Depth: medium. Status: **approved. M0 (efafbff), M1 (edbb486) and M1.5 accepted and committed. M2 next (needs the D1/D3/D4 walk-through and the WSL tag-conversion test first).**
Owner: Jakob. Branch for the work: `untangle` (local only).

## Goal
ImageManager is a self-hosted image library for a few people. By default every image is private to its owner ("my eyes only"). An owner can share an **album** with another user at `view` or `edit` level. Tags belong to the user who made them, categories are private to their owner, and seeing an image never copies or hands over its metadata. First the basics (access control, upload, browse, tags, albums, delete) are made correct and tested (M0, M1); then album sharing is rebuilt on a much simpler model (M2). The old per-image sharing code is removed.

## Non-goals and out of bounds
- Not in scope: sharing categories, sharing single images outside an album, sharees adding tags/categories/traits to someone else's image, public links, comments, any other new feature.
- Not touched: login/Breeze auth flow, admin dashboard, upload Alpine JS except where a task says so, the two-modal-system situation (accepted risk C6).
- The owner's WSL database and `.env` are never touched from here. Schema changes only by NEW migrations, guarded (`hasTable`/`hasColumn`) so they tolerate schema drift on the WSL copy.

## Use cases
- **U1 Private by default.** I upload an image; no one else can see it, fetch its file, or find it. Failure: another logged-in user requests `/images/{uuid}`, `/thumbnail/{uuid}` or `/temp/{uuid}` and gets 404.
- **U2 Upload and organise.** I upload 20 images, resolve a duplicate, add tags/category/albums, finalise; they appear in my collection. Failure: one image fails, the rest still finish and the error is shown. Failure: tampered category/album/trait ids (not mine) are rejected for that image only.
- **U3 Tag search.** I search `dog -cat`; I get only my matching images. Failure: a search never returns another user's images, even with only negative terms or empty input.
- **U4 Delete and edit.** Only the owner can delete or edit an image, album, category or trait, from any entry point (action, modal, event). Failure: another user triggering any of them is refused.
- **U5 Share an album (view).** I share album "Holiday" with my sister. She sees it under "Shared with me" with my name and email, opens it, sees the images and my tags that are marked visible, not my categories, private tags or traits. She cannot delete, tag or edit. Failure: she requests an image not in an album shared with her and gets 404.
- **U6 Share an album (edit).** With edit she can add images she owns to the album and detach images from the album (detach only). Failure: she cannot delete my image, rename the album, change who it is shared with, or attach an image she does not own.
- **U7 Search scope.** My image search shows my images only; an "Include shared images" toggle adds images from albums shared with me. Failure: images from an album that is no longer shared disappear immediately.
- **U8 Tag visibility.** Tags are private by default. I mark `dog` "visible to sharees" once; sharees of albums containing my tagged images then see and can search it. Failure: a sharee searching or excluding a private tag name gets results identical to the tag not existing.
- **U9 Stop sharing.** I stop sharing; she loses access at once; her images that she had added to my album leave it.
- **U10 Unsorted view.** I can list my images that are in no album (a query, not an album). Images may stay standalone.
- **U11 Aligned views.** Pages and modals look tidy at desktop width: things line up, spacing is consistent, nothing overflows. Phone width is not a goal. Failure: a page has overlapping, clipped or misaligned elements, or a fix changes behaviour.

## Context (code after merge, main @ 7a1dc8e)
Laravel 11 + Livewire 3, Postgres/Redis/Reverb/Meilisearch in Sail. Untested, no runnable baseline yet; only the Breeze tests exist and only `UserFactory`. Old sharing: `shared_images`, `shared_source`, `shared_collections` (type, resource_id), `is_shared` flags, `shared_image` FK columns on image_tags/album_images/image_traits, jobs `ShareCategoryImages`/`StopSharingCategory`, `SharedResourceService`, sharing modals, `ownedOrShared` scopes. Tags are global with a unique name; `image_tags.personal` is per image. Details: `.claude/notes/`, known issues: `.claude/decisions.md`.

## Contract
- **Access function** `ImageAccess` (name may change): `albumLevel(User, Album): none|view|edit|owner` and `canSee(User, Image): bool`. Image visible to a user = they own it, OR it is in an album they own, OR it is in an album shared with them. Per-image actions (delete, tag, category, traits, rename) are owner-of-image only. Album actions (rename, delete, share/unshare) are album-owner only. Edit level: attach images the user owns, detach any image from that album.
- **Scopes**: `Image::ownedBy($user)`, `Image::visibleTo($user)` replace `owned/shared/ownedOrShared`. Used by controllers, Livewire (actions, modal `mount()`, event listeners, page `mount()`), queries, jobs.
- **Errors**: unauthorised access to another user's file or record returns 404.
- **Tables (new migrations)**
  - M1: drop `shared_images`, `shared_source`, the `shared_image` columns, `is_shared` columns. Keep `image_tags.personal` and the album rows of `shared_collections` until M2 converts them.
  - M2: `shared_collections` becomes albums only: delete category rows; add `album_id` (FK albums, cascade) filled from `resource_id`; drop `type`, `resource_id`, `shared_by_user_id`; `level` in {view, edit}; unique (album_id, shared_with_user_id). `tags` gain `owner_id` and `visibility` (`private`|`sharees`), global unique name replaced by unique (owner_id, name), names stored lowercase.
  - Tag data conversion: one tag per (name, owner of the images using it); visibility `sharees` only if every use by that owner was `personal=false`, else `private`. Tags and traits put on an image by someone other than its owner are dropped (data loss accepted). Existing individual-image shares are dropped (accepted).
- **Search**: terms match part of a tag name (partial), case-insensitive; `-term` excludes tags whose name contains the term; several positive terms = any of them. Positive and negative terms match only tags the viewer may see (own tags + `visibility=sharees` tags of images they can see). Traits are never visible to sharees; trait search covers own images only.
- **Sharing rules**: `level` must be view|edit; no sharing with yourself or twice; unknown email shows "User not found" (accepted). A contributor's images leave the album when their share ends. Only images you own can be attached to an album (also your own albums). Tags are no longer auto-pruned (`Tags::prunable` and its schedule removed).
- **Channels**: `upload.*` and `Image.{uuid}` broadcast channels are authorised (private) or removed.

## Approach (hard-to-reverse decisions)
- Share albums only; access derived at query time, nothing copied. Rejected: per-image share rows with sources.
- Tags per user, one visibility flag per tag, private by default. Rejected: per tag-on-image flag, per-image all-or-nothing, global tags.
- Categories owner-private. Rejected: shareable categories.
- Partial (substring), case-insensitive tag matching, as before but case-insensitive. Rejected: whole-name only (D2, reversed 2026-12-17 by Jakob: typing `lan` must find `landscape`). Privacy does not depend on the match type: a search only ever sees tags the viewer may see.
- Remove old sharing outright via guarded new migrations; git history is the archive. Rejected: parking on a branch.
- Images may be standalone; no forced albums.

## Concerns
- C1 Nothing runnable or tested. -> T0.1, V0.
- C2 WSL data conversion (global tags to per-user, sharee-added metadata dropped, individual shares dropped). -> T2.1, V9; owner runs it on a copy of the WSL DB first. Accepted loss: sharee-added metadata and individual-image shares. Owner: Jakob.
- C3 WSL schema may differ from a fresh migrate (upload migration was edited in place). Accepted risk, reduced by guarded migrations. Owner: Jakob.
- C4 Search leaking tags or other users' images. -> T1.5, V3, V8.
- C5 Upload rewrite untested, dead `ImageUploadStates` refs, tampered ids in finalise. -> T0.2, T1.6, V2.
- C6 Two modal systems. Accepted risk, no change.
- C7 Livewire entry points trust client ids (modal mounts, event listeners, public arrays). -> T1.4, V4, V5.
- C8 Public broadcast channels. -> T1.6.
- C9 Tests need real encrypted files and Postgres. -> T0.1.

## Autonomy
Demo and acceptance at each milestone. Stop and ask when: a use case or the contract must change; a task is blocked twice; a check cannot pass; something out of bounds would be touched; a git operation not listed under Permissions is needed.

## Permissions
Exemptions beyond `~/.claude/CLAUDE.md`:
- Create branch `untangle` and commit to it after each accepted milestone (no push, no merge to main without asking).
- Delete files this plan removes: the old sharing models, services, jobs, modals, views, enums, `SharedWithList`, `Support/Shared/*`, and `Tags::prunable`. Nothing else.
- Run `php artisan migrate` and tests only against a throwaway test DB in Sail with its own COMPOSE_PROJECT_NAME, never against the owner's WSL data.

## Model usage
Build in the main session (default model). Reviews use opus ("strongest" = opus, see `~/.claude/CLAUDE.md`): 1 reviewer for M0 and M1, none for M1.5 (visual only; the owner's eye is the check), 2 (breaker + fit) for M2 because access control is security critical; 1 review-fix round per milestone; final whole-result review with 2 agents. The setup is confirmed with the owner before each launch. Plan review is done (1 agent, 15 findings, all handled).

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
- T2.2 `ImageAccess`/`visibleTo` with album levels; share/unshare service with validation; Share modal; "Shared with me" (owner name+email); "Include shared images" toggle. Check V5, V6, V7.
- T2.3 Tag `visibility` toggle with warning; sharee tag display and search limited to visible tags; traits hidden. Check V8.
- T2.4 Edit-level actions (attach own, detach any); remove contributor images when their share ends. Check V6.

**M3 Browser-side upload (FUTURE, after M2; not approved for building until it has its own interview)**
Idea (Jakob): do most data setup and the downscale in the browser, so the server need not be fast and uploads are more robust. Would remove staging tables, job chains, polling, Reverb upload events and the 30-minute prune, and replace the review page (which also fixes issue #19).
Open questions, to settle before M3 starts:
- Keep original files? (If yes, the browser must upload both, or the server keeps only the scaled copy.) Owner: Jakob.
- Duplicate check: reimplement the 16x16 perceptual hash in JS, change the hash and re-hash the library, or check after upload and reject? Owner: Jakob.
- Formats and memory: HEIC/RAW not decodable in browsers; large batches on phones. Needs a server fallback.
- Server still validates every upload (type, size, ownership); the client is not trusted.

## Verification
- V0 `php artisan test` runs in Sail against a throwaway Postgres DB; baseline green with skipped known-bug tests listed. Fails if the app cannot boot.
- V1 B requests A's `/images`, `/thumbnail`, `/temp` and gets 404; A gets 200 (U1).
- V2 Upload 3 images incl. one duplicate -> review -> finalise; images appear; a forced failure leaves the others done; tampered category/album/trait ids are rejected per image (U2).
- V3 Search `a -b`, only `-b`, empty, odd case; never returns another user's image (U3).
- V4 B cannot delete or edit A's image, album, category or trait via action, modal mount or event; includes opening the edit modal for A's album (U4).
- V5 View share: B sees the album's images, owner name/email, visible tags only; cannot fetch images outside the album; cannot delete or tag; cannot fire `deleteImage` (U5).
- V6 Edit share: B attaches own image and detaches; cannot attach an image she does not own, cannot delete A's image, rename or reshare; invalid level, self-share and double share refused (U6).
- V7 Search toggle: off = own only, on = plus shared; unshare removes immediately and removes the contributor's images from the album (U7, U9).
- V8 Tag visibility: results for a sharee searching/excluding a private tag are identical with or without that tag; flipping to `sharees` makes it appear; same tag name from two users stays separate; traits never shown (U8, C4).
- V9 Migration: migrate to just before the M2 migrations, seed old-shape data (global tags, personal flags, category and album share rows, sharee-added tags), run the rest, assert the Contract's conversion rules. Does not cover WSL drift (C3).
- V10 Unsorted view lists only my images in no album (U10).
- V11 Every page and modal listed in T1.8 re-walked at desktop width: no overlap or clipping; `git diff` of M1.5 shows only view/CSS/layout files and no PHP logic; test suite still green (U11). Judged by eye by the owner; not automated.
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
- OPEN (Jakob, before T2.1): run the tag conversion on a copy of the WSL DB.
- 2026-12-17 Jakob: approved the plan; accepted M0; M0 gets 1 opus reviewer; added M3 (browser-side upload, future) and narrowed T1.6 to security only.
- OPEN (Jakob, before M3): keep originals or not.
