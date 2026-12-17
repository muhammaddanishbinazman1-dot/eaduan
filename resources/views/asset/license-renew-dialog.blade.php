        {{-- Gunakan tajuk yang kelihatan sebagai nama dialog pembaharuan. --}}
        <dialog id="assetLicenseRenewDialog" class="staff-dialog" aria-labelledby="assetLicenseRenewDialogTitle">
            <form id="assetLicenseRenewForm" method="POST">
                @csrf
                <input type="hidden" name="form_source" value="license_renewal">
                <input type="hidden" name="return_category" value="{{ $category }}">
                <input type="hidden" name="return_q" value="{{ $search }}">
                <input type="hidden" name="return_page" value="{{ $assets->currentPage() }}">
                <input type="hidden" name="return_sort" value="{{ $listOptions['sort'] ?? '' }}">
                <input type="hidden" name="return_per_page" value="{{ $listOptions['per_page'] ?? '' }}">

                <h2 id="assetLicenseRenewDialogTitle">Pembaharuan Lesen</h2>
                <label for="renewLicenseAssetId">Kod aset</label>
                <input id="renewLicenseAssetId" type="text" readonly>
                <input id="renewLicenseAssetIdValue" name="asset_ID" type="hidden">
                <input id="renewLicenseVersion" name="license_renewal_version" type="hidden">

                <label for="renewExpirationDate">Tarikh luput baharu</label>
                <input
                    id="renewExpirationDate"
                    name="expiration_date"
                    type="date"
                    value="{{ old('expiration_date') }}"
                    required
                >
                @error('expiration_date')
                    <span class="asset-error">{{ $message }}</span>
                @enderror

                <label for="renewAmountPaid">Amaun dibayar (RM)</label>
                <input
                    id="renewAmountPaid"
                    name="amount_paid"
                    type="number"
                    min="0"
                    max="99999999.99"
                    step="0.01"
                    value="{{ old('amount_paid') }}"
                    required
                >
                @error('amount_paid')
                    <span class="asset-error">{{ $message }}</span>
                @enderror

                <div class="staff-dialog-actions">
                    <button
                        type="button"
                        class="urus-btn"
                        onclick="document.getElementById('assetLicenseRenewDialog').close()"
                    >
                        Batal
                    </button>
                    <button type="submit" class="urus-btn">Simpan Pembaharuan</button>
                </div>
            </form>
        </dialog>
