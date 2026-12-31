<!DOCTYPE html>
<html lang="ms">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Maklumat Staf IT</title>
    @include('partials.portal-session-guard')
    @vite(['resources/css/entries/staff.css', 'resources/js/app.js'])
</head>
@php
    $staffRelatedRecordsError = $errors->first() === "Gagal, staf mempunyai rekod yang berkaitan dengan sistem. Sila tukar kepada status 'Tidak Aktif'.";
@endphp
<body
    class="portal-ui staff-page portal-mobile-layout"
    data-notification-feed-url="{{ route('notification.feed') }}"
    data-staff-id="{{ session('Staff_ID') }}"
    data-notice-success="{{ $noticeSuccess ? 'Notis anda telah dihantar' : '' }}"
    data-staff-created-success="{{ session('staff_created') ? session('success') : '' }}"
    data-staff-deleted-success="{{ session('staff_deleted') ? session('success') : '' }}"
    data-staff-success="{{ ! session('staff_created') && ! session('staff_deleted') ? session('success') : '' }}"
    data-staff-session-error="{{ session('error') }}"
    data-staff-error="{{ $staffRelatedRecordsError ? 'Staf mempunyai rekod yang berkaitan dengan sistem. Sila tukar kepada status Tidak Aktif.' : $errors->first() }}"
    data-staff-related-records-error="{{ $staffRelatedRecordsError ? '1' : '' }}"
