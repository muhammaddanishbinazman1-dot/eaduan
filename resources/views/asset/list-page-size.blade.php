{{-- Pautkan pilihan dalam hasil dinamik kepada borang tapisan yang sama. --}}
<select name="per_page" data-desktop-picker form="asset-list-search" class="asset-page-size"
    aria-label="{{ $category === 'maintenance' ? 'Rekod setiap halaman bagi setiap kumpulan penyelenggaraan' : 'Rekod setiap halaman' }}"
    data-asset-list-submit data-asset-list-sort="{{ $listOptions['sort'] ?? '' }}"
    data-asset-list-sort-by="{{ $listOptions['sort_by'] ?? '' }}"
    data-asset-list-year="{{ $listOptions['year'] ?? '' }}">
    @foreach ($pageSizes as $size)
        <option value="{{ $size }}" @selected($pageSize === $size)>{{ $size }}</option>
    @endforeach
</select>
