// The endless grid. One Alpine scope on the page holds the toolbar and the cards, so the selection bar and the Options
// menu talk to the grid directly. The server sends the ordered ids once (GET grid/list), the cards' small extras come in
// chunks as the bottom marker nears the screen (GET grid/cards); a thumbnail's address needs only the id.
// Three parts make the Alpine data: the list (here: ids, cards, loading, the place), the ticks (GridSelection.js) and Single view
// (GridSingleView.js). They are spread into ONE object, so every method's `this` is the whole grid; their names must not overlap
// (tests/Js/ImageGrid.test.js checks it).
import { safeStorage } from './SafeStorage.js';
import gridSelection from './GridSelection.js';
import gridSingleView from './GridSingleView.js';
import { LOAD_AHEAD_PX, buildQuery, countToShow, firstVisibleIndex, forgetPlace, indexAfterReload, listAddress, loadSnapshot, nextChunk, placeKey, recallPlace, rememberPlace, saveSnapshot, snapshotKey } from './GridLogic.js';

/** How many grid pages are on screen (pages swap, so for a moment there are two); while any is, the grid owns scroll restoration. */
let gridPagesShown = 0;

/**
 * config = { listUrl, cardsUrl, params: { source, id?, tags?, view?, unsorted?, shared?, sort?, dir? }, thumbnailUrl: '/thumbnail/',
 *            imageUrl: '/images/' (the full-size picture), chunkSize (cards per request, from the server; required), userId? (whose snapshot may be shown), details?: false hides the round "i", alwaysSelect?: true makes every click a tick }
 * deps are for tests: fetch, storage, window-like (location, setTimeout), observer factory.
 * Returns the three parts separately (for the test that their names do not overlap); the page uses the default export.
 */
export function gridParts(config, deps = {}) {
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
    const chunkSize = config.chunkSize;
    if (!Number.isInteger(chunkSize) || chunkSize < 1) throw new Error('imageGrid: config.chunkSize (cards per request, sent by the page) is missing or not a positive whole number.');

    const askLivewire = deps.livewire ?? ((name, payload) => window.Livewire.dispatch(name, payload));

    // While a grid page is on screen the browser must not move the scroll by itself on Back/Forward: the grid restores its own
    // place. (With the default, a long list jumped to the scroll of another page's history entry.) Counted, since pages swap.
    const takeScrollControl = () => { gridPagesShown++; if ('scrollRestoration' in window.history) window.history.scrollRestoration = 'manual'; };
    const giveScrollControlBack = () => setTimeout(() => { gridPagesShown = Math.max(0, gridPagesShown - 1); if (gridPagesShown === 0 && 'scrollRestoration' in window.history) window.history.scrollRestoration = 'auto'; }, 0);
    const doc = deps.document ?? (typeof document === 'undefined' ? null : document);

    let observer = null;
    let generation = 0; // each reload bumps it, so an answer to an older question is thrown away
    // Kept here, not on `this`: Alpine writes a key the data object does not declare to the OUTERMOST x-data of the page.
    let pagePath = null; // the path this grid was opened on
    let ownAddress = null; // the list address this grid shows (see placeAddress)
    let onPop = null; // follows Back/Forward inside this page (Single view open or closed)
    let onHistoryNavigate = null; // keeps Livewire from swapping in its saved copy of this page on Back/Forward inside it
    let leaving = null; // saves the place when the page is left

    const list = {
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

        init() {
            takeScrollControl();
            if (this.applySnapshot()) this.refreshQuietly(); else this.loadList({ restore: true });
            pagePath = where().pathname;
            ownAddress = addressNow();
            // Back/Forward between the entries of THIS page (the list and its ?image= entries) is ours: Livewire must not swap in
            // its saved copy of the page, which would reload the grid and lose the scroll. Entries of other pages stay Livewire's.
            // Livewire asks first with a cancelable livewire:navigate (history: true; the address has already moved), then the
            // grid's own popstate listener follows the address (Livewire ignores entries without its state, so it cannot do that).
            onHistoryNavigate = (event) => { if (event.detail?.history === true && this.ownsAddressNow()) event.preventDefault(); };
            onPop = () => { if (this.ownsAddressNow()) this.syncSingleFromAddress(); };
            doc?.addEventListener('livewire:navigate', onHistoryNavigate);
            window.addEventListener('popstate', onPop);
            if (!this.$refs?.sentinel) return;
            observer = makeObserver(() => this.loadMore());
            observer.observe(this.$refs.sentinel);
            leaving = () => this.rememberPlaceNow();
            window.addEventListener('pagehide', leaving);
            document.addEventListener('livewire:navigating', leaving);
        },

        destroy() {
            observer?.disconnect();
            giveScrollControlBack();
            if (onHistoryNavigate) doc?.removeEventListener('livewire:navigate', onHistoryNavigate);
            if (onPop) window.removeEventListener('popstate', onPop);
            if (leaving) {
                window.removeEventListener('pagehide', leaving);
                document.removeEventListener('livewire:navigating', leaving);
            }
        },

        /**
         * Is the address now (after Back/Forward) an entry of this page? Same path AND same list (search, view): two entries of one
         * path with different lists, such as a search and the unfiltered page opened from a link, are two pages for Livewire.
         */
        ownsAddressNow() {
            return where().pathname === pagePath && listAddress(where().pathname, where().search) === ownAddress;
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
                    ownAddress = addressNow();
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

        /**
         * The page tells us (event grid-reload, `detail` = the event's detail) and the list is asked for again.
         * detail = { params?: a new search, filter or view (else the grid's own), keepExtent?: draw as many cards as before, clearSelection? }
         */
        reload(detail = null) {
            const { params = null, keepExtent = false, clearSelection = false } = detail ?? {};
            if (params) this.params = { ...this.params, ...params };
            if (clearSelection) this.clearSelection();
            this.loadList({ keepExtent: !!keepExtent });
        },

        thumbnailUrl(uuid) {
            return config.thumbnailUrl + uuid;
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
            if (where().pathname === pagePath || !ownAddress) ownAddress = addressNow();

            return ownAddress;
        },

        rememberPlaceNow() {
            const cards = [...(this.$root?.querySelectorAll?.('[data-grid-index]') ?? [])];
            if (cards.length === 0) return;
            const first = cards[firstVisibleIndex(cards.map((el) => el.getBoundingClientRect().bottom))];
            const address = this.placeAddress();
            rememberPlace(storage, placeKey(address), Number(first.dataset.gridIndex));
            saveSnapshot(storage, snapshotKey(address), { userId: config.userId ?? null, ids: this.ids, cards: this.cards, consumed: this.consumed, total: this.total, truncated: this.truncated });
        },

        /** A place is left only for Back/Forward/reload and data-keep-place (see NavigationRule.js); any other navigation forgot it, so the page starts at the top. */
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

    return {
        list,
        selection: gridSelection({ alwaysSelect: config.alwaysSelect === true, confirm: deps.confirm ?? ((text) => window.confirm(text)) }),
        single: gridSingleView({ imageUrl: config.imageUrl, scroll, preload, where, history: history_ }),
    };
}

/** The Alpine data of an endless grid page: x-data="imageGrid({...})". */
export default (config, deps = {}) => {
    const { list, selection, single } = gridParts(config, deps);

    return { ...list, ...selection, ...single };
};
