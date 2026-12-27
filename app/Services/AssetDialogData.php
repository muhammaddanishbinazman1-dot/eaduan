<?php

// Sediakan pilihan aduan dan butiran untuk dialog Aset.

namespace App\Services;

use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class AssetDialogData
{
    public const COMPLAINT_PAGE_SIZE = 10;

    public function __construct(private AssetOperations $assetOperations) {}

    /** Cari halaman aduan yang dipilih dan kekalkan pilihannya ketika melihat halaman lain. */
    public function paginateComplaints(Collection $options, string $selected, int $requestedPage): array
    {
        $position = $options->search(fn ($record): bool => (string) $record->c_ID === $selected);
        $size = self::COMPLAINT_PAGE_SIZE;
        $page = $requestedPage > 0
            ? max(1, min($requestedPage, (int) ceil($options->count() / $size)))
            : ($position === false ? 1 : intdiv($position, $size) + 1);
        $pageOptions = $options->forPage($page, $size)->values();
        $paginator = new LengthAwarePaginator($pageOptions, $options->count(), $size, $page);

        if ($position !== false && ! $pageOptions->contains('c_ID', $selected)) {
            $pageOptions = $pageOptions->prepend($options->get($position));
        }

        return [$paginator, $pageOptions];
    }

    /** Sediakan pilihan rekod penyelenggaraan yang digunakan oleh borang kemas kini aset. */
    public function maintenanceRecordOptions(Collection $maintenanceRecordsByAsset): Collection
    {
        return $maintenanceRecordsByAsset->map(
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
    }

    /** Sediakan pilihan kod aduan bagi dialog aset. */
    public function complaintOptions(
        Collection $maintenanceRecordsByAsset,
        string $category
    ): Collection {
        return $maintenanceRecordsByAsset->map(
            fn ($records) => $records
                ->filter(
                    fn ($record) => $record->c_ID !== null
                        && ($category !== 'maintenance' || $record->m_type === 'berat')
                )
                ->unique('c_ID')
                ->sortByDesc('c_ID')
                ->values()
        );
    }

    public function prepareAssets(
        LengthAwarePaginator $assets,
        array $complaintSelections,
        array $detailComplaintSelections,
        Collection $maintenanceRecordsByAsset,
        Collection $statusRecordsByAsset,
        string $category,
        array $assetIdsWithComplaints,
    ): void {
        $assets->getCollection()->each(function ($asset) use (
            $complaintSelections,
            $detailComplaintSelections,
            $maintenanceRecordsByAsset,
            $statusRecordsByAsset,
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

            $this->prepareComplaintDetails(
                $asset,
                $detailComplaintSelections[$asset->asset_ID] ?? 'all',
                $matchingRecords,
                $category,
            );

            $this->prepareAssetListComplaint($asset, $selectedComplaintId, $matchingRecords, $category);
        });
    }

    /**
     * Bahagikan pilihan aduan dalam dialog dan pulihkan pilihan asal selepas ralat.
     *
     * @return array{0: array<string, LengthAwarePaginator>, 1: Collection, 2: Collection}
     */
    public function paginateComplaintOptions(
        Collection $complaintOptionsByAsset,
        Collection $maintenanceRecordOptionsByAsset,
        Collection $pagedDialogs,
        Collection $deferredDialogs,
        array $detailComplaintSelections,
        ?string $detailAssetId,
        ?string $editAssetId,
        array $validated
    ): array {
        $detailComplaintPages = [];

        foreach ($pagedDialogs->diff($deferredDialogs) as $assetId) {
            $options = $complaintOptionsByAsset->get($assetId, collect());
            $selected = $detailComplaintSelections[$assetId] ?? 'all';

            [$detailComplaintPages[$assetId], $pageOptions] = $this->paginateComplaints(
                $options,
                $selected,
                (string) $assetId === $detailAssetId
                    ? (int) ($validated['detail_page'] ?? 0)
                    : 0
            );

            $complaintOptionsByAsset->put($assetId, $pageOptions);

            if ((string) $assetId !== $editAssetId) {
                $editRecords = $maintenanceRecordOptionsByAsset->get($assetId, collect());
                $maintenanceRecordOptionsByAsset->put(
                    $assetId,
                    $editRecords->where('c_ID', $selected)->values()
                );
            }
        }

        return [
            $detailComplaintPages,
            $complaintOptionsByAsset,
            $maintenanceRecordOptionsByAsset,
        ];
    }

    /**
     * Sediakan kos, status dan tarikh untuk aduan yang dipilih pada baris senarai aset.
     *
     * @param  Collection<int, object>  $matchingRecords
     */
    public function prepareAssetListComplaint(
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

        $selectedRecords = $matchingRecords
            ->filter(
                fn ($record) => (string) $record->c_ID === $selectedComplaintId
                    && ($category !== 'maintenance' || $record->m_type === 'berat')
            );

        $hasEnteredMaintenanceCost = $selectedRecords->contains(
            fn ($record) => $record->m_cost !== null
        );

        $asset->maintenance_cost = $hasEnteredMaintenanceCost
            ? $selectedRecords->sum('m_cost')
            : null;

        $asset->maintenance_complaint_id = (int) $selectedComplaintId;

        $selectedMaintenanceRecord = $selectedRecords
            ->sortByDesc('m_ID')
            ->first();

        $asset->selected_complaint_status =
            $selectedMaintenanceRecord?->m_status ?? 'Baru';

        $asset->staff_review = $selectedMaintenanceRecord?->staff_review;
        $asset->staff_review_by = $selectedMaintenanceRecord?->staff_review_by;
        $asset->staff_review_author =
            $selectedMaintenanceRecord?->staff_review_author;
        $asset->selected_complaint_title =
            $selectedMaintenanceRecord?->c_title;
        $asset->selected_complaint_reporter =
            $selectedMaintenanceRecord?->complaint_reporter;
        $asset->selected_complaint_department =
            $selectedMaintenanceRecord?->complaint_department;
        $asset->selected_complaint_position =
            $selectedMaintenanceRecord?->complaint_position;
        $asset->selected_complaint_damage_date =
            $selectedMaintenanceRecord?->complaint_damage_date;
        $asset->selected_complaint_description =
            $selectedMaintenanceRecord?->complaint_description;
        $asset->selected_complaint_date =
            $selectedMaintenanceRecord?->complaint_date;
        $asset->selected_previous_m_total =
            $selectedMaintenanceRecord?->displayed_previous_m_total;
        $asset->selected_estimated_m_cost =
            $selectedMaintenanceRecord?->estimated_m_cost;

        $selectedMaintenanceStatus =
            $selectedMaintenanceRecord->m_status ?? 'Baru';

        if (! in_array($category, ['network', 'server'], true)) {
            $asset->display_status =
                $this->assetOperations->statusFromSingleComplaint(
                    $selectedMaintenanceStatus
                );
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

    /**
     * Sediakan paparan dialog aset berdasarkan aduan yang dipilih dalam dialog.
     *
     * @param  Collection<int, object>  $matchingRecords
     */
    public function prepareComplaintDetails(
        object $asset,
        string $detailComplaintId,
        Collection $matchingRecords,
        string $category,
    ): void {
        $asset->detail_display_status = $asset->display_status;
        $asset->detail_complaint_filter = $detailComplaintId;
        $asset->detail_maintenance_cost = $asset->asset_m_grandtotal;
        $asset->detail_selected_complaint_status = null;
        $asset->detail_selected_complaint_title = null;
        $asset->detail_selected_complaint_reporter = null;
        $asset->detail_selected_complaint_department = null;
        $asset->detail_selected_complaint_position = null;
        $asset->detail_selected_complaint_damage_date = null;
        $asset->detail_selected_complaint_description = null;
        $asset->detail_selected_complaint_date = null;
        $asset->detail_selected_previous_m_total = null;
        $asset->detail_selected_estimated_m_cost = null;
        $asset->detail_maintenance_date = null;
        $asset->detail_scheduled_date = null;

        if ($detailComplaintId !== 'all') {
            $detailRecords = $matchingRecords
                ->filter(fn ($record) => (string) $record->c_ID === $detailComplaintId
                    && ($category !== 'maintenance' || $record->m_type === 'berat'));
            $detailMaintenanceRecord = $detailRecords
                ->sortByDesc('m_ID')
                ->first();
            $hasEnteredDetailMaintenanceCost = $detailRecords->contains(
                fn ($record) => $record->m_cost !== null
            );

            $asset->detail_maintenance_cost = $hasEnteredDetailMaintenanceCost
                ? $detailRecords->sum('m_cost')
                : null;
            $asset->detail_selected_complaint_status = $detailMaintenanceRecord?->m_status ?? 'Baru';
            $asset->detail_selected_complaint_title = $detailMaintenanceRecord?->c_title;
            $asset->detail_selected_complaint_reporter = $detailMaintenanceRecord?->complaint_reporter;
            $asset->detail_selected_complaint_department = $detailMaintenanceRecord?->complaint_department;
            $asset->detail_selected_complaint_position = $detailMaintenanceRecord?->complaint_position;
            $asset->detail_selected_complaint_damage_date = $detailMaintenanceRecord?->complaint_damage_date;
            $asset->detail_selected_complaint_description = $detailMaintenanceRecord?->complaint_description;
            $asset->detail_selected_complaint_date = $detailMaintenanceRecord?->complaint_date;
            $asset->detail_selected_previous_m_total = $detailMaintenanceRecord?->displayed_previous_m_total;
            $asset->detail_selected_estimated_m_cost = $detailMaintenanceRecord?->estimated_m_cost;
            $asset->detail_maintenance_date = $detailRecords
                ->filter(fn ($record) => $record->m_date !== null)
                ->sortByDesc('m_ID')
                ->first()?->m_date;
            $asset->detail_scheduled_date = $detailRecords
                ->filter(fn ($record) => $record->scheduled_date !== null)
                ->sortByDesc('m_ID')
                ->first()?->scheduled_date;
            if (! in_array($category, ['network', 'server'], true)) {
                $asset->detail_display_status = $this->assetOperations->statusFromSingleComplaint(
                    $asset->detail_selected_complaint_status
                );
            }
        }
    }
}
