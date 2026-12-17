import { test } from 'node:test';
import assert from 'node:assert/strict';
import { initPublicSubmitLoading } from '../resources/js/public-submit-loading.js';

function createSubmitButton(initialText, loadingText) {
    const listeners = {};
    const attributes = { 'aria-busy': 'false' };
    const classes = new Set(['d-none']);
    const originalLabel = { tagName: 'B', textContent: initialText };
    const label = {
        childNodes: [originalLabel],
        get textContent() { return this.childNodes.map((node) => node.textContent).join(''); },
        set textContent(text) { this.childNodes = [{ textContent: text }]; },
        replaceChildren(...nodes) { this.childNodes = nodes; },
    };
    const spinner = {
        classList: {
            add: (className) => classes.add(className),
            remove: (className) => classes.delete(className),
        },
    };
    const form = {};
    const button = {
        form,
        dataset: { loadingText },
        disabled: false,
        getAttribute(name) {
            return attributes[name] ?? null;
        },
        setAttribute(name, value) {
            attributes[name] = value;
        },
        removeAttribute(name) {
            delete attributes[name];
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

    return { button, form, classes, label, originalLabel, listeners, attributes };
}

for (const [formName, initialText, loadingText] of [
    ['login', 'LOG MASUK', 'Sedang log masuk...'],
    ['complaint', 'HANTAR', 'Sedang menghantar...'],
]) {
    test(`${formName} spinner respects validation, blocks repeat submits and resets on cached return`, (t) => {
        const originalDocument = globalThis.document;
        const originalWindow = globalThis.window;
        const control = createSubmitButton(initialText, loadingText);
        t.after(() => {
            globalThis.document = originalDocument;
            globalThis.window = originalWindow;
        });

        const addEventListener = (name, callback) => { control.listeners[name] = callback; };
        globalThis.document = {
            querySelectorAll: () => [control.button],
            addEventListener,
        };
        globalThis.window = { addEventListener, setTimeout() {}, clearTimeout() {} };

        initPublicSubmitLoading();
        const submit = (overrides = {}) => {
            const event = {
                target: control.form,
                submitter: control.button,
                defaultPrevented: false,
                preventDefault() { this.defaultPrevented = true; },
                ...overrides,
            };
            control.listeners.submit(event);
            return event;
        };

        submit({ target: {} });
        submit({ submitter: {} });
        submit({ defaultPrevented: true });
        assert.equal(control.button.disabled, false);

        assert.equal(submit().defaultPrevented, false);
        assert.equal(control.button.disabled, true);
        assert.equal(control.attributes['aria-busy'], 'true');
        assert.equal(control.label.textContent, loadingText);
        assert.equal(control.classes.has('d-none'), false);

        assert.equal(submit().defaultPrevented, true);
        control.listeners.pageshow({ persisted: false });
        assert.equal(control.label.textContent, loadingText);

        control.listeners.pageshow({ persisted: true });
        assert.equal(control.button.disabled, false);
        assert.equal(control.attributes['aria-busy'], 'false');
        assert.equal(control.label.textContent, initialText);
        assert.equal(control.label.childNodes[0], control.originalLabel);
        assert.equal(control.classes.has('d-none'), true);
        assert.equal(submit({ submitter: null }).defaultPrevented, false);
        assert.equal(control.label.textContent, loadingText);
    });
}
