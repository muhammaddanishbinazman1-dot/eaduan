import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { runInNewContext } from 'node:vm';
import { createSystemAlertQueue } from '../resources/js/system-alerts.js';
import { initPortalSearch } from '../resources/js/portal-search.js';
import { initAssetStatusSwitch, initReportSectionSwitch, initReportStaticCharts } from '../resources/js/report/static-charts.js';
import { initReportFilters } from '../resources/js/report/filter-panels.js';
import { initReportAnalysis, initReportRows } from '../resources/js/report/index.js';
import { initPortalHeader } from '../resources/js/portal-header.js';
import { initPortalNotifications } from '../resources/js/portal-notifications.js';

test('borang staf bertukar daripada Tambah ke Kemaskini melalui butang senarai', () => {
    const source = readFileSync(new URL('../resources/js/staff-page.js', import.meta.url), 'utf8');
    const listeners = [];
    const requiredMark = { hidden: true };
    const form = {
        action: '/staf',
        dataset: { updateUrl: '/staf/__STAFF_ID__' },
        addEventListener() {},
        reset() {},
        querySelectorAll: () => [requiredMark],
    };
    const fields = new Map([
        ['staffForm', form],
        ['staffDialog', { showModal() { this.open = true; } }],
    ]);
    const field = (id) => {
        if (id === 'noticeAudience') return null;
        if (!fields.has(id)) fields.set(id, {});
        return fields.get(id);
    };
    runInNewContext(source.replace('export function', 'function') + '\ninitStaffPage();', {
        document: {
            getElementById: field,
            addEventListener(type, callback) {
                if (type === 'click') listeners.push(callback);
            },
        },
        URLSearchParams,
        FormData: function () { return []; },
    });

    const click = (selector, button) => {
        for (const listener of listeners) {
            listener({ target: { closest: (name) => name === selector ? button : null } });
        }
    };
    click('[data-create-staff]', {});
    assert.equal(field('staffDialog').open, true);
    assert.equal(field('staffPassword').required, true);
    assert.equal(requiredMark.hidden, false);

    click('[data-edit-staff]', {
        dataset: { id: '7', name: 'Staf ujian', ownAccount: '1', staffVersion: 'v1' },
    });
    assert.equal(form.action, '/staf/7');
    assert.equal(field('staffName').value, 'Staf ujian');
    assert.equal(field('staffRole').disabled, true);
    assert.equal(field('staffPassword').required, false);
    assert.equal(requiredMark.hidden, true);
});

test('complaint card opens its asset and leaves the details button and dialog to their own handlers', () => {
    const source = readFileSync(new URL('../resources/js/complaint-list.js', import.meta.url), 'utf8');

    let onClick;
    let width = 390;
    const actions = [];
    const assetPath = '/aset?category=Hardware_Accessories&open_asset=ICT-1&detail_complaint_id%5BICT-1%5D=42';
    const mobileAssetUrl = assetPath + '&detail_tab=asset';
    const row = {
        dataset: { assetUrl: assetPath, mobileAssetUrl },
    };
    class Target {
        constructor(kind = 'card', inRow = true) {
            this.kind = kind;
            this.inRow = inRow;
        }

        closest(selector) {
            if (selector === '.complaint-table-row') return this.inRow ? row : null;
            if (selector === 'dialog') return this.kind === 'dialog' ? this : null;
            return this.kind === 'card' ? null : this;
        }

        matches(selector) {
            return selector === 'a.complaint-asset-link' && this.kind === 'asset-link';
        }
    }

    runInNewContext(source.replace('export function', 'function') + '\ninitComplaintList();', {
        document: {
            body: { dataset: {} },
            addEventListener(type, callback) {
                if (type === 'click') onClick = callback;
            },
        },
        Element: Target,
        window: {
            matchMedia(query) {
                assert.equal(query, '(max-width: 700px)');
                return { matches: width <= 700 };
            },
            location: { assign: (url) => { actions.push(url); } },
        },
    });

    const click = (target, options = {}) => {
        let prevented = false;
        onClick({ target, preventDefault: () => { prevented = true; }, ...options });
        return prevented;
    };
    assert.equal(click(new Target()), true);
    assert.equal(click(new Target('asset-link')), true);
    assert.equal(click(new Target('asset-link'), { ctrlKey: true }), false);
    assert.equal(click(new Target('button')), false);
    assert.equal(click(new Target('dialog')), false);
    assert.equal(click(new Target('card', false)), false);
    width = 700;
    assert.equal(click(new Target()), true);
    width = 701;
    assert.equal(click(new Target()), false);
    assert.equal(click(new Target('asset-link')), false);
    assert.equal(click(new Target('button')), false);
    assert.deepEqual(actions, [mobileAssetUrl, mobileAssetUrl, mobileAssetUrl, assetPath]);
});

test('report row opens its preview link and leaves embedded actions and text selection alone', (t) => {
    const originals = { document: globalThis.document, window: globalThis.window, Element: globalThis.Element };
    t.after(() => Object.assign(globalThis, originals));

    let onClick;
    let textSelected = false;
    globalThis.document = {
        getElementById: () => ({ addEventListener: (_, callback) => { onClick = callback; } }),
    };
    globalThis.window = { getSelection: () => ({ isCollapsed: !textSelected }) };
    const opened = [];
    globalThis.Element = class {
        constructor(reportId, interactive = false) {
            this.reportId = reportId;
            this.interactive = interactive;
        }

        closest(selector) {
            if (selector === '[data-report-open-row]') {
                if (!this.reportId) {
                    return null;
                }
                return { querySelector: (query) => {
                    assert.equal(query, 'a[data-report-open]');
                    return { click: () => { opened.push(this.reportId); } };
                } };
            }
            return this.interactive ? this : null;
        }
    };
    const click = (target, options = {}) => onClick({ target, button: 0, ...options });

    initReportRows();
    click(new Element(1));
    click(new Element(1, true));
    click(new Element(1), { ctrlKey: true });
    click(new Element(1), { button: 2 });
    textSelected = true;
    click(new Element(1));
    textSelected = false;
    click(new Element(null));
    click(new Element(2));

    assert.deepEqual(opened, [1, 2]);
});

test('report print request waits for page load and is cleared before printing', () => {
    const view = readFileSync(new URL('../resources/views/report/print.blade.php', import.meta.url), 'utf8');
    const script = view.match(/<script>([\s\S]*?)<\/script>/)?.[1];
    assert.ok(script);

    const calls = [];
    const location = { hash: '', pathname: '/laporan-analisis/laporan/1', search: '?uji=1' };
    const state = { previous: true };
    let onLoad;
    const window = {
        location,
        history: {
            state,
            replaceState(currentState, _, url) {
                assert.equal(currentState, state);
                calls.push(url);
            },
        },
        print() { calls.push('print'); },
        addEventListener(event, listener, options) {
            assert.equal(event, 'load');
            assert.equal(options.once, true);
            onLoad = listener;
        },
    };

    runInNewContext(script, { window });
    assert.equal(onLoad, undefined);
    assert.deepEqual(calls, []);

    location.hash = '#cetak';
    runInNewContext(script, { window });
    assert.deepEqual(calls, []);
    onLoad();
    assert.deepEqual(calls, ['/laporan-analisis/laporan/1?uji=1', 'print']);
});

test('report deletion requires SweetAlert confirmation and ignores repeated submissions', async () => {
    const source = readFileSync(new URL('../resources/js/portal-delete-confirmations.js', import.meta.url), 'utf8');
    const script = source.match(/\/\/ Delegasi memastikan pengesahan padam[\s\S]*?window\.reportDeleteConfirmationReady = true;/)?.[0];
    assert.ok(script);

    let submitListener;
    let resolveAlert;
    let alertOptions;
    let alertCount = 0;
    let submitted = 0;
    class HTMLElement {}
    class HTMLFormElement extends HTMLElement {
        matches(selector) { return selector.includes('[data-sweet-alert-report-delete]'); }
        hasAttribute(name) { return name === 'data-sweet-alert-report-delete'; }
        closest() { return null; }
        requestSubmit() {
            const event = { target: this, preventDefault() { this.prevented = true; } };
            submitListener(event);
            if (!event.prevented) submitted++;
        }
    }

    const context = {
        HTMLElement,
        HTMLFormElement,
        document: { body: {}, addEventListener: (_, listener) => { submitListener = listener; } },
        window: {},
        Swal: { fire: (options) => {
            alertCount++;
            alertOptions = options;
            return new Promise((resolve) => { resolveAlert = resolve; });
        } },
    };
    runInNewContext(script, context);
    assert.equal(context.window.reportDeleteConfirmationReady, true);

    const form = new HTMLFormElement();
    const event = () => ({ target: form, preventDefault() { this.prevented = true; } });
    const cancelled = event();
    const waiting = submitListener(cancelled);
    assert.equal(cancelled.prevented, true);
    assert.equal(alertOptions.title, 'Sahkan padam laporan?');
    assert.equal(alertOptions.showCancelButton, true);
    await submitListener(event());
    assert.equal(alertCount, 1);
    resolveAlert({ isConfirmed: false });
    await waiting;
    assert.equal(submitted, 0);

    const confirmed = submitListener(event());
    assert.equal(alertCount, 2);
    resolveAlert({ isConfirmed: true });
    await confirmed;
    assert.equal(submitted, 1);
});

// Pastikan mesej sistem dipaparkan satu demi satu, bukan saling menggantikan.
test('system alerts wait for the previous alert to close', async () => {
    const calls = [];
    let closeFirst;
    const show = createSystemAlertQueue({
        fire(options) {
            calls.push(options.text);
            return options.text === 'first'
                ? new Promise((resolve) => { closeFirst = resolve; })
                : Promise.resolve();
        },
    });

    const first = show({ text: 'first' });
    const second = show({ text: 'second' });
    await Promise.resolve();
    assert.deepEqual(calls, ['first']);
    closeFirst();
    await Promise.all([first, second]);
    assert.deepEqual(calls, ['first', 'second']);
});

