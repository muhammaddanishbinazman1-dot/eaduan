{{-- Gunakan format yang sama pada paparan awal dan selepas kemas kini masa nyata. --}}
{{-- Butang Baca semua menggunakan pengesahan biasa jika JavaScript tidak tersedia. --}}
@if (($jumlahNotice ?? 0) > 0)
    <form method="POST" action="{{ route('notice.read-all') }}" class="notif-read-all"
        data-read-all="notis"
        onsubmit="return window.portalReadAllConfirmationReady === true || confirm('Tandakan semua notis sebagai dibaca? Halaman akan dimuat semula dan draf yang belum disimpan mungkin hilang.')">
        @csrf
        <noscript>Halaman akan dimuat semula dan draf yang belum disimpan mungkin hilang.</noscript>
        <button type="submit">Tandakan semua notis dibaca ({{ $jumlahNotice }})</button>
    </form>
@endif
@forelse (($senaraiNotice ?? []) as $notice)
    <form method="POST" action="{{ route('notice.read', $notice->Notice_ID) }}" class="notif-item-form">
        @csrf
        <button
            type="submit"
            class="notif-item {{ ($notice->isRead ?? '') === 'Belum Dibaca' ? 'unread' : 'read' }}"
        >
            <div class="notif-title">{{ $notice->Notice_title ?? 'Notis' }}</div>
            <div class="notif-desc">{{ $notice->Notice_desc ?? '' }}</div>

            @if (!empty($notice->notice_date))
                <div class="notif-date">
                    {{ \Carbon\Carbon::parse($notice->notice_date, 'Asia/Kuala_Lumpur')->format('d/m/Y H:i') }}
                </div>
            @endif
        </button>
    </form>
@empty
    <div class="notif-empty">Tiada notis.</div>
@endforelse
