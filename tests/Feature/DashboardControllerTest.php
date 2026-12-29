<?php

namespace Tests\Feature;

use DOMDocument;
use DOMXPath;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DashboardControllerTest extends TestCase
{
    public function test_guest_is_redirected_from_dashboard_to_staff_login(): void
    {
        $this->get(route('staff.dashboard'))->assertRedirect(route('login.form'));
    }

    public function test_dashboard_shows_summary_and_orders_recent_complaints(): void
    {
        $this->createDashboardTables();
        $this->createDashboardRecords();
        DB::table('asset')->insert(['asset_ID' => 'QA-DELETED', 'asset_type' => 'Jenis Dipadam', 'asset_status' => 'Dipadam']);

        $response = $this->withSession(['Staff_ID' => 1, 'last_activity' => time()])
            ->get(route('staff.dashboard'));

        $response->assertOk()
            ->assertViewIs('dashboard')
            ->assertDontSee('Jenis Dipadam')
            ->assertViewHasAll([
                'jumlahAduan' => 2,
                'aduanBaru' => 1,
                'sedangDiproses' => 0,
                'selesai' => 1,
                'asetDilupuskan' => 1,
            ]);
        $recent = $response->viewData('aduanTerkini');
        $this->assertSame([2, 1], $recent->pluck('c_ID')->all());
        $this->assertSame(['Baru', 'Selesai'], $recent->pluck('status_semasa')->all());
    }

    public function test_summary_cards_link_to_the_corresponding_list_filters(): void
    {
        $this->createDashboardTables();
        $this->createDashboardRecords();

        $response = $this->withSession(['Staff_ID' => 1, 'last_activity' => time()])
            ->get(route('staff.dashboard'))
            ->assertOk();

        $document = new DOMDocument;
        $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);
        $links = $xpath->query('//div[@class="chiprow"]/a[@class="chip"]');
        $destinations = [
            'Jumlah Keseluruhan Aduan' => route('complaint.index', ['status' => 'all', 'sort' => 'asc']),
            'Aduan Baru' => route('complaint.index', ['status' => 'new']),
            'Aduan Sedang Diproses (Diselenggara)' => route('complaint.index', ['status' => 'processing']),
            'Aduan Selesai (Siap)' => route('complaint.index', ['status' => 'completed']),
            'Perkakasan dan Aksesori Dilupuskan' => route('asset.index', ['status' => 'Dilupuskan']),
        ];

        $this->assertCount(count($destinations), $links);
        foreach ($links as $link) {
            $label = $xpath->evaluate('normalize-space(div[@class="l"])', $link);
            $this->assertArrayHasKey($label, $destinations);
            $this->assertSame($destinations[$label], $link->getAttribute('href'));
            unset($destinations[$label]);
        }
    }

    public function test_recent_list_shows_four_distinct_complaints_with_the_latest_maintenance_status(): void
    {
        $this->createDashboardTables();
        $this->createDashboardRecords();
        DB::table('asset')->insert(['asset_ID' => 'QA-OTHER', 'asset_type' => 'Komputer', 'asset_status' => 'Baik']);
        foreach ([3, 4, 5] as $complaintId) {
            DB::table('complaint')->insert([
                'c_ID' => $complaintId, 'asset_ID' => 'QA-ICT', 'c_title' => "Aduan {$complaintId}",
                'department' => 'Unit QA', 'c_date' => '2026-11-03 09:00:00',
            ]);
        }
        DB::table('complaint')->insert([
            ['c_ID' => 6, 'asset_ID' => 'QA-ICT', 'c_title' => 'Aduan dalam gantian', 'department' => 'Unit QA', 'c_date' => '2026-10-31 09:00:00'],
            ['c_ID' => 7, 'asset_ID' => 'QA-ICT', 'c_title' => 'Aduan akan dijadualkan', 'department' => 'Unit QA', 'c_date' => '2026-10-31 09:00:00'],
        ]);
        DB::table('maintenance')->insert([
            ['c_ID' => 3, 'asset_ID' => 'QA-ICT', 'm_status' => 'Dalam Proses Penyelenggaraan'],
            ['c_ID' => 3, 'asset_ID' => 'QA-ICT', 'm_status' => 'Baru'],
            ['c_ID' => 4, 'asset_ID' => 'QA-ICT', 'm_status' => 'Dalam Proses Penyelenggaraan'],
            ['c_ID' => 5, 'asset_ID' => 'QA-ICT', 'm_status' => 'Dalam Proses Penyelenggaraan'],
            ['c_ID' => 5, 'asset_ID' => 'QA-ICT', 'm_status' => 'Selesai'],
            ['c_ID' => 5, 'asset_ID' => 'QA-ICT', 'm_status' => 'Selesai'],
            ['c_ID' => 5, 'asset_ID' => 'QA-OTHER', 'm_status' => 'Dalam Proses Penyelenggaraan'],
            ['c_ID' => 6, 'asset_ID' => 'QA-ICT', 'm_status' => 'Dalam Proses Gantian'],
            ['c_ID' => 7, 'asset_ID' => 'QA-ICT', 'm_status' => 'Baru'],
            ['c_ID' => 7, 'asset_ID' => 'QA-ICT', 'm_status' => 'Akan dijadualkan'],
        ]);

        $response = $this->withSession(['Staff_ID' => 1, 'last_activity' => time()])
            ->get(route('staff.dashboard'));

        $response->assertOk()->assertViewHasAll([
            'jumlahAduan' => 7,
            'aduanBaru' => 2,
            'sedangDiproses' => 3,
            'selesai' => 2,
        ]);
        $recent = $response->viewData('aduanTerkini');
        $this->assertSame([5, 4, 3, 2], $recent->pluck('c_ID')->all());
        $this->assertSame(['Selesai', 'Dalam Proses Penyelenggaraan', 'Baru', 'Baru'], $recent->pluck('status_semasa')->all());
    }

    private function createDashboardRecords(): void
    {
        DB::table('staff')->insert([
            'Staff_ID' => 1,
            'Staff_Name' => 'Staf QA',
            'Staff_Position' => 'Juruteknik',
            'Staff_Role' => 'Staf',
            'Staff_Status' => 'Aktif',
        ]);
        DB::table('asset')->insert(['asset_ID' => 'QA-ICT', 'asset_type' => 'Komputer', 'asset_status' => 'Dilupuskan']);
        DB::table('complaint')->insert([
            ['c_ID' => 1, 'asset_ID' => 'QA-ICT', 'c_title' => 'Aduan pertama', 'department' => 'Unit QA', 'c_date' => '2026-11-01 09:00:00'],
            ['c_ID' => 2, 'asset_ID' => 'QA-ICT', 'c_title' => 'Aduan kedua', 'department' => 'Unit QA', 'c_date' => '2026-11-02 09:00:00'],
        ]);
        DB::table('maintenance')->insert(['c_ID' => 1, 'asset_ID' => 'QA-ICT', 'm_status' => 'Selesai']);
    }

    private function createDashboardTables(): void
    {
        Schema::create('staff', static function (Blueprint $table): void {
            $table->unsignedInteger('Staff_ID')->primary();
            foreach (['Staff_Name', 'Staff_Position', 'Staff_Role', 'Staff_Status'] as $column) {
                $table->string($column);
            }
        });
        Schema::create('asset', static function (Blueprint $table): void {
            $table->string('asset_ID', 40)->primary();
            $table->string('asset_type');
            $table->string('asset_category')->default('Hardware_Accessories');
            $table->string('asset_status');
        });
        Schema::create('complaint', static function (Blueprint $table): void {
            $table->unsignedInteger('c_ID')->primary();
            $table->string('asset_ID', 40);
            $table->string('c_title');
            $table->string('department');
            $table->dateTime('c_date');
        });
        Schema::create('maintenance', static function (Blueprint $table): void {
            $table->increments('m_ID');
            $table->unsignedInteger('c_ID');
            $table->string('asset_ID', 40);
            $table->string('m_status');
        });
        Schema::create('staff_notification', static function (Blueprint $table): void {
            $table->unsignedInteger('Staff_ID');
            $table->unsignedInteger('Notification_ID');
            $table->dateTime('read_at')->nullable();
        });
        Schema::create('notification', static function (Blueprint $table): void {
            $table->unsignedInteger('Notification_ID')->primary();
            $table->string('Notification_title');
            $table->string('Notification_desc');
            $table->dateTime('notification_date');
            $table->unsignedInteger('c_ID')->nullable();
            $table->string('asset_ID')->nullable();
        });
        Schema::create('staff_notice', static function (Blueprint $table): void {
            $table->unsignedInteger('Staff_ID');
            $table->unsignedInteger('Notice_ID');
            $table->string('isRead');
        });
        Schema::create('notice', static function (Blueprint $table): void {
            $table->unsignedInteger('Notice_ID')->primary();
            $table->string('Notice_name');
            $table->string('Notice_Description');
            $table->string('Notice_type');
            $table->dateTime('Notice_date');
        });
    }
}
