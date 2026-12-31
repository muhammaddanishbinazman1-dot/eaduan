<div id="reportGenerator" class="report-generator" data-report-generator>
    @can('generate-reports')
    <div class="report-card">
        <h2>Jana laporan</h2>
        @php
            $showReportSubmission = $panel['details'] || $panel['isBlankForm'];
        @endphp
        <form method="get" action="{{ route('report.index') }}" data-report-fragment="reportGenerator" data-report-reset-page="reports_page">
            <input type="hidden" name="section" value="laporan">
            @foreach ($panel['reportListParameters'] as $name => $value)
                <input type="hidden" name="{{ $name }}" value="{{ $value }}">
            @endforeach
            <div class="report-fields">
                <label>Jenis borang
                    <select name="form_type" data-desktop-picker>
                        <option value="KEW.PA-10" @selected(! $panel['isBlankForm'])>KEW.PA-10(Diisi)</option>
                        <option value="KEW.PA-10(Kosong)" @selected($panel['isBlankForm'])>KEW.PA-10(Kosong)</option>
                    </select>
                </label>
                <label>Kod aset
                    <select name="asset_id" @disabled($panel['isBlankForm'])>
                        <option value="">Pilih aset</option>
                        @foreach ($panel['assets'] as $asset)
                            <option value="{{ $asset->asset_ID }}" @selected($panel['assetId'] === $asset->asset_ID)>{{ $asset->asset_ID }} — {{ $asset->asset_name }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Kod aduan
                    <select name="complaint_id" @disabled(! $panel['assetId'])>
                        <option value="">Pilih aduan</option>
                        @foreach ($panel['complaints'] as $complaint)
                            <option value="{{ $complaint->c_ID }}" @selected((string) $panel['complaintId'] === (string) $complaint->c_ID)>AD-{{ str_pad($complaint->c_ID, 4, '0', STR_PAD_LEFT) }} — {{ $complaint->c_title }}</option>
                        @endforeach
                    </select>
                </label>
                @if ($showReportSubmission)
                    {{-- Nama dan butang ini dikaitkan dengan borang jana laporan di bawah. --}}
                    <label>Nama laporan
                        <input form="report-generate-form" name="name" maxlength="150" value="{{ old('name') }}" required>
                    </label>
                    <button form="report-generate-form" class="urus-btn report-submit-button" type="submit">Jana laporan</button>
                @endif
            </div>
            <noscript><button type="submit" class="report-year-button">Papar</button></noscript>
        </form>

        @if ($panel['details'])
            @php
                $details = $panel['details'];
            @endphp
            <dl class="report-details">
                <div><dt>Tarikh aduan dicipta</dt><dd>{{ $details->c_date ? \Illuminate\Support\Carbon::parse($details->c_date)->format('d/m/Y H:i') : 'Tidak direkodkan' }}</dd></div>
                <div><dt>Kos penyelenggaraan</dt><dd>{{ $details->m_cost !== null ? 'RM '.number_format((float) $details->m_cost, 2) : 'Tidak direkodkan' }}</dd></div>
                <div><dt>Staf yang mengurus</dt><dd>{{ $details->handler_name ?: 'Tidak direkodkan' }}</dd></div>
                <div><dt>Status aduan</dt><dd>{{ $details->m_status ?: 'Tidak direkodkan' }}</dd></div>
            </dl>
        @endif

        {{-- Kedua-dua jenis laporan menggunakan borang yang sama. Hanya laporan berisi menghantar ID. --}}
        @if ($showReportSubmission)
            <form id="report-generate-form" method="post" action="{{ route('report.generated.store') }}" class="report-submit">
                @csrf
                <input type="hidden" name="form_type" value="{{ $panel['formType'] }}">
                @foreach ($panel['reportListParameters'] as $name => $value)
                    <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                @endforeach
                @if ($panel['details'])
                    <input type="hidden" name="asset_id" value="{{ $details->asset_ID }}">
                    <input type="hidden" name="complaint_id" value="{{ $details->c_ID }}">
                @endif
            </form>
        @elseif ($panel['assetId'] && $panel['complaintId'])
            <p>Aduan tidak sepadan dengan aset yang dipilih. Sila pilih semula.</p>
        @endif
    </div>
    @endcan

    <div class="report-card">
        <div class="report-list-heading">
            <h2>Senarai Laporan</h2>
            {{-- Borang GET ini mengekalkan pilihan penjana semasa menukar paparan senarai. --}}
            <form id="report-list-filters" method="get" action="{{ route('report.index') }}"
                data-report-fragment="reportGenerator" data-report-list-filters data-report-reset-page="reports_page">
                <input type="hidden" name="section" value="laporan">
                <input type="hidden" name="form_type" value="{{ $panel['formType'] }}">
                @if ($panel['assetId'] !== null)
                    <input type="hidden" name="asset_id" value="{{ $panel['assetId'] }}">
                @endif
                @if ($panel['complaintId'] !== null)
                    <input type="hidden" name="complaint_id" value="{{ $panel['complaintId'] }}">
                @endif
                @foreach ($panel['reportListParameters'] as $name => $value)
                    @if ($name !== 'per_page')
                        <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                    @endif
                @endforeach
                <noscript><button type="submit" class="report-year-button">Papar</button></noscript>
            </form>
        </div>
        @php
            $reports = $panel['reports'];
            $sortHeaders = [
                'name' => ['Nama laporan', 'table-heading-start'],
                'created_at' => ['Dijana pada', ''],
                'form_type' => ['Jenis borang', ''],
            ];
            // Susun dari halaman pertama sambil mengekalkan pilihan penjana.
            $sortFilters = array_filter([
                'section' => 'laporan',
                'form_type' => $panel['formType'],
                'asset_id' => $panel['assetId'],
                'complaint_id' => $panel['complaintId'],
                'per_page' => $reports->perPage(),
            ], static fn ($value) => $value !== null);

            $sortLinks = [];
            foreach ($sortHeaders as $key => [$label, $class]) {
                $active = $panel['reportSortBy'] === $key;
                $nextSort = match (true) {
                    ! $active => ['sort_by' => $key, 'sort' => 'asc'],
                    $panel['reportSort'] === 'asc' => ['sort_by' => $key, 'sort' => 'desc'],
                    default => [],
                };

                $sortLinks[$key] = [
                    'label' => $label,
                    'class' => $class,
                    'state' => $active ? ($panel['reportSort'] === 'asc' ? 'ascending' : 'descending') : null,
                    'icon' => $active ? ($panel['reportSort'] === 'asc' ? '▲' : '▼') : '↕',
                    'url' => route('report.index', $sortFilters + $nextSort),
                    'action' => match ($nextSort['sort'] ?? null) {
                        'asc' => "Susun {$label} menaik",
                        'desc' => "Susun {$label} menurun",
                        default => "Kembali ke susunan asal daripada {$label}",
                    },
                ];
            }
        @endphp
        <div class="dashboard-mobile-only">
            <div class="report-mobile-sort" role="group" aria-label="Susun senarai laporan">
                @foreach ($sortLinks as $key => $link)
                    <a class="report-column-sort" data-report-sort-column="{{ $key }}" data-report-sort-mobile
                        href="{{ $link['url'] }}" aria-label="{{ $link['action'] }}"
                        @if ($link['state']) aria-current="true" @endif
                    >
                        {{ $link['label'] }} <span class="report-column-sort-icon" aria-hidden="true">{{ $link['icon'] }}</span>
                    </a>
                @endforeach
            </div>
        </div>
        <div class="report-table-wrap">
            <table role="table" class="report-table">
                <thead role="rowgroup">
                    <tr role="row">
                        <th role="columnheader" scope="col">Bil.</th>
                        @foreach ($sortLinks as $key => $link)
                            <th role="columnheader" scope="col" class="{{ $link['class'] }}"
                                @if ($link['state']) aria-sort="{{ $link['state'] }}" @endif
                            >
                                <a class="report-column-sort" data-report-sort-column="{{ $key }}"
                                    href="{{ $link['url'] }}" aria-label="{{ $link['action'] }}"
                                >
                                    {{ $link['label'] }} <span class="report-column-sort-icon" aria-hidden="true">{{ $link['icon'] }}</span>
                                </a>
                            </th>
                        @endforeach
                        <th role="columnheader" class="table-heading-end">Tindakan</th>
                    </tr>
                </thead>
                <tbody role="rowgroup">
                    {{-- Pautan nama membuka borang semakan. Ikon pencetak menandakan permintaan cetak. --}}
                    @forelse ($reports as $record)
                        @php($reportUrl = route('report.generated.show', $record->id))
                        <tr role="row" data-report-open-row>
                            {{-- Nombor baris bersambung apabila berpindah halaman. --}}
                            <td role="cell" data-label="Bil.">{{ str_pad((string) ($reports->firstItem() + $loop->index), 2, '0', STR_PAD_LEFT) }}</td>
                            <td role="cell" data-label="Nama laporan" data-card-field="title">
                                <a href="{{ $reportUrl }}" target="_blank" rel="noopener" data-report-open>{{ $record->name }}</a>
                            </td>
                            <td role="cell" data-label="Dijana pada">
                                {{ \Illuminate\Support\Carbon::parse($record->created_at)->format('d/m/Y H:i') }}
                                <br><span>Oleh {{ $record->creator_name ?? 'Tidak direkodkan' }}</span>
                            </td>
                            <td role="cell" data-label="Jenis borang">{{ $record->form_type }}</td>
                            <td role="cell" data-label="Tindakan">
                                <div class="report-actions">
                                    <form class="report-action" method="get" action="{{ $reportUrl }}#cetak" target="_blank" rel="noopener">
                                        <button class="urus-btn" type="submit" aria-label="Cetak {{ $record->name }}" title="Cetak">
                                            <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                                <path d="M6 9V3h12v6M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/>
                                                <path d="M6 14h12v7H6zM18 12h.01"/>
                                            </svg>
                                            <span class="dashboard-mobile-only" aria-hidden="true">Cetak</span>
                                        </button>
                                    </form>
                                    <form class="report-action" method="get" action="{{ route('report.generated.download', $record->id) }}">
                                        <button class="urus-btn report-download" type="submit" aria-label="Muat turun PDF {{ $record->name }}" title="Muat turun PDF">
                                            <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                                <path d="M12 3v12m-5-5 5 5 5-5"/>
                                                <path d="M4 17v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2"/>
                                            </svg>
                                            <span class="dashboard-mobile-only" aria-hidden="true">Muat turun PDF</span>
                                        </button>
                                    </form>
                                    @can('delete-reports')
                                    <form class="report-action" method="post" action="{{ route('report.generated.destroy', $record->id) }}" data-sweet-alert-report-delete onsubmit="return window.reportDeleteConfirmationReady === true || confirm('Padam laporan ini?')">
                                        @csrf
                                        @method('DELETE')
                                        <input type="hidden" name="reports_page" value="{{ $panel['reports']->currentPage() }}">
                                        @foreach ($panel['reportListParameters'] as $name => $value)
                                            <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                                        @endforeach
                                        <button class="urus-btn report-delete" type="submit" aria-label="Padam {{ $record->name }}" title="Padam">
                                            <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                                <path d="M3 6h18M8 6V4h8v2"/>
                                                <path d="M5 6l1 14a2 2 0 0 0 2 2h8a2 2 0 0 0 2-2l1-14"/>
                                                <path d="M10 10v8M14 10v8"/>
                                            </svg>
                                            <span class="dashboard-mobile-only" aria-hidden="true">Padam</span>
                                        </button>
                                    </form>
                                    @endcan
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr role="row"><td role="cell" colspan="5">Belum ada laporan dijana.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{-- Ringkasan rekod dan pagination seragam dengan halaman portal lain. --}}
        @php($current = $reports->currentPage())
        @php($last = $reports->lastPage())
        <div class="record-pagination-bar">
            <div class="report-list-summary">
                @if ($reports->total() > 0)
                    <p class="record-pagination-summary">
                        Papar {{ $reports->firstItem() }} hingga {{ $reports->lastItem() }}
                        daripada {{ $reports->total() }} jumlah keseluruhan rekod
                    </p>
                @else
                    <p class="record-pagination-summary">Tiada rekod untuk dipaparkan.</p>
                @endif
                {{-- Kekal di sebelah ringkasan, tetapi dihantar bersama pilihan susunan. --}}
                <select name="per_page" form="report-list-filters" class="report-list-filter" aria-label="Rekod setiap halaman" data-desktop-picker>
                    @foreach ($panel['reportPageSizes'] as $pageSize)
                        <option value="{{ $pageSize }}" @selected($reports->perPage() === $pageSize)>{{ $pageSize }}</option>
                    @endforeach
                </select>
            </div>

            @if ($reports->total() > 0)
                <nav class="record-pagination-nav" aria-label="Navigasi halaman laporan">
                    @if ($current > 1)
                        <a class="record-pagination-control" href="{{ $reports->url(1) }}" title="Halaman pertama" aria-label="Halaman pertama">«</a>
                        <a class="record-pagination-control" href="{{ $reports->previousPageUrl() }}" title="Halaman sebelumnya" aria-label="Halaman sebelumnya">‹</a>
                    @else
                        <span class="record-pagination-control is-disabled" title="Halaman pertama" aria-label="Halaman pertama" aria-disabled="true">«</span>
                        <span class="record-pagination-control is-disabled" title="Halaman sebelumnya" aria-label="Halaman sebelumnya" aria-disabled="true">‹</span>
                    @endif

                    @include('partials.pagination-page-jump', [
                        'paginator' => $reports,
                        'current' => $current,
                        'last' => $last,
                        'id' => 'report-page-jump',
                    ])

                    @if ($reports->hasMorePages())
                        <a class="record-pagination-control" href="{{ $reports->nextPageUrl() }}" title="Halaman seterusnya" aria-label="Halaman seterusnya">›</a>
                        <a class="record-pagination-control" href="{{ $reports->url($last) }}" title="Halaman terakhir" aria-label="Halaman terakhir">»</a>
                    @else
                        <span class="record-pagination-control is-disabled" title="Halaman seterusnya" aria-label="Halaman seterusnya" aria-disabled="true">›</span>
                        <span class="record-pagination-control is-disabled" title="Halaman terakhir" aria-label="Halaman terakhir" aria-disabled="true">»</span>
                    @endif
                </nav>
            @endif
        </div>
    </div>
</div>
