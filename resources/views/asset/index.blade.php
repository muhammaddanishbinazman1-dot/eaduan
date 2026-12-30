<!DOCTYPE html>
<html lang="ms">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Maklumat Aset-Aset ICT</title>
    @include('partials.portal-session-guard')
    {{-- Cegah kilatan mesej sandaran sebelum SweetAlert2 siap. --}}
    <style>
        html.asset-feedback-pending .asset-page .status-message,
        html.asset-feedback-pending .asset-page span.asset-error {
            display: none !important;
        }
    </style>
    <script>
        document.documentElement.classList.add('asset-feedback-pending');
        const assetFeedbackGuardTimeout = window.setTimeout(function () {
            if (document.documentElement.classList.contains('asset-feedback-pending')) {
                document.documentElement.classList.remove('asset-feedback-pending');
                console.error('Alert aset tidak siap; mesej sandaran dipaparkan.');
            }
        }, 10000);

        function releaseAssetFeedbackGuard() {
            window.clearTimeout(assetFeedbackGuardTimeout);
            document.documentElement.classList.remove('asset-feedback-pending');
        }
    </script>
    <script>
        // Sediakan dropdown kategori sebelum paparan pertama tanpa menunggu skrip portal lain.
        document.addEventListener('change', function (event) {
            const select = event.target;
            if (!(select instanceof HTMLSelectElement) || !select.matches('[data-asset-mobile-category]')) {
                return;
            }

            // Guna pautan semasa supaya carian dan pilihan senarai dibawa ke kategori seterusnya.
            const category = document.querySelector(`[data-asset-category-tab="${CSS.escape(select.value)}"]`);
            if (category) {
                window.location.assign(category.href);
            }
        });
        document.documentElement.classList.add('asset-category-filter-ready');
    </script>
    @vite(['resources/css/entries/asset.css', 'resources/js/asset-page.js'])
