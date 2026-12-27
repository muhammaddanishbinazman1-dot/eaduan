<?php

// Terima permintaan halaman Aset. Kelas query menyediakan paparan, manakala AssetOperations menyimpan perubahan.

namespace App\Http\Controllers;

use App\Events\AssetInventoryUpdated;
use App\Queries\AssetDetailsQuery;
use App\Queries\AssetIndexQuery;
use App\Queries\AssetVisibility;
use App\Queries\MaintenanceOverviewQuery;
use App\Services\AssetDialogData;
use App\Services\AssetOperations;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator as AssetUpdateValidator;
use Illuminate\View\View;
use Throwable;

use function Illuminate\Support\defer;

class AssetController extends Controller
{
    /** Terima servis yang digunakan untuk menyimpan perubahan pada aset. */
    public function __construct(private AssetOperations $assetOperations) {}

    /* Pilihan status yang dibenarkan untuk aset dan aduan. */
    private const NEW_ASSET_STATUSES = [
        'Baik',
        'Dalam Penyelenggaraan',
    ];

    private const NETWORK_HARDWARE_STATUSES = [
        'Baik',
        'Dalam Penyelenggaraan',
    ];

    private const ASSET_STATUSES = [
        'Baik',
        'Bermasalah',
        'Dalam Penyelenggaraan',
        'Dalam Gantian',
        'Selesai',
    ];

    private const ASSET_LIST_PAGE_SIZES = [10, 25, 50, 100];

    private const ASSET_STATUS_FILTERS = [
        'main' => ['Baik', 'Bermasalah', 'Lain-lain', 'Dilupuskan'],
        'network' => ['Baik', 'Bermasalah', 'Lain-lain', 'Dilupuskan'],
        'server' => ['Baik', 'Bermasalah', 'Lain-lain', 'Dilupuskan'],
        'license' => ['Aktif', 'Tamat Tempoh'],
        'maintenance' => [
            'Baru',
            'Akan dijadualkan',
            'Dalam Proses Penyelenggaraan',
            'Dalam Proses Gantian',
            'Selesai',
            'Dilupuskan',
        ],
    ];

    /* Nama kategori pada skrin dan padanannya dalam pangkalan data. */
    private const ASSET_CATEGORIES = [
        'main' => 'Aset Utama',
        'network' => 'Rangkaian',
        'server' => 'Pelayan',
        'license' => 'Lesen Perisian',
        'maintenance-heavy' => 'Penyelenggaraan Berat',
        'maintenance-light' => 'Penyelenggaraan Ringan',
        'maintenance' => 'Maklumat Penyelenggaraan Berat / Ringan',
    ];

    private const MAINTENANCE_TYPES = [
        'maintenance-heavy' => 'berat',
        'maintenance-light' => 'ringan',
    ];

    public const INVENTORY_DIALOG = 'inventory';

    public const INVENTORY_EDIT_RECORDS = 'inventory-edit-records';

    private const ASSET_CATEGORY_TYPES = [
        'network' => 'Rangkaian',
        'server' => 'Pelayan',
        'license' => 'Lesen Perisian',
    ];

