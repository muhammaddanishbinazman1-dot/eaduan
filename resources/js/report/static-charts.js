// Lukis carta ringkasan Analisis dan kawal pertukaran tab serta kategori aset.

// Baca data JSON yang dihantar bersama halaman untuk carta yang diminta.
function parseChartJsonData(container, attribute, value) {
    const chartData = container.querySelector(`[${attribute}="${value}"]`);

    if (!chartData) {
        return null;
    }

    try {
        return JSON.parse(chartData.textContent);
    } catch (error) {
        console.error(`Data carta "${value}" tidak sah:`, error);
        return null;
    }
}

// Tukar tab Laporan dan Analisis dalam halaman yang sama dan selaraskan URL.
export function initReportSectionSwitch(onAnalysisShown, onSectionChanged = () => {}) {
    const container = document.querySelector('.report-switch-container');

    if (!container) {
        return;
    }

    const buttons = container.querySelectorAll('button');
    const analysis = document.getElementById('analysisSection');
    const report = document.getElementById('reportSection');
    buttons.forEach((button) => {
        button.addEventListener('click', () => {
            const showAnalysis = button.getAttribute('aria-controls') === 'analysisSection';
            if (!showAnalysis && !report.querySelector('[data-report-generator]')) {
                const url = new URL(window.location.href);
                url.searchParams.set('section', 'laporan');
                window.location.assign(url.toString());
                return;
            }
            const sectionChanged = report.hidden !== showAnalysis;
            report.hidden = showAnalysis;
            analysis.hidden = !showAnalysis;
            buttons.forEach((item) => {
                item.setAttribute('aria-pressed', String(item === button));
            });

            // Kekalkan tab pilihan apabila halaman dimuat semula.
            const url = new URL(window.location.href);
            url.searchParams.set('section', showAnalysis ? 'analisis' : 'laporan');
            window.history.replaceState(window.history.state, '', url.toString());

            if (sectionChanged) {
                onSectionChanged();
            }

            if (showAnalysis) {
                onAnalysisShown(analysis);
                if (typeof Chart !== 'undefined') {
                    analysis.querySelectorAll('canvas').forEach((canvas) => {
                        Chart.getChart(canvas)?.resize();
                    });
                }
            }
        });
    });

    container.hidden = false;
    if (!analysis.hidden) {
        onAnalysisShown(analysis);
    }
}

