// Sediakan pilihan rekod penyelenggaraan bagi dialog kemas kini aset.
export function populateMaintenanceRecordOptions(button, editMaintenanceRecord) {
    const maintenanceRecords = JSON.parse(button.dataset.maintenanceRecords || '[]');
    const hint = document.getElementById('editMaintenanceHint');
    const maintenanceRecordField = document.getElementById('editMaintenanceRecordField');
    const complaintFilter = button.dataset.complaintFilter;
    const selectedComplaint = maintenanceRecords.find(function (record) {
        return String(record.c_ID) === complaintFilter;
    });
    const selectedComplaintCode =
        document.getElementById('editSelectedComplaintCode');

    editMaintenanceRecord.replaceChildren(new Option('Pilih kod aduan', ''));
    editMaintenanceRecord.disabled = maintenanceRecords.length === 0;
    maintenanceRecordField.hidden = complaintFilter !== 'all';
    selectedComplaintCode.hidden =
        complaintFilter === 'all' || !selectedComplaint;
    selectedComplaintCode.textContent = selectedComplaint
        ? `Kod aduan: AD-${String(selectedComplaint.c_ID).padStart(4, '0')} — ${selectedComplaint.c_title}`
        : '';
    hint.hidden = complaintFilter !== 'all';
    hint.textContent = maintenanceRecords.length === 0
        ? 'Tiada kod aduan untuk aset ini.'
        : complaintFilter === 'all'
            ? 'Pilih kod aduan untuk mengemas kini tarikh dan kos penyelenggaraan.'
            : 'Kod aduan yang dipilih pada jadual akan dikemas kini.';

    maintenanceRecords.forEach(function (record) {
        const option = new Option(
            `AD-${String(record.c_ID).padStart(4, '0')} — ${record.c_title}`,
            record.m_ID
        );

        option.dataset.maintenanceDate = record.m_date || '';
        option.dataset.maintenanceCost = record.m_cost ?? '';
        option.dataset.estimatedMaintenanceCost = record.estimated_m_cost ?? '';
        option.dataset.maintenanceStatus = record.m_status || 'Baru';
        option.dataset.scheduledDate = record.scheduled_date || '';
        option.dataset.maintenanceReview = record.staff_review || '';
        editMaintenanceRecord.add(option);
    });

    return { maintenanceRecords, complaintFilter, selectedComplaint };
}
