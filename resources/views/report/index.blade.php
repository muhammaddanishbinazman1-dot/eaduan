<!DOCTYPE html>
<html lang="ms">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Laporan dan Analisis aset aduan</title>
    @include('partials.portal-session-guard')
    @vite(['resources/css/entries/report.css', 'resources/js/app.js'])
</head>
<body class="portal-ui portal-mobile-layout portal-records-mobile report-page" data-notification-feed-url="{{ route('notification.feed') }}" data-staff-id="{{ session('Staff_ID') }}"
    @if ($reportPanel !== null)
        data-report-feedback="{{ session('success') ?? ($errors->first() ?: '') }}"
        data-report-feedback-type="{{ session('success') ? 'success' : 'error' }}"
    @endif>
    <div class="shell">
        @include('partials.portal-navigation', ['activePage' => 'report', 'withMobileMenu' => true])
        @include('partials.portal-mobile-menu', ['activePage' => 'report'])
        <a class="dashboard-mobile-only dashboard-skip" href="#portal-records-content">Langkau ke kandungan</a>

        <main class="main" id="portal-records-content" tabindex="-1">
            @component('partials.portal-header')
                <div>
                    <div class="greet dashboard-desktop-label"><b>Maklumat,</b></div>
                    <h1><span class="dashboard-desktop-label">Laporan dan Analisis untuk Aduan dan Aset</span><span class="dashboard-mobile-only">Laporan dan Analisis</span></h1>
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
                    <div>
                        <div class="dashboard-desktop-label"><b>{{ $staffRole }}</b></div>
                    </div>
                </div>
            @endcomponent

            <div class="dash-content">
                <div class="report-switch-container" hidden>
                    <div class="report-section-switch" role="group" aria-label="Paparan laporan dan analisis">
                        <button type="button" class="report-switch-button" aria-controls="reportSection" aria-pressed="{{ $reportPanel !== null ? 'true' : 'false' }}">Laporan</button>
                        <button type="button" class="report-switch-button" aria-controls="analysisSection" aria-pressed="{{ $reportPanel !== null ? 'false' : 'true' }}">Analisis</button>
                    </div>
                </div>
                <div class="report-filter-feedback">
                    <p id="reportFilterStatus" role="status" aria-live="polite" hidden></p>
                    <p id="reportFilterError" role="alert" hidden>
                        Penapis tidak dapat dikemas kini. Sila cuba lagi.
                    </p>
                    <p id="reportSessionExpired" role="alert" hidden>
                        Sesi tidak lagi sah. <a href="{{ route('login.form') }}">Log masuk semula</a> untuk meneruskan.
                    </p>
                    <button id="reportFilterRetry" type="button" hidden>Cuba lagi</button>
                </div>
                <section id="reportSection" class="report-section" aria-label="Laporan" @if ($reportPanel === null) hidden @endif>
                    @if ($reportPanel !== null)
                        @include('report.generator', ['panel' => $reportPanel])
                    @endif
                </section>
                {{-- Muatkan Analisis apabila pengguna memilih tab. Pautan terus tersedia tanpa JavaScript. --}}
                @if ($reportPanel === null)
                    <noscript><a href="{{ request()->fullUrlWithQuery(['section' => 'laporan']) }}">Buka Laporan</a></noscript>
                    @include('report.analysis')
                @else
                    <noscript><a href="{{ request()->fullUrlWithQuery(['section' => 'analisis']) }}">Buka Analisis</a></noscript>
                    <section id="analysisSection" class="report-section" aria-label="Analisis" tabindex="-1" hidden>
                        <div class="lower">
                            <div class="snap report-chart">
                                <p role="status" data-report-analysis-status>Memuatkan analisis…</p>
                                <button class="report-year-button" type="button" data-report-analysis-retry hidden>Cuba lagi</button>
                            </div>
                        </div>
                    </section>
                @endif
        <div class="footer">
            Hak Cipta Terpelihara &copy; Majlis Daerah Marang {{ date('Y') }}
        </div>
            </div>
    </main>
    </div>

    {{-- Simpan skrip CDN tanpa memuatkannya sehingga tab Analisis dibuka. --}}
    <template id="reportChartLibrary">
        <script
            src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.6.1/chart.umd.min.js"
            integrity="sha512-vMRyUfXe50uUhhDC+fk6UYBA/1VPj+I7Jn+wK0A3+wSVeUgT9OCz/xoF2M8KFvrmUOlb4Anv0FQUw8NafuzYPw=="
            crossorigin="anonymous"
            referrerpolicy="no-referrer"
        ></script>
    </template>
</body>
</html>
