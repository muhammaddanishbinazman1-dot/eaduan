    {{-- Kawal borang aset, penapis aduan dan panel notifikasi. --}}
    <script>
        const assetSuccessMessage = @json(session('success'));
        const assetValidationErrors = @json($errors->all());
        const assetSuccessTitle = @json(session('asset_success_title'));
        const assetDeleteError = @json(session('asset_delete_error'));
        const assetDeleteErrorTitle = @json(session('asset_delete_error_title'));
        const assetScrollStorageKey = 'asset-list-scroll-position';
        const assetScrollPanel = document.querySelector('.dash-content.staff-content');

    // Gunakan delegasi supaya pilihan yang dirender semula oleh carian masih boleh dihantar.
    document.addEventListener('change', function (event) {
        const field = event.target;
        if (field instanceof HTMLSelectElement && field.matches('[data-asset-list-submit]')) {
            field.form?.requestSubmit();
        }
    });

    // Segerakkan pautan tab desktop dan pilihan kategori telefon dengan hasil yang sudah dimuatkan.
    const assetListResults = document.getElementById('assetResults');
    if (assetListResults) {
        new MutationObserver(() => {
            const pageSize = assetListResults.querySelector('.asset-page-size');
            if (!pageSize) {
                return;
            }

            const listOptions = {
                sort: pageSize.dataset.assetListSort,
                per_page: pageSize.value !== '10' ? pageSize.value : '',
            };
            document.querySelectorAll('[data-asset-category-tab]').forEach((tab) => {
                const url = new URL(tab.href);
                Object.entries(listOptions).forEach(([name, value]) => {
                    if (value) {
                        url.searchParams.set(name, value);
                    } else {
                        url.searchParams.delete(name);
                    }
                });
                tab.href = url.href;
            });

            // Borang kemas kini dan pembaharuan berada di luar serpihan yang diganti.
            const params = new URLSearchParams(window.location.search);
            const search = params.get('q') ?? '';
            document.querySelectorAll('#assetEditForm, #assetLicenseRenewForm').forEach((form) => {
                form.elements.namedItem('return_sort').value = listOptions.sort ?? '';
                form.elements.namedItem('return_per_page').value = listOptions.per_page;
                form.elements.namedItem('return_page').value = assetListResults.dataset.livePage ?? '1';
                form.elements.namedItem('return_q').value = search.trim();
                // Bawa penapis yang sedang digunakan jika borang menyimpan status pulang.
                const returnStatus = form.elements.namedItem('return_status');
                if (returnStatus) {
                    returnStatus.value = params.get('status') ?? 'all';
                }
            });
        }).observe(assetListResults, { childList: true });
    }

    window.addEventListener('submit', function (event) {
        if (!event.defaultPrevented && event.target.matches('[data-preserve-asset-position]')) {
            // Simpan posisi dalam panel Aset dan dalam tetingkap untuk paparan telefon.
            try {
                sessionStorage.setItem(assetScrollStorageKey, JSON.stringify({
                    panelY: assetScrollPanel?.scrollTop ?? 0,
                    y: window.scrollY,
                    url: window.location.pathname + window.location.search,
                    savedAt: Date.now(),
                }));
            } catch (error) {
                // Borang masih boleh dihantar jika pelayar menyekat storan sesi.
            }
        }
    });

    function bukaMaklumatAset(row) {
        const dialog = document.getElementById(row.dataset.detailDialog);

        if (!dialog || dialog.open) {
            return;
        }

        const detailComplaintSelect = dialog.querySelector(
            'select[name^="detail_complaint_id["]'
        );

        if (detailComplaintSelect && detailComplaintSelect.value !== 'all') {
            const url = new URL(window.location.href);

            url.searchParams.delete(
                `detail_complaint_id[${dialog.dataset.assetId}]`
            );
            url.searchParams.set('open_asset', dialog.dataset.assetId);
            window.location.assign(url);

            return;
        }

        dialog.showModal();
    }

    document.addEventListener('click', function (event) {
        const closeButton = event.target.closest('[data-close-dialog]');

        if (closeButton) {
            document.getElementById(closeButton.dataset.closeDialog)?.close();
            return;
        }

        const row = event.target.closest('tr[data-detail-dialog]');

        if (
            row
            && !event.target.closest('a, button, input, select, textarea, summary, form')
        ) {
            bukaMaklumatAset(row);
        }
    });

    document.addEventListener('keydown', function (event) {
        const row = event.target.closest('tr[data-detail-dialog]');

        if (
            row
            && !event.target.closest('a, button, input, select, textarea, summary, form')
            && (event.key === 'Enter' || event.key === ' ')
        ) {
            event.preventDefault();
            bukaMaklumatAset(row);
        }
    });

    // Papar butiran untuk kod aduan yang dipilih dalam dialog penyelenggaraan.
    document.addEventListener('change', function (event) {
        if (!event.target.matches('[data-maintenance-complaint-select]')) {
            return;
        }

        const section = event.target.closest('.asset-detail-section');

        section.querySelectorAll('[data-maintenance-complaint]').forEach(function (panel) {
            panel.hidden = panel.dataset.maintenanceComplaint !== event.target.value;
        });
    });

    // Utamakan dialog pelupusan apabila pelayan mengembalikan ralat borang.
    const assetDialogToRestore = document.getElementById('assetDisposalDialog')
        || document.querySelector('dialog[data-open-on-load]');

    if (assetDialogToRestore) {
        assetDialogToRestore.showModal();
    }