test('a failed system alert is reported and does not block the next message', async (t) => {
    const log = t.mock.method(console, 'error', () => {});
    const show = createSystemAlertQueue({
        fire(options) {
            return options.text === 'first'
                ? Promise.reject(new Error('alert failed'))
                : Promise.resolve('shown');
        },
    });

    await assert.rejects(show({ text: 'first' }), /alert failed/);
    assert.equal(await show({ text: 'second' }), 'shown');
    assert.equal(log.mock.callCount(), 1);
});

// Ralat carian dipaparkan dalam alert tanpa teks pendua.
test('search failure shows an alert without an inline duplicate', async (t) => {
    const originals = {
        document: globalThis.document,
        window: globalThis.window,
        fetch: globalThis.fetch,
        FormData: globalThis.FormData,
    };
    t.after(() => Object.assign(globalThis, originals));
    t.mock.method(console, 'error', () => {});

    const status = { textContent: '' };
    const listeners = {};
    const form = {
        action: 'http://localhost/assets',
        dataset: { searchStatusTarget: 'status', resultsTarget: 'results' },
        querySelector: () => null,
        querySelectorAll: () => [],
        addEventListener: (name, callback) => { listeners[name] = callback; },
    };
    globalThis.document = {
        body: { classList: { contains: () => false } },
        querySelectorAll: (selector) => selector === '[data-auto-submit-search]' ? [form] : [],
        getElementById: (id) => id === 'status' ? status : {},
        addEventListener() {},
    };
    globalThis.window = { location: { origin: 'http://localhost' }, clearTimeout() {} };
    globalThis.FormData = class { forEach() {} };
    globalThis.fetch = async () => { throw new Error('network error'); };
    let closeAlert;
    const alerts = [];
    initPortalSearch((options) => {
        alerts.push(options);
        return new Promise((resolve) => { closeAlert = resolve; });
    });

    listeners.submit({ preventDefault() {} });
    await new Promise((resolve) => setImmediate(resolve));
    assert.equal(alerts[0].title, 'Carian gagal');
    assert.equal(status.textContent, '');
    closeAlert();
    await Promise.resolve();
    assert.equal(status.textContent, '');
});

test('list filters roll back only the latest failed request and preserve page-size focus on success', async (t) => {
    const globals = { document: globalThis.document, window: globalThis.window, fetch: globalThis.fetch, FormData: globalThis.FormData, DOMParser: globalThis.DOMParser };
    t.after(() => Object.assign(globalThis, globals));
    t.mock.method(console, 'error', () => {});

    const listeners = {};
    const body = {};
    const sort = { name: 'sort', value: 'asc', addEventListener: (name, callback) => { listeners[name] = callback; } };
    const form = {
        id: 'filters',
        action: 'http://localhost/aset',
        dataset: { resultsTarget: 'results' },
        querySelector: () => null,
        querySelectorAll: () => [sort],
        addEventListener: (name, callback) => { listeners[name] = callback; },
    };
    const makePageSize = (value) => ({
        value,
        focus(options) {
            assert.deepEqual(options, { preventScroll: true });
            document.activeElement = this;
        },
    });
    let pageSize = makePageSize('10');
    const results = {
        id: 'results',
        querySelector: () => pageSize,
        set innerHTML(value) {
            if (document.activeElement === pageSize) {
                document.activeElement = body;
            }
            pageSize = makePageSize(value);
        },
    };
    globalThis.document = {
        body,
        activeElement: body,
        querySelectorAll: (selector) => selector === '[data-auto-submit-search]' ? [form] : [],
        getElementById: () => results,
        addEventListener() {},
    };
    globalThis.window = {
        location: { origin: 'http://localhost' }, clearTimeout() {}, history: { replaceState() {} },
    };
    globalThis.FormData = class {
        forEach(callback) { callback(sort.value, 'sort'); callback(pageSize.value, 'per_page'); }
    };
    globalThis.DOMParser = class {
        parseFromString(value) { return { getElementById: (id) => id === results.id ? { innerHTML: value } : null }; }
    };
    const requests = [];
    globalThis.fetch = (_, { signal }) => new Promise((resolve, reject) => requests.push({ signal, resolve, reject }));
    const alerts = [];
    initPortalSearch(async ({ title }) => { alerts.push(title); });
    const submitSize = () => listeners.submit({ preventDefault() {} });
    const flush = () => new Promise((resolve) => setImmediate(resolve));

    sort.value = 'desc';
    listeners.change();
    pageSize.value = '25';
    submitSize();
    assert.equal(requests[0].signal.aborted, true);
    requests[0].reject(new Error('Old response'));
    await flush();
    assert.deepEqual([sort.value, pageSize.value], ['desc', '25']);

    requests[1].resolve({ ok: false, status: 503 });
    await flush();
    assert.deepEqual([sort.value, pageSize.value], ['asc', '10']);
    assert.deepEqual(alerts, ['Carian gagal']);

    pageSize.value = '25';
    document.activeElement = pageSize;
    submitSize();
    requests[2].resolve({ ok: true, text: async () => '25' });
    await flush();
    assert.equal(document.activeElement, pageSize);

    pageSize.value = '50';
    submitSize();
    document.activeElement = sort;
    requests[3].resolve({ ok: true, text: async () => '50' });
    await flush();
    assert.equal(document.activeElement, sort);
});

test('asset year updates category counts and rolls back after a failed request', async (t) => {
    const globals = { document: globalThis.document, window: globalThis.window, fetch: globalThis.fetch, FormData: globalThis.FormData, DOMParser: globalThis.DOMParser };
    t.after(() => Object.assign(globalThis, globals));
    t.mock.method(console, 'error', () => {});

    let change;
    const year = { id: 'asset-year-filter', name: 'year', value: 'all', addEventListener: (_, fn) => { change = fn; }, dispatchEvent: (event) => { year.lastEvent = event.type; } };
    const count = { id: 'assetCategoryCount-main', textContent: '(11)' };
    const results = { id: 'assetResults', innerHTML: '', querySelector: () => null };
    const form = {
        id: 'asset-list-search', action: 'http://localhost/aset', dataset: {}, querySelector: () => null,
        querySelectorAll: () => [year], addEventListener() {},
    };
    globalThis.document = {
        body: {}, activeElement: {}, addEventListener() {},
        querySelectorAll: (selector) => selector === '[data-auto-submit-search]' ? [form] : selector === '[data-live-search-value]' ? [count] : [],
        getElementById: () => results,
    };
    globalThis.window = { location: { origin: 'http://localhost' }, clearTimeout() {}, history: { replaceState() {} } };
    globalThis.FormData = class { forEach(callback) { callback(year.value, 'year'); } };
    globalThis.DOMParser = class {
        parseFromString() { return { getElementById: (id) => id === 'assetResults' ? { innerHTML: 'updated' } : id === year.id ? { value: '2025' } : id === count.id ? { textContent: '(3)' } : null }; }
    };
    let fails = false;
    globalThis.fetch = async () => fails ? { ok: false, status: 500 } : { ok: true, text: async () => '' };
    initPortalSearch(async () => {});

    year.value = '2025';
    change();
    await new Promise((resolve) => setImmediate(resolve));
    assert.equal(count.textContent, '(3)');

    fails = true;
    year.value = '2026';
    change();
    await new Promise((resolve) => setImmediate(resolve));
    assert.equal(year.value, '2025');
    assert.equal(year.lastEvent, 'asset-year-sync');
    assert.equal(count.textContent, '(3)');
});