</head>
<body class="portal-ui portal-mobile-layout portal-records-mobile asset-page" data-notification-feed-url="{{ route('notification.feed') }}" data-staff-id="{{ session('Staff_ID') }}">
    <div class="shell">
        @include('partials.portal-navigation', ['activePage' => 'asset', 'withMobileMenu' => true])
        @include('partials.portal-mobile-menu', ['activePage' => 'asset'])
        <a class="dashboard-mobile-only dashboard-skip" href="#portal-records-content">Langkau ke kandungan</a>

        <main class="main" id="portal-records-content" tabindex="-1">
            @unless($liveListRefresh ?? false)
            @component('partials.portal-header')
                <div>
                    <div class="greet dashboard-desktop-label"><b>Senarai,</b></div>
                    <h1><span class="dashboard-desktop-label">Maklumat Aset-Aset ICT dan Rekod Penyelenggaraan</span><span class="dashboard-mobile-only">Aset ICT</span></h1>
                </div>

                <div class="who">
                    <div class="notif">
                        <div class="notif-wrap">
                            <button type="button" class="notif-toggle" id="notifToggle" aria-controls="notifPanel" aria-expanded="false">
                                <span class="dashboard-notif-label">Notifikasi</span>
                                <span class="notif-bell" aria-hidden="true">🔔</span>
                                <span class="badge" id="notifBadge">{{ $jumlahNotification }}</span>
                            </button>

                            @include('partials.portal-notification-panel', ['panelId' => 'notifPanel', 'itemsView' => 'partials.itemnotif'])
                        </div>

                        <div class="notif-wrap">
                            <button type="button" class="notif-toggle" id="noticeToggle" aria-controls="noticePanel" aria-expanded="false">
                                <span class="dashboard-notif-label">Notis</span>
                                <span class="notif-bell" aria-hidden="true">📩</span>
                                <span class="badge" id="noticeBadge">{{ $jumlahNotice }}</span>
                            </button>

                            @include('partials.portal-notification-panel', ['panelId' => 'noticePanel', 'itemsView' => 'partials.itemnotice'])
                        </div>
                    </div>

                    <div class="av">👤</div>
                    <div class="dashboard-desktop-label"><b>{{ $staffRole }}</b></div>
                </div>
            @endcomponent
            @endunless

            <div class="dash-content staff-content">
                <div class="staff-body">
                    @if (session('error'))
                        <div class="status-message error" role="alert" id="assetSessionErrorFallback">{{ session('error') }}</div>
                    @endif

                    @if (session('asset_disposal_error'))
                        <div class="status-message error" role="alert" id="assetDisposalErrorFallback">{{ session('asset_disposal_error') }}</div>
                    @endif

                    @if (session('status_updated'))
                        <div class="status-message success" role="status" id="assetStatusUpdatedFallback">{{ session('status_updated') }}</div>
                    @endif

                    @if (session('status_error'))
                        <div class="status-message error" role="alert" id="assetStatusErrorFallback">{{ session('status_error') }}</div>
                    @endif

                    @php
                        $completedStatusError = $errors->first() === 'Status aduan yang telah selesai tidak boleh diubah.'
                            ? $errors->first()
                            : null;
                    @endphp

                    @if ($errors->any() && ! session('asset_delete_error'))
                        <div class="status-message error" role="alert" id="{{ $completedStatusError ? 'completedStatusErrorFallback' : 'assetValidationErrorFallback' }}">{{ $errors->first() }}</div>
                    @endif

                    <div class="staff-heading">
                        <div class="maklumat-kecil dashboard-desktop-label">
                            @include('partials.portal-inline-notice', ['message' => 'Penyelenggaraan berat ialah penyelenggaraan aset yang mempunyai kos penyelenggaraan melebihi RM0.'])
                        </div>

                        @if ($bolehUrus && ! $isMaintenanceOverview)
                            <div class="staff-heading-actions">
                                <button
                                    type="button"
                                    class="urus-btn"
                                    onclick="document.getElementById('assetCreateDialog').showModal()"
                                >
                                    <b>Tambah Aset</b>
                                </button>
                            </div>
                        @endif
                    </div>

                    {{-- Ringkasan kos dan bilangan kekal pada paparan desktop. --}}
                    @fragment('assetSummary')
                    <div class="asset-summary-grid" aria-label="Ringkasan aset ICT">
                        <div class="asset-summary-card">
                            <span>Jumlah aset ICT (tidak termasuk lesen perisian) </span>
                                <strong id="assetInventoryCount" data-live-search-value>{{ $jumlahAsetIct }}</strong>
                        </div>
                        <div class="asset-summary-card">
                            <span>Jumlah langganan lesen perisian </span>
                                <strong id="assetSubscriptionCount" data-live-search-value>{{ $jumlahLanggananLesen }}</strong>
                        </div>
                        <div class="asset-summary-card">
                            <span>Jumlah kos asas aset ICT (kecuali lesen)</span>
                                <strong id="assetBaseCost" data-live-search-value>RM{{ number_format((float) $kosAsetAsas, 2) }}</strong>
                        </div>
                        <div class="asset-summary-card">
                            <span>Jumlah kos penyelenggaraan ICT (kecuali lesen)</span>
                                <strong id="assetMaintenanceCost" data-live-search-value>RM{{ number_format((float) $jumlahKosPenyelenggaraan, 2) }}</strong>
                        </div>
                        <div class="asset-summary-card">
                            <span>Jumlah kos lesen perisian</span>
                                <strong id="assetLicenseCost" data-live-search-value>RM{{ number_format((float) $jumlahKosLesenPerisian, 2) }}</strong>
                        </div>
                    </div>

                    @endfragment
                    <label class="asset-mobile-filter asset-mobile-category-filter">
                        Kategori aset
                        <select id="asset-mobile-category" data-asset-mobile-category>
                            @if ($category === 'maintenance')
                                <option value="maintenance" selected hidden>Penyelenggaraan Berat / Ringan</option>
                            @endif
                            @foreach ($categories as $categoryKey => $categoryLabel)
                                <option value="{{ $categoryKey }}" @selected($category === $categoryKey)>{{ $categoryLabel }}</option>
                            @endforeach
                        </select>
                    </label>

                    {{-- Carian dan tapisan senarai berkongsi satu borang supaya nilainya dihantar bersama. --}}
                    <form
                        id="asset-list-search"
                        method="GET"
                        action="{{ route('asset.index') }}"
                        class="{{ $hasAssetSearch ? 'urus-search asset-search' : 'asset-maintenance-controls' }}"
                        @if ($hasAssetSearch) data-auto-submit-search data-live-search data-search-status-target="assetSearchStatus" data-search-loading @endif
                    >
                        <input type="hidden" name="category" value="{{ $category }}">
                        @if ($hasAssetSearch)
                            <input
                                aria-label="Carian aset"
                                name="q"
                                type="search"
                                placeholder="Buat Carian."
                                value="{{ $search }}"
                                data-auto-submit-query
                            >
                        @endif

                        {{-- Tab Semua tiada tapisan status kerana jenis status berbeza mengikut kategori. --}}
                        @if (! $isMaintenanceOverview && $category !== 'all')
                            <select
                                name="status"
                                aria-label="Tapis mengikut status aset"
                                data-auto-submit-filter
                            >
                                <option value="all" @selected($statusFilter === 'all')>Semua status</option>
                                @foreach ($statusOptions as $status)
                                    <option value="{{ $status }}" @selected($statusFilter === $status)>
                                        {{ $status }}
                                    </option>
                                @endforeach
                            </select>
                        @endif

                        <select name="sort" aria-label="Susun senarai aset"
                            @if ($hasAssetSearch) data-auto-submit-filter @else data-asset-list-submit @endif>
                            <option value="asc" @selected($sortDirection === 'asc')>Menaik</option>
                            <option value="desc" @selected($sortDirection === 'desc')>Menurun</option>
                        </select>

                        {{-- Penapis tahun aset diterima, untuk tab inventori sahaja. --}}
                        @if (! $isMaintenanceOverview)
                            @fragment('assetYearOptions')
                            <select id="asset-year-filter" name="year" aria-label="Tapis mengikut tahun aset diterima" data-auto-submit-filter>
                                <option value="all" @selected($tahunDipilih === 'all')>Semua tahun</option>
                                @foreach ($tahunPilihan as $tahun)
                                    <option id="assetYearCount-{{ $tahun }}" data-live-search-value value="{{ $tahun }}" @selected($tahunDipilih === (string) $tahun)>{{ $tahun }} ({{ $jumlahAsetMengikutTahun[$tahun] ?? 0 }})</option>
                                @endforeach
                            </select>
                            @endfragment
                        @endif

                        @if (! $isMaintenanceOverview)
                            @foreach ($complaintSelections as $selectedAssetId => $selectedComplaintId)
                                <input type="hidden" name="complaint_id[{{ $selectedAssetId }}]" value="{{ $selectedComplaintId }}">
                            @endforeach
                        @endif
                        @if ($hasAssetSearch)
                            <p id="assetSearchStatus" class="asset-search-status" role="status" aria-live="polite"></p>
                        @endif
                    </form>

                    {{-- Pilihan kategori dan senarai aset mengikut kategori. --}}
                    @fragment('assetCategoryCounts')
                    <nav class="asset-tabs" aria-label="Kategori aset">
                        @foreach ($categories as $categoryKey => $categoryLabel)
                            @php
                                $tabParameters = [
                                    'category' => $categoryKey,
                                    ...($search !== '' ? ['q' => $search] : []),
                                    ...$listOptions,
                                ];
                            @endphp
                            <a
                                class="asset-tab{{ $category === $categoryKey ? ' active' : '' }}"
                                href="{{ route('asset.index', $tabParameters) }}"
                                data-asset-category-tab="{{ $categoryKey }}"
                                @if ($category === $categoryKey) aria-current="page" @endif
                            >
                                {{ $categoryLabel }}
                                 {{-- Kiraan Semua ialah jumlah semua kategori. --}}
                                @php
                                    $jumlahTab = $categoryKey === 'all'
                                        ? array_sum($jumlahAsetMengikutKategori)
                                        : ($jumlahAsetMengikutKategori[$categoryKey] ?? null);
                                @endphp
                                @if ($jumlahTab !== null)
                                    <span id="assetCategoryCount-{{ $categoryKey }}" class="asset-tab-count" data-live-search-value>({{ $jumlahTab }})</span>
                                @endif
                            </a>
                        @endforeach
                    </nav>
                    @endfragment

                    {{-- Guna satu sumber kemas kini bagi setiap senarai untuk mengelakkan permintaan berganda. --}}
                    @fragment('assetResults')
                    <div id="assetResults" data-async-results data-live-category="{{ $category }}"
                        @if (! $hasAssetSearch)
                            data-live-results
                        @elseif (! $isMaintenanceOverview)
                            data-live-page="{{ $assets->currentPage() }}"
                                                        @if ($statusFilter !== 'all' || $tahunDipilih !== 'all') data-live-last-page="{{ $assets->lastPage() }}" @endif
                        @endif>
                    @if ($isMaintenanceOverview)
                        @include('asset.maintenance-overview')
                    @else
                     
                    @if ($category === 'all')
                        @include('asset.all-list')
                    @else
                    <div class="staff-table-wrap">
                        {{-- Baris jadual yang sama menjadi kad pada telefon dan mengekalkan pencetus dialog. --}}
                        <table role="table" class="staff-table asset-table{{ $category === 'Hardware_Accessories' ? ' asset-table-main' : '' }}{{ in_array($category, ['network', 'server'], true) ? ' asset-table-compact' : '' }}">
                            <thead role="rowgroup">
                                <tr role="row">
                                    @if (! in_array($category, ['network', 'server'], true))
                                        <th scope="col">Bil.</th>
                                    @endif
                                    @if ($category === 'network')
                                        <th>ID Rangkaian:</th>
                                        <th>ID Aset:</th>
                                        <th class="table-heading-start">Nama:</th>
                                        <th>Jenama Perkakasan/Rangkaian:</th>
                                        <th>Alamat IP:</th>
                                        <th class="table-heading-end">Kos Asal:</th>
                                        <th class="table-heading-end">Jumlah Kos Penyelenggaraan:</th>
                                        <th>Status Perkakasan:</th>
                                    @elseif ($category === 'license')
                                        <th>ID Aset:</th>
                                        <th class="table-heading-start">Nama Aset:</th>
                                        <th class="table-heading-start">Pemilik:</th>
                                        <th>Status Lesen:</th>
                                        <th class="table-heading-end">Kos Semasa:</th>
                                        <th class="table-heading-end">Jumlah terkumpul bayaran langganan:</th>
                                        @elseif ($category === 'server')
                                        <th>ID Pelayan:</th>
                                        <th>ID Aset:</th>
                                        <th class="table-heading-start">Nama Pelayan:</th>
                                        <th>Status:</th>
                                        <th>Sistem operasi:</th>
                                        <th class="table-heading-end">Kos Asal:</th>
                                        <th class="table-heading-end">Jumlah kos penyelenggaraan:</th>
                                    @elseif ($category === 'Hardware_Accessories')
                                        <th>ID ASET:</th>
                                        <th class="table-heading-start">Nama:</th>
                                        <th class="table-heading-start">Nama Pemilik aset:</th>
                                        <th class="table-heading-end">Kos Asal:</th>
                                        <th>Status Aset:</th>
                                        <th>Tarikh perolehan aset:</th>
                                        <th class="table-heading-end">Jumlah kos penyelenggaraan:</th>
                                    @else 
                                    <th>ID ASET:</th>
                                    <th class="table-heading-start">Nama:</th>
                                    <th class="table-heading-start">Nama Pemilik aset:</th>
                                    <th>Unit Bahagian:</th>
                                    <th>Jenis:</th>
                                        <th>Jenama:</th>
                                        <th class="table-heading-end">Kos Asal:</th>
                                        <th>Status Aduan:</th>
                                        <th>Tarikh perolehan aset:</th>
                                        <th class="table-heading-start">Dimasukkan oleh:</th>
                                        <th class="table-heading-end">{{ $hasComplaintSelection ? 'Kos / jumlah kos penyelenggaraan:' : 'Jumlah kos penyelenggaraan:' }}</th>
                                        @if ($hasComplaintSelection)
                                            <th>Tarikh Dijadualkan:</th>
                                            <th>Tarikh Penyelenggaraan:</th>
                                        @endif
                                        <th>Kod aduan:</th>
                                        @if ($hasComplaintSelection)
                                            <th class="staff-review-column">Ulasan dan Syor Staf:</th>
                                            <th>Rekod perkembangan dan sejarah:</th>
                                        @endif
                                    @endif
                                    @if ($bolehUrus && ! in_array($category, ['Hardware_Accessories', 'network', 'server', 'license'], true))
                                        <th class="table-heading-end">TINDAKAN:</th>
                                    @endif
                                </tr>
                            </thead>
                            <tbody role="rowgroup">
                                @forelse ($assets as $asset)
                                    <tr
                                        id="asset-row-{{ bin2hex($asset->asset_ID) }}" role="row"
                                        {{-- Butiran terperinci dibuka dalam dialog supaya senarai kekal ringkas. --}}
                                        @if (in_array($category, ['Hardware_Accessories', 'network', 'server', 'license'], true))
                                            class="asset-detail-trigger"
                                            data-detail-dialog="asset-details-{{ bin2hex($asset->asset_ID) }}"
                                            @if ($deferredDialogs->contains($asset->asset_ID))
                                                data-detail-code="{{ $asset->asset_ID }}"
                                                data-detail-url="{{ route('asset.index', array_merge(request()->except(['detail_page', 'detail_tab', 'open_disposal']), ['open_asset' => $asset->asset_ID])) }}"
                                            @endif
                                            tabindex="0"
                                            aria-label="Buka maklumat lengkap {{ $asset->asset_name }}"
                                            aria-haspopup="dialog"
                                            aria-controls="asset-details-{{ bin2hex($asset->asset_ID) }}"
                                        @endif
                                    >
                                        @if (! in_array($category, ['network', 'server'], true))
                                            <td role="cell" data-label="Bil." class="asset-row-number">{{ str_pad((string) (($assets->firstItem() ?? 1) + $loop->index), 2, '0', STR_PAD_LEFT) }}</td>
                                        @endif
                                        @if ($category === 'Hardware_Accessories')
                                            <td role="cell" data-label="Kod aset">{{ $asset->asset_ID }}</td>
                                            <td role="cell" data-label="Nama aset" data-card-field="title">{{ $asset->asset_name }}</td>
                                            <td role="cell" data-label="Pemilik aset">{{ $asset->asset_owner ?: '—' }}</td>
                                            <td role="cell" data-label="Kos asal">{{ $asset->asset_cost !== null ? 'RM '.number_format((float) $asset->asset_cost, 2) : '—' }}</td>
                                            <td role="cell" data-label="Status aset" data-card-field="status">
                                                @include('asset.status-badge', [
                                                    'labelStatus' => ($statusFilter === 'Lain-lain' || $asset->complaint_filter === 'all')
                                                    ? ($asset->display_status ?? '—')
                                                    : ($asset->selected_complaint_status ?? '—'),
                                                ])
                                            </td>
                                            <td role="cell" data-label="Tarikh perolehan">{{ $asset->date_received ? \Carbon\Carbon::parse($asset->date_received)->format('d/m/Y') : '—' }}</td>
                                            <td role="cell" data-label="Jumlah kos penyelenggaraan">{{ $asset->maintenance_cost !== null ? 'RM '.number_format((float) $asset->maintenance_cost, 2) : '—' }}</td>
                                        @elseif ($category === 'network')
                                            <td role="cell" data-label="ID rangkaian">{{ $asset->network_ID ?? '—' }}</td>
                                            <td role="cell" data-label="Kod aset">{{ $asset->asset_ID }}</td>
                                            <td role="cell" data-label="Nama aset" data-card-field="title">{{ $asset->asset_name }}</td>
                                            <td role="cell" data-label="Jenama">{{ $asset->brand ?? '—' }}</td>
                                            <td role="cell" data-label="Alamat IP">{{ $asset->ip_address ?? '—' }}</td>
                                            {{-- Guna harga perkakasan lama jika kos asal belum direkodkan. --}}
                                            @php
                                                $kosAsalRangkaian = $asset->asset_cost ?? $asset->hardware_price;
                                            @endphp
                                            <td role="cell" data-label="Kos asal">{{ $kosAsalRangkaian !== null ? 'RM '.number_format((float) $kosAsalRangkaian, 2) : '—' }}</td>
                                            <td role="cell" data-label="Jumlah kos penyelenggaraan">{{ $asset->maintenance_cost !== null ? 'RM '.number_format((float) $asset->maintenance_cost, 2) : '—' }}</td>
                                            <td role="cell" data-label="Status perkakasan" data-card-field="status">
                                                @include('asset.status-badge', ['labelStatus' => $asset->display_status ?? '—'])
                                            </td>
                                        @elseif ($category === 'license')
                                            <td role="cell" data-label="Kod aset">{{ $asset->asset_ID }}</td>
                                            <td role="cell" data-label="Nama aset" data-card-field="title">{{ $asset->asset_name }}</td>
                                            <td role="cell" data-label="Pemilik">{{ $asset->asset_owner ?? '—' }}</td>
                                            <td role="cell" data-label="Status lesen" data-card-field="status">
                                                @include('asset.status-badge', ['labelStatus' => $asset->license_status ?? 'Tiada status'])
                                            </td>
                                            <td role="cell" data-label="Kos semasa">{{ $asset->license_price !== null ? 'RM '.number_format((float) $asset->license_price, 2) : '—' }}</td>
                                            <td role="cell" data-label="Jumlah bayaran langganan">RM {{ number_format((float) ($asset->amount_paid_total ?? 0), 2) }}</td>
                                            @elseif ($category === 'server')
                                                <td role="cell" data-label="ID pelayan">{{ $asset->server_ID ?? '-' }}</td>
                                                <td role="cell" data-label="Kod aset">{{ $asset->asset_ID ?? '-' }}</td>
                                                <td role="cell" data-label="Nama pelayan" data-card-field="title">{{ $asset->server_name ?? '-' }}</td>
                                                <td role="cell" data-label="Status" data-card-field="status">
                                                    @include('asset.status-badge', ['labelStatus' => $asset->display_status ?? '—'])
                                                </td>
                                                <td role="cell" data-label="Sistem operasi">{{ $asset->server_os ?? '-' }}</td>
                                                {{-- Paparkan jumlah terkumpul bagi aset, termasuk apabila dialog menapis satu aduan. --}}
                                                <td role="cell" data-label="Kos asal">{{ $asset->asset_cost !== null ? 'RM '.number_format((float) $asset->asset_cost, 2) : '—' }}</td>
                                                <td role="cell" data-label="Jumlah kos penyelenggaraan">{{ $asset->asset_m_grandtotal !== null ? 'RM '.number_format((float) $asset->asset_m_grandtotal, 2) : '—' }}</td>
                                        @else 
                                           <td role="cell" data-label="Kod aset">{{ $asset->asset_ID }}</td>
                                           <td role="cell" data-label="Nama aset" data-card-field="title">{{ $asset->asset_name }}</td>
                                            <td role="cell" data-label="Pemilik aset">{{ $asset->asset_owner ?? '—' }}</td>
                                            <td role="cell" data-label="Unit Bahagian">{{ $asset->asset_sub_unit ?? '—' }}</td>
                                            <td role="cell" data-label="Jenis">{{ $asset->asset_type }}</td>
                                            <td role="cell" data-label="Jenama">{{ $asset->brand ?? '—' }}</td>
                                            <td role="cell" data-label="Kos asal">{{ $asset->asset_cost !== null ? 'RM ' . number_format((float) $asset->asset_cost, 2) : '-' }}</td>
                                            <td role="cell" data-label="Status aduan" data-card-field="status">
                                                @include('asset.status-badge', [
                                                    'labelStatus' => ($statusFilter === 'Lain-lain' || $asset->complaint_filter === 'all')
                                                    ? ($asset->display_status ?? '—')
                                                    : ($asset->selected_complaint_status ?? '—'),
                                                ])
                                            </td>
                                            <td role="cell" data-label="Tarikh perolehan">{{ $asset->date_received ? \Carbon\Carbon::parse($asset->date_received)->format('d/m/Y'): '-' }} </td>
                                            <td role="cell" data-label="Dimasukkan oleh">{{ $asset->Staff_Name ?? 'Staf tidak dijumpai' }}</td>
                                            <td role="cell" data-label="Kos penyelenggaraan">{{ $asset->maintenance_cost !== null ? 'RM ' . number_format((float) $asset->maintenance_cost, 2) : '-' }}</td>
                                            @if ($hasComplaintSelection)
                                            <td role="cell" data-label="Tarikh dijadualkan">{{ $asset->scheduled_date ? \Carbon\Carbon::parse($asset->scheduled_date)->format('d/m/Y') : '-' }}</td>    
                                            <td role="cell" data-label="Tarikh penyelenggaraan">{{ $asset->maintenance_date ? \Carbon\Carbon::parse($asset->maintenance_date)->format('d/m/Y') : '-' }}</td> 
                                            @endif
                                            <td role="cell" data-label="Kod aduan">
                                                <form method="GET" action="{{ route('asset.index') }}">
                                                    <input type="hidden" name="category" value="{{ $category }}">
                                                    <input type="hidden" name="page" value="{{ $assets->currentPage() }}">
                                                    @foreach ($listOptions as $name => $value)
                                                        <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                                                    @endforeach
                                                    @if ($statusFilter !== 'all')
                                                        <input type="hidden" name="status" value="{{ $statusFilter }}">
                                                    @endif
                                                    @if ($search !== '')
                                                        <input type="hidden" name="q" value="{{ $search }}">
                                                    @endif
                                                    @foreach ($complaintSelections as $selectedAssetId => $selectedComplaintId)
                                                        @if ($selectedAssetId !== $asset->asset_ID)
                                                            <input type="hidden" name="complaint_id[{{ $selectedAssetId }}]" value="{{ $selectedComplaintId }}">
                                                        @endif
                                                    @endforeach
                                                    <select id="complaint_list_{{ $asset->asset_ID }}" name="complaint_id[{{ $asset->asset_ID }}]" aria-label="Kod aduan untuk {{ $asset->asset_name }}" class="{{ $asset->complaint_filter !== 'all' && $asset->selected_complaint_status !== 'Selesai' ? 'complaint-code-open' : '' }}" onchange="this.form.submit()">
                                                        <option value="all" @selected($asset->complaint_filter === 'all')>Semua</option>
                                                        @foreach ($complaintOptionsByAsset->get($asset->asset_ID, collect()) as $complaintOption)
                                                            <option
                                                                value="{{ $complaintOption->c_ID }}"
                                                                @class(['complaint-code-open' => ($complaintOption->m_status ?? 'Baru') !== 'Selesai'])
                                                                @selected($asset->complaint_filter === (string) $complaintOption->c_ID)
                                                            >
                                                                AD-{{ str_pad((string) $complaintOption->c_ID, 4, '0', STR_PAD_LEFT) }} — {{ $complaintOption->c_title }}
                                                            </option>
                                                        @endforeach
                                                    </select>
                                                </form>
                                            </td>
                                        @endif
                                        @if ($hasComplaintSelection && ! in_array($category, ['license', 'Hardware_Accessories', 'network', 'server'], true))
                                            <td role="cell" data-label="Ulasan dan syor staf" class="staff-review-column">
                                                @if (
                                                    $asset->complaint_filter !== 'all'
                                                    && $asset->staff_review !== null
                                                    && $asset->staff_review !== ''
                                                )
                                                   <details class="asset-audit-history">
                                                    <summary>Ulasan dan Syor Staf:</summary>
                                                    <div class="asset-staff-review">
                                                        {{ $asset->staff_review }}
                                                        <br> <small>Oleh: {{ $asset->staff_review_author ?? 'Staf #'.$asset->staff_review_by }}
                                             </small> </div>
                                                   </details>
                                                @else
                                                    —
                                                @endif
                                            </td>
                                        @endif
                                       @if ($hasComplaintSelection && ! in_array($category, ['license', 'Hardware_Accessories', 'network', 'server'], true)) <td role="cell" data-label="Rekod perkembangan dan sejarah">
                                            @php
                                                $historyForAsset = $assetAuditHistory->get($asset->asset_ID, collect());

                                                if ($asset->complaint_filter !== 'all') {
                                                    $historyForAsset = $historyForAsset
                                                        ->where('c_ID', (int) $asset->complaint_filter)
                                                        ->values();
                                                }
                                            @endphp

                                            @if ($asset->complaint_filter !== 'all')
                                                @if ($historyForAsset->isNotEmpty())
                                                    <details class="asset-audit-history">
                                                        <summary>Rekod perkembangan/sejarah pengurusan aset ({{ $historyForAsset->count() }})</summary>
                                                        <ol>
                                                            @foreach ($historyForAsset as $auditEvent)
                                                                <li>
                                                                    @if (
                                                                        $auditEvent->change_type === null
                                                                        || in_array($auditEvent->change_type, ['status', 'status_and_details'], true)
                                                                    )
                                                                        <div>
                                                                            Status:
                                                                            {{ $auditEvent->status_from ?? '-' }}
                                                                            &rarr;
                                                                            {{ $auditEvent->status_to }}
                                                                        </div>
                                                                    @endif

                                                                    @if (in_array($auditEvent->change_type, ['details', 'status_and_details'], true))
                                                                        <div>
                                                                            Tarikh penyelenggaraan:
                                                                            {{ $auditEvent->m_date_from ? \Carbon\Carbon::parse($auditEvent->m_date_from)->format('d/m/Y') : '—' }}
                                                                            &rarr;
                                                                            {{ $auditEvent->m_date_to ? \Carbon\Carbon::parse($auditEvent->m_date_to)->format('d/m/Y') : '—' }}
                                                                        </div>

                                                                        <div>
                                                                            Kos:
                                                                            {{ $auditEvent->m_cost_from !== null ? 'RM '.number_format((float) $auditEvent->m_cost_from, 2) : '—' }}
                                                                            &rarr;
                                                                            {{ $auditEvent->m_cost_to !== null ? 'RM '.number_format((float) $auditEvent->m_cost_to, 2) : '—' }}
                                                                        </div>
                                                                    @endif

                                                                    <div>
                                                                        Diubah pada
                                                                        {{ \Carbon\Carbon::parse($auditEvent->changed_at)->format('d/m/Y H:i') }}
                                                                        oleh
                                                                        {{ $auditEvent->Staff_Name ?? 'Staf #'.$auditEvent->Staff_ID }}
                                                                    </div>
                                                                </li>
                                                            @endforeach
                                                        </ol>
                                                    </details>
                                                @else
                                                    -
                                                @endif
                                                @else -
                                            @endif
                                        </td> @endif
                                        @if ($bolehUrus && ! in_array($category, ['Hardware_Accessories', 'network', 'server', 'license'], true))
                                            <td role="cell" data-label="Tindakan" class="asset-actions">
                                                <button
                                                    type="button"
                                                    class="urus-btn"
                                                    data-asset-id="{{ $asset->asset_ID }}"
                                                    data-update-url="{{ route('asset.update', ['assetId' => '__ASSET_ID__']) }}"
                                                    data-asset-version="{{ $asset->edit_version }}"
                                                    data-asset-name="{{ $asset->asset_name }}"
                                                    data-asset-category="{{ $asset->category_key }}"
                                                    data-asset-type="{{ $asset->asset_type }}"
                                                    data-brand="{{ $asset->brand }}"
                                                    data-asset-owner="{{ $asset->asset_owner }}"
                                                    data-asset-sub-unit="{{ $asset->asset_sub_unit }}"
                                                    data-asset-cost="{{ $asset->category_key === 'license' ? $asset->license_price : $asset->asset_cost }}"
                                                    data-asset-status="{{ $asset->display_status }}"
                                                    data-hardware-type="{{ $asset->hardware_type }}"
                                                    data-hardware-status="{{ $asset->display_status }}"
                                                    data-ip-address="{{ $asset->ip_address }}"
                                                    data-server-os="{{ $asset->server_os }}"
                                                    data-server-performance="{{ $asset->server_performance }}"
                                                    data-has-license="{{ $asset->license_id !== null ? '1' : '0' }}"
                                                    data-expiration-date="{{ $asset->expiration_date }}"
                                                    data-tarikh-pasang="{{ $asset->tarikh_pasang }}"
                                                    data-date-received="{{ $asset->date_received }}"
                                                    data-maintenance-date="{{ $asset->maintenance_date }}"
                                                    data-maintenance-cost="{{ $asset->maintenance_cost }}"
                                                    data-complaint-filter="{{ $asset->complaint_filter }}"
                                                    data-has-complaints="{{ $asset->has_complaints ? '1' : '0' }}"
                                                    data-maintenance-records="{{ json_encode($maintenanceRecordOptionsByAsset->get($asset->asset_ID, collect())) }}"
                                                >
                                                    Kemaskini
                                                </button>

                                                @if ($asset->category_key === 'license')
                                                    <button
                                                        type="button"
                                                        class="urus-btn"
                                                        data-asset-id="{{ $asset->asset_ID }}"
                                                        data-renew-url="{{ route('asset.license.renew', ['assetId' => '__ASSET_ID__']) }}"
                                                        data-renewal-version="{{ $asset->license_renewal_version }}"
                                                        data-expiration-date="{{ $asset->expiration_date }}"
                                                    >
                                                        Pembaharuan Lesen
                                                    </button>
                                                @endif

                                                {{-- Semua permintaan Padam disemak oleh pelayan selepas pengesahan. --}}
                                                <form
                                                    method="POST"
                                                    action="{{ route('asset.destroy') }}"
                                                    data-preserve-asset-position
                                                    @if (in_array($category, ['Hardware_Accessories', 'network', 'server', 'license'], true))
                                                        data-sweet-alert-delete
                                                    @else
                                                        onsubmit="return confirm('Padam seluruh maklumat aset ini?');"
                                                    @endif
                                                >
                                                    @csrf
                                                    <input type="hidden" name="aksi" value="padam_aset">
                                                    <input type="hidden" name="asset_ID" value="{{ $asset->asset_ID }}">
                                                    <input type="hidden" name="return_category" value="{{ $category }}">
                                                    <input type="hidden" name="return_q" value="{{ $search }}">
                                                    <input type="hidden" name="return_status" value="{{ $statusFilter }}">
                                                    <input type="hidden" name="return_page" value="{{ $assets->currentPage() }}">
                                                    <input type="hidden" name="return_page_count" value="{{ $assets->count() }}">
                                                    @foreach ($listOptions as $name => $value)
                                                        <input type="hidden" name="return_{{ $name }}" value="{{ $value }}">
                                                    @endforeach
                                                    @include('asset.submit-button', ['label' => 'Padam', 'extraClass' => 'staff-delete'])
                                                </form>
                                            </td>
                                        @endif
                                    </tr>
                                @empty
                                    <tr role="row">
                                        @php
                                            $emptyStateColumnCount = match ($category) {
                                                'Hardware_Accessories' => 8,
                                                'network' => 8,
                                                'license' => 7,
                                                'server' => 7,
                                                default => 13 + ($hasComplaintSelection ? 4 : 0),
                                            };
                                        @endphp
                                        <td role="cell" colspan="{{ $emptyStateColumnCount + ($bolehUrus && ! in_array($category, ['Hardware_Accessories', 'network', 'server', 'license'], true) ? 1 : 0) }}">Tiada rekod aset dijumpai.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    @endif

                    @if (in_array($category, ['Hardware_Accessories', 'network', 'server', 'license'], true))
                        @foreach ($assets as $asset)
                            @unless ($deferredDialogs->contains($asset->asset_ID))
                                @include('asset.inventory-dialog', ['assetRowNumber' => $assets->firstItem() + $loop->index])
                            @endunless
                        @endforeach
                    @endif

                    {{-- Ringkasan rekod dan pagination kompak seperti kawalan halaman rujukan. --}}
                    <div class="record-pagination-bar">
                        <div class="asset-pagination-summary">
                            @if ($assets->count() > 0)
                                <p class="record-pagination-summary">
                                    Papar {{ $assets->firstItem() }} hingga {{ $assets->lastItem() }}
                                    daripada {{ $assets->total() }} jumlah keseluruhan rekod
                                </p>
                            @else
                                <p class="record-pagination-summary">Tiada rekod untuk dipaparkan.</p>
                            @endif
                            @include('asset.list-page-size')
                        </div>

                        @if ($assets->total() > 0)
                            @php
                                $current = $assets->currentPage();
                                $last = $assets->lastPage();
                            @endphp
                            <nav class="record-pagination-nav" aria-label="Navigasi halaman aset">
                                @if ($current > 1)
                                    <a class="record-pagination-control" href="{{ $assets->url(1) }}" title="Halaman pertama" aria-label="Halaman pertama">«</a>
                                    <a class="record-pagination-control" href="{{ $assets->previousPageUrl() }}" title="Halaman sebelumnya" aria-label="Halaman sebelumnya">‹</a>
                                @else
                                    <span class="record-pagination-control is-disabled" title="Halaman pertama" aria-label="Halaman pertama" aria-disabled="true">«</span>
                                    <span class="record-pagination-control is-disabled" title="Halaman sebelumnya" aria-label="Halaman sebelumnya" aria-disabled="true">‹</span>
                                @endif

                                @include('partials.pagination-page-jump', [
                                    'paginator' => $assets,
                                    'current' => $current,
                                    'last' => $last,
                                    'id' => 'asset-page-jump',
                                ])

                                @if ($assets->hasMorePages())
                                    <a class="record-pagination-control" href="{{ $assets->nextPageUrl() }}" title="Halaman seterusnya" aria-label="Halaman seterusnya">›</a>
                                    <a class="record-pagination-control" href="{{ $assets->url($last) }}" title="Halaman terakhir" aria-label="Halaman terakhir">»</a>
                                @else
                                    <span class="record-pagination-control is-disabled" title="Halaman seterusnya" aria-label="Halaman seterusnya" aria-disabled="true">›</span>
                                    <span class="record-pagination-control is-disabled" title="Halaman terakhir" aria-label="Halaman terakhir" aria-disabled="true">»</span>
                                @endif
                            </nav>
                        @endif
                    </div>
                    @endif
                    </div>
                    @endfragment
                </div>

                <div class="footer">
                    Hak Cipta Terpelihara &copy; Majlis Daerah Marang {{ date('Y') }}
                </div>
            </div>
        </main>
    </div>

<template id="assetDetailLoading">
    <dialog class="staff-dialog asset-detail-dialog" aria-busy="true">
        <div class="asset-detail-heading">
            <div>
                <p class="asset-detail-eyebrow" data-asset-loading-code></p>
                <h2 data-asset-loading-title></h2>
            </div>
            <button type="button" class="asset-detail-close" aria-label="Tutup maklumat aset" data-close-dialog>×</button>
        </div>
        <p class="asset-detail-section" role="status">Memuatkan maklumat aset…</p>
    </dialog>
</template>

@include('asset.create-dialog')

    {{-- Borang untuk mengemas kini aset dan memperbaharui lesen. --}}
    @if ($bolehUrus)
        @if ($disposalForm !== null)
            @include('asset.disposal', $disposalForm)
        @endif

@include('asset.edit-dialog')

@include('asset.license-renew-dialog')

    @endif

@include('asset.interactions')
</body>
</html>