    /** Sediakan senarai aset, penapis dan butiran untuk halaman penuh atau kemas kini Reverb. */
    public function index(
        Request $request,
        AssetIndexQuery $assetIndexQuery,
        AssetDetailsQuery $assetDetailsQuery,
        MaintenanceOverviewQuery $maintenanceOverviewQuery,
        AssetDialogData $assetDialogData,
    ) {
        // Semak pilihan kategori, status, aset sasaran dan kod aduan daripada URL.
        $searchQuery = $request->query('q');
        $search = is_string($searchQuery) ? trim($searchQuery) : '';
        $validated = $request->validate([
            'category' => ['sometimes', 'string', Rule::in(array_keys(self::ASSET_CATEGORIES))],
            'goto_license' => ['sometimes', 'string', 'max:40'],
            'open_asset' => ['sometimes', 'string', 'max:40'],
            'detail_page' => ['sometimes', 'integer', 'min:1'],
            'open_disposal' => ['sometimes', 'string', 'max:40'],
            'complaint_id' => ['sometimes', 'array'],
            'complaint_id.*' => ['required', 'string', 'regex:/^(all|[0-9]+)$/'],
            'detail_complaint_id' => ['sometimes', 'array'],
            'detail_complaint_id.*' => ['required', 'string', 'regex:/^(all|[0-9]+)$/'],
        ]);

        $category = $validated['category'] ?? 'main';
        $disposalForm = null;
        if (isset($validated['open_disposal'])) {
            $this->authorizeAssetManagement();
            $disposalForm = $this->disposalFormData($validated['open_disposal']);
            $category = $disposalForm['category'];

            if ($disposalForm['hasOpenComplaints']) {
                return redirect()->route('asset.index', ['category' => $category])
                    ->with('asset_disposal_error', AssetOperations::DISPOSAL_BLOCKED_MESSAGE);
            }
        }
        $maintenanceType = self::MAINTENANCE_TYPES[$category] ?? null;
        $isMaintenanceOverview = $category === 'maintenance' || $maintenanceType !== null;
        $hasAssetSearch = $category !== 'maintenance';
        if (! $hasAssetSearch) {
            $search = '';
        }

        // Gunakan susunan menaik apabila pilihan URL kosong atau tidak sah.
        $defaultSort = 'asc';
        $requestedSort = $request->query('sort');
        $sortDirection = in_array($requestedSort, ['asc', 'desc'], true) ? $requestedSort : $defaultSort;
        $pageSizes = self::ASSET_LIST_PAGE_SIZES;
        $requestedPageSize = filter_var($request->query('per_page'), FILTER_VALIDATE_INT);
        $pageSize = in_array($requestedPageSize, $pageSizes, true) ? $requestedPageSize : $pageSizes[0];
        $listOptions = array_filter([
            'sort' => $sortDirection !== $defaultSort ? $sortDirection : null,
            'per_page' => $pageSize !== $pageSizes[0] ? $pageSize : null,
        ]);

        $statusOptions = self::ASSET_STATUS_FILTERS[$isMaintenanceOverview ? 'maintenance' : $category] ?? [];
        $statusValidated = $request->validate([
            'status' => ['sometimes', 'string', Rule::in(array_merge(['all'], $statusOptions))],
        ]);
        $statusFilter = $statusValidated['status'] ?? 'all';
        $liveListRefresh = $request->attributes->getBoolean('portalLiveListRefresh');
        $complaintSelections = $validated['complaint_id'] ?? [];
        $detailComplaintSelections = $validated['detail_complaint_id'] ?? [];
        $detailAssetId = $validated['open_asset'] ?? null;
        $editRecordsOnly = $request->header('X-Asset-Dialog') === self::INVENTORY_EDIT_RECORDS;
        $inventoryDialogOnly = $editRecordsOnly || $request->header('X-Asset-Dialog') === self::INVENTORY_DIALOG;
        $editAssetId = $inventoryDialogOnly ? null : session('edit_asset_id');
        if ($editRecordsOnly) {
            $this->authorizeAssetManagement();
        }
        // Kenal pasti hak staf untuk paparan aset.
        $staffId = session('Staff_ID');
        $staffRole = auth()->user()?->role?->value ?? '—';
        $bolehUrus = Gate::allows('manage-assets');

        // Kedua-dua pemanggil menyemak kategori sebelum menggunakan penapis ini.
        $filterHeavyMaintenance = static function (Builder $query): void {
            $query->where('m.m_type', 'berat');
        };

        // Tab baharu menggunakan senarai penyelenggaraan di bawah, tanpa memuatkan jadual aset biasa.
        $assets = $maintenanceType !== null ? new LengthAwarePaginator([], 0, $pageSize) : $assetIndexQuery->paginate(
            $category,
            $search,
            $statusFilter,
            $complaintSelections,
            $validated,
            AssetOperations::ASSET_CATEGORY_DATABASE_VALUES,
            $filterHeavyMaintenance,
            // Pilihan penyelenggaraan hanya dikenakan pada dua senarai yang dipaparkan.
            $category === 'maintenance' ? $defaultSort : $sortDirection,
            $category === 'maintenance' ? $pageSizes[0] : $pageSize,
            $category === 'maintenance' ? [] : $listOptions
        );

        // Guna halaman terakhir daripada hasil penapis walaupun tab lain sudah membaca sesi sementara.
        if (
            ! $liveListRefresh
            && ! $request->ajax()
            && ! $isMaintenanceOverview
            && ! isset($validated['open_asset'])
            && ! isset($validated['open_disposal'])
            && ! isset($validated['goto_license'])
            && $statusFilter !== 'all'
            && $assets->currentPage() > $assets->lastPage()
        ) {
            $parameters = $request->query();
            $parameters['page'] = $assets->lastPage() > 1 ? $assets->lastPage() : null;
            // maklum balas Aset melalui alihan tambahan supaya staf masih boleh menyemak hasilnya.
            $feedbackKeys = array_keys($request->session()->only([
                'success',
                'asset_success_title',
                'errors',
                '_old_input',
                'edit_asset_id',
                'renew_asset_id',
                'asset_delete_error',
                'asset_delete_error_title',
                'asset_disposal_error',
                'status_updated',
                'status_error',
            ]));
            $request->session()->keep($feedbackKeys);

            return redirect()->route('asset.index', $parameters);
        }

        if ($inventoryDialogOnly) {
            $position = $assets->getCollection()->search(fn ($asset): bool => $asset->asset_ID === $detailAssetId);
            $assets->setCollection($assets->getCollection()->whereStrict('asset_ID', $detailAssetId)->values());
            abort_if($isMaintenanceOverview || $position === false, 404);
            $assetRowNumber = $assets->firstItem() + $position;
        }

        $licenseRenewalHistoryByAsset = $assetDetailsQuery->licenseRenewalHistory($assets);

        $assets->each(function ($asset): void {
            $asset->category_key = $this->assetOperations->assetCategoryKey($asset->asset_category);

            if ($asset->category_key !== 'license' || $asset->expiration_date === null) {
                return;
            }

            $asset->license_status = $asset->expiration_date < today()->toDateString()
                ? 'Tamat Tempoh'
                : 'Aktif';
        });

        $disposalsByAsset = $assetDetailsQuery->disposals($assets);
        $hasComplaintSelection = array_diff($complaintSelections, ['all']) !== [];

        // Senarai hanya perlukan status untuk aset dengan banyak aduan yang belum dibuka.
        $pagedDialogs = $isMaintenanceOverview ? collect() : $assetDetailsQuery
            ->assetsWithManyComplaints($assets, AssetDialogData::COMPLAINT_PAGE_SIZE);
        $deferredDialogs = $pagedDialogs->diff([
            ...array_keys($detailComplaintSelections), $detailAssetId, $editAssetId,
        ]);
        $statusOnlyAssets = $deferredDialogs->diff(array_keys(array_diff($complaintSelections, ['all'])));
        $costSelections = [];
        foreach ([$complaintSelections, $detailComplaintSelections] as $selections) {
            foreach (array_diff($selections, ['all']) as $assetId => $complaintId) {
                $costSelections[$assetId][] = $complaintId;
            }
        }
        $maintenanceRecordsByAsset = $assetDetailsQuery->maintenanceRecords($assets, $costSelections, $statusOnlyAssets);
        $statusRecordsByAsset = $assetDetailsQuery->maintenanceStatuses($statusOnlyAssets);

        // Data ringkas ini digunakan oleh borang kemaskini, bukan untuk butiran pengadu.
        $maintenanceRecordOptionsByAsset = $maintenanceRecordsByAsset->map(
            fn ($records) => $records->map(
                fn ($record) => collect($record)->only([
                    'm_ID',
                    'c_ID',
                    'm_date',
                    'm_cost',
                    'previous_m_total',
                    'estimated_m_cost',
                    'm_status',
                    'staff_review',
                    'scheduled_date',
                    'c_title',
                ])->all()
            )
        );

        if ($editRecordsOnly) {
            return response()->json($maintenanceRecordOptionsByAsset->get($detailAssetId, collect()));
        }

        // Simpan cap keadaan semasa supaya borang lama tidak menimpa perubahan staf lain.
        $assets->each(function ($asset) use ($maintenanceRecordOptionsByAsset, $statusOnlyAssets): void {
            if ($statusOnlyAssets->containsStrict($asset->asset_ID)) {
                return;
            }
            $asset->edit_version = $this->assetOperations->assetEditVersion(
                $asset,
                $maintenanceRecordOptionsByAsset->get($asset->asset_ID, collect())
            );
        });

        $complaintOptionsByAsset = $maintenanceRecordsByAsset->map(
            fn ($records) => $records
                ->filter(fn ($record) => $record->c_ID !== null
                    && ($category !== 'maintenance' || $record->m_type === 'berat'))
                ->unique('c_ID')
                ->sortByDesc('c_ID')
                ->values()
        );

        $assetAuditHistory = $assetDetailsQuery->maintenanceHistory(
            $assets,
            $isMaintenanceOverview ? [] : $detailComplaintSelections,
            $deferredDialogs->all(),
            $pagedDialogs->all(),
        );

        $invalidSelectionFields = $assetIndexQuery->invalidComplaintSelectionFields(
            $category,
            ['complaint_id' => $complaintSelections, 'detail_complaint_id' => $detailComplaintSelections],
            AssetOperations::ASSET_CATEGORY_DATABASE_VALUES,
            $filterHeavyMaintenance
        );

        if ($invalidSelectionFields !== []) {
            throw ValidationException::withMessages(array_fill_keys(
                $invalidSelectionFields,
                'Kod aduan yang dipilih tidak sah untuk aset ini.'
            ));
        }

        $assetIdsWithComplaints = DB::table('complaint')->whereIn('asset_ID', $assets->getCollection()->pluck('asset_ID'))
            ->distinct()->pluck('asset_ID')->all();

        $assets->getCollection()->each(function ($asset) use (
            $complaintSelections,
            $detailComplaintSelections,
            $maintenanceRecordsByAsset,
            $statusRecordsByAsset,
            $assetDialogData,
            $category,
            $assetIdsWithComplaints
        ): void {
            $selectedComplaintId = $complaintSelections[$asset->asset_ID] ?? 'all';
            $asset->complaint_filter = $selectedComplaintId;
            $asset->selected_complaint_status = null;
            $asset->has_complaints = in_array($asset->asset_ID, $assetIdsWithComplaints, true);
            $matchingRecords = $maintenanceRecordsByAsset->get($asset->asset_ID)
                ?? $statusRecordsByAsset->get($asset->asset_ID, collect());
            $asset->staff_review = null;
            $asset->staff_review_by = null;
            $asset->staff_review_author = null;
            $asset->selected_complaint_title = null;
            $asset->selected_complaint_reporter = null;
            $asset->selected_complaint_department = null;
            $asset->selected_complaint_description = null;
            $asset->selected_complaint_date = null;
            $fallbackStatus = $asset->asset_status === 'Dilupuskan'
                ? $asset->asset_status
                : ($category === 'network'
                    ? ($asset->hardware_status ?? $asset->asset_status)
                    : $asset->asset_status);
            $latestComplaintRecord = $asset->latest_complaint_id === null
                ? null
                : $matchingRecords
                    ->filter(fn ($record) => (int) $record->c_ID === (int) $asset->latest_complaint_id)
                    ->sortByDesc('m_ID')
                    ->first();
            $latestComplaintRecords = $matchingRecords
                ->sortByDesc('m_ID')
                ->unique('c_ID')
                ->values();
            $openComplaintRecords = $latestComplaintRecords
                ->filter(fn ($record) => ($record->m_status ?? 'Baru') !== 'Selesai');
            $latestOpenComplaintRecord = $openComplaintRecords
                ->sortByDesc(fn ($record) => [(int) $record->c_ID, (int) $record->m_ID])
                ->first();

            $asset->display_status = $asset->asset_status === 'Dilupuskan'
                ? 'Dilupuskan'
                : ($openComplaintRecords->unique('c_ID')->count() >= 2
                    ? 'Bermasalah'
                    : ($asset->latest_complaint_id !== null
                    ? $this->assetOperations->generalAssetStatusFromMaintenance(
                        ($latestOpenComplaintRecord ?? $latestComplaintRecord)?->m_status
                    )
                    : $fallbackStatus));

            $assetDialogData->prepareComplaintDetails(
                $asset,
                $detailComplaintSelections[$asset->asset_ID] ?? 'all',
                $matchingRecords,
                $category,
            );

            $this->prepareAssetListComplaint($asset, $selectedComplaintId, $matchingRecords, $category);
        });

        $detailComplaintPages = [];
        foreach ($pagedDialogs->diff($deferredDialogs) as $assetId) {
            $options = $complaintOptionsByAsset->get($assetId, collect());
            $selected = $detailComplaintSelections[$assetId] ?? 'all';
            [$detailComplaintPages[$assetId], $pageOptions] = $assetDialogData->paginateComplaints(
                $options,
                $selected,
                (string) $assetId === $detailAssetId ? (int) ($validated['detail_page'] ?? 0) : 0,
            );
            $complaintOptionsByAsset->put($assetId, $pageOptions);
            // Borang yang dibuka semula selepas ralat perlu memulihkan pilihan asal.
            if ((string) $assetId !== $editAssetId) {
                $editRecords = $maintenanceRecordOptionsByAsset->get($assetId, collect());
                $maintenanceRecordOptionsByAsset->put($assetId, $editRecords->where('c_ID', $selected)->values());
            }
        }

        if ($inventoryDialogOnly) {
            return response()->view('asset.inventory-dialog', compact(
                'assets', 'category', 'bolehUrus', 'statusFilter', 'search', 'listOptions',
                'disposalsByAsset', 'licenseRenewalHistoryByAsset', 'maintenanceRecordsByAsset',
                'maintenanceRecordOptionsByAsset', 'assetAuditHistory', 'complaintOptionsByAsset',
                'complaintSelections', 'detailComplaintSelections', 'detailComplaintPages',
                'editAssetId', 'assetRowNumber',
            ) + ['asset' => $assets->first()]);
        }

        $newAssetStatuses = self::NEW_ASSET_STATUSES;
        $assetStatuses = self::ASSET_STATUSES;
        $networkHardwareStatuses = self::NETWORK_HARDWARE_STATUSES;

        // Pautan lama masih membuka kedua-dua senarai. Tab baharu hanya memuatkan jenis terpilih.
        $maintenanceGroups = $isMaintenanceOverview
            ? $maintenanceOverviewQuery->get(
                $request,
                AssetOperations::ASSET_CATEGORY_DATABASE_VALUES['license'],
                $sortDirection,
                $pageSize,
                $listOptions,
                $category,
                $maintenanceType,
                $search
            )
            : [];

        $view = view('asset.index', array_merge(
            compact(
                'assets',
                'maintenanceGroups',
                'isMaintenanceOverview',
                'hasAssetSearch',
                'disposalsByAsset',
                'disposalForm',
                'maintenanceRecordsByAsset',
                'maintenanceRecordOptionsByAsset',
                'assetAuditHistory',
                'licenseRenewalHistoryByAsset',
                'complaintOptionsByAsset',
                'complaintSelections',
                'detailComplaintSelections',
                'detailComplaintPages',
                'deferredDialogs',
                'hasComplaintSelection',
                'search',
                'staffRole',
                'bolehUrus',
                'category',
                'statusOptions',
                'statusFilter',
                'sortDirection',
                'pageSizes',
                'pageSize',
                'listOptions',
                'newAssetStatuses',
                'assetStatuses',
                'networkHardwareStatuses',
                'liveListRefresh'
            ),
            $assetIndexQuery->summary(AssetOperations::ASSET_CATEGORY_DATABASE_VALUES),
            $liveListRefresh ? [] : NotificationController::forStaff($staffId)
        ))->with('categories', array_diff_key(self::ASSET_CATEGORIES, ['maintenance' => true]))
            ->with('editAssetId', $editAssetId);

        return $liveListRefresh ? $view->fragments() : $view;
    }

