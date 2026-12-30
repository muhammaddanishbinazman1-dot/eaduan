// Urus interaksi halaman Aset seperti dialog butiran, pengesahan simpan dan maklum balas.

import { scheduleSubmitRecovery } from './submit-recovery.js';

// Hadkan paparan pilihan tahun tanpa membuang tahun lama.
export function initAssetYearPicker(yearSelect) {
    if (!yearSelect) {
        return;
    }

    const picker = document.createElement('details');
    const heading = document.createElement('summary');
    const list = document.createElement('div');
    picker.className = 'asset-year-picker';
    list.className = 'asset-year-options';
    list.setAttribute('aria-label', 'Pilihan tahun aset diterima');

    function syncYearPicker() {
        const options = Array.from(yearSelect.options);
        if (list.children.length !== options.length
            || options.some((option, index) => list.children[index].dataset.year !== option.value)) {
            list.replaceChildren(...options.map((option) => {
                const button = document.createElement('button');
                button.type = 'button';
                button.dataset.year = option.value;
                button.addEventListener('click', () => {
                    picker.open = false;
                    heading.focus({ preventScroll: true });
                    if (yearSelect.value !== option.value) {
                        yearSelect.value = option.value;
                        syncYearPicker();
                        yearSelect.dispatchEvent(new Event('change', { bubbles: true }));
                    }
                });
                return button;
            }));
        }
        heading.textContent = options[yearSelect.selectedIndex]?.textContent.trim() ?? 'Semua tahun';
        heading.setAttribute('aria-label', `Tapis mengikut tahun aset diterima: ${heading.textContent}`);
        Array.from(list.children).forEach((button, index) => {
            button.textContent = options[index].textContent.trim();
            button.setAttribute('aria-pressed', String(options[index].selected));
        });
    }

    picker.append(heading, list);
    yearSelect.after(picker);
    yearSelect.hidden = true;
    yearSelect.addEventListener('change', syncYearPicker);
    yearSelect.addEventListener('asset-year-sync', syncYearPicker);
    new MutationObserver(syncYearPicker).observe(yearSelect, {
        childList: true,
        subtree: true,
        characterData: true,
    });

    picker.addEventListener('toggle', () => {
        if (picker.open) {
            const selected = list.children[yearSelect.selectedIndex];
            if (selected) {
                list.scrollTop = selected.offsetTop;
            }
        }
    });
    picker.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && picker.open) {
            event.preventDefault();
            picker.open = false;
            heading.focus({ preventScroll: true });
        }
    });
    document.addEventListener('click', (event) => {
        if (!picker.contains(event.target)) {
            picker.open = false;
        }
    });
    syncYearPicker();
}

// Samakan pilihan default senarai supaya URL yang setara dianggap halaman yang sama.
function normalizeAssetListPositionUrl(value, origin) {
    const url = new URL(value, origin);
    const defaults = {
        category: 'Hardware_Accessories',
        q: '',
        status: 'all',
        sort: 'asc',
        per_page: '10',
        page: '1',
    };

    for (const [name, defaultValue] of Object.entries(defaults)) {
        const values = url.searchParams.getAll(name);
        if (values.length === 1 && values[0] === defaultValue) {
            url.searchParams.delete(name);
        }
    }

    url.searchParams.sort();
    return url.origin + url.pathname + url.search;
}

// Pulihkan skrol sekali sahaja apabila senarai yang sama dimuatkan semula.
export function restoreAssetListPosition(browser, panel, storageKey) {
    try {
        const savedPosition = browser.sessionStorage.getItem(storageKey);
        if (!savedPosition) {
            return;
        }
        browser.sessionStorage.removeItem(storageKey);

        const position = JSON.parse(savedPosition);
        const { href, origin } = browser.location;
        const currentUrl = normalizeAssetListPositionUrl(href, origin);
        const isRecent = Date.now() - position.savedAt < 60000;

        if (isRecent && normalizeAssetListPositionUrl(position.url, origin) === currentUrl) {
            if (panel && Number.isFinite(position.panelY)) {
                panel.scrollTop = position.panelY;
            }
            browser.scrollTo(0, position.y);
        }
    } catch {
        // Abaikan kedudukan lama yang rosak atau tidak dapat dibaca.
    }
}

