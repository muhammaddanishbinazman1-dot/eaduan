// Tunjukkan pengesahan SweetAlert2 untuk borang padam di portal.

// Minta pengesahan sebelum menghantar borang padam dan sekat penghantaran berganda.
export function initPortalDeleteConfirmations(Swal) {
    // Delegasi memastikan pengesahan padam masih berfungsi selepas carian.
    const pendingDeleteForms = new WeakSet();
    const confirmedDeleteForms = new WeakSet();

    document.addEventListener('submit', async (event) => {
        const form = event.target;

        if (!(form instanceof HTMLFormElement) || !form.matches('[data-sweet-alert-delete], [data-sweet-alert-staff-delete], [data-sweet-alert-report-delete]')) {
            return;
        }

        if (confirmedDeleteForms.has(form)) {
            confirmedDeleteForms.delete(form);
            return;
        }

        event.preventDefault();

        if (pendingDeleteForms.has(form)) {
            return;
        }

        pendingDeleteForms.add(form);

        try {
            const isStaffDelete = form.hasAttribute('data-sweet-alert-staff-delete');
            const isReportDelete = form.hasAttribute('data-sweet-alert-report-delete');
            const result = await Swal.fire({
                // Alert mesti berada di dalam dialog supaya muncul di atasnya.
                target: form.closest('dialog') || document.body,
                icon: 'warning',
                title: isReportDelete ? 'Sahkan padam laporan?' : (isStaffDelete ? 'Sahkan padam staf?' : 'Sahkan padam aset?'),
                text: isReportDelete ? 'Padam laporan ini?' : (isStaffDelete ? 'Padam staf ini?' : 'Padam seluruh maklumat aset ini?'),
                showCancelButton: true,
                confirmButtonText: 'Ya',
                cancelButtonText: 'Batal',
                cancelButtonColor: '#6c757d',
                reverseButtons: false,
                focusCancel: true,
                allowOutsideClick: false,
            });

            if (result.isConfirmed) {
                confirmedDeleteForms.add(form);

                if (event.submitter instanceof HTMLElement) {
                    form.requestSubmit(event.submitter);
                } else {
                    form.requestSubmit();
                }
            }
        } finally {
            pendingDeleteForms.delete(form);
        }
    });

    // Borang staf dan laporan gunakan pengesahan biasa jika listener ini gagal dimuat.
    window.staffDeleteConfirmationReady = true;
    window.reportDeleteConfirmationReady = true;
}
