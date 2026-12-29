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
                            <span class="dashboard-desktop-label">Perkakasan dan Aksesori yang paling banyak menerima aduan:</span><span class="dashboard-mobile-only">Perkakasan dan Aksesori tertinggi:</span>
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
                    {{-- Senaraikan Perkakasan dan Aksesori yang paling banyak menerima aduan. --}}
                    <div class="snap report-chart">
                        <h4 class="dashboard-desktop-label">Carta bar untuk kategori Perkakasan dan Aksesori</h4>
                        <h3><span class="dashboard-desktop-label">Berikut ialah 8 bilangan Perkakasan dan Aksesori yang paling banyak menerima Aduan</span><span class="dashboard-mobile-only">8 Perkakasan dan Aksesori dengan aduan tertinggi</span></h3>

                        @if ($aduanMengikutAsetUtama->isEmpty())
                        <p>Tiada aduan untuk Perkakasan dan Aksesori buat masa ini.</p>
                        @else
                        <div class="report-analysis-chart report-asset-chart" id="assetComplaintChartContainer">
                            <canvas id="assetComplaintChart" role="img" aria-label="Carta bar aduan mengikut Perkakasan dan Aksesori. Data penuh tersedia di bawah."></canvas>
                        </div>
                        <p id="assetComplaintChartError" role="alert" hidden>Carta Perkakasan dan Aksesori tidak dapat dimuatkan. Data masih tersedia di bawah.</p>
                        <noscript><p>Carta memerlukan JavaScript. Data masih tersedia di bawah.</p></noscript>
                        <script type="application/json" data-report-static-chart="asset-main">
                            {!! Illuminate\Support\Js::encode($aduanMengikutAsetUtama->map(fn ($rekod) => [
                                'label' => $rekod->asset_name.' ('.$rekod->asset_ID.')',
                                'jumlah' => (int) $rekod->jumlahAduan,
                            ])->values()) !!}
                        </script>
                        <details id="assetComplaintData">
                            <summary>Lihat data aduan mengikut Perkakasan dan Aksesori</summary>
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
                    @include('report.panels.monthlyComplaintPanel')
                    </div>
                    <div class="lower">
                        {{-- Paparkan trend kos penyelenggaraan bagi tahun pilihan. --}}
                        @include('report.panels.maintenanceCostPanel')
                    </div>
                    <div class="lower">
                        {{-- Paparkan aduan belum selesai dan statistik aduan mengikut jabatan. --}}
                        @include('report.panels.agingComplaintPanel')
        @include('report.panels.departmentComplaintPanel')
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
