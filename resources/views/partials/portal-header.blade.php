<div class="portal-header" data-portal-header>
    <header class="{{ $headerClass ?? 'topbar' }}" id="portalHeaderContent">
        {{ $slot }}
    </header>
    <button type="button" class="portal-header-toggle" data-portal-header-toggle
        aria-controls="portalHeaderContent" aria-expanded="true"
        aria-label="Tutup header" title="Tutup header" hidden>
        <span aria-hidden="true"></span>
    </button>
</div>
