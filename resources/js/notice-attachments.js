// Urus pilihan lampiran imej dan PDF sebelum borang notis dihantar.

// Sediakan pemilihan fail, semakan had dan senarai lampiran yang boleh dibuang.
export function initNoticeAttachments(showSystemAlert) {
    const input = document.getElementById('noticeImages');
    const count = document.getElementById('noticeImageCount');
    const error = document.getElementById('noticeAttachmentError');
    const list = document.getElementById('noticeImageList');
    const pdfInput = document.getElementById('noticePdf');
    const pdfList = document.getElementById('noticePdfList');
    const removeIcon = document.getElementById('noticeAttachmentRemoveIcon');
    const form = input?.form;

    if (!form || !count || !error || !list || !pdfInput || !pdfList || !removeIcon) {
        return;
    }

    const maxFiles = Number(input.dataset.maxFiles);
    const maxFileBytes = Number(input.dataset.maxFileBytes);
    const maxPostBytes = Number(form.dataset.maxPostBytes);
    // Tukar saiz fail kepada teks MB untuk dipaparkan pada borang.
    const formatMegabytes = (bytes) => `${(bytes / 1048576).toLocaleString('ms-MY', { maximumFractionDigits: 2 })} MB`;
    const files = Array.from(input.files);

    // Salin pilihan imej semasa ke input fail supaya ia dihantar bersama borang.
    const syncInput = () => {
        const transfer = new DataTransfer();
        files.forEach((file) => transfer.items.add(file));
        input.files = transfer.files;
    };

    // Papar masalah lampiran dalam dialog dan gunakan mesej teks jika alert gagal.
    const showError = (message) => {
        error.hidden = true;
        if (message) {
            // Letakkan alert di dalam dialog aktif supaya ia boleh dicapai melalui papan kekunci.
            showSystemAlert({
                target: form.closest('dialog') || document.body,
                icon: 'warning',
                title: 'Semak lampiran notis',
                text: message,
                confirmButtonText: 'OK',
            }).catch(() => {
                error.textContent = message;
                error.hidden = false;
            });
        }
    };

    // Bina satu baris lampiran dengan nama, saiz dan butang buang.
    const createFileItem = (file, removeFile) => {
        const item = document.createElement('li');
        const name = document.createElement('span');
        name.textContent = `${file.name} (${formatMegabytes(file.size)})`;
        const remove = document.createElement('button');
        remove.type = 'button';
        remove.className = 'urus-btn';
        remove.append(removeIcon.content.cloneNode(true));
        remove.title = 'Buang fail';
        remove.setAttribute('aria-label', `Buang ${file.name}`);
        remove.addEventListener('click', removeFile);
        item.append(name, remove);

        return item;
    };

    // Kemas kini kiraan dan senarai imej yang sudah dipilih.
    const renderImages = () => {
        count.textContent = `${files.length}/${maxFiles} gambar dipilih`;
        count.hidden = false;
        list.replaceChildren();
        list.hidden = files.length === 0;

        files.forEach((file, index) => {
            list.append(createFileItem(file, () => {
                files.splice(index, 1);
                syncInput();
                showError('');
                renderImages();
                input.focus();
            }));
        });
    };

    // Semak fail baharu dan gabungkan pilihan yang layak dengan imej sedia ada.
    const updateImages = () => {
        const warnings = new Set();
        for (const file of input.files) {
            if (files.some((selected) => selected.name === file.name
                && selected.size === file.size && selected.lastModified === file.lastModified)) {
                warnings.add(`${file.name} sudah dipilih.`);
            } else if (files.length >= maxFiles) {
                warnings.add(`Maksimum ${maxFiles} gambar. Buang satu gambar untuk menambah yang lain.`);
                break;
            } else if (!/\.(jpe?g|png)$/i.test(file.name)) {
                warnings.add(`${file.name} mestilah gambar JPG atau PNG.`);
            } else if (file.size > maxFileBytes) {
                warnings.add(`${file.name} melebihi had ${formatMegabytes(maxFileBytes)}.`);
            } else {
                files.push(file);
            }
        }

        syncInput();
        renderImages();
        showError([...warnings].join(' '));
    };

    try {
        syncInput();
        input.addEventListener('change', updateImages);
        renderImages();
    } catch {
        // Pelayar tanpa DataTransfer masih boleh memilih semua gambar sekali gus.
    }

    // Papar PDF yang dipilih dan sediakan butang untuk membuangnya.
    const renderPdf = () => {
        const file = pdfInput.files[0];
        pdfList.replaceChildren();
        pdfList.hidden = !file;

        if (file) {
            pdfList.append(createFileItem(file, () => {
                pdfInput.value = '';
                renderPdf();
                showError('');
                pdfInput.focus();
            }));
        }
    };

    pdfInput.addEventListener('change', () => {
        const file = pdfInput.files[0];
        let warning = '';

        // Semakan kandungan PDF dibuat oleh pelayan. Semakan ini memberi maklum balas segera.
        if (file && !/\.pdf$/i.test(file.name)) {
            warning = 'Lampiran fail mesti menggunakan sambungan .pdf.';
        } else if (file && file.size > maxFileBytes) {
            warning = `${file.name} melebihi had ${formatMegabytes(maxFileBytes)}.`;
        }

        if (warning) {
            pdfInput.value = '';
        }

        renderPdf();
        showError(warning);
    });

    form.addEventListener('submit', (event) => {
        if (maxPostBytes <= 0 || (input.files.length === 0 && pdfInput.files.length === 0)) {
            return;
        }

        // Anggarkan saiz semua lampiran, medan borang dan pengepala multipart.
        const encoder = new TextEncoder();
        let payloadBytes = 1024;
        for (const [name, value] of new FormData(form)) {
            payloadBytes += 1024 + encoder.encode(name).length;
            payloadBytes += typeof value === 'string'
                ? encoder.encode(value).length
                : value.size + 3 * encoder.encode(value.name).length;
        }
        if (payloadBytes >= maxPostBytes) {
            event.preventDefault();
            showError(`Jumlah lampiran dan kandungan notis terlalu hampir dengan had ${formatMegabytes(maxPostBytes)}. Buang atau kecilkan fail sebelum menghantar.`);
            (pdfInput.files.length ? pdfInput : input).focus();
        }
    });

    renderPdf();
}
