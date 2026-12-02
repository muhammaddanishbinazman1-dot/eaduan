{{-- Data HTML kekal boleh dibaca jika Chart.js atau JavaScript tidak tersedia. --}}
<div class="lower report-asset-statistics">
    <section class="snap report-chart" aria-labelledby="assetInventoryStatusHeading">
        <h3 id="assetInventoryStatusHeading">Status semasa aset ICT</h3>
        <div class="report-aging-filter report-asset-statistics-filter" data-asset-status-switch hidden>
            <label for="reportAssetStatusCategory">Kategori aset:</label>
            <select id="reportAssetStatusCategory" aria-controls="reportMainAssetStatus reportLicenseStatus">
                <option value="reportMainAssetStatus" selected>Aset Utama</option>
                <option value="reportLicenseStatus">Lesen Perisian</option>
            </select>
        </div>

        {{-- Kedua-dua paparan kekal tersedia apabila JavaScript tidak dimuatkan. --}}
        <section id="reportMainAssetStatus" aria-labelledby="reportMainAssetStatusHeading">
            <h4 id="reportMainAssetStatusHeading">Status Aset Utama</h4>

            @if ($statusAsetIct->sum('jumlah') > 0)
                <div class="report-analysis-chart" id="assetInventoryStatusChartContainer">
                    <canvas id="assetInventoryStatusChart" role="img" aria-label="Carta kawasan kutub bagi empat status aset. Data tersedia di bawah."></canvas>
                </div>
                <p id="assetInventoryStatusChartError" role="alert" hidden>Carta status aset tidak dapat dimuatkan. Data masih tersedia di bawah.</p>
                <script type="application/json" data-report-static-chart="asset-inventory-status">
                    {!! Illuminate\Support\Js::encode($statusAsetIct) !!}
                </script>
            @else
                <p>Tiada aset direkodkan dalam empat status ini.</p>
            @endif

            @if ($bilanganStatusAsetLain > 0)
                <p>{{ $bilanganStatusAsetLain }} aset mempunyai status lain atau belum berstatus.</p>
            @endif

            <details id="assetInventoryStatusData">
                <summary>Lihat bilangan mengikut status aset</summary>
                <ul class="report-aging-list">
                    @foreach ($statusAsetIct as $status)
                        <li>{{ $status['label'] }}: <strong>{{ $status['jumlah'] }} aset</strong></li>
                    @endforeach
                </ul>
            </details>
        </section>

        <section id="reportLicenseStatus" aria-labelledby="reportLicenseStatusHeading">
            <h4 id="reportLicenseStatusHeading">Status Lesen Perisian</h4>
            @php
                $jumlahLesen = array_sum($statusLesenIct);
                $kategoriLesen = [
                    'active' => 'Aktif',
                    'inactive' => 'Tidak Aktif',
                ];
            @endphp

            @if ($jumlahLesen === 0)
                <p>Tiada aset Lesen Perisian direkodkan.</p>
            @else
                {{-- Dua bar berlabel membandingkan bilangan lesen pada skala jumlah yang sama. --}}
                <ul class="report-license-status">
                    @foreach ($kategoriLesen as $key => $label)
                        <li>
                            <div class="report-license-status-label">
                                <strong id="reportLicenseLabel-{{ $key }}">{{ $label }}</strong>
                                <span>{{ number_format($statusLesenIct[$key]) }} lesen</span>
                            </div>
                            <meter class="report-license-meter report-license-meter--{{ $key }}" aria-labelledby="reportLicenseLabel-{{ $key }}" min="0" max="{{ $jumlahLesen }}" value="{{ $statusLesenIct[$key] }}"></meter>
                            @if ($statusLesenIct[$key] > 0)
                                {{-- Tunjukkan rekod dalam kad menggunakan corak Lihat data pada carta lain. --}}
                                <details>
                                    <summary>Lihat data lesen {{ strtolower($label) }}</summary>
                                    <ul class="report-aging-list">
                                        @foreach ($lesenMengikutStatus[$key] as $lesen)
                                            <li><span>{{ $lesen->asset_name }}</span><strong>{{ $lesen->asset_ID }}</strong></li>
                                        @endforeach
                                    </ul>
                                </details>
                            @endif
                        </li>
                    @endforeach
                </ul>
                @if ($statusLesenIct['unknown'] > 0)
                    <p>{{ number_format($statusLesenIct['unknown']) }} lesen belum mempunyai status yang dapat ditentukan.</p>
                @endif
            @endif
        </section>
    </section>

    @fragment('assetIssueUnitPanel')
    <section id="assetIssueUnitPanel" class="snap report-chart" aria-labelledby="assetIssueUnitHeading">
        <h3 id="assetIssueUnitHeading"><span class="dashboard-desktop-label">Unit Bahagian dengan aset ICT yang masih bermasalah dan diproses penyelenggaraan.</span><span class="dashboard-mobile-only">Aset terjejas mengikut unit</span></h3>
        <p class="dashboard-desktop-label">Rujukan untuk melihat bilangan aset yang sedang bermasalah dan belum diselenggara untuk setiap unit bahagian.</p>
        <form method="GET" action="{{ route('report.index') }}" class="report-aging-filter report-asset-statistics-filter"
            data-report-fragment="assetIssueUnitPanel" data-report-reset-page="unit_page">
            <input type="hidden" name="section" value="analisis">
            <input type="hidden" name="year" value="{{ $tahunDipilih }}">
            <input type="hidden" name="maintenance_year" value="{{ $tahunPenyelenggaraanDipilih }}">
            <input type="hidden" name="department_year" value="{{ $tahunJabatanDipilih }}">
            <input type="hidden" name="department_month" value="{{ $bulanJabatanDipilih }}">
            <input type="hidden" name="aging_category" value="{{ $kategoriUmurDipilih }}">
            <label for="assetIssueUnitYear">Tahun:</label>
            <select id="assetIssueUnitYear" name="unit_year">
                <option value="all" @selected($tahunUnitDipilih === 'all')>Semua tahun</option>
                @foreach ($tahunPilihan as $tahun)
                    <option value="{{ $tahun }}" @selected((string) $tahun === $tahunUnitDipilih)>{{ $tahun }}</option>
                @endforeach
            </select>
            <noscript><button type="submit" class="report-year-button">Papar</button></noscript>
        </form>

        @if ($tahunUnitDipilih !== 'all')
            <p class="dashboard-desktop-label">Meliputi aset terjejas yang menerima aduan pada tahun {{ $tahunUnitDipilih }}.</p>
        @endif

        @if ($unitAsetBermasalah->total() === 0)
            <p>Tiada aset terjejas dengan Unit Bahagian yang direkodkan.</p>
        @else
            {{-- Kekalkan kedudukan keseluruhan apabila pengguna bergerak antara halaman. --}}
            <div class="report-table-wrap">
                <table role="table" class="report-table report-unit-table" aria-labelledby="assetIssueUnitHeading">
                    <thead role="rowgroup">
                        <tr role="row">
                            <th role="columnheader" scope="col">Kedudukan</th>
                            <th role="columnheader" scope="col">Unit Bahagian</th>
                            <th role="columnheader" scope="col">Aset terjejas</th>
                        </tr>
                    </thead>
                    <tbody role="rowgroup">
                        @forelse ($unitAsetBermasalah as $unit)
                            <tr role="row">
                                <td role="cell" data-label="Kedudukan">{{ $unitAsetBermasalah->firstItem() + $loop->index }}</td>
                                <th role="rowheader" scope="row" data-card-field="title">{{ $unit['label'] }}</th>
                                <td role="cell" data-label="Aset terjejas">{{ $unit['jumlah'] }}</td>
                            </tr>
                        @empty
                            <tr role="row"><td role="cell" colspan="3">Tiada unit pada halaman ini. <a href="{{ $unitAsetBermasalah->url(1) }}">Kembali ke halaman pertama</a>.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($unitAsetBermasalah->hasPages() && $unitAsetBermasalah->isNotEmpty())
                <div class="record-pagination-bar">
                    <p class="record-pagination-summary">Unit {{ $unitAsetBermasalah->firstItem() }} hingga {{ $unitAsetBermasalah->lastItem() }} daripada {{ $unitAsetBermasalah->total() }}</p>
                    <nav class="record-pagination-nav" aria-label="Navigasi halaman Unit Bahagian">
                        @if ($unitAsetBermasalah->onFirstPage())
                            <span class="record-pagination-control is-disabled" aria-label="Halaman sebelumnya" aria-disabled="true">‹</span>
                        @else
                            <a class="record-pagination-control" href="{{ $unitAsetBermasalah->previousPageUrl() }}" aria-label="Halaman sebelumnya">‹</a>
                        @endif

                        @include('partials.pagination-page-jump', [
                            'paginator' => $unitAsetBermasalah,
                            'current' => $unitAsetBermasalah->currentPage(),
                            'last' => $unitAsetBermasalah->lastPage(),
                            'id' => 'report-unit-page-jump',
                        ])

                        @if ($unitAsetBermasalah->hasMorePages())
                            <a class="record-pagination-control" href="{{ $unitAsetBermasalah->nextPageUrl() }}" aria-label="Halaman seterusnya">›</a>
                        @else
                            <span class="record-pagination-control is-disabled" aria-label="Halaman seterusnya" aria-disabled="true">›</span>
                        @endif
                    </nav>
                </div>
            @endif
        @endif
    </section>
    @endfragment
</div>
