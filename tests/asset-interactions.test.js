import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { runInNewContext } from 'node:vm';
import { createAssetDialogLoader, initAssetComplaintOptionLabels, initAssetInteractions, initAssetSubmitLoading, initAssetYearPicker, restoreAssetListPosition, showAssetActionFeedback, showAssetFeedback } from '../resources/js/asset-interactions.js';
import { initPortalSearch } from '../resources/js/portal-search.js';
import { initAssetLicenseRenewal, syncAssetEditExpiration } from '../resources/js/asset-license-form.js';
import { canEditAssetComplaint } from '../resources/js/asset-edit-dialog.js';
import { setEditAssetSubUnit } from '../resources/js/asset-form-fields.js';
import { syncComplaintStatusLabels, syncComplaintStatusOptions, syncMaintenanceRequirements, syncMaintenanceStatusOptions } from '../resources/js/asset-maintenance-form.js';
import { populateMaintenanceRecordOptions } from '../resources/js/asset-maintenance-record-options.js';
import { loadAssetComplaintOptions } from '../resources/js/asset-complaint-options.js';

function setupAssetDialogLoader(t) {
    const originals = {
        fetch: globalThis.fetch,
        DOMParser: globalThis.DOMParser,
        HTMLDialogElement: globalThis.HTMLDialogElement,
    };
    const requests = [];
    globalThis.HTMLDialogElement = class {
        constructor(id) { this.id = id; }
    };
    globalThis.DOMParser = class {
        parseFromString(text) {
            return { getElementById: (id) => text === id ? new HTMLDialogElement(id) : null };
        }
    };
    globalThis.fetch = (url, options) => new Promise((resolve, reject) => {
        const request = { url, ...options, resolve, reject };
        requests.push(request);
        options.signal.addEventListener('abort', () => reject(new DOMException('Aborted', 'AbortError')), { once: true });
    });
    const loader = createAssetDialogLoader();
    t.after(() => {
        loader.discard();
        Object.assign(globalThis, originals);
    });

    return { loader, requests };
}

function finishAssetDialogRequest(request, dialogId) {
    request.resolve({ ok: true, redirected: false, text: async () => dialogId });
}

test('dialog aset menggunakan permintaan latar yang masih berjalan selepas klik', async (t) => {
    const { loader, requests } = setupAssetDialogLoader(t);
    const row = { dataset: { detailUrl: '/asset/1', detailDialog: 'asset-1' }, isConnected: true };

    loader.prefetch(row);
    const result = loader.load(row, new AbortController().signal);
    assert.equal(requests.length, 1);
    assert.equal(requests[0].headers['X-Asset-Dialog'], 'inventory');
    assert.equal(requests[0].headers['X-Asset-Deferred-Options'], '1');
    finishAssetDialogRequest(requests[0], 'asset-1');

    assert.equal((await result).id, 'asset-1');
});

test('dialog aset yang selesai dimuat dibuka tanpa permintaan kedua', async (t) => {
    const { loader, requests } = setupAssetDialogLoader(t);
    const row = { dataset: { detailUrl: '/asset/1', detailDialog: 'asset-1' }, isConnected: true };

    loader.prefetch(row);
    finishAssetDialogRequest(requests[0], 'asset-1');
    await new Promise((resolve) => setImmediate(resolve));
    const dialog = await loader.load(row, new AbortController().signal);

    assert.equal(dialog.id, 'asset-1');
    assert.equal(requests.length, 1);
});

test('dialog aset yang dimuat terlalu awal diminta semula', async (t) => {
    const { loader, requests } = setupAssetDialogLoader(t);
    const row = { dataset: { detailUrl: '/asset/1', detailDialog: 'asset-1' }, isConnected: true };
    let time = 1000;
    t.mock.method(Date, 'now', () => time);

    loader.prefetch(row);
    finishAssetDialogRequest(requests[0], 'asset-1');
    await new Promise((resolve) => setImmediate(resolve));
    time += 5001;
    const result = loader.load(row, new AbortController().signal);
    assert.equal(requests.length, 2);
    finishAssetDialogRequest(requests[1], 'asset-1');

    assert.equal((await result).id, 'asset-1');
});

test('pemuatan awal dibatalkan apabila tempoh simpanannya tamat', async (t) => {
    t.mock.timers.enable({ apis: ['setTimeout'] });
    const { loader, requests } = setupAssetDialogLoader(t);
    const row = { dataset: { detailUrl: '/asset/1', detailDialog: 'asset-1' }, isConnected: true };

    loader.prefetch(row);
    t.mock.timers.tick(5000);

    assert.equal(requests[0].signal.aborted, true);
});

test('dialog aset membatalkan pemuatan awal apabila baris bertukar atau dikeluarkan', async (t) => {
    const { loader, requests } = setupAssetDialogLoader(t);
    const first = { dataset: { detailUrl: '/asset/1', detailDialog: 'asset-1' }, isConnected: true };
    const second = { dataset: { detailUrl: '/asset/2', detailDialog: 'asset-2' }, isConnected: true };

    loader.prefetch(first);
    loader.prefetch(second);
    assert.equal(requests[0].signal.aborted, true);
    second.isConnected = false;
    loader.discardDisconnected();
    assert.equal(requests[1].signal.aborted, true);
    await new Promise((resolve) => setImmediate(resolve));
});

test('dialog aset mencuba semula apabila pemuatan awal gagal', async (t) => {
    const { loader, requests } = setupAssetDialogLoader(t);
    const errors = [];
    t.mock.method(console, 'error', (...args) => errors.push(args));
    const row = { dataset: { detailUrl: '/asset/1', detailDialog: 'asset-1' }, isConnected: true };

    loader.prefetch(row);
    requests[0].reject(new Error('Rangkaian gagal'));
    await new Promise((resolve) => setImmediate(resolve));
    const result = loader.load(row, new AbortController().signal);
    await new Promise((resolve) => setImmediate(resolve));
    assert.equal(requests.length, 2);
    finishAssetDialogRequest(requests[1], 'asset-1');

    assert.equal((await result).id, 'asset-1');
    assert.equal(errors.length, 1);
});