for (const resultId of ['assetResults', 'complaintResults']) {
    test(`${resultId} keeps the last successful year and status after a failed request`, async (t) => {
        const globals = { document: globalThis.document, window: globalThis.window, fetch: globalThis.fetch, FormData: globalThis.FormData, DOMParser: globalThis.DOMParser };
        t.after(() => Object.assign(globalThis, globals));
        t.mock.method(console, 'error', () => {});

        const changes = {};
        const year = { id: `${resultId === 'assetResults' ? 'asset' : 'complaint'}-year-filter`, name: 'year', value: '2024', innerHTML: 'old options', addEventListener: (_, fn) => { changes.year = fn; }, dispatchEvent() {} };
        const status = { name: 'status', value: 'all', addEventListener: (_, fn) => { changes.status = fn; } };
        const tab = { href: 'http://localhost/aset?category=network&year=2024' };
        const results = { id: resultId, innerHTML: 'old results', querySelector: () => null };
        const form = {
            id: 'filters', action: 'http://localhost/aset', dataset: { resultsTarget: resultId },
            querySelector: () => null, querySelectorAll: () => [year, status], addEventListener() {},
        };
        globalThis.document = {
            body: {}, activeElement: {}, addEventListener() {},
            querySelectorAll: (selector) => selector === '[data-auto-submit-search]' ? [form] : selector === '[data-asset-category-tab]' && resultId === 'assetResults' ? [tab] : [],
            getElementById: () => results,
        };
        const history = [];
        globalThis.window = {
            location: new URL('http://localhost/aset?year=2024'),
            clearTimeout() {}, history: { replaceState: (_, __, url) => history.push(new URL(url)) },
        };
        globalThis.FormData = class { forEach(fn) { fn(year.value, 'year'); fn(status.value, 'status'); } };
        const requests = [];
        globalThis.fetch = (_, { signal }) => new Promise((resolve) => requests.push({ signal, resolve }));
        let responseDocument;
        globalThis.DOMParser = class { parseFromString() { return responseDocument; } };
        const alerts = [];
        initPortalSearch(async ({ title }) => { alerts.push(title); });
        const flush = () => new Promise((resolve) => setImmediate(resolve));

        year.value = '2025';
        status.value = resultId === 'assetResults' ? 'Baik' : 'completed';
        changes.year();
        responseDocument = { getElementById: (id) => id === resultId ? { innerHTML: '2025 results' } : id === year.id ? { innerHTML: '2025 options', value: '2025' } : null };
        requests[0].resolve({ ok: true, text: async () => '' });
        await flush();
        assert.equal(results.innerHTML, '2025 results');
        if (resultId === 'assetResults') {
            assert.equal(new URL(tab.href, 'http://localhost').searchParams.get('year'), '2025');
        }

        year.value = '2026';
        changes.year();
        status.value = resultId === 'assetResults' ? 'Bermasalah' : 'new';
        changes.status();
        assert.equal(requests[1].signal.aborted, true);
        requests[1].resolve({ ok: false, status: 503 });
        requests[2].resolve({ ok: false, status: 503 });
        await flush();
        assert.equal(year.value, '2025');
        assert.equal(status.value, resultId === 'assetResults' ? 'Baik' : 'completed');
        assert.equal(results.innerHTML, '2025 results');
        assert.equal(history.length, 1);
        assert.deepEqual(alerts, ['Carian gagal']);

        year.value = '2024';
        changes.year();
        responseDocument = { getElementById: (id) => id === resultId ? { innerHTML: 'all-year results' } : id === year.id ? { innerHTML: 'new options', value: 'all' } : null };
        requests[3].resolve({ ok: true, text: async () => '' });
        await flush();
        assert.equal(year.value, 'all');
        assert.equal(results.innerHTML, 'all-year results');
        assert.equal(history[1].searchParams.has('year'), false);
        if (resultId === 'assetResults') {
            assert.equal(new URL(tab.href, 'http://localhost').searchParams.has('year'), false);
        }
    });

    test(`${resultId} synchronizes year options after a live refresh`, async (t) => {
        const globals = { document: globalThis.document, window: globalThis.window, fetch: globalThis.fetch, DOMParser: globalThis.DOMParser };
        t.after(() => Object.assign(globalThis, globals));
        const year = { id: `${resultId === 'assetResults' ? 'asset' : 'complaint'}-year-filter`, name: 'year', value: '2024', innerHTML: '2024 options', addEventListener() {}, dispatchEvent(event) { this.lastEvent = event.type; } };
        const tab = { href: 'http://localhost/aset?category=network&year=2024' };
        const results = { id: resultId, innerHTML: 'old results', dataset: { liveCategory: 'Hardware_Accessories', livePage: '1' }, querySelector: () => null, contains: () => false, addEventListener() {} };
        const form = {
            id: 'filters', dataset: { resultsTarget: resultId }, hasAttribute: (name) => name === 'data-live-search',
            querySelector: () => null, querySelectorAll: () => [year], contains: () => false, addEventListener() {},
        };
        globalThis.document = {
            visibilityState: 'visible', activeElement: null, body: {}, querySelector: () => null, addEventListener() {},
            querySelectorAll: (selector) => selector === '[data-auto-submit-search]' ? [form] : selector === '[data-asset-category-tab]' && resultId === 'assetResults' ? [tab] : [],
            getElementById: () => results,
        };
        const timers = [];
        const history = [];
        globalThis.window = {
            location: new URL('http://localhost/aset?year=2024&status=all'),
            setTimeout: (callback) => { timers.push(callback); return timers.length; },
            history: { replaceState: (_, __, url) => { history.push(new URL(url)); window.location = new URL(url); } },
        };
        let responseDocument;
        globalThis.DOMParser = class { parseFromString() { return responseDocument; } };
        globalThis.fetch = async () => ({ ok: true, text: async () => '' });
        const refresh = initPortalSearch(() => assert.fail('Live refresh must not show an alert'));
        const respond = async (options) => {
            responseDocument = { getElementById: (id) => id === resultId
                ? { innerHTML: 'all-year results', dataset: { livePage: '1', liveLastPage: '1' } }
                : id === year.id ? { innerHTML: options, value: 'all' } : null };
            refresh();
            timers.shift()();
            await new Promise((resolve) => setImmediate(resolve));
        };

        await respond('2025 and 2026 options');
        assert.equal(results.innerHTML, 'all-year results');
        assert.equal(year.value, 'all');
        assert.equal(year.innerHTML, '2025 and 2026 options');
        assert.equal(history[0].searchParams.has('year'), false);
        assert.equal(history[0].searchParams.get('status'), 'all');
        if (resultId === 'assetResults') {
            assert.equal(new URL(tab.href, 'http://localhost').searchParams.has('year'), false);
            assert.equal(year.lastEvent, 'asset-year-sync');
        }

        await respond('2025, 2026 and 2027 options');
        assert.equal(year.innerHTML, '2025, 2026 and 2027 options');
        assert.equal(history.length, 1);
    });
}

test('failed asset search restores the applied query without overwriting newer typing', async (t) => {
    const globals = { document: globalThis.document, window: globalThis.window, fetch: globalThis.fetch, FormData: globalThis.FormData };
    t.after(() => Object.assign(globalThis, globals));
    t.mock.method(console, 'error', () => {});
    const searchEvents = {};
    const formEvents = {};
    const search = { value: 'lama', addEventListener: (name, callback) => { searchEvents[name] = callback; } };
    const results = { id: 'assetResults', innerHTML: 'hasil lama', querySelector: () => null };
    const tab = { href: 'http://localhost/aset?category=network&q=lama' };
    const form = {
        action: 'http://localhost/aset', dataset: {}, querySelector: () => search, querySelectorAll: () => [],
        addEventListener: (name, callback) => { formEvents[name] = callback; },
    };
    globalThis.document = {
        querySelectorAll: (selector) => selector === '[data-auto-submit-search]' ? [form] : selector === '[data-asset-category-tab]' ? [tab] : [],
        getElementById: () => results, addEventListener() {},
    };
    globalThis.window = { location: new URL('http://localhost/aset?q=lama'), clearTimeout() {}, setTimeout: () => 1 };
    globalThis.FormData = class { forEach(fn) { fn(search.value, 'q'); } };
    const requests = [];
    globalThis.fetch = () => new Promise((resolve) => requests.push(resolve));
    initPortalSearch(async () => {});
    const submit = () => formEvents.submit({ preventDefault() {} });
    const flush = () => new Promise((resolve) => setImmediate(resolve));

    search.value = 'gagal';
    searchEvents.input();
    submit();
    requests[0]({ ok: false, status: 503 });
    await flush();
    assert.equal(search.value, 'lama');
    assert.equal(new URL(tab.href, 'http://localhost').searchParams.get('q'), 'lama');
    assert.equal(results.innerHTML, 'hasil lama');

    search.value = 'menunggu';
    submit();
    search.value = 'lebih baharu';
    searchEvents.input();
    requests[1]({ ok: false, status: 503 });
    await flush();
    assert.equal(search.value, 'lebih baharu');
    assert.equal(new URL(tab.href, 'http://localhost').searchParams.get('q'), 'lebih baharu');
});

test('pagination arrows update results and history while preserving the search query', async (t) => {
    const originals = {
        document: globalThis.document,
        window: globalThis.window,
        fetch: globalThis.fetch,
        DOMParser: globalThis.DOMParser,
        Element: globalThis.Element,
    };
    t.after(() => Object.assign(globalThis, originals));
    t.mock.method(console, 'error', () => {});

    const results = { id: 'noticeResults', innerHTML: '' };
    const status = { textContent: '' };
    const listeners = {};
    const form = {
        dataset: { searchStatusTarget: 'status', resultsTarget: 'noticeResults' },
        querySelector: () => null,
        querySelectorAll: () => [],
        addEventListener() {},
    };
    globalThis.Element = class {
        constructor(href) { this.href = href; }
        closest(selector) {
            if (selector === '[data-async-results] .record-pagination-nav a') return this;
            if (selector === '[data-async-results]') return results;
            return null;
        }
    };
    globalThis.document = {
        querySelectorAll: (selector) => selector === '[data-auto-submit-search]' ? [form] : [],
        getElementById: (id) => id === 'status' ? status : results,
        addEventListener: (name, callback) => { (listeners[name] ??= []).push(callback); },
    };
    const history = [];
    globalThis.window = {
        location: { origin: 'http://localhost' },
        history: { replaceState: (state, title, url) => history.push(String(url)) },
    };
    globalThis.DOMParser = class {
        parseFromString(html) {
            return { getElementById: () => ({ innerHTML: html }) };
        }
    };
    globalThis.fetch = async (url, options) => {
        assert.equal(options.headers['X-Portal-Live-Refresh'], undefined);
        return { ok: true, text: async () => `Results: ${url}` };
    };
    const alerts = [];
    initPortalSearch((options) => { alerts.push(options); return Promise.resolve(); });

    for (const page of [2, 1]) {
        let prevented = false;
        const href = `http://localhost/notis/35?q=ujian&page=${page}`;
        const event = {
            target: new globalThis.Element(href),
            preventDefault() { prevented = true; },
        };
        listeners.click.forEach((listener) => listener(event));
        await new Promise((resolve) => setImmediate(resolve));

        assert.equal(prevented, true);
        assert.equal(results.innerHTML, `Results: ${href}`);
        assert.equal(history.at(-1), href);
        assert.equal(status.textContent, '');
    }

    listeners.click.forEach((listener) => listener({
        target: new globalThis.Element('http://localhost/notis/35?q=ujian&page=3'),
        ctrlKey: true,
        preventDefault() { assert.fail('Pintasan tab pelayar telah disekat'); },
    }));
    assert.equal(history.length, 2);
    assert.deepEqual(alerts, []);
});

