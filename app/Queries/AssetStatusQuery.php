<?php

namespace App\Queries;

use Illuminate\Support\Facades\DB;

class AssetStatusQuery
{
    /** Gunakan rekod terkini setiap aduan untuk menentukan status umum aset. */
    public function fromComplaints(string $assetId, bool $requireComplaintId): ?string
    {
        $openMaintenanceQuery = DB::table('maintenance as m')
            ->join('complaint as c', function ($join): void {
                $join->on('c.c_ID', '=', 'm.c_ID')
                    ->on('c.asset_ID', '=', 'm.asset_ID');
            })
            ->where('m.asset_ID', $assetId);

        if ($requireComplaintId) {
            $openMaintenanceQuery->whereNotNull('m.c_ID');
        }

        $openMaintenanceQuery->whereRaw(
            'm.m_ID = (
                SELECT MAX(latest_m.m_ID)
                FROM maintenance as latest_m
                WHERE latest_m.asset_ID = m.asset_ID
                    AND latest_m.c_ID = m.c_ID
            )'
        )->where(function ($query): void {
            $query->whereNull('m.m_status')
                ->orWhere('m.m_status', '!=', 'Selesai');
        });

        $openComplaintCount = (clone $openMaintenanceQuery)->distinct()->count('m.c_ID');
        $maintenance = $openMaintenanceQuery->orderByDesc('m.c_ID')
            ->orderByDesc('m.m_ID')
            ->first(['m.m_status']);

        // Jika tiada aduan terbuka, gunakan rekod aduan terakhir yang telah selesai.
        if ($maintenance === null) {
            $latestComplaintId = DB::table('complaint')
                ->where('asset_ID', $assetId)
                ->max('c_ID');

            if ($latestComplaintId === null) {
                return null;
            }

            $maintenance = DB::table('maintenance')
                ->where('asset_ID', $assetId)
                ->where('c_ID', $latestComplaintId)
                ->orderByDesc('m_ID')
                ->first(['m_status']);

            if ($maintenance === null) {
                return null;
            }
        }

        return $openComplaintCount >= 2
            ? 'Bermasalah'
            : $this->generalStatus($maintenance->m_status);
    }

    public function generalStatus(?string $maintenanceStatus): string
    {
        return match ($maintenanceStatus ?? 'Baru') {
            'Dalam Proses Penyelenggaraan' => 'Dalam Penyelenggaraan',
            'Dalam Proses Gantian' => 'Dalam Gantian',
            'Selesai' => 'Baik',
            'Dilupuskan' => 'Dilupuskan',
            default => 'Bermasalah',
        };
    }
}
