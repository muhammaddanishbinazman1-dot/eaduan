{{-- Gunakan format yang sama pada paparan awal dan selepas kemas kini masa nyata. --}}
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
