{{-- Guna struktur dialog Kemaskini Aset untuk memastikan susunan medan dan tindakan konsisten. --}}
<dialog id="assetDisposalDialog" class="staff-dialog asset-edit-dialog" aria-labelledby="assetDisposalTitle">
    <form class="asset-edit-form" method="POST" action="{{ route('asset.disposal.store', ['assetId' => $asset->asset_ID]) }}" data-preserve-asset-position>
        @csrf
        <h2 id="assetDisposalTitle">Maklumat Pelupusan</h2>

        <div class="asset-edit-grid">
            {{-- Maklumat audit dibaca daripada sistem dan tarikh ditetapkan semasa menyimpan. --}}
            <div class="asset-edit-field">
                <label for="disposalAssetId">Kod aset</label>
                <input id="disposalAssetId" type="text" value="{{ $asset->asset_ID }}" readonly>
            </div>
            <div class="asset-edit-field">
                <label for="disposalAssetName">Nama aset</label>
                <input id="disposalAssetName" type="text" value="{{ $asset->asset_name }}" readonly>
            </div>
            <div class="asset-edit-field">
                <label for="disposalAssetCategory">Kategori aset</label>
                <input id="disposalAssetCategory" type="text" value="{{ $categoryName }}" readonly>
            </div>
            <div class="asset-edit-field">
                <label for="disposalAssetStatus">Status semasa</label>
                <input id="disposalAssetStatus" type="text" value="{{ $asset->asset_status ?? 'Belum direkodkan' }}" readonly>
            </div>
            <div class="asset-edit-field">
                <label for="disposalStaffName">Direkodkan oleh</label>
                <input id="disposalStaffName" type="text" value="{{ $staffName }}" readonly>
            </div>
            <div class="asset-edit-field">
                <label for="disposalRecordedAt">Tarikh direkodkan</label>
                <input id="disposalRecordedAt" type="text" value="Diisi semasa pelupusan disimpan" readonly>
            </div>
            <div class="asset-edit-field asset-edit-field-wide">
                <label for="disposalReason">Sebab pelupusan</label>
                <textarea id="disposalReason" name="disposal_reason" rows="5" maxlength="1000" @error('disposal_reason') aria-describedby="disposalReasonError" aria-invalid="true" @enderror required>{{ old('disposal_reason') }}</textarea>
                @error('disposal_reason')
                    <span id="disposalReasonError" class="asset-error" role="alert">{{ $message }}</span>
                @enderror
            </div>
        </div>

        <div class="staff-dialog-actions asset-edit-actions">
            <button type="button" class="urus-btn" data-close-dialog="assetDisposalDialog">Batal</button>
            <button class="urus-btn" type="submit">Simpan Pelupusan</button>
        </div>
    </form>
</dialog>
