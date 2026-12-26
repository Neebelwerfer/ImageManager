import test from 'node:test';
import assert from 'node:assert/strict';
import { safeStorage } from '../../resources/js/Images/SafeStorage.js';

test('gives the browser store when it works', () => {
    const store = { getItem: () => null };
    assert.equal(safeStorage('sessionStorage', { sessionStorage: store }), store);
});

test('a browser that throws on reading the store gets one that remembers nothing', () => {
    const blocked = { get sessionStorage() { throw new Error('SecurityError'); } };
    const store = safeStorage('sessionStorage', blocked);
    store.setItem('a', 'b');
    assert.equal(store.getItem('a'), null);
    assert.equal(store.length, 0);
});

test('a store that throws on use is replaced too', () => {
    const store = safeStorage('localStorage', { localStorage: { getItem() { throw new Error('quota'); } } });
    assert.equal(store.getItem('x'), null);
});
