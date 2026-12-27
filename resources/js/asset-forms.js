// Urus kemas kini aset dan pembaharuan lesen, termasuk pemulihan draf selepas ralat.

import { readAssetEditValues } from './asset-interactions.js';
import { canEditAssetComplaint } from './asset-edit-dialog.js';
import { kawalJenisAset, kawalLesen, kawalMedanPelayan, kawalStatusPerkakasan, setEditAssetSubUnit } from './asset-form-fields.js';
import { initAssetLicenseRenewal, syncAssetEditExpiration } from './asset-license-form.js';
import {
    kawalPenyelenggaraan, statusAsetDaripadaStatusAduan, syncComplaintStatusLabels, syncComplaintStatusOptions,
    syncMaintenanceRequirements, syncMaintenanceStatusOptions,
} from './asset-maintenance-form.js';

export function initAssetForms({ oldInput, editAssetId }, Swal) {
    const assetEditDialog = document.getElementById('assetEditDialog');
    if (assetEditDialog) {
        const assetEditForm = document.getElementById('assetEditForm');
        const editGeneralAssetFields = document.getElementById('editGeneralAssetFields');
        const editGeneralAssetControls = Array.from(
            editGeneralAssetFields.querySelectorAll('input, select, textarea')
        );
        const editGeneralAssetControlDefaults = new Map(
            editGeneralAssetControls.map(function (control) {
                return [control, control.disabled];
            })
        );
        const maintenanceAssetPayload = [
            ['maintenanceAssetName', 'editAssetName'],
            ['maintenanceAssetOwner', 'editAssetOwner'],
            ['maintenanceAssetSubUnit', 'editAssetSubUnit'],
            ['maintenanceAssetType', 'editAssetType'],
            ['maintenanceAssetBrand', 'editAssetBrand'],
            ['maintenanceAssetCost', 'editAssetCost'],
            ['maintenanceAssetStatus', null],
            ['maintenanceHardwareStatus', null],
            ['maintenanceHardwareType', 'editHardwareType'],
            ['maintenanceIpAddress', 'editIpAddress'],
            ['maintenanceServerOS', 'editServerOS'],
            ['maintenanceServerPerformance', 'editServerPerformance'],
        ];
        let editMaintenanceMode = false;
        let editAssetStatusFallback = '';
        const editAssetCategory = document.getElementById('editAssetCategory');
        const editAssetCategoryValue=document.getElementById('editAssetCategoryValue');
        const editInitialLicensePaymentField = document.getElementById('editInitialLicensePaymentField');
        const editInitialAmountPaid = document.getElementById('editInitialAmountPaid');
        let editHasLicenseRecord = false;
        const editAssetType = document.getElementById('editAssetType');
        const kemasKiniJenisAsetEdit = kawalJenisAset(
            editAssetCategory,
            document.getElementById('editAssetTypeField'),
            editAssetType
        );
        const editHardwareType = document.getElementById('editHardwareType');
        const editHardwareStatus = document.getElementById('editHardwareStatus');
        const editAssetStatus = document.getElementById('editAssetStatus');
        const editLockedAssetStatus = document.getElementById('editLockedAssetStatus');
        const editLockedHardwareStatus = document.getElementById('editLockedHardwareStatus');
        const editSelectedComplaintStatusField =
            document.getElementById('editSelectedComplaintStatusField');
        const editSelectedComplaintStatus =
            document.getElementById('editSelectedComplaintStatus');
        const editComplaintAssetStatus =
            document.getElementById('editComplaintAssetStatus');
        const editComplaintHardwareStatus =
            document.getElementById('editComplaintHardwareStatus');
        const editScheduledDateField = document.getElementById('editScheduledDateField');
        const editScheduledDate = document.getElementById('editScheduledDate');
        const editAssetStandardStatusField =
            document.getElementById('editAssetStandardStatusField');
        const editHardwareStatusControlField =
            document.getElementById('editHardwareStatusControlField');
        const editAssetStatusLegacy = document.getElementById('editAssetStatusLegacy');
        const editAssetStatusNotice = document.getElementById('editAssetStatusNotice');
        const kemasKiniStatusPerkakasanEdit = kawalStatusPerkakasan(
            editAssetCategory,
            document.getElementById('editAssetStandardStatusField'),
            editAssetStatus,
            document.getElementById('editNetworkStatusField'),
            editHardwareType,
            editHardwareStatus,
            document.getElementById('editIpAddress')
        );
        const editExpirationDate = document.getElementById('editExpirationDate');
        const editExpirationDateHint = document.getElementById('editExpirationDateHint');
        const editTarikhPasang = document.getElementById('editTarikhPasang');
        const editMaintenanceRecord = document.getElementById('editMaintenanceRecord');
        const editMaintenanceDate = document.getElementById('editMaintenanceDate');
        const editMaintenanceCost = document.getElementById('editMaintenanceCost');
        const editEstimatedMaintenanceCost =
            document.getElementById('editEstimatedMaintenanceCost');
        const editMaintenanceReviewField =
            document.getElementById('editMaintenanceReviewField');
        const editMaintenanceReview =
            document.getElementById('editMaintenanceReview');
        const kemasKiniPenyelenggaraanEdit = kawalPenyelenggaraan(
            editAssetCategory,
            document.getElementById('editAssetMaintenanceFields'),
            editMaintenanceDate,
            editMaintenanceCost,
            editMaintenanceRecord
        );
        const kemasKiniLesenEdit = kawalLesen(
            editAssetCategory,
            document.getElementById('editAssetStatusField'),
            document.getElementById('editAssetStatus'),
            document.getElementById('editAssetLicenseFields'),
            editExpirationDate,
            editTarikhPasang,
            null,
            document.getElementById('editLicenseStatusPreview'),
            false
        );

        function kemasKiniTarikhLuputEdit() {
            kemasKiniLesenEdit();
            syncAssetEditExpiration(editAssetCategory.value, editHasLicenseRecord, editExpirationDate, editExpirationDateHint);
        }

        editAssetCategory.addEventListener('change', kemasKiniTarikhLuputEdit);
        editExpirationDate.addEventListener('input', kemasKiniTarikhLuputEdit);

        const editAssetBrandField = document.getElementById('editAssetBrandField');
        const editAssetBrand = document.getElementById('editAssetBrand');
        const editAssetServerFields = document.getElementById('editAssetServerFields');
        const editServerOS = document.getElementById('editServerOS');
        const editServerPerformance = document.getElementById('editServerPerformance');
        const editAssetCostLabel = document.getElementById('editAssetCostLabel');
        const editDateReceivedField = document.getElementById('editDateReceivedField');
        const editDateReceived = document.getElementById('editDateReceived');
        const editDateReceivedValue = document.getElementById('editDateReceivedValue');
        editDateReceived.addEventListener('input', function () {
            editDateReceivedValue.value = editDateReceived.value;
        });

        function kemasKiniMedanKemaskiniAset() {
            const isLicense = editAssetCategory.value === 'license';
            const isServer = editAssetCategory.value === 'server';
            const tiadaJenama = isLicense || isServer;

            editAssetBrandField.hidden = tiadaJenama;
            editAssetBrand.disabled = tiadaJenama;
            kawalMedanPelayan(isServer, editAssetServerFields, editServerOS, editServerPerformance);
            editDateReceivedField.hidden = isLicense;
            editDateReceived.required = !isLicense;
            const requiresInitialPayment = isLicense && !editHasLicenseRecord;
            editInitialLicensePaymentField.hidden = !requiresInitialPayment;
            editInitialAmountPaid.disabled = !requiresInitialPayment;
            editInitialAmountPaid.required = requiresInitialPayment;
            editAssetCostLabel.textContent = isLicense ? 'Kos semasa lesen (RM)' : 'Kos aset (RM)';
            document.getElementById('editAssetNameLabel').textContent =
                isLicense ? 'Nama lesen' : 'Nama aset';
        }

        editAssetCategory.addEventListener('change', kemasKiniMedanKemaskiniAset);

        function setEditAssetStatus(status, isDisposedStatus = status === 'Dilupuskan') {
            const isCategoryWithoutAssetStatus = ['network', 'license'].includes(
                editAssetCategory.value
            );

            editAssetStatus.value = isDisposedStatus ? '' : status;
            editAssetStatus.disabled = isDisposedStatus || isCategoryWithoutAssetStatus;
            editAssetStatus.required = !editAssetStatus.disabled;
            editAssetStatusLegacy.value = isDisposedStatus ? status : '';
            editAssetStatusLegacy.disabled = !isDisposedStatus;
            editAssetStatusNotice.hidden = !isDisposedStatus;
            editAssetStatusNotice.textContent = isDisposedStatus
                ? 'Status aset yang telah dilupuskan dikekalkan.'
                : '';
        }

        editAssetCategory.addEventListener('change', function () {
            if (!editAssetStatusLegacy.disabled) {
                editAssetStatus.disabled = true;
            }
        });

        function kemasKiniKeperluanPenyelenggaraan() {
            syncMaintenanceRequirements({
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
            });
        }

        function muatPilihanRekodPenyelenggaraan(button) {
            const maintenanceRecords = JSON.parse(button.dataset.maintenanceRecords || '[]');
            const hint = document.getElementById('editMaintenanceHint');
            const maintenanceRecordField = document.getElementById('editMaintenanceRecordField');
            const complaintFilter = button.dataset.complaintFilter;
            const selectedComplaint = maintenanceRecords.find(function (record) {
                return String(record.c_ID) === complaintFilter;
            });
            const selectedComplaintCode =
                document.getElementById('editSelectedComplaintCode');

            editMaintenanceRecord.replaceChildren(new Option('Pilih kod aduan', ''));
            editMaintenanceRecord.disabled = maintenanceRecords.length === 0;
            maintenanceRecordField.hidden = complaintFilter !== 'all';
            selectedComplaintCode.hidden =
                complaintFilter === 'all' || !selectedComplaint;
            selectedComplaintCode.textContent = selectedComplaint
                ? `Kod aduan: AD-${String(selectedComplaint.c_ID).padStart(4, '0')} — ${selectedComplaint.c_title}`
                : '';
            hint.hidden = complaintFilter !== 'all';
            hint.textContent = maintenanceRecords.length === 0
                ? 'Tiada kod aduan untuk aset ini.'
                : complaintFilter === 'all'
                    ? 'Pilih kod aduan untuk mengemas kini tarikh dan kos penyelenggaraan.'
                    : 'Kod aduan yang dipilih pada jadual akan dikemas kini.';

            maintenanceRecords.forEach(function (record) {
                const option = new Option(
                    `AD-${String(record.c_ID).padStart(4, '0')} — ${record.c_title}`,
                    record.m_ID
                );

                option.dataset.maintenanceDate = record.m_date || '';
                option.dataset.maintenanceCost = record.m_cost ?? '';
                option.dataset.estimatedMaintenanceCost = record.estimated_m_cost ?? '';
                option.dataset.maintenanceStatus = record.m_status || 'Baru';
                option.dataset.scheduledDate = record.scheduled_date || '';
                option.dataset.maintenanceReview = record.staff_review || '';
                editMaintenanceRecord.add(option);
            });

            [editAssetStatus, editHardwareStatus].forEach(function (statusSelect) {
                Array.from(statusSelect.options).forEach(function (option) {
                    if (option.value === 'Dilupuskan') {
                        option.remove();
                    }
                });
            });

            // Pelupusan dipilih dalam mod umum; server menyemak semua aduan terkini.
            if (complaintFilter === 'all') {
                [editAssetStatus, editHardwareStatus].forEach(function (statusSelect) {
                    statusSelect.add(new Option('Dilupuskan', 'Dilupuskan'));
                });
            }
            const statusSemasa = editAssetCategory.value === 'network'
                ? button.dataset.hardwareStatus
                : button.dataset.assetStatus;
            syncMaintenanceStatusOptions(editAssetStatus, editHardwareStatus, complaintFilter, maintenanceRecords.length, statusSemasa);

            // Guna rekod yang sama untuk label dan nilai aduan terpilih.
            if (complaintFilter !== 'all' && selectedComplaint) {
                editMaintenanceRecord.value = String(selectedComplaint.m_ID);
            }

            pilihRekodPenyelenggaraan(editMaintenanceRecord.value);
            kemasKiniPenyelenggaraanEdit();
        }

        const restoreLicenseRenewal = initAssetLicenseRenewal();

        function kemasKiniNilaiPayloadPenyelenggaraan() {
            const status = editSelectedComplaintStatus.value
                ? statusAsetDaripadaStatusAduan(editSelectedComplaintStatus.value)
                : editAssetStatusFallback;

            maintenanceAssetPayload.forEach(function ([payloadId, sourceId]) {
                const input = document.getElementById(payloadId);
                input.value = sourceId
                    ? document.getElementById(sourceId).value
                    : status;
                input.disabled = !editMaintenanceMode;
            });
        }

        function kemasKiniModKemaskiniAset(button, complaintFilter) {
            editMaintenanceMode = complaintFilter !== 'all';
            assetEditForm.dataset.editMode = editMaintenanceMode ? 'maintenance' : 'general';
            editAssetStatusFallback = editAssetCategory.value === 'network'
                ? button.dataset.hardwareStatus || button.dataset.assetStatus || ''
                : button.dataset.assetStatus || '';
            editGeneralAssetFields.hidden = editMaintenanceMode;
            document.getElementById('editAssetMaintenanceFields').hidden =
                !editMaintenanceMode || editAssetCategory.value === 'license';
            document.getElementById('editAssetFormTitle').textContent =
                editMaintenanceMode
                    ? 'Kemaskini Maklumat Penyelenggaraan Aset'
                    : 'Kemaskini Maklumat Aset';
            document.getElementById('editMaintenanceHint').hidden = editMaintenanceMode;
            assetEditDialog.classList.toggle(
                'asset-edit-dialog-maintenance',
                editMaintenanceMode
            );

            if (editMaintenanceMode) {
                editGeneralAssetControls.forEach(function (control) {
                    control.disabled = true;
                });
            }

            kemasKiniNilaiPayloadPenyelenggaraan();
            kemasKiniKeperluanPenyelenggaraan();
        }

        function kemasKiniStatusAduanKemaskini(maintenanceStatus, hasSelectedComplaint) {
            const isNetwork = editAssetCategory.value === 'network';
            const statusAset = statusAsetDaripadaStatusAduan(maintenanceStatus);
            const isScheduled = maintenanceStatus === 'Akan dijadualkan';
            const statusAduanBolehDiubah =
                hasSelectedComplaint && maintenanceStatus !== 'Dilupuskan';

            editSelectedComplaintStatusField.hidden = !statusAduanBolehDiubah;
            editSelectedComplaintStatus.disabled = !statusAduanBolehDiubah;
            editSelectedComplaintStatus.value = statusAduanBolehDiubah
                ? maintenanceStatus
                : '';
            editScheduledDateField.hidden = !statusAduanBolehDiubah || !isScheduled;
            editScheduledDate.disabled = !statusAduanBolehDiubah || !isScheduled;
            editScheduledDate.required = statusAduanBolehDiubah && isScheduled;

            editAssetStandardStatusField.hidden = statusAduanBolehDiubah && !isNetwork;
            editHardwareStatusControlField.hidden = statusAduanBolehDiubah && isNetwork;
            editComplaintAssetStatus.value = statusAset;
            editComplaintAssetStatus.disabled = !statusAduanBolehDiubah || isNetwork;
            editComplaintHardwareStatus.value = statusAset;
            editComplaintHardwareStatus.disabled = !statusAduanBolehDiubah || !isNetwork;
            kemasKiniNilaiPayloadPenyelenggaraan();
        }

        function kemasKiniPilihanStatusAduan(statusSemasa) {
            syncComplaintStatusOptions(editSelectedComplaintStatus, statusSemasa);
        }

        function kemasKiniLabelStatusAduan(maintenanceStatus, hasSelectedComplaint) {
            syncComplaintStatusLabels(editAssetCategory, editAssetStatus, editHardwareStatus, maintenanceStatus, hasSelectedComplaint);
        }

        function pilihRekodPenyelenggaraan(maintenanceRecordId) {
            editMaintenanceRecord.value = maintenanceRecordId || '';

            const selectedOption = editMaintenanceRecord.selectedOptions[0];
            const hasSelectedMaintenance = Boolean(
                selectedOption && selectedOption.value
            );
            editMaintenanceDate.value = selectedOption?.dataset.maintenanceDate || '';
            editMaintenanceCost.value = selectedOption?.dataset.maintenanceCost || '';
            editEstimatedMaintenanceCost.value =
                selectedOption?.dataset.estimatedMaintenanceCost || '';
            editEstimatedMaintenanceCost.disabled = !hasSelectedMaintenance;
            editMaintenanceReviewField.hidden = !hasSelectedMaintenance;
            editMaintenanceReview.disabled = !hasSelectedMaintenance;
            editMaintenanceReview.value =
                selectedOption?.dataset.maintenanceReview || '';

            const selectedMaintenanceStatus =
                selectedOption?.dataset.maintenanceStatus || '';
            const isNetwork = editAssetCategory.value === 'network';
            const isLicense = editAssetCategory.value === 'license';

            kemasKiniPilihanStatusAduan(selectedMaintenanceStatus || 'Baru');
            kemasKiniLabelStatusAduan(
                selectedMaintenanceStatus || 'Baru',
                hasSelectedMaintenance
            );
            editScheduledDate.value = selectedOption?.dataset.scheduledDate || '';
            kemasKiniStatusAduanKemaskini(
                selectedMaintenanceStatus || 'Baru',
                hasSelectedMaintenance && !isLicense
            );

            if ( hasSelectedMaintenance && !isLicense) {
                const statusAset =statusAsetDaripadaStatusAduan(selectedMaintenanceStatus);

                if (isNetwork) {
                    editHardwareStatus.value = statusAset;
                } else {
                    setEditAssetStatus(statusAset);
                }

                editAssetStatusLegacy.disabled = true;
            }

            const selectedComplaintIsCompleted =
            hasSelectedMaintenance && selectedMaintenanceStatus === 'Selesai';

            editAssetStatus.disabled =
                hasSelectedMaintenance
                || selectedComplaintIsCompleted
                || isNetwork
                || isLicense
                || !editAssetStatusLegacy.disabled;
            editHardwareStatus.disabled =
                hasSelectedMaintenance
                || selectedComplaintIsCompleted
                || !isNetwork;

            editLockedAssetStatus.value = editAssetStatus.value;
            editLockedAssetStatus.name = 'asset_status';
            editLockedAssetStatus.disabled =
                !selectedComplaintIsCompleted
                || isNetwork
                || isLicense
                || !editAssetStatusLegacy.disabled;
            editLockedHardwareStatus.value = editHardwareStatus.value;
            editLockedHardwareStatus.name = 'hardware_status';
            editLockedHardwareStatus.disabled =
                !selectedComplaintIsCompleted || !isNetwork;

            kemasKiniKeperluanPenyelenggaraan();
        }

        editMaintenanceRecord.addEventListener('change', function () {
            pilihRekodPenyelenggaraan(editMaintenanceRecord.value);
        });
        editSelectedComplaintStatus.addEventListener('change', function () {
            kemasKiniStatusAduanKemaskini(
                editSelectedComplaintStatus.value,
                Boolean(editMaintenanceRecord.value)
            );
            const mappedStatus = statusAsetDaripadaStatusAduan(
                editSelectedComplaintStatus.value
            );
            if (editAssetCategory.value === 'network') {
                editHardwareStatus.value = mappedStatus;
            } else {
                setEditAssetStatus(mappedStatus);
            }
            editAssetStatus.disabled = true;
            editHardwareStatus.disabled = true;
            editAssetStatusLegacy.disabled = true;
            editComplaintAssetStatus.value = mappedStatus;
            editComplaintHardwareStatus.value = mappedStatus;
            kemasKiniKeperluanPenyelenggaraan();
        });
        editMaintenanceDate.addEventListener('input', kemasKiniKeperluanPenyelenggaraan);
        editMaintenanceCost.addEventListener('input', kemasKiniKeperluanPenyelenggaraan);
        editAssetStatus.addEventListener(
            'change',
            kemasKiniKeperluanPenyelenggaraan
        );
        editHardwareStatus.addEventListener(
            'change',
            kemasKiniKeperluanPenyelenggaraan
        );

        // Catat nilai borang selepas medan disediakan supaya perubahan boleh dibandingkan.
        function simpanNilaiAsalBorang(button) {
            if (button.dataset.assetCategory === 'license') {
                assetEditForm.dataset.originalLicenseValues = JSON.stringify({
                    assetName: document.getElementById('editAssetName').value,
                    assetOwner: document.getElementById('editAssetOwner').value,
                    assetSubUnit: document.getElementById('editAssetSubUnit').value,
                    assetCost: document.getElementById('editAssetCost').value,
                    tarikhPasang: editTarikhPasang.value,
                    expirationDate: editExpirationDate.value,
                    amountPaid: editInitialAmountPaid.value,
                });
                delete assetEditForm.dataset.originalGeneralValues;
                delete assetEditForm.dataset.originalMaintenanceValues;
            } else if (
                ['main', 'network', 'server'].includes(button.dataset.assetCategory)
                && !editMaintenanceMode
            ) {
                assetEditForm.dataset.originalGeneralValues = JSON.stringify(
                    readAssetEditValues(assetEditForm)
                );
                delete assetEditForm.dataset.originalLicenseValues;
                delete assetEditForm.dataset.originalMaintenanceValues;
            } else if (
                ['main', 'network', 'server'].includes(button.dataset.assetCategory)
                && editMaintenanceMode
            ) {
                // Simpan nilai asal aduan supaya borang yang tidak berubah dapat dikenal pasti.
                assetEditForm.dataset.originalMaintenanceValues = JSON.stringify(
                    readAssetEditValues(assetEditForm)
                );
                delete assetEditForm.dataset.originalGeneralValues;
                delete assetEditForm.dataset.originalLicenseValues;
            } else {
                delete assetEditForm.dataset.originalGeneralValues;
                delete assetEditForm.dataset.originalLicenseValues;
                delete assetEditForm.dataset.originalMaintenanceValues;
            }
        }

        // Isi medan mengikut aset dan aduan yang dipilih sebelum membuka dialog.
        function sediakanBorangKemaskini(button, complaintFilter) {
            editMaintenanceMode = false;
            editAssetStatusFallback = '';
            editGeneralAssetControls.forEach(function (control) {
                control.disabled = editGeneralAssetControlDefaults.get(control);
            });
            maintenanceAssetPayload.forEach(function ([payloadId]) {
                document.getElementById(payloadId).disabled = true;
            });

            assetEditForm.action = button.dataset.updateUrl.replace(
                '__ASSET_ID__',
                encodeURIComponent(button.dataset.assetId)
            );
            // Pilihan pelupusan membuka borang khusus tanpa menghantar perubahan aset umum.
            assetEditForm.dataset.disposalUrl = assetEditForm.dataset.disposalUrlTemplate
                .replace('__ASSET_ID__', encodeURIComponent(button.dataset.assetId));
            // Gunakan cap data yang dipaparkan untuk mengesan borang yang sudah lama.
            document.getElementById('editAssetVersion').value = button.dataset.assetVersion;
            editHasLicenseRecord =
                button.dataset.assetCategory === 'license'
                && button.dataset.hasLicense === '1';
            document.getElementById('editAssetId').value = button.dataset.assetId;
            document.getElementById('editAssetName').value = button.dataset.assetName;
            document.getElementById('editAssetOwner').value =
            button.dataset.assetOwner || '';
            setEditAssetSubUnit(document.getElementById('editAssetSubUnit'), button.dataset.assetSubUnit || '');
            document.getElementById('editComplaintFilter').value=button.dataset.complaintFilter || 'all';
            editAssetCategory.value = button.dataset.assetCategory;
            editAssetCategoryValue.value = button.dataset.assetCategory;
            editAssetType.value = button.dataset.assetType;
            kemasKiniJenisAsetEdit();
            kemasKiniStatusPerkakasanEdit();
            kemasKiniMedanKemaskiniAset();
            editHardwareType.value = button.dataset.hardwareType || '';
            kemasKiniPenyelenggaraanEdit();
            const selectedComplaintFilter = document.getElementById('editComplaintFilter').value;
            if(selectedComplaintFilter === 'all') {
                setEditAssetStatus(button.dataset.assetStatus);

                editHardwareStatus.value = button.dataset.assetStatus || button.dataset.hardwareStatus || 'Baik';
            }
            muatPilihanRekodPenyelenggaraan(button);
            kemasKiniKeperluanPenyelenggaraan();
            editExpirationDate.value = button.dataset.expirationDate || '';
            editTarikhPasang.value = button.dataset.tarikhPasang || '';
            kemasKiniTarikhLuputEdit();
            document.getElementById('editAssetBrand').value = button.dataset.brand;
            document.getElementById('editAssetCost').value = button.dataset.assetCost;
            kemasKiniKeperluanPenyelenggaraan();
            document.getElementById('editIpAddress').value = button.dataset.ipAddress || '';
            editServerOS.value = button.dataset.serverOs || '';
            editServerPerformance.value = button.dataset.serverPerformance || '';
            editDateReceived.value = button.dataset.dateReceived || '';
            editDateReceivedValue.value = button.dataset.dateReceived || '';
            kemasKiniModKemaskiniAset(button, complaintFilter);
        }

        async function bukaKemaskiniAset(button) {
            // Ambil pilihan lengkap hanya apabila staf membuka borang kemas kini umum.
            if (button.dataset.editRecordsUrl) {
                if (button.disabled) {
                    return;
                }
                const source = button.closest('dialog');
                const request = new AbortController();
                source.addEventListener('close', () => request.abort(), { once: true, signal: request.signal });
                button.disabled = true;
                button.setAttribute('aria-busy', 'true');

                try {
                    const response = await fetch(button.dataset.editRecordsUrl, {
                        signal: request.signal,
                        headers: { 'X-Asset-Dialog': 'inventory-edit-records', Accept: 'application/json' },
                    });
                    if (response.status === 401 || response.redirected) {
                        window.location.assign(button.dataset.editRecordsUrl);
                        return;
                    }
                    if (!response.ok) {
                        throw new Error('Pilihan rekod penyelenggaraan tidak dapat dimuatkan.');
                    }
                    const records = await response.json();
                    if (request.signal.aborted || !button.isConnected) {
                        return;
                    }
                    button.dataset.maintenanceRecords = JSON.stringify(records);
                } catch {
                    if (!request.signal.aborted && source.open) {
                        Swal.fire({
                            target: source,
                            icon: 'error',
                            title: 'Rekod penyelenggaraan tidak dapat dimuatkan',
                            text: 'Sila cuba buka semula borang kemas kini.',
                        });
                    }
                    return;
                } finally {
                    request.abort();
                    button.disabled = false;
                    button.removeAttribute('aria-busy');
                }
            }

            const complaintFilter = button.dataset.complaintFilter || 'all';
            document.getElementById('editPreserveAssetStatus').disabled = true;

            if (!canEditAssetComplaint(button, complaintFilter, Swal)) {
                return;
            }

            sediakanBorangKemaskini(button, complaintFilter);
            simpanNilaiAsalBorang(button);
            assetEditDialog.showModal();
        }

        // Dialog yang dimuatkan kemudian menggunakan pendengar klik yang sama.
        document.addEventListener('click', function (event) {
            const button = event.target.closest('button[data-asset-id][data-update-url]');
            if (button) {
                bukaKemaskiniAset(button);
            }
        });

        // Pulihkan nilai yang ditolak pelayan selepas borang memuatkan rekod asal.
        function pulihkanBorangKemaskini() {
            if (!editAssetId) {
                return;
            }

            const editButton = Array.from(
                document.querySelectorAll('button[data-asset-id][data-update-url]')
            ).find(function (button) {
                return button.dataset.assetId === editAssetId;
            });

            if (!editButton) {
                return;
            }

            bukaKemaskiniAset(editButton);
            document.getElementById('editAssetVersion').value = oldInput.asset_version;
            document.getElementById('editAssetName').value = oldInput.asset_name;
            document.getElementById('editAssetOwner').value = oldInput.asset_owner;
            const previousUnit = oldInput.asset_sub_unit;
            if (typeof previousUnit === 'string') {
                document.getElementById('editAssetSubUnit').value = previousUnit;
            }
            editAssetCategory.value = editAssetCategoryValue.value;
            editAssetType.value = oldInput.asset_type;
            kemasKiniJenisAsetEdit();
            kemasKiniMedanKemaskiniAset();
            editInitialAmountPaid.value = oldInput.amount_paid;
            document.getElementById('editAssetBrand').value = oldInput.brand;
            document.getElementById('editAssetCost').value = oldInput.asset_cost;
            // Pilihan yang ditolak bukan bermaksud aset telah dilupuskan.
            setEditAssetStatus(oldInput.asset_status, editButton.dataset.assetStatus === 'Dilupuskan');
            editHardwareType.value = oldInput.hardware_type;
            editHardwareStatus.value = oldInput.hardware_status;
            document.getElementById('editIpAddress').value = oldInput.ip_address;
            editServerOS.value = oldInput.server_OS;
            editServerPerformance.value = oldInput.server_performance;
            kemasKiniStatusPerkakasanEdit();
            editDateReceived.value = oldInput.date_received;
            editDateReceivedValue.value = oldInput.date_received;
            pilihRekodPenyelenggaraan(oldInput.maintenance_record_id);
            if (oldInput.maintenance_status) {
                editSelectedComplaintStatus.value = oldInput.maintenance_status;
                editScheduledDate.value = oldInput.scheduled_date;
                const oldMaintenanceStatus = editSelectedComplaintStatus.value;
                const mappedStatus = statusAsetDaripadaStatusAduan(oldMaintenanceStatus);
                kemasKiniStatusAduanKemaskini(oldMaintenanceStatus, true);
                if (editAssetCategory.value === 'network') {
                    editHardwareStatus.value = mappedStatus;
                } else {
                    setEditAssetStatus(mappedStatus);
                }
                editAssetStatus.disabled = true;
                editHardwareStatus.disabled = true;
                editAssetStatusLegacy.disabled = true;
                editComplaintAssetStatus.value = mappedStatus;
                editComplaintHardwareStatus.value = mappedStatus;
            }
            editMaintenanceReview.value = oldInput.staff_review;
            editMaintenanceReviewField.hidden = !editMaintenanceRecord.value;
            editMaintenanceReview.disabled = !editMaintenanceRecord.value;
            editMaintenanceDate.value = oldInput.m_date;
            editMaintenanceCost.value = oldInput.m_cost;
            editEstimatedMaintenanceCost.value = oldInput.estimated_m_cost;
            editEstimatedMaintenanceCost.disabled = !editMaintenanceRecord.value;
            kemasKiniKeperluanPenyelenggaraan();
            kemasKiniPenyelenggaraanEdit();
            if (!editExpirationDate.readOnly) {
                editExpirationDate.value = oldInput.expiration_date;
            }
            editTarikhPasang.value = oldInput.tarikh_pasang;
            kemasKiniTarikhLuputEdit();
            kemasKiniModKemaskiniAset(
                editButton,
                editButton.dataset.complaintFilter || 'all'
            );
        }

        pulihkanBorangKemaskini();

        restoreLicenseRenewal(oldInput);
    }
}