// Muat satu dialog mengikut niat pengguna tanpa menyimpan data lama terlalu lama.
export function createAssetDialogLoader() {
    let preloaded;
    const maxPreloadAge = 5000;

    async function fetchDialog(row, signal) {
        const response = await fetch(row.dataset.detailUrl, {
            signal,
            headers: { 'X-Asset-Dialog': 'inventory', 'X-Asset-Deferred-Options': '1' },
        });
        if (!response.ok || response.redirected) {
            throw new Error('Maklumat aset tidak dapat dimuatkan.');
        }
        const page = new DOMParser().parseFromString(await response.text(), 'text/html');
        const dialog = page.getElementById(row.dataset.detailDialog);
        if (!(dialog instanceof HTMLDialogElement)) {
            throw new Error('Dialog aset tiada dalam respons.');
        }
        return dialog;
    }

    function discard() {
        if (preloaded) {
            clearTimeout(preloaded.expiryTimer);
            preloaded.request.abort();
        }
        preloaded = undefined;
    }

    function prefetch(row) {
        if (preloaded?.row === row && Date.now() - preloaded.startedAt < maxPreloadAge) {
            return;
        }
        discard();
        const request = new AbortController();
        const entry = { row, request, startedAt: Date.now() };
        entry.result = fetchDialog(row, request.signal).then(
            (dialog) => ({ dialog }),
            (error) => {
                if (!request.signal.aborted) {
                    console.error('Pemuatan awal dialog aset gagal:', error);
                }
                return { error };
            },
        );
        preloaded = entry;
        entry.expiryTimer = setTimeout(() => {
            if (preloaded === entry) {
                discard();
            }
        }, maxPreloadAge);
    }

    async function load(row, signal) {
        if (preloaded?.row !== row || Date.now() - preloaded.startedAt >= maxPreloadAge) {
            discard();
            return fetchDialog(row, signal);
        }

        // Gunakan permintaan yang sudah bermula dan ikut pembatalan selepas klik.
        const entry = preloaded;
        preloaded = undefined;
        clearTimeout(entry.expiryTimer);
        const abortPreload = () => entry.request.abort();
        if (signal.aborted) {
            abortPreload();
        } else {
            signal.addEventListener('abort', abortPreload, { once: true });
        }
        try {
            const result = await entry.result;
            if (signal.aborted) {
                throw new DOMException('Permintaan dibatalkan.', 'AbortError');
            }
            // Jika muatan awal gagal, cuba semula apabila pengguna membuka aset.
            return result.dialog ?? fetchDialog(row, signal);
        } finally {
            signal.removeEventListener('abort', abortPreload);
        }
    }

    return {
        prefetch,
        load,
        discardDisconnected() {
            if (preloaded && !preloaded.row.isConnected) {
                discard();
            }
        },
        discard,
    };
}

// Papar hasil tindakan melalui SweetAlert2 dan pulihkan mesej teks jika alert gagal.
export async function showAssetFeedback(showSystemAlert, document, validationErrors = []) {
    const feedback = [
        ['assetSessionErrorFallback', 'error', 'Ralat'],
        ['assetStatusUpdatedFallback', 'success', 'Berjaya'],
        ['assetStatusErrorFallback', 'error', 'Kemaskini gagal'],
        ['completedStatusErrorFallback', 'error', 'Kemaskini gagal'],
        ['assetValidationErrorFallback', 'error', 'Kemaskini gagal'],
        ['assetDisposalErrorFallback', 'error', 'Kemaskini gagal'],
    ].map(([id, icon, title]) => ({ id, icon, title, fallback: document.getElementById(id) }))
        .filter(({ fallback }) => fallback);
    const hasValidationErrors = feedback.some(({ id }) =>
        id === 'completedStatusErrorFallback' || id === 'assetValidationErrorFallback'
    );
    const fieldErrors = hasValidationErrors
        ? Array.from(document.querySelectorAll('span.asset-error'))
        : [];

    const editDialog = document.getElementById('assetEditDialog');
    if (feedback.length > 0 && editDialog?.open) {
        editDialog.close();
    }

    feedback.forEach(({ fallback }) => { fallback.hidden = true; });
    fieldErrors.forEach((element) => { element.hidden = true; });

    for (const { id, icon, title, fallback } of feedback) {
        const isValidationError = id === 'completedStatusErrorFallback' || id === 'assetValidationErrorFallback';
        const openDialogs = document.querySelectorAll('dialog[open]');

        try {
            await showSystemAlert({
                target: openDialogs[openDialogs.length - 1] || document.body,
                icon,
                ...(icon === 'success' ? { iconColor: '#198754' } : {}),
                title,
                text: isValidationError && validationErrors.length > 0
                    ? validationErrors.join('\n')
                    : fallback.textContent,
                confirmButtonText: 'OK',
            });
        } catch (error) {
            fallback.hidden = false;
            if (isValidationError) {
                fieldErrors.forEach((element) => { element.hidden = false; });
            }
            console.error('Alert aset gagal dipaparkan:', error);
        }
    }
}

