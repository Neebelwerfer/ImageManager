import test from 'node:test';
import assert from 'node:assert/strict';
import { palette } from '../../resources/js/palette.js';

// WCAG 2.1 relative luminance and contrast ratio.
const channel = (value) => { const s = value / 255; return s <= 0.03928 ? s / 12.92 : ((s + 0.055) / 1.055) ** 2.4; };
const luminance = ([r, g, b]) => 0.2126 * channel(r) + 0.7152 * channel(g) + 0.0722 * channel(b);
const contrast = (a, b) => { const [hi, lo] = [luminance(a), luminance(b)].sort((x, y) => y - x); return (hi + 0.05) / (lo + 0.05); };

const MIN_TEXT = 4.5;     // body text
const MIN_OUTLINE = 3;    // the outline of a control, and large text

// Pairs that really sit on each other in the views: [text or line, background, minimum]
const pairs = [
    ['ink', 'page', MIN_TEXT], ['ink-muted', 'page', MIN_TEXT],
    ['ink', 'bar', MIN_TEXT], ['ink-muted', 'bar', MIN_TEXT],
    ['ink', 'bar-deep', MIN_TEXT], ['ink-muted', 'bar-deep', MIN_TEXT],
    ['ink', 'panel', MIN_TEXT], ['ink-muted', 'panel', MIN_TEXT],
    ['ink', 'control', MIN_TEXT], ['ink-muted', 'control', MIN_TEXT],
    ['ink', 'control-hover', MIN_TEXT],
    ['on-accent', 'accent', MIN_TEXT], ['on-accent', 'accent-hover', MIN_TEXT],
    ['on-accent', 'danger', MIN_TEXT], ['on-accent', 'danger-hover', MIN_TEXT],
    ['on-accent', 'success', MIN_TEXT],
    ['modal-ink', 'modal', MIN_TEXT], ['ink', 'modal-bar', MIN_TEXT], ['modal-link', 'modal', MIN_TEXT], ['modal-ink', 'modal-chip', MIN_TEXT], ['modal-link', 'modal-chip', MIN_TEXT],
    ['link', 'page', MIN_TEXT], ['link', 'panel', MIN_TEXT], ['link', 'control', MIN_TEXT], ['link', 'bar', MIN_TEXT],
    ['line-strong', 'page', MIN_OUTLINE], ['line-strong', 'panel', MIN_OUTLINE], ['line-strong', 'control', MIN_OUTLINE],
];

for (const mode of ['light', 'dark']) {
    for (const [front, back, minimum] of pairs) {
        test(`${mode}: ${front} on ${back} is at least ${minimum} to 1`, () => {
            const ratio = contrast(palette[front][mode], palette[back][mode]);
            assert.ok(ratio >= minimum, `${front} on ${back} in ${mode} mode is ${ratio.toFixed(2)} to 1`);
        });
    }
}

test('every palette name has a light and a dark colour of three channels', () => {
    for (const [name, modes] of Object.entries(palette)) {
        for (const mode of ['light', 'dark']) {
            assert.equal(modes[mode].length, 3, `${name} ${mode}`);
            assert.ok(modes[mode].every((value) => Number.isInteger(value) && value >= 0 && value <= 255), `${name} ${mode}`);
        }
    }
});
