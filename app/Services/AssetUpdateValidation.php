<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator as AssetUpdateValidator;

class AssetUpdateValidation
{
    public function __construct(private AssetOperations $assetOperations) {}

    /**
     * Bina peraturan borang mengikut kategori, status dan keadaan rekod aset.
     *
     * @param  list<string>  $assetStatuses
     * @param  list<string>  $newAssetStatuses
     * @param  array<string, string>  $assetCategoryTypes
     * @return array{0: AssetUpdateValidator, 1: bool}
     */
    public function prepare(
        Request $request,
        object $asset,
        string $assetId,
        bool $hasComplaints,
        bool $needsInitialLicensePayment,
        array $assetStatuses,
        array $newAssetStatuses,
        array $assetCategoryTypes,
    ): array {
        $allowedUpdateStatuses = $hasComplaints
            ? [...$assetStatuses, 'Dilupuskan']
            : [...$newAssetStatuses, 'Dilupuskan'];

        if (in_array($asset->asset_status, $assetStatuses, true)) {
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
            'asset_category' => ['required', Rule::in(['Hardware_Accessories', ...array_keys($assetCategoryTypes)])],
            'asset_type' => ['required_if:asset_category,Hardware_Accessories', 'nullable', 'string', 'max:50'],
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
                'required_if:asset_category,Hardware_Accessories,server',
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
}
