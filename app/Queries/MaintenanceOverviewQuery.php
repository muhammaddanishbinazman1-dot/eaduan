<?php

// Sediakan senarai penyelenggaraan berat dan ringan untuk paparan Aset.

namespace App\Queries;

use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MaintenanceOverviewQuery
{
    /** Kumpulkan kos mengikut aduan dan ambil senarai untuk jenis penyelenggaraan yang dipilih. */
    public function get(
        Request $request,
        array $licenseCategories,
        string $sortDirection,
        int $pageSize,
        array $listOptions,
        string $category,
        ?string $selectedType,
        string $search
    ): array {
        // Campurkan kos bagi aduan yang sama; kos kosong bukan bermaksud RM0.
        $complaintCosts = DB::table('maintenance as m')
            ->join('complaint as c', function ($join): void {
                $join->on('c.c_ID', '=', 'm.c_ID')
                    ->on('c.asset_ID', '=', 'm.asset_ID');
            })
            ->select('m.asset_ID', 'm.c_ID')
            ->selectRaw('SUM(m.m_cost) as complaint_cost')
            ->groupBy('m.asset_ID', 'm.c_ID')
            ->havingRaw('COUNT(m.m_cost) > 0');

        $groups = [];
        $operators = ['berat' => '>', 'ringan' => '='];
        $types = $selectedType === null ? $operators : [$selectedType => $operators[$selectedType]];
        foreach ($types as $type => $operator) {
            $paginationOptions = ['category' => $category, ...$listOptions];
            if ($search !== '') {
                $paginationOptions['q'] = $search;
            }

            if ($selectedType === null) {
                $otherPage = $type === 'berat' ? 'page_ringan' : 'page_berat';
                $paginationOptions[$otherPage] = $request->query($otherPage, 1);
            }

            $assetsQuery = AssetVisibility::withoutDeleted(DB::table('asset as a'), 'a.asset_status')
                ->whereNotIn('a.asset_category', $licenseCategories)
                // Cari dalam semua aset kategori ini sebelum senarai dibahagikan mengikut halaman.
                ->when($search !== '', function (Builder $query) use ($search): void {
                    $like = "%{$search}%";
                    $query->where(function (Builder $matches) use ($like): void {
                        $matches->where('a.asset_ID', 'like', $like)
                            ->orWhere('a.asset_name', 'like', $like)
                            ->orWhere('a.asset_type', 'like', $like)
                            ->orWhere('a.brand', 'like', $like)
                            ->orWhere('a.asset_owner', 'like', $like)
                            ->orWhere('a.asset_sub_unit', 'like', $like);
                    });
                })
                ->whereExists(function (Builder $query) use ($complaintCosts, $operator): void {
                    $query->selectRaw('1')
                        ->fromSub(clone $complaintCosts, 'costs')
                        ->whereColumn('costs.asset_ID', 'a.asset_ID')
                        ->where('costs.complaint_cost', $operator, 0);
                });

            $sortColumn = match ($listOptions['sort_by'] ?? null) {
                'name' => 'a.asset_name',
                'type' => 'a.asset_type',
                'owner' => 'a.asset_owner',
                default => null,
            };

            if ($sortColumn !== null) {
                $assetsQuery->orderBy($sortColumn, $sortDirection);
            }

            $paginator = $assetsQuery
                ->orderBy('a.asset_ID', $sortDirection)
                ->paginate($pageSize, ['a.asset_ID', 'a.asset_name', 'a.asset_type', 'a.asset_owner'], 'page_'.$type)
                ->appends($paginationOptions);

            $records = DB::table('maintenance as m')
                ->join('asset as a', 'a.asset_ID', '=', 'm.asset_ID')
                ->joinSub(clone $complaintCosts, 'costs', function ($join): void {
                    $join->on('costs.asset_ID', '=', 'm.asset_ID')
                        ->on('costs.c_ID', '=', 'm.c_ID');
                })
                ->join('complaint as c', function ($join): void {
                    $join->on('c.c_ID', '=', 'm.c_ID')
                        ->on('c.asset_ID', '=', 'm.asset_ID');
                })
                ->leftJoin('staff as s', 's.Staff_ID', '=', 'm.staff_review_by')
                ->whereIn('m.asset_ID', $paginator->getCollection()->pluck('asset_ID'))
                ->where('costs.complaint_cost', $operator, 0)
                ->orderByDesc('m.m_ID')
                ->select([
                    'm.m_ID', 'm.asset_ID', 'm.c_ID', 'm.m_status', 'm.m_date', 'm.m_cost',
                    'm.estimated_m_cost', 'm.staff_review', 'm.staff_review_by',
                    's.Staff_Name as staff_review_author', 'costs.complaint_cost', 'c.c_title',
                    'c.c_description', 'c.nama', 'c.department', 'c.c_reporter_position',
                    'c.c_damage_date', 'c.c_date',
                ])
                ->selectRaw(AssetDetailsQuery::PREVIOUS_MAINTENANCE_COST_SQL.' AS previous_m_total')
                ->get();

            $history = DB::table('maintenance_status_history as h')
                ->leftJoin('staff as s', 's.Staff_ID', '=', 'h.Staff_ID')
                ->whereIn('h.maintenance_id', $records->pluck('m_ID'))
                ->orderBy('h.changed_at')
                ->orderBy('h.id')
                ->get(['h.*', 's.Staff_Name'])
                ->groupBy('maintenance_id');

            $groups[$type] = [
                'assets' => $paginator,
                'records' => $records->groupBy('asset_ID'),
                'history' => $history,
            ];
        }

        return $groups;
    }
}
