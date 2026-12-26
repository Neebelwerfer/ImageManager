import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import imageGrid, { gridParts } from '../../resources/js/Images/ImageGrid.js';
import { placeKey, recallPlace, rememberPlace, saveSnapshot, snapshotKey } from '../../resources/js/Images/GridLogic.js';

// The grid reads the address and the history of the browser by default; most tests do not care, so give them a quiet one.
globalThis.window = { location: { pathname: '/x', search: '' }, history: { state: null, scrollRestoration: 'auto', pushState() {}, replaceState() {}, back() {} }, scrollY: 0, scrollTo() {}, addEventListener() {}, removeEventListener() {} };

globalThis.Image = class { set src(value) {} };
const config = { listUrl: '/grid/list', cardsUrl: '/grid/cards', params: { source: 'images' }, thumbnailUrl: '/thumbnail/', imageUrl: '/images/', chunkSize: 60 };
const idsOf = (n) => Array.from({ length: n }, (_, i) => 'id' + String(i).padStart(4, '0'));
const memory = () => { const data = {}; return { getItem: (k) => data[k] ?? null, setItem: (k, v) => { data[k] = v; }, removeItem: (k) => { delete data[k]; } }; };

/** A server stand-in: list answers with `ids`, cards answers for the asked ids unless they are in `gone`. */
function server(ids, { gone = [], failWith = null } = {}) {
    const calls = { list: 0, cards: [] };
    const fetch = async (url) => {
        if (failWith) return { ok: false, status: failWith, json: async () => ({}) };
        const u = new URL(url, 'http://x');
        if (u.pathname === '/grid/list') { calls.list++; return { ok: true, status: 200, json: async () => ({ ids, total: ids.length, truncated: false }) }; }
        const asked = u.searchParams.getAll('ids[]');
        calls.cards.push(asked);

        return { ok: true, status: 200, json: async () => ({ cards: asked.filter((id) => !gone.includes(id)).map((uuid) => ({ uuid, owned: true, label: null })) }) };
    };

    return { fetch, calls };
}

function grid(ids, options = {}, deps = {}) {
    const s = server(ids, options);
    const g = imageGrid(config, { fetch: s.fetch, storage: memory(), address: () => '/collection/images', ...deps });
    g.$nextTick = (fn) => fn();
    g.$dispatch = (name, detail) => { g.dispatched = { name, detail }; };

    return { g, s };
}

test('loading the list draws the first chunk only and knows the total', async () => {
    const { g, s } = grid(idsOf(130));
    await g.loadList();
    assert.equal(g.total, 130);
    assert.equal(g.cards.length, 60);
    assert.equal(g.consumed, 60);
    assert.equal(s.calls.list, 1);
    assert.equal(s.calls.cards.length, 1);
    assert.deepEqual(g.cards.slice(0, 2).map((c) => [c.uuid, c.index]), [['id0000', 0], ['id0001', 1]]);
});

test('more cards come chunk by chunk, each id once and in order, until the list is used up', async () => {
    const { g, s } = grid(idsOf(130));
    await g.loadList();
    await g.loadMore();
    await g.loadMore();
    await g.loadMore(); // nothing left: no request
    assert.equal(g.cards.length, 130);
    assert.equal(s.calls.cards.length, 3);
    assert.deepEqual(g.cards.map((c) => c.uuid), idsOf(130));
    assert.equal(new Set(g.cards.map((c) => c.uuid)).size, 130);
});

test('a card the server no longer shows is skipped without drifting the next chunk or looping', async () => {
    const ids = idsOf(130);
    const { g } = grid(ids, { gone: [ids[3], ids[61]] });
    await g.loadList();
    await g.loadMore();
    await g.loadMore();
    assert.equal(g.consumed, 130);
    assert.equal(g.cards.length, 128);
    assert.equal(g.cards.find((c) => c.uuid === ids[62]).index, 62, 'the index is the place in the list, not in the drawn cards');
    assert.equal(new Set(g.cards.map((c) => c.uuid)).size, 128);
});

