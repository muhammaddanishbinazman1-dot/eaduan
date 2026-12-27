// Peraturan medan dan status bagi aduan dalam borang penyelenggaraan aset.

export function kawalPenyelenggaraan(
    categoryInput,
    maintenanceFields,
    maintenanceDate,
    maintenanceCost,
    maintenanceRecord = null
) {
    function kemasKiniPenyelenggaraan() {
        const isLicense = categoryInput.value === 'license';
        const noMaintenanceRecords = maintenanceRecord
            && maintenanceRecord.options.length <= 1;

        maintenanceFields.hidden = isLicense;
        maintenanceDate.disabled = isLicense || noMaintenanceRecords;
        maintenanceCost.disabled = isLicense || noMaintenanceRecords;

        if (maintenanceRecord) {
            maintenanceRecord.disabled = isLicense || noMaintenanceRecords;
        }
    }

    categoryInput.addEventListener('change', kemasKiniPenyelenggaraan);

    return kemasKiniPenyelenggaraan;
}

export function statusAsetDaripadaStatusAduan(maintenanceStatus) {
    return {
        'Baru': 'Bermasalah',
        'Akan dijadualkan': 'Bermasalah',
        'Dalam Proses Penyelenggaraan': 'Dalam Penyelenggaraan',
        'Dalam Proses Gantian': 'Dalam Gantian',
        'Selesai': 'Selesai',
        'Dilupuskan': 'Dilupuskan',
    }[maintenanceStatus || 'Baru'] || 'Bermasalah';
}

// Tetapkan medan wajib berdasarkan mod dan status semasa.
export function syncMaintenanceRequirements({
    editAssetCategory,
    editHardwareStatus,
    editAssetStatus,
    editMaintenanceMode,
    editSelectedComplaintStatus,
    editMaintenanceRecord,
    editMaintenanceDate,
    editMaintenanceCost,
    editEstimatedMaintenanceCost,
    editMaintenanceReview,
}) {
    const status = editAssetCategory.value === 'network'
        ? editHardwareStatus.value
        : editAssetStatus.value;
    const maintenanceStatus = editMaintenanceMode
        ? editSelectedComplaintStatus.value
        : status === 'Dalam Penyelenggaraan'
            ? 'Dalam Proses Penyelenggaraan'
            : status;
    const perluPilihAduan = [
        'Bermasalah',
        'Dalam Penyelenggaraan',
        'Dalam Gantian',
        'Selesai',
    ].includes(status);
    const perluButiranPenyelenggaraan = [ 'Dalam Penyelenggaraan', 'Selesai', ].includes(status);
    const adaRekodDipilih = editMaintenanceRecord.value !== '';
    const adaTarikh = editMaintenanceDate.value !== '';
    const adaKos = editMaintenanceCost.value !== '';
    const perluPilihRekodAduan = [
        'Dilupuskan',
        'Bermasalah',
        'Dalam Penyelenggaraan',
        'Dalam Gantian',
        'Selesai',
    ].includes(status) && !editMaintenanceRecord.disabled;

    editMaintenanceRecord.required = editMaintenanceMode && (
        perluPilihRekodAduan
        || (adaRekodDipilih && !perluPilihAduan)
        || adaTarikh
        || adaKos
    );

    editMaintenanceDate.required = editMaintenanceMode && (
        perluButiranPenyelenggaraan
        || (adaRekodDipilih && !perluPilihAduan)
        || adaKos
    );

    editMaintenanceCost.required = editMaintenanceMode && (
        maintenanceStatus === 'Selesai'
            || (
                maintenanceStatus !== 'Dalam Proses Penyelenggaraan'
                && (
                    perluButiranPenyelenggaraan
                    || (adaRekodDipilih && !perluPilihAduan)
                    || adaTarikh
                )
            )
    );
    editEstimatedMaintenanceCost.required = editMaintenanceMode
        && adaRekodDipilih
        && [
            'Dalam Proses Penyelenggaraan',
            'Selesai',
        ].includes(maintenanceStatus);
    editMaintenanceReview.required = editMaintenanceMode
        && adaRekodDipilih
        && maintenanceStatus === 'Selesai';
}

// Paparkan hanya perubahan status yang tersedia untuk aduan semasa.
export function syncComplaintStatusOptions(editSelectedComplaintStatus, statusSemasa) {
    const statusSeterusnya = {
        'Baru': ['Akan dijadualkan', 'Dalam Proses Penyelenggaraan'],
        'Akan dijadualkan': ['Dalam Proses Penyelenggaraan', 'Selesai'],
        'Dalam Proses Penyelenggaraan': ['Dalam Proses Gantian', 'Selesai'],
        'Dalam Proses Gantian': ['Selesai'],
        'Selesai': [],
        'Dilupuskan': [],
    }[statusSemasa] || [];
    const statusTersedia = new Set(
        [statusSemasa, ...statusSeterusnya]
            .filter(function (status) {
                return status !== 'Dilupuskan';
            })
    );

    Array.from(editSelectedComplaintStatus.options).forEach(function (option) {
        const statusTidakTersedia = !statusTersedia.has(option.value);
        option.hidden = statusTidakTersedia;
        option.disabled = statusTidakTersedia;
    });
}

// Gunakan label penyelenggaraan bagi aduan dan pulihkan label asal untuk aset umum.
export function syncComplaintStatusLabels(editAssetCategory, editAssetStatus, editHardwareStatus, maintenanceStatus, hasSelectedComplaint) {
    [editAssetStatus, editHardwareStatus].forEach(function (statusSelect) {
        Array.from(statusSelect.options).forEach(function (option) {
            if (!option.dataset.assetStatusLabel) {
                option.dataset.assetStatusLabel = option.textContent;
            }

            option.textContent = option.dataset.assetStatusLabel;
        });
    });

    if (!hasSelectedComplaint) {
        return;
    }

    const statusSelect = editAssetCategory.value === 'network'
        ? editHardwareStatus
        : editAssetStatus;
    const selectedAssetStatus = statusAsetDaripadaStatusAduan(maintenanceStatus);
    const complaintStatusLabels = {
        Bermasalah: selectedAssetStatus === 'Bermasalah'
            ? maintenanceStatus
            : 'Bermasalah',
        'Dalam Penyelenggaraan': 'Dalam Proses Penyelenggaraan',
        'Dalam Gantian': 'Dalam Proses Gantian',
        Selesai: 'Selesai',
        Dilupuskan: 'Dilupuskan',
    };

    Array.from(statusSelect.options).forEach(function (option) {
        if (complaintStatusLabels[option.value]) {
            option.textContent = complaintStatusLabels[option.value];
        }
    });
}

// Hadkan pilihan status mengikut mod umum atau aduan yang dipilih.
export function syncMaintenanceStatusOptions(editAssetStatus, editHardwareStatus, complaintFilter, recordCount, statusSemasa) {
    const statusPerluAduan = ['Bermasalah', 'Dalam Gantian', 'Selesai'];

    [editAssetStatus, editHardwareStatus].forEach(function (statusSelect) {
        Array.from(statusSelect.options).forEach(function (option) {
            const perluSembunyi = complaintFilter === 'all'
                ? option.value !== 'Dilupuskan'
                : recordCount === 0
                    && statusPerluAduan.includes(option.value)
                    && option.value !== statusSemasa;

            option.hidden = perluSembunyi;
        });
    });
}
