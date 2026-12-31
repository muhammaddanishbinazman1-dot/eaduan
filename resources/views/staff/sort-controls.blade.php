@php
    $sortableHeaders = [
        'name' => 'Nama',
        'position' => 'Jawatan',
        'role' => 'Akses',
        'email' => 'E-mel',
        'phone' => 'Telefon',
        'status' => 'Status',
    ];

    // Kekalkan carian dan saiz halaman apabila susunan bertukar.
    $sortFilters = ['q' => $carian, 'per_page' => $senaraiStaff->perPage()];
@endphp

@foreach ($sortableHeaders as $key => $label)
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
        <th scope="col" @if ($active) aria-sort="{{ $state }}" @endif>
    @endunless
    <a class="staff-column-sort" href="{{ route('staff.index', $sortFilters + $nextSort) }}"
        aria-label="{{ $action }}" @if ($mobile && $active) aria-current="true" @endif
    >
        {{ $mobile ? $label : $label.':' }} <span class="staff-column-sort-icon" aria-hidden="true">{{ $icon }}</span>
    </a>
    @unless ($mobile)
        </th>
    @endunless
@endforeach