>
    <div class="shell">
        <a class="dashboard-mobile-only dashboard-skip" href="#staff-main">Langkau ke kandungan</a>
        @include('partials.portal-navigation', ['activePage' => 'staff', 'withMobileMenu' => true])
        @include('partials.portal-mobile-menu', ['activePage' => 'staff'])

        <main class="main" id="staff-main" tabindex="-1">
            @component('partials.portal-header')
                <div>
                    <div class="greet dashboard-desktop-label"><b>Senarai,</b></div>
                    <h1>Maklumat Staf IT</h1>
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

            <div class="dash-content staff-content">
                <div class="staff-body">
                    {{-- Paparkan senarai staf dan pilihan tindakan. --}}
                    <div class="staff-heading">
                        {{-- Ringkasan desktop turut digunakan sebagai sasaran kemas kini carian. --}}
                        <div class="dashboard-desktop-label">
                            <h2>Senarai Staf IT</h2>
                            <p id="staffSummary">{{ $senaraiStaff->total() }} staff direkodkan</p>
                        </div>

                        @if ($bolehUrus || $bolehHantarNotis)
                            <div class="staff-heading-actions">
                                @if ($bolehUrus)
                                    <button type="button" class="urus-btn action-create" data-create-staff>
                                        <b>Tambah Staf</b>
                                    </button>
                                @endif

                                @if ($bolehHantarNotis)
                                    <button
                                        type="button"
                                        class="urus-btn"
                                        onclick="document.getElementById('noticeDialog').showModal()"
                                    >
                                        <b>Hantar Notis</b>
                                    </button>
                                @endif
                            </div>
                        @endif
                    </div>

                    {{-- Carian staf dikemas kini automatik oleh app.js tanpa memuat semula halaman. --}}
                    <form
                        id="staff-list-search"
                        method="GET"
                        action="{{ route('staff.index') }}"
                        class="staff-search"
                        data-auto-submit-search
                        data-results-target="staffResults"
                        data-summary-target="staffSummary"
                        data-search-status-target="staffSearchStatus"
                        data-search-loading
                    >
                        <label for="staffSearch">Carian staf</label>

                        <div class="staff-search-controls">
                            <input
                                id="staffSearch"
                                type="search"
                                name="q"
                                placeholder="Buat Carian."
                                value="{{ $carian }}"
                                data-auto-submit-query
                            >
                            @if ($sortBy !== null)
                                <input type="hidden" name="sort_by" value="{{ $sortBy }}">
                            @endif
                            {{-- Kekalkan arah susunan ketika mencari atau menukar saiz halaman. --}}
                             <input type="hidden" name="sort" value="{{ $sortDirection }}">
                        </div>
                        <p id="staffSearchStatus" class="auto-search-status" role="status" aria-live="polite"></p>
                    </form>

                    {{-- Klik baris untuk melihat maklumat dan tindakan staf. --}}
                    <div id="staffResults" data-async-results>
                        <div class="staff-table-wrap">
                        <table class="staff-table">
                            <thead>
                                <tr>
                                    <th scope="col">Bil.</th>
                                    @php
                                        $sortableHeaders = [
                                            'name' => 'Nama',
                                            'position' => 'Jawatan',
                                            'role' => 'Akses',
                                            'email' => 'E-mel',
                                            'phone' => 'Telefon',
                                            'status' => 'Status',
                                        ];
                                        // Kekalkan carian dan saiz halaman apabila susunan bertukar.
                                        $sortFilters = ['q' => $carian, 'per_page' => $senaraiStaff->perPage()];
                                    @endphp
                                    @foreach ($sortableHeaders as $key => $label)
                                        @php
                                            $active = $sortBy === $key;
                                            $nextSort = match (true) {
                                                ! $active => ['sort_by' => $key, 'sort' => 'asc'],
                                                $sortDirection === 'asc' => ['sort_by' => $key, 'sort' => 'desc'],
                                                default => [],
                                            };
                                            $icon = $active ? ($sortDirection === 'asc' ? '▲' : '▼') : '↕';
                                            $action = match ($nextSort['sort'] ?? null) {
                                                'asc' => "Susun {$label} menaik",
                                                'desc' => "Susun {$label} menurun",
                                                default => "Kembali ke susunan asal daripada {$label}",
                                            };
                                        @endphp
                                        <th scope="col"
                                            @if ($active) aria-sort="{{ $sortDirection === 'asc' ? 'ascending' : 'descending' }}" @endif
                                        >
                                            <a class="staff-column-sort" href="{{ route('staff.index', $sortFilters + $nextSort) }}"
                                                aria-label="{{ $action }}"
                                            >
                                                {{ $label }}: <span class="staff-column-sort-icon" aria-hidden="true">{{ $icon }}</span>
                                            </a>
                                        </th>
                                    @endforeach
                                </tr>
                            </thead>

                            <tbody id="staffRows">
                                @forelse ($senaraiStaff as $staff)
                                    {{-- Seluruh baris boleh dibuka, termasuk menggunakan papan kekunci. --}}
                                    <tr class="staff-record staff-detail-trigger" data-staff-detail="staff-detail-{{ $staff->Staff_ID }}" tabindex="0" aria-label="Buka maklumat {{ $staff->Staff_Name }}" aria-haspopup="dialog" aria-controls="staff-detail-{{ $staff->Staff_ID }}">
                                        <td>{{ str_pad((string) ($senaraiStaff->firstItem() + $loop->index), 2, '0', STR_PAD_LEFT) }}</td>
                                        <td>{{ $staff->Staff_Name }}</td>
                                        <td>{{ $staff->Staff_Position ?: '—' }}</td>
                                        <td>{{ $staff->Staff_Role }}</td>
                                        <td>{{ $staff->Email }}</td>
                                        <td>{{ $staff->PhoneNo }}</td>
                                        <td><span class="staff-status" data-active="{{ $staff->Staff_Status === 'Aktif' ? 'true' : 'false' }}">{{ $staff->Staff_Status }}</span></td>

                                    </tr>
                                @empty
                                    <tr id="staffDatabaseEmpty">
                                        <td colspan="7">
                                            @if ($carian !== '')
                                                Maaf, tiada rekod ditemui untuk carian ini.
                                            @else
                                                Tiada staf direkodkan.
                                            @endif
                                        </td>
                                    </tr>
                                @endforelse

                            </tbody>
                        </table>
                    </div>

                        {{-- Kad dan jadual berkongsi hasil carian, pagination dan dialog yang sama. --}}
                        <div class="staff-mobile-records">
                            <ul class="staff-mobile-list" aria-label="Senarai staf">
                                @foreach ($senaraiStaff as $staff)
                                    <li>
                                        <button type="button" class="staff-mobile-card"
                                            data-staff-detail="staff-detail-{{ $staff->Staff_ID }}"
                                            aria-haspopup="dialog" aria-controls="staff-detail-{{ $staff->Staff_ID }}">
                                            <span class="staff-mobile-identity">
                                                <strong class="staff-mobile-name">
                                                    <span>{{ str_pad((string) ($senaraiStaff->firstItem() + $loop->index), 2, '0', STR_PAD_LEFT) }}</span>
                                                    <span>{{ $staff->Staff_Name }}</span>
                                                </strong>
                                                <span>{{ $staff->Staff_Position ?: $staff->Staff_Role }}</span>
                                            </span>
                                            <span class="staff-mobile-meta">
                                                <span class="staff-mobile-status" data-active="{{ $staff->Staff_Status === 'Aktif' ? 'true' : 'false' }}">{{ $staff->Staff_Status }}</span>
                                            </span>
                                            <span class="staff-mobile-detail">Lihat maklumat <span aria-hidden="true">›</span></span>
                                        </button>
                                    </li>
                                @endforeach
                            </ul>
                            @if ($senaraiStaff->isEmpty())
                                <p class="staff-mobile-empty">{{ $carian !== '' ? 'Maaf, tiada rekod ditemui untuk carian ini.' : 'Tiada staf direkodkan.' }}</p>
                            @endif
                        </div>

                        {{-- Dialog ikut hasil carian supaya maklumat sentiasa sepadan dengan jadual. --}}
                        @foreach ($senaraiStaff as $staff)
