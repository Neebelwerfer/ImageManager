// Single view of the endless grid: one image at a time over the grid, with ?image=<uuid> in the address so Back closes it.
// Spread into the grid's Alpine data by ImageGrid.js, so `this` in these methods is the whole grid: `this.single` is an index
// into `this.ids` (the list). When the list is reloaded the list code (loadList) moves `single`, guarded by its generation.
// No getters here: a spread copies a getter's value once and it would stop following the state.
import { WIRE_MODAL_SELECTOR, firstVisibleIndex, imageFromSearch, stepIndex, withImage } from './GridLogic.js';

/**
 * ctx = { imageUrl: address prefix of the full-size picture, scroll: { get(), set(y) }, preload(uuid), where(): location-like,
 *         history(): history-like }
 */
export default function gridSingleView({ imageUrl, scroll, preload, where, history }) {
    return {
        scrollBeforeSingle: null, // where the page was scrolled when Single view opened; closing puts it back
        singleChrome: true, // the bars of Single view are shown (a tap on the picture hides them, like a zoom)
        single: null, // index in `ids` of the image open in Single view, or null
        singlePushed: false, // did opening Single view add a history entry (so closing it can go back)?

        fullImageUrl(uuid) {
            return imageUrl + uuid;
        },

        /** A modal (Details, ...) is open on top of Single view. */
        modalIsOpen() {
            return [...document.querySelectorAll(WIRE_MODAL_SELECTOR)].some((el) => el.style.display !== 'none');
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
                history().back();
            } else if (imageFromSearch(where().search)) {
                history().replaceState(history().state, '', withImage(where().pathname, where().search, null));
            }
        },

        afterSingleMoved(mode) {
            const address = withImage(where().pathname, where().search, this.singleUuid());
            if (mode === 'push') {
                history().pushState(history().state, '', address);
                this.singlePushed = true;
            } else {
                history().replaceState(history().state, '', address);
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
                history().replaceState(history().state, '', withImage(where().pathname, where().search, null));

                return;
            }
            this.single = index;
        },
    };
}
