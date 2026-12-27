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
