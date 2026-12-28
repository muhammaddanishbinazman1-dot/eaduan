// Urus senarai, dialog butiran dan mesej untuk halaman Aset.

import { Swal, showSystemAlert } from './app.js';
import { initAssetCreateForm } from './asset-create-form.js';
import { initAssetForms } from './asset-forms.js';
import { loadAssetComplaintOptions } from './asset-complaint-options.js';
import { createAssetDialogLoader, restoreAssetListPosition, showAssetActionFeedback, showAssetFeedback } from './asset-interactions.js';

function initAssetPage() {
    const state = document.getElementById('asset-page-state');
    if (!state) {
        return;
    }
    const pageState = JSON.parse(state.textContent);
    const { assetValidationErrors } = pageState;

    // Hadkan paparan pilihan tahun tanpa membuang tahun lama.
    const yearSelect = document.querySelector('#asset-list-search select[name="year"]');
    if (yearSelect) {
        const picker = document.createElement('details');
        const heading = document.createElement('summary');
        const list = document.createElement('div');
        picker.className = 'asset-year-picker';
        list.className = 'asset-year-options';
        list.setAttribute('aria-label', 'Pilihan tahun aset diterima');

        Array.from(yearSelect.options).forEach((option, index) => {
            const button = document.createElement('button');
            button.type = 'button';
            button.addEventListener('click', () => {
                picker.open = false;
                heading.focus({ preventScroll: true });
                if (yearSelect.selectedIndex !== index) {
                    yearSelect.selectedIndex = index;
                    syncYearPicker();
                    yearSelect.dispatchEvent(new Event('change', { bubbles: true }));
                }
            });
            list.append(button);
        });

        function syncYearPicker() {
            const options = Array.from(yearSelect.options);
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

    const assetScrollStorageKey = 'asset-list-scroll-position';
    const assetScrollPanel = document.querySelector('.dash-content.staff-content');
    const dialogLoader = createAssetDialogLoader();
    let pendingInventoryDialog;

    // Gunakan delegasi supaya pilihan yang dirender semula oleh carian masih boleh dihantar.
    document.addEventListener('change', function (event) {
        const field = event.target;
        if (field instanceof HTMLSelectElement && field.matches('[data-asset-list-submit]')) {
            field.form?.requestSubmit();
        }
    });

    // Segerakkan pautan tab desktop dan pilihan kategori telefon dengan hasil yang sudah dimuatkan.
    const assetListResults = document.getElementById('assetResults');
    if (assetListResults) {
        new MutationObserver(() => {
            dialogLoader.discardDisconnected();
            if (pendingInventoryDialog && !pendingInventoryDialog.row.isConnected) {
                pendingInventoryDialog.request.abort();
            }
            const pageSize = assetListResults.querySelector('.asset-page-size');
            if (!pageSize) {
                return;
            }

            const listOptions = {
                sort: pageSize.dataset.assetListSort,
                per_page: pageSize.value !== '10' ? pageSize.value : '',
                year: pageSize.dataset.assetListYear,
            };
            document.querySelectorAll('[data-asset-category-tab]').forEach((tab) => {
                const url = new URL(tab.href);
                Object.entries(listOptions).forEach(([name, value]) => {
                    if (value) {
                        url.searchParams.set(name, value);
                    } else {
                        url.searchParams.delete(name);
                    }
                });
                tab.href = url.href;
            });

            // Borang kemas kini dan pembaharuan berada di luar serpihan yang diganti.
            const params = new URLSearchParams(window.location.search);
            const search = params.get('q') ?? '';
            document.querySelectorAll('#assetEditForm, #assetLicenseRenewForm').forEach((form) => {
                form.elements.namedItem('return_sort').value = listOptions.sort ?? '';
                form.elements.namedItem('return_per_page').value = listOptions.per_page;
                form.elements.namedItem('return_page').value = assetListResults.dataset.livePage ?? '1';
                form.elements.namedItem('return_q').value = search.trim();

                  // Kekalkan tahun yang dipilih apabila borang dihantar selepas senarai ditapis.
                const returnYear = form.elements.namedItem('return_year');
                if (returnYear) {
                    returnYear.value = listOptions.year ?? '';
                }

                // Bawa penapis yang sedang digunakan jika borang menyimpan status pulang.
                const returnStatus = form.elements.namedItem('return_status');
                if (returnStatus) {
                    returnStatus.value = params.get('status') ?? 'all';
                }
            });
        }).observe(assetListResults, { childList: true });
    }

    window.addEventListener('submit', function (event) {
        if (!event.defaultPrevented && event.target.matches('[data-preserve-asset-position]')) {
            // Simpan posisi dalam panel Aset dan dalam tetingkap untuk paparan telefon.
            try {
                sessionStorage.setItem(assetScrollStorageKey, JSON.stringify({
                    panelY: assetScrollPanel?.scrollTop ?? 0,
                    y: window.scrollY,
                    url: window.location.pathname + window.location.search,
                    savedAt: Date.now(),
                }));
            } catch (error) {
                // Borang masih boleh dihantar jika pelayar menyekat storan sesi.
            }
        }
    });

    // Paparkan nama dan kod aset dahulu, kemudian isi dialog dengan respons ringkasan.
    async function openDeferredAssetDialog(row) {
        const results = row.closest('#assetResults');
        const dialog = document.getElementById('assetDetailLoading')?.content.firstElementChild.cloneNode(true);
        if (!dialog || !results) {
            window.location.assign(row.dataset.detailUrl);
            return;
        }

        const title = dialog.querySelector('[data-asset-loading-title]');
        title.id = `${row.dataset.detailDialog}-title`;
        title.textContent = row.querySelector('[data-card-field="title"]')?.textContent.trim()
            || row.dataset.detailCode;
        dialog.querySelector('[data-asset-loading-code]').textContent = row.dataset.detailCode;
        dialog.id = row.dataset.detailDialog;
        dialog.setAttribute('aria-labelledby', title.id);
        dialog.querySelector('[data-close-dialog]').dataset.closeDialog = dialog.id;

        const request = new AbortController();
        pendingInventoryDialog = { row, request };
        dialog.addEventListener('close', () => request.abort(), { once: true, signal: request.signal });
        row.setAttribute('aria-busy', 'true');
        results.append(dialog);
        dialog.showModal();

        let loaded = false;
        try {
            const summary = await dialogLoader.load(row, request.signal);
            if (!dialog.open || !row.isConnected || request.signal.aborted) {
                return;
            }

            dialog.dataset.assetId = summary.dataset.assetId;
            dialog.replaceChildren(...summary.childNodes);
            dialog.querySelector('[data-close-dialog]')?.focus({ preventScroll: true });
            dialog.removeAttribute('aria-busy');
            loaded = true;
        } catch {
            if (dialog.open && row.isConnected && !request.signal.aborted) {
                window.location.assign(row.dataset.detailUrl);
            }
        } finally {
            row.removeAttribute('aria-busy');
            request.abort();
            pendingInventoryDialog = null;
            if (!loaded) {
                dialog.close();
                dialog.remove();
            }
        }

        // Pilihan aduan dimuatkan selepas ringkasan supaya dialog boleh dibaca dahulu.
        if (loaded) {
            loadAssetComplaintOptions(dialog, row.dataset.detailUrl);
        }
    }

    function bukaMaklumatAset(row) {
        if (pendingInventoryDialog || document.querySelector('dialog[open]')) {
            return;
        }

        const dialog = document.getElementById(row.dataset.detailDialog);
        if (!dialog && row.dataset.detailUrl) {
            openDeferredAssetDialog(row);
            return;
        }
        if (!dialog) {
            return;
        }
        dialogLoader.discard();

        const detailComplaintSelect = dialog.querySelector(
            'select[name^="detail_complaint_id["]'
        );

        if (detailComplaintSelect && detailComplaintSelect.value !== 'all') {
            const url = new URL(window.location.href);

            url.searchParams.delete(
                `detail_complaint_id[${dialog.dataset.assetId}]`
            );
            url.searchParams.set('open_asset', dialog.dataset.assetId);
            window.location.assign(url);

            return;
        }

        dialog.showModal();
    }

    function prefetchInventoryDialog(event) {
        const row = event.target.closest('tr[data-detail-url]');
        if (
            row
            && !pendingInventoryDialog
            && !document.getElementById(row.dataset.detailDialog)
            && !document.querySelector('dialog[open]')
        ) {
            dialogLoader.prefetch(row);
        }
    }

    document.addEventListener('pointerover', prefetchInventoryDialog);
    document.addEventListener('focusin', prefetchInventoryDialog);
    document.addEventListener('asset-inventory-refresh', dialogLoader.discard);
    document.addEventListener('visibilitychange', function () {
        if (document.visibilityState === 'hidden') {
            dialogLoader.discard();
        }
    });
    window.addEventListener('pagehide', dialogLoader.discard);

    document.addEventListener('click', function (event) {
        const closeButton = event.target.closest('[data-close-dialog]');

        if (closeButton) {
            document.getElementById(closeButton.dataset.closeDialog)?.close();
            return;
        }

        const row = event.target.closest('tr[data-detail-dialog]');

        if (
            row
            && !event.target.closest('a, button, input, select, textarea, summary, form')
        ) {
            bukaMaklumatAset(row);
        }
    });

    document.addEventListener('keydown', function (event) {
        const row = event.target.closest('tr[data-detail-dialog]');

        if (
            row
            && !event.target.closest('a, button, input, select, textarea, summary, form')
            && (event.key === 'Enter' || event.key === ' ')
        ) {
            event.preventDefault();
            bukaMaklumatAset(row);
        }
    });

    // Papar butiran untuk kod aduan yang dipilih dalam dialog penyelenggaraan.
    document.addEventListener('change', function (event) {
        if (!event.target.matches('[data-maintenance-complaint-select]')) {
            return;
        }

        const section = event.target.closest('.asset-detail-section');

        section.querySelectorAll('[data-maintenance-complaint]').forEach(function (panel) {
            panel.hidden = panel.dataset.maintenanceComplaint !== event.target.value;
        });
    });

    // Utamakan dialog pelupusan apabila pelayan mengembalikan ralat borang.
    const assetDialogToRestore = document.getElementById('assetDisposalDialog')
        || document.querySelector('dialog[data-open-on-load]');

    if (assetDialogToRestore) {
        assetDialogToRestore.showModal();
    }

    window.addEventListener('load', function () {
        restoreAssetListPosition(window, assetScrollPanel, assetScrollStorageKey);
    });

    document.addEventListener('DOMContentLoaded', async function () {
        try {
            const feedback = showAssetFeedback(showSystemAlert, document, assetValidationErrors);
            window.releaseAssetFeedbackGuard?.();
            await feedback;
        } catch (error) {
            window.releaseAssetFeedbackGuard?.();
            document.querySelectorAll(
                '#assetSessionErrorFallback, #assetStatusUpdatedFallback, #assetStatusErrorFallback, ' +
                '#completedStatusErrorFallback, #assetValidationErrorFallback, #assetDisposalErrorFallback, span.asset-error'
            ).forEach(function (element) {
                element.hidden = false;
            });
            console.error('Alert aset gagal dimulakan:', error);
        }

        await showAssetActionFeedback(showSystemAlert, document, assetDialogToRestore, pageState);
    });
    initAssetCreateForm(pageState.oldInput.form_source);
    initAssetForms(pageState, Swal);
}

initAssetPage();
