import { test } from 'node:test';
import assert from 'node:assert/strict';
import { initPortalNotifications } from '../resources/js/portal-notifications.js';

for (const [type, confirmed, outcome] of [
    ['notifikasi', true, 'success'],
    ['notifikasi', false, 'success'],
    ['notis', true, 'success'],
    ['notis', false, 'success'],
    ['notis', true, 'expired'],
    ['notis', true, 'csrf'],
    ['notis', true, 'network'],
    ['notis', true, 'refresh-failed'],
]) {
    test(`baca semua ${type}: ${confirmed ? outcome : 'dibatalkan'} ketika panel dikemas kini`, async (t) => {
        const originals = {
            document: globalThis.document,
            window: globalThis.window,
            fetch: globalThis.fetch,
            Node: globalThis.Node,
            HTMLFormElement: globalThis.HTMLFormElement,
            FormData: globalThis.FormData,
        };
        t.after(() => Object.assign(globalThis, originals));

        const documentListeners = {};
        const makeElement = () => ({
            hidden: true,
            listeners: {},
            addEventListener(name, callback) { this.listeners[name] = callback; },
            setAttribute() {},
            contains(element) { return element === this.form; },
            focus() {},
        });
        const notificationToggle = makeElement();
        const noticeToggle = makeElement();
        const notificationPanel = makeElement();
        const noticePanel = makeElement();
        const panel = type === 'notis' ? noticePanel : notificationPanel;
        const toggle = type === 'notis' ? noticeToggle : notificationToggle;
        let markup = 'asal';
        let replaced = false;
        const items = {
            get innerHTML() { return markup; },
            set innerHTML(value) { markup = value; replaced = true; },
        };
        notificationPanel.querySelector = () => type === 'notifikasi' ? items : { innerHTML: '' };
        noticePanel.querySelector = () => type === 'notis' ? items : { innerHTML: '' };

        let submitted = 0;
        const button = { disabled: false };
        class Form {
            dataset = { readAll: type };
            action = `/baca-semua/${type}`;
            matches(selector) { return selector === '[data-read-all]'; }
            closest() { return panel; }
            querySelector() { return button; }
            contains(element) { return element === this; }
            setAttribute() {}
            removeAttribute() {}
        }
        const form = new Form();
        panel.form = form;
        const elements = { notifToggle: notificationToggle, noticeToggle, notifPanel: notificationPanel, noticePanel };
        globalThis.document = {
            body: { dataset: { notificationFeedUrl: '/feed' } },
            activeElement: form,
            querySelectorAll: () => [],
            getElementById: (id) => elements[id] ?? null,
            addEventListener: (name, callback) => { documentListeners[name] = callback; },
        };
        globalThis.window = {
            alert: () => { throw new Error('pengesahan gagal'); },
            setTimeout,
            clearTimeout,
        };
        globalThis.Node = class {};
        globalThis.HTMLFormElement = Form;
        globalThis.FormData = class { constructor(value) { assert.equal(value, form); } };
        globalThis.fetch = async (url, options) => {
            if (options?.method === 'POST') {
                assert.equal(replaced, false, 'borang tidak boleh diganti sebelum dihantar');
                assert.equal(url, form.action);
                assert.equal(options.headers.Accept, 'application/json');
                submitted++;
                if (outcome === 'network') {
                    throw new Error('Rangkaian terputus');
                }
                if (outcome === 'expired' || outcome === 'csrf') {
                    return { status: outcome === 'expired' ? 401 : 419, redirected: false };
                }
                return { status: 204, redirected: false };
            }
            if (outcome === 'refresh-failed' && submitted) {
                return { ok: false, status: 500 };
            }
            return { ok: true, json: async () => ({ html: 'baharu', htmlNotice: 'baharu' }) };
        };

        let resolveAlert;
        let alertOptions;
        let alertCount = 0;
        let errorAlert;
        const Swal = {
            fire(options) {
                alertCount++;
                if (alertCount > 1) {
                    errorAlert = options;
                    return Promise.resolve({ isConfirmed: true });
                }
                alertOptions = options;
                return new Promise((resolve) => { resolveAlert = resolve; });
            },
        };

        initPortalNotifications(undefined, undefined, Swal);
        toggle.listeners.click();
        await new Promise((resolve) => setImmediate(resolve));
        assert.equal(replaced, false);

        let prevented = false;
        const submission = documentListeners.submit({
            target: form,
            preventDefault() { prevented = true; },
        });
        assert.equal(prevented, true);
        assert.match(alertOptions.text, new RegExp(type));
        let duplicatePrevented = false;
        await documentListeners.submit({
            target: form,
            preventDefault() { duplicatePrevented = true; },
        });
        assert.equal(duplicatePrevented, true);
        assert.equal(alertCount, 1);
        document.activeElement = null;
        panel.listeners.focusout({ relatedTarget: null });
        toggle.listeners.click();
        toggle.listeners.click();
        await new Promise((resolve) => setImmediate(resolve));
        assert.equal(replaced, false);
        assert.equal(submitted, 0);

        resolveAlert({ isConfirmed: confirmed });
        await submission;
        assert.equal(submitted, confirmed ? 1 : 0);
        assert.equal(button.disabled, false);
        if (confirmed && outcome !== 'success') {
            assert.ok(errorAlert);
            assert.match(errorAlert.text, outcome === 'refresh-failed' ? /berjaya.*belum dapat/ : /sesi|tidak dapat dipastikan/i);
        } else {
            assert.equal(errorAlert, undefined);
            assert.equal(markup, 'baharu');
        }
    });
}
