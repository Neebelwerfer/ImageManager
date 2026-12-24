// The endless grid. One Alpine scope on the page holds the toolbar and the cards, so the selection bar and the Options
// menu talk to the grid directly. The server sends the ordered ids once (GET grid/list), the cards' small extras come in
// chunks as the bottom marker nears the screen (GET grid/cards); a thumbnail's address needs only the id.
import { CARD_CHUNK_SIZE, LOAD_AHEAD_PX, buildQuery, countToShow, firstVisibleIndex, forgetPlace, nextChunk, placeKey, recallPlace, rememberPlace } from './GridLogic.js';

/**
 * config = { listUrl, cardsUrl, params: { source, id?, tags?, view?, unsorted?, shared? }, thumbnailUrl: '/thumbnail/',
 *            detailsSource?: 'albums' | 'categories' (passed to the Details modal), details?: false hides the round "i" }
 * deps are for tests: fetch, storage, window-like (location, setTimeout), observer factory.
 */
export default (config, deps = {}) => {
    const fetchJson = deps.fetch ?? ((url) => window.fetch(url, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' }));
    const storage = deps.storage ?? window.sessionStorage;
    const addressNow = deps.address ?? (() => window.location.pathname + window.location.search);
    // The marker is watched by the browser; a test hands in a fake that just remembers the callback.
    const makeObserver = deps.makeObserver ?? ((onNear) => new IntersectionObserver((entries) => entries.some((e) => e.isIntersecting) && onNear(), { rootMargin: `0px 0px ${LOAD_AHEAD_PX}px 0px` }));

    const askLivewire = deps.livewire ?? ((name, payload) => window.Livewire.dispatch(name, payload));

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
        loading: false,
        error: '',
        selectMode: false,
        selected: {},
        selectedCount: 0,

        init() {
            this.loadList({ restore: true });
            if (!this.$refs?.sentinel) return;
            observer = makeObserver(() => this.loadMore());
            observer.observe(this.$refs.sentinel);
            this.leaving = () => this.rememberPlaceNow();
            window.addEventListener('pagehide', this.leaving);
            document.addEventListener('livewire:navigating', this.leaving);
        },

        destroy() {
            observer?.disconnect();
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
                this.ids = answer.ids;
                this.total = answer.total;
                this.truncated = answer.truncated;
                this.cards = [];
                this.consumed = 0;
                this.pruneSelection();
                this.listReady = true;

                const place = restore ? this.takeRememberedPlace() : null;
                await this.drawUntil(Math.max(keepCount, place === null ? 0 : countToShow(place, this.ids.length)) || CARD_CHUNK_SIZE, mine);
                if (place !== null && mine === generation) this.scrollToCard(place);
            } catch (e) {
                if (mine === generation) this.error = e.message || 'The images could not be loaded.';
            } finally {
                if (mine === generation) {
                    this.loading = false;
                    this.watchAgain();
                }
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
        async drawUntil(count, mine) {
            while (mine === generation && this.consumed < Math.min(count, this.ids.length)) await this.drawChunk(mine);
        },

        async drawChunk(mine) {
            const first = this.consumed;
            const chunk = nextChunk(this.ids, first, CARD_CHUNK_SIZE);
            if (chunk.length === 0) return;
            const answer = await this.ask(`${config.cardsUrl}?${buildQuery(this.params, chunk)}`);
            if (mine !== generation) return;
            const byId = new Map(answer.cards.map((card) => [card.uuid, card]));
            // An id the server no longer shows (deleted meanwhile) leaves no card, but is used up, so the next chunk starts after it.
            this.cards.push(...chunk.flatMap((uuid, i) => (byId.has(uuid) ? [{ ...byId.get(uuid), index: first + i }] : [])));
            this.consumed = first + chunk.length;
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

        // ---------- selection ----------

        toggleSelectMode() {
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

        /** A click on a card: ticks it in select mode, else tells the page to open it (event grid-open). */
        activate(card) {
            if (this.selectMode) return this.toggleSelected(card.uuid);
            this.$dispatch('grid-open', { uuid: card.uuid, index: card.index });
        },

        /** The round "i" on a card: the Details modal of that image (config.detailsSource tells it where the list is from). */
        openDetails(card) {
            askLivewire('openModal', { component: 'modal.image.details', arguments: { imageUuid: card.uuid, ...(config.detailsSource ? { source: config.detailsSource } : {}) } });
        },

        /** The retry button under an error: asks for whatever was missing. */
        retry() {
            if (this.listReady) this.loadMore(); else this.loadList();
        },

        rememberPlaceNow() {
            const cards = [...(this.$root?.querySelectorAll?.('[data-grid-index]') ?? [])];
            if (cards.length === 0) return;
            const first = cards[firstVisibleIndex(cards.map((el) => el.getBoundingClientRect().bottom))];
            rememberPlace(storage, placeKey(addressNow()), Number(first.dataset.gridIndex));
        },

        /** A place exists only when the page was left without a link click being involved later (see app.js): Back/Forward restores, a link starts at the top. */
        takeRememberedPlace() {
            const key = placeKey(addressNow());
            const place = recallPlace(storage, key);
            forgetPlace(storage, key);

            return place;
        },

        scrollToCard(index) {
            this.$nextTick?.(() => this.$root?.querySelector?.(`[data-grid-index="${index}"]`)?.scrollIntoView({ block: 'start' }));
        },
    };
};
