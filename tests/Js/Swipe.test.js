import test from 'node:test';
import assert from 'node:assert/strict';
import { swipeAction, MIN_SWIPE_DISTANCE_PX } from '../../resources/js/Images/Swipe.js';

test('a long sideways move to the left (right to left) is next, to the right is previous', () => {
    assert.equal(swipeAction(-120, 5), 'next');
    assert.equal(swipeAction(120, -5), 'previous');
});

test('a short move or a tap is nothing', () => {
    assert.equal(swipeAction(MIN_SWIPE_DISTANCE_PX - 1, 0), null);
    assert.equal(swipeAction(0, 0), null);
});

test('a mostly vertical move (scrolling) is nothing, a clear diagonal sideways one counts', () => {
    assert.equal(swipeAction(80, 120), null);
    assert.equal(swipeAction(-100, 60), 'next');
    assert.equal(swipeAction(100, 80), null);
});
