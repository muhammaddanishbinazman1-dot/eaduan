// Sediakan medan lesen baharu dan pulihkan borang pembaharuan selepas ralat.

export function syncAssetEditExpiration(category, hasLicenseRecord, expirationInput, hint) {
    const isLicense = category === 'license';
    // Tarikh boleh dihantar melalui borang ini hanya ketika merekod lesen kali pertama.
    const canEnterInitialExpiration = isLicense && !hasLicenseRecord;
    expirationInput.name = canEnterInitialExpiration ? 'expiration_date' : '';
    expirationInput.readOnly = !canEnterInitialExpiration;
    expirationInput.required = canEnterInitialExpiration;
    hint.hidden = !isLicense || canEnterInitialExpiration;
}

export function initAssetLicenseRenewal() {
    const assetLicenseRenewDialog = document.getElementById('assetLicenseRenewDialog');
    const assetLicenseRenewForm = document.getElementById('assetLicenseRenewForm');

    function bukaPembaharuanLesen(button) {
        assetLicenseRenewForm.action = button.dataset.renewUrl.replace(
            '__ASSET_ID__',
            encodeURIComponent(button.dataset.assetId)
        );
        document.getElementById('renewLicenseAssetId').textContent = button.dataset.assetId;
        document.getElementById('renewLicenseAssetIdValue').value =
            button.dataset.assetId;
        document.getElementById('renewLicenseVersion').value = button.dataset.renewalVersion || '';
        document.getElementById('renewExpirationDate').value =
            button.dataset.expirationDate || '';
        document.getElementById('renewAmountPaid').value = '';
        assetLicenseRenewDialog.showModal();
    }

    document.addEventListener('click', function (event) {
        const button = event.target.closest('[data-renew-url]');

        if (button) {
            bukaPembaharuanLesen(button);
        }
    });

    // Pulihkan draf selepas borang kemas kini umum selesai disediakan.
    return function restoreLicenseRenewal(oldInput) {
        if (oldInput.form_source === 'license_renewal') {
            const renewButton = Array.from(
                document.querySelectorAll('[data-renew-url]')
            ).find(function (button) {
                return button.dataset.assetId === oldInput.asset_ID;
            });

            if (renewButton) {
                bukaPembaharuanLesen(renewButton);
                if (renewButton.dataset.renewalVersion === oldInput.license_renewal_version) {
                    document.getElementById('renewExpirationDate').value =
                        oldInput.expiration_date;
                    document.getElementById('renewAmountPaid').value =
                        oldInput.amount_paid;
                }
            }
        }
    };
}
