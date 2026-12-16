{{-- Padankan warna lencana dengan teks status yang dipaparkan. --}}
@php
    $warnaStatus = match ($labelStatus) {
        'Baru' => 'b-new',
        'Bermasalah' => 'b-urgent',
        'Akan dijadualkan' => 'b-scheduled',
        'Dalam Penyelenggaraan', 'Dalam Proses Penyelenggaraan' => 'b-progress',
        'Dalam Gantian', 'Dalam Proses Gantian' => 'b-replacement',
        'Baik', 'Selesai', 'Aktif' => 'b-done',
        'Dilupuskan', 'Tidak Aktif', 'Tamat Tempoh' => 'b-disposed',
        default => null,
    };
@endphp

@if ($warnaStatus)
    <span class="asset-status-badge {{ $warnaStatus }}">{{ $labelStatus }}</span>
@else
    {{ $labelStatus }}
@endif
