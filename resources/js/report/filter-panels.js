// Muatkan semula panel Laporan dan Analisis apabila penapis atau halaman senarai berubah.

import { closeReportSelects, enhanceReportSelects, focusReportFilter, reportFilterAtFocus, syncReportSelects } from './limited-selects.js';

const reportListFilterNames = ['per_page'];
const reportSortParameters = ['sort_by', 'sort'];
const reportDraftFields = ['form_type', 'asset_id', 'complaint_id'];

// Lukis semula carta trend yang menerima data baharu selepas penapisan.
function initReportFilterCharts(container, showChartError) {
    container.querySelectorAll('[data-report-filter-chart]').forEach((chartData) => {
        const chartType = chartData.dataset.reportFilterChart;

        if (chartType !== 'monthly' && chartType !== 'maintenance') {
            return;
        }

        const chartElement = document.getElementById(
            chartType === 'maintenance' ? 'monthlyMaintenanceCostChart' : 'monthlyComplaintChart'
        );
        const chartContainer = document.getElementById(
            chartType === 'maintenance' ? 'maintenanceCostChartContainer' : 'monthlyComplaintChartContainer'
        );
        const chartError = document.getElementById(
            chartType === 'maintenance' ? 'maintenanceCostChartError' : 'monthlyComplaintChartError'
        );
        const chartDetails = document.getElementById(
            chartType === 'maintenance' ? 'maintenanceCostData' : 'monthlyComplaintData'
        );

        // Papar data teks apabila carta trend gagal dilukis.
        const handleChartError = (error) => {
            chartContainer.hidden = true;
            showChartError(chartError);
            chartDetails.open = true;
            console.error(`Carta ${chartType} laporan gagal dimuatkan:`, error);
        };

        if (!chartElement || !chartContainer || !chartError || !chartDetails) {
            console.error(new Error(`Elemen carta laporan "${chartType}" tidak lengkap.`));
            return;
        }

        if (typeof Chart === 'undefined') {
            handleChartError('Chart.js tidak tersedia.');
            return;
        }

        try {
            const chartRows = JSON.parse(chartData.textContent);
            const labels = chartRows.map((row) => row.label);
            const values = chartRows.map((row) => row.jumlah);
            const isMaintenanceChart = chartType === 'maintenance';
            // Format nilai kos dalam ringgit untuk skala atau butiran carta.
            const formatRinggit = (value) => `RM ${new Intl.NumberFormat('ms-MY', {
                minimumFractionDigits: 2,
                maximumFractionDigits: 2,
            }).format(value)}`;

            new Chart(chartElement, {
                type: 'line',
                data: {
                    labels,
                    datasets: [{
                        label: isMaintenanceChart ? 'Kos penyelenggaraan' : 'Bilangan aduan',
                        data: values,
                    }],
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    animation: false,
                    interaction: { mode: 'index', intersect: false },
                    ...(isMaintenanceChart
                        ? {
                            plugins: {
                                tooltip: {
                                    callbacks: {
                                        label: (context) => formatRinggit(context.parsed.y),
                                    },
                                },
                            },
                            scales: {
                                y: {
                                    beginAtZero: true,
                                    ticks: { callback: formatRinggit },
                                },
                            },
                        }
                        : {
                            scales: {
                                y: {
                                    beginAtZero: true,
                                    ticks: { precision: 0 },
                                },
                            },
                        }),
                },
            });
        } catch (error) {
            handleChartError(error);
        }
    });
}

// Tunjukkan makluman untuk log masuk semula apabila sesi tamat.
export function showReportSessionExpired() {
    const message = document.getElementById('reportSessionExpired');
    if (message) {
        message.hidden = false;
    }
}

