<!DOCTYPE html>
<html lang="ms">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Notis</title>
    @include('partials.portal-session-guard')
    @vite(['resources/css/entries/notice.css', 'resources/js/app.js'])
</head>
<body @class(['portal-document notice-page', 'notice-has-detail' => $notis !== null])>
    <div class="notice-layout">
        {{-- Guna menu portal yang sama dan kekalkan carian serta halaman pada pautan kembali. --}}
        <header class="notice-mobile-navigation">
            @include('partials.portal-mobile-menu', [
                'activePage' => 'notice',
                'staffRole' => auth()->user()?->role?->value ?? '—',
            ])
            <div class="notice-mobile-brand">
                {{-- Header ini khusus untuk mobile. Paparan cetak menggunakan logo asalnya. --}}
                <img src="{{ asset('images/mdmlogoclean-mobile.webp') }}" alt="" width="28" height="36">
                <span><strong>Portal Staf IT</strong><small>Majlis Daerah Marang</small></span>
            </div>
            @if ($notis)
                <a class="notice-back-icon" aria-label="Kembali ke senarai notis" href="{{ route('notice.index', array_filter([
                    'q' => $carian !== '' ? $carian : null,
                    'page' => $senarai->currentPage() > 1 ? $senarai->currentPage() : null,
                ], static fn ($value) => $value !== null)) }}">
                    <span aria-hidden="true">←</span>
                </a>
                @else
                 <a class="notice-back-icon" aria-label="Kembali ke halaman utama portal" href="{{ route('staff.dashboard') }}">
                   <span aria-hidden="true">←</span>
                 </a>
            @endif
            <form method="POST" action="{{ route('logout') }}" id="dashboard-logout" hidden>
                @csrf
            </form>
        </header>

        {{-- Carian, senarai dan halaman notis. --}}
        <aside class="notice-list" aria-label="Senarai notis">
            <h1 id="noticeListHeading" class="notice-list-heading">Senarai notis ({{ $senarai->total() }})</h1>
           
            <form
                class="notice-search"
                method="GET"
                action="{{ $notis ? route('notice.show', $notis->Notice_ID) : route('notice.index') }}"
                data-auto-submit-search
                data-results-target="noticeResults"
                data-summary-target="noticeListHeading"
                data-search-status-target="noticeSearchStatus"
                data-search-loading
            >
                <label class="notice-search-label" for="noticeSearch">Cari notis</label>

                <div class="notice-search-controls">
                    <input
                        id="noticeSearch"
                        type="search"
                        name="q"
                        value="{{ $carian }}"
                        placeholder="Buat Carian."
                        data-auto-submit-query
                    >
                </div>

            </form>
            <p id="noticeSearchStatus" class="auto-search-status" role="status" aria-live="polite"></p>

            <div id="noticeResults" class="notice-results" data-async-results>
                <div class="notice-list-content">
                    @forelse ($senarai as $item)
                        <form method="POST" action="{{ route('notice.read', $item->Notice_ID) }}">
                            @csrf
                            @if ($carian !== '')
                                <input type="hidden" name="q" value="{{ $carian }}">
                            @endif
                            @if ($senarai->currentPage() > 1)
                                <input type="hidden" name="page" value="{{ $senarai->currentPage() }}">
                            @endif
                            <button
                                type="submit"
                                class="notice-list-item {{ (int) $item->Notice_ID === (int) $notis?->Notice_ID ? 'active' : '' }} {{ $item->isRead === 'Belum Dibaca' ? 'unread' : '' }}"
                                aria-current="{{ (int) $item->Notice_ID === (int) $notis?->Notice_ID ? 'page' : 'false' }}"
                            >
                                <span class="notice-list-title">{{ $item->Notice_name }}</span>
                                <span class="notice-list-meta">
                                    @if ($item->Notice_date)
                                        {{ \Illuminate\Support\Carbon::parse($item->Notice_date, 'Asia/Kuala_Lumpur')->format('d/m/Y H:i') }}
                                    @endif
                                    <span class="notice-mobile-only notice-read-label">{{ $item->isRead === 'Belum Dibaca' ? 'Belum dibaca' : 'Dibaca' }}</span>
                                </span>
                            </button>
                        </form>
                    @empty
                        <p class="notice-empty">{{ $carian !== '' ? 'Maaf, tiada notis ditemui untuk carian ini.' : 'Tiada notis untuk dipaparkan.' }}</p>
                    @endforelse
                </div>

                {{-- Gunakan ringkasan julat rekod dan kawalan pagination bersama seperti halaman portal lain. --}}
                <div class="record-pagination-bar notice-pagination-bar">
                    @if ($senarai->total() > 0)
                        <p class="record-pagination-summary">
                            Papar {{ $senarai->firstItem() }} hingga {{ $senarai->lastItem() }}
                            daripada {{ $senarai->total() }} jumlah keseluruhan rekod
                        </p>
                    @else
                        <p class="record-pagination-summary">Tiada rekod untuk dipaparkan.</p>
                    @endif

                    @if ($senarai->total() > 0)
                        @php
                            $current = $senarai->currentPage();
                            $last = $senarai->lastPage();
                        @endphp
                        <nav class="record-pagination-nav notice-pagination" aria-label="Navigasi halaman notis">
                            @if ($current > 1)
                                <a class="record-pagination-control" href="{{ $senarai->url(1) }}" title="Halaman pertama" aria-label="Halaman pertama">«</a>
                                <a class="record-pagination-control" href="{{ $senarai->previousPageUrl() }}" title="Halaman sebelumnya" aria-label="Halaman sebelumnya">‹</a>
                            @else
                                <span class="record-pagination-control is-disabled" title="Halaman pertama" aria-label="Halaman pertama" aria-disabled="true">«</span>
                                <span class="record-pagination-control is-disabled" title="Halaman sebelumnya" aria-label="Halaman sebelumnya" aria-disabled="true">‹</span>
                            @endif

                            @include('partials.pagination-page-jump', [
                                'paginator' => $senarai,
                                'current' => $current,
                                'last' => $last,
                                'id' => 'notice-page-jump',
                            ])

                            @if ($senarai->hasMorePages())
                                <a class="record-pagination-control" href="{{ $senarai->nextPageUrl() }}" title="Halaman seterusnya" aria-label="Halaman seterusnya">›</a>
                                <a class="record-pagination-control" href="{{ $senarai->url($last) }}" title="Halaman terakhir" aria-label="Halaman terakhir">»</a>
                            @else
                                <span class="record-pagination-control is-disabled" title="Halaman seterusnya" aria-label="Halaman seterusnya" aria-disabled="true">›</span>
                                <span class="record-pagination-control is-disabled" title="Halaman terakhir" aria-label="Halaman terakhir" aria-disabled="true">»</span>
                            @endif
                        </nav>
                    @endif
                </div>
            </div>
        </aside>

        {{-- Paparkan kandungan notis dan lampiran yang dipilih. --}}
        <main class="notice-main">
            <article class="notice-card">
                @if ($notis)
                    <header class="notice-mobile-only notice-mobile-detail-title">
                        <h1>{{ $notis->tajuk }}</h1>
                    </header>
                @endif
                <picture class="notice-logo-frame">
                    {{-- Pada skrin mobile, guna semula logo WebP pengepala. Cetak kekal menggunakan PNG. --}}
                    <source media="screen and (max-width: 700px)" srcset="{{ asset('images/mdmlogoclean-mobile.webp') }}" type="image/webp">
                    <img src="{{ asset('images/mdmlogoclean.png') }}" alt="Logo Majlis Daerah Marang" fetchpriority="high">
                </picture>

                <header class="notice-header">
                    <h2>MAKLUMAN NOTIS:</h2>
                </header>

                <div class="notice-content">
                    @if ($notis)
                    <dl class="notice-info">
                        <div>
                            <dt>Penerima:</dt>
                            <dd>{{ $penerima }}</dd>
                        </div>
                        <div>
                            <dt>Tarikh hantar:</dt>
                            <dd>
                                {{ $notis->tarikh
                                    ? \Illuminate\Support\Carbon::parse($notis->tarikh, 'Asia/Kuala_Lumpur')->format('d/m/Y H:i')
                                    : '—' }}
                            </dd>
                        </div>
                        <div>
                            <dt>Pengirim:</dt>
                            <dd>{{ $notis->pengirim ?? 'Admin' }}</dd>
                        </div>
                    </dl>

                    <h3 class="notice-subject">
                        TAJUK: {{ mb_strtoupper($notis->tajuk, 'UTF-8') }}
                    </h3>
                    <div class="notice-message">{{ $notis->kandungan }}</div>

                    @if ($lampiranGambar->isNotEmpty())
                        <div class="notice-print-images">
                            @foreach ($lampiranGambar as $gambar)
                                @php
                                    $namaFail = $gambar->original_name
                                        ?: basename(str_replace('\\', '/', $gambar->path));
                                @endphp

                                <a
                                    class="notice-image-card"
                                    href="{{ route('notice.attachment.download', [
                                        'notice' => $notis->Notice_ID,
                                        'attachment' => $gambar->id,
                                    ]) }}"
                                    aria-label="Muat turun {{ $namaFail }}"
                                >
                                    <img
                                        src="{{ route('notice.attachment.show', [
                                            'notice' => $notis->Notice_ID,
                                            'attachment' => $gambar->id,
                                        ]) }}"
                                        alt="{{ $namaFail }}"
                                    >
                                    <span class="notice-image-name">{{ $namaFail }}</span>
                                </a>
                            @endforeach
                        </div>
                    @endif

                    {{-- Atribut download meminta pelayar menyimpan PDF sambil mengekalkan halaman notis. --}}
                    @if ($lampiranPdf->isNotEmpty())
                        <div class="notice-pdf-attachments" role="group" aria-label="Lampiran PDF">
                            @foreach ($lampiranPdf as $pdf)
                                @php($namaFail = $pdf->original_name ?: basename($pdf->path))
                                <div class="notice-pdf-attachment">
                                    <a
                                        class="notice-button notice-pdf-download"
                                        href="{{ route('notice.attachment.download', [
                                            'notice' => $notis->Notice_ID,
                                            'attachment' => $pdf->id,
                                        ]) }}"
                                        download
                                        aria-label="Muat turun PDF {{ $namaFail }}"
                                        title="Muat turun PDF"
                                    >
                                        <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                            <path d="M12 3v12m-5-5 5 5 5-5"/>
                                            <path d="M4 17v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2"/>
                                        </svg>
                                    </a>
                                    <span>{{ $namaFail }}</span>
                                </div>
                            @endforeach
                        </div>
                    @endif

                    @else
                        <p class="notice-empty">Pilih notis untuk melihat maklumatnya.</p>
                    @endif

                    <div class="notice-actions">
                        <a class="notice-button notice-button-secondary notice-desktop-return" href="{{ route('staff.dashboard') }}">
                            <b>Kembali ke halaman utama portal</b>
                        </a>
                        @if ($notis && $lampiranGambar->isNotEmpty())
                            <button
                                class="notice-button notice-button-primary"
                                type="button"
                                onclick="window.print()"><b>Cetak gambar</b></button>
                        @endif
                    </div>
                </div>
            </article>

            <div class="footer">
                Hak Cipta Terpelihara &copy; Majlis Daerah Marang {{ date('Y') }}
            </div>
        </main>
    </div>
</body>
</html>
