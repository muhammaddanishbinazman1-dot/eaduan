<?php

// Urus borang aduan awam, senarai aduan staf dan sejarah perubahan status.

namespace App\Http\Controllers;

use App\Events\StaffNotificationUpdated;
use App\Queries\AssetVisibility;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Throwable;

class ComplaintController extends Controller
{
    private const MAX_DESCRIPTION_LENGTH = 150;

    private const ASSET_SEARCH_LIMIT = 10;

    /** Papar borang aduan bersama pilihan aset yang layak dilaporkan. */
    public function create(Request $request)
    {
        if ($request->query('from_main') == 1) {
            session()->flash(
                'entry_notice',
                'Sila lengkapkan maklumat aduan dengan betul sebelum hantar.'
            );

            return redirect()->route('complaint.form');
        }

        $previousAssetId = $request->old('asset_ID');

        return view('complaint.form', [
            'departments' => config('departments.list'),
            'maxDescriptionLength' => self::MAX_DESCRIPTION_LENGTH,
            'assets' => $this->reportableAssets()
                ->orderBy('asset_ID')
                ->limit(self::ASSET_SEARCH_LIMIT)
                ->get(['asset_ID', 'asset_name']),
            'previousAsset' => is_string($previousAssetId) && $previousAssetId !== ''
                ? $this->reportableAssets()->where('asset_ID', $previousAssetId)->first(['asset_ID', 'asset_name'])
                : null,
        ]);
    }

