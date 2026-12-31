{{-- Data HTML kekal boleh dibaca jika Chart.js atau JavaScript tidak tersedia. --}}
<div class="lower report-asset-statistics">
    <section class="snap report-chart" aria-labelledby="assetInventoryStatusHeading" data-asset-inventory>
        <h3 id="assetInventoryStatusHeading">Status Semasa Aset ICT:</h3>
        @php
            $panelAset = [
                'Hardware_Accessories' => 'reportMainAssetStatus',
                'network' => 'reportNetworkAssetStatus',
                'server' => 'reportServerAssetStatus',
            ];
        @endphp
        <div class="report-aging-filter report-asset-statistics-filter" data-asset-status-switch hidden>
            <label for="reportAssetStatusCategory">Kategori aset:</label>
            <select id="reportAssetStatusCategory" aria-controls="{{ implode(' ', $panelAset) }} reportLicenseStatus" data-desktop-picker>
                @foreach ($panelAset as $kategori => $panelId)
                    <option value="{{ $panelId }}" @selected($loop->first)>{{ $statusMengikutKategoriAset[$kategori]['nama'] }}</option>
                @endforeach
                <option value="reportLicenseStatus">Lesen Perisian</option>
            </select>
        </div>

        {{-- Semua kategori mempunyai data teks yang boleh dibaca tanpa JavaScript. --}}
        @foreach ($panelAset as $kategori => $panelId)
            @php
                $ringkasan = $statusMengikutKategoriAset[$kategori];
                $asasIdCarta = $loop->first ? 'assetInventoryStatus' : 'assetInventoryStatus-'.$kategori;
            @endphp
            <section id="{{ $panelId }}" aria-labelledby="{{ $panelId }}Heading">
                <h4 id="{{ $panelId }}Heading">Status {{ $ringkasan['nama'] }}</h4>

                @if ($ringkasan['status']->sum('jumlah') > 0)
                    <div class="report-analysis-chart" id="{{ $asasIdCarta }}ChartContainer">
                        <canvas id="{{ $asasIdCarta }}Chart" role="img" aria-label="Carta kawasan kutub bagi lima status aset. Data tersedia di bawah."></canvas>
                    </div>
                    <p id="{{ $asasIdCarta }}ChartError" role="alert" hidden>Carta status aset tidak dapat dimuatkan. Data masih tersedia di bawah.</p>
                    <script type="application/json" data-report-inventory-chart="{{ $asasIdCarta }}">
                        {!! Illuminate\Support\Js::encode($ringkasan['status']) !!}
                    </script>
                @else
                    <p>Tiada aset direkodkan dalam lima status ini.</p>
                @endif

                @if ($ringkasan['lain'] > 0)
                    <p>{{ $ringkasan['lain'] }} aset mempunyai status lain atau belum berstatus.</p>
                @endif

                <details id="{{ $asasIdCarta }}Data">
                    <summary>Lihat bilangan mengikut status aset</summary>
                    <ul class="report-aging-list">
                        @foreach ($ringkasan['status'] as $status)
                            <li>{{ $status['label'] }}: <strong>{{ $status['jumlah'] }} aset</strong></li>
                        @endforeach
                    </ul>
                </details>
            </section>
        @endforeach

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

    @include('report.panels.assetIssueUnitPanel')
</div>
