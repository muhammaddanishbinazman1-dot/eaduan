<?php

// Pilih paparan Laporan atau Analisis dan sediakan data statistik untuk tab Analisis.

namespace App\Http\Controllers;

use App\Http\Middleware\StartPortalSession;
use App\Queries\GeneratedReportQuery;
use App\Queries\NotificationPanelQuery;
use App\Queries\ReportAnalysisQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ReportController extends Controller
{
    public const GENERATOR_FRAGMENT = 'reportGenerator';

    public const ANALYSIS_SECTION_FRAGMENT = 'analysisSection';

    public const ANALYSIS_FILTER_FRAGMENTS = [
        'monthlyComplaintPanel',
        'maintenanceCostPanel',
        'agingComplaintPanel',
        'departmentComplaintPanel',
        'assetIssueUnitPanel',
    ];

    /** Pulangkan halaman penuh atau panel yang diminta, dengan data mengikut tab dan penapis. */
    public function index(Request $request, ReportAnalysisQuery $analysisQuery, GeneratedReportQuery $generatedReportQuery, NotificationPanelQuery $notificationPanelQuery): View|RedirectResponse|Response|JsonResponse
    {
        $readOnlyReportFragment = $request->attributes->getBoolean(StartPortalSession::READ_ONLY_REQUEST);
        // Semak rekod staf semasa sebelum memuatkan data laporan.
        $staffId = session('Staff_ID');
        $staff = DB::table('staff')
            ->where('Staff_ID', $staffId)
            ->first();

        if ($staff === null) {
            if ($readOnlyReportFragment) {
                return response()->json(['login' => false], 401);
            }

            session()->invalidate();
            session()->regenerateToken();

            return redirect()
                ->route('login.form')
                ->with('error', 'Sesi tamat, sila log masuk semula.');
        }

        $staffName = $staff->Staff_Name;
        $staffPosition = $staff->Staff_Position;

        if (! $readOnlyReportFragment) {
            session()->put([
                'Staff_Name' => $staffName,
                'Staff_Position' => $staffPosition,
            ]);
        }

        $requestedFragment = $request->header('X-Report-Fragment');
        $showReports = $request->query('section', 'laporan') === 'laporan';

        // Penapis borang hanya memerlukan data penjana laporan.
        if ($requestedFragment === self::GENERATOR_FRAGMENT && $showReports) {
            return response()->view('report.generator', [
                'panel' => $this->generatorPanel($request, $generatedReportQuery),
            ]);
        }

        if ($requestedFragment === self::ANALYSIS_SECTION_FRAGMENT) {
            return response()->view('report.analysis', $this->analysisData($request, $analysisQuery));
        }

        if (in_array($requestedFragment, self::ANALYSIS_FILTER_FRAGMENTS, true)) {
            return response()->view('report.panels.'.$requestedFragment, $this->analysisData($request, $analysisQuery, $requestedFragment));
        }

        // Halaman Laporan hanya memuatkan data penjana. Pautan terus ke Analisis masih memaparkan statistik.
        return view('report.index', array_merge(
            $notificationPanelQuery->forStaff($staffId),
            [
                'staffName' => $staffName,
                'staffRole' => $staff->Staff_Role ?? '—',
                'reportPanel' => $showReports ? $this->generatorPanel($request, $generatedReportQuery) : null,
            ],
            $showReports ? [] : $this->analysisData($request, $analysisQuery),
        ));
    }

    /** Sahkan pilihan borang sebelum menyediakan panel penjana laporan. */
    private function generatorPanel(Request $request, GeneratedReportQuery $generatedReportQuery): array
    {
        $data = $request->validate([
            'form_type' => ['nullable', Rule::in([GeneratedReportQuery::FORM_TYPE_FILLED, GeneratedReportQuery::FORM_TYPE_BLANK])],
            'asset_id' => ['nullable', 'string', 'max:40'],
            'complaint_id' => ['nullable', 'integer', 'min:1'],
            'asset_search' => ['nullable', 'string', 'max:150'],
            'asset_page' => ['nullable', 'integer', 'min:1', 'max:1000000'],
        ]);

        return $generatedReportQuery->panel($request, $data);
    }

    /** Sahkan penapis sebelum mendapatkan data analisis yang diminta. */
    private function analysisData(Request $request, ReportAnalysisQuery $analysisQuery, ?string $panel = null): array
    {
        return $analysisQuery->data($this->analysisFilters($request, $analysisQuery), self::ANALYSIS_FILTER_FRAGMENTS, $panel);
    }

    /** Sediakan pilihan dan nilai penapis yang digunakan oleh borang Analisis. */
    private function analysisFilters(Request $request, ReportAnalysisQuery $analysisQuery): array
    {
        // Hadkan pilihan tahun daripada aduan terawal hingga tahun semasa.
        $tahunSemasa = now()->year;
        $tarikhAduanTerlama = $analysisQuery->oldestComplaintDate();
        $tahunPertama = $tarikhAduanTerlama !== null
            ? min((int) date('Y', strtotime($tarikhAduanTerlama)), $tahunSemasa)
            : $tahunSemasa;

        $dataTahun = $request->validate([
            'year' => [
                'sometimes',
                'integer',
                'min:'.$tahunPertama,
                'max:'.$tahunSemasa,
            ],
        ]);

        $dataKategoriUmur = $request->validate(['aging_category' => ['sometimes', 'string', Rule::in(['all', 'main', 'server', 'network']),
        ], ]);

        $kategoriUmurDipilih = $dataKategoriUmur['aging_category'] ?? 'all';

        $tahunDipilih = (int) ($dataTahun['year'] ?? $tahunSemasa);
        $tahunPilihan = range($tahunPertama, $tahunSemasa);
        $dataTahunUnit = $request->validate([
            'unit_year' => ['sometimes', 'string', Rule::in(['all', ...$tahunPilihan])],
        ]);
        $tahunUnitDipilih = $dataTahunUnit['unit_year'] ?? 'all';
        $paparPilihanTahun = count($tahunPilihan) > 0;

        $tarikhPenyelenggaraanTerlama = $analysisQuery->oldestMaintenanceDate();

        $tahunPenyelenggaraanPertama = $tarikhPenyelenggaraanTerlama !== null
            ? min((int) date('Y', strtotime($tarikhPenyelenggaraanTerlama)), $tahunSemasa)
            : $tahunSemasa;

        $dataTahunPenyelenggaraan = $request->validate([
            'maintenance_year' => [
                'sometimes',
                'integer',
                'min:'.$tahunPenyelenggaraanPertama,
                'max:'.$tahunSemasa,
            ],
        ]);

        $tahunPenyelenggaraanDipilih = (int) (
            $dataTahunPenyelenggaraan['maintenance_year'] ?? $tahunSemasa
        );

        $tahunPenyelenggaraanPilihan = range($tahunPenyelenggaraanPertama, $tahunSemasa);

        /* Tetapkan tempoh dan tarikh filter untuk carian aduan mengikut jabatan. */
        $dataPenapisJabatan = $request->validate([
            'department_year' => [
                'sometimes',
                'integer',
                'min:'.$tahunPertama,
                'max:'.$tahunSemasa,
            ],
            'department_month' => [
                'sometimes',
                'integer',
                'min:0',
                'max:12',
            ],
        ]);

        $tahunJabatanDipilih = (int) (
            $dataPenapisJabatan['department_year'] ?? $tahunSemasa
        );
        $bulanJabatanDipilih = (int) ($dataPenapisJabatan['department_month'] ?? 0);
        $bulanJabatanPilihan = [
            0 => 'Semua bulan',
            1 => 'Januari',
            2 => 'Februari',
            3 => 'Mac',
            4 => 'April',
            5 => 'Mei',
            6 => 'Jun',
            7 => 'Julai',
            8 => 'Ogos',
            9 => 'September',
            10 => 'Oktober',
            11 => 'November',
            12 => 'Disember',
        ];
        $tempohJabatanDipilih = $bulanJabatanDipilih === 0
            ? 'tahun '.$tahunJabatanDipilih
            : 'bulan '.$bulanJabatanPilihan[$bulanJabatanDipilih].' '.$tahunJabatanDipilih;

        return compact('tahunPilihan', 'paparPilihanTahun', 'tahunDipilih', 'tahunUnitDipilih', 'kategoriUmurDipilih', 'tahunPenyelenggaraanDipilih', 'tahunPenyelenggaraanPilihan', 'tahunJabatanDipilih', 'bulanJabatanDipilih', 'bulanJabatanPilihan', 'tempohJabatanDipilih');
    }
}
