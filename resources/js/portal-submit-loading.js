// Papar keadaan sedang diproses pada borang staf dan notis dalam portal.

import { scheduleSubmitRecovery } from './submit-recovery.js';

// Tukar keadaan butang selepas penghantaran sah dan pulihkannya apabila staf kembali.
export function initPortalSubmitLoading(root, browser) {
    const buttons = Array.from(root.querySelectorAll('[data-submit-loading]'));

    if (buttons.length === 0) {
        return;
    }

    const pendingForms = new Map();

    // Borang simpan staf dan notis kekal di luar senarai yang diganti oleh carian.
    buttons.forEach((button) => {
        const form = button.form;
        const loadingText = button.dataset.loadingText;

        if (!form || !loadingText) {
            throw new Error('Submit button is missing loading-state markup.');
        }

        const originalText = button.textContent;

        // Daftar selepas semakan perubahan staf dan saiz lampiran supaya pembatalan dihormati.
        form.addEventListener('submit', (event) => {
            if (event.defaultPrevented) {
                return;
            }

            if (pendingForms.has(form)) {
                event.preventDefault();
                return;
            }

            const clearRecovery = scheduleSubmitRecovery(form, browser);
            pendingForms.set(form, { button, originalText, clearRecovery });
            button.setAttribute('aria-disabled', 'true');
            button.setAttribute('aria-busy', 'true');
            button.textContent = loadingText;
        });
    });

    // Pulihkan butang apabila pelayar memaparkan semula borang daripada sejarah.
    browser.addEventListener('pageshow', (event) => {
        if (!event.persisted) {
            return;
        }

        for (const { button, originalText, clearRecovery } of pendingForms.values()) {
            clearRecovery();
            button.textContent = originalText;
            button.removeAttribute('aria-disabled');
            button.removeAttribute('aria-busy');
        }
        pendingForms.clear();
    });
}
