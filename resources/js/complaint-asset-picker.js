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
    const options = Array.from(picker.querySelectorAll('.asset-picker-option'));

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

        // Ambil pilihan yang masih dipaparkan selepas carian.
        const visibleOptions = () => options.filter((option) => !option.hidden);

        // Papar aset yang dipilih dan tunjuk butang kosongkan carian apabila medan berisi.
        const updateSelectionMessage = () => {
            reset.hidden = input.value === '';
            const selectedOption = options.find((option) => option.dataset.assetValue === input.value.trim());

            if (!selectedOption) {
                selectionMessage.hidden = true;
                selectionMessage.textContent = '';
                options.forEach((option) => option.setAttribute('aria-selected', 'false'));
                return;
            }

            const assetName = selectedOption.querySelector('.asset-picker-name')?.textContent?.trim() ?? '';

            selectionMessage.textContent = `Aset dipilih: ${selectedOption.dataset.assetValue} (${assetName})`;
            selectionMessage.hidden = false;
            options.forEach((option) => {
                option.setAttribute('aria-selected', String(option === selectedOption));
            });
        };

        // Tapis pilihan mengikut kod atau nama aset dan kemas kini mesej jika tiada padanan.
        const filterOptions = (searchTerm) => {
            const normalizedSearchTerm = searchTerm.trim().toLocaleLowerCase();
            let visibleOptionCount = 0;

            options.forEach((option) => {
                const matches = option.textContent.toLocaleLowerCase().includes(normalizedSearchTerm);

                option.hidden = !matches;
                option.classList.remove('is-active');

                if (matches) {
                    visibleOptionCount += 1;
                }
            });

            emptyMessage.hidden = visibleOptionCount > 0;
            activeOptionIndex = -1;
            input.removeAttribute('aria-activedescendant');
            updateSelectionMessage();
        };

        // Buka senarai pilihan dan maklumkan keadaannya kepada pembaca skrin.
        const openPicker = () => {
            panel.hidden = false;
            input.setAttribute('aria-expanded', 'true');
            toggle.setAttribute('aria-expanded', 'true');
            filterOptions(input.value);
        };

        // Tutup senarai pilihan dan kosongkan penanda pilihan aktif.
        const closePicker = () => {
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
            // Tapis selepas pengguna membuka senarai melalui butang anak panah.
            if (panel.hidden) {
                updateSelectionMessage();
            } else {
                filterOptions(input.value);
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

        options.forEach((option) => {
            option.addEventListener('click', () => selectOption(option));
        });

        document.addEventListener('pointerdown', (event) => {
            if (event.target instanceof Node && !picker.contains(event.target)) {
                closePicker();
            }
        });

        // Pastikan kod aset yang ingin dihantar wujud dalam senarai aset.
        form.addEventListener('submit', (event) => {
            input.value = input.value.trim();
            const selectedAssetExists = options.some((option) => option.dataset.assetValue === input.value);

            input.setCustomValidity(
                selectedAssetExists || input.value === ''
                    ? ''
                    : 'Sila pilih kod aset yang tersenarai.'
            );

            if (!selectedAssetExists) {
                event.preventDefault();
                input.reportValidity();
                input.focus({ preventScroll: true });
                return;
            }

            closePicker();
        });

        updateSelectionMessage();
    }
}