// Pasang penapis dan pagination yang menggantikan panel sahaja.
export function initReportFilters(showSystemAlert, showChartError, chartsReady = () => true) {
    const reportContent = document.querySelector('.report-page .dash-content');
    const status = document.getElementById('reportFilterStatus');
    const errorMessage = document.getElementById('reportFilterError');
    const retryButton = document.getElementById('reportFilterRetry');

    if (!reportContent || !status || !errorMessage || !retryButton) {
        return;
    }

    const activeRequests = new Map();
    const failedRequests = new Map();
    let reportUrl = new URL(window.location.href);
    // Pautan lama masih boleh membuka laporan dengan aset dan aduan yang dipilih.
    reportUrl.searchParams.delete('asset_search');
    reportUrl.searchParams.delete('asset_page');
    let statusTimer;

    enhanceReportSelects(document.getElementById('reportGenerator'));

    // Selaraskan medan tersembunyi supaya pilihan kekal apabila borang lain digunakan.
    const syncHiddenFilters = () => {
        document.querySelectorAll(
            '.report-page form[data-report-fragment] input[type="hidden"][name]'
        ).forEach((input) => {
            const value = reportUrl.searchParams.get(input.name);

            if (value !== null) {
                input.value = value;
            }
        });
    };

    const sectionForPanel = (panelId) => panelId === 'reportGenerator' ? 'laporan' : 'analisis';
    const currentSection = () => new URL(window.location.href).searchParams.get('section') || 'laporan';
    const hasVisibleRequest = () => Array.from(activeRequests.keys())
        .some((panelId) => sectionForPanel(panelId) === currentSection());

    // Paparkan status hanya untuk permintaan penapis tab semasa.
    const updateBusyStatus = () => {
        if (hasVisibleRequest()) {
            status.hidden = false;
            status.textContent = 'Laporan diproses...';
        } else if (status.textContent === 'Laporan diproses...') {
            status.hidden = true;
            status.textContent = '';
        }
    };

    // Paparkan ralat dan butang cuba lagi untuk tab semasa sahaja.
    const updateErrorFeedback = () => {
        const failure = failedRequests.get(currentSection());
        errorMessage.hidden = !failure?.showInline;
        retryButton.hidden = !failure;
    };

    // Kosongkan mesej tab sebelumnya dan tampilkan status tab yang baru dipilih.
    const refreshStatus = () => {
        window.clearTimeout(statusTimer);
        status.hidden = true;
        status.textContent = '';
        updateBusyStatus();
        updateErrorFeedback();
    };

    // Muatkan panel dan kembalikan paparan ke posisi asal. Simpan fokus dan draf jika masih berkaitan.
    const loadReportPanel = async (panelId, listChanged = false, pagination = null, sortLink = null) => {
        // Minta panel yang betul walaupun staf sudah bertukar tab.
        const requestUrl = new URL(reportUrl);
        const section = sectionForPanel(panelId);
        requestUrl.searchParams.set('section', section);
        if (pagination) {
            requestUrl.searchParams.set('reports_page', pagination.page);
        }
        if (sortLink) {
            const sortUrl = new URL(sortLink.href);
            for (const name of reportSortParameters) {
                const value = sortUrl.searchParams.get(name);
                if (value === null) {
                    requestUrl.searchParams.delete(name);
                } else {
                    requestUrl.searchParams.set(name, value);
                }
            }
            requestUrl.searchParams.delete('reports_page');
        }

        const previousRequest = activeRequests.get(panelId);
        const paginationUrl = pagination ? requestUrl.href : null;
        // Jika Enter ditekan semasa halaman yang sama sedang dimuatkan, jangan hantar permintaan lagi.
        if (paginationUrl && previousRequest?.paginationUrl === paginationUrl) {
            return;
        }
        previousRequest?.controller.abort();

        const request = new AbortController();
        activeRequests.set(panelId, { controller: request, paginationUrl });
        const pendingPanel = document.getElementById(panelId);
        pendingPanel?.setAttribute('aria-busy', 'true');
        if (panelId === 'reportGenerator' && !listChanged) {
            const submitButton = pendingPanel?.querySelector('.report-submit-button');
            if (submitButton) {
                // Elakkan penjanaan berdasarkan pratonton penapis sebelumnya.
                submitButton.disabled = true;
            }
        }
        failedRequests.delete(section);
        updateErrorFeedback();
        window.clearTimeout(statusTimer);
        updateBusyStatus();

        try {
            const response = await fetch(requestUrl, {
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-Report-Fragment': panelId,
                },
                signal: request.signal,
            });

            if (response.status === 401) {
                if (!request.signal.aborted) {
                    closeReportSelects();
                    showReportSessionExpired();
                }
                return;
            }

            if (!response.ok) {
                throw new Error(`Penapis laporan gagal (${response.status}).`);
            }

            const responseDocument = new DOMParser().parseFromString(
                await response.text(),
                'text/html'
            );
            const updatedPanel = responseDocument.getElementById(panelId);
            const currentPanel = document.getElementById(panelId);

            if (!updatedPanel || !currentPanel) {
                throw new Error(`Panel laporan "${panelId}" tiada dalam respons.`);
            }

            if (request.signal.aborted) {
                return;
            }

            // Lepaskan carta lama sebelum panel dan canvas diganti.
            if (typeof Chart !== 'undefined') {
                currentPanel.querySelectorAll('canvas').forEach((canvas) => {
                    Chart.getChart(canvas)?.destroy();
                });
            }

            const focusedFilter = reportFilterAtFocus(document.activeElement);
            const restoreFocus = focusedFilter && currentPanel.contains(focusedFilter);
            const restorePaginationFocus = pagination && document.activeElement === pagination.control;
            const restoreSortFocus = sortLink && document.activeElement === sortLink;
            const scrollPosition = reportContent.scrollTop;
            if (panelId === 'reportGenerator') {
                // Tutup pilihan yang terbuka sebelum menggantikan panel laporan.
                enhanceReportSelects(updatedPanel);
            }
            let focusedDraft = null;
            if (listChanged) {
                const currentDraft = currentPanel.querySelector('.report-submit')?.elements;
                const updatedDraft = updatedPanel.querySelector('.report-submit')?.elements;

                // Kekalkan nama yang sedang ditaip selagi laporan masih untuk borang, aset dan aduan yang sama.
                if (currentDraft?.name && updatedDraft?.name
                    && reportDraftFields.every((field) => currentDraft[field]?.value === updatedDraft[field]?.value)) {
                    updatedDraft.name.value = currentDraft.name.value;
                    if (document.activeElement === currentDraft.name) {
                        focusedDraft = [updatedDraft.name, currentDraft.name.selectionStart, currentDraft.name.selectionEnd];
                    }
                }
            }
            currentPanel.replaceWith(updatedPanel);
            if (chartsReady()) {
                initReportFilterCharts(updatedPanel, showChartError);
            }
            if (focusedDraft) {
                const [input, start, end] = focusedDraft;
                input.focus({ preventScroll: true });
                input.setSelectionRange(start, end);
            } else if (restoreFocus) {
                // Kembalikan fokus ke penapis tanpa mengubah posisi paparan.
                focusReportFilter(updatedPanel.querySelector(`select[name="${CSS.escape(focusedFilter.name)}"]`));
            } else if (restorePaginationFocus) {
                const nextLink = pagination.linkLabel
                    ? updatedPanel.querySelector(`.record-pagination-nav a[aria-label="${CSS.escape(pagination.linkLabel)}"]`)
                    : null;
                (nextLink ?? updatedPanel.querySelector('[data-pagination-toggle]'))?.focus({ preventScroll: true });
            } else if (restoreSortFocus) {
                const key = CSS.escape(sortLink.dataset.reportSortColumn);
                const layout = sortLink.hasAttribute('data-report-sort-mobile')
                    ? '[data-report-sort-mobile]' : ':not([data-report-sort-mobile])';
                updatedPanel.querySelector(`[data-report-sort-column="${key}"]${layout}`)?.focus({ preventScroll: true });
            }
            reportContent.scrollTop = scrollPosition;

            if (pagination) {
                reportUrl.searchParams.set('reports_page', pagination.page);
            }
            if (sortLink) {
                // Gunakan susunan baharu hanya selepas jadual berjaya dikemas kini.
                for (const name of reportSortParameters) {
                    const value = requestUrl.searchParams.get(name);
                    if (value === null) {
                        reportUrl.searchParams.delete(name);
                    } else {
                        reportUrl.searchParams.set(name, value);
                    }
                }
                reportUrl.searchParams.delete('reports_page');
            }
            // Kekalkan tab semasa jika pengguna menukarnya semasa penapis dimuatkan.
            const historyUrl = new URL(reportUrl);
            historyUrl.searchParams.set('section', currentSection());
            window.history.replaceState(
                window.history.state,
                '',
                `${historyUrl.pathname}${historyUrl.search}${historyUrl.hash}`
            );
            if (section === currentSection()) {
                status.hidden = false;
                status.textContent = 'Selesai.';
                statusTimer = window.setTimeout(() => {
                    status.hidden = true;
                }, 1800);
            }
        } catch (error) {
            // Abaikan ralat daripada permintaan yang sudah dibatalkan.
            if (request.signal.aborted || error.name === 'AbortError') {
                return;
            }

            console.error(error);
            closeReportSelects();
            if (listChanged) {
                const filters = pendingPanel?.querySelector('#report-list-filters')?.elements;
                for (const name of reportListFilterNames) {
                    const select = filters?.[name];
                    const applied = select && Array.from(select.options).find((option) => option.defaultSelected);
                    if (applied) {
                        // Pulihkan pilihan penapis yang sepadan dengan jadual yang masih dipaparkan.
                        select.value = applied.value;
                        reportUrl.searchParams.set(name, applied.value);
                    }
                }
                syncHiddenFilters();
            }
            // Cuba semula permintaan dengan pilihan penapis atau nombor halaman yang gagal dimuatkan.
            const retryRequest = () => {
                if (listChanged) {
                    for (const name of reportListFilterNames) {
                        const value = requestUrl.searchParams.get(name);
                        if (value !== null) {
                            reportUrl.searchParams.set(name, value);
                        }
                    }
                }
                return loadReportPanel(panelId, listChanged, pagination, sortLink);
            };
            const failure = { retry: retryRequest, showInline: section !== currentSection() };
            failedRequests.set(section, failure);
            updateErrorFeedback();
            // Jika staf sudah bertukar tab, tunjukkan mesej apabila tab asal dibuka semula.
            if (failure.showInline) {
                return;
            }

            // Butang cuba lagi kekal tersedia selepas mesej ditutup.
            showSystemAlert({
                icon: 'error',
                title: 'Penapis laporan gagal',
                text: errorMessage.textContent.trim(),
                confirmButtonText: 'OK',
            }).catch((alertError) => {
                if (failedRequests.get(section) === failure) {
                    failure.showInline = true;
                    updateErrorFeedback();
                }
                console.error('Alert penapis gagal dipaparkan:', alertError);
            });
        } finally {
            if (activeRequests.get(panelId)?.controller === request) {
                activeRequests.delete(panelId);
                document.getElementById(panelId)?.removeAttribute('aria-busy');
                updateBusyStatus();
            }
        }
    };

    reportContent.addEventListener('click', (event) => {
        const paginationLink = event.target.closest?.('#reportGenerator .record-pagination-nav a.record-pagination-control[href]');
        const sortLink = paginationLink ? null : event.target.closest?.('#reportGenerator a[data-report-sort-column][href]');
        const link = paginationLink ?? sortLink;
        if (!link || event.defaultPrevented || event.button > 0
            || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) {
            return;
        }

        // Muatkan senarai sahaja supaya posisi paparan dan draf laporan kekal.
        event.preventDefault();
        if (sortLink) {
            loadReportPanel('reportGenerator', true, null, sortLink);
            return;
        }
        const page = new URL(link.href).searchParams.get('reports_page') ?? '1';
        loadReportPanel('reportGenerator', true, { page, control: link, linkLabel: link.getAttribute('aria-label') });
    });

    reportContent.addEventListener('report:page-jump', (event) => {
        if (event.target.id !== 'report-page-jump-form') {
            return;
        }

        // Taip nombor atau tekan Enter untuk membuka halaman tanpa muat semula paparan.
        event.preventDefault();
        loadReportPanel('reportGenerator', true, {
            page: event.detail.page,
            control: event.target.querySelector('input[name="page"]'),
        });
    });

    reportContent.addEventListener('change', (event) => {
        if (!(event.target instanceof HTMLSelectElement)) {
            return;
        }

        const filter = event.target;
        const form = filter.form;
        const panelId = form?.dataset.reportFragment;

        if (!form || !panelId || !document.getElementById(panelId)) {
            return;
        }

        const isReportGenerator = panelId === 'reportGenerator';
        const listChanged = form.hasAttribute?.('data-report-list-filters') ?? false;
        if (isReportGenerator && !listChanged) {
            const { form_type: formType, asset_id: asset, complaint_id: complaint } = form.elements;
            const isBlankForm = formType.value === 'KEW.PA-10(Kosong)';

            // Kod aduan mesti sepadan dengan aset dan jenis borang semasa.
            if (filter === formType || filter === asset) {
                complaint.value = '';
                complaint.disabled = true;
            }
            asset.disabled = isBlankForm;
            if (isBlankForm) {
                asset.value = '';
            }
            syncReportSelects(form);
        }

        reportUrl.searchParams.set('section', isReportGenerator ? 'laporan' : 'analisis');
        // Medan per_page berada di sebelah ringkasan dan dikaitkan kepada borang melalui atribut form.
        const selects = listChanged
            ? reportListFilterNames.map((name) => form.elements.namedItem(name))
            : form.querySelectorAll('select[name]');
        selects.forEach((select) => {
            if (select.disabled) {
                reportUrl.searchParams.delete(select.name);
            } else {
                reportUrl.searchParams.set(select.name, select.value);
            }
        });
        // Kembali ke halaman pertama apabila penapis berkaitan berubah.
        if (form.dataset.reportResetPage) {
            reportUrl.searchParams.delete(form.dataset.reportResetPage);
        }
        syncHiddenFilters();
        loadReportPanel(panelId, listChanged);
    });

    retryButton.addEventListener('click', () => {
        failedRequests.get(currentSection())?.retry();
    });

    // Lukis carta penapis dalam kandungan Laporan yang sedang dipaparkan.
    const renderCharts = () => initReportFilterCharts(reportContent, showChartError);
    if (chartsReady()) {
        renderCharts();
    }

    return { renderCharts, refreshStatus };
}
