@php
    $assetDetailsDialogId = 'asset-details-'.bin2hex($asset->asset_ID);
    $isLicenseAsset = $category === 'license';
    $hasSelectedComplaint = ! $isLicenseAsset && $asset->detail_complaint_filter !== 'all';
    $isGeneralDisposalView = ! $isLicenseAsset && ! $hasSelectedComplaint && $asset->complaint_filter === 'all';
    $canViewDisposal = $isGeneralDisposalView && $asset->asset_status === 'Dilupuskan';
    // Tetapkan panel sebelum dialog dibuka supaya paparan awal terus betul.
    $requestedDetailPage = request()->query('open_asset') === $asset->asset_ID ? request()->query('detail_tab') : null;
    $showDisposalOnLoad = $canViewDisposal && $requestedDetailPage === 'disposal';
    $selectedDetailPage = match (true) {
        $showDisposalOnLoad => 'disposal',
        $hasSelectedComplaint && $requestedDetailPage !== 'asset' => 'complaint',
        default => 'asset',
    };
    $disposal = $disposalsByAsset->get($asset->asset_ID);
    $renewalHistoryForAsset = $licenseRenewalHistoryByAsset
        ->get($asset->asset_ID, collect());
    $maintenanceRecordsForDetails = $maintenanceRecordsByAsset
        ->get($asset->asset_ID, collect());
    $maintenanceReviewsForDetails = $maintenanceRecordsForDetails
        ->filter(fn ($record) => $record->staff_review !== null && $record->staff_review !== '')
        ->values();
    $historyForAsset = $assetAuditHistory->get($asset->asset_ID, collect());

    if ($hasSelectedComplaint) {
        $maintenanceRecordsForDetails = $maintenanceRecordsForDetails
            ->where('c_ID', (int) $asset->detail_complaint_filter)
            ->values();
        $maintenanceReviewsForDetails = $maintenanceReviewsForDetails
            ->where('c_ID', (int) $asset->detail_complaint_filter)
            ->values();
        $historyForAsset = $historyForAsset
            ->where('c_ID', (int) $asset->detail_complaint_filter)
            ->values();
    }
@endphp
@include('asset.details-dialog')
