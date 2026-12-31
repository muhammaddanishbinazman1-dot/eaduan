{{-- Guna struktur dialog Kemaskini Aset untuk memastikan susunan medan dan tindakan konsisten. --}}
<dialog id="assetDisposalDialog" class="staff-dialog asset-edit-dialog" aria-labelledby="assetDisposalTitle">
    <form class="asset-edit-form" method="POST" action="{{ route('asset.disposal.store', ['assetId' => $asset->asset_ID]) }}" data-preserve-asset-position>
        @csrf
        <h2 id="assetDisposalTitle">Maklumat Pelupusan</h2>

        <div class="asset-edit-grid">
            {{-- Paparkan maklumat rujukan sebagai teks yang boleh disalin. --}}
            <dl class="asset-edit-field asset-reference-field">
                <dt>Kod aset</dt>
                <dd>{{ $asset->asset_ID }}</dd>
            </dl>
            <dl class="asset-edit-field asset-reference-field">
                <dt>Nama aset</dt>
                <dd>{{ $asset->asset_name }}</dd>
            </dl>
            <dl class="asset-edit-field asset-reference-field">
                <dt>Kategori aset</dt>
                <dd>{{ $categoryName }}</dd>
            </dl>
            <dl class="asset-edit-field asset-reference-field">
                <dt>Status semasa</dt>
                <dd>{{ $asset->asset_status ?? 'Belum direkodkan' }}</dd>
            </dl>
            <dl class="asset-edit-field asset-reference-field">
                <dt>Direkodkan oleh</dt>
                <dd>{{ $staffName }}</dd>
            </dl>
            <dl class="asset-edit-field asset-reference-field">
                <dt>Tarikh direkodkan</dt>
                <dd>Diisi semasa pelupusan disimpan</dd>
            </dl>
            <div class="asset-edit-field asset-edit-field-wide">
                <label for="disposalReason">Sebab pelupusan</label>
                <textarea id="disposalReason" name="disposal_reason" rows="5" maxlength="1000" @error('disposal_reason') aria-describedby="disposalReasonError" aria-invalid="true" @enderror required>{{ old('disposal_reason') }}</textarea>
                @error('disposal_reason')
                    <span id="disposalReasonError" class="asset-error" role="alert">{{ $message }}</span>
                @enderror
            </div>
        </div>

        <div class="staff-dialog-actions asset-edit-actions">
            <button type="button" class="urus-btn action-cancel" data-close-dialog="assetDisposalDialog">Batal</button>
            @include('asset.submit-button', ['label' => 'Simpan Pelupusan', 'extraClass' => 'action-save'])
        </div>
    </form>
</dialog>
