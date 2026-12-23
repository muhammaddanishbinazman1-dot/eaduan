import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { runInNewContext } from 'node:vm';
import { initAssetComplaintOptionLabels, initAssetInteractions, initAssetSubmitLoading, showAssetFeedback } from '../resources/js/asset-interactions.js';
import { initPortalSearch } from '../resources/js/portal-search.js';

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
    const blade = readFileSync(new URL('../resources/views/asset/interactions.blade.php', import.meta.url), 'utf8');
    const normalize = blade.match(/function normalizeAssetListPositionUrl\(value\) \{[\s\S]*?\n\}/)?.[0];
    const load = blade.match(/window\.addEventListener\('load', function \(\) \{[\s\S]*?\n\}\);/)?.[0];
    assert.ok(normalize);
    assert.ok(load);

    for (const [saved, current, expected] of [
        ['?category=main&q=QA&status=all&sort=asc&per_page=10&page=1', '?q=QA', 480],
        ['?q=QA&sort=desc', '?q=QA', 0],
        ['?page=2&status=Baik&sort=asc', '?status=Baik&page=2', 480],
        ['?category=network&sort=asc&per_page=25&q=QA', '?q=QA&per_page=25&category=network', 480],
        ['?page=2&per_page=25', '?per_page=25', 0],
        ['?status=Baik&sort=asc', '?sort=asc', 0],
        ['?complaint_id[QA-01]=1', '?complaint_id[QA-01]=2', 0],
        ['?category=network&sort=desc', '?category=network', 0],
    ]) {
        const panel = { scrollTop: 0 };
        let restore;
        runInNewContext(`${normalize}\n${load}`, {
            URL,
            window: {
                location: new URL('/aset' + current, 'http://localhost'),
                addEventListener: (_, callback) => { restore = callback; },
                scrollTo() {},
            },
            assetScrollPanel: panel,
            assetScrollStorageKey: 'qa',
            sessionStorage: {
                getItem: () => JSON.stringify({ url: '/aset' + saved, panelY: 480, savedAt: Date.now() }),
                removeItem() {},
            },
        });
        restore();
        assert.equal(panel.scrollTop, expected, saved + ' → ' + current);
    }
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
            dataset: { liveCategory: 'main', livePage: '2' },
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

test('unit aset lama hanya ditawarkan semasa rekod tersebut dikemaskini', () => {
    const blade = readFileSync(new URL('../resources/views/asset/interactions.blade.php', import.meta.url), 'utf8');
    const script = blade.match(/function setEditAssetSubUnit\(storedUnit\) \{[\s\S]*?\n {12}\}/)?.[0];
    assert.ok(script);

    const options = [{ value: '' }, { value: 'Unit Kewangan' }];
    const select = {
        options,
        querySelector: () => options.find((option) => option.dataset?.storedUnit === ''),
        add: (option) => options.push(option),
    };
    const selectUnit = runInNewContext(`${script}\nsetEditAssetSubUnit;`, {
        document: { getElementById: () => select },
        Option: class {
            constructor(text, value) {
                this.text = text;
                this.value = value;
                this.dataset = {};
            }
            remove() { options.splice(options.indexOf(this), 1); }
        },
    });

    selectUnit('Unit Lama');
    assert.equal(select.value, 'Unit Lama');
    assert.deepEqual(options.map((option) => option.value), ['', 'Unit Kewangan', 'Unit Lama']);

    selectUnit('Unit Kewangan');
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
    const blade = readFileSync(new URL('../resources/views/asset/interactions.blade.php', import.meta.url), 'utf8');
    const script = blade.match(/if \(assetSuccessMessage\) \{[\s\S]*?\n    \}/)?.[0];
    assert.ok(script);

    for (const open of [true, false]) {
        const dialog = { open };
        const body = {};
        const alerts = [];
        await runInNewContext(`(async () => { ${script} })()`, {
            assetSuccessMessage: 'Maklumat pelupusan aset berjaya direkodkan.',
            assetSuccessTitle: '',
            assetDialogToRestore: dialog,
            document: { body },
            window: { showSystemAlert: async (options) => alerts.push(options) },
        });

        assert.equal(alerts.length, 1);
        assert.equal(alerts[0].target, open ? dialog : body);
        assert.equal(dialog.open, open);
    }
});