test('a second loadMore while one is running does nothing', async () => {
    const { g, s } = grid(idsOf(130));
    await g.loadList();
    await Promise.all([g.loadMore(), g.loadMore(), g.loadMore()]);
    assert.equal(s.calls.cards.length, 2);
    assert.equal(g.cards.length, 120);
});

test('an answer to an older question is thrown away when the list was asked for again', async () => {
    let release;
    const slow = new Promise((resolve) => { release = resolve; });
    let call = 0;
    const fetch = async (url) => {
        const u = new URL(url, 'http://x');
        if (u.pathname === '/grid/cards') { const asked = u.searchParams.getAll('ids[]'); return { ok: true, status: 200, json: async () => ({ cards: asked.map((uuid) => ({ uuid, owned: true, label: null })) }) }; }
        call++;
        if (call === 1) await slow; // the first list answer arrives late
        const ids = call === 1 ? ['old1', 'old2'] : ['new1'];

        return { ok: true, status: 200, json: async () => ({ ids, total: ids.length, truncated: false }) };
    };
    const g = imageGrid(config, { fetch, storage: memory(), address: () => '/x' });
    g.$nextTick = (fn) => fn();
    const first = g.loadList();
    const second = g.loadList();
    await second;
    release();
    await first;
    assert.deepEqual(g.cards.map((c) => c.uuid), ['new1']);
    assert.equal(g.total, 1);
});

test('reload takes new filters and starts again; keepExtent redraws as many cards as were on the page', async () => {
    const { g } = grid(idsOf(200));
    await g.loadList();
    await g.loadMore();
    await g.loadMore();
    assert.equal(g.cards.length, 180);
    g.reload({ params: { tags: 'beach' } }); // the detail of a grid-reload event
    await new Promise((r) => setTimeout(r, 0));
    assert.deepEqual(g.params, { source: 'images', tags: 'beach' });
    assert.equal(g.cards.length, 60, 'a new search starts at the top');
    await g.loadMore();
    g.reload({ keepExtent: true });
    await new Promise((r) => setTimeout(r, 0));
    assert.equal(g.cards.length, 120);
});

test('reload takes the event detail as it comes: nothing, null or only some keys', async () => {
    const { g, s } = grid(idsOf(5));
    await g.loadList();
    g.toggleSelected('id0001');
    g.reload();
    g.reload(null);
    g.reload({ clearSelection: true });
    await new Promise((r) => setTimeout(r, 0));
    assert.equal(s.calls.list, 4);
    assert.deepEqual(g.params, { source: 'images' }, 'without params the grid keeps its own');
    assert.equal(g.selectedCount, 0);
});

test('selecting: tick one, tick it off, select everything in the list (not only what is drawn), clear', async () => {
    const { g } = grid(idsOf(130));
    await g.loadList();
    g.toggleSelected('id0001');
    g.toggleSelected('id0002');
    g.toggleSelected('id0001');
    assert.deepEqual(g.selectedUuids(), ['id0002']);
    assert.equal(g.selectedCount, 1);
    g.selectAllMatching();
    assert.equal(g.selectedCount, 130);
    assert.equal(g.allSelected(), true);
    assert.equal(g.cards.length, 60, 'nothing more was drawn');
    g.clearSelection();
    assert.equal(g.selectedCount, 0);
    assert.equal(g.allSelected(), false);
});

test('leaving select mode clears the ticks', async () => {
    const { g } = grid(idsOf(10));
    await g.loadList();
    g.toggleSelectMode();
    g.toggleSelected('id0001');
    g.toggleSelectMode();
    assert.equal(g.selectMode, false);
    assert.equal(g.selectedCount, 0);
});

