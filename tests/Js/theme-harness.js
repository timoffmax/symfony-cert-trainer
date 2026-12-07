// Runs public/js/theme.js against a fake page and a fake localStorage, then prints what it did as JSON.
// Usage: node theme-harness.js SCRIPT STORED CLICKS
// STORED is the stored choice, "-" for none or "blocked" for a localStorage that throws (private mode). The harness
// records data-theme right after the load (before DOMContentLoaded), fires DOMContentLoaded and clicks the button
// CLICKS times.
'use strict';

const fs = require('fs');
const vm = require('vm');

const STORAGE_KEY = 'cert-trainer-theme';
const [scriptPath, stored, clicks] = process.argv.slice(2);
const isBlocked = ('blocked' === stored);
const items = new Map();
const listeners = {};
const clickListeners = [];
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
const button = {
    hidden: true,
    textContent: 'Theme',
    ariaLabel: null,
    setAttribute: (name, value) => {
        if ('aria-label' === name) {
            button.ariaLabel = value;
        }
    },
    addEventListener: (type, listener) => {
        if ('click' === type) {
            clickListeners.push(listener);
        }
    },
};
const document = {
    documentElement: root,
    querySelector: (selector) => (('[data-theme-toggle]' === selector) ? button : null),
    addEventListener: (type, listener) => {
        listeners[type] = [...(listeners[type] ?? []), listener];
    },
};
const context = { document, window: { localStorage } };

vm.runInNewContext(fs.readFileSync(scriptPath, 'utf8'), context);
const themeBeforeReady = attributes.get('data-theme') ?? null;
const wasHiddenBeforeReady = button.hidden;
(listeners.DOMContentLoaded ?? []).forEach((listener) => listener());

for (let count = 0; count < Number(clicks); count += 1) {
    clickListeners.forEach((listener) => listener());
}

process.stdout.write(JSON.stringify({
    themeBeforeReady,
    wasHiddenBeforeReady,
    theme: attributes.get('data-theme') ?? null,
    stored: items.get(STORAGE_KEY) ?? null,
    label: button.textContent,
    ariaLabel: button.ariaLabel,
    hidden: button.hidden,
}));
