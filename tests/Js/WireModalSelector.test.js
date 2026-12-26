import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { WIRE_MODAL_SELECTOR } from '../../resources/js/Images/GridLogic.js';

// Single view finds an open modal, and app.css lifts modals above it, by the markup of wire-elements/modal. An update of that
// package that renames the attribute would silently break both: these files must keep saying the same thing.
const read = (path) => readFileSync(new URL('../../' + path, import.meta.url), 'utf8');

test('the wire-elements modal markup still carries the attribute the selector looks for', () => {
    const attribute = WIRE_MODAL_SELECTOR.slice(1, -1); // [x-data="..."] -> x-data="..."
    assert.ok(read('vendor/wire-elements/modal/resources/views/modal.blade.php').includes(attribute), attribute);
});

test('app.css lifts the modal with exactly the same selector', () => {
    assert.ok(read('resources/css/app.css').includes(WIRE_MODAL_SELECTOR + ' '), WIRE_MODAL_SELECTOR);
});
