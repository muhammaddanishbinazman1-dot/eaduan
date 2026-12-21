// Mulakan tab Laporan dan Analisis, muatkan Chart.js apabila perlu dan urus pautan pratonton.

import { initAssetStatusSwitch, initReportSectionSwitch, initReportStaticCharts } from './static-charts.js';
import { initReportFilters, showReportSessionExpired } from './filter-panels.js';

// Muatkan Chart.js daripada templat apabila pengguna membuka Analisis.
function loadChartLibrary() {
    const source = document.getElementById('reportChartLibrary')?.content.querySelector('script');
    if (!source) {
        return Promise.resolve();
    }

    return new Promise((resolve) => {
        // Salin tag skrip daripada templat dan mula memuatkan pustaka carta.
        const start = () => {
            const script = document.createElement('script');
            for (const { name, value } of source.attributes) {
                script.setAttribute(name, value);
            }

            // Selesaikan proses menunggu pustaka carta dan hentikan pemasa.
            const finish = () => {
                window.clearTimeout(timeout);
                resolve();
            };
            // Jika CDN tidak menjawab, paparkan jadual data melalui laluan ralat carta sedia ada.
            const timeout = window.setTimeout(() => {
                script.remove();
                finish();
            }, 10000);

            script.addEventListener('load', finish, { once: true });
            script.addEventListener('error', finish, { once: true });
            document.head.append(script);
        };

        // Carta boleh menyusul kemudian supaya CDN tidak melanjutkan masa pemuatan halaman.
        if (document.readyState === 'complete') {
            start();
        } else {
            window.addEventListener('load', start, { once: true });
        }
    });
}

// Ambil kandungan Analisis dan paparkan pilihan cuba lagi jika permintaan gagal.
async function loadAnalysisPanel(analysis, status, retryButton) {
    const url = new URL(window.location.href);
    url.searchParams.set('section', 'analisis');
    const retryHadFocus = document.activeElement === retryButton;
    const request = new AbortController();
    const timeout = window.setTimeout(() => request.abort(), 15000);
    status.textContent = 'Memuatkan analisis…';
    retryButton.hidden = true;
    analysis.setAttribute('aria-busy', 'true');

    try {
        const response = await fetch(url, {
            headers: {
                Accept: 'text/html',
                'X-Requested-With': 'XMLHttpRequest',
                'X-Report-Fragment': 'analysisSection',
            },
            signal: request.signal,
        });
        if (response.status === 401) {
            status.textContent = '';
            showReportSessionExpired();
            return false;
        }

        const panel = response.ok && !response.redirected
            ? new DOMParser().parseFromString(await response.text(), 'text/html').getElementById(analysis.id)
            : null;
        if (!panel) {
            throw new Error('Panel analisis tiada dalam respons.');
        }

        // Kekalkan elemen tab supaya keadaan tersembunyi dan pengendali klik terus berfungsi.
        analysis.replaceChildren(...panel.childNodes);
        if (retryHadFocus && !analysis.hidden) {
            analysis.focus({ preventScroll: true });
        }
        return true;
    } catch (error) {
        status.textContent = 'Analisis tidak dapat dimuatkan. Sila cuba lagi.';
        retryButton.hidden = false;
        if (retryHadFocus && !analysis.hidden) {
            retryButton.focus({ preventScroll: true });
        }
        console.error('Gagal memuatkan panel analisis:', error);
        return false;
    } finally {
        window.clearTimeout(timeout);
        analysis.removeAttribute('aria-busy');
    }
}

// Pasang pertukaran tab dan mulakan carta selepas data serta pustaka sedia.
export function initReportAnalysis(showSystemAlert, showChartError) {
    let analysisRequest;
    let chartLibrary;
    let chartsInitialized = false;
    const filters = initReportFilters(showSystemAlert, showChartError, () => chartsInitialized);

    // Muatkan data Analisis apabila diperlukan dan elakkan carta dimulakan dua kali.
    const showAnalysis = async (analysis) => {
        const status = analysis.querySelector('[data-report-analysis-status]');
        if (status) {
            const retryButton = analysis.querySelector('[data-report-analysis-retry]');
            analysisRequest ??= loadAnalysisPanel(analysis, status, retryButton).finally(() => {
                analysisRequest = null;
            });
            if (!await analysisRequest || analysis.hidden) {
                return;
            }
        }

        if (chartsInitialized) {
            return;
        }

        if (!chartLibrary) {
            initAssetStatusSwitch();
            chartLibrary = loadChartLibrary();
        }
        analysis.setAttribute('aria-busy', 'true');
        await chartLibrary;
        analysis.removeAttribute('aria-busy');
        if (chartsInitialized || analysis.hidden) {
            return;
        }

        chartsInitialized = true;
        initReportStaticCharts(showChartError);
        // Baca panel semasa kerana penapis boleh bertukar sebelum skrip carta sedia.
        filters?.renderCharts();
    };

    const analysis = document.getElementById('analysisSection');
    analysis?.querySelector('[data-report-analysis-retry]')?.addEventListener('click', () => showAnalysis(analysis));
    initReportSectionSwitch(showAnalysis, filters?.refreshStatus);
}

// Buka pratonton apabila baris laporan diklik sambil mengekalkan tindakan butang yang berasingan.
export function initReportRows() {
    const reportSection = document.getElementById('reportSection');

    // Delegasi kekal berfungsi apabila penapis menggantikan senarai laporan.
    reportSection?.addEventListener('click', (event) => {
        if (!(event.target instanceof Element) || event.defaultPrevented || event.button !== 0
            || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) {
            return;
        }

        const row = event.target.closest('[data-report-open-row]');
        if (!row || event.target.closest('a, button, input, select, textarea, label, summary, form')
            || window.getSelection()?.isCollapsed === false) {
            return;
        }

        row.querySelector('a[data-report-open]')?.click();
    });
}
