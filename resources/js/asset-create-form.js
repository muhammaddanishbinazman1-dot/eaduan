// Tetapkan medan dan pulihkan borang Tambah Aset apabila validasi gagal.

import { kawalJenisAset, kawalLesen, kawalMedanPelayan, kawalStatusPerkakasan } from './asset-form-fields.js';

export function initAssetCreateForm(formSource) {
    const assetCreateDialog = document.getElementById('assetCreateDialog');
    if (!assetCreateDialog) {
        return;
    }

    const assetCategoryInput = document.getElementById('asset_category');
    const assetServerFields = document.getElementById('assetServerFields');
    const assetServerOs = document.getElementById('server_OS');
    const assetServerPerformance = document.getElementById('server_performance');

    function kemasKiniMedanServerTambah() {
        kawalMedanPelayan(assetCategoryInput.value === 'server', assetServerFields, assetServerOs, assetServerPerformance);
    }

    assetCategoryInput.addEventListener('change', kemasKiniMedanServerTambah);
    kemasKiniMedanServerTambah();

    const assetDateReceivedField = document.getElementById('assetDateReceivedField');
    const assetDateReceivedInput = document.getElementById('date_received');
    const assetTypeField = document.getElementById('assetTypeField');
    const assetTypeInput = document.getElementById('asset_type');
    const assetBrandField = document.getElementById('assetBrandField');
    const assetBrandInput = document.getElementById('brand');
    const assetBrandMark = document.getElementById('brandRequiredMark');

    function kemasKiniJenamaTambah() {
        const tiadaJenama = ['license', 'server'].includes(assetCategoryInput.value);
        const wajibJenama = assetCategoryInput.value === 'Hardware_Accessories';

        assetBrandField.hidden = tiadaJenama;
        assetBrandInput.disabled = tiadaJenama;
        assetBrandInput.required = wajibJenama;
        assetBrandMark.hidden = !wajibJenama;
    }

    assetCategoryInput.addEventListener('change', kemasKiniJenamaTambah);
    kemasKiniJenamaTambah();

    function kemasKiniTarikhDiterimaTambah() {
        const isLicense = assetCategoryInput.value === 'license';

        assetDateReceivedField.hidden = isLicense;
        assetDateReceivedInput.disabled = isLicense;
        assetDateReceivedInput.required = !isLicense;
        document.getElementById('tarikh_pasang').required = isLicense;
    }

    assetCategoryInput.addEventListener('change', kemasKiniTarikhDiterimaTambah);
    kemasKiniTarikhDiterimaTambah();

    const kemasKiniStatusPerkakasanTambah = kawalStatusPerkakasan(
        assetCategoryInput,
        document.getElementById('assetStandardStatusField'),
        document.getElementById('asset_status'),
        document.getElementById('assetNetworkStatusField'),
        document.getElementById('hardware_type'),
        document.getElementById('hardware_status'),
        document.getElementById('ip_address')
    );

    if (assetCategoryInput && assetTypeField && assetTypeInput) {
        kawalJenisAset(assetCategoryInput, assetTypeField, assetTypeInput)();
    }
    kemasKiniStatusPerkakasanTambah();

    const kemasKiniLesenTambah = kawalLesen(
        assetCategoryInput,
        document.getElementById('assetStatusField'),
        document.getElementById('asset_status'),
        document.getElementById('assetLicenseFields'),
        document.getElementById('expiration_date'),
        document.getElementById('tarikh_pasang'),
        document.getElementById('amount_paid'),
        document.getElementById('licenseStatusPreview')
    );
    kemasKiniLesenTambah();

    if (formSource === 'asset_create') {
        assetCreateDialog.showModal();
    }
}
