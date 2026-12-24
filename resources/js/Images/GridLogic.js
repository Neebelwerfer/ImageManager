// The endless grid's rules as plain functions (no browser code), so Node tests can run them.

/** Cards drawn per step; the server accepts at most this many ids per cards request (ImageListService::CARD_CHUNK_SIZE). */
export const CARD_CHUNK_SIZE = 60;
/** The next cards are asked for when the bottom marker comes this close (px) to the screen. */
export const LOAD_AHEAD_PX = 800;
/** A remembered place is dropped after this long, so an old visit never throws a new one to a strange place. */
export const SCROLL_MEMORY_MINUTES = 30;

const STORAGE_PREFIX = 'imagemanager.gridplace.';

/** The ids of the next chunk to draw. */
export function nextChunk(ids, shownCount, size = CARD_CHUNK_SIZE) {
    return ids.slice(shownCount, shownCount + size);
}

/** How many cards must be drawn so the card at `index` is on the page (whole chunks, never more than there are). */
export function countToShow(index, total, size = CARD_CHUNK_SIZE) {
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
