import test from 'node:test';
import assert from 'node:assert/strict';
import { readStoredView, storeView, viewToRestore, SUBFOLDER_VIEW_STORAGE_KEY } from '../../resources/js/Images/SubfolderView.js';

const memory = (initial = {}) => { const data = { ...initial }; return { getItem: (k) => data[k] ?? null, setItem: (k, v) => { data[k] = v; }, data }; };
const broken = { getItem() { throw new Error('denied'); }, setItem() { throw new Error('denied'); } };

test('nothing stored, or something odd, reads as the folder view', () => {
    assert.equal(readStoredView(memory()), 'folder');
    assert.equal(readStoredView(memory({ [SUBFOLDER_VIEW_STORAGE_KEY]: 'banana' })), 'folder');
    assert.equal(readStoredView(broken), 'folder');
});

test('the all view is stored and read back; storing never throws', () => {
    const storage = memory();
    storeView(storage, 'all');
    assert.equal(readStoredView(storage), 'all');
    storeView(storage, 'folder');
    assert.equal(readStoredView(storage), 'folder');
    storeView(storage, 'nonsense');
    assert.equal(storage.data[SUBFOLDER_VIEW_STORAGE_KEY], 'folder');
    assert.doesNotThrow(() => storeView(broken, 'all'));
});

test('a remembered all view is restored only when the address names no view', () => {
    const storage = memory({ [SUBFOLDER_VIEW_STORAGE_KEY]: 'all' });
    assert.equal(viewToRestore(false, storage), 'all');
    assert.equal(viewToRestore(true, storage), null, 'the address named a view, even if it is the default one');
    assert.equal(viewToRestore(false, memory()), null);
});