test('a new list drops ticks on images that are no longer in it', async () => {
    const s = server(idsOf(5));
    const g = imageGrid(config, { fetch: s.fetch, storage: memory(), address: () => '/x' });
    g.$nextTick = (fn) => fn();
    await g.loadList();
    g.selectAllMatching();
    g.ids = [];
    g.pruneSelection();
    assert.equal(g.selectedCount, 0);
    const s2 = server(idsOf(5).slice(2));
    const g2 = imageGrid(config, { fetch: s2.fetch, storage: memory(), address: () => '/x' });
    g2.selected = { id0000: true, id0003: true };
    g2.selectedCount = 2;
    g2.$nextTick = (fn) => fn();
    await g2.loadList();
    assert.deepEqual(g2.selectedUuids(), ['id0003']);
    assert.equal(g2.selectedCount, 1);
});

test('a click ticks the card in select mode and otherwise opens it in Single view', async () => {
    const { g } = grid(idsOf(10));
    await g.loadList();
    g.activate(g.cards[3]);
    assert.equal(g.single, 3);
    assert.equal(g.singleUuid(), 'id0003');
    g.single = null;
    g.selectMode = true;
    g.activate(g.cards[4]);
    assert.equal(g.single, null);
    assert.deepEqual(g.selectedUuids(), ['id0004']);
});

test('errors become a message: signed out, server trouble', async () => {
    const signedOut = grid(idsOf(3), { failWith: 401 }).g;
    await signedOut.loadList();
    assert.match(signedOut.error, /signed out/i);
    assert.equal(signedOut.loading, false);
    const broken = grid(idsOf(3), { failWith: 500 }).g;
    await broken.loadList();
    assert.match(broken.error, /500/);
});

test('a remembered place draws enough cards for it and scrolls to it, once; with none remembered the list starts at the top', async () => {
    const storage = memory();
    rememberPlace(storage, placeKey('/collection/images'), 130);
    const scrolled = [];
    const back = imageGrid(config, { fetch: server(idsOf(400)).fetch, storage, address: () => '/collection/images' });
    back.$nextTick = (fn) => fn();
    back.$root = { querySelector: (selector) => ({ scrollIntoView: () => scrolled.push(selector) }) };
    await back.loadList({ restore: true });
    assert.equal(back.cards.length, 180);
    assert.deepEqual(scrolled, ['[data-grid-index="130"]']);
    assert.equal(recallPlace(storage, placeKey('/collection/images')), null, 'used up');

    const fresh = imageGrid(config, { fetch: server(idsOf(400)).fetch, storage, address: () => '/collection/images' });
    fresh.$nextTick = (fn) => fn();
    await fresh.loadList({ restore: true });
    assert.equal(fresh.cards.length, 60);
});

test('thumbnail addresses need only the id', () => {
    const { g } = grid([]);
    assert.equal(g.thumbnailUrl('abc'), '/thumbnail/abc');
});

test('the round "i" opens the Details modal for that image', async () => {
    const calls = [];
    const g = imageGrid(config, { fetch: server([]).fetch, storage: memory(), address: () => '/x', livewire: (...args) => calls.push(args) });
    g.openDetails({ uuid: 'abc' });
    const plain = imageGrid(config, { fetch: server([]).fetch, storage: memory(), address: () => '/x', livewire: (...args) => calls.push(args) });
    plain.openDetails({ uuid: 'def' });
    assert.deepEqual(calls, [
        ['openModal', { component: 'modal.image.details', arguments: { imageUuid: 'abc' } }],
        ['openModal', { component: 'modal.image.details', arguments: { imageUuid: 'def' } }],
    ]);
    assert.equal(g.config_details, true);
    assert.equal(imageGrid({ ...config, details: false }, { fetch: server([]).fetch, storage: memory(), address: () => '/x' }).config_details, false);
});

test('retry asks for the list when there is none yet, else for the next cards', async () => {
    const { g, s } = grid(idsOf(130));
    g.retry();
    await new Promise((r) => setTimeout(r, 0));
    assert.equal(s.calls.list, 1);
    g.retry();
    await new Promise((r) => setTimeout(r, 0));
    assert.equal(g.cards.length, 120);
    assert.equal(s.calls.list, 1);
});

