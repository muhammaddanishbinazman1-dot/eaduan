{{-- Gunakan jadual dan dialog yang sama untuk kategori Berat dan Ringan. --}}
@foreach ($maintenanceGroups as $type => $group)
    @php
        $label = $type === 'berat' ? 'Penyelenggaraan Berat' : 'Penyelenggaraan Ringan';
        $paginator = $group['assets'];
    @endphp
    <section class="maintenance-overview" aria-labelledby="maintenance-{{ $type }}-heading">
        <h2 id="maintenance-{{ $type }}-heading">{{ $label }}</h2>
        <table role="table" class="staff-table maintenance-overview-table">
            <thead role="rowgroup">
                <tr role="row">
                    <th role="columnheader" scope="col">Bil.</th>
                    <th role="columnheader" scope="col">Kod aset</th>
                    <th role="columnheader" scope="col" class="table-heading-start">Nama aset</th>
                    <th role="columnheader" scope="col">Jenis aset</th>
                    <th role="columnheader" scope="col" class="table-heading-start">Pemilik aset</th>
                </tr>
            </thead>
            <tbody role="rowgroup">
                @forelse ($paginator as $asset)
                    @php
                        $dialogId = 'maintenance-'.$type.'-'.bin2hex($asset->asset_ID);
                        $rowNumber = ($paginator->firstItem() ?? 1) + $loop->index;
                    @endphp
                    <tr role="row" class="asset-detail-trigger" data-detail-dialog="{{ $dialogId }}" tabindex="0" aria-label="Buka maklumat {{ $label }} untuk {{ $asset->asset_name }}" aria-haspopup="dialog" aria-controls="{{ $dialogId }}">
                        <td role="cell" data-label="Bil.">
                            <span class="maintenance-number-desktop">{{ $rowNumber }}</span>
                            <span class="maintenance-number-mobile">{{ str_pad((string) $rowNumber, 2, '0', STR_PAD_LEFT) }}</span>
                        </td>
                        <td role="cell" data-label="Kod aset">{{ $asset->asset_ID }}</td>
                        <td role="cell" data-label="Nama aset" data-card-field="title">{{ $asset->asset_name }}</td>
                        <td role="cell" data-label="Jenis aset">{{ $asset->asset_type }}</td>
                        <td role="cell" data-label="Pemilik aset">{{ $asset->asset_owner ?: '—' }}</td>
                    </tr>
                @empty
                    <tr role="row"><td role="cell" colspan="5">Tiada rekod {{ strtolower($label) }}.</td></tr>
                @endforelse
            </tbody>
        </table>

        <div class="record-pagination-bar">
            <div class="asset-pagination-summary">
                @if ($paginator->total())
                    <p class="record-pagination-summary">Papar {{ $paginator->firstItem() }} hingga {{ $paginator->lastItem() }} daripada {{ $paginator->total() }} rekod</p>
                @else
                    <p class="record-pagination-summary">Tiada rekod untuk dipaparkan.</p>
                @endif
                @if ($loop->first)
                    @include('asset.list-page-size')
                @endif
            </div>
            @if ($paginator->total())
                <nav class="record-pagination-nav" aria-label="Halaman {{ $label }}">
                    @if ($paginator->onFirstPage())
                        <span class="record-pagination-control is-disabled" title="Halaman pertama" aria-label="Halaman pertama {{ $label }}" aria-disabled="true">«</span>
                        <span class="record-pagination-control is-disabled" title="Halaman sebelumnya" aria-label="Halaman sebelumnya {{ $label }}" aria-disabled="true">‹</span>
                    @else
                        <a class="record-pagination-control" href="{{ $paginator->url(1) }}" title="Halaman pertama" aria-label="Halaman pertama {{ $label }}">«</a>
                        <a class="record-pagination-control" href="{{ $paginator->previousPageUrl() }}" title="Halaman sebelumnya" aria-label="Halaman sebelumnya {{ $label }}">‹</a>
                    @endif
                    @include('partials.pagination-page-jump', [
                        'paginator' => $paginator,
                        'current' => $paginator->currentPage(),
                        'last' => $paginator->lastPage(),
                        'id' => 'maintenance-'.$type.'-page-jump',
                    ])
                    @if ($paginator->hasMorePages())
                        <a class="record-pagination-control" href="{{ $paginator->nextPageUrl() }}" title="Halaman seterusnya" aria-label="Halaman seterusnya {{ $label }}">›</a>
                        <a class="record-pagination-control" href="{{ $paginator->url($paginator->lastPage()) }}" title="Halaman terakhir" aria-label="Halaman terakhir {{ $label }}">»</a>
                    @else
                        <span class="record-pagination-control is-disabled" title="Halaman seterusnya" aria-label="Halaman seterusnya {{ $label }}" aria-disabled="true">›</span>
                        <span class="record-pagination-control is-disabled" title="Halaman terakhir" aria-label="Halaman terakhir {{ $label }}" aria-disabled="true">»</span>
                    @endif
                </nav>
            @endif
        </div>

        @foreach ($paginator as $asset)
            @php
                $dialogId = 'maintenance-'.$type.'-'.bin2hex($asset->asset_ID);
                $complaints = $group['records']->get($asset->asset_ID, collect())->groupBy('c_ID');
            @endphp
            <dialog id="{{ $dialogId }}" class="staff-dialog asset-detail-dialog" aria-labelledby="{{ $dialogId }}-title">
                <div class="asset-detail-heading">
                    <div><p class="asset-detail-eyebrow">{{ $label }} · Maklumat Penyelenggaraan</p><h2 id="{{ $dialogId }}-title">{{ $asset->asset_name }}</h2></div>
                    <button type="button" class="asset-detail-close" aria-label="Tutup maklumat aset" data-close-dialog="{{ $dialogId }}">×</button>
                </div>
                <dl class="asset-detail-grid">
                    <div><dt>Kod aset</dt><dd>{{ $asset->asset_ID }}</dd></div>
                    <div><dt>Nama aset</dt><dd>{{ $asset->asset_name }}</dd></div>
                    <div><dt>Jenis aset</dt><dd>{{ $asset->asset_type }}</dd></div>
                    <div><dt>Pemilik aset</dt><dd>{{ $asset->asset_owner ?: '—' }}</dd></div>
                </dl>
                <section class="asset-detail-section">
                    <h3>Senarai kod aduan</h3>
                    <select id="{{ $dialogId }}-complaint" aria-label="Kod aduan untuk {{ $asset->asset_name }}" data-maintenance-complaint-select>
                        <option value="">Pilih kod aduan</option>
                        @foreach ($complaints as $complaintId => $records)
                            <option value="{{ $complaintId }}">AD-{{ str_pad((string) $complaintId, 4, '0', STR_PAD_LEFT) }} — {{ $records->first()->c_title }}</option>
                        @endforeach
                    </select>
                    @foreach ($complaints as $complaintId => $records)
                        @php $record = $records->first(); @endphp
                        <div class="maintenance-complaint" data-maintenance-complaint="{{ $complaintId }}" hidden>
                            <dl class="asset-detail-grid">
                                <div><dt>Status aduan</dt><dd>{{ $record->m_status ?? 'Baru' }}</dd></div>
                                <div><dt>Nama pengadu</dt><dd>{{ $record->nama ?: '—' }}</dd></div>
                                <div><dt>Jabatan</dt><dd>{{ $record->department ?: '—' }}</dd></div>
                                <div><dt>Jawatan</dt><dd>{{ $record->c_reporter_position ?: '—' }}</dd></div>
                                <div><dt>Tarikh kerosakan</dt><dd>{{ $record->c_damage_date ? \Carbon\Carbon::parse($record->c_damage_date)->format('d/m/Y') : '—' }}</dd></div>
                                <div><dt>Tarikh aduan</dt><dd>{{ $record->c_date ? \Carbon\Carbon::parse($record->c_date)->format('d/m/Y H:i') : '—' }}</dd></div>
                                <div><dt>Kos penyelenggaraan aduan</dt><dd>RM {{ number_format((float) $record->complaint_cost, 2) }}</dd></div>
                                <div><dt>Kos terdahulu</dt><dd>{{ $record->previous_m_total !== null ? 'RM '.number_format((float) $record->previous_m_total, 2) : '—' }}</dd></div>
                                <div><dt>Anggaran kos</dt><dd>{{ $record->estimated_m_cost !== null ? 'RM '.number_format((float) $record->estimated_m_cost, 2) : '—' }}</dd></div>
                                <div><dt>Tarikh penyelenggaraan</dt><dd>{{ $record->m_date ? \Carbon\Carbon::parse($record->m_date)->format('d/m/Y') : '—' }}</dd></div>
                                <div><dt>Keterangan aduan</dt><dd>{{ $record->c_description ?: '—' }}</dd></div>
                            </dl>
                            <h4>Ulasan dan Syor Staf</h4>
                            @forelse ($records->filter(fn ($item) => $item->staff_review !== null && $item->staff_review !== '') as $review)
                                <p>{{ $review->staff_review }} · Oleh: {{ $review->staff_review_author ?? 'Staf #'.$review->staff_review_by }}</p>
                            @empty
                                <p>Tiada ulasan staf.</p>
                            @endforelse
                            <h4>Rekod perkembangan dan sejarah</h4>
                            @php $events = $records->flatMap(fn ($item) => $group['history']->get($item->m_ID, collect()))->sortBy('changed_at'); @endphp
                            @forelse ($events as $event)
                                <div class="maintenance-history-entry">
                                    <div>Status: {{ $event->status_from ?? '—' }} → {{ $event->status_to ?? '—' }}</div>
                                    <div>Tarikh dijadualkan: {{ $event->scheduled_date_from ?: '—' }} → {{ $event->scheduled_date_to ?: '—' }}</div>
                                    <div>Tarikh penyelenggaraan: {{ $event->m_date_from ?: '—' }} → {{ $event->m_date_to ?: '—' }}</div>
                                    <div>Kos: {{ $event->m_cost_from !== null ? 'RM '.number_format((float) $event->m_cost_from, 2) : '—' }} → {{ $event->m_cost_to !== null ? 'RM '.number_format((float) $event->m_cost_to, 2) : '—' }}</div>
                                    <div>Diubah pada {{ \Carbon\Carbon::parse($event->changed_at)->format('d/m/Y H:i') }} oleh {{ $event->Staff_Name ?? 'Staf #'.$event->Staff_ID }}</div>
                                </div>
                            @empty
                                <p>Tiada rekod perkembangan.</p>
                            @endforelse
                        </div>
                    @endforeach
                </section>
            </dialog>
        @endforeach
    </section>
@endforeach
