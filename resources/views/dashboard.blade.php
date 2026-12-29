<!DOCTYPE html>
<html lang="ms">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Portal Staf IT</title>
    @include('partials.portal-session-guard')
    @vite(['resources/css/entries/dashboard.css', 'resources/js/app.js'])

</head>
<body
    class="portal-ui dashboard-page portal-mobile-layout"
    data-dashboard-error="{{ session('error') }}"
    data-login-success-message="{{ session('success') ? 'Selamat Datang ke Portal Staf IT MDM.' : '' }}"
    data-notification-feed-url="{{ route('notification.feed') }}"
    data-staff-id="{{ session('Staff_ID') }}"
>
    <div class="shell">
        <a class="dashboard-mobile-only dashboard-skip" href="#dashboard-main">Langkau ke kandungan</a>
        @include('partials.portal-navigation', ['activePage' => 'dashboard', 'withMobileMenu' => true])

        @include('partials.portal-mobile-menu', ['activePage' => 'dashboard'])

        <main class="main" id="dashboard-main" tabindex="-1">
            @component('partials.portal-header')
                <div>
                    <div class="greet">
                        <b>Selamat Datang, </b>
                        <i>{{ $staffName }}</i>
                    </div>
                    <h1><span class="dashboard-desktop-label">Portal Staf Teknologi Maklumat (Majlis Daerah Marang)</span><span class="dashboard-mobile-only"> Ke Portal Staf IT</span></h1>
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

            {{-- Paparkan ringkasan jumlah aduan dan aset. --}}
            <div class="dash-content">
                <h2 class="dashboard-mobile-only dashboard-summary-title">Ringkasan Maklumat</h2>
                {{-- Pautan kad menggunakan penapis sedia ada pada halaman Aduan dan Aset. --}}
                <div class="chiprow">
                    <a class="chip" href="{{ route('complaint.index', ['status' => 'all', 'sort' => 'asc']) }}">
                       <div class="l">Jumlah Keseluruhan Aduan</div> 
                       <div class="n">{{ $jumlahAduan }}</div>
                    </a>

                    <a class="chip" href="{{ route('complaint.index', ['status' => 'new']) }}">
                        <div class="l">Aduan Baru</div>
                        <div class="n">{{ $aduanBaru }}</div>
                    </a>

                    <a class="chip" href="{{ route('complaint.index', ['status' => 'processing']) }}">
                        <div class="l">Aduan Sedang Diproses (Diselenggara)</div>
                        <div class="n">{{ $sedangDiproses }}</div>
                    </a>

                    <a class="chip" href="{{ route('complaint.index', ['status' => 'completed']) }}">
                        <div class="l">Aduan Selesai (Siap)</div>
                        <div class="n">{{ $selesai }}</div>
                    </a>

                    <a class="chip" href="{{ route('asset.index', ['status' => 'Dilupuskan']) }}">
                        <div class="l">Perkakasan dan Aksesori Dilupuskan</div>
                        <div class="n">{{ $asetDilupuskan }}</div>
                    </a>
                </div>

                {{-- Pautan ke bahagian utama sistem. --}}
                <div class="section-label">MENU</div>

                <div class="menu">
                    <a href="{{ route('complaint.index') }}" class="tile">
                        <div class="ic">▤</div>
                        <div class="t">Aduan</div>
                        <div class="s">Urus aduan staf</div>
                    </a>

                    <a href="{{ route('asset.index', ['category' =>'all']) }}" class="tile">
                        <div class="ic">▣</div>
                        <div class="t">Aset</div>
                        <div class="s">Urus aset ICT</div>
                    </a>

                    <a href="{{ route('report.index') }} " class="tile">
                        <div class="ic">▥</div>
                        <div class="t">Laporan dan Analisis</div>
                        <div class="s">Statistik aduan dan aset</div>
                    </a>

                    <a href="{{ route('staff.index') }}" class="tile">
                        <div class="ic"><span class="staff-menu-icon">👤</span></div>
                        <div class="t">Staf</div>
                        <div class="s">Maklumat Staf IT</div>
                    </a>
                </div>

                {{-- Paparkan aduan terkini dan ringkasan kategori aset. --}}
                <div class="lower">
                    <div class="snap">
                        <h3>Aduan Terkini:</h3>

                        @forelse ($aduanTerkini as $a)
                            @php
                                $statusClass = match ($a->status_semasa) {
                                    'Baru' => 'b-new',
                                    'Akan dijadualkan' => 'b-scheduled',
                                    'Dalam Proses Penyelenggaraan' => 'b-progress',
                                    'Dalam Proses Gantian' => 'b-replacement',
                                    'Dilupuskan' => 'b-disposed',
                                    'Selesai' => 'b-done',
                                    default => 'b-new',
                                };
                            @endphp

                            <div class="pcard">
                                <div>
                                    <div class="tt">
                                        AD-{{ str_pad($a->c_ID, 4, '0', STR_PAD_LEFT) }} · {{ $a->c_title }}
                                    </div>
                                    <div class="meta">{{ $a->department }}</div>
                                </div>

                                <span class="badge2 {{ $statusClass }}">
                                    {{ $a->status_semasa }}
                                </span>

                                {{-- Gunakan laluan fokus aduan yang sama seperti notifikasi portal. --}}
                                <a class="dashboard-mobile-only dashboard-complaint-link"
                                    href="{{ route('complaint.index', ['goto' => $a->c_ID]) }}"
                                    aria-label="Lihat aduan AD-{{ str_pad($a->c_ID, 4, '0', STR_PAD_LEFT) }}">Lihat aduan <span aria-hidden="true">›</span></a>
                            </div>
                        @empty
                            <p class="kosong">Tiada aduan lagi setakat ini.</p>
                        @endforelse
                    </div>

                    <div class="quickpanel">
                        <h3>Ringkasan Kategori Aset ICT MDM:</h3>

                        @forelse ($ringkasanAset as $r)
                            <div class="qrow">
                                <span>{{ $r->asset_type }}</span>
                                <span>{{ $r->jumlah }}</span>
                            </div>
                        @empty
                            <p class="kosong">Aset masih belum didaftar.</p>
                        @endforelse
                    </div>
                </div>
                <div class="footer">
                    Hak Cipta Terpelihara &copy; Majlis Daerah Marang {{ date('Y') }}
                </div>
            </div>
        </main>
    </div>


</body>
</html>
