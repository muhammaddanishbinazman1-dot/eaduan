<!DOCTYPE html>
<html lang="ms">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Aduan MDM</title>
    @php($heroImageUrl = asset('images/bg_bangunan2.jpeg'))
    {{-- Foto latar tidak digunakan pada mudah alih. --}}
    <link rel="preload" as="image" href="{{ $heroImageUrl }}" media="(width > 700px)">
    @vite([
        'resources/css/entries/complaint-form.css',
        'resources/js/public-feedback.js',
        'resources/js/complaint-asset-picker.js',
    ])
</head>
<body
    class="portal-complaint"
    data-entry-notice="{{ Illuminate\Support\Js::encode(session('entry_notice')) }}"
    data-complaint-success="{{ Illuminate\Support\Js::encode(session('success')) }}"
    data-complaint-failure="{{ Illuminate\Support\Js::encode(session('complaint_failure')) }}"
>
    <div class="container-fluid px-0 complaint-page">
        @include('partials.public-mobile-bar')
        <main class="hero-banner">
            <div class="gambar-latar public-desktop-only" aria-hidden="true">
                <div style="background-image: url('{{ $heroImageUrl }}');"></div>
            </div>

            <div class="public-mobile-only public-mobile-form-intro">
                <h1>Borang aduan ICT</h1>
                <p>Medan bertanda <span class="asterisk-color" aria-hidden="true">*</span> wajib diisi.</p>
            </div>

            <div class="borang-container card border-0 shadow">
                <div class="complaint-card-heading public-desktop-only">
                    <picture class="logo-picture">
                        <source
                            media="(max-width: 700px)"
                            srcset="{{ asset('images/mdmlogoclean-mobile.webp') }}"
                            type="image/webp"
                        >
                        <img
                            src="{{ asset('images/mdmlogoclean.png') }}"
                            alt="Logo Majlis Daerah Marang"
                            class="logo-mdm"
                            width="370"
                            height="540"
                            fetchpriority="high"
                            decoding="async"
                        >
                    </picture>
                    <h1 class="tajuk-utama">ADUAN ASET ICT MDM</h1>
                </div>
                {{-- Blade memaparkan ralat apabila tiada SweetAlert khusus. Bootstrap alert-danger memberi gaya pada kotak ini. --}}
                @if ($errors->any() && ! session('complaint_failure'))
                    <div class="alert alert-danger" role="alert">
                        <p class="mb-1 fw-semibold">Semak maklumat aduan.</p>
                        <ul class="mb-0">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif
                {{-- Grid Bootstrap menggunakan col-12 untuk lebar penuh dan col-md-6 untuk separuh lebar mulai md. --}}
                <form method="POST" action="{{ route('complaint.store') }}" class="card-body">
                    @csrf

                    <fieldset class="border-0 p-0 m-0">
                        <legend class="w-100 text-center public-desktop-only">
                            <h2 class="h5 fw-bold">MAKLUMAT ADUAN:</h2>
                        </legend>

                        <div class="row g-3">
                            <div class="col-12 public-mobile-only">
                                <h2 class="public-mobile-section-title">Maklumat pengadu</h2>
                            </div>
                            <div class="col-12 col-md-6">
                                <label class="form-label" for="reporter_name">Nama Pengadu: <span class="asterisk-color" aria-hidden="true">*</span></label>
                                <input
                                    class="form-control"
                                    id="reporter_name"
                                    type="text"
                                    name="Nama"
                                    placeholder="Isi Nama Penuh"
                                    required
                                    value="{{ old('Nama') }}"
                                    aria-invalid="{{ $errors->has('Nama') ? 'true' : 'false' }}"
                                    @error('Nama') aria-describedby="reporterNameError" @enderror
                                >
                                @error('Nama')
                                    <span id="reporterNameError" class="public-mobile-field-error public-mobile-only">{{ $message }}</span>
                                @enderror
                            </div>

                            <div class="col-12 col-md-6">
                                <label class="form-label" for="department">Jabatan/Bahagian/Unit: <span class="asterisk-color" aria-hidden="true">*</span></label>
                                <select
                                    class="departments form-select"
                                    id="department"
                                    name="department"
                                    required
                                    aria-invalid="{{ $errors->has('department') ? 'true' : 'false' }}"
                                    @error('department') aria-describedby="departmentError" @enderror
                                >
                                   <button type="button">
                                   <selectedcontent></selectedcontent>
                                   </button>

                                    <option value="" @selected(old('department') === null)>
                                        Pilih Jabatan/Bahagian/Unit
                                    </option>

                                    {{-- Guna senarai yang sama seperti borang aset dan pulihkan pilihan jika validasi gagal. --}}
                                    @include('asset.organisation-options', [
                                        'organisationDepartments' => $departments,
                                        'selectedOrganisation' => old('department'),
                                    ])
                                </select>
                                @error('department')
                                    <span id="departmentError" class="public-mobile-field-error public-mobile-only">{{ $message }}</span>
                                @enderror
                            </div>

                            <div class="col-12 col-md-6">
                                <label class="form-label" for="c_reporter_position">Jawatan Pengadu: <span class="asterisk-color" aria-hidden="true">*</span></label>
                                <input
                                    class="form-control"
                                    id="c_reporter_position"
                                    type="text"
                                    name="c_reporter_position"
                                    maxlength="100"
                                    placeholder="contoh: Penolong Akauntan"
                                    required
                                    value="{{ old('c_reporter_position') }}"
                                    aria-invalid="{{ $errors->has('c_reporter_position') ? 'true' : 'false' }}"
                                    @error('c_reporter_position') aria-describedby="reporterPositionError" @enderror
                                >
                                @error('c_reporter_position')
                                    <span id="reporterPositionError" class="public-mobile-field-error public-mobile-only">{{ $message }}</span>
                                @enderror
                            </div>

                            <div class="col-12 public-mobile-only">
                                <h2 class="public-mobile-section-title">Butiran kerosakan</h2>
                            </div>

                            <div class="col-12 col-md-6">
                                <label class="form-label" for="c_damage_date">Tarikh Kerosakan: <span class="asterisk-color" aria-hidden="true">*</span></label>
                                <input
                                    class="form-control"
                                    id="c_damage_date"
                                    type="date"
                                    name="c_damage_date"
                                    required
                                    value="{{ old('c_damage_date') }}"
                                    aria-invalid="{{ $errors->has('c_damage_date') ? 'true' : 'false' }}"
                                    @error('c_damage_date') aria-describedby="damageDateError" @enderror
                                >
                                @error('c_damage_date')
                                    <span id="damageDateError" class="public-mobile-field-error public-mobile-only">{{ $message }}</span>
                                @enderror
                            </div>

                            <div class="col-12 col-md-6">
                                <label class="form-label" for="c_title">Tajuk: <span class="asterisk-color" aria-hidden="true">*</span></label>
                                <input
                                    class="form-control"
                                    id="c_title"
                                    type="text"
                                    name="c_title"
                                    placeholder="Tajuk Aduan"
                                    required
                                    value="{{ old('c_title') }}"
                                    aria-invalid="{{ $errors->has('c_title') ? 'true' : 'false' }}"
                                    @error('c_title') aria-describedby="complaintTitleError" @enderror
                                >
                                @error('c_title')
                                    <span id="complaintTitleError" class="public-mobile-field-error public-mobile-only">{{ $message }}</span>
                                @enderror
                            </div>

                            <div class="col-12 col-md-6">
                                <label class="form-label" for="c_description">Perihal: <span class="asterisk-color" aria-hidden="true">*</span></label>
                                <input
                                    class="form-control"
                                    id="c_description"
                                    type="text"
                                    name="c_description"
                                    maxlength="{{ $maxDescriptionLength }}"
                                    placeholder="Terangkan Masalah"
                                    required
                                    value="{{ old('c_description') }}"
                                    aria-invalid="{{ $errors->has('c_description') ? 'true' : 'false' }}"
                                    aria-describedby="complaintDescriptionCount{{ $errors->has('c_description') ? ' complaintDescriptionError' : '' }}"
                                >
                                @error('c_description')
                                    <span id="complaintDescriptionError" class="public-mobile-field-error public-mobile-only">{{ $message }}</span>
                                @enderror
                                <span id="complaintDescriptionCount" class="public-mobile-only public-character-count" hidden></span>
                            </div>

                            <div class="col-12">
                                <label class="form-label" for="asset_ID">Kod Aset MDM: <span class="asterisk-color" aria-hidden="true">*</span></label>
                                {{-- Pemilih ini mencari aset melalui kod siri atau nama. --}}
                                <div class="asset-picker" data-asset-picker data-search-url="{{ route('complaint.assets.search') }}"
                                    data-previous-asset="{{ $previousAsset ? json_encode($previousAsset) : '' }}">
                                    <div class="asset-picker-control input-group">
                                        <input
                                            class="asset-picker-input form-control"
                                            id="asset_ID"
                                            type="text"
                                            name="asset_ID"
                                            placeholder="Cari Kod Aset Atau Nama Aset"
                                            autocomplete="off"
                                            role="combobox"
                                            aria-autocomplete="list"
                                            aria-controls="asset-options"
                                            aria-expanded="false"
                                            required
                                            value="{{ old('asset_ID') }}"
                                            aria-invalid="{{ $errors->has('asset_ID') ? 'true' : 'false' }}"
                                            @error('asset_ID') aria-describedby="assetIdError" @enderror
                                        >
                                        <button
                                            class="asset-picker-reset"
                                            type="button"
                                            aria-label="Kosongkan carian kod aset"
                                            aria-controls="asset_ID"
                                            hidden
                                        ><span aria-hidden="true">×</span></button>
                                        <button
                                            class="asset-picker-toggle btn btn-outline-secondary"
                                            type="button"
                                            aria-label="Papar senarai aset"
                                            aria-controls="asset-options"
                                            aria-expanded="false"
                                        >
                                            <span aria-hidden="true"></span>
                                        </button>
                                    </div>
                                    <div class="asset-picker-panel" hidden>
                                        <div id="asset-options" role="listbox" aria-label="Senarai aset ICT">
                                            @foreach ($assets as $asset)
                                                <button
                                                    class="asset-picker-option"
                                                    id="asset-option-{{ $loop->index }}"
                                                    type="button"
                                                    role="option"
                                                    aria-selected="false"
                                                    data-asset-value="{{ $asset->asset_ID }}"
                                                >
                                                    <span class="asset-picker-code">{{ $asset->asset_ID }}</span>
                                                    <span class="asset-picker-name">{{ $asset->asset_name }}</span>
                                                </button>
                                            @endforeach
                                        </div>
                                        <p class="asset-picker-empty" role="status" hidden>Tiada aset sepadan dengan carian.</p>
                                    </div>
                                    <p class="asset-picker-selection" data-asset-selection aria-live="polite" hidden></p>
                                </div>
                                @error('asset_ID')
                                    <span id="assetIdError" class="public-mobile-field-error public-mobile-only">{{ $message }}</span>
                                @enderror
                            </div>
                        </div>
                    </fieldset>

                    <div class="d-flex flex-column flex-md-row justify-content-center align-items-center gap-2 mt-3">
                        <button
                            class="butanghantar btn btn-primary"
                            type="submit"
                            data-public-submit-loading
                            data-loading-text="Sedang menghantar..."
                            aria-busy="false"
                        >
                            <span class="spinner-border spinner-border-sm me-2 d-none" data-submit-spinner aria-hidden="true"></span>
                            <span data-submit-label><b>Hantar</b></span>
                        </button>
                        <a href="{{ route('mainpage') }}" class="kembali btn btn-primary"><b>Kembali Ke Halaman Utama</b></a>
                    </div>
                </form>
            </div>
        </main>

        @include('partials.public-footer')
    </div>
</body>
</html>
