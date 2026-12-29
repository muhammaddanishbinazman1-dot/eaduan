<?php

// Sediakan ringkasan, carian, penapis dan senarai berhalaman untuk halaman Aset.

namespace App\Queries;

use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class AssetIndexQuery
{
    /**
     * Senarai tahun dari aset terawal diterima hingga tahun semasa.
     * Tahun baharu ditambah sendiri apabila kalendar bertukar.
     *
     * @return list<int>
     */
    public function availableYears(): array
    {
        $tahunSemasa = now()->year;
        $tarikhTerlama = AssetVisibility::withoutDeleted(DB::table('asset'))->min('date_received');
        $tahunPertama = $tarikhTerlama !== null
            ? min((int) date('Y', strtotime($tarikhTerlama)), $tahunSemasa)
            : $tahunSemasa;

        return range($tahunPertama, $tahunSemasa);
    }

    /** Kira bilangan aset dan jumlah kos yang digunakan dalam kad box ringkasan. */
    public function summary(array $categoryValues, string $tahunDipilih = 'all'): array
    {
        $jumlahAsetMengikutNilaiKategori = AssetVisibility::withoutDeleted(DB::table('asset'))
            ->select('asset_category')
            ->selectRaw('COUNT(*) as total')
            ->whereIn('asset_category', array_merge(...array_values($categoryValues)))
            ->when($tahunDipilih !== 'all', function (Builder $query) use ($tahunDipilih): void {

                // Kiraan tab mengikut tahun, tetapi kad ringkasan kekal seperti biasa.
                $query->where('date_received', '>=', $tahunDipilih.'-01-01')
                    ->where('date_received', '<', ((int) $tahunDipilih + 1).'-01-01');
            })
            ->groupBy('asset_category')
            ->pluck('total', 'asset_category');
        $jumlahAsetMengikutKategori = [];
        foreach ($categoryValues as $assetCategory => $databaseValues) {
            $jumlahAsetMengikutKategori[$assetCategory] = collect($databaseValues)
                ->sum(fn (string $databaseValue): int => (int) $jumlahAsetMengikutNilaiKategori->get($databaseValue, 0));
        }
        $physicalAssetTotals = AssetVisibility::withoutDeleted(DB::table('asset'))
            ->whereNotIn('asset_category', $categoryValues['license'])
            ->selectRaw('COUNT(*) as asset_count, SUM(asset_cost) as base_cost')
            ->first();
        $jumlahAsetIct = (int) $physicalAssetTotals->asset_count;
        $jumlahKosPenyelenggaraan = AssetVisibility::withoutDeleted(DB::table('asset as a'), 'a.asset_status')
            ->join('maintenance as m', 'm.asset_ID', '=', 'a.asset_ID')
            ->whereIn('a.asset_category', array_merge($categoryValues['Hardware_Accessories'], $categoryValues['server'], $categoryValues['network']))
            ->sum('m.m_cost');
        $kosAsetAsas = $physicalAssetTotals->base_cost ?: 0;
        $jumlahLanggananLesen = AssetVisibility::withoutDeleted(DB::table('asset as a'), 'a.asset_status')
            ->join('asset_license as al', 'al.asset_ID', '=', 'a.asset_ID')
            ->whereIn('a.asset_category', $categoryValues['license'])
            ->whereNotNull('al.License_ID')
            ->distinct()
            ->count('al.License_ID');
        $jumlahKosLesenPerisian = AssetVisibility::withoutDeleted(DB::table('asset as a'), 'a.asset_status')
            ->join('asset_license as al', 'al.asset_ID', '=', 'a.asset_ID')
            ->whereIn('a.asset_category', $categoryValues['license'])
            ->sum('al.amount_paid') ?? 0;

        return compact(
            'jumlahAsetMengikutKategori',
            'jumlahAsetIct',
            'jumlahKosPenyelenggaraan',
            'kosAsetAsas',
            'jumlahLanggananLesen',
            'jumlahKosLesenPerisian'
        );
    }

    /** Kira aset setiap tahun bagi semua kategori inventori, termasuk lesen. */
    public function yearlyCounts(array $categoryValues): array
    {
        return AssetVisibility::withoutDeleted(DB::table('asset'))
            ->whereIn('asset_category', array_merge(...array_values($categoryValues)))
            ->whereNotNull('date_received')
            ->selectRaw('SUBSTR(date_received, 1, 4) as tahun, COUNT(*) as jumlah')
            ->groupByRaw('SUBSTR(date_received, 1, 4)')
            ->pluck('jumlah', 'tahun')
            ->all();
    }

    /**
     * Kenal pasti kod aduan dalam permintaan yang tidak sepadan dengan aset atau kategori.
     *
     * @param  array<string, array<int|string, string>>  $selectionsByField
     * @param  array<string, list<string>>  $categoryValues
     * @return array<int, string>
     */
    public function invalidComplaintSelectionFields(
        string $category,
        array $selectionsByField,
        array $categoryValues,
        Closure $filterHeavyMaintenance
    ): array {
        $checks = [];
        foreach ($selectionsByField as $field => $selections) {
            foreach ($selections as $assetId => $selection) {
                $complaintId = $selection === 'all' ? null : (int) $selection;
                $key = serialize([$assetId, $complaintId]);
                $checks[$key] ??= ['assetId' => $assetId, 'complaintId' => $complaintId, 'fields' => []];
                $checks[$key]['fields'][$field] = true;
            }
        }

        if ($checks === []) {
            return [];
        }

        $eligibleAsset = AssetVisibility::withoutDeleted(DB::table('asset as a'), 'a.asset_status')
            ->when(in_array($category, ['Hardware_Accessories', 'network', 'server'], true),
                fn (Builder $query) => $query->whereIn('a.asset_category', $categoryValues[$category]))
            ->when($category === 'maintenance', function (Builder $query) use ($categoryValues, $filterHeavyMaintenance): void {
                $query->whereNotIn('a.asset_category', $categoryValues['license'])
                    ->whereExists(function (Builder $maintenance) use ($filterHeavyMaintenance): void {
                        $maintenance->selectRaw('1')->from('maintenance as m')->whereColumn('m.asset_ID', 'a.asset_ID');
                        $filterHeavyMaintenance($maintenance);
                    });
            });

        $eligibleComplaint = DB::table('maintenance as m')
            ->join('complaint as c', function ($join): void {
                $join->on('c.c_ID', '=', 'm.c_ID')->on('c.asset_ID', '=', 'm.asset_ID');
            })
            ->when($category === 'maintenance', $filterHeavyMaintenance)
            ->selectRaw('1');

        $invalidFields = [];
        // Kongsi semakan pasangan yang sama dan kekalkan perbandingan ID oleh pangkalan data.
        foreach (array_chunk(array_values($checks), 50) as $batch) {
            $query = DB::query();
            foreach ($batch as $index => $check) {
                $candidate = (clone $eligibleAsset)->where('a.asset_ID', $check['assetId']);
                if ($check['complaintId'] !== null) {
                    $candidate->whereExists((clone $eligibleComplaint)
                        ->where('m.asset_ID', $check['assetId'])
                        ->where('m.c_ID', $check['complaintId']));
                }
                $query->selectSub($candidate->selectRaw('1')->limit(1), 'selection_'.$index);
            }

            $matched = (array) $query->first();
            foreach ($batch as $index => $check) {
                if ($matched['selection_'.$index] === null) {
                    $invalidFields += $check['fields'];
                }
            }
        }

        return array_values(array_intersect(array_keys($selectionsByField), array_keys($invalidFields)));
    }

    /** Tapis dan susun senarai aset serta cari halaman aset sasaran jika pautan membukanya terus. */
    public function paginate(
        string $category,
        string $search,
        string $statusFilter,
        array $complaintSelections,
        array $validated,
        array $categoryValues,
        Closure $filterHeavyMaintenance,
        string $sortDirection,
        int $assetsPerPage,
        array $listOptions,
        string $tahunDipilih = 'all'
    ): LengthAwarePaginator {
        $latestComplaintExistsSql = 'EXISTS (
            SELECT 1
            FROM complaint as latest_c
            WHERE latest_c.asset_ID = a.asset_ID
        )';
        $latestComplaintStatusSql = '(
            SELECT latest_m.m_status
            FROM maintenance as latest_m
            WHERE latest_m.asset_ID = a.asset_ID
                AND latest_m.c_ID = (
                    SELECT MAX(latest_c.c_ID)
                    FROM complaint as latest_c
                    WHERE latest_c.asset_ID = a.asset_ID
                )
            ORDER BY latest_m.m_ID DESC
            LIMIT 1
        )';
        $openComplaintRecordsSql = "FROM maintenance as open_m
            INNER JOIN complaint as open_c
                ON open_c.c_ID = open_m.c_ID AND open_c.asset_ID = open_m.asset_ID
            WHERE open_m.asset_ID = a.asset_ID
                AND open_m.m_ID = (
                    SELECT MAX(latest_m.m_ID)
                    FROM maintenance as latest_m
                    WHERE latest_m.asset_ID = open_m.asset_ID
                        AND latest_m.c_ID = open_m.c_ID
                )
                AND (open_m.m_status IS NULL OR open_m.m_status != 'Selesai')";
        $openComplaintCountSql = "(SELECT COUNT(DISTINCT open_m.c_ID) {$openComplaintRecordsSql})";
        $latestOpenComplaintStatusSql = "(SELECT COALESCE(open_m.m_status, 'Baru')
            {$openComplaintRecordsSql}
            ORDER BY open_m.c_ID DESC, open_m.m_ID DESC
            LIMIT 1)";
        $fallbackAssetStatusSql = $category === 'network'
            ? 'COALESCE(nw.hardware_status, a.asset_status)'
            : 'a.asset_status';
        $generalAssetStatusSql = "CASE
            WHEN a.asset_status = 'Dilupuskan' THEN 'Dilupuskan'
            WHEN {$openComplaintCountSql} >= 2 THEN 'Bermasalah'
            WHEN {$latestComplaintExistsSql} THEN CASE COALESCE({$latestOpenComplaintStatusSql}, {$latestComplaintStatusSql}, 'Baru')
                WHEN 'Dalam Proses Penyelenggaraan' THEN 'Dalam Penyelenggaraan'
                WHEN 'Dalam Proses Gantian' THEN 'Dalam Gantian'
                WHEN 'Selesai' THEN 'Baik'
                WHEN 'Dilupuskan' THEN 'Dilupuskan'
                ELSE 'Bermasalah'
            END
            ELSE {$fallbackAssetStatusSql}
        END";

        $assetQuery = AssetVisibility::withoutDeleted(DB::table('asset as a'), 'a.asset_status')
            ->leftJoin('staff as s', 's.Staff_ID', '=', 'a.Staff_ID')
            ->select(
                'a.asset_ID',
                'a.asset_name',
                'a.asset_type',
                'a.asset_category',
                'a.brand',
                'a.asset_cost',
                'a.asset_m_grandtotal',
                'a.asset_status',
                'a.date_received',
                'a.Staff_ID',
                'a.asset_owner',
                'a.asset_sub_unit',
                's.Staff_Name',
                'nw.network_ID',
                'nw.ip_address',
                'nw.hardware_type',
                'nw.hardware_status',
                'nw.hardware_price',
                'license_details.License_ID as license_id',
                'license_details.license_status',
                'license_details.expiration_date',
                'license_details.tarikh_pasang',
                'license_details.license_price',
                DB::raw('(SELECT MAX(al_version.asset_license_ID) FROM asset_license as al_version WHERE al_version.asset_ID = a.asset_ID) as license_renewal_version'),
                'license_payment_totals.amount_paid_total',
                'serv.server_ID',
                'serv.server_name',
                'serv.server_status',
                'serv.receive_date',
                'serv.server_performance',
                'serv.last_update',
                'serv.server_OS as server_os',
                'serv.server_cost'
            )
            ->addSelect(DB::raw(
                '(SELECT MAX(c_latest.c_ID) FROM complaint as c_latest WHERE c_latest.asset_ID = a.asset_ID) as latest_complaint_id'
            ))
            ->leftJoinSub(
                DB::table('asset_license as al')
                    ->join('license as l', 'l.License_ID', '=', 'al.License_ID')
                    ->select(
                        'al.asset_ID',
                        'al.License_ID',
                        'l.license_status',
                        'l.expiration_date',
                        'al.tarikh_pasang',
                        'l.license_price'
                    )
                    ->whereRaw('al.asset_license_ID = (SELECT MAX(al_latest.asset_license_ID) FROM asset_license as al_latest WHERE al_latest.asset_ID = al.asset_ID AND al_latest.License_ID = al.License_ID)')
                    ->whereRaw('al.License_ID = (SELECT MAX(al_latest.License_ID) FROM asset_license as al_latest WHERE al_latest.asset_ID = al.asset_ID)'),
                'license_details',
                'license_details.asset_ID',
                '=',
                'a.asset_ID'
            )
            ->leftJoinSub(
                DB::table('asset_license as payment')
                    ->select('payment.asset_ID')
                    ->selectRaw('SUM(payment.amount_paid) as amount_paid_total')
                    ->groupBy('payment.asset_ID'),
                'license_payment_totals',
                'license_payment_totals.asset_ID',
                '=',
                'a.asset_ID'
            )
            ->leftJoin('network as nw', 'nw.asset_ID', '=', 'a.asset_ID')
            ->LEFTJoin('servers as serv', 'serv.asset_ID', '=', 'a.asset_ID')
            ->addSelect('a.asset_m_grandtotal as maintenance_cost')
            ->when($search !== '', function ($query) use ($search, $category, $complaintSelections) {
                $like = "%{$search}%";

                $query->where(function ($searchQuery) use ($like, $category, $complaintSelections) {
                    $searchQuery->where('a.asset_ID', 'like', $like)
                        ->orWhere('a.asset_name', 'like', $like)
                        ->orWhere('a.asset_type', 'like', $like)
                        ->orWhere('a.brand', 'like', $like)
                        ->orWhere('a.asset_owner', 'like', $like)
                        ->orWhere('a.asset_sub_unit', 'like', $like);

                    if ($category === 'network') {
                        $searchQuery->orWhere('nw.hardware_type', 'like', $like)
                            ->orWhere('nw.ip_address', 'like', $like)
                            ->orWhere('nw.hardware_status', 'like', $like);
                    }

                    if ($category === 'server') {
                        $selectedServerComplaints = array_filter(
                            $complaintSelections,
                            fn ($complaintId) => $complaintId !== 'all'
                        );

                        $searchQuery->orWhere(function ($statusQuery) use (
                            $like,
                            $selectedServerComplaints
                        ) {
                            if ($selectedServerComplaints === []) {
                                $statusQuery->where('serv.server_status', 'like', $like);

                                return;
                            }

                            $statusQuery->where(function ($complaintStatusQuery) use (
                                $like,
                                $selectedServerComplaints
                            ) {
                                foreach ($selectedServerComplaints as $assetId => $complaintId) {
                                    $complaintStatusQuery->orWhereExists(function ($maintenanceQuery) use (
                                        $assetId,
                                        $complaintId,
                                        $like
                                    ) {
                                        $maintenanceQuery
                                            ->selectRaw('1')
                                            ->from('maintenance as selected_m')
                                            ->whereColumn('selected_m.asset_ID', 'a.asset_ID')
                                            ->where('selected_m.asset_ID', $assetId)
                                            ->where('selected_m.c_ID', (int) $complaintId)
                                            ->whereRaw(
                                                'selected_m.m_ID = (
                                SELECT MAX(latest_m.m_ID)
                                FROM maintenance as latest_m
                                WHERE latest_m.asset_ID = selected_m.asset_ID
                                    AND latest_m.c_ID = selected_m.c_ID
                            )'
                                            )
                                            ->whereRaw(
                                                "CASE COALESCE(selected_m.m_status, 'Baru')
                                WHEN 'Baru' THEN 'Bermasalah'
                                WHEN 'Akan dijadualkan' THEN 'Bermasalah'
                                WHEN 'Dalam Proses Penyelenggaraan'
                                    THEN 'Dalam Penyelenggaraan'
                                WHEN 'Dalam Proses Gantian' THEN 'Dalam Gantian'
                                WHEN 'Selesai' THEN 'Selesai'
                                WHEN 'Dilupuskan' THEN 'Dilupuskan'
                                ELSE a.asset_status
                            END LIKE ?",
                                                [$like]
                                            );
                                    });
                                }
                            })->orWhere(function ($assetStatusQuery) use (
                                $like,
                                $selectedServerComplaints
                            ) {
                                $assetStatusQuery
                                    ->whereNotIn('a.asset_ID', array_keys($selectedServerComplaints))
                                    ->where('serv.server_status', 'like', $like);
                            });
                        });

                        return;
                    }

                    if ($category === 'license') {
                        $searchQuery->orWhereRaw(
                            "CASE
                    WHEN license_details.expiration_date IS NULL
                        THEN license_details.license_status
                    WHEN license_details.expiration_date < ?
                        THEN 'Tamat Tempoh'
                    ELSE 'Aktif'
                END LIKE ?",
                            [today()->toDateString(), $like]
                        );

                        return;
                    }

                    $searchQuery->orWhere('a.asset_status', 'like', $like);
                });
            })

            ->when(
                in_array($category, ['Hardware_Accessories', 'network', 'server', 'license'], true),
                fn ($query) => $query->whereIn(
                    'a.asset_category',
                    $categoryValues[$category]
                )
            )

             // Tab Semua: hadkan kepada kategori yang dikira pada tab dan penapis tahun.
            ->when(
                $category === 'all',
                fn (Builder $query) => $query->whereIn('a.asset_category', array_merge(...array_values($categoryValues)))
            )
            ->when($category === 'maintenance', function (Builder $query) use ($filterHeavyMaintenance, $categoryValues): void {
                $query->whereNotIn('a.asset_category', $categoryValues['license']);
                $query->whereExists(function (Builder $subQuery) use ($filterHeavyMaintenance): void {
                    $subQuery->selectRaw('1')
                        ->from('maintenance as m')
                        ->whereColumn('m.asset_ID', 'a.asset_ID');

                    $filterHeavyMaintenance($subQuery);
                });
            })
            ->when(
                in_array($category, ['Hardware_Accessories', 'network', 'server'], true)
                    && $statusFilter !== 'all',
                function (Builder $query) use ($statusFilter, $generalAssetStatusSql): void {
                    if ($statusFilter === 'Lain-lain') {
                        $query->whereRaw(
                            "({$generalAssetStatusSql}) IN (?, ?)",
                            ['Dalam Penyelenggaraan', 'Dalam Gantian']
                        );

                        return;
                    }

                    if ($statusFilter === 'Dilupuskan') {
                        $query->where('a.asset_status', 'Dilupuskan');

                        return;
                    }

                    $query->whereRaw(
                        "({$generalAssetStatusSql}) = ?",
                        [$statusFilter]
                    );
                }
            )
            ->when(
                $category === 'license' && $statusFilter !== 'all',
                fn (Builder $query) => $query->whereRaw(
                    "CASE
                        WHEN license_details.expiration_date IS NULL
                            THEN license_details.license_status
                        WHEN license_details.expiration_date < ?
                            THEN 'Tamat Tempoh'
                        ELSE 'Aktif'
                    END = ?",
                    [today()->toDateString(), $statusFilter]
                )
            )
            // Pemutus seri memastikan aset rangkaian tanpa rekod perkakasan tetap tersusun konsisten.
            ->when(
                $category === 'network',
                fn (Builder $query) => $query->orderBy('nw.network_ID', $sortDirection)
            )
            ->orderBy('a.asset_ID', $sortDirection);

        // Tapis mengikut tahun aset diterima. "all" memaparkan semua, termasuk aset tanpa tarikh.
        if ($tahunDipilih !== 'all') {
            $assetQuery
                ->where('a.date_received', '>=', $tahunDipilih.'-01-01')
                ->where('a.date_received', '<', ((int) $tahunDipilih + 1).'-01-01');
        }

        $targetPage = $this->targetPage(
            $assetQuery,
            $category,
            $sortDirection,
            $assetsPerPage,
            $validated
        );

        // Bawa filter bersama pautan pagination.
        return $assetQuery->paginate($assetsPerPage, ['*'], 'page', $targetPage)
            ->appends(array_filter([
                'category' => $category,
                'q' => $search !== '' ? $search : null,
                'status' => $statusFilter !== 'all' ? $statusFilter : null,
                'complaint_id' => $complaintSelections !== [] ? $complaintSelections : null,
                ...$listOptions,
            ]));
    }

    /** Cari halaman aset sasaran mengikut susunan senarai sebelum membuka dialog. */
    private function targetPage(
        Builder $assetQuery,
        string $category,
        string $sortDirection,
        int $assetsPerPage,
        array $validated
    ): ?int {
        $targetAssetId = $validated['open_disposal'] ?? $validated['open_asset']
            ?? ($category === 'license' ? ($validated['goto_license'] ?? null) : null);

        if (
            $targetAssetId === null
            || ! in_array($category, ['Hardware_Accessories', 'network', 'server', 'license'], true)
        ) {
            return null;
        }

        $targetAsset = (clone $assetQuery)
            ->where('a.asset_ID', $targetAssetId)
            ->first(['a.asset_ID', 'nw.network_ID']);

        if ($targetAsset === null) {
            return null;
        }

        $before = $sortDirection === 'asc' ? '<' : '>';
        $assetsBeforeTargetQuery = clone $assetQuery;

        if ($category === 'network') {
            // Kekalkan kedudukan NULL dan pemutus seri dengan ORDER BY bagi kedua-dua arah.
            $networkId = $targetAsset->network_ID;

            $assetsBeforeTargetQuery->where(function (Builder $query) use (
                $networkId,
                $targetAsset,
                $before,
                $sortDirection
            ): void {
                $query->where(
                    fn (Builder $tie) => $tie
                        ->where('nw.network_ID', $networkId)
                        ->where('a.asset_ID', $before, $targetAsset->asset_ID)
                );

                if ($networkId === null && $sortDirection === 'desc') {
                    $query->orWhereNotNull('nw.network_ID');
                }

                if ($networkId !== null) {
                    $query->orWhere('nw.network_ID', $before, $networkId);

                    if ($sortDirection === 'asc') {
                        $query->orWhereNull('nw.network_ID');
                    }
                }
            });
        } else {
            $assetsBeforeTargetQuery->where(
                'a.asset_ID',
                $before,
                $targetAsset->asset_ID
            );
        }

        return intdiv($assetsBeforeTargetQuery->count(), $assetsPerPage) + 1;
    }
}
