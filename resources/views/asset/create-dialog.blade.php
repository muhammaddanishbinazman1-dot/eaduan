    {{-- Borang untuk mendaftar aset baharu. --}}
    <dialog
        id="assetCreateDialog"
        class="staff-dialog asset-create-dialog"
        aria-labelledby="assetCreateDialogTitle"
    >
        <form class="asset-create-form" method="POST" action="{{ route('asset.store') }}">
            @csrf
            <input type="hidden" name="form_source" value="asset_create">

            <h2 id="assetCreateDialogTitle" class="asset-create-heading">Daftar Aset Baharu</h2>

            <div class="asset-create-field">
                <label for="asset_ID">Kod aset <span class="asterisk-color" aria-hidden="true">*</span></label>
                <input
                    id="asset_ID"
                    name="asset_ID"
                    value="{{ old('asset_ID') }}"
                    maxlength="40"
                    required
                >
                @error('asset_ID')
                    <span class="asset-error">{{ $message }}</span>
                @enderror
            </div>

            <div class="asset-create-field">
                <label for="asset_name">Nama aset <span class="asterisk-color" aria-hidden="true">*</span></label>
                <input
                    id="asset_name"
                    name="asset_name"
                    value="{{ old('asset_name') }}"
                    maxlength="100"
                    required
                >
                @error('asset_name')
                    <span class="asset-error">{{ $message }}</span>
                @enderror
            </div>

            <div class="asset-create-field">
                <label for="asset_owner">Nama Pemilik aset: <span class="asterisk-color" aria-hidden="true">*</span></label>
                <input id="asset_owner" name="asset_owner" value="{{ old('asset_owner') }}" maxlength="100" required>
                @error('asset_owner')
                    <span class="asset-error">{{ $message }}</span>
                @enderror
            </div>

            <div class="asset-create-field">
                <label for="asset_sub_unit">Unit Bahagian: <span class="asterisk-color" aria-hidden="true">*</span></label>
                <select id="asset_sub_unit" name="asset_sub_unit" required>
                    @include('asset.unit-options', ['selectedUnit' => old('asset_sub_unit')])
                </select>
                @error('asset_sub_unit')
                    <span class="asset-error">{{ $message }}</span>
                @enderror
            </div>

            <div class="asset-create-field">
                <label for="asset_category">Kategori aset:</label>
                <select id="asset_category" name="asset_category" required data-desktop-picker>
                    <option value="Hardware_Accessories" @selected(old('asset_category', 'Hardware_Accessories') === 'Hardware_Accessories')>
                        Lain-lain[Perkakasan dan Aksesori]
                    </option>
                    <option value="network" @selected(old('asset_category') === 'network')>
                        Rangkaian
                    </option>
                    <option value="server" @selected(old('asset_category') === 'server')>
                        Pelayan
                    </option>
                    <option value="license" @selected(old('asset_category') === 'license')>
                        Lesen Perisian
                    </option>
                </select>
                @error('asset_category')
                    <span class="asset-error">{{ $message }}</span>
                @enderror
            </div>

            <div id="assetTypeField" class="asset-create-field" @if (old('asset_category', 'Hardware_Accessories') !== 'Hardware_Accessories') hidden @endif>
                <label for="asset_type">Jenis Perkakasan dan Aksesori: <span class="asterisk-color" aria-hidden="true">*</span></label>
                <input
                    id="asset_type"
                    name="asset_type"
                    value="{{ old('asset_type') }}"
                    maxlength="50"
                    placeholder="contoh: Komputer, Papan Kekunci, Tetikus"
                    @if (old('asset_category', 'Hardware_Accessories') === 'Hardware_Accessories') required @else disabled @endif
                >
                @error('asset_type')
                    <span class="asset-error">{{ $message }}</span>
                @enderror
            </div>

            <div id="assetBrandField" class="asset-create-field" @if (old('asset_category') === 'license') hidden @endif>
                <label for="brand">Jenama:
                    <span id="brandRequiredMark" class="asterisk-color" aria-hidden="true" @if (old('asset_category', 'Hardware_Accessories') !== 'Hardware_Accessories') hidden @endif>*</span>
                </label>
                <input
                    id="brand"
                    name="brand"
                    value="{{ old('brand') }}"
                    maxlength="50"
                    @if (old('asset_category', 'Hardware_Accessories') === 'Hardware_Accessories') required @endif
                    @if (old('asset_category') === 'license') disabled @endif
                >
                @error('brand')
                    <span class="asset-error">{{ $message }}</span>
                @enderror
            </div>

            <div class="asset-create-field">
                <label for="asset_cost">Kos (RM): <span class="asterisk-color" aria-hidden="true">*</span></label>
                <input
                    id="asset_cost"
                    name="asset_cost"
                    type="number"
                    min="0"
                    step="0.01"
                    value="{{ old('asset_cost') }}"
                    required
                >
                @error('asset_cost')
                    <span class="asset-error">{{ $message }}</span>
                @enderror
            </div>

            <div id="assetStatusField" class="asset-create-field asset-create-field-wide" @if (old('asset_category') === 'license') hidden @endif>
                <div id="assetStandardStatusField" class="asset-create-field">
                    <label for="asset_status">Status aset:</label>
                    <select id="asset_status" name="asset_status" required data-desktop-picker>
                        @foreach ($newAssetStatuses as $status)
                            <option value="{{ $status }}" @selected(old('asset_status', 'Baik') === $status)>
                                {{ $status }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div id="assetNetworkStatusField" class="asset-create-grid" hidden>
                    <div class="asset-create-field">
                        <label for="hardware_type">Jenis perkakasan: <span class="asterisk-color" aria-hidden="true">*</span></label>
                        <input
                            id="hardware_type"
                            name="hardware_type"
                            type="text"
                            maxlength="100"
                            value="{{ old('hardware_type') }}"
                            placeholder="Masukkan jenis perkakasan rangkaian"
                            disabled
                        >
                        @error('hardware_type')
                            <span class="asset-error">{{ $message }}</span>
                        @enderror
                    </div>
                    <div class="asset-create-field">
                        <label for="ip_address">Alamat IP (jika berkaitan)</label>
                        <input id="ip_address" name="ip_address" type="text" maxlength="45" value="{{ old('ip_address') }}" disabled>
                        @error('ip_address')
                            <span class="asset-error">{{ $message }}</span>
                        @enderror
                    </div>
                    <div class="asset-create-field">
                        <label for="hardware_status">Status perkakasan</label>
                        <select id="hardware_status" name="hardware_status" disabled data-desktop-picker>
                            @foreach ($networkHardwareStatuses as $status)
                                <option value="{{ $status }}" @selected(old('hardware_status', 'Baik') === $status)>
                                    {{ $status }}
                                </option>
                            @endforeach
                        </select>
                        @error('hardware_status')
                            <span class="asset-error">{{ $message }}</span>
                        @enderror
                    </div>
                </div>
            </div>

            <div id="assetLicenseFields" class="asset-create-grid asset-create-field-wide" @if (old('asset_category') !== 'license') hidden @endif>
                <div class="asset-create-field">
                    <label for="expiration_date">Tarikh luput lesen: <span class="asterisk-color" aria-hidden="true">*</span></label>
                    <input
                        id="expiration_date"
                        name="expiration_date"
                        type="date"
                        value="{{ old('expiration_date') }}"
                        @if (old('asset_category') === 'license') required @endif
                    >
                    @error('expiration_date')
                        <span class="asset-error">{{ $message }}</span>
                    @enderror
                </div>

                <div class="asset-create-field">
                    <label for="tarikh_pasang">Tarikh dilanggan: <span class="asterisk-color" aria-hidden="true">*</span></label>
                    <input
                        id="tarikh_pasang"
                        name="tarikh_pasang"
                        type="date"
                        value="{{ old('tarikh_pasang') }}"
                        @if (old('asset_category') === 'license') required @else disabled @endif
                    >
                    @error('tarikh_pasang')
                        <span class="asset-error">{{ $message }}</span>
                    @enderror
                </div>

                <div class="asset-create-field">
                    <label for="amount_paid">Bayaran awal sebenar (RM): <span class="asterisk-color" aria-hidden="true">*</span></label>
                    <input
                        id="amount_paid"
                        name="amount_paid"
                        type="number"
                        min="0"
                        max="99999999.99"
                        step="0.01"
                        value="{{ old('amount_paid') }}"
                        @if (old('asset_category') === 'license') required @else disabled @endif
                    >
                    @error('amount_paid')
                        <span class="asset-error">{{ $message }}</span>
                    @enderror
                </div>

                <p class="asset-create-field-wide">Status lesen: <strong id="licenseStatusPreview">Pilih tarikh luput</strong></p>
            </div>

            <div id="assetDateReceivedField" class="asset-create-field" @if (old('asset_category') === 'license') hidden @endif>
                <label for="date_received">Tarikh perolehan: <span class="asterisk-color" aria-hidden="true">*</span></label>
                <input
                    id="date_received"
                    name="date_received"
                    type="date"
                    value="{{ old('date_received') }}"
                    @if (old('asset_category') === 'license') disabled @else required @endif
                >
                @error('date_received')
                    <span class="asset-error">{{ $message }}</span>
                @enderror
            </div>

            <div id="assetServerFields" class="asset-create-grid asset-create-field-wide" @if (old('asset_category') !== 'server') hidden @endif>
                <div class="asset-create-field">
                    <label for="server_OS">OS Pelayan: <span class="asterisk-color" aria-hidden="true">*</span></label>
                    <input
                        id="server_OS"
                        name="server_OS"
                        type="text"
                        maxlength="50"
                        value="{{ old('server_OS') }}"
                        @if (old('asset_category') !== 'server') disabled @else required @endif
                    >
                    @error('server_OS')
                        <span class="asset-error">{{ $message }}</span>
                    @enderror
                </div>
                <div class="asset-create-field">
                    <label for="server_performance">Prestasi Pelayan: <span class="asterisk-color" aria-hidden="true">*</span></label>
                    <select
                        data-desktop-picker
                        id="server_performance"
                        name="server_performance"
                        @if (old('asset_category') !== 'server') disabled @else required @endif>
                        <option value="">Pilih prestasi semasa OS</option>
                        @foreach (['Baik', 'Sederhana', 'Kritikal'] as $performance)
                            <option value="{{ $performance }}" @selected(old('server_performance') === $performance)>
                                {{ $performance }}
                            </option>
                        @endforeach
                    </select>
                    @error('server_performance')
                        <span class="asset-error">{{ $message }}</span>
                    @enderror
                </div>
            </div>

            <div class="staff-dialog-actions asset-create-actions">
                <button
                    type="button"
                    class="urus-btn action-cancel"
                    onclick="document.getElementById('assetCreateDialog').close()"
                >
                    Batal
                </button>
                @include('asset.submit-button', ['label' => 'Simpan Aset'])
            </div>
        </form>
    </dialog>
