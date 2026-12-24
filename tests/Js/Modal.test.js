import test from 'node:test';
import assert from 'node:assert/strict';
import ModalFactory from '../../resources/js/Images/Modal.js';
import ModalManagement from '../../resources/js/Images/ModalManagement.js';

/** A document that remembers its listeners, like the real one, so a copy of a modal that is never cleaned up still answers. */
function fakePage() {
    const listeners = new Map();
    globalThis.document = {
        addEventListener: (name, fn) => listeners.set(name, [...(listeners.get(name) ?? []), fn]),
        removeEventListener: (name, fn) => listeners.set(name, (listeners.get(name) ?? []).filter((f) => f !== fn)),
    };
    ModalManagement.currentLevel = -1;
    ModalManagement.modals = [];
    globalThis.Alpine = { store: () => ModalManagement };
    return { fire: (name, detail) => (listeners.get(name) ?? []).slice().forEach((fn) => fn({ detail })) };
}

const mount = (name) => { const m = ModalFactory(name); m.init(); return m; };

test('opening a modal once raises the level once, and one close brings the backdrop level back', () => {
    const page = fakePage();
    const modal = mount('collection-selection');
    page.fire('modalOpen', { name: 'collection-selection', context: {} });
    assert.equal(ModalManagement.currentLevel, 0);
    modal.closeModal();
    assert.equal(ModalManagement.currentLevel, -1);
});

test('a copy of the modal left from an earlier visit (destroyed by Alpine) no longer answers', () => {
    const page = fakePage();
    const oldVisit = mount('collection-selection');
    oldVisit.destroy(); // Alpine calls this when wire:navigate removes the page
    const thisVisit = mount('collection-selection');
    page.fire('modalOpen', { name: 'collection-selection', context: {} });
    assert.equal(ModalManagement.currentLevel, 0, 'only the current copy opened');
    thisVisit.closeModal();
    assert.equal(ModalManagement.currentLevel, -1);
});

test('destroying a modal that is open lets go of its place so the backdrop does not stay', () => {
    const page = fakePage();
    const modal = mount('collection-selection');
    page.fire('modalOpen', { name: 'collection-selection', context: {} });
    modal.destroy();
    assert.equal(ModalManagement.currentLevel, -1);
});

test('closing twice changes nothing the second time (backdrop level stays right)', () => {
    const page = fakePage();
    const modal = mount('collection-selection');
    page.fire('modalOpen', { name: 'collection-selection', context: {} });
    modal.closeModal();
    modal.closeModal();
    modal.closeModal();
    assert.equal(ModalManagement.currentLevel, -1);
    assert.equal(ModalManagement.modals.length, 0);
    page.fire('modalOpen', { name: 'collection-selection', context: {} });
    assert.equal(ModalManagement.currentLevel, 0, 'it opens normally afterwards');
    assert.equal(modal.isOpen, true);
});

test('closing the lower modal while a higher one is open does not pop the higher one', () => {
    const page = fakePage();
    const lower = mount('collection-selection');
    const upper = mount('collection-create');
    page.fire('modalOpen', { name: 'collection-selection', context: {} });
    page.fire('modalOpen', { name: 'collection-create', context: {} });
    lower.closeModal(); // not the active one, and the store marked it closed when the upper one opened
    assert.equal(ModalManagement.currentLevel, 1);
    upper.closeModal();
    assert.equal(ModalManagement.currentLevel, 0);
    assert.equal(lower.isOpen, true, 'the lower one comes back when the upper one closes');
});

/** What Alpine does for a component inside another one: a new property is written to the first object of the chain that already has it, else to the last (the outer) one. */
function scopeChain(...objects) {
    return new Proxy({}, {
        get: (_, key) => { const o = objects.find((x) => key in x); return o ? o[key] : undefined; },
        set: (_, key, value) => { (objects.find((x) => Object.prototype.hasOwnProperty.call(x, key)) ?? objects[objects.length - 1])[key] = value; return true; },
    });
}

test('a modal nested inside another (the create modal inside the picker) does not take over the outer modal\'s handlers', () => {
    const page = fakePage();
    const outer = ModalFactory('collection-selection');
    const inner = ModalFactory('collection-create');
    outer.init.call(scopeChain(outer));
    inner.init.call(scopeChain(inner, outer)); // inner scope first, then the outer one
    outer.destroy.call(scopeChain(outer));
    inner.destroy.call(scopeChain(inner, outer));

    // Both are gone: no handler is left that could open a dead copy.
    page.fire('modalOpen', { name: 'collection-selection', context: {} });
    page.fire('modalOpen', { name: 'collection-create', context: {} });
    assert.equal(ModalManagement.currentLevel, -1);
    assert.equal(ModalManagement.modals.length, 0);
});