test('live asset refresh waits for focus and dialog closure, and preserves filters and page', async (t) => {
    const originals = {
        document: globalThis.document,
        window: globalThis.window,
        fetch: globalThis.fetch,
        DOMParser: globalThis.DOMParser,
    };
    t.after(() => Object.assign(globalThis, originals));

    const searchInput = {};
    const status = { textContent: '' };
    const summary = { id: 'summary', textContent: '3' };
    let resultsMarkup = 'Previous results';
    let resultReplacements = 0;
    const results = {
        id: 'assetResults',
        dataset: { liveCategory: 'network', livePage: '2' },
        get innerHTML() { return resultsMarkup; },
        set innerHTML(markup) { resultsMarkup = markup; resultReplacements++; },
        contains: () => false,
        querySelector: () => null,
        addEventListener() {},
    };
    const form = {
        dataset: { resultsTarget: results.id, summaryTarget: 'summary', searchStatusTarget: 'status' },
        contains: (element) => element === searchInput,
        hasAttribute: (name) => name === 'data-live-search',
        querySelector: () => null,
        querySelectorAll: () => [],
        addEventListener() {},
    };
    const listeners = {};
    let dialogOpen = false;
    globalThis.document = {
        visibilityState: 'visible',
        activeElement: searchInput,
        querySelectorAll: (selector) => selector === '[data-auto-submit-search]' ? [form] : [],
        querySelector: (selector) => selector === 'dialog[open]' && dialogOpen ? {} : null,
        getElementById: (id) => ({ [results.id]: results, summary, status })[id],
        addEventListener: (event, handler) => { listeners[event] = handler; },
    };
    const url = 'http://localhost/aset?q=switch&status=Baik&open_disposal=ICT-1001';
    const timers = [];
    globalThis.window = {
        location: { href: url },
        setTimeout: (callback) => timers.push(callback),
        history: { replaceState: () => assert.fail('Live refresh replaced search history') },
    };
    globalThis.DOMParser = class {
        parseFromString() {
            return { getElementById: (id) => ({
                [results.id]: { innerHTML: 'Updated results' },
                summary: { textContent: '4' },
            })[id] };
        }
    };
    const requests = [];
    globalThis.fetch = async (target, options) => {
        requests.push({ url: String(target), cache: options.cache, liveRefresh: options.headers['X-Portal-Live-Refresh'] });
        return { ok: true, text: async () => '' };
    };

    const refresh = initPortalSearch(
        () => assert.fail('Live refresh interrupted the user'),
        (fragment) => { fragment.innerHTML += ' with mobile labels'; },
    );
    refresh();
    refresh();
    assert.equal(timers.length, 1);
    timers.shift()();
    assert.deepEqual(requests, []);

    document.activeElement = null;
    dialogOpen = true;
    listeners.focusout();
    timers.shift()();
    assert.deepEqual(requests, []);

    dialogOpen = false;
    listeners.close();
    timers.shift()();
    await new Promise((resolve) => setImmediate(resolve));

    assert.deepEqual(requests, [{
        url: 'http://localhost/aset?q=switch&status=Baik&category=network&page=2',
        cache: 'no-store',
        liveRefresh: '1',
    }]);
    assert.equal(results.innerHTML, 'Updated results');
    assert.equal(summary.textContent, '4');
    assert.equal(status.textContent, '');

    resultsMarkup += ' with mobile labels';
    refresh();
    timers.shift()();
    await new Promise((resolve) => setImmediate(resolve));
    assert.equal(resultReplacements, 1);
});

test('notis dan notifikasi mengemas kini aria-expanded serta memulihkan fokus melalui Escape', (t) => {
    const originals = { document: globalThis.document, Node: globalThis.Node };
    t.after(() => Object.assign(globalThis, originals));

    const events = {};
    globalThis.Node = class {
        hidden = true;
        setAttribute(name, value) { this[name] = value; }
        addEventListener(name, callback) { this[name] = callback; }
        contains(node) { return node === this; }
        focus() { this.focused = true; }
    };
    const nodes = Object.fromEntries(
        ['notifToggle', 'notifPanel', 'noticeToggle', 'noticePanel'].map((id) => [id, new Node()]),
    );
    globalThis.document = {
        body: { dataset: {} },
        getElementById: (id) => nodes[id],
        addEventListener: (name, callback) => { events[name] = callback; },
    };

    initPortalNotifications();
    nodes.notifToggle.click();
    nodes.noticeToggle.click();
    assert.equal(nodes.notifPanel.hidden, true);
    assert.equal(nodes.notifToggle['aria-expanded'], 'false');
    assert.equal(nodes.noticeToggle['aria-expanded'], 'true');

    events.keydown({ key: 'Escape', target: nodes.noticePanel, preventDefault() {} });
    assert.equal(nodes.noticePanel.hidden, true);
    assert.equal(nodes.noticeToggle['aria-expanded'], 'false');
    assert.equal(nodes.noticeToggle.focused, true);
});

test('panel notis dan notifikasi mengekalkan fokus semasa lencana dikemas kini', async (t) => {
    const originals = { document: globalThis.document, fetch: globalThis.fetch };
    t.after(() => Object.assign(globalThis, originals));

    const createControl = () => {
        const listeners = {};
        return {
            hidden: true,
            setAttribute() {},
            addEventListener(name, callback) { listeners[name] = callback; },
            click() { listeners.click(); },
            leave(relatedTarget) { listeners.focusout({ relatedTarget }); },
        };
    };
    const createPanel = (initialMarkup) => {
        const panel = createControl();
        panel.item = {};
        panel.replacements = 0;
        panel.contains = (item) => item === panel.item;
        panel.querySelector = () => null;
        let markup = initialMarkup;
        Object.defineProperty(panel, 'innerHTML', {
            get: () => markup,
            set: (value) => {
                markup = value;
                panel.replacements++;
                panel.item = {};
            },
        });
        return panel;
    };
    const nodes = {
        notifToggle: createControl(),
        noticeToggle: createControl(),
        notifPanel: createPanel('Notifikasi asal'),
        noticePanel: createPanel('Notis asal'),
        notifBadge: {},
        noticeBadge: {},
    };
    globalThis.document = {
        body: { dataset: { notificationFeedUrl: '/notifikasi/semasa' } },
        activeElement: null,
        getElementById: (id) => nodes[id],
        querySelectorAll: () => [],
        addEventListener() {},
    };
    let completeRequest;
    globalThis.fetch = () => new Promise((resolve) => { completeRequest = resolve; });
    const respond = async (data) => {
        completeRequest({ ok: true, json: async () => data });
        await new Promise((resolve) => setImmediate(resolve));
    };

    initPortalNotifications();
    nodes.notifToggle.click();
    const focusedNotification = nodes.notifPanel.item;
    document.activeElement = focusedNotification;
    await respond({ jumlahNotification: 2, jumlahNotice: 3, html: 'Notifikasi baharu', htmlNotice: 'Notis baharu' });

    assert.equal(nodes.notifBadge.textContent, 2);
    assert.equal(nodes.noticeBadge.textContent, 3);
    assert.equal(nodes.notifPanel.item, focusedNotification);
    assert.equal(nodes.notifPanel.innerHTML, 'Notifikasi asal');
    assert.equal(nodes.noticePanel.innerHTML, 'Notis baharu');

    nodes.notifPanel.leave(focusedNotification);
    assert.equal(nodes.notifPanel.replacements, 0);
    nodes.notifPanel.leave(nodes.notifToggle);
    assert.equal(nodes.notifPanel.innerHTML, 'Notifikasi baharu');

    nodes.noticeToggle.click();
    const focusedNotice = nodes.noticePanel.item;
    document.activeElement = focusedNotice;
    await respond({ jumlahNotification: 2, jumlahNotice: 4, html: 'Notifikasi baharu', htmlNotice: 'Notis terkini' });
    assert.equal(nodes.notifPanel.replacements, 1);
    assert.equal(nodes.noticePanel.item, focusedNotice);
    assert.equal(nodes.noticeBadge.textContent, 4);
    nodes.noticeToggle.click();
    assert.equal(nodes.noticePanel.innerHTML, 'Notis terkini');
});

test('API notifikasi mengekalkan data terakhir semasa gagal dan memulihkannya apabila berjaya', async (t) => {
    const originals = { document: globalThis.document, fetch: globalThis.fetch, window: globalThis.window };
    t.after(() => Object.assign(globalThis, originals));
    t.mock.method(console, 'error', () => {});

    const createControl = () => ({
        hidden: true,
        setAttribute() {},
        addEventListener(name, listener) { this[name] = listener; },
    });
    const createPanel = (html) => ({
        ...createControl(),
        contains: () => false,
        items: { innerHTML: html },
        querySelector() { return this.items; },
    });
    const nodes = {
        notifToggle: createControl(),
        noticeToggle: createControl(),
        notifPanel: createPanel('Aduan asal'),
        noticePanel: createPanel('Notis asal'),
        notifBadge: { textContent: 3 },
        noticeBadge: { textContent: 1 },
    };
    const statusMessages = [{ textContent: '' }, { textContent: '' }];
    const requests = [];
    let stoppedPolling = 0;
    globalThis.document = {
        body: { dataset: { notificationFeedUrl: '/notifikasi/semasa' } },
        getElementById: (id) => nodes[id],
        querySelectorAll: () => statusMessages,
        addEventListener() {},
    };
    globalThis.window = { clearInterval: () => { stoppedPolling++; } };
    globalThis.fetch = (url, { signal }) => new Promise((resolve, reject) => {
        requests.push({ url, signal, resolve, reject });
    });
    const flush = () => new Promise((resolve) => setImmediate(resolve));
    const messages = () => statusMessages.map((status) => status.textContent);

    initPortalNotifications();
    nodes.notifToggle.click();
    assert.equal(requests[0].url, '/notifikasi/semasa');
    requests[0].reject(new TypeError('Failed to fetch'));
    await flush();

    assert.equal(nodes.notifBadge.textContent, 3);
    assert.equal(nodes.noticeBadge.textContent, 1);
    assert.equal(nodes.notifPanel.items.innerHTML, 'Aduan asal');
    assert.equal(nodes.noticePanel.items.innerHTML, 'Notis asal');
    const warning = 'Kiraan sementara. Kemas kini tergendala.';
    assert.deepEqual(messages(), [warning, warning]);

    nodes.noticeToggle.click();
    requests[1].resolve({ ok: true, json: async () => ({
        jumlahNotification: 4, jumlahNotice: 2, html: 'Aduan baharu', htmlNotice: 'Notis baharu',
    }) });
    await flush();
    assert.deepEqual(messages(), ['', '']);
    assert.equal(nodes.notifBadge.textContent, 4);
    assert.equal(nodes.noticeBadge.textContent, 2);
    assert.equal(nodes.notifPanel.items.innerHTML, 'Aduan baharu');
    assert.equal(nodes.noticePanel.items.innerHTML, 'Notis baharu');

    nodes.notifToggle.click();
    nodes.noticeToggle.click();
    assert.equal(requests[2].signal.aborted, true);
    requests[2].reject(new TypeError('Permintaan lama gagal'));
    await flush();
    assert.deepEqual(messages(), ['', '']);
    requests[3].resolve({ ok: false, status: 503 });
    await flush();
    assert.deepEqual(messages(), [warning, warning]);

    nodes.notifToggle.click();
    requests[4].resolve({ ok: false, status: 401 });
    await flush();
    assert.equal(stoppedPolling, 1);
    assert.deepEqual(messages(), ['', '']);
    assert.equal(nodes.notifBadge.textContent, 4);
    nodes.noticeToggle.click();
    assert.equal(requests.length, 5);
});

