// Mulakan maklum balas SweetAlert2 dan kawalan borang awam mengikut halaman.

import SweetAlert from 'sweetalert2';
import 'sweetalert2/dist/sweetalert2.min.css';
import '../css/shared/sweetalert-buttons.css';
import { showLoginAlerts } from './login-alerts.js';
import { initPublicFormControls } from './public-form-controls.js';
import { initPublicSubmitLoading } from './public-submit-loading.js';

const sweetAlertClasses = {
    confirmButton: 'btn btn-primary app-swal-confirm',
};
const Swal = SweetAlert.mixin({ customClass: sweetAlertClasses });

window.Swal = Swal;
initPublicFormControls();
initPublicSubmitLoading();
showLoginAlerts(Swal);

// Papar satu makluman yang berkaitan dengan permintaan borang aduan semasa.
if (document.body.classList.contains('portal-complaint')) {
    const entryNotice = JSON.parse(document.body.dataset.entryNotice || 'null');
    const complaintSuccess = JSON.parse(document.body.dataset.complaintSuccess || 'null');
    const complaintFailure = JSON.parse(document.body.dataset.complaintFailure || 'null');
    const complaintAlertOptions = {
        confirmButtonText: 'OK',
    };

    if (complaintFailure) {
        Swal.fire({
            ...complaintAlertOptions,
            icon: 'error',
            title: 'Hantar Aduan Gagal',
            text: complaintFailure,
        });
    } else if (entryNotice) {
        Swal.fire({
            ...complaintAlertOptions,
            icon: 'info',
            title: 'Makluman Untuk Pengadu',
            text: entryNotice,
        });
    } else if (complaintSuccess) {
        Swal.fire({
            ...complaintAlertOptions,
            icon: 'success',
            iconColor: '#198754',
            title: 'Aduan Berjaya Dihantar',
            text: complaintSuccess,
        });
    }
}
