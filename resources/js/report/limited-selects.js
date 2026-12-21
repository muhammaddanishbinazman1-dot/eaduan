// Sediakan senarai pilihan aset dan aduan yang boleh ditatal untuk borang laporan.

const visibleRows = 10;
const controls = new WeakMap();
let closeActivePicker;

// Cari medan penapis yang sepadan dengan elemen yang sedang memegang fokus.
export function reportFilterAtFocus(element) {
    return element instanceof HTMLSelectElement ? element : controls.get(element)?.select;
}

// Pulihkan fokus pada kawalan penapis tanpa menggerakkan halaman.
export function focusReportFilter(select) {
    (controls.get(select)?.trigger ?? select)?.focus({ preventScroll: true });
}

// Selaraskan label dan keadaan kawalan dengan medan pilihan dalam borang.
export function syncReportSelects(form) {
    form.querySelectorAll('select').forEach((select) => controls.get(select)?.sync());
}

// Tutup senarai pilihan laporan yang masih terbuka.
export function closeReportSelects() {
    closeActivePicker?.();
}

// Gunakan senarai boleh tatal untuk medan aset dan aduan apabila pilihan melebihi had paparan.
export function enhanceReportSelects(panel) {
    closeReportSelects();
    // Semak panel sebenar supaya laluan select asal berfungsi apabila Popover API tiada.
    if (typeof panel?.showPopover !== 'function') {
        return;
    }

    panel.querySelectorAll('select[name="asset_id"], select[name="complaint_id"]').forEach((select) => {
        // Pilihan kosong kekal tersedia untuk mengosongkan penapis, termasuk selepas respons AJAX.
        if (controls.has(select) || Array.from(select.options).filter((option) => option.value !== '').length <= visibleRows) {
            return;
        }
        enhanceSelect(select);
    });
}

