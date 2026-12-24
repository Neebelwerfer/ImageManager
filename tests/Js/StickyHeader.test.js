import test from 'node:test';
import assert from 'node:assert/strict';
import { ALWAYS_SHOWN_ABOVE_PX, HIDE_SCROLL_THRESHOLD_PX, nextHidden } from '../../resources/js/Images/StickyHeader.js';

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