// Papar hasil operasi selepas mesej validasi, mengikut susunan asal.
export async function showAssetActionFeedback(showSystemAlert, document, assetDialogToRestore, {
    assetSuccessMessage, assetSuccessTitle, assetDeleteError, assetDeleteErrorTitle,
}) {
    if (assetSuccessMessage) {
        await showSystemAlert({
            // Letakkan SweetAlert dalam dialog modal supaya mesej terus kelihatan.
            target: assetDialogToRestore?.open ? assetDialogToRestore : document.body,
            icon: 'success',
            iconColor: '#198754',
            title: assetSuccessTitle || 'Berjaya',
            text: assetSuccessMessage,
            confirmButtonText: 'OK',
        });
    }

    if (assetDeleteError) {
        await showSystemAlert({
            target: assetDialogToRestore?.open ? assetDialogToRestore : document.body,
            icon: 'error',
            title: assetDeleteErrorTitle || 'Padam aset gagal',
            text: assetDeleteError,
            confirmButtonText: 'OK',
        });
    }
}

// Ambil nilai borang yang perlu dibandingkan untuk mengesan perubahan aset.
export function readAssetEditValues(form) {
    return Array.from(new FormData(form).entries()).filter(([name]) => ![
        '_token',
        '_method',
        'complaint_filter',
        'asset_version',
        'return_category',
        'return_q',
        'return_status',
        'return_page',
        'return_sort',
        'return_sort_by',
        'return_per_page',
    ].includes(name));
}

// Tandakan aduan terbuka pada pilihan kod aduan dalam paparan telefon.
export function initAssetComplaintOptionLabels() {
    const results = document.getElementById('assetResults');
    if (!results) {
        return;
    }

    const mobileViewport = window.matchMedia('(max-width: 700px)');
    const optionSelector = 'option[data-mobile-complaint-label]';
    const desktopLabels = new WeakMap();

    // Tukar label mengikut jenis skrin dan simpan label asal untuk paparan desktop.
    const syncLabel = (option) => {
        if (!desktopLabels.has(option)) {
            desktopLabels.set(option, option.textContent);
        }
        const label = mobileViewport.matches ? option.dataset.mobileComplaintLabel : desktopLabels.get(option);
        if (option.textContent !== label) {
            option.textContent = label;
        }
    };
    // Selaraskan label pilihan dalam bahagian halaman yang diberikan.
    const syncOptions = (root) => root.querySelectorAll(optionSelector).forEach(syncLabel);

    syncOptions(results);
    mobileViewport.addEventListener('change', () => syncOptions(results));

    // Terapkan label pada pilihan baharu selepas carian atau dialog diganti. Abaikan perubahan teks sendiri.
    new MutationObserver((changes) => {
        changes.forEach(({ addedNodes }) => {
            addedNodes.forEach((node) => {
                if (node instanceof Element) {
                    if (node.matches(optionSelector)) {
                        syncLabel(node);
                    }
                    syncOptions(node);
                }
            });
        });
    }).observe(results, { childList: true, subtree: true });

    return syncOptions;
}