/** A browser stand-in for Single view: a location and a history that records what was done to it. */
function singleGrid(ids, { search = '', address = null, document: fakeDoc = null, ...options } = {}) {
    const location = { pathname: '/collection/albums/7', search };
    const log = [];
    const fakeHistory = {
        state: null,
        pushState: (state, title, address) => { log.push(['push', address]); const u = new URL(address, 'http://x'); location.search = u.search; },
        replaceState: (state, title, address) => { log.push(['replace', address]); const u = new URL(address, 'http://x'); location.search = u.search; },
        back: () => { log.push(['back']); location.search = ''; },
    };
    const preloaded = [];
    const scrollSpy = { y: 700, set(y) { this.y = y; this.sets.push(y); }, get() { return this.y; }, sets: [] };
    const s = server(ids, options);
    const g = imageGrid(config, { fetch: s.fetch, storage: memory(), address: address ?? (() => '/x'), where: () => location, history: () => fakeHistory, preload: (uuid) => preloaded.push(uuid), scroll: scrollSpy, ...(fakeDoc ? { document: fakeDoc } : {}) });
    g.$nextTick = (fn) => fn();

    return { g, log, location, preloaded, s, scrollSpy };
}

test('opening Single view adds ?image= with one history entry; stepping only replaces it', async () => {
    const { g, log } = singleGrid(idsOf(10));
    await g.loadList();
    g.openSingle(3);
    g.step(1);
    g.step(1);
    assert.deepEqual(log, [['push', '/collection/albums/7?image=id0003'], ['replace', '/collection/albums/7?image=id0004'], ['replace', '/collection/albums/7?image=id0005']]);
    assert.equal(g.single, 5);
});

test('stepping stops at both ends and does not wrap', async () => {
    const { g } = singleGrid(idsOf(3));
    await g.loadList();
    g.openSingle(0);
    g.step(-1);
    assert.equal(g.single, 0);
    g.step(1); g.step(1); g.step(1);
    assert.equal(g.single, 2);
});

test('closing Single view goes back in history when opening added an entry', async () => {
    const { g, log } = singleGrid(idsOf(5));
    await g.loadList();
    g.openSingle(1);
    g.closeSingle();
    assert.equal(g.single, null);
    assert.deepEqual(log.at(-1), ['back']);
    g.closeSingle(); // already closed: nothing more
    assert.equal(log.filter((entry) => entry[0] === 'back').length, 1);
});

test('a page opened with ?image=uuid shows that image; an image not in the list drops the parameter', async () => {
    const open = singleGrid(idsOf(130), { search: '?image=id0070&view=all' });
    await open.g.loadList();
    assert.equal(open.g.single, 70);
    assert.equal(open.log.length, 0, 'nothing is pushed for an address that already says it');

    const missing = singleGrid(idsOf(5), { search: '?image=nope&view=all' });
    await missing.g.loadList();
    assert.equal(missing.g.single, null);
    assert.deepEqual(missing.log, [['replace', '/collection/albums/7?view=all']]);
});

test('Back and Forward (popstate) make Single view follow the address', async () => {
    const { g, location } = singleGrid(idsOf(10));
    await g.loadList();
    location.search = '?image=id0004';
    g.syncSingleFromAddress();
    assert.equal(g.single, 4);
    location.search = '';
    g.syncSingleFromAddress();
    assert.equal(g.single, null);
});

test('the next and the previous picture are fetched ahead', async () => {
    const { g, preloaded } = singleGrid(idsOf(10));
    await g.loadList();
    g.openSingle(5);
    assert.deepEqual(preloaded, ['id0006', 'id0004']);
    preloaded.length = 0;
    g.openSingle(0); // replaces; only a next exists
    assert.deepEqual(preloaded, ['id0001']);
});

