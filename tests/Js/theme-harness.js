// Runs assets/js/theme.js against a fake page and a fake localStorage, then prints what it did as JSON.
// Usage: node theme-harness.js SCRIPT STORED CLICKS
// STORED is the stored choice, "-" for none or "blocked" for a localStorage that throws (private mode). CLICKS is a
// comma-separated list of choices to press, "-" for none. The harness records data-theme right after the load (before
// DOMContentLoaded), fires DOMContentLoaded and presses the switch's buttons in that order.
'use strict';

const fs = require('fs');
const vm = require('vm');

const STORAGE_KEY = 'cert-trainer-theme';
const [scriptPath, stored, clicks] = process.argv.slice(2);
const isBlocked = ('blocked' === stored);
const items = new Map();
const listeners = {};
const attributes = new Map();

if ((false === isBlocked) && ('-' !== stored)) {
    items.set(STORAGE_KEY, stored);
}

const guard = (action) => (...args) => {
    if (isBlocked) {
        throw new Error('SecurityError');
    }

    return action(...args);
};
const localStorage = {
    getItem: guard((key) => (items.has(key) ? items.get(key) : null)),
    setItem: guard((key, value) => { items.set(key, String(value)); }),
    removeItem: guard((key) => { items.delete(key); }),
};
const root = {
    setAttribute: (name, value) => { attributes.set(name, value); },
    removeAttribute: (name) => { attributes.delete(name); },
};
const makeButton = (choice) => {
    const button = {
        dataset: { themeChoice: choice },
        pressed: null,
        clickListeners: [],
        setAttribute: (name, value) => {
            if ('aria-pressed' === name) {
                button.pressed = value;
            }
        },
        addEventListener: (type, listener) => {
            if ('click' === type) {
                button.clickListeners.push(listener);
            }
        },
    };

    return button;
};
const buttons = ['system', 'light', 'dark'].map(makeButton);
const group = {
    hidden: true,
    querySelectorAll: (selector) => (('[data-theme-choice]' === selector) ? buttons : []),
};
const document = {
    documentElement: root,
    querySelector: (selector) => (('[data-theme-switch]' === selector) ? group : null),
    addEventListener: (type, listener) => {
        listeners[type] = [...(listeners[type] ?? []), listener];
    },
};
const context = { document, window: { localStorage } };

vm.runInNewContext(fs.readFileSync(scriptPath, 'utf8'), context);
const themeBeforeReady = attributes.get('data-theme') ?? null;
const wasHiddenBeforeReady = group.hidden;
(listeners.DOMContentLoaded ?? []).forEach((listener) => listener());

const presses = ('-' === clicks) ? [] : clicks.split(',');
presses.forEach((choice) => {
    const button = buttons.find((candidate) => (choice === candidate.dataset.themeChoice));
    button.clickListeners.forEach((listener) => listener());
});

process.stdout.write(JSON.stringify({
    themeBeforeReady,
    wasHiddenBeforeReady,
    theme: attributes.get('data-theme') ?? null,
    stored: items.get(STORAGE_KEY) ?? null,
    pressed: buttons.filter((button) => ('true' === button.pressed)).map((button) => button.dataset.themeChoice),
    unpressed: buttons.filter((button) => ('false' === button.pressed)).length,
    hidden: group.hidden,
}));
