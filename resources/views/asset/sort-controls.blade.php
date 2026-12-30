@php
    $sortFilters = array_filter([
        'category' => $category,
        'q' => $search,
        'status' => $statusFilter !== 'all' ? $statusFilter : null,
        'year' => $listOptions['year'] ?? null,
        'per_page' => $listOptions['per_page'] ?? null,
        'complaint_id' => $isMaintenanceOverview ? [] : $complaintSelections,
    ], static fn ($value) => $value !== null && $value !== '' && $value !== []);
@endphp

@foreach ($sortHeaders as $key => [$label, $class])
    @php
        $active = $sortBy === $key;
        $next = match (true) {
            ! $active => ['sort_by' => $key, 'sort' => 'asc'],
            $sortDirection === 'asc' => ['sort_by' => $key, 'sort' => 'desc'],
            default => [],
        };
        $state = $sortDirection === 'asc' ? 'ascending' : 'descending';
        $icon = $active ? ($sortDirection === 'asc' ? '▲' : '▼') : '↕';
        $action = match ($next['sort'] ?? null) {
            'asc' => "Susun {$label} menaik",
            'desc' => "Susun {$label} menurun",
            default => "Kembali ke susunan asal daripada {$label}",
        };
    @endphp
    @if (empty($mobile))
        <th role="columnheader" scope="col" class="{{ $class }}"
            @if ($active) aria-sort="{{ $state }}" @endif
        >
    @endif
    <a class="asset-column-sort" href="{{ route('asset.index', $sortFilters + $next) }}"
        aria-label="{{ $action }}" @if (! empty($mobile) && $active) aria-current="true" @endif
    >
        {{ $label }} <span class="asset-sort-icon" aria-hidden="true">{{ $icon }}</span>
    </a>
    @if (empty($mobile))
        </th>
    @endif
@endforeach
