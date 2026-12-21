// Papar mesej log masuk daripada pelayan melalui SweetAlert2.

// Tunjukkan makluman apabila log masuk gagal atau sesi sudah tamat.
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