    /**
     * Sediakan kos, status dan tarikh untuk aduan yang dipilih pada baris senarai aset.
     *
     * @param  Collection<int, object>  $matchingRecords
     */
    private function prepareAssetListComplaint(
        object $asset,
        string $selectedComplaintId,
        Collection $matchingRecords,
        string $category,
    ): void {
        if ($selectedComplaintId === 'all') {
            $asset->maintenance_cost = $asset->asset_m_grandtotal;
            $asset->maintenance_date = null;
            $asset->scheduled_date = null;
            $asset->maintenance_complaint_id = null;

            return;
        }

        // Bila kod aduan dipilih, ambil butiran yang sepadan sahaja.
        $selectedRecords = $matchingRecords
            ->filter(fn ($record) => (string) $record->c_ID === $selectedComplaintId
                && ($category !== 'maintenance' || $record->m_type === 'berat'));

        $hasEnteredMaintenanceCost = $selectedRecords->contains(
            fn ($record) => $record->m_cost !== null
        );

        $asset->maintenance_cost = $hasEnteredMaintenanceCost
            ? $selectedRecords->sum('m_cost') : null;
        $asset->maintenance_complaint_id = (int) $selectedComplaintId;
        $selectedMaintenanceRecord = $selectedRecords
            ->sortByDesc('m_ID')
            ->first();
        $asset->selected_complaint_status = $selectedMaintenanceRecord?->m_status ?? 'Baru';
        $asset->staff_review = $selectedMaintenanceRecord?->staff_review;
        $asset->staff_review_by = $selectedMaintenanceRecord?->staff_review_by;
        $asset->staff_review_author = $selectedMaintenanceRecord?->staff_review_author;
        $asset->selected_complaint_title = $selectedMaintenanceRecord?->c_title;
        $asset->selected_complaint_reporter = $selectedMaintenanceRecord?->complaint_reporter;
        $asset->selected_complaint_department = $selectedMaintenanceRecord?->complaint_department;
        $asset->selected_complaint_position = $selectedMaintenanceRecord?->complaint_position;
        $asset->selected_complaint_damage_date = $selectedMaintenanceRecord?->complaint_damage_date;
        $asset->selected_complaint_description = $selectedMaintenanceRecord?->complaint_description;
        $asset->selected_complaint_date = $selectedMaintenanceRecord?->complaint_date;
        $asset->selected_previous_m_total = $selectedMaintenanceRecord?->displayed_previous_m_total;
        $asset->selected_estimated_m_cost = $selectedMaintenanceRecord?->estimated_m_cost;
        $selectedMaintenanceStatus = $selectedMaintenanceRecord->m_status ?? 'Baru';
        if (! in_array($category, ['network', 'server'], true)) {
            $asset->display_status = $this->assetOperations->statusFromSingleComplaint($selectedMaintenanceStatus);
        }
        $asset->maintenance_date = $selectedRecords
            ->filter(fn ($record) => $record->m_date !== null)
            ->sortByDesc('m_ID')
            ->first()?->m_date;
        $asset->scheduled_date = $selectedRecords
            ->filter(fn ($record) => $record->scheduled_date !== null)
            ->sortByDesc('m_ID')
            ->first()?->scheduled_date;
    }

