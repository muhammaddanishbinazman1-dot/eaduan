// Tunjukkan keadaan log keluar dan sekat penghantaran borang berulang.
export function initPortalLogoutLoading(root, browser, submitLogout) {
    const form = root.querySelector('#dashboard-logout');
    const buttons = Array.from(root.querySelectorAll('[data-portal-logout]'))
        .filter((button) => button.form === form);

    if (!form || buttons.length === 0) {
        return;
    }

    const controls = buttons.map((button) => {
        const label = button.querySelector('[data-logout-label]');
        const loadingText = button.dataset.loadingText;

        if (!label || !loadingText) {
            throw new Error('Logout button is missing loading-state markup.');
        }

        return { button, label, loadingText, originalText: label.textContent };
    });
    let isPending = false;

    function restoreButtons() {
        isPending = false;
        controls.forEach(({ button, label, originalText }) => {
            button.disabled = false;
            button.removeAttribute('aria-disabled');
            button.removeAttribute('aria-busy');
            label.textContent = originalText;
        });
    }

    form.addEventListener('submit', (event) => {
        if (event.defaultPrevented) {
            return;
        }

        if (isPending) {
            event.preventDefault();
            return;
        }

        isPending = true;
        controls.forEach(({ button, label, loadingText }) => {
            button.disabled = true;
            button.setAttribute('aria-disabled', 'true');
            button.setAttribute('aria-busy', 'true');
            label.textContent = loadingText;
        });

        if (submitLogout) {
            event.preventDefault();
            submitLogout(form, restoreButtons);
        }
    });

    browser.addEventListener('pageshow', (event) => {
        if (!event.persisted || !isPending) {
            return;
        }

        restoreButtons();
    });
}
