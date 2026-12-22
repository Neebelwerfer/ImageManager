// Which look the page gets. Pure function so it can be tested with Node; the inline script in
// resources/views/partials/theme-script.blade.php (which runs before the page paints) must give the same answers,
// and tests/Js/Theme.test.js runs both side by side.

export const THEME_CHOICES = ['light', 'dark', 'system'];

/**
 * @param {string|null|undefined} choice what the person picked and the browser stored, or nothing
 * @param {boolean} deviceIsDark whether the device asks for a dark scheme
 * @returns {'light'|'dark'}
 */
export function resolveTheme(choice, deviceIsDark) {
    if (choice === 'light') return 'light';
    if (choice === 'system') return deviceIsDark ? 'dark' : 'light';
    // Nothing stored, or something unknown: dark is the default (Jakob, 2026-12-22).
    return 'dark';
}

/** The stored choice, or null when nothing (or something unknown) is stored. */
export function normaliseChoice(stored) {
    return THEME_CHOICES.includes(stored) ? stored : null;
}
