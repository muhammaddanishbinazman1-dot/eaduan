import { test } from 'node:test';
import assert from 'node:assert/strict';
import { scheduleSubmitRecovery } from '../resources/js/submit-recovery.js';

test('pending submit recovery offers a GET link with current filters and removes the prompt on return', () => {
    let timer;
    let prompt;
    let removed = false;
    const browser = {
        location: { href: 'http://localhost/aset?per_page=25#asset-row' },
        setTimeout(callback, delay) {
            assert.equal(delay, 15000);
            timer = callback;
            return 1;
        },
        clearTimeout(id) { assert.equal(id, 1); },
    };
    const form = {
        isConnected: true,
        ownerDocument: {
            createElement: (tag) => ({
                tag,
                setAttribute() {},
                append(...children) { this.children = children; },
                remove() { removed = true; },
            }),
        },
        append(message) { prompt = message; },
    };

    const clearRecovery = scheduleSubmitRecovery(form, browser);
    assert.equal(prompt, undefined);

    timer();
    const link = prompt.children[1];
    assert.equal(link.tag, 'a');
    assert.equal(link.href, 'http://localhost/aset?per_page=25');
    assert.equal(link.textContent, 'Muat semula halaman');

    clearRecovery();
    assert.equal(removed, true);
});
