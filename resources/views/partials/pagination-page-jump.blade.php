{{-- Nama halaman daripada paginator membolehkan beberapa senarai bergerak sendiri. --}}
<span class="record-pagination-jump">
    <button
        type="button"
        class="record-pagination-count"
        data-pagination-toggle
        aria-expanded="false"
        aria-controls="{{ $id }}-form"
        aria-label="Pilih halaman, sekarang {{ $current }} daripada {{ $last }}"
    >
        <span class="record-pagination-count-full">{{ $current }} daripada {{ $last }} halaman</span>
        <span class="record-pagination-count-short" aria-hidden="true">{{ $current }}/{{ $last }}</span>
    </button>

    <form
        id="{{ $id }}-form"
        class="record-pagination-jump-form"
        method="GET"
        action="{{ $paginator->url($current) }}"
        data-pagination-jump
        data-page-url="{{ $paginator->url($current) }}"
        data-page-name="{{ $paginator->getPageName() }}"
        hidden
    >
    <label for="{{ $id }}-input">Ke halaman</label>
    <input
        id="{{ $id }}-input"
        type="number"
        name="page"
        min="1"
        max="{{ $last }}"
        value="{{ $current }}"
        inputmode="numeric"
        autocomplete="off"
        required
    >
    </form>
</span>
