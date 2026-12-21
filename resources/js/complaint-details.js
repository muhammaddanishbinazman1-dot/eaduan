// Buka dialog Butiran Aduan dan muatkan sejarah apabila diminta.

// Daftar tindakan buka, tutup dan cuba lagi untuk dialog Butiran Aduan.
export function initComplaintDetails() {
    const requests = new WeakMap();

    // Ambil sejarah aduan dan urus keadaan memuatkan, tamat sesi atau gagal.
    async function loadHistory(dialog) {
        const panel = dialog.querySelector('[data-complaint-history-url]');
        const status = panel.querySelector('[data-complaint-history-status]');
        const result = panel.querySelector('[data-complaint-history-result]');
        const retry = panel.querySelector('[data-complaint-history-retry]');
        const login = panel.querySelector('[data-complaint-history-login]');

        requests.get(dialog)?.abort();
        const request = new AbortController();
        requests.set(dialog, request);
        const timeout = setTimeout(() => request.abort(), 10000);
        // Pastikan respons masih milik dialog terbuka dan permintaan terkini.
        const isCurrent = () => dialog.open && dialog.isConnected && requests.get(dialog) === request;

        result.replaceChildren();
        result.setAttribute('aria-busy', 'true');
        status.textContent = 'Memuatkan sejarah…';
        retry.hidden = true;
        login.hidden = true;

        try {
            const response = await fetch(panel.dataset.complaintHistoryUrl, {
                signal: request.signal,
                redirect: 'error',
            });
            if (!isCurrent()) return;

            if (response.status === 401) {
                status.textContent = 'Sesi tidak lagi sah.';
                login.hidden = false;
                return;
            }
            if (!response.ok) throw new Error('Sejarah aduan tidak tersedia.');

            const page = new DOMParser().parseFromString(await response.text(), 'text/html');
            const history = page.querySelector('[data-complaint-history-content]');
            if (!history) throw new Error('Respons sejarah aduan tidak sah.');

            if (isCurrent()) {
                result.replaceChildren(history);
                status.textContent = '';
            }
        } catch {
            if (isCurrent()) {
                status.textContent = 'Sejarah tidak dapat dimuatkan.';
                retry.hidden = false;
            }
        } finally {
            clearTimeout(timeout);
            if (requests.get(dialog) === request) {
                requests.delete(dialog);
                result.removeAttribute('aria-busy');
            }
        }
    }

    // Delegasi klik memastikan dialog masih berfungsi selepas senarai diganti oleh carian atau Reverb.
    document.addEventListener('click', (event) => {
        const toggle = event.target.closest?.('.complaint-details-toggle');
        if (toggle) {
            const dialog = document.getElementById(toggle.getAttribute('aria-controls'));
            if (dialog instanceof HTMLDialogElement && !dialog.open) {
                dialog.showModal();
                void loadHistory(dialog);
            }
        } else if (event.target.closest?.('[data-complaint-history-retry]')) {
            const dialog = event.target.closest('.complaint-details-dialog');
            if (dialog?.open) void loadHistory(dialog);
        }
    });

    document.addEventListener('close', (event) => {
        const dialog = event.target;
        // Respons yang tiba selepas dialog ditutup tidak boleh mengubah kandungan dialog.
        if (dialog.matches?.('.complaint-details-dialog') && !dialog.open) {
            requests.get(dialog)?.abort();
            dialog.querySelector('[data-complaint-history-result]').replaceChildren();
        }
    }, true);
}
