import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';
import plugin from 'tailwindcss/plugin';
import { palette, channels } from './resources/js/palette.js';

/** `bg-panel` etc.: each palette name reads its CSS variable, so the `dark` class switches every colour at once. */
const paletteColors = Object.fromEntries(
    Object.keys(palette).map((name) => [name, `rgb(var(--c-${name}) / <alpha-value>)`]),
);

/** The variables themselves: light values on :root, dark values under `.dark`. */
const paletteVariables = plugin(({ addBase }) => {
    const variables = (mode) => Object.fromEntries(Object.entries(palette).map(([name, modes]) => [`--c-${name}`, channels(modes[mode])]));
    addBase({ ':root': variables('light'), '.dark': variables('dark') });
});

/** @type {import('tailwindcss').Config} */
export default {
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
        // Classes that appear only in a JS string (e.g. a toast or a card state) are built too.
        './resources/js/**/*.js',
        './vendor/wire-elements/modal/src/ModalComponent.php',
        './vendor/wire-elements/modal/resources/views/*.blade.php',
    ],

    theme: {
        extend: {
            fontFamily: {
                sans: ['Figtree', ...defaultTheme.fontFamily.sans],
            },
            colors: paletteColors,
            // A bare `border` (no colour class) is the normal thin line in both modes, not Tailwind's light grey.
            borderColor: { DEFAULT: paletteColors.line },
        },
    },
    darkMode: 'class',
    plugins: [forms, paletteVariables],
};
