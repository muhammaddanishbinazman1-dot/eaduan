<!DOCTYPE html>
<html lang="ms">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $report->name }} — KEW.PA-10</title>
    @unless ($isPdf ?? false)
        @include('partials.portal-session-guard')
    @endunless
    @php
        $isBlankForm = ($report->form_type ?? null) === 'KEW.PA-10(Kosong)';
        $extraPrintRows = 0;
        if (! $isBlankForm) {
            // Anggarkan ruang balutan lajur nilai sebelum menambah jarak pada cetakan A4.
            $printValues = [
                $details->asset_type ?: $details->asset_name,
                $details->asset_ID,
                $details->asset_owner ?? '',
                $details->c_description,
                $details->nama.' - '.$details->c_reporter_position,
                $details->staff_review,
                $details->reviewer_name.' - '.$details->reviewer_position,
            ];
            foreach ($printValues as $printValue) {
                $extraPrintRows += intdiv(max(0, mb_strwidth(trim((string) $printValue)) - 1), 42);
            }
        }
        $extraPrintSpacing = max(0, 15 - $extraPrintRows);
    @endphp
    <style>
        @page { size: A4; margin: 0.8cm 1cm; }
        body { font: 15px Arial, sans-serif; color: #111; margin: 24px auto; max-width: 800px; padding: 0 20px; }
        header { text-align: center; border-bottom: 2px solid #222; padding-bottom: 6px; }
        header img { width: 70px; height: auto; }
        h1 { font-size: 21px; margin: 6px 0; }
        h2 { font-size: 17px; margin: 10px 0 6px; }
        p { margin: 5px 0; }
        .form-section { margin-top: 9px; }
        /* Jadual sebenar mengekalkan jarak yang seragam dalam pelayar dan PDF. */
        .fields { width: 100%; table-layout: fixed; border-collapse: collapse; }
        .fields td { padding: 0 0 21px; vertical-align: top; }
        .field-number { width: 30px; }
        .field-label { width: 300px; font-weight: normal; }
        .field-colon { width: 14px; }
        .field-value { overflow-wrap: break-word; word-wrap: break-word; }
        .decision { margin: 5px 0; }
        .comment-line { display: inline-block; width: 65%; border-bottom: 1px dotted #777; }
        .signature { width: 240px; margin-top: 40px; }
        .signature-line { border-top: 1px dotted #777; text-align: center; }
        .signature-field { margin-top: 10px; }
        .signature-blank { display: inline-block; width: 145px; border-bottom: 1px dotted #777; }
        .report-meta { text-align: center; }
        .controls { display: flex; justify-content: center; gap: 12px; margin-top: 20px; }
        button { cursor: pointer; padding: 8px 16px; }
        @if ($isBlankForm)
            .fields td { padding-bottom: 30px; }
            .signature { margin-top: 54px; }
        @endif
        @unless ($isPdf ?? false)
            /* Ruang medan disesuaikan untuk mobile device sahaja, bukan cetakan. */
            @media screen and (max-width: 700px) {
                body { margin: 12px auto; padding: 0 12px; overflow-wrap: anywhere; }
                header img { width: 52px; }
                .fields td { padding-bottom: 16px; }
                .field-label { width: 42%; }
                .signature { max-width: 100%; }
            }
        @endunless
    </style>
    {{-- Kongsi ukuran A4 antara cetakan pelayar dan PDF. Paparan skrin menggunakan gaya di atas. --}}
    <style @unless ($isPdf ?? false) media="print" @endunless>
        body {
            font-size: {{ $isBlankForm ? '10pt' : '9.5pt' }};
            line-height: {{ $isBlankForm ? '12pt' : '11pt' }};
            margin: 0;
            padding: 0;
            max-width: none;
            @if ($isPdf ?? false)
                font-family: DejaVu Sans, sans-serif;
            @endif
        }
        header { padding-bottom: 3pt; }
        header img { width: 36pt; }
        h1 { font-size: 14pt; line-height: 17pt; margin: 3pt 0; }
        h2 { font-size: 11pt; line-height: 14pt; margin: 0 0 3pt; page-break-after: avoid; }
        p, .decision { margin: 3pt 0; }
        .form-section { margin-top: {{ $isBlankForm ? 6 : 6 + intdiv($extraPrintSpacing, 3) }}pt; }
        .fields td { padding-bottom: {{ $isBlankForm ? 13 : 3 + $extraPrintSpacing }}pt; text-align: left; }
        .field-number { width: 4%; }
        .field-label { width: 39%; }
        .field-colon { width: 3%; }
        .field-value { width: 54%; }
        .signature { margin-top: {{ $isBlankForm ? 24 : 11 + intdiv($extraPrintSpacing, 2) }}pt; page-break-inside: avoid; }
        .signature-field { margin-top: 4pt; }
        .controls { display: none; }
    </style>
</head>
<body>
    <header>
        <img src="{{ ($isPdf ?? false) ? 'data:image/png;base64,'.$pdfLogo : asset('images/mdmlogoclean.png') }}" alt="Logo Majlis Daerah Marang">
        <h1>MAJLIS DAERAH MARANG</h1>
        <strong>KEW.PA-10 — BORANG ADUAN KEROSAKAN ASET ALIH</strong>
    </header>
    @unless ($isBlankForm)
    <p class="report-meta"><strong>Dijana pada:</strong> {{ \Illuminate\Support\Carbon::parse($report->created_at)->format('d/m/Y H:i') }}</p>
    @endunless
    <section class="form-section">
        <h2>Bahagian I (Untuk diisi oleh Pengadu)</h2>
        <table class="fields" role="presentation">
            <tr><td class="field-number">1.</td><td class="field-label">Jenis Aset</td><td class="field-colon">:</td><td class="field-value">{{ $isBlankForm ? '' : ($details->asset_type ?: $details->asset_name) }}</td></tr>
            <tr><td class="field-number">2.</td><td class="field-label">Nombor Siri Pendaftaran Aset/ Komponen</td><td class="field-colon">:</td><td class="field-value">{{ $isBlankForm ? '' : $details->asset_ID }}</td></tr>
            {{-- Gunakan nama pemilik aset yang disimpan dalam snapshot laporan. --}}
            <tr><td class="field-number">3.</td><td class="field-label">Pengguna Terakhir</td><td class="field-colon">:</td><td class="field-value">{{ $isBlankForm ? '' : (($details->asset_owner ?? null) ?: 'Tidak direkodkan') }}</td></tr>
            <tr><td class="field-number">4.</td><td class="field-label">Tarikh Kerosakan</td><td class="field-colon">:</td><td class="field-value">{{ $isBlankForm ? '' : ($details->c_damage_date ? \Illuminate\Support\Carbon::parse($details->c_damage_date)->format('d/m/Y') : 'Tidak direkodkan') }}</td></tr>
            <tr><td class="field-number">5.</td><td class="field-label">Perihal Kerosakan</td><td class="field-colon">:</td><td class="field-value">{{ $isBlankForm ? '' : $details->c_description }}</td></tr>
            <tr><td class="field-number">6.</td><td class="field-label">Nama Dan Jawatan</td><td class="field-colon">:</td><td class="field-value">{{ $isBlankForm ? '' : $details->nama.($details->c_reporter_position ? ' - '.$details->c_reporter_position : '') }}</td></tr>
            <tr><td class="field-number">7.</td><td class="field-label">Tarikh</td><td class="field-colon">:</td><td class="field-value">{{ $isBlankForm ? '' : ($details->c_date ? \Illuminate\Support\Carbon::parse($details->c_date)->format('d/m/Y') : 'Tidak direkodkan') }}</td></tr>
            <tr><td class="field-number">8.</td><td class="field-label">Tandatangan</td><td class="field-colon">:</td><td class="field-value"></td></tr>
            
        </table>
    </section>
    <section class="form-section">
        <h2>Bahagian II (Untuk diisi oleh Pegawai Aset/ Pegawai Teknikal)</h2>
        <table class="fields" role="presentation">
            <tr><td class="field-number">9.</td><td class="field-label">Jumlah Kos Penyelenggaraan Terdahulu</td><td class="field-colon">:</td><td class="field-value">{{ $isBlankForm ? '' : ($details->previous_m_total !== null ? 'RM '.number_format((float) $details->previous_m_total, 2) : 'Tidak direkodkan') }}</td></tr>
            <tr><td class="field-number">10.</td><td class="field-label">Anggaran Kos Penyelenggaraan</td><td class="field-colon">:</td><td class="field-value">{{ $isBlankForm ? '' : ($details->estimated_m_cost !== null ? 'RM '.number_format((float) $details->estimated_m_cost, 2) : 'Tidak direkodkan') }}</td></tr>
            <tr><td class="field-number">11.</td><td class="field-label">Syor Dan Ulasan</td><td class="field-colon">:</td><td class="field-value">{{ $isBlankForm ? '' : ($details->staff_review ?: 'Tidak direkodkan') }}</td></tr>
            <tr><td class="field-number">12.</td><td class="field-label">Nama Dan Jawatan</td><td class="field-colon">:</td><td class="field-value">{{ $isBlankForm ? '' : (($details->reviewer_name ?: 'Tidak direkodkan').($details->reviewer_position ? ' - '.$details->reviewer_position : '')) }}</td></tr>
            {{-- Tarikh penyelenggaraan hanya dipaparkan selepas status aduan selesai. --}}
            <tr><td class="field-number">13.</td><td class="field-label">Tarikh</td><td class="field-colon">:</td><td class="field-value">{{ $isBlankForm ? '' : ((($details->m_status ?? null) === 'Selesai' && ($details->m_date ?? null)) ? \Illuminate\Support\Carbon::parse($details->m_date)->format('d/m/Y') : 'Tidak direkodkan') }}</td></tr>
        </table>
    </section>
    <section class="form-section">
        <h2>Bahagian III (Keputusan Ketua Jabatan/ Bahagian/ Seksyen/ Unit)</h2>
        <p class="decision">Diluluskan/ Tidak Diluluskan*</p>
        <p>Ulasan: <span class="comment-line"></span></p>
        <div class="signature">
            <div class="signature-line">Tandatangan</div>
            <div class="signature-field">Nama: <span class="signature-blank"></span></div>
            <div class="signature-field">Jawatan: <span class="signature-blank"></span></div>
            <div class="signature-field">Tarikh: <span class="signature-blank"></span></div>
        </div>
        <p>Nota: * Potong mana yang tidak berkenaan.</p>
    </section>
    @unless ($isPdf ?? false)
    <div class="controls">
        <button type="button" onclick="window.print()">Cetak</button>
    </div>
    <script>
        // Tunggu logo dan borang dimuatkan. Buang penanda cetak supaya muat semula hanya membuka borang.
        if (window.location.hash === '#cetak') {
            window.addEventListener('load', () => {
                window.history.replaceState(window.history.state, '', window.location.pathname + window.location.search);
                window.print();
            }, { once: true });
        }
    </script>
    @endunless
</body>
</html>