test('page jump input cancels pending navigation when value becomes invalid', async (t) => {
    const originals = {
        document: globalThis.document,
        window: globalThis.window,
        HTMLInputElement: globalThis.HTMLInputElement,
        Element: globalThis.Element,
    };
    t.after(() => Object.assign(globalThis, originals));
    t.mock.method(console, 'error', () => {});

    const listeners = {};
    const toggle = {
        setAttribute() {},
        focus() { this.focused = true; },
    };
    globalThis.document = {
        querySelectorAll: () => [],
        querySelector: () => toggle,
        addEventListener: (name, callback) => { (listeners[name] ??= []).push(callback); },
    };
    const navigations = [];
    globalThis.window = {
        location: {
            origin: 'http://localhost',
            assign: (url) => navigations.push(String(url)),
        },
        setTimeout,
        clearTimeout,
    };
    globalThis.Element = class {};
    globalThis.HTMLInputElement = class extends Element {
        matches(selector) { return selector === '[data-pagination-jump] input[name="page"]'; }
        closest() { return this.form; }
    };

    initPortalSearch(() => Promise.resolve());

    const form = {
        isConnected: true,
        hidden: false,
        id: 'page-jump',
        dataset: { pageUrl: '/notis/35?q=ujian&page=1', pageName: 'page' },
        closest: () => null,
    };
    const pageInput = new globalThis.HTMLInputElement();
    Object.assign(pageInput, { form, min: '1', max: '5', value: '2' });
    listeners.input.forEach((listener) => listener({ target: pageInput }));

    pageInput.value = '';
    listeners.input.forEach((listener) => listener({ target: pageInput }));
    await new Promise((resolve) => setTimeout(resolve, 360));

    assert.deepEqual(navigations, []);

    pageInput.value = '3';
    listeners.input.forEach((listener) => listener({ target: pageInput }));
    listeners.keydown.forEach((listener) => listener({ key: 'Escape', target: pageInput, preventDefault() {} }));
    await new Promise((resolve) => setTimeout(resolve, 360));
    assert.equal(form.hidden, true);
    assert.equal(toggle.focused, true);
    assert.deepEqual(navigations, []);
});

test('notice heading total is updated from async search response', async (t) => {
    const originals = {
        document: globalThis.document,
        window: globalThis.window,
        fetch: globalThis.fetch,
        FormData: globalThis.FormData,
        DOMParser: globalThis.DOMParser,
    };
    t.after(() => Object.assign(globalThis, originals));
    t.mock.method(console, 'error', () => {});

    const listeners = {};
    const heading = { id: 'noticeListHeading', textContent: 'Senarai notis (16)' };
    const results = { id: 'noticeResults', innerHTML: '' };
    const status = { textContent: '' };
    const searchInput = {
        value: '',
        addEventListener() {},
    };
    const form = {
        action: 'http://localhost/notis/35',
        dataset: {
            searchStatusTarget: 'noticeSearchStatus',
            resultsTarget: 'noticeResults',
            summaryTarget: 'noticeListHeading',
        },
        querySelector: (selector) => selector === '[data-auto-submit-query]' ? searchInput : null,
        querySelectorAll: () => [],
        addEventListener: (name, callback) => { listeners[name] = callback; },
    };
    globalThis.document = {
        querySelectorAll: (selector) => selector === '[data-auto-submit-search]' ? [form] : [],
        getElementById: (id) => (
            id === 'noticeSearchStatus' ? status :
            id === 'noticeResults' ? results :
            id === 'noticeListHeading' ? heading :
            null
        ),
        addEventListener() {},
    };
    globalThis.window = {
        location: { origin: 'http://localhost' },
        clearTimeout() {},
        history: { replaceState() {} },
    };
    globalThis.FormData = class { forEach() {} };
    globalThis.DOMParser = class {
        parseFromString(html) {
            return {
                getElementById(id) {
                    if (id === 'noticeResults') {
                        return { innerHTML: `<div>${html}</div>` };
                    }
                    if (id === 'noticeListHeading') {
                        return { textContent: 'Senarai notis (3)' };
                    }
                    return null;
                },
            };
        }
    };
    globalThis.fetch = async () => ({ ok: true, text: async () => 'updated' });

    initPortalSearch(() => Promise.resolve());
    listeners.submit({ preventDefault() {} });
    await new Promise((resolve) => setImmediate(resolve));

    assert.equal(heading.textContent, 'Senarai notis (3)');
});

// Data alternatif carta masih dibuka jika carta tidak dapat dimuatkan.
test('chart failure sends its contextual message and exposes alternative data', (t) => {
    const originalDocument = globalThis.document;
    const originalChart = globalThis.Chart;
    t.after(() => {
        globalThis.document = originalDocument;
        if (originalChart === undefined) {
            delete globalThis.Chart;
        } else {
            globalThis.Chart = originalChart;
        }
    });
    t.mock.method(console, 'error', () => {});
    delete globalThis.Chart;
    const elements = {
        assetComplaintChartContainer: { hidden: false },
        assetComplaintChartError: { hidden: true, textContent: 'Carta gagal. Data tersedia.' },
        assetComplaintData: { open: false },
    };
    globalThis.document = {
        querySelector: (selector) => selector.includes('"asset-main"') ? { textContent: '[]' } : null,
        getElementById: (id) => elements[id],
    };
    const alerts = [];

    initReportStaticCharts((element) => alerts.push(element));

    assert.deepEqual(alerts, [elements.assetComplaintChartError]);
    assert.equal(elements.assetComplaintChartContainer.hidden, true);
    assert.equal(elements.assetComplaintChartError.hidden, true);
    assert.equal(elements.assetComplaintData.open, true);
});

test('asset statistics switch between three distinct polar charts and software license status', (t) => {
    const originals = { document: globalThis.document, Chart: globalThis.Chart };
    t.after(() => Object.assign(globalThis, originals));

    const statusLabels = ['Baik', 'Bermasalah', 'Dalam Penyelenggaraan', 'Dalam Gantian', 'Dilupuskan'];
    const statusData = (counts) => statusLabels.map((label, index) => ({ label, jumlah: counts[index] }));
    const data = {
        assetInventoryStatus: statusData([3, 2, 1, 4, 5]),
        'assetInventoryStatus-network': statusData([1, 0, 0, 0, 1]),
        'assetInventoryStatus-server': statusData([0, 0, 7, 0, 0]),
    };
    const makePanel = (id, chartId) => {
        const chartData = { dataset: { reportInventoryChart: chartId }, textContent: JSON.stringify(data[chartId]) };
        return { id, querySelector: (selector) => selector === 'canvas' ? { id: `${chartId}Chart` } : chartData };
    };
    const mainPanel = makePanel('reportMainAssetStatus', 'assetInventoryStatus');
    const networkPanel = makePanel('reportNetworkAssetStatus', 'assetInventoryStatus-network');
    const serverPanel = makePanel('reportServerAssetStatus', 'assetInventoryStatus-server');
    const licensePanel = { id: 'reportLicenseStatus', querySelector: () => null };
    const panels = Object.fromEntries([mainPanel, networkPanel, serverPanel, licensePanel].map((panel) => [panel.id, panel]));
    const changeHandlers = [];
    const select = {
        value: 'reportMainAssetStatus',
        options: Object.keys(panels).map((value) => ({ value })),
        addEventListener(name, callback) { changeHandlers.push(callback); },
    };
    const switcher = { hidden: true, querySelector: () => select };
    const inventory = { querySelector: () => select };
    globalThis.document = {
        querySelector(selector) {
            if (selector === '[data-asset-status-switch]') {
                return switcher;
            }
            return selector === '[data-asset-inventory]' ? inventory : null;
        },
        getElementById: (id) => panels[id] ?? { id },
    };
    const charts = new Map();
    let resizeCount = 0;
    globalThis.Chart = class {
        static defaults = {};

        static getChart(canvas) {
            return charts.has(canvas.id) ? { resize: () => { resizeCount++; } } : undefined;
        }

        constructor(canvas, config) {
            charts.set(canvas.id, config);
        }
    };

    initAssetStatusSwitch();
    initReportStaticCharts((error) => assert.fail(error));
    assert.equal(switcher.hidden, false);
    assert.equal(mainPanel.hidden, false);
    assert.equal(charts.size, 1);
    for (const panel of [networkPanel, serverPanel, licensePanel, mainPanel]) {
        select.value = panel.id;
        changeHandlers.forEach((handler) => handler());
        assert.deepEqual(Object.values(panels).filter((item) => !item.hidden), [panel]);
    }
    assert.equal(charts.size, 3);
    assert.equal(resizeCount, 1);
    const mainChart = charts.get('assetInventoryStatusChart');
    assert.equal(mainChart.type, 'polarArea');
    assert.deepEqual(mainChart.data.labels, statusLabels);
    assert.deepEqual(mainChart.data.datasets[0].data, [3, 2, 1, 4, 5]);

    const networkChart = charts.get('assetInventoryStatus-networkChart');
    assert.equal(networkChart.type, 'polarArea');
    assert.deepEqual(networkChart.data.labels, ['Baik', 'Dilupuskan']);
    assert.deepEqual(networkChart.data.datasets[0], { data: [1, 1], backgroundColor: ['#257456', '#68778b'] });
    assert.equal(networkChart.options.scales.r.max, undefined);

    const serverChart = charts.get('assetInventoryStatus-serverChart');
    assert.equal(serverChart.type, 'polarArea');
    assert.deepEqual(serverChart.data.labels, ['Dalam Penyelenggaraan']);
    assert.deepEqual(serverChart.data.datasets[0], { data: [7], backgroundColor: ['#326caa'] });
    assert.equal(serverChart.options.scales.r.max, 7);
});

