import test from 'node:test';
import assert from 'node:assert/strict';
import { KEEP_PLACE_FLAG_KEY, KEEP_PLACE_FLAG_MAX_AGE_MS, activatesKeepPlace, currentNavigationType, markKeepPlace, onFullPageLoad, onInAppNavigate, takeKeepPlace, watchNavigation } from '../../resources/js/Images/NavigationRule.js';
import { placeKey, recallPlace, rememberPlace } from '../../resources/js/Images/GridLogic.js';

// sessionStorage lists its items as own properties and keeps its methods on the prototype (forgetAllPlaces relies on that).
const store = () => Object.create({ getItem(k) { return this[k] ?? null; }, setItem(k, v) { this[k] = String(v); }, removeItem(k) { delete this[k]; } });
const NOW_MS = 1_000_000;
const withPlace = () => { const s = store(); rememberPlace(s, placeKey('/collection/images'), 42, NOW_MS); return s; };
const hasPlace = (s) => recallPlace(s, placeKey('/collection/images'), NOW_MS) === 42;

/** An element stand-in: `closest` finds the selector among the given ancestors (each a list of selectors it matches). */
function element(...matches) {
    const chain = matches.map((selectors) => ({ selectors }));
    chain.forEach((el, i) => { el.closest = (sel) => chain.slice(i).find((e) => e.selectors.includes(sel)) ?? null; });

    return chain[0];
}
const keepButton = () => element(['[data-keep-place]']);
const keepLink = () => element(['[data-keep-place]', 'a[href]']);
const plainLink = () => element(['a[href]']);

/** A document stand-in that runs its listeners in the order they were added. */
function fakeDocument() {
    const listeners = [];

    return {
        addEventListener: (type, fn) => listeners.push({ type, fn }),
        fire: (type, props = {}) => listeners.filter((l) => l.type === type).forEach((l) => l.fn({ type, ...props })),
        count: (type) => listeners.filter((l) => l.type === type).length,
    };
}

test('an in-app navigation that is not Back/Forward forgets the places', () => {
    const s = withPlace();
    assert.equal(onInAppNavigate(s, { history: false }, NOW_MS), 'forgot');
    assert.equal(hasPlace(s), false);
});

test('Back/Forward (history: true) keeps the places', () => {
    const s = withPlace();
    assert.equal(onInAppNavigate(s, { history: true }, NOW_MS), 'ignored');
    assert.equal(hasPlace(s), true);
    assert.equal(onInAppNavigate(s, undefined, NOW_MS), 'ignored', 'no detail: not ours to judge');
});

test('a fresh keep mark keeps the places for exactly one navigation', () => {
    const s = withPlace();
    markKeepPlace(s, NOW_MS);
    assert.equal(onInAppNavigate(s, { history: false }, NOW_MS + 100), 'kept');
    assert.equal(hasPlace(s), true);
    assert.equal(s.getItem(KEEP_PLACE_FLAG_KEY), null, 'used up');
    assert.equal(onInAppNavigate(s, { history: false }, NOW_MS + 200), 'forgot');
    assert.equal(hasPlace(s), false);
});

test('a stale keep mark is ignored and cleared', () => {
    const s = withPlace();
    markKeepPlace(s, NOW_MS);
    assert.equal(onInAppNavigate(s, { history: false }, NOW_MS + KEEP_PLACE_FLAG_MAX_AGE_MS + 1), 'forgot');
    assert.equal(s.getItem(KEEP_PLACE_FLAG_KEY), null);
    assert.equal(takeKeepPlace(s, NOW_MS), false);
    // a mark from the future (clock changed) or garbage counts as no mark
    s.setItem(KEEP_PLACE_FLAG_KEY, String(NOW_MS + 10_000));
    assert.equal(takeKeepPlace(s, NOW_MS), false);
    s.setItem(KEEP_PLACE_FLAG_KEY, 'nonsense');
    assert.equal(takeKeepPlace(s, NOW_MS), false);
});

test('a full page load: a typed address forgets, reload and Back/Forward keep; a keep mark keeps a redirect', () => {
    let s = withPlace();
    assert.equal(onFullPageLoad(s, 'navigate', NOW_MS), 'forgot');
    assert.equal(hasPlace(s), false);

    for (const type of ['reload', 'back_forward', null]) {
        s = withPlace();
        assert.equal(onFullPageLoad(s, type, NOW_MS), 'kept', type);
        assert.equal(hasPlace(s), true);
    }

    s = withPlace();
    markKeepPlace(s, NOW_MS);
    assert.equal(onFullPageLoad(s, 'navigate', NOW_MS + 1000), 'kept', 'Show Image: a server redirect after a keep mark');
    assert.equal(hasPlace(s), true);
    assert.equal(s.getItem(KEEP_PLACE_FLAG_KEY), null, 'a mark never outlives one page load');

    s = withPlace();
    markKeepPlace(s, NOW_MS);
    onFullPageLoad(s, 'reload', NOW_MS);
    assert.equal(s.getItem(KEEP_PLACE_FLAG_KEY), null, 'a reload drops a left-over mark too');
});

