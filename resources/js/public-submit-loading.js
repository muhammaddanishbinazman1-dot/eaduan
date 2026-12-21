// Papar animasi pemprosesan semasa staf log masuk atau pengguna menghantar aduan.

import { scheduleSubmitRecovery } from './submit-recovery.js';

// Pasang penunjuk pemprosesan untuk borang awam yang mempunyai kawalan tersebut.
export function initPublicSubmitLoading() {
    document.querySelectorAll('[data-public-submit-loading]').forEach((button) => {
        const form = button.form;
        const label = button.querySelector('[data-submit-label]');
        const spinner = button.querySelector('[data-submit-spinner]');
        const loadingText = button.dataset.loadingText;

        if (!form || !label || !spinner || !loadingText) {
            throw new Error('Public submit button is missing loading-state markup.');
        }

        const originalLabelNodes = Array.from(label.childNodes);
        const originalBusy = button.getAttribute('aria-busy');
        let submitting = false;
        let clearRecovery;

        // Semak selepas pengesah pada borang berpeluang membatalkan penghantaran.
        document.addEventListener('submit', (event) => {
            if (event.target !== form || event.defaultPrevented) {
                return;
            }

            if (submitting) {
                event.preventDefault();
                return;
            }

            if (button.disabled || (event.submitter && event.submitter !== button)) {
                return;
            }

            submitting = true;
            button.disabled = true;
            button.setAttribute('aria-busy', 'true');
            label.textContent = loadingText;
            spinner.classList.remove('d-none');
            clearRecovery = scheduleSubmitRecovery(form, window);
        });

        // Pelayar boleh memulihkan DOM bersama keadaan sibuk apabila pengguna menekan Back.
        window.addEventListener('pageshow', (event) => {
            if (!event.persisted || !submitting) {
                return;
            }

            submitting = false;
            clearRecovery();
            button.disabled = false;
            if (originalBusy === null) {
                button.removeAttribute('aria-busy');
            } else {
                button.setAttribute('aria-busy', originalBusy);
            }
            label.replaceChildren(...originalLabelNodes);
            spinner.classList.add('d-none');
        });
    });
}
