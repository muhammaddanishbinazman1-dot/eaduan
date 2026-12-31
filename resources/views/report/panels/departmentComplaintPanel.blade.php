                <div class="snap report-chart report-aging-chart" id="departmentComplaintPanel">
                <h3>Aduan Aset ICT Mengikut Jabatan/Bahagian/Unit Pengadu:</h3>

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
                    <select id="departmentReportYear" name="department_year" data-desktop-picker>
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
                    <select id="departmentReportMonth" name="department_month" data-desktop-picker>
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