    /** Semak permintaan tukar status aduan dan terangkan hasil tindakan kepada staf. */
    public function updateMaintenanceStatus(
        Request $request,
        string $assetId,
        int $complaintId
    ): RedirectResponse {
        $this->authorizeAssetManagement();

        $validated = $request->validate([
            'm_status' => [
                'required',
                'in:Baru,Akan dijadualkan,Dalam Proses Penyelenggaraan,Dalam Proses Gantian,Selesai',
            ],
            'scheduled_date' => [
                'required_if:m_status,Akan dijadualkan',
                'nullable',
                'date_format:Y-m-d',
            ],
            'm_date' => [
                'required_if:m_status,Selesai',
                'nullable',
                'date_format:Y-m-d',
            ],
        ], [
            'm_date.required_if' => 'Gagal, sila pastikan tarikh penyelenggaraan sudah ditetapkan di bahagian aset.',
        ]);

        $result = $this->assetOperations->updateMaintenanceStatus($assetId, $complaintId, $validated);

        if ($result === 'unchanged') {
            return back()->with(
                'status_error',
                'Tiada perubahan, pastikan status yang ingin ditukar lain dari sebelum ini.'
            );
        }

        if ($result === 'invalid_transition') {
            return back()->with(
                'status_error',
                'Perubahan status ini tidak dibenarkan. Sila ikut langkah status yang betul.'
            );
        }

        if ($result === 'incomplete_details') {
            return back()->with(
                'status_error',
                'Gagal, sila lengkapkan kos, anggaran kos dan ulasan staf di bahagian aset sebelum menandakan aduan selesai.'
            );
        }

        $this->broadcastAssetInventoryUpdate();

        return back()->with('status_updated', 'Status aduan berjaya dikemas kini.');
    }

