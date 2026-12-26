// The ticks of the endless grid (select mode, Select all N, the bulk Options). Spread into the grid's Alpine data by ImageGrid.js,
// so `this` in these methods is the whole grid: they read `this.ids` (the list) and `this.$wire` (the page) from there.
// No getters here: a spread copies a getter's value once and it would stop following the state.

/**
 * ctx = { alwaysSelect: true makes every click a tick (Recently deleted), confirm(text): boolean (window.confirm in a browser) }
 */
export default function gridSelection({ alwaysSelect = false, confirm }) {
    return {
        selectMode: alwaysSelect, // Recently deleted: a card is always a tick box
        selected: {},
        selectedCount: 0,

        toggleSelectMode() {
            if (alwaysSelect) return;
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
            if (!confirm(`Delete ${count} ${count === 1 ? 'image' : 'images'}? Only your own images are deleted. They stay in Recently deleted for a day.`)) return;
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
    };
}