// Samakan tetapan default senarai aset dengan controller sebelum membandingkan URL.
function normalizeAssetListPositionUrl(value) {
    const url = new URL(value, window.location.origin);
    const defaults = {
        category: 'main',
        q: '',
        status: 'all',
        sort: 'asc',
        per_page: '10',
        page: '1',
    };

    for (const [name, defaultValue] of Object.entries(defaults)) {
        const values = url.searchParams.getAll(name);
        if (values.length === 1 && values[0] === defaultValue) {
            url.searchParams.delete(name);
        }
    }
    url.searchParams.sort();
    return url.origin + url.pathname + url.search;
}

window.addEventListener('load', function () {
    try {
        const savedPosition = sessionStorage.getItem(assetScrollStorageKey);

        if (!savedPosition) {
            return;
        }
        sessionStorage.removeItem(assetScrollStorageKey);

        const position = JSON.parse(savedPosition);
        const currentUrl = normalizeAssetListPositionUrl(window.location.href);
        const isRecent = Date.now() - position.savedAt < 60000;

        if (isRecent && normalizeAssetListPositionUrl(position.url) === currentUrl) {
            if (assetScrollPanel && Number.isFinite(position.panelY)) {
                assetScrollPanel.scrollTop = position.panelY;
            }
            window.scrollTo(0, position.y);
        }
    } catch (error) {
        // Abaikan kedudukan lama yang rosak atau tidak dapat dibaca.
    }
});

