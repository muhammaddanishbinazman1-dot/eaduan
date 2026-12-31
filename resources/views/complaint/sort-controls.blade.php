@php
    $sortableColumns = [
        'id' => ['ID Aduan', 'complaint-table-wide'],
        'title' => ['Tajuk Aduan', 'complaint-title-column'],
        'asset' => ['Kod Aset', 'complaint-table-wide'],
        'date' => ['Tarikh Aduan', 'complaint-table-wide'],
        'status' => ['Status', ''],
    ];

    // Kekalkan penapis apabila pengguna menukar susunan dari halaman pertama.
    $sortFilters = [
        'q' => $carian,
        'status' => $statusFilter,
        'year' => $tahunDipilih,
        'per_page' => $complaints->perPage(),
    ];
@endphp

@foreach ($sortableColumns as $key => [$label, $class])
    @php
        $active = $sortBy === $key;
        $nextSort = match (true) {
            ! $active => ['sort_by' => $key, 'sort' => 'asc'],
            $sortDirection === 'asc' => ['sort_by' => $key, 'sort' => 'desc'],
            default => [],
        };
        $state = $sortDirection === 'asc' ? 'ascending' : 'descending';
        $icon = $active ? ($sortDirection === 'asc' ? '▲' : '▼') : '↕';
        $action = match ($nextSort['sort'] ?? null) {
            'asc' => "Susun {$label} menaik",
            'desc' => "Susun {$label} menurun",
            default => "Kembali ke susunan asal daripada {$label}",
        };
    @endphp

    @unless ($mobile)
        <th role="columnheader" scope="col" class="{{ $class }}"
            @if ($active) aria-sort="{{ $state }}" @endif
        >
    @endunless
    <a class="complaint-column-sort" href="{{ route('complaint.index', $sortFilters + $nextSort) }}"
        aria-label="{{ $action }}" @if ($mobile && $active) aria-current="true" @endif
    >
        {{ $mobile ? $label : $label.':' }} <span class="complaint-column-sort-icon" aria-hidden="true">{{ $icon }}</span>
    </a>
    @unless ($mobile)
        </th>
    @endunless
@endforeach
