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
            );

        // Tapis mengikut tahun aset diterima. "all" memaparkan semua, termasuk aset tanpa tarikh.
        if ($tahunDipilih !== 'all') {
            $assetQuery
                ->where('a.date_received', '>=', $tahunDipilih.'-01-01')
                ->where('a.date_received', '<', ((int) $tahunDipilih + 1).'-01-01');
        }

        $sortBy = $listOptions['sort_by'] ?? null;
        $direction = $sortDirection === 'desc' ? 'desc' : 'asc';
        $order = $category === 'network'
            ? "nw.network_ID {$direction}, a.asset_ID {$direction}"
            : "a.asset_ID {$direction}";
        $orderBindings = [];

        if ($sortBy !== null) {
            [$expression, $orderBindings] = $this->inventorySortExpression(
                $sortBy, $category, $statusFilter, $complaintSelections,
                $latestComplaintExistsSql, $generalAssetStatusSql,
            );

            if ($sortBy === 'status' && $category !== 'license') {
                // Susun status yang dipaparkan mengikut peringkat kerja aset.
                $expression = "CASE ({$expression})
                    WHEN 'Bermasalah' THEN 1
                    WHEN 'Dalam Penyelenggaraan' THEN 2
                    WHEN 'Dalam Proses Penyelenggaraan' THEN 2
                    WHEN 'Dalam Gantian' THEN 2
                    WHEN 'Dalam Proses Gantian' THEN 2
                    WHEN 'Baik' THEN 3
                    WHEN 'Selesai' THEN 3
                    WHEN 'Dilupuskan' THEN 4
                    WHEN 'Aktif' THEN ?
                    WHEN 'Tamat Tempoh' THEN ?
                    WHEN 'Tiada status' THEN ?
                    ELSE ?
                END";
                // Status lesen dan status lain di tab Semua kekal selepas aliran kerja aset.
                $orderBindings = [...$orderBindings, ...($direction === 'asc' ? [5, 6, 7, 8] : [-3, -2, -1, -4])];
            }

            $order = "{$expression} {$direction}, a.asset_ID {$direction}";
        }

        $assetQuery->orderByRaw($order, $orderBindings);

        $targetPage = $this->targetPage(
            $assetQuery,
            $category,
            $sortDirection,
            $assetsPerPage,
            $validated,
            $sortBy !== null ? $order : null,
            $orderBindings,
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
        array $validated,
        ?string $customOrder = null,
        array $orderBindings = [],
    ): ?int {
        $targetAssetId = $validated['open_disposal'] ?? $validated['open_asset']
            ?? ($category === 'license' ? ($validated['goto_license'] ?? null) : null);

        if (
            $targetAssetId === null
            || ! in_array($category, ['Hardware_Accessories', 'network', 'server', 'license'], true)
        ) {
            return null;
        }

        if ($customOrder !== null) {
            // Kira halaman sasaran menggunakan susunan yang sama dengan jadual.
            $rankedAssets = (clone $assetQuery)->reorder()->select('a.asset_ID')
                ->selectRaw("ROW_NUMBER() OVER (ORDER BY {$customOrder}) AS sorted_position", $orderBindings);

            $position = DB::query()->fromSub($rankedAssets, 'ranked_assets')
                ->where('asset_ID', $targetAssetId)->value('sorted_position');

            return $position === null ? null : intdiv((int) $position - 1, $assetsPerPage) + 1;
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

    /** Bina nilai susunan daripada lajur dan nilai yang dipaparkan dalam senarai. */
    private function inventorySortExpression(
        string $sortBy,
        string $category,
        string $statusFilter,
        array $complaintSelections,
        string $latestComplaintExistsSql,
        string $generalAssetStatusSql,
    ): array {
        $columns = [
            'asset_id' => 'a.asset_ID',
            'name' => 'a.asset_name',
            'owner' => "NULLIF(a.asset_owner, '')",
            'received' => 'a.date_received',
            'network_id' => 'nw.network_ID',
            'brand' => 'a.brand',
            'ip' => 'nw.ip_address',
            'payments' => 'COALESCE(license_payment_totals.amount_paid_total, 0)',
            'server_id' => 'serv.server_ID',
            'server_name' => 'serv.server_name',
            'os' => 'serv.server_OS',
        ];

        if (isset($columns[$sortBy])) {
            return [$columns[$sortBy], []];
        }

        $isNetwork = "a.asset_category IN ('network', 'Rangkaian')";
        $isLicense = "a.asset_category IN ('license', 'Lesen', 'Lesen Perisian')";
        $licenseStatus = "CASE
            WHEN license_details.expiration_date IS NULL THEN COALESCE(license_details.license_status, 'Tiada status')
            WHEN license_details.expiration_date < ? THEN 'Tamat Tempoh'
            ELSE 'Aktif'
        END";

        if ($sortBy === 'category') {
            return ["CASE
                WHEN {$isNetwork} THEN 'Rangkaian'
                WHEN {$isLicense} THEN 'Lesen Perisian'
                WHEN a.asset_category IN ('server', 'Server', 'Pelayan') THEN 'Pelayan'
                ELSE 'Perkakasan dan Aksesori'
            END", []];
        }

        if ($sortBy === 'cost') {
            return [match ($category) {
                'all' => "CASE
                    WHEN {$isLicense} THEN license_details.license_price
                    WHEN {$isNetwork} THEN COALESCE(a.asset_cost, nw.hardware_price)
                    ELSE a.asset_cost
                END",
                'network' => 'COALESCE(a.asset_cost, nw.hardware_price)',
                'license' => 'license_details.license_price',
                default => 'a.asset_cost',
            }, []];
        }

        if ($sortBy === 'maintenance_cost') {
            if ($category === 'server') {
                return ['a.asset_m_grandtotal', []];
            }

            return $this->sortBySelectedComplaintValue(
                $complaintSelections,
                'a.asset_m_grandtotal',
                '(SELECT SUM(sm.m_cost)
                    FROM maintenance AS sm
                    JOIN complaint AS sc ON sc.c_ID = sm.c_ID AND sc.asset_ID = sm.asset_ID
                    WHERE sm.asset_ID = a.asset_ID AND sm.c_ID = ?)',
            );
        }

        if ($category === 'license') {
            return [$licenseStatus, [today()->toDateString()]];
        }

        if (in_array($category, ['network', 'server'], true)) {
            return [$generalAssetStatusSql, []];
        }

        $selectedStatus = "COALESCE((SELECT sm.m_status
            FROM maintenance AS sm
            JOIN complaint AS sc ON sc.c_ID = sm.c_ID AND sc.asset_ID = sm.asset_ID
            WHERE sm.asset_ID = a.asset_ID AND sm.c_ID = ?
            ORDER BY sm.m_ID DESC LIMIT 1), 'Baru')";

        if ($category === 'all' || $statusFilter === 'Lain-lain') {
            $selectedStatus = "CASE {$selectedStatus}
                WHEN 'Dalam Proses Penyelenggaraan' THEN 'Dalam Penyelenggaraan'
                WHEN 'Dalam Proses Gantian' THEN 'Dalam Gantian'
                WHEN 'Selesai' THEN 'Selesai'
                WHEN 'Dilupuskan' THEN 'Dilupuskan'
                ELSE 'Bermasalah'
            END";
        }

        [$status, $bindings] = $this->sortBySelectedComplaintValue(
            $complaintSelections, $generalAssetStatusSql, $selectedStatus,
        );

        if ($category !== 'all') {
            return [$status, $bindings];
        }

        return ["CASE
            WHEN {$isLicense} THEN {$licenseStatus}
            WHEN {$isNetwork} AND NOT ({$latestComplaintExistsSql})
                AND COALESCE(a.asset_status, '') <> 'Dilupuskan'
                AND nw.hardware_status IS NOT NULL THEN nw.hardware_status
            ELSE {$status}
        END", [today()->toDateString(), ...$bindings]];
    }

    /** Guna nilai aduan terpilih untuk baris berkenaan sahaja. */
    private function sortBySelectedComplaintValue(array $selections, string $fallback, string $selectedExpression): array
    {
        $branches = [];
        $bindings = [];

        foreach ($selections as $assetId => $complaintId) {
            if ($complaintId !== 'all') {
                $branches[] = "WHEN a.asset_ID = ? THEN {$selectedExpression}";
                $bindings[] = (string) $assetId;
                $bindings[] = $complaintId;
            }
        }

        return $branches === []
            ? [$fallback, []]
            : ['CASE '.implode(' ', $branches)." ELSE {$fallback} END", $bindings];
    }

    public const SORT_HEADERS = [
        'all' => [
            'asset_id' => ['ID Aset:', ''],
            'name' => ['Nama:', 'table-heading-start'],
            'category' => ['Kategori:', ''],
            'owner' => ['Nama Pemilik aset:', 'table-heading-start'],
            'received' => ['Tarikh perolehan aset:', ''],
            'cost' => ['Kos Asal:', 'table-heading-end'],
            'status' => ['Status:', ''],
        ],
        'Hardware_Accessories' => [
            'asset_id' => ['ID Aset:', ''],
            'name' => ['Nama:', 'table-heading-start'],
            'owner' => ['Nama Pemilik aset:', 'table-heading-start'],
            'cost' => ['Kos Asal:', 'table-heading-end'],
            'status' => ['Status Aset:', ''],
            'received' => ['Tarikh perolehan aset:', ''],
            'maintenance_cost' => ['Jumlah kos penyelenggaraan:', 'table-heading-end'],
        ],
        'network' => [
            'network_id' => ['ID Rangkaian:', ''],
            'asset_id' => ['ID Aset:', ''],
            'name' => ['Nama:', 'table-heading-start'],
            'brand' => ['Jenama Perkakasan/Rangkaian:', ''],
            'ip' => ['Alamat IP:', ''],
            'cost' => ['Kos Asal:', 'table-heading-end'],
            'maintenance_cost' => ['Jumlah Kos Penyelenggaraan:', 'table-heading-end'],
            'status' => ['Status Perkakasan:', ''],
        ],
        'server' => [
            'server_id' => ['ID Pelayan:', ''],
            'asset_id' => ['ID Aset:', ''],
            'server_name' => ['Nama Pelayan:', 'table-heading-start'],
            'status' => ['Status:', ''],
            'os' => ['Sistem operasi:', ''],
            'cost' => ['Kos Asal:', 'table-heading-end'],
            'maintenance_cost' => ['Jumlah kos penyelenggaraan:', 'table-heading-end'],
        ],
        'license' => [
            'asset_id' => ['ID Aset:', ''],
            'name' => ['Nama Aset:', 'table-heading-start'],
            'owner' => ['Pemilik:', 'table-heading-start'],
            'status' => ['Status Lesen:', ''],
            'cost' => ['Kos Semasa:', 'table-heading-end'],
            'payments' => ['Jumlah terkumpul bayaran langganan:', 'table-heading-end'],
        ],
        'maintenance' => [
            'asset_id' => ['Kod aset', ''],
            'name' => ['Nama aset', 'table-heading-start'],
            'type' => ['Jenis aset', ''],
            'owner' => ['Pemilik aset', 'table-heading-start'],
        ],
    ];
}
