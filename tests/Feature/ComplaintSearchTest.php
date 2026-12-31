<?php

namespace Tests\Feature;

use DOMDocument;
use DOMXPath;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class ComplaintSearchTest extends TestCase
{
    public function test_live_complaint_refresh_does_not_extend_the_staff_session(): void
    {
        $this->createSearchTables();
        $this->createSearchData();
        config(['session.staff_idle_timeout_minutes' => 30]);
        $headers = [
            'Accept' => '*/*',
            'X-Requested-With' => 'XMLHttpRequest',
            'X-Portal-Live-Refresh' => '1',
        ];
        $lastActivity = time() - 600;

        $this->withSession(['Staff_ID' => 1, 'last_activity' => $lastActivity])
            ->get(route('complaint.index'), $headers)
            ->assertOk()
            ->assertSee('id="complaintResults"', false)
            ->assertSee('id="complaintSummary"', false)
            ->assertDontSee('<html', false)
            ->assertCookieMissing(config('session.cookie'))
            ->assertCookieMissing('XSRF-TOKEN')
            ->assertSessionHas('last_activity', $lastActivity);

        $expiredActivity = time() - 1800;
        $this->withSession(['Staff_ID' => 1, 'last_activity' => $expiredActivity])
            ->get(route('complaint.index'), $headers)
            ->assertUnauthorized()
            ->assertCookieMissing(config('session.cookie'))
            ->assertSessionHas('last_activity', $expiredActivity);

        $this->get(route('complaint.index'))
            ->assertRedirect(route('login.form'))
            ->assertSessionMissing('Staff_ID');
    }

    #[TestWith([[], null, [43, 42]])]
    #[TestWith([['sort_by' => 'date'], 'descending', [42, 43]])]
    public function test_live_complaint_refresh_keeps_descending_order(array $filters, ?string $state, array $ids): void
    {
        $this->createSearchTables();
        $this->createSearchData();

        $response = $this->withSession(['Staff_ID' => 1, 'last_activity' => time()])
            ->get(route('complaint.index', ['sort' => 'desc'] + $filters), [
                'X-Requested-With' => 'XMLHttpRequest',
                'X-Portal-Live-Refresh' => '1',
            ])
            ->assertOk()
            ->assertSeeInOrder([
                'id="aduan-'.$ids[0].'"', '>01</a>',
                'id="aduan-'.$ids[1].'"', '>02</a>',
            ], false);

        if ($state === null) {
            $response->assertDontSee('aria-sort=', false);
        } else {
            $response->assertSee('aria-sort="'.$state.'"', false);
        }
    }

    public function test_complaint_list_uses_only_the_latest_maintenance_for_the_same_asset(): void
    {
        $this->createSearchTables();
        $this->createSearchData();
        DB::table('maintenance')->where('c_ID', 42)->update(['m_status' => 'Akan dijadualkan']);
        $latestId = DB::table('maintenance')->insertGetId([
            'c_ID' => 42,
            'asset_ID' => 'ASET-CARI-UNIK',
            'm_status' => 'Dalam Proses Gantian',
            'Staff_ID' => 1,
        ]);
        DB::table('maintenance')->insert([
            ['c_ID' => 42, 'asset_ID' => 'ASET-STATUS-DEFAULT', 'm_status' => 'Selesai'],
            ['c_ID' => 43, 'asset_ID' => 'ASET-CARI-UNIK', 'm_status' => 'Selesai'],
        ]);
        $this->withSession(['Staff_ID' => 1, 'last_activity' => time()]);

        $processingUrl = route('complaint.index', ['status' => 'processing']);
        $processing = $this->get($processingUrl)->assertOk()->viewData('complaints');
        $this->assertSame(1, $processing->total());
        $this->assertSame((int) $latestId, (int) $processing->sole()->maintenance_id);

        $new = $this->get(route('complaint.index', ['status' => 'new']))->assertOk()->viewData('complaints')->sole();
        $this->assertSame(43, (int) $new->c_ID);
        $this->assertNull($new->maintenance_id);

        foreach (['Akan dijadualkan', 'JuruteknikCariUnik'] as $oldSearch) {
            $results = $this->get(route('complaint.index', ['q' => $oldSearch]))->assertOk()->viewData('complaints');
            $this->assertSame(0, $results->total());
        }
        $search = $this->get(route('complaint.index', ['q' => 'Pengguna Ujian']))->assertOk()->viewData('complaints');
        $this->assertSame(42, (int) $search->sole()->c_ID);

        DB::table('maintenance')->where('m_ID', $latestId)->update(['m_status' => 'Selesai']);
        $completed = $this->get(route('complaint.index', ['status' => 'completed']))->assertOk()->viewData('complaints');
        $this->assertSame((int) $latestId, (int) $completed->sole()->maintenance_id);
        $this->get($processingUrl, [
            'X-Requested-With' => 'XMLHttpRequest',
            'X-Portal-Live-Refresh' => '1',
        ])->assertOk()
            ->assertSee('id="complaintResults"', false)
            ->assertDontSee('id="aduan-42"', false);
    }

    public function test_complaint_details_include_status_history_from_all_matching_maintenance_records(): void
    {
        $this->createSearchTables();
        $this->createSearchData();

        $latest = DB::table('maintenance')->insertGetId([
            'c_ID' => 42, 'asset_ID' => 'ASET-CARI-UNIK', 'm_status' => 'Selesai',
        ]);
        $otherAsset = DB::table('maintenance')->insertGetId([
            'c_ID' => 42, 'asset_ID' => 'ASET-STATUS-DEFAULT', 'm_status' => 'Selesai',
        ]);
        $otherComplaint = DB::table('maintenance')->insertGetId([
            'c_ID' => 43, 'asset_ID' => 'ASET-STATUS-DEFAULT', 'm_status' => 'Selesai',
        ]);
        $changedAt = '2026-10-20 09:00:00';
        DB::table('maintenance_status_history')->insert([
            ['maintenance_id' => 1, 'status_to' => 'Dalam Proses Penyelenggaraan', 'changed_at' => $changedAt, 'change_type' => 'status'],
            ['maintenance_id' => $latest, 'status_to' => 'Selesai', 'changed_at' => $changedAt, 'change_type' => 'status_and_details'],
            ['maintenance_id' => $latest, 'status_to' => 'Butiran sahaja', 'changed_at' => $changedAt, 'change_type' => 'details'],
            ['maintenance_id' => $otherAsset, 'status_to' => 'Sejarah aset lain', 'changed_at' => $changedAt, 'change_type' => 'status'],
            ['maintenance_id' => $otherComplaint, 'status_to' => 'Sejarah aduan lain', 'changed_at' => $changedAt, 'change_type' => 'status'],
        ]);

        $response = $this->withSession(['Staff_ID' => 1, 'last_activity' => time()])
            ->get(route('complaint.index', ['status' => 'completed', 'q' => 'AD-0042']))
            ->assertOk()
            ->assertSee('data-complaint-history-url="'.e(route('complaint.history', 42)).'"', false)
            ->assertDontSeeText('Rekod perkembangan status: (3)')
            ->assertDontSeeText('StatusCariUnik');

        $complaints = $response->viewData('complaints');
        $this->assertSame(1, $complaints->total());
        $this->assertSame('Selesai', $complaints->sole()->m_status);

        $history = $this->get(route('complaint.history', 42))->assertOk()
            ->assertSeeText('Rekod perkembangan status: (3)')
            ->assertSeeText('StatusCariUnik')
            ->assertDontSeeText('Butiran sahaja')
            ->assertDontSeeText('Sejarah aset lain')
            ->assertDontSeeText('Sejarah aduan lain');
        $this->assertSame(['StatusCariUnik', 'Dalam Proses Penyelenggaraan', 'Selesai'], $history->viewData('auditHistory')->pluck('status_to')->all());
    }

    public function test_complaint_history_requires_an_active_session_and_does_not_extend_it(): void
    {
        $this->createSearchTables();
        $this->createSearchData();
        config(['session.staff_idle_timeout_minutes' => 15]);
        $url = route('complaint.history', 42);
        $this->get($url)->assertUnauthorized();
        $this->withSession(['Staff_ID' => 1, 'last_activity' => time() - 900])->get($url)->assertUnauthorized();

        $activity = time() - 60;
        $this->withSession(['Staff_ID' => 1, 'last_activity' => $activity]);
        $history = $this->get($url)->assertOk()->assertSee('data-complaint-history-content', false);
        $this->assertStringContainsString('no-store', $history->headers->get('Cache-Control'));
        $history->assertCookieMissing(config('session.cookie'))->assertSessionHas('last_activity', $activity);
        $this->get(route('complaint.history', 43))->assertOk()->assertSeeText('Tiada rekod perkembangan status.');
        $this->get(route('complaint.history', 999))->assertNotFound();
    }

    public function test_live_complaint_list_payload_does_not_grow_with_history(): void
    {
        $this->createSearchTables();
        $this->createSearchData();
        $this->withSession(['Staff_ID' => 1, 'last_activity' => time()]);
        $headers = ['X-Requested-With' => 'XMLHttpRequest', 'X-Portal-Live-Refresh' => '1'];
        $url = route('complaint.index');
        $before = $this->get($url, $headers)->assertOk()->getContent();

        DB::table('maintenance_status_history')->insert(array_fill(0, 100, [
            'maintenance_id' => 1, 'status_from' => 'Baru', 'status_to' => 'Akan dijadualkan',
            'changed_at' => '2026-10-20 09:00:00', 'change_type' => 'status',
        ]));

        $after = $this->get($url, $headers)->assertOk()->getContent();
        $this->assertSame($before, $after);
        $this->get(route('complaint.history', 42))->assertOk()->assertSeeText('Rekod perkembangan status: (101)');
    }

    public function test_complaint_table_row_and_asset_link_open_its_asset_details_and_selected_complaint(): void
    {
        $this->createSearchTables();
        $this->createSearchData();

        $response = $this->withSession([
            'Staff_ID' => 1,
            'Staff_Position' => 'Ketua Unit Teknologi Maklumat',
            'last_activity' => time(),
        ])->get(route('complaint.index'));

        $assetUrl = route('asset.index', [
            'category' => 'Hardware_Accessories',
            'open_asset' => 'ASET-CARI-UNIK',
            'detail_complaint_id' => ['ASET-CARI-UNIK' => '42'],
        ]);
        $escapedAssetUrl = e($assetUrl);
        $mobileAssetUrl = route('asset.index', [
            'category' => 'Hardware_Accessories',
            'open_asset' => 'ASET-CARI-UNIK',
            'detail_complaint_id' => ['ASET-CARI-UNIK' => '42'],
            'detail_tab' => 'asset',
        ]);
        $mobileAssetUrlWithoutMaintenance = route('asset.index', [
            'category' => 'Hardware_Accessories',
            'open_asset' => 'ASET-STATUS-DEFAULT',
            'detail_tab' => 'asset',
        ]);

        $response->assertSee('data-asset-url="'.$escapedAssetUrl.'"', false);
        $response->assertSee('href="'.$escapedAssetUrl.'"', false);
        $response->assertSee('data-mobile-asset-url="'.e($mobileAssetUrl).'"', false);
        $response->assertSee('data-mobile-asset-url="'.e($mobileAssetUrlWithoutMaintenance).'"', false);
        $response->assertSee('<table class="complaint-table"', false);
        $response->assertSee('class="complaint-number">Bil.</th>', false);
        $response->assertSee('href="'.$escapedAssetUrl.'">01</a>', false);
        $response->assertSee('aria-controls="butiran-aduan-42"', false);
        $response->assertSee('aria-haspopup="dialog"', false);
        $response->assertSee('id="butiran-aduan-42"', false);
    }

    public function test_completed_complaint_link_opens_asset_in_its_actual_category(): void
    {
        $this->createSearchTables();
        $this->createSearchData();
        DB::table('asset')
            ->where('asset_ID', 'ASET-CARI-UNIK')
            ->update(['asset_category' => 'network']);
        DB::table('maintenance')
            ->where('c_ID', 42)
            ->update(['m_status' => 'Selesai']);

        $response = $this->withSession([
            'Staff_ID' => 1,
            'Staff_Position' => 'Ketua Unit Teknologi Maklumat',
            'last_activity' => time(),
        ])->get(route('complaint.index', ['status' => 'completed']));

        $assetUrl = route('asset.index', [
            'category' => 'network',
            'open_asset' => 'ASET-CARI-UNIK',
            'detail_complaint_id' => ['ASET-CARI-UNIK' => '42'],
        ]);
        $escapedAssetUrl = e($assetUrl);

        $response->assertSee('data-asset-url="'.$escapedAssetUrl.'"', false);
        $response->assertSee('href="'.$escapedAssetUrl.'"', false);
    }

    public function test_schedule_date_is_read_only_and_visible_for_scheduled_complaints(): void
    {
        $this->createSearchTables();
        $this->createSearchData();
        DB::table('maintenance_status_history')->delete();
        DB::table('maintenance')
            ->where('c_ID', 42)
            ->update(['m_status' => 'Baru']);

        $newComplaintResponse = $this->withSession([
            'Staff_ID' => 1,
            'Staff_Position' => 'Ketua Unit Teknologi Maklumat',
            'last_activity' => time(),
        ])->get(route('complaint.index'));

        $newComplaintResponse->assertDontSee('name="m_status"', false);
        $newComplaintResponse->assertDontSee('Tarikh dijadualkan:', false);

        $maintenanceId = DB::table('maintenance')
            ->where('c_ID', 42)
            ->value('m_ID');
        DB::table('maintenance')->where('c_ID', 42)->update([
            'm_status' => 'Akan dijadualkan',
        ]);
        DB::table('maintenance_status_history')->insert([
            'maintenance_id' => $maintenanceId,
            'status_from' => 'Baru',
            'status_to' => 'Akan dijadualkan',
            'scheduled_date_to' => '2026-10-15',
            'changed_at' => '2026-10-11 12:00:00',
        ]);
        DB::table('maintenance_status_history')->insert([
            'maintenance_id' => $maintenanceId,
            'change_type' => 'details',
            'status_from' => 'Akan dijadualkan',
            'status_to' => 'Akan dijadualkan',
            'm_date_from' => '2026-10-10',
            'm_date_to' => '2026-10-12',
            'm_cost_from' => 100,
            'm_cost_to' => 200,
            'changed_at' => '2026-10-11 12:01:00',
        ]);

        $scheduledComplaintResponse = $this->withSession([
            'Staff_ID' => 1,
            'Staff_Position' => 'Ketua Unit Teknologi Maklumat',
            'last_activity' => time(),
        ])->get(route('complaint.index'));

        $scheduledComplaintResponse->assertDontSee('name="m_status"', false);
        $scheduledComplaintResponse->assertSee('Tarikh dijadualkan: 15/10/2026', false);
        $this->get(route('complaint.history', 42))->assertOk()->assertSee('Rekod perkembangan status: (1)');
    }

    public function test_non_scheduled_complaints_are_read_only_in_the_complaint_list(): void
    {
        $this->createSearchTables();
        $this->createSearchData();
        DB::table('staff')
            ->where('Staff_ID', 1)
            ->update(['Staff_Position' => 'Pegawai']);
        $maintenanceId = DB::table('maintenance')
            ->where('c_ID', 42)
            ->value('m_ID');
        DB::table('maintenance')->where('c_ID', 42)->update(['m_status' => 'Selesai']);
        DB::table('maintenance_status_history')->insert([
            'maintenance_id' => $maintenanceId,
            'status_from' => 'Akan dijadualkan',
            'status_to' => 'Selesai',
            'scheduled_date_to' => '2026-10-07',
            'changed_at' => '2026-10-11 12:00:00',
        ]);

        $session = [
            'Staff_ID' => 1,
            'Staff_Position' => 'Pegawai',
            'last_activity' => time(),
        ];
        $completedComplaintResponse = $this->withSession($session)->get(route('complaint.index'));

        $completedComplaintResponse->assertSee('Selesai');
        $completedComplaintResponse->assertDontSee('name="m_status"', false);

        DB::table('maintenance')
            ->where('c_ID', 42)
            ->update(['m_status' => 'Akan dijadualkan']);

        $scheduledComplaintResponse = $this->withSession($session)->get(route('complaint.index'));

        $scheduledComplaintResponse->assertSee('Tarikh dijadualkan: 07/10/2026', false);
    }

    public function test_complaint_status_and_maintenance_date_are_read_only_in_complaint_list(): void
    {
        $this->createSearchTables();
        $this->createSearchData();
        DB::table('maintenance')
            ->where('c_ID', 42)
            ->update([
                'm_status' => 'Dalam Proses Penyelenggaraan',
                'm_date' => '2026-10-12',
            ]);

        $response = $this->withSession([
            'Staff_ID' => 1,
            'Staff_Position' => 'Ketua Unit Teknologi Maklumat',
            'last_activity' => time(),
        ])->get(route('complaint.index'));

        $response->assertSee('Dalam Proses Penyelenggaraan');
        $response->assertDontSee('name="m_status"', false);
        $response->assertDontSee('name="m_date"', false);
        $response->assertSee('Tarikh:');
        $response->assertSee('12/10/2026');
    }

    public function test_maintenance_details_are_displayed_and_cost_is_not_editable(): void
    {
        $this->createSearchTables();
        $this->createSearchData();
        DB::table('maintenance')
            ->where('c_ID', 42)
            ->update([
                'm_date' => '2026-10-10',
                'm_cost' => '50.00',
            ]);

        $response = $this->withSession([
            'Staff_ID' => 1,
            'Staff_Position' => 'Ketua Unit Teknologi Maklumat',
            'last_activity' => time(),
        ])->get(route('complaint.index'));

        $response->assertSee('Maklumat penyelenggaraan:');
        $response->assertSee('10/10/2026');
        $response->assertSee('RM 50.00');
        $this->assertMatchesRegularExpression(
            '/<div class="complaint-status-maintenance">.*?Status:.*?Maklumat penyelenggaraan:.*?Kos:/s',
            $response->getContent()
        );
        $response->assertDontSee('name="m_cost"', false);
    }

    public function test_search_matches_complaint_details_status_technician_identifier_and_date(): void
    {
        $this->createSearchTables();
        $this->createSearchData();

        foreach ([
            'TajukCariUnik',
            'PengaduCariUnik',
            'JabatanCariUnik',
            'DeskripsiCariUnik',
            'ASET-CARI-UNIK',
            'NamaAsetCariUnik',
            'StatusCariUnik',
            'JuruteknikCariUnik',
            '2026',
            '06/10/2026',
            'AD-0042',
        ] as $keyword) {
            $response = $this->withSession([
                'Staff_ID' => 1,
                'Staff_Position' => 'Ketua Unit Teknologi Maklumat',
                'last_activity' => time(),
            ])->get(route('complaint.index', ['q' => $keyword]));

            $complaints = $response->viewData('complaints');

            $this->assertSame(1, $complaints->total(), $keyword);
            $this->assertSame(42, (int) $complaints->first()->c_ID, $keyword);
            $response->assertSee('data-complaint-history-url="'.e(route('complaint.history', 42)).'"', false);
            $response->assertDontSee('Catatan:');
        }

        $defaultStatusResponse = $this->withSession([
            'Staff_ID' => 1,
            'Staff_Position' => 'Ketua Unit Teknologi Maklumat',
            'last_activity' => time(),
        ])->get(route('complaint.index', ['q' => 'Baru']));

        $complaints = $defaultStatusResponse->viewData('complaints');

        $this->assertSame(1, $complaints->total(), 'Baru');
        $this->assertSame(43, (int) $complaints->first()->c_ID, 'Baru');

        $this->get(route('complaint.index', ['q' => ['Baru']]))
            ->assertOk()
            ->assertViewHas('carian', '');
    }

    #[TestWith([null])]
    #[TestWith(['desc'])]
    #[TestWith(['desc', 'title'])]
    public function test_complaint_list_shows_ten_records_and_keeps_search_filters_in_pagination(?string $sort, ?string $sortBy = null): void
    {
        $this->createSearchTables();
        $this->createSearchData();

        for ($complaintId = 44; $complaintId <= 54; $complaintId++) {
            DB::table('complaint')->insert([
                'c_ID' => $complaintId,
                'nama' => 'Pengadu pagination',
                'department' => 'Jabatan pagination',
                'c_title' => 'Aduan pagination',
                'c_description' => 'Rekod untuk menguji senarai aduan.',
                'c_date' => '2026-10-'.str_pad((string) (55 - $complaintId), 2, '0', STR_PAD_LEFT).' 10:00:00',
                'asset_ID' => 'ASET-CARI-UNIK',
            ]);
        }

        $session = [
            'Staff_ID' => 1,
            'Staff_Position' => 'Ketua Unit Teknologi Maklumat',
            'last_activity' => time(),
        ];
        $filters = ['q' => 'pagination', 'status' => 'all'];
        if ($sort !== null) {
            $filters['sort'] = $sort;
        }
        if ($sortBy !== null) {
            $filters['sort_by'] = $sortBy;
        }

        $firstPageResponse = $this->withSession($session)
            ->get(route('complaint.index', $filters));
        $firstPageComplaints = $firstPageResponse->viewData('complaints');

        $this->assertSame(10, $firstPageComplaints->perPage());
        $this->assertSame(10, $firstPageComplaints->count());
        $this->assertSame(11, $firstPageComplaints->total());
        $expectedIds = $sort === 'desc' ? range(54, 45) : range(44, 53);
        $this->assertSame($expectedIds, $firstPageComplaints->pluck('c_ID')->map(fn ($id): int => (int) $id)->all());
        $firstPageResponse->assertSeeText('Papar 1 hingga 10 daripada 11 jumlah keseluruhan rekod');
        $firstPageResponse->assertSeeText('1 daripada 2 halaman');
        $firstPageResponse->assertSee('aria-label="Halaman sebelumnya" aria-disabled="true"', false);
        $firstPageResponse->assertSee('href="'.e(route('complaint.index', $filters + ['page' => 2])).'"', false);
        $firstPageResponse->assertSee('data-results-target="complaintResults"', false);
        $firstPageResponse->assertSee('data-auto-submit-query', false);
        $firstPageResponse->assertSee('data-auto-submit-filter', false);
        $firstPageResponse->assertSee('data-async-results', false);
        $firstPageResponse->assertSee('data-pagination-toggle', false);
        $firstPageResponse->assertSee('data-page-url="'.e(route('complaint.index', $filters + ['page' => 1])).'"', false);
        $firstPageResponse->assertSee('max="2"', false);
        $firstPageResponse->assertDontSee('record-pagination-jump-submit', false);
        $firstPageResponse->assertDontSee('<b>Carian</b>', false);
        $firstPageResponse->assertDontSee('<b>Kembali</b>', false);

        if ($sort === 'desc') {
            $firstPageResponse->assertDontSee('<select name="sort"', false);
            $firstPageResponse->assertSee('type="hidden" name="sort" value="desc"', false);
        }

        $secondPageResponse = $this->withSession($session)
            ->get(route('complaint.index', $filters + ['page' => 2]));

        $secondPageResponse->assertSeeText('Papar 11 hingga 11 daripada 11 jumlah keseluruhan rekod');
        $secondPageResponse->assertSee('>11</a>', false);
        $this->assertSame($sort === 'desc' ? 44 : 54, (int) $secondPageResponse->viewData('complaints')->first()->c_ID);
        $secondPageResponse->assertSeeText('2 daripada 2 halaman');
        $secondPageResponse->assertSee('aria-label="Halaman sebelumnya"', false);
    }

    #[TestWith(['Tajuk Aduan', [42, 43], [43, 42]])]
    #[TestWith(['Kod Aset', [42, 43], [43, 42]])]
    #[TestWith(['Tarikh Aduan', [43, 42], [42, 43]])]
    #[TestWith(['Status', [43, 42], [43, 42]])]
    public function test_complaint_column_links_cycle_through_three_sort_states(string $label, array $ascending, array $descending): void
    {
        $this->createSearchTables();
        $this->createSearchData();
        $this->withSession(['Staff_ID' => 1, 'last_activity' => time()]);

        $response = $this->get(route('complaint.index', ['per_page' => 25]))->assertOk();
        $response->assertDontSee('aria-sort=', false);

        foreach ([
            ["Susun {$label} menaik", 'ascending', $ascending],
            ["Susun {$label} menurun", 'descending', $descending],
            ["Kembali ke susunan asal daripada {$label}", null, [42, 43]],
        ] as [$action, $state, $ids]) {
            $document = new DOMDocument;
            $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
            $xpath = new DOMXPath($document);
            $href = $xpath->evaluate('string(//thead//a[@aria-label="'.$action.'"]/@href)');
            $mobileHref = $xpath->evaluate('string(//*[@id="complaintResults"]//nav[@aria-label="Susun senarai aduan"]/a[@aria-label="'.$action.'"]/@href)');
            $this->assertNotSame('', $href);
            $this->assertSame($href, $mobileHref);

            $response = $this->get($href)->assertOk();
            $complaints = $response->viewData('complaints');
            $this->assertSame($ids, $complaints->pluck('c_ID')->map(fn ($id): int => (int) $id)->all());
            $this->assertSame(1, $complaints->currentPage());
            $this->assertSame(25, $complaints->perPage());

            if ($state === null) {
                $response->assertDontSee('aria-sort=', false);
            } else {
                $response->assertSee('aria-sort="'.$state.'"', false);
            }
        }
    }

    public function test_complaint_status_sort_follows_workflow_in_both_directions(): void
    {
        $this->createSearchTables();
        $this->createSearchData();

        // Data ujian. Susunan ID sengaja berbeza daripada urutan aliran kerja.
        DB::table('maintenance')->where('c_ID', 42)->update(['m_status' => 'Baru']);
        DB::table('maintenance')->insert([
            'c_ID' => 43,
            'asset_ID' => 'ASET-STATUS-DEFAULT',
            'm_status' => 'Selesai',
        ]);

        foreach ([
            44 => 'Dalam Proses Gantian',
            45 => 'Akan dijadualkan',
            46 => 'Dalam Proses Penyelenggaraan',
            47 => null,
            48 => 'Dilupuskan',
        ] as $id => $status) {
            DB::table('complaint')->insert([
                'c_ID' => $id,
                'nama' => 'Pengadu Ujian',
                'department' => 'Jabatan Ujian',
                'c_title' => 'Aduan '.$id,
                'c_description' => 'Ujian susunan status.',
                'c_date' => '2026-10-06 10:00:00',
                'asset_ID' => 'ASET-CARI-UNIK',
            ]);

            if ($status !== null) {
                DB::table('maintenance')->insert([
                    'c_ID' => $id,
                    'asset_ID' => 'ASET-CARI-UNIK',
                    'm_status' => $status,
                ]);
            }
        }

        $this->withSession(['Staff_ID' => 1, 'last_activity' => time()]);

        foreach ([
            'asc' => [42, 47, 45, 46, 44, 43, 48],
            'desc' => [43, 44, 46, 45, 47, 42, 48],
        ] as $direction => $expectedIds) {
            $response = $this->get(route('complaint.index', [
                'sort_by' => 'status',
                'sort' => $direction,
            ]))->assertOk();

            $actualIds = $response->viewData('complaints')
                ->pluck('c_ID')
                ->map(fn ($id): int => (int) $id)
                ->all();

            $this->assertSame($expectedIds, $actualIds);
        }
    }

    public function test_complaint_list_rejects_an_unsupported_sort_column(): void
    {
        $this->createSearchTables();
        $this->createSearchData();

        $this->withSession(['Staff_ID' => 1, 'last_activity' => time()])
            ->getJson(route('complaint.index', ['sort_by' => 'department']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('sort_by');
    }

    #[TestWith([10])]
    #[TestWith([25])]
    #[TestWith([50])]
    #[TestWith([100])]
    public function test_complaint_page_size_keeps_filters_and_notification_position(int $pageSize): void
    {
        $this->createSearchTables();
        $this->createSearchData();

        DB::table('complaint')->insert(array_map(fn (int $id): array => [
            'c_ID' => $id,
            'nama' => 'Pengadu ujian',
            'department' => 'Jabatan ujian',
            'c_title' => 'Ujian saiz halaman',
            'c_description' => 'Rekod untuk pagination.',
            'c_date' => '2026-12-01 10:00:00',
            'asset_ID' => 'ASET-CARI-UNIK',
        ], range(101, 203)));

        $session = ['Staff_ID' => 1, 'last_activity' => time()];
        $filters = ['q' => 'saiz halaman', 'status' => 'new', 'sort' => 'desc'];
        $requestFilters = $filters + ['per_page' => $pageSize];
        $linkFilters = $pageSize === 10 ? $filters : $requestFilters;

        $response = $this->withSession($session)
            ->get(route('complaint.index', $requestFilters))
            ->assertOk()
            ->assertSee('href="'.e(route('complaint.index', $linkFilters + ['page' => 2])).'"', false)
            ->assertSee('data-page-url="'.e(route('complaint.index', $linkFilters + ['page' => 1])).'"', false)
            ->assertSee('name="per_page" form="complaint-search-form"', false);

        $this->assertSame($pageSize, $response->viewData('complaints')->perPage());
        $this->assertSame($pageSize, $response->viewData('complaints')->count());
        $this->assertMatchesRegularExpression(
            '/<option value="'.$pageSize.'"\s+selected(?:="selected")?>'.$pageSize.'<\/option>/',
            $response->getContent()
        );

        $targetId = 203 - $pageSize;
        $nextPage = $this->withSession($session)
            ->get(route('complaint.index', $linkFilters + ['page' => 2]))
            ->assertOk();
        $this->assertSame($targetId, (int) $nextPage->viewData('complaints')->first()->c_ID);

        $notification = $this->withSession($session)
            ->get(route('complaint.index', ['goto' => $targetId, 'sort' => 'desc', 'per_page' => $pageSize]))
            ->assertOk()
            ->assertSee('class="complaint-table-row sasaran"', false);
        $this->assertSame(2, $notification->viewData('complaints')->currentPage());
        $this->assertSame($targetId, (int) $notification->viewData('complaints')->first()->c_ID);
    }

    #[TestWith(['1000'])]
    #[TestWith([['25']])]
    public function test_invalid_complaint_page_size_uses_the_ten_record_default(string|array $pageSize): void
    {
        $this->createSearchTables();
        $this->createSearchData();

        $response = $this->withSession(['Staff_ID' => 1, 'last_activity' => time()])
            ->get(route('complaint.index', ['per_page' => $pageSize]))
            ->assertOk();

        $this->assertSame(10, $response->viewData('complaints')->perPage());
    }

    #[TestWith([42])]
    #[TestWith([999])]
    public function test_notification_target_clears_search_and_status_filters(int $complaintId): void
    {
        $this->createSearchTables();
        $this->createSearchData();

        $response = $this->withSession(['Staff_ID' => 1, 'last_activity' => time()])
            ->get(route('complaint.index', [
                'goto' => $complaintId,
                'q' => 'tiada hasil',
                'status' => 'completed',
            ]))->assertOk();

        $this->assertSame('', $response->viewData('carian'));
        $this->assertSame('all', $response->viewData('statusFilter'));
        $this->assertSame(2, $response->viewData('complaints')->total());
        $this->assertSame(1, $response->viewData('complaints')->currentPage());
    }

    #[TestWith([108, null])]
    #[TestWith([100, 'desc'])]
    public function test_notification_goto_uses_the_same_ten_records_per_page_logic(int $complaintIdToOpen, ?string $sort): void
    {
        $this->createSearchTables();
        $this->createSearchData();

        for ($complaintId = 100; $complaintId <= 110; $complaintId++) {
            DB::table('complaint')->insert([
                'c_ID' => $complaintId,
                'nama' => 'Pengadu goto',
                'department' => 'Jabatan goto',
                'c_title' => 'Aduan goto',
                'c_description' => 'Ujian halaman aduan dari notifikasi.',
                'c_date' => '2026-12-'.str_pad((string) ($complaintId - 99), 2, '0', STR_PAD_LEFT).' 10:00:00',
                'asset_ID' => 'ASET-CARI-UNIK',
            ]);
        }

        DB::table('maintenance')->insert([
            ['c_ID' => $complaintIdToOpen, 'asset_ID' => 'ASET-CARI-UNIK', 'm_status' => 'Akan dijadualkan'],
            ['c_ID' => $complaintIdToOpen, 'asset_ID' => 'ASET-CARI-UNIK', 'm_status' => 'Selesai'],
        ]);

        $parameters = ['goto' => $complaintIdToOpen, 'sort_by' => 'title'];
        if ($sort !== null) {
            $parameters['sort'] = $sort;
        }

        $response = $this->withSession([
            'Staff_ID' => 1,
            'Staff_Position' => 'Ketua Unit Teknologi Maklumat',
            'last_activity' => time(),
        ])->get(route('complaint.index', $parameters));

        $complaints = $response->viewData('complaints');

        $response->assertViewHas('sortBy', null)->assertDontSee('aria-sort=', false);
        $this->assertSame(13, $complaints->total());
        $this->assertSame(2, $complaints->currentPage());
        $this->assertContains(
            $complaintIdToOpen,
            $complaints->pluck('c_ID')->map(fn ($id): int => (int) $id)->all()
        );
        $this->assertMatchesRegularExpression('/class="complaint-table-row sasaran"\s+id="aduan-'.$complaintIdToOpen.'"/', $response->getContent());
        $this->assertSame(1, substr_count($response->getContent(), 'class="complaint-table-row sasaran"'));
    }

    private function createSearchTables(): void
    {
        Schema::create('staff', function (Blueprint $table): void {
            $table->unsignedInteger('Staff_ID')->primary();
            $table->string('Staff_Name');
            $table->string('Staff_Position');
            $table->string('Email')->nullable();
            $table->string('PhoneNo')->nullable();
            $table->string('Staff_Status');
        });

        Schema::create('staff_notification', function (Blueprint $table): void {
            $table->unsignedInteger('Staff_ID');
            $table->unsignedInteger('Notification_ID');
            $table->timestamp('read_at')->nullable();
        });

        Schema::create('notification', function (Blueprint $table): void {
            $table->unsignedInteger('Notification_ID')->primary();
            $table->string('Notification_title');
            $table->text('Notification_desc');
            $table->timestamp('notification_date')->nullable();
            $table->unsignedInteger('c_ID')->nullable();
            $table->string('asset_ID')->nullable();
        });

        Schema::create('staff_notice', function (Blueprint $table): void {
            $table->unsignedInteger('Staff_ID');
            $table->unsignedInteger('Notice_ID');
            $table->string('isRead');
        });

        Schema::create('notice', function (Blueprint $table): void {
            $table->increments('Notice_ID');
            $table->string('Notice_name');
            $table->text('Notice_Description');
            $table->string('Notice_type');
            $table->timestamp('Notice_date')->nullable();
            $table->unsignedInteger('createdBy')->nullable();
        });

        Schema::create('asset', function (Blueprint $table): void {
            $table->string('asset_ID')->primary();
            $table->string('asset_name');
            $table->string('asset_category')->nullable();
            $table->string('asset_status')->nullable();
        });

        Schema::create('maintenance', function (Blueprint $table): void {
            $table->increments('m_ID');
            $table->unsignedInteger('c_ID')->nullable();
            $table->string('asset_ID');
            $table->string('m_status')->nullable();
            $table->decimal('m_cost', 10, 2)->nullable();
            $table->string('m_type')->default('ringan');
            $table->date('m_date')->nullable();

            $table->unsignedInteger('Staff_ID')->nullable();
        });

        Schema::create('maintenance_status_history', function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('maintenance_id');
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

        Schema::create('complaint', function (Blueprint $table): void {
            $table->increments('c_ID');
            $table->string('nama');
            $table->string('department');
            $table->string('c_reporter_position', 100)->nullable();
            $table->string('c_title');
            $table->text('c_description');
            $table->dateTime('c_date')->nullable();
            $table->date('c_damage_date')->nullable();
            $table->string('asset_ID');
        });
    }

    public function test_complaint_year_filter_lists_new_years_and_keeps_year_in_page_links(): void
    {
        $this->createSearchTables();
        $this->createSearchData();
        $this->travelTo('2027-03-01 10:00:00');
        // Sebelas aduan pada saat terakhir 2026 supaya sempadan tahun dan halaman kedua diuji.
        DB::table('complaint')->insert(array_map(fn (int $id): array => [
            'c_ID' => $id,
            'nama' => 'Pengadu tahun',
            'department' => 'Jabatan tahun',
            'c_title' => 'Aduan tahun',
            'c_description' => 'Rekod untuk penapis tahun.',
            'c_date' => '2026-12-31 23:59:59',
            'asset_ID' => 'ASET-CARI-UNIK',
        ], range(101, 111)));
        $session = ['Staff_ID' => 1, 'last_activity' => now()->timestamp];

        $response = $this->withSession($session)
            ->get(route('complaint.index', ['year' => '2026']))
            ->assertOk()
            ->assertSee('href="'.e(route('complaint.index', ['q' => '', 'status' => 'all', 'year' => '2026', 'page' => 2])).'"', false);

        $this->assertSame([2025, 2026, 2027], $response->viewData('tahunPilihan'));
        $this->assertSame(12, $response->viewData('complaints')->total());
        $this->assertSame(0, $this->withSession($session)
            ->get(route('complaint.index', ['year' => '2027']))->viewData('complaints')->total());
        $this->assertSame(13, $this->withSession($session)
            ->get(route('complaint.index', ['year' => 'all']))->viewData('complaints')->total());

        // Pautan notifikasi mesti mengabaikan tahun yang dipilih.
        $notification = $this->withSession($session)
            ->get(route('complaint.index', ['goto' => 43, 'year' => '2026']))
            ->assertOk();
        $this->assertSame('all', $notification->viewData('tahunDipilih'));
        $this->assertSame(13, $notification->viewData('complaints')->total());
    }

    #[TestWith(['1999'])]
    #[TestWith(['abc'])]
    #[TestWith([['2026']])]
    public function test_complaint_year_filter_rejects_unlisted_values(string|array $year): void
    {
        $this->createSearchTables();
        $this->createSearchData();

        $this->withSession(['Staff_ID' => 1, 'last_activity' => time()])
            ->get(route('complaint.index', ['year' => $year]))
            ->assertSessionHasErrors('year');
    }

    public function test_live_complaint_refresh_recovers_when_the_oldest_year_disappears(): void
    {
        $this->travelTo('2026-12-28');
        $this->createSearchTables();
        $this->createSearchData();
        DB::table('complaint')->where('c_ID', 43)->update(['c_date' => '2026-01-01 08:00:00']);
        $session = ['Staff_ID' => 1, 'last_activity' => time()];
        $headers = ['X-Requested-With' => 'XMLHttpRequest', 'X-Portal-Live-Refresh' => '1'];

        $this->withSession($session)
            ->get(route('complaint.index', ['year' => '2025']), $headers)
            ->assertOk()
            ->assertSee('id="complaint-year-filter"', false)
            ->assertSee('value="all" selected', false)
            ->assertDontSee('value="2025"', false)
            ->assertSeeText('TajukCariUnik')
            ->assertSeeText('TajukStatusDefault');

        $this->withSession($session)
            ->getJson(route('complaint.index', ['year' => 'abc']), $headers)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('year');
    }

    private function createSearchData(): void
    {
        DB::table('staff')->insert([
            [
                'Staff_ID' => 1,
                'Staff_Name' => 'Pengguna Ujian',
                'Staff_Position' => 'Ketua Unit Teknologi Maklumat',
                'Staff_Status' => 'Aktif',
            ],
            [
                'Staff_ID' => 2,
                'Staff_Name' => 'JuruteknikCariUnik',
                'Staff_Position' => 'Juruteknik Komputer',
                'Staff_Status' => 'Aktif',
            ],
        ]);

        DB::table('asset')->insert([
            [
                'asset_ID' => 'ASET-CARI-UNIK',
                'asset_name' => 'NamaAsetCariUnik',
            ],
            [
                'asset_ID' => 'ASET-STATUS-DEFAULT',
                'asset_name' => 'NamaAsetStatusDefault',
            ],
        ]);

        DB::table('complaint')->insert([
            [
                'c_ID' => 42,
                'nama' => 'PengaduCariUnik',
                'department' => 'JabatanCariUnik',
                'c_title' => 'TajukCariUnik',
                'c_description' => 'DeskripsiCariUnik',
                'c_date' => '2026-10-06 10:56:00',
                'asset_ID' => 'ASET-CARI-UNIK',
            ],
            [
                'c_ID' => 43,
                'nama' => 'PengaduStatusDefault',
                'department' => 'JabatanStatusDefault',
                'c_title' => 'TajukStatusDefault',
                'c_description' => 'DeskripsiStatusDefault',
                'c_date' => '2025-01-01 08:00:00',
                'asset_ID' => 'ASET-STATUS-DEFAULT',
            ],
        ]);

        DB::table('maintenance')->insert([
            'c_ID' => 42,
            'asset_ID' => 'ASET-CARI-UNIK',
            'm_status' => 'StatusCariUnik',
            'Staff_ID' => 2,
        ]);

        DB::table('maintenance_status_history')->insert([
            'maintenance_id' => 1,
            'status_from' => 'Baru',
            'status_to' => 'StatusCariUnik',
            'scheduled_date_from' => null,
            'scheduled_date_to' => '2026-10-15',
            'Staff_ID' => 2,
            'changed_at' => '2026-10-11 12:00:00',
        ]);
    }
}
