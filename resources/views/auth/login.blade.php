<!DOCTYPE html>
<html lang="ms">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Log Masuk Staff IT</title>
    @php($loginBackgroundImageUrl = asset('images/bg_bangunan2.jpeg'))
    {{-- Mula muat turun foto desktop lebih awal bersama CSS. --}}
    <link rel="preload" as="image" href="{{ $loginBackgroundImageUrl }}" media="(width > 700px)">
    @vite(['resources/css/entries/login.css', 'resources/js/public-feedback.js', 'resources/js/login-restore.js'])
</head>
<body class="portal-login"
    data-login-error="{{ $errors->first('login') ?: $errors->first() }}"
    data-session-error="{{ session('error') }}">
    <div class="page-shell">
        @include('partials.public-mobile-bar')
        <main
            class="page-bg"
            style="--login-background-image: url('{{ $loginBackgroundImageUrl }}');"
        >
            <div class="login-banner">
                {{-- Bootstrap menyediakan gaya asas kad. Kelas login-box mengawal rupa khusus halaman ini. --}}
                <div class="login-box card border-0 shadow">
                    <div class="login-card-heading">
                        <picture class="logo-picture public-desktop-only">
                            <source
                                media="(max-width: 700px)"
                                srcset="{{ asset('images/mdmlogoclean-mobile.webp') }}"
                                type="image/webp"
                            >
                            <img
                                src="{{ asset('images/mdmlogoclean.png') }}"
                                alt="Logo Majlis Daerah Marang"
                                class="logo"
                                width="370"
                                height="540"
                                fetchpriority="high"
                                decoding="async"
                            >
                        </picture>
                        <div>
                            <h1 class="title">
                                <span class="public-desktop-only">PORTAL STAF IT</span>
                                <span class="public-mobile-only">Log masuk</span>
                            </h1>
                            <p class="subtitle">
                                <span class="public-desktop-only">Log Masuk Portal Staf IT</span>
                                <span class="public-mobile-only">Portal Staf IT</span>
                            </p>
                        </div>
                    </div>

                    {{-- Kegagalan kelayakan menggunakan SweetAlert. Teks ini khusus untuk tamat sesi. --}}
                    @if (session('error') && ! $errors->has('login'))
                        <p class="public-mobile-only public-login-feedback">{{ session('error') }}</p>
                    @endif

                    {{-- Gaya asas input dan butang datang daripada kelas Bootstrap form-control dan btn. --}}
                    <form method="POST" action="{{ route('login.submit') }}">
                        @csrf

                        <div class="mb-3 text-start">
                            <label class="form-label" for="username">E-Mel Staf: <span class="asterisk-color" aria-hidden="true">*</span></label>
                            <input class="form-control" type="email" id="username" name="username" placeholder="Masukkan E-Mel Anda" autocomplete="username"
                                @error('username') aria-invalid="true" aria-describedby="loginUsernameError" @enderror required>
                            @error('username')
                                <span id="loginUsernameError" class="public-mobile-only public-mobile-field-error">{{ $message }}</span>
                            @enderror
                        </div>

                        <div class="mb-3 text-start">
                            <label class="form-label" for="password">Kata Laluan: <span class="asterisk-color" aria-hidden="true">*</span></label>
                            <div class="public-password-field">
                                <input class="form-control" type="password" id="password" name="password" placeholder="Masukkan Kata Laluan" autocomplete="current-password"
                                    @error('password') aria-invalid="true" aria-describedby="loginPasswordError" @enderror required>
                                <button type="button" class="public-mobile-only public-password-toggle"
                                    aria-controls="password" aria-label="Papar kata laluan" data-public-password-toggle hidden>Papar</button>
                            </div>
                            @error('password')
                                <span id="loginPasswordError" class="public-mobile-only public-mobile-field-error">{{ $message }}</span>
                            @enderror
                        </div>

                        <div class="d-flex flex-column align-items-center gap-2 mt-3">
                            <button
                                type="submit"
                                class="btn-login btn btn-primary"
                                data-public-submit-loading
                                data-loading-text="Sedang log masuk..."
                                aria-busy="false"
                            >
                                <span class="spinner-border spinner-border-sm me-2 d-none" data-submit-spinner aria-hidden="true"></span>
                                <span data-submit-label><b>Log Masuk</b></span>
                            </button>
                            <a href="{{ route('mainpage') }}" class="back-link btn btn-primary"><b>Kembali ke Halaman Utama</b></a>
                        </div>
                    </form>
                </div>
            </div>
        </main>
        @include('partials.public-footer')
    </div>
</body>
</html>
