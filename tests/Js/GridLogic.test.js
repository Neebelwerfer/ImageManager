import test from 'node:test';
import assert from 'node:assert/strict';
import { SNAPSHOT_MAX_CHARS, loadSnapshot, saveSnapshot, snapshotKey, IMAGE_PARAM, imageFromSearch, indexAfterReload, listAddress, stepIndex, withImage, SCROLL_MEMORY_MINUTES, buildQuery, countToShow, firstVisibleIndex, forgetAllPlaces, forgetPlace, nextChunk, placeKey, recallPlace, rememberPlace } from '../../resources/js/Images/GridLogic.js';

const memory = () => { const data = {}; return { getItem: (k) => data[k] ?? null, setItem: (k, v) => { data[k] = v; }, removeItem: (k) => { delete data[k]; }, data }; };
const CHUNK = 60; // what the server sends as chunkSize
const broken = { getItem() { throw new Error('denied'); }, setItem() { throw new Error('denied'); }, removeItem() { throw new Error('denied'); } };

test('the next chunk is the ids after the ones already asked for, at most one chunk', () => {
    const ids = Array.from({ length: 130 }, (_, i) => 'id' + i);
    assert.equal(nextChunk(ids, 0, CHUNK).length, CHUNK);
    assert.equal(nextChunk(ids, 60, CHUNK)[0], 'id60');
    assert.equal(nextChunk(ids, 120, CHUNK).length, 10);
    assert.deepEqual(nextChunk(ids, 130, CHUNK), []);
    assert.deepEqual(nextChunk([], 0, CHUNK), []);
});

test('countToShow makes whole chunks so the remembered card is on the page, never more than the list', () => {
    assert.equal(countToShow(0, 500, CHUNK), 60);
    assert.equal(countToShow(59, 500, CHUNK), 60);
    assert.equal(countToShow(60, 500, CHUNK), 120);
    assert.equal(countToShow(130, 500, CHUNK), 180);
    assert.equal(countToShow(9999, 500, CHUNK), 500);
    assert.equal(countToShow(5, 20, CHUNK), 20);
    assert.equal(countToShow(-1, 500, CHUNK), 60);
    assert.equal(countToShow(NaN, 500, CHUNK), 60);
});

test('a place is remembered per address and read back', () => {
    const storage = memory();
    const key = placeKey('/collection/albums/7?view=all');
    assert.notEqual(key, placeKey('/collection/albums/7'));
    assert.equal(recallPlace(storage, key), null);
    rememberPlace(storage, key, 84, 1000);
    assert.equal(recallPlace(storage, key, 2000), 84);
    assert.equal(recallPlace(storage, key, 2000), 84, 'reading does not erase it');
    forgetPlace(storage, key);
    assert.equal(recallPlace(storage, key, 2000), null);
});

test('an old, damaged or unavailable place reads as nothing and never throws', () => {
    const storage = memory();
    const key = placeKey('/x');
    rememberPlace(storage, key, 5, 0);
    assert.equal(recallPlace(storage, key, SCROLL_MEMORY_MINUTES * 60 * 1000 + 1), null);
    storage.setItem(key, 'not json');
    assert.equal(recallPlace(storage, key), null);
    storage.setItem(key, JSON.stringify({ index: -3, at: Date.now() }));
    assert.equal(recallPlace(storage, key), null);
    assert.doesNotThrow(() => { rememberPlace(broken, key, 1); recallPlace(broken, key); forgetPlace(broken, key); });
});

test('the first visible card is the first whose bottom is below the top of the screen', () => {
    assert.equal(firstVisibleIndex([-300, -100, 40, 300]), 2);
    assert.equal(firstVisibleIndex([10, 20]), 0);
    assert.equal(firstVisibleIndex([-5, -4]), 0, 'nothing below the top: start of the list');
    assert.equal(firstVisibleIndex([]), 0);
    assert.equal(firstVisibleIndex([-10, 80], 100), 0);
});

test('the query leaves out empty values, turns true into 1 and repeats ids[]', () => {
    assert.equal(buildQuery({ source: 'album', id: 7, tags: '', unsorted: false, shared: true, view: null }), 'source=album&id=7&shared=1');
    assert.equal(buildQuery({ source: 'images' }, ['a', 'b']), 'source=images&ids%5B%5D=a&ids%5B%5D=b');
    assert.equal(buildQuery({ tags: 'a b&c' }), 'tags=a+b%26c');
});

