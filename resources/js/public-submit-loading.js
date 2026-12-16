export function initPublicSubmitLoading() {
    document.querySelectorAll('[data-public-submit-loading]').forEach((button) => {
        const form = button.form;
        const label = button.querySelector('[data-submit-label]');
        const spinner = button.querySelector('[data-submit-spinner]');
        const loadingText = button.dataset.loadingText;

        if (!form || !label || !spinner || !loadingText) {
            throw new Error('Public submit button is missing loading-state markup.');
        }

        form.addEventListener('submit', (event) => {
            if (event.submitter && event.submitter !== button) {
                return;
            }

            if (button.disabled) {
                return;
            }

            button.disabled = true;
            button.setAttribute('aria-busy', 'true');
            label.textContent = loadingText;
            spinner.classList.remove('d-none');
        });
    });
}
