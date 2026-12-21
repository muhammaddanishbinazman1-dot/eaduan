// Susun makluman SweetAlert2 supaya satu mesej dipaparkan pada satu masa.

// Pulangkan fungsi yang menunggu makluman sebelumnya sebelum memaparkan mesej seterusnya.
export function createSystemAlertQueue(Swal) {
    let previousAlert = Promise.resolve();

    // Teruskan baris gilir walaupun makluman sebelumnya gagal dipaparkan.
    return (options) => {
        const alert = previousAlert.then(() => Swal.fire(options));
        // Kekalkan giliran untuk mesej seterusnya walaupun paparan mesej semasa gagal.
        previousAlert = alert.catch((error) => {
            console.error('Mesej sistem tidak dapat dipaparkan:', error);
        });

        return alert;
    };
}