test('dialog aset tidak meneruskan permintaan selepas klik dibatalkan', async (t) => {
    const { loader, requests } = setupAssetDialogLoader(t);
    const row = { dataset: { detailUrl: '/asset/1', detailDialog: 'asset-1' }, isConnected: true };
    const request = new AbortController();

    loader.prefetch(row);
    const result = loader.load(row, request.signal);
    request.abort();

    await assert.rejects(result, { name: 'AbortError' });
    assert.equal(requests[0].signal.aborted, true);
    assert.equal(requests.length, 1);
});

test('dropdown aduan kekal terkunci jika carian gagal dan diisi selepas cuba lagi', async (t) => {
    const original = { document: globalThis.document, Option: globalThis.Option, fetch: globalThis.fetch };
    t.after(() => Object.assign(globalThis, original));

    const classes = [];
    const items = [];
    const status = { hidden: false, attributes: {}, setAttribute(name, value) {
        this.attributes[name] = value;
    }, removeAttribute(name) {
        delete this.attributes[name];
    }, 
  };
    let retryClick;
    const retry = { hidden: true, addEventListener: (name, listener) => { retryClick = listener; } };
    const select = {
        disabled: true,
        isConnected: true,
        append: (fragment) => items.push(...fragment.items),
        removeAttribute: t.mock.fn(),
    };
    const dialog = {
        open: true,
        querySelector: (selector) => ({
            '[data-asset-deferred-options]': select,
            '[data-asset-options-status]': status,
            '[data-asset-options-retry]': retry,
        })[selector],
    };
    globalThis.document = {
        createDocumentFragment: () => ({ items: [], append(option) { this.items.push(option); } }),
    };
    globalThis.Option = class {
        constructor(text, value) {
            this.text = text;
            this.value = value;
            this.classList = { add: (name) => classes.push(name) };
            this.dataset = {};
        }
    };
    const url = '/aset?open_asset=ICT-1001';
    let attempts = 0;
    globalThis.fetch = async (requestedUrl, { headers }) => {
        assert.equal(requestedUrl, url);
        assert.equal(headers['X-Asset-Dialog'], 'inventory-complaint-options');
        assert.equal(status.attributes['aria-busy'], 'true');
        attempts++;
        return attempts === 1 ? { ok: false, status: 503 } : {
            ok: true,
            json: async () => [
                { c_ID: 20, c_title: 'Monitor <Ujian>', m_status: 'Baru' },
                { c_ID: 1, c_title: 'Pencetak', m_status: 'Selesai' },
            ],
        };
    };

    await loadAssetComplaintOptions(dialog, url);
    assert.equal(select.disabled, true);
    assert.equal(retry.hidden, false);
    assert.equal(status.textContent, 'Kod aduan tidak dapat dimuatkan.');
    assert.equal(status.attributes['aria-busy'], undefined);

    await retryClick();
    assert.equal(select.disabled, false);
    assert.equal(status.hidden, true);
    assert.equal(status.attributes['aria-busy'], undefined);
    assert.deepEqual(items.map(({ text, value }) => [text, value]), [
        ['AD-0020 — Monitor <Ujian>', 20],
        ['AD-0001 — Pencetak', 1],
    ]);
    assert.deepEqual(classes, ['complaint-code-open']);
    assert.equal(items[0].dataset.mobileComplaintLabel, 'AD-0020 · Belum selesai — Monitor <Ujian>');
    assert.equal(select.removeAttribute.mock.calls[0].arguments[0], 'data-asset-deferred-options');
});

test('pilihan rekod penyelenggaraan mengekalkan maklumat aduan dan keadaan kosong', (t) => {
    const originalDocument = globalThis.document;
    const originalOption = globalThis.Option;
    const fields = {
        editMaintenanceHint: {},
        editMaintenanceRecordField: {},
        editSelectedComplaintCode: {},
    };
    globalThis.document = { getElementById: (id) => fields[id] };
    globalThis.Option = class {
        constructor(text, value) {
            this.text = text;
            this.value = String(value);
            this.dataset = new Proxy({}, {
                set(target, key, value) { target[key] = String(value); return true; },
            });
        }
    };
    t.after(() => {
        if (originalDocument === undefined) delete globalThis.document;
        else globalThis.document = originalDocument;
        if (originalOption === undefined) delete globalThis.Option;
        else globalThis.Option = originalOption;
    });

    const select = {
        options: [],
        replaceChildren(option) { this.options = [option]; },
        add(option) { this.options.push(option); },
    };
    const button = {
        dataset: {
            complaintFilter: '12',
            maintenanceRecords: JSON.stringify([{
                c_ID: 12, m_ID: 4, c_title: 'Skrin', m_cost: 0,
                estimated_m_cost: null, m_status: 'Akan dijadualkan', scheduled_date: '2026-11-02',
            }]),
        },
    };
    const result = populateMaintenanceRecordOptions(button, select);
    assert.equal(result.selectedComplaint.m_ID, 4);
    assert.equal(select.options[1].text, 'AD-0012 — Skrin');
    assert.equal(select.options[1].dataset.maintenanceCost, '0');
    assert.equal(select.options[1].dataset.estimatedMaintenanceCost, '');
    assert.equal(select.options[1].dataset.scheduledDate, '2026-11-02');
    assert.equal(fields.editSelectedComplaintCode.textContent, 'Kod aduan: AD-0012 — Skrin');
    assert.equal(fields.editMaintenanceRecordField.hidden, true);

    button.dataset.complaintFilter = 'all';
    button.dataset.maintenanceRecords = '[]';
    populateMaintenanceRecordOptions(button, select);
    assert.equal(select.disabled, true);
    assert.equal(select.options.length, 1);
    assert.equal(fields.editMaintenanceRecordField.hidden, false);
    assert.equal(fields.editSelectedComplaintCode.hidden, true);
    assert.equal(fields.editMaintenanceHint.textContent, 'Tiada kod aduan untuk aset ini.');
});

