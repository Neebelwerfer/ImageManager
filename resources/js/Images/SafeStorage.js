// A browser that blocks site data throws when `window.localStorage` / `sessionStorage` is even read. Anything that only
// "remembers" something (places, snapshots, the view choice) must then just not remember, so it asks for the store here.
const NOTHING_REMEMBERED = { length: 0, key: () => null, getItem: () => null, setItem() {}, removeItem() {}, clear() {} };

/** @param {'localStorage'|'sessionStorage'} kind  @returns the browser's store, or one that remembers nothing */
export function safeStorage(kind, win = window) {
    try {
        const store = win[kind];
        store.getItem('imagemanager.storage-check');

        return store;
    } catch {
        return NOTHING_REMEMBERED;
    }
}
