// The toolbar above a grid stays at the top while the list scrolls. On a phone it is tall (a quarter of the screen), so
// there it slides away while scrolling down and returns on the first scroll up. This file only decides hidden or shown;
// app.css moves the bar for `grid-header-hidden` below the md breakpoint only, so the breakpoint lives in one place.

/** Scrolling less than this (px) since the last decision changes nothing, so a small jitter does not flicker the bar. */
export const HIDE_SCROLL_THRESHOLD_PX = 12;
/** Near the top of the page the bar is always shown. */
export const ALWAYS_SHOWN_ABOVE_PX = 60;

/** Should the bar be hidden after the page moved from `previousY` to `y`? Returns the new answer; `hidden` is the current one. */
export function nextHidden(previousY, y, hidden) {
    if (y < ALWAYS_SHOWN_ABOVE_PX) return false;
    if (Math.abs(y - previousY) < HIDE_SCROLL_THRESHOLD_PX) return hidden;

    return y > previousY;
}

/** Wires the behaviour to the page (at every width; the CSS decides where it shows). Returns a function that stops it. */
export function watchHeader(win = window, doc = document) {
    let previousY = win.scrollY;
    let hidden = false;
    const onScroll = () => {
        const header = doc.querySelector('[data-grid-header]');
        const y = win.scrollY;
        if (!header) return;
        const next = nextHidden(previousY, y, hidden);
        if (Math.abs(y - previousY) >= HIDE_SCROLL_THRESHOLD_PX || y < ALWAYS_SHOWN_ABOVE_PX) previousY = y;
        if (next !== hidden) {
            hidden = next;
            header.classList.toggle('grid-header-hidden', hidden);
        }
    };
    win.addEventListener('scroll', onScroll, { passive: true });
    // A page change brings a new toolbar that is shown: forget that the old one was hidden.
    const onNavigated = () => {
        hidden = false;
        previousY = win.scrollY;
    };
    doc.addEventListener('livewire:navigated', onNavigated);

    return () => {
        win.removeEventListener('scroll', onScroll);
        doc.removeEventListener('livewire:navigated', onNavigated);
    };
}