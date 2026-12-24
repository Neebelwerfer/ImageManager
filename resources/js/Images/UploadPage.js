// Alpine component for the browser-side upload page (M3 T3.5). Glue only: the size maths lives in
// ImageProcessor.js and the sending rules in UploadQueue.js, both tested with Node.
import { prepareThumbnail, prepareScaledCopy, UnsupportedImageError } from './ImageProcessor';
import { UploadQueue, resultFromResponse } from './UploadQueue';
import { fileProblem, csrfTokenFromHtml } from './UploadChecks';
import { findBatchCopies, sha256Hex } from './BatchCopies';
import { newId } from './NewId';
import { categoryFrom, addAlbumTo, addTagTo, distinctTags, distinctAlbums, removeTagFrom, removeAlbumFrom } from './CardEdits';

const THUMBNAILS_AT_ONCE = 2; // decoding is memory hungry; two keeps the tab responsive with hundreds of files
const DUP_PERCENT_MIN = 50;
const DUP_PERCENT_MAX = 100;
const DUP_PERCENT_DEFAULT = 95;

// Page-only card states (before Upload is pressed); after that the queue's states are used.
const Preparing = 'preparing';
const Ready = 'ready';
const Unsupported = 'unsupported';
const Skipped = 'skipped'; // same name as the queue's state, so the card looks the same
const BATCH_COPY_NOTE = 'Identical to another image in this batch';