    /** Sahkan maklumat mengikut kategori sebelum mendaftarkan aset baharu. */
    public function store(Request $request)
    {
        $this->authorizeAssetManagement();

        $request->merge([
            'asset_type' => trim((string) $request->input('asset_type', '')),
            'asset_owner' => trim((string) $request->input('asset_owner', '')),
            'asset_sub_unit' => trim((string) $request->input('asset_sub_unit', '')),
            'hardware_type' => trim((string) $request->input('hardware_type', '')),
        ]);

        $data = $request->validate([
            'asset_ID' => ['required', 'string', 'max:40', Rule::unique('asset', 'asset_ID')],
            'asset_name' => ['required', 'string', 'max:100'],
            'asset_category' => ['required', Rule::in(['main', ...array_keys(self::ASSET_CATEGORY_TYPES)])],
            'asset_type' => ['required_if:asset_category,main', 'nullable', 'string', 'max:50'],
            'brand' => ['required_if:asset_category,main', 'nullable', 'string', 'max:50'],
            'asset_owner' => ['required', 'string', 'max:100'],
            'asset_sub_unit' => ['required', 'string', 'max:100'],
            'asset_cost' => ['required', 'numeric', 'min:0', 'max:99999999.99'],
            'amount_paid' => [
                'exclude_unless:asset_category,license',
                'required_if:asset_category,license',
                'numeric',
                'min:0',
                'max:99999999.99',
            ],
            'asset_status' => [
                'exclude_if:asset_category,license',
                'exclude_if:asset_category,network',
                'required_if:asset_category,main,server',
                Rule::in(self::NEW_ASSET_STATUSES),
            ],
            'hardware_status' => [
                'exclude_unless:asset_category,network',
                'required',
                Rule::in(self::NETWORK_HARDWARE_STATUSES),
            ],
            'hardware_type' => [
                'exclude_unless:asset_category,network',
                'required',
                'string',
                'max:100',
            ],
            'ip_address' => [
                'exclude_unless:asset_category,network',
                'nullable',
                'ip',
                'max:45',
            ],
            'server_OS' => [
                'exclude_unless:asset_category,server',
                'required',
                'string',
                'max:50', ],

            'server_performance' => [
                'exclude_unless:asset_category,server',
                'required',
                Rule::in(['Baik', 'Sederhana', 'Kritikal']),
            ],
            'date_received' => ['exclude_if:asset_category,license', 'required', 'date'],
            'expiration_date' => ['required_if:asset_category,license', 'nullable', 'date_format:Y-m-d'],
            'tarikh_pasang' => ['required_if:asset_category,license', 'nullable', 'date_format:Y-m-d'],
            'm_date' => ['prohibited'],
            'm_cost' => ['prohibited'],
        ], [
            'asset_ID.unique' => 'Tambah aset gagal kerana ID aset yang dimasukkan telahpun wujud.',
            'amount_paid.required_if' => 'Masukkan amaun pembayaran untuk lesen ini.',
            'm_date.prohibited' => 'Penyelenggaraan perlu direkod melalui kod aduan.',
            'm_cost.prohibited' => 'Penyelenggaraan perlu direkod melalui kod aduan.',
        ]);

        $data['asset_status'] = $data['asset_category'] === 'network'
            ? $data['hardware_status']
            : ($data['asset_category'] === 'license' ? null : $data['asset_status']);
        $data['asset_type'] = self::ASSET_CATEGORY_TYPES[$data['asset_category']]
            ?? $data['asset_type'];
        if ($data['asset_category'] === 'main') {
            $data['asset_type'] = $this->canonicalMainAssetType($data['asset_type']);
        }

        $this->assetOperations->create($data);

        $this->broadcastAssetInventoryUpdate();

        $url = route('asset.index', [
            'category' => $data['asset_category'],
            'q' => $data['asset_ID'],
        ]);

        return redirect()->to($url.'#asset-row-'.bin2hex($data['asset_ID']))
            ->with('success', 'Aset berjaya didaftarkan.');
    }

    /** Sahkan perubahan aset dan rekod berkaitan sebelum menghantarnya kepada servis. */
    public function update(Request $request, string $assetId)
    {
        // Semak hak staf dan dapatkan aset serta keadaan aduannya.
        $this->authorizeAssetManagement();

        $asset = AssetVisibility::withoutDeleted(DB::table('asset'))
            ->where('asset_ID', $assetId)
            ->first();

        abort_unless($asset !== null, 404);

        $hasComplaints = DB::table('complaint')
            ->where('asset_ID', $assetId)
            ->exists();

        // Gunakan maklumat asal untuk medan yang tidak dihantar.
        $request->merge([
            'asset_category' => $request->input('asset_category', $asset->asset_category),
            'asset_type' => trim((string) $request->input('asset_type', $asset->asset_type)),
            'asset_owner' => trim((string) $request->input('asset_owner', $asset->asset_owner ?? '')),
            'asset_sub_unit' => trim((string) $request->input('asset_sub_unit', $asset->asset_sub_unit ?? '')),
            'hardware_type' => trim((string) $request->input('hardware_type', '')),
        ]);

        $needsInitialLicensePayment = false;

        if ($request->input('asset_category') === 'license') {
            $hasExistingLicense = DB::table('asset_license as al')
                ->join('license as l', 'l.License_ID', '=', 'al.License_ID')
                ->where('al.asset_ID', $assetId)
                ->exists();
            $needsInitialLicensePayment = $this->assetOperations->assetCategoryKey($asset->asset_category) !== 'license'
                || ! $hasExistingLicense;
        }

        [$validator, $preserveAssetStatus] = $this->prepareAssetUpdateValidation(
            $request,
            $asset,
            $assetId,
            $hasComplaints,
            $needsInitialLicensePayment
        );

        if ($validator->fails()) {
            $response = $this->redirectToAssetList($request)
                ->withErrors($validator)
                ->withInput();

            if (! $validator->errors()->has('asset_version')) {
                $response->with('edit_asset_id', $assetId);
            }

            return $response;
        }

        $data = $validator->validated();
        $data['asset_status'] = $data['asset_category'] === 'network'
            ? $data['hardware_status']
            : ($data['asset_category'] === 'license' ? null : $data['asset_status']);
        $data['asset_type'] = self::ASSET_CATEGORY_TYPES[$data['asset_category']]
            ?? $data['asset_type'];

        if ($data['asset_category'] === 'main') {
            $data['asset_type'] = $this->canonicalMainAssetType($data['asset_type']);
        }

        // Pelupusan aset umum tidak boleh digabungkan dengan perubahan aduan.
        $isAssetDisposal = ! $preserveAssetStatus && $data['asset_status'] === 'Dilupuskan';
        if ($isAssetDisposal) {
            foreach (['maintenance_record_id', 'maintenance_status', 'm_date', 'm_cost', 'estimated_m_cost', 'staff_review'] as $field) {
                if (isset($data[$field])) {
                    return $this->redirectToAssetList($request)
                        ->withErrors([$field => 'Pelupusan aset tidak boleh digabungkan dengan kemaskini aduan.'])
                        ->withInput()
                        ->with('edit_asset_id', $assetId);
                }
            }
        }

        // Simpan perubahan berkaitan bersama supaya tidak separuh jalan.
        try {
            $this->assetOperations->update(
                $assetId,
                $data,
                $needsInitialLicensePayment,
                $hasComplaints,
                $isAssetDisposal,
                $preserveAssetStatus
            );
        } catch (ValidationException $exception) {
            $response = $this->redirectToAssetList($request)
                ->withErrors($exception->errors())
                ->withInput();

            if (! array_key_exists('asset_version', $exception->errors())) {
                $response->with('edit_asset_id', $assetId);
            }

            return $response;
        }

        $this->broadcastAssetInventoryUpdate();

        $response = $this->redirectToAssetList(
            $request,
            assetId: $assetId,
            category: $data['asset_category']
        )->with(
            'success',
            $data['asset_category'] === 'license'
                ? 'Maklumat lesen perisian berjaya dikemaskini.'
                : 'Maklumat aset berjaya dikemaskini.'
        );

        if ($data['asset_category'] === 'license') {
            $response->with('asset_success_title', 'Kemaskini Lesen Berjaya');
        }

        return $response;
    }

