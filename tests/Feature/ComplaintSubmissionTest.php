<?php

namespace Tests\Feature;

use App\Events\StaffNotificationUpdated;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Vite;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class ComplaintSubmissionTest extends TestCase
{
    public function test_failed_notification_insert_rolls_back_complaint_and_asset_changes(): void
    {
        $this->createComplaintTables();
        DB::table('asset')->insert([
            'asset_ID' => 'ICT-1001',
            'asset_name' => 'Komputer pejabat',
            'asset_status' => 'Baik',
        ]);
        Schema::drop('notification');
        Event::fake([StaffNotificationUpdated::class]);

        $this->from(route('complaint.form'))->post(route('complaint.store'), [
            'Nama' => 'Pengadu Ujian',
            'department' => 'Jabatan Perbendaharaan',
            'c_reporter_position' => 'Pegawai Ujian',
            'c_damage_date' => '2026-11-01',
            'c_title' => 'Aduan ujian',
            'c_description' => 'Masalah komputer.',
            'asset_ID' => 'ICT-1001',
        ])->assertRedirect(route('complaint.form'))->assertSessionHasErrors('system');

        $this->assertDatabaseCount('complaint', 0);
        $this->assertDatabaseCount('maintenance', 0);
        $this->assertDatabaseHas('asset', ['asset_ID' => 'ICT-1001', 'asset_status' => 'Baik']);
        Event::assertNotDispatched(StaffNotificationUpdated::class);
    }

    public function test_new_complaint_updates_asset_even_when_status_is_already_problematic(): void
    {
        $this->createComplaintTables();
        DB::table('asset')->insert([
            'asset_ID' => 'ICT-1001',
            'asset_name' => 'Komputer pejabat',
            'asset_status' => 'Bermasalah',
        ]);
        $assetUpdates = 0;
        DB::listen(function (QueryExecuted $query) use (&$assetUpdates): void {
            if (preg_match('/^update ["`]?asset["`]? set/i', $query->sql)) {
                $assetUpdates++;
            }
        });

        $this->post(route('complaint.store'), [
            'Nama' => 'Pengadu Ujian',
            'department' => 'Jabatan Perbendaharaan',
            'c_reporter_position' => 'Pegawai Ujian',
            'c_damage_date' => '2026-11-01',
            'c_title' => 'Aduan ujian',
            'c_description' => 'Masalah komputer.',
            'asset_ID' => 'ICT-1001',
        ])->assertSessionHasNoErrors();

        $this->assertSame(1, $assetUpdates);
        $this->assertDatabaseHas('asset', ['asset_ID' => 'ICT-1001', 'asset_status' => 'Bermasalah']);
    }

    #[TestWith([150, true])]
    #[TestWith([151, false])]
    public function test_complaint_description_enforces_the_150_character_limit(int $length, bool $accepted): void
    {
        $this->createComplaintTables();
        DB::table('asset')->insert([
            'asset_ID' => 'ICT-1001',
            'asset_name' => 'Komputer pejabat',
            'asset_status' => 'Baik',
        ]);

        $formUrl = route('complaint.form');
        $description = str_repeat('a', $length);
        $form = $this->get($formUrl)->assertSeeText('Perihal: *');

        // Semak kedua-dua atribut pada medan yang sama walaupun susunan HTML berubah.
        $this->assertMatchesRegularExpression(
            '/<input\b(?=[^>]*\sname="c_description")(?=[^>]*\smaxlength="150")[^>]*>/',
            $form->getContent()
        );

        $response = $this->from($formUrl)->post(route('complaint.store'), [
            'Nama' => 'Pengadu Ujian',
            'department' => 'Jabatan Perbendaharaan',
            'c_reporter_position' => 'Pegawai Ujian',
            'c_damage_date' => '2026-11-01',
            'c_title' => 'Aduan ujian',
            'c_description' => $description,
            'asset_ID' => 'ICT-1001',
        ])->assertRedirect($formUrl);

        if ($accepted) {
            $response->assertSessionHasNoErrors();
            $this->assertDatabaseHas('complaint', ['asset_ID' => 'ICT-1001', 'c_description' => $description]);

            return;
        }

        $error = 'Perihal aduan tidak boleh melebihi 150 aksara.';
        $response->assertSessionHasErrors(['c_description' => $error]);
        $response->assertSessionHasInput('c_description', $description);
        $sessionCookie = config('session.cookie');
        $this->withCookie($sessionCookie, $response->getCookie($sessionCookie)->getValue())
            ->get($formUrl)
            ->assertSee($error);

        $this->assertDatabaseCount('complaint', 0);
    }

    public function test_complaint_form_requests_damage_date_and_reporter_position(): void
    {
        $this->createComplaintTables();

        $response = $this->get(route('complaint.form'));

        $this->assertMatchesRegularExpression(
            '/<input(?=[^>]*name="c_damage_date")(?=[^>]*required)[^>]*>/s',
            $response->getContent()
        );
        $this->assertMatchesRegularExpression(
            '/<input(?=[^>]*name="c_reporter_position")(?=[^>]*required)[^>]*>/s',
            $response->getContent()
        );
        $response->assertSeeText('Tarikh Kerosakan: *');
        $response->assertSeeText('Jawatan Pengadu: *');
        $response->assertSee('class="form-control"', false);
        $response->assertSee('form-select', false);
        $response->assertSee('btn btn-primary', false);
    }

    // Pastikan kod dan nama aset dipaparkan dalam pemilih carian.
    public function test_complaint_form_lists_asset_serial_codes_in_a_select(): void
    {
        $this->createComplaintTables();
        DB::table('asset')->insert([
            [
                'asset_ID' => 'ICT-1002',
                'asset_name' => 'Pencetak pejabat',
                'asset_status' => 'Baik',
            ],
            [
                'asset_ID' => 'ICT-1001',
                'asset_name' => 'Komputer pejabat',
                'asset_status' => 'Baik',
            ],
            [
                'asset_ID' => 'ICT-1003',
                'asset_name' => 'Komputer dilupuskan',
                'asset_status' => 'Dilupuskan',
            ],
        ]);
        DB::table('asset')->insert([
            'asset_ID' => 'LIC-1004',
            'asset_name' => 'Perisian pejabat',
            'asset_category' => 'license',
            'asset_status' => null,
        ]);

        $response = $this->get(route('complaint.form'));

        $response->assertSee('class="asset-picker-input form-control"', false);
        $response->assertSee('id="asset_ID"', false);
        $response->assertSee('name="asset_ID"', false);
        $response->assertSee('role="combobox"', false);
        $response->assertSee('id="asset-options" role="listbox"', false);
        $this->assertMatchesRegularExpression(
            '/data-asset-value="ICT-1001"[^>]*>.*?<span class="asset-picker-code">ICT-1001<\/span>\s*<span class="asset-picker-name">Komputer pejabat<\/span>/s',
            $response->getContent()
        );
        $this->assertMatchesRegularExpression(
            '/data-asset-value="ICT-1002"[^>]*>.*?<span class="asset-picker-code">ICT-1002<\/span>\s*<span class="asset-picker-name">Pencetak pejabat<\/span>/s',
            $response->getContent()
        );
        $response->assertDontSee('data-asset-value="ICT-1003"', false);
        $response->assertDontSee('Komputer dilupuskan');
        $response->assertDontSee('data-asset-value="LIC-1004"', false);
        $response->assertDontSee('Perisian pejabat');
        $this->assertMatchesRegularExpression(
            '/<input(?=[^>]*name="asset_ID")(?=[^>]*required)(?=[^>]*role="combobox")[^>]*>/s',
            $response->getContent()
        );
    }

    public function test_complaint_asset_search_limits_results_with_twenty_thousand_assets(): void
    {
        $this->createComplaintTables();

        foreach (array_chunk(range(1, 20000), 200) as $batch) {
            DB::table('asset')->insert(array_map(fn (int $number): array => [
                'asset_ID' => sprintf('QA-%05d', $number),
                'asset_name' => $number === 20000 ? 'Projektor 100% IT' : 'Komputer inventori',
                'asset_status' => 'Baik',
            ], $batch));
        }
        DB::table('asset')->insert([
            ['asset_ID' => 'QA-DELETED', 'asset_name' => 'Projektor', 'asset_status' => 'Dipadam', 'asset_category' => 'Hardware_Accessories'],
            ['asset_ID' => 'QA-DISPOSED', 'asset_name' => 'Projektor', 'asset_status' => 'Dilupuskan', 'asset_category' => 'Hardware_Accessories'],
            ['asset_ID' => 'QA-LICENSE', 'asset_name' => 'Projektor', 'asset_status' => null, 'asset_category' => 'license'],
        ]);

        $form = $this->get(route('complaint.form'))->assertOk()->assertDontSee('QA-20000');
        $this->assertSame(10, substr_count($form->getContent(), 'data-asset-value="'));
        $this->assertLessThan(100_000, strlen($form->getContent()));
        $this->getJson(route('complaint.assets.search'))->assertOk()->assertJsonCount(10);
        $this->getJson(route('complaint.assets.search', ['q' => 'komputer']))->assertOk()->assertJsonCount(10);
        $this->getJson(route('complaint.assets.search', ['q' => 'qa-20000']))->assertOk()
            ->assertExactJson([['asset_ID' => 'QA-20000', 'asset_name' => 'Projektor 100% IT']]);
        $this->getJson(route('complaint.assets.search', ['q' => 'projektor']))->assertOk()->assertJsonCount(1);
        $this->getJson(route('complaint.assets.search', ['q' => '%']))->assertOk()->assertJsonCount(1);
        $this->getJson(route('complaint.assets.search', ['q' => 'tidak ditemui']))->assertOk()->assertExactJson([]);
        $this->getJson(route('complaint.assets.search', ['q' => str_repeat('a', 101)]))->assertUnprocessable();
        $this->withSession(['_old_input' => ['asset_ID' => 'QA-20000']])
            ->get(route('complaint.form'))->assertOk()->assertSee('value="QA-20000"', false)
            ->assertSee('Projektor 100% IT');
    }

    public function test_complaint_requires_damage_date_and_reporter_position(): void
    {
        $this->createComplaintTables();
        DB::table('asset')->insert([
            'asset_ID' => 'ICT-1001',
            'asset_name' => 'Komputer pejabat',
            'asset_status' => 'Baik',
        ]);

        $response = $this->from(route('complaint.form'))
            ->post(route('complaint.store'), [
                'Nama' => 'Siti',
                'department' => 'Jabatan Perbendaharaan',
                'c_title' => 'Komputer tidak boleh dihidupkan',
                'c_description' => 'Komputer tidak memberi sebarang tindak balas.',
                'asset_ID' => 'ICT-1001',
            ]);

        $response->assertDontSee('data-complaint-errors=', false);
        $response->assertDontSee('Aduan tidak berjaya dihantar');
        $this->assertDatabaseCount('complaint', 0);
    }

    public function test_new_complaint_records_audit_details_and_previous_maintenance_total(): void
    {
        $this->createComplaintTables();
        DB::table('asset')->insert([
            'asset_ID' => 'ICT-1001',
            'asset_name' => 'Komputer pejabat',
            'asset_status' => 'Baik',
        ]);
        $previousComplaintId = DB::table('complaint')->insertGetId([
            'nama' => 'Ali',
            'department' => 'Jabatan Perbendaharaan',
            'c_title' => 'Aduan terdahulu',
            'c_description' => 'Pembaikan terdahulu.',
            'c_date' => '2026-01-01 09:00:00',
            'asset_ID' => 'ICT-1001',
        ]);
        DB::table('maintenance')->insert([
            'c_ID' => $previousComplaintId,
            'asset_ID' => 'ICT-1001',
            'm_cost' => 125.50,
            'm_status' => 'Selesai',
        ]);
        DB::table('asset')->where('asset_ID', 'ICT-1001')->update([
            'asset_m_grandtotal' => 300,
        ]);

        $response = $this->post(route('complaint.store'), [
            'Nama' => 'Siti',
            'department' => 'Jabatan Perbendaharaan',
            'c_reporter_position' => 'Pembantu Tadbir',
            'c_damage_date' => '2026-11-08',
            'c_title' => 'Komputer tidak boleh dihidupkan',
            'c_description' => 'Komputer tidak memberi sebarang tindak balas.',
            'asset_ID' => 'ICT-1001',
        ]);

        $response->assertRedirect(route('complaint.form'));
        $this->assertDatabaseHas('complaint', [
            'nama' => 'Siti',
            'c_reporter_position' => 'Pembantu Tadbir',
            'c_damage_date' => '2026-11-08',
            'asset_ID' => 'ICT-1001',
        ]);
        $this->assertDatabaseHas('maintenance', [
            'c_ID' => 2,
            'previous_m_total' => '300.00',
            'estimated_m_cost' => null,
            'm_cost' => null,
        ]);
    }

    public function test_complaint_submission_is_rate_limited_per_ip_without_losing_the_form_input(): void
    {
        $this->createComplaintTables();
        DB::table('asset')->insert([
            'asset_ID' => 'ICT-1001',
            'asset_name' => 'Komputer pejabat',
            'asset_status' => 'Baik',
        ]);
        $validComplaint = [
            'Nama' => 'Siti',
            'department' => 'Jabatan Perbendaharaan',
            'c_reporter_position' => 'Pembantu Tadbir',
            'c_damage_date' => '2026-11-08',
            'c_title' => 'Komputer tidak boleh dihidupkan',
            'c_description' => 'Komputer tidak memberi sebarang tindak balas.',
            'asset_ID' => 'ICT-1001',
        ];

        // Sepuluh percubaan pertama dalam seminit dibenarkan walaupun input tidak sah.
        for ($attempt = 1; $attempt <= 10; $attempt++) {
            $this->post(route('complaint.store'), [])->assertSessionHasErrors('Nama');
        }

        $response = $this->post(route('complaint.store'), $validComplaint);

        $response->assertRedirect(route('complaint.form'));
        $response->assertSessionHas(
            'complaint_failure',
            'Terlalu banyak aduan dihantar dalam masa singkat. Sila cuba lagi sebentar lagi.'
        );
        $response->assertSessionHasInput('c_title', 'Komputer tidak boleh dihidupkan');
        $response->assertHeader('Retry-After');
        $this->assertDatabaseCount('complaint', 0);
    }

    public function test_complaint_rate_limit_does_not_block_a_different_ip_address(): void
    {
        $this->createComplaintTables();
        DB::table('asset')->insert([
            'asset_ID' => 'ICT-1001',
            'asset_name' => 'Komputer pejabat',
            'asset_status' => 'Baik',
        ]);

        for ($attempt = 1; $attempt <= 11; $attempt++) {
            $this->post(route('complaint.store'), []);
        }

        $response = $this->withServerVariables(['REMOTE_ADDR' => '10.20.30.40'])
            ->post(route('complaint.store'), [
                'Nama' => 'Ali',
                'department' => 'Jabatan Perbendaharaan',
                'c_reporter_position' => 'Pembantu Tadbir',
                'c_damage_date' => '2026-11-08',
                'c_title' => 'Pencetak rosak',
                'c_description' => 'Pencetak tidak mencetak.',
                'asset_ID' => 'ICT-1001',
            ]);

        $response->assertSessionMissing('complaint_failure');
        $this->assertDatabaseHas('complaint', ['nama' => 'Ali', 'asset_ID' => 'ICT-1001']);
    }

    public function test_invalid_damage_date_is_rejected_without_creating_a_complaint(): void
    {
        $this->createComplaintTables();
        DB::table('asset')->insert([
            'asset_ID' => 'ICT-1001',
            'asset_name' => 'Komputer pejabat',
            'asset_status' => 'Baik',
        ]);

        $response = $this->from(route('complaint.form'))
            ->post(route('complaint.store'), [
                'Nama' => 'Siti',
                'department' => 'Jabatan Perbendaharaan',
                'c_reporter_position' => 'Pembantu Tadbir',
                'c_damage_date' => 'bukan-tarikh',
                'c_title' => 'Komputer tidak boleh dihidupkan',
                'c_description' => 'Komputer tidak memberi sebarang tindak balas.',
                'asset_ID' => 'ICT-1001',
            ]);

        $response->assertRedirect(route('complaint.form'));
        $response->assertSessionHasErrors('c_damage_date');
        $this->assertDatabaseCount('complaint', 0);
    }

    public function test_overlong_reporter_name_and_title_are_rejected_without_storing_a_complaint(): void
    {
        $this->createComplaintTables();
        DB::table('asset')->insert([
            'asset_ID' => 'ICT-1001',
            'asset_name' => 'Komputer pejabat',
            'asset_status' => 'Baik',
        ]);

        $response = $this->from(route('complaint.form'))
            ->post(route('complaint.store'), [
                'Nama' => str_repeat('N', 101),
                'department' => 'Jabatan Perbendaharaan',
                'c_reporter_position' => 'Pembantu Tadbir',
                'c_damage_date' => '2026-11-08',
                'c_title' => str_repeat('T', 151),
                'c_description' => 'Keterangan aduan.',
                'asset_ID' => 'ICT-1001',
            ]);

        $response->assertRedirect(route('complaint.form'));
        $response->assertSessionHasErrors(['Nama', 'c_title']);
        $this->assertDatabaseCount('complaint', 0);
    }

    public function test_new_complaint_starts_as_new_marks_asset_problematic_and_has_no_history(): void
    {
        $this->createComplaintTables();
        Event::fake([StaffNotificationUpdated::class]);

        DB::table('asset')->insert([
            'asset_ID' => 'ICT-1001',
            'asset_name' => 'Komputer pejabat',
            'asset_status' => 'Baik',
        ]);

        $response = $this->post(route('complaint.store'), [
            'Nama' => 'Ali',
            'department' => 'Jabatan Perbendaharaan',
            'c_reporter_position' => 'Pegawai Ujian',
            'c_damage_date' => '2026-11-01',
            'c_title' => 'Komputer perlu kemas kini OS',
            'c_description' => 'Mohon bantuan untuk kemas kini sistem operasi.',
            'asset_ID' => 'ICT-1001',
        ]);

        $response->assertRedirect(route('complaint.form'));
        $response->assertSessionHas(
            'success',
            'Aduan anda telah berjaya dihantar ke bahagian Teknologi Maklumat MDM.'
        );
        $this->assertDatabaseHas('complaint', [
            'nama' => 'Ali',
            'asset_ID' => 'ICT-1001',
        ]);
        $this->assertDatabaseHas('maintenance', [
            'c_ID' => 1,
            'm_status' => 'Baru',
            'm_type' => 'ringan',
            'm_date' => null,
        ]);
        $this->assertDatabaseCount('maintenance_status_history', 0);
        Event::assertDispatched(
            StaffNotificationUpdated::class,
            static fn (StaffNotificationUpdated $event): bool => $event->refreshLists
        );
        $this->assertDatabaseHas('asset', [
            'asset_ID' => 'ICT-1001',
            'asset_status' => 'Bermasalah',
        ]);
        $this->assertDatabaseHas('notification', [
            'c_ID' => 1,
            'Notification_title' => 'Komputer perlu kemas kini OS',
        ]);
    }

    public function test_new_server_complaint_sets_server_status_to_problematic(): void
    {
        $this->createComplaintTables();
        DB::table('asset')->insert([
            'asset_ID' => 'SR-1001',
            'asset_name' => 'Pelayan pejabat',
            'asset_category' => 'server',
            'asset_status' => 'Baik',
        ]);
        DB::table('servers')->insert([
            'asset_ID' => 'SR-1001',
            'server_status' => 'Baik',
        ]);

        $response = $this->post(route('complaint.store'), [
            'Nama' => 'Ali',
            'department' => 'Jabatan Perbendaharaan',
            'c_reporter_position' => 'Pegawai Ujian',
            'c_damage_date' => '2026-11-01',
            'c_title' => 'Pelayan tidak boleh dicapai',
            'c_description' => 'Pelayan perlu diperiksa.',
            'asset_ID' => 'SR-1001',
        ]);

        $response->assertRedirect(route('complaint.form'));
        $this->assertDatabaseHas('asset', [
            'asset_ID' => 'SR-1001',
            'asset_status' => 'Bermasalah',
        ]);
        $this->assertDatabaseHas('servers', [
            'asset_ID' => 'SR-1001',
            'server_status' => 'Bermasalah',
        ]);
    }

    public function test_new_network_complaint_sets_network_status_to_problematic(): void
    {
        $this->createComplaintTables();
        DB::table('asset')->insert([
            'asset_ID' => 'N123',
            'asset_name' => 'Router pejabat',
            'asset_category' => 'network',
            'asset_status' => 'Selesai',
        ]);
        DB::table('network')->insert([
            'asset_ID' => 'N123',
            'hardware_status' => 'Selesai',
        ]);

        $response = $this->post(route('complaint.store'), [
            'Nama' => 'Ali',
            'department' => 'Jabatan Perbendaharaan',
            'c_reporter_position' => 'Pegawai Ujian',
            'c_damage_date' => '2026-11-01',
            'c_title' => 'Router tidak berfungsi',
            'c_description' => 'Mohon bantuan menyemak router.',
            'asset_ID' => 'N123',
        ]);

        $response->assertRedirect(route('complaint.form'));
        $this->assertDatabaseHas('maintenance', [
            'c_ID' => 1,
            'm_status' => 'Baru',
        ]);
        $this->assertDatabaseHas('asset', [
            'asset_ID' => 'N123',
            'asset_status' => 'Bermasalah',
        ]);
        $this->assertDatabaseHas('network', [
            'asset_ID' => 'N123',
            'hardware_status' => 'Bermasalah',
        ]);
    }

    #[TestWith(['Hardware_Accessories'])]
    #[TestWith(['network'])]
    #[TestWith(['server'])]
    public function test_second_open_complaint_syncs_problematic_asset_status(string $category): void
    {
        $this->createComplaintTables();
        DB::table('asset')->insert([
            'asset_ID' => 'ICT-1001',
            'asset_name' => 'Aset pejabat',
            'asset_category' => $category,
            'asset_status' => 'Dalam Penyelenggaraan',
        ]);
        if ($category === 'network') {
            DB::table('network')->insert(['asset_ID' => 'ICT-1001', 'hardware_status' => 'Dalam Penyelenggaraan']);
        } elseif ($category === 'server') {
            DB::table('servers')->insert(['asset_ID' => 'ICT-1001', 'server_status' => 'Dalam Penyelenggaraan']);
        }
        $complaintId = DB::table('complaint')->insertGetId([
            'nama' => 'Ali',
            'department' => 'Jabatan Perbendaharaan',
            'c_title' => 'Aduan terdahulu',
            'c_description' => 'Masalah sedang diperiksa.',
            'asset_ID' => 'ICT-1001',
        ]);
        DB::table('maintenance')->insert([
            'c_ID' => $complaintId,
            'asset_ID' => 'ICT-1001',
            'm_status' => 'Dalam Proses Penyelenggaraan',
        ]);

        $response = $this->post(route('complaint.store'), [
            'Nama' => 'Siti',
            'department' => 'Jabatan Perbendaharaan',
            'c_reporter_position' => 'Pegawai Ujian',
            'c_damage_date' => '2026-11-01',
            'c_title' => 'Aduan kedua',
            'c_description' => 'Masalah lain.',
            'asset_ID' => 'ICT-1001',
        ]);

        $response->assertSessionHas('success', 'Aduan anda telah berjaya dihantar ke bahagian Teknologi Maklumat MDM.');
        $this->assertDatabaseHas('asset', ['asset_ID' => 'ICT-1001', 'asset_status' => 'Bermasalah']);
        $this->assertDatabaseHas('maintenance', ['c_ID' => $complaintId, 'm_status' => 'Dalam Proses Penyelenggaraan']);
        $this->assertDatabaseHas('maintenance', ['c_ID' => 2, 'm_status' => 'Baru']);
        if ($category === 'network') {
            $this->assertDatabaseHas('network', ['asset_ID' => 'ICT-1001', 'hardware_status' => 'Bermasalah']);
        } elseif ($category === 'server') {
            $this->assertDatabaseHas('servers', ['asset_ID' => 'ICT-1001', 'server_status' => 'Bermasalah']);
        }
    }

    public function test_complaint_is_rejected_for_software_license_assets(): void
    {
        $this->createComplaintTables();

        DB::table('asset')->insert([
            'asset_ID' => 'LIC-1001',
            'asset_name' => 'Perisian pejabat',
            'asset_category' => 'license',
            'asset_status' => null,
        ]);

        $response = $this->from(route('complaint.form'))
            ->post(route('complaint.store'), [
                'Nama' => 'Ali',
                'department' => 'Jabatan Perbendaharaan',
                'c_reporter_position' => 'Pegawai Ujian',
                'c_damage_date' => '2026-11-01',
                'c_title' => 'Perisian tidak dapat dibuka',
                'c_description' => 'Mohon bantuan menyemak lesen perisian.',
                'asset_ID' => 'LIC-1001',
            ]);

        $response->assertDontSee('Aduan tidak berjaya dihantar');
        $response->assertSessionHasErrors([
            'asset_ID' => 'Aduan tidak boleh dihantar untuk lesen perisian. Lesen hanya direkodkan untuk tujuan pengurusan.',
        ]);
        $this->assertDatabaseCount('complaint', 0);
        $this->assertDatabaseCount('maintenance', 0);
        $this->assertDatabaseCount('notification', 0);
        $this->assertDatabaseCount('staff_notification', 0);
        $this->assertDatabaseHas('asset', [
            'asset_ID' => 'LIC-1001',
            'asset_status' => null,
        ]);
    }

    public function test_new_complaint_is_rejected_while_an_asset_has_two_open_complaints(): void
    {
        $this->createComplaintTables();

        DB::table('asset')->insert([
            'asset_ID' => 'ICT-1001',
            'asset_name' => 'Komputer pejabat',
            'asset_status' => 'Baik',
        ]);
        $complaintId = DB::table('complaint')->insertGetId([
            'nama' => 'Ali',
            'department' => 'Jabatan Perbendaharaan',
            'c_title' => 'Aduan terdahulu',
            'c_description' => 'Masalah masih diperiksa.',
            'c_date' => '2026-10-10 10:00:00',
            'asset_ID' => 'ICT-1001',
        ]);
        DB::table('maintenance')->insert([
            'c_ID' => $complaintId,
            'asset_ID' => 'ICT-1001',
            'm_status' => 'Dalam Proses Penyelenggaraan',
        ]);

        $secondComplaintId = DB::table('complaint')->insertGetId([
            'nama' => 'Ali',
            'department' => 'Jabatan Perbendaharaan',
            'c_title' => 'Aduan terdahulu kedua',
            'c_description' => 'Masalah masih belum selesai.',
            'c_date' => '2026-10-11 10:00:00',
            'asset_ID' => 'ICT-1001',
        ]);

        DB::table('maintenance')->insert([
            'c_ID' => $secondComplaintId,
            'asset_ID' => 'ICT-1001',
            'm_status' => 'Baru',
        ]);
        $response = $this->from(route('complaint.form'))
            ->post(route('complaint.store'), [
                'Nama' => 'Siti',
                'department' => 'Jabatan Perbendaharaan',
                'c_reporter_position' => 'Pegawai Ujian',
                'c_damage_date' => '2026-11-01',
                'c_title' => 'Aduan baharu',
                'c_description' => 'Masalah lain.',
                'asset_ID' => 'ICT-1001',
            ]);

        $response->assertRedirect(route('complaint.form'));
        $response->assertSessionHasErrors([
            'asset_ID' => 'Aset ini masih mempunyai dua aduan yang belum diselesaikan.',
        ]);

        $formResponse = $this->get(route('complaint.form'));
        $formResponse->assertSee(
            'data-complaint-failure="&quot;Aset ini masih mempunyai dua aduan yang belum diselesaikan.&quot;"',
            false
        );
        $formResponse->assertSee(Vite::asset('resources/js/public-feedback.js'));
        $this->assertDatabaseCount('complaint', 2);
        $this->assertDatabaseCount('maintenance', 2);
        $this->assertDatabaseCount('maintenance_status_history', 0);
        $this->assertDatabaseCount('notification', 0);
        $this->assertDatabaseCount('staff_notification', 0);
        $this->assertDatabaseHas('asset', [
            'asset_ID' => 'ICT-1001',
            'asset_status' => 'Baik',
        ]);

        DB::table('maintenance')
            ->where('c_ID', $complaintId)
            ->update(['m_status' => 'Selesai']);

        $completedComplaintResponse = $this->post(route('complaint.store'), [
            'Nama' => 'Siti',
            'department' => 'Jabatan Perbendaharaan',
            'c_reporter_position' => 'Pegawai Ujian',
            'c_damage_date' => '2026-11-01',
            'c_title' => 'Aduan selepas selesai',
            'c_description' => 'Masalah berulang selepas aduan lama selesai.',
            'asset_ID' => 'ICT-1001',
        ]);

        $completedComplaintResponse->assertRedirect(route('complaint.form'));
        $completedComplaintResponse->assertSessionHas(
            'success',
            'Aduan anda telah berjaya dihantar ke bahagian Teknologi Maklumat MDM.'
        );
        $this->assertDatabaseCount('complaint', 3);
        $this->assertDatabaseCount('maintenance', 3);
        $this->assertDatabaseCount('maintenance_status_history', 0);
        $this->assertDatabaseCount('notification', 1);
        $this->assertDatabaseHas('asset', [
            'asset_ID' => 'ICT-1001',
            'asset_status' => 'Bermasalah',
        ]);
    }

    public function test_complaint_cannot_be_submitted_for_disposed_asset(): void
    {
        $this->createComplaintTables();

        DB::table('asset')->insert([
            [
                'asset_ID' => 'ICT-1002',
                'asset_name' => 'Komputer dilupuskan',
                'asset_status' => 'Dilupuskan',
            ],
        ]);

        $response = $this->from(route('complaint.form'))
            ->post(route('complaint.store'), [
                'Nama' => 'Ali',
                'department' => 'Jabatan Perbendaharaan',
                'c_reporter_position' => 'Pegawai Ujian',
                'c_damage_date' => '2026-11-01',
                'c_title' => 'Komputer bermasalah',
                'c_description' => 'Mohon semakan.',
                'asset_ID' => 'ICT-1002',
            ]);

        $response->assertRedirect(route('complaint.form'));
        $response->assertSessionHasErrors([
            'asset_ID' => 'Aduan tidak boleh dihantar kerana aset ini telahpun dilupuskan.',
        ]);
        $this->get(route('complaint.form'))
            ->assertDontSee('Aduan tidak berjaya dihantar');
        $this->assertDatabaseCount('complaint', 0);
        $this->assertDatabaseCount('maintenance', 0);
        $this->assertDatabaseCount('maintenance_status_history', 0);
        $this->assertDatabaseCount('notification', 0);
        $this->assertDatabaseCount('staff_notification', 0);
        $this->assertDatabaseHas('asset', [
            'asset_ID' => 'ICT-1002',
            'asset_status' => 'Dilupuskan',
        ]);
    }

    public function test_complaint_cannot_be_submitted_for_deleted_asset(): void
    {
        $this->createComplaintTables();

        DB::table('asset')->insert([
            [
                'asset_ID' => 'ICT-1002',
                'asset_name' => 'Komputer dipadam',
                'asset_status' => 'Dipadam',
            ],
        ]);

        $response = $this->from(route('complaint.form'))
            ->post(route('complaint.store'), [
                'Nama' => 'Ali',
                'department' => 'Jabatan Perbendaharaan',
                'c_reporter_position' => 'Pegawai Ujian',
                'c_damage_date' => '2026-11-01',
                'c_title' => 'Komputer bermasalah',
                'c_description' => 'Mohon semakan.',
                'asset_ID' => 'ICT-1002',
            ]);

        $response->assertRedirect(route('complaint.form'));
        $response->assertSessionHasErrors([
            'asset_ID',
        ]);
        $this->get(route('complaint.form'))
            ->assertDontSee('Komputer dipadam');
        $this->assertDatabaseCount('complaint', 0);
        $this->assertDatabaseCount('maintenance', 0);
        $this->assertDatabaseCount('maintenance_status_history', 0);
        $this->assertDatabaseCount('notification', 0);
        $this->assertDatabaseCount('staff_notification', 0);
        $this->assertDatabaseHas('asset', [
            'asset_ID' => 'ICT-1002',
            'asset_status' => 'Dipadam',
        ]);
    }

    public function test_new_complaint_is_allowed_for_active_asset_when_all_existing_complaints_are_completed(): void
    {
        $this->createComplaintTables();

        DB::table('asset')->insert([
            'asset_ID' => 'ICT-1001',
            'asset_name' => 'Komputer pejabat',
            'asset_status' => 'Baik',
        ]);
        $completedComplaintId = DB::table('complaint')->insertGetId([
            'nama' => 'Ali',
            'department' => 'Jabatan Perbendaharaan',
            'c_title' => 'Aduan terdahulu',
            'c_description' => 'Aduan telah selesai.',
            'c_date' => '2026-10-10 10:00:00',
            'asset_ID' => 'ICT-1001',
        ]);
        DB::table('maintenance')->insert([
            'c_ID' => $completedComplaintId,
            'asset_ID' => 'ICT-1001',
            'm_status' => 'Selesai',
        ]);

        $response = $this->post(route('complaint.store'), [
            'Nama' => 'Siti',
            'department' => 'Jabatan Perbendaharaan',
            'c_reporter_position' => 'Pegawai Ujian',
            'c_damage_date' => '2026-11-01',
            'c_title' => 'Aduan baharu selepas pembaikan',
            'c_description' => 'Masalah berlaku semula selepas aduan terdahulu selesai.',
            'asset_ID' => 'ICT-1001',
        ]);

        $response->assertRedirect(route('complaint.form'));
        $response->assertSessionHas(
            'success',
            'Aduan anda telah berjaya dihantar ke bahagian Teknologi Maklumat MDM.'
        );
        $this->assertDatabaseCount('complaint', 2);
        $this->assertDatabaseCount('maintenance', 2);
        $this->assertDatabaseHas('maintenance', [
            'c_ID' => 2,
            'asset_ID' => 'ICT-1001',
            'm_status' => 'Baru',
        ]);
        $this->assertDatabaseHas('asset', [
            'asset_ID' => 'ICT-1001',
            'asset_status' => 'Bermasalah',
        ]);
        $this->assertDatabaseHas('notification', [
            'c_ID' => 2,
            'Notification_title' => 'Aduan baharu selepas pembaikan',
        ]);
    }

    public function test_new_complaint_is_allowed_when_legacy_open_records_exist_but_latest_statuses_are_completed(): void
    {
        $this->createComplaintTables();

        DB::table('asset')->insert([
            'asset_ID' => 'ICT-1001',
            'asset_name' => 'Komputer pejabat',
            'asset_status' => 'Baik',
        ]);

        $firstComplaintId = DB::table('complaint')->insertGetId([
            'nama' => 'Ali',
            'department' => 'Jabatan Perbendaharaan',
            'c_title' => 'Aduan terdahulu pertama',
            'c_description' => 'Aduan telah ditutup.',
            'c_date' => '2026-10-10 10:00:00',
            'asset_ID' => 'ICT-1001',
        ]);
        DB::table('maintenance')->insert([
            'c_ID' => $firstComplaintId,
            'asset_ID' => 'ICT-1001',
            'm_status' => 'Baru',
        ]);
        DB::table('maintenance')->insert([
            'c_ID' => $firstComplaintId,
            'asset_ID' => 'ICT-1001',
            'm_status' => 'Selesai',
        ]);

        $secondComplaintId = DB::table('complaint')->insertGetId([
            'nama' => 'Ali',
            'department' => 'Jabatan Perbendaharaan',
            'c_title' => 'Aduan terdahulu kedua',
            'c_description' => 'Aduan telah ditutup.',
            'c_date' => '2026-10-11 10:00:00',
            'asset_ID' => 'ICT-1001',
        ]);
        DB::table('maintenance')->insert([
            'c_ID' => $secondComplaintId,
            'asset_ID' => 'ICT-1001',
            'm_status' => 'Dalam Proses Penyelenggaraan',
        ]);
        DB::table('maintenance')->insert([
            'c_ID' => $secondComplaintId,
            'asset_ID' => 'ICT-1001',
            'm_status' => 'Selesai',
        ]);

        $response = $this->post(route('complaint.store'), [
            'Nama' => 'Siti',
            'department' => 'Jabatan Perbendaharaan',
            'c_reporter_position' => 'Pegawai Ujian',
            'c_damage_date' => '2026-11-01',
            'c_title' => 'Aduan baharu selepas semua selesai',
            'c_description' => 'Masalah baharu berlaku semula.',
            'asset_ID' => 'ICT-1001',
        ]);

        $response->assertRedirect(route('complaint.form'));
        $response->assertSessionHas(
            'success',
            'Aduan anda telah berjaya dihantar ke bahagian Teknologi Maklumat MDM.'
        );
        $this->assertDatabaseCount('complaint', 3);
        $this->assertDatabaseHas('maintenance', [
            'c_ID' => 3,
            'asset_ID' => 'ICT-1001',
            'm_status' => 'Baru',
        ]);
    }

    private function createComplaintTables(): void
    {
        Schema::create('asset', function (Blueprint $table): void {
            $table->string('asset_ID')->primary();
            $table->string('asset_name');
            $table->string('asset_category')->nullable();
            $table->string('asset_status')->nullable();
            $table->decimal('asset_m_grandtotal', 14, 2)->default(0);
        });

        Schema::create('complaint', function (Blueprint $table): void {
            $table->increments('c_ID');
            $table->string('nama');
            $table->string('department');
            $table->string('c_reporter_position')->nullable();
            $table->string('c_title');
            $table->text('c_description');
            $table->dateTime('c_date')->nullable();
            $table->date('c_damage_date')->nullable();
            $table->string('asset_ID');
        });

        Schema::create('maintenance', function (Blueprint $table): void {
            $table->increments('m_ID');
            $table->text('m_description')->nullable();
            $table->decimal('m_cost', 10, 2)->nullable();
            $table->decimal('previous_m_total', 14, 2)->nullable();
            $table->decimal('estimated_m_cost', 10, 2)->nullable();
            $table->dateTime('m_date')->nullable();
            $table->string('m_status')->default('Baru');
            $table->string('m_type')->default('ringan');
            $table->string('asset_ID');
            $table->unsignedInteger('Staff_ID')->nullable();
            $table->unsignedInteger('c_ID')->nullable();
        });

        Schema::create('servers', function (Blueprint $table): void {
            $table->string('asset_ID')->primary();
            $table->string('server_status')->nullable();
        });

        Schema::create('network', function (Blueprint $table): void {
            $table->string('asset_ID')->primary();
            $table->string('hardware_status')->nullable();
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
            $table->integer('Staff_ID')->nullable();
            $table->dateTime('changed_at');
        });

        Schema::create('notification', function (Blueprint $table): void {
            $table->increments('Notification_ID');
            $table->string('Notification_title');
            $table->text('Notification_desc');
            $table->dateTime('notification_date')->nullable();
            $table->string('asset_ID');
            $table->unsignedInteger('c_ID')->nullable();
        });

        Schema::create('staff', function (Blueprint $table): void {
            $table->unsignedInteger('Staff_ID')->primary();
            $table->string('Staff_Status');
        });

        Schema::create('staff_notification', function (Blueprint $table): void {
            $table->unsignedInteger('Staff_ID');
            $table->unsignedInteger('Notification_ID');
            $table->dateTime('read_at')->nullable();
        });
    }
}
