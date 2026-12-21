// Sediakan kawalan paparan kata laluan dan kiraan aksara untuk borang awam.

// Pasang kawalan yang tersedia pada halaman log masuk atau borang aduan.
export function initPublicFormControls() {
    const toggle = document.querySelector('[data-public-password-toggle]');
    const password = toggle && document.getElementById(toggle.getAttribute('aria-controls'));

    if (password) {
        // Selaraskan jenis input, label butang dan keadaan paparan kata laluan.
        const setPasswordVisibility = (showPassword) => {
            password.type = showPassword ? 'text' : 'password';
            toggle.textContent = showPassword ? 'Sorok' : 'Papar';
            toggle.setAttribute('aria-label', showPassword ? 'Sorok kata laluan' : 'Papar kata laluan');
        };

        // Paparkan kawalan hanya selepas tindakan JavaScript tersedia.
        toggle.hidden = false;
        toggle.addEventListener('click', () => {
            setPasswordVisibility(password.type === 'password');
        });
        window.matchMedia('(max-width: 700px)').addEventListener('change', (event) => {
            if (!event.matches) {
                setPasswordVisibility(false);
            }
        });
    }

    const description = document.getElementById('c_description');
    const count = document.getElementById('complaintDescriptionCount');

    if (description && count) {
        // Kemas kini bilangan aksara perihal berbanding had borang.
        const updateCount = () => {
            count.textContent = `${description.value.length} / ${description.maxLength} aksara`;
        };
        updateCount();
        count.hidden = false;
        description.addEventListener('input', updateCount);
        window.addEventListener('pageshow', updateCount);
    }
}
