import { test } from 'node:test';
import assert from 'node:assert/strict';
import { initPortalSubmitLoading } from '../resources/js/portal-submit-loading.js';

function createSubmitForm(initialText = 'Simpan', loadingText = 'Sedang diproses...') {
    const formListeners = {};
    const browserListeners = {};
    const attributes = new Map();
    const form = {
        addEventListener(name, callback) {
            formListeners[name] = callback;
        },
    };
    const button = {
        form,
        dataset: { loadingText },
        textContent: initialText,
        setAttribute: (name, value) => attributes.set(name, value),
        removeAttribute: (name) => attributes.delete(name),
    };
    const root = {
        querySelectorAll: () => [button],
    };
    const browser = {
        addEventListener(name, callback) {
            browserListeners[name] = callback;
        },
        setTimeout() {},
        clearTimeout() {},
    };

    initPortalSubmitLoading(root, browser);

    return { attributes, browserListeners, button, formListeners };
}

for (const [name, initialText] of [['staff', 'Simpan'], ['notice', 'Hantar']]) {
    test(`${name} submit shows loading state and ignores prevented submits`, () => {
        const { attributes, button, formListeners } = createSubmitForm(initialText);

        formListeners.submit({ defaultPrevented: true, preventDefault() {} });
        assert.equal(button.textContent, initialText);
        assert.equal(attributes.has('aria-busy'), false);

        formListeners.submit({ defaultPrevented: false, preventDefault() {} });
        assert.equal(button.textContent, 'Sedang diproses...');
        assert.equal(attributes.get('aria-disabled'), 'true');
        assert.equal(attributes.get('aria-busy'), 'true');
    });
}

test('submit loading blocks repeated submits and restores buttons on pageshow', () => {
    const { attributes, browserListeners, button, formListeners } = createSubmitForm();

    formListeners.submit({ defaultPrevented: false, preventDefault() {} });

    let prevented = false;
    formListeners.submit({
        defaultPrevented: false,
        preventDefault() {
            prevented = true;
        },
    });
    assert.equal(prevented, true);

    browserListeners.pageshow({ persisted: false });
    assert.equal(attributes.get('aria-busy'), 'true');

    browserListeners.pageshow({ persisted: true });
    assert.equal(button.textContent, 'Simpan');
    assert.equal(attributes.size, 0);

    formListeners.submit({ defaultPrevented: false, preventDefault() {} });
    assert.equal(button.textContent, 'Sedang diproses...');
});

test('submit loading does nothing when no marked buttons exist', () => {
    const browser = {
        addEventListener() {
            assert.fail('Should not register pageshow without marked submit buttons.');
        },
    };

    assert.doesNotThrow(() => initPortalSubmitLoading({ querySelectorAll: () => [] }, browser));
});
