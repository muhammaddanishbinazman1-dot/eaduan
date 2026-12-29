{{-- Senarai tab Semua. Link ID aset ke kategori asal; klik bahagian lain baris papar maklumat aset sahaja. --}}
<div class="staff-table-wrap">
    <table role="table" class="staff-table asset-table asset-table-main">
        <thead role="rowgroup">
            <tr role="row">
                <th scope="col">Bil.</th>
                <th scope="col">ID ASET:</th>
                <th scope="col" class="table-heading-start">Nama:</th>
                <th scope="col">Kategori:</th>
                <th scope="col" class="table-heading-start">Nama Pemilik aset:</th>
                <th scope="col">Tarikh perolehan aset:</th>
                <th scope="col" class="table-heading-end">Kos Asal:</th>
                <th scope="col">Status:</th>
            </tr>
        </thead>
        <tbody role="rowgroup">
            @forelse ($assets as $asset)
                @php
                    // Status ikut peraturan tab asal masing-masing.
                    $statusAset = $asset->display_status ?? '—';
                    // Guna harga perkakasan lama jika aset rangkaian belum mempunyai kos asal.
                    $kosAset = $asset->category_key === 'network'
                        ? ($asset->asset_cost ?? $asset->hardware_price)
                        : $asset->asset_cost;

                    if ($asset->category_key === 'license') {
                        $statusAset = $asset->license_status ?? 'Tiada status';
                        $kosAset = $asset->license_price;
                    } elseif (
                        $asset->category_key === 'network'
                        && $asset->latest_complaint_id === null
                        && $asset->asset_status !== 'Dilupuskan'
                    ) {
                        // Rangkaian tanpa aduan mengikut status perkakasan.
                        $statusAset = $asset->hardware_status ?? $statusAset;
                    }

                    // Disimpan supaya dialog di bawah memaparkan status yang sama dengan baris.
                    $asset->status_paparan = $statusAset;
                    $dialogId = 'asset-details-'.bin2hex($asset->asset_ID);
                @endphp
                <tr role="row" class="asset-detail-trigger" data-detail-dialog="{{ $dialogId }}" tabindex="0" aria-label="Buka form maklumat aset {{ $asset->asset_name }}" aria-haspopup="dialog" aria-controls="{{ $dialogId }}">
                    <td role="cell" data-label="Bil." class="asset-row-number">{{ str_pad((string) (($assets->firstItem() ?? 1) + $loop->index), 2, '0', STR_PAD_LEFT) }}</td>
                    <td role="cell" data-label="Kod aset">
                        {{-- Buka dialog butiran sedia ada dalam tab kategori aset ini. --}}
                        <a href="{{ route('asset.index', ['category' => $asset->category_key, 'open_asset' => $asset->asset_ID]) }}" title="Penyelenggaraan" aria-label="Buka maklumat lengkap {{ $asset->asset_name }}">{{ $asset->asset_ID }}</a>
                    </td>
                    <td role="cell" data-label="Nama aset" data-card-field="title">{{ $asset->asset_name }}</td>
                    <td role="cell" data-label="Kategori">{{ $categories[$asset->category_key] ?? '—' }}</td>
                    <td role="cell" data-label="Pemilik aset">{{ $asset->asset_owner ?: '—' }}</td>
                    <td role="cell" data-label="Tarikh perolehan">{{ $asset->date_received ? \Carbon\Carbon::parse($asset->date_received)->format('d/m/Y') : '—' }}</td>
                    <td role="cell" data-label="Kos asal">{{ $kosAset !== null ? 'RM '.number_format((float) $kosAset, 2) : '—' }}</td>
                    <td role="cell" data-label="Status" data-card-field="status">
                        @include('asset.status-badge', ['labelStatus' => $statusAset])
                    </td>
                </tr>
            @empty
                <tr role="row">
                    <td role="cell" colspan="8">Tiada rekod aset dijumpai.</td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>

