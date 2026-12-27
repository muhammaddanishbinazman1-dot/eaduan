// Urus interaksi senarai Aduan dan buka baris daripada notifikasi.

export function initComplaintList() {
    // Dengar pada dokumen supaya pilihan baharu terus berfungsi selepas hasil carian diganti.
    document.addEventListener('change', function (event) {
        const field = event.target;
        if (field instanceof HTMLSelectElement && field.matches('[data-complaint-page-size]')) {
            field.form?.requestSubmit();
        }
    });

    document.addEventListener('click', function (event) {
        if (!(event.target instanceof Element)) {
            return;
        }

        const row = event.target.closest('.complaint-table-row');
        const interactiveElement = event.target.closest(
            'a, button, input, select, textarea, form, label, details, summary, dialog'
        );

        if (!row || event.target.closest('dialog')) {
            return;
        }

        const isMobile = window.matchMedia('(max-width: 700px)').matches;
        const assetLink = interactiveElement?.matches('a.complaint-asset-link');

        if (interactiveElement && (!isMobile || !assetLink || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey)) {
            return;
        }

        if (!isMobile) {
            window.location.assign(row.dataset.assetUrl);
            return;
        }

        event.preventDefault();
        window.location.assign(row.dataset.mobileAssetUrl);
    });

    // Pergi terus ke baris aduan yang dibuka daripada notifikasi.
    const gotoComplaint = document.body.dataset.gotoComplaint;
    if (gotoComplaint) {
        document.addEventListener('DOMContentLoaded', function () {
            const targetComplaint = document.getElementById(`aduan-${gotoComplaint}`);

            if (targetComplaint) {
                const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
                targetComplaint.scrollIntoView({ behavior: reduceMotion ? 'instant' : 'smooth', block: 'center' });
            }
        });
    }
}
