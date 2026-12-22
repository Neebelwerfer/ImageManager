import test from 'node:test';
import assert from 'node:assert/strict';
import { findBatchCopies, sha256Hex } from '../../resources/js/Images/BatchCopies.js';

const bytes = (text) => new TextEncoder().encode(text);

/** Entries backed by byte strings; counts how often each one was hashed. */
function batch(contents) {
    const hashed = [];
    const entries = contents.map((text, i) => ({ id: `f${i}`, sizeBytes: bytes(text).length, text }));
    const hashOf = async (entry) => { hashed.push(entry.id); return sha256Hex(bytes(entry.text)); };
    return { entries, hashOf, hashed };
}

test('a byte-identical later file is a copy; the first one is kept', async () => {
    const { entries, hashOf } = batch(['aaaa', 'bbbbbb', 'aaaa', 'aaaa']);
    assert.deepEqual([...await findBatchCopies(entries, hashOf)].sort(), ['f2', 'f3']);
});

test('same size but different bytes is not a copy', async () => {
    const { entries, hashOf } = batch(['abcd', 'abce']);
    assert.equal((await findBatchCopies(entries, hashOf)).size, 0);
});

test('only files whose sizes collide are hashed', async () => {
    const { entries, hashOf, hashed } = batch(['a', 'bb', 'ccc', 'ddd']);
    await findBatchCopies(entries, hashOf);
    assert.deepEqual(hashed.sort(), ['f2', 'f3']);
});

test('when hashing is not possible nothing is marked', async () => {
    const { entries } = batch(['aaaa', 'aaaa']);
    assert.equal((await findBatchCopies(entries, async () => null)).size, 0);
    assert.equal(await sha256Hex(bytes('x'), null), null, 'no crypto.subtle means no hash');
});

test('sha256Hex matches the known digest', async () => {
    assert.equal(await sha256Hex(bytes('abc')), 'ba7816bf8f01cfea414140de5dae2223b00361a396177a9cb410ff61f20015ad');
});