    /**
     * Bina peraturan borang mengikut kategori, status dan keadaan rekod aset.
     *
     * @return array{0: AssetUpdateValidator, 1: bool}
     */
    private function prepareAssetUpdateValidation(
        Request $request,
        object $asset,
        string $assetId,
        bool $hasComplaints,
        bool $needsInitialLicensePayment
    ): array {
        $allowedUpdateStatuses = $hasComplaints
            ? [...self::ASSET_STATUSES, 'Dilupuskan']
            : [...self::NEW_ASSET_STATUSES, 'Dilupuskan'];

        if (in_array($asset->asset_status, self::ASSET_STATUSES, true)) {
            $allowedUpdateStatuses[] = $asset->asset_status;
        }

        $requestedStatus = $this->assetOperations->assetCategoryKey($asset->asset_category) === 'network'
            ? $request->input('hardware_status')
            : $request->input('asset_status');
        $preserveAssetStatus = $request->boolean('preserve_asset_status');
        $requestedMaintenanceStatus = $request->input('maintenance_status');
        $statusForMaintenanceDetails = $preserveAssetStatus ? null : ($requestedMaintenanceStatus ?? match ($requestedStatus) {
            'Dalam Penyelenggaraan' => 'Dalam Proses Penyelenggaraan',
            'Dalam Gantian' => 'Dalam Proses Gantian',
            default => $requestedStatus,
        });
        $requiresComplaintSelection = ! $preserveAssetStatus && $hasComplaints
            && (
                $requestedMaintenanceStatus !== null
                || in_array($requestedStatus, [
                    'Bermasalah',
                    'Dalam Penyelenggaraan',
                    'Dalam Gantian',
                    'Selesai',
                ], true)
            );

        // Semak input mengikut kategori dan status yang ingin dikemas kini.
        $validator = Validator::make($request->all(), [
            'preserve_asset_status' => ['sometimes', 'boolean'],
            'asset_version' => ['required_with:complaint_filter', 'nullable', 'string', 'size:64'],
            'disposal_reason' => ['nullable', 'string', 'max:1000'],
            'asset_name' => ['required', 'string', 'max:100'],
            'asset_category' => ['required', Rule::in(['main', ...array_keys(self::ASSET_CATEGORY_TYPES)])],
            'asset_type' => ['required_if:asset_category,main', 'nullable', 'string', 'max:50'],
            'brand' => ['nullable', 'string', 'max:50'],
            'asset_owner' => ['required', 'string', 'max:100'],
            'asset_sub_unit' => ['required', 'string', 'max:100'],
            'asset_cost' => ['required', 'numeric', 'min:0', 'max:99999999.99'],
            'amount_paid' => [
                'exclude_unless:asset_category,license',
                Rule::requiredIf($needsInitialLicensePayment),
                'numeric',
                'min:0',
                'max:99999999.99',
            ],
            'asset_status' => [
                'exclude_if:asset_category,license',
                'exclude_if:asset_category,network',
                'required_if:asset_category,main,server',
                Rule::in($allowedUpdateStatuses),
            ],
            'hardware_status' => [
                'exclude_unless:asset_category,network',
                'required',
                Rule::in($allowedUpdateStatuses),
            ],
            'hardware_type' => [
                'exclude_unless:asset_category,network',
                'required',
                'string',
                'max:100',
            ],
            'ip_address' => [
                'exclude_unless:asset_category,network',
                'nullable',
                'ip',
                'max:45',
            ],
            'server_OS' => [
                'exclude_unless:asset_category,server',
                'required',
                'string',
                'max:50',
            ],
            'server_performance' => [
                'exclude_unless:asset_category,server',
                'required',
                Rule::in(['Baik', 'Sederhana', 'Kritikal']),
            ],
            'date_received' => ['required', 'date'],
            'expiration_date' => [
                Rule::requiredIf($needsInitialLicensePayment),
                'nullable',
                'date_format:Y-m-d',
            ],
            'tarikh_pasang' => [
                Rule::requiredIf($needsInitialLicensePayment),
                'nullable',
                'date_format:Y-m-d',
            ],
            ...$this->assetMaintenanceUpdateRules(
                $request,
                $assetId,
                $requiresComplaintSelection,
                $hasComplaints,
                $statusForMaintenanceDetails,
                $requestedStatus,
            ),
        ],

            /* Mesej sekiranya ada kegagalan semasa mengurus aset untuk usser */
            [
                'hardware_status.in' => 'Status perkakasan yang dipilih tidak sah.',
                'staff_review.max' => 'Gagal, pastikan ulasan tidak melebihi 400 aksara.',
                'amount_paid.required' => 'Masukkan amaun sebenar yang dibayar untuk pendaftaran lesen.',
                'expiration_date.required' => 'Masukkan tarikh luput lesen.',
                'tarikh_pasang.required' => 'Masukkan tarikh langganan lesen.',
                'm_date.required_with' => 'Tarikh penyelenggaraan wajib diisi apabila kos penyelenggaraan diisi.',
                'm_date.required' => 'Tarikh penyelenggaraan wajib diisi apabila status aset ditukar kepada Dalam Penyelenggaraan atau Selesai.',
                'm_cost.required_with' => 'Kos penyelenggaraan wajib diisi apabila tarikh penyelenggaraan diisi.',
                'maintenance_record_id.required_with' => 'Pilih rekod penyelenggaraan sebelum membuat kemaskini.',
                'm_cost.required' => 'Kos penyelenggaraan wajib diisi apabila tarikh penyelenggaraan diisi.',
                'estimated_m_cost.required' => 'Anggaran kos penyelenggaraan wajib diisi apabila status aduan Dalam Proses Penyelenggaraan atau Selesai.',
                'staff_review.required' => 'Ulasan dan Syor Staf wajib diisi apabila status aduan Selesai.',
                'maintenance_record_id.exists' => 'Rekod penyelenggaraan yang dipilih tidak sah atau bukan milik aset ini.',
                'asset_version.required_with' => 'Maklumat borang tidak lengkap. Sila muat semula halaman.',
                'asset_version.size' => 'Maklumat borang tidak sah. Sila muat semula halaman.',
            ]);

        // Mod umum yang mengekalkan status tidak boleh mengubah rekod aduan.
        if ($preserveAssetStatus) {
            $validator->after(function ($validator) use ($request): void {
                foreach (['maintenance_record_id', 'maintenance_status', 'scheduled_date', 'm_date', 'm_cost', 'estimated_m_cost', 'staff_review'] as $field) {
                    if ($request->filled($field)) {
                        $validator->errors()->add($field, 'Maklumat aduan tidak boleh diubah apabila status aset dikekalkan.');
                    }
                }
            });
        }

        return [$validator, $preserveAssetStatus];
    }

