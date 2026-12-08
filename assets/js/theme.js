// Theme switch: System (follow the OS), Light or Dark, stored in this browser only (localStorage, never the server).
// Loaded blocking in <head>, so data-theme is set before the first paint; the header switch (one button per choice)
// is wired once the DOM is ready and shown only then (without JS the page follows the OS and shows no switch).
(() => {
    const STORAGE_KEY = 'cert-trainer-theme';
    const SYSTEM = 'system';
    const LIGHT = 'light';
    const DARK = 'dark';
    const CHOICES = [SYSTEM, LIGHT, DARK];
    const THEME_ATTRIBUTE = 'data-theme';
    const SWITCH_SELECTOR = '[data-theme-switch]';
    const CHOICE_SELECTOR = '[data-theme-choice]';
    const PRESSED_ATTRIBUTE = 'aria-pressed';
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

    const showChoice = (buttons, choice) => {
        buttons.forEach((button) => {
            const isPressed = (choice === button.dataset.themeChoice);
            button.setAttribute(PRESSED_ATTRIBUTE, `${isPressed}`);
        });
    };

    const wire = () => {
        const group = document.querySelector(SWITCH_SELECTOR);

        if (null !== group) {
            const buttons = [...group.querySelectorAll(CHOICE_SELECTOR)];
            const stored = readChoice();
            showChoice(buttons, stored);
            buttons.forEach((button) => {
                button.addEventListener('click', () => {
                    const choice = button.dataset.themeChoice;
                    apply(choice);
                    storeChoice(choice);
                    showChoice(buttons, choice);
                });
            });
            group.hidden = false;
        }
    };

    const initial = readChoice();
    apply(initial);
    document.addEventListener('DOMContentLoaded', wire);
})();
