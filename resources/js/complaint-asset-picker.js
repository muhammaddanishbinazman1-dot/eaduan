const picker = document.querySelector('[data-asset-picker]');

if (picker instanceof HTMLElement) {
    // Dapatkan kawalan carian, senarai aset dan borang.
    const input = picker.querySelector('.asset-picker-input');
    const toggle = picker.querySelector('.asset-picker-toggle');
    const panel = picker.querySelector('.asset-picker-panel');
    const listbox = picker.querySelector('[role="listbox"]');
    const emptyMessage = picker.querySelector('.asset-picker-empty');
    const selectionMessage = picker.querySelector('[data-asset-selection]');
    const form = input?.form;
    const options = Array.from(picker.querySelectorAll('.asset-picker-option'));

    if (
        input instanceof HTMLInputElement
        && toggle instanceof HTMLButtonElement
        && panel instanceof HTMLElement
        && listbox instanceof HTMLElement
        && emptyMessage instanceof HTMLElement
        && selectionMessage instanceof HTMLElement
        && form instanceof HTMLFormElement
    ) {
        let activeOptionIndex = -1;

        const visibleOptions = () => options.filter((option) => !option.hidden);

        // Tunjukkan maklumat aset selepas kod yang sah dipilih.
        const updateSelectionMessage = () => {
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

        // Tapis senarai mengikut kod siri atau nama aset.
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

        // Buka atau tutup senarai pilihan.
        const openPicker = (searchTerm = '') => {
            panel.hidden = false;
            input.setAttribute('aria-expanded', 'true');
            toggle.setAttribute('aria-expanded', 'true');
            filterOptions(searchTerm);
        };

        const closePicker = () => {
            panel.hidden = true;
            input.setAttribute('aria-expanded', 'false');
            toggle.setAttribute('aria-expanded', 'false');
            activeOptionIndex = -1;
            input.removeAttribute('aria-activedescendant');
            options.forEach((option) => option.classList.remove('is-active'));
        };

        // Gerakkan pilihan aktif dan kekalkan dalam kawasan yang kelihatan.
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

        const selectOption = (option) => {
            input.value = option.dataset.assetValue;
            input.setCustomValidity('');
            updateSelectionMessage();
            closePicker();
            input.focus();
            closePicker();
        };

        input.addEventListener('focus', () => openPicker());
        input.addEventListener('input', () => {
            input.setCustomValidity('');
            openPicker(input.value);
        });

        input.addEventListener('keydown', (event) => {
            if (event.key === 'ArrowDown') {
                event.preventDefault();

                if (panel.hidden) {
                    openPicker();
                }

                activateOption(activeOptionIndex + 1);
            } else if (event.key === 'ArrowUp') {
                event.preventDefault();

                if (panel.hidden) {
                    openPicker();
                    activateOption(visibleOptions().length - 1);
                } else {
                    activateOption(activeOptionIndex - 1);
                }
            } else if (event.key === 'Enter' && !panel.hidden && activeOptionIndex >= 0) {
                event.preventDefault();
                selectOption(visibleOptions()[activeOptionIndex]);
            } else if (event.key === 'Escape') {
                closePicker();
            } else if (event.key === 'Tab') {
                closePicker();
            }
        });

        toggle.addEventListener('click', () => {
            if (panel.hidden) {
                input.focus();
                openPicker();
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

        // Pastikan kod yang dihantar wujud dalam senarai aset.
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
                input.focus();
                openPicker(input.value);
                return;
            }

            closePicker();
        });

        updateSelectionMessage();
    }
}