test('portal header stays expanded when a collapse is reversed and respects reduced motion', (t) => {
    const originals = { document: globalThis.document, window: globalThis.window };
    t.after(() => Object.assign(globalThis, originals));

    const reducedMotion = { matches: false };
    const attributes = { 'aria-controls': 'portalHeaderContent', 'aria-expanded': 'true' };
    const classes = new Set();
    const animations = [];
    let animatedHeight;
    const toggle = {
        hidden: true,
        getAttribute: (name) => attributes[name],
        setAttribute: (name, value) => { attributes[name] = value; },
        addEventListener(name, callback) { this.click = callback; },
        focus() { document.activeElement = this; },
    };
    const notification = {};
    const header = { hidden: false, contains: (element) => element === notification };
    const container = {
        querySelector: () => toggle,
        getBoundingClientRect: () => ({ height: animatedHeight ?? (header.hidden ? 52 : 122) }),
        classList: { add: (name) => classes.add(name), remove: (name) => classes.delete(name) },
        animate() {
            const animation = {
                cancel() {
                    this.canceled = true;
                    animatedHeight = undefined;
                },
            };
            animations.push(animation);
            return animation;
        },
    };
    globalThis.document = {
        activeElement: notification,
        querySelector: () => container,
        getElementById: () => header,
    };
    globalThis.window = { matchMedia: () => reducedMotion };

    initPortalHeader();
    assert.equal(toggle.hidden, false);
    toggle.click();
    assert.equal(attributes['aria-expanded'], 'false');
    assert.equal(header.inert, true);
    assert.equal(document.activeElement, toggle);

    animatedHeight = 90;
    toggle.click();
    animations[0].onfinish();
    animations[1].onfinish();
    assert.equal(animations[0].canceled, true);
    assert.equal(attributes['aria-expanded'], 'true');
    assert.equal(header.hidden, false);
    assert.equal(header.inert, false);

    reducedMotion.matches = true;
    toggle.click();
    assert.equal(header.hidden, true);
    assert.equal(attributes['aria-label'], 'Buka header');
    assert.equal(classes.has('is-animating'), false);
    assert.equal(animations.length, 2);
});

test('report tab selection updates the URL and preserves existing filters', (t) => {
    const originals = { document: globalThis.document, window: globalThis.window };
    t.after(() => Object.assign(globalThis, originals));

    const makeButton = (target) => ({
        attributes: { 'aria-controls': target },
        getAttribute(name) { return this.attributes[name]; },
        setAttribute(name, value) { this.attributes[name] = value; },
        addEventListener(name, callback) { this.click = callback; },
    });
    const reportButton = makeButton('reportSection');
    const analysisButton = makeButton('analysisSection');
    const report = {
        hidden: false,
        querySelector: (selector) => selector === '[data-report-generator]' ? {} : null,
    };
    const analysis = { hidden: true };
    const container = { hidden: true, querySelectorAll: () => [reportButton, analysisButton] };
    globalThis.document = {
        querySelector: (selector) => selector === '.report-switch-container' ? container : null,
        getElementById: (id) => id === 'reportSection' ? report : analysis,
    };
    globalThis.window = {
        location: { href: 'http://localhost/report?year=2025' },
        history: {
            state: null,
            replaceState(state, title, url) { globalThis.window.location.href = url; },
        },
    };

    let sectionChanges = 0;
    initReportSectionSwitch(() => {}, () => { sectionChanges++; });
    analysisButton.click();
    assert.equal(report.hidden, true);
    assert.equal(analysis.hidden, false);
    assert.equal(analysisButton.attributes['aria-pressed'], 'true');
    assert.equal(globalThis.window.location.href, 'http://localhost/report?year=2025&section=analisis');
    analysisButton.click();
    assert.equal(sectionChanges, 1);

    reportButton.click();
    assert.equal(report.hidden, false);
    assert.equal(analysis.hidden, true);
    assert.equal(globalThis.window.location.href, 'http://localhost/report?year=2025&section=laporan');
    assert.equal(sectionChanges, 2);
});

test('report loads the chart library once, after the page and only for analysis', async (t) => {
    const originals = { document: globalThis.document, window: globalThis.window };
    t.after(() => Object.assign(globalThis, originals));

    const makeTab = (id) => ({
        getAttribute: () => id,
        setAttribute() {},
        addEventListener(name, callback) { this[name] = callback; },
    });
    const reportTab = makeTab('reportSection');
    const analysisTab = makeTab('analysisSection');
    const report = { hidden: false, querySelector: () => ({}) };
    const attributes = new Map();
    const analysis = {
        hidden: true,
        querySelector: () => null,
        setAttribute: (name, value) => attributes.set(name, value),
        removeAttribute: (name) => attributes.delete(name),
    };
    const tabs = { querySelectorAll: () => [reportTab, analysisTab] };
    const library = { attributes: [{ name: 'src', value: '/chart.umd.min.js' }] };
    const elements = { reportSection: report, analysisSection: analysis, reportChartLibrary: {
        content: { querySelector: () => library },
    } };
    const scripts = [];
    globalThis.document = {
        readyState: 'loading',
        querySelector: (selector) => selector === '.report-switch-container' ? tabs : null,
        getElementById: (id) => elements[id],
        createElement: () => ({
            setAttribute(name, value) { this[name] = value; },
            addEventListener(name, callback) { this[name] = callback; },
        }),
        head: { append: (script) => scripts.push(script) },
    };
    globalThis.window = {
        location: { href: 'http://localhost/report' },
        history: { replaceState() {} },
        addEventListener(name, callback) { this[name] = callback; },
        setTimeout: () => 1,
        clearTimeout() {},
    };

    initReportAnalysis(() => Promise.resolve(), () => {});
    assert.equal(window.load, undefined);
    analysisTab.click();
    assert.equal(attributes.get('aria-busy'), 'true');
    assert.equal(scripts.length, 0);
    window.load();
    assert.deepEqual(scripts.map((script) => script.src), ['/chart.umd.min.js']);

    reportTab.click();
    scripts[0].load();
    await Promise.resolve();
    analysisTab.click();
    await Promise.resolve();
    assert.equal(attributes.has('aria-busy'), false);
    assert.equal(scripts.length, 1);
});

test('analysis data loads on demand, retries after failure and survives a tab switch', async (t) => {
    const originals = { document: globalThis.document, window: globalThis.window, fetch: globalThis.fetch, DOMParser: globalThis.DOMParser };
    t.after(() => Object.assign(globalThis, originals));
    t.mock.method(console, 'error', () => {});

    const makeTab = (id) => ({
        getAttribute: () => id,
        setAttribute() {},
        addEventListener(event, callback) { this[event] = callback; },
    });
    const reportTab = makeTab('reportSection');
    const analysisTab = makeTab('analysisSection');
    const retry = makeTab('retry');
    const report = { hidden: false, querySelector: () => ({}) };
    const status = {};
    const content = { id: 'monthlyComplaintPanel' };
    const attributes = new Map();
    let loadedContent;
    const analysis = {
        id: 'analysisSection',
        hidden: true,
        querySelector(selector) {
            if (loadedContent) {
                return null;
            }
            return selector === '[data-report-analysis-retry]' ? retry : status;
        },
        setAttribute: (name, value) => attributes.set(name, value),
        removeAttribute: (name) => attributes.delete(name),
        replaceChildren(...children) { loadedContent = children; },
    };
    const tabs = { querySelectorAll: () => [reportTab, analysisTab] };
    globalThis.document = {
        querySelector: (selector) => selector === '.report-switch-container' ? tabs : null,
        getElementById: (id) => ({ reportSection: report, analysisSection: analysis })[id],
    };
    globalThis.window = {
        location: { href: 'http://localhost/laporan-analisis?year=2025' },
        history: { replaceState(state, title, url) { window.location.href = url; } },
        setTimeout: () => 1,
        clearTimeout() {},
    };
    globalThis.DOMParser = class {
        parseFromString() {
            return { getElementById: (id) => id === 'analysisSection' ? { childNodes: [content] } : null };
        }
    };
    const requests = [];
    globalThis.fetch = (url, options) => new Promise((resolve) => requests.push({ url, options, resolve }));
    const settle = () => new Promise((resolve) => setImmediate(resolve));

    initReportAnalysis(() => Promise.resolve(), () => {});
    assert.equal(requests.length, 0);

    analysisTab.click();
    analysisTab.click();
    assert.equal(requests.length, 1);
    assert.equal(requests[0].url.search, '?year=2025&section=analisis');
    assert.equal(requests[0].options.headers['X-Report-Fragment'], 'analysisSection');
    assert.equal(attributes.get('aria-busy'), 'true');
    requests[0].resolve({ ok: false, status: 503 });
    await settle();
    assert.match(status.textContent, /Sila cuba lagi/);
    assert.equal(retry.hidden, false);
    assert.equal(attributes.has('aria-busy'), false);

    retry.click();
    reportTab.click();
    requests[1].resolve({ ok: true, text: async () => '<section id="analysisSection">Data</section>' });
    await settle();
    assert.equal(analysis.hidden, true);
    assert.equal(report.hidden, false);
    assert.deepEqual(loadedContent, [content]);

    analysisTab.click();
    await settle();
    assert.equal(requests.length, 2);
    assert.equal(analysis.hidden, false);
    assert.equal(attributes.has('aria-busy'), false);
});