// Bina kawalan pilihan yang mengekalkan medan asal untuk penghantaran borang.
function enhanceSelect(select) {
    const label = select.parentElement;
    const trigger = document.createElement('span');
    const list = document.createElement('div');
    const pickerId = `report-options-${select.name}`;

    trigger.className = 'report-select-trigger';
    trigger.setAttribute('role', 'combobox');
    trigger.setAttribute('aria-label', label.firstChild.textContent.trim());
    trigger.setAttribute('aria-controls', pickerId);
    trigger.setAttribute('aria-expanded', 'false');

    list.id = pickerId;
    list.className = 'report-select-options';
    list.setAttribute('popover', 'auto');
    list.setAttribute('role', 'listbox');
    list.setAttribute('aria-label', trigger.getAttribute('aria-label'));
    list.style.setProperty('--report-select-visible-rows', visibleRows);

    const options = [];
    let activeIndex = -1;
    let pointerWasOpen = false;
    let typeahead = '';
    let lastKeyAt = 0;
    let viewportEvents;
    // Semak sama ada senarai pilihan sedang dipaparkan.
    const isOpen = () => list.matches(':popover-open');

    // Selaraskan teks butang dan keadaan pilihan dengan medan asal.
    const sync = () => {
        trigger.textContent = select.selectedOptions[0]?.text ?? '';
        trigger.title = trigger.textContent;
        trigger.tabIndex = select.disabled ? -1 : 0;
        trigger.setAttribute('aria-disabled', String(select.disabled));
        options.forEach((option, index) => option.setAttribute('aria-selected', String(index === select.selectedIndex)));
        if (select.disabled && isOpen()) {
            list.hidePopover();
        }
    };

    // Tandakan pilihan semasa dan bawa masuk ke ruang yang boleh dilihat.
    const highlight = (index, showHighlight = true) => {
        options[activeIndex]?.classList.remove('is-active');
        activeIndex = Math.min(Math.max(index, 0), options.length - 1);
        const option = options[activeIndex];
        trigger.setAttribute('aria-activedescendant', option.id);
        option.classList.toggle('is-active', showHighlight);
        if (option.offsetTop < list.scrollTop) {
            list.scrollTop = option.offsetTop;
        } else if (option.offsetTop + option.offsetHeight > list.scrollTop + list.clientHeight) {
            list.scrollTop = option.offsetTop + option.offsetHeight - list.clientHeight;
        }
    };

    // Letakkan senarai pilihan supaya ia muat dalam ruang paparan semasa.
    const position = () => {
        const bounds = trigger.getBoundingClientRect();
        const viewport = window.visualViewport;
        const viewportTop = viewport?.offsetTop ?? 0;
        const viewportLeft = viewport?.offsetLeft ?? 0;
        const viewportHeight = viewport?.height ?? document.documentElement.clientHeight;
        const viewportWidth = viewport?.width ?? document.documentElement.clientWidth;
        const below = viewportTop + viewportHeight - bounds.bottom - 8;
        const above = bounds.top - viewportTop - 8;
        const openAbove = below < above;
        const left = Math.max(viewportLeft + 4, bounds.left);
        list.toggleAttribute('data-open-above', openAbove);
        list.style.setProperty('--report-select-room', `${Math.max(0, openAbove ? above : below)}px`);
        list.style.insetInlineStart = `${left}px`;
        list.style.insetBlockStart = `${openAbove ? bounds.top - 4 : bounds.bottom + 4}px`;
        list.style.inlineSize = `${Math.min(bounds.width, viewportLeft + viewportWidth - left - 4)}px`;
    };

    // Tutup senarai pilihan yang terbuka.
    const close = () => {
        if (isOpen()) {
            list.hidePopover();
        }
    };

    // Buka senarai dan sediakan pilihan untuk tetikus atau papan kekunci.
    const open = (fromKeyboard = false) => {
        if (select.disabled || isOpen()) {
            return;
        }
        if (options.length === 0) {
            // Bina pilihan apabila diperlukan supaya halaman tidak merender dua senarai semasa dimuatkan.
            Array.from(select.options).forEach((option, index) => {
                const item = document.createElement('div');
                item.id = `${pickerId}-${index}`;
                item.setAttribute('role', 'option');
                item.setAttribute('aria-selected', String(option.selected));
                item.textContent = option.text;
                item.title = option.text;
                options.push(item);
                list.append(item);
            });
        }
        position();
        list.showPopover({ source: trigger });
        trigger.setAttribute('aria-expanded', 'true');
        // Kekalkan kedudukan pilihan tanpa sorotan awal apabila Kod aset dibuka dengan penuding.
        highlight(select.selectedIndex, fromKeyboard || select.name !== 'asset_id');
        closeActivePicker = close;
        viewportEvents = new AbortController();
        window.addEventListener('resize', close, { signal: viewportEvents.signal });
        window.visualViewport?.addEventListener('resize', close, { signal: viewportEvents.signal });
        window.addEventListener('scroll', (event) => {
            if (event.target !== list) {
                close();
            }
        }, { capture: true, signal: viewportEvents.signal });
    };

    // Tetapkan pilihan pada medan asal dan cetuskan penapisan jika nilainya berubah.
    const choose = (index) => {
        close();
        trigger.focus({ preventScroll: true });
        if (index !== select.selectedIndex) {
            select.selectedIndex = index;
            sync();
            // Gunakan laluan change yang sama supaya parameter dan permintaan AJAX kekal seragam.
            select.dispatchEvent(new Event('change', { bubbles: true }));
        }
    };

    list.addEventListener('beforetoggle', (event) => {
        if (event.newState === 'closed') {
            viewportEvents?.abort();
            if (closeActivePicker === close) {
                closeActivePicker = undefined;
            }
            trigger.setAttribute('aria-expanded', 'false');
            trigger.removeAttribute('aria-activedescendant');
            typeahead = '';
        }
    });

    trigger.addEventListener('pointerdown', () => { pointerWasOpen = isOpen(); });
    trigger.addEventListener('click', (event) => {
        event.preventDefault();
        if (select.disabled) {
            return;
        }
        trigger.focus({ preventScroll: true });
        // Pelayar lama boleh menutup panel sebelum click walaupun medan yang sama ditekan.
        if (isOpen() || (event.detail && pointerWasOpen)) {
            close();
        } else {
            open();
        }
    });

    label.addEventListener('click', (event) => {
        if (event.target === label) {
            event.preventDefault();
            trigger.click();
        }
    });

    list.addEventListener('click', (event) => {
        const index = options.indexOf(event.target);
        event.preventDefault();
        if (index !== -1) {
            choose(index);
        }
    });

    trigger.addEventListener('keydown', (event) => {
        const { key } = event;
        if (key === 'Tab' || key === 'Escape') {
            if (key === 'Escape' && isOpen()) {
                event.preventDefault();
                event.stopPropagation();
            }
            close();
            return;
        }

        const navigation = ['ArrowDown', 'ArrowUp', 'Home', 'End'].includes(key);
        const confirm = key === 'Enter' || key === ' ';
        const printable = key.length === 1 && !event.ctrlKey && !event.metaKey && !event.altKey;
        if (select.disabled || (!navigation && !confirm && !printable)) {
            return;
        }
        event.preventDefault();
        const wasOpen = isOpen();
        open(true);

        if (confirm) {
            if (wasOpen) choose(activeIndex);
        } else if (navigation) {
            if (key === 'Home') highlight(0);
            if (key === 'End') highlight(options.length - 1);
            if (wasOpen && key === 'ArrowDown') highlight(activeIndex + 1);
            if (wasOpen && key === 'ArrowUp') highlight(activeIndex - 1);
        } else {
            const now = performance.now();
            typeahead = (now - lastKeyAt < 600 ? typeahead : '') + key.toLowerCase();
            lastKeyAt = now;
            const match = options.findIndex((option) => option.textContent.toLowerCase().startsWith(typeahead));
            if (match !== -1) highlight(match);
        }
    });

    // Medan asal masih dihantar bersama borang dan kekal tersedia jika popover tiada.
    controls.set(select, { trigger, sync });
    controls.set(trigger, { select });
    select.after(trigger, list);
    select.classList.add('report-select-source');
    sync();
}
