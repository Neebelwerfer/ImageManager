// Alpine component for the browser-side upload page (M3 T3.5). Glue only: the size maths lives in
// ImageProcessor.js and the sending rules in UploadQueue.js, both tested with Node.
import { prepareThumbnail, prepareScaledCopy, UnsupportedImageError } from './ImageProcessor';
import { UploadQueue, resultFromResponse } from './UploadQueue';

const THUMBNAILS_AT_ONCE = 2; // decoding is memory hungry; two keeps the tab responsive with hundreds of files
const DUP_PERCENT_MIN = 50;
const DUP_PERCENT_MAX = 100;
const DUP_PERCENT_DEFAULT = 95;
// Same rules as TagService (the server stays the authority; this only saves a round trip).
const TAG_MIN_CHARS = 3;
const TAG_MAX_CHARS = 50;

// Page-only card states (before Upload is pressed); after that the queue's states are used.
const Preparing = 'preparing';
const Ready = 'ready';
const Unsupported = 'unsupported';

export default (config) => {
// The queue stays outside Alpine's reactivity: Alpine wraps data in proxies, and a proxy can not call the queue's private methods.
let queue = null;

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
    needsLogin: false,
    version: 0, // bumped on every queue change so the summary and buttons re-evaluate (the queue itself is not reactive)
    thumbnailsRunning: 0,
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
        window.addEventListener('beforeunload', this.onBeforeUnload);
        document.addEventListener('livewire:navigate', this.onNavigate);
        // The category/album picker names its event "<type><context.event>"; the plain names are what it sends without a context.
        for (const name of ['categoryUploadPage', 'categorySelected']) window.addEventListener(name, this.onCategory);
        for (const name of ['albumUploadPage', 'albumSelected']) window.addEventListener(name, this.onAlbum);
    },

    destroy() {
        window.removeEventListener('beforeunload', this.onBeforeUnload);
        document.removeEventListener('livewire:navigate', this.onNavigate);
        for (const name of ['categoryUploadPage', 'categorySelected']) window.removeEventListener(name, this.onCategory);
        for (const name of ['albumUploadPage', 'albumSelected']) window.removeEventListener(name, this.onAlbum);
        this.cards.forEach((c) => c.thumbUrl && URL.revokeObjectURL(c.thumbUrl));
    },

    // ---------- adding files ----------

    addFiles(fileList) {
        if (this.started) return;
        for (const file of fileList) {
            this.cards.push({
                id: crypto.randomUUID(), file, thumbUrl: null, thumbnail: null,
                state: Preparing, error: null, progress: 0, matches: [], showMatches: false,
                selected: false, detailsOpen: false, category: null, tags: [], albums: [],
            });
        }
        this.pumpThumbnails();
    },

    pumpThumbnails() {
        while (this.thumbnailsRunning < THUMBNAILS_AT_ONCE) {
            const card = this.cards.find((c) => c.state === Preparing && !c.preparing);
            if (!card) return;
            card.preparing = true;
            this.thumbnailsRunning++;
            prepareThumbnail(card.file)
                .then(({ thumbnail }) => { card.thumbnail = thumbnail; card.thumbUrl = URL.createObjectURL(thumbnail); card.state = Ready; })
                .catch((e) => { card.state = Unsupported; card.error = e instanceof UnsupportedImageError ? e.message : 'This file type is not supported'; })
                .finally(() => { this.thumbnailsRunning--; this.pumpThumbnails(); });
        }
    },

    // ---------- selection and toolbar ----------

    selectAll(on) { this.cards.forEach((c) => (c.selected = on)); },
    clickCard(card) { if (!this.started) card.selected = !card.selected; },
    selectedCards() { return this.cards.filter((c) => c.selected && c.state !== Unsupported); },
    selectedCount() { return this.cards.filter((c) => c.selected).length; },
    allSelected() { return this.cards.length > 0 && this.cards.every((c) => c.selected); },

    setCategory(selection) {
        const category = selection && selection.id ? { id: selection.id, name: selection.name } : null;
        this.selectedCards().forEach((c) => (c.category = category));
    },
    addAlbum(selection) {
        if (!selection?.id) return;
        this.selectedCards().forEach((c) => { if (!c.albums.some((a) => a.id === selection.id)) c.albums.push({ id: selection.id, name: selection.name }); });
    },
    openTagModal() { this.tagInput = ''; this.tagError = ''; this.tagModalOpen = true; this.$nextTick(() => this.$refs.tagInput?.focus()); },
    submitTag() {
        const tag = this.tagInput.trim().toLowerCase();
        if (/\s/.test(tag)) this.tagError = "A tag can't have a space in the middle";
        else if (tag.startsWith('-')) this.tagError = "A tag can't start with a dash";
        else if (tag.length < TAG_MIN_CHARS) this.tagError = `A tag needs at least ${TAG_MIN_CHARS} characters`;
        else if (tag.length > TAG_MAX_CHARS) this.tagError = `A tag can be at most ${TAG_MAX_CHARS} characters`;
        else {
            this.selectedCards().forEach((c) => { if (!c.tags.includes(tag)) c.tags.push(tag); });
            this.tagModalOpen = false;
            return;
        }
    },
    settingsSummary() {
        return this.dupMode === 'off' ? 'Duplicate check: off' : this.dupMode === 'exact' ? 'Duplicate check: exact' : `Duplicate check: ${this.normalisedPercent()}%`;
    },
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
    canUpload() { return !this.started && this.readyCount() > 0 && this.preparingCount() === 0; },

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
            card.state = item.state; card.error = item.error; card.matches = item.matches;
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
    continueAfterLogin() { this.needsLogin = false; queue.resume(); },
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
        return parts.join(', ');
    },

    async sendOne(item) {
        let scaled;
        try {
            scaled = await prepareScaledCopy(item.file);
        } catch (e) {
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
            xhr.onerror = () => resolve({ kind: 'error', message: 'Network error. Check your connection and press Retry.' });
            xhr.send(form);
        });
    },
};
};
