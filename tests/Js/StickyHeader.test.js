import test from 'node:test';
import assert from 'node:assert/strict';
import { ALWAYS_SHOWN_ABOVE_PX, HIDE_SCROLL_THRESHOLD_PX, nextHidden, watchHeader } from '../../resources/js/Images/StickyHeader.js';

test('scrolling down hides the bar, scrolling up shows it', () => {
    assert.equal(nextHidden(500, 600, false), true);
    assert.equal(nextHidden(600, 500, true), false);
});

test('a small movement keeps whatever the bar was doing', () => {
    const small = HIDE_SCROLL_THRESHOLD_PX - 1;
    assert.equal(nextHidden(500, 500 + small, false), false);
    assert.equal(nextHidden(500, 500 + small, true), true);
    assert.equal(nextHidden(500, 500 - small, true), true);
});

test('near the top the bar is always shown', () => {
    assert.equal(nextHidden(0, ALWAYS_SHOWN_ABOVE_PX - 1, true), false);
    assert.equal(nextHidden(200, 10, true), false);
    assert.equal(nextHidden(0, ALWAYS_SHOWN_ABOVE_PX + 100, false), true);
});

test('a page change forgets that the toolbar was hidden', () => {
    const listeners = {};
    const win = { scrollY: 0, addEventListener: (t, f) => { listeners[t] = f; }, removeEventListener() {} };
    const classes = new Set();
    const header = { classList: { toggle: (name, on) => (on ? classes.add(name) : classes.delete(name)) } };
    const doc = { querySelector: () => header, addEventListener: (t, f) => { listeners[t] = f; }, removeEventListener() {} };
    watchHeader(win, doc);
    win.scrollY = 300; listeners.scroll();
    win.scrollY = 600; listeners.scroll();
    assert.ok(classes.has('grid-header-hidden'));
    classes.clear(); // the next page has a new, shown toolbar
    listeners['livewire:navigated']();
    win.scrollY = 1000; listeners.scroll();
    assert.ok(classes.has('grid-header-hidden'), 'scrolling down on the new page hides its toolbar');
});
test('the script hides the bar at any width; only the CSS, below md, moves it', async () => {
    const { readFileSync } = await import('node:fs');
    const css = readFileSync(new URL('../../resources/css/app.css', import.meta.url), 'utf8');
    assert.doesNotMatch(css, /max-width:\s*767px/, 'the phone breakpoint is Tailwind\'s md, written once');
    const phoneRule = css.match(/@media not all and screen\(md\) \{\s*\[data-grid-header\]\.grid-header-hidden \{ transform: translateY\(-100%\); \}\s*\}/);
    assert.ok(phoneRule, 'the hidden bar moves only inside the phone media rule');
    assert.doesNotMatch(css.replace(phoneRule[0], ''), /grid-header-hidden/, 'and nowhere else');

    const listeners = {};
    const win = { scrollY: 0, addEventListener: (t, f) => { listeners[t] = f; }, removeEventListener() {} };
    const classes = new Set();
    const header = { classList: { toggle: (name, on) => (on ? classes.add(name) : classes.delete(name)) } };
    watchHeader(win, { querySelector: () => header, addEventListener() {}, removeEventListener() {} });
    win.scrollY = 300; listeners.scroll();
    win.scrollY = 600; listeners.scroll();
    assert.ok(classes.has('grid-header-hidden'), 'no matchMedia needed');
});
