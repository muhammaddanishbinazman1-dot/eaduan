// Urus carian dan pemilihan kod aset dalam borang aduan awam.

const picker = document.querySelector('[data-asset-picker]');

if (picker instanceof HTMLElement) {
    // Dapatkan kawalan carian, senarai aset dan borang.
    const input = picker.querySelector('.asset-picker-input');
    const reset = picker.querySelector('.asset-picker-reset');
    const toggle = picker.querySelector('.asset-picker-toggle');
    const panel = picker.querySelector('.asset-picker-panel');
    const listbox = picker.querySelector('[role="listbox"]');
    const emptyMessage = picker.querySelector('.asset-picker-empty');
    const selectionMessage = picker.querySelector('[data-asset-selection]');
    const form = input?.form;
    let options = Array.from(picker.querySelectorAll('.asset-picker-option'));

    if (
        input instanceof HTMLInputElement
        && reset instanceof HTMLButtonElement
        && toggle instanceof HTMLButtonElement
        && panel instanceof HTMLElement
        && listbox instanceof HTMLElement
        && emptyMessage instanceof HTMLElement
        && selectionMessage instanceof HTMLElement
        && form instanceof HTMLFormElement
    ) {
        let activeOptionIndex = -1;
        let selectedAsset = picker.dataset.previousAsset ? JSON.parse(picker.dataset.previousAsset) : null;
        let searchTimer;
        let searchRequest;

        const stopSearch = () => {
            clearTimeout(searchTimer);
            searchRequest?.abort();
            searchRequest = null;
        };

        // Ambil pilihan yang masih dipaparkan selepas carian.
        const visibleOptions = () => options.filter((option) => !option.hidden);

        // Papar aset yang dipilih dan tunjuk butang kosongkan carian apabila medan berisi.
        const updateSelectionMessage = () => {
            reset.hidden = input.value === '';
            const code = input.value.trim();
            const selectedOption = options.find((option) => option.dataset.assetValue === code);
            if (selectedOption) {
                selectedAsset = {
                    asset_ID: code,
                    asset_name: selectedOption.querySelector('.asset-picker-name').textContent,
                };
            }

            if (selectedAsset?.asset_ID !== code) {
                selectedAsset = null;
                selectionMessage.hidden = true;
                selectionMessage.textContent = '';
                options.forEach((option) => option.setAttribute('aria-selected', 'false'));
                return;
            }

            selectionMessage.textContent = `Aset dipilih: ${selectedAsset.asset_ID} (${selectedAsset.asset_name})`;
            selectionMessage.hidden = false;
            options.forEach((option) => {
                option.setAttribute('aria-selected', String(option === selectedOption));
            });
        };

        // Ambil hasil terkini tanpa menggantikan pilihan dengan respons carian terdahulu.
        const searchAssets = (delay = 0) => {
            stopSearch();
            const term = input.value.trim();
            options = [];
            listbox.replaceChildren();
            emptyMessage.textContent = 'Memuatkan senarai aset…';
            emptyMessage.hidden = false;
            activeOptionIndex = -1;
            input.removeAttribute('aria-activedescendant');
            searchTimer = setTimeout(async () => {
                if (panel.hidden) return;

                const request = new AbortController();
                searchRequest = request;
                const url = new URL(picker.dataset.searchUrl, window.location.href);
                url.searchParams.set('q', term);

                try {
                    const response = await fetch(url, {
                        headers: { Accept: 'application/json' },
                        signal: request.signal,
                    });
                    if (!response.ok) throw new Error('Carian aset gagal.');
                    const assets = await response.json();
                    if (searchRequest !== request || panel.hidden || input.value.trim() !== term) return;

                    options = assets.map((asset, index) => {
                        const button = document.createElement('button');
                        button.className = 'asset-picker-option';
                        button.id = `asset-option-${index}`;
                        button.type = 'button';
                        button.setAttribute('role', 'option');
                        button.dataset.assetValue = asset.asset_ID;
                        const code = document.createElement('span');
                        code.className = 'asset-picker-code';
                        code.textContent = asset.asset_ID;
                        const name = document.createElement('span');
                        name.className = 'asset-picker-name';
                        name.textContent = asset.asset_name;
                        button.append(code, name);
                        return button;
                    });
                    listbox.replaceChildren(...options);
                    emptyMessage.textContent = 'Tiada aset sepadan dengan carian.';
                    emptyMessage.hidden = options.length > 0;
                    updateSelectionMessage();
                } catch {
                    if (searchRequest === request && !request.signal.aborted) {
                        emptyMessage.textContent = 'Carian aset gagal. Buka semula senarai atau taip untuk cuba lagi.';
                    }
                }
            }, delay);
        };

        // Buka senarai pilihan dan maklumkan keadaannya kepada pembaca skrin.
        const openPicker = () => {
            panel.hidden = false;
            input.setAttribute('aria-expanded', 'true');
            toggle.setAttribute('aria-expanded', 'true');
            searchAssets();
        };

        // Tutup senarai pilihan dan kosongkan penanda pilihan aktif.
        const closePicker = () => {
            stopSearch();
            panel.hidden = true;
            input.setAttribute('aria-expanded', 'false');
            toggle.setAttribute('aria-expanded', 'false');
            activeOptionIndex = -1;
            input.removeAttribute('aria-activedescendant');
            options.forEach((option) => option.classList.remove('is-active'));
        };

        // Tandakan pilihan aktif semasa staf menggunakan papan kekunci.
        const activateOption = (index) => {
            const availableOptions = visibleOptions();

            if (availableOptions.length === 0) {
                return;
            }

            activeOptionIndex = (index + availableOptions.length) % availableOptions.length;
            const activeOption = availableOptions[activeOptionIndex];

            options.forEach((option) => option.classList.remove('is-active'));
            activeOption.classList.add('is-active');
            input.setAttribute('aria-activedescendant', activeOption.id);
            activeOption.scrollIntoView({ block: 'nearest' });
        };

        // Isi kod aset yang dipilih, tutup senarai dan pulihkan fokus pada carian.
        const selectOption = (option) => {
            input.value = option.dataset.assetValue;
            input.setCustomValidity('');
            updateSelectionMessage();
            closePicker();
            input.focus();
        };

        input.addEventListener('input', () => {
            input.setCustomValidity('');
            updateSelectionMessage();
            // Tapis selepas pengguna membuka senarai melalui butang anak panah.
            if (!panel.hidden) {
                searchAssets(200);
            }
        });

        reset.addEventListener('click', () => {
            input.value = '';
            input.dispatchEvent(new Event('input', { bubbles: true }));
            input.focus({ preventScroll: true });
        });

        input.addEventListener('keydown', (event) => {
            if (event.key === 'ArrowDown' && !panel.hidden) {
                event.preventDefault();
                activateOption(activeOptionIndex + 1);
            } else if (event.key === 'ArrowUp' && !panel.hidden) {
                event.preventDefault();
                activateOption(activeOptionIndex < 0 ? visibleOptions().length - 1 : activeOptionIndex - 1);
            } else if (event.key === 'Enter' && !panel.hidden && activeOptionIndex >= 0) {
                event.preventDefault();
                selectOption(visibleOptions()[activeOptionIndex]);
            } else if (event.key === 'Escape') {
                closePicker();
            } else if (event.key === 'Tab') {
                closePicker();
            }
        });

        toggle.addEventListener('click', (event) => {
            if (panel.hidden) {
                openPicker();
                // Buka senarai supaya pengguna boleh memilih aset dengan papan kekunci.
                if (event.detail === 0) {
                    input.focus({ preventScroll: true });
                }
            } else {
                closePicker();
            }
        });

        listbox.addEventListener('click', (event) => {
            const option = event.target.closest('.asset-picker-option');
            if (options.includes(option)) selectOption(option);
        });

        document.addEventListener('pointerdown', (event) => {
            if (event.target instanceof Node && !picker.contains(event.target)) {
                closePicker();
            }
        });

        // Pelayan menyemak kod yang ditaip walaupun carian belum pernah dibuka.
        form.addEventListener('submit', () => {
            input.value = input.value.trim();
            closePicker();
        });

        updateSelectionMessage();
    }
}
