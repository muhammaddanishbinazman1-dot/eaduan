        {{-- Gunakan tajuk yang kelihatan sebagai nama dialog pembaharuan. --}}
        <dialog id="assetLicenseRenewDialog" class="staff-dialog" aria-labelledby="assetLicenseRenewDialogTitle">
            <form id="assetLicenseRenewForm" method="POST">
                @csrf
                <input type="hidden" name="form_source" value="license_renewal">
                <input type="hidden" name="return_category" value="{{ $category }}">
                <input type="hidden" name="return_q" value="{{ $search }}">
                <input type="hidden" name="return_page" value="{{ $assets->currentPage() }}">
                <input type="hidden" name="return_sort" value="{{ $listOptions['sort'] ?? '' }}">
                <input type="hidden" name="return_sort_by" value="{{ $listOptions['sort_by'] ?? '' }}">
                <input type="hidden" name="return_per_page" value="{{ $listOptions['per_page'] ?? '' }}">
                                <input type="hidden" name="return_year" value="{{ $listOptions['year'] ?? '' }}">
                <h2 id="assetLicenseRenewDialogTitle">Pembaharuan Lesen</h2>
                <dl class="asset-reference-field">
                    <dt>Kod aset</dt>
                    <dd id="renewLicenseAssetId"></dd>
                </dl>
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
                        class="urus-btn action-cancel"
                        onclick="document.getElementById('assetLicenseRenewDialog').close()"
                    >
                        Batal
                    </button>
                    @include('asset.submit-button', ['label' => 'Simpan Pembaharuan', 'extraClass' => 'action-save'])
                </div>
            </form>
        </dialog>
