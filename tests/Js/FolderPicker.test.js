import test from 'node:test';
import assert from 'node:assert/strict';
import { buildRows, fullPath, openUrlFor, ancestorIds } from '../../resources/js/Images/FolderPicker.js';

const folders = [
    { id: 1, name: 'Family', parentId: null, section: 'mine', canAdd: true },
    { id: 2, name: '2025', parentId: 1, section: 'mine', canAdd: true },
    { id: 3, name: 'Holiday', parentId: 2, section: 'mine', canAdd: true },
    { id: 4, name: '2024', parentId: 1, section: 'mine', canAdd: true },
    { id: 5, name: 'work', parentId: null, section: 'mine', canAdd: true },
    { id: 6, name: 'Friends', parentId: null, section: 'shared', note: 'Anna · contributor', canAdd: false },
    { id: 7, name: 'Trips', parentId: 6, section: 'shared', canAdd: false },
];
const names = (rows) => rows.map((r) => (r.type === 'heading' ? `# ${r.label}` : `${'-'.repeat(r.level)}${r.name}`));

test('closed tree: my roots by name ignoring case, then shared roots under their own heading', () => {
    assert.deepEqual(names(buildRows(folders, new Set())), ['# My folders', 'Family', 'work', '# Shared with me', 'Friends']);
});

test('an open folder shows its children sorted by name, indented, and says it has children', () => {
    const rows = buildRows(folders, new Set([1, 2]));
    assert.deepEqual(names(rows), ['# My folders', 'Family', '-2024', '-2025', '--Holiday', 'work', '# Shared with me', 'Friends']);
    assert.equal(rows.find((r) => r.id === 1).hasChildren, true);
    assert.equal(rows.find((r) => r.id === 3).hasChildren, false);
    assert.equal(rows.find((r) => r.id === 5).open, false);
});

test('the shared root carries its note and the plus only where subfolders may be created', () => {
    const rows = buildRows(folders, new Set());
    assert.equal(rows.find((r) => r.id === 6).note, 'Anna · contributor');
    assert.equal(rows.find((r) => r.id === 6).canAdd, false);
    assert.equal(rows.find((r) => r.id === 1).canAdd, true);
});

test('a filter keeps matches and their ancestors, opens them and shows the path of a match', () => {
    const rows = buildRows(folders, new Set(), 'holi');
    assert.deepEqual(names(rows), ['# My folders', 'Family', '-2025', '--Holiday']);
    assert.equal(rows.find((r) => r.id === 3).path, 'Family / 2025');
    assert.equal(rows.find((r) => r.id === 1).path, '', 'only matches show a path');
});

test('the filter ignores case and surrounding spaces and reaches shared trees', () => {
    assert.deepEqual(names(buildRows(folders, new Set(), '  TRIPS ')), ['# Shared with me', 'Friends', '-Trips']);
    assert.deepEqual(names(buildRows(folders, new Set(), 'zzz')), []);
});

test('a folder whose parent was not sent still appears, as a root', () => {
    const rows = buildRows([{ id: 9, name: 'Orphan', parentId: 99, section: 'mine', canAdd: false }], new Set());
    assert.deepEqual(names(rows), ['# My folders', 'Orphan']);
});

test('every folder row carries its full path, so two folders with the same name can be told apart', () => {
    const twins = [
        ...folders,
        { id: 8, name: 'Holiday', parentId: 4, section: 'mine', canAdd: true },
    ];
    const rows = buildRows(twins, new Set([1, 2, 4]));
    assert.equal(rows.find((r) => r.id === 3).fullPath, 'Family / 2025 / Holiday');
    assert.equal(rows.find((r) => r.id === 8).fullPath, 'Family / 2024 / Holiday');
    assert.equal(rows.find((r) => r.id === 1).fullPath, 'Family', 'a root is just its name');
});

test('fullPath stops at a folder whose parent was not sent', () => {
    const byId = new Map([[9, { id: 9, name: 'Orphan', parentId: 99 }]]);
    assert.equal(fullPath(byId, byId.get(9)), 'Orphan');
});

test('the open address replaces the placeholder with the folder id', () => {
    assert.equal(openUrlFor('/collection/albums/__ID__', 42), '/collection/albums/42');
    assert.equal(openUrlFor('/collection/albums/__ID__', 7), '/collection/albums/7');
});

test('ancestorIds lists the branches above a folder, root first', () => {
    const folders = [
        { id: 1, name: 'Family', parentId: null, section: 'mine' },
        { id: 2, name: '2025', parentId: 1, section: 'mine' },
        { id: 3, name: 'Holiday', parentId: 2, section: 'mine' },
    ];
    assert.deepEqual(ancestorIds(folders, 3), [1, 2]);
    assert.deepEqual(ancestorIds(folders, 2), [1]);
    assert.deepEqual(ancestorIds(folders, 1), []);
    assert.deepEqual(ancestorIds(folders, 99), []);
    assert.deepEqual(ancestorIds(folders, null), []);
});