    /** Cari sehingga sepuluh kod atau nama aset yang layak dilaporkan. */
    public function searchAssets(Request $request): JsonResponse
    {
        $validated = $request->validate(['q' => ['nullable', 'string', 'max:100']]);
        $term = trim($validated['q'] ?? '');
        $query = $this->reportableAssets();

        if ($term !== '') {
            $pattern = '%'.strtr($term, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $query->where(function (Builder $query) use ($pattern): void {
                $query->whereRaw("LOWER(asset_ID) LIKE LOWER(?) ESCAPE '!'", [$pattern])
                    ->orWhereRaw("LOWER(asset_name) LIKE LOWER(?) ESCAPE '!'", [$pattern]);
            })->orderByRaw('CASE WHEN LOWER(asset_ID) = LOWER(?) THEN 0 ELSE 1 END', [$term]);
        }

        return response()->json($query->orderBy('asset_ID')->limit(self::ASSET_SEARCH_LIMIT)
            ->get(['asset_ID', 'asset_name']))->header('Cache-Control', 'no-store');
    }

    /** Gunakan kelayakan yang sama pada borang awal dan hasil carian. */
    private function reportableAssets(): Builder
    {
        return AssetVisibility::withoutDeleted(DB::table('asset'))
            ->where(fn (Builder $query) => $query->whereNull('asset_status')->orWhere('asset_status', '!=', 'Dilupuskan'))
            ->where(fn (Builder $query) => $query->whereNull('asset_category')
                ->orWhereNotIn('asset_category', ['license', 'Lesen', 'Lesen Perisian']));
    }

    /** Cari dan tapis aduan berdasarkan rekod penyelenggaraan terkini bagi setiap aduan. */
    public function index(Request $request)
    {
        $liveListRefresh = $request->attributes->getBoolean('portalLiveListRefresh');
        $staff = DB::table('staff')
            ->where('Staff_ID', session('Staff_ID'))
            ->first();

        $staffPosition = $staff?->Staff_Position;
        $staffRole = $staff->Staff_Role ?? '—';

        if (! $liveListRefresh) {
            $request->session()->put('Staff_Position', $staffPosition);
        }

        $staffId = session('Staff_ID');
        $searchQuery = $request->query('q');
        $carian = is_string($searchQuery) ? trim($searchQuery) : '';
        $statusData = $request->validate(['status' => ['sometimes', 'string', 'in:all,new,processing,completed']]);
        $statusFilter = $statusData['status'] ?? 'all';
        $sortDirection = $request->query('sort') === 'desc' ? 'desc' : 'asc';
        $driver = DB::connection()->getDriverName();
        $tarikhFormatSearch = $driver === 'sqlite'
            ? "strftime('%d/%m/%Y', c.c_date)"
            : "DATE_FORMAT(c.c_date, '%d/%m/%Y')";
        $idAduan = preg_match('/^AD-(\d+)$/i', $carian, $padananId)
            ? (int) $padananId[1]
            : null;

        // Cari halaman aduan bila pengguna datang daripada pautan notifikasi.
        $goto = (int) $request->query('goto', 0);
        $muka = null;

        if ($goto > 0) {
            $carian = '';
            $statusFilter = 'all';
        }

        // Cari dan tapis aduan bersama maklumat aset dan penyelenggaraan.
        $complaintQuery = DB::table('complaint as c')
            ->leftJoin('asset as a', 'c.asset_ID', '=', 'a.asset_ID')
            ->leftJoin('maintenance as m', function (JoinClause $join): void {
                // Pilih rekod terkini bagi aduan dan aset yang sama sebelum menapis senarai.
                $join->where('m.m_ID', '=', DB::table('maintenance as latest_m')
                    ->selectRaw('MAX(latest_m.m_ID)')
                    ->whereColumn('latest_m.c_ID', 'c.c_ID')
                    ->whereColumn('latest_m.asset_ID', 'c.asset_ID'));
            })
            ->leftJoin('staff as s', 's.Staff_ID', '=', 'm.Staff_ID')
            ->select(
                'c.*',
                'a.asset_name',
                'a.asset_category',
                'm.m_ID as maintenance_id',
                'm.m_status',
                'm.m_date',
                'm.m_cost',
                DB::raw('(SELECT schedule.scheduled_date_to FROM maintenance_status_history AS schedule WHERE schedule.maintenance_id = m.m_ID AND schedule.scheduled_date_to IS NOT NULL ORDER BY schedule.id DESC LIMIT 1) AS scheduled_date'),
                's.Staff_Name as juruteknik'
            )
            ->when($carian !== '', function ($query) use ($carian, $tarikhFormatSearch, $idAduan) {
                $query->where(function ($where) use ($carian, $tarikhFormatSearch, $idAduan) {
                    $where->where('c.c_title', 'like', "%{$carian}%")
                        ->orWhere('c.nama', 'like', "%{$carian}%")
                        ->orWhere('c.department', 'like', "%{$carian}%")
                        ->orWhere('c.c_description', 'like', "%{$carian}%")
                        ->orWhere('c.asset_ID', 'like', "%{$carian}%")
                        ->orWhere('a.asset_name', 'like', "%{$carian}%")
                        ->orWhereRaw("COALESCE(m.m_status, 'Baru') LIKE ?", ["%{$carian}%"])
                        ->orWhere('s.Staff_Name', 'like', "%{$carian}%")
                        ->orWhereRaw('CAST(c.c_ID AS CHAR) LIKE ?', ["%{$carian}%"])
                        ->orWhereRaw('CAST(c.c_date AS CHAR) LIKE ?', ["%{$carian}%"])
                        ->orWhereRaw("{$tarikhFormatSearch} LIKE ?", ["%{$carian}%"]);

                    if ($idAduan !== null) {
                        $where->orWhere('c.c_ID', $idAduan);
                    }
                });
            });

        if ($statusFilter === 'new') {
            $complaintQuery->where(function ($query): void {
                $query->whereNull('m.m_status')->orWhere('m.m_status', 'Baru');
            });
        } elseif ($statusFilter === 'processing') {
            $complaintQuery->whereIn('m.m_status', ['Akan dijadualkan', 'Dalam Proses Penyelenggaraan', 'Dalam Proses Gantian']);
        } elseif ($statusFilter === 'completed') {
            $complaintQuery->where('m.m_status', 'Selesai');
        }
        // Hadkan saiz halaman kepada pilihan tetap untuk mengehadkan rekod dan sejarah yang dimuatkan.
        $pilihanRekodSetiapMuka = [10, 25, 50, 100];
        $saizDiminta = filter_var($request->query('per_page'), FILTER_VALIDATE_INT);
        $rekodSetiapMuka = in_array($saizDiminta, $pilihanRekodSetiapMuka, true) ? $saizDiminta : 10;

        // Kira baris sebelum aduan sasaran mengikut susunan nombor yang sama dengan jadual.
        if ($goto > 0 && DB::table('complaint')->where('c_ID', $goto)->exists()) {
            $operatorSebelum = $sortDirection === 'desc' ? '>' : '<';
            $posisi = (clone $complaintQuery)->where('c.c_ID', $operatorSebelum, $goto)->count();
            $muka = intdiv($posisi, $rekodSetiapMuka) + 1;
        }

        $complaints = $complaintQuery
            ->orderBy('c.c_ID', $sortDirection)
            ->paginate($rekodSetiapMuka, ['*'], 'page', $muka)
            ->appends(['q' => $carian, 'status' => $statusFilter])
            ->appends($sortDirection === 'desc' ? ['sort' => 'desc'] : [])
            ->appends($rekodSetiapMuka !== 10 ? ['per_page' => $rekodSetiapMuka] : []);

        $view = view('complaint.index', array_merge(
            compact(
                'complaints',
                'staffRole',
                'carian',
                'goto',
                'statusFilter',
                'sortDirection',
                'pilihanRekodSetiapMuka',
                'liveListRefresh',
            ),
            $liveListRefresh ? [] : NotificationController::forStaff($staffId)
        ));

        return $liveListRefresh ? $view->fragments() : $view;
    }

    /** Muatkan sejarah status untuk satu aduan apabila staf membuka butirannya. */
    public function history(string $complaint): View
    {
        abort_unless(DB::table('complaint')->where('c_ID', $complaint)->exists(), 404);

        // Ambil sejarah bagi satu aduan dan aset yang sepadan apabila butiran dibuka.
        $auditHistory = DB::table('maintenance_status_history as h')
            ->join('maintenance as m', 'm.m_ID', '=', 'h.maintenance_id')
            ->join('complaint as c', function (JoinClause $join): void {
                $join->on('c.c_ID', '=', 'm.c_ID')
                    ->on('c.asset_ID', '=', 'm.asset_ID');
            })
            ->leftJoin('staff as s', 's.Staff_ID', '=', 'h.Staff_ID')
            ->where('m.c_ID', $complaint)
            ->where(function ($query): void {
                $query->whereNull('h.change_type')
                    ->orWhereIn('h.change_type', ['status', 'status_and_details']);
            })
            ->select(
                'h.status_from',
                'h.status_to',
                'h.scheduled_date_from',
                'h.scheduled_date_to',
                'h.Staff_ID',
                'h.changed_at',
                's.Staff_Name'
            )
            ->orderBy('h.changed_at')
            ->orderBy('h.id')
            ->get();

        return view('complaint.history', compact('auditHistory'));
    }

    /** Sahkan aduan dan semak had dua aduan terbuka pada aset sebelum menyimpan. */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'Nama' => 'required|string|max:100',
            'department' => ['required', 'string', Rule::in(config('departments.list'))],
            'c_reporter_position' => ['required', 'string', 'max:100'],
            'c_damage_date' => ['required', 'date_format:Y-m-d'],
            'c_title' => 'required|string|max:150',
            'c_description' => ['required', 'string', 'max:'.self::MAX_DESCRIPTION_LENGTH],
            'asset_ID' => 'required|string',
        ]);

        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput();
        }

        $nama = trim($request->Nama);
        $department = trim($request->department);
        $reporterPosition = trim((string) $request->input('c_reporter_position', ''));
        $damageDate = $request->input('c_damage_date');
        $cTitle = trim($request->c_title);
        $cDescription = trim($request->c_description);
        $assetId = trim($request->asset_ID);

        try {
            $assetIssue = DB::transaction(function () use (
                $assetId,
                $nama,
                $department,
                $reporterPosition,
                $damageDate,
                $cTitle,
                $cDescription
            ): ?string {
                $asset = DB::table('asset')
                    ->where('asset_ID', $assetId)
                    ->lockForUpdate()
                    ->first(['asset_ID', 'asset_status', 'asset_category', 'asset_m_grandtotal']);

                if ($asset === null || $asset->asset_status === AssetVisibility::DELETED_STATUS) {
                    return 'not_found';
                }

                if (in_array($asset->asset_category, ['license', 'Lesen', 'Lesen Perisian'], true)) {
                    return 'license';
                }

                if ($asset->asset_status === 'Dilupuskan') {
                    return 'inactive';
                }

                $openComplaintCount = DB::table('complaint as c')
                    ->where('c.asset_ID', $assetId)
                    ->whereNotExists(function ($query): void {
                        $query->selectRaw('1')
                            ->from('maintenance as m')
                            ->whereColumn('m.asset_ID', 'c.asset_ID')
                            ->whereColumn('m.c_ID', 'c.c_ID')
                            ->whereRaw(
                                'm.m_ID = (
                                    SELECT MAX(latest_m.m_ID)
                                    FROM maintenance as latest_m
                                    WHERE latest_m.asset_ID = m.asset_ID
                                        AND latest_m.c_ID = m.c_ID
                                )'
                            )
                            ->where('m.m_status', 'Selesai');
                    })
                    ->count();

                if ($openComplaintCount >= 2) {
                    return 'open_complaint';
                }

                $createdAt = now();
                $complaintId = DB::table('complaint')->insertGetId([
                    'nama' => $nama,
                    'department' => $department,
                    'c_reporter_position' => $reporterPosition !== '' ? $reporterPosition : null,
                    'c_damage_date' => $damageDate,
                    'c_title' => $cTitle,
                    'c_description' => $cDescription,
                    'c_date' => $createdAt,
                    'asset_ID' => $assetId,
                ]);

                $maintenanceDescription = "Tindakan akan diambil.{$complaintId}: {$cTitle}";

                DB::table('maintenance')->insert([
                    'm_description' => $maintenanceDescription,
                    'previous_m_total' => $asset->asset_m_grandtotal,
                    'm_status' => 'Baru',
                    'm_type' => 'ringan',
                    'asset_ID' => $assetId,
                    'Staff_ID' => null,
                    'c_ID' => $complaintId,
                ]);

                $this->syncAssetStatus($assetId);

                $notificationId = DB::table('notification')->insertGetId([
                    'Notification_title' => $cTitle,
                    'Notification_desc' => "Aduan baru: {$cTitle} ({$department})",
                    'notification_date' => now(),
                    'asset_ID' => $assetId,
                    'c_ID' => $complaintId,
                ]);

                $staffList = DB::table('staff')
                    ->where('Staff_Status', 'Aktif')
                    ->pluck('Staff_ID');

                foreach ($staffList as $staffId) {
                    DB::table('staff_notification')->insert([
                        'Staff_ID' => $staffId,
                        'Notification_ID' => $notificationId,
                        'read_at' => null,
                    ]);
                }

                return null;
            });

            if ($assetIssue === null) {
                try {
                    StaffNotificationUpdated::dispatch(true);
                } catch (Throwable $broadcastException) {
                    logger()->warning('Kemas kini notifikasi tidak dapat dihantar melalui Reverb.', [
                        'exception' => $broadcastException,
                    ]);
                }
            }

            if ($assetIssue === 'not_found') {
                return back()->withErrors([
                    'asset_ID' => "Kod aset '{$assetId}' tidak dijumpai dalam rekod sistem.",
                ])->withInput();
            }

            if ($assetIssue === 'inactive') {
                return back()->withErrors([
                    'asset_ID' => 'Aduan tidak boleh dihantar kerana aset ini telahpun dilupuskan.',
                ])->withInput();
            }

            if ($assetIssue === 'license') {
                return back()->withErrors([
                    'asset_ID' => 'Aduan tidak boleh dihantar untuk lesen perisian. Lesen hanya direkodkan untuk tujuan pengurusan.',
                ])->withInput();
            }

            if ($assetIssue === 'open_complaint') {
                return back()->withErrors([
                    'asset_ID' => 'Aset ini masih mempunyai dua aduan yang belum diselesaikan.',
                ])->withInput()->with(
                    'complaint_failure',
                    'Aset ini masih mempunyai dua aduan yang belum diselesaikan.'
                );
            }

            return redirect()->route('complaint.form')->with(
                'success',
                'Aduan anda telah berjaya dihantar ke bahagian Teknologi Maklumat MDM.'
            );
        } catch (Throwable $exception) {
            report($exception);

            return back()->withErrors([
                'system' => 'Maaf, berlaku ralat sistem. Sila cuba lagi.',
            ])->withInput();
        }
    }

    /** Selaraskan status aset berdasarkan aduan terbuka selepas aduan baharu disimpan. */
    private function syncAssetStatus(string $assetId): void
    {
        $asset = DB::table('asset')
            ->where('asset_ID', $assetId)
            ->lockForUpdate()
            ->first(['asset_status', 'asset_category']);

        abort_unless($asset !== null, 404);

        if (
            in_array($asset->asset_category, ['license', 'Lesen', 'Lesen Perisian'], true)
            || $asset->asset_status === 'Dilupuskan'
        ) {
            return;
        }

        $openMaintenanceQuery = DB::table('maintenance as m')
            ->join('complaint as c', function ($join): void {
                $join->on('c.c_ID', '=', 'm.c_ID')
                    ->on('c.asset_ID', '=', 'm.asset_ID');
            })
            ->where('m.asset_ID', $assetId)
            ->whereRaw(
                'm.m_ID = (
                    SELECT MAX(latest_m.m_ID)
                    FROM maintenance as latest_m
                    WHERE latest_m.asset_ID = m.asset_ID
                        AND latest_m.c_ID = m.c_ID
                )'
            )
            ->where(function ($query): void {
                $query->whereNull('m.m_status')
                    ->orWhere('m.m_status', '!=', 'Selesai');
            });

        $openComplaintCount = (clone $openMaintenanceQuery)->distinct()->count('m.c_ID');
        $maintenance = $openMaintenanceQuery->orderByDesc('m.c_ID')
            ->orderByDesc('m.m_ID')
            ->first(['m.m_status']);

        if ($maintenance === null) {
            $latestComplaintId = DB::table('complaint')
                ->where('asset_ID', $assetId)
                ->max('c_ID');

            if ($latestComplaintId === null) {
                return;
            }

            $maintenance = DB::table('maintenance')
                ->where('asset_ID', $assetId)
                ->where('c_ID', $latestComplaintId)
                ->orderByDesc('m_ID')
                ->first(['m_status']);

            if ($maintenance === null) {
                return;
            }
        }

        $assetStatus = $openComplaintCount >= 2 ? 'Bermasalah' : match ($maintenance->m_status ?? 'Baru') {
            'Selesai' => 'Baik',
            'Dalam Proses Penyelenggaraan' => 'Dalam Penyelenggaraan',
            'Dalam Proses Gantian' => 'Dalam Gantian',
            'Dilupuskan' => 'Dilupuskan',
            default => 'Bermasalah',
        };

        DB::table('asset')
            ->where('asset_ID', $assetId)
            ->update(['asset_status' => $assetStatus]);

        if (in_array($asset->asset_category, ['network', 'Rangkaian'], true)) {
            DB::table('network')
                ->where('asset_ID', $assetId)
                ->update(['hardware_status' => $assetStatus]);
        }

        if (in_array($asset->asset_category, ['server', 'Server', 'Pelayan'], true)) {
            DB::table('servers')
                ->where('asset_ID', $assetId)
                ->update(['server_status' => $assetStatus]);
        }
    }
}