@include('staff.details-dialog')
                        @endforeach

                        {{-- Ringkasan rekod dan pagination kompak seperti kawalan halaman rujukan. --}}
                        <div class="record-pagination-bar">
                        <div class="staff-pagination-summary">
                            @if ($senaraiStaff->total() > 0)
                                <p class="record-pagination-summary">
                                    Papar {{ $senaraiStaff->firstItem() }} hingga {{ $senaraiStaff->lastItem() }}
                                    daripada {{ $senaraiStaff->total() }} jumlah keseluruhan rekod
                                </p>
                            @else
                                <p class="record-pagination-summary">Tiada rekod untuk dipaparkan.</p>
                            @endif
                            {{-- Kekalkan pilihan saiz bersama carian dan susunan selepas hasil diganti. --}}
                            <select name="per_page" form="staff-list-search" class="staff-page-size" aria-label="Rekod setiap halaman" data-staff-page-size data-desktop-picker>
                                @foreach ($pageSizes as $size)
                                    <option value="{{ $size }}" @selected($senaraiStaff->perPage() === $size)>{{ $size }}</option>
                                @endforeach
                            </select>
                        </div>

                        @if ($senaraiStaff->total() > 0)
                            @php
                                $current = $senaraiStaff->currentPage();
                                $last = $senaraiStaff->lastPage();
                            @endphp
                            <nav class="record-pagination-nav" aria-label="Navigasi halaman staf">
                                @if ($current > 1)
                                    <a class="record-pagination-control" href="{{ $senaraiStaff->url(1) }}" title="Halaman pertama" aria-label="Halaman pertama">«</a>
                                    <a class="record-pagination-control" href="{{ $senaraiStaff->previousPageUrl() }}" title="Halaman sebelumnya" aria-label="Halaman sebelumnya">‹</a>
                                @else
                                    <span class="record-pagination-control is-disabled" title="Halaman pertama" aria-label="Halaman pertama" aria-disabled="true">«</span>
                                    <span class="record-pagination-control is-disabled" title="Halaman sebelumnya" aria-label="Halaman sebelumnya" aria-disabled="true">‹</span>
                                @endif

                                @include('partials.pagination-page-jump', [
                                    'paginator' => $senaraiStaff,
                                    'current' => $current,
                                    'last' => $last,
                                    'id' => 'staff-page-jump',
                                ])

                                @if ($senaraiStaff->hasMorePages())
                                    <a class="record-pagination-control" href="{{ $senaraiStaff->nextPageUrl() }}" title="Halaman seterusnya" aria-label="Halaman seterusnya">›</a>
                                    <a class="record-pagination-control" href="{{ $senaraiStaff->url($last) }}" title="Halaman terakhir" aria-label="Halaman terakhir">»</a>
                                @else
                                    <span class="record-pagination-control is-disabled" title="Halaman seterusnya" aria-label="Halaman seterusnya" aria-disabled="true">›</span>
                                    <span class="record-pagination-control is-disabled" title="Halaman terakhir" aria-label="Halaman terakhir" aria-disabled="true">»</span>
                                @endif
                            </nav>
                        @endif
                        </div>
                    </div>
                </div>

                <div class="footer">
                    Hak Cipta Terpelihara &copy; Majlis Daerah Marang {{ date('Y') }}
                </div>
            </div>
        </main>
    </div>

    @if ($bolehUrus)
        {{-- Pembaca skrin menggunakan tajuk yang berubah antara tambah dan kemaskini. --}}
        <dialog id="staffDialog" class="staff-dialog" aria-labelledby="staffDialogTitle">
            <form id="staffForm" data-staff-mode="create" method="POST" action="{{ route('staff.store') }}"
                data-update-url="{{ route('staff.update', ['staffId' => '__STAFF_ID__']) }}">
                @csrf
                <input type="hidden" name="_method" id="staffMethod" value="">
                <input type="hidden" name="staff_version" id="staffVersion" value="" disabled>

                <h2 id="staffDialogTitle">Tambah Staf</h2>

                <label for="staffName">Nama: <span class="asterisk-color staff-required-mark" aria-hidden="true">*</span></label>
                <input id="staffName" name="Staff_Name" type="text" maxlength="100" required>

                <label for="staffPosition">Jawatan: <span class="asterisk-color staff-required-mark" aria-hidden="true">*</span></label>
                <select id="staffPosition" name="Staff_Position" required data-desktop-picker>
                    <option value="">Pilih jawatan</option>
                    @foreach ($jawatanOptions as $position)
                        <option value="{{ $position }}">{{ $position }}</option>
                    @endforeach
                </select>

                {{-- Peranan menentukan akses. Jawatan hanya menerangkan tugas staf. --}}
                <label for="staffRole">Peranan: </label>
                <select id="staffRole" name="Staff_Role" required data-desktop-picker>
                    @foreach ($roleOptions as $role)
                        <option value="{{ $role }}" @selected($role === \App\Models\StaffRole::Staff->value)>{{ $role }}</option>
                    @endforeach
                </select>

                <label for="staffEmail">E-mel: <span class="asterisk-color staff-required-mark" aria-hidden="true">*</span></label>
                <input id="staffEmail" name="Email" type="email" maxlength="80" autocomplete="off" required>

                <label for="staffPhone">Telefon: <span class="asterisk-color staff-required-mark" aria-hidden="true">*</span></label>
                <input id="staffPhone" name="PhoneNo" type="tel" maxlength="12" autocomplete="username" required>

                <label for="staffStatus">Status: </label>
                <select id="staffStatus" name="Staff_Status" required data-desktop-picker>
                    @foreach ($statusOptions as $status)
                        <option value="{{ $status }}">{{ $status }}</option>
                    @endforeach
                </select>

                <label for="staffPassword">Kata laluan: <span class="asterisk-color staff-required-mark" aria-hidden="true">*</span></label>
                <input id="staffPassword" name="Staff_Password" type="password" minlength="8" autocomplete="current-password">
                <p>
                    Abaikan jika ingin mengekalkan kata laluan yang sama, kecuali Staf baru.
                </p>

                <div class="staff-dialog-actions">
                    <button
                        type="button"
                        class="urus-btn action-cancel"
                        onclick="document.getElementById('staffDialog').close()"
                    >
                        Batal
                    </button>
                    <button
                        type="submit"
                        class="urus-btn action-save"
                        data-staff-submit
                        data-submit-loading
                        data-loading-text="Sedang diproses..."
                    >Simpan</button>
                </div>
            </form>
        </dialog>
    @endif

    {{-- Borang untuk menghantar notis kepada staf. --}}
    @if ($bolehHantarNotis)
@include('staff.notice-dialog')
    @endif

</body>
</html>
