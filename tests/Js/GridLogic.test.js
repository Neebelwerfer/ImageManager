import test from 'node:test';
import assert from 'node:assert/strict';
import { CARD_CHUNK_SIZE, SCROLL_MEMORY_MINUTES, buildQuery, countToShow, firstVisibleIndex, forgetAllPlaces, forgetPlace, nextChunk, placeKey, recallPlace, rememberPlace } from '../../resources/js/Images/GridLogic.js';

const memory = () => { const data = {}; return { getItem: (k) => data[k] ?? null, setItem: (k, v) => { data[k] = v; }, removeItem: (k) => { delete data[k]; }, data }; };
const broken = { getItem() { throw new Error('denied'); }, setItem() { throw new Error('denied'); }, removeItem() { throw new Error('denied'); } };

test('the next chunk is the ids after the ones already asked for, at most one chunk', () => {
    const ids = Array.from({ length: 130 }, (_, i) => 'id' + i);
    assert.equal(nextChunk(ids, 0).length, CARD_CHUNK_SIZE);
    assert.equal(nextChunk(ids, 60)[0], 'id60');
    assert.equal(nextChunk(ids, 120).length, 10);
    assert.deepEqual(nextChunk(ids, 130), []);
    assert.deepEqual(nextChunk([], 0), []);
});

test('countToShow makes whole chunks so the remembered card is on the page, never more than the list', () => {
    assert.equal(countToShow(0, 500), 60);
    assert.equal(countToShow(59, 500), 60);
    assert.equal(countToShow(60, 500), 120);
    assert.equal(countToShow(130, 500), 180);
    assert.equal(countToShow(9999, 500), 500);
    assert.equal(countToShow(5, 20), 20);
    assert.equal(countToShow(-1, 500), 60);
    assert.equal(countToShow(NaN, 500), 60);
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