// Muatkan butiran aduan terpilih tanpa menutup dialog aset.
function initAssetDetailComplaintFilter(Swal) {
    const pendingRequests = new WeakMap();

    document.addEventListener('submit', async (event) => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement) || !form.matches('[data-asset-detail-complaint-filter]')) {
            return;
        }

        const dialog = form.closest('dialog');
        const select = form.querySelector('select');
        if (!dialog?.open || !select) {
            return;
        }

        event.preventDefault();
        pendingRequests.get(dialog)?.abort();
        const request = new AbortController();
        pendingRequests.set(dialog, request);
        dialog.addEventListener('close', () => request.abort(), { once: true, signal: request.signal });

        const url = new URL(form.action);
        url.search = new URLSearchParams(new FormData(form, event.submitter)).toString();
        // Borang dialog lain mungkin masih mempunyai pilihan tersembunyi daripada muatan asal.
        for (const [name, value] of new URLSearchParams(window.location.search)) {
            if (name !== select.name && name.startsWith('detail_complaint_id[')) {
                url.searchParams.set(name, value);
            }
        }

        // Kekalkan kandungan semasa dan sekat tindakan pada rekod lama sementara menunggu.
        const panels = dialog.querySelectorAll('[data-asset-detail-panel], .asset-detail-actions');
        panels.forEach((panel) => { panel.inert = true; });
        dialog.setAttribute('aria-busy', 'true');

        try {
            const response = await fetch(url, {
                signal: request.signal,
                headers: { 'X-Asset-Dialog': 'inventory', 'X-Asset-Dialog-Activity': '1' },
            });
            if (request.signal.aborted || !dialog.open) {
                return;
            }
            if (response.status === 401 || response.redirected) {
                // Benarkan Laravel mengendalikan pengalihan seperti sesi yang sudah tamat.
                window.location.assign(url);
                return;
            }
            if (!response.ok) {
                throw new Error(`Kod aduan tidak dapat dimuatkan (${response.status}).`);
            }

            const page = new DOMParser().parseFromString(await response.text(), 'text/html');
            if (request.signal.aborted || !dialog.open) {
                return;
            }

            const updatedDialog = page.getElementById(dialog.id);
            const updatedSelect = updatedDialog?.querySelector('[data-asset-detail-complaint-filter] select');
            if (!updatedSelect) {
                throw new Error('Dialog maklumat aset tiada dalam respons.');
            }

            const scrollTop = dialog.scrollTop;
            const restoreFocus = dialog.contains(document.activeElement);
            // Kekalkan dialog terbuka dan pulihkan posisi kandungannya tanpa menggerakkan halaman.
            dialog.replaceChildren(...updatedDialog.childNodes);
            if (restoreFocus) {
                updatedSelect.focus({ preventScroll: true });
            }
            dialog.scrollTop = scrollTop;
            window.history.replaceState(window.history.state, '', url.pathname + url.search);
        } catch (error) {
            if (request.signal.aborted || !dialog.open) {
                return;
            }
            select.value = Array.from(select.options).find((option) => option.defaultSelected)?.value ?? 'all';
            Swal.fire({
                target: dialog,
                icon: 'error',
                title: 'Kod aduan tidak dapat dimuatkan',
                text: 'Sila pilih kod aduan sekali lagi.',
                confirmButtonText: 'OK',
            });
        } finally {
            if (pendingRequests.get(dialog) === request) {
                pendingRequests.delete(dialog);
                panels.forEach((panel) => { panel.inert = false; });
                dialog.removeAttribute('aria-busy');
            }
            request.abort();
        }
    });
}