// Lukis carta pai bilangan aduan mengikut kategori aset.
function initPieChart(showChartError) {
    const pieData = parseChartJsonData(document, 'data-report-static-chart', 'pie');

    if (!pieData) {
        return;
    }

    const labels = pieData.labels ?? [];
    const jumlahAduan = pieData.jumlahAduan ?? [];
    const pie = document.getElementById('aduanKategoriChart');
    const legend = document.getElementById('aduanKategoriLegend');
    const canvas = document.getElementById('aduanKategoriCanvas');

    if (!pie || !legend || !canvas) {
        return;
    }

    const jumlahKeseluruhan = jumlahAduan.reduce((jumlah, nilai) => jumlah + nilai, 0);
    const warnaKategori = ['#0c447c', '#247a71', '#b57a23'];

    // Format peratus carta supaya nilai yang sangat kecil atau hampir penuh masih jelas.
    function formatPeratus(nilai) {
        if (nilai > 0 && nilai < 0.05) {
            return '<0.1%';
        }

        if (nilai < 100 && nilai > 99.95) {
            return '>99.9%';
        }

        return `${nilai.toFixed(1)}%`;
    }

    labels.forEach((label, index) => {
        const peratus = jumlahKeseluruhan > 0
            ? (jumlahAduan[index] / jumlahKeseluruhan) * 100
            : 0;
        const item = document.createElement('li');
        item.className = 'report-pie-legend-item';

        const swatch = document.createElement('span');
        swatch.className = 'report-pie-swatch';
        swatch.setAttribute('aria-hidden', 'true');

        const namaAset = document.createElement('span');
        namaAset.className = 'report-pie-name';
        namaAset.textContent = label;

        const statistik = document.createElement('strong');
        statistik.className = 'report-pie-stat';
        statistik.textContent = `${jumlahAduan[index]} aduan · ${formatPeratus(peratus)}`;

        item.append(swatch, namaAset, statistik);
        legend.append(item);
    });

    pie.setAttribute(
        'aria-label',
        `Carta pai: ${jumlahKeseluruhan} aduan daripada ${labels.length} jenis aset.`
    );

    // Sembunyikan carta pai yang gagal dan tunjukkan makluman untuk data alternatif.
    const showPieError = (error) => {
        pie.hidden = true;
        showChartError(document.getElementById('aduanKategoriChartError'));
        console.error('Carta pai laporan gagal dimuatkan:', error);
    };

    if (typeof Chart === 'undefined') {
        showPieError('Chart.js tidak tersedia.');
        return;
    }

    try {
        const chart = new Chart(canvas, {
            type: 'pie',
            data: {
                labels,
                datasets: [{
                    data: jumlahAduan,
                    backgroundColor: warnaKategori,
                    borderWidth: 0,
                }],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                animation: false,
                layout: { padding: { left: 48, right: 48, top: 20, bottom: 20 } },
                plugins: {
                    legend: { display: false },
                },
            },
            plugins: [{
                id: 'reportPiePercentages',
                // Letakkan label dan garisan penunjuk selepas sektor carta pai dilukis.
                afterDatasetsDraw(activeChart) {
                    const { ctx, width, height } = activeChart;
                    const sisi = { kiri: [], kanan: [] };

                    activeChart.getDatasetMeta(0).data.forEach((arc, index) => {
                        if (jumlahAduan[index] === 0) {
                            return;
                        }

                        const sudut = (arc.startAngle + arc.endAngle) / 2;
                        const x = arc.x + Math.cos(sudut) * arc.outerRadius;
                        const y = arc.y + Math.sin(sudut) * arc.outerRadius;
                        const sebelahKanan = Math.cos(sudut) >= 0;

                        sisi[sebelahKanan ? 'kanan' : 'kiri'].push({
                            x,
                            y,
                            teks: formatPeratus((jumlahAduan[index] / jumlahKeseluruhan) * 100),
                        });
                    });

                    ctx.save();
                    ctx.font = '12px sans-serif';
                    ctx.textBaseline = 'middle';
                    ctx.fillStyle = '#000';
                    ctx.strokeStyle = '#777';
                    ctx.lineWidth = 1;

                    Object.entries(sisi).forEach(([sebelah, items]) => {
                        items.sort((a, b) => a.y - b.y);
                        const jarak = 18;
                        const posisi = items.map((item, index) =>
                            Math.max(10 + (index * jarak), item.y)
                        );

                        for (let index = posisi.length - 1; index >= 0; index--) {
                            posisi[index] = Math.min(
                                posisi[index],
                                height - 10 - ((posisi.length - 1 - index) * jarak)
                            );
                            if (index > 0) {
                                posisi[index - 1] = Math.min(posisi[index - 1], posisi[index] - jarak);
                            }
                        }

                        items.forEach((item, index) => {
                            const kanan = sebelah === 'kanan';
                            const textX = kanan ? width - 2 : 2;
                            const lineX = kanan ? width - 45 : 45;
                            ctx.textAlign = kanan ? 'right' : 'left';
                            ctx.beginPath();
                            ctx.moveTo(item.x, item.y);
                            ctx.lineTo(lineX, posisi[index]);
                            ctx.stroke();
                            ctx.fillText(item.teks, textX, posisi[index]);
                        });
                    });
                    ctx.restore();
                },
            }],
        });

        legend.querySelectorAll('.report-pie-swatch').forEach((swatch, index) => {
            swatch.style.backgroundColor = chart.getDatasetMeta(0).data[index].options.backgroundColor;
        });
    } catch (error) {
        showPieError(error);
    }
}

// Lukis carta daripada data yang diberi atau buka senarai data apabila carta gagal.
function initGenericReportChart(id, containerId, errorId, dataId, config, showChartError) {
    // Tunjukkan mesej dan data teks bagi carta yang gagal.
    const showError = (error) => {
        document.getElementById(containerId).hidden = true;
        showChartError(document.getElementById(errorId));
        document.getElementById(dataId).open = true;
        console.error(`Carta ${id} gagal dimuatkan:`, error);
    };

    if (typeof Chart === 'undefined') {
        showError('Chart.js tidak tersedia.');
        return;
    }

    try {
        new Chart(document.getElementById(id), config);
    } catch (error) {
        showError(error);
    }
}