test('forgetAllPlaces removes every remembered place and nothing else', () => {
    // sessionStorage lists its items as own properties and keeps its methods on the prototype; mimic that
    const methods = { getItem(k) { return this[k] ?? null; }, setItem(k, v) { this[k] = String(v); }, removeItem(k) { delete this[k]; } };
    const store = Object.assign(Object.create(methods), { other: 'x' });
    rememberPlace(store, placeKey('/a'), 1);
    rememberPlace(store, placeKey('/b'), 2);
    forgetAllPlaces(store);
    assert.deepEqual(Object.keys(store), ['other']);
    assert.doesNotThrow(() => forgetAllPlaces(broken));
});

test('stepIndex moves by delta and stops at both ends; no list gives null', () => {
    assert.equal(stepIndex(2, 1, 5), 3);
    assert.equal(stepIndex(4, 1, 5), 4);
    assert.equal(stepIndex(0, -1, 5), 0);
    assert.equal(stepIndex(0, 1, 0), null);
});

test('the image parameter is read, set and removed without touching the rest of the address', () => {
    assert.equal(IMAGE_PARAM, 'image');
    assert.equal(imageFromSearch('?view=all&image=abc'), 'abc');
    assert.equal(imageFromSearch('?view=all'), null);
    assert.equal(imageFromSearch(''), null);
    assert.equal(withImage('/c/1', '?view=all', 'abc'), '/c/1?view=all&image=abc');
    assert.equal(withImage('/c/1', '?view=all&image=abc', 'def'), '/c/1?view=all&image=def');
    assert.equal(withImage('/c/1', '?image=abc', null), '/c/1');
    assert.equal(listAddress('/c/1', '?tags=x&image=abc'), '/c/1?tags=x');
});

test('indexAfterReload keeps the image, else the one in its place, else the last, else null', () => {
    assert.equal(indexAfterReload('b', 1, ['a', 'b', 'c']), 1);
    assert.equal(indexAfterReload('b', 1, ['x', 'a', 'b', 'c']), 2, 'it moved down the list');
    assert.equal(indexAfterReload('b', 1, ['a', 'c']), 1);
    assert.equal(indexAfterReload('c', 2, ['a', 'b']), 1);
    assert.equal(indexAfterReload('a', 0, []), null);
});
test('a snapshot of the drawn list is kept and read back, and an old, damaged or oversized one is not', () => {
    const storage = memory();
    const key = snapshotKey('/collection/images');
    const snapshot = { ids: ['a', 'b', 'c'], cards: [{ uuid: 'a', owned: true, label: null, index: 0 }], consumed: 1, total: 3, truncated: false };
    assert.equal(saveSnapshot(storage, key, snapshot, 1000), true);
    assert.deepEqual({ ...loadSnapshot(storage, key, 2000), at: undefined }, { ...snapshot, at: undefined });
    assert.equal(loadSnapshot(storage, key, SCROLL_MEMORY_MINUTES * 60 * 1000 + 2000), null, 'old');
    storage.setItem(key, JSON.stringify({ ids: 'x', cards: [], consumed: 0, at: 1000 }));
    assert.equal(loadSnapshot(storage, key, 2000), null, 'wrong shape');
    storage.setItem(key, JSON.stringify({ ids: ['a'], cards: [], consumed: 5, at: 1000 }));
    assert.equal(loadSnapshot(storage, key, 2000), null, 'consumed beyond the list');
    const big = { ...snapshot, ids: ['x'.repeat(SNAPSHOT_MAX_CHARS)] };
    assert.equal(saveSnapshot(storage, key, big), false);
    assert.equal(storage.getItem(key), null, 'an oversized one also removes the old one');
    assert.equal(saveSnapshot(broken, key, snapshot), false);
    // A full store: the old snapshot is removed instead of staying behind with a newer place.
    const full = { ...memory(), setItem() { throw new Error('quota'); } };
    full.data = { [key]: 'old' };
    const removed = [];
    full.removeItem = (k) => removed.push(k);
    assert.equal(saveSnapshot(full, key, snapshot), false);
    assert.deepEqual(removed, [key]);
    assert.equal(loadSnapshot(broken, key), null);
});

test('forgetAllPlaces also removes snapshots', () => {
    const methods = { getItem(k) { return this[k] ?? null; }, setItem(k, v) { this[k] = String(v); }, removeItem(k) { delete this[k]; } };
    const store = Object.assign(Object.create(methods), { other: 'x' });
    saveSnapshot(store, snapshotKey('/a'), { ids: [], cards: [], consumed: 0 });
    rememberPlace(store, placeKey('/a'), 1);
    forgetAllPlaces(store);
    assert.deepEqual(Object.keys(store), ['other']);
});