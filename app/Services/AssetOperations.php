<?php

// Simpan perubahan aset, lesen dan penyelenggaraan serta kekalkan status dan rekod audit yang sepadan.

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AssetOperations
{
    public const DISPOSAL_BLOCKED_MESSAGE = 'Aset tidak boleh dilupuskan selagi semua aduan belum selesai.';

    private const ALLOWED_STATUS_TRANSITIONS = [
        'Baru' => [
            'Dilupuskan',
            'Akan dijadualkan',
            'Dalam Proses Penyelenggaraan',
        ],
        'Dilupuskan' => [
            'Akan dijadualkan',
            'Dalam Proses Penyelenggaraan',
            'Selesai',
        ],
        'Akan dijadualkan' => [
            'Akan dijadualkan',
            'Dalam Proses Penyelenggaraan',
            'Selesai',
        ],
        'Dalam Proses Penyelenggaraan' => [
            'Dilupuskan',
            'Dalam Proses Gantian',
            'Selesai',
        ],
        'Dalam Proses Gantian' => [
            'Dilupuskan',
            'Selesai',
        ],
        'Selesai' => [],
    ];

    public const ASSET_CATEGORY_DATABASE_VALUES = [
        'main' => ['main', 'Utama', 'Aset Utama'],
        'network' => ['network', 'Rangkaian'],
        'server' => ['server', 'Server', 'Pelayan'],
        'license' => ['license', 'Lesen', 'Lesen Perisian'],
    ];

    /** Simpan aset dan butiran kategori dalam satu transaksi. */
    public function create(array $data): void
    {
        DB::transaction(function () use ($data): void {
            DB::table('asset')->insert([
                'asset_ID' => $data['asset_ID'],
                'asset_name' => $data['asset_name'],
                'asset_type' => $data['asset_type'],
                'asset_category' => $data['asset_category'],
                'brand' => $data['brand'] ?? null,
                'asset_cost' => $data['asset_cost'],
                'asset_status' => $data['asset_status'],
                'date_received' => $data['asset_category'] === 'license'
                    ? $data['tarikh_pasang']
                    : $data['date_received'],
                'Staff_ID' => session('Staff_ID'),
                'asset_owner' => $data['asset_owner'],
                'asset_sub_unit' => $data['asset_sub_unit'],
            ]);

            if ($data['asset_category'] !== 'license') {
                if ($data['asset_category'] === 'network') {
                    DB::table('network')->insert([
                        'asset_ID' => $data['asset_ID'],
                        'ip_address' => $data['ip_address'] ?? null,
                        'hardware_type' => $data['hardware_type'],
                        'hardware_status' => $data['hardware_status'],
                        'hardware_price' => $data['asset_cost'],
                    ]);
                }

                if ($data['asset_category'] === 'server') {
                    DB::table('servers')->insert([
                        'server_name' => $data['asset_name'],
                        'server_status' => $data['asset_status'],
                        'receive_date' => $data['date_received'],
                        'server_performance' => $data['server_performance'],
                        'last_update' => now(),
                        'server_OS' => $data['server_OS'],
                        'server_cost' => $data['asset_cost'],
                        'asset_ID' => $data['asset_ID'],
                    ]);
                }

                return;
            }

            $licenseId = DB::table('license')->insertGetId([
                'license_name' => $data['asset_name'],
                'license_status' => $this->licenseStatus($data['expiration_date']),
                'license_price' => $data['asset_cost'],
                'expiration_date' => $data['expiration_date'],
            ]);

            DB::table('asset_license')->insert([
                'asset_ID' => $data['asset_ID'],
                'License_ID' => $licenseId,
                'tarikh_pasang' => $data['tarikh_pasang'] ?? null,
                'amount_paid' => $data['amount_paid'],
                'license_expiration_date' => $data['expiration_date'],
            ]);
        });
    }

    /** Rekod bayaran dan tarikh luput baharu sambil mengekalkan sejarah pembaharuan. */
    public function renewLicense(string $assetId, array $data): void
    {
        DB::transaction(function () use ($assetId, $data): void {
            // Selaras pembaharuan dengan kunci yang digunakan semasa kemaskini aset.
            $lockedAsset = DB::table('asset')->where('asset_ID', $assetId)->lockForUpdate()->first(['asset_ID']);
            abort_unless($lockedAsset !== null, 404);

            $assignment = DB::table('asset_license')
                ->where('asset_ID', $assetId)
                ->orderByDesc('asset_license_ID')
                ->lockForUpdate()
                ->first();

            if ($assignment === null || $assignment->License_ID === null) {
                throw ValidationException::withMessages([
                    'expiration_date' => 'Rekod lesen untuk aset ini tidak dijumpai.',
                ]);
            }

            if (
                isset($data['license_renewal_version'])
                && (int) $data['license_renewal_version'] !== (int) $assignment->asset_license_ID
            ) {
                throw ValidationException::withMessages([
                    'expiration_date' => 'Rekod pembaharuan telah berubah. Semak sejarah lesen sebelum menghantar semula.',
                ]);
            }

            $license = DB::table('license')
                ->where('License_ID', $assignment->License_ID)
                ->lockForUpdate()
                ->first();

            if ($license === null) {
                throw ValidationException::withMessages([
                    'expiration_date' => 'Maklumat lesen untuk aset ini tidak dijumpai.',
                ]);
            }

            $licenseDetails = [
                'license_name' => $license->license_name,
                'license_status' => $this->licenseStatus($data['expiration_date']),
                'license_price' => $license->license_price,
                'expiration_date' => $data['expiration_date'],
            ];

            $linkedAssetCount = DB::table('asset_license')
                ->where('License_ID', $license->License_ID)
                ->distinct()
                ->count('asset_ID');

            $licenseId = $license->License_ID;

            if ($linkedAssetCount > 1) {
                $licenseId = DB::table('license')->insertGetId($licenseDetails);

                DB::table('asset_license')
                    ->where('asset_ID', $assetId)
                    ->where('License_ID', $license->License_ID)
                    ->update(['License_ID' => $licenseId]);
            } else {
                DB::table('license')
                    ->where('License_ID', $licenseId)
                    ->update($licenseDetails);
            }

            DB::table('asset_license')->insert([
                'asset_ID' => $assetId,
                'License_ID' => $licenseId,
                'tarikh_pasang' => $assignment->tarikh_pasang,
                'renew_at' => now(),
                'amount_paid' => $data['amount_paid'],
                // Simpan tarikh luput bagi pembaharuan ini supaya tidak hilang apabila lesen dikemas kini kemudian.
                'license_expiration_date' => $data['expiration_date'],
            ]);
        });
    }

    /** Semak rekod berkaitan semasa aset dikunci sebelum memadam aset yang layak. */
    public function delete(string $assetId): ?array
    {
        return DB::transaction(function () use ($assetId): ?array {
            // Guna kunci aset yang sama seperti penghantaran aduan sebelum menyemak rekod.
            $asset = DB::table('asset')->where('asset_ID', $assetId)->lockForUpdate()->first(['asset_ID', 'asset_status']);
            abort_unless($asset !== null, 404);

            // Lindungi aset lama yang hanya mempunyai status pelupusan serta rekod audit baharu.
            if ($asset->asset_status === 'Dilupuskan' || DB::table('asset_disposals')->where('asset_ID', $assetId)->exists()) {
                return [
                    'title' => 'Kemaskini gagal',
                    'message' => 'Aset tidak boleh dipadam kerana mempunyai rekod pelupusan.',
                ];
            }

            if (DB::table('complaint')->where('asset_ID', $assetId)->exists()) {
                return ['message' => 'Aset tidak boleh dipadam kerana sudah mempunyai rekod aduan dan penyelenggaraan.'];
            }

            $maintenanceIds = DB::table('maintenance')
                ->where('asset_ID', $assetId)
                ->pluck('m_ID');

            DB::table('maintenance_status_history')
                ->whereIn('maintenance_id', $maintenanceIds)
                ->delete();

            $notificationIds = DB::table('notification')
                ->where('asset_ID', $assetId)
                ->pluck('Notification_ID');

            DB::table('staff_notification')
                ->whereIn('Notification_ID', $notificationIds)
                ->delete();

            DB::table('notification')
                ->where('asset_ID', $assetId)
                ->delete();

            $licenseIds = DB::table('asset_license')
                ->where('asset_ID', $assetId)
                ->whereNotNull('License_ID')
                ->pluck('License_ID')
                ->unique();

            DB::table('asset_license')
                ->where('asset_ID', $assetId)
                ->delete();

            foreach ($licenseIds as $licenseId) {
                if (! DB::table('asset_license')->where('License_ID', $licenseId)->exists()) {
                    DB::table('license')
                        ->where('License_ID', $licenseId)
                        ->delete();
                }
            }

            DB::table('maintenance')
                ->where('asset_ID', $assetId)
                ->delete();
            DB::table('network')
                ->where('asset_ID', $assetId)
                ->delete();
            DB::table('servers')
                ->where('asset_ID', $assetId)
                ->delete();
            DB::table('asset')
                ->where('asset_ID', $assetId)
                ->delete();

            return null;
        });
    }

    /** Tentukan status lesen dengan membandingkan tarikh luput dengan tarikh hari ini. */
    private function licenseStatus(string $expirationDate): string
    {
        return $expirationDate < today()->toDateString()
            ? 'Tamat Tempoh'
            : 'Aktif';
    }

    /** Simpan status aduan, sejarah perubahan dan kesannya kepada status serta kos aset. */
    public function updateMaintenanceStatus(string $assetId, int $complaintId, array $validated): string
    {
        return DB::transaction(function () use (
            $assetId,
            $complaintId,
            $validated
        ): string {
            $asset = DB::table('asset')
                ->where('asset_ID', $assetId)
                ->lockForUpdate()
                ->first(['asset_category', 'asset_status']);

            abort_unless(
                $asset !== null
                && (
                    $asset->asset_category === null
                    || $this->assetCategoryKey($asset->asset_category) !== 'license'
                ),
                404
            );

            $complaintExists = DB::table('complaint')
                ->where('c_ID', $complaintId)
                ->where('asset_ID', $assetId)
                ->exists();
            abort_unless($complaintExists, 404);

            $maintenance = DB::table('maintenance')
                ->where('asset_ID', $assetId)
                ->where('c_ID', $complaintId)
                ->orderByDesc('m_ID')
                ->lockForUpdate()
                ->first();

            abort_unless($maintenance !== null, 404);

            $currentStatus = $maintenance->m_status ?? 'Baru';
            $currentScheduledDate = DB::table('maintenance_status_history')
                ->where('maintenance_id', $maintenance->m_ID)
                ->orderByDesc('id')
                ->value('scheduled_date_to');
            $scheduledDate = $validated['m_status'] === 'Akan dijadualkan'
                ? $validated['scheduled_date']
                : $currentScheduledDate;

            if (
                $currentStatus === $validated['m_status']
                && $currentScheduledDate === $scheduledDate
            ) {
                return 'unchanged';
            }

            $allowedStatuses = self::ALLOWED_STATUS_TRANSITIONS[$currentStatus] ?? [];

            if (! in_array($validated['m_status'], $allowedStatuses, true)) {
                return 'invalid_transition';
            }

            // Peraturan sama seperti borang aset: aduan selesai hanya jika kos, anggaran dan ulasan sudah direkod.
            if (
                $validated['m_status'] === 'Selesai'
                && (
                    $maintenance->m_cost === null
                    || $maintenance->estimated_m_cost === null
                    || trim((string) $maintenance->staff_review) === ''
                )
            ) {
                return 'incomplete_details';
            }

            $staffId = (int) session('Staff_ID');
            $maintenanceUpdate = [
                'm_status' => $validated['m_status'],
                'Staff_ID' => $maintenance->Staff_ID ?? $staffId,
                'm_type' => (float) ($maintenance->m_cost ?? 0) > 0
                    ? 'berat'
                    : 'ringan',
            ];

            if ($validated['m_status'] === 'Selesai') {
                $maintenanceUpdate['m_date'] = $validated['m_date'];
                $maintenanceUpdate['previous_m_total'] = $this->maintenanceTotalBeforeComplaint($assetId, $complaintId);
            }

            DB::table('maintenance_status_history')->insert([
                'maintenance_id' => $maintenance->m_ID,
                'status_from' => $maintenance->m_status,
                'status_to' => $validated['m_status'],
                'scheduled_date_from' => $currentScheduledDate,
                'scheduled_date_to' => $scheduledDate,
                'Staff_ID' => $staffId,
                'changed_at' => now(),
                'change_type' => 'status',
                'm_date_from' => $maintenance->m_date,
                'm_date_to' => $maintenanceUpdate['m_date'] ?? $maintenance->m_date,
                'm_cost_from' => $maintenance->m_cost,
                'm_cost_to' => $maintenance->m_cost,
            ]);

            DB::table('maintenance')
                ->where('m_ID', $maintenance->m_ID)
                ->update($maintenanceUpdate);

            $this->syncAssetStatusFromMaintenance(
                $assetId,
                $asset->asset_status
            );

            return 'updated';
        });
    }

    /** Semak semula aduan terbuka dalam transaksi sebelum merekod pelupusan. */
    public function dispose(string $assetId, array $data): string
    {
        return DB::transaction(function () use ($assetId, $data): string {
            // Kunci aset sebelum semakan akhir supaya aduan baharu dan pelupusan tidak bercanggah.
            $asset = DB::table('asset')->where('asset_ID', $assetId)->lockForUpdate()->first();
            $category = $this->disposalCategory($asset);

            if ($this->hasOpenComplaints($assetId)) {
                throw ValidationException::withMessages([
                    'disposal_reason' => self::DISPOSAL_BLOCKED_MESSAGE,
                ]);
            }

            DB::table('asset')->where('asset_ID', $assetId)->update(['asset_status' => 'Dilupuskan']);

            if ($category === 'network') {
                DB::table('network')->where('asset_ID', $assetId)->update(['hardware_status' => 'Dilupuskan']);
            } elseif ($category === 'server') {
                DB::table('servers')->where('asset_ID', $assetId)->update(['server_status' => 'Dilupuskan']);
            }

            $this->recordDisposal($assetId, $data['disposal_reason']);

            return $category;
        });
    }

    /** Simpan perubahan aset dan butiran kategori selepas menyemak versi borang. */
    public function update(
        string $assetId,
        array $data,
        bool $needsInitialLicensePayment,
        bool $hasComplaints,
        bool $isAssetDisposal,
        bool $preserveAssetStatus
    ): void {
        DB::transaction(function () use (
            $assetId,
            $data,
            $needsInitialLicensePayment,
            $hasComplaints,
            $isAssetDisposal,
            $preserveAssetStatus
        ): void {
            $lockedAsset = DB::table('asset')
                ->where('asset_ID', $assetId)
                ->lockForUpdate()
                ->first();

            abort_unless($lockedAsset !== null, 404);

            // Semak semula borang di bawah kunci aset sebelum menyimpan apa-apa perubahan.
            if (isset($data['asset_version'])) {
                $currentAsset = DB::table('asset as a')
                    ->leftJoin('network as nw', 'nw.asset_ID', '=', 'a.asset_ID')
                    ->leftJoin('servers as serv', 'serv.asset_ID', '=', 'a.asset_ID')
                    ->where('a.asset_ID', $assetId)
                    ->select('a.*', 'nw.hardware_type', 'nw.hardware_status', 'nw.ip_address',
                        'serv.server_OS as server_os', 'serv.server_performance')
                    ->first();
                $license = DB::table('asset_license as al')
                    ->join('license as l', 'l.License_ID', '=', 'al.License_ID')
                    ->where('al.asset_ID', $assetId)
                    ->orderByDesc('al.License_ID')
                    ->orderByDesc('al.asset_license_ID')
                    ->first(['al.License_ID as license_id', 'l.license_price', 'l.expiration_date', 'al.tarikh_pasang']);
                foreach (['license_id', 'license_price', 'expiration_date', 'tarikh_pasang'] as $field) {
                    $currentAsset->{$field} = $license?->{$field};
                }
                $currentRecords = DB::table('maintenance as m')
                    ->join('complaint as c', function ($join): void {
                        $join->on('c.c_ID', '=', 'm.c_ID')
                            ->on('c.asset_ID', '=', 'm.asset_ID');
                    })
                    ->where('m.asset_ID', $assetId)
                    ->orderByDesc('m.m_ID')
                    ->get([
                        'm.m_ID', 'm.c_ID', 'm.m_date', 'm.m_cost', 'm.previous_m_total',
                        'm.estimated_m_cost', 'm.m_status', 'm.staff_review',
                        DB::raw('(SELECT h.scheduled_date_to FROM maintenance_status_history AS h WHERE h.maintenance_id = m.m_ID AND h.scheduled_date_to IS NOT NULL ORDER BY h.id DESC LIMIT 1) AS scheduled_date'),
                    ]);
                if (! hash_equals($data['asset_version'], $this->assetEditVersion($currentAsset, $currentRecords))) {
                    throw ValidationException::withMessages([
                        'asset_version' => 'Maklumat aset telah berubah. Sila buka semula borang dan semak maklumat terkini.',
                    ]);
                }
            }

            $categoryChanged = $this->assetCategoryKey($lockedAsset->asset_category)
                !== $data['asset_category'];

            if ($categoryChanged) {
                throw ValidationException::withMessages([
                    'asset_category' => 'Kategori aset tidak boleh ditukar selepas aset didaftarkan.',
                ]);
            }

            // Baca aduan terbuka selepas aset dikunci supaya aduan yang baru masuk turut diambil kira.
            $hasOpenComplaints = $this->hasOpenComplaints($assetId);

            $originalAssetStatus = $lockedAsset->asset_status;
            if (
                ! $preserveAssetStatus
                && $originalAssetStatus === 'Dilupuskan'
                && $data['asset_category'] !== 'license'
            ) {
                $statusField = $data['asset_category'] === 'network'
                    ? 'hardware_status'
                    : 'asset_status';

                throw ValidationException::withMessages([
                    $statusField => 'Maklumat aset yang telah dilupuskan tidak lagi boleh ditukar.',
                ]);
            }

            $currentStatusField = $data['asset_category'] === 'network'
                ? DB::table('network')
                    ->where('asset_ID', $assetId)
                    ->value('hardware_status')
                : $originalAssetStatus;

            // Abaikan status yang dipaparkan dan kekalkan nilai sebenar di bawah kunci aset.
            if ($preserveAssetStatus && $data['asset_category'] !== 'license') {
                if ($data['asset_category'] === 'network' && $currentStatusField === null) {
                    throw ValidationException::withMessages([
                        'hardware_status' => 'Status perkakasan asal tidak dijumpai.',
                    ]);
                }

                $data['asset_status'] = $originalAssetStatus;
                if ($data['asset_category'] === 'network') {
                    $data['hardware_status'] = $currentStatusField;
                }
            }

            // Sahkan semua aduan selepas kunci aset; aduan tanpa rekod juga belum selesai.
            if ($isAssetDisposal && $hasOpenComplaints) {
                $statusField = $data['asset_category'] === 'network'
                    ? 'hardware_status'
                    : 'asset_status';

                throw ValidationException::withMessages([
                    $statusField => self::DISPOSAL_BLOCKED_MESSAGE,
                ]);
            }

            if ($isAssetDisposal && blank($data['disposal_reason'] ?? null)) {
                throw ValidationException::withMessages([
                    'disposal_reason' => 'Masukkan sebab aset dilupuskan.',
                ]);
            }

            if (
                ! $preserveAssetStatus
                && $hasOpenComplaints
                && $data['asset_status'] === 'Baik'
                && $currentStatusField !== 'Baik'
            ) {
                $statusField = $data['asset_category'] === 'network'
                    ? 'hardware_status'
                    : 'asset_status';

                throw ValidationException::withMessages([
                    $statusField => 'Status aset tidak boleh ditukar kepada Baik selagi aduan belum selesai.',
                ]);
            }

            // Semak aduan pilihan dan ulasan sebelum mengubah rekod aset.
            $selectedMaintenance = null;

            if (isset($data['maintenance_record_id'])) {
                $selectedMaintenance = DB::table('maintenance')
                    ->where('m_ID', $data['maintenance_record_id'])
                    ->where('asset_ID', $assetId)
                    ->whereNotNull('c_ID')
                    ->whereExists(fn ($complaintQuery) => $complaintQuery
                        ->selectRaw('1')
                        ->from('complaint as c')
                        ->whereColumn('c.c_ID', 'maintenance.c_ID')
                        ->whereColumn('c.asset_ID', 'maintenance.asset_ID'))
                    ->lockForUpdate()
                    ->first();

                if ($selectedMaintenance === null) {
                    throw ValidationException::withMessages([
                        'maintenance_record_id' => 'Rekod aduan yang dipilih tidak sah untuk aset ini.',
                    ]);
                }

                // Rekod yang sudah selesai tidak boleh diubah walaupun borang lama dihantar.
                if (($selectedMaintenance->m_status ?? 'Baru') === 'Selesai') {
                    if ($data['asset_status'] !== $currentStatusField) {
                        $statusField = $data['asset_category'] === 'network'
                            ? 'hardware_status'
                            : 'asset_status';

                        throw ValidationException::withMessages([
                            $statusField => 'Status aduan yang telah selesai tidak boleh diubah.',
                        ]);
                    }

                    throw ValidationException::withMessages([
                        'maintenance_record_id' => 'Aduan sudah diurus dan penyelenggaraan telah selesai.',
                    ]);
                }

                $staffReview = trim((string) ($data['staff_review'] ?? ''));
                $currentStaffReview = trim((string) ($selectedMaintenance->staff_review ?? ''));

                if ($staffReview !== '' && $staffReview !== $currentStaffReview) {
                    DB::table('maintenance')
                        ->where('m_ID', $selectedMaintenance->m_ID)
                        ->where('asset_ID', $assetId)
                        ->update([
                            'staff_review' => $staffReview,
                            'staff_review_by' => (int) session('Staff_ID'),
                        ]);
                }
            }

            // Kemas kini maklumat asas, kemudian maklumat ikut kategori.
            DB::table('asset')
                ->where('asset_ID', $assetId)
                ->update([
                    'asset_name' => $data['asset_name'],
                    'asset_type' => $data['asset_type'],
                    'asset_category' => $data['asset_category'],
                    'brand' => $data['brand'] ?? null,
                    'asset_cost' => $data['asset_cost'],
                    'asset_status' => $data['asset_status'],
                    'asset_owner' => $data['asset_owner'],
                    'asset_sub_unit' => $data['asset_sub_unit'],
                    'date_received' => $data['date_received'],
                ]);

            if ($isAssetDisposal) {
                $this->recordDisposal($assetId, $data['disposal_reason']);
            }

            if ($data['asset_category'] === 'network') {
                DB::table('network')->updateOrInsert(
                    ['asset_ID' => $assetId],
                    [
                        'ip_address' => $data['ip_address'] ?? null,
                        'hardware_type' => $data['hardware_type'],
                        'hardware_status' => $data['hardware_status'],
                        'hardware_price' => $data['asset_cost'],
                    ]
                );
            }

            // Kemas kini aduan dan sejarah penyelenggaraan untuk aset bukan lesen.
            if ($data['asset_category'] !== 'license') {
                $this->updateNonLicenseMaintenance(
                    $assetId,
                    $data,
                    $selectedMaintenance,
                    $hasComplaints,
                    $isAssetDisposal,
                    $preserveAssetStatus,
                    $originalAssetStatus
                );

                return;
            }

            $this->updateLicenseAssignment($assetId, $data, $needsInitialLicensePayment);
        });
    }

    /** Kemas kini rekod penyelenggaraan aset fizikal selepas rekod aset dikunci. */
    private function updateNonLicenseMaintenance(
        string $assetId,
        array $data,
        ?object $selectedMaintenance,
        bool $hasComplaints,
        bool $isAssetDisposal,
        bool $preserveAssetStatus,
        ?string $originalAssetStatus
    ): void {
        $maintenanceStatus = ! $preserveAssetStatus && in_array(
            $data['asset_category'],
            ['main', 'server', 'network'],
            true
        )
            ? match ($data['asset_status']) {
                'Bermasalah' => 'Baru',
                'Dalam Penyelenggaraan' => 'Dalam Proses Penyelenggaraan',
                'Dalam Gantian' => 'Dalam Proses Gantian',
                'Selesai' => 'Selesai',
                default => null,
            }
        : null;

        if (isset($data['maintenance_status'])) {
            $maintenanceStatus = $data['maintenance_status'];
        }

        if (
            ! isset($data['maintenance_status'])
            && $selectedMaintenance !== null
            && $maintenanceStatus !== null
            && $data['asset_status'] === $this->statusFromSingleComplaint($selectedMaintenance->m_status)
        ) {
            $maintenanceStatus = $selectedMaintenance->m_status;
        }

        if ($maintenanceStatus !== null && $hasComplaints) {
            $maintenance = $selectedMaintenance;

            if ($maintenance === null) {
                throw ValidationException::withMessages([
                    'maintenance_record_id' => 'Rekod aduan yang dipilih tidak sah untuk aset ini.',
                ]);
            }

            $currentStatus = $maintenance->m_status ?? 'Baru';
            if (
                $currentStatus !== $maintenanceStatus
                && ! in_array(
                    $maintenanceStatus,
                    self::ALLOWED_STATUS_TRANSITIONS[$currentStatus] ?? [],
                    true
                )
            ) {
                $statusField = $data['asset_category'] === 'network'
                    ? 'hardware_status'
                    : 'asset_status';

                $allowedNextStatuses = array_values(array_filter(
                    self::ALLOWED_STATUS_TRANSITIONS[$currentStatus] ?? [],
                    static fn (string $status): bool => $status !== $currentStatus
                ));

                if ($maintenanceStatus === 'Selesai' && in_array('Dalam Proses Penyelenggaraan', $allowedNextStatuses, true)) {
                    $message = "Status aset untuk aduan ini sekarang ialah '{$currentStatus}'. "
                   ."Untuk menandakan aduan sebagai 'Selesai', kemas kini status aduan "
                   ."kepada 'Dalam Proses Penyelenggaraan' terlebih dahulu.";
                } else {
                    $reason = $allowedNextStatuses === []
                    ? 'Tiada status seterusnya yang dibenarkan.'
                    : 'Status seterusnya yang dibenarkan ialah: '
                     .implode(', ', $allowedNextStatuses)
                     .'.';

                    $message = "Status aduan sekarang ialah '{$currentStatus}', "
                        ."anda tidak dibenarkan menukar terus ke '{$maintenanceStatus}'. {$reason}";
                }

                throw ValidationException::withMessages([
                    $statusField => $message,
                ]);
            }

            $currentScheduledDate = DB::table('maintenance_status_history')
                ->where('maintenance_id', $maintenance->m_ID)
                ->orderByDesc('id')
                ->value('scheduled_date_to');
            $newScheduledDate = $maintenanceStatus === 'Akan dijadualkan'
                && isset($data['scheduled_date'])
                ? $data['scheduled_date']
                : $currentScheduledDate;

            $maintenanceUpdate = [
                'm_status' => $maintenanceStatus,
                'Staff_ID' => $maintenance->Staff_ID ?? (int) session('Staff_ID'),
                'm_type' => (float) ($maintenance->m_cost ?? 0) > 0
                    ? 'berat'
                    : 'ringan',
            ];

            if (in_array($maintenanceStatus, ['Dalam Proses Penyelenggaraan', 'Selesai'], true)) {
                $maintenanceUpdate['m_date'] = $data['m_date'];
            }

            if (
                isset($data['m_date'], $data['m_cost'])
                && $data['m_date'] !== null
                && $data['m_cost'] !== null
            ) {
                $maintenanceUpdate['m_date'] = $data['m_date'];
                $maintenanceUpdate['m_cost'] = $data['m_cost'];
                $maintenanceUpdate['m_type'] = (float) $data['m_cost'] > 0
                    ? 'berat'
                    : 'ringan';
            }

            $currentDate = $maintenance->m_date;
            $currentCost = $maintenance->m_cost;
            $newDate = $maintenanceUpdate['m_date'] ?? $currentDate;
            $newCost = $maintenanceUpdate['m_cost'] ?? $currentCost;
            $currentCostForComparison = $currentCost === null
                ? null
                : number_format((float) $currentCost, 2, '.', '');
            $newCostForComparison = $newCost === null
                ? null
                : number_format((float) $newCost, 2, '.', '');
            $statusChanged = $currentStatus !== $maintenanceStatus;
            if ($statusChanged && $maintenanceStatus === 'Selesai') {
                $maintenanceUpdate['previous_m_total'] = $this->maintenanceTotalBeforeComplaint($assetId, (int) $maintenance->c_ID);
            }

            $scheduleChanged = $currentScheduledDate !== $newScheduledDate;
            $dateChanged = $currentDate !== $newDate;
            $costChanged = $currentCostForComparison !== $newCostForComparison;
            $detailsChanged = $dateChanged || $costChanged;

            if ($statusChanged || $scheduleChanged || $detailsChanged) {
                $changeType = ($statusChanged || $scheduleChanged) && $detailsChanged
                    ? 'status_and_details'
                    : (($statusChanged || $scheduleChanged) ? 'status' : 'details');

                DB::table('maintenance_status_history')->insert([
                    'maintenance_id' => $maintenance->m_ID,
                    'change_type' => $changeType,
                    'status_from' => $maintenance->m_status,
                    'status_to' => $maintenanceStatus,
                    'scheduled_date_from' => $currentScheduledDate,
                    'scheduled_date_to' => $newScheduledDate,
                    'm_date_from' => $currentDate,
                    'm_date_to' => $newDate,
                    'm_cost_from' => $currentCost,
                    'm_cost_to' => $newCost,
                    'Staff_ID' => (int) session('Staff_ID'),
                    'changed_at' => now(),
                ]);
            }

            DB::table('maintenance')
                ->where('m_ID', $maintenance->m_ID)
                ->where('asset_ID', $assetId)
                ->update($maintenanceUpdate);

        } elseif (
            isset($data['maintenance_record_id'], $data['m_date'], $data['m_cost'])
            && $data['m_date'] !== null
            && $data['m_cost'] !== null
        ) {
            $maintenance = DB::table('maintenance')
                ->where('m_ID', $data['maintenance_record_id'])
                ->where('asset_ID', $assetId)
                ->lockForUpdate()
                ->first();

            if ($maintenance === null) {
                throw ValidationException::withMessages([
                    'maintenance_record_id' => 'Rekod penyelenggaraan tidak dijumpai.',
                ]);
            }

            $currentCostForComparison = $maintenance->m_cost === null
                ? null
                : number_format((float) $maintenance->m_cost, 2, '.', '');
            $newCostForComparison = number_format((float) $data['m_cost'], 2, '.', '');
            $dateChanged = $maintenance->m_date !== $data['m_date'];
            $costChanged = $currentCostForComparison !== $newCostForComparison;

            if ($dateChanged || $costChanged) {
                $currentScheduledDate = DB::table('maintenance_status_history')
                    ->where('maintenance_id', $maintenance->m_ID)
                    ->orderByDesc('id')
                    ->value('scheduled_date_to');
                $currentStatus = $maintenance->m_status ?? 'Baru';

                DB::table('maintenance_status_history')->insert([
                    'maintenance_id' => $maintenance->m_ID,
                    'change_type' => 'details',
                    'status_from' => $currentStatus,
                    'status_to' => $currentStatus,
                    'scheduled_date_from' => $currentScheduledDate,
                    'scheduled_date_to' => $currentScheduledDate,
                    'm_date_from' => $maintenance->m_date,
                    'm_date_to' => $data['m_date'],
                    'm_cost_from' => $maintenance->m_cost,
                    'm_cost_to' => $data['m_cost'],
                    'Staff_ID' => (int) session('Staff_ID'),
                    'changed_at' => now(),
                ]);
            }

            DB::table('maintenance')
                ->where('m_ID', $data['maintenance_record_id'])
                ->where('asset_ID', $assetId)
                ->update([
                    'm_date' => $data['m_date'],
                    'm_cost' => $data['m_cost'],
                    'm_type' => (float) $data['m_cost'] > 0
                        ? 'berat'
                        : 'ringan',
                ]);
        }

        if (
            isset($data['maintenance_record_id'])
            && array_key_exists('estimated_m_cost', $data)
        ) {
            $maintenance = DB::table('maintenance')
                ->where('m_ID', $data['maintenance_record_id'])
                ->where('asset_ID', $assetId)
                ->whereNotNull('c_ID')
                ->lockForUpdate()
                ->first(['m_ID']);

            if ($maintenance === null) {
                throw ValidationException::withMessages([
                    'maintenance_record_id' => 'Rekod penyelenggaraan tidak dijumpai.',
                ]);
            }

            DB::table('maintenance')
                ->where('m_ID', $maintenance->m_ID)
                ->update(['estimated_m_cost' => $data['estimated_m_cost']]);
        }

        // Kekalkan status pelupusan dan sejarah aduan yang telah selesai.
        if ($hasComplaints && ! $isAssetDisposal && ! $preserveAssetStatus) {
            $this->syncAssetStatusFromMaintenance(
                $assetId,
                $originalAssetStatus
            );
        }

        $this->syncMaintenanceGrandTotal($assetId);

        if ($data['asset_category'] === 'server') {
            DB::table('servers')->updateOrInsert(
                ['asset_ID' => $assetId],
                [
                    'server_name' => $data['asset_name'],
                    'server_status' => $preserveAssetStatus
                        ? (DB::table('servers')->where('asset_ID', $assetId)->value('server_status') ?? $originalAssetStatus)
                        : DB::table('asset')->where('asset_ID', $assetId)->value('asset_status'),
                    'receive_date' => $data['date_received'],
                    'server_performance' => $data['server_performance'],
                    'last_update' => now(),
                    'server_OS' => $data['server_OS'],
                    'server_cost' => $data['asset_cost'],
                ]
            );
        }
    }

    /** Simpan butiran lesen semasa dan rekod bayaran awal jika diperlukan. */
    private function updateLicenseAssignment(string $assetId, array $data, bool $needsInitialLicensePayment): void
    {
        $licenseAssignment = DB::table('asset_license')
            ->where('asset_ID', $assetId)
            ->orderByDesc('asset_license_ID')
            ->first(['asset_license_ID', 'License_ID']);

        $license = $licenseAssignment?->License_ID === null
            ? null
            : DB::table('license')
                ->where('License_ID', $licenseAssignment->License_ID)
                ->lockForUpdate()
                ->first();

        if ($needsInitialLicensePayment) {
            $licenseId = DB::table('license')->insertGetId([
                'license_name' => $data['asset_name'],
                'license_status' => $this->licenseStatus($data['expiration_date']),
                'license_price' => $data['asset_cost'],
                'expiration_date' => $data['expiration_date'],
            ]);

            if ($licenseAssignment?->License_ID !== null) {
                DB::table('asset_license')
                    ->where('asset_ID', $assetId)
                    ->where('License_ID', $licenseAssignment->License_ID)
                    ->update(['License_ID' => $licenseId]);
            }

            DB::table('asset_license')->insert([
                'asset_ID' => $assetId,
                'License_ID' => $licenseId,
                'tarikh_pasang' => $data['tarikh_pasang'],
                'renew_at' => null,
                'amount_paid' => $data['amount_paid'],
                'license_expiration_date' => $data['expiration_date'],
            ]);

            return;
        }

        if ($license === null) {
            throw ValidationException::withMessages([
                'asset_name' => 'Rekod lesen untuk aset ini tidak dijumpai.',
            ]);
        }

        $linkedAssetCount = DB::table('asset_license')
            ->where('License_ID', $license->License_ID)
            ->distinct()
            ->count('asset_ID');

        $licenseId = $license->License_ID;
        $licenseDetails = [
            'license_name' => $data['asset_name'],
            'license_status' => $license->expiration_date === null
                ? $license->license_status
                : $this->licenseStatus($license->expiration_date),
            'license_price' => $data['asset_cost'],
            'expiration_date' => $license->expiration_date,
        ];
        if ($linkedAssetCount > 1) {
            $newLicenseId = DB::table('license')->insertGetId($licenseDetails);

            DB::table('asset_license')
                ->where('asset_ID', $assetId)
                ->where('License_ID', $licenseId)
                ->update(['License_ID' => $newLicenseId]);
            $licenseId = $newLicenseId;
        } else {
            DB::table('license')
                ->where('License_ID', $licenseId)
                ->update($licenseDetails);
        }

        DB::table('asset_license')
            ->where('asset_license_ID', $licenseAssignment->asset_license_ID)
            ->update([
                'License_ID' => $licenseId,
                'tarikh_pasang' => $data['tarikh_pasang'] ?? null,
            ]);
    }

    /** Sahkan aset wujud, dalam kategori fizikal dan belum dilupuskan. */
    public function disposalCategory(?object $asset): string
    {
        abort_if($asset === null, 404);
        $category = $this->assetCategoryKey($asset->asset_category ?? '');
        abort_unless(in_array($category, ['main', 'network', 'server'], true), 404);
        abort_if($asset->asset_status === 'Dilupuskan', 409, 'Aset ini telah dilupuskan.');

        return $category;
    }

    /** Semak sama ada terdapat aduan yang belum selesai berdasarkan rekod terkini. */
    public function hasOpenComplaints(string $assetId): bool
    {
        return DB::table('complaint as c')
            ->where('c.asset_ID', $assetId)
            ->whereNotExists(function (Builder $query): void {
                $query->selectRaw('1')
                    ->from('maintenance as m')
                    ->whereColumn('m.asset_ID', 'c.asset_ID')
                    ->whereColumn('m.c_ID', 'c.c_ID')
                    ->whereRaw('m.m_ID = (SELECT MAX(latest_m.m_ID) FROM maintenance as latest_m WHERE latest_m.asset_ID = m.asset_ID AND latest_m.c_ID = m.c_ID)')
                    ->where('m.m_status', 'Selesai');
            })
            ->exists();
    }

    /** Simpan sebab pelupusan dan salinan nama staf yang merekodkannya untuk audit. */
    private function recordDisposal(string $assetId, string $reason): void
    {
        // Simpan nama staf daripada rekod semasa sebagai salinan audit.
        $staff = DB::table('staff')->where('Staff_ID', session('Staff_ID'))->first(['Staff_ID', 'Staff_Name']);
        abort_unless($staff !== null, 403);

        DB::table('asset_disposals')->insert([
            'asset_ID' => $assetId,
            'reason' => trim($reason),
            'disposed_at' => now(),
            'disposed_by' => $staff->Staff_ID,
            'disposed_by_name' => $staff->Staff_Name,
        ]);
    }

    /** Hasilkan penanda versi daripada data borang untuk mengesan perubahan serentak. */
    public function assetEditVersion(object $asset, iterable $maintenanceRecords): string
    {
        $assetFields = [
            'asset_ID', 'asset_name', 'asset_type', 'asset_category', 'brand', 'asset_cost',
            'asset_status', 'date_received', 'asset_owner', 'asset_sub_unit', 'asset_m_grandtotal',
            'hardware_type', 'hardware_status', 'ip_address', 'server_os', 'server_performance',
            'license_id', 'license_price', 'expiration_date', 'tarikh_pasang',
        ];
        $recordFields = [
            'm_ID', 'c_ID', 'm_date', 'm_cost', 'previous_m_total', 'estimated_m_cost',
            'm_status', 'staff_review', 'scheduled_date',
        ];
        $values = [];
        foreach ($assetFields as $field) {
            $values[] = isset($asset->{$field}) ? (string) $asset->{$field} : null;
        }
        $records = [];
        foreach ($maintenanceRecords as $record) {
            $record = (array) $record;
            $valuesForRecord = [];
            foreach ($recordFields as $field) {
                $valuesForRecord[] = isset($record[$field]) ? (string) $record[$field] : null;
            }
            $records[] = $valuesForRecord;
        }

        return hash('sha256', json_encode([$values, $records], JSON_THROW_ON_ERROR));
    }

    /** Padankan nama kategori lama dan semasa kepada kod kategori yang digunakan sistem. */
    public function assetCategoryKey(string $assetCategory): ?string
    {
        foreach (self::ASSET_CATEGORY_DATABASE_VALUES as $categoryKey => $databaseValues) {
            if (in_array($assetCategory, $databaseValues, true)) {
                return $categoryKey;
            }
        }

        return null;
    }

    /** Tentukan status aset daripada aduan terbuka atau rekod selesai yang berkaitan. */
    private function syncAssetStatusFromMaintenance(
        string $assetId,
        ?string $originalAssetStatus,
    ): void {
        $asset = DB::table('asset')
            ->where('asset_ID', $assetId)
            ->lockForUpdate()
            ->first(['asset_category', 'asset_status']);

        abort_unless($asset !== null, 404);

        if (
            in_array($asset->asset_category, self::ASSET_CATEGORY_DATABASE_VALUES['license'], true)
            || $originalAssetStatus === 'Dilupuskan'
        ) {
            return;
        }

        /* Aduan terbuka masih menentukan status aset. */
        $openMaintenanceQuery = DB::table('maintenance as m')
            ->join('complaint as c', function ($join): void {
                $join->on('c.c_ID', '=', 'm.c_ID')
                    ->on('c.asset_ID', '=', 'm.asset_ID');
            })
            ->where('m.asset_ID', $assetId)
            ->whereNotNull('m.c_ID')
            ->whereRaw(
                'm.m_ID = (
                    SELECT MAX(latest_m.m_ID)
                    FROM maintenance as latest_m
                    WHERE latest_m.asset_ID = m.asset_ID
                        AND latest_m.c_ID = m.c_ID
                )'
            )
            ->where(function ($query): void {
                $query->whereNull('m.m_status')
                    ->orWhere('m.m_status', '!=', 'Selesai');
            });

        $openComplaintCount = (clone $openMaintenanceQuery)->distinct()->count('m.c_ID');
        $maintenance = $openMaintenanceQuery->orderByDesc('m.c_ID')
            ->orderByDesc('m.m_ID')
            ->first(['m.m_status']);

        if ($maintenance === null) {
            $latestComplaintId = DB::table('complaint')
                ->where('asset_ID', $assetId)
                ->max('c_ID');

            if ($latestComplaintId === null) {
                return;
            }

            $maintenance = DB::table('maintenance')
                ->where('asset_ID', $assetId)
                ->where('c_ID', $latestComplaintId)
                ->orderByDesc('m_ID')
                ->first(['m_status']);

            if ($maintenance === null) {
                return;
            }
        }

        $assetStatus = $openComplaintCount >= 2
            ? 'Bermasalah'
            : $this->generalAssetStatusFromMaintenance($maintenance->m_status);

        if ($assetStatus !== $asset->asset_status) {
            DB::table('asset')
                ->where('asset_ID', $assetId)
                ->update(['asset_status' => $assetStatus]);
        }

        if (in_array($asset->asset_category, ['network', 'Rangkaian'], true)) {
            DB::table('network')
                ->where('asset_ID', $assetId)
                ->update(['hardware_status' => $assetStatus]);
        }

        if (in_array($asset->asset_category, ['server', 'Server', 'Pelayan'], true)) {
            DB::table('servers')
                ->where('asset_ID', $assetId)
                ->update(['server_status' => $assetStatus]);
        }
    }

    /** Tukar status penyelenggaraan umum kepada label status dalam daftar aset. */
    public function generalAssetStatusFromMaintenance(?string $maintenanceStatus): string
    {
        return match ($maintenanceStatus ?? 'Baru') {
            'Dalam Proses Penyelenggaraan' => 'Dalam Penyelenggaraan',
            'Dalam Proses Gantian' => 'Dalam Gantian',
            'Selesai' => 'Baik',
            'Dilupuskan' => 'Dilupuskan',
            default => 'Bermasalah',
        };
    }

    /** Tukar status satu aduan kepada status aset untuk paparan dalam konteks aduan itu. */
    public function statusFromSingleComplaint(?string $maintenanceStatus): ?string
    {
        if ($maintenanceStatus === null || $maintenanceStatus === 'Baru') {
            return 'Bermasalah';
        }

        return match ($maintenanceStatus) {
            'Akan dijadualkan' => 'Bermasalah',
            'Dalam Proses Penyelenggaraan' => 'Dalam Penyelenggaraan',
            'Dalam Proses Gantian' => 'Dalam Gantian',
            'Selesai' => 'Selesai',
            'Dilupuskan' => 'Dilupuskan',
            default => 'Bermasalah',
        };

    }

    /** Jumlahkan kos aset tanpa kos aduan yang sedang ditutup. Aset dikunci oleh pemanggil. */
    private function maintenanceTotalBeforeComplaint(string $assetId, int $complaintId): int|float|string
    {
        return DB::table('maintenance')
            ->where('asset_ID', $assetId)
            ->where('c_ID', '!=', $complaintId)
            ->sum('m_cost');
    }

    /** Kira semula dan simpan jumlah kos penyelenggaraan bagi aset yang berubah. */
    private function syncMaintenanceGrandTotal(string $assetId): void
    {
        $grandTotal = DB::table('maintenance')
            ->where('asset_ID', $assetId)
            ->sum('m_cost');

        DB::table('asset')
            ->where('asset_ID', $assetId)
            ->update(['asset_m_grandtotal' => $grandTotal]);
    }
}