// Sediakan carta aset yang paling kerap diadu dan pecahan status aduan.
function initStaticAnalysisCharts(showChartError) {
    const assetChartData = parseChartJsonData(document, 'data-report-static-chart', 'asset-main');
    if (assetChartData) {
        initGenericReportChart(
            'assetComplaintChart',
            'assetComplaintChartContainer',
            'assetComplaintChartError',
            'assetComplaintData',
            {
                type: 'bar',
                data: {
                    labels: assetChartData.map((rekod) => rekod.label),
                    datasets: [{
                        label: 'Bilangan aduan',
                        data: assetChartData.map((rekod) => rekod.jumlah),
                        minBarLength: 3,
                    }],
                },
                options: {
                    indexAxis: 'y',
                    responsive: true,
                    maintainAspectRatio: false,
                    animation: false,
                    scales: { x: { beginAtZero: true, ticks: { precision: 0 } } },
                },
            },
            showChartError
        );
    }

    const statusChartData = parseChartJsonData(document, 'data-report-static-chart', 'status-breakdown');
    if (statusChartData) {
        initGenericReportChart(
            'complaintStatusChart',
            'complaintStatusChartContainer',
            'complaintStatusChartError',
            'complaintStatusData',
            {
                type: 'bar',
                data: {
                    labels: statusChartData.kategoriStatus.map((kategori) => kategori.label),
                    datasets: Object.entries(statusChartData.status).map(([key, item]) => ({
                        label: item.label,
                        backgroundColor: item.color,
                        data: statusChartData.kategoriStatus.map((kategori) => kategori.counts[key]),
                        minBarLength: 3,
                    })),
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    animation: false,
                    interaction: { mode: 'index', intersect: false },
                    scales: { y: { beginAtZero: true, ticks: { precision: 0 } } },
                },
            },
            showChartError
        );
    }
}

const inventoryStatusColors = {
    Baik: '#257456',
    Bermasalah: '#ac4148',
    'Dalam Penyelenggaraan': '#326caa',
    'Dalam Gantian': '#b7791f',
    Dilupuskan: '#68778b',
};

// Pasang pemilihan carta polar mengikut kategori aset yang dibuka.
function initAssetInventoryStatusCharts(showChartError) {
    const inventory = document.querySelector('[data-asset-inventory]');
    const select = inventory?.querySelector('[data-asset-status-switch] select');
    if (!select) {
        return;
    }

    const renderedCharts = new Set();
    // Lukis carta kategori semasa sekali sahaja dan keluarkan nilai sifar daripada sektor.
    const renderSelectedChart = () => {
        const panel = document.getElementById(select.value);
        const chartData = panel?.querySelector('[data-report-inventory-chart]');
        if (!chartData || renderedCharts.has(chartData)) {
            return;
        }

        const id = chartData.dataset.reportInventoryChart;
        const inventoryStatus = parseChartJsonData(panel, 'data-report-inventory-chart', id);
        // Status sifar kekal dalam senarai data, tetapi tidak mengambil ruang sudut carta.
        const visibleStatuses = inventoryStatus?.filter(({ jumlah }) => jumlah > 0);
        if (!visibleStatuses?.length) {
            return;
        }

        // Lukis setiap carta sekali apabila kategori itu dipaparkan, dengan saiz panel yang sebenar.
        renderedCharts.add(chartData);
        initGenericReportChart(`${id}Chart`, `${id}ChartContainer`, `${id}ChartError`, `${id}Data`, {
            type: 'polarArea',
            data: {
                labels: visibleStatuses.map(({ label }) => label),
                datasets: [{
                    data: visibleStatuses.map(({ jumlah }) => jumlah),
                    backgroundColor: visibleStatuses.map(({ label }) => inventoryStatusColors[label]),
                }],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                animation: false,
                plugins: { legend: { position: 'bottom' } },
                scales: {
                    r: {
                        beginAtZero: true,
                        max: visibleStatuses.length === 1 ? visibleStatuses[0].jumlah : undefined,
                        ticks: { precision: 0 },
                    },
                },
            },
        }, showChartError);
    };

    select.addEventListener('change', renderSelectedChart);
    renderSelectedChart();
}

// Sediakan pertukaran antara status aset fizikal dengan status lesen.
export function initAssetStatusSwitch() {
    const switcher = document.querySelector('[data-asset-status-switch]');
    const select = switcher?.querySelector('select');
    if (!select) {
        return;
    }

    const panels = Array.from(select.options, (option) => document.getElementById(option.value));

    // Papar kategori yang dipilih dan ukur semula carta yang sudah dilukis.
    function showSelectedPanel() {
        panels.forEach((panel) => { panel.hidden = panel.id !== select.value; });

        const canvas = document.getElementById(select.value)?.querySelector('canvas');
        if (canvas && typeof Chart !== 'undefined') {
            Chart.getChart(canvas)?.resize();
        }
    }

    select.addEventListener('change', showSelectedPanel);
    showSelectedPanel();
    switcher.hidden = false;
}

// Mulakan carta ringkasan Analisis apabila pustaka carta sedia.
export function initReportStaticCharts(showChartError) {
    if (typeof Chart !== 'undefined') {
        Chart.defaults.color = '#000';
    }

    initPieChart(showChartError);
    initStaticAnalysisCharts(showChartError);
    initAssetInventoryStatusCharts(showChartError);
}
