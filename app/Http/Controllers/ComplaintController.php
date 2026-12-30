<?php

// Urus borang aduan awam, senarai aduan staf dan sejarah perubahan status.

namespace App\Http\Controllers;

use App\Events\StaffNotificationUpdated;
use App\Queries\AssetVisibility;
use App\Queries\ComplaintIndexQuery;
use App\Queries\NotificationPanelQuery;
use App\Services\ComplaintOperations;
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
    public function index(Request $request, ComplaintIndexQuery $complaintIndexQuery, NotificationPanelQuery $notificationPanelQuery)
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

        // Hadkan susunan kepada lajur yang tersedia dalam jadual aduan.
        $sortData = $request->validate([
            'sort_by' => ['sometimes', 'required', 'string', Rule::in(array_keys(ComplaintIndexQuery::SORTABLE_COLUMNS))],
        ]);
        $sortBy = $sortData['sort_by'] ?? null;

        // Hanya terima "all" atau tahun yang ada dalam senarai pilihan.
        $tahunPilihan = $complaintIndexQuery->availableYears();
        $tahunDiminta = $request->query('year');
        if ($liveListRefresh && is_string($tahunDiminta) && preg_match('/^\d{4}$/D', $tahunDiminta)
            && (int) $tahunDiminta < $tahunPilihan[0]) {
            $tahunData = ['year' => 'all'];
        } else {
            $tahunData = $request->validate(['year' => ['sometimes', 'string', Rule::in(['all', ...$tahunPilihan])]]);
        }
        $tahunDipilih = $tahunData['year'] ?? 'all';

        // Cari halaman aduan bila pengguna datang daripada pautan notifikasi.
        $goto = (int) $request->query('goto', 0);

        if ($goto > 0) {
            $carian = '';
            $statusFilter = 'all';
            $tahunDipilih = 'all';
            $sortBy = null;
        }

        // Hadkan saiz halaman kepada pilihan tetap untuk mengehadkan rekod dan sejarah yang dimuatkan.
        $pilihanRekodSetiapMuka = [10, 25, 50, 100];
        $saizDiminta = filter_var($request->query('per_page'), FILTER_VALIDATE_INT);
        $rekodSetiapMuka = in_array($saizDiminta, $pilihanRekodSetiapMuka, true) ? $saizDiminta : 10;

        $complaints = $complaintIndexQuery->paginate(
            $carian,
            $statusFilter,
            $sortDirection,
            $rekodSetiapMuka,
            $goto,
            $tahunDipilih,
            $sortBy,
        );

        $view = view('complaint.index', array_merge(
            compact(
                'complaints',
                'staffRole',
                'carian',
                'goto',
                'statusFilter',
                'sortDirection',
                'sortBy',
                'tahunDipilih',
                'tahunPilihan',
                'pilihanRekodSetiapMuka',
                'liveListRefresh',
            ),
            $liveListRefresh ? [] : $notificationPanelQuery->forStaff($staffId)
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
    public function store(Request $request, ComplaintOperations $complaintOperations)
    {
        $validator = Validator::make($request->all(), [
            'Nama' => 'required|string|max:100',
            'department' => [
            'required',
            'string',
            'max:100',
             Rule::in(array_merge(
                config('departments.list', []),
                config('departments.asset_units', []),
            )),
         ],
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
            $assetIssue = $complaintOperations->create(
                $assetId,
                $nama,
                $department,
                $reporterPosition,
                $damageDate,
                $cTitle,
                $cDescription
            );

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
}