test('pilihan status aduan mengikut peringkat dan label aset dipulihkan dalam mod umum', () => {
    const options = ['Baru', 'Akan dijadualkan', 'Dalam Proses Penyelenggaraan', 'Dalam Proses Gantian', 'Selesai', 'Dilupuskan']
        .map((value) => ({ value }));
    syncComplaintStatusOptions({ options }, 'Akan dijadualkan');
    assert.deepEqual(options.filter(({ disabled }) => !disabled).map(({ value }) => value), [
        'Akan dijadualkan', 'Dalam Proses Penyelenggaraan', 'Selesai',
    ]);
    assert.ok(options.filter(({ disabled }) => disabled).every(({ hidden }) => hidden));

    const makeStatusField = () => ({ options: [{ value: 'Bermasalah', textContent: 'Bermasalah', dataset: {} }] });
    const assetStatus = makeStatusField();
    const hardwareStatus = makeStatusField();
    syncComplaintStatusLabels({ value: 'network' }, assetStatus, hardwareStatus, 'Akan dijadualkan', true);
    assert.equal(assetStatus.options[0].textContent, 'Bermasalah');
    assert.equal(hardwareStatus.options[0].textContent, 'Akan dijadualkan');
    syncComplaintStatusLabels({ value: 'network' }, assetStatus, hardwareStatus, 'Akan dijadualkan', false);
    assert.equal(hardwareStatus.options[0].textContent, 'Bermasalah');
});
import { initAssetCreateForm } from '../resources/js/asset-create-form.js';

test('borang Tambah Aset memulihkan dialog dan menyesuaikan medan mengikut kategori', (t) => {
    const fields = new Map();
    const field = (id) => {
        if (!fields.has(id)) {
            const listeners = [];
            fields.set(id, {
                value: '',
                addEventListener: (_type, callback) => listeners.push(callback),
                change() { listeners.forEach((callback) => callback()); },
                showModal() { this.open = true; },
            });
        }
        return fields.get(id);
    };
    const originalDocument = globalThis.document;
    globalThis.document = { getElementById: field };
    t.after(() => {
        if (originalDocument === undefined) {
            delete globalThis.document;
        } else {
            globalThis.document = originalDocument;
        }
    });

    const category = field('asset_category');
    category.value = 'Hardware_Accessories';
    initAssetCreateForm('asset_create');
    assert.equal(field('assetCreateDialog').open, true);
    assert.equal(field('brand').required, true);
    assert.equal(field('date_received').required, true);

    category.value = 'network';
    category.change();
    assert.equal(field('hardware_type').required, true);
    assert.equal(field('asset_type').disabled, true);

    category.value = 'server';
    category.change();
    assert.equal(field('server_OS').required, true);
    assert.equal(field('brand').disabled, true);

    category.value = 'license';
    category.change();
    assert.equal(field('expiration_date').required, true);
    assert.equal(field('tarikh_pasang').required, true);
    assert.equal(field('date_received').disabled, true);
});

function setupAssetSubmitLoading() {
    const listeners = {};
    initAssetSubmitLoading({
        addEventListener(name, callback, capture = false) {
            listeners[capture ? 'captureSubmit' : name] = callback;
        },
        setTimeout() {},
        clearTimeout() {},
    });

    const attributes = new Map();
    const button = {
        textContent: 'Simpan Kemaskini',
        matches: (selector) => selector === 'button[data-asset-submit]',
        setAttribute: (name, value) => attributes.set(name, value),
        removeAttribute: (name) => attributes.delete(name),
    };
    const form = {
        tagName: 'FORM',
        method: 'post',
        querySelector: () => button,
    };
    const dispatch = ({ target = form, submitter = button, cancelBeforeWindow = false } = {}) => {
        const event = {
            target,
            submitter,
            defaultPrevented: false,
            propagationStopped: false,
            preventDefault() { this.defaultPrevented = true; },
            stopPropagation() { this.propagationStopped = true; },
        };

        listeners.captureSubmit(event);
        if (!event.propagationStopped) {
            if (cancelBeforeWindow) {
                event.preventDefault();
            }
            listeners.submit(event);
        }

        return event;
    };

    return { attributes, button, dispatch, form, restore: listeners.pageshow };
}

test('spinner aset bermula selepas pengesahan dan menyokong requestSubmit tanpa butang', () => {
    const { attributes, button, dispatch } = setupAssetSubmitLoading();

    dispatch({ cancelBeforeWindow: true });
    assert.equal(button.textContent, 'Simpan Kemaskini');
    assert.equal(attributes.has('aria-busy'), false);

    const confirmed = dispatch({ submitter: null });
    assert.equal(confirmed.defaultPrevented, false);
    assert.equal(attributes.get('aria-busy'), 'true');
    assert.equal(button.textContent, 'Sedang diproses…');
});

test('spinner aset menyekat penghantaran berulang dan memulihkan butang selepas kembali', () => {
    const { attributes, button, dispatch, restore } = setupAssetSubmitLoading();
    dispatch();

    const duplicate = dispatch();
    assert.equal(duplicate.defaultPrevented, true);
    assert.equal(duplicate.propagationStopped, true);
    assert.equal(attributes.get('aria-disabled'), 'true');

    restore({ persisted: false });
    assert.equal(attributes.get('aria-busy'), 'true');

    restore({ persisted: true });
    assert.equal(button.textContent, 'Simpan Kemaskini');
    assert.equal(attributes.size, 0);
    assert.equal(dispatch().defaultPrevented, false);
});

test('spinner aset mengecualikan borang GET dan butang tanpa tanda simpan', () => {
    const { attributes, button, dispatch, form } = setupAssetSubmitLoading();

    dispatch({ target: { ...form, method: 'get' } });
    dispatch({ submitter: { matches: () => false } });

    assert.equal(button.textContent, 'Simpan Kemaskini');
    assert.equal(attributes.size, 0);
});

test('asset scroll compares equivalent list options without crossing pages or filters', () => {
    for (const [saved, current, expected] of [
        ['?category=Hardware_Accessories&q=QA&status=all&sort=asc&per_page=10&page=1', '?q=QA', 480],
        ['?q=QA&sort=desc', '?q=QA', 0],
        ['?page=2&status=Baik&sort=asc', '?status=Baik&page=2', 480],
        ['?category=network&sort=asc&per_page=25&q=QA', '?q=QA&per_page=25&category=network', 480],
        ['?page=2&per_page=25', '?per_page=25', 0],
        ['?status=Baik&sort=asc', '?sort=asc', 0],
        ['?complaint_id[QA-01]=1', '?complaint_id[QA-01]=2', 0],
        ['?category=network&sort=desc', '?category=network', 0],
    ]) {
        const panel = { scrollTop: 0 };
        const scrollCalls = [];
        const removedKeys = [];
        const browser = {
            location: new URL('/aset' + current, 'http://localhost'),
            scrollTo: (...args) => scrollCalls.push(args),
            sessionStorage: {
                getItem: () => JSON.stringify({ url: '/aset' + saved, panelY: 480, y: 240, savedAt: Date.now() }),
                removeItem: (key) => removedKeys.push(key),
            },
        };

        restoreAssetListPosition(browser, panel, 'qa');

        assert.equal(panel.scrollTop, expected, saved + ' → ' + current);
        assert.deepEqual(scrollCalls, expected ? [[0, 240]] : []);
        assert.deepEqual(removedKeys, ['qa']);
    }
});

