// Muat semula borang log masuk apabila pelayar memulihkannya daripada cache sejarah.

// Minta borang dan token CSRF baharu apabila halaman datang daripada cache sejarah.
window.addEventListener('pageshow', (event) => {
    if (event.persisted) {
        window.location.reload();
    }
});