test('report filter changes replace the generator and retain scroll', async (t) => {
    const originals = {
        document: globalThis.document,
        window: globalThis.window,
        fetch: globalThis.fetch,
        DOMParser: globalThis.DOMParser,
        HTMLSelectElement: globalThis.HTMLSelectElement,
    };
    t.after(() => Object.assign(globalThis, originals));

    const events = {};
    const content = {
        scrollTop: 240,
        addEventListener: (name, callback) => { events[name] = callback; },
        querySelectorAll: () => [],
    };
    const submitButton = { disabled: false };
    const replacement = { querySelectorAll: () => [] };
    let replacedPanel;
    const panel = {
        setAttribute() {},
        removeAttribute() {},
        querySelector: () => submitButton,
        replaceWith(updatedPanel) {
            replacedPanel = updatedPanel;
            content.scrollTop = 0;
        },
    };
    const elements = {
        reportFilterStatus: { textContent: '' },
        reportFilterError: {},
        reportFilterRetry: { addEventListener() {} },
        reportGenerator: panel,
    };
    globalThis.document = {
        querySelector: () => content,
        querySelectorAll: () => [],
        getElementById: (id) => elements[id],
    };
    globalThis.window = {
        location: { href: 'http://localhost/report?reports_page=2&complaint_id=24' },
        history: { replaceState() {} },
        clearTimeout() {},
        setTimeout() {},
    };
    globalThis.HTMLSelectElement = class {};
    globalThis.DOMParser = class {
        parseFromString() {
            return { getElementById: () => replacement };
        }
    };
    const pending = [];
    globalThis.fetch = (url, options) => new Promise((resolve) => {
        pending.push({ url: new URL(url), options, resolve });
    });
    const selects = [
        ['form_type', 'KEW.PA-10'],
        ['asset_id', 'PC2'],
        ['complaint_id', '24'],
    ].map(([name, value]) => Object.assign(new HTMLSelectElement(), { name, value }));
    const form = {
        dataset: { reportFragment: 'reportGenerator', reportResetPage: 'reports_page' },
        elements: Object.fromEntries(selects.map((select) => [select.name, select])),
        querySelectorAll: () => selects,
    };
    const [formType, asset, complaint] = selects;
    selects.forEach((select) => { select.form = form; });

    const { refreshStatus } = initReportFilters(() => Promise.resolve(), () => {});
    events.change({ target: asset });

    assert.equal(pending[0].options.headers['X-Report-Fragment'], 'reportGenerator');
    assert.deepEqual(Object.fromEntries(pending[0].url.searchParams), {
        section: 'laporan', form_type: 'KEW.PA-10', asset_id: 'PC2',
    });
    assert.equal(complaint.disabled, true);
    assert.equal(submitButton.disabled, true);

    formType.value = 'KEW.PA-10(Kosong)';
    events.change({ target: formType });

    assert.equal(pending[0].options.signal.aborted, true);
    assert.deepEqual(Object.fromEntries(pending[1].url.searchParams), {
        section: 'laporan', form_type: 'KEW.PA-10(Kosong)',
    });
    pending[1].resolve({ ok: true, text: async () => 'updated' });
    await new Promise((resolve) => setImmediate(resolve));

    assert.equal(replacedPanel, replacement);
    assert.equal(content.scrollTop, 240);
    assert.equal(elements.reportFilterStatus.textContent, 'Selesai.');

    globalThis.window.location.href = 'http://localhost/report?section=analisis';
    refreshStatus();
    assert.equal(elements.reportFilterStatus.hidden, true);

    globalThis.window.location.href = 'http://localhost/report?section=laporan';
    refreshStatus();
    events.change({ target: formType });
    assert.equal(elements.reportFilterStatus.hidden, false);

    globalThis.window.location.href = 'http://localhost/report?section=analisis';
    refreshStatus();
    assert.equal(elements.reportFilterStatus.hidden, true);
    pending[2].resolve({ ok: true, text: async () => 'updated after section switch' });
    await new Promise((resolve) => setImmediate(resolve));
    assert.equal(elements.reportFilterStatus.hidden, true);
    assert.equal(elements.reportFilterStatus.textContent, '');
});

test('report list preserves scroll, filters and draft when paginating, sorting or retrying', async (t) => {
    const originals = {
        document: globalThis.document,
        window: globalThis.window,
        fetch: globalThis.fetch,
        CSS: globalThis.CSS,
        DOMParser: globalThis.DOMParser,
        HTMLSelectElement: globalThis.HTMLSelectElement,
        HTMLFormElement: globalThis.HTMLFormElement,
        HTMLInputElement: globalThis.HTMLInputElement,
    };
    t.after(() => Object.assign(globalThis, originals));
    t.mock.method(console, 'error', () => {});

    const events = {};
    const portalEvents = {};
    const retry = { addEventListener: (name, callback) => { events.retry = callback; } };
    const content = {
        scrollTop: 440,
        querySelectorAll: () => [],
        addEventListener: (name, callback) => { events[name] = callback; },
    };
    const focusCalls = [];
    const paginationControl = { focus: (options) => focusCalls.push(options) };
    const makePanel = () => {
        const draft = {
            name: { value: '' }, form_type: { value: 'KEW.PA-10' },
            asset_id: { value: 'PC2' }, complaint_id: { value: '24' },
        };
        return {
            draft,
            setAttribute() {},
            removeAttribute() {},
            querySelectorAll: () => [],
            querySelector: (selector) => ({
                '.report-submit': { elements: draft },
                '[data-pagination-toggle]': paginationControl,
            })[selector],
            replaceWith(updated) { panel = updated; content.scrollTop = 0; },
        };
    };
    let panel = makePanel();
    panel.draft.name.value = 'Draf laporan';
    const elements = { reportFilterStatus: {}, reportFilterError: { textContent: 'Sila cuba lagi.' }, reportFilterRetry: retry };
    globalThis.document = {
        querySelector: () => content,
        querySelectorAll: () => [],
        getElementById: (id) => id === 'reportGenerator' ? panel : elements[id],
        addEventListener: (name, callback) => { portalEvents[name] = callback; },
    };
    const initialUrl = 'http://localhost/laporan-analisis?sort=desc&per_page=25&asset_id=PC2&complaint_id=24&asset_search=PC2&asset_page=2';
    const timers = new Map();
    let timerId = 0;
    const fullNavigations = [];
    globalThis.window = {
        location: { href: initialUrl, origin: 'http://localhost', assign: (url) => fullNavigations.push(url) },
        history: { replaceState: (state, title, url) => { window.location.href = new URL(url, initialUrl).href; } },
        clearTimeout: (id) => timers.delete(id),
        setTimeout(callback) { timers.set(++timerId, callback); return timerId; },
    };
    globalThis.CSS = { escape: (value) => value };
    globalThis.HTMLSelectElement = class {};
    globalThis.HTMLFormElement = class {
        matches(selector) { return selector === '[data-pagination-jump]'; }
        closest() { return null; }
        querySelector() { return this.input; }
        dispatchEvent(event) {
            Object.defineProperty(event, 'target', { value: this });
            events[event.type](event);
            return !event.defaultPrevented;
        }
    };
    globalThis.HTMLInputElement = class {
        matches(selector) { return selector === '[data-pagination-jump] input[name="page"]'; }
        reportValidity() { return true; }
    };
    globalThis.DOMParser = class { parseFromString() { return { getElementById: makePanel }; } };
    const responses = [true, false, true, true, true, false, true, true];
    const requests = [];
    globalThis.fetch = async (url, options) => {
        requests.push({ params: Object.fromEntries(url.searchParams), options });
        return { ok: responses.shift(), status: 503, text: async () => 'updated' };
    };
    const alerts = [];
    initPortalSearch(() => Promise.resolve());
    initReportFilters((options) => { alerts.push(options); return Promise.resolve(); }, () => {});
    const clickPage = (page, ctrlKey = false) => {
        const link = {
            href: `${initialUrl}&reports_page=${page}`,
            getAttribute: () => 'Halaman seterusnya',
            closest: (selector) => selector === '#reportGenerator .record-pagination-nav a.record-pagination-control[href]' ? link : null,
        };
        document.activeElement = link;
        let prevented = false;
        events.click({ target: link, ctrlKey, preventDefault() { prevented = true; } });
        return prevented;
    };
    const settle = () => new Promise((resolve) => setImmediate(resolve));

    assert.equal(clickPage(2, true), false);
    assert.equal(requests.length, 0);
    assert.equal(clickPage(2), true);
    await settle();
    assert.deepEqual(requests[0].params, {
        sort: 'desc', per_page: '25', asset_id: 'PC2', complaint_id: '24', section: 'laporan', reports_page: '2',
    });
    assert.equal(requests[0].options.headers['X-Report-Fragment'], 'reportGenerator');
    assert.equal(content.scrollTop, 440);
    assert.equal(panel.draft.name.value, 'Draf laporan');
    assert.deepEqual(focusCalls, [{ preventScroll: true }]);
    assert.equal(new URL(window.location.href).searchParams.get('reports_page'), '2');

    assert.equal(clickPage(1), true);
    await settle();
    assert.equal(alerts.length, 1);
    assert.equal(new URL(window.location.href).searchParams.get('reports_page'), '2');
    assert.equal(retry.hidden, false);

    events.retry();
    await settle();
    assert.equal(requests[2].params.reports_page, '1');
    assert.equal(new URL(window.location.href).searchParams.get('reports_page'), '1');
    assert.equal(content.scrollTop, 440);

    const jumpForm = Object.assign(new HTMLFormElement(), {
        id: 'report-page-jump-form', isConnected: true, hidden: false,
        dataset: { pageUrl: window.location.href, pageName: 'reports_page' },
    });
    const pageInput = Object.assign(new HTMLInputElement(), { form: jumpForm, min: '1', max: '3', value: '3' });
    jumpForm.input = pageInput;
    document.activeElement = pageInput;
    content.scrollTop = 315;
    portalEvents.input({ target: pageInput });
    timers.get(jumpForm.dataset.pageSearchTimer)();
    portalEvents.submit({ target: jumpForm, preventDefault() {} });
    await settle();

    assert.equal(requests.length, 4);
    assert.equal(requests[3].params.reports_page, '3');
    assert.equal(requests[3].params.sort, 'desc');
    assert.equal(requests[3].params.per_page, '25');
    assert.equal(new URL(window.location.href).searchParams.get('reports_page'), '3');
    assert.equal(panel.draft.name.value, 'Draf laporan');
    assert.equal(content.scrollTop, 315);
    assert.deepEqual(focusCalls.at(-1), { preventScroll: true });

    pageInput.value = '2';
    portalEvents.input({ target: pageInput });
    let prevented = false;
    portalEvents.submit({ target: jumpForm, preventDefault() { prevented = true; } });
    await settle();

    assert.equal(prevented, true);
    assert.equal(timers.has(jumpForm.dataset.pageSearchTimer), false);
    assert.equal(requests.length, 5);
    assert.equal(requests[4].params.reports_page, '2');
    assert.equal(new URL(window.location.href).searchParams.get('reports_page'), '2');
    assert.equal(content.scrollTop, 315);
    assert.deepEqual(fullNavigations, []);

    jumpForm.id = 'report-unit-page-jump-form';
    jumpForm.dataset = { pageUrl: '/laporan-analisis?section=analisis', pageName: 'unit_page' };
    portalEvents.submit({ target: jumpForm, preventDefault() {} });

    assert.equal(requests.length, 5);
    assert.equal(fullNavigations[0].searchParams.get('unit_page'), '2');

    const clickSort = (query) => {
        const link = {
            href: `http://localhost/laporan-analisis?${query}`,
            dataset: { reportSortColumn: 'name' },
            hasAttribute: () => false,
            closest: (selector) => selector === '#reportGenerator a[data-report-sort-column][href]' ? link : null,
        };
        document.activeElement = link;
        events.click({ target: link, preventDefault() {} });
    };

    clickSort('sort_by=name&sort=asc');
    await settle();
    assert.equal(requests[5].params.sort_by, 'name');
    assert.equal(requests[5].params.reports_page, undefined);
    assert.equal(new URL(window.location.href).searchParams.get('reports_page'), '2');
    assert.equal(new URL(window.location.href).searchParams.get('sort'), 'desc');
    assert.equal(retry.hidden, false);

    events.retry();
    await settle();
    const sortedUrl = new URL(window.location.href);
    assert.equal(sortedUrl.searchParams.get('sort_by'), 'name');
    assert.equal(sortedUrl.searchParams.get('sort'), 'asc');
    assert.equal(sortedUrl.searchParams.has('reports_page'), false);
    assert.equal(requests[6].params.asset_id, 'PC2');
    assert.equal(requests[6].params.per_page, '25');
    assert.equal(panel.draft.name.value, 'Draf laporan');
    assert.equal(content.scrollTop, 315);

    clickSort('section=laporan');
    await settle();
    const resetUrl = new URL(window.location.href);
    assert.equal(resetUrl.searchParams.has('sort_by'), false);
    assert.equal(resetUrl.searchParams.has('sort'), false);
    assert.equal(panel.draft.name.value, 'Draf laporan');
});