test('after a reload Single view stays on the same image, moves on when it is gone, and closes on an empty list', async () => {
    const ids = idsOf(10);
    const { g, s } = singleGrid(ids);
    await g.loadList();
    g.openSingle(4);
    await g.loadList({ keepExtent: true });
    assert.equal(g.single, 4);

    const gone = singleGrid(ids.filter((id) => id !== 'id0004'));
    await gone.g.loadList();
    gone.g.ids = ids; gone.g.cards = []; gone.g.single = 4;
    await gone.g.loadList({ keepExtent: true });
    assert.equal(gone.g.singleUuid(), 'id0005', 'the next image took its place');

    const empty = singleGrid([]);
    await empty.g.loadList();
    empty.g.ids = ids; empty.g.single = 4; empty.g.singlePushed = true;
    await empty.g.loadList({ keepExtent: true });
    assert.equal(empty.g.single, null);
    assert.deepEqual(empty.log.at(-1), ['back']);
});

test('the toolbar Single button starts at the first card on the screen', async () => {
    const { g } = singleGrid(idsOf(10));
    await g.loadList();
    const cards = g.cards.map((card, i) => ({ dataset: { gridIndex: String(card.index) }, getBoundingClientRect: () => ({ bottom: i < 3 ? -50 : 100 + i }) }));
    g.$root = { querySelectorAll: () => cards };
    g.openFirstVisible();
    assert.equal(g.single, 3);
});
test('coming back shows the kept list at once without asking for it, scrolls to the place, then checks quietly', async () => {
    const storage = memory();
    const ids = idsOf(130);
    const cards = ids.slice(0, 60).map((uuid, index) => ({ uuid, owned: true, label: null, index }));
    saveSnapshot(storage, snapshotKey('/collection/images'), { ids, cards, consumed: 60, total: 130, truncated: false });
    rememberPlace(storage, placeKey('/collection/images'), 40);
    const s = server(ids);
    const scrolled = [];
    const g = imageGrid(config, { fetch: s.fetch, storage, address: () => '/collection/images' });
    g.$nextTick = (fn) => fn();
    g.$root = { querySelector: (selector) => ({ scrollIntoView: () => scrolled.push(selector) }) };

    assert.equal(g.applySnapshot(), true);
    assert.equal(g.cards.length, 60);
    assert.equal(g.total, 130);
    assert.equal(g.listReady, true);
    assert.equal(g.loading, false, 'no loading state: the list is on screen');
    assert.equal(s.calls.list, 0);
    assert.deepEqual(scrolled, ['[data-grid-index="40"]']);

    await g.refreshQuietly();
    assert.equal(s.calls.list, 1);
    assert.equal(s.calls.cards.length, 0, 'the list was the same: nothing is redrawn');
    assert.equal(g.cards.length, 60);
});

test('when the list changed meanwhile, the quiet check redraws as many cards as were shown', async () => {
    const storage = memory();
    const old = idsOf(130);
    const cards = old.slice(0, 60).map((uuid, index) => ({ uuid, owned: true, label: null, index }));
    saveSnapshot(storage, snapshotKey('/collection/images'), { ids: old, cards, consumed: 60, total: 130, truncated: false });
    rememberPlace(storage, placeKey('/collection/images'), 5);
    const fresh = ['newest', ...old];
    const g = imageGrid(config, { fetch: server(fresh).fetch, storage, address: () => '/collection/images' });
    g.$nextTick = (fn) => fn();
    g.$root = { querySelector: () => null };
    g.applySnapshot();
    await g.refreshQuietly();
    assert.equal(g.ids[0], 'newest');
    assert.equal(g.total, 131);
    assert.equal(g.cards.length, 60);
    assert.equal(g.cards[0].uuid, 'newest');
});

test('without a remembered place or a snapshot nothing is applied and the page loads as usual', async () => {
    const storage = memory();
    const g = imageGrid(config, { fetch: server(idsOf(3)).fetch, storage, address: () => '/collection/images' });
    assert.equal(g.applySnapshot(), false);
    saveSnapshot(storage, snapshotKey('/collection/images'), { ids: ['a'], cards: [], consumed: 0, total: 1, truncated: false });
    assert.equal(g.applySnapshot(), false, 'a snapshot alone, without a place, is not used (a link click starts fresh)');
});

