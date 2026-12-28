<?php

namespace App\Services;

use App\Queries\AssetStatusQuery;
use App\Queries\AssetVisibility;
use Illuminate\Support\Facades\DB;

class ComplaintOperations
{
    public function __construct(private AssetStatusQuery $assetStatusQuery) {}

    /** Simpan aduan dan notifikasi, atau pulangkan sebab aset tidak boleh dilaporkan. */
    public function create(
        string $assetId,
        string $nama,
        string $department,
        string $reporterPosition,
        string $damageDate,
        string $cTitle,
        string $cDescription,
    ): ?string {
        return DB::transaction(function () use (
            $assetId,
            $nama,
            $department,
            $reporterPosition,
            $damageDate,
            $cTitle,
            $cDescription
        ): ?string {
            // Kunci aset supaya dua aduan serentak tidak melepasi had aduan terbuka.
            $asset = DB::table('asset')
                ->where('asset_ID', $assetId)
                ->lockForUpdate()
                ->first(['asset_ID', 'asset_status', 'asset_category', 'asset_m_grandtotal']);

            if ($asset === null || $asset->asset_status === AssetVisibility::DELETED_STATUS) {
                return 'not_found';
            }

            if (in_array($asset->asset_category, ['license', 'Lesen', 'Lesen Perisian'], true)) {
                return 'license';
            }

            if ($asset->asset_status === 'Dilupuskan') {
                return 'inactive';
            }

            // Aduan tanpa rekod selesai yang terkini masih dikira terbuka.
            $openComplaintCount = DB::table('complaint as c')
                ->where('c.asset_ID', $assetId)
                ->whereNotExists(function ($query): void {
                    $query->selectRaw('1')
                        ->from('maintenance as m')
                        ->whereColumn('m.asset_ID', 'c.asset_ID')
                        ->whereColumn('m.c_ID', 'c.c_ID')
                        ->whereRaw(
                            'm.m_ID = (
                                SELECT MAX(latest_m.m_ID)
                                FROM maintenance as latest_m
                                WHERE latest_m.asset_ID = m.asset_ID
                                    AND latest_m.c_ID = m.c_ID
                            )'
                        )
                        ->where('m.m_status', 'Selesai');
                })
                ->count();

            if ($openComplaintCount >= 2) {
                return 'open_complaint';
            }

            $createdAt = now();
            $complaintId = DB::table('complaint')->insertGetId([
                'nama' => $nama,
                'department' => $department,
                'c_reporter_position' => $reporterPosition !== '' ? $reporterPosition : null,
                'c_damage_date' => $damageDate,
                'c_title' => $cTitle,
                'c_description' => $cDescription,
                'c_date' => $createdAt,
                'asset_ID' => $assetId,
            ]);

            $maintenanceDescription = "Tindakan akan diambil.{$complaintId}: {$cTitle}";

            DB::table('maintenance')->insert([
                'm_description' => $maintenanceDescription,
                'previous_m_total' => $asset->asset_m_grandtotal,
                'm_status' => 'Baru',
                'm_type' => 'ringan',
                'asset_ID' => $assetId,
                'Staff_ID' => null,
                'c_ID' => $complaintId,
            ]);

            $this->syncAssetStatus($assetId);

            $notificationId = DB::table('notification')->insertGetId([
                'Notification_title' => $cTitle,
                'Notification_desc' => "Aduan baru: {$cTitle} ({$department})",
                'notification_date' => now(),
                'asset_ID' => $assetId,
                'c_ID' => $complaintId,
            ]);

            $staffList = DB::table('staff')
                ->where('Staff_Status', 'Aktif')
                ->pluck('Staff_ID');

            foreach ($staffList as $staffId) {
                DB::table('staff_notification')->insert([
                    'Staff_ID' => $staffId,
                    'Notification_ID' => $notificationId,
                    'read_at' => null,
                ]);
            }

            return null;
        });
    }

    /** Selaraskan status aset dan butiran kategori selepas aduan disimpan. */
    private function syncAssetStatus(string $assetId): void
    {
        $asset = DB::table('asset')
            ->where('asset_ID', $assetId)
            ->lockForUpdate()
            ->first(['asset_status', 'asset_category']);

        abort_unless($asset !== null, 404);

        if (
            in_array($asset->asset_category, ['license', 'Lesen', 'Lesen Perisian'], true)
            || $asset->asset_status === 'Dilupuskan'
        ) {
            return;
        }

        $assetStatus = $this->assetStatusQuery->fromComplaints($assetId, requireComplaintId: false);

        if ($assetStatus === null) {
            return;
        }

        DB::table('asset')
            ->where('asset_ID', $assetId)
            ->update(['asset_status' => $assetStatus]);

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
}
