{{--Navigasi untuk container biru atas (Bahagian portal)--}}
<nav class="rail" aria-label="Navigasi utama">
    @if ($withMobileMenu ?? false)
        <div class="dashboard-rail-brand">
    @endif
    {{-- Hantar logo kecil bersama HTML supaya ia tidak menunggu giliran permintaan fail. --}}
    <picture class="rail-logo-picture">
        <img src="@include('partials.portal-logo-source')" alt="Logo MDM" class="logo">
    </picture>
    <div class="portal-brand" aria-label="Portal Staf IT Majlis Daerah Marang">
        <span>Portal Staf IT</span>
        <span>Majlis Daerah Marang</span>
    </div>
    @if ($withMobileMenu ?? false)
        </div>
    @endif

    @if ($withMobileMenu ?? false)
        {{-- Kekalkan pautan yang sama apabila ia dipindahkan ke bawah pada skrin kecil. --}}
        <div class="dashboard-rail-links">
    @endif
    <a class="rail-link{{ $activePage === 'dashboard' ? ' active' : '' }}" href="{{ route('staff.dashboard') }}" title="Utama" @if ($activePage === 'dashboard') aria-current="page" @endif><span aria-hidden="true">⌂</span><span>Utama</span></a>
    <a class="rail-link{{ $activePage === 'complaint' ? ' active' : '' }}" href="{{ route('complaint.index') }}" title="Aduan" @if ($activePage === 'complaint') aria-current="page" @endif><span aria-hidden="true">▤</span><span>Aduan</span></a>
    <a class="rail-link{{ $activePage === 'asset' ? ' active' : '' }}" href="{{ route('asset.index', ['category' => 'all']) }}" title="Aset" @if ($activePage === 'asset') aria-current="page" @endif><span aria-hidden="true">▣</span><span>Aset</span></a>
    <a class="rail-link{{ $activePage === 'report' ? ' active' : '' }}" href="{{ route('report.index') }}" title="Laporan dan Analisis" @if ($activePage === 'report') aria-current="page" @endif><span aria-hidden="true">▥</span><span class="dashboard-desktop-label">Laporan Dan Analisis</span>@if ($withMobileMenu ?? false)<span class="dashboard-mobile-only">Laporan</span>@endif</a>
    <a class="rail-link{{ $activePage === 'staff' ? ' active' : '' }}" href="{{ route('staff.index') }}" title="Maklumat Staf" @if ($activePage === 'staff') aria-current="page" @endif><span aria-hidden="true">👤</span><span class="dashboard-desktop-label">Maklumat Staf</span>@if ($withMobileMenu ?? false)<span class="dashboard-mobile-only">Staf</span>@endif</a>
    @if ($withMobileMenu ?? false)
        </div>
    @endif

    <form method="POST" action="{{ route('logout') }}" @if ($withMobileMenu ?? false) id="dashboard-logout" @endif>
        @csrf
        <button type="submit" class="logout" title="Log Keluar" data-portal-logout data-loading-text="Sedang log keluar...">
            <span aria-hidden="true">⇥</span><span data-logout-label>Log Keluar</span>
        </button>
    </form>
</nav>
