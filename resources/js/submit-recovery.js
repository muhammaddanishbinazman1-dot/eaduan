// Sediakan cara membuka semula halaman apabila penghantaran borang mengambil masa.

// Jadualkan pautan muat semula dan pulangkan fungsi untuk membuang makluman itu.
export function scheduleSubmitRecovery(form, browser) {
    let message;

    // Selepas 15 saat, tunjuk pautan untuk membuka semula halaman melalui GET.
    // Permintaan asal mungkin sudah diterima, jadi pautan ini tidak menghantar borang sekali lagi.
    const timer = browser.setTimeout(() => {
        if (!form.isConnected) {
            return;
        }

        const destination = new URL(browser.location.href);
        destination.hash = '';
        const document = form.ownerDocument;
        const link = document.createElement('a');
        link.href = destination.href;
        link.target = '_self';
        link.textContent = 'Muat semula halaman';

        message = document.createElement('p');
        message.setAttribute('role', 'status');
        message.append('Penghantaran mengambil masa. Semak hasil tindakan sebelum cuba lagi. ', link);
        form.append(message);
    }, 15000);

    // Buang mesej dan hentikan pemasa apabila keadaan butang dipulihkan.
    return () => {
        browser.clearTimeout(timer);
        message?.remove();
    };
}
