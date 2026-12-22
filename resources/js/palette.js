// The site's colours, named once. Each is [red, green, blue] for light and for dark mode.
// tailwind.config.js turns them into CSS variables (switched by the `dark` class) and Tailwind colours, so a view says
// `bg-panel text-ink` instead of a light and a dark colour. tests/Js/Palette.test.js checks the contrast of the pairs
// that really sit on each other.
export const palette = {
    // Backgrounds
    page:          { light: [244, 244, 242], dark: [0, 0, 0] },
    bar:           { light: [231, 231, 228], dark: [31, 41, 55] },      // top navigation
    'bar-deep':    { light: [221, 221, 216], dark: [17, 24, 39] },      // page heading and footer
    panel:         { light: [255, 255, 255], dark: [31, 41, 55] },      // modals, cards, forms
    control:       { light: [255, 255, 255], dark: [55, 65, 81] },      // buttons and inputs
    'control-hover': { light: [236, 236, 232], dark: [82, 92, 108] },
    // Modals: white in light mode; in dark mode they stay the light slate they have always been, with dark text
    modal:         { light: [255, 255, 255], dark: [148, 163, 184] },
    'modal-bar':   { light: [231, 231, 228], dark: [71, 85, 105] },      // modal footer with the buttons
    'modal-chip':  { light: [228, 228, 224], dark: [203, 213, 225] },    // tags and folder chips inside a modal
    'modal-ink':   { light: [30, 35, 48], dark: [17, 24, 39] },
    'modal-link':  { light: [67, 56, 202], dark: [30, 27, 100] },
    // Lines: `line` divides, `line-strong` outlines a control (needs 3 to 1 against what it sits on)
    line:          { light: [208, 208, 202], dark: [75, 85, 99] },
    'line-strong': { light: [125, 125, 118], dark: [150, 157, 170] },
    // Text
    ink:           { light: [30, 35, 48], dark: [229, 231, 235] },
    'ink-muted':   { light: [86, 93, 107], dark: [176, 182, 194] },
    // Actions (text on them is always `on-accent`, white)
    accent:        { light: [67, 56, 202], dark: [79, 70, 229] },
    'accent-hover': { light: [55, 48, 163], dark: [67, 56, 202] },
    link:          { light: [67, 56, 202], dark: [165, 180, 252] },   // indigo as text or a thin outline
    danger:        { light: [185, 28, 28], dark: [185, 28, 28] },
    'danger-hover': { light: [153, 27, 27], dark: [220, 38, 38] },
    success:       { light: [21, 128, 61], dark: [21, 128, 61] },
    'on-accent':   { light: [255, 255, 255], dark: [255, 255, 255] },
};

/** `255 255 255`, the form CSS variables need for `rgb(var(--x) / <alpha-value>)`. */
export const channels = (rgb) => rgb.join(' ');
