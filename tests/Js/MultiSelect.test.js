import test from 'node:test';
import assert from 'node:assert/strict';
import MultiSelect from '../../resources/js/Images/MultiSelect.js';

function page(selected) {
    const calls = [];
    const m = MultiSelect({ ...selected });
    m.$wire = { setCategoryOfSelected: (...a) => calls.push(['category', ...a]), addSelectedToFolder: (...a) => calls.push(['folder', ...a]) };
    return { m, calls };
}

test('only the ticked images are sent', () => {
    const { m } = page({ a: true, b: false, c: true });
    assert.deepEqual(m.selectedUuids(), ['a', 'c']);
});

test('a chosen category is sent with the ticked ids; an empty selection (None) sends null', () => {
    const { m, calls } = page({ a: true, b: false });
    m.applyCategory({ id: '7', name: 'Holiday' });
    m.applyCategory([]);
    assert.deepEqual(calls, [['category', ['a'], 7], ['category', ['a'], null]]);
});

test('a chosen folder is sent as a number; no folder sends nothing', () => {
    const { m, calls } = page({ a: true });
    m.applyAlbum({ id: 12, name: 'Prag' });
    m.applyAlbum(undefined);
    assert.deepEqual(calls, [['folder', ['a'], 12]]);
});

test('with nothing ticked no request is made', () => {
    const { m, calls } = page({ a: false });
    m.applyCategory({ id: 1 }); m.applyAlbum({ id: 1 });
    assert.deepEqual(calls, []);
});

test('Select All ticks every image on the page and counts them; Deselect All clears', () => {
    const { m } = page({ a: false, b: false, c: false });
    m.selectAll(true);
    assert.deepEqual(m.selectedUuids(), ['a', 'b', 'c']);
    assert.equal(m.selected, 3);
    assert.equal(m.allSelected, true);
    m.selectAll(false);
    assert.deepEqual(m.selectedUuids(), []);
    assert.equal(m.selected, 0);
});
