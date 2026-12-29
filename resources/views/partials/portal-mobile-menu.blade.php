        <button type="button" class="dashboard-mobile-only dashboard-drawer-open" id="dashboardDrawerOpen"
                aria-label="Buka menu portal" aria-controls="dashboardDrawer" aria-expanded="false" hidden>
            <span class="dashboard-drawer-icon" aria-hidden="true">☰</span>
        </button>

    {{-- Dialog asli mengurus fokus dan Escape. Butang Log Keluar menggunakan borang sedia ada. --}}
    <dialog class="dashboard-drawer" id="dashboardDrawer" aria-labelledby="dashboardDrawerTitle">
        <div class="dashboard-drawer-heading">
            <h2 id="dashboardDrawerTitle">Menu Portal Staf IT</h2>
            <form method="dialog">
                <button type="submit" class="dashboard-drawer-close" aria-label="Tutup menu portal" autofocus>
                    <span aria-hidden="true">×</span>
                </button>
            </form>
        </div>
        <div class="dashboard-drawer-role">
            <span aria-hidden="true">👤</span>
            {{-- Sesetengah halaman hanya membekalkan nama pengguna melalui sesi. --}}
            @php($portalStaffName = $staffName ?? session('Staff_Name'))
            <strong>{{ filled($portalStaffName) ? $portalStaffName.' - '.$staffRole : $staffRole }}</strong>
        </div>
        <nav aria-label="Bahagian portal">
            <a href="{{ route('staff.dashboard') }}" @if ($activePage === 'dashboard') aria-current="page" @endif>Utama</a>
            <a href="{{ route('complaint.index') }}" @if ($activePage === 'complaint') aria-current="page" @endif>Aduan</a>
            <a href="{{ route('asset.index', ['category' => 'all']) }}" @if ($activePage === 'asset') aria-current="page" @endif>Aset</a>
            <a href="{{ route('report.index') }}" @if ($activePage === 'report') aria-current="page" @endif>Laporan dan Analisis</a>
            <a href="{{ route('staff.index') }}" @if ($activePage === 'staff') aria-current="page" @endif>Maklumat Staf</a>
            <a href="{{ route('notice.index') }}" @if ($activePage === 'notice') aria-current="page" @endif>Maklumat Notis</a>
        </nav>
        <button class="dashboard-drawer-logout" type="submit" form="dashboard-logout"
            data-portal-logout data-loading-text="Sedang log keluar...">
            <span aria-hidden="true">⇥</span>
            <span data-logout-label>Log Keluar</span>
        </button>
    </dialog>

    <script>
        const dashboardDrawer = document.getElementById('dashboardDrawer');
        const dashboardDrawerOpen = document.getElementById('dashboardDrawerOpen');
        const dashboardMobile = window.matchMedia('(max-width: 700px)');

        dashboardDrawerOpen.hidden = false;
        dashboardDrawerOpen.addEventListener('click', () => {
            if (dashboardMobile.matches && !dashboardDrawer.open) {
                dashboardDrawer.showModal();
                dashboardDrawerOpen.setAttribute('aria-expanded', 'true');
            }
        });

        dashboardDrawer.addEventListener('close', () => {
            dashboardDrawerOpen.setAttribute('aria-expanded', 'false');
            if (dashboardMobile.matches) {
                dashboardDrawerOpen.focus({ preventScroll: true });
            }
        });

        dashboardDrawer.addEventListener('click', (event) => {
            if (event.target === dashboardDrawer && event.clientX >= dashboardDrawer.getBoundingClientRect().right) {
                dashboardDrawer.close();
            }
        });

        // Pulihkan pengepala jika ia diringkaskan pada desktop sebelum saiz skrin berubah.
        dashboardMobile.addEventListener('change', () => {
            if (dashboardMobile.matches) {
                document.querySelector('[data-portal-header-toggle][aria-expanded="false"]')?.click();
            } else if (dashboardDrawer.open) {
                dashboardDrawer.close();
            }
        });
    </script>
