import test from 'node:test';
import assert from 'node:assert/strict';
import { readStoredSort, storeSort, sortToRestore, SORT_CHOICE_STORAGE_KEY } from '../../resources/js/Images/SortChoice.js';
import { memory } from './support.js';

const SORTS = ['taken', 'added', 'rating'];
const DIRS = ['desc', 'asc'];
const DEFAULTS = { sort: 'taken', dir: 'desc' };
const broken = { getItem() { throw new Error('denied'); }, setItem() { throw new Error('denied'); } };

test('nothing stored, junk, a value the server does not offer, or no storage all read as nothing remembered', () => {
    assert.equal(readStoredSort(memory(), SORTS, DIRS), null);
    assert.equal(readStoredSort(memory({ [SORT_CHOICE_STORAGE_KEY]: 'banana' }), SORTS, DIRS), null);
    assert.equal(readStoredSort(memory({ [SORT_CHOICE_STORAGE_KEY]: JSON.stringify({ sort: 'size', dir: 'asc' }) }), SORTS, DIRS), null);
    assert.equal(readStoredSort(memory({ [SORT_CHOICE_STORAGE_KEY]: JSON.stringify({ sort: 'added', dir: 'up' }) }), SORTS, DIRS), null);
    assert.equal(readStoredSort(broken, SORTS, DIRS), null);
});

test('a choice is stored and read back, and storing never throws', () => {
    const storage = memory();
    storeSort(storage, 'rating', 'asc');
    assert.deepEqual(readStoredSort(storage, SORTS, DIRS), { sort: 'rating', dir: 'asc' });
    assert.doesNotThrow(() => storeSort(broken, 'rating', 'asc'));
});

test('a remembered choice is restored only when the address names no sort and it differs from the default', () => {
    const storage = memory();
    storeSort(storage, 'added', 'asc');
    assert.deepEqual(sortToRestore(false, storage, SORTS, DIRS, DEFAULTS), { sort: 'added', dir: 'asc' });
    assert.equal(sortToRestore(true, storage, SORTS, DIRS, DEFAULTS), null, 'the address named a sort, even the default one');
    assert.equal(sortToRestore(false, memory(), SORTS, DIRS, DEFAULTS), null);
    storeSort(storage, 'taken', 'desc');
    assert.equal(sortToRestore(false, storage, SORTS, DIRS, DEFAULTS), null, 'the default needs no request');
});
