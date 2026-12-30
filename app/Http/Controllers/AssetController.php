<?php

// Terima permintaan halaman Aset. Kelas query menyediakan paparan, manakala AssetOperations menyimpan perubahan.

namespace App\Http\Controllers;

use App\Events\AssetInventoryUpdated;
use App\Queries\AssetDetailsQuery;
use App\Queries\AssetIndexQuery;
use App\Queries\AssetVisibility;
use App\Queries\MaintenanceOverviewQuery;
use App\Queries\NotificationPanelQuery;
use App\Services\AssetDialogData;
use App\Services\AssetOperations;
use App\Services\AssetUpdateValidation;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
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
        'Hardware_Accessories' => ['Baik', 'Bermasalah', 'Lain-lain', 'Dilupuskan'],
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

        'all' => 'Semua',
        'Hardware_Accessories' => 'Perkakasan dan Aksesori',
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

    public const INVENTORY_COMPLAINT_OPTIONS = 'inventory-complaint-options';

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
        NotificationPanelQuery $notificationPanelQuery,
    ) {
        // Semak pilihan kategori, status, aset sasaran dan kod aduan daripada URL.
        $searchQuery = $request->query('q');
        $search = is_string($searchQuery) ? trim($searchQuery) : '';
        $validated = $request->validate([
            'category' => ['sometimes', 'string', Rule::in(array_keys(self::ASSET_CATEGORIES))],
            'goto_license' => ['sometimes', 'string', 'max:40'],
            'open_asset' => ['sometimes', 'string', 'max:40'],
            'open_disposal' => ['sometimes', 'string', 'max:40'],
            'complaint_id' => ['sometimes', 'array'],
            'complaint_id.*' => ['required', 'string', 'regex:/^(all|[0-9]+)$/'],
            'detail_complaint_id' => ['sometimes', 'array'],
            'detail_complaint_id.*' => ['required', 'string', 'regex:/^(all|[0-9]+)$/'],
        ]);

        $category = $validated['category'] ?? 'Hardware_Accessories';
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
        $sortHeaders = AssetIndexQuery::SORT_HEADERS[
            $isMaintenanceOverview ? 'maintenance' : $category
        ] ?? [];

        $requestedColumn = $request->query('sort_by');
        $sortBy = is_string($requestedColumn) && isset($sortHeaders[$requestedColumn])
            ? $requestedColumn : null;
        $pageSizes = self::ASSET_LIST_PAGE_SIZES;
        $requestedPageSize = filter_var($request->query('per_page'), FILTER_VALIDATE_INT);
        $pageSize = in_array($requestedPageSize, $pageSizes, true) ? $requestedPageSize : $pageSizes[0];

        // Tahun hanya untuk tab inventori. Nilai di luar senarai dianggap "all" (sama seperti sort),
        // supaya tiada ralat jika aset terakhir bagi tahun itu dipadam atau diubah.
        $tahunPilihan = $isMaintenanceOverview ? [] : $assetIndexQuery->availableYears();
        $tahunDiminta = $request->query('year');
        $tahunDipilih = in_array($tahunDiminta, array_map('strval', $tahunPilihan), true) ? $tahunDiminta : 'all';
        $listOptions = array_filter([
            'sort' => $sortDirection !== $defaultSort ? $sortDirection : null,
            'sort_by' => $sortBy,
            'per_page' => $pageSize !== $pageSizes[0] ? $pageSize : null,
            'year' => $tahunDipilih !== 'all' ? $tahunDipilih : null,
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
        $dialogRequest = $request->header('X-Asset-Dialog');
        $editRecordsOnly = $dialogRequest === self::INVENTORY_EDIT_RECORDS;
        $complaintOptionsOnly = $dialogRequest === self::INVENTORY_COMPLAINT_OPTIONS;
        $inventoryDialogOnly = $editRecordsOnly || $complaintOptionsOnly || $dialogRequest === self::INVENTORY_DIALOG;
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
            $category === 'maintenance' ? [] : $listOptions,
            $tahunDipilih
        );

        // Guna halaman terakhir daripada hasil penapis walaupun tab lain sudah membaca sesi sementara.
        if (
            ! $liveListRefresh
            && ! $request->ajax()
            && ! $isMaintenanceOverview
            && ! isset($validated['open_asset'])
            && ! isset($validated['open_disposal'])
            && ! isset($validated['goto_license'])
            && ($statusFilter !== 'all' || $tahunDipilih !== 'all')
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

        // Pastikan aset yang diminta berada dalam senarai dan kategori semasa.
        if ($inventoryDialogOnly) {
            $position = $assets->getCollection()->search(fn ($asset): bool => $asset->asset_ID === $detailAssetId);
            $assets->setCollection($assets->getCollection()->whereStrict('asset_ID', $detailAssetId)->values());
            abort_if($isMaintenanceOverview || $position === false, 404);
            $assetRowNumber = $assets->firstItem() + $position;
        }

        if ($complaintOptionsOnly) {
            abort_if($category === 'license', 404);
            $this->validateComplaintSelections(
                $assetIndexQuery, $category, $complaintSelections, $detailComplaintSelections, $filterHeavyMaintenance,
            );

            return response()->json($assetDetailsQuery->complaintOptions($detailAssetId));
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
        $largeDialogs = $isMaintenanceOverview ? collect() : $assetDetailsQuery
            ->assetsWithManyComplaints($assets, AssetDialogData::INLINE_DIALOG_COMPLAINT_LIMIT);
        // Papar ringkasan dahulu jika dialog besar belum menapis aduan tertentu.
        $deferComplaintOptions = $dialogRequest === self::INVENTORY_DIALOG
            && $request->header('X-Asset-Deferred-Options') === '1'
            && $category !== 'license'
            && $largeDialogs->containsStrict($detailAssetId)
            && ($complaintSelections[$detailAssetId] ?? 'all') === 'all'
            && ($detailComplaintSelections[$detailAssetId] ?? 'all') === 'all';
        $deferredDialogs = $largeDialogs->diff([
            ...array_keys($detailComplaintSelections), $detailAssetId, $editAssetId,
        ]);
        $statusOnlyAssets = $deferredDialogs->diff(array_keys(array_diff($complaintSelections, ['all'])));
        $costSelections = [];
        foreach ([$complaintSelections, $detailComplaintSelections] as $selections) {
            foreach (array_diff($selections, ['all']) as $assetId => $complaintId) {
                $costSelections[$assetId][] = $complaintId;
            }
        }
        $maintenanceRecordsByAsset = $assetDetailsQuery->maintenanceRecords(
            $assets, $costSelections, $statusOnlyAssets, editOptionsOnly: $editRecordsOnly || $deferComplaintOptions,
        );
        $statusRecordsByAsset = $assetDetailsQuery->maintenanceStatuses($statusOnlyAssets);

        // Data ringkas ini digunakan oleh borang kemaskini, bukan untuk butiran pengadu.
        $maintenanceRecordOptionsByAsset = $assetDialogData->maintenanceRecordOptions(
            $maintenanceRecordsByAsset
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

        $complaintOptionsByAsset = $deferComplaintOptions
            ? collect()
            : $assetDialogData->complaintOptions($maintenanceRecordsByAsset, $category);

        $assetAuditHistory = $assetDetailsQuery->maintenanceHistory(
            $assets,
            $isMaintenanceOverview ? [] : $detailComplaintSelections,
            $deferredDialogs->all(),
            $largeDialogs->all(),
        );

        $this->validateComplaintSelections(
            $assetIndexQuery, $category, $complaintSelections, $detailComplaintSelections, $filterHeavyMaintenance,
        );

        $assetDialogData->prepareAssets(
            $assets,
            $complaintSelections,
            $detailComplaintSelections,
            $maintenanceRecordsByAsset,
            $statusRecordsByAsset,
            $category,
            $assetDetailsQuery->assetIdsWithComplaints($assets),
        );

        $assetDialogData->keepSelectedMaintenanceOptions(
            $maintenanceRecordOptionsByAsset,
            $largeDialogs->diff($deferredDialogs),
            $detailComplaintSelections,
            $editAssetId,
        );

        if ($inventoryDialogOnly) {
            return response()->view('asset.inventory-dialog', compact(
                'assets', 'category', 'bolehUrus', 'statusFilter', 'search', 'listOptions',
                'disposalsByAsset', 'licenseRenewalHistoryByAsset', 'maintenanceRecordsByAsset',
                'maintenanceRecordOptionsByAsset', 'assetAuditHistory', 'complaintOptionsByAsset',
                'complaintSelections', 'detailComplaintSelections', 'largeDialogs', 'deferComplaintOptions',
                'editAssetId', 'assetRowNumber',
            ) + ['asset' => $assets->first()]);
        }

        $newAssetStatuses = self::NEW_ASSET_STATUSES;
        $assetStatuses = self::ASSET_STATUSES;
        $networkHardwareStatuses = self::NETWORK_HARDWARE_STATUSES;

        // Kiraan ini untuk pilihan tahun, bukan kad ringkasan.
        $jumlahAsetMengikutTahun = $isMaintenanceOverview
            ? []
            : $assetIndexQuery->yearlyCounts(AssetOperations::ASSET_CATEGORY_DATABASE_VALUES);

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
                'largeDialogs',
                'deferredDialogs',
                'hasComplaintSelection',
                'search',
                'staffRole',
                'bolehUrus',
                'category',
                'statusOptions',
                'statusFilter',
                'sortDirection',
                'sortBy',
                'sortHeaders',
                'tahunDipilih',
                'tahunPilihan',
                'jumlahAsetMengikutTahun',
                'pageSizes',
                'pageSize',
                'listOptions',
                'newAssetStatuses',
                'assetStatuses',
                'networkHardwareStatuses',
                'liveListRefresh'
            ),
            $assetIndexQuery->summary(AssetOperations::ASSET_CATEGORY_DATABASE_VALUES, $tahunDipilih),
            $liveListRefresh ? [] : $notificationPanelQuery->forStaff($staffId)
        ))->with('categories', array_diff_key(self::ASSET_CATEGORIES, ['maintenance' => true]))
            ->with('editAssetId', $editAssetId);

        return $liveListRefresh ? $view->fragments() : $view;
    }

    /** Gunakan semakan padanan aset dan aduan yang sama untuk dialog dan senarai kod aduan. */
    private function validateComplaintSelections(
        AssetIndexQuery $assetIndexQuery,
        string $category,
        array $complaintSelections,
        array $detailComplaintSelections,
        \Closure $filterHeavyMaintenance,
    ): void {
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
            'asset_category' => ['required', Rule::in(['Hardware_Accessories', ...array_keys(self::ASSET_CATEGORY_TYPES)])],
            'asset_type' => ['required_if:asset_category,Hardware_Accessories', 'nullable', 'string', 'max:50'],
            'brand' => ['required_if:asset_category,Hardware_Accessories', 'nullable', 'string', 'max:50'],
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
                'required_if:asset_category,Hardware_Accessories,server',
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
            'asset_ID.unique' => 'Tambah aset gagal kerana ID aset yang dimasukkan telahpun atau pernah wujud.',
            'amount_paid.required_if' => 'Masukkan amaun pembayaran untuk lesen ini.',
            'm_date.prohibited' => 'Penyelenggaraan perlu direkod melalui kod aduan.',
            'm_cost.prohibited' => 'Penyelenggaraan perlu direkod melalui kod aduan.',
        ]);

        $data['asset_status'] = $data['asset_category'] === 'network'
            ? $data['hardware_status']
            : ($data['asset_category'] === 'license' ? null : $data['asset_status']);
        $data['asset_type'] = self::ASSET_CATEGORY_TYPES[$data['asset_category']]
            ?? $data['asset_type'];
        if ($data['asset_category'] === 'Hardware_Accessories') {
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
    public function update(Request $request, string $assetId, AssetUpdateValidation $assetUpdateValidation)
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

        [$validator, $preserveAssetStatus] = $assetUpdateValidation->prepare(
            $request,
            $asset,
            $assetId,
            $hasComplaints,
            $needsInitialLicensePayment,
            self::ASSET_STATUSES,
            self::NEW_ASSET_STATUSES,
            self::ASSET_CATEGORY_TYPES,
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

        if ($data['asset_category'] === 'Hardware_Accessories') {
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

    /** Main merujuk kepada Hardware_Accessories. Guna semula ejaan jenis aset sedia ada supaya tidak berulang. */
    private function canonicalMainAssetType(string $assetType): string
    {
        $assetType = preg_replace('/\s+/u', ' ', trim($assetType)) ?? trim($assetType);

        $existingType = AssetVisibility::withoutDeleted(DB::table('asset'))->whereIn('asset_category', AssetOperations::ASSET_CATEGORY_DATABASE_VALUES['Hardware_Accessories'])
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

        $category = $category ?? $context['return_category'] ?? 'Hardware_Accessories';
        $search = trim($context['return_q'] ?? '');
        $page = (int) ($context['return_page'] ?? 1);

        $parameters = [];

        if ($category !== 'Hardware_Accessories') {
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
        $returnSortBy = $request->input('return_sort_by');
        if (is_string($returnSortBy) && isset(AssetIndexQuery::SORT_HEADERS[$category][$returnSortBy])) {
            $parameters['sort_by'] = $returnSortBy;
        }
        $returnPageSize = filter_var($request->input('return_per_page'), FILTER_VALIDATE_INT);
        if ($returnPageSize !== self::ASSET_LIST_PAGE_SIZES[0] && in_array($returnPageSize, self::ASSET_LIST_PAGE_SIZES, true)) {
            $parameters['per_page'] = $returnPageSize;
        }

        // Kekalkan penapis tahun selepas simpan atau padam. index() akan semak semula nilainya.
        $returnYear = $request->input('return_year');
        if (is_string($returnYear) && preg_match('/^\d{4}$/', $returnYear) === 1) {
            $parameters['year'] = $returnYear;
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