test('dropdown tahun aset mengikuti pilihan yang ditambah dan dibuang', (t) => {
    const globals = { document: globalThis.document, MutationObserver: globalThis.MutationObserver };
    t.after(() => Object.assign(globalThis, globals));
    class Element {
        children = [];
        dataset = {};
        listeners = {};
        attributes = {};
        addEventListener(name, callback) { (this.listeners[name] ??= []).push(callback); }
        dispatchEvent(event) { (this.listeners[event.type] ?? []).forEach((callback) => callback(event)); }
        append(...elements) { this.children.push(...elements); }
        replaceChildren(...elements) { this.children = elements; }
        setAttribute(name, value) { this.attributes[name] = value; }
        focus() {}
        contains() { return false; }
    }
    let observeChanges;
    globalThis.document = { createElement: () => new Element(), addEventListener() {} };
    globalThis.MutationObserver = class {
        constructor(callback) { observeChanges = callback; }
        observe() {}
    };
    const year = new Element();
    year.value = '2024';
    year.after = (picker) => { year.picker = picker; };
    Object.defineProperty(year, 'selectedIndex', { get() { return this.options.findIndex((option) => option.value === this.value); } });
    const setOptions = (values) => {
        year.options = values.map(([value, textContent]) => ({
            value, textContent, get selected() { return year.value === value; },
        }));
    };
    setOptions([['all', 'Semua tahun'], ['2024', '2024 (1)'], ['2025', '2025 (2)']]);
    let changes = 0;
    year.addEventListener('change', () => { changes++; });
    initAssetYearPicker(year);
    const [heading, list] = year.picker.children;

    year.value = 'all';
    setOptions([['all', 'Semua tahun'], ['2025', '2025 (2)'], ['2026', '2026 (1)']]);
    observeChanges();
    assert.equal(heading.textContent, 'Semua tahun');
    assert.deepEqual(list.children.map((button) => button.textContent), ['Semua tahun', '2025 (2)', '2026 (1)']);
    assert.deepEqual(list.children.map((button) => button.attributes['aria-pressed']), ['true', 'false', 'false']);

    list.children[2].dispatchEvent(new Event('click'));
    assert.equal(year.value, '2026');
    assert.equal(heading.textContent, '2026 (1)');
    assert.equal(changes, 1);
});

for (const outcome of ['valid-page', 'still-out-of-range', 'new-search']) {
    test(`kemas kini langsung Aset pulih dari halaman kosong: ${outcome}`, async (t) => {
        const originals = { document: globalThis.document, window: globalThis.window, fetch: globalThis.fetch, DOMParser: globalThis.DOMParser, FormData: globalThis.FormData };
        t.after(() => Object.assign(globalThis, originals));
        const origin = 'http://localhost';
        const requests = [];
        const navigations = [];
        const events = {};
        let startRefresh;
        const list = {
            id: 'assetResults',
            innerHTML: 'Senarai asal',
            dataset: { liveCategory: 'Hardware_Accessories', livePage: '2' },
            addEventListener() {},
            contains: () => false,
            querySelector: () => null,
        };
        const form = {
            action: '/aset',
            dataset: {},
            hasAttribute: (name) => name === 'data-live-search',
            contains: () => false,
            querySelector: () => null,
            querySelectorAll: () => [],
            addEventListener(name, callback) { events[name] = callback; },
        };
        globalThis.document = {
            visibilityState: 'visible',
            activeElement: null,
            querySelector: () => null,
            querySelectorAll: (selector) => selector === '[data-auto-submit-search]' ? [form] : [],
            getElementById: () => list,
            addEventListener() {},
        };
        globalThis.window = {
            location: new URL('/aset?status=Baik&page=2&q=QA', origin),
            history: { replaceState: (_, __, url) => navigations.push(new URL(url)) },
            setTimeout(callback) { startRefresh = callback; return 1; },
            clearTimeout() {},
        };
        globalThis.FormData = class {
            forEach(callback) {
                callback('Bermasalah', 'status');
                callback('QA', 'q');
            }
        };
        globalThis.DOMParser = class {
            parseFromString(content) {
                const fragment = JSON.parse(content);
                return { getElementById: () => fragment };
            }
        };
        globalThis.fetch = (url, options) => new Promise((resolve) => {
            requests.push({
                url: new URL(url),
                options,
                respond(page, lastPage, innerHTML) {
                    resolve({ ok: true, text: async () => JSON.stringify({
                        dataset: { livePage: String(page), liveLastPage: String(lastPage) },
                        innerHTML,
                    }) });
                },
            });
        });
        const settle = () => new Promise((resolve) => setImmediate(resolve));
        const refresh = initPortalSearch(() => assert.fail('Kemas kini latar tidak boleh membuka alert'));

        refresh();
        startRefresh();
        requests[0].respond(2, 1, 'Halaman kosong');
        await settle();

        assert.equal(requests.length, 2);
        assert.equal(requests[1].url.searchParams.get('page'), '1');
        assert.equal(requests[1].url.searchParams.get('status'), 'Baik');
        assert.equal(requests[1].url.searchParams.get('q'), 'QA');
        assert.equal(requests[1].options.headers['X-Portal-Live-Refresh'], '1');
        assert.equal(list.innerHTML, 'Senarai asal');
        assert.deepEqual(navigations, []);

        if (outcome === 'new-search') {
            events.submit({ preventDefault() {} });
            assert.equal(requests[1].options.signal.aborted, true);
            requests[1].respond(1, 1, 'Senarai lama');
            requests[2].respond(1, 1, 'Carian baharu');
            await settle();
            assert.equal(list.innerHTML, 'Carian baharu');
            assert.equal(navigations.length, 1);
            assert.equal(navigations[0].searchParams.get('status'), 'Bermasalah');
            return;
        }

        if (outcome === 'still-out-of-range') {
            requests[1].respond(2, 1, 'Halaman masih kosong');
            await settle();
            assert.equal(requests.length, 2);
            assert.equal(list.innerHTML, 'Senarai asal');
            assert.deepEqual(navigations, []);
            return;
        }

        requests[1].respond(1, 1, 'Halaman pertama');
        await settle();
        assert.equal(requests.length, 2);
        assert.equal(list.innerHTML, 'Halaman pertama');
        assert.equal(list.dataset.livePage, '1');
        assert.equal(navigations.length, 1);
        assert.equal(navigations[0].searchParams.has('page'), false);
        assert.equal(navigations[0].searchParams.get('status'), 'Baik');
    });
}

