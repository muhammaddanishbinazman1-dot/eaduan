<!DOCTYPE html>
<html lang="ms">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Halaman Utama Sistem Pengurusan IT</title>
    @php($heroImageUrl = asset('images/bangunanmdm.jpg'))
    @php($secondHeroImageUrl = asset('images/bangunanmdm2.jpg'))
    {{-- Foto utama digunakan pada kedua-dua paparan. Foto kedua hanya muncul pada desktop. --}}
    <link rel="preload" as="image" href="{{ $heroImageUrl }}" fetchpriority="high">
    <link rel="preload" as="image" href="{{ $secondHeroImageUrl }}" media="(width > 700px)">
    @vite('resources/css/entries/mainpage.css')
</head>
<body class="portal-home">

    <div class="container">
        @include('partials.public-mobile-bar')

        <div class="header public-desktop-only">
            <div class="tajuk">
                <h2><b>Majlis Daerah Marang</b></h2>
            </div>
        </div>

        {{-- Paparkan pengenalan sistem dan pautan ke borang aduan atau log masuk. --}}
        <main class="hero-banner">

            <div class="gambar-latar public-desktop-only" aria-hidden="true">
                <div style="background-image: url('{{ $secondHeroImageUrl }}');"></div>
                <div style="background-image: url('{{ $heroImageUrl }}');"></div>
            </div>

            <picture class="logo-picture public-desktop-only">
                <source
                    media="(max-width: 700px)"
                    srcset="{{ asset('images/mdmlogoclean-mobile.webp') }}"
                    type="image/webp"
                >
                <img
                    src="{{ asset('images/mdmlogoclean.png') }}"
                    alt="Logo Majlis Daerah Marang"
                    class="logo-mdm"
                    width="370"
                    height="540"
                    fetchpriority="high"
                    decoding="async"
                >
            </picture>

            <p class="eyebrow public-desktop-only">Selamat Datang Ke</p>
            <h1 class="tajuk-utama public-desktop-only"><b>SISTEM E-ADUAN & PENGURUSAN ASET ICT</b></h1>
            <p class="deskripsi public-desktop-only">Sistem untuk membuat aduan berkaitan masalah aset, pengurusan dan penyelenggaraan untuk aset-aset ICT Majlis Daerah Marang.</p>

            {{-- Foto bangunan menjadi latar hiasan untuk tajuk mudah alih. --}}
            <div class="public-mobile-only public-mobile-intro" style="--mobile-hero-image: url('{{ $heroImageUrl }}');">
                <h1>Sistem E-Aduan & Pengurusan Aset ICT</h1>
                <p>Sistem Untuk Adu Sebarang Masalah Aset ICT ke Bahagian Teknologi Maklumat Majlis Daerah Marang.</p>
            </div>

            <div class="aksi">
                <a href="{{ route('complaint.form', ['from_main' => 1]) }}" class="kad aduan">
                    <div class="ikon" aria-hidden="true">&#9993;</div>
                    <h3>Buat Aduan</h3>
                    <p><span class="public-desktop-only">UNTUK MELAPORKAN MASALAH ASET ICT</span><span class="public-mobile-only">Laporkan kerosakan aset ICT</span></p>
                </a>
                <a href="{{ route('login.form') }}" class="kad login">
                    <div class="ikon" aria-hidden="true">&#128187;</div>
                    <h3>
                        <span class="public-desktop-only">Log Masuk Portal Staf IT</span>
                        <span class="public-mobile-only">Log Masuk Staf</span>
                    </h3>
                    <p><span class="public-desktop-only">STAF IT MDM SAHAJA</span><span class="public-mobile-only">Akses portal staf IT MDM</span></p>
                </a>
            </div>
        </main>

        @include('partials.public-footer')

    </div>

</body>
</html>
