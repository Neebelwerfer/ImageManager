// The endless grid. One Alpine scope on the page holds the toolbar and the cards, so the selection bar and the Options
// menu talk to the grid directly. The server sends the ordered ids once (GET grid/list), the cards' small extras come in
// chunks as the bottom marker nears the screen (GET grid/cards); a thumbnail's address needs only the id.
import { safeStorage } from './SafeStorage.js';
import { CARD_CHUNK_SIZE, LOAD_AHEAD_PX, buildQuery, countToShow, firstVisibleIndex, forgetPlace, imageFromSearch, indexAfterReload, listAddress, loadSnapshot, nextChunk, placeKey, recallPlace, rememberPlace, saveSnapshot, snapshotKey, stepIndex, withImage } from './GridLogic.js';

/**
 * config = { listUrl, cardsUrl, params: { source, id?, tags?, view?, unsorted?, shared? }, thumbnailUrl: '/thumbnail/',
 *            imageUrl: '/images/' (the full-size picture), chunkSize? (cards per request, from the server), userId? (whose snapshot may be shown), details?: false hides the round "i", alwaysSelect?: true makes every click a tick }
 * deps are for tests: fetch, storage, window-like (location, setTimeout), observer factory.
 */
export default (config, deps = {}) => {
    const fetchJson = deps.fetch ?? ((url) => window.fetch(url, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' }));
    const storage = deps.storage ?? safeStorage('sessionStorage');
    // The place of a list is remembered under the page's address without ?image=, so Single view does not make a second place.
    const addressNow = deps.address ?? (() => listAddress(window.location.pathname, window.location.search));
    const where = deps.where ?? (() => window.location);
    const history_ = deps.history ?? (() => window.history);
    const scroll = deps.scroll ?? { get: () => window.scrollY, set: (y) => window.scrollTo(0, y) };
    const preload = deps.preload ?? ((uuid) => { const img = new Image(); img.src = config.imageUrl + uuid; });
    // The marker is watched by the browser; a test hands in a fake that just remembers the callback.
    const makeObserver = deps.makeObserver ?? ((onNear) => new IntersectionObserver((entries) => entries.some((e) => e.isIntersecting) && onNear(), { rootMargin: `0px 0px ${LOAD_AHEAD_PX}px 0px` }));

    // The server fixes how many cards one request may carry; it sends the number, so both sides cannot drift apart.
    const chunkSize = config.chunkSize ?? CARD_CHUNK_SIZE;

    const askLivewire = deps.livewire ?? ((name, payload) => window.Livewire.dispatch(name, payload));

    // While a grid page is on screen the browser must not move the scroll by itself on Back/Forward: the grid restores its own
    // place. (With the default, a long list jumped to the scroll of another page's history entry.) Counted, since pages swap.
    const takeScrollControl = () => { window.__gridPages = (window.__gridPages ?? 0) + 1; if ('scrollRestoration' in window.history) window.history.scrollRestoration = 'manual'; };
    const giveScrollControlBack = () => setTimeout(() => { window.__gridPages = Math.max(0, (window.__gridPages ?? 1) - 1); if (window.__gridPages === 0 && 'scrollRestoration' in window.history) window.history.scrollRestoration = 'auto'; }, 0);

    let observer = null;
    let generation = 0; // each reload bumps it, so an answer to an older question is thrown away

    return {
        params: { ...config.params },
        config_details: config.details !== false,
        ids: [],
        total: 0,
        truncated: false,
        cards: [],
        consumed: 0, // how many of the ids have been asked for; cards can be fewer when the server no longer shows one
        listReady: false,
        scrollBeforeSingle: null, // where the page was scrolled when Single view opened; closing puts it back
        singleChrome: true, // the bars of Single view are shown (a tap on the picture hides them, like a zoom)
        single: null, // index in `ids` of the image open in Single view, or null
        singlePushed: false, // did opening Single view add a history entry (so closing it can go back)?
        loading: false,
        error: '',
        selectMode: config.alwaysSelect === true, // Recently deleted: a card is always a tick box
        selected: {},
        selectedCount: 0,

        init() {
            takeScrollControl();
            if (this.applySnapshot()) this.refreshQuietly(); else this.loadList({ restore: true });
            this.pagePath = where().pathname;
            this.ownAddress = addressNow();
            // Back/Forward between the entries of THIS page (the list and its ?image= entries) is ours: Livewire must not swap in
            // its saved copy of the page, which would reload the grid and lose the scroll. Entries of other pages stay Livewire's.
            // app.js owns the one popstate listener (registered before Livewire's, so it runs first) and asks us.
            this.onPop = () => {
                // Same page AND same list (search, view): two entries of one path with different lists, such as a search and the
                // unfiltered page opened from a link, are two pages for Livewire.
                if (where().pathname !== this.pagePath || listAddress(where().pathname, where().search) !== this.ownAddress) return false;
                this.syncSingleFromAddress();

                return true;
            };
            window.__gridPopHandler = this.onPop;
            if (!this.$refs?.sentinel) return;
            observer = makeObserver(() => this.loadMore());
            observer.observe(this.$refs.sentinel);
            this.leaving = () => this.rememberPlaceNow();
            window.addEventListener('pagehide', this.leaving);
            document.addEventListener('livewire:navigating', this.leaving);
        },

        destroy() {
            observer?.disconnect();
            giveScrollControlBack();
            if (window.__gridPopHandler === this.onPop) window.__gridPopHandler = null;
            if (this.leaving) {
                window.removeEventListener('pagehide', this.leaving);
                document.removeEventListener('livewire:navigating', this.leaving);
            }
        },

        // ---------- the list and the cards ----------

        /** Asks for the ids of the current list, then draws the first chunk (or as many as were drawn before / remembered). */
        async loadList({ restore = false, keepExtent = false } = {}) {
            const mine = ++generation;
            const keepCount = keepExtent ? this.consumed : 0;
            this.error = '';
            this.loading = true;
            try {
                const answer = await this.ask(`${config.listUrl}?${buildQuery(this.params)}`);
                if (mine !== generation) return;
                const openUuid = this.single === null ? null : this.ids[this.single];
                const wasSingle = this.single;
                this.ids = answer.ids;
                this.total = answer.total;
                this.truncated = answer.truncated;
                // A new search starts empty. A reload that keeps the extent (after a bulk action, a delete, a change found on Back) draws
                // into a side list and swaps it in when ready: emptying the grid first collapses the page and throws the scroll to the top.
                if (!keepExtent) {
                    this.cards = [];
                    this.consumed = 0;
                }
                this.pruneSelection();
                this.listReady = true;
                if (wasSingle !== null) {
                    this.single = indexAfterReload(openUuid, wasSingle, this.ids);
                    if (this.single === null) this.leaveSingleAddress();
                    else if (this.ids[this.single] !== openUuid) this.afterSingleMoved('replace'); // the address must name the image now shown
                } else {
                    this.syncSingleFromAddress();
                }

                const place = restore ? this.takeRememberedPlace() : null;
                const target = keepExtent ? { cards: [], consumed: 0 } : this;
                await this.drawUntil(Math.max(keepCount, place === null ? 0 : countToShow(place, this.ids.length, chunkSize)) || chunkSize, mine, target);
                if (target !== this && mine === generation) {
                    this.cards = target.cards;
                    this.consumed = target.consumed;
                }
                if (place !== null && mine === generation) this.scrollToCard(place);
            } catch (e) {
                if (mine === generation) this.error = e.message || 'The images could not be loaded.';
            } finally {
                if (mine === generation) {
                    this.loading = false;
                    this.ownAddress = addressNow();
                    this.watchAgain();
                }
            }
        },

        /**
         * Coming back to a page that was left a moment ago: draw the list as it was (kept by rememberPlaceNow) without asking the
         * server, and scroll to the place. Returns false when there is nothing to show (then the page loads as usual).
         */
        applySnapshot() {
            const snapshot = loadSnapshot(storage, snapshotKey(addressNow()));
            // Too big to keep, old, or kept by another person who used this tab before: the page loads as usual.
            if (!snapshot || (snapshot.userId ?? null) !== (config.userId ?? null)) return false;
            const place = this.takeRememberedPlace();
            if (place === null) return false;
            this.ids = snapshot.ids;
            this.total = snapshot.total;
            this.truncated = snapshot.truncated;
            this.cards = snapshot.cards;
            this.consumed = snapshot.consumed;
            this.listReady = true;
            this.syncSingleFromAddress();
            this.scrollToCard(place);

            return true;
        },

        /** After a snapshot was shown: ask for the list again without any "loading" and only redraw when it changed. */
        async refreshQuietly() {
            const mine = generation;
            try {
                const answer = await this.ask(`${config.listUrl}?${buildQuery(this.params)}`);
                if (mine !== generation) return;
                if (JSON.stringify(answer.ids) !== JSON.stringify(this.ids)) await this.loadList({ keepExtent: true });
                this.watchAgain();
            } catch {
                // The snapshot stays on screen; a later scroll or a retry asks again.
            }
        },

        /** Draws the next chunk when there is one and nothing is loading. */
        async loadMore() {
            if (this.loading || !this.listReady || this.consumed >= this.ids.length) return;
            const mine = generation;
            this.loading = true;
            try {
                await this.drawChunk(mine);
            } catch (e) {
                if (mine === generation) this.error = e.message || 'The images could not be loaded.';
            } finally {
                if (mine === generation) {
                    this.loading = false;
                    this.watchAgain();
                }
            }
        },

        /** Draws chunks one after the other until `count` cards are on the page. */
        async drawUntil(count, mine, target = this) {
            while (mine === generation && target.consumed < Math.min(count, this.ids.length)) await this.drawChunk(mine, target);
        },

        /** Draws the next chunk into `target` (the grid itself, or a side list that is swapped in later). */
        async drawChunk(mine, target = this) {
            const first = target.consumed;
            const chunk = nextChunk(this.ids, first, chunkSize);
            if (chunk.length === 0) return;
            const answer = await this.ask(`${config.cardsUrl}?${buildQuery(this.params, chunk)}`);
            if (mine !== generation) return;
            const byId = new Map(answer.cards.map((card) => [card.uuid, card]));
            // An id the server no longer shows (deleted meanwhile) leaves no card, but is used up, so the next chunk starts after it.
            target.cards.push(...chunk.flatMap((uuid, i) => (byId.has(uuid) ? [{ ...byId.get(uuid), index: first + i }] : [])));
            target.consumed = first + chunk.length;
        },

        async ask(url) {
            const response = await fetchJson(url);
            if (response.status === 401 || response.status === 419) throw new Error('You are signed out. Reload the page to sign in again.');
            if (!response.ok) throw new Error('The images could not be loaded (' + response.status + ').');

            return response.json();
        },

        /** The browser only tells about a marker that CHANGES; after a chunk the marker may still be near, so look again. */
        watchAgain() {
            if (!observer || !this.$refs?.sentinel) return;
            observer.unobserve(this.$refs.sentinel);
            observer.observe(this.$refs.sentinel);
        },

        /** A new search, filter or view: the page tells us (event grid-reload) and the list is asked for again. */
        reload(params = null, { keepExtent = false, clearSelection = false } = {}) {
            if (params) this.params = { ...this.params, ...params };
            if (clearSelection) this.clearSelection();
            this.loadList({ keepExtent });
        },

        thumbnailUrl(uuid) {
            return config.thumbnailUrl + uuid;
        },

        // ---------- Single view (one image at a time, over the grid) ----------

        fullImageUrl(uuid) {
            return config.imageUrl + uuid;
        },

        /** A modal (Details, ...) is open on top of Single view. */
        modalIsOpen() {
            return [...document.querySelectorAll('[x-data="LivewireUIModal()"]')].some((el) => el.style.display !== 'none');
        },

        /** Arrow keys step and Escape closes, unless the person is typing or a modal is open on top. */
        onKey(event, action) {
            if (this.single === null || this.modalIsOpen()) return;
            if (/^(input|textarea|select)$/i.test(event.target?.tagName ?? '') || event.target?.isContentEditable) return;
            if (action === 'close') this.closeSingle(); else this.step(action === 'next' ? 1 : -1);
        },

        singleUuid() {
            return this.single === null ? null : this.ids[this.single] ?? null;
        },

        /** Opens Single view at `index` and puts ?image=<uuid> in the address, so Back closes it. */
        openSingle(index) {
            if (index < 0 || index >= this.ids.length) return;
            const first = this.single === null;
            if (first) {
                this.singleChrome = true;
                this.scrollBeforeSingle = scroll.get();
            }
            this.single = index;
            this.afterSingleMoved(first ? 'push' : 'replace');
        },

        /** The Single button of the toolbar: starts at the first card on the screen. */
        openFirstVisible() {
            const cards = [...(this.$root?.querySelectorAll?.('[data-grid-index]') ?? [])];
            const first = cards.length ? Number(cards[firstVisibleIndex(cards.map((el) => el.getBoundingClientRect().bottom))].dataset.gridIndex) : 0;
            this.openSingle(first);
        },

        step(delta) {
            if (this.single === null) return;
            const next = stepIndex(this.single, delta, this.ids.length);
            if (next === null || next === this.single) return;
            this.single = next;
            this.afterSingleMoved('replace');
        },

        /** Closing: when opening added a history entry, go back (the address then loses ?image= by itself). */
        closeSingle() {
            if (this.single === null) return;
            this.single = null;
            this.leaveSingleAddress();
            this.restoreScrollAfterSingle();
        },

        restoreScrollAfterSingle() {
            if (this.scrollBeforeSingle === null) return;
            const y = this.scrollBeforeSingle;
            this.scrollBeforeSingle = null;
            this.$nextTick?.(() => scroll.set(y));
        },

        leaveSingleAddress() {
            if (this.singlePushed) {
                this.singlePushed = false;
                history_().back();
            } else if (imageFromSearch(where().search)) {
                history_().replaceState(history_().state, '', withImage(where().pathname, where().search, null));
            }
        },

        afterSingleMoved(mode) {
            const address = withImage(where().pathname, where().search, this.singleUuid());
            if (mode === 'push') {
                history_().pushState(history_().state, '', address);
                this.singlePushed = true;
            } else {
                history_().replaceState(history_().state, '', address);
            }
            // The next and the previous picture are fetched ahead, so a step shows at once.
            [this.ids[this.single + 1], this.ids[this.single - 1]].filter(Boolean).forEach((uuid) => preload(uuid));
        },

        /** The address says which image is open (page loaded with ?image=, or Back/Forward): make Single view agree. */
        syncSingleFromAddress() {
            if (!this.listReady) return;
            const uuid = imageFromSearch(where().search);
            if (!uuid) {
                const wasOpen = this.single !== null;
                this.single = null;
                this.singlePushed = false;
                if (wasOpen) this.restoreScrollAfterSingle();

                return;
            }
            const index = this.ids.indexOf(uuid);
            if (index === -1) {
                // Not in this list (deleted, or another search): drop the parameter and stay on the grid.
                this.single = null;
                history_().replaceState(history_().state, '', withImage(where().pathname, where().search, null));

                return;
            }
            this.single = index;
        },

        // ---------- selection ----------

        toggleSelectMode() {
            if (config.alwaysSelect === true) return;
            this.selectMode = !this.selectMode;
            if (!this.selectMode) this.clearSelection();
        },
        toggleSelected(uuid) {
            if (this.selected[uuid]) {
                delete this.selected[uuid];
                this.selectedCount--;
            } else {
                this.selected[uuid] = true;
                this.selectedCount++;
            }
        },
        // The pickers answer with the chosen entry; an empty answer from the category picker means "None". The server checks every id again.
        applyCategory(selection) {
            if (this.selectedCount === 0) return;
            this.$wire.setCategoryOfSelected(this.selectedUuids(), selection && selection.id ? Number(selection.id) : null);
        },
        applyAlbum(selection) {
            if (this.selectedCount === 0 || !selection || !selection.id) return;
            this.$wire.addSelectedToFolder(this.selectedUuids(), Number(selection.id));
        },
        deleteSelected() {
            const count = this.selectedCount;
            if (count === 0) return;
            if (!(deps.confirm ?? ((text) => window.confirm(text)))(`Delete ${count} ${count === 1 ? 'image' : 'images'}? Only your own images are deleted. They stay in Recently deleted for a day.`)) return;
            this.$wire.deleteSelected(this.selectedUuids());
        },

        /** Every image of the whole list (not only the drawn ones), as the plan says. */
        selectAllMatching() {
            this.selected = Object.fromEntries(this.ids.map((id) => [id, true]));
            this.selectedCount = this.ids.length;
        },
        clearSelection() {
            this.selected = {};
            this.selectedCount = 0;
        },
        allSelected() {
            return this.ids.length > 0 && this.selectedCount === this.ids.length;
        },
        selectedUuids() {
            return Object.keys(this.selected);
        },
        /** After a new list, ticks on images that are no longer in it are dropped. */
        pruneSelection() {
            const inList = new Set(this.ids);
            const kept = this.selectedUuids().filter((id) => inList.has(id));
            this.selected = Object.fromEntries(kept.map((id) => [id, true]));
            this.selectedCount = kept.length;
        },

        // ---------- opening a card, remembering the place ----------

        /** A click on a card: ticks it in select mode, else opens it in Single view. */
        activate(card) {
            if (this.selectMode) return this.toggleSelected(card.uuid);
            this.openSingle(card.index);
        },

        /** The round "i" on a card (and the Details button of Single view): the Details modal of that image. */
        openDetails(card) {
            askLivewire('openModal', { component: 'modal.image.details', arguments: { imageUuid: card.uuid } });
        },

        /** The retry button under an error: asks for whatever was missing. */
        retry() {
            if (this.listReady) this.loadMore(); else this.loadList();
        },

        /**
         * The address this list is remembered under. On Back/Forward the browser has already switched the address to the page being
         * opened when "leaving" fires, so then the address from before is used (otherwise this page would save its place under
         * the other page's address and wipe that page's place).
         */
        placeAddress() {
            if (where().pathname === this.pagePath || !this.ownAddress) this.ownAddress = addressNow();

            return this.ownAddress;
        },

        rememberPlaceNow() {
            const cards = [...(this.$root?.querySelectorAll?.('[data-grid-index]') ?? [])];
            if (cards.length === 0) return;
            const first = cards[firstVisibleIndex(cards.map((el) => el.getBoundingClientRect().bottom))];
            const address = this.placeAddress();
            rememberPlace(storage, placeKey(address), Number(first.dataset.gridIndex));
            saveSnapshot(storage, snapshotKey(address), { userId: config.userId ?? null, ids: this.ids, cards: this.cards, consumed: this.consumed, total: this.total, truncated: this.truncated });
        },

        /** A place exists only when the page was left without a link click being involved later (see app.js): Back/Forward restores, a link starts at the top. */
        takeRememberedPlace() {
            const key = placeKey(addressNow());
            const place = recallPlace(storage, key);
            forgetPlace(storage, key);

            return place;
        },

        scrollToCard(index) {
            this.$nextTick?.(() => {
                this.$root?.querySelector?.(`[data-grid-index="${index}"]`)?.scrollIntoView({ block: 'start' });
                // The sticky toolbar would cover the first row of cards.
                // Measured on screen: on a phone the toolbar may have slid away, then it covers nothing.
                const toolbarPx = typeof document === 'undefined' ? 0 : Math.max(0, document.querySelector?.('[data-grid-header]')?.getBoundingClientRect().bottom ?? 0);
                if (toolbarPx > 0) window.scrollBy(0, -toolbarPx);
            });
        },
    };
};