test('label aduan belum selesai hanya muncul pada mobile dan dipulihkan selepas pilihan diganti', (t) => {
    const originals = {
        document: globalThis.document,
        window: globalThis.window,
        Element: globalThis.Element,
        MutationObserver: globalThis.MutationObserver,
    };
    t.after(() => Object.assign(globalThis, originals));

    class ComplaintOption {
        constructor(value, desktopLabel, mobileLabel) {
            this.value = value;
            this.textContent = desktopLabel;
            this.dataset = mobileLabel ? { mobileComplaintLabel: mobileLabel } : {};
        }

        matches() {
            return Boolean(this.dataset.mobileComplaintLabel);
        }

        querySelectorAll() {
            return [];
        }
    }

    const pending = new ComplaintOption('50', 'AD-0050 — Printer rosak', 'AD-0050 · Belum selesai — Printer rosak');
    const completed = new ComplaintOption('48', 'AD-0048 — Komputer');
    const general = new ComplaintOption('all', 'Umum');
    let options = [general, pending, completed];
    const results = { querySelectorAll: () => options.filter((option) => option.matches()) };
    let resize;
    let onMutation;
    const viewport = { matches: false, addEventListener: (_, callback) => { resize = callback; } };
    globalThis.document = { getElementById: () => results };
    globalThis.window = { matchMedia: () => viewport };
    globalThis.Element = ComplaintOption;
    globalThis.MutationObserver = class {
        constructor(callback) { onMutation = callback; }
        observe() {}
    };

    initAssetComplaintOptionLabels();
    assert.equal(pending.textContent, 'AD-0050 — Printer rosak');
    viewport.matches = true;
    resize();
    assert.equal(pending.textContent, 'AD-0050 · Belum selesai — Printer rosak');

    const replacement = new ComplaintOption('50', 'AD-0050 — Printer rosak', pending.dataset.mobileComplaintLabel);
    options = [general, replacement, completed];
    onMutation([{ addedNodes: [replacement, { nodeType: 3 }] }]);
    assert.equal(replacement.textContent, 'AD-0050 · Belum selesai — Printer rosak');
    assert.deepEqual(options.map((option) => option.value), ['all', '50', '48']);
    assert.equal(general.textContent, 'Umum');
    assert.equal(completed.textContent, 'AD-0048 — Komputer');

    viewport.matches = false;
    resize();
    assert.equal(replacement.textContent, 'AD-0050 — Printer rosak');
});

test('unit aset lama hanya ditawarkan semasa rekod tersebut dikemaskini', (t) => {
    const options = [{ value: '' }, { value: 'Unit Kewangan' }];
    const select = {
        options,
        querySelector: () => options.find((option) => option.dataset?.storedUnit === ''),
        add: (option) => options.push(option),
    };
    const originalOption = globalThis.Option;
    globalThis.Option = class {
        constructor(text, value) {
            this.text = text;
            this.value = value;
            this.dataset = {};
        }
        remove() { options.splice(options.indexOf(this), 1); }
    };
    t.after(() => {
        if (originalOption === undefined) delete globalThis.Option;
        else globalThis.Option = originalOption;
    });

    setEditAssetSubUnit(select, 'Unit Lama');
    assert.equal(select.value, 'Unit Lama');
    assert.deepEqual(options.map((option) => option.value), ['', 'Unit Kewangan', 'Unit Lama']);

    setEditAssetSubUnit(select, 'Unit Kewangan');
    assert.equal(select.value, 'Unit Kewangan');
    assert.deepEqual(options.map((option) => option.value), ['', 'Unit Kewangan']);
});

// Uji skrip awal yang mengawal sandaran sebelum paparan halaman pertama.
test('sandaran awal dipulihkan apabila alert tidak siap, atau dilepaskan apabila siap', () => {
    const blade = readFileSync(new URL('../resources/views/asset/index.blade.php', import.meta.url), 'utf8');
    const script = blade.match(/<script>\s*(document\.documentElement\.classList\.add\('asset-feedback-pending'\);[\s\S]*?)<\/script>/)?.[1];
    assert.ok(script);

    for (const ready of [true, false]) {
        const classes = new Set();
        let timeout;
        let cancelled = false;
        const errors = [];
        const context = {
            document: { documentElement: { classList: {
                add: (value) => classes.add(value),
                remove: (value) => classes.delete(value),
                contains: (value) => classes.has(value),
            } } },
            window: {
                setTimeout: (callback) => { timeout = callback; return 1; },
                clearTimeout: () => { cancelled = true; },
            },
            console: { error: (message) => errors.push(message) },
        };
        runInNewContext(script, context);
        assert.equal(classes.has('asset-feedback-pending'), true);

        if (ready) {
            context.releaseAssetFeedbackGuard();
            assert.equal(cancelled, true);
            assert.deepEqual(errors, []);
        } else {
            timeout();
            assert.equal(errors.length, 1);
        }
        assert.equal(classes.has('asset-feedback-pending'), false);
    }
});

