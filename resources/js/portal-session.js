// Semak sesi selepas log keluar dan sebelum portal lama ditunjukkan semula.

import { initPortalLogoutLoading } from './portal-logout-loading.js';

const logoutSignalKey = 'mdm:portal:logout';

// Pasang kawalan yang menyemak sesi staf apabila pelayar memulihkan halaman lama.
export function initPortalSessionGuard() {
    const checkUrl = document.querySelector('meta[name="portal-session-check"]')?.content;
    const marker = document.querySelector('meta[name="portal-session-marker"]')?.content;
    const loginUrl = document.querySelector('meta[name="portal-session-login"]')?.content;

    if (!checkUrl || !marker || !loginUrl) {
        console.error('Tetapan semakan sesi portal tidak lengkap.');
        initPortalLogoutLoading(document, window);
        return;
    }

    let guard;
    let activeRequest;
    let restoreLogoutButtons;
    let submittingLogout = false;
    let leaving = false;

    // Lindungi kandungan portal semasa pengesahan sesi berjalan.
    function hidePage() {
        if (!guard) {
            guard = document.createElement('dialog');
            guard.id = 'portal-session-guard';
            guard.setAttribute('aria-label', 'Semakan sesi staf');
            guard.addEventListener('cancel', (event) => event.preventDefault());
            document.body.append(guard);
        }
        guard.textContent = 'Menyemak sesi staf...';
        document.documentElement.classList.add('portal-session-verifying');
        if (!guard.open) {
            guard.showModal();
        }
    }

    function goToLogin(notifyOtherTabs = false) {
        if (leaving) {
            return;
        }
        leaving = true;
        activeRequest?.abort();
        activeRequest = null;
        if (notifyOtherTabs) {
            try {
                window.localStorage.setItem(logoutSignalKey, marker);
                window.localStorage.removeItem(logoutSignalKey);
            } catch {
                // Tab asal masih boleh keluar jika pelayar menyekat storan.
            }
        }
        window.location.replace(loginUrl);
    }

    // Kekalkan satu POST dan semak sesi tanpa mengikuti alihan HTML daripada POST itu.
    async function submitLogout(form, restoreButtons) {
        submittingLogout = true;
        restoreLogoutButtons = restoreButtons;
        const request = new AbortController();
        const timeout = window.setTimeout(() => request.abort(), 15000);
        try {
            await fetch(form.action, {
                method: 'POST',
                body: new FormData(form),
                credentials: 'same-origin',
                redirect: 'manual',
                signal: request.signal,
            });
        } catch {
            // Server mungkin sudah tamatkan sesi walaupun respons tidak sampai.
        } finally {
            window.clearTimeout(timeout);
            submittingLogout = false;
        }
        checkSession();
    }

    function restorePage() {
        document.documentElement.classList.remove('portal-session-verifying');
        guard?.close();
        guard?.remove();
        guard = null;
        restoreLogoutButtons?.();
        restoreLogoutButtons = null;
    }

    function showGuardAction(message, label, action) {
        hidePage();
        guard.textContent = message;
        const button = document.createElement('button');
        button.type = 'button';
        button.textContent = label;
        button.addEventListener('click', () => {
            if (!leaving) {
                action();
            }
        });
        guard.append(button);
        button.focus();
    }

    // Sahkan halaman masih milik sesi asal sebelum memaparkannya atau mengalih ke log masuk.
    async function checkSession() {
        if (activeRequest || submittingLogout || leaving) {
            return;
        }
        if (guard) {
            guard.textContent = 'Menyemak sesi staf...';
        }
        const request = new AbortController();
        activeRequest = request;
        const timeout = window.setTimeout(() => request.abort(), 15000);

        try {
            const response = await fetch(checkUrl, {
                cache: 'no-store',
                credentials: 'same-origin',
                headers: { Accept: 'application/json', 'X-Portal-Session': marker },
                redirect: 'error',
                signal: request.signal,
            });

            if (activeRequest !== request) {
                return;
            }
            if (response.status === 401 || response.status === 409) {
                goToLogin(response.status === 401 && Boolean(restoreLogoutButtons));
                return;
            }
            if (response.status !== 204) {
                throw new Error(`Semakan sesi gagal: ${response.status}`);
            }

            if (restoreLogoutButtons) {
                showGuardAction('Log keluar belum berjaya. Sesi anda masih aktif.', 'Kembali ke portal', restorePage);
            } else {
                restorePage();
            }
        } catch (error) {
            if (activeRequest !== request) {
                return;
            }
            console.error('Sesi staf tidak dapat disahkan:', error);
            showGuardAction('Sesi tidak dapat disahkan. Semak sambungan dan cuba lagi.', 'Cuba lagi', checkSession);
        } finally {
            window.clearTimeout(timeout);
            if (activeRequest === request) {
                activeRequest = null;
            }
        }
    }

    window.addEventListener('pagehide', () => {
        activeRequest?.abort();
        activeRequest = null;
        document.documentElement.classList.add('portal-session-verifying');
    });
    window.addEventListener('pageshow', (event) => {
        if (event.persisted) {
            leaving = false;
            hidePage();
            checkSession();
        }
    });

    // Tab lain dengan penanda sesi sama hanya membuka borang log masuk.
    window.addEventListener('storage', (event) => {
        if (event.key === logoutSignalKey && event.newValue === marker) {
            goToLogin();
        }
    });

    initPortalLogoutLoading(document, window, submitLogout);
}

initPortalSessionGuard();
