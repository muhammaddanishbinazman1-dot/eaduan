// Mulakan modul portal mengikut halaman, termasuk carian, notis dan maklum balas SweetAlert2.

import SweetAlert from 'sweetalert2';
import 'sweetalert2/dist/sweetalert2.min.css';
import '../css/shared/sweetalert-buttons.css';
import { showLoginAlerts } from './login-alerts.js';
import { initPortalDeleteConfirmations } from './portal-delete-confirmations.js';
import { initPortalHeader } from './portal-header.js';
import { initPortalNotifications } from './portal-notifications.js';
import { initNoticeAttachments } from './notice-attachments.js';
import { initPortalSearch } from './portal-search.js';
import { initComplaintDetails } from './complaint-details.js';
import { initComplaintList } from './complaint-list.js';
import { initStaffPage } from './staff-page.js';
import { initPortalSubmitLoading } from './portal-submit-loading.js';
import { initAssetComplaintOptionLabels, initAssetInteractions } from './asset-interactions.js';
import { initReportAnalysis, initReportRows } from './report/index.js';
import { createSystemAlertQueue } from './system-alerts.js';

const sweetAlertClasses = {
    confirmButton: 'btn btn-primary app-swal-confirm',
};
export const Swal = SweetAlert.mixin({ customClass: sweetAlertClasses });
export const showSystemAlert = createSystemAlertQueue(Swal);

window.Swal = Swal;
window.showSystemAlert = showSystemAlert;

if (document.body.classList.contains('staff-page')) {
    initStaffPage();
}

if (document.body.classList.contains('complaint-page')) {
    initComplaintList();
}

showLoginAlerts(Swal);

// Mesej alert slpas login berjaya 
const loginSuccessMessage = document.body.dataset.loginSuccessMessage;

const dashboardError = document.body.dataset.dashboardError;

if (dashboardError) {
    showSystemAlert({
        icon: 'error',
        title: 'Ralat',
        text: dashboardError,
        confirmButtonText: 'OK',
    });
}

if (loginSuccessMessage) {
    showSystemAlert({
        icon: 'success',
        iconColor: '#198754',
        title: 'Log Masuk Berjaya',
        text: loginSuccessMessage,
        confirmButtonText: 'OK',
        allowOutsideClick: false,
        allowEscapeKey: false,
        customClass: {
            ...sweetAlertClasses,
            popup: 'login-success-popup',
            icon: 'login-success-icon',
            title: 'login-success-title',
            htmlContainer: 'login-success-message',
        },
    });
}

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

const noticeSuccessMessage = document.body.dataset.noticeSuccess;

if (noticeSuccessMessage && !document.body.classList.contains('staff-page')) {
    Swal.fire({
        icon: 'success',
        iconColor: '#198754',
        title: 'Notis Berjaya Dihantar',
        text: noticeSuccessMessage,
        confirmButtonText: 'OK',
    });
}

if (document.body.classList.contains('staff-page')) {
    initNoticeAttachments(showSystemAlert);
    initPortalSubmitLoading(document, window);
    // Buka semula dialog notis sebelum SweetAlert supaya fokus kekal dalam dialog.
    const noticeDialog = document.querySelector('#noticeDialog[data-reopen]');
    noticeDialog?.showModal();
    const staffMessages = [
        { text: noticeSuccessMessage, icon: 'success', title: 'Notis Berjaya Dihantar' },
        { text: document.body.dataset.staffCreatedSuccess, icon: 'success', title: 'Staf Berjaya Ditambah' },
        { text: document.body.dataset.staffDeletedSuccess, icon: 'success', title: 'Staf Berjaya Dipadam' },
        { text: document.body.dataset.staffSuccess, icon: 'success', title: 'Kemaskini Berjaya' },
        { text: document.body.dataset.staffSessionError, icon: 'error', title: 'Ralat' },
        {
            text: document.body.dataset.staffError,
            icon: 'error',
            title: document.body.dataset.staffRelatedRecordsError ? 'Padam gagal' : 'Ralat',
        },
    ];

    // Papar mesej staf satu demi satu supaya mesej sebelumnya sempat dibaca.
    const showStaffMessages = async () => {
        for (const message of staffMessages) {
            if (message.text) {
                await Swal.fire({
                    ...message,
                    ...(noticeDialog?.open ? { target: noticeDialog } : {}),
                    ...(message.icon === 'success' ? { iconColor: '#198754' } : {}),
                    confirmButtonText: 'OK',
                });
            }
        }
    };

    showStaffMessages();
}

initAssetInteractions(Swal);
const syncAssetComplaintLabels = initAssetComplaintOptionLabels();

initPortalHeader();

initPortalDeleteConfirmations(Swal);

const refreshLiveSearch = initPortalSearch(showSystemAlert, syncAssetComplaintLabels);
const refreshAssetList = () => {
    document.dispatchEvent(new Event('asset-inventory-refresh'));
    refreshLiveSearch?.();
};
if (document.body.classList.contains('complaint-page')) {
    initComplaintDetails();
}
initPortalNotifications(
    document.body.classList.contains('asset-page') ? refreshAssetList : refreshLiveSearch,
    document.body.classList.contains('asset-page') ? refreshAssetList : undefined,
    Swal,
);

if (document.body.classList.contains('report-page')) {
    const reportFeedback = document.body.dataset.reportFeedback;
    if (reportFeedback) {
        const isSuccess = document.body.dataset.reportFeedbackType === 'success';
        showSystemAlert({
            icon: isSuccess ? 'success' : 'error',
            ...(isSuccess ? { iconColor: '#198754' } : {}),
            title: isSuccess ? 'Berjaya' : 'Ralat',
            text: reportFeedback,
            confirmButtonText: 'OK',
        });
    }
    // Gabungkan kegagalan carta serentak dalam satu makluman.
    const chartErrors = new Set();
    let chartErrorScheduled = false;
    // Gabungkan ralat carta yang tiba serentak dalam satu makluman.
    const showChartError = (element) => {
        element.hidden = true;
        chartErrors.add(element);
        if (chartErrorScheduled) {
            return;
        }
        chartErrorScheduled = true;
        queueMicrotask(() => {
            const errors = Array.from(chartErrors);
            chartErrors.clear();
            chartErrorScheduled = false;
            showSystemAlert({
                icon: 'error',
                title: 'Carta gagal dimuatkan',
                text: errors.map((error) => error.textContent.trim()).join('\n'),
                confirmButtonText: 'OK',
            }).catch((alertError) => {
                errors.forEach((error) => { error.hidden = false; });
                console.error('Alert carta gagal dipaparkan:', alertError);
            });
        });
    };

    initReportAnalysis(showSystemAlert, showChartError);
    initReportRows();
}
