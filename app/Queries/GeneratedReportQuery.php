<?php

namespace App\Queries;

use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class GeneratedReportQuery
{
    public const FORM_TYPE_FILLED = 'KEW.PA-10';

    public const FORM_TYPE_BLANK = 'KEW.PA-10(Kosong)';

    private const ASSET_OPTIONS_PER_PAGE = 10;

    private const REPORTS_PER_PAGE = 10;

    private const DEFAULT_REPORT_SORT = 'asc';

    private const REPORT_PAGE_SIZES = [10, 25, 50, 100];

    /** Sediakan pilihan aset dan aduan, pratonton dan senarai laporan berhalaman. */
    public function panel(Request $request, array $data): array
    {
        $formType = $data['form_type'] ?? self::FORM_TYPE_FILLED;
        $isBlankForm = $formType === self::FORM_TYPE_BLANK;
        $assetId = $isBlankForm ? null : ($data['asset_id'] ?? null);
        $complaintId = $isBlankForm ? null : ($data['complaint_id'] ?? null);
        $listOptions = $this->reportListOptions($request);
        $listParameters = $this->reportListParameters($listOptions);

        return [
            ...$this->assetOptions($isBlankForm, $assetId, $data),
            'complaints' => $assetId === null || $isBlankForm ? collect() : DB::table('complaint')
                ->where('asset_ID', $assetId)
                ->orderByDesc('c_ID')
                ->get(['c_ID', 'c_title']),
            'formType' => $formType,
            'isBlankForm' => $isBlankForm,
            'assetId' => $assetId,
            'complaintId' => $complaintId,
            'details' => $assetId && $complaintId ? $this->details($assetId, (int) $complaintId) : null,
            'reportSort' => $listOptions['sort'],
            'reportPageSizes' => self::REPORT_PAGE_SIZES,
            'reportListParameters' => $listParameters,
            'reports' => DB::table('generated_reports as gr')
                ->leftJoin('staff as creator', 'creator.Staff_ID', '=', 'gr.created_by')
                ->orderBy('gr.id', $listOptions['sort'])
                ->paginate($listOptions['per_page'], [
                    'gr.id',
                    'gr.name',
                    'gr.form_type',
                    'gr.created_at',
                    'creator.Staff_Name as creator_name',
                ], 'reports_page')
                ->appends(Arr::except($request->query(), ['sort', 'per_page']))
                ->appends($listParameters),
        ];
    }

    /**
     * Hadkan pilihan aset dan kekalkan aset terpilih walaupun di luar halaman carian.
     *
     * @return array{assets: Collection, assetSearch: string, assetPage: int, hasMoreAssets: bool, hasAssetMatches: bool}
     */
    private function assetOptions(bool $isBlankForm, ?string $assetId, array $data): array
    {
        $search = $isBlankForm ? '' : trim($data['asset_search'] ?? '');
        $page = $isBlankForm ? 1 : (int) ($data['asset_page'] ?? 1);
        $assets = collect();
        $hasMore = false;
        $hasMatches = false;

        if (! $isBlankForm) {
            $eligible = DB::table('asset as a')
                ->select('a.asset_ID', 'a.asset_name')
                ->whereExists(function ($query): void {
                    $query->selectRaw('1')->from('complaint as c')
                        ->whereColumn('c.asset_ID', 'a.asset_ID');
                });

            // Ambil satu rekod tambahan untuk mengetahui sama ada halaman seterusnya ada.
            $results = $eligible->clone()
                ->when($search !== '', function ($query) use ($search): void {
                    $query->where(function ($matches) use ($search): void {
                        $matches->where('a.asset_ID', 'like', "%{$search}%")
                            ->orWhere('a.asset_name', 'like', "%{$search}%");
                    })->orderByRaw('CASE WHEN a.asset_ID = ? THEN 0 ELSE 1 END', [$search]);
                })
                ->orderBy('a.asset_ID')
                ->offset(($page - 1) * self::ASSET_OPTIONS_PER_PAGE)
                ->limit(self::ASSET_OPTIONS_PER_PAGE + 1)
                ->get();

            $hasMatches = $results->isNotEmpty();
            $hasMore = $results->count() > self::ASSET_OPTIONS_PER_PAGE;
            $assets = $results->take(self::ASSET_OPTIONS_PER_PAGE);

            if ($assetId !== null && ! $assets->containsStrict('asset_ID', $assetId)) {
                $selected = $eligible->where('a.asset_ID', $assetId)->first();
                if ($selected !== null) {
                    $assets->prepend($selected);
                }
            }
        }

        return [
            'assets' => $assets,
            'assetSearch' => $search,
            'assetPage' => $page,
            'hasMoreAssets' => $hasMore,
            'hasAssetMatches' => $hasMatches,
        ];
    }

    /**
     * Sahkan pilihan susunan dan saiz halaman. Guna nilai default jika input tidak sah.
     *
     * @return array{sort: 'asc'|'desc', per_page: int}
     */
    public function reportListOptions(Request $request): array
    {
        // Hadkan input kepada dua arah susunan dan empat pilihan saiz senarai.
        $pageSize = filter_var($request->input('per_page'), FILTER_VALIDATE_INT);

        return [
            'sort' => $request->input('sort') === 'desc' ? 'desc' : self::DEFAULT_REPORT_SORT,
            'per_page' => in_array($pageSize, self::REPORT_PAGE_SIZES, true) ? $pageSize : self::REPORTS_PER_PAGE,
        ];
    }

    /**
     * Masukkan pilihan dalam pautan senarai jika nilainya berbeza daripada default.
     *
     * @param  array{sort: 'asc'|'desc', per_page: int}  $options
     */
    public function reportListParameters(array $options): array
    {
        // Buang tetapan default daripada URL supaya pautan kekal ringkas.
        return array_diff_assoc($options, ['sort' => self::DEFAULT_REPORT_SORT, 'per_page' => self::REPORTS_PER_PAGE]);
    }

    /** Ambil butiran aset dan aduan yang sepadan bersama rekod penyelenggaraan terkini. */
    public function details(string $assetId, int $complaintId): ?object
    {
        return DB::table('complaint as c')
            ->join('asset as a', 'a.asset_ID', '=', 'c.asset_ID')
            ->leftJoin('maintenance as m', function ($join): void {
                $join->on('m.c_ID', '=', 'c.c_ID')
                    ->on('m.asset_ID', '=', 'c.asset_ID')
                    ->whereRaw('m.m_ID = (SELECT MAX(latest_m.m_ID) FROM maintenance as latest_m WHERE latest_m.c_ID = c.c_ID AND latest_m.asset_ID = c.asset_ID)');
            })
            ->leftJoin('staff as handler', 'handler.Staff_ID', '=', 'm.Staff_ID')
            ->leftJoin('staff as reviewer', 'reviewer.Staff_ID', '=', 'm.staff_review_by')
            ->where('c.asset_ID', $assetId)
            ->where('c.c_ID', $complaintId)
            ->select([
                'a.asset_ID', 'a.asset_name', 'a.asset_type', 'a.asset_owner',
                'c.c_ID', 'c.c_title', 'c.c_description', 'c.c_date',
                'c.c_damage_date', 'c.nama', 'c.c_reporter_position',
                'm.m_status', 'm.m_cost', 'm.m_date',
                'm.estimated_m_cost', 'm.staff_review',
                'handler.Staff_Name as handler_name',
                'reviewer.Staff_Name as reviewer_name',
                'reviewer.Staff_Position as reviewer_position',
            ])
            ->selectRaw(AssetDetailsQuery::PREVIOUS_MAINTENANCE_COST_SQL.' AS previous_m_total')
            ->first();
    }

    /** Sediakan nilai kosong untuk borang KEW.PA-10 yang diisi secara manual. */
    public function blankDetails(): object
    {
        return (object) [
            'asset_ID' => '',
            'asset_name' => '',
            'asset_type' => '',
            'asset_owner' => '',
            'c_ID' => 0,
            'c_title' => '',
            'c_description' => '',
            'c_date' => null,
            'c_damage_date' => null,
            'nama' => '',
            'c_reporter_position' => '',
            'm_status' => null,
            'm_cost' => null,
            'm_date' => null,
            'previous_m_total' => null,
            'estimated_m_cost' => null,
            'staff_review' => '',
            'handler_name' => '',
            'reviewer_name' => '',
            'reviewer_position' => '',
        ];
    }
}
