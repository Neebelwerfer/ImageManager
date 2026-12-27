import { safeStorage } from './SafeStorage.js';
// How the grids are sorted (M14) is remembered per device, for all pages together. The server reads the choice from the
// URL (?sort=..&dir=..); this only restores the remembered one when the address names neither.
export const SORT_CHOICE_STORAGE_KEY = 'imagemanager.sortChoice';

/**
 * The remembered { sort, dir }, or null when nothing (or something odd) is stored, storage is not available, or a value is not
 * one the server offers (`allowedSorts`, `allowedDirections` come from the server, so there is one list of them).
 */
export function readStoredSort(storage, allowedSorts, allowedDirections) {
    try {
        const stored = JSON.parse(storage.getItem(SORT_CHOICE_STORAGE_KEY));
        if (stored && allowedSorts.includes(stored.sort) && allowedDirections.includes(stored.dir)) return { sort: stored.sort, dir: stored.dir };
    } catch {
        // Unreadable, not JSON, or storage denied: nothing remembered.
    }

    return null;
}

export function storeSort(storage, sort, dir) {
    try {
        storage.setItem(SORT_CHOICE_STORAGE_KEY, JSON.stringify({ sort, dir }));
    } catch {
        // Private mode or a full store: the choice just is not remembered.
    }
}

/**
 * Restore only when the address named no sort and no direction (a link that names one always wins). The server tells us
 * (`addressNamesSort`), because Livewire may already have removed a default value from the address. Nothing to do when the
 * remembered choice is the default one.
 */
export function sortToRestore(addressNamesSort, storage, allowedSorts, allowedDirections, defaults) {
    if (addressNamesSort) return null;
    const stored = readStoredSort(storage, allowedSorts, allowedDirections);
    if (stored === null || (stored.sort === defaults.sort && stored.dir === defaults.dir)) return null;

    return stored;
}

export default (addressNamesSort, allowedSorts, allowedDirections, defaults) => ({
    init() {
        // Livewire registers the page's component a moment after Alpine starts; asking for it earlier throws.
        setTimeout(() => {
            // Whatever changes the sort or the direction (the select, the button, the server setting the direction for My rating) is remembered.
            const remember = () => storeSort(safeStorage('localStorage'), this.$wire.sort, this.$wire.dir);
            const choice = sortToRestore(addressNamesSort, safeStorage('localStorage'), allowedSorts, allowedDirections, defaults);
            if (choice) this.$wire.applySort(choice.sort, choice.dir);
            this.$wire.$watch('sort', remember);
            this.$wire.$watch('dir', remember);
        }, 0);
    },
});