test('report filter preserves the current tab when its response arrives after a tab switch', async (t) => {
    const originals = {
        document: globalThis.document,
        window: globalThis.window,
        fetch: globalThis.fetch,
        DOMParser: globalThis.DOMParser,
        HTMLSelectElement: globalThis.HTMLSelectElement,
    };
    t.after(() => Object.assign(globalThis, originals));

    const events = {};
    const panel = { setAttribute() {}, removeAttribute() {}, replaceWith() {} };
    const content = {
        scrollTop: 0,
        addEventListener: (name, callback) => { events[name] = callback; },
        querySelectorAll: () => [],
    };
    const elements = {
        reportFilterStatus: { textContent: '' },
        reportFilterError: {},
        reportFilterRetry: { addEventListener() {} },
        panel,
    };
    globalThis.document = {
        querySelector: () => content,
        querySelectorAll: () => [],
        getElementById: (id) => elements[id],
    };
    globalThis.window = {
        location: { href: 'http://localhost/report?section=laporan&unit_page=2' },
        history: {
            state: null,
            replaceState(state, title, url) {
                globalThis.window.location.href = new URL(url, globalThis.window.location.href).href;
            },
        },
        clearTimeout() {},
        setTimeout() {},
    };
    globalThis.HTMLSelectElement = class {};
    globalThis.DOMParser = class {
        parseFromString() {
            return { getElementById: () => ({ querySelectorAll: () => [] }) };
        }
    };
    let finishRequest;
    let requestedUrl;
    globalThis.fetch = (url) => {
        requestedUrl = url.toString();
        return new Promise((resolve) => { finishRequest = resolve; });
    };
    const filter = new globalThis.HTMLSelectElement();
    filter.name = 'year';
    filter.value = '2025';
    filter.form = { dataset: { reportFragment: 'panel' }, querySelectorAll: () => [filter] };

    initReportFilters(() => Promise.resolve(), () => {});
    globalThis.window.location.href = 'http://localhost/report?section=analisis';
    events.change({ target: filter });
    assert.equal(requestedUrl, 'http://localhost/report?section=analisis&unit_page=2&year=2025');
    globalThis.window.location.href = 'http://localhost/report?section=laporan';
    finishRequest({ ok: true, text: async () => 'updated' });
    await new Promise((resolve) => setImmediate(resolve));

    assert.equal(globalThis.window.location.href, 'http://localhost/report?section=laporan&unit_page=2&year=2025');

    filter.name = 'unit_year';
    filter.form.dataset.reportResetPage = 'unit_page';
    events.change({ target: filter });
    assert.equal(requestedUrl, 'http://localhost/report?section=analisis&year=2025&unit_year=2025');
    finishRequest({ ok: true, text: async () => 'units updated' });
    await new Promise((resolve) => setImmediate(resolve));
});

test('filtered chart failure sends one alert and preserves alternative data', (t) => {
    const originalDocument = globalThis.document;
    const originalWindow = globalThis.window;
    const originalChart = globalThis.Chart;
    t.after(() => {
        globalThis.document = originalDocument;
        globalThis.window = originalWindow;
        if (originalChart === undefined) {
            delete globalThis.Chart;
        } else {
            globalThis.Chart = originalChart;
        }
    });
    t.mock.method(console, 'error', () => {});
    delete globalThis.Chart;
    const chartError = { hidden: true, textContent: 'Graf tidak dapat dimuatkan.' };
    const details = { open: false };
    const container = { hidden: false };
    const elements = {
        reportFilterStatus: {},
        reportFilterError: {},
        reportFilterRetry: { addEventListener() {} },
        monthlyComplaintChart: {},
        monthlyComplaintChartContainer: container,
        monthlyComplaintChartError: chartError,
        monthlyComplaintData: details,
    };
    globalThis.document = {
        querySelector: () => ({
            addEventListener() {},
            querySelectorAll: () => [{ dataset: { reportFilterChart: 'monthly' } }],
        }),
        getElementById: (id) => elements[id],
    };
    globalThis.window = { location: { href: 'http://localhost/report' } };
    const alerts = [];

    initReportFilters(() => Promise.resolve(), (element) => alerts.push(element));

    assert.deepEqual(alerts, [chartError]);
    assert.equal(chartError.hidden, true);
    assert.equal(container.hidden, true);
    assert.equal(details.open, true);
});

test('report filter offers retry for connection failures and login for an expired session', async (t) => {
    const originals = {
        document: globalThis.document,
        window: globalThis.window,
        fetch: globalThis.fetch,
        HTMLSelectElement: globalThis.HTMLSelectElement,
    };
    t.after(() => Object.assign(globalThis, originals));
    t.mock.method(console, 'error', () => {});

    const events = {};
    const content = {
        addEventListener: (name, callback) => { events[name] = callback; },
        querySelectorAll: () => [],
    };
    const status = { hidden: true, textContent: '' };
    const error = { hidden: true, textContent: 'Penapis tidak dapat dikemas kini. Sila cuba lagi.' };
    const retry = {
        hidden: true,
        addEventListener: (name, callback) => { events.retry = callback; },
    };
    const panel = { setAttribute() {}, removeAttribute() {}, querySelector: () => null };
    const expired = { hidden: true };
    const elements = {
        reportFilterStatus: status,
        reportFilterError: error,
        reportFilterRetry: retry,
        reportSessionExpired: expired,
        reportGenerator: panel,
        panel,
    };
    globalThis.document = {
        querySelector: () => content,
        querySelectorAll: () => [],
        getElementById: (id) => elements[id],
    };
    globalThis.window = {
        location: { href: 'http://localhost/report?section=analisis' },
        clearTimeout() {},
    };
    globalThis.HTMLSelectElement = class {};
    let requests = 0;
    globalThis.fetch = async () => { requests++; throw new Error('network error'); };
    let closeAlert;
    const alerts = [];
    const { refreshStatus } = initReportFilters((options) => {
        alerts.push(options);
        return new Promise((resolve) => { closeAlert = resolve; });
    }, () => {});
    const filter = new globalThis.HTMLSelectElement();
    filter.form = { dataset: { reportFragment: 'panel' }, querySelectorAll: () => [] };

    events.change({ target: filter });
    await new Promise((resolve) => setImmediate(resolve));
    assert.equal(alerts[0].text, error.textContent);
    assert.equal(error.hidden, true);
    assert.equal(retry.hidden, false);
    closeAlert();
    await Promise.resolve();
    assert.equal(error.hidden, true);
    events.retry();
    await new Promise((resolve) => setImmediate(resolve));
    assert.equal(requests, 2);
    assert.equal(retry.hidden, false);

    filter.form = {
        dataset: { reportFragment: 'reportGenerator' },
        elements: { form_type: { value: 'KEW.PA-10' }, asset_id: {}, complaint_id: {} },
        querySelectorAll: () => [],
    };
    window.location.href = 'http://localhost/report?section=laporan';
    refreshStatus();
    globalThis.fetch = async () => ({ ok: false, status: 401 });
    events.change({ target: filter });
    await new Promise((resolve) => setImmediate(resolve));
    assert.equal(expired.hidden, false);
    assert.equal(retry.hidden, true);
    assert.equal(alerts.length, 2);

    const pending = [];
    globalThis.fetch = (url) => new Promise((resolve) => pending.push({ url, resolve }));
    const analysisFilter = new globalThis.HTMLSelectElement();
    analysisFilter.form = { dataset: { reportFragment: 'panel' }, querySelectorAll: () => [] };

    events.change({ target: filter });
    window.location.href = 'http://localhost/report?section=analisis';
    refreshStatus();
    events.change({ target: analysisFilter });
    pending[0].resolve({ ok: false, status: 503 });
    await new Promise((resolve) => setImmediate(resolve));
    assert.equal(alerts.length, 2);
    assert.equal(error.hidden, true);
    assert.equal(retry.hidden, true);

    window.location.href = 'http://localhost/report?section=laporan';
    refreshStatus();
    assert.equal(error.hidden, false);
    assert.equal(retry.hidden, false);
    events.retry();
    assert.equal(error.hidden, true);
    assert.equal(retry.hidden, true);

    assert.equal(pending[1].url.searchParams.get('section'), 'analisis');
    assert.equal(pending[2].url.searchParams.get('section'), 'laporan');
    pending[1].resolve({ ok: false, status: 401 });
    pending[2].resolve({ ok: false, status: 401 });
    await new Promise((resolve) => setImmediate(resolve));
});
