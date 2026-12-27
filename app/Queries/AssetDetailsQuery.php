<?php

// Ambil rekod sokongan untuk dialog aset, termasuk lesen, pelupusan dan sejarah penyelenggaraan.

namespace App\Queries;

use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class AssetDetailsQuery
{
    /**
     * Bagi aduan terbuka (c), jumlahkan kos sebenar kod aduan lain pada aset yang sama.
     * Rekod penyelenggaraan (m) yang selesai menggunakan nilai tersimpan ketika ditutup.
     */
    public const PREVIOUS_MAINTENANCE_COST_SQL = <<<'SQL'
        CASE WHEN m.m_status = 'Selesai' THEN m.previous_m_total
             ELSE (SELECT COALESCE(SUM(other_m.m_cost), 0)
                   FROM maintenance AS other_m
                   WHERE other_m.asset_ID = c.asset_ID AND other_m.c_ID <> c.c_ID)
        END
        SQL;

    /** Ambil sejarah pembaharuan lesen dan kumpulkan mengikut aset pada halaman semasa. */
    public function licenseRenewalHistory(LengthAwarePaginator $assets): Collection
    {
        return DB::table('asset_license')
            ->whereIn('asset_ID', $assets->getCollection()->pluck('asset_ID'))
            ->whereNotNull('renew_at')
            ->orderByDesc('renew_at')
            ->get(['asset_ID', 'renew_at', 'amount_paid', 'license_expiration_date'])
            ->groupBy('asset_ID');
    }

    /** Ambil rekod pelupusan aset pada halaman semasa dalam satu pertanyaan. */
    public function disposals(LengthAwarePaginator $assets): Collection
    {
        return DB::table('asset_disposals')
            ->whereIn('asset_ID', $assets->getCollection()->where('asset_status', 'Dilupuskan')->pluck('asset_ID'))
            ->get()
            ->keyBy('asset_ID');
    }

    /** Cari aset yang memerlukan pagination berdasarkan bilangan aduan yang mempunyai penyelenggaraan. */
    public function assetsWithManyComplaints(LengthAwarePaginator $assets, int $pageSize): Collection
    {
        return $this->recordsMatchingComplaints()
            ->whereIn('m.asset_ID', $assets->getCollection()->pluck('asset_ID'))
            ->groupBy('m.asset_ID')
            ->havingRaw('COUNT(DISTINCT m.c_ID) > ?', [$pageSize])
            ->pluck('m.asset_ID');
    }

    /** Ambil rekod minimum untuk menentukan status aset yang dialognya belum dibuka. */
    public function maintenanceStatuses(Collection $assetIds): Collection
    {
        return $assetIds->isEmpty() ? collect() : $this->recordsMatchingComplaints()
            ->whereIn('m.asset_ID', $assetIds)
            ->get(['m.asset_ID', 'm.m_ID', 'm.c_ID', 'm.m_status'])
            ->groupBy('asset_ID');
    }

    /** Padankan rekod melalui kod aduan dan kod aset supaya pasangan yang berbeza tidak bercampur. */
    private function recordsMatchingComplaints(): Builder
    {
        return DB::table('maintenance as m')
            ->join('complaint as c', function ($join): void {
                $join->on('c.c_ID', '=', 'm.c_ID')->on('c.asset_ID', '=', 'm.asset_ID');
            });
    }

    public function assetIdsWithComplaints(LengthAwarePaginator $assets): array
    {
        return DB::table('complaint')->whereIn('asset_ID', $assets->getCollection()->pluck('asset_ID'))
            ->distinct()->pluck('asset_ID')->all();
    }

    /** Ambil rekod penyelenggaraan dan kira kos terdahulu bagi aduan yang dipilih. */
    public function maintenanceRecords(LengthAwarePaginator $assets, array $selections, Collection $deferredAssets): Collection
    {
        $assetIds = $assets->getCollection()->pluck('asset_ID')->diff($deferredAssets);

        if ($assetIds->isNotEmpty()) {
            // Ambil aduan dan rekod penyelenggaraan bagi aset di halaman ini.
            $query = $this->recordsMatchingComplaints()
                ->leftJoin('staff as review_staff', 'review_staff.Staff_ID', '=', 'm.staff_review_by')
                ->whereIn('m.asset_ID', $assetIds)
                ->select(
                    'm.m_ID',
                    'm.asset_ID',
                    'm.c_ID',
                    'm.m_date',
                    'm.m_cost',
                    'm.previous_m_total',
                    'm.estimated_m_cost',
                    'm.m_status',
                    'm.m_type',
                    'm.staff_review',
                    'm.staff_review_by',
                    DB::raw('(SELECT h.scheduled_date_to FROM maintenance_status_history AS h WHERE h.maintenance_id = m.m_ID AND h.scheduled_date_to IS NOT NULL ORDER BY h.id DESC LIMIT 1) AS scheduled_date'),
                    'c.c_title',
                    'c.nama as complaint_reporter',
                    'c.department as complaint_department',
                    'c.c_reporter_position as complaint_position',
                    'c.c_damage_date as complaint_damage_date',
                    'c.c_description as complaint_description',
                    'c.c_date as complaint_date',
                    'review_staff.Staff_Name as staff_review_author'
                );

            $conditions = [];
            $bindings = [];
            foreach ($assetIds as $assetId) {
                foreach ($selections[$assetId] ?? [] as $complaintId) {
                    $conditions[] = '(m.asset_ID = ? AND m.c_ID = ?)';
                    array_push($bindings, $assetId, $complaintId);
                }
            }
            if ($conditions !== []) {
                $query->selectRaw('CASE WHEN '.implode(' OR ', $conditions)
                    .' THEN '.self::PREVIOUS_MAINTENANCE_COST_SQL.' END AS displayed_previous_m_total', $bindings);
            }

            return $query->orderByDesc('m.m_ID')->get()->groupBy('asset_ID');
        }

        return collect();
    }

    /** Ambil sejarah perubahan penyelenggaraan dan nama staf bagi aset yang dipaparkan. */
    public function maintenanceHistory(
        LengthAwarePaginator $assets,
        array $selections = [],
        array $deferredAssets = [],
        array $pagedAssets = [],
    ): Collection {
        $assetIds = $assets->getCollection()->pluck('asset_ID')->diff($deferredAssets);
        $generalAssets = $assetIds->diff(array_keys(array_diff($selections, ['all'])))->diff($pagedAssets);

        return DB::table('maintenance_status_history as h')
            ->join('maintenance as m', 'm.m_ID', '=', 'h.maintenance_id')
            ->leftJoin('staff as s', 's.Staff_ID', '=', 'h.Staff_ID')
            ->where(function (Builder $query) use ($generalAssets, $assetIds, $selections): void {
                $query->whereIn('m.asset_ID', $generalAssets);
                foreach ($assetIds as $assetId) {
                    if (isset($selections[$assetId]) && $selections[$assetId] !== 'all') {
                        $query->orWhere(fn (Builder $selected) => $selected
                            ->where('m.asset_ID', $assetId)->where('m.c_ID', $selections[$assetId]));
                    }
                }
            })
            ->select(
                'm.asset_ID',
                'h.maintenance_id',
                'm.c_ID',
                'h.change_type',
                'h.status_from',
                'h.status_to',
                'h.scheduled_date_from',
                'h.scheduled_date_to',
                'h.m_date_from',
                'h.m_date_to',
                'h.m_cost_from',
                'h.m_cost_to',
                'h.Staff_ID',
                'h.changed_at',
                's.Staff_Name'
            )
            ->orderBy('h.changed_at')
            ->orderBy('h.id')
            ->get()
            ->groupBy('asset_ID');
    }
}
