import test from 'node:test';
import assert from 'node:assert/strict';
import { newId } from '../../resources/js/Images/NewId.js';

test('uses randomUUID when the page is secure', () => {
    assert.equal(newId({ randomUUID: () => 'uuid-1' }), 'uuid-1');
});

test('plain http: no randomUUID, getRandomValues is used and ids differ', () => {
    const insecure = { getRandomValues: (a) => crypto.getRandomValues(a) };
    const a = newId(insecure); const b = newId(insecure);
    assert.match(a, /^[0-9a-f]{32}$/);
    assert.notEqual(a, b);
});

test('no crypto at all still gives an id', () => {
    assert.match(newId(null), /^[0-9a-f]{32}$/);
});
