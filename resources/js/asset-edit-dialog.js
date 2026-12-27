// Semak aduan terpilih sebelum dialog kemas kini aset dibuka.

export function canEditAssetComplaint(button, complaintFilter, Swal) {
    if (complaintFilter !== 'all') {
        const selectedComplaint = JSON.parse(
            button.dataset.maintenanceRecords || '[]'
        ).find(function (record) {
            return String(record.c_ID) === complaintFilter;
        });

        if (selectedComplaint?.m_status === 'Selesai') {
            Swal.fire({
                icon: 'error',
                title: 'Kemaskini gagal',
                text: 'Aduan sudah diurus dan penyelenggaraan telah selesai.',
                target: button.closest('dialog') || document.body,
                confirmButtonText: 'OK',
            });
            return false;
        }
    }
    return true;
}
