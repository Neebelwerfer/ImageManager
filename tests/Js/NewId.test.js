import test from 'node:test';
import assert from 'node:assert/strict';
import { newId } from '../../resources/js/Images/NewId.js';

// Same shape the server accepts (UploadLimits::UUID_V4_PATTERN): version 4, variant 8 to b.
const UUID_V4 = /^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i;

test('uses randomUUID when the page is secure', () => {
    assert.equal(newId({ randomUUID: () => 'uuid-1' }), 'uuid-1');
});

test('plain http: the fallback gives a valid version 4 UUID and ids differ', () => {
    const insecure = { getRandomValues: (a) => crypto.getRandomValues(a) };
    const ids = Array.from({ length: 200 }, () => newId(insecure));
    for (const id of ids) assert.match(id, UUID_V4);
    assert.equal(new Set(ids).size, ids.length);
});

test('no crypto at all still gives a valid UUID', () => {
    assert.match(newId(null), UUID_V4);
});