test('only a plain activation of a data-keep-place element marks; a click on such a LINK does not (Livewire navigated on mouseup)', () => {
    assert.equal(activatesKeepPlace({ type: 'click', button: 0, target: keepButton() }), true);
    assert.equal(activatesKeepPlace({ type: 'mousedown', button: 0, target: keepLink() }), true);
    assert.equal(activatesKeepPlace({ type: 'keydown', key: 'Enter', target: keepLink() }), true);
    assert.equal(activatesKeepPlace({ type: 'click', button: 0, target: keepLink() }), false);
    assert.equal(activatesKeepPlace({ type: 'keydown', key: 'a', target: keepLink() }), false);
    assert.equal(activatesKeepPlace({ type: 'click', button: 0, ctrlKey: true, target: keepButton() }), false);
    assert.equal(activatesKeepPlace({ type: 'mousedown', button: 1, target: keepLink() }), false, 'middle button');
    assert.equal(activatesKeepPlace({ type: 'click', button: 0, target: plainLink() }), false);
    assert.equal(activatesKeepPlace({ type: 'click', button: 0, target: null }), false);
});

test('watchNavigation: forgets on a typed address at start, then follows the events', () => {
    const s = withPlace();
    const doc = fakeDocument();
    let nowMs = NOW_MS;
    watchNavigation({ doc, storage: s, navigationType: 'navigate', now: () => nowMs });
    assert.equal(hasPlace(s), false, 'typed address / sign-in: top');
    assert.equal(doc.count('livewire:navigate'), 1);

    // ctrl+click and middle click open another tab: no livewire:navigate here, and nothing changes
    rememberPlace(s, placeKey('/collection/images'), 42, NOW_MS);
    doc.fire('mousedown', { button: 0, ctrlKey: true, target: plainLink() });
    doc.fire('click', { button: 0, ctrlKey: true, target: plainLink() });
    doc.fire('mousedown', { button: 1, target: keepLink() });
    assert.equal(hasPlace(s), true);
    assert.equal(s.getItem(KEEP_PLACE_FLAG_KEY), null);

    // Back/Forward keeps
    doc.fire('livewire:navigate', { detail: { history: true } });
    assert.equal(hasPlace(s), true);

    // the Up button (a wire:click button): click, then the server answers with an in-app navigation
    doc.fire('click', { button: 0, target: keepButton() });
    nowMs += 400;
    doc.fire('livewire:navigate', { detail: { history: false } });
    assert.equal(hasPlace(s), true, 'Up keeps the place of the folder above');

    // Enter on the image page's Back link (no click event at all)
    doc.fire('keydown', { key: 'Enter', target: keepLink() });
    doc.fire('livewire:navigate', { detail: { history: false } });
    assert.equal(hasPlace(s), true);

    // an ordinary link or Enter on it: top
    doc.fire('keydown', { key: 'Enter', target: plainLink() });
    doc.fire('livewire:navigate', { detail: { history: false } });
    assert.equal(hasPlace(s), false);

    // Livewire.navigate() from code: top
    rememberPlace(s, placeKey('/collection/images'), 42, NOW_MS);
    doc.fire('livewire:navigate', { detail: { history: false } });
    assert.equal(hasPlace(s), false);
});

test('watchNavigation: reload and Back to a full page keep the places at start', () => {
    for (const type of ['reload', 'back_forward']) {
        const s = withPlace();
        watchNavigation({ doc: fakeDocument(), storage: s, navigationType: type, now: () => NOW_MS });
        assert.equal(hasPlace(s), true, type);
    }
});

test('currentNavigationType reads performance and survives a browser that has none', () => {
    assert.equal(currentNavigationType({ getEntriesByType: () => [{ type: 'reload' }] }), 'reload');
    assert.equal(currentNavigationType({ getEntriesByType: () => [] }), null);
    assert.equal(currentNavigationType(undefined), null);
    assert.equal(currentNavigationType({ getEntriesByType() { throw new Error('no'); } }), null);
});
