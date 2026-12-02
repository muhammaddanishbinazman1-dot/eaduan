<section id="analysisSection" class="report-section" aria-label="Analisis">
                <div class="lower">
                    {{-- Paparkan ringkasan aduan mengikut kategori aset. --}}
                    <div class="snap report-chart">
                        <h3><span class="dashboard-desktop-label">Carta Pai bilangan aduan mengikut kategori aset ICT</span><span class="dashboard-mobile-only">Aduan mengikut kategori aset</span></h3>

                        @if ($aduanMengikutKategori->sum('jumlahAduan') === 0)
                        <p>Tiada data dari rekod aduan untuk dipaparkan setakat ini.</p>
                        @else
                        <p><span class="dashboard-desktop-label">Kategori yang paling banyak menerima aduan ialah:</span><span class="dashboard-mobile-only">Kategori tertinggi:</span>
                            <strong>{{ $aduanMengikutKategori->first()->kategoriAset }}
                                ({{ $aduanMengikutKategori->first()->jumlahAduan }} aduan)</strong></p>
                        @if ($asetUtamaPalingBanyakAduan !== null)
                        <p>
                            <span class="dashboard-desktop-label">Aset Utama yang paling banyak menerima aduan:</span><span class="dashboard-mobile-only">Aset utama tertinggi:</span>
                            <strong>{{ $asetUtamaPalingBanyakAduan->asset_name }}
                                ({{ $asetUtamaPalingBanyakAduan->jumlahAduan }} aduan)</strong>
                        </p>
                        @endif

                        <div class="report-pie-layout">
                            <div
                                id="aduanKategoriChart"
                                class="report-pie"
                                role="img"
                                aria-label="Carta pai peratus bilangan aduan mengikut kategori aset"
                            >
                                <canvas id="aduanKategoriCanvas" aria-hidden="true"></canvas>
                            </div>
                            <p id="aduanKategoriChartError" class="report-pie-error" role="alert" hidden>
                                Carta pai tidak dapat dimuatkan. Senarai bilangan aduan masih dipaparkan di bawah.
                            </p>
                            <noscript>Carta pai memerlukan JavaScript untuk dipaparkan.</noscript>
                            <ul id="aduanKategoriLegend" class="report-pie-legend"></ul>
                        </div>
                        <script type="application/json" data-report-static-chart="pie">
                            {!! Illuminate\Support\Js::encode([
                                'labels' => $aduanMengikutKategori->map(
                                    fn ($rekod) => $rekod->kategoriAset
                                )->values(),
                                'jumlahAduan' => $aduanMengikutKategori->map(
                                    fn ($rekod) => (int) $rekod->jumlahAduan
                                )->values(),
                            ]) !!}
                        </script>
                        @endif
                    </div>
                    {{-- Senaraikan aset utama yang paling banyak menerima aduan. --}}
                    <div class="snap report-chart">
                        <h4 class="dashboard-desktop-label">Carta bar untuk kategori Aset Utama</h4>
                        <h3><span class="dashboard-desktop-label">Berikut ialah 8 bilangan aset-aset utama yang paling banyak menerima Aduan</span><span class="dashboard-mobile-only">8 aset utama dengan aduan tertinggi</span></h3>

                        @if ($aduanMengikutAsetUtama->isEmpty())
                        <p>Tiada aduan untuk aset utama buat masa ini.</p>
                        @else
                        <div class="report-analysis-chart report-asset-chart" id="assetComplaintChartContainer">
                            <canvas id="assetComplaintChart" role="img" aria-label="Carta bar aduan mengikut aset utama. Data penuh tersedia di bawah."></canvas>
                        </div>
                        <p id="assetComplaintChartError" role="alert" hidden>Carta aset utama tidak dapat dimuatkan. Data masih tersedia di bawah.</p>
                        <noscript><p>Carta memerlukan JavaScript. Data masih tersedia di bawah.</p></noscript>
                        <script type="application/json" data-report-static-chart="asset-main">
                            {!! Illuminate\Support\Js::encode($aduanMengikutAsetUtama->map(fn ($rekod) => [
                                'label' => $rekod->asset_name.' ('.$rekod->asset_ID.')',
                                'jumlah' => (int) $rekod->jumlahAduan,
                            ])->values()) !!}
                        </script>
                        <details id="assetComplaintData">
                            <summary>Lihat data aduan mengikut aset utama</summary>
                            <ol>
                                @foreach ($aduanMengikutAsetUtama as $rekod)
                                    <li>{{ $rekod->asset_name }} ({{ $rekod->asset_ID }}): {{ $rekod->jumlahAduan }} aduan</li>
                                @endforeach
                            </ol>
                        </details>
                          @endif
                       </div>
                          
                </div>
                 
                <div class="lower">
                    {{-- Paparkan trend aduan bulanan untuk tahun pilihan. --}}
                    @fragment('monthlyComplaintPanel')
                    <div class="snap report-chart" id="monthlyComplaintPanel">
                        <h3><span class="dashboard-desktop-label">Statistik menunjukkan Aduan Bulanan</span><span class="dashboard-mobile-only">Aduan bulanan</span></h3>
                        <p class="dashboard-desktop-label">Jumlah aduan bulanan untuk tahun {{ $tahunDipilih }}.</p>
                        {{-- Susun ayat ringkasan menggunakan statistik tahun pilihan. --}}
                        <p class="dashboard-desktop-label">
                            <strong>
                                @if ($jumlahAduanBulananTertinggi > 0)
                                    Bulan dengan aduan aset ICT yang paling banyak ialah pada bulan {{ $bulanAduanTertinggi->implode(', ') }}, iaitu sebanyak {{ $jumlahAduanBulananTertinggi }} aduan.
                                @else
                                    Tiada aduan terhadap aset ICT direkodkan pada tahun ini.
                                @endif
                            </strong>
                        </p>
                        
                        @if ($paparPilihanTahun)
                        <form
                            method="GET"
                            action="{{ route('report.index') }}"
                            data-report-fragment="monthlyComplaintPanel"
                        >
                            <input type="hidden" name="section" value="analisis">
                            <input type="hidden" name="aging_category" value="{{ $kategoriUmurDipilih }}">
                            <input type="hidden" name="maintenance_year" value="{{ $tahunPenyelenggaraanDipilih }}">
                            <input type="hidden" name="department_year" value="{{ $tahunJabatanDipilih }}">
                            <input type="hidden" name="department_month" value="{{ $bulanJabatanDipilih }}">
                            <label for="reportYear">Tahun:</label>
                            <select id="reportYear" name="year">
                                @foreach ($tahunPilihan as $tahun)
                                <option value="{{ $tahun }}" @selected($tahunDipilih === $tahun)> {{ $tahun }} </option>
                                @endforeach
                            </select>
                            <noscript><button type="submit" class="report-year-button"><b>Papar</b></button></noscript>
                        </form>
                        @endif

                        <script type="application/json" data-report-filter-chart="monthly">
                            {!! Illuminate\Support\Js::encode($trendAduan->map(fn ($bulan) => [
                                'label' => $bulan->label,
                                'jumlah' => $bulan->jumlahAduan,
                            ])->values()) !!}
                        </script>
                        <p class="dashboard-desktop-label" id="monthlyComplaintChartHelp">Sentuh graf untuk melihat jumlah aduan. Data penuh boleh dilihat di bawah graf.</p>
                        <div class="report-monthly-chart" id="monthlyComplaintChartContainer">
                            <canvas
                                id="monthlyComplaintChart"
                                role="img"
                                aria-label="Graf garis aduan bulanan bagi tahun {{ $tahunDipilih }}"
                                aria-describedby="monthlyComplaintChartHelp"
                            ></canvas>
                        </div>
                        <p id="monthlyComplaintChartError" role="alert" hidden>Graf tidak dapat dimuatkan. Data aduan bulanan masih tersedia di bawah.</p>
                        <noscript><p>Graf memerlukan JavaScript. Data aduan bulanan masih tersedia di bawah.</p></noscript>
                        {{-- Data yang sama boleh dicapai tanpa interaksi tetikus atau sentuhan. --}}
                        <details id="monthlyComplaintData">
                            <summary>Lihat data aduan bulanan</summary>
                            <ul>
                                @foreach ($trendAduan as $bulan)
                                    <li>{{ $bulan->label }}: {{ $bulan->jumlahAduan }} aduan</li>
                                @endforeach
                            </ul>
                        </details>
                    </div>
                    @endfragment
                    </div>
                    <div class="lower">
                        {{-- Paparkan trend kos penyelenggaraan bagi tahun pilihan. --}}
                        @fragment('maintenanceCostPanel')
                        <div class="snap report-chart" id="maintenanceCostPanel">
                            <h3>Trend Kos Penyelenggaraan Bulanan</h3>
                            @if ($jumlahKosTahunan <= 0)
                            <p>Tiada kos penyelenggaraan aset ICT yang direkodkan  untuk tahun {{ $tahunPenyelenggaraanDipilih }}.</p>
                            @else
                              @php($formattedAnnualMaintenanceCost = number_format($jumlahKosTahunan, 2, '.', ','))
                              <p class="dashboard-desktop-label">Jumlah kos penyelenggaraan aset ICT pada tahun {{ $tahunPenyelenggaraanDipilih }} ialah <strong>RM {{ $formattedAnnualMaintenanceCost }}</strong>.</p>
                              <p class="dashboard-mobile-only">Jumlah tahun {{ $tahunPenyelenggaraanDipilih }} <strong>RM {{ $formattedAnnualMaintenanceCost }}</strong></p>

                          <p class="dashboard-desktop-label">Kos penyelenggaraan aset ICT paling tinggi pada tahun {{ $tahunPenyelenggaraanDipilih }} yang dicatatkan ialah pada bulan <strong>{{ $bulanKosTertinggi->join(' dan ') }}, iaitu sebanyak RM {{ number_format($kosBulananMaksimum, 2, '.', ',') }}{{ $bulanKosTertinggi->count() > 1 ? ' setiap bulan' : '' }}</strong>.</p>
                          @endif
                            <form
                                method="GET"
                                action="{{ route('report.index') }}"
                                data-report-fragment="maintenanceCostPanel"
                            >
                                <input type="hidden" name="section" value="analisis">
                                <input type="hidden" name="year" value="{{ $tahunDipilih }}">
                                <input
                                    type="hidden"
                                    name="aging_category"
                                    value="{{ $kategoriUmurDipilih }}"
                                >
                                <input type="hidden" name="department_year" value="{{ $tahunJabatanDipilih }}">
                                <input type="hidden" name="department_month" value="{{ $bulanJabatanDipilih }}">

                                <label for="maintenanceReportYear">Tahun:</label>
                                <select id="maintenanceReportYear" name="maintenance_year">
                                    @foreach ($tahunPenyelenggaraanPilihan as $tahun)
                                        <option
                                            value="{{ $tahun }}"
                                            @selected($tahunPenyelenggaraanDipilih === $tahun)
                                        >
                                            {{ $tahun }}
                                        </option>
                                    @endforeach
                                </select>

                                <noscript><button type="submit" class="report-year-button">
                                    <b>Papar</b>
                                </button></noscript>
                            </form>

                            <script type="application/json" data-report-filter-chart="maintenance">
                                {!! Illuminate\Support\Js::encode($trendKosPenyelenggaraan->map(fn ($bulan) => [
                                    'label' => $bulan->label,
                                    'jumlah' => $bulan->jumlahKos,
                                ])->values()) !!}
                            </script>
                            <div class="report-analysis-chart" id="maintenanceCostChartContainer">
                                <canvas
                                    id="monthlyMaintenanceCostChart"
                                    role="img"
                                    aria-label="Graf garis kos penyelenggaraan bulanan bagi tahun {{ $tahunPenyelenggaraanDipilih }}. Data penuh tersedia di bawah."
                                ></canvas>
                            </div>
                            <p id="maintenanceCostChartError" role="alert" hidden>Graf kos penyelenggaraan tidak dapat dimuatkan. Data masih tersedia di bawah.</p>
                            <noscript><p>Graf memerlukan JavaScript. Data masih tersedia di bawah.</p></noscript>
                            <details id="maintenanceCostData">
                                <summary>Lihat data kos penyelenggaraan bulanan</summary>
                                <ul>
                                    @foreach ($trendKosPenyelenggaraan as $bulan)
                                        <li>{{ $bulan->label }}: RM {{ number_format($bulan->jumlahKos, 2, '.', ',') }}</li>
                                    @endforeach
                                </ul>
                            </details>
                        </div>
                        @endfragment
                    </div>
                    <div class="lower">
                        {{-- Paparkan aduan belum selesai dan statistik aduan mengikut jabatan. --}}
                        @fragment('agingComplaintPanel')
                        <div class="snap report-chart report-aging-chart" id="agingComplaintPanel">
                            <h3><span class="dashboard-desktop-label">Senarai aduan yang belum selesai mengikut tempoh hari</span><span class="dashboard-mobile-only">Tempoh aduan belum selesai</span></h3>

                            <form
                                method="GET"
                                action="{{ route('report.index') }}"
                                class="report-aging-filter"
                                data-report-fragment="agingComplaintPanel"
                            >
                                  <input type="hidden" name="section" value="analisis">
                                  <input type="hidden" name="year" value="{{ $tahunDipilih }}">
                                  <input type="hidden" name="maintenance_year" value="{{ $tahunPenyelenggaraanDipilih }}">
                                  <input type="hidden" name="department_year" value="{{ $tahunJabatanDipilih }}">
                                  <input type="hidden" name="department_month" value="{{ $bulanJabatanDipilih }}">
            <label for="agingCategory">Kategori aset:</label>
            <select id="agingCategory" name="aging_category">
                <option value="all" @selected($kategoriUmurDipilih === 'all')>
                    Semua kategori
                </option>
                <option value="main" @selected($kategoriUmurDipilih === 'main')>
                    Aset Utama
                </option>
                <option value="server" @selected($kategoriUmurDipilih === 'server')>
                    Pelayan
                </option>
                <option value="network" @selected($kategoriUmurDipilih === 'network')>
                    Rangkaian
                </option>
            </select>

            <noscript><button type="submit" class="report-year-button">
                <b>Papar</b>
            </button></noscript>
        </form>

        <ul class="report-aging-list">
            @foreach ($aduanMengikutUmur as $label => $jumlah)
                <li>{{ $label }}: <strong>{{ $jumlah }} aduan</strong></li>
            @endforeach
        </ul>
    </div>
        @endfragment
        @fragment('departmentComplaintPanel')
                <div class="snap report-chart report-aging-chart" id="departmentComplaintPanel">
                <h3>Aduan aset ICT mengikut jabatan pengadu</h3>

                <form
                    method="GET"
                    action="{{ route('report.index') }}"
                    data-report-fragment="departmentComplaintPanel"
                >
                    <input type="hidden" name="section" value="analisis">
                    <input type="hidden" name="year" value="{{ $tahunDipilih }}">
                    <input type="hidden" name="maintenance_year" value="{{ $tahunPenyelenggaraanDipilih }}">
                    <input type="hidden" name="aging_category" value="{{ $kategoriUmurDipilih }}">

                    <label for="departmentReportYear">Tahun:</label>
                    <select id="departmentReportYear" name="department_year">
                        @foreach ($tahunPilihan as $tahun)
                            <option
                                value="{{ $tahun }}"
                                @selected($tahunJabatanDipilih === $tahun)
                            >
                                {{ $tahun }}
                            </option>
                        @endforeach
                    </select>

                    <label for="departmentReportMonth">Bulan:</label>
                    <select id="departmentReportMonth" name="department_month">
                        @foreach ($bulanJabatanPilihan as $bulan => $namaBulan)
                            <option
                                value="{{ $bulan }}"
                                @selected($bulanJabatanDipilih === $bulan)
                            >
                                {{ $namaBulan }}
                            </option>
                        @endforeach
                    </select>

                    <noscript><button type="submit" class="report-year-button">
                        <b>Papar</b>
                    </button></noscript>
                </form>

                @if ($aduanMengikutJabatan->isEmpty())
                    <p>
                        Tiada aduan aset ICT direkodkan untuk
                        @if ($bulanJabatanDipilih === 0)
                            tahun {{ $tahunJabatanDipilih }}.
                        @else
                            bulan {{ $bulanJabatanPilihan[$bulanJabatanDipilih] }}
                            {{ $tahunJabatanDipilih }}.
                        @endif
                    </p>
                @else
                    <p class="report-department-summary dashboard-desktop-label">
                        Jabatan yang paling banyak menghantar aduan aset ICT
                        @if ($bulanJabatanDipilih === 0)
                            sepanjang tahun {{ $tahunJabatanDipilih }}
                        @else
                            pada bulan {{ $bulanJabatanPilihan[$bulanJabatanDipilih] }}
                            {{ $tahunJabatanDipilih }}
                        @endif
                        ialah
                        <strong>{{ $jabatanAduanTertinggi->join(' dan ') }}</strong>
                        dengan
                        <strong>{{ $jumlahAduanJabatanTertinggi }} aduan</strong>.
                    </p>

                    @if ($jabatanTiadaAduan->isNotEmpty())
                        <p class="report-department-summary report-department-no-complaints dashboard-desktop-label">
                            {{ $jabatanTiadaAduan->join(', ', ' dan ') }} tidak menghantar sebarang aduan pada {{ $tempohJabatanDipilih }}.
                        </p>
                    @endif

                    <ol class="report-aging-list">
                        @foreach ($aduanMengikutJabatan as $jabatan)
                            <li>
                                {{ $jabatan->jabatan }}:
                                <strong>{{ $jabatan->jumlahAduan }} aduan</strong>
                            </li>
                        @endforeach
                    </ol>
                @endif
            </div>
                        @endfragment
        </div>
        <div class="lower">
            {{-- Paparkan carta bilangan aduan mengikut kategori dan status. --}}
            <div class="snap report-chart">
                <h3><span class="dashboard-desktop-label">Carta Bar menunjukkan status pengurusan pada setiap kategori aduan.</span><span class="dashboard-mobile-only">Status aduan mengikut kategori</span></h3>

                @if ($jumlahAduanCartaStatus === 0)
                   <p>Tiada data aduan untuk dipaparkan setakat ini.</p>
                @else
                    <div class="report-analysis-chart" id="complaintStatusChartContainer">
                        <canvas
                            id="complaintStatusChart"
                            role="img"
                            aria-label="Carta bar bilangan aduan mengikut kategori aset dan status. Data penuh tersedia di bawah."
                        ></canvas>
                    </div>
                    <p id="complaintStatusChartError" role="alert" hidden>Carta status aduan tidak dapat dimuatkan. Data masih tersedia di bawah.</p>
                    <noscript><p>Carta memerlukan JavaScript. Data masih tersedia di bawah.</p></noscript>
                    <script type="application/json" data-report-static-chart="status-breakdown">
                        {!! Illuminate\Support\Js::encode([
                            'kategoriStatus' => $dataCartaStatus,
                            'status' => $statusCarta,
                        ]) !!}
                    </script>
                    <details id="complaintStatusData">
                        <summary>Lihat data status aduan</summary>
                        <ul>
                            @foreach ($dataCartaStatus as $kategori)
                                <li>{{ $kategori['label'] }}
                                    <ul>
                                        @foreach ($statusCarta as $key => $status)
                                            <li>{{ $status['label'] }}: {{ $kategori['counts'][$key] }} aduan</li>
                                        @endforeach
                                    </ul>
                                </li>
                            @endforeach
                        </ul>
                    </details>
                @endif
            </div>
        </div>
                @include('report.asset-statistics')
        </section>
