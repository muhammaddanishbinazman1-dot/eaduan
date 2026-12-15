import { test } from 'node:test';
import assert from 'node:assert/strict';

for (const outcome of ['active', 'logged-out', 'changed-session', 'offline', 'server-error']) {
    test(`restored portal checks session before showing page: ${outcome}`, async (t) => {
        const originals = { document: globalThis.document, window: globalThis.window, fetch: globalThis.fetch };
        t.after(() => Object.assign(globalThis, originals));
        const listeners = {};
        const classes = new Set();
        const draft = { value: 'Draf laporan' };
        const children = [draft];
        let redirect;
        let requests = 0;
        let finishRequest;
        let response = new Promise((resolve, reject) => { finishRequest = { resolve, reject }; });

        function element() {
            return {
                textContent: '',
                children: [],
                setAttribute() {},
                append(child) { this.children.push(child); },
                addEventListener(name, callback) { this[name] = callback; },
                remove() { this.removed = true; },
            };
        }

        globalThis.document = {
            querySelector(selector) {
                if (selector.includes('portal-session-check')) return { content: '/check' };
                if (selector.includes('portal-session-marker')) return { content: 'original' };
                if (selector.includes('portal-session-login')) return { content: '/login' };
                return null;
            },
            createElement: element,
            documentElement: { classList: {
                add: (value) => classes.add(value),
                remove: (value) => classes.delete(value),
            } },
            body: { append: (value) => children.push(value) },
        };
        globalThis.window = {
            addEventListener(name, callback) { listeners[name] = callback; },
            setTimeout,
            clearTimeout,
            location: { replace: (url) => { redirect = url; } },
        };
        globalThis.fetch = (url, options) => {
            requests++;
            assert.equal(url, '/check');
            assert.equal(options.headers['X-Portal-Session'], 'original');
            return response;
        };

        await import(`../resources/js/portal-session.js?case=${outcome}`);
        listeners.pageshow({ persisted: false });
        assert.equal(requests, 0);
        listeners.pagehide();
        assert.equal(classes.has('portal-session-verifying'), true);
        listeners.pageshow({ persisted: true });
        assert.equal(requests, 1);
        assert.equal(classes.has('portal-session-verifying'), true);
        if (outcome === 'active') {
            const previousRequest = finishRequest;
            listeners.pagehide();
            response = new Promise((resolve, reject) => { finishRequest = { resolve, reject }; });
            listeners.pageshow({ persisted: true });
            previousRequest.resolve({ status: 401 });
            await new Promise((resolve) => setImmediate(resolve));
            assert.equal(redirect, undefined);
            assert.equal(classes.has('portal-session-verifying'), true);
            assert.equal(requests, 2);
            finishRequest.resolve({ status: 204 });
        } else if (outcome === 'offline') {
            finishRequest.reject(new Error('offline'));
        } else {
            finishRequest.resolve({ status: { active: 204, 'logged-out': 401, 'changed-session': 409, 'server-error': 500 }[outcome] });
        }
        await new Promise((resolve) => setImmediate(resolve));

        assert.equal(draft.value, 'Draf laporan');
        assert.equal(children[0], draft);
        assert.equal(classes.has('portal-session-verifying'), outcome !== 'active');
        assert.equal(redirect, ['logged-out', 'changed-session'].includes(outcome) ? '/login' : undefined);
        if (outcome === 'offline' || outcome === 'server-error') {
            assert.match(children[1].textContent, /tidak dapat disahkan/);
            assert.equal(children[1].children[0].textContent, 'Cuba lagi');
            response = new Promise((resolve, reject) => { finishRequest = { resolve, reject }; });
            children[1].children[0].click();
            assert.equal(requests, 2);
            finishRequest.resolve({ status: 204 });
            await new Promise((resolve) => setImmediate(resolve));
            assert.equal(classes.has('portal-session-verifying'), false);
            assert.equal(draft.value, 'Draf laporan');
        }
    });
}