test('the bars of Single view are shown again whenever it is opened', async () => {
    const { g } = singleGrid(idsOf(5));
    await g.loadList();
    g.openSingle(1);
    g.singleChrome = false;
    g.step(1);
    assert.equal(g.singleChrome, false, 'stepping keeps the picture free of bars');
    g.closeSingle();
    g.openSingle(0);
    assert.equal(g.singleChrome, true);
});
test('closing Single view puts the page back where it was scrolled, whichever way it is closed', async () => {
    const { g, scrollSpy, location } = singleGrid(idsOf(10));
    await g.loadList();
    g.openSingle(2);
    scrollSpy.y = 0; // something moved the scroll while Single view was open
    g.closeSingle();
    assert.deepEqual(scrollSpy.sets, [700]);

    g.openSingle(3);
    location.search = '';
    g.syncSingleFromAddress(); // the Back button: the address lost ?image=
    assert.deepEqual(scrollSpy.sets, [700, 700]);

    g.syncSingleFromAddress(); // nothing was open: no scroll change
    assert.equal(scrollSpy.sets.length, 2);
});

test('a page shown with Single view already open (after Back from another page) has no scroll of its own to restore', async () => {
    const { g, scrollSpy, location } = singleGrid(idsOf(10), { search: '?image=id0004' });
    await g.loadList();
    assert.equal(g.single, 4);
    location.search = '';
    g.syncSingleFromAddress();
    assert.equal(scrollSpy.sets.length, 0);
});

test('the grid takes the browser scroll restoration while it is on screen and gives it back afterwards', async () => {
    window.history.scrollRestoration = 'auto';
    const { g } = singleGrid(idsOf(3));
    g.$refs = {};
    g.init();
    assert.equal(window.history.scrollRestoration, 'manual');
    g.destroy();
    await new Promise((r) => setTimeout(r, 5));
    assert.equal(window.history.scrollRestoration, 'auto');
});
/** Listeners by event name, like addEventListener on a window or document; fire() returns the event so preventDefault can be checked. */
function listenerHost() {
    const listeners = {};

    return {
        listeners,
        addEventListener: (type, fn) => { (listeners[type] ??= []).push(fn); },
        removeEventListener: (type, fn) => { listeners[type] = (listeners[type] ?? []).filter((f) => f !== fn); },
        fire(type, detail) { const event = { type, detail, defaultPrevented: false, preventDefault() { this.defaultPrevented = true; } }; (listeners[type] ?? []).forEach((fn) => fn(event)); return event; },
    };
}
test('Back/Forward inside the page is answered by the grid (Livewire is told no); another page is left to Livewire', async () => {
    const win = listenerHost();
    const realAdd = window.addEventListener; const realRemove = window.removeEventListener;
    window.addEventListener = win.addEventListener; window.removeEventListener = win.removeEventListener;
    const doc = listenerHost();
    try {
        // The address the grid remembers its list under, read from the (fake) browser location, as in a page.
        const holder = {};
        const { g, location } = singleGrid(idsOf(10), { address: () => holder.location.pathname + holder.location.search, document: doc });
        holder.location = location;
        g.$refs = {};
        await g.loadList();
        g.init();

        location.search = '?image=id0003'; // the browser has moved the address before popstate and Livewire's navigate
        assert.equal(doc.fire('livewire:navigate', { history: true }).defaultPrevented, true, 'Livewire keeps its copy of the page');
        win.fire('popstate');
        assert.equal(g.single, 3);
        assert.equal(doc.fire('livewire:navigate', { history: false }).defaultPrevented, false, 'a link is never stopped');

        location.search = '?tags=beach'; // the same path but another list (a search): not this page's entry
        assert.equal(doc.fire('livewire:navigate', { history: true }).defaultPrevented, false, 'Livewire swaps the page');
        win.fire('popstate');
        assert.equal(g.single, 3, 'Single view is left alone for another page');
        location.search = '';

        location.pathname = '/collection/images'; // the entry belongs to another page
        assert.equal(doc.fire('livewire:navigate', { history: true }).defaultPrevented, false, 'Livewire swaps the page');
        g.destroy();
        assert.equal((doc.listeners['livewire:navigate'] ?? []).length, 0);
        assert.equal((win.listeners.popstate ?? []).length, 0);
    } finally {
        window.addEventListener = realAdd; window.removeEventListener = realRemove;
    }
});
test('leaving by Back/Forward saves the place under this page\'s own address, not the address already switched to', async () => {
    const storage = memory();
    const location = { pathname: '/collection/images', search: '' };
    const g = imageGrid(config, { fetch: server(idsOf(10)).fetch, storage, where: () => location, address: () => location.pathname + location.search, history: () => window.history });
    g.$nextTick = (fn) => fn();
    g.$refs = {};
    await g.loadList();
    g.init();
    g.$root = { querySelectorAll: () => g.cards.map((card) => ({ dataset: { gridIndex: String(card.index) }, getBoundingClientRect: () => ({ bottom: card.index < 4 ? -10 : 50 }) })) };

    location.pathname = '/collection/albums/1'; // popstate already moved the address when "leaving" fires
    g.rememberPlaceNow();

    assert.equal(recallPlace(storage, placeKey('/collection/images')), 4);
    assert.equal(recallPlace(storage, placeKey('/collection/albums/1')), null, 'the page being opened is left alone');
    g.destroy();
});
test('alwaysSelect (Recently deleted): a click always ticks and select mode cannot be switched off', async () => {
    const g = imageGrid({ ...config, alwaysSelect: true }, { fetch: server(idsOf(5)).fetch, storage: memory(), address: () => '/x' });
    g.$nextTick = (fn) => fn();
    await g.loadList();
    assert.equal(g.selectMode, true);
    g.activate(g.cards[1]);
    assert.deepEqual(g.selectedUuids(), ['id0001']);
    assert.equal(g.single, null);
    g.toggleSelectMode();
    assert.equal(g.selectMode, true);
    assert.equal(g.selectedCount, 1);
});

