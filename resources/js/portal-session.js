// Semak sesi sebelum menunjukkan semula portal yang dipulihkan daripada cache sejarah.

// Pasang kawalan yang menyemak sesi staf apabila pelayar memulihkan halaman lama.
export function initPortalSessionGuard() {
    const checkUrl = document.querySelector('meta[name="portal-session-check"]')?.content;
    const marker = document.querySelector('meta[name="portal-session-marker"]')?.content;
    const loginUrl = document.querySelector('meta[name="portal-session-login"]')?.content;

    if (!checkUrl || !marker || !loginUrl) {
        console.error('Tetapan semakan sesi portal tidak lengkap.');
        return;
    }

    let guard;
    let activeRequest;

    // Lindungi kandungan portal semasa pengesahan sesi berjalan.
    function hidePage() {
        if (!guard) {
            guard = document.createElement('div');
            guard.id = 'portal-session-guard';
            guard.setAttribute('role', 'status');
            document.body.append(guard);
        }
        guard.textContent = 'Menyemak sesi staf...';
        document.documentElement.classList.add('portal-session-verifying');
    }

    // Sahkan halaman masih milik sesi asal sebelum memaparkannya atau mengalih ke log masuk.
    async function checkSession() {
        if (activeRequest) {
            return;
        }
        guard.textContent = 'Menyemak sesi staf...';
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
                window.location.replace(loginUrl);
                return;
            }
            if (response.status !== 204) {
                throw new Error(`Semakan sesi gagal: ${response.status}`);
            }

            document.documentElement.classList.remove('portal-session-verifying');
            guard.remove();
            guard = null;
        } catch (error) {
            if (activeRequest !== request) {
                return;
            }
            console.error('Sesi staf tidak dapat disahkan:', error);
            guard.textContent = 'Sesi tidak dapat disahkan. Semak sambungan dan cuba lagi.';
            const retry = document.createElement('button');
            retry.type = 'button';
            retry.textContent = 'Cuba lagi';
            retry.addEventListener('click', checkSession);
            guard.append(retry);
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
        hidePage();
    });
    window.addEventListener('pageshow', (event) => {
        if (event.persisted) {
            hidePage();
            checkSession();
        }
    });
}

initPortalSessionGuard();
