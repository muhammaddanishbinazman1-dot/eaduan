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