test('a reload that keeps the extent never empties the grid while it draws (the page must not collapse)', async () => {
    const ids = idsOf(130);
    const lengths = [];
    let g;
    const base = server(ids);
    const fetch = async (url) => {
        if (g) lengths.push(g.cards.length);
        return base.fetch(url);
    };
    g = imageGrid(config, { fetch, storage: memory(), address: () => '/x' });
    g.$nextTick = (fn) => fn();
    await g.loadList();
    await g.loadMore();
    assert.equal(g.cards.length, 120);
    lengths.length = 0;
    await g.loadList({ keepExtent: true });
    assert.equal(g.cards.length, 120);
    assert.ok(lengths.every((length) => length === 120), `the grid kept its ${120} cards while redrawing: ${lengths}`);
});

test('a grid without a chunk size from the page fails loudly', () => {
    const { chunkSize, ...withoutChunk } = config;
    void chunkSize;
    assert.throws(() => imageGrid(withoutChunk, { fetch: server([]).fetch, storage: memory(), address: () => '/x' }), /chunkSize/);
    assert.throws(() => imageGrid({ ...config, chunkSize: 0 }, { fetch: server([]).fetch, storage: memory(), address: () => '/x' }), /chunkSize/);
});

test('the chunk size comes from the server when it says so', async () => {
    const s = server(idsOf(50));
    const g = imageGrid({ ...config, chunkSize: 20 }, { fetch: s.fetch, storage: memory(), address: () => '/x' });
    g.$nextTick = (fn) => fn();
    await g.loadList();
    assert.equal(g.cards.length, 20);
    assert.equal(s.calls.cards[0].length, 20);
});