test('penolakan padam aset dilupuskan memaparkan ikon ralat dan mesej pelayan', async () => {
    const blade = readFileSync(new URL('../resources/views/asset/interactions.blade.php', import.meta.url), 'utf8');
    const script = blade.match(/if \(assetDeleteError\) \{[\s\S]*?\n    \}/)?.[0];
    assert.ok(script);

    const alerts = [];
    const message = 'Aset tidak boleh dipadam kerana mempunyai rekod pelupusan.';
    await runInNewContext(`(async () => { ${script} })()`, {
        assetDeleteError: message,
        assetDeleteErrorTitle: 'Kemaskini gagal',
        assetDialogToRestore: null,
        document: { body: {} },
        window: { showSystemAlert: async (options) => alerts.push(options) },
    });

    assert.equal(alerts.length, 1);
    assert.equal(alerts[0].icon, 'error');
    assert.equal(alerts[0].title, 'Kemaskini gagal');
    assert.equal(alerts[0].text, message);
});

function setupForm({ category = 'main', status = 'Dilupuskan', originalStatus = 'Baik', mode = 'general', completion = '' } = {}) {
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
    for (const category of ['main', 'network', 'server']) {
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

test('kos tersembunyi tidak wajib dalam mod umum tetapi wajib apabila aduan selesai', () => {
    const blade = readFileSync(new URL('../resources/views/asset/interactions.blade.php', import.meta.url), 'utf8');
    const script = blade.match(/function kemasKiniKeperluanPenyelenggaraan\(\) \{[\s\S]*?\n            \}/)?.[0];
    assert.ok(script);
    for (const category of ['main', 'network', 'server']) {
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
            runInNewContext(`${script}\nkemasKiniKeperluanPenyelenggaraan();`, context);
            assert.equal(context.editMaintenanceCost.required, mode);
        }
    }
});

test('pilihan status umum hanya Dilupuskan tanpa mengubah status semasa atau mod aduan', () => {
    const blade = readFileSync(new URL('../resources/views/asset/interactions.blade.php', import.meta.url), 'utf8');
    const script = blade.match(/const statusPerluAduan = \['Bermasalah', 'Dalam Gantian', 'Selesai'\];[\s\S]*?\n                \}\);/)?.[0];
    assert.ok(script);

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
            runInNewContext(script, {
                editAssetStatus,
                editHardwareStatus,
                maintenanceRecords: [{}],
                complaintFilter,
                statusSemasa: status,
            });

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
    const blade = readFileSync(new URL('../resources/views/asset/interactions.blade.php', import.meta.url), 'utf8');
    const script = blade.match(/function kemasKiniTarikhLuputEdit\(\) \{[\s\S]*?\n            \}/)?.[0];
    assert.ok(script);

    for (const value of ['', '2026-12-31']) {
        for (const editHasLicenseRecord of [false, true]) {
            const date = { value };
            const hint = {};
            runInNewContext(`${script}\nkemasKiniTarikhLuputEdit();`, {
                kemasKiniLesenEdit() {},
                editAssetCategory: { value: 'license' },
                editHasLicenseRecord,
                editExpirationDate: date,
                editExpirationDateHint: hint,
            });
            assert.equal(date.name, editHasLicenseRecord ? '' : 'expiration_date');
            assert.equal(date.readOnly, editHasLicenseRecord);
            assert.equal(date.required, !editHasLicenseRecord);
            assert.equal(hint.hidden, !editHasLicenseRecord);
        }
    }
});

function submit(form) {
    const event = {
        prevented: false,
        preventDefault() { this.prevented = true; },
    };
    return { event, result: form.listener(event) };
}

test('pengesahan pelupusan membuka borang khas tanpa menyimpan borang umum', async () => {
    for (const category of ['main', 'network', 'server']) {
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