test('ralat pelupusan dipaparkan di atas dialog tanpa teks pendua', async () => {
    const dialog = {};
    const fallback = {
        textContent: 'Aset tidak boleh dilupuskan selagi semua aduan belum selesai.',
        hidden: false,
    };
    const fieldError = { hidden: false };
    const document = {
        body: {},
        getElementById: (id) => id === 'assetValidationErrorFallback' ? fallback : null,
        querySelectorAll: (selector) => selector === 'dialog[open]' ? [dialog] : [fieldError],
    };
    let options;
    let closeAlert;
    const result = showAssetFeedback((alert) => {
        options = alert;
        return new Promise((resolve) => { closeAlert = resolve; });
    }, document);

    assert.equal(options.target, dialog);
    assert.equal(options.icon, 'error');
    assert.equal(options.text, fallback.textContent);
    assert.equal(fallback.hidden, true);
    assert.equal(fieldError.hidden, true);
    closeAlert();
    await result;
    assert.equal(fallback.hidden, true);
});

test('borang kemaskini ditutup sebelum mesej keputusan dipaparkan', async () => {
    for (const id of ['assetValidationErrorFallback', 'assetSessionErrorFallback', 'assetStatusUpdatedFallback']) {
        const detailDialog = { open: true };
        const editDialog = {
            open: true,
            close() { this.open = false; },
        };
        const fallback = { textContent: 'Keputusan kemaskini', hidden: false };
        const document = {
            body: {},
            getElementById: (key) => key === id ? fallback : key === 'assetEditDialog' ? editDialog : null,
            querySelectorAll: (selector) => selector === 'dialog[open]'
                ? [detailDialog, editDialog].filter((dialog) => dialog.open)
                : [],
        };

        await showAssetFeedback(async (options) => {
            assert.equal(editDialog.open, false);
            assert.equal(options.target, detailDialog);
            assert.equal(options.text, 'Keputusan kemaskini');
        }, document);

        assert.equal(editDialog.open, false);
        assert.equal(detailDialog.open, true);
    }
});

test('borang terbuka tidak ditutup jika tiada mesej keputusan', async () => {
    const editDialog = { open: true, close() { this.open = false; } };
    const document = {
        getElementById: (id) => id === 'assetEditDialog' ? editDialog : null,
        querySelectorAll: () => [],
    };

    await showAssetFeedback(() => { throw new Error('Tiada alert dijangka'); }, document);
    assert.equal(editDialog.open, true);
});

test('semua ralat validasi dipaparkan tanpa teks medan dan dipulihkan jika alert gagal', async (t) => {
    t.mock.method(console, 'error', () => {});
    const fallback = { textContent: 'Ralat pertama', hidden: false };
    const fieldErrors = [{ hidden: false }, { hidden: false }];
    const document = {
        body: {},
        getElementById: (id) => id === 'assetValidationErrorFallback' ? fallback : null,
        querySelectorAll: (selector) => selector === 'span.asset-error' ? fieldErrors : [],
    };
    let options;

    await showAssetFeedback((alert) => {
        options = alert;
        assert.equal(fallback.hidden, true);
        assert.ok(fieldErrors.every((element) => element.hidden));
        return Promise.reject(new Error('alert failed'));
    }, document, ['Ralat pertama', 'Ralat kedua']);

    assert.equal(options.text, 'Ralat pertama\nRalat kedua');
    assert.equal(fallback.hidden, false);
    assert.ok(fieldErrors.every((element) => !element.hidden));
});

test('mesej pelupusan berjaya muncul dalam dialog yang masih terbuka', async () => {
    for (const open of [true, false]) {
        const dialog = { open };
        const body = {};
        const alerts = [];
        await showAssetActionFeedback(async (options) => alerts.push(options), { body }, dialog, {
            assetSuccessMessage: 'Maklumat pelupusan aset berjaya direkodkan.',
            assetSuccessTitle: '',
        });

        assert.equal(alerts.length, 1);
        assert.equal(alerts[0].target, open ? dialog : body);
        assert.equal(dialog.open, open);
    }
});

test('penolakan padam aset dilupuskan memaparkan ikon ralat dan mesej pelayan', async () => {
    const alerts = [];
    const message = 'Aset tidak boleh dipadam kerana mempunyai rekod pelupusan.';
    await showAssetActionFeedback(async (options) => alerts.push(options), { body: {} }, null, {
        assetDeleteError: message,
        assetDeleteErrorTitle: 'Kemaskini gagal',
    });

    assert.equal(alerts.length, 1);
    assert.equal(alerts[0].icon, 'error');
    assert.equal(alerts[0].title, 'Kemaskini gagal');
    assert.equal(alerts[0].text, message);
});

test('mesej padam menunggu alert berjaya selesai dan menyemak dialog selepas itu', async () => {
    const dialog = { open: true };
    const body = {};
    const alerts = [];
    let closeFirstAlert;
    const pending = showAssetActionFeedback((options) => {
        alerts.push(options);
        return options.icon === 'success'
            ? new Promise((resolve) => { closeFirstAlert = resolve; })
            : Promise.resolve();
    }, { body }, dialog, { assetSuccessMessage: 'Disimpan', assetDeleteError: 'Padam gagal' });

    assert.deepEqual(alerts.map(({ icon, target }) => [icon, target]), [['success', dialog]]);
    dialog.open = false;
    closeFirstAlert();
    await pending;
    assert.deepEqual(alerts.map(({ icon, target }) => [icon, target]), [['success', dialog], ['error', body]]);
});

function setupForm({ category = 'Hardware_Accessories', status = 'Dilupuskan', originalStatus = 'Baik', mode = 'general', completion = '' } = {}) {
    const statusName = category === 'network' ? 'hardware_status' : 'asset_status';
    const statusControl = { value: status, disabled: false };
    const elements = {
        editAssetCategory: { value: category },
        editAssetStatus: category === 'network' ? { disabled: true } : statusControl,
        editHardwareStatus: category === 'network' ? statusControl : { disabled: true },
        editSelectedComplaintStatus: { value: completion, disabled: !completion },
        editPreserveAssetStatus: { disabled: true },
    };
    const form = {
        dataset: {
            editMode: mode,
            disposalUrl: '/aset/ICT-1/pelupusan',
            originalGeneralValues: JSON.stringify([[statusName, originalStatus]]),
        },
        statusControl,
        entries: [[statusName, status]],
        closest: () => ({ close: () => { form.editDialogClosed = true; } }),
        addEventListener(name, listener) {
            this.listener = listener;
        },
        requestSubmit() {
            this.submissions++;
            const event = { preventDefault() { throw new Error('Pengesahan diminta semula'); } };
            this.listener(event);
        },
        submissions: 0,
        requested: [],
        editDialogClosed: false,
        disposalDialogOpened: false,
    };
    const disposalDialog = { showModal: () => { form.disposalDialogOpened = true; } };
    globalThis.window = {
        addEventListener() {},
        fetch: async (url, options) => {
            form.requested.push([url, options.headers['X-Asset-Dialog']]);
            return { ok: true, text: async () => '<dialog id="assetDisposalDialog"></dialog>' };
        },
    };
    elements.assetEditForm = form;
    globalThis.document = {
        getElementById: (id) => elements[id],
        createElement: () => ({ content: { querySelector: () => disposalDialog } }),
        body: { classList: { contains: (name) => name === 'asset-page', add() {} }, append() {} },
        addEventListener() {},
    };
    globalThis.FormData = class {
        constructor(target) {
            this.target = target;
        }

        entries() {
            return this.target.entries[Symbol.iterator]();
        }
    };

    return form;
}

