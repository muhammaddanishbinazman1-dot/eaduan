                        <div class="snap report-chart report-aging-chart" id="agingComplaintPanel">
                            <h3>Tempoh Aduan Belum Selesai:</h3>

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
            <select id="agingCategory" name="aging_category" data-desktop-picker>
                <option value="all" @selected($kategoriUmurDipilih === 'all')>
                    Semua kategori
                </option>
                <option value="Hardware_Accessories" @selected($kategoriUmurDipilih === 'Hardware_Accessories')>
                    Perkakasan dan Aksesori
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
