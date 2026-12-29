<?php

namespace Tests\Feature;

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class ComplaintStatusUpdateTest extends TestCase
{
    public function test_maintenance_update_does_not_rewrite_unchanged_asset_status(): void
    {
        $this->createStatusTables();
        $this->createAssetWithMaintenanceRecords([
            ['c_ID' => 1, 'm_status' => 'Dalam Proses Penyelenggaraan'],
            ['c_ID' => 2, 'm_status' => 'Baru'],
        ], 'Bermasalah');

        $assetUpdates = 0;
        DB::listen(function (QueryExecuted $query) use (&$assetUpdates): void {
            if (preg_match('/^update ["`]?asset["`]? set/i', $query->sql)) {
                $assetUpdates++;
            }
        });

        $this->updateComplaintStatus(1, 'Dalam Proses Gantian')->assertSessionHasNoErrors();

        $this->assertSame(0, $assetUpdates);
        $this->assertDatabaseHas('maintenance', ['c_ID' => 1, 'm_status' => 'Dalam Proses Gantian']);
        $this->assertDatabaseHas('asset', ['asset_ID' => 'ICT-2001', 'asset_status' => 'Bermasalah']);
    }

    public function test_status_update_endpoint_is_owned_by_the_asset_section(): void
    {
        $this->assertFalse(Route::has('complaint.status.update'));
        $this->assertTrue(Route::has('asset.complaint.status.update'));

        $this->createStatusTables();
        $this->createAssetWithMaintenanceRecords([
            ['c_ID' => 1, 'm_status' => 'Baru'],
        ], 'Bermasalah');

        $response = $this->withSession([
            'Staff_ID' => 1,
            'last_activity' => time(),
        ])->from(route('asset.index'))->post(
            route('asset.complaint.status.update', ['ICT-2001', 1]),
            ['m_status' => 'Dalam Proses Penyelenggaraan']
        );

        $response->assertRedirect(route('asset.index'));
        $this->assertDatabaseHas('maintenance', [
            'c_ID' => 1,
            'm_status' => 'Dalam Proses Penyelenggaraan',
        ]);
    }

    public function test_status_update_is_scoped_to_the_selected_asset_complaint(): void
    {
        $this->createStatusTables();
        $this->createAssetWithMaintenanceRecords([
            ['c_ID' => 1, 'm_status' => 'Baru'],
        ], 'Bermasalah');

        $response = $this->withSession([
            'Staff_ID' => 1,
            'last_activity' => time(),
        ])->post(
            route('asset.complaint.status.update', ['ICT-OTHER', 1]),
            ['m_status' => 'Dalam Proses Penyelenggaraan']
        );

        $response->assertNotFound();
        $this->assertDatabaseHas('maintenance', [
            'c_ID' => 1,
            'm_status' => 'Baru',
        ]);
    }

    public function test_only_asset_managers_can_update_complaint_status(): void
    {
        $this->createStatusTables();
        $this->createAssetWithMaintenanceRecords([
            ['c_ID' => 1, 'm_status' => 'Baru'],
        ], 'Bermasalah');
        DB::table('staff')
            ->where('Staff_ID', 1)
            ->update(['Staff_Role' => 'Staf']);

        $response = $this->withSession([
            'Staff_ID' => 1,
            'last_activity' => time(),
        ])->post(
            route('asset.complaint.status.update', ['ICT-2001', 1]),
            ['m_status' => 'Dalam Proses Penyelenggaraan']
        );

        $response->assertForbidden();
        $this->assertDatabaseHas('maintenance', [
            'c_ID' => 1,
            'm_status' => 'Baru',
        ]);
    }

    public function test_asset_status_follows_the_latest_open_complaint_then_completion(): void
    {
        $this->createStatusTables();
        $this->createAssetWithMaintenanceRecords([
            [
                'c_ID' => 1,
                'm_status' => 'Dalam Proses Penyelenggaraan',
                'm_date' => '2026-10-12',
                'm_cost' => '67.00',
            ],
            [
                'c_ID' => 2,
                'm_status' => 'Dalam Proses Penyelenggaraan',
                'm_date' => '2026-10-13',
                'm_cost' => '0.00',
            ],
        ], 'Bermasalah');

        $firstResponse = $this->updateComplaintStatus(1, 'Selesai', [
            'm_date' => '2026-10-12',
        ]);

        $firstResponse->assertRedirect(route('complaint.index'));
        $this->assertDatabaseHas('maintenance', [
            'c_ID' => 1,
            'm_status' => 'Selesai',
            'm_type' => 'berat',
            'm_date' => '2026-10-12',
            'm_cost' => '67.00',
        ]);
        $this->assertDatabaseHas('asset', [
            'asset_ID' => 'ICT-2001',
            'asset_status' => 'Dalam Penyelenggaraan',
        ]);

        $secondResponse = $this->updateComplaintStatus(2, 'Selesai', [
            'm_date' => '2026-10-13',
        ]);

        $secondResponse->assertRedirect(route('complaint.index'));
        $this->assertDatabaseHas('maintenance', [
            'c_ID' => 2,
            'm_status' => 'Selesai',
            'm_type' => 'ringan',
            'm_date' => '2026-10-13',
            'm_cost' => '0.00',
        ]);
        $this->assertDatabaseHas('asset', [
            'asset_ID' => 'ICT-2001',
            'asset_status' => 'Baik',
        ]);
    }

    public function test_mixed_completed_and_new_complaints_keep_asset_problematic(): void
    {
        $this->createStatusTables();
        $this->createAssetWithMaintenanceRecords([
            ['c_ID' => 1, 'm_status' => 'Dalam Proses Penyelenggaraan'],
            ['c_ID' => 2, 'm_status' => 'Baru'],
        ], 'Dalam Penyelenggaraan');

        $response = $this->updateComplaintStatus(1, 'Selesai', [
            'm_date' => '2026-10-12',
        ]);

        $response->assertRedirect(route('complaint.index'));
        $this->assertDatabaseHas('maintenance', [
            'c_ID' => 1,
            'm_status' => 'Selesai',
        ]);
        $this->assertDatabaseHas('maintenance', [
            'c_ID' => 2,
            'm_status' => 'Baru',
        ]);
        $this->assertDatabaseHas('asset', [
            'asset_ID' => 'ICT-2001',
            'asset_status' => 'Bermasalah',
        ]);
    }

    public function test_asset_status_follows_latest_open_complaint_when_another_is_completed(): void
    {
        $this->createStatusTables();
        $this->createAssetWithMaintenanceRecords([
            ['c_ID' => 1, 'm_status' => 'Dalam Proses Penyelenggaraan'],
            ['c_ID' => 2, 'm_status' => 'Dalam Proses Gantian'],
        ], 'Dalam Gantian');

        $response = $this->updateComplaintStatus(1, 'Selesai', [
            'm_date' => '2026-10-12',
        ]);

        $response->assertRedirect(route('complaint.index'));
        $this->assertDatabaseHas('maintenance', [
            'c_ID' => 1,
            'm_status' => 'Selesai',
        ]);
        $this->assertDatabaseHas('maintenance', [
            'c_ID' => 2,
            'm_status' => 'Dalam Proses Gantian',
        ]);
        $this->assertDatabaseHas('asset', [
            'asset_ID' => 'ICT-2001',
            'asset_status' => 'Dalam Gantian',
        ]);
    }

    public function test_asset_status_is_problematic_when_two_complaints_are_open(): void
    {
        $this->createStatusTables();
        $this->createAssetWithMaintenanceRecords([
            ['c_ID' => 2, 'm_status' => 'Dalam Proses Penyelenggaraan'],
            ['c_ID' => 1, 'm_status' => 'Dalam Proses Penyelenggaraan'],
        ], 'Dalam Penyelenggaraan');

        $response = $this->updateComplaintStatus(2, 'Dalam Proses Gantian');

        $response->assertRedirect(route('complaint.index'));
        $this->assertDatabaseHas('maintenance', [
            'c_ID' => 2,
            'm_status' => 'Dalam Proses Gantian',
        ]);
        $this->assertDatabaseHas('maintenance', [
            'c_ID' => 1,
            'm_status' => 'Dalam Proses Penyelenggaraan',
        ]);
        $this->assertDatabaseHas('asset', [
            'asset_ID' => 'ICT-2001',
            'asset_status' => 'Bermasalah',
        ]);
    }

    #[TestWith(['Hardware_Accessories'])]
    #[TestWith(['network'])]
    #[TestWith(['server'])]
    public function test_two_open_complaints_and_completion_sync_general_status(string $category): void
    {
        $this->createStatusTables();
        $this->createAssetWithMaintenanceRecords([
            ['c_ID' => 1, 'm_status' => 'Baru'],
            ['c_ID' => 2, 'm_status' => 'Dalam Proses Gantian'],
        ], 'Dalam Gantian');
        DB::table('asset')->where('asset_ID', 'ICT-2001')->update(['asset_category' => $category]);

        if ($category === 'network') {
            DB::table('network')->insert(['asset_ID' => 'ICT-2001', 'hardware_status' => 'Dalam Gantian']);
        } elseif ($category === 'server') {
            DB::table('servers')->insert(['asset_ID' => 'ICT-2001', 'server_status' => 'Dalam Gantian']);
        }

        $this->updateComplaintStatus(1, 'Dalam Proses Penyelenggaraan')->assertRedirect(route('complaint.index'));
        $this->assertDatabaseHas('asset', ['asset_ID' => 'ICT-2001', 'asset_status' => 'Bermasalah']);
        $this->assertDatabaseHas('maintenance', ['c_ID' => 1, 'm_status' => 'Dalam Proses Penyelenggaraan']);
        $this->assertDatabaseHas('maintenance', ['c_ID' => 2, 'm_status' => 'Dalam Proses Gantian']);

        if ($category === 'network') {
            $this->assertDatabaseHas('network', ['asset_ID' => 'ICT-2001', 'hardware_status' => 'Bermasalah']);
        } elseif ($category === 'server') {
            $this->assertDatabaseHas('servers', ['asset_ID' => 'ICT-2001', 'server_status' => 'Bermasalah']);
        }

        $this->updateComplaintStatus(2, 'Selesai', ['m_date' => '2026-10-13'])->assertRedirect(route('complaint.index'));
        $this->assertDatabaseHas('asset', ['asset_ID' => 'ICT-2001', 'asset_status' => 'Dalam Penyelenggaraan']);

        if ($category === 'network') {
            $this->assertDatabaseHas('network', ['asset_ID' => 'ICT-2001', 'hardware_status' => 'Dalam Penyelenggaraan']);
        } elseif ($category === 'server') {
            $this->assertDatabaseHas('servers', ['asset_ID' => 'ICT-2001', 'server_status' => 'Dalam Penyelenggaraan']);
        }

        $this->updateComplaintStatus(1, 'Selesai', ['m_date' => '2026-10-14'])->assertRedirect(route('complaint.index'));
        $this->assertDatabaseHas('asset', ['asset_ID' => 'ICT-2001', 'asset_status' => 'Baik']);

        if ($category === 'network') {
            $this->assertDatabaseHas('network', ['asset_ID' => 'ICT-2001', 'hardware_status' => 'Baik']);
        } elseif ($category === 'server') {
            $this->assertDatabaseHas('servers', ['asset_ID' => 'ICT-2001', 'server_status' => 'Baik']);
        }
    }

    public function test_latest_completed_complaint_does_not_set_asset_to_good_while_older_complaint_is_open(): void
    {
        $this->createStatusTables();
        $this->createAssetWithMaintenanceRecords([
            ['c_ID' => 1, 'm_status' => 'Dalam Proses Penyelenggaraan'],
            ['c_ID' => 2, 'm_status' => 'Dalam Proses Penyelenggaraan'],
        ], 'Dalam Penyelenggaraan');

        $response = $this->updateComplaintStatus(2, 'Selesai', [
            'm_date' => '2026-10-13',
        ]);

        $response->assertRedirect(route('complaint.index'));
        $this->assertDatabaseHas('maintenance', [
            'c_ID' => 2,
            'm_status' => 'Selesai',
            'm_date' => '2026-10-13',
        ]);
        $this->assertDatabaseHas('maintenance', [
            'c_ID' => 1,
            'm_status' => 'Dalam Proses Penyelenggaraan',
        ]);
        $this->assertDatabaseHas('asset', [
            'asset_ID' => 'ICT-2001',
            'asset_status' => 'Dalam Penyelenggaraan',
        ]);
    }

    public function test_asset_status_follows_latest_replacement_complaint_after_older_completion(): void
    {
        $this->createStatusTables();
        $this->createAssetWithMaintenanceRecords([
            ['c_ID' => 1, 'm_status' => 'Dalam Proses Penyelenggaraan'],
            ['c_ID' => 2, 'm_status' => 'Dalam Proses Gantian'],
        ], 'Bermasalah');

        $response = $this->updateComplaintStatus(1, 'Selesai', [
            'm_date' => '2026-10-12',
        ]);

        $response->assertRedirect(route('complaint.index'));
        $this->assertDatabaseHas('maintenance', [
            'c_ID' => 1,
            'm_status' => 'Selesai',
        ]);
        $this->assertDatabaseHas('maintenance', [
            'c_ID' => 2,
            'm_status' => 'Dalam Proses Gantian',
        ]);
        $this->assertDatabaseHas('asset', [
            'asset_ID' => 'ICT-2001',
            'asset_status' => 'Dalam Gantian',
        ]);
    }

    public function test_server_status_follows_complaint_status_changes(): void
    {
        $this->createStatusTables();
        $this->createAssetWithMaintenanceRecords([
            ['c_ID' => 1, 'm_status' => 'Baru'],
        ], 'Bermasalah');
        DB::table('asset')
            ->where('asset_ID', 'ICT-2001')
            ->update(['asset_category' => 'server']);
        DB::table('servers')->insert([
            'asset_ID' => 'ICT-2001',
            'server_status' => 'Bermasalah',
        ]);

        $progressResponse = $this->updateComplaintStatus(
            1,
            'Dalam Proses Penyelenggaraan'
        );
        $completionResponse = $this->updateComplaintStatus(1, 'Selesai', [
            'm_date' => '2026-10-12',
        ]);

        $progressResponse->assertRedirect(route('complaint.index'));
        $completionResponse->assertRedirect(route('complaint.index'));
        $this->assertDatabaseHas('asset', [
            'asset_ID' => 'ICT-2001',
            'asset_status' => 'Baik',
        ]);
        $this->assertDatabaseHas('servers', [
            'asset_ID' => 'ICT-2001',
            'server_status' => 'Baik',
        ]);
    }

    public function test_two_replacement_complaints_keep_the_asset_problematic(): void
    {
        $this->createStatusTables();
        $this->createAssetWithMaintenanceRecords([
            ['c_ID' => 1, 'm_status' => 'Dalam Proses Penyelenggaraan'],
            ['c_ID' => 2, 'm_status' => 'Dalam Proses Gantian'],
        ], 'Bermasalah');

        $response = $this->updateComplaintStatus(1, 'Dalam Proses Gantian');

        $response->assertRedirect(route('complaint.index'));
        $this->assertDatabaseHas('maintenance', [
            'c_ID' => 1,
            'm_status' => 'Dalam Proses Gantian',
        ]);
        $this->assertDatabaseHas('asset', [
            'asset_ID' => 'ICT-2001',
            'asset_status' => 'Bermasalah',
        ]);
    }

    public function test_complaint_updates_do_not_change_disposed_asset_status(): void
    {
        $this->createStatusTables();
        $this->createAssetWithMaintenanceRecords([
            ['c_ID' => 1, 'm_status' => 'Dalam Proses Penyelenggaraan'],
        ], 'Dilupuskan');

        $response = $this->updateComplaintStatus(1, 'Selesai', [
            'm_date' => '2026-10-12',
        ]);

        $response->assertRedirect(route('complaint.index'));
        $this->assertDatabaseHas('maintenance', [
            'c_ID' => 1,
            'm_status' => 'Selesai',
        ]);
        $this->assertDatabaseHas('asset', [
            'asset_ID' => 'ICT-2001',
            'asset_status' => 'Dilupuskan',
        ]);
    }

    public function test_scheduling_a_new_complaint_saves_schedule_and_audit_history(): void
    {
        $this->createStatusTables();
        $this->createAssetWithMaintenanceRecords([
            ['c_ID' => 1, 'm_status' => 'Baru'],
        ], 'Bermasalah');
        $this->travelTo('2026-10-11 12:00:00');

        $response = $this->updateComplaintStatus(1, 'Akan dijadualkan', [
            'scheduled_date' => '2026-10-15',
        ]);

        $response->assertRedirect(route('complaint.index'));
        $this->assertDatabaseHas('maintenance', [
            'c_ID' => 1,
            'm_status' => 'Akan dijadualkan',
            'm_date' => null,
        ]);
        $this->assertDatabaseHas('maintenance_status_history', [
            'maintenance_id' => 1,
            'status_from' => 'Baru',
            'status_to' => 'Akan dijadualkan',
            'scheduled_date_from' => null,
            'scheduled_date_to' => '2026-10-15',
            'Staff_ID' => 1,
            'changed_at' => '2026-10-11 12:00:00',
        ]);
        $this->assertDatabaseHas('asset', [
            'asset_ID' => 'ICT-2001',
            'asset_status' => 'Bermasalah',
        ]);

        $rescheduleResponse = $this->updateComplaintStatus(1, 'Akan dijadualkan', [
            'scheduled_date' => '2026-10-20',
        ]);

        $rescheduleResponse->assertRedirect(route('complaint.index'));
        $this->assertDatabaseHas('maintenance_status_history', [
            'maintenance_id' => 1,
            'status_from' => 'Akan dijadualkan',
            'status_to' => 'Akan dijadualkan',
            'scheduled_date_from' => '2026-10-15',
            'scheduled_date_to' => '2026-10-20',
            'Staff_ID' => 1,
        ]);
        $this->assertDatabaseHas('maintenance', [
            'c_ID' => 1,
            'm_status' => 'Akan dijadualkan',
        ]);
    }

    public function test_maintenance_keeps_first_staff_while_history_records_each_staff_who_changes_status(): void
    {
        $this->createStatusTables();
        $this->createAssetWithMaintenanceRecords([
            ['c_ID' => 1, 'm_status' => 'Baru'],
        ], 'Bermasalah');
        DB::table('staff')->insert([
            'Staff_ID' => 2,
            'Staff_Position' => 'Juruteknik Komputer',
            'Staff_Role' => 'Pentadbir',
            'Staff_Status' => 'Aktif',
        ]);

        $firstUpdate = $this->updateComplaintStatus(1, 'Akan dijadualkan', [
            'scheduled_date' => '2026-10-15',
        ], 1);
        $sameUpdateByAnotherStaff = $this->updateComplaintStatus(1, 'Akan dijadualkan', [
            'scheduled_date' => '2026-10-15',
        ], 2);

        $firstUpdate->assertRedirect(route('complaint.index'));
        $sameUpdateByAnotherStaff->assertRedirect(route('complaint.index'));
        $sameUpdateByAnotherStaff->assertSessionHas(
            'status_error',
            'Tiada perubahan, pastikan status yang ingin ditukar lain dari sebelum ini.'
        );

        $statusChangeByAnotherStaff = $this->updateComplaintStatus(
            1,
            'Dalam Proses Penyelenggaraan',
            [],
            2
        );

        $statusChangeByAnotherStaff->assertRedirect(route('complaint.index'));
        $this->assertDatabaseHas('maintenance', [
            'c_ID' => 1,
            'Staff_ID' => 1,
            'm_status' => 'Dalam Proses Penyelenggaraan',
        ]);
        $this->assertDatabaseHas('asset', [
            'asset_ID' => 'ICT-2001',
            'asset_status' => 'Dalam Penyelenggaraan',
        ]);
        $this->assertDatabaseHas('maintenance_status_history', [
            'maintenance_id' => 1,
            'status_from' => 'Akan dijadualkan',
            'status_to' => 'Dalam Proses Penyelenggaraan',
            'scheduled_date_to' => '2026-10-15',
            'Staff_ID' => 2,
        ]);
        $this->assertDatabaseCount('maintenance_status_history', 2);
    }

    public function test_scheduling_without_a_date_is_rejected_without_changing_records(): void
    {
        $this->createStatusTables();
        $this->createAssetWithMaintenanceRecords([
            ['c_ID' => 1, 'm_status' => 'Baru'],
        ], 'Bermasalah');

        $response = $this->updateComplaintStatus(1, 'Akan dijadualkan');

        $response->assertRedirect(route('complaint.index'));
        $response->assertSessionHasErrors(['scheduled_date']);
        $this->assertDatabaseHas('maintenance', [
            'c_ID' => 1,
            'm_status' => 'Baru',
        ]);
        $this->assertDatabaseCount('maintenance_status_history', 0);
    }

    public function test_new_complaint_cannot_skip_directly_to_completed(): void
    {
        $this->createStatusTables();
        $this->createAssetWithMaintenanceRecords([
            ['c_ID' => 1, 'm_status' => 'Baru'],
        ], 'Bermasalah');

        $response = $this->updateComplaintStatus(1, 'Selesai', [
            'm_date' => '2026-10-12',
        ]);

        $response->assertRedirect(route('complaint.index'));
        $response->assertSessionHas(
            'status_error',
            'Perubahan status ini tidak dibenarkan. Sila ikut langkah status yang betul.'
        );
        $this->assertDatabaseHas('maintenance', [
            'c_ID' => 1,
            'm_status' => 'Baru',
        ]);
        $this->assertDatabaseHas('asset', [
            'asset_ID' => 'ICT-2001',
            'asset_status' => 'Bermasalah',
        ]);
        $this->assertDatabaseCount('maintenance_status_history', 0);
    }

    public function test_complaint_status_update_rejects_disposal_status_from_the_complaint_list(): void
    {
        $this->createStatusTables();
        $this->createAssetWithMaintenanceRecords([
            ['c_ID' => 1, 'm_status' => 'Baru'],
        ], 'Bermasalah');

        $response = $this->updateComplaintStatus(1, 'Dilupuskan');

        $response->assertRedirect(route('complaint.index'));
        $response->assertSessionHasErrors('m_status');
        $this->assertDatabaseHas('maintenance', [
            'c_ID' => 1,
            'm_status' => 'Baru',
        ]);
        $this->assertDatabaseHas('asset', [
            'asset_ID' => 'ICT-2001',
            'asset_status' => 'Bermasalah',
        ]);
    }

    public function test_latest_completed_record_is_used_when_syncing_asset_status(): void
    {
        $this->createStatusTables();
        $this->createAssetWithMaintenanceRecords([
            ['c_ID' => 1, 'm_status' => 'Baru'],
            ['c_ID' => 1, 'm_status' => 'Selesai'],
            [
                'c_ID' => 2,
                'm_status' => 'Dalam Proses Penyelenggaraan',
                'm_date' => '2026-10-12',
                'm_cost' => '10.00',
            ],
        ], 'Bermasalah');

        $response = $this->updateComplaintStatus(2, 'Selesai', [
            'm_date' => '2026-10-13',
        ]);

        $response->assertRedirect(route('complaint.index'));
        $this->assertDatabaseHas('maintenance', [
            'c_ID' => 2,
            'm_status' => 'Selesai',
        ]);
        $this->assertDatabaseHas('asset', [
            'asset_ID' => 'ICT-2001',
            'asset_status' => 'Baik',
        ]);
    }

    public function test_completing_a_complaint_saves_completion_date_and_keeps_existing_cost(): void
    {
        $this->createStatusTables();
        $this->createAssetWithMaintenanceRecords([
            [
                'c_ID' => 1,
                'm_status' => 'Dalam Proses Penyelenggaraan',
                'm_date' => '2026-10-05',
                'm_cost' => '50.00',
            ],
        ], 'Dalam Penyelenggaraan');

        $response = $this->updateComplaintStatus(1, 'Selesai', [
            'm_date' => '2026-10-12',
            'm_cost' => '999.00',
        ]);

        $response->assertRedirect(route('complaint.index'));
        $this->assertDatabaseHas('maintenance', [
            'c_ID' => 1,
            'm_status' => 'Selesai',
            'm_date' => '2026-10-12',
            'm_cost' => '50.00',
        ]);
        $this->assertDatabaseHas('asset', [
            'asset_ID' => 'ICT-2001',
            'asset_status' => 'Baik',
        ]);
        $this->assertDatabaseCount('maintenance_status_history', 1);
    }

    public function test_costed_replacement_is_heavy_and_stays_heavy_when_completed(): void
    {
        $this->createStatusTables();
        $this->createAssetWithMaintenanceRecords([
            [
                'c_ID' => 1,
                'm_status' => 'Dalam Proses Penyelenggaraan',
                'm_cost' => '50.00',
            ],
        ]);

        $replacementResponse = $this->updateComplaintStatus(1, 'Dalam Proses Gantian');

        $replacementResponse->assertRedirect(route('complaint.index'));
        $this->assertDatabaseHas('maintenance', [
            'c_ID' => 1,
            'm_status' => 'Dalam Proses Gantian',
            'm_type' => 'berat',
        ]);

        $completionResponse = $this->updateComplaintStatus(1, 'Selesai', [
            'm_date' => '2026-10-12',
        ]);

        $completionResponse->assertRedirect(route('complaint.index'));
        $this->assertDatabaseHas('maintenance', [
            'c_ID' => 1,
            'm_status' => 'Selesai',
            'm_type' => 'berat',
        ]);
        $this->assertDatabaseHas('asset', [
            'asset_ID' => 'ICT-2001',
            'asset_status' => 'Baik',
        ]);
    }

    public function test_zero_cost_replacement_is_classified_as_ringan(): void
    {
        $this->createStatusTables();
        $this->createAssetWithMaintenanceRecords([
            [
                'c_ID' => 1,
                'm_status' => 'Dalam Proses Penyelenggaraan',
                'm_cost' => '0.00',
            ],
        ]);

        $response = $this->updateComplaintStatus(1, 'Dalam Proses Gantian');

        $response->assertRedirect(route('complaint.index'));
        $this->assertDatabaseHas('maintenance', [
            'c_ID' => 1,
            'm_status' => 'Dalam Proses Gantian',
            'm_type' => 'ringan',
        ]);
    }

    #[TestWith(['m_cost', null])]
    #[TestWith(['estimated_m_cost', null])]
    #[TestWith(['staff_review', null])]
    #[TestWith(['staff_review', '   '])]
    public function test_complaint_cannot_be_completed_when_required_maintenance_details_are_missing(
        string $missingField,
        ?string $missingValue
    ): void {
        $this->createStatusTables();
        $this->createAssetWithMaintenanceRecords([
            [
                'c_ID' => 1,
                'm_status' => 'Dalam Proses Penyelenggaraan',
                $missingField => $missingValue,
            ],
        ], 'Dalam Penyelenggaraan');

        $response = $this->updateComplaintStatus(1, 'Selesai', [
            'm_date' => '2026-10-12',
        ]);

        $response->assertRedirect(route('complaint.index'));
        $response->assertSessionHas(
            'status_error',
            'Gagal, sila lengkapkan kos, anggaran kos dan ulasan staf di bahagian aset sebelum menandakan aduan selesai.'
        );
        $this->assertDatabaseHas('maintenance', [
            'c_ID' => 1,
            'm_status' => 'Dalam Proses Penyelenggaraan',
            'm_date' => null,
        ]);
        $this->assertDatabaseHas('asset', [
            'asset_ID' => 'ICT-2001',
            'asset_status' => 'Dalam Penyelenggaraan',
        ]);
        $this->assertDatabaseCount('maintenance_status_history', 0);
    }

    public function test_complaint_can_be_completed_with_zero_cost_when_all_details_are_recorded(): void
    {
        $this->createStatusTables();
        $this->createAssetWithMaintenanceRecords([
            [
                'c_ID' => 1,
                'm_status' => 'Dalam Proses Penyelenggaraan',
                'm_cost' => '0.00',
                'estimated_m_cost' => '0.00',
                'staff_review' => 'Diselesaikan tanpa kos.',
            ],
        ], 'Dalam Penyelenggaraan');

        $response = $this->updateComplaintStatus(1, 'Selesai', [
            'm_date' => '2026-10-12',
        ]);

        $response->assertRedirect(route('complaint.index'));
        $response->assertSessionMissing('status_error');
        $this->assertDatabaseHas('maintenance', [
            'c_ID' => 1,
            'm_status' => 'Selesai',
            'm_date' => '2026-10-12',
            'm_type' => 'ringan',
        ]);
        $this->assertDatabaseHas('asset', [
            'asset_ID' => 'ICT-2001',
            'asset_status' => 'Baik',
        ]);
    }

    public function test_completed_complaint_cannot_be_reopened(): void
    {
        $this->createStatusTables();
        $this->createAssetWithMaintenanceRecords([
            ['c_ID' => 1, 'm_status' => 'Selesai'],
            ['c_ID' => 2, 'm_status' => 'Selesai'],
        ], 'Selesai');

        $response = $this->updateComplaintStatus(1, 'Baru');

        $response->assertRedirect(route('complaint.index'));
        $response->assertSessionHas(
            'status_error',
            'Perubahan status ini tidak dibenarkan. Sila ikut langkah status yang betul.'
        );
        $this->assertDatabaseHas('maintenance', [
            'c_ID' => 1,
            'm_status' => 'Selesai',
        ]);
        $this->assertDatabaseHas('asset', [
            'asset_ID' => 'ICT-2001',
            'asset_status' => 'Selesai',
        ]);
        $this->assertDatabaseCount('maintenance_status_history', 0);
    }

    public function test_network_complaint_status_updates_asset_and_network_status(): void
    {
        $this->createStatusTables();
        $this->createAssetWithMaintenanceRecords([
            ['c_ID' => 1, 'm_status' => 'Baru'],
        ], 'Baik');
        DB::table('asset')
            ->where('asset_ID', 'ICT-2001')
            ->update(['asset_category' => 'network']);
        DB::table('network')->insert([
            'asset_ID' => 'ICT-2001',
            'hardware_status' => 'Baik',
        ]);

        $response = $this->updateComplaintStatus(1, 'Dalam Proses Penyelenggaraan');

        $response->assertRedirect(route('complaint.index'));
        $this->assertDatabaseHas('maintenance', [
            'c_ID' => 1,
            'm_status' => 'Dalam Proses Penyelenggaraan',
        ]);
        $this->assertDatabaseHas('asset', [
            'asset_ID' => 'ICT-2001',
            'asset_status' => 'Dalam Penyelenggaraan',
        ]);
        $this->assertDatabaseHas('network', [
            'asset_ID' => 'ICT-2001',
            'hardware_status' => 'Dalam Penyelenggaraan',
        ]);
    }

    private function createStatusTables(): void
    {
        Schema::create('staff', function (Blueprint $table): void {
            $table->string('Staff_Role')->default('Staf');
            $table->unsignedInteger('Staff_ID')->primary();
            $table->string('Staff_Position');
            $table->string('Staff_Status');
        });

        Schema::create('asset', function (Blueprint $table): void {
            $table->string('asset_ID')->primary();
            $table->string('asset_category')->nullable();
            $table->string('asset_status');
        });

        Schema::create('complaint', function (Blueprint $table): void {
            $table->unsignedInteger('c_ID')->primary();
            $table->string('asset_ID');
        });

        Schema::create('servers', function (Blueprint $table): void {
            $table->string('asset_ID')->primary();
            $table->string('server_status')->nullable();
        });

        Schema::create('network', function (Blueprint $table): void {
            $table->string('asset_ID')->primary();
            $table->string('hardware_status')->nullable();
        });

        Schema::create('maintenance', function (Blueprint $table): void {
            $table->increments('m_ID');
            $table->unsignedInteger('c_ID');
            $table->string('m_status')->nullable();
            $table->decimal('m_cost', 10, 2)->nullable();
            $table->decimal('estimated_m_cost', 10, 2)->nullable();
            $table->decimal('previous_m_total', 14, 2)->nullable();
            $table->text('staff_review')->nullable();
            $table->string('m_type')->default('ringan');
            $table->date('m_date')->nullable();
            $table->string('asset_ID');
            $table->unsignedInteger('Staff_ID')->nullable();
        });

        Schema::create('maintenance_status_history', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('maintenance_id');
            $table->string('status_from', 50)->nullable();
            $table->string('status_to', 50);
            $table->date('scheduled_date_from')->nullable();
            $table->date('scheduled_date_to')->nullable();
            $table->string('change_type', 30)->nullable();
            $table->date('m_date_from')->nullable();
            $table->date('m_date_to')->nullable();
            $table->decimal('m_cost_from', 10, 2)->nullable();
            $table->decimal('m_cost_to', 10, 2)->nullable();
            $table->unsignedInteger('Staff_ID')->nullable();
            $table->dateTime('changed_at');
        });

        DB::table('staff')->insert([
            'Staff_ID' => 1,
            'Staff_Position' => 'Ketua Unit Teknologi Maklumat',
            'Staff_Role' => 'Pentadbir Utama',
            'Staff_Status' => 'Aktif',
        ]);
    }

    /**
     * Rekod lengkap secara lalai; beri nilai null pada medan tertentu untuk merekod maklumat yang belum diisi.
     *
     * @param  array<int, array{c_ID: int, m_status: string, m_date?: ?string, m_cost?: ?string, estimated_m_cost?: ?string, staff_review?: ?string}>  $maintenanceRecords
     */
    private function createAssetWithMaintenanceRecords(
        array $maintenanceRecords,
        string $assetStatus = 'Dalam Penyelenggaraan'
    ): void {
        DB::table('asset')->insert([
            'asset_ID' => 'ICT-2001',
            'asset_status' => $assetStatus,
        ]);

        foreach ($maintenanceRecords as $record) {
            DB::table('complaint')->insertOrIgnore([
                'c_ID' => $record['c_ID'],
                'asset_ID' => 'ICT-2001',
            ]);

            DB::table('maintenance')->insert([
                'c_ID' => $record['c_ID'],
                'm_status' => $record['m_status'],
                'm_date' => $record['m_date'] ?? null,
                'm_cost' => array_key_exists('m_cost', $record) ? $record['m_cost'] : '0.00',
                'estimated_m_cost' => array_key_exists('estimated_m_cost', $record) ? $record['estimated_m_cost'] : '0.00',
                'staff_review' => array_key_exists('staff_review', $record) ? $record['staff_review'] : 'Semakan ujian.',
                'asset_ID' => 'ICT-2001',
            ]);
        }
    }

    private function updateComplaintStatus(
        int $complaintId,
        string $status,
        array $additionalData = [],
        int $staffId = 1
    ): TestResponse {
        return $this->withSession([
            'Staff_ID' => $staffId,
            'last_activity' => time(),
        ])->from(route('complaint.index'))->post(
            route('asset.complaint.status.update', ['ICT-2001', $complaintId]),
            ['m_status' => $status] + $additionalData
        );
    }
}