test('kemaskini umum hanya mengekalkan status apabila status asal tidak diubah', async () => {
    for (const category of ['Hardware_Accessories', 'network', 'server']) {
        for (const statusChanged of [false, true]) {
            const form = setupForm({
                category,
                status: statusChanged ? 'Dalam Gantian' : 'Dalam Penyelenggaraan',
                originalStatus: 'Dalam Penyelenggaraan',
            });
            form.entries.push(['asset_name', 'Nama dikemaskini']);
            initAssetInteractions({ fire: async () => { throw new Error('Amaran tidak dijangka'); } });
            const { result } = submit(form);
            await result;
            assert.equal(document.getElementById('editPreserveAssetStatus').disabled, statusChanged);
        }
    }
});

test('cap borang dan penapis pulang tidak dianggap sebagai perubahan maklumat aset', async () => {
    const form = setupForm({ status: 'Baik', originalStatus: 'Baik' });
    form.entries.push(['asset_version', 'cap-borang'], ['return_status', 'Baik']);
    const alerts = [];
    initAssetInteractions({ fire: async (options) => { alerts.push(options); } });

    const { event, result } = submit(form);
    await result;

    assert.equal(event.prevented, true);
    assert.equal(form.submissions, 0);
    assert.equal(alerts[0].title, 'Tiada perubahan dibuat');
});

test('makluman dipaparkan untuk aduan penyelenggaraan yang tidak berubah sahaja', async () => {
    const form = setupForm({ mode: 'maintenance', status: 'Dalam Penyelenggaraan' });
    form.entries = [
        ['maintenance_record_id', '18'],
        ['m_date', '2026-11-16'],
        ['m_cost', '120.00'],
    ];
    form.dataset.originalMaintenanceValues = JSON.stringify(form.entries);
    const alerts = [];
    initAssetInteractions({ fire: async (options) => { alerts.push(options); } });

    const unchanged = submit(form);
    await unchanged.result;

    assert.equal(unchanged.event.prevented, true);
    assert.equal(alerts[0].icon, 'info');
    assert.equal(alerts[0].title, 'Tiada perubahan dibuat');
    assert.equal(
        alerts[0].text,
        'Tiada perubahan dibuat pada maklumat penyelenggaraan aset.'
    );

    form.entries[2] = ['m_cost', '150.00'];
    const changed = submit(form);
    await changed.result;

    assert.equal(changed.event.prevented, false);
    assert.equal(alerts.length, 1);
});

test('dialog kemas kini menolak aduan selesai dan membenarkan aduan aktif', () => {
    const dialog = {};
    const alerts = [];
    const Swal = { fire: (options) => alerts.push(options) };
    const button = {
        dataset: { complaintFilter: '12', maintenanceRecords: '[{"c_ID":12,"m_status":"Selesai"}]' },
        closest: () => dialog,
    };
    assert.equal(canEditAssetComplaint(button, '12', Swal), false);
    assert.equal(canEditAssetComplaint(button, 'all', Swal), true);
    button.dataset.maintenanceRecords = '[{"c_ID":12,"m_status":"Baru"}]';
    assert.equal(canEditAssetComplaint(button, '12', Swal), true);

    assert.equal(alerts.length, 1);
    assert.equal(alerts[0].target, dialog);
    assert.equal(alerts[0].text, 'Aduan sudah diurus dan penyelenggaraan telah selesai.');
});

test('kos tersembunyi tidak wajib dalam mod umum tetapi wajib apabila aduan selesai', () => {
    for (const category of ['Hardware_Accessories', 'network', 'server']) {
        for (const mode of [false, true]) {
            const context = {
                editAssetCategory: { value: category },
                editHardwareStatus: { value: 'Selesai' },
                editAssetStatus: { value: 'Selesai' },
                editMaintenanceMode: mode,
                editSelectedComplaintStatus: { value: 'Selesai' },
                editMaintenanceRecord: { value: '1', disabled: false },
                editMaintenanceDate: { value: '' },
                editMaintenanceCost: { value: '' },
                editEstimatedMaintenanceCost: {},
                editMaintenanceReview: {},
            };
            syncMaintenanceRequirements(context);
            assert.equal(context.editMaintenanceCost.required, mode);
        }
    }
});

test('pilihan status umum hanya Dilupuskan tanpa mengubah status semasa atau mod aduan', () => {

    for (const complaintFilter of ['all', '12']) {
        for (const status of ['Baik', 'Bermasalah', 'Dalam Penyelenggaraan', 'Dalam Gantian', 'Selesai']) {
            const makeSelect = () => ({
                value: status,
                options: [
                    'Baik', 'Bermasalah', 'Dalam Penyelenggaraan', 'Dalam Gantian', 'Selesai',
                    ...(complaintFilter === 'all' ? ['Dilupuskan'] : []),
                ]
                    .map((value) => ({ value, hidden: false })),
            });
            const editAssetStatus = makeSelect();
            const editHardwareStatus = makeSelect();
            syncMaintenanceStatusOptions(editAssetStatus, editHardwareStatus, complaintFilter, 1, status);

            for (const select of [editAssetStatus, editHardwareStatus]) {
                assert.equal(select.value, status);
                assert.deepEqual(
                    select.options.filter((option) => !option.hidden).map((option) => option.value),
                    complaintFilter === 'all'
                        ? ['Dilupuskan']
                        : ['Baik', 'Bermasalah', 'Dalam Penyelenggaraan', 'Dalam Gantian', 'Selesai']
                );
            }
        }
    }
});

