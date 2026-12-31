        {{-- Kaitkan dialog dengan tajuk yang dikemas kini mengikut mod borang. --}}
        <dialog id="assetEditDialog" class="staff-dialog asset-edit-dialog" aria-labelledby="editAssetFormTitle">
            <form id="assetEditForm" class="asset-edit-form" method="POST" data-preserve-asset-position
                data-disposal-url-template="{{ route('asset.disposal.create', ['assetId' => '__ASSET_ID__']) }}">
                @csrf
                @method('PUT')
                <input id="editComplaintFilter" name="complaint_filter" type="hidden">
                <input id="editAssetVersion" name="asset_version" type="hidden">
                <input id="editPreserveAssetStatus" name="preserve_asset_status" type="hidden" value="1" disabled>

                <input type="hidden" name="return_category" value="{{ $category }}">
                <input type="hidden" name="return_q" value="{{ $search }}">
                <input type="hidden" name="return_status" value="{{ $statusFilter }}">
                <input type="hidden" name="return_page" value="{{ $assets->currentPage() }}">
                <input type="hidden" name="return_sort" value="{{ $listOptions['sort'] ?? '' }}">
                <input type="hidden" name="return_sort_by" value="{{ $listOptions['sort_by'] ?? '' }}">
                <input type="hidden" name="return_per_page" value="{{ $listOptions['per_page'] ?? '' }}">
                <input type="hidden" name="return_year" value="{{ $listOptions['year'] ?? '' }}">
                <h2 id="editAssetFormTitle">Kemaskini Maklumat Aset</h2>

                <input id="editAssetCategory" type="hidden">
                <input id="editAssetCategoryValue" name="asset_category" type="hidden">

                @error('asset_category')
                    <span class="asset-error">{{ $message }}</span>
                @enderror

                <div class="asset-edit-grid">
                    <div id="editGeneralAssetFields" class="asset-edit-grid asset-edit-field-wide">
                    <div class="asset-edit-field">
                        <label for="editAssetId">Kod aset</label>
                        <input id="editAssetId" type="text" readonly>
                    </div>
                    <div class="asset-edit-field">
                        <label id="editAssetNameLabel" for="editAssetName">Nama aset</label>
                        <input id="editAssetName" name="asset_name" type="text" maxlength="100" required>
                    </div>
                    <div class="asset-edit-field">
                        <label for="editAssetOwner">Nama Pemilik aset</label>
                        <input id="editAssetOwner" name="asset_owner" type="text" maxlength="100" required>
                        @error('asset_owner')
                            <span class="asset-error">{{ $message }}</span>
                        @enderror
                    </div>
                    <div class="asset-edit-field">
                        <label for="editAssetSubUnit">Unit Bahagian</label>
                        <select id="editAssetSubUnit" name="asset_sub_unit" required>
                            @include('asset.unit-options')
                        </select>
                        @error('asset_sub_unit')
                            <span class="asset-error">{{ $message }}</span>
                        @enderror
                    </div>
                    <div id="editAssetTypeField" class="asset-edit-field">
                        <label for="editAssetType">Jenis Perkakasan dan Aksesori</label>
                        <input id="editAssetType" name="asset_type" type="text" maxlength="50">
                    </div>
                    <div id="editAssetBrandField" class="asset-edit-field">
                        <label for="editAssetBrand">Jenama</label>
                        <input id="editAssetBrand" name="brand" type="text" maxlength="50">
                    </div>

                    <div id="editAssetServerFields" class="asset-edit-field asset-edit-field-wide" hidden>
                    <label for="editServerOS">Sistem Operasi Pelayan</label>
                    <input
                        id="editServerOS"
                        name="server_OS"
                        type="text"
                        maxlength="50"
                        disabled
                    >
                    @error('server_OS')
                        <span class="asset-error">{{ $message }}</span>
                    @enderror

                    <label for="editServerPerformance">Prestasi Pelayan:</label>
                    <select id="editServerPerformance" name="server_performance" disabled data-desktop-picker>
                        <option value="">Pilih prestasi</option>
                        @foreach (['Baik', 'Sederhana', 'Kritikal'] as $performance)
                            <option value="{{ $performance }}">{{ $performance }}</option>
                        @endforeach
                    </select>
                    @error('server_performance')
                        <span class="asset-error">{{ $message }}</span>
                    @enderror
                    </div>

                    <div id="editAssetCostField" class="asset-edit-field">
                        <label id="editAssetCostLabel" for="editAssetCost">Kos aset (RM)</label>
                        <input id="editAssetCost" name="asset_cost" type="number" min="0" max="99999999.99" step="0.01" required>
                    </div>

                    <div id="editAssetStatusField" class="asset-edit-field asset-edit-field-wide">
                    <div id="editAssetStandardStatusField">
                        <label for="editAssetStatus">Status aset</label>
                        <select id="editAssetStatus" name="asset_status" required data-desktop-picker>
                            @foreach ($assetStatuses as $status)
                                <option value="{{ $status }}">{{ $status }}</option>
                            @endforeach
                        </select>
                        <input id="editLockedAssetStatus" type="hidden" disabled>
                        <input id="editAssetStatusLegacy" name="asset_status" type="hidden" disabled>
                        <p id="editAssetStatusNotice" class="asset-error" hidden></p>
                        @error('asset_status')
                            <span class="asset-error">{{ $message }}</span>
                        @enderror
                    </div>
                    <div id="editNetworkStatusField" hidden>
                        <label for="editHardwareType">Jenis perkakasan</label>
                        <input
                            id="editHardwareType"
                            name="hardware_type"
                            type="text"
                            maxlength="100"
                            placeholder="Masukkan jenis perkakasan"
                            disabled
                        >
                        <label for="editIpAddress">Alamat IP (jika berkaitan)</label>
                        <input id="editIpAddress" name="ip_address" type="text" maxlength="45" disabled>
                        @error('ip_address') <span class="asset-error">{{ $message }}</span> @enderror
                        <div id="editHardwareStatusControlField">
                            <label for="editHardwareStatus">Status perkakasan</label>
                            <select id="editHardwareStatus" name="hardware_status" disabled data-desktop-picker>
                                @foreach ($assetStatuses as $status)
                                    <option value="{{ $status }}">{{ $status }}</option>
                                @endforeach
                            </select>
                            <input id="editLockedHardwareStatus" type="hidden" disabled>
                            @error('hardware_status')
                                <span class="asset-error">{{ $message }}</span>
                            @enderror
                        </div>
                    </div>
                    </div>
                    <div id="editAssetLicenseFields" class="asset-edit-field asset-edit-field-wide" hidden>
                    <div id="editInitialLicensePaymentField" hidden>
                        <label for="editInitialAmountPaid">Bayaran awal sebenar (RM)</label>
                        <input
                            id="editInitialAmountPaid"
                            name="amount_paid"
                            type="number"
                            min="0"
                            max="99999999.99"
                            step="0.01"
                            disabled
                        >
                        @error('amount_paid')
                            <span class="asset-error">{{ $message }}</span>
                        @enderror
                    </div>

                    <label for="editTarikhPasang">Tarikh dilanggan</label>
                    <input id="editTarikhPasang" name="tarikh_pasang" type="date">
                    @error('tarikh_pasang')
                        <span class="asset-error">{{ $message }}</span>
                    @enderror

                    <label for="editExpirationDate">Tarikh luput lesen</label>
                    <input id="editExpirationDate" type="date" readonly>
                    @error('expiration_date')
                        <span class="asset-error">{{ $message }}</span>
                    @enderror
                    <p id="editExpirationDateHint">Gunakan butang Pembaharuan Lesen untuk mengubah tarikh luput dan merekod bayaran.</p>

                    <p>Status lesen: <strong id="editLicenseStatusPreview">Pilih tarikh luput</strong></p>
                    </div>

                    <div id="editDateReceivedField" class="asset-edit-field">
                        <label for="editDateReceived">Tarikh perolehan</label>
                        <input id="editDateReceived" type="date" required>
                    </div>
                    </div>

                    <div id="editAssetMaintenanceFields" class="asset-edit-field asset-edit-field-wide">
                    <p id="editMaintenanceHint">Pilih kod aduan untuk mengemas kini tarikh dan kos penyelenggaraan.</p>
                    <div id="editMaintenanceRecordField">
                        <label for="editMaintenanceRecord">Kod aduan</label>
                        <select id="editMaintenanceRecord" name="maintenance_record_id" data-desktop-picker>
                            <option value="">Pilih kod aduan aset untuk kemaskini maklumat tertentu.</option>
                        </select>
                        @error('maintenance_record_id')
                            <span class="asset-error">{{ $message }}</span>
                        @enderror
                    </div>
                    <p id="editSelectedComplaintCode" class="asset-edit-complaint-code" hidden></p>

                    <div id="editSelectedComplaintStatusField" class="asset-edit-maintenance-status" hidden>
                        <label for="editSelectedComplaintStatus">Status aduan</label>
                        <select id="editSelectedComplaintStatus" name="maintenance_status" disabled data-desktop-picker>
                            @foreach (['Baru', 'Akan dijadualkan', 'Dalam Proses Penyelenggaraan', 'Dalam Proses Gantian', 'Selesai'] as $status)
                                <option value="{{ $status }}">{{ $status }}</option>
                            @endforeach
                        </select>
                        @error('maintenance_status')
                            <span class="asset-error">{{ $message }}</span>
                        @enderror
                        @error('asset_status')
                            <span class="asset-error">{{ $message }}</span>
                        @enderror
                        @error('hardware_status')
                            <span class="asset-error">{{ $message }}</span>
                        @enderror
                        <input id="editComplaintAssetStatus" name="asset_status" type="hidden" disabled>
                        <input id="editComplaintHardwareStatus" name="hardware_status" type="hidden" disabled>
                        <div id="editScheduledDateField" hidden>
                            <label for="editScheduledDate">Tarikh dijadualkan</label>
                            <input id="editScheduledDate" name="scheduled_date" type="date" disabled>
                            @error('scheduled_date')
                                <span class="asset-error">{{ $message }}</span>
                            @enderror
                        </div>
                    </div>

                    <label for="editMaintenanceDate">Tarikh penyelenggaraan</label>
                    <input id="editMaintenanceDate" name="m_date" type="date">
                    @error('m_date')
                        <span class="asset-error">{{ $message }}</span>
                    @enderror

                    <label for="editMaintenanceCost">Kos penyelenggaraan (RM)</label>
                    <input
                        id="editMaintenanceCost"
                        name="m_cost"
                        type="number"
                        min="0"
                        max="99999999.99"
                        step="0.01"
                    >
                    @error('m_cost')
                        <span class="asset-error">{{ $message }}</span>
                    @enderror

                    <label for="editEstimatedMaintenanceCost">Anggaran kos penyelenggaraan (RM)</label>
                    <input
                        id="editEstimatedMaintenanceCost"
                        name="estimated_m_cost"
                        type="number"
                        min="0"
                        max="99999999.99"
                        step="0.01"
                        disabled
                    >
                    @error('estimated_m_cost')
                        <span class="asset-error">{{ $message }}</span>
                    @enderror
                    </div>

                    <div id="editMaintenanceReviewField" class="asset-edit-field asset-edit-field-wide" hidden>
                    <label for="editMaintenanceReview">Ulasan dan Syor Staf</label>
                    <textarea
                        id="editMaintenanceReview"
                        name="staff_review"
                        rows="6"
                        maxlength="400"
                        class="asset-staff-review-input"
                        disabled></textarea>
                    <small>Maksimum 400 aksara.</small>
                    @error('staff_review')
                        <span class="asset-error">{{ $message }}</span>
                    @enderror
                    </div>

                    </div>
                </div>
                <input id="editDateReceivedValue" name="date_received" type="hidden">
                <input id="maintenanceAssetName" name="asset_name" type="hidden" disabled>
                <input id="maintenanceAssetOwner" name="asset_owner" type="hidden" disabled>
                <input id="maintenanceAssetSubUnit" name="asset_sub_unit" type="hidden" disabled>
                <input id="maintenanceAssetType" name="asset_type" type="hidden" disabled>
                <input id="maintenanceAssetBrand" name="brand" type="hidden" disabled>
                <input id="maintenanceAssetCost" name="asset_cost" type="hidden" disabled>
                <input id="maintenanceAssetStatus" name="asset_status" type="hidden" disabled>
                <input id="maintenanceHardwareStatus" name="hardware_status" type="hidden" disabled>
                <input id="maintenanceHardwareType" name="hardware_type" type="hidden" disabled>
                <input id="maintenanceIpAddress" name="ip_address" type="hidden" disabled>
                <input id="maintenanceServerOS" name="server_OS" type="hidden" disabled>
                <input id="maintenanceServerPerformance" name="server_performance" type="hidden" disabled>

                <div class="staff-dialog-actions asset-edit-actions">
                    <button
                        type="button"
                        class="urus-btn action-cancel"
                        onclick="document.getElementById('assetEditDialog').close()"
                    >
                        Batal
                    </button>
                    @include('asset.submit-button', ['label' => 'Simpan Kemaskini', 'extraClass' => 'action-save'])
                </div>
            </form>
        </dialog>
