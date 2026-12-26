// The endless grid's rules as plain functions (no browser code), so Node tests can run them.

// Cards drawn per step (`size` below) come from the page's grid config: the server owns the number (ImageListService::CARD_CHUNK_SIZE).

/** The next cards are asked for when the bottom marker comes this close (px) to the screen. */
export const LOAD_AHEAD_PX = 800;
/** A remembered place is dropped after this long, so an old visit never throws a new one to a strange place. */
export const SCROLL_MEMORY_MINUTES = 30;

const STORAGE_PREFIX = 'imagemanager.gridplace.';

/** The ids of the next chunk to draw. */
export function nextChunk(ids, shownCount, size) {
    return ids.slice(shownCount, shownCount + size);
}

/** How many cards must be drawn so the card at `index` is on the page (whole chunks, never more than there are). */
export function countToShow(index, total, size) {
    if (!Number.isFinite(index) || index < 0) return Math.min(total, size);

    return Math.min(total, (Math.floor(index / size) + 1) * size);
}

/** The key a place is remembered under: one per address (path and query), so each list has its own. */
export function placeKey(pathAndQuery) {
    return STORAGE_PREFIX + pathAndQuery;
}

export function rememberPlace(storage, key, index, nowMs = Date.now()) {
    try {
        storage.setItem(key, JSON.stringify({ index, at: nowMs }));
    } catch {
        // Private mode or a full store: the place is just not remembered.
    }
}

/** The remembered card index for this address, or null when there is none, it is old, or it is damaged. Reading does not erase it. */
export function recallPlace(storage, key, nowMs = Date.now()) {
    try {
        const saved = JSON.parse(storage.getItem(key) ?? 'null');
        if (!saved || !Number.isInteger(saved.index) || saved.index < 0) return null;
        if (nowMs - saved.at > SCROLL_MEMORY_MINUTES * 60 * 1000) return null;

        return saved.index;
    } catch {
        return null;
    }
}

/** The key a snapshot of a drawn list is kept under. It starts like a place key, so forgetAllPlaces removes it too. */
export function snapshotKey(pathAndQuery) {
    return STORAGE_PREFIX + 'snapshot.' + pathAndQuery;
}

/** Biggest snapshot kept (characters of JSON); a longer list is not kept and simply loads again, so storage never fills up. */
export const SNAPSHOT_MAX_CHARS = 1_500_000;

/** Keeps what the grid shows (ids, drawn cards) so Back can show it again at once. Returns false when it was not kept. */
export function saveSnapshot(storage, key, snapshot, nowMs = Date.now()) {
    try {
        const text = JSON.stringify({ ...snapshot, at: nowMs });
        if (text.length > SNAPSHOT_MAX_CHARS) {
            storage.removeItem(key);

            return false;
        }
        storage.setItem(key, text);

        return true;
    } catch {
        // Full or unavailable: an older snapshot must not stay behind and be shown with the newer place.
        try {
            storage.removeItem(key);
        } catch {
            // nothing more to do
        }

        return false;
    }
}

/** The kept snapshot, or null when there is none, it is old or its shape is wrong. */
export function loadSnapshot(storage, key, nowMs = Date.now()) {
    try {
        const saved = JSON.parse(storage.getItem(key) ?? 'null');
        if (!saved || !Array.isArray(saved.ids) || !Array.isArray(saved.cards) || !Number.isInteger(saved.consumed)) return null;
        if (saved.consumed < 0 || saved.consumed > saved.ids.length) return null;
        if (nowMs - saved.at > SCROLL_MEMORY_MINUTES * 60 * 1000) return null;

        return saved;
    } catch {
        return null;
    }
}

export function forgetPlace(storage, key) {
    try {
        storage.removeItem(key);
    } catch {
        // nothing to do
    }
}

/** Forgets every remembered place. Called when a link is clicked: arriving through a link starts at the top, only Back/Forward restores. */
export function forgetAllPlaces(storage) {
    try {
        Object.keys(storage)
            .filter((key) => key.startsWith(STORAGE_PREFIX))
            .forEach((key) => storage.removeItem(key));
    } catch {
        // nothing to do
    }
}

/** The index of the first card whose bottom edge is below the top of the screen, from the cards' rectangles; 0 when none. */
export function firstVisibleIndex(bottoms, topOfScreen = 0) {
    const index = bottoms.findIndex((bottom) => bottom > topOfScreen);

    return index === -1 ? 0 : index;
}

/** The query string for a list or cards request. Empty and false values are left out; true becomes 1. */
export function buildQuery(params, ids = null) {
    const query = new URLSearchParams();
    for (const [key, value] of Object.entries(params)) {
        if (value === null || value === undefined || value === '' || value === false) continue;
        query.append(key, value === true ? '1' : String(value));
    }
    if (ids) ids.forEach((id) => query.append('ids[]', id));

    return query.toString();
}

/**
 * How the markup of wire-elements/modal marks its modal root (vendor/wire-elements/modal/resources/views/modal.blade.php).
 * resources/css/app.css uses the same text for the z-index rule; tests/Js/WireModalSelector.test.js keeps all three in step.
 */
export const WIRE_MODAL_SELECTOR = '[x-data="LivewireUIModal()"]';

/** The query-string name that holds the image open in Single view (`?image=<uuid>`). */
export const IMAGE_PARAM = 'image';

/** The index after moving `delta` cards from `index`, stopping at both ends (no wrap-around). */
export function stepIndex(index, delta, total) {
    if (total <= 0) return null;

    return Math.min(total - 1, Math.max(0, index + delta));
}

/** The uuid in `?image=...` of a query string, or null. */
export function imageFromSearch(search) {
    return new URLSearchParams(search).get(IMAGE_PARAM) || null;
}

/** The address with `?image=uuid` set (uuid given) or removed (null); other parameters and the path stay. */
export function withImage(pathname, search, uuid) {
    const params = new URLSearchParams(search);
    if (uuid) params.set(IMAGE_PARAM, uuid); else params.delete(IMAGE_PARAM);
    const query = params.toString();

    return pathname + (query ? '?' + query : '');
}

/** The address a place is remembered under: the page itself, whatever image is open. */
export function listAddress(pathname, search) {
    return withImage(pathname, search, null);
}

/**
 * After the list changed while Single view is open: which index to show now. The same image if it is still there, else the one
 * that took its place (or the last), else null (the list is empty: close Single view).
 */
export function indexAfterReload(oldUuid, oldIndex, newIds) {
    if (newIds.length === 0) return null;
    const same = newIds.indexOf(oldUuid);

    return same !== -1 ? same : Math.min(oldIndex, newIds.length - 1);
}