test('tarikh luput hanya boleh dihantar untuk lesen yang belum mempunyai rekod', () => {
    for (const value of ['', '2026-12-31']) {
        for (const editHasLicenseRecord of [false, true]) {
            const date = { value };
            const hint = {};
            syncAssetEditExpiration('license', editHasLicenseRecord, date, hint);
            assert.equal(date.name, editHasLicenseRecord ? '' : 'expiration_date');
            assert.equal(date.readOnly, editHasLicenseRecord);
            assert.equal(date.required, !editHasLicenseRecord);
            assert.equal(hint.hidden, !editHasLicenseRecord);
        }
    }
});

test('draf pembaharuan dipulihkan hanya apabila versi lesen sepadan', (t) => {
    const fields = new Map();
    const listeners = [];
    const button = { dataset: {
        assetId: 'QA/LESEN',
        renewalVersion: '3',
        expirationDate: '2027-02-01',
        renewUrl: '/aset/__ASSET_ID__/pembaharuan-lesen',
    } };
    const field = (id) => {
        if (!fields.has(id)) fields.set(id, { showModal() { this.open = true; } });
        return fields.get(id);
    };
    const originalDocument = globalThis.document;
    globalThis.document = {
        getElementById: field,
        querySelectorAll: () => [button],
        addEventListener: (type, callback) => {
            assert.equal(type, 'click');
            listeners.push(callback);
        },
    };
    t.after(() => {
        if (originalDocument === undefined) delete globalThis.document;
        else globalThis.document = originalDocument;
    });

    const restore = initAssetLicenseRenewal();
    assert.equal(listeners.length, 1);
    const draft = { form_source: 'license_renewal', asset_ID: 'QA/LESEN', expiration_date: '2028-02-01', amount_paid: '100' };
    restore({ ...draft, license_renewal_version: '3' });
    assert.equal(field('assetLicenseRenewDialog').open, true);
    assert.equal(field('assetLicenseRenewForm').action, '/aset/QA%2FLESEN/pembaharuan-lesen');
    assert.equal(field('renewExpirationDate').value, draft.expiration_date);
    assert.equal(field('renewAmountPaid').value, draft.amount_paid);

    restore({ ...draft, license_renewal_version: '2' });
    assert.equal(field('renewExpirationDate').value, button.dataset.expirationDate);
    assert.equal(field('renewAmountPaid').value, '');
});

function submit(form) {
    const event = {
        prevented: false,
        preventDefault() { this.prevented = true; },
    };
    return { event, result: form.listener(event) };
}

test('pengesahan pelupusan membuka borang khas tanpa menyimpan borang umum', async () => {
    for (const category of ['Hardware_Accessories', 'network', 'server']) {
        const form = setupForm({ category });
        const alerts = [];
        initAssetInteractions({ fire: async (options) => { alerts.push(options); return { isConfirmed: true }; } });

        const { event, result } = submit(form);
        await result;

        assert.equal(event.prevented, true);
        assert.equal(form.submissions, 0);
        assert.deepEqual(form.requested, [['/aset/ICT-1/pelupusan', 'disposal']]);
        assert.equal(form.editDialogClosed, true);
        assert.equal(form.disposalDialogOpened, true);
        assert.equal(alerts[0].icon, 'warning');
        assert.equal(alerts[0].confirmButtonText, 'Ya');
        assert.equal(alerts[0].cancelButtonText, 'Tidak');
        assert.match(alerts[0].text, /Dilupuskan/);
    }
});

test('pelupusan yang ditolak pelayan memaparkan ralat tanpa membuka borang', async () => {
    const form = setupForm();
    const message = 'Aset tidak boleh dilupuskan selagi semua aduan belum selesai.';
    window.fetch = async () => ({
        ok: false,
        status: 409,
        headers: { get: () => 'application/json' },
        json: async () => ({ code: 'open_complaints', message }),
    });
    const alerts = [];
    initAssetInteractions({ fire: async (options) => { alerts.push(options); return { isConfirmed: true }; } });

    await submit(form).result;

    assert.equal(form.disposalDialogOpened, false);
    assert.equal(form.editDialogClosed, false);
    assert.equal(form.statusControl.value, 'Baik');
    assert.equal(alerts[1].icon, 'error');
    assert.equal(alerts[1].title, 'Kemaskini gagal');
    assert.equal(alerts[1].text, message);
});

test('pilihan Tidak dan penghantaran berulang ketika amaran terbuka tidak menyimpan', async () => {
    const form = setupForm();
    let respond;
    let calls = 0;
    initAssetInteractions({ fire: () => { calls++; return new Promise((resolve) => { respond = resolve; }); } });

    const first = submit(form);
    const second = submit(form);
    respond({ isConfirmed: false });
    await Promise.all([first.result, second.result]);

    assert.equal(first.event.prevented, true);
    assert.equal(second.event.prevented, true);
    assert.equal(calls, 1);
    assert.equal(form.submissions, 0);
});

test('aset yang sudah dilupuskan dan status biasa tidak meminta pengesahan pelupusan', async () => {
    for (const options of [
        { status: 'Dilupuskan', originalStatus: 'Dilupuskan' },
        { status: 'Baik', originalStatus: 'Bermasalah' },
    ]) {
        const form = setupForm(options);
        form.entries.push(['asset_name', 'Nama dikemas kini']);
        let alerts = 0;
        initAssetInteractions({ fire: async () => { alerts++; } });

        const { event, result } = submit(form);
        await result;

        assert.equal(event.prevented, false);
        assert.equal(alerts, 0);
    }
});

test('pengesahan aduan selesai mengekalkan mesej dan butang asal', async () => {
    const form = setupForm({ mode: 'maintenance', status: 'Baik', completion: 'Selesai' });
    let alert;
    initAssetInteractions({ fire: async (options) => { alert = options; return { isConfirmed: false }; } });

    const { event, result } = submit(form);
    await result;

    assert.equal(event.prevented, true);
    assert.equal(form.submissions, 0);
    assert.equal(alert.icon, 'warning');
    assert.equal(alert.cancelButtonText, 'Semak semula');
    assert.match(alert.text, /Selesai/);
});
