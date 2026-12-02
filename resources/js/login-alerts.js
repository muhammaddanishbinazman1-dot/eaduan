// alert (sweetalert) bahagian log masuk gagal/sesi tamat.
export function showLoginAlerts(Swal) {
    const loginErrorMessage = document.body.dataset.loginError;

    if (loginErrorMessage) {
        Swal.fire({
            icon: 'error',
            title: 'Log Masuk Gagal',
            text: loginErrorMessage,
        });
    }

    const sessionError = document.body.dataset.sessionError;

    if (sessionError) {
        Swal.fire({
            icon: 'warning',
            title: 'Sesi Tamat',
            text: sessionError,
            confirmButtonText: 'OK',
        });
    }
}
