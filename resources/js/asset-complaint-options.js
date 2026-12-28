// Ambil kod aduan selepas ringkasan aset sudah dipaparkan.

export async function loadAssetComplaintOptions(dialog, url) {
    const select = dialog.querySelector('[data-asset-deferred-options]');
    if (!select) {
        return;
    }

    const status = dialog.querySelector('[data-asset-options-status]');
    const retry = dialog.querySelector('[data-asset-options-retry]');
    retry.hidden = true;
    status.textContent = 'Memuatkan kod aduan…';
    status.setAttribute('aria-busy', 'true');

    try {
        const response = await fetch(url, {
            headers: { 'X-Asset-Dialog': 'inventory-complaint-options', Accept: 'application/json' },
        });
        if ((response.status === 401 || response.redirected) && select.isConnected && dialog.open) {
            window.location.assign(url);
            return;
        }
        if (!response.ok || response.redirected) {
            throw new Error('Senarai kod aduan tidak dapat dimuatkan.');
        }

        const records = await response.json();
        // Abaikan respons jika senarai aset sudah diganti semasa permintaan berjalan.
        if (!select.isConnected) {
            return;
        }

        const options = document.createDocumentFragment();
        for (const record of records) {
            const code = `AD-${String(record.c_ID).padStart(4, '0')}`;
            const title = record.c_title ?? '';
            const option = new Option(`${code} — ${title}`, record.c_ID);
            if (record.m_status !== 'Selesai') {
                option.classList.add('complaint-code-open');
                option.dataset.mobileComplaintLabel = `${code} · Belum selesai — ${title}`;
            }
            options.append(option);
        }

        select.append(options);
        select.disabled = false;
        select.removeAttribute('data-asset-deferred-options');
        status.hidden = true;
    } catch {
        if (!select.isConnected) {
            return;
        }

        status.textContent = 'Kod aduan tidak dapat dimuatkan.';
        retry.hidden = false;
        retry.addEventListener('click', () => loadAssetComplaintOptions(dialog, url), { once: true });
    } finally {
        status.removeAttribute('aria-busy');
    }
}
