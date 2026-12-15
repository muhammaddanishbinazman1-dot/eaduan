// Halaman dipulihkan daripada bfcache: muat semula untuk medan kosong dan token CSRF baharu.
window.addEventListener('pageshow', (event) => {
    if (event.persisted) {
        window.location.reload();
    }
});
