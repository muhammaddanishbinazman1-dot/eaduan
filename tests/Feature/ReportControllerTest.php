<?php

namespace Tests\Feature;

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Session\SessionManager;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ReportControllerTest extends TestCase
{
    // Tetapkan senarai ujian supaya perubahan nama jabatan sebenar tidak mengubah jangkaan.
    private const DEPARTMENT_REPORT_FIXTURE = [
        'Jabatan Khidmat Pengurusan',
        'Jabatan Kejuruteraan',
        'Jabatan Perbendaharaan',
        'Jabatan Perancangan Pembangunan Dan Landskap',
        'Jabatan Penilaian Dan Pengurusan Harta',
        'Jabatan Kesihatan Awam Dan Perlesenan',
    ];

    public function test_report_is_selected_by_default_and_analysis_can_be_selected(): void
    {
        $this->createReportTables();
        DB::table('staff')->insert([
            'Staff_ID' => 2, 'Staff_Name' => 'Staf Semasa',
            'Staff_Position' => 'Pentadbir', 'Staff_Status' => 'Aktif',
        ]);

        $session = ['Staff_ID' => 2, 'last_activity' => time()];

        DB::enableQueryLog();
        try {
            $report = $this->withSession($session)->get(route('report.index'));
            $statisticsQueries = collect(DB::getQueryLog())->filter(
                fn (array $entry): bool => str_contains($entry['query'], 'asset_license')
                    || str_contains($entry['query'], 'jumlahAduan')
            );
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }

        $this->assertCount(0, $statisticsQueries);
        $report
            ->assertSee('aria-controls="reportSection" aria-pressed="true"', false)
            ->assertSee('aria-controls="analysisSection" aria-pressed="false"', false)
            ->assertSee('data-report-generator', false)
            ->assertSee('data-report-analysis-status', false)
            ->assertDontSee('id="monthlyComplaintPanel"', false)
            ->assertViewMissing('trendAduan');

        $this->withSession($session)->get(route('report.index', ['section' => 'analisis']))
            ->assertSee('aria-controls="reportSection" aria-pressed="false"', false)
            ->assertSee('aria-controls="analysisSection" aria-pressed="true"', false)
            ->assertSee('name="section" value="analisis"', false);

        DB::table('generated_reports')->insert([
            'name' => 'Laporan yang boleh dilihat', 'form_type' => 'KEW.PA-10',
            'snapshot' => '{}', 'created_by' => 2, 'created_at' => now(),
        ]);
        $this->get(route('report.index'))->assertSee('data-sweet-alert-report-delete', false);

        DB::table('staff')->where('Staff_ID', 2)->update(['Staff_Role' => 'Pentadbir']);
        $this->get(route('report.index'))->assertSee('Jana laporan')->assertDontSee('data-sweet-alert-report-delete', false);

        DB::table('staff')->where('Staff_ID', 2)->update(['Staff_Role' => 'Staf']);
        $this->get(route('report.index'))->assertSee('Laporan yang boleh dilihat')->assertDontSee('Jana laporan');
    }

    public function test_analysis_tab_loads_its_panel_with_the_selected_filters_for_authenticated_staff(): void
    {
        $this->travelTo('2026-11-04 12:00:00');
        $this->createReportTables();
        DB::table('staff')->insert([
            'Staff_ID' => 2, 'Staff_Name' => 'Staf Semasa',
            'Staff_Position' => 'Pentadbir', 'Staff_Status' => 'Aktif',
        ]);
        DB::table('asset')->insert(['asset_ID' => 'QA-1', 'asset_name' => 'Komputer ujian', 'asset_category' => 'Hardware_Accessories']);
        DB::table('complaint')->insert(['asset_ID' => 'QA-1', 'c_date' => '2025-02-03 09:00:00']);
        $headers = ['Accept' => 'text/html', 'X-Requested-With' => 'XMLHttpRequest', 'X-Report-Fragment' => 'analysisSection'];
        $url = route('report.index', ['section' => 'analisis', 'year' => 2025]);

        $this->get($url, $headers)
            ->assertUnauthorized()
            ->assertJson(['login' => false])
            ->assertCookieMissing(config('session.cookie'))
            ->assertCookieMissing('XSRF-TOKEN');

        $this->withSession(['Staff_ID' => 2, 'last_activity' => time()])->get($url, $headers)
            ->assertOk()
            ->assertSee('id="analysisSection"', false)
            ->assertSee('id="monthlyComplaintPanel"', false)
            ->assertSee('Feb: 1 aduan')
            ->assertSee('id="assetIssueUnitPanel"', false)
            ->assertDontSee('data-report-analysis-status', false)
            ->assertDontSee('id="reportSection"', false)
            ->assertDontSee('<!DOCTYPE html>', false);
    }

    public function test_analysis_preserves_report_confirmation_in_both_session_write_orders(): void
    {
        $this->createReportTables();
        DB::table('staff')->insert([
            'Staff_ID' => 2, 'Staff_Name' => 'Staf Semasa',
            'Staff_Position' => 'Pentadbir', 'Staff_Role' => 'Pentadbir Utama', 'Staff_Status' => 'Aktif',
        ]);
        $session = $this->startDatabaseTestSession(['Staff_ID' => 2, 'last_activity' => time() - 30]);
        $sessionId = $session->getId();
        $lastActivity = $session->get('last_activity');
        $analysisUrl = route('report.index', ['section' => 'analisis']);
        $interleaved = false;

        DB::listen(function (QueryExecuted $query) use (&$interleaved, $sessionId): void {
            if ($interleaved || ! str_contains($query->sql, 'asset_license')) {
                return;
            }

            // Penulisan sesi yang selesai ketika pengiraan Analisis masih berjalan.
            $interleaved = true;
            $otherSession = $this->databaseSession($sessionId);
            $otherSession->flash('success', 'Laporan daripada permintaan serentak.');
            $otherSession->save();
        });

        $this->withCookie(config('session.cookie'), $sessionId)
            ->get($analysisUrl, ['X-Report-Fragment' => 'analysisSection'])
            ->assertOk()
            ->assertCookieMissing(config('session.cookie'))
            ->assertCookieMissing('XSRF-TOKEN');

        $this->assertTrue($interleaved);
        $this->assertSame('Laporan daripada permintaan serentak.', $this->databaseSession($sessionId)->get('success'));
        $this->assertSame($lastActivity, $this->databaseSession($sessionId)->get('last_activity'));

        $this->post(route('report.generated.store'), [
            'name' => 'Laporan Ujian Sesi', 'form_type' => 'KEW.PA-10(Kosong)',
        ])->assertRedirect(route('report.index', ['section' => 'laporan']))
            ->assertSessionHas('success', 'Laporan berjaya dijana.')
            ->assertCookie(config('session.cookie'));

        $this->get($analysisUrl, ['X-Report-Fragment' => 'monthlyComplaintPanel'])
            ->assertOk()
            ->assertCookieMissing(config('session.cookie'))
            ->assertCookieMissing('XSRF-TOKEN');

        $this->assertSame('Laporan berjaya dijana.', $this->databaseSession($sessionId)->get('success'));
        $this->assertDatabaseHas('generated_reports', ['name' => 'Laporan Ujian Sesi']);
        $this->get(route('report.index'))->assertSee('Laporan berjaya dijana.');
    }

    public function test_expired_analysis_session_stays_expired_and_normal_navigation_handles_logout(): void
    {
        $this->createReportTables();
        DB::table('staff')->insert([
            'Staff_ID' => 2, 'Staff_Name' => 'Staf Semasa',
            'Staff_Position' => 'Pentadbir', 'Staff_Status' => 'Aktif',
        ]);
        $expiredActivity = time() - ((int) config('session.staff_idle_timeout_minutes', 30) * 60) - 1;
        $sessionId = $this->startDatabaseTestSession(['Staff_ID' => 2, 'last_activity' => $expiredActivity])->getId();
        $analysisUrl = route('report.index', ['section' => 'analisis']);

        $this->withCookie(config('session.cookie'), $sessionId)
            ->get($analysisUrl, ['X-Report-Fragment' => 'analysisSection'])
            ->assertUnauthorized()
            ->assertCookieMissing(config('session.cookie'))
            ->assertCookieMissing('XSRF-TOKEN');

        $this->assertSame($expiredActivity, $this->databaseSession($sessionId)->get('last_activity'));

        $this->get($analysisUrl)->assertRedirect(route('login.form'));
        $this->assertDatabaseMissing('sessions', ['id' => $sessionId]);
    }

    public function test_report_filters_preserve_confirmation_when_a_report_is_generated_in_another_tab(): void
    {
        $this->createReportTables();
        DB::table('staff')->insert([
            'Staff_ID' => 2, 'Staff_Name' => 'Staf QA', 'Staff_Position' => 'Pentadbir',
            'Staff_Role' => 'Pentadbir Utama', 'Staff_Status' => 'Aktif',
        ]);
        $lastActivity = time() - 30;
        $sessionId = $this->startDatabaseTestSession(['Staff_ID' => 2, 'last_activity' => $lastActivity])->getId();
        $headers = ['X-Report-Fragment' => 'reportGenerator', 'X-Requested-With' => 'XMLHttpRequest', 'Accept' => '*/*'];
        $url = route('report.index', ['section' => 'laporan']);
        $reportSaved = false;

        // Masukkan mesej selepas GET membaca sesi, seperti POST dari tab kedua yang siap lebih awal.
        DB::listen(function (QueryExecuted $event) use (&$reportSaved, $sessionId): void {
            if ($reportSaved || ! str_contains($event->sql, 'generated_reports')) {
                return;
            }

            $reportSaved = true;
            $otherSession = $this->databaseSession($sessionId);
            $otherSession->flash('success', 'Laporan berjaya dijana.');
            $otherSession->save();
        });

        $this->withCookie(config('session.cookie'), $sessionId)->get($url, $headers)
            ->assertOk()
            ->assertSee('id="reportGenerator"', false)
            ->assertCookieMissing(config('session.cookie'))
            ->assertCookieMissing('XSRF-TOKEN');

        $this->assertTrue($reportSaved);
        $this->get(route('report.index', ['section' => 'laporan', 'form_type' => 'tidak sah']), $headers)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('form_type')
            ->assertCookieMissing(config('session.cookie'))
            ->assertCookieMissing('XSRF-TOKEN');

        $persisted = $this->databaseSession($sessionId);
        $this->assertSame($lastActivity, $persisted->get('last_activity'));
        $this->assertSame('Laporan berjaya dijana.', $persisted->get('success'));
        $this->get($url)->assertSee('Laporan berjaya dijana.')->assertCookie(config('session.cookie'));
    }

    public function test_notification_feed_preserves_confirmation_saved_during_the_request(): void
    {
        $this->createReportTables();
        DB::table('staff')->insert([
            'Staff_ID' => 2, 'Staff_Name' => 'Staf QA', 'Staff_Position' => 'Pentadbir',
            'Staff_Role' => 'Pentadbir Utama', 'Staff_Status' => 'Aktif',
        ]);
        $sessionId = $this->startDatabaseTestSession(['Staff_ID' => 2, 'last_activity' => time() - 30])->getId();
        $reportSaved = false;

        DB::listen(function (QueryExecuted $query) use (&$reportSaved, $sessionId): void {
            if ($reportSaved || ! str_contains($query->sql, 'staff_notification')) {
                return;
            }

            // Tiru POST laporan yang menyimpan mesej selepas permintaan notifikasi membaca sesi.
            $reportSaved = true;
            $otherSession = $this->databaseSession($sessionId);
            $otherSession->flash('success', 'Laporan berjaya dijana.');
            $otherSession->save();
        });

        $this->withCookie(config('session.cookie'), $sessionId)->get(route('notification.feed'), ['Accept' => 'application/json'])
            ->assertOk()
            ->assertCookieMissing(config('session.cookie'));

        $this->assertTrue($reportSaved);
        $this->assertSame('Laporan berjaya dijana.', $this->databaseSession($sessionId)->get('success'));
        $this->get(route('report.index'))->assertSee('Laporan berjaya dijana.');
    }

    public function test_report_tab_shows_matching_complaint_details_and_saved_reports(): void
    {
        $this->createReportTables();
        DB::table('staff')->insert([
            'Staff_ID' => 2, 'Staff_Name' => 'Staf Semasa',
            'Staff_Position' => 'Pentadbir', 'Staff_Status' => 'Aktif',
        ]);
        DB::table('asset')->insert([
            'asset_ID' => 'PC1', 'asset_name' => 'Komputer', 'asset_category' => 'Hardware_Accessories',
        ]);
        DB::table('complaint')->insert([
            'c_ID' => 1, 'asset_ID' => 'PC1', 'c_title' => 'Rosak',
            'c_date' => '2026-11-01 10:00:00',
        ]);
        DB::table('maintenance')->insert([
            'c_ID' => 1, 'asset_ID' => 'PC1', 'Staff_ID' => 2,
            'm_status' => 'Baru', 'm_cost' => 25,
        ]);
        DB::table('generated_reports')->insert([
            'name' => 'Laporan asal', 'form_type' => 'KEW.PA-10',
            'snapshot' => '{}', 'created_by' => 2, 'created_at' => now(),
        ]);

        $reportUrl = route('report.index', ['section' => 'laporan', 'asset_id' => 'PC1', 'complaint_id' => 1]);

        $this->withSession(['Staff_ID' => 2, 'last_activity' => time()])
            ->get($reportUrl)
            ->assertSee('name="form_type"', false)
            ->assertSee('KEW.PA-10(Kosong)')
            ->assertSee('Laporan asal')
            ->assertSee('Oleh Staf Semasa')
            ->assertSee('RM 25.00')
            ->assertSee('Staf Semasa')
            ->assertSee('01/11/2026 10:00')
            ->assertSee('data-report-open-row', false)
            ->assertSee('href="'.route('report.generated.show', 1).'" target="_blank" rel="noopener" data-report-open', false)
            ->assertSee('action="'.route('report.generated.show', 1).'#cetak" target="_blank" rel="noopener"', false)
            ->assertSee('aria-label="Cetak Laporan asal"', false)
            ->assertSee('aria-label="Muat turun PDF Laporan asal"', false)
            ->assertSee('action="'.route('report.generated.download', 1).'"', false)
            ->assertSee('action="'.route('report.generated.destroy', 1).'"', false)
            ->assertSee('aria-label="Padam Laporan asal"', false)
            ->assertSeeInOrder(['Papar 1 hingga 1', 'daripada 1 jumlah keseluruhan rekod'])
            ->assertSee('aria-label="Navigasi halaman laporan"', false)
            ->assertDontSee('Papar butiran');

        $this->get($reportUrl, ['X-Report-Fragment' => 'reportGenerator'])
            ->assertSee('id="reportGenerator"', false)
            ->assertSee('data-report-fragment="reportGenerator"', false)
            ->assertSee('RM 25.00')
            ->assertSee('Laporan asal')
            ->assertSee('Oleh Staf Semasa')
            ->assertSee('action="'.route('report.generated.show', 1).'#cetak"', false)
            ->assertDontSee('<!DOCTYPE html>', false)
            ->assertDontSee('id="analysisSection"', false);
    }

    public function test_report_orders_tied_main_assets_by_asset_code_without_changing_other_priorities(): void
    {
        $this->createReportTables();

        DB::table('staff')->insert([
            'Staff_ID' => 2,
            'Staff_Name' => 'Staf Semasa',
            'Staff_Position' => 'Pentadbir',
            'Staff_Status' => 'Aktif',
        ]);

        DB::table('asset')->insert([
            ['asset_ID' => 'M02', 'asset_name' => 'Komputer', 'asset_category' => 'Hardware_Accessories'],
            ['asset_ID' => 'M01', 'asset_name' => 'Komputer', 'asset_category' => 'Hardware_Accessories'],
            ['asset_ID' => 'M03', 'asset_name' => 'Aset lain', 'asset_category' => 'Hardware_Accessories'],
            ['asset_ID' => 'M04', 'asset_name' => 'Terbanyak', 'asset_category' => 'Hardware_Accessories'],
        ]);
        DB::table('complaint')->insert([
            ['asset_ID' => 'M02'],
            ['asset_ID' => 'M01'],
            ['asset_ID' => 'M03'],
            ['asset_ID' => 'M04'],
            ['asset_ID' => 'M04'],
        ]);

        $response = $this->withSession([
            'Staff_ID' => 2,
            'last_activity' => time(),
        ])->get(route('report.index', ['section' => 'analisis']));

        $response->assertViewHas('asetUtamaPalingBanyakAduan', fn ($asset): bool => $asset->asset_ID === 'M04');
        $response->assertViewHas('aduanMengikutAsetUtama', fn ($assets): bool => $assets->pluck('asset_ID')->all() === [
            'M04', 'M03', 'M01', 'M02',
        ]);
    }

    public function test_report_lists_the_top_eight_main_assets_and_uses_the_first_for_the_summary(): void
    {
        $this->createReportTables();

        DB::table('staff')->insert([
            'Staff_ID' => 2,
            'Staff_Name' => 'Staf Semasa',
            'Staff_Position' => 'Pentadbir',
            'Staff_Status' => 'Aktif',
        ]);

        for ($number = 1; $number <= 9; $number++) {
            $assetId = 'M'.$number;
            DB::table('asset')->insert([
                'asset_ID' => $assetId,
                'asset_name' => 'Komputer '.str_pad((string) $number, 2, '0', STR_PAD_LEFT),
                'asset_category' => 'Hardware_Accessories',
            ]);
            DB::table('complaint')->insert(['asset_ID' => $assetId]);
        }

        $response = $this->withSession([
            'Staff_ID' => 2,
            'last_activity' => time(),
        ])->get(route('report.index', ['section' => 'analisis']));

        $response->assertViewHas('asetUtamaPalingBanyakAduan', fn ($asset): bool => $asset->asset_ID === 'M1');
        $response->assertViewHas('aduanMengikutAsetUtama', fn ($assets): bool => $assets->pluck('asset_ID')->all() === [
            'M1', 'M2', 'M3', 'M4', 'M5', 'M6', 'M7', 'M8',
        ]);
        $response->assertSee('<h3>8 Perkakasan Dan Aksesori Dengan Aduan Tertinggi:</h3>', false);
        $response->assertSee('id="assetComplaintChart"', false);
        $response->assertSee('Komputer 01 (M1): 1 aduan');
        $response->assertDontSee('Komputer 09 (M9): 1 aduan');
    }

    public function test_report_has_no_main_asset_summary_when_there_are_no_complaints(): void
    {
        $this->createReportTables();

        DB::table('staff')->insert([
            'Staff_ID' => 2,
            'Staff_Name' => 'Staf Semasa',
            'Staff_Position' => 'Pentadbir',
            'Staff_Status' => 'Aktif',
        ]);

        $response = $this->withSession([
            'Staff_ID' => 2,
            'last_activity' => time(),
        ])->get(route('report.index', ['section' => 'analisis']));

        $response->assertViewHas('asetUtamaPalingBanyakAduan', fn ($asset): bool => $asset === null);
        $response->assertViewHas('aduanMengikutAsetUtama', fn ($assets): bool => $assets->isEmpty());
        $response->assertSee('Tiada data dari rekod aduan untuk dipaparkan setakat ini.');
        $response->assertDontSee('id="aduanKategoriCanvas"', false);
        $response->assertSee('cdnjs.cloudflare.com/ajax/libs/Chart.js/4.6.1/chart.umd.min.js', false);
        $response->assertSee('Lihat data aduan bulanan');
        $response->assertSee('Jan: 0 aduan');
        $response->assertViewHas('jumlahAduanBulananTertinggi', 0);
        $response->assertSee('aria-controls="reportSection" aria-pressed="false"', false);
        $response->assertSee('aria-controls="analysisSection" aria-pressed="true"', false);
    }

    public function test_report_returns_only_the_requested_filter_fragment(): void
    {
        $this->travelTo('2026-11-04 12:00:00');
        $this->createReportTables();

        DB::table('staff')->insert([
            'Staff_ID' => 2,
            'Staff_Name' => 'Staf Semasa',
            'Staff_Position' => 'Pentadbir',
            'Staff_Status' => 'Aktif',
        ]);
        $fragments = [
            'monthlyComplaintPanel' => ['year' => 2026],
            'maintenanceCostPanel' => ['maintenance_year' => 2026],
            'agingComplaintPanel' => ['aging_category' => 'Hardware_Accessories'],
            'departmentComplaintPanel' => [
                'department_year' => 2026,
                'department_month' => 3,
            ],
        ];

        foreach ($fragments as $fragment => $filters) {
            $response = $this->withSession([
                'Staff_ID' => 2,
                'last_activity' => time(),
            ])->get(
                route('report.index', $filters),
                ['X-Report-Fragment' => $fragment]
            );

            $response->assertSee('id="'.$fragment.'"', false);
            $response->assertDontSee('<!DOCTYPE html>', false);
            $response->assertDontSee('id="analysisSection"', false);
        }

        $response = $this->withSession([
            'Staff_ID' => 2,
            'last_activity' => time(),
        ])->get(
            route('report.index'),
            ['X-Report-Fragment' => 'unknownPanel']
        );

        $response->assertSee('<!DOCTYPE html>', false);
        $response->assertSee('id="analysisSection"', false);
        $response->assertSee('data-report-analysis-status', false);
        $response->assertDontSee('data-report-fragment="monthlyComplaintPanel"', false);
    }

    public function test_analysis_cost_filter_skips_other_panels_and_matches_the_full_page(): void
    {
        $this->travelTo('2026-11-04 12:00:00');
        $this->createReportTables();
        DB::table('staff')->insert([
            'Staff_ID' => 2,
            'Staff_Name' => 'Staf Semasa',
            'Staff_Position' => 'Pentadbir',
            'Staff_Status' => 'Aktif',
        ]);
        DB::table('maintenance')->insert([
            ['m_status' => 'Selesai', 'm_date' => '2025-01-15', 'm_cost' => 125.00],
            ['m_status' => 'Dalam Proses Penyelenggaraan', 'm_date' => '2025-07-15', 'm_cost' => 125.00],
        ]);
        $this->withSession(['Staff_ID' => 2, 'last_activity' => time()]);
        $url = route('report.index', ['section' => 'analisis', 'maintenance_year' => 2025]);
        $full = $this->get($url)->assertOk();
        DB::enableQueryLog();

        try {
            $panel = $this->get($url, ['X-Report-Fragment' => 'maintenanceCostPanel'])->assertOk();
            $queries = array_column(DB::getQueryLog(), 'query');
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }

        $this->assertStringContainsString(trim($panel->getContent()), $full->getContent());
        $this->assertLessThanOrEqual(5, count($queries));
        $panel->assertSee('Jan: RM 125.00')
            ->assertSee('Jul: RM 125.00')
            ->assertViewHas('jumlahKosTahunan', 250.0)
            ->assertViewHas('bulanKosTertinggi', fn ($months): bool => $months->all() === ['Januari', 'Julai']);
        $sql = strtolower(implode("\n", $queries));
        $this->assertStringContainsString('sum(', $sql);
        $this->assertStringNotContainsString('status_per_aduan', $sql);
        $this->assertStringNotContainsString('latest_m', $sql);
        $this->assertStringNotContainsString('asset_sub_unit', $sql);
        $this->assertStringNotContainsString('group by "department"', $sql);
        $this->get(route('report.index', ['section' => 'analisis', 'maintenance_year' => 2026]), [
            'X-Report-Fragment' => 'maintenanceCostPanel',
        ])->assertOk()->assertViewHas('jumlahKosTahunan', 0.0);
    }

    public function test_monthly_complaint_data_remains_available_for_the_selected_year(): void
    {
        $this->travelTo('2026-11-04 12:00:00');
        $this->createReportTables();

        DB::table('staff')->insert([
            'Staff_ID' => 2,
            'Staff_Name' => 'Staf Semasa',
            'Staff_Position' => 'Pentadbir',
            'Staff_Status' => 'Aktif',
        ]);
        DB::table('asset')->insert([
            'asset_ID' => 'M1',
            'asset_name' => 'Komputer',
            'asset_category' => 'Hardware_Accessories',
        ]);
        DB::table('complaint')->insert([
            ['asset_ID' => 'M1', 'c_date' => '2025-03-01 10:00:00'],
            ['asset_ID' => 'M1', 'c_date' => '2025-03-02 10:00:00'],
            ['asset_ID' => 'M1', 'c_date' => '2026-11-01 10:00:00'],
        ]);

        $response = $this->withSession([
            'Staff_ID' => 2,
            'last_activity' => time(),
        ])->get(route('report.index', ['section' => 'analisis', 'year' => 2025]));

        $response->assertSee('<h3>Aduan Bulanan:</h3>', false);
        $response->assertDontSee('Bulan dengan aduan aset ICT yang paling banyak');
        $response->assertSee('Mac: 2 aduan');
        $response->assertSee('Apr: 0 aduan');
        $response->assertSee('Graf tidak dapat dimuatkan.');
        $response->assertViewHas('trendAduan', fn ($trend): bool => $trend->count() === 12
            && $trend[2]->label === 'Mac'
            && $trend[2]->jumlahAduan === 2);

        $this->get(route('report.index', ['year' => 2026]), ['X-Report-Fragment' => 'monthlyComplaintPanel'])
            ->assertOk()
            ->assertDontSee('Bulan dengan aduan aset ICT yang paling banyak')
            ->assertSee('Nov: 1 aduan');
    }

    public function test_report_groups_complaints_by_asset_category_and_excludes_software_licenses(): void
    {
        $this->createReportTables();

        DB::table('staff')->insert([
            'Staff_ID' => 2,
            'Staff_Name' => 'Staf Semasa',
            'Staff_Position' => 'Pentadbir',
            'Staff_Status' => 'Aktif',
        ]);

        DB::table('asset')->insert([
            ['asset_ID' => 'M1', 'asset_name' => 'Komputer Makmal', 'asset_category' => 'Hardware_Accessories'],
            ['asset_ID' => 'M2', 'asset_name' => 'Komputer Pejabat', 'asset_category' => 'Hardware_Accessories'],
            ['asset_ID' => 'S1', 'asset_name' => 'Server Utama', 'asset_category' => 'server'],
            ['asset_ID' => 'N1', 'asset_name' => 'Router Utama', 'asset_category' => 'network'],
            ['asset_ID' => 'L1', 'asset_name' => 'Lesen Perisian', 'asset_category' => 'license'],
        ]);

        DB::table('complaint')->insert([
            ['asset_ID' => 'M1'],
            ['asset_ID' => 'M1'],
            ['asset_ID' => 'M2'],
            ['asset_ID' => 'M2'],
            ['asset_ID' => 'M2'],
            ['asset_ID' => 'S1'],
            ['asset_ID' => 'S1'],
            ['asset_ID' => 'S1'],
            ['asset_ID' => 'L1'],
            ['asset_ID' => 'L1'],
            ['asset_ID' => 'L1'],
            ['asset_ID' => 'L1'],
        ]);

        $response = $this->withSession([
            'Staff_ID' => 2,
            'last_activity' => time(),
        ])->get(route('report.index', ['section' => 'analisis']));

        $response->assertViewHas('aduanMengikutKategori', function ($categories): bool {
            return $categories->map(fn ($category) => [
                $category->kategoriAset,
                (int) $category->jumlahAduan,
            ])->all() === [
                ['Perkakasan dan Aksesori', 5],
                ['Pelayan', 3],
                ['Rangkaian', 0],
            ];
        });
        $response->assertViewHas('asetUtamaPalingBanyakAduan', function ($asset): bool {
            return $asset->asset_ID === 'M2'
                && $asset->asset_name === 'Komputer Pejabat'
                && (int) $asset->jumlahAduan === 3;
        });
    }

    public function test_report_displays_pie_chart_for_complaints_with_localized_database_categories(): void
    {
        $this->createReportTables();

        DB::table('staff')->insert([
            'Staff_ID' => 2,
            'Staff_Name' => 'Staf Semasa',
            'Staff_Position' => 'Pentadbir',
            'Staff_Status' => 'Aktif',
        ]);

        DB::table('asset')->insert([
            ['asset_ID' => 'M1', 'asset_name' => 'Komputer Makmal', 'asset_category' => 'Hardware_Accessories'],
            ['asset_ID' => 'S1', 'asset_name' => 'Pelayan Utama', 'asset_category' => 'Server'],
            ['asset_ID' => 'N1', 'asset_name' => 'Router Utama', 'asset_category' => 'Rangkaian'],
            ['asset_ID' => 'L1', 'asset_name' => 'Lesen Perisian', 'asset_category' => 'Lesen'],
        ]);

        DB::table('complaint')->insert([
            ['asset_ID' => 'M1'],
            ['asset_ID' => 'M1'],
            ['asset_ID' => 'S1'],
            ['asset_ID' => 'N1'],
            ['asset_ID' => 'L1'],
        ]);

        $response = $this->withSession([
            'Staff_ID' => 2,
            'last_activity' => time(),
        ])->get(route('report.index', ['section' => 'analisis']));

        $response->assertSee('<h3>Aduan Mengikut Kategori Aset:</h3>', false);
        $response->assertDontSee('Kategori yang paling banyak menerima aduan');
        $response->assertSee('id="aduanKategoriChart"', false);
        $response->assertSee('id="aduanKategoriCanvas"', false);
        $response->assertSee('https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.6.1/chart.umd.min.js', false);
        $response->assertSee('integrity="sha512-vMRyUfXe50uUhhDC+fk6UYBA/1VPj+I7Jn+wK0A3+wSVeUgT9OCz/xoF2M8KFvrmUOlb4Anv0FQUw8NafuzYPw=="', false);
        $response->assertSee('crossorigin="anonymous"', false);
        $response->assertSee('referrerpolicy="no-referrer"', false);
        $response->assertSee('Carta pai tidak dapat dimuatkan.', false);
        $response->assertViewHas('aduanMengikutKategori', function ($categories): bool {
            return $categories->map(fn ($category) => [
                $category->kategoriAset,
                (int) $category->jumlahAduan,
            ])->all() === [
                ['Perkakasan dan Aksesori', 2],
                ['Pelayan', 1],
                ['Rangkaian', 1],
            ];
        });
        $response->assertViewHas('asetUtamaPalingBanyakAduan', function ($asset): bool {
            return $asset->asset_ID === 'M1'
                && (int) $asset->jumlahAduan === 2;
        });
    }

    public function test_report_displays_monthly_maintenance_costs_for_the_selected_year(): void
    {
        $this->travelTo('2026-11-04 12:00:00');
        $this->createReportTables();

        DB::table('staff')->insert([
            'Staff_ID' => 2,
            'Staff_Name' => 'Staf Semasa',
            'Staff_Position' => 'Pentadbir',
            'Staff_Status' => 'Aktif',
        ]);

        DB::table('maintenance')->insert([
            ['m_status' => 'Selesai', 'm_date' => '2025-01-15', 'm_cost' => 100.50],
            ['m_status' => 'Selesai', 'm_date' => '2025-01-20', 'm_cost' => 25.00],
            ['m_status' => 'Selesai', 'm_date' => '2025-02-01', 'm_cost' => 10.00],
            ['m_status' => 'Dalam Proses Penyelenggaraan', 'm_date' => '2025-01-10', 'm_cost' => 500.00],
            ['m_status' => 'Selesai', 'm_date' => '2026-01-10', 'm_cost' => 75.00],
            ['m_status' => 'Selesai', 'm_date' => null, 'm_cost' => 900.00],
        ]);
        DB::table('asset')->insert([
            'asset_ID' => 'DEL-COST', 'asset_name' => 'Aset dipadam', 'asset_category' => 'Hardware_Accessories', 'asset_status' => 'Dipadam',
        ]);
        DB::table('maintenance')->insert([
            'asset_ID' => 'DEL-COST', 'm_status' => 'Selesai', 'm_date' => '2025-01-15', 'm_cost' => 9000,
        ]);

        $response = $this->withSession([
            'Staff_ID' => 2,
            'last_activity' => time(),
        ])->get(route('report.index', ['section' => 'analisis', 'maintenance_year' => 2025]));

        $response->assertSee('id="monthlyMaintenanceCostChart"', false);
        $response->assertSee('Jan: RM 625.50');
        $response->assertSee('Feb: RM 10.00');
        $response->assertSee('Mac: RM 0.00');
        $response->assertViewHas('tahunPenyelenggaraanDipilih', 2025);
        $response->assertViewHas('trendKosPenyelenggaraan', function ($trend): bool {
            return $trend->count() === 12
                && $trend[0]->label === 'Jan'
                && $trend[0]->jumlahKos === 625.5
                && $trend[1]->label === 'Feb'
                && $trend[1]->jumlahKos === 10.0
                && $trend->slice(2)->every(
                    fn ($bulan): bool => $bulan->jumlahKos === 0.0
                );
        });
    }

    public function test_report_filters_department_complaints_by_year_and_month_and_reports_ties(): void
    {
        config(['departments.list' => self::DEPARTMENT_REPORT_FIXTURE]);
        $this->travelTo('2026-11-04 12:00:00');
        $this->createReportTables();

        DB::table('staff')->insert([
            'Staff_ID' => 2,
            'Staff_Name' => 'Staf Semasa',
            'Staff_Position' => 'Pentadbir',
            'Staff_Status' => 'Aktif',
        ]);

        DB::table('complaint')->insert([
            ['asset_ID' => 'M1', 'department' => 'Jabatan Kejuruteraan', 'c_date' => '2025-03-01 09:00:00'],
            ['asset_ID' => 'M1', 'department' => ' Jabatan Kejuruteraan ', 'c_date' => '2025-03-02 09:00:00'],
            ['asset_ID' => 'M1', 'department' => 'Jabatan Perbendaharaan', 'c_date' => '2025-03-03 09:00:00'],
            ['asset_ID' => 'M1', 'department' => 'Jabatan Perbendaharaan', 'c_date' => '2025-03-04 09:00:00'],
            ['asset_ID' => 'M1', 'department' => null, 'c_date' => '2025-03-05 09:00:00'],
            ['asset_ID' => 'M1', 'department' => 'Jabatan Khidmat Pengurusan', 'c_date' => '2025-02-01 09:00:00'],
            ['asset_ID' => 'M1', 'department' => 'Jabatan Khidmat Pengurusan', 'c_date' => '2025-02-02 09:00:00'],
            ['asset_ID' => 'M1', 'department' => 'Jabatan Khidmat Pengurusan', 'c_date' => '2025-02-03 09:00:00'],
            ['asset_ID' => 'M1', 'department' => 'Jabatan Kejuruteraan', 'c_date' => '2026-03-01 09:00:00'],
        ]);

        $response = $this->withSession([
            'Staff_ID' => 2,
            'last_activity' => time(),
        ])->get(route('report.index', [
            'section' => 'analisis',
            'department_year' => 2025,
            'department_month' => 3,
        ]));

        $response->assertSee('Aduan Aset ICT Mengikut Jabatan/Bahagian/Unit Pengadu:');
        $response->assertDontSee('tidak menghantar sebarang aduan pada');
        $response->assertViewHas('jabatanTiadaAduan', fn ($departments): bool => $departments->all() === [
            'Jabatan Khidmat Pengurusan',
            'Jabatan Perancangan Pembangunan Dan Landskap',
            'Jabatan Penilaian Dan Pengurusan Harta',
            'Jabatan Kesihatan Awam Dan Perlesenan',
        ]);
        $response->assertViewHas('tahunJabatanDipilih', 2025);
        $response->assertViewHas('bulanJabatanDipilih', 3);
        $response->assertViewHas('jumlahAduanJabatanTertinggi', 2);
        $response->assertViewHas(
            'jabatanAduanTertinggi',
            fn ($departments): bool => $departments->all() === [
                'Jabatan Kejuruteraan',
                'Jabatan Perbendaharaan',
            ]
        );
        $response->assertViewHas('aduanMengikutJabatan', function ($departments): bool {
            return $departments->map(fn (object $department): array => [
                $department->jabatan,
                (int) $department->jumlahAduan,
            ])->all() === [
                ['Jabatan Kejuruteraan', 2],
                ['Jabatan Perbendaharaan', 2],
                ['Tidak dinyatakan', 1],
            ];
        });
    }

    public function test_report_identifies_departments_with_no_complaints_for_the_selected_year(): void
    {
        config(['departments.list' => self::DEPARTMENT_REPORT_FIXTURE]);
        $this->travelTo('2026-11-04 12:00:00');
        $this->createReportTables();

        DB::table('staff')->insert([
            'Staff_ID' => 2,
            'Staff_Name' => 'Staf Semasa',
            'Staff_Position' => 'Pentadbir',
            'Staff_Status' => 'Aktif',
        ]);

        DB::table('complaint')->insert([
            ['asset_ID' => 'M1', 'department' => 'Jabatan Kejuruteraan', 'c_date' => '2025-03-01 09:00:00'],
            ['asset_ID' => 'M1', 'department' => 'Jabatan Khidmat Pengurusan', 'c_date' => '2024-03-01 09:00:00'],
        ]);

        $response = $this->withSession([
            'Staff_ID' => 2,
            'last_activity' => time(),
        ])->get(route('report.index', [
            'section' => 'analisis',
            'department_year' => 2025,
            'department_month' => 0,
        ]));

        $response->assertDontSee('tidak menghantar sebarang aduan pada');
        $response->assertViewHas('jabatanTiadaAduan', fn ($departments): bool => $departments->all() === [
            'Jabatan Khidmat Pengurusan',
            'Jabatan Perbendaharaan',
            'Jabatan Perancangan Pembangunan Dan Landskap',
            'Jabatan Penilaian Dan Pengurusan Harta',
            'Jabatan Kesihatan Awam Dan Perlesenan',
        ]);
    }

    public function test_report_shows_empty_message_when_no_department_complaints_match_the_selected_month(): void
    {
        $this->travelTo('2026-11-04 12:00:00');
        $this->createReportTables();

        DB::table('staff')->insert([
            'Staff_ID' => 2,
            'Staff_Name' => 'Staf Semasa',
            'Staff_Position' => 'Pentadbir',
            'Staff_Status' => 'Aktif',
        ]);

        DB::table('complaint')->insert([
            ['asset_ID' => 'M1', 'department' => 'Jabatan Kejuruteraan', 'c_date' => '2025-03-01 09:00:00'],
        ]);

        $response = $this->withSession([
            'Staff_ID' => 2,
            'last_activity' => time(),
        ])->get(route('report.index', [
            'section' => 'analisis',
            'department_year' => 2025,
            'department_month' => 4,
        ]));

        $response->assertSee('Tiada aduan aset ICT direkodkan untuk');
        $response->assertSee('bulan April');
        $response->assertSee('2025.');
        $response->assertViewHas('aduanMengikutJabatan', fn ($departments): bool => $departments->isEmpty());
    }

    public function test_report_preserves_annual_maintenance_cost_and_highest_months_in_a_tie(): void
    {
        $this->travelTo('2026-11-04 12:00:00');
        $this->createReportTables();

        DB::table('staff')->insert([
            'Staff_ID' => 2,
            'Staff_Name' => 'Staf Semasa',
            'Staff_Position' => 'Pentadbir',
            'Staff_Status' => 'Aktif',
        ]);

        DB::table('maintenance')->insert([
            ['m_status' => 'Selesai', 'm_date' => '2025-01-15', 'm_cost' => 100.00],
            ['m_status' => 'Selesai', 'm_date' => '2025-02-15', 'm_cost' => 100.00],
            ['m_status' => 'Selesai', 'm_date' => '2025-03-15', 'm_cost' => 50.00],
            ['m_status' => 'Dalam Proses Penyelenggaraan', 'm_date' => '2025-04-15', 'm_cost' => 900.00],
            ['m_status' => 'Selesai', 'm_date' => '2026-01-15', 'm_cost' => 300.00],
        ]);

        $response = $this->withSession([
            'Staff_ID' => 2,
            'last_activity' => time(),
        ])->get(route('report.index', ['section' => 'analisis', 'maintenance_year' => 2025]));

        $response->assertSee('Apr: RM 900.00')
            ->assertDontSee('Jumlah kos penyelenggaraan aset ICT pada tahun')
            ->assertDontSee('Kos penyelenggaraan aset ICT paling tinggi')
            ->assertViewHas('jumlahKosTahunan', 1150.0)
            ->assertViewHas('kosBulananMaksimum', 900.0)
            ->assertViewHas('bulanKosTertinggi', fn ($months): bool => $months->all() === ['April']);

        // Kekalkan liputan apabila dua bulan mempunyai jumlah kos tertinggi yang sama.
        DB::table('maintenance')->where('m_date', '2025-02-15')->update(['m_cost' => 900.00]);

        $response = $this->get(route('report.index', ['section' => 'analisis', 'maintenance_year' => 2025]));
        $response->assertSee('Feb: RM 900.00')
            ->assertSee('Apr: RM 900.00')
            ->assertViewHas('jumlahKosTahunan', 1950.0)
            ->assertViewHas('bulanKosTertinggi', fn ($months): bool => $months->all() === ['Februari', 'April']);
    }

    public function test_report_explains_when_no_completed_maintenance_cost_is_recorded_for_the_year(): void
    {
        $this->travelTo('2026-11-04 12:00:00');
        $this->createReportTables();

        DB::table('staff')->insert([
            'Staff_ID' => 2,
            'Staff_Name' => 'Staf Semasa',
            'Staff_Position' => 'Pentadbir',
            'Staff_Status' => 'Aktif',
        ]);

        $response = $this->withSession([
            'Staff_ID' => 2,
            'last_activity' => time(),
        ])->get(route('report.index', ['section' => 'analisis', 'maintenance_year' => 2026]));

        $response->assertSee(
            'Tiada kos penyelenggaraan aset ICT yang direkodkan  untuk tahun 2026.'
        );
    }

    public function test_report_omits_complaints_with_missing_or_future_dates_from_age_groups(): void
    {
        $this->createReportTables();

        DB::table('staff')->insert([
            'Staff_ID' => 2,
            'Staff_Name' => 'Staf Semasa',
            'Staff_Position' => 'Pentadbir',
            'Staff_Status' => 'Aktif',
        ]);
        DB::table('asset')->insert([
            'asset_ID' => 'M1',
            'asset_name' => 'Komputer Makmal',
            'asset_category' => 'Hardware_Accessories',
        ]);
        DB::table('complaint')->insert([
            ['asset_ID' => 'M1', 'c_date' => now()->subDay()->toDateTimeString()],
            ['asset_ID' => 'M1', 'c_date' => now()->subDays(10)->toDateTimeString()],
            ['asset_ID' => 'M1', 'c_date' => now()->subDays(40)->toDateTimeString()],
            ['asset_ID' => 'M1', 'c_date' => null],
            ['asset_ID' => 'M1', 'c_date' => now()->addDay()->toDateTimeString()],
        ]);

        $response = $this->withSession([
            'Staff_ID' => 2,
            'last_activity' => time(),
        ])->get(route('report.index', ['section' => 'analisis']));

        $response->assertViewHas('aduanMengikutUmur', [
            '0–7 hari' => 1,
            '8–30 hari' => 1,
            'Lebih 30 hari' => 1,
        ]);
    }

    public function test_report_filters_unresolved_complaint_age_groups_by_selected_asset_category(): void
    {
        $this->travelTo('2026-11-04 12:00:00');
        $this->createReportTables();

        DB::table('staff')->insert([
            'Staff_ID' => 2,
            'Staff_Name' => 'Staf Semasa',
            'Staff_Position' => 'Pentadbir',
            'Staff_Status' => 'Aktif',
        ]);
        DB::table('asset')->insert([
            ['asset_ID' => 'M1', 'asset_name' => 'Komputer Utama', 'asset_category' => 'Hardware_Accessories'],
            ['asset_ID' => 'S1', 'asset_name' => 'Pelayan Utama', 'asset_category' => 'server'],
            ['asset_ID' => 'N1', 'asset_name' => 'Rangkaian Utama', 'asset_category' => 'network'],
        ]);

        $aduanBaru = DB::table('complaint')->insertGetId([
            'asset_ID' => 'M1',
            'c_date' => now()->subDays(3)->toDateTimeString(),
        ]);
        $aduanDalamProses = DB::table('complaint')->insertGetId([
            'asset_ID' => 'M1',
            'c_date' => now()->subDays(15)->toDateTimeString(),
        ]);
        $aduanLama = DB::table('complaint')->insertGetId([
            'asset_ID' => 'M1',
            'c_date' => now()->subDays(45)->toDateTimeString(),
        ]);
        $aduanSelesai = DB::table('complaint')->insertGetId([
            'asset_ID' => 'M1',
            'c_date' => now()->subDays(5)->toDateTimeString(),
        ]);
        DB::table('complaint')->insert([
            [
                'asset_ID' => 'S1',
                'c_date' => now()->subDays(2)->toDateTimeString(),
            ],
            [
                'asset_ID' => 'N1',
                'c_date' => now()->subDays(10)->toDateTimeString(),
            ],
        ]);

        DB::table('maintenance')->insert([
            ['asset_ID' => 'M1', 'c_ID' => $aduanBaru, 'm_status' => 'Baru'],
            ['asset_ID' => 'M1', 'c_ID' => $aduanDalamProses, 'm_status' => 'Baru'],
            ['asset_ID' => 'M1', 'c_ID' => $aduanDalamProses, 'm_status' => 'Dalam Proses Penyelenggaraan'],
            ['asset_ID' => 'M1', 'c_ID' => $aduanLama, 'm_status' => 'Baru'],
            ['asset_ID' => 'M1', 'c_ID' => $aduanSelesai, 'm_status' => 'Baru'],
            ['asset_ID' => 'M1', 'c_ID' => $aduanSelesai, 'm_status' => 'Selesai'],
            // Rekod tersalah paut tidak boleh menutup aduan lama bagi aset lain.
            ['asset_ID' => 'S1', 'c_ID' => $aduanLama, 'm_status' => 'Selesai'],
        ]);

        $response = $this->withSession([
            'Staff_ID' => 2,
            'last_activity' => time(),
        ])->get(route('report.index', ['section' => 'analisis', 'aging_category' => 'Hardware_Accessories']));

        $response->assertViewHas('kategoriUmurDipilih', 'Hardware_Accessories');
        $response->assertViewHas('aduanMengikutUmur', [
            '0–7 hari' => 1,
            '8–30 hari' => 1,
            'Lebih 30 hari' => 1,
        ]);
    }

    public function test_complaint_age_uses_calendar_day_boundaries_and_ignores_future_or_missing_dates(): void
    {
        $this->travelTo('2026-11-04 12:00:00');
        $this->createReportTables();
        DB::table('staff')->insert([
            'Staff_ID' => 2, 'Staff_Name' => 'Staf Semasa', 'Staff_Position' => 'Pentadbir', 'Staff_Status' => 'Aktif',
        ]);
        DB::table('asset')->insert(['asset_ID' => 'M1', 'asset_name' => 'Komputer', 'asset_category' => 'Hardware_Accessories']);

        foreach ([
            '2026-11-04 23:59:59', '2026-10-28 00:00:00', '2026-10-27 23:59:59',
            '2026-10-05 00:00:00', '2026-10-04 23:59:59', '2026-11-05 00:00:00', null,
        ] as $date) {
            DB::table('complaint')->insert(['asset_ID' => 'M1', 'c_date' => $date]);
        }

        $this->withSession(['Staff_ID' => 2, 'last_activity' => time()])
            ->get(route('report.index', ['section' => 'analisis']), ['X-Report-Fragment' => 'agingComplaintPanel'])
            ->assertOk()
            ->assertViewHas('aduanMengikutUmur', ['0–7 hari' => 2, '8–30 hari' => 2, 'Lebih 30 hari' => 1]);
    }

    public function test_report_counts_complaints_by_latest_maintenance_status(): void
    {
        $this->createReportTables();

        DB::table('staff')->insert([
            'Staff_ID' => 2,
            'Staff_Name' => 'Staf Semasa',
            'Staff_Position' => 'Pentadbir',
            'Staff_Status' => 'Aktif',
        ]);

        DB::table('asset')->insert([
            'asset_ID' => 'M1',
            'asset_name' => 'Komputer Makmal',
            'asset_category' => 'Hardware_Accessories',
        ]);

        $aduanBelumDiurus = DB::table('complaint')->insertGetId(['asset_ID' => 'M1']);
        $aduanBaru = DB::table('complaint')->insertGetId(['asset_ID' => 'M1']);
        $aduanDiproses = DB::table('complaint')->insertGetId(['asset_ID' => 'M1']);
        $aduanGantian = DB::table('complaint')->insertGetId(['asset_ID' => 'M1']);
        $aduanSelesai = DB::table('complaint')->insertGetId(['asset_ID' => 'M1']);
        $aduanStatusTerkini = DB::table('complaint')->insertGetId(['asset_ID' => 'M1']);
        $aduanDilupuskan = DB::table('complaint')->insertGetId(['asset_ID' => 'M1']);

        DB::table('maintenance')->insert([
            ['asset_ID' => 'M1', 'c_ID' => $aduanBaru, 'm_status' => 'Baru'],
            ['asset_ID' => 'M1', 'c_ID' => $aduanDiproses, 'm_status' => 'Dalam Proses Penyelenggaraan'],
            ['asset_ID' => 'M1', 'c_ID' => $aduanGantian, 'm_status' => 'Dalam Proses Gantian'],
            ['asset_ID' => 'M1', 'c_ID' => $aduanSelesai, 'm_status' => 'Selesai'],
            ['asset_ID' => 'M1', 'c_ID' => $aduanStatusTerkini, 'm_status' => 'Baru'],
            ['asset_ID' => 'M1', 'c_ID' => $aduanStatusTerkini, 'm_status' => 'Akan dijadualkan'],
            ['asset_ID' => 'M1', 'c_ID' => $aduanDilupuskan, 'm_status' => 'Dilupuskan'],
            ['asset_ID' => 'aset-lain', 'c_ID' => $aduanStatusTerkini, 'm_status' => 'Selesai'],
        ]);

        $response = $this->withSession([
            'Staff_ID' => 2,
            'last_activity' => time(),
        ])->get(route('report.index', ['section' => 'analisis']));

        $response->assertViewHas('dataCartaStatus', function ($categories): bool {
            return $categories->map(fn (array $category): array => [
                $category['label'],
                $category['counts'],
            ])->all() === [
                ['Perkakasan dan Aksesori', ['new' => 2, 'processing' => 3, 'completed' => 1, 'other' => 1]],
                ['Pelayan', ['new' => 0, 'processing' => 0, 'completed' => 0, 'other' => 0]],
                ['Rangkaian', ['new' => 0, 'processing' => 0, 'completed' => 0, 'other' => 0]],
            ];
        });
        $response->assertViewHas('jumlahAduanCartaStatus', 7);
        $response->assertSee('id="complaintStatusChart"', false);
        $response->assertSee('Belum diurus: 2 aduan');
        $response->assertSee('Sedang diproses: 3 aduan');
        $response->assertViewHas('statusCarta', [
            'new' => ['label' => 'Belum diurus', 'color' => '#64748b'],
            'processing' => ['label' => 'Sedang diproses', 'color' => '#3b82f6'],
            'completed' => ['label' => 'Siap', 'color' => '#22c55e'],
            'other' => ['label' => 'Lain-lain', 'color' => '#94a3b8'],
        ]);
    }

    public function test_report_header_displays_the_staff_role_instead_of_the_position(): void
    {
        $this->createReportTables();

        DB::table('staff')->insert([
            'Staff_ID' => 2,
            'Staff_Name' => 'Staf Semasa',
            'Staff_Position' => null,
            'Staff_Role' => 'Pentadbir',
            'Staff_Status' => 'Aktif',
        ]);

        $response = $this->withSession([
            'Staff_ID' => 2,
            'Staff_Position' => 'Jawatan Lama',
            'last_activity' => time(),
        ])->get(route('report.index'));

        $response->assertOk();
        $response->assertSee('<b>Pentadbir</b>', false);
        $response->assertDontSee('Jawatan Lama');
        $response->assertSessionMissing('Staff_Position');
    }

    public function test_asset_statistics_count_inventory_status_and_rank_units_from_the_asset_register(): void
    {
        $this->createReportTables();
        $this->travelTo('2026-11-18 09:00:00');
        DB::table('staff')->insert([
            'Staff_ID' => 2, 'Staff_Name' => 'Staf Semasa',
            'Staff_Position' => 'Pentadbir', 'Staff_Status' => 'Aktif',
        ]);
        foreach ([
            ['A1', 'Hardware_Accessories', 'Baik', 'Unit Tidak Terjejas'],
            ['A2', 'Hardware_Accessories', 'Bermasalah', 'Unit Teknikal'],
            ['N1', 'Rangkaian', 'Dalam Penyelenggaraan', ' unit teknikal '],
            ['N2', 'network', 'Dalam Penyelenggaraan', null],
            ['N3', 'network', null, null],
            ['S1', 'Pelayan', 'Dilupuskan', 'Unit Tidak Terjejas'],
            ['S2', 'server', 'Dalam Gantian', 'Unit Aset'],
            ['A3', 'Hardware_Accessories', 'Bermasalah', ' '],
            ['A4', 'Hardware_Accessories', 'Dalam Penyelenggaraan', null],
            ['A5', 'Hardware_Accessories', 'Dilupuskan', null],
            ['A6', 'Hardware_Accessories', 'Selesai', null],
            ['A7', 'Hardware_Accessories', 'Dalam Gantian', null],
            ['L1', 'license', 'Bermasalah', 'Unit Lesen'],
            ['DEL-POLAR', 'Hardware_Accessories', 'Dipadam', 'Unit Teknikal'],
        ] as [$assetId, $category, $status, $unit]) {
            DB::table('asset')->insert([
                'asset_ID' => $assetId, 'asset_name' => $assetId, 'asset_category' => $category,
                'asset_status' => $status, 'asset_sub_unit' => $unit,
            ]);
        }
        DB::table('complaint')->insert([
            ['asset_ID' => 'A2', 'department' => 'Jabatan Pengadu', 'c_date' => '2025-02-01 08:00:00'],
            ['asset_ID' => 'A2', 'department' => 'Jabatan Pengadu', 'c_date' => '2025-03-01 09:00:00'],
            ['asset_ID' => 'N1', 'department' => 'Jabatan Pengadu', 'c_date' => '2026-02-01 10:00:00'],
            ['asset_ID' => 'A1', 'department' => 'Jabatan Pengadu', 'c_date' => '2025-03-01 11:00:00'],
        ]);

        $response = $this->withSession(['Staff_ID' => 2, 'last_activity' => time()])
            ->get(route('report.index', ['section' => 'analisis']));

        $response->assertOk()
            ->assertViewHas('statusMengikutKategoriAset', function ($kategori): bool {
                $this->assertSame(['Hardware_Accessories' => 1, 'server' => 0, 'network' => 1], $kategori->map(fn (array $data): int => $data['lain'])->all());
                $this->assertSame([
                    'Hardware_Accessories' => ['Baik' => 1, 'Bermasalah' => 2, 'Dalam Penyelenggaraan' => 1, 'Dalam Gantian' => 1, 'Dilupuskan' => 1],
                    'server' => ['Baik' => 0, 'Bermasalah' => 0, 'Dalam Penyelenggaraan' => 0, 'Dalam Gantian' => 1, 'Dilupuskan' => 1],
                    'network' => ['Baik' => 0, 'Bermasalah' => 0, 'Dalam Penyelenggaraan' => 2, 'Dalam Gantian' => 0, 'Dilupuskan' => 0],
                ], $kategori->map(fn (array $data): array => $data['status']->pluck('jumlah', 'label')->all())->all());

                return true;
            })
            ->assertViewHas('unitAsetBermasalah', fn ($units): bool => $units->items() === [
                ['label' => 'Unit Teknikal', 'jumlah' => 2],
                ['label' => 'Unit Aset', 'jumlah' => 1],
            ])
            ->assertSeeInOrder(['>Perkakasan dan Aksesori</option>', '>Rangkaian</option>', '>Pelayan</option>', '>Lesen Perisian</option>'], false)
            ->assertSee('data-report-inventory-chart="assetInventoryStatus"', false)
            ->assertSee('data-report-inventory-chart="assetInventoryStatus-network"', false)
            ->assertSee('data-report-inventory-chart="assetInventoryStatus-server"', false)
            ->assertSee('class="report-table report-unit-table"', false)
            ->assertDontSee('data-report-static-chart="asset-issue-unit"', false);

        $filteredUrl = route('report.index', ['section' => 'analisis', 'unit_year' => '2025']);
        $this->get($filteredUrl)
            ->assertOk()
            ->assertViewHas('tahunUnitDipilih', '2025')
            ->assertViewHas('unitAsetBermasalah', fn ($units): bool => $units->items() === [
                ['label' => 'Unit Teknikal', 'jumlah' => 1],
            ]);
        $this->get($filteredUrl, ['X-Report-Fragment' => 'assetIssueUnitPanel'])
            ->assertOk()
            ->assertSee('value="2025" selected', false)
            ->assertDontSee('assetInventoryStatusHeading', false);

        // Buktikan kedudukan selepas sepuluh unit boleh dibaca dan penapis lain dikekalkan.
        foreach (range(1, 10) as $number) {
            $unit = sprintf('Unit Z%02d', $number);
            DB::table('asset')->insert([
                'asset_ID' => $unit, 'asset_name' => $unit, 'asset_category' => 'Hardware_Accessories',
                'asset_status' => 'Bermasalah', 'asset_sub_unit' => $unit,
            ]);
        }

        $firstPage = $this->get(route('report.index', ['section' => 'analisis', 'department_month' => 3]));
        $firstPage->assertOk()->assertSee('Unit 1 hingga 10 daripada 12')->assertDontSee('Unit Z10');
        $nextPageUrl = $firstPage->viewData('unitAsetBermasalah')->nextPageUrl();
        parse_str((string) parse_url($nextPageUrl, PHP_URL_QUERY), $nextPageQuery);
        $this->assertSame(['section' => 'analisis', 'department_month' => '3', 'unit_page' => '2'], $nextPageQuery);
        $this->assertSame('assetIssueUnitHeading', parse_url($nextPageUrl, PHP_URL_FRAGMENT));

        $this->get(route('report.index', $nextPageQuery))
            ->assertOk()
            ->assertSeeInOrder(['data-label="Kedudukan">11</td>', 'Unit Z09', 'data-label="Kedudukan">12</td>', 'Unit Z10'], false)
            ->assertSee('Unit 11 hingga 12 daripada 12');
    }

    public function test_license_status_uses_the_current_expiry_and_counts_each_registered_asset_once(): void
    {
        $this->createReportTables();
        $this->travelTo('2026-11-18 09:00:00');
        DB::table('staff')->insert([
            'Staff_ID' => 2, 'Staff_Name' => 'Staf Semasa',
            'Staff_Position' => 'Pentadbir', 'Staff_Status' => 'Aktif',
        ]);
        DB::table('asset')->insert([
            ['asset_ID' => 'L1', 'asset_name' => 'Lesen semasa', 'asset_category' => 'license'],
            ['asset_ID' => 'L2', 'asset_name' => 'Lesen tamat', 'asset_category' => 'Lesen Perisian'],
            ['asset_ID' => 'L3', 'asset_name' => 'Lesen lama', 'asset_category' => 'Lesen'],
            ['asset_ID' => 'L4', 'asset_name' => 'Lesen tanpa butiran', 'asset_category' => 'license'],
        ]);
        DB::table('license')->insert([
            ['License_ID' => 1, 'license_status' => 'Aktif', 'expiration_date' => '2026-11-17'],
            ['License_ID' => 2, 'license_status' => 'Tamat Tempoh', 'expiration_date' => '2026-11-18'],
            ['License_ID' => 3, 'license_status' => 'Tamat Tempoh', 'expiration_date' => null],
        ]);
        DB::table('asset_license')->insert([
            ['asset_ID' => 'L1', 'License_ID' => 1],
            ['asset_ID' => 'L1', 'License_ID' => 2],
            ['asset_ID' => 'L1', 'License_ID' => 2],
            ['asset_ID' => 'L2', 'License_ID' => 1],
            ['asset_ID' => 'L3', 'License_ID' => 3],
        ]);

        $this->withSession(['Staff_ID' => 2, 'last_activity' => time()])
            ->get(route('report.index', ['section' => 'analisis']))
            ->assertOk()
            ->assertViewHas('statusLesenIct', ['active' => 1, 'inactive' => 2, 'unknown' => 1])
            ->assertSee('Tiada aset direkodkan dalam lima status ini.')
            ->assertDontSee('data-report-inventory-chart=', false)
            ->assertSee('<option value="reportLicenseStatus">Lesen Perisian</option>', false)
            ->assertSee('<summary>Lihat data lesen tidak aktif</summary>', false)
            ->assertSee('Lesen tamat')
            ->assertDontSee('Lihat senarai lesen tidak aktif')
            ->assertSee('1 lesen belum mempunyai status yang dapat ditentukan.');
    }

    private function startDatabaseTestSession(array $attributes): Store
    {
        Schema::create('sessions', function (Blueprint $table): void {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity');
        });
        config(['session.driver' => 'database', 'session.connection' => 'sqlite', 'session.table' => 'sessions']);
        app('session')->forgetDrivers();
        $this->app->forgetInstance('session.store');

        $session = $this->databaseSession(str_repeat('Q', 40));
        $session->put($attributes);
        $session->save();

        return $session;
    }

    private function databaseSession(string $id): Store
    {
        $session = (new SessionManager($this->app))->driver('database');
        $session->setId($id);
        $session->start();

        return $session;
    }

    private function createReportTables(): void
    {
        Schema::create('asset', function (Blueprint $table): void {
            $table->string('asset_ID')->primary();
            $table->string('asset_name');
            $table->string('asset_category');
            $table->string('asset_type')->nullable();
            $table->string('asset_owner')->nullable();
            $table->decimal('asset_m_grandtotal', 14, 2)->default(0);
            $table->string('asset_status')->nullable();
            $table->string('asset_sub_unit')->nullable();
        });

        Schema::create('license', function (Blueprint $table): void {
            $table->increments('License_ID');
            $table->string('license_status')->nullable();
            $table->date('expiration_date')->nullable();
        });

        Schema::create('asset_license', function (Blueprint $table): void {
            $table->increments('asset_license_ID');
            $table->string('asset_ID');
            $table->unsignedInteger('License_ID')->nullable();
        });

        Schema::create('complaint', function (Blueprint $table): void {
            $table->increments('c_ID');
            $table->string('asset_ID');
            $table->string('department')->nullable();
            $table->dateTime('c_date')->nullable();
            $table->string('c_title')->nullable();
            $table->text('c_description')->nullable();
            $table->date('c_damage_date')->nullable();
            $table->string('nama')->nullable();
            $table->string('c_reporter_position')->nullable();
        });

        Schema::create('maintenance', function (Blueprint $table): void {
            $table->increments('m_ID');
            $table->unsignedInteger('c_ID')->nullable();
            $table->string('m_status')->nullable();
            $table->date('m_date')->nullable();
            $table->decimal('m_cost', 10, 2)->default(0);
            $table->string('asset_ID')->nullable();
            $table->unsignedInteger('Staff_ID')->nullable();
            $table->unsignedInteger('staff_review_by')->nullable();
            $table->decimal('previous_m_total', 14, 2)->nullable();
            $table->decimal('estimated_m_cost', 10, 2)->nullable();
            $table->text('staff_review')->nullable();
        });
        $migration = require database_path('migrations/2026_11_16_121226_create_generated_reports_table.php');
        $migration->up();

        Schema::create('staff', function (Blueprint $table): void {
            $table->string('Staff_Role')->default('Pentadbir Utama');
            $table->unsignedInteger('Staff_ID')->primary();
            $table->string('Staff_Name');
            $table->string('Staff_Position')->nullable();
            $table->string('Staff_Status');
        });

        Schema::create('staff_notification', function (Blueprint $table): void {
            $table->unsignedInteger('Staff_ID');
            $table->unsignedInteger('Notification_ID');
            $table->dateTime('read_at')->nullable();
        });

        Schema::create('notification', function (Blueprint $table): void {
            $table->increments('Notification_ID');
            $table->string('Notification_title');
            $table->text('Notification_desc');
            $table->dateTime('notification_date')->nullable();
            $table->unsignedInteger('c_ID')->nullable();
            $table->string('asset_ID')->nullable();
        });

        Schema::create('staff_notice', function (Blueprint $table): void {
            $table->unsignedInteger('Staff_ID');
            $table->unsignedInteger('Notice_ID');
            $table->string('isRead')->nullable();
        });

        Schema::create('notice', function (Blueprint $table): void {
            $table->unsignedInteger('Notice_ID')->primary();
            $table->string('Notice_name');
            $table->text('Notice_Description');
            $table->string('Notice_type');
            $table->dateTime('Notice_date')->nullable();
        });
    }
}