{{-- Dialog baca sahaja: hanya maklumat aset, tanpa tab aduan, penyelenggaraan atau butang tindakan. --}}
@foreach ($assets as $asset)
    @php
        $dialogId = 'asset-details-'.bin2hex($asset->asset_ID);
        $namaKategori = $categories[$asset->category_key] ?? '—';
        $tarikh = fn ($nilai, string $format = 'd/m/Y') => $nilai ? \Carbon\Carbon::parse($nilai)->format($format) : '—';
        $ringgit = fn ($nilai) => $nilai !== null ? 'RM '.number_format((float) $nilai, 2) : '—';

        // Medan mengikut tab "Maklumat aset" bagi kategori asal.
        $medanKategori = match ($asset->category_key) {
            'Hardware_Accessories' => [
                'Jenis' => $asset->asset_type ?: '—',
                'Jenama' => $asset->brand ?: '—',
                'Kos asal' => $ringgit($asset->asset_cost),
            ],
            'network' => [
                'Kos asal' => $ringgit($asset->asset_cost ?? $asset->hardware_price),
                'ID rangkaian' => $asset->network_ID ?? '—',
                'Alamat IP' => $asset->ip_address ?: '—',
                'Jenis perkakasan' => $asset->hardware_type ?: '—',
                'Jenama perkakasan/rangkaian' => $asset->brand ?: '—',
            ],
            'server' => [
                'Kos asal' => $ringgit($asset->asset_cost),
                'ID pelayan' => $asset->server_ID ?? '—',
                'Nama pelayan' => $asset->server_name ?: ($asset->asset_name ?: '—'),
                'Sistem operasi' => $asset->server_os ?: '—',
                'Prestasi pelayan' => $asset->server_performance ?: '—',
                'Kemaskini terakhir' => $tarikh($asset->last_update, 'd/m/Y H:i'),
            ],
            'license' => [
                'ID lesen' => $asset->license_id ?? '—',
                'Kos lesen semasa' => $ringgit($asset->license_price),
                'Jumlah terkumpul bayaran langganan' => $ringgit($asset->amount_paid_total ?? 0),
                'Tarikh mula dilanggan' => $tarikh($asset->tarikh_pasang),
                'Tarikh luput lesen' => $tarikh($asset->expiration_date),
            ],
            default => ['Kos asal' => $ringgit($asset->asset_cost)],
        };

        $butiranAset = [
            'Bil.' => ($assets->firstItem() ?? 1) + $loop->index,
            'ID aset' => $asset->asset_ID,
            'Kategori' => $namaKategori,
            'Nama aset' => $asset->asset_name,
            'Nama pemilik aset' => $asset->asset_owner ?: '—',
            'Unit bahagian' => $asset->asset_sub_unit ?: '—',
            ...$medanKategori,
            'Tarikh perolehan aset' => $tarikh($asset->date_received),
            'Dimasukkan oleh' => $asset->Staff_Name ?? 'Staf tidak dijumpai',
        ];
    @endphp
    <dialog id="{{ $dialogId }}" class="staff-dialog asset-detail-dialog" aria-labelledby="{{ $dialogId }}-title">
        <div class="asset-detail-heading">
            <div>
                <p class="asset-detail-eyebrow">Maklumat aset · {{ $namaKategori }}</p>
                <h2 id="{{ $dialogId }}-title">{{ $asset->asset_name }}</h2>
            </div>
            <button type="button" class="asset-detail-close" aria-label="Tutup maklumat aset" data-close-dialog="{{ $dialogId }}">×</button>
        </div>

        <dl class="asset-detail-grid">
            @foreach ($butiranAset as $label => $nilai)
                <div><dt>{{ $label }}</dt><dd>{{ $nilai }}</dd></div>
            @endforeach
            <div>
                <dt>Status</dt>
                <dd>@include('asset.status-badge', ['labelStatus' => $asset->status_paparan])</dd>
            </div>
        </dl>
    </dialog>
@endforeach
