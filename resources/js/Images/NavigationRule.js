// When does an endless grid come back at its remembered place, and when does it start at the top?
// The rule: Back, Forward and reload restore; any other way of arriving (a link, Enter on a link, Livewire.navigate(), a typed
// address or bookmark, a server redirect) starts at the top. One exception, for one navigation only: an element marked
// data-keep-place (the Up button, the image page's Back link, Show Image in Details) keeps the places, so the page it leads to
// comes back where it was.
// Livewire fires `livewire:navigate` before every in-app navigation (detail.history: false for links, Enter and
// Livewire.navigate(); true for Back/Forward). A full page load says how it came in performance's navigation entry.
import { forgetAllPlaces } from './GridLogic.js';
import { safeStorage } from './SafeStorage.js';

/** Where the one-shot "keep the places" mark is kept; its value is the time it was set (ms since 1970). Not a place key, so forgetAllPlaces leaves it. */
export const KEEP_PLACE_FLAG_KEY = 'imagemanager.keepPlaceOnce';

/** A keep mark older than this is ignored: the navigation it was meant for never came (a cancelled confirm, a failed request). */
export const KEEP_PLACE_FLAG_MAX_AGE_MS = 5000;

/** The attribute that marks an element whose activation keeps the remembered places. */
export const KEEP_PLACE_SELECTOR = '[data-keep-place]';

/** Sets the one-shot keep mark. */
export function markKeepPlace(storage, nowMs = Date.now()) {
    try {
        storage.setItem(KEEP_PLACE_FLAG_KEY, String(nowMs));
    } catch {
        // Storage refused: the next navigation simply starts at the top.
    }
}

/** Removes the keep mark and says whether it was there and fresh. */
export function takeKeepPlace(storage, nowMs = Date.now()) {
    let setAtMs = null;
    try {
        setAtMs = Number(storage.getItem(KEEP_PLACE_FLAG_KEY));
        storage.removeItem(KEEP_PLACE_FLAG_KEY);
    } catch {
        return false;
    }
    const ageMs = nowMs - setAtMs;

    return setAtMs > 0 && ageMs >= 0 && ageMs <= KEEP_PLACE_FLAG_MAX_AGE_MS;
}

/**
 * Livewire is about to navigate inside the app (`livewire:navigate`). Returns what was done, for tests:
 * 'ignored' (Back/Forward: the places are what they are for), 'kept' (a fresh keep mark was used up) or 'forgot'.
 */
export function onInAppNavigate(storage, detail, nowMs = Date.now()) {
    if (detail?.history !== false) return 'ignored';
    if (takeKeepPlace(storage, nowMs)) return 'kept';
    forgetAllPlaces(storage);

    return 'forgot';
}

/**
 * A whole page was loaded. `navigationType` is performance's 'navigate' (typed address, bookmark, link or server redirect),
 * 'reload' or 'back_forward'. Only 'navigate' forgets, unless a fresh keep mark came with it. This also keeps one person's
 * remembered grid from being shown to the next person who signs in on the same tab. A mark never outlives one page load.
 */
export function onFullPageLoad(storage, navigationType, nowMs = Date.now()) {
    const keep = takeKeepPlace(storage, nowMs);
    if (navigationType !== 'navigate') return 'kept';
    if (keep) return 'kept';
    forgetAllPlaces(storage);

    return 'forgot';
}

/** A plain activation, as Livewire counts it for a link: left button or Enter, no modifier keys (ctrl/shift-click opens elsewhere). */
export function isPlainActivation(event) {
    if (event.altKey || event.ctrlKey || event.metaKey || event.shiftKey) return false;
    if (event.type === 'keydown') return event.key === 'Enter';

    return (event.button ?? 0) === 0;
}

/**
 * Does this event activate an element marked data-keep-place? A click on a LINK does not count: Livewire has already navigated
 * on mouseup, so a mark set then would be left over for the next navigation (the mousedown before it set the mark in time).
 */
export function activatesKeepPlace(event) {
    if (!isPlainActivation(event)) return false;
    const element = event.target?.closest?.(KEEP_PLACE_SELECTOR);
    if (!element) return false;

    return event.type !== 'click' || !element.closest('a[href]');
}

/** The type of the full page load now shown ('navigate', 'reload', 'back_forward'), or null when the browser does not say. */
export function currentNavigationType(perf = globalThis.performance) {
    try {
        return perf?.getEntriesByType?.('navigation')?.[0]?.type ?? null;
    } catch {
        return null;
    }
}

/**
 * Wires the rule into the page. Call once, BEFORE Livewire.start(), so the places are settled before any grid reads them.
 * The mark is set on mousedown and keydown (capture: Livewire navigates a link on mouseup or on Enter, before any click event)
 * and on a click of a button (bubble:after a wire:confirm dialog was answered, so its waiting time does not count).
 */
export function watchNavigation({ doc = document, storage = safeStorage('sessionStorage'), navigationType = currentNavigationType(), now = () => Date.now() } = {}) {
    onFullPageLoad(storage, navigationType, now());
    const mark = (event) => { if (activatesKeepPlace(event)) markKeepPlace(storage, now()); };
    doc.addEventListener('mousedown', mark, true);
    doc.addEventListener('keydown', mark, true);
    doc.addEventListener('click', mark);
    doc.addEventListener('livewire:navigate', (event) => onInAppNavigate(storage, event.detail, now()));
}
