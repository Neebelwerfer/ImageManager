import test from 'node:test';
import assert from 'node:assert/strict';
import imageGrid from '../../resources/js/Images/ImageGrid.js';
import { placeKey, recallPlace, rememberPlace } from '../../resources/js/Images/GridLogic.js';

const config = { listUrl: '/grid/list', cardsUrl: '/grid/cards', params: { source: 'images' }, thumbnailUrl: '/thumbnail/' };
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
    g.reload({ tags: 'beach' });
    await new Promise((r) => setTimeout(r, 0));
    assert.deepEqual(g.params, { source: 'images', tags: 'beach' });
    assert.equal(g.cards.length, 60, 'a new search starts at the top');
    await g.loadMore();
    g.reload(null, { keepExtent: true });
    await new Promise((r) => setTimeout(r, 0));
    assert.equal(g.cards.length, 120);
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

test('a click ticks the card in select mode and otherwise tells the page to open it', async () => {
    const { g } = grid(idsOf(10));
    await g.loadList();
    g.activate(g.cards[3]);
    assert.deepEqual(g.dispatched, { name: 'grid-open', detail: { uuid: 'id0003', index: 3 } });
    g.dispatched = null;
    g.selectMode = true;
    g.activate(g.cards[4]);
    assert.equal(g.dispatched, null);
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

test('the round "i" opens the Details modal for that image, with the list source when there is one', async () => {
    const calls = [];
    const g = imageGrid({ ...config, detailsSource: 'albums' }, { fetch: server([]).fetch, storage: memory(), address: () => '/x', livewire: (...args) => calls.push(args) });
    g.openDetails({ uuid: 'abc' });
    const plain = imageGrid(config, { fetch: server([]).fetch, storage: memory(), address: () => '/x', livewire: (...args) => calls.push(args) });
    plain.openDetails({ uuid: 'def' });
    assert.deepEqual(calls, [
        ['openModal', { component: 'modal.image.details', arguments: { imageUuid: 'abc', source: 'albums' } }],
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
