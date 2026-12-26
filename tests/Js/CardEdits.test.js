import test from 'node:test';
import assert from 'node:assert/strict';
import { categoryFrom, addAlbumTo, addTagTo, distinctTags, distinctAlbums, removeTagFrom, removeAlbumFrom } from '../../resources/js/Images/CardEdits.js';
import { serverLimits } from './support.js';

const card = (over = {}) => ({ category: null, tags: [], albums: [], ...over });

test('categoryFrom: a pick gives id and name, an empty answer (None) gives null', () => {
    assert.deepEqual(categoryFrom({ id: 4, name: 'Holiday', extra: 1 }), { id: 4, name: 'Holiday' });
    assert.equal(categoryFrom([]), null);
    assert.equal(categoryFrom(undefined), null);
});

test('addAlbumTo adds a folder once and keeps the path for the chip', () => {
    const c = card();
    assert.equal(addAlbumTo(c, { id: 7, name: 'Prag', path: 'Trips / Prag' }), true);
    assert.equal(addAlbumTo(c, { id: 7, name: 'Prag' }), false);
    assert.equal(addAlbumTo(c, undefined), false);
    assert.deepEqual(c.albums, [{ id: 7, name: 'Prag', path: 'Trips / Prag' }]);
    addAlbumTo(c, { id: 8, name: 'Test' });
    assert.equal(c.albums[1].path, 'Test');
});

test('addTagTo trims and lowercases, adds once, and gives the reason when refused', () => {
    const c = card();
    assert.equal(addTagTo(c, '  Holiday ', serverLimits), '');
    assert.equal(addTagTo(c, 'holiday', serverLimits), '');
    assert.deepEqual(c.tags, ['holiday']);
    assert.match(addTagTo(c, 'two words', serverLimits), /space/);
    assert.match(addTagTo(c, 'ab', serverLimits), /at least 3/);
    assert.match(addTagTo(c, '-dash', serverLimits), /dash/);
    assert.match(addTagTo(c, 'x'.repeat(51), serverLimits), /at most 50/);
    assert.deepEqual(c.tags, ['holiday'], 'refused tags are not added');
});

test('the bulk lists show each tag and folder once; removing takes it off every card', () => {
    const a = card({ tags: ['beach', 'family'], albums: [{ id: 1, name: 'B', path: 'B' }, { id: 2, name: 'A', path: 'A' }] });
    const b = card({ tags: ['family', 'summer'], albums: [{ id: 1, name: 'B', path: 'B' }] });
    assert.deepEqual(distinctTags([a, b]), ['beach', 'family', 'summer']);
    assert.deepEqual(distinctAlbums([a, b]).map((x) => x.id), [2, 1]);
    removeTagFrom([a, b], 'family');
    removeAlbumFrom([a, b], 1);
    assert.deepEqual(a.tags, ['beach']);
    assert.deepEqual(b.tags, ['summer']);
    assert.deepEqual(a.albums.map((x) => x.id), [2]);
    assert.deepEqual(b.albums, []);
});

test('with nothing selected the lists are empty', () => {
    assert.deepEqual(distinctTags([]), []);
    assert.deepEqual(distinctAlbums([]), []);
});
