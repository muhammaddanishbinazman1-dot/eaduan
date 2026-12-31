                    <div class="snap report-chart" id="monthlyComplaintPanel">
                        <h3>Aduan Bulanan:</h3>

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
                            <select id="reportYear" name="year" data-desktop-picker>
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
                        <div class="report-monthly-chart" id="monthlyComplaintChartContainer">
                            <canvas
                                id="monthlyComplaintChart"
                                role="img"
                                aria-label="Graf garis aduan bulanan bagi tahun {{ $tahunDipilih }}"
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
