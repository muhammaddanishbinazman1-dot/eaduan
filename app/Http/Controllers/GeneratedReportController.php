<?php

// Urus penjanaan, pratonton, muat turun dan pemadaman borang KEW.PA-10 yang disimpan.

namespace App\Http\Controllers;

use App\Queries\AssetDetailsQuery;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class GeneratedReportController extends Controller
{
    private const FORM_TYPE_FILLED = 'KEW.PA-10';

    private const FORM_TYPE_BLANK = 'KEW.PA-10(Kosong)';

    private const REPORTS_PER_PAGE = 10;

    private const DEFAULT_REPORT_SORT = 'asc';

    private const REPORT_PAGE_SIZES = [10, 25, 50, 100];

    /** Sediakan pilihan aset dan aduan, pratonton dan senarai laporan berhalaman. */
    public function panel(Request $request): array
    {
        $data = $request->validate([
            'form_type' => ['nullable', Rule::in([self::FORM_TYPE_FILLED, self::FORM_TYPE_BLANK])],
            'asset_id' => ['nullable', 'string', 'max:40'],
            'complaint_id' => ['nullable', 'integer', 'min:1'],
        ]);
        $formType = $data['form_type'] ?? self::FORM_TYPE_FILLED;
        $isBlankForm = $formType === self::FORM_TYPE_BLANK;
        $assetId = $isBlankForm ? null : ($data['asset_id'] ?? null);
        $complaintId = $isBlankForm ? null : ($data['complaint_id'] ?? null);
        $listOptions = $this->reportListOptions($request);
        $listParameters = $this->reportListParameters($listOptions);

        return [
            'assets' => DB::table('asset as a')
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

    /** Simpan salinan data KEW.PA-10 supaya laporan lama kekal sama jika rekod asal berubah. */
    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('generate-reports');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'form_type' => ['required', Rule::in([self::FORM_TYPE_FILLED, self::FORM_TYPE_BLANK])],
            'asset_id' => ['nullable', 'string', 'max:40'],
            'complaint_id' => ['nullable', 'integer', 'min:1'],
        ]);

        if (
            $data['form_type'] === self::FORM_TYPE_FILLED
            && (! isset($data['asset_id']) || ! isset($data['complaint_id']))
        ) {
            throw ValidationException::withMessages([
                'asset_id' => 'Pilih aset untuk borang yang diisi.',
                'complaint_id' => 'Pilih aduan untuk borang yang diisi.',
            ]);
        }

        $details = $data['form_type'] === self::FORM_TYPE_BLANK
            ? $this->blankDetails()
            : $this->details($data['asset_id'], (int) $data['complaint_id']);

        if ($details === null) {
            throw ValidationException::withMessages([
                'complaint_id' => 'Aduan tidak sepadan dengan aset yang dipilih.',
            ]);
        }

        $staff = DB::table('staff')->where('Staff_ID', $request->session()->get('Staff_ID'))
            ->first(['Staff_ID', 'Staff_Name']);

        abort_if($staff === null, 403);

        DB::table('generated_reports')->insert([
            'name' => $data['name'],
            'form_type' => $data['form_type'],
            'snapshot' => json_encode($details, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'created_by' => $staff->Staff_ID,
            'created_at' => now(),
        ]);

        return redirect()->route('report.index', [
            'section' => 'laporan',
            ...$this->reportListParameters($this->reportListOptions($request)),
        ])
            ->with('success', 'Laporan berjaya dijana.');
    }

    /** Padam laporan yang dipilih dan undur satu halaman jika halaman semasa menjadi kosong. */
    public function destroy(Request $request, int $report): RedirectResponse
    {
        Gate::authorize('delete-reports');

        $data = $request->validate([
            'reports_page' => ['nullable', 'integer', 'min:1'],
        ]);

        $deleted = DB::table('generated_reports')->where('id', $report)->delete();
        abort_if($deleted === 0, 404);

        // Kira halaman terakhir menggunakan saiz yang sedang dipaparkan selepas pemadaman.
        $listOptions = $this->reportListOptions($request);
        $lastPage = max(1, (int) ceil(DB::table('generated_reports')->count() / $listOptions['per_page']));
        $page = min((int) ($data['reports_page'] ?? 1), $lastPage);

        return redirect()->route('report.index', [
            'section' => 'laporan',
            'reports_page' => $page,
            ...$this->reportListParameters($listOptions),
        ])
            ->with('success', 'Laporan berjaya dipadam.');
    }

    /**
     * Sahkan pilihan susunan dan saiz halaman. Guna nilai default jika input tidak sah.
     *
     * @return array{sort: 'asc'|'desc', per_page: int}
     */
    private function reportListOptions(Request $request): array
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
    private function reportListParameters(array $options): array
    {
        // Buang tetapan default daripada URL supaya pautan kekal ringkas.
        return array_diff_assoc($options, ['sort' => self::DEFAULT_REPORT_SORT, 'per_page' => self::REPORTS_PER_PAGE]);
    }

    /** Papar pratonton berdasarkan salinan data yang disimpan semasa laporan dijana. */
    public function show(int $report): View
    {
        $record = DB::table('generated_reports')->where('id', $report)->first();
        abort_if($record === null, 404);

        return view('report.print', [
            'report' => $record,
            'details' => json_decode($record->snapshot, false, 512, JSON_THROW_ON_ERROR),
        ]);
    }

    /** Jana PDF daripada salinan laporan dan pulangkan sebagai fail muat turun. */
    public function download(int $report): Response
    {
        $record = DB::table('generated_reports')->where('id', $report)->first();
        abort_if($record === null, 404);

        // Gunakan snapshot supaya laporan lama tidak berubah apabila aduan dikemas kini.
        $details = json_decode($record->snapshot, false, 512, JSON_THROW_ON_ERROR);
        // Masukkan logo tempatan tanpa membenarkan PDF mengambil fail dari URL luar.
        $logo = base64_encode(file_get_contents(public_path('images/mdmlogoclean.png')));

        $filename = str_replace(['<', '>', ':', '"', '/', '\\', '|', '?', '*'], '-', $record->name);
        $filename = rtrim(trim(preg_replace('/[\x00-\x1F\x7F]/u', '', $filename)), ' .');
        if (str_ends_with(strtolower($filename), '.pdf')) {
            $filename = rtrim(substr($filename, 0, -4), ' .');
        }
        $filename = rtrim(mb_strcut($filename, 0, 180, 'UTF-8'), ' .');
        if ($filename === '') {
            $filename = 'Laporan-'.$record->id;
        } elseif (preg_match('/^(CON|PRN|AUX|NUL|COM[1-9]|LPT[1-9])(\.|$)/i', $filename)) {
            $filename = 'Laporan-'.$record->id.'-'.$filename;
        }

        $response = Pdf::loadView('report.print', [
            'report' => $record,
            'details' => $details,
            'isPdf' => true,
            'pdfLogo' => $logo,
        ])
            ->setOptions(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'isJavascriptEnabled' => false], true)
            ->setPaper('a4')
            ->download($filename.'.pdf');

        // Minta cache HTTP tidak menyimpan salinan laporan yang mengandungi data aduan.
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }

    /** Ambil butiran aset dan aduan yang sepadan bersama rekod penyelenggaraan terkini. */
    private function details(string $assetId, int $complaintId): ?object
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
    private function blankDetails(): object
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
