import { resolveTheme, normaliseChoice } from './Theme';

const deviceIsDark = () => window.matchMedia('(prefers-color-scheme: dark)').matches;

// Storage can be blocked (private mode, site settings): then the choice just is not remembered.
function storedChoice() {
    try { return normaliseChoice(localStorage.theme); } catch { return null; }
}
function rememberChoice(name) {
    try { localStorage.theme = name; } catch { /* not remembered */ }
}

function apply(choice) {
    document.documentElement.classList.toggle('dark', resolveTheme(choice, deviceIsDark()) === 'dark');
}

// Registered once for the whole page life: when the device changes its scheme and the choice is System, follow it.
let followingDevice = false;
function followDeviceChanges() {
    if (followingDevice) return;
    followingDevice = true;
    window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', () => {
        if (storedChoice() === 'system') apply('system');
    });
}

function load(){
    let themeText = document.getElementById('theme');
    // The dropdown (desktop) and the drawer (phone) both have a button per choice; only the dropdown has icons to show in the label.
    const buttons = [...document.querySelectorAll('[data-theme-choice]')];
    const icon = (name) => document.getElementById(name);

    // Livewire's page change copies the new page's <html> attributes (no `dark` class), so the theme is re-applied on every load, menu or not.
    const choice = storedChoice() ?? 'dark';
    apply(choice);

    if(themeText === null || buttons.length === 0 || icon('light') === null || icon('dark') === null || icon('system') === null) {
        return;
    }

    themeText.innerHTML = icon(choice).innerHTML;
    followDeviceChanges();

    for (const button of buttons) {
        button.addEventListener('click', function() {
            const name = button.dataset.themeChoice;
            rememberChoice(name);
            apply(name);
            themeText.innerHTML = icon(name).innerHTML;
        });
    }
}

export default load
