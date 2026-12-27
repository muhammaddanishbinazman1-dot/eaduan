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
