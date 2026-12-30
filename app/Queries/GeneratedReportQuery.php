<?php

namespace App\Queries;

use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class GeneratedReportQuery
{
    public const FORM_TYPE_FILLED = 'KEW.PA-10';

    public const FORM_TYPE_BLANK = 'KEW.PA-10(Kosong)';

    private const REPORTS_PER_PAGE = 10;

    private const DEFAULT_REPORT_SORT = 'asc';

    private const REPORT_PAGE_SIZES = [10, 25, 50, 100];

    private const REPORT_SORT_COLUMNS = [
        'name' => 'gr.name',
        'created_at' => 'gr.created_at',
        'form_type' => 'gr.form_type',
    ];

    /** Sediakan pilihan aset dan aduan, pratonton dan senarai laporan berhalaman. */
    public function panel(Request $request, array $data): array
    {
        $formType = $data['form_type'] ?? self::FORM_TYPE_FILLED;
        $isBlankForm = $formType === self::FORM_TYPE_BLANK;
        $assetId = $isBlankForm ? null : ($data['asset_id'] ?? null);
        $complaintId = $isBlankForm ? null : ($data['complaint_id'] ?? null);
        $listOptions = $this->reportListOptions($request);
        $listParameters = $this->reportListParameters($listOptions);
        $reportsQuery = DB::table('generated_reports as gr')
            ->leftJoin('staff as creator', 'creator.Staff_ID', '=', 'gr.created_by');

        if ($listOptions['sort_by'] !== null) {
            $reportsQuery->orderBy(self::REPORT_SORT_COLUMNS[$listOptions['sort_by']], $listOptions['sort']);
        }

        return [
            // Dropdown menyenaraikan aset yang sudah mempunyai sekurang-kurangnya satu aduan.
            'assets' => $isBlankForm ? collect() : DB::table('asset as a')
                ->whereExists(function ($query): void {
                    $query->selectRaw('1')->from('complaint as c')
                        ->whereColumn('c.asset_ID', 'a.asset_ID');
                })
                ->orderBy('a.asset_ID')
                ->get(['a.asset_ID', 'a.asset_name']),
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
            'reportSortBy' => $listOptions['sort_by'],
            'reportPageSizes' => self::REPORT_PAGE_SIZES,
            'reportListParameters' => $listParameters,
            'reports' => $reportsQuery
                ->orderBy('gr.id', $listOptions['sort'])
                ->paginate($listOptions['per_page'], [
                    'gr.id',
                    'gr.name',
                    'gr.form_type',
                    'gr.created_at',
                    'creator.Staff_Name as creator_name',
                ], 'reports_page')
                ->appends(Arr::except($request->query(), ['sort', 'sort_by', 'per_page', 'asset_search', 'asset_page']))
                ->appends($listParameters),
        ];
    }

    /**
     * Sahkan pilihan susunan dan saiz halaman. Guna nilai default jika input tidak sah.
     *
     * @return array{sort: 'asc'|'desc', per_page: int, sort_by: string|null}
     */
    public function reportListOptions(Request $request): array
    {
        // Hadkan input kepada dua arah susunan dan empat pilihan saiz senarai.
        $pageSize = filter_var($request->input('per_page'), FILTER_VALIDATE_INT);
        $sortBy = $request->input('sort_by');

        return [
            'sort' => $request->input('sort') === 'desc' ? 'desc' : self::DEFAULT_REPORT_SORT,
            'per_page' => in_array($pageSize, self::REPORT_PAGE_SIZES, true) ? $pageSize : self::REPORTS_PER_PAGE,
            'sort_by' => is_string($sortBy) && isset(self::REPORT_SORT_COLUMNS[$sortBy]) ? $sortBy : null,
        ];
    }

    /**
     * Masukkan pilihan dalam pautan senarai jika nilainya berbeza daripada default.
     *
     * @param  array{sort: 'asc'|'desc', per_page: int, sort_by: string|null}  $options
     */
    public function reportListParameters(array $options): array
    {
        // Buang tetapan default daripada URL supaya pautan kekal ringkas.
        return array_diff_assoc($options, ['sort' => self::DEFAULT_REPORT_SORT, 'per_page' => self::REPORTS_PER_PAGE, 'sort_by' => null]);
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
