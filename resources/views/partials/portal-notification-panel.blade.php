<div class="notif-panel" id="{{ $panelId }}" hidden>
    {{-- Kekalkan mesej status semasa kandungan senarai diganti oleh respons API. --}}
    <p class="notif-refresh-status" data-notification-refresh-status role="status"></p>
    <div data-notification-items>
        @include($itemsView)
    </div>
</div>
