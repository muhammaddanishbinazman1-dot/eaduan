import { test } from 'node:test';
import assert from 'node:assert/strict';

for (const [persisted, expectedReloads] of [[true, 1], [false, 0]]) {
    test(`login page reloads only when restored from cache: persisted=${persisted}`, async (t) => {
        const original = globalThis.window;
        t.after(() => { globalThis.window = original; });
        const listeners = {};
        let reloads = 0;

        globalThis.window = {
            addEventListener: (name, callback) => { listeners[name] = callback; },
            location: { reload: () => { reloads++; } },
        };

        await import(`../resources/js/login-restore.js?persisted=${persisted}`);
        listeners.pageshow({ persisted });

        assert.equal(reloads, expectedReloads);
    });
}
