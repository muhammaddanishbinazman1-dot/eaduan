import { test } from 'node:test';
import assert from 'node:assert/strict';
import { initPublicSubmitLoading } from '../resources/js/public-submit-loading.js';

function createSubmitButton(initialText, loadingText) {
    const listeners = {};
    const attributes = {};
    const classes = new Set(['d-none']);
    const label = { textContent: initialText };
    const spinner = {
        classList: {
            remove: (className) => classes.delete(className),
        },
    };
    const form = {
        addEventListener(name, callback) {
            listeners[name] = callback;
        },
    };
    const button = {
        form,
        dataset: { loadingText },
        disabled: false,
        setAttribute(name, value) {
            attributes[name] = value;
        },
        querySelector(selector) {
            if (selector === '[data-submit-label]') {
                return label;
            }

            if (selector === '[data-submit-spinner]') {
                return spinner;
            }

            return null;
        },
    };

    return { button, classes, label, listeners, attributes };
}

for (const [formName, initialText, loadingText] of [
    ['login', 'LOG MASUK', 'Sedang log masuk...'],
    ['complaint', 'HANTAR', 'Sedang menghantar...'],
]) {
    test(`${formName} submit shows loading state and blocks repeat submit`, (t) => {
        const originalDocument = globalThis.document;
        const control = createSubmitButton(initialText, loadingText);
        t.after(() => {
            globalThis.document = originalDocument;
        });

        globalThis.document = {
            querySelectorAll: () => [control.button],
        };

        initPublicSubmitLoading();
        const submit = control.listeners.submit;
        const otherButton = {};

        submit({ submitter: otherButton });
        assert.equal(control.button.disabled, false);

        submit({ submitter: control.button });
        assert.equal(control.button.disabled, true);
        assert.equal(control.attributes['aria-busy'], 'true');
        assert.equal(control.label.textContent, loadingText);
        assert.equal(control.classes.has('d-none'), false);

        submit({ submitter: control.button });
        assert.equal(control.label.textContent, loadingText);
    });
}
