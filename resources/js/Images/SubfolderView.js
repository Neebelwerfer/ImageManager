import { safeStorage } from './SafeStorage.js';
// Which images a folder page lists ("This folder" or "With subfolders") is remembered per device. The server reads the
// choice from the URL (?view=all); this only restores the remembered one when the URL has none.
export const SUBFOLDER_VIEW_STORAGE_KEY = 'imagemanager.subfolderView';
export const VIEW_FOLDER = 'folder';
export const VIEW_ALL = 'all';

/** The remembered view, or 'folder' when nothing (or something odd) is stored or storage is not available. */
export function readStoredView(storage) {
    try {
        return storage.getItem(SUBFOLDER_VIEW_STORAGE_KEY) === VIEW_ALL ? VIEW_ALL : VIEW_FOLDER;
    } catch {
        return VIEW_FOLDER;
    }
}

export function storeView(storage, view) {
    try {
        storage.setItem(SUBFOLDER_VIEW_STORAGE_KEY, view === VIEW_ALL ? VIEW_ALL : VIEW_FOLDER);
    } catch {
        // Private mode or a full store: the choice just is not remembered.
    }
}

/**
 * Restore only when the address named no view: a link that names one always wins over the remembered one. The server
 * tells us (`addressNamesView`), because Livewire may already have removed a default `?view=folder` from the address.
 */
export function viewToRestore(addressNamesView, storage) {
    if (addressNamesView) return null;
    const stored = readStoredView(storage);

    return stored === VIEW_ALL ? stored : null;
}

export default (addressNamesView) => ({
    init() {
        const view = viewToRestore(addressNamesView, safeStorage('localStorage'));
        // Livewire registers the page's component a moment after Alpine starts; asking for it earlier throws.
        if (view) setTimeout(() => this.$wire.setSubfolderView(view), 0);
    },
    choose(view) {
        storeView(safeStorage('localStorage'), view);
        this.$wire.setSubfolderView(view);
    },
});