    /** Sediakan peraturan rekod aduan, tarikh, kos dan ulasan untuk kemas kini aset. */
    private function assetMaintenanceUpdateRules(
        Request $request,
        string $assetId,
        bool $requiresComplaintSelection,
        bool $hasComplaints,
        mixed $statusForMaintenanceDetails,
        mixed $requestedStatus,
    ): array {
        return [
            'maintenance_record_id' => [
                'exclude_if:asset_category,license',
                'nullable',
                'integer',
                Rule::exists('maintenance', 'm_ID')
                    ->where(fn ($query) => $query
                        ->where('asset_ID', $assetId)
                        ->whereNotNull('c_ID')
                        ->whereExists(fn ($complaintQuery) => $complaintQuery
                            ->selectRaw('1')
                            ->from('complaint as c')
                            ->whereColumn('c.c_ID', 'maintenance.c_ID')
                            ->whereColumn('c.asset_ID', 'maintenance.asset_ID'))),
                Rule::requiredIf(
                    $requiresComplaintSelection
                ),
                'required_with:m_date,m_cost,staff_review,estimated_m_cost',
            ],
            'maintenance_status' => [
                'exclude_if:asset_category,license',
                'nullable',
                Rule::in([
                    'Baru',
                    'Akan dijadualkan',
                    'Dalam Proses Penyelenggaraan',
                    'Dalam Proses Gantian',
                    'Selesai',
                ]),
            ],
            'scheduled_date' => [
                'exclude_unless:maintenance_status,Akan dijadualkan',
                'required_if:maintenance_status,Akan dijadualkan',
                'date_format:Y-m-d',
            ],
            'm_date' => [
                'exclude_if:asset_category,license',
                'nullable',
                'date_format:Y-m-d',
                Rule::requiredIf(
                    $hasComplaints && in_array($statusForMaintenanceDetails, ['Dalam Proses Penyelenggaraan', 'Selesai'], true)
                ),
                'required_with:m_cost',
            ],
            'm_cost' => [
                'exclude_if:asset_category,license',
                'nullable',
                'numeric',
                'min:0',
                'max:99999999.99',
                Rule::requiredIf(
                    fn (): bool => ($hasComplaints && $statusForMaintenanceDetails === 'Selesai')
                    || (
                        $statusForMaintenanceDetails !== 'Dalam Proses Penyelenggaraan'
                        && $requestedStatus !== 'Selesai'
                        && $request->filled('m_date')
                    )
                ),
            ],
            'estimated_m_cost' => [
                'exclude_if:asset_category,license',
                Rule::requiredIf(
                    $hasComplaints
                    && in_array($statusForMaintenanceDetails, [
                        'Dalam Proses Penyelenggaraan',
                        'Selesai',
                    ], true)
                ),
                'nullable',
                'numeric',
                'min:0',
                'max:99999999.99',
            ],
            'staff_review' => [
                'exclude_if:asset_category,license',
                Rule::requiredIf(
                    $hasComplaints && $statusForMaintenanceDetails === 'Selesai'
                ),
                'nullable',
                'string',
                'max:400',
            ],
        ];
    }

    /** Sediakan borang pelupusan untuk dialog atau alihkan staf ke paparan aset. */
    public function createDisposal(Request $request, string $assetId): View|RedirectResponse|JsonResponse
    {
        $this->authorizeAssetManagement();

        if ($request->header('X-Asset-Dialog') === 'disposal') {
            $disposalForm = $this->disposalFormData($assetId);

            if ($disposalForm['hasOpenComplaints']) {
                return response()->json([
                    'code' => 'open_complaints',
                    'message' => AssetOperations::DISPOSAL_BLOCKED_MESSAGE,
                ], 409);
            }

            return view('asset.disposal', $disposalForm);
        }

        return redirect()->route('asset.index', ['open_disposal' => $assetId]);
    }

    /**
     * Kumpulkan maklumat aset, staf dan aduan terbuka untuk borang pelupusan.
     *
     * @return array{asset: object, category: string, categoryName: string, staffName: string|null, hasOpenComplaints: bool}
     */
    private function disposalFormData(string $assetId): array
    {
        $asset = DB::table('asset')->where('asset_ID', $assetId)->first();
        $category = $this->assetOperations->disposalCategory($asset);

        return [
            'asset' => $asset,
            'category' => $category,
            'categoryName' => self::ASSET_CATEGORIES[$category],
            'staffName' => DB::table('staff')->where('Staff_ID', session('Staff_ID'))->value('Staff_Name'),
            'hasOpenComplaints' => $this->assetOperations->hasOpenComplaints($assetId),
        ];
    }

    /** Sahkan sebab pelupusan, simpan melalui servis dan kembali ke senarai aset. */
    public function storeDisposal(Request $request, string $assetId): RedirectResponse
    {
        $this->authorizeAssetManagement();

        try {
            $data = $request->validate([
                'disposal_reason' => ['required', 'string', 'max:1000'],
            ], ['disposal_reason.required' => 'Masukkan sebab aset dilupuskan.']);

            $category = $this->assetOperations->dispose($assetId, $data);
        } catch (ValidationException $exception) {
            // Pulihkan dialog di halaman aset bersama input yang gagal disahkan.
            return redirect()->route('asset.index', ['open_disposal' => $assetId])
                ->withErrors($exception->errors())->withInput();
        }

        $this->broadcastAssetInventoryUpdate();

        return redirect()->route('asset.index', ['category' => $category, 'open_asset' => $assetId, 'detail_tab' => 'disposal'])
            ->with('success', 'Maklumat pelupusan aset berjaya direkodkan.');
    }

    /** Sahkan aset dan maklumat bayaran sebelum memperbaharui lesen. */
    public function renewLicense(Request $request, string $assetId)
    {
        $this->authorizeAssetManagement();

        $asset = AssetVisibility::withoutDeleted(DB::table('asset'))
            ->where('asset_ID', $assetId)
            ->first(['asset_category']);

        abort_unless($asset !== null, 404);
        abort_unless(
            in_array($asset->asset_category, AssetOperations::ASSET_CATEGORY_DATABASE_VALUES['license'], true),
            404
        );

        $data = $request->validate([
            'expiration_date' => ['required', 'date_format:Y-m-d'],
            'license_renewal_version' => ['sometimes', 'required', 'integer', 'min:1'],
            'amount_paid' => [
                'required',
                'numeric',
                'min:0',
                'max:99999999.99',
            ],
        ], [
            'amount_paid.required' => 'Masukkan amaun sebenar yang dibayar untuk pembaharuan.',
        ]);

        try {
            $this->assetOperations->renewLicense($assetId, $data);
        } catch (ValidationException $exception) {
            return $this->redirectToAssetList($request)
                ->withErrors($exception->errors())
                ->withInput()
                ->with('renew_asset_id', $assetId);
        }

        $this->broadcastAssetInventoryUpdate();

        return $this->redirectToAssetList($request, assetId: $assetId, category: 'license')
            ->with('success', 'Lesen berjaya diperbaharui.');
    }