// Tunjukkan butang sedang diproses selepas pengesahan dan sekat penghantaran berulang.
export function initAssetSubmitLoading(browser = window) {
    const pendingForms = new Map();

    // Sekat penghantaran berulang supaya dialog pengesahan tidak terbuka semula.
    browser.addEventListener('submit', (event) => {
        if (pendingForms.has(event.target)) {
            event.preventDefault();
            event.stopPropagation();
        }
    }, true);

    // Paparkan tanda sedang diproses selepas semakan borang dan pengesahan SweetAlert.
    browser.addEventListener('submit', (event) => {
        const form = event.target;
        if (event.defaultPrevented || form.tagName !== 'FORM' || form.method !== 'post') {
            return;
        }

        // Jika borang dihantar tanpa klik terus pada butang, cari butang yang ditandakan dalam borang itu.
        const button = event.submitter ?? form.querySelector('button[data-asset-submit]');
        if (!button?.matches('button[data-asset-submit]') || button.disabled) {
            return;
        }

        const clearRecovery = scheduleSubmitRecovery(form, browser);
        pendingForms.set(form, { button, originalText: button.textContent, clearRecovery });
        // Tandakan butang sebagai sibuk sambil mengekalkan fokus papan kekunci.
        button.setAttribute('aria-disabled', 'true');
        button.setAttribute('aria-busy', 'true');
        button.textContent = 'Sedang diproses…';
    });

    // Jika pelayar memaparkan semula halaman daripada cache selepas tekan Kembali, pulihkan teks asal butang.
    browser.addEventListener('pageshow', (event) => {
        if (!event.persisted) {
            return;
        }

        for (const { button, originalText, clearRecovery } of pendingForms.values()) {
            clearRecovery();
            button.textContent = originalText;
            button.removeAttribute('aria-disabled');
            button.removeAttribute('aria-busy');
        }
        pendingForms.clear();
    });
}

