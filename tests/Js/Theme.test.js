import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolveTheme, normaliseChoice } from '../../resources/js/Theme.js';

test('nothing stored or something unknown gives dark', () => {
    for (const stored of [null, undefined, '', 'blue', 'DARK']) {
        for (const deviceIsDark of [true, false]) {
            assert.equal(resolveTheme(normaliseChoice(stored), deviceIsDark), 'dark', JSON.stringify(stored));
        }
    }
});

test('light and dark ignore the device, system follows it', () => {
    assert.equal(resolveTheme('light', true), 'light');
    assert.equal(resolveTheme('dark', false), 'dark');
    assert.equal(resolveTheme('system', true), 'dark');
    assert.equal(resolveTheme('system', false), 'light');
});

// The inline script that runs before paint is a copy of the same rules: run it for every combination.
test('the inline head script agrees with resolveTheme for every stored value and device scheme', () => {
    const source = readFileSync(new URL('../../resources/views/partials/theme-script.blade.php', import.meta.url), 'utf8');
    const code = source.slice(source.indexOf('<script>') + 8, source.indexOf('</script>'));

    for (const stored of [null, 'light', 'dark', 'system', 'junk']) {
        for (const deviceIsDark of [true, false]) {
            const classes = new Set();
            const fakeWindow = { matchMedia: () => ({ matches: deviceIsDark }) };
            const fakeDocument = { documentElement: { classList: { toggle: (name, on) => (on ? classes.add(name) : classes.delete(name)) } } };
            const fakeStorage = { getItem: () => stored };
            new Function('window', 'document', 'localStorage', code)(fakeWindow, fakeDocument, fakeStorage);

            const expected = resolveTheme(normaliseChoice(stored), deviceIsDark);
            assert.equal(classes.has('dark'), expected === 'dark', `stored=${stored} deviceIsDark=${deviceIsDark}`);
        }
    }
});
