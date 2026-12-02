<header class="public-mobile-bar">
    <div class="public-mobile-brand">
        <img src="{{ asset('images/mdmlogoclean-mobile.webp') }}" width="34" height="42" alt="">
        <span>Majlis Daerah Marang</span>
    </div>
</header>

{{-- Navigasi ringkas untuk tiga halaman: utama, aduan, log masuk. --}}
<nav class="public-mobile-nav" aria-label="Navigasi awam">
    <a href="{{ route('mainpage') }}" @if (request()->routeIs('mainpage')) aria-current="page" @endif>Utama</a>
    <a href="{{ route('complaint.form', ['from_main' => 1]) }}" @if (request()->routeIs('complaint.form')) aria-current="page" @endif>Aduan</a>
    <a href="{{ route('login.form') }}" @if (request()->routeIs('login.form')) aria-current="page" @endif>Log masuk</a>
</nav>
