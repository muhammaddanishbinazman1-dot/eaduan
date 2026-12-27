// Urus penapis, dialog staf dan pemilihan penerima notis.

export function initStaffPage() {
    // Delegasi kekal aktif apabila pagination menggantikan hasil carian.
    document.addEventListener('change', function (event) {
        const field = event.target;
        if (field instanceof HTMLSelectElement && field.matches('[data-staff-page-size]')) {
            field.form?.requestSubmit();
        }
    });

    // Delegasi memastikan baris dan kad baharu selepas carian masih boleh dibuka.
    document.addEventListener('click', function (event) {
        const closeButton = event.target.closest('[data-close-staff-detail]');
        if (closeButton) {
            closeButton.closest('dialog').close();
            return;
        }

        const trigger = event.target.closest('[data-staff-detail]');
        if (trigger && (trigger.matches('button') || !event.target.closest('a, button, input, select, textarea, form'))) {
            if (trigger.matches('button')) {
                trigger.focus({ preventScroll: true });
            }
            document.getElementById(trigger.dataset.staffDetail).showModal();
        }
    });

    document.addEventListener('keydown', function (event) {
        const row = event.target.closest('tr[data-staff-detail]');
        if (row && event.target === row && (event.key === 'Enter' || event.key === ' ')) {
            event.preventDefault();
            document.getElementById(row.dataset.staffDetail).showModal();
        }
    });

    const noticeAudience = document.getElementById('noticeAudience');

    if (noticeAudience) {
        const noticeRecipients = document.getElementById('noticeRecipients');
        const noticeStaffIds = document.getElementById('noticeStaffIds');

        function kemaskiniPenerimaNotis() {
            const pilihStaff = noticeAudience.value === 'selected';

            noticeRecipients.hidden = !pilihStaff;
            noticeStaffIds.disabled = !pilihStaff;
            noticeStaffIds.required = pilihStaff;
        }

        noticeAudience.addEventListener('change', kemaskiniPenerimaNotis);
        kemaskiniPenerimaNotis();
    }

    const staffForm = document.getElementById('staffForm');
    if (staffForm) {
        const staffDialog = document.getElementById('staffDialog');
        const storeUrl = staffForm.action;
        const staffRole = document.getElementById('staffRole');
        const staffPosition = document.getElementById('staffPosition');
        const staffVersion = document.getElementById('staffVersion');
        const readStaffFormValues = () => new URLSearchParams(new FormData(staffForm)).toString();
        let originalStaffValues = null;

        // Bandingkan hanya medan yang dihantar, termasuk kata laluan baharu jika diisi.
        staffForm.addEventListener('submit', (event) => {
            if (originalStaffValues === null || readStaffFormValues() !== originalStaffValues
                || typeof window.showSystemAlert !== 'function') {
                return;
            }

            event.preventDefault();
            window.showSystemAlert({
                target: staffDialog,
                icon: 'info',
                title: 'Tiada perubahan dibuat',
                text: 'Tiada perubahan dibuat pada maklumat staf.',
                confirmButtonText: 'OK',
            });
        });

        function tunjukTandaWajib(isTambah) {
            staffForm.querySelectorAll('.staff-required-mark').forEach((mark) => {
                mark.hidden = !isTambah;
            });
        }

        function bukaTambah() {
            originalStaffValues = null;
            staffForm.reset();
            staffForm.action = storeUrl;
            document.getElementById('staffMethod').value = '';
            staffVersion.disabled = true;
            document.getElementById('staffDialogTitle').textContent = 'Tambah Staf IT';
            staffPosition.required = true;
            staffRole.disabled = false;
            document.getElementById('staffPassword').required = true;
            tunjukTandaWajib(true);
            staffDialog.showModal();
        }

        function bukaKemaskini(button) {
            // Biarkan maklumat staf terbuka di belakang borang kemas kini.
            staffForm.reset();
            staffForm.action = staffForm.dataset.updateUrl.replace('__STAFF_ID__', button.dataset.id);
            document.getElementById('staffMethod').value = 'PUT';
            staffVersion.value = button.dataset.staffVersion;
            staffVersion.disabled = false;
            document.getElementById('staffDialogTitle').textContent = 'Kemaskini Maklumat Staf IT';
            document.getElementById('staffName').value = button.dataset.name;
            staffPosition.value = button.dataset.position;
            staffPosition.required = false;
            staffRole.value = button.dataset.role;
            staffRole.disabled = button.dataset.ownAccount === '1';
            document.getElementById('staffEmail').value = button.dataset.email;
            document.getElementById('staffPhone').value = button.dataset.phone;
            document.getElementById('staffStatus').value = button.dataset.status;
            document.getElementById('staffPassword').required = false;
            tunjukTandaWajib(false);
            originalStaffValues = readStaffFormValues();
            staffDialog.showModal();
        }
        // Butang yang dimuat semula melalui carian menggunakan pendengar yang sama.
        document.addEventListener('click', function (event) {
            const edit = event.target.closest('[data-edit-staff]');
            if (edit) {
                bukaKemaskini(edit);
            } else if (event.target.closest('[data-create-staff]')) {
                bukaTambah();
            }
        });
    }
}
