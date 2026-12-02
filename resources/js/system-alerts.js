// Susun mesej sistem supaya alert baharu tidak menutup alert yang belum dibaca.
export function createSystemAlertQueue(Swal) {
    let previousAlert = Promise.resolve();

    return (options) => {
        const alert = previousAlert.then(() => Swal.fire(options));
        // Kekalkan giliran untuk mesej seterusnya walaupun paparan mesej semasa gagal.
        previousAlert = alert.catch((error) => {
            console.error('Mesej sistem tidak dapat dipaparkan:', error);
        });

        return alert;
    };
}
