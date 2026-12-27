<?php

// Pilih paparan Laporan atau Analisis dan sediakan data statistik untuk tab Analisis.

namespace App\Http\Controllers;

use App\Http\Middleware\StartPortalSession;
use App\Queries\AssetVisibility;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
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

    private const MONTH_LABELS = [
        1 => 'Jan',
        2 => 'Feb',
        3 => 'Mac',
        4 => 'Apr',
        5 => 'Mei',
        6 => 'Jun',
        7 => 'Jul',
        8 => 'Ogo',
        9 => 'Sep',
        10 => 'Okt',
        11 => 'Nov',
        12 => 'Dis',
    ];

    private const FULL_MONTH_LABELS = [
        'Jan' => 'Januari',
        'Feb' => 'Februari',
        'Mac' => 'Mac',
        'Apr' => 'April',
        'Mei' => 'Mei',
        'Jun' => 'Jun',
        'Jul' => 'Julai',
        'Ogo' => 'Ogos',
        'Sep' => 'September',
        'Okt' => 'Oktober',
        'Nov' => 'November',
        'Dis' => 'Disember',
    ];

    private const ASSET_CATEGORY_VALUES = [
        'main' => ['main', 'Utama', 'Aset Utama'],
        'server' => ['server', 'Server', 'Pelayan'],
        'network' => ['network', 'Rangkaian'],
    ];

    /** Pulangkan halaman penuh atau panel yang diminta, dengan data mengikut tab dan penapis. */
    public function index(Request $request): View|RedirectResponse|Response|JsonResponse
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
                'panel' => app(GeneratedReportController::class)->panel($request),
            ]);
        }

        if ($requestedFragment === self::ANALYSIS_SECTION_FRAGMENT) {
            return response()->view('report.analysis', $this->analysisData($request));
        }

        if (in_array($requestedFragment, self::ANALYSIS_FILTER_FRAGMENTS, true)) {
            return response()->view('report.panels.'.$requestedFragment, $this->analysisData($request, $requestedFragment));
        }

        // Halaman Laporan hanya memuatkan data penjana. Pautan terus ke Analisis masih memaparkan statistik.
        return view('report.index', array_merge(
            NotificationController::forStaff($staffId),
            [
                'staffName' => $staffName,
                'staffRole' => $staff->Staff_Role ?? '—',
                'reportPanel' => $showReports ? app(GeneratedReportController::class)->panel($request) : null,
            ],
            $showReports ? [] : $this->analysisData($request),
        ));
    }

    /**
     * Sediakan kiraan, trend dan ringkasan Analisis mengikut tempoh serta kategori yang dipilih.
     *
     * @return array<string, mixed>
     */
    private function analysisData(Request $request, ?string $panel = null): array
    {
        $filters = $this->analysisFilters($request);

        if ($panel !== null) {
            return array_merge($filters, $this->analysisPanelData($panel, $filters));
        }

        $data = array_merge($filters, $this->inventoryAnalysisData());
        foreach (self::ANALYSIS_FILTER_FRAGMENTS as $fragment) {
            $data = array_merge($data, $this->analysisPanelData($fragment, $filters));
        }

        return $data;
    }

    /** Kira statistik untuk panel yang diminta sahaja. */
    private function analysisPanelData(string $panel, array $filters): array
    {
        return match ($panel) {
            'monthlyComplaintPanel' => $this->monthlyComplaintData($filters['tahunDipilih']),
            'maintenanceCostPanel' => $this->monthlyMaintenanceCosts(
                $this->maintenanceAnalysisScope(),
                $filters['tahunPenyelenggaraanDipilih'],
                self::MONTH_LABELS,
                self::FULL_MONTH_LABELS,
            ),
            'agingComplaintPanel' => $this->agingComplaintData($filters['kategoriUmurDipilih']),
            'departmentComplaintPanel' => $this->departmentComplaintData($filters['tahunJabatanDipilih'], $filters['bulanJabatanDipilih']),
            'assetIssueUnitPanel' => $this->assetIssueUnitData($filters['tahunUnitDipilih']),
        };
    }

    /** Sediakan pilihan dan nilai penapis yang digunakan oleh borang Analisis. */
    private function analysisFilters(Request $request): array
    {
        // Hadkan pilihan tahun daripada aduan terawal hingga tahun semasa.
        $tahunSemasa = now()->year;
        $tarikhAduanTerlama = DB::table('complaint')->min('c_date');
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

        $tarikhPenyelenggaraanTerlama = $this->maintenanceAnalysisScope()
            ->whereNotNull('m_date')
            ->min('m_date');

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

    /** Semak skop yang sama untuk pilihan tahun dan jumlah kos. */
    private function maintenanceAnalysisScope(): Builder
    {
        return DB::table('maintenance')
            ->whereNotExists(static function ($query): void {
                $query->selectRaw('1')->from('asset')
                    ->whereColumn('asset.asset_ID', 'maintenance.asset_ID')
                    ->where('asset.asset_status', AssetVisibility::DELETED_STATUS);
            });
    }

    /** Cari rekod penyelenggaraan terkini bagi setiap pasangan aduan dan aset. */
    private function latestMaintenance(): Builder
    {
        return DB::table('maintenance')
            ->select('c_ID', 'asset_ID')
            ->selectRaw('MAX(m_ID) as latest_m_ID')
            ->whereNotNull('c_ID')
            ->groupBy('c_ID', 'asset_ID');
    }

    /** Sediakan carta inventori dan statistik yang dipaparkan pada halaman penuh. */
    private function inventoryAnalysisData(): array
    {
        /* Sediakan jumlah aduan ikut kategori aset. */
        $namaKategoriAset = [
            'main' => 'Aset Utama',
            'server' => 'Pelayan',
            'network' => 'Rangkaian',
        ];

        $nilaiKategoriAset = collect(self::ASSET_CATEGORY_VALUES)
            ->flatten()
            ->all();

        // Kira status ketiga-tiga kategori fizikal dalam satu pertanyaan untuk carta polar.
        $asetFizikal = AssetVisibility::withoutDeleted(DB::table('asset'))->whereIn('asset_category', $nilaiKategoriAset);
        $bilanganMengikutStatusAset = (clone $asetFizikal)
            ->select('asset_category', 'asset_status')
            ->selectRaw('COUNT(*) as jumlah')
            ->groupBy('asset_category', 'asset_status')
            ->get();
        $labelStatusAset = ['Baik', 'Bermasalah', 'Dalam Penyelenggaraan', 'Dalam Gantian', 'Dilupuskan'];
        $statusMengikutKategoriAset = collect($namaKategoriAset)
            ->map(function (string $namaKategori, string $kodKategori) use ($bilanganMengikutStatusAset, $labelStatusAset): array {
                // Gabungkan nama kategori lama dan semasa sebelum mengira status setiap kategori.
                $variasiKategori = array_map('strtolower', self::ASSET_CATEGORY_VALUES[$kodKategori]);
                $rekodKategori = $bilanganMengikutStatusAset->filter(
                    fn (object $rekod): bool => in_array(strtolower(rtrim($rekod->asset_category)), $variasiKategori, true)
                );
                $status = collect($labelStatusAset)->map(fn (string $label): array => [
                    'label' => $label,
                    'jumlah' => (int) $rekodKategori->where('asset_status', $label)->sum('jumlah'),
                ]);

                return [
                    'nama' => $namaKategori,
                    'status' => $status,
                    'lain' => (int) $rekodKategori->sum('jumlah') - $status->sum('jumlah'),
                ];
            });

        $lesenMengikutStatus = $this->licenseInventory();
        $statusLesenIct = array_map(fn (Collection $lesen): int => $lesen->count(), $lesenMengikutStatus);

        $jumlahAduanMengikutKategori = DB::table('complaint as c')
            ->join('asset as a', 'a.asset_ID', '=', 'c.asset_ID')
            ->whereIn('a.asset_category', $nilaiKategoriAset)
            ->select('a.asset_category')
            ->selectRaw('COUNT(c.c_ID) as jumlahAduan')
            ->groupBy('a.asset_category')
            ->get();

        $aduanMengikutKategori = collect($namaKategoriAset)
            ->map(function (string $namaKategori, string $kodKategori) use ($jumlahAduanMengikutKategori): object {
                return (object) [
                    'kategoriAset' => $namaKategori,
                    'jumlahAduan' => (int) $jumlahAduanMengikutKategori
                        ->whereIn('asset_category', self::ASSET_CATEGORY_VALUES[$kodKategori])
                        ->sum('jumlahAduan'),
                ];
            })
            ->sortByDesc('jumlahAduan')
            ->values();

        /* Ambil status terkini setiap aduan untuk carta status. */
        $statusCarta = [
            'new' => ['label' => 'Belum diurus', 'color' => '#64748b'],
            'processing' => ['label' => 'Sedang diproses', 'color' => '#3b82f6'],
            'completed' => ['label' => 'Siap', 'color' => '#22c55e'],
            'other' => ['label' => 'Lain-lain', 'color' => '#94a3b8'],
        ];

        $latestMaintenance = $this->latestMaintenance();

        $statusCase = <<<'SQL'
            CASE
                WHEN m.m_status IS NULL OR m.m_status = 'Baru' THEN 'new'
                WHEN m.m_status IN ('Akan dijadualkan', 'Dalam Proses Penyelenggaraan', 'Dalam Proses Gantian')
                    THEN 'processing'
                WHEN m.m_status = 'Selesai' THEN 'completed'
                ELSE 'other'
            END
            SQL;

        $statusSetiapAduan = DB::table('complaint as c')
            ->join('asset as a', 'a.asset_ID', '=', 'c.asset_ID')
            ->leftJoinSub($latestMaintenance, 'latest_m', function ($join): void {
                $join->on('latest_m.c_ID', '=', 'c.c_ID')
                    ->on('latest_m.asset_ID', '=', 'c.asset_ID');
            })
            ->leftJoin('maintenance as m', 'm.m_ID', '=', 'latest_m.latest_m_ID')
            ->whereIn('a.asset_category', $nilaiKategoriAset)
            ->select('a.asset_category')
            ->selectRaw("{$statusCase} as status_group");

        $bilanganMengikutStatus = DB::query()
            ->fromSub($statusSetiapAduan, 'status_per_aduan')
            ->select('asset_category', 'status_group')
            ->selectRaw('COUNT(*) as jumlah_aduan')
            ->groupBy('asset_category', 'status_group')
            ->get();

        $dataCartaStatus = collect($namaKategoriAset)
            ->map(function (string $nama, string $kategori) use ($bilanganMengikutStatus, $statusCarta): array {
                $rekodKategori = $bilanganMengikutStatus->whereIn(
                    'asset_category',
                    self::ASSET_CATEGORY_VALUES[$kategori]
                );

                $jumlahStatus = [];

                foreach ($statusCarta as $kodStatus => $status) {
                    $jumlahStatus[$kodStatus] = (int) $rekodKategori
                        ->where('status_group', $kodStatus)
                        ->sum('jumlah_aduan');
                }

                return ['label' => $nama, 'counts' => $jumlahStatus];
            })
            ->values();

        $jumlahAduanCartaStatus = $dataCartaStatus->sum(
            fn (array $kategori): int => array_sum($kategori['counts'])
        );

        /* Cari aset utama yang paling banyak menerima aduan. */
        $aduanMengikutAsetUtama = DB::table('complaint as c')->join('asset as a', 'a.asset_ID', '=', 'c.asset_ID')
            ->whereIn('a.asset_category', self::ASSET_CATEGORY_VALUES['main'])
            ->select('a.asset_ID', 'a.asset_name')
            ->selectRaw('COUNT(c.c_ID) as jumlahAduan')
            ->groupBy('a.asset_ID', 'a.asset_name')
            ->orderByDesc('jumlahAduan')
            ->orderBy('a.asset_name')
            ->orderBy('a.asset_ID')
            ->limit(8)
            ->get();

        $asetUtamaPalingBanyakAduan = $aduanMengikutAsetUtama->first();

        return compact('aduanMengikutKategori', 'statusMengikutKategoriAset', 'statusLesenIct', 'lesenMengikutStatus', 'asetUtamaPalingBanyakAduan', 'aduanMengikutAsetUtama', 'statusCarta', 'dataCartaStatus', 'jumlahAduanCartaStatus');
    }

    /** Kira bilangan aset terjejas dan papar mengikut unit. */
    private function assetIssueUnitData(string $tahunUnitDipilih): array
    {
        $nilaiKategoriAset = collect(self::ASSET_CATEGORY_VALUES)
            ->flatten()
            ->all();
        $asetFizikal = AssetVisibility::withoutDeleted(DB::table('asset'))->whereIn('asset_category', $nilaiKategoriAset);
        // Ambil unit bahagian daripada daftar aset dan gabungkan variasi huruf serta ruang pada nama unit.
        $unitAsetBermasalah = (clone $asetFizikal)
            ->whereIn('asset_status', ['Bermasalah', 'Dalam Penyelenggaraan', 'Dalam Gantian'])
            ->whereRaw("TRIM(asset_sub_unit) <> ''")
            ->when($tahunUnitDipilih !== 'all', function (Builder $query) use ($tahunUnitDipilih): void {
                // Kira aset terjejas sekali jika ia mempunyai sekurang-kurangnya satu aduan dalam tahun dipilih.
                $query->whereExists(function (Builder $aduan) use ($tahunUnitDipilih): void {
                    $aduan->selectRaw('1')->from('complaint as c')
                        ->whereColumn('c.asset_ID', 'asset.asset_ID')
                        ->where('c.c_date', '>=', $tahunUnitDipilih.'-01-01')
                        ->where('c.c_date', '<', ((int) $tahunUnitDipilih + 1).'-01-01');
                });
            })
            ->selectRaw('MIN(TRIM(asset_sub_unit)) as unit, COUNT(*) as jumlah')
            ->groupByRaw('LOWER(TRIM(asset_sub_unit))')
            ->orderByDesc('jumlah')
            ->orderBy('unit')
            // Halaman unit berasingan daripada halaman laporan dan mengekalkan penapis analisis.
            ->paginate(10, ['*'], 'unit_page')
            ->withQueryString()
            ->appends(['section' => 'analisis'])
            ->fragment('assetIssueUnitHeading')
            ->through(fn (object $rekod): array => ['label' => $rekod->unit, 'jumlah' => (int) $rekod->jumlah]);

        return compact('unitAsetBermasalah');
    }

    /** Kira jumlah aduan mengikut jabatan dalam tempoh dipilih. */
    private function departmentComplaintData(int $tahunJabatanDipilih, int $bulanJabatanDipilih): array
    {
        $tarikhMulaJabatan = Carbon::create(
            $tahunJabatanDipilih,
            $bulanJabatanDipilih === 0 ? 1 : $bulanJabatanDipilih,
            1
        )->startOfDay();
        $tarikhAkhirJabatan = $bulanJabatanDipilih === 0
            ? $tarikhMulaJabatan->copy()->addYear()
            : $tarikhMulaJabatan->copy()->addMonth();

        $aduanMentahMengikutJabatan = DB::table('complaint')
            ->whereNotNull('c_date')
            ->where('c_date', '>=', $tarikhMulaJabatan->toDateTimeString())
            ->where('c_date', '<', $tarikhAkhirJabatan->toDateTimeString())
            ->select('department')
            ->selectRaw('COUNT(c_ID) as jumlahAduan')
            ->groupBy('department')
            ->get();

        // Gabungkan kiraan bagi nama jabatan yang berbeza ruang di awal atau akhir.
        $jumlahMengikutNamaJabatan = [];

        foreach ($aduanMentahMengikutJabatan as $aduan) {
            $namaJabatan = trim((string) $aduan->department);

            if ($namaJabatan === '') {
                $namaJabatan = 'Tidak dinyatakan';
            }

            $kunciJabatan = 'jabatan:'.$namaJabatan;
            $jumlahMengikutNamaJabatan[$kunciJabatan] ??= [
                'jabatan' => $namaJabatan,
                'jumlahAduan' => 0,
            ];
            $jumlahMengikutNamaJabatan[$kunciJabatan]['jumlahAduan'] += (int) $aduan->jumlahAduan;
        }

        $aduanMengikutJabatan = collect($jumlahMengikutNamaJabatan)
            ->map(fn (array $jabatan): object => (object) $jabatan)
            ->sort(function (object $jabatanA, object $jabatanB): int {
                $perbezaanJumlah = $jabatanB->jumlahAduan <=> $jabatanA->jumlahAduan;

                return $perbezaanJumlah !== 0
                    ? $perbezaanJumlah
                    : strcmp($jabatanA->jabatan, $jabatanB->jabatan);
            })
            ->values();

        // Kenal pasti semua jabatan yang berkongsi kiraan tertinggi dan jabatan tanpa aduan.
        $jumlahAduanJabatanTertinggi = (int) (
            $aduanMengikutJabatan->first()->jumlahAduan ?? 0
        );
        $jabatanAduanTertinggi = $aduanMengikutJabatan
            ->filter(
                fn (object $jabatan): bool => $jumlahAduanJabatanTertinggi > 0
                    && (int) $jabatan->jumlahAduan === $jumlahAduanJabatanTertinggi
            )
            ->pluck('jabatan')
            ->values();
        $jabatanTiadaAduan = collect(config('departments.list'))
            ->diff($aduanMengikutJabatan->pluck('jabatan'))
            ->values();

        return compact('aduanMengikutJabatan', 'jumlahAduanJabatanTertinggi', 'jabatanAduanTertinggi', 'jabatanTiadaAduan');
    }

    /** Kira trend aduan dan bulan tertinggi untuk tahun dipilih. */
    private function monthlyComplaintData(int $tahunDipilih): array
    {
        /* Kumpul trend aduan bulanan untuk tahun yang dipilih. */
        $tahunMula = now()->setDate($tahunDipilih, 1, 1)->startOfDay();
        $tahunMulaBerikutnya = $tahunMula->copy()->addYear();

        $bulanSql = DB::connection()->getDriverName() === 'sqlite' ? "CAST(strftime('%m', c_date) AS INTEGER)"
                    : 'MONTH(c_date)';

        $aduanMengikutBulan = DB::table('complaint')
            ->where('c_date', '>=', $tahunMula->toDateTimeString())
            ->where('c_date', '<', $tahunMulaBerikutnya->toDateTimeString())
            ->selectRaw("{$bulanSql} as bulan, COUNT(c_ID) as jumlahAduan")
            ->groupByRaw($bulanSql)
            ->get()
            ->keyBy('bulan');

        $namaBulan = self::MONTH_LABELS;
        $namaBulanPenuh = self::FULL_MONTH_LABELS;

        $trendAduan = collect(range(1, 12))->map(function (int $bulan) use ($aduanMengikutBulan, $namaBulan): object {
            return (object) ['label' => $namaBulan[$bulan],
                'jumlahAduan' => (int) ($aduanMengikutBulan->get($bulan)->jumlahAduan ?? 0),
            ];
        });

        $jumlahAduanBulananTertinggi = (int) $trendAduan->max('jumlahAduan');

        $bulanAduanTertinggi = $trendAduan
            ->where('jumlahAduan', $jumlahAduanBulananTertinggi)
            ->map(fn (object $bulan): string => $namaBulanPenuh[$bulan->label]);

        return compact('trendAduan', 'bulanAduanTertinggi', 'jumlahAduanBulananTertinggi');
    }

    /** Kumpulkan aduan terbuka mengikut tempoh menunggu. */
    private function agingComplaintData(string $kategoriUmurDipilih): array
    {
        /* Kira umur aduan yang masih belum selesai. */
        $latestMaintenance = $this->latestMaintenance();
        $aduanBelumSelesai = DB::table('complaint as c')
            ->join('asset as a', 'a.asset_ID', '=', 'c.asset_ID')
            ->leftJoinSub($latestMaintenance, 'latest_m', function ($join): void {
                $join->on('latest_m.c_ID', '=', 'c.c_ID')
                    ->on('latest_m.asset_ID', '=', 'c.asset_ID');
            })
            ->leftJoin('maintenance as m', 'm.m_ID', '=', 'latest_m.latest_m_ID')
            ->where(function ($query): void {
                $query->whereNull('m.m_status')
                    ->orWhere('m.m_status', '!=', 'Selesai');
            })
            ->when($kategoriUmurDipilih !== 'all', function ($query) use ($kategoriUmurDipilih): void {
                $query->whereIn(
                    'a.asset_category',
                    self::ASSET_CATEGORY_VALUES[$kategoriUmurDipilih]
                );
            })
            ->get(['c.c_ID', 'c.c_date']);

        $aduanMengikutUmur = [
            '0–7 hari' => 0,
            '8–30 hari' => 0,
            'Lebih 30 hari' => 0,
        ];

        foreach ($aduanBelumSelesai as $aduan) {
            if ($aduan->c_date === null) {
                continue;
            }

            $tarikhAduan = Carbon::parse($aduan->c_date)->startOfDay();

            if ($tarikhAduan->isFuture()) {
                continue;
            }

            $hariTerbuka = (int) $tarikhAduan->diffInDays(today());

            if ($hariTerbuka <= 7) {
                $aduanMengikutUmur['0–7 hari']++;
            } elseif ($hariTerbuka <= 30) {
                $aduanMengikutUmur['8–30 hari']++;
            } else {
                $aduanMengikutUmur['Lebih 30 hari']++;
            }
        }

        return compact('aduanMengikutUmur');
    }

    /**
     * Sediakan 12 bulan kos, jumlah tahunan dan semua bulan yang berkongsi kos tertinggi.
     *
     * @param  array<int, string>  $namaBulan
     * @param  array<string, string>  $namaBulanPenuh
     * @return array{
     *     trendKosPenyelenggaraan: Collection<int, object{label: string, jumlahKos: float}>,
     *     jumlahKosTahunan: float,
     *     kosBulananMaksimum: float,
     *     bulanKosTertinggi: Collection<int, string>
     * }
     */
    private function monthlyMaintenanceCosts(
        Builder $penyelenggaraanDalamSkop,
        int $tahunPenyelenggaraanDipilih,
        array $namaBulan,
        array $namaBulanPenuh,
    ): array {
        $tarikhMulaKos = sprintf('%04d-01-01', $tahunPenyelenggaraanDipilih);
        $tarikhMulaTahunBerikutnyaKos = sprintf('%04d-01-01', $tahunPenyelenggaraanDipilih + 1);
        $bulanKosSql = DB::connection()->getDriverName() === 'sqlite'
            ? "CAST(strftime('%m', m_date) AS INTEGER)"
            : 'MONTH(m_date)';

        $kosPenyelenggaraanMengikutBulan = (clone $penyelenggaraanDalamSkop)
            ->whereNotNull('m_date')
            ->where('m_date', '>=', $tarikhMulaKos)
            ->where('m_date', '<', $tarikhMulaTahunBerikutnyaKos)
            ->selectRaw("{$bulanKosSql} as bulan, COALESCE(SUM(m_cost), 0) as jumlahKos")
            ->groupByRaw($bulanKosSql)
            ->get()
            ->keyBy('bulan');

        $trendKosPenyelenggaraan = collect(range(1, 12))
            ->map(function (int $bulan) use ($kosPenyelenggaraanMengikutBulan, $namaBulan): object {
                return (object) [
                    'label' => $namaBulan[$bulan],
                    'jumlahKos' => (float) ($kosPenyelenggaraanMengikutBulan->get($bulan)->jumlahKos ?? 0),
                ];
            });

        $jumlahKosTahunan = round(
            (float) $trendKosPenyelenggaraan->sum('jumlahKos'),
            2
        );

        $kosBulananMaksimum = round(
            (float) $trendKosPenyelenggaraan->max('jumlahKos'),
            2
        );

        $bulanKosTertinggi = $trendKosPenyelenggaraan
            ->filter(
                fn (object $bulan): bool => round((float) $bulan->jumlahKos, 2)
                    === $kosBulananMaksimum
            )
            ->map(fn (object $bulan): string => $namaBulanPenuh[$bulan->label])
            ->values();

        return [
            'trendKosPenyelenggaraan' => $trendKosPenyelenggaraan,
            'jumlahKosTahunan' => $jumlahKosTahunan,
            'kosBulananMaksimum' => $kosBulananMaksimum,
            'bulanKosTertinggi' => $bulanKosTertinggi,
        ];
    }

    /**
     * Kumpulkan lesen mengikut status luput berdasarkan rekod lesen semasa bagi setiap aset.
     *
     * @return array{active: Collection<int, object>, inactive: Collection<int, object>, unknown: Collection<int, object>}
     */
    private function licenseInventory(): array
    {
        // Padankan rekod lesen semasa dalam daftar aset supaya sejarah pembaharuan tidak menggandakan kiraan.
        $lesenSemasa = DB::table('asset_license')
            ->select('asset_ID')
            ->selectRaw('MAX(License_ID) as license_id')
            ->groupBy('asset_ID');
        $asetLesen = AssetVisibility::withoutDeleted(DB::table('asset as a'), 'a.asset_status')
            ->leftJoinSub($lesenSemasa, 'lesen_semasa', 'lesen_semasa.asset_ID', '=', 'a.asset_ID')
            ->leftJoin('license as l', 'l.License_ID', '=', 'lesen_semasa.license_id')
            ->whereIn('a.asset_category', ['license', 'Lesen', 'Lesen Perisian'])
            ->select('a.asset_ID', 'a.asset_name')
            ->selectRaw("CASE
                WHEN l.expiration_date < ? THEN 'inactive'
                WHEN l.expiration_date IS NOT NULL THEN 'active'
                WHEN l.license_status = 'Aktif' THEN 'active'
                WHEN l.license_status = 'Tamat Tempoh' THEN 'inactive'
                ELSE 'unknown'
            END as status", [today()->toDateString()])
            ->orderBy('a.asset_name')
            ->orderBy('a.asset_ID')
            ->get()
            ->groupBy('status');

        return [
            'active' => $asetLesen->get('active', collect()),
            'inactive' => $asetLesen->get('inactive', collect()),
            'unknown' => $asetLesen->get('unknown', collect()),
        ];
    }
}