// Pasang pengesahan tindakan aset dan kawalan tab dalam dialog butiran.
export function initAssetInteractions(Swal) {
    initAssetDetailComplaintFilter(Swal);

    // Semak perubahan dan sahkan pelupusan aset atau penyelesaian aduan.
    const assetEditForm = document.getElementById('assetEditForm');
    const completionStatus = document.getElementById('editSelectedComplaintStatus');

    if (assetEditForm && completionStatus) {
        const assetEditDialog = assetEditForm.closest('dialog');
        // Terangkan sebab pelupusan disekat dalam dialog aset yang sedang dibuka.
        const showBlockedDisposal = (message) => Swal.fire({
            target: assetEditDialog || assetEditForm,
            icon: 'error',
            title: 'Kemaskini gagal',
            text: message,
            confirmButtonText: 'OK',
        });

        let confirmationPending = false;
        let confirmationApproved = false;

        assetEditForm.addEventListener('submit', async (event) => {
            if (confirmationApproved) {
                return;
            }

            if (confirmationPending) {
                event.preventDefault();
                return;
            }

            const assetCategory = document.getElementById('editAssetCategory')?.value;
            let originalGeneralValues = null;

            if (assetCategory === 'license') {
                const originalLicenseValues = assetEditForm.dataset.originalLicenseValues;

                if (originalLicenseValues) {
                    const originalValues = JSON.parse(originalLicenseValues);
                    const currentValues = {
                        assetName: document.getElementById('editAssetName').value,
                        assetOwner: document.getElementById('editAssetOwner').value,
                        assetSubUnit: document.getElementById('editAssetSubUnit').value,
                        assetCost: document.getElementById('editAssetCost').value,
                        tarikhPasang: document.getElementById('editTarikhPasang').value,
                        expirationDate: document.getElementById('editExpirationDate').value,
                        amountPaid: document.getElementById('editInitialAmountPaid').value,
                    };
                    const hasChanges = Object.keys(currentValues).some(
                        (field) => currentValues[field] !== originalValues[field]
                    );

                    if (!hasChanges) {
                        event.preventDefault();
                        await Swal.fire({
                            target: assetEditDialog || assetEditForm,
                            icon: 'info',
                            title: 'Tiada perubahan dibuat',
                            text: 'Tiada perubahan dibuat pada maklumat lesen perisian.',
                            confirmButtonText: 'OK',
                        });
                        return;
                    }
                }
            }

            if (
                ['Hardware_Accessories', 'network', 'server'].includes(assetCategory)
                && assetEditForm.dataset.editMode === 'general'
            ) {
                originalGeneralValues = assetEditForm.dataset.originalGeneralValues;

                if (originalGeneralValues) {
                    const originalValues = JSON.parse(originalGeneralValues);
                    const currentValues = readAssetEditValues(assetEditForm);

                    if (JSON.stringify(currentValues) === JSON.stringify(originalValues)) {
                        event.preventDefault();
                        await Swal.fire({
                            target: assetEditDialog || assetEditForm,
                            icon: 'info',
                            title: 'Tiada perubahan dibuat',
                            text: 'Tiada perubahan dibuat pada maklumat aset.',
                            confirmButtonText: 'OK',
                        });
                        return;
                    }
                }
            }

            // Maklumkan pengguna jika tiada perubahan dibuat pada aduan penyelenggaraan.
            if (
                ['Hardware_Accessories', 'network', 'server'].includes(assetCategory)
                && assetEditForm.dataset.editMode === 'maintenance'
            ) {
                const originalMaintenanceValues = assetEditForm.dataset.originalMaintenanceValues;

                if (originalMaintenanceValues) {
                    const originalValues = JSON.parse(originalMaintenanceValues);
                    const currentValues = readAssetEditValues(assetEditForm);

                    if (JSON.stringify(currentValues) === JSON.stringify(originalValues)) {
                        event.preventDefault();
                        await Swal.fire({
                            target: assetEditDialog || assetEditForm,
                            icon: 'info',
                            title: 'Tiada perubahan dibuat',
                            text: 'Tiada perubahan dibuat pada maklumat penyelenggaraan aset.',
                            confirmButtonText: 'OK',
                        });
                        return;
                    }
                }
            }

            const assetStatus = document.getElementById(
                assetCategory === 'network' ? 'editHardwareStatus' : 'editAssetStatus'
            );
            const originalStatusName = assetCategory === 'network' ? 'hardware_status' : 'asset_status';
            const originalStatus = originalGeneralValues
                ? JSON.parse(originalGeneralValues).find(([name]) => name === originalStatusName)?.[1]
                : null;
            const preserveAssetStatus = document.getElementById('editPreserveAssetStatus');
            if (preserveAssetStatus) {
                preserveAssetStatus.disabled = !(
                    assetEditForm.dataset.editMode === 'general'
                    && originalStatus != null
                    && assetStatus
                    && !assetStatus.disabled
                    && assetStatus.value === originalStatus
                    && assetStatus.value !== 'Dilupuskan'
                );
            }
            const isDisposingAsset = ['Hardware_Accessories', 'network', 'server'].includes(assetCategory)
                && assetEditForm.dataset.editMode === 'general'
                && assetStatus
                && !assetStatus.disabled
                && assetStatus.value === 'Dilupuskan'
                && originalStatus !== 'Dilupuskan';
            const isCompletingComplaint = !completionStatus.disabled
                && completionStatus.value === 'Selesai';

            if (!isDisposingAsset && !isCompletingComplaint) {
                return;
            }

            event.preventDefault();
            confirmationPending = true;

            try {
                const result = await Swal.fire({
                    target: assetEditDialog || assetEditForm,
                    icon: 'warning',
                    title: 'Sahkan kemaskini?',
                    text: isDisposingAsset
                        ? 'Adakah anda pasti mahu menukar status aset kepada Dilupuskan?'
                        : 'Sila semak semua maklumat dengan teliti. Kemaskini penyelenggaraan tidak dibenarkan selepas status ditukar kepada Selesai.',
                    showCancelButton: true,
                    confirmButtonText: 'Ya',
                    cancelButtonText: isDisposingAsset ? 'Tidak' : 'Semak semula',
                    cancelButtonColor: '#6c757d',
                    reverseButtons: false,
                    focusCancel: true,
                    allowOutsideClick: false,
                });

                if (result.isConfirmed) {
                    if (isDisposingAsset) {
                        // Muatkan dialog pelupusan dalam halaman aset dan kekalkan senarai di belakangnya.
                        try {
                            const response = await window.fetch(assetEditForm.dataset.disposalUrl, {
                                headers: { 'X-Asset-Dialog': 'disposal', Accept: 'text/html, application/json' },
                                redirect: 'error',
                            });
                            // Semak semula di pelayan kerana aduan boleh dibuka selepas senarai dimuatkan.
                            if (response.status === 409 && response.headers.get('content-type')?.includes('application/json')) {
                                const error = await response.json();
                                if (error.code === 'open_complaints') {
                                    if (originalStatus != null) {
                                        // Pulihkan status asal supaya maklumat lain masih boleh dikemas kini.
                                        assetStatus.value = originalStatus;
                                    }
                                    await showBlockedDisposal(error.message);
                                    return;
                                }
                            }
                            if (!response.ok) {
                                throw new Error(`Dialog pelupusan: ${response.status}`);
                            }

                            const template = document.createElement('template');
                            template.innerHTML = await response.text();
                            const dialog = template.content.querySelector('dialog#assetDisposalDialog');
                            if (!dialog) {
                                throw new Error('Dialog pelupusan tiada dalam respons.');
                            }

                            document.getElementById('assetDisposalDialog')?.remove();
                            document.body.append(dialog);
                            assetEditDialog?.close();
                            dialog.showModal();
                        } catch (error) {
                            await Swal.fire({
                                target: assetEditDialog || assetEditForm,
                                icon: 'error',
                                title: 'Borang pelupusan gagal dibuka',
                                text: 'Muat semula halaman aset dan cuba lagi.',
                            });
                        }
                        return;
                    }

                    confirmationApproved = true;
                    try {
                        assetEditForm.requestSubmit();
                    } finally {
                        confirmationApproved = false;
                    }
                }
            } finally {
                confirmationPending = false;
            }
        });
    }

    // Selaraskan tab aktif dan kandungan yang dipaparkan dalam dialog.
    const activateAssetDetailTab = (activeTab) => {
        const tabList = activeTab.closest('[data-asset-detail-tabs]');
        const dialog = activeTab.closest('dialog');

        if (!tabList || !dialog) {
            return;
        }

        tabList.querySelectorAll('[data-asset-detail-tab]').forEach((tab) => {
            const isActive = tab === activeTab;

            tab.setAttribute('aria-selected', String(isActive));
            tab.tabIndex = isActive ? 0 : -1;
        });

        dialog.querySelectorAll('[data-asset-detail-panel]').forEach((panel) => {
            panel.hidden = panel.dataset.assetDetailPanel !== activeTab.dataset.assetDetailTab;
        });

        // Penyegerakan juga diperlukan jika pengguna mengubah lebar paparan selepas memilih tab.
        const mobileFilter = dialog.querySelector('[data-asset-mobile-detail]');
        if (mobileFilter) {
            mobileFilter.value = activeTab.dataset.assetDetailTab;
        }
    };

    document.addEventListener('change', (event) => {
        const select = event.target;
        if (!(select instanceof HTMLSelectElement)) {
            return;
        }

        if (select.matches('[data-asset-mobile-detail]')) {
            const tab = select.closest('dialog')?.querySelector(
                `[data-asset-detail-tab="${CSS.escape(select.value)}"]:not(:disabled)`
            );
            if (tab) {
                activateAssetDetailTab(tab);
            }
        }
    });

    // Aktifkan dropdown butiran hanya selepas pengendalinya tersedia.
    if (document.body?.classList?.contains('asset-page')) {
        document.body.classList.add('asset-mobile-filters-ready');
        initAssetSubmitLoading();
    }

    document.addEventListener('click', (event) => {
        if (!(event.target instanceof Element)) {
            return;
        }

        const tab = event.target.closest('[data-asset-detail-tab]');

        if (tab && !tab.disabled) {
            activateAssetDetailTab(tab);
        }
    });

    document.addEventListener('keydown', (event) => {
        if (!(event.target instanceof Element)) {
            return;
        }

        const tab = event.target.closest('[data-asset-detail-tab]');

        if (!tab || !['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) {
            return;
        }

        const availableTabs = Array.from(
            tab.closest('[data-asset-detail-tabs]').querySelectorAll('[data-asset-detail-tab]:not(:disabled)')
        );
        const currentIndex = availableTabs.indexOf(tab);

        if (currentIndex === -1) {
            return;
        }

        event.preventDefault();
        const nextIndex = event.key === 'Home'
            ? 0
            : event.key === 'End'
                ? availableTabs.length - 1
                : (currentIndex + (event.key === 'ArrowRight' ? 1 : -1) + availableTabs.length)
                    % availableTabs.length;
        const nextTab = availableTabs[nextIndex];

        nextTab.focus();
        activateAssetDetailTab(nextTab);
    });
}
