{{-- Paparkan senarai notifikasi dalam panel. --}}
@forelse ($senaraiNotification as $n)
    <form method="POST" action="{{ route('notification.read', $n->Notification_ID) }}" class="notif-item-form">
        @csrf
        <button
            type="submit"
            class="notif-item {{ is_null($n->read_at) ? 'unread' : 'read' }}"
        >
            <div class="notif-title">{{ $n->Notification_title }}</div>
            <div class="notif-desc">{{ $n->Notification_desc }}</div>
            <div class="notif-date">{{ \Carbon\Carbon::parse($n->notification_date)->format('d/m/Y H:i') }}</div>
        </button>
    </form>
@empty
    <div class="notif-empty">Tiada notifikasi.</div>
@endforelse
