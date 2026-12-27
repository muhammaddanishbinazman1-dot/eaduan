// Urus senarai, dialog butiran dan mesej untuk halaman Aset.

import { Swal, showSystemAlert } from './app.js';
import { initAssetCreateForm } from './asset-create-form.js';
import { initAssetForms } from './asset-forms.js';
import { restoreAssetListPosition, showAssetActionFeedback, showAssetFeedback } from './asset-interactions.js';

function initAssetPage() {
    const state = document.getElementById('asset-page-state');
    if (!state) {
        return;
    }
    const pageState = JSON.parse(state.textContent);
    const { assetValidationErrors } = pageState;

    const assetScrollStorageKey = 'asset-list-scroll-position';
    const assetScrollPanel = document.querySelector('.dash-content.staff-content');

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
            const pageSize = assetListResults.querySelector('.asset-page-size');
            if (!pageSize) {
                return;
            }

            const listOptions = {
                sort: pageSize.dataset.assetListSort,
                per_page: pageSize.value !== '10' ? pageSize.value : '',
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

    let pendingInventoryDialog;

    async function bukaMaklumatAset(row) {
        if (pendingInventoryDialog?.row === row) {
            return;
        }
        pendingInventoryDialog?.request.abort();
        let dialog = document.getElementById(row.dataset.detailDialog);

        // Muatkan dialog besar selepas staf memilih baris. Klik baris lain membatalkan permintaan lama.
        if (!dialog && row.dataset.detailUrl) {
            const request = new AbortController();
            pendingInventoryDialog = { row, request };
            row.setAttribute('aria-busy', 'true');

            try {
                const response = await fetch(row.dataset.detailUrl, {
                    signal: request.signal,
                    headers: { 'X-Asset-Dialog': 'inventory' },
                });
                if (!response.ok || response.redirected) {
                    throw new Error('Maklumat aset tidak dapat dimuatkan.');
                }
                const page = new DOMParser().parseFromString(await response.text(), 'text/html');
                dialog = page.getElementById(row.dataset.detailDialog);
                if (!(dialog instanceof HTMLDialogElement)) {
                    throw new Error('Dialog aset tiada dalam respons.');
                }
                if (request.signal.aborted || !row.isConnected || document.querySelector('dialog[open]')) {
                    return;
                }
                dialog.removeAttribute('data-open-on-load');
                row.closest('#assetResults').append(dialog);
            } catch {
                if (!request.signal.aborted && row.isConnected) {
                    window.location.assign(row.dataset.detailUrl);
                }
                return;
            } finally {
                row.removeAttribute('aria-busy');
                if (pendingInventoryDialog?.request === request) {
                    pendingInventoryDialog = null;
                }
            }
        }

        if (!dialog || dialog.open) {
            return;
        }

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
