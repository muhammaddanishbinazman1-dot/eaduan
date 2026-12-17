<!DOCTYPE html>
<html lang="ms">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Senarai Aduan ICT</title>
    @include('partials.portal-session-guard')
    @vite(['resources/css/entries/complaint-list.css', 'resources/js/app.js'])
</head>
<body class="portal-ui portal-mobile-layout portal-records-mobile complaint-page" data-notification-feed-url="{{ route('notification.feed') }}" data-staff-id="{{ session('Staff_ID') }}">
    {{-- Susun atur halaman --}}
    <div class="urus-shell">
        @include('partials.portal-navigation', ['activePage' => 'complaint', 'withMobileMenu' => true])
        @include('partials.portal-mobile-menu', ['activePage' => 'complaint'])
        <a class="dashboard-mobile-only dashboard-skip" href="#portal-records-content">Langkau ke kandungan</a>

        <main class="urus-main" id="portal-records-content" tabindex="-1">
            {{-- Bahagian atas dan notifikasi --}}
            @unless($liveListRefresh ?? false)
            @component('partials.portal-header', ['headerClass' => 'topbar urus-topbar'])
                <div>
                    <div class="urus-greet dashboard-desktop-label"><b>Senarai,</b></div>
                    <h1 class="urus-title"><span class="dashboard-desktop-label">Aduan ICT — Semua Rekod</span><span class="dashboard-mobile-only">Aduan ICT</span></h1>
                </div>

                <div class="who">
                    <div class="notif">
                        <div class="notif-wrap">
                            <button type="button" class="notif-toggle" id="notifToggle" aria-controls="notifPanel" aria-expanded="false">
                                <span class="dashboard-notif-label">Notifikasi</span>
                                <span class="notif-bell" aria-hidden="true">🔔</span>
                                <span class="badge" id="notifBadge">
                                    {{ $jumlahNotification ?? 0 }}
                                </span>
                            </button>

                            @include('partials.portal-notification-panel', ['panelId' => 'notifPanel', 'itemsView' => 'partials.itemnotif'])
                        </div>

                        <div class="notif-wrap">
                            <button type="button" class="notif-toggle" id="noticeToggle" aria-controls="noticePanel" aria-expanded="false">
                                <span class="dashboard-notif-label">Notis</span>
                                <span class="notif-bell" aria-hidden="true">📩</span>
                                <span class="badge" id="noticeBadge">
                                    {{ $jumlahNotice ?? 0 }}
                                </span>
                            </button>

                            @include('partials.portal-notification-panel', ['panelId' => 'noticePanel', 'itemsView' => 'partials.itemnotice'])
                        </div>
                    </div>

                    <div class="av">👤</div>
                    <div class="dashboard-desktop-label"><b>{{ $staffRole }}</b></div>
                </div>
            @endcomponent
            @endunless

            <div class="urus-content">
                <div class="urus-body">
                    {{-- Ringkasan aduan dan mesej --}}
                    <div class="urus-info">
                        <div class="urus-info-text dashboard-desktop-label">
                            Makluman-status aduan dan maklumat penyelenggaraan aset perlulah ditukar oleh juruteknik IT MDM setiap kali tindakan diambil.
                        </div>
                        <div class="urus-info-count">
                            {{-- Carian mengemas kini angka sahaja supaya label responsif kekal. --}}
                            <b>@fragment('complaintSummary')<span id="complaintSummary">{{ $complaints->total() }}</span>@endfragment<span class="dashboard-desktop-label"> jumlah aduan direkodkan</span><span class="dashboard-mobile-only"> aduan</span></b>
                        </div>
                    </div>

                    {{-- Carian aduan dan penapis status dikemas kini automatik oleh app.js. --}}
                    <form
                        id="complaint-search-form"
                        method="GET"
                        action="{{ route('complaint.index') }}"
                        class="urus-search"
                        data-auto-submit-search
                        data-results-target="complaintResults"
                        data-summary-target="complaintSummary"
                        data-live-search
                        data-search-status-target="complaintSearchStatus"
                    >
                        <input
                            type="search"
                            name="q"
                            aria-label="Cari aduan"
                            placeholder="Buat Carian."
                            value="{{ $carian }}"
                            data-auto-submit-query
                        >
                        <select name="status" aria-label="Tapis mengikut status" data-auto-submit-filter>
                            <option value="all" @selected($statusFilter === 'all')>Semua status</option>
                            <option value="new" @selected($statusFilter === 'new')>Belum diurus</option>
                            <option value="processing" @selected($statusFilter === 'processing')>Sedang diproses</option>
                            <option value="completed" @selected($statusFilter === 'completed')>Siap</option>
                        </select>
                        <select name="sort" aria-label="Susun mengikut nombor aduan" data-auto-submit-filter>
                            <option value="asc" @selected($sortDirection === 'asc')>Menaik</option>
                            <option value="desc" @selected($sortDirection === 'desc')>Menurun</option>
                        </select>
                        <p id="complaintSearchStatus" class="auto-search-status" role="status" aria-live="polite"></p>
                    </form>

                    {{-- Senarai aduan --}}
                    {{-- Kemas kini automatik menghantar ringkasan dan senarai sahaja. --}}
                    @fragment('complaintResults')
                    <div id="complaintResults" data-async-results>
                        {{-- Dialog rujukan mengekalkan maklumat penuh tanpa memanjangkan jadual. --}}
                        <div class="complaint-table-wrap">
                            <table class="complaint-table" aria-label="Senarai aduan ICT">
                                <thead>
                                    <tr>
                                        <th scope="col" class="complaint-number" aria-sort="{{ $sortDirection === 'desc' ? 'descending' : 'ascending' }}">Bil.</th>
                                        <th scope="col" class="complaint-title-column">Tajuk aduan</th>
                                        <th scope="col" class="complaint-table-wide">Kod aset</th>
                                        <th scope="col" class="complaint-table-wide">Tarikh aduan</th>
                                        <th scope="col">Status</th>
                                        <th scope="col">Butiran Lengkap Aduan</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse ($complaints as $complaint)
                                    @php
                                        $complaintNumber = str_pad($complaint->c_ID, 2, '0', STR_PAD_LEFT);
                                        $status = $complaint->m_status ?? 'Baru';
                                        $assetCategory = match ($complaint->asset_category ?? null) {
                                            'network', 'Rangkaian' => 'network',
                                            'server', 'Server', 'Pelayan' => 'server',
                                            'license', 'Lesen', 'Lesen Perisian' => 'license',
                                            default => 'main',
                                        };
                                        $assetDetailsUrl = $complaint->asset_ID !== null
                                            ? route('asset.index', [
                                                'category' => $assetCategory,
                                                'open_asset' => $complaint->asset_ID,
                                                'detail_complaint_id' => [
                                                    $complaint->asset_ID => (string) $complaint->c_ID,
                                                ],
                                            ])
                                            : route('asset.index');

                                        $statusClass = match ($status) {
                                            'Baru' => 'b-new',
                                            'Dilupuskan' => 'b-disposed',
                                            'Akan dijadualkan' => 'b-scheduled',
                                            'Dalam Proses Penyelenggaraan' => 'b-progress',
                                            'Dalam Proses Gantian' => 'b-replacement',
                                            'Selesai' => 'b-done',
                                            default => 'b-new',
                                        };
                                    @endphp

                                    <tr
                                        @class(['complaint-table-row', 'sasaran' => ($goto ?? 0) === (int) $complaint->c_ID])
                                        id="aduan-{{ $complaint->c_ID }}"
                                        data-asset-url="{{ $assetDetailsUrl }}"
                                    >
                                        <th scope="row" class="complaint-number">
                                            <a class="complaint-asset-link" href="{{ $assetDetailsUrl }}">{{ $complaintNumber }}</a>
                                        </th>
                                        <td class="card-title">{{ $complaint->c_title }}</td>
                                        <td class="complaint-table-wide">
                                            <a class="complaint-asset-link" href="{{ $assetDetailsUrl }}">{{ $complaint->asset_ID ?? '-' }}</a>
                                        </td>
                                        <td class="complaint-table-wide">{{ \Carbon\Carbon::parse($complaint->c_date)->format('d/m/Y H:i') }}</td>
                                        <td>
                                            <span class="card-status {{ $statusClass }}">
                                                {{ $status }}
                                            </span>
                                        </td>
                                        <td>
                                            <button
                                                type="button"
                                                class="complaint-details-toggle urus-btn"
                                                aria-label="Butiran aduan {{ $complaintNumber }}"
                                                aria-haspopup="dialog"
                                                aria-controls="butiran-aduan-{{ $complaint->c_ID }}"
                                            >Butiran</button>
                                            <dialog
                                                class="complaint-details-dialog"
                                                id="butiran-aduan-{{ $complaint->c_ID }}"
                                                aria-labelledby="tajuk-butiran-aduan-{{ $complaint->c_ID }}"
                                            >
                                                <header class="complaint-details-heading">
                                                    <h2 id="tajuk-butiran-aduan-{{ $complaint->c_ID }}">Butiran aduan {{ $complaintNumber }}</h2>
                                                    <form method="dialog">
                                                        <button type="submit" class="complaint-details-close" aria-label="Tutup butiran aduan" autofocus>&times;</button>
                                                    </form>
                                                </header>
                                                <div class="complaint-details-body">
                                                    <h3 class="complaint-details-section-title">Maklumat pengadu</h3>
                                                    <div class="urus-meta">
                                                        <div>
                                                            <div class="meta-label">Nama Pengadu:</div>
                                                            <div class="meta-value">{{ $complaint->nama ?? '-' }}</div>
                                                        </div>

                                                        {{-- Maklumat penyelenggaraan --}}
                                                        <div>
                                                            <div class="meta-label">Jabatan:</div>
                                                            <div class="meta-value">{{ $complaint->department }}</div>
                                                        </div>

                                                        <div>
                                                            <div class="meta-label">Jawatan Pengadu:</div>
                                                            <div class="meta-value">{{ $complaint->c_reporter_position ?: 'Belum direkodkan' }}</div>
                                                        </div>

                                                        <div>
                                                            <div class="meta-label">Kod Aset:</div>
                                                            <div class="meta-value">
                                                                <a
                                                                    class="complaint-asset-link"
                                                                    href="{{ $assetDetailsUrl }}"
                                                                >
                                                                    {{ $complaint->asset_ID ?? '-' }} —
                                                                    {{ $complaint->asset_name ?? 'Tiada aset' }}
                                                                </a>
                                                            </div>
                                                        </div>

                                                        <div>
                                                            <div class="meta-label">Tarikh Aduan:</div>
                                                            <div class="meta-value">
                                                                {{ \Carbon\Carbon::parse($complaint->c_date)->format('d/m/Y H:i') }}
                                                            </div>
                                                        </div>

                                                        <div>
                                                            <div class="meta-label">Tarikh Kerosakan:</div>
                                                            <div class="meta-value">
                                                                {{ $complaint->c_damage_date ? \Carbon\Carbon::parse($complaint->c_damage_date)->format('d/m/Y') : 'Belum direkodkan' }}
                                                            </div>
                                                        </div>

                                                        <div class="complaint-status-maintenance">
                                                            <div>
                                                                <div class="meta-label">Status:</div>
                                                                <div class="meta-value">{{ $status }}</div>
                                                                @if ($status === 'Akan dijadualkan' && $complaint->scheduled_date)
                                                                    <div class="meta-value">
                                                                        Tarikh dijadualkan: {{ \Carbon\Carbon::parse($complaint->scheduled_date)->format('d/m/Y') }}
                                                                    </div>
                                                                @endif
                                                            </div>

                                                            <div>
                                                                <div class="meta-label">Maklumat penyelenggaraan:</div>
                                                                <div class="meta-value">
                                                                    Tarikh:
                                                                    {{ $complaint->m_date ? \Carbon\Carbon::parse($complaint->m_date)->format('d/m/Y') : 'Belum direkodkan' }}
                                                                </div>
                                                                <div class="meta-value">
                                                                    Kos:
                                                                    {{ $complaint->m_cost !== null ? 'RM ' . number_format((float) $complaint->m_cost, 2) : 'Belum direkodkan' }}
                                                                </div>
                                                            </div>
                                                        </div>
                                                    </div>

                                                    {{-- Perihal aduan --}}
                                                    @if (!empty($complaint->c_description))
                                                        <div class="urus-desc">PERIHAL: {{ $complaint->c_description }} </div>
                                                    @endif

                                                    {{-- Sejarah perubahan status --}}
                                                    @php
                                                        $complaintAuditHistory = $auditHistory->get($complaint->maintenance_id, collect());
                                                    @endphp
                                                    @if ($complaintAuditHistory->isNotEmpty())
                                                        <section class="urus-audit-history">
                                                            <h3>Rekod perkembangan status: ({{ $complaintAuditHistory->count() }})</h3>
                                                            <ol>
                                                                @foreach ($complaintAuditHistory as $auditEvent)
                                                                    <li>
                                                                        <strong>
                                                                            {{ $auditEvent->status_from ?? 'Aduan diterima' }}
                                                                            &rarr;
                                                                            {{ $auditEvent->status_to }}
                                                                        </strong>
                                                                        <div>
                                                                           Diubah pada {{ \Carbon\Carbon::parse($auditEvent->changed_at)->format('d/m/Y H:i') }}
                                                                            oleh
                                                                            {{ $auditEvent->Staff_Name ?? ($auditEvent->status_from === null ? 'Rekod awal' : 'Staf #'.$auditEvent->Staff_ID) }}
                                                                        </div>

                                                                        @if ($auditEvent->scheduled_date_from !== $auditEvent->scheduled_date_to)
                                                                            <div>
                                                                                Tarikh dijadualkan:
                                                                                {{ $auditEvent->scheduled_date_from ? \Carbon\Carbon::parse($auditEvent->scheduled_date_from)->format('d/m/Y') : '—' }}
                                                                                {{ $auditEvent->scheduled_date_to ? \Carbon\Carbon::parse($auditEvent->scheduled_date_to)->format('d/m/Y') : '—' }}
                                                                            </div>
                                                                        @endif

                                                                    </li>
                                                                @endforeach
                                                            </ol>
                                                        </section>
                                                    @endif
                                                </div>
                                            </dialog>
                                        </td>
                                    </tr>
                                    @empty
                                        <tr><td colspan="6" class="urus-empty">Maaf, tiada rekod ditemui untuk carian ini</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>

                        {{-- Ringkasan rekod dan pagination kompak seperti kawalan halaman rujukan. --}}
                        <div class="record-pagination-bar">
                            <div class="complaint-pagination-summary">
                                @if ($complaints->total() > 0)
                                    <p class="record-pagination-summary">
                                        Papar {{ $complaints->firstItem() }} hingga {{ $complaints->lastItem() }}
                                        daripada {{ $complaints->total() }} jumlah keseluruhan rekod
                                    </p>
                                @else
                                    <p class="record-pagination-summary">Tiada rekod untuk dipaparkan.</p>
                                @endif
                                {{-- Kekalkan kawalan dalam serpihan pagination dan hantar nilainya bersama tapisan aduan. --}}
                                <select name="per_page" form="complaint-search-form" class="complaint-page-size" aria-label="Rekod setiap halaman" data-complaint-page-size>
                                    @foreach ($pilihanRekodSetiapMuka as $saiz)
                                        <option value="{{ $saiz }}" @selected($complaints->perPage() === $saiz)>{{ $saiz }}</option>
                                    @endforeach
                                </select>
                            </div>

                        @if ($complaints->total() > 0)
                            @php
                                $current = $complaints->currentPage();
                                $last = $complaints->lastPage();
                            @endphp
                            <nav class="record-pagination-nav" aria-label="Navigasi halaman aduan">
                                @if ($current > 1)
                                    <a class="record-pagination-control" href="{{ $complaints->url(1) }}" title="Halaman pertama" aria-label="Halaman pertama">«</a>
                                    <a class="record-pagination-control" href="{{ $complaints->previousPageUrl() }}" title="Halaman sebelumnya" aria-label="Halaman sebelumnya">‹</a>
                                @else
                                    <span class="record-pagination-control is-disabled" title="Halaman pertama" aria-label="Halaman pertama" aria-disabled="true">«</span>
                                    <span class="record-pagination-control is-disabled" title="Halaman sebelumnya" aria-label="Halaman sebelumnya" aria-disabled="true">‹</span>
                                @endif

                                @include('partials.pagination-page-jump', [
                                    'paginator' => $complaints,
                                    'current' => $current,
                                    'last' => $last,
                                    'id' => 'complaint-page-jump',
                                ])

                                @if ($complaints->hasMorePages())
                                    <a class="record-pagination-control" href="{{ $complaints->nextPageUrl() }}" title="Halaman seterusnya" aria-label="Halaman seterusnya">›</a>
                                    <a class="record-pagination-control" href="{{ $complaints->url($last) }}" title="Halaman terakhir" aria-label="Halaman terakhir">»</a>
                                @else
                                    <span class="record-pagination-control is-disabled" title="Halaman seterusnya" aria-label="Halaman seterusnya" aria-disabled="true">›</span>
                                    <span class="record-pagination-control is-disabled" title="Halaman terakhir" aria-label="Halaman terakhir" aria-disabled="true">»</span>
                                @endif
                            </nav>
                        @endif
                        </div>
                    </div>
                    @endfragment
                </div>
          
                <div class="footer">
                    Hak Cipta Terpelihara &copy; Majlis Daerah Marang {{ date('Y') }}
                </div>
            </div>
        </main>
    </div>

    <script>
        // Dengar pada dokumen supaya pilihan baharu terus berfungsi selepas hasil carian diganti.
        document.addEventListener('change', function (event) {
            const field = event.target;
            if (field instanceof HTMLSelectElement && field.matches('[data-complaint-page-size]')) {
                field.form?.requestSubmit();
            }
        });

        document.addEventListener('click', function (event) {
            if (!(event.target instanceof Element)) {
                return;
            }

            const detailsToggle = event.target.closest('.complaint-details-toggle');
            if (detailsToggle) {
                const dialog = document.getElementById(detailsToggle.getAttribute('aria-controls'));
                if (dialog instanceof HTMLDialogElement && !dialog.open) {
                    dialog.showModal();
                }
                return;
            }

            const row = event.target.closest('.complaint-table-row');
            const interactiveElement = event.target.closest(
                'a, button, input, select, textarea, form, label, details, summary, dialog'
            );

            if (!row || interactiveElement) {
                return;
            }

            window.location.assign(row.dataset.assetUrl);
        });

        // Tatal ke baris yang sudah disorot pada paparan awal.
        @if (($goto ?? 0) > 0)
            document.addEventListener('DOMContentLoaded', function () {
                const targetComplaint = document.getElementById('aduan-{{ $goto }}');

                if (targetComplaint) {
                    const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
                    targetComplaint.scrollIntoView({ behavior: reduceMotion ? 'instant' : 'smooth', block: 'center' });
                }
            });
        @endif
    </script>
</body>
</html>
