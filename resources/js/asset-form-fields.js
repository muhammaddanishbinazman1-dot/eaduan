// Kawal medan kategori, perkakasan dan lesen yang dikongsi oleh borang Aset.

export function kawalJenisAset(categoryInput, typeField, typeInput) {
    function kemasKiniJenisAset() {
        // Main merujuk kepada Hardware_Accessories.
        const isMain = categoryInput.value === 'Hardware_Accessories';

        typeField.hidden = !isMain;
        typeInput.disabled = !isMain;
        typeInput.required = isMain;

        if (!isMain) {
            typeInput.value = '';
        }
    }

    categoryInput.addEventListener('change', kemasKiniJenisAset);

    return kemasKiniJenisAset;
}

export function kawalStatusPerkakasan(
    categoryInput,
    assetStatusField,
    assetStatusInput,
    hardwareStatusField,
    hardwareTypeInput,
    hardwareStatusInput,
    hardwareIpInput
) {
    function kemasKiniStatusPerkakasan() {
        const isNetwork = categoryInput.value === 'network';
        const isLicense = categoryInput.value === 'license';

        assetStatusField.hidden = isNetwork;
        assetStatusInput.disabled = isNetwork || isLicense;
        assetStatusInput.required = !isNetwork && !isLicense;
        hardwareStatusField.hidden = !isNetwork;
        hardwareTypeInput.disabled = !isNetwork;
        hardwareTypeInput.required = isNetwork;
        hardwareStatusInput.disabled = !isNetwork;
        hardwareStatusInput.required = isNetwork;
        hardwareIpInput.disabled = !isNetwork;
    }

    categoryInput.addEventListener('change', kemasKiniStatusPerkakasan);

    return kemasKiniStatusPerkakasan;
}

// Borang tambah dan kemas kini menggunakan peraturan medan pelayan yang sama.
export function kawalMedanPelayan(isServer, fields, os, performance) {
    fields.hidden = !isServer;
    os.disabled = !isServer;
    os.required = isServer;
    performance.disabled = !isServer;
    performance.required = isServer;
}

export function kawalLesen(
    categoryInput,
    statusField,
    statusInput,
    licenseFields,
    expirationInput,
    installationInput,
    amountInput,
    statusPreview,
    requireExpiration = true
) {
    function kemasKiniLesen() {
        const isLicense = categoryInput.value === 'license';

        statusField.hidden = isLicense;
        licenseFields.hidden = !isLicense;
        expirationInput.disabled = !isLicense;
        expirationInput.required = isLicense && requireExpiration;
        installationInput.disabled = !isLicense;

        if (amountInput) {
            amountInput.disabled = !isLicense;
            amountInput.required = isLicense;
        }

        if (!isLicense) {
            statusPreview.textContent = 'Pilih tarikh luput';
            return;
        }

        if (!expirationInput.value) {
            statusPreview.textContent = 'Pilih tarikh luput';
            return;
        }

        const today = new Date();
        const localToday = [
            today.getFullYear(),
            String(today.getMonth() + 1).padStart(2, '0'),
            String(today.getDate()).padStart(2, '0')
        ].join('-');

        statusPreview.textContent = expirationInput.value < localToday
            ? 'Tamat Tempoh'
            : 'Aktif';
    }

    categoryInput.addEventListener('change', kemasKiniLesen);
    expirationInput.addEventListener('input', kemasKiniLesen);

    return kemasKiniLesen;
}

// Kekalkan unit rekod lama sehingga staf memilih unit baharu.
export function setEditAssetSubUnit(select, storedUnit) {
    select.querySelector('[data-stored-unit]')?.remove();

    // Kekalkan unit rekod lama jika pilihan itu belum dimasukkan dalam konfigurasi.
    if (storedUnit && !Array.from(select.options).some((option) => option.value === storedUnit)) {
        const option = new Option(storedUnit, storedUnit);
        option.dataset.storedUnit = '';
        select.add(option);
    }

    select.value = storedUnit;
}