    /** Semak permintaan padam dan kekalkan kedudukan senarai selepas selesai. */
    public function destroy(Request $request)
    {
        $this->authorizeAssetManagement();

        $data = $request->validate([
            'aksi' => ['required', Rule::in(['padam_aset'])],
            'asset_ID' => ['required', 'string', 'max:40'],
            'return_category' => [
                'nullable',
                Rule::in(array_keys(self::ASSET_CATEGORIES)),
            ],
            'return_q' => ['nullable', 'string', 'max:255'],
            'return_page' => ['nullable', 'integer', 'min:1'],
            // Jumlah baris digunakan untuk kembali satu halaman apabila rekod terakhir dipadam.
            'return_page_count' => ['nullable', 'integer', 'min:1', 'max:'.max(self::ASSET_LIST_PAGE_SIZES)],
        ]);
        $assetId = $data['asset_ID'];

        try {
            $deleteError = $this->assetOperations->delete($assetId, (int) session('Staff_ID'));
        } catch (QueryException $exception) {
            report($exception);

            return $this->redirectToAssetList($request)->withErrors([
                'asset' => 'Gagal, aset tidak dapat dipadam kerana terdapat rekod berkaitan.',
            ]);
        }

        if ($deleteError !== null) {
            return $this->redirectToAssetList($request)
                ->withErrors(['asset' => $deleteError['message']])
                ->with('asset_delete_error', $deleteError['message'])
                ->with('asset_delete_error_title', $deleteError['title'] ?? 'Padam aset gagal');
        }

        $page = (int) ($data['return_page'] ?? 1);
        $pageCount = (int) ($data['return_page_count'] ?? 0);

        if ($page > 1 && $pageCount === 1) {
            $request->merge([
                'return_page' => $page - 1,
            ]);
        }

        $this->broadcastAssetInventoryUpdate();

        return $this->redirectToAssetList($request)
            ->with('success', 'Aset telah berjaya dipadam.');
    }

    /** Hantar isyarat Reverb selepas simpan berjaya supaya gangguan siaran tidak menjejaskan respons. */
    private function broadcastAssetInventoryUpdate(): void
    {
        defer(static function (): void {
            try {
                AssetInventoryUpdated::dispatch();
            } catch (Throwable $exception) {
                logger()->warning('Kemas kini inventori tidak dapat dihantar melalui Reverb.', [
                    'exception' => $exception,
                ]);
            }
        });
    }

    /** Guna semula ejaan jenis aset sedia ada supaya pilihan yang sama tidak berulang. */
    private function canonicalMainAssetType(string $assetType): string
    {
        $assetType = preg_replace('/\s+/u', ' ', trim($assetType)) ?? trim($assetType);

        $existingType = AssetVisibility::withoutDeleted(DB::table('asset'))->whereIn('asset_category', AssetOperations::ASSET_CATEGORY_DATABASE_VALUES['main'])
            ->whereRaw('LOWER(TRIM(asset_type)) = ?', [mb_strtolower($assetType, 'UTF-8')])
            ->value('asset_type');

        if (is_string($existingType)) {
            return $existingType;
        }

        return mb_convert_case(mb_strtolower($assetType, 'UTF-8'), MB_CASE_TITLE, 'UTF-8');
    }

    /** Bina pautan kembali dengan pilihan senarai yang masih boleh digunakan. */
    private function redirectToAssetList(
        Request $request,
        ?string $assetId = null,
        ?string $category = null
    ): RedirectResponse {
        $url = route('asset.index', $this->assetListReturnParameters($request, $category));

        if ($assetId !== null) {
            $url .= '#asset-row-'.bin2hex($assetId);
        }

        return redirect()->to($url);
    }

    /** Sahkan pilihan senarai dan bina parameter untuk kembali selepas tindakan aset. */
    private function assetListReturnParameters(Request $request, ?string $category): array
    {
        $context = Validator::make($request->only([
            'return_category',
            'return_q',
            'return_page',
        ]), [
            'return_category' => [
                'nullable',
                Rule::in(array_keys(self::ASSET_CATEGORIES)),
            ],
            'return_q' => ['nullable', 'string', 'max:255'],
            'return_page' => ['nullable', 'integer', 'min:1'],
        ])->validate();

        $category = $category ?? $context['return_category'] ?? 'main';
        $search = trim($context['return_q'] ?? '');
        $page = (int) ($context['return_page'] ?? 1);

        $parameters = [];

        if ($category !== 'main') {
            $parameters['category'] = $category;
        }

        if ($search !== '') {
            $parameters['q'] = $search;
        }

        if ($page > 1) {
            $parameters['page'] = $page;
        }

        // Bawa pilihan senarai pulang tanpa memasukkannya ke dalam data kemas kini aset.
        $returnSort = $request->input('return_sort');
        if (in_array($returnSort, ['asc', 'desc'], true)) {
            $parameters['sort'] = $returnSort;
        }
        $returnPageSize = filter_var($request->input('return_per_page'), FILTER_VALIDATE_INT);
        if ($returnPageSize !== self::ASSET_LIST_PAGE_SIZES[0] && in_array($returnPageSize, self::ASSET_LIST_PAGE_SIZES, true)) {
            $parameters['per_page'] = $returnPageSize;
        }

        // Semak penapis menggunakan kategori destinasi kerana kategori aset boleh berubah.
        $statusCategory = isset(self::MAINTENANCE_TYPES[$category]) ? 'maintenance' : $category;
        $returnStatus = $request->input('return_status');
        if (in_array($returnStatus, self::ASSET_STATUS_FILTERS[$statusCategory] ?? [], true)) {
            $parameters['status'] = $returnStatus;
        }

        return $parameters;
    }

    /** Tolak tindakan pengurusan aset jika peranan staf tiada kebenaran. */
    private function authorizeAssetManagement(): void
    {
        abort_unless(
            Gate::allows('manage-assets'),
            403,
            'Anda tidak dibenarkan mengurus maklumat aset.'
        );
    }
}