document.addEventListener('DOMContentLoaded', async function () {
    try {
        const feedback = window.showAssetFeedback(window.showSystemAlert, document, assetValidationErrors);
        releaseAssetFeedbackGuard();
        await feedback;
    } catch (error) {
        releaseAssetFeedbackGuard();
        document.querySelectorAll(
            '#assetSessionErrorFallback, #assetStatusUpdatedFallback, #assetStatusErrorFallback, ' +
            '#completedStatusErrorFallback, #assetValidationErrorFallback, #assetDisposalErrorFallback, span.asset-error'
        ).forEach(function (element) {
            element.hidden = false;
        });
        console.error('Alert aset gagal dimulakan:', error);
    }

    if (assetSuccessMessage) {
        await window.showSystemAlert({
            // Letakkan SweetAlert dalam dialog modal supaya mesej terus kelihatan.
            target: assetDialogToRestore?.open ? assetDialogToRestore : document.body,
            icon: 'success',
            iconColor: '#198754',
            title: assetSuccessTitle || 'Berjaya',
            text: assetSuccessMessage,
            confirmButtonText: 'OK',
        });
    }

    if (assetDeleteError) {
        await window.showSystemAlert({
            target: assetDialogToRestore?.open ? assetDialogToRestore : document.body,
            icon: 'error',
            title: assetDeleteErrorTitle || 'Padam aset gagal',
            text: assetDeleteError,
            confirmButtonText: 'OK',
        });
    }
});

        function kawalJenisAset(categoryInput, typeField, typeInput) {
            function kemasKiniJenisAset() {
                const isMain = categoryInput.value === 'main';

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

        function kawalStatusPerkakasan(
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

        const assetCategoryInput = document.getElementById('asset_category');
        const assetServerFields = document.getElementById('assetServerFields');
        const assetServerOs = document.getElementById('server_OS');
        const assetServerPerformance = document.getElementById('server_performance');

        // Borang tambah dan kemas kini menggunakan peraturan medan pelayan yang sama.
        function kawalMedanPelayan(isServer, fields, os, performance) {
            fields.hidden = !isServer;
            os.disabled = !isServer;
            os.required = isServer;
            performance.disabled = !isServer;
            performance.required = isServer;
        }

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
            const wajibJenama = assetCategoryInput.value === 'main';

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

        function kawalPenyelenggaraan(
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

        function kawalLesen(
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

        const assetCreateDialog = document.getElementById('assetCreateDialog');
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

        @if (old('form_source') === 'asset_create')
            assetCreateDialog.showModal();
        @endif

        @if ($bolehUrus)
            const assetEditDialog = document.getElementById('assetEditDialog');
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

                const isLicense = editAssetCategory.value === 'license';
                // Tarikh boleh dihantar melalui borang ini hanya ketika merekod lesen kali pertama.
                const canEnterInitialExpiration = isLicense && !editHasLicenseRecord;
                editExpirationDate.name = canEnterInitialExpiration ? 'expiration_date' : '';
                editExpirationDate.readOnly = !canEnterInitialExpiration;
                editExpirationDate.required = canEnterInitialExpiration;
                editExpirationDateHint.hidden = !isLicense || canEnterInitialExpiration;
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

            function setEditAssetSubUnit(storedUnit) {
                const select = document.getElementById('editAssetSubUnit');
                select.querySelector('[data-stored-unit]')?.remove();

                // Kekalkan unit rekod lama jika pilihan itu belum dimasukkan dalam konfigurasi.
                if (storedUnit && !Array.from(select.options).some((option) => option.value === storedUnit)) {
                    const option = new Option(storedUnit, storedUnit);
                    option.dataset.storedUnit = '';
                    select.add(option);
                }

                select.value = storedUnit;
            }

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
                const selesai = status === 'Selesai';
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
                const statusPerluAduan = ['Bermasalah', 'Dalam Gantian', 'Selesai'];

                [editAssetStatus, editHardwareStatus].forEach(function (statusSelect) {
                    Array.from(statusSelect.options).forEach(function (option) {
                        const perluSembunyi = complaintFilter === 'all'
                            ? option.value !== 'Dilupuskan'
                            : maintenanceRecords.length === 0
                                && statusPerluAduan.includes(option.value)
                                && option.value !== statusSemasa;

                        option.hidden = perluSembunyi;
                    });
                });

                // Guna rekod yang sama untuk label dan nilai aduan terpilih.
                if (complaintFilter !== 'all' && selectedComplaint) {
                    editMaintenanceRecord.value = String(selectedComplaint.m_ID);
                }

                pilihRekodPenyelenggaraan(editMaintenanceRecord.value);
                kemasKiniPenyelenggaraanEdit();
            }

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

            function statusAsetDaripadaStatusAduan(maintenanceStatus) {
                return {
                    'Baru': 'Bermasalah',
                    'Akan dijadualkan': 'Bermasalah',
                    'Dalam Proses Penyelenggaraan': 'Dalam Penyelenggaraan',
                    'Dalam Proses Gantian': 'Dalam Gantian',
                    'Selesai': 'Selesai',
                    'Dilupuskan': 'Dilupuskan',
                }[maintenanceStatus || 'Baru'] || 'Bermasalah';
            }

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

            function kemasKiniLabelStatusAduan(maintenanceStatus, hasSelectedComplaint) {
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

            function bukaKemaskiniAset(button) {
                const complaintFilter = button.dataset.complaintFilter || 'all';
                document.getElementById('editPreserveAssetStatus').disabled = true;

                if (complaintFilter !== 'all') {
                    const selectedComplaint = JSON.parse(
                        button.dataset.maintenanceRecords || '[]'
                    ).find(function (record) {
                        return String(record.c_ID) === complaintFilter;
                    });

                    if (selectedComplaint?.m_status === 'Selesai') {
                        window.Swal.fire({
                            icon: 'error',
                            title: 'Kemaskini gagal',
                            text: 'Aduan sudah diurus dan penyelenggaraan telah selesai.',
                            target: button.closest('dialog') || document.body,
                            confirmButtonText: 'OK',
                        });
                        return;
                    }
                }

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
                setEditAssetSubUnit(button.dataset.assetSubUnit || '');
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
                        window.readAssetEditValues(assetEditForm)
                    );
                    delete assetEditForm.dataset.originalLicenseValues;
                    delete assetEditForm.dataset.originalMaintenanceValues;
                } else if (
                    ['main', 'network', 'server'].includes(button.dataset.assetCategory)
                    && editMaintenanceMode
                ) {
                    // Simpan nilai asal aduan supaya borang yang tidak berubah dapat dikenal pasti.
                    assetEditForm.dataset.originalMaintenanceValues = JSON.stringify(
                        window.readAssetEditValues(assetEditForm)
                    );
                    delete assetEditForm.dataset.originalGeneralValues;
                    delete assetEditForm.dataset.originalLicenseValues;
                } else {
                    delete assetEditForm.dataset.originalGeneralValues;
                    delete assetEditForm.dataset.originalLicenseValues;
                    delete assetEditForm.dataset.originalMaintenanceValues;
                }
                assetEditDialog.showModal();
            }

            const editAssetId = @json($editAssetId);

            if (editAssetId) {
                const editButton = Array.from(
                    document.querySelectorAll('button[data-asset-id][data-update-url]')
                ).find(function (button) {
                    return button.dataset.assetId === editAssetId;
                });

                if (editButton) {
                    bukaKemaskiniAset(editButton);
                    document.getElementById('editAssetVersion').value = @json(old('asset_version'));
                    document.getElementById('editAssetName').value = @json(old('asset_name'));
                    document.getElementById('editAssetOwner').value =
                    @json(old('asset_owner'));
                    const previousUnit = @json(old('asset_sub_unit'));
                    if (typeof previousUnit === 'string') {
                        document.getElementById('editAssetSubUnit').value = previousUnit;
                    }
                    editAssetCategory.value=editAssetCategoryValue.value;
                    editAssetType.value = @json(old('asset_type'));
                    kemasKiniJenisAsetEdit();
                    kemasKiniMedanKemaskiniAset();
                    editInitialAmountPaid.value = @json(old('amount_paid'));
                    document.getElementById('editAssetBrand').value = @json(old('brand'));
                    document.getElementById('editAssetCost').value = @json(old('asset_cost'));
                    // Pilihan yang ditolak bukan bermaksud aset telah dilupuskan.
                    setEditAssetStatus(@json(old('asset_status')), editButton.dataset.assetStatus === 'Dilupuskan');
                    editHardwareType.value = @json(old('hardware_type'));
                    editHardwareStatus.value = @json(old('hardware_status', 'Baik'));
                    document.getElementById('editIpAddress').value = @json(old('ip_address'));
                    editServerOS.value = @json(old('server_OS'));
                    editServerPerformance.value = @json(old('server_performance'));
                    kemasKiniStatusPerkakasanEdit();
                    editDateReceived.value = @json(old('date_received'));
                    editDateReceivedValue.value = @json(old('date_received'));
                    pilihRekodPenyelenggaraan(@json(old('maintenance_record_id')));
                    if (@json(old('maintenance_status'))) {
                        editSelectedComplaintStatus.value = @json(old('maintenance_status'));
                        editScheduledDate.value = @json(old('scheduled_date'));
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
                    editMaintenanceReview.value = @json(old('staff_review', ''));
                    editMaintenanceReviewField.hidden = !editMaintenanceRecord.value;
                    editMaintenanceReview.disabled = !editMaintenanceRecord.value;
                    editMaintenanceDate.value = @json(old('m_date'));
                    editMaintenanceCost.value = @json(old('m_cost'));
                    editEstimatedMaintenanceCost.value = @json(old('estimated_m_cost'));
                    editEstimatedMaintenanceCost.disabled = !editMaintenanceRecord.value;
                    kemasKiniKeperluanPenyelenggaraan();
                    kemasKiniPenyelenggaraanEdit();
                    if (!editExpirationDate.readOnly) {
                        editExpirationDate.value = @json(old('expiration_date'));
                    }
                    editTarikhPasang.value = @json(old('tarikh_pasang'));
                    kemasKiniTarikhLuputEdit();
                    kemasKiniModKemaskiniAset(
                        editButton,
                        editButton.dataset.complaintFilter || 'all'
                    );
                }
            }

            @if (old('form_source') === 'license_renewal')
                const renewButton = Array.from(
                    document.querySelectorAll('[data-renew-url]')
                ).find(function (button) {
                    return button.dataset.assetId === @json(old('asset_ID'));
                });

                if (renewButton) {
                    bukaPembaharuanLesen(renewButton);
                    if (renewButton.dataset.renewalVersion === @json((string) old('license_renewal_version'))) {
                        document.getElementById('renewExpirationDate').value =
                            @json(old('expiration_date'));
                        document.getElementById('renewAmountPaid').value =
                            @json(old('amount_paid'));
                    }
                }
            @endif

        @endif
    </script>
