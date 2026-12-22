/** A finger must travel at least this far sideways (px) to count as a swipe, not a tap or a small slip. */
export const MIN_SWIPE_DISTANCE_PX = 60;
/** ...and mostly sideways: sideways distance must be at least this many times the up/down distance (so scrolling is not a swipe). */
export const MIN_SIDEWAYS_TO_VERTICAL_RATIO = 1.5;

/**
 * What a finger movement means in single view: 'next' (moved left, right to left, like turning a page), 'previous'
 * (moved right) or null (not a swipe). Chosen by the owner on 2026-12-23 (first tried the other way round).
 */
export function swipeAction(deltaXPx, deltaYPx) {
    if (Math.abs(deltaXPx) < MIN_SWIPE_DISTANCE_PX) return null;
    if (Math.abs(deltaXPx) < Math.abs(deltaYPx) * MIN_SIDEWAYS_TO_VERTICAL_RATIO) return null;
    return deltaXPx < 0 ? 'next' : 'previous';
}

/**
 * Alpine data for anything that changes image on a swipe: `x-data="swipeNav()"`, then
 * `touchstart` -> touchStart($event) and `touchend` -> touchEnd($event, goNext, goPrevious).
 */
export function swipeNav() {
    return {
        swipeStart: null,
        touchStart(event) {
            const touch = event.touches.length === 1 ? event.touches[0] : null;
            this.swipeStart = touch ? { x: touch.clientX, y: touch.clientY } : null;
        },
        touchEnd(event, goNext, goPrevious) {
            if (this.swipeStart === null || event.changedTouches.length !== 1) return;
            const touch = event.changedTouches[0];
            const action = swipeAction(touch.clientX - this.swipeStart.x, touch.clientY - this.swipeStart.y);
            this.swipeStart = null;
            if (action === 'next') goNext();
            if (action === 'previous') goPrevious();
        },
    };
}