export default (config) => {
// The queue stays outside Alpine's reactivity: Alpine wraps data in proxies, and a proxy can not call the queue's private methods.
let queue = null;
// SHA-256 per card id, made only when two files have the same size; outside Alpine for the same reason as the queue.
const fileHashes = new Map();

return {
    cards: [],
    dupMode: 'confidence',
    dupPercent: DUP_PERCENT_DEFAULT,
    started: false,
    settingsOpen: false,
    reviewCard: null, // the duplicate card whose matches are shown in the review modal
    tagModalOpen: false,
    tagInput: '',
    tagError: '',
    tagTargetId: null, // the card the tag modal was opened for from its panel; null = the selected cards (toolbar)
    pendingCardId: null, // the card whose category/folder picker is open (set by pickForCard)
    bulkRemove: null, // 'tag' or 'folder' while the row for taking one off the selected cards is open
    needsLogin: false,
    loginCheckMessage: '',
    version: 0, // bumped on every queue change so the summary and buttons re-evaluate (the queue itself is not reactive)
    thumbnailsRunning: 0,
    batchChecksRunning: 0,
    csrf: document.querySelector('meta[name="csrf-token"]').content,

    init() {
        queue = new UploadQueue({
            send: (item) => this.sendOne(item),
            concurrency: config.concurrency,
            onChange: () => this.syncFromQueue(),
        });

        this.onBeforeUnload = (e) => { if (this.unsentCount() > 0) { e.preventDefault(); e.returnValue = ''; } };
        this.onNavigate = (e) => {
            if (this.unsentCount() > 0 && !confirm(`${this.unsentCount()} images are not uploaded yet and will be lost. Leave this page?`)) e.preventDefault();
        };
        this.onCategory = (e) => this.setCategory(e.detail?.selection);
        this.onAlbum = (e) => this.addAlbum(e.detail?.selection);
        // The pickers opened from one card's panel answer with their own event names, so they never touch the selection.
        this.onCardCategory = (e) => this.setCardCategory(e.detail?.selection);
        this.onCardAlbum = (e) => this.addCardAlbum(e.detail?.selection);
        window.addEventListener('beforeunload', this.onBeforeUnload);
        document.addEventListener('livewire:navigate', this.onNavigate);
        // The category/album picker names its event "<type><context.event>"; the plain names are what it sends without a context.
        for (const name of ['categoryUploadPage', 'categorySelected']) window.addEventListener(name, this.onCategory);
        for (const name of ['albumUploadPage', 'albumSelected']) window.addEventListener(name, this.onAlbum);
        window.addEventListener('categoryUploadCard', this.onCardCategory);
        window.addEventListener('albumUploadCard', this.onCardAlbum);
    },

    destroy() {
        window.removeEventListener('beforeunload', this.onBeforeUnload);
        document.removeEventListener('livewire:navigate', this.onNavigate);
        for (const name of ['categoryUploadPage', 'categorySelected']) window.removeEventListener(name, this.onCategory);
        for (const name of ['albumUploadPage', 'albumSelected']) window.removeEventListener(name, this.onAlbum);
        window.removeEventListener('categoryUploadCard', this.onCardCategory);
        window.removeEventListener('albumUploadCard', this.onCardAlbum);
        this.cards.forEach((c) => c.thumbUrl && URL.revokeObjectURL(c.thumbUrl));
    },

    // ---------- adding files ----------

    addFiles(fileList) {
        if (this.started) return;
        const limits = { originalMaxBytes: config.originalMaxBytes, originalMimeTypes: config.originalMimeTypes };
        for (const file of fileList) {
            // Too big or a known wrong type: refuse before spending time and memory on decoding it.
            const problem = fileProblem(file, limits);
            this.cards.push({
                id: newId(), file, thumbUrl: null, thumbnail: null,
                state: problem ? Unsupported : Preparing, error: problem, retryable: false, progress: 0, matches: [], showMatches: false,
                selected: false, detailsOpen: false, category: null, tags: [], albums: [],
            });
        }
        this.pumpThumbnails();
        this.markBatchCopies();
    },

    /** A file byte-identical to one already in the list is skipped, so one batch never sends the same file twice. */
    async markBatchCopies() {
        this.batchChecksRunning++;
        try {
            const candidates = this.cards.filter((c) => c.state === Preparing || c.state === Ready);
            const hashOf = async (entry) => {
                if (!fileHashes.has(entry.id)) {
                    // Any failure (no crypto.subtle, unreadable file) just means "not checked": the server still checks Exact.
                    fileHashes.set(entry.id, entry.file.arrayBuffer().then((bytes) => sha256Hex(bytes)).catch(() => null));
                }
                return fileHashes.get(entry.id);
            };
            const copyIds = await findBatchCopies(candidates.map((c) => ({ id: c.id, sizeBytes: c.file.size, file: c.file })), hashOf);
            for (const card of this.cards) {
                if (copyIds.has(card.id) && (card.state === Preparing || card.state === Ready)) {
                    card.state = Skipped;
                    card.error = BATCH_COPY_NOTE;
                    card.selected = false;
                }
            }
        } finally {
            this.batchChecksRunning--;
        }
    },

    pumpThumbnails() {
        while (this.thumbnailsRunning < THUMBNAILS_AT_ONCE) {
            const card = this.cards.find((c) => c.state === Preparing && !c.preparing);
            if (!card) return;
            card.preparing = true;
            this.thumbnailsRunning++;
            prepareThumbnail(card.file)
                .then(({ thumbnail }) => {
                    // Removed while its thumbnail was made: no object URL, it would never be revoked.
                    if (!this.cards.some((c) => c.id === card.id)) return;
                    card.thumbnail = thumbnail;
                    card.thumbUrl = URL.createObjectURL(thumbnail);
                    if (card.state === Preparing) card.state = Ready; // a batch copy stays skipped, but shows its picture
                })
                .catch((e) => {
                    if (card.state !== Preparing) return;
                    card.state = Unsupported;
                    card.error = e instanceof UnsupportedImageError ? e.message : 'This file type is not supported';
                })
                .finally(() => { this.thumbnailsRunning--; this.pumpThumbnails(); });
        }
    },

    // ---------- selection and toolbar ----------

    selectAll(on) { this.cards.forEach((c) => (c.selected = on)); },
    clickCard(card) { if (!this.started) card.selected = !card.selected; },
    selectedCards() { return this.cards.filter((c) => c.selected && c.state !== Unsupported && c.state !== Skipped); },
    selectedCount() { return this.cards.filter((c) => c.selected).length; },
    allSelected() { return this.cards.length > 0 && this.cards.every((c) => c.selected); },

    setCategory(selection) {
        const category = categoryFrom(selection);
        this.selectedCards().forEach((c) => (c.category = category));
    },
    addAlbum(selection) {
        this.selectedCards().forEach((c) => addAlbumTo(c, selection));
    },
    openTagModal() { this.tagTargetId = null; this.showTagModal(); },
    openTagModalFor(card) { this.tagTargetId = card.id; this.showTagModal(); },
    showTagModal() { this.tagInput = ''; this.tagError = ''; this.tagModalOpen = true; this.$nextTick(() => this.$refs.tagInput?.focus()); },
    tagTargets() { return this.tagTargetId ? this.cards.filter((c) => c.id === this.tagTargetId) : this.selectedCards(); },
    submitTag() {
        let problem = '';
        this.tagTargets().forEach((c) => { problem = addTagTo(c, this.tagInput) || problem; });
        this.tagError = problem;
        if (!problem) this.tagModalOpen = false;
    },
    settingsSummary() {
        return this.dupMode === 'off' ? 'Duplicate check: off' : this.dupMode === 'exact' ? 'Duplicate check: exact' : `Duplicate check: ${this.normalisedPercent()}%`;
    },
    // Details panel, one card: change or add a value (the pickers answer with the *UploadCard events above).
    pickForCard(card, type) {
        this.pendingCardId = card.id;
        this.$dispatch('modalOpen', { name: 'collection-selection', context: type === 'category' ? { type, noOption: true, event: 'UploadCard' } : { type, event: 'UploadCard' } });
    },
    pendingCard() { return this.started ? null : (this.cards.find((c) => c.id === this.pendingCardId) ?? null); },
    setCardCategory(selection) { const card = this.pendingCard(); if (card) card.category = categoryFrom(selection); this.pendingCardId = null; },
    addCardAlbum(selection) { const card = this.pendingCard(); if (card) addAlbumTo(card, selection); this.pendingCardId = null; },
    // The multiselect bar: take one tag or folder off every selected card (a wrong bulk choice, undone in one step).
    toggleBulkRemove(kind) { this.bulkRemove = this.bulkRemove === kind ? null : kind; },
    bulkTags() { return distinctTags(this.selectedCards()); },
    bulkAlbums() { return distinctAlbums(this.selectedCards()); },
    removeTagFromSelected(tag) { removeTagFrom(this.selectedCards(), tag); },
    removeAlbumFromSelected(albumId) { removeAlbumFrom(this.selectedCards(), albumId); },
    // Details panel: take one value off a single, still unsent card.
    removeTag(card, tag) { card.tags = card.tags.filter((t) => t !== tag); },
    removeAlbum(card, albumId) { card.albums = card.albums.filter((a) => a.id !== albumId); },
    clearCategory(card) { card.category = null; },
    removeSelected() {
        if (this.started) return;
        this.cards.filter((c) => c.selected).forEach((c) => c.thumbUrl && URL.revokeObjectURL(c.thumbUrl));
        this.cards = this.cards.filter((c) => !c.selected);
    },

    // ---------- uploading ----------

    readyCount() { return this.cards.filter((c) => c.state === Ready).length; },
    preparingCount() { return this.cards.filter((c) => c.state === Preparing).length; },
    unsupportedCount() { return this.cards.filter((c) => c.state === Unsupported).length; },
    batchCopyCount() { return this.cards.filter((c) => c.state === Skipped && c.error === BATCH_COPY_NOTE).length; },
    // Waits for the batch copy check too, so a copy can not be sent before it is found.
    canUpload() { return !this.started && this.readyCount() > 0 && this.preparingCount() === 0 && this.batchChecksRunning === 0; },

    normalisedPercent() {
        const value = Math.round(Number(this.dupPercent));
        return Number.isFinite(value) ? Math.min(DUP_PERCENT_MAX, Math.max(DUP_PERCENT_MIN, value)) : DUP_PERCENT_DEFAULT;
    },

    upload() {
        if (!this.canUpload()) return;
        this.dupPercent = this.normalisedPercent();
        this.started = true;
        this.selectAll(false);
        queue.add(this.cards.filter((c) => c.state === Ready).map((c) => ({
            id: c.id, file: c.file, thumbnail: c.thumbnail,
            categoryId: c.category?.id ?? null, tags: [...c.tags], albumIds: c.albums.map((a) => a.id),
        })));
        queue.start();
    },

    unsentCount() {
        const queued = this.started ? queue.unsentCount() : 0;
        return queued + (this.started ? 0 : this.cards.filter((c) => c.state === Ready || c.state === Preparing).length);
    },

    syncFromQueue() {
        for (const card of this.cards) {
            const item = queue.items.get(card.id);
            if (!item) continue;
            card.state = item.state; card.error = item.error; card.retryable = item.retryable; card.matches = item.matches;
            if (item.state === 'done') card.progress = 100;
        }
        this.needsLogin = queue.pausedForLogin;
        this.version++;
    },

    cardOf(id) { return this.cards.find((c) => c.id === id); },
    retry(card) { card.progress = 0; queue.retry(card.id); },
    uploadAnyway(card) { card.progress = 0; queue.uploadAnyway(card.id); },
    skip(card) { queue.skip(card.id); },
    skipReviewed() { const card = this.reviewCard; this.reviewCard = null; if (card) this.skip(card); },
    uploadAnywayReviewed() { const card = this.reviewCard; this.reviewCard = null; if (card) this.uploadAnyway(card); },
    skipAllDuplicates() { queue.skipAllDuplicates(); },
    /**
     * Logging in again (in another tab) makes a new session and CSRF token, so resending with the old token would
     * get 419 forever. Load this page again to read the new token; a redirect means the user is still logged out.
     */
    async continueAfterLogin() {
        this.loginCheckMessage = '';
        let token = null;
        try {
            const response = await fetch(window.location.href, { credentials: 'same-origin', headers: { Accept: 'text/html' } });
            if (response.ok && !response.redirected) token = csrfTokenFromHtml(await response.text());
        } catch {
            this.loginCheckMessage = 'Could not reach the server. Check your connection and press Continue again.';
            return;
        }
        if (!token) {
            this.loginCheckMessage = 'Still logged out. Log in first, then press Continue.';
            return;
        }
        this.csrf = token;
        this.needsLogin = false;
        queue.resume();
    },
    duplicateCount() { return this.cards.filter((c) => c.state === 'duplicate').length; },

    finished() { this.version; return this.started && queue.isIdle() && !this.needsLogin; },
    summaryText() {
        this.version;
        const s = queue.summary();
        const parts = [`${s.done} uploaded`];
        if (s.skipped) parts.push(`${s.skipped} skipped`);
        if (s.failed) parts.push(`${s.failed} failed`);
        if (s.duplicate) parts.push(`${s.duplicate} possible duplicates waiting for you`);
        if (this.unsupportedCount()) parts.push(`${this.unsupportedCount()} not supported`);
        if (this.batchCopyCount()) parts.push(`${this.batchCopyCount()} identical copies left out`);
        return parts.join(', ');
    },

    async sendOne(item) {
        let scaled;
        try {
            scaled = await prepareScaledCopy(item.file);
        } catch (e) {
            // Not retryable: the same file decodes the same way next time.
            return { kind: 'invalid', message: e instanceof UnsupportedImageError ? e.message : 'The image could not be prepared' };
        }

        const form = new FormData();
        form.append('id', item.id);
        form.append('original', item.file, item.file.name);
        form.append('scaled', scaled, 'scaled.webp');
        form.append('thumbnail', item.thumbnail, 'thumbnail.webp');
        if (item.categoryId) form.append('category', item.categoryId);
        item.tags.forEach((t) => form.append('tags[]', t));
        item.albumIds.forEach((a) => form.append('albums[]', a));
        form.append('dup_mode', this.dupMode);
        form.append('dup_percent', this.normalisedPercent());
        form.append('force', item.force ? '1' : '0');

        return new Promise((resolve) => {
            const xhr = new XMLHttpRequest();
            xhr.open('POST', config.endpoint);
            xhr.setRequestHeader('Accept', 'application/json');
            xhr.setRequestHeader('X-CSRF-TOKEN', this.csrf);
            xhr.upload.onprogress = (e) => {
                const card = this.cardOf(item.id);
                if (card && e.lengthComputable) card.progress = Math.round((e.loaded / e.total) * 100);
            };
            xhr.onload = () => {
                let body = null;
                try { body = JSON.parse(xhr.responseText); } catch { /* not JSON, e.g. an error page */ }
                resolve(resultFromResponse(xhr.status, body));
            };
            xhr.onerror = () => resolve({ kind: 'error', message: 'Network error. Check your connection and press Retry.', retryable: true });
            xhr.send(form);
        });
    },
};
};