test('after a reload moved Single view to another image the address names that image', async () => {
    const ids = idsOf(10);
    const { g, log } = singleGrid(ids);
    await g.loadList();
    g.openSingle(4);
    log.length = 0;
    g.ids = ids; // the list as the server will answer it, minus the open image
    const without = ids.filter((id) => id !== 'id0004');
    const answered = singleGrid(without);
    g.params = { source: 'images' };
    const original = g.ask.bind(g);
    g.ask = async (url) => (url.includes('/grid/list') ? { ids: without, total: 9, truncated: false } : original(url));
    await g.loadList({ keepExtent: true });
    assert.equal(g.singleUuid(), 'id0005');
    assert.deepEqual(log.at(-1), ['replace', '/collection/albums/7?image=id0005']);
    void answered;
});

test('a snapshot kept by another person is not shown', async () => {
    const storage = memory();
    const key = snapshotKey('/collection/images');
    saveSnapshot(storage, key, { userId: 7, ids: ['a'], cards: [{ uuid: 'a', owned: true, label: null, index: 0 }], consumed: 1, total: 1, truncated: false });
    rememberPlace(storage, placeKey('/collection/images'), 0);
    const mine = imageGrid({ ...config, userId: 7 }, { fetch: server(['a']).fetch, storage, address: () => '/collection/images' });
    mine.$nextTick = (fn) => fn();
    mine.$root = { querySelector: () => null };
    assert.equal(mine.applySnapshot(), true);

    rememberPlace(storage, placeKey('/collection/images'), 0);
    const other = imageGrid({ ...config, userId: 8 }, { fetch: server(['a']).fetch, storage, address: () => '/collection/images' });
    assert.equal(other.applySnapshot(), false);
});
// The grid is three parts spread into one object (ImageGrid.js): a name in two parts would silently replace the other.
test('the list, the selection and Single view have no name in common', () => {
    const parts = gridParts(config, { fetch: server([]).fetch, storage: memory(), address: () => '/x' });
    const names = Object.fromEntries(Object.entries(parts).map(([part, object]) => [part, Object.keys(object)]));
    const seen = new Map();
    for (const [part, keys] of Object.entries(names)) {
        for (const key of keys) {
            assert.equal(seen.has(key), false, `"${key}" is in both ${seen.get(key)} and ${part}`);
            seen.set(key, part);
        }
    }
    assert.deepEqual(Object.keys(parts).sort(), ['list', 'selection', 'single']);
});

// Every name the Blade files call inside x-data="imageGrid(...)" must be on the composed grid.
test('the composed grid has every method and field the grid views use', () => {
    const views = [
        'resources/views/livewire/collection/images.blade.php',
        'resources/views/livewire/collection/deleted.blade.php',
        'resources/views/livewire/collection/show/grid-and-single.blade.php',
        'resources/views/components/grid/scope.blade.php',
        'resources/views/components/grid/endless-cards.blade.php',
        'resources/views/components/grid/selection-bar.blade.php',
        'resources/views/components/grid/single-view.blade.php',
    ];
    // Methods of other x-data scopes nested in these views (subfolderView, swipeNav) and plain JavaScript.
    const notTheGrid = new Set(['choose', 'touchStart', 'touchEnd', 'if']);
    const called = new Set();
    for (const view of views) {
        const source = readFileSync(new URL('../../' + view, import.meta.url), 'utf8');
        for (const [, code] of source.matchAll(/(?:x-on:[\w.:-]+|x-show|x-text|x-effect|x-bind:[\w-]+|\s:[\w-]+)="([^"]*)"/g)) {
            for (const [, name] of code.matchAll(/(?<![.\w$>])([A-Za-z_]\w*)\s*\(/g)) if (!notTheGrid.has(name)) called.add(name);
        }
    }
    const g = imageGrid(config, { fetch: server([]).fetch, storage: memory(), address: () => '/x' });
    assert.ok(called.size >= 15, 'the views were read: ' + [...called].join(', '));
    for (const name of called) assert.equal(typeof g[name], 'function', name);
    // Fields the views read (x-show, x-text, :class ...).
    for (const field of ['ids', 'cards', 'total', 'truncated', 'listReady', 'loading', 'error', 'selected', 'selectedCount', 'selectMode', 'single', 'singleChrome', 'config_details']) {
        assert.ok(field in g, field);
    }
});
