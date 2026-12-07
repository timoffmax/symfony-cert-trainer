// Theme switch: System (follow the OS), Light or Dark, stored in this browser only (localStorage, never the server).
// Loaded blocking in <head>, so data-theme is set before the first paint; the header button is wired once the DOM
// is ready and shown only then (without JS the page follows the OS and shows no button).
(() => {
    const STORAGE_KEY = 'cert-trainer-theme';
    const SYSTEM = 'system';
    const LIGHT = 'light';
    const DARK = 'dark';
    const CHOICES = [SYSTEM, LIGHT, DARK];
    const THEME_ATTRIBUTE = 'data-theme';
    const TOGGLE_SELECTOR = '[data-theme-toggle]';
    const LABEL_ATTRIBUTE = 'aria-label';
    const LABELS = { [SYSTEM]: 'System', [LIGHT]: 'Light', [DARK]: 'Dark' };
    const root = document.documentElement;

    const readChoice = () => {
        let result = SYSTEM;

        try {
            const stored = window.localStorage.getItem(STORAGE_KEY);

            if (CHOICES.includes(stored)) {
                result = stored;
            }
        } catch (error) {
            // Storage blocked (private mode, disabled cookies): follow the OS.
        }

        return result;
    };

    const storeChoice = (choice) => {
        try {
            if (SYSTEM === choice) {
                window.localStorage.removeItem(STORAGE_KEY);
            }

            if (SYSTEM !== choice) {
                window.localStorage.setItem(STORAGE_KEY, choice);
            }
        } catch (error) {
            // Storage blocked: the choice lasts until the page is left.
        }
    };

    const apply = (choice) => {
        if (SYSTEM === choice) {
            root.removeAttribute(THEME_ATTRIBUTE);
        }

        if (SYSTEM !== choice) {
            root.setAttribute(THEME_ATTRIBUTE, choice);
        }
    };

    const showChoice = (button, choice) => {
        const label = `Theme: ${LABELS[choice]}`;
        button.textContent = label;
        button.setAttribute(LABEL_ATTRIBUTE, `${label} (switch theme)`);
    };

    const wire = () => {
        const button = document.querySelector(TOGGLE_SELECTOR);

        if (null !== button) {
            let choice = readChoice();
            showChoice(button, choice);
            button.addEventListener('click', () => {
                const next = (CHOICES.indexOf(choice) + 1) % CHOICES.length;
                choice = CHOICES[next];
                apply(choice);
                storeChoice(choice);
                showChoice(button, choice);
            });
            button.hidden = false;
        }
    };

    apply(readChoice());
    document.addEventListener('DOMContentLoaded', wire);
})();
