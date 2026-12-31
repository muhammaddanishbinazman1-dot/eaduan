<?php

/* diujit semasa memasukkan dan menghidupkan feature di asset page */

namespace Tests\Feature;

use App\Events\AssetInventoryUpdated;
use DOMDocument;
use DOMXPath;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;
use Tests\TestCase;

class AssetManagementTest extends TestCase
{
    public function test_only_manual_asset_search_extends_the_staff_session(): void
    {
        $this->createAssetTables();
        $this->createManager();
        config(['session.staff_idle_timeout_minutes' => 30]);
        $requestTime = time();
        $lastActivity = $requestTime - 600;
        $url = route('asset.index', ['q' => 'komputer', 'page' => 2]);
        $ajaxHeaders = ['X-Requested-With' => 'XMLHttpRequest'];

        $this->withSession([
            ...$this->managerSession(),
            'last_activity' => $lastActivity,
            'success' => 'Aset berjaya didaftarkan.',
            '_flash.old' => ['success'],
        ])
            ->get($url, [...$ajaxHeaders, 'X-Portal-Live-Refresh' => '1'])
            ->assertOk()
            ->assertSee('id="assetResults"', false)
            ->assertSee('id="assetInventoryCount"', false)
            ->assertDontSee('<html', false)
            ->assertCookieMissing(config('session.cookie'))
            ->assertCookieMissing('XSRF-TOKEN')
            ->assertSessionHas('last_activity', $lastActivity)
            ->assertSessionHas('success', 'Aset berjaya didaftarkan.');

        $this->get($url, $ajaxHeaders)
            ->assertOk()
            ->assertSee('Aset berjaya didaftarkan.')
            ->assertCookie(config('session.cookie'))
            ->assertSessionHas('last_activity', static fn (int $value): bool => $value >= $requestTime);
    }

    public function test_asset_categories_match_localized_values_stored_in_database(): void
    {
        $this->createAssetTables();
        $this->createManager();

        foreach ([
            ['asset_ID' => 'DB-MAIN', 'asset_category' => 'Hardware_Accessories'],
            ['asset_ID' => 'DB-NETWORK', 'asset_category' => 'Rangkaian'],
            ['asset_ID' => 'DB-SERVER', 'asset_category' => 'Server'],
            ['asset_ID' => 'DB-LICENSE', 'asset_category' => 'Lesen'],
        ] as $asset) {
            DB::table('asset')->insert([
                ...$asset,
                'asset_name' => $asset['asset_ID'],
                'asset_type' => $asset['asset_category'],
                'asset_status' => 'Baik',
                'Staff_ID' => 1,
            ]);
        }

        foreach ([
            'Hardware_Accessories' => 'DB-MAIN',
            'network' => 'DB-NETWORK',
            'server' => 'DB-SERVER',
            'license' => 'DB-LICENSE',
        ] as $category => $assetId) {
            $response = $this->withSession($this->managerSession())
                ->get(route('asset.index', ['category' => $category]));

            $response->assertOk();
            $response->assertSee($assetId);
            $response->assertSee('data-sweet-alert-delete', false);
            $response->assertDontSee(
                'onsubmit="return confirm(\'Padam seluruh maklumat aset ini?\');"',
                false
            );

            if (in_array($category, ['network', 'server'], true)) {
                $response->assertDontSee('<th scope="col">Bil.</th>', false);
                $response->assertDontSee('class="asset-row-number"', false);
            } else {
                $response->assertSee('<th scope="col">Bil.</th>', false);
                $response->assertSee('class="asset-row-number"', false);
            }
        }
    }

    public function test_asset_category_tabs_show_counts_for_all_asset_categories(): void
    {
        $this->createAssetTables();
        $this->createManager();

        foreach ([
            ['COUNT-MAIN-01', 'Hardware_Accessories'],
            ['COUNT-MAIN-02', 'Hardware_Accessories'],
            ['COUNT-NETWORK-01', 'network'],
            ['COUNT-NETWORK-02', 'Rangkaian'],
            ['COUNT-SERVER-01', 'server'],
            ['COUNT-SERVER-02', 'Pelayan'],
            ['COUNT-LICENSE-01', 'license'],
            ['COUNT-LICENSE-02', 'Lesen Perisian'],
        ] as [$assetId, $assetCategory]) {
            $this->createCategorizedAsset($assetId, $assetCategory);
        }

        $response = $this->withSession($this->managerSession())
            ->get(route('asset.index', ['category' => 'Hardware_Accessories']));

        $response->assertSeeText('Perkakasan dan Aksesori (2)');
        $response->assertSeeText('Rangkaian (2)');
        $response->assertSeeText('Pelayan (2)');
        $response->assertSeeText('Lesen Perisian (2)');
    }

    public function test_asset_owner_and_sub_unit_are_displayed_for_each_category(): void
    {
        $this->createAssetTables();
        $this->createManager();

        foreach ([
            'Hardware_Accessories' => 'Hardware_Accessories',
            'network' => 'network',
            'server' => 'server',
            'license' => 'license',
        ] as $category => $assetCategory) {
            $assetId = 'DISPLAY-'.strtoupper($assetCategory);
            $owner = 'Pemilik '.$assetId;
            $subUnit = 'Unit '.$assetId;
            $this->createCategorizedAsset($assetId, $assetCategory);
            DB::table('asset')
                ->where('asset_ID', $assetId)
                ->update([
                    'asset_owner' => $owner,
                    'asset_sub_unit' => $subUnit,
                ]);

            $response = $this->withSession($this->managerSession())
                ->get(route('asset.index', ['category' => $category]));

            if ($category === 'Hardware_Accessories') {
                $response->assertSee('<dt>Nama pemilik aset</dt><dd>'.$owner.'</dd>', false);
                $response->assertSee('<dt>Unit bahagian</dt><dd>'.$subUnit.'</dd>', false);
                $response->assertDontSee('<th>Unit Bahagian:</th>', false);
            } elseif (in_array($category, ['network', 'server'], true)) {
                $response->assertSee('<dt>Nama pemilik aset</dt><dd>'.$owner.'</dd>', false);
                $response->assertSee('<dt>Unit bahagian</dt><dd>'.$subUnit.'</dd>', false);
                $response->assertSee('class="staff-dialog asset-detail-dialog"', false);
                $response->assertDontSee('>Nama Pemilik aset:</th>', false);
                $response->assertDontSee('<th>Unit Bahagian:</th>', false);
            } else {
                $response->assertSee('aria-label="Susun Pemilik: menaik"', false);
                $response->assertSee('data-label="Pemilik">'.e($owner).'</td>', false);
            }
        }
    }

    public function test_network_edit_form_uses_existing_hardware_type(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createCategorizedAsset('ICT-NETWORK-EDIT-TYPE', 'network');
        DB::table('network')->insert([
            'asset_ID' => 'ICT-NETWORK-EDIT-TYPE',
            'hardware_type' => 'Switch',
            'hardware_status' => 'Baik',
        ]);

        $response = $this->withSession($this->managerSession())
            ->get(route('asset.index', ['category' => 'network']));

        $response->assertSee('data-hardware-type="Switch"', false);
        $response->assertSee('id="editHardwareType"', false);
    }

    public function test_network_and_server_asset_details_avoid_duplicate_type_and_acquisition_date_fields(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createCategorizedAsset('ICT-NETWORK-DETAIL-FIELDS', 'network');
        DB::table('network')->insert([
            'asset_ID' => 'ICT-NETWORK-DETAIL-FIELDS',
            'hardware_type' => 'Switch',
            'hardware_status' => 'Baik',
        ]);
        $this->createCategorizedAsset('ICT-SERVER-DETAIL-FIELDS', 'server');
        DB::table('servers')->insert([
            'asset_ID' => 'ICT-SERVER-DETAIL-FIELDS',
            'server_name' => 'Pelayan ujian',
            'server_status' => 'Baik',
            'server_performance' => 'Baik',
            'server_OS' => 'Linux',
            'receive_date' => '2025-01-21',
        ]);

        $networkResponse = $this->withSession($this->managerSession())
            ->get(route('asset.index', [
                'category' => 'network',
                'open_asset' => 'ICT-NETWORK-DETAIL-FIELDS',
            ]));
        $serverResponse = $this->withSession($this->managerSession())
            ->get(route('asset.index', [
                'category' => 'server',
                'open_asset' => 'ICT-SERVER-DETAIL-FIELDS',
            ]));

        $networkResponse->assertSee('<dt>Jenis perkakasan</dt>', false);
        $networkResponse->assertDontSee('<dt>Jenis</dt>', false);
        $networkResponse->assertSee('<dt>Jenama perkakasan/rangkaian</dt>', false);
        $networkResponse->assertDontSee('<dt>Jenama</dt>', false);
        $serverResponse->assertDontSee('<dt>Jenis</dt>', false);
        $serverResponse->assertSee('<dt>Sistem operasi</dt><dd>Linux</dd>', false);
        $serverResponse->assertDontSee('<dt>Tarikh perolehan pelayan</dt>', false);
        $serverResponse->assertDontSee('<dt>Jenama</dt>', false);
        $serverResponse->assertSee('<dt>Tarikh perolehan aset</dt>', false);
        $serverResponse->assertSee('20/01/2025');
    }

    public function test_main_asset_rows_open_a_full_details_dialog_with_actions(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createAsset();
        $complaintId = $this->createComplaint('ICT-1001', 'Aduan untuk paparan butiran');
        $maintenanceId = $this->createMaintenance($complaintId, 'ICT-1001');
        DB::table('maintenance_status_history')->insert([
            [
                'maintenance_id' => $maintenanceId,
                'status_to' => 'Rekod pertama',
                'changed_at' => '2026-01-10 09:00:00',
            ],
            [
                'maintenance_id' => $maintenanceId,
                'status_to' => 'Rekod kedua',
                'changed_at' => '2026-02-10 09:00:00',
            ],
            [
                'maintenance_id' => $maintenanceId,
                'status_to' => 'Rekod ketiga',
                'changed_at' => '2026-02-10 09:00:00',
            ],
        ]);

        $response = $this->withSession($this->managerSession())
            ->get(route('asset.index', [
                'category' => 'Hardware_Accessories',
                'open_asset' => 'ICT-1001',
                'detail_complaint_id' => ['ICT-1001' => (string) $complaintId],
            ]));

        $assetDialogId = 'asset-details-'.bin2hex('ICT-1001');
        $response->assertSee('class="staff-table asset-table asset-table-main"', false);
        $response->assertSee('<th scope="col">Bil.</th>', false);
        $response->assertSee('aria-label="Susun ID Aset: menaik"', false);
        $response->assertSee('aria-label="Susun Kos Asal: menaik"', false);
        $response->assertSee('aria-label="Susun Status Aset: menaik"', false);
        $response->assertSee('aria-label="Susun Tarikh perolehan aset: menaik"', false);
        $response->assertSee('aria-label="Susun Jumlah kos penyelenggaraan: menaik"', false);
        $response->assertDontSee('<th>Unit Bahagian:</th>', false);
        $response->assertSee('data-detail-dialog="'.$assetDialogId.'"', false);
        $response->assertSee('id="'.$assetDialogId.'"', false);
        $response->assertSee('class="staff-dialog asset-detail-dialog"', false);
        $response->assertSee('data-open-on-load', false);
        $response->assertSee('name="open_asset" value="ICT-1001"', false);
        $response->assertSee('<dt>Nama pemilik aset</dt><dd>Pemilik Ujian</dd>', false);
        $response->assertSee('<dt>Unit bahagian</dt><dd>Unit Ujian</dd>', false);
        $response->assertSee('<dt>Jenis</dt><dd>Desktop</dd>', false);
        $response->assertSee('<dt>Jenama</dt><dd>Acer</dd>', false);
        $response->assertSee('<dt>Status aduan</dt><dd>Baru</dd>', false);
        $response->assertDontSee('Kemaskini status aduan');
        $response->assertDontSee('name="m_status"', false);
        $response->assertDontSee('<dt>Status aset</dt>', false);
        $response->assertSee('<h3>Ulasan dan Syor Staf</h3>', false);
        $response->assertSee('<h3>Rekod perkembangan dan sejarah</h3>', false);
        $firstHistoryPosition = strpos($response->getContent(), 'Rekod pertama');
        $secondHistoryPosition = strpos($response->getContent(), 'Rekod kedua');
        $thirdHistoryPosition = strpos($response->getContent(), 'Rekod ketiga');
        $this->assertIsInt($firstHistoryPosition);
        $this->assertIsInt($secondHistoryPosition);
        $this->assertIsInt($thirdHistoryPosition);
        $this->assertTrue(
            $firstHistoryPosition < $secondHistoryPosition
            && $secondHistoryPosition < $thirdHistoryPosition
        );
        $this->assertDoesNotMatchRegularExpression('/<td[^>]*class="staff-review-column"/', $response->getContent());
        $response->assertDontSee('<details class="asset-audit-history">', false);
        $response->assertSee('Kemaskini');
        $response->assertSee('Padam');

        preg_match(
            '~<tr\s+id="asset-row-'.bin2hex('ICT-1001').'"[^>]*>(.*?)</tr>~s',
            $response->getContent(),
            $rowMatches
        );
        $this->assertArrayHasKey(1, $rowMatches);
        preg_match_all('~<td(?:\s[^>]*)?>~', $rowMatches[1], $cellMatches);
        $this->assertSame(8, count($cellMatches[0]));

        $allComplaintsResponse = $this->withSession($this->managerSession())
            ->get(route('asset.index', [
                'category' => 'Hardware_Accessories',
                'open_asset' => 'ICT-1001',
                'complaint_id' => ['ICT-1001' => 'all'],
            ]));
        $allComplaintsResponse->assertSee('data-open-on-load', false);
        $allComplaintsResponse->assertSee('<option value="all" selected>Umum</option>', false);
        $allComplaintsResponse->assertSee('data-selected-page="asset"', false);
        $allComplaintsResponse->assertSee('<dt>Status aset</dt><dd>Bermasalah</dd>', false);
        $allComplaintsResponse->assertDontSee('<dt>Status aduan</dt>', false);
    }

    public function test_asset_dialog_lists_all_complaint_codes_without_pagination_or_eager_edit_records(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createStaff(2, 'Pegawai Aduan');
        $this->createAsset();

        foreach (array_chunk(range(1, 1000), 100) as $batch) {
            DB::table('complaint')->insert(array_map(fn (int $id): array => [
                'c_ID' => $id, 'asset_ID' => 'ICT-1001', 'c_title' => "Aduan volum {$id}",
                'c_description' => "Perihal khusus {$id}", 'c_date' => '2026-10-01 10:00:00',
            ], $batch));
            DB::table('maintenance')->insert(array_map(fn (int $id): array => [
                'm_ID' => $id, 'c_ID' => $id, 'asset_ID' => 'ICT-1001', 'm_cost' => 12.50,
                'm_status' => $id === 1 ? 'Dalam Proses Penyelenggaraan' : 'Selesai',
                'm_date' => '2026-10-03',
            ], $batch));
        }
        DB::table('asset')->where('asset_ID', 'ICT-1001')->update(['asset_m_grandtotal' => 12500]);
        DB::table('maintenance_status_history')->insert([
            'maintenance_id' => 1, 'change_type' => 'status', 'status_from' => 'Baru',
            'status_to' => 'Dalam Proses Penyelenggaraan', 'Staff_ID' => 2,
            'changed_at' => '2026-10-02 10:00:00',
        ]);

        $dialogId = 'asset-details-'.bin2hex('ICT-1001');
        $url = route('asset.index', ['open_asset' => 'ICT-1001']);
        $header = ['X-Asset-Dialog' => 'inventory'];
        $this->get($url, $header)->assertUnauthorized();
        $optionsHeader = ['X-Asset-Dialog' => 'inventory-complaint-options'];
        $this->getJson($url, $optionsHeader)->assertUnauthorized();

        $this->withSession($this->managerSession());
        $list = $this->get(route('asset.index'))->assertOk()->assertSee('data-detail-url=', false)
            ->assertDontSee('id="'.$dialogId.'"', false)->assertDontSee('Perihal khusus', false);
        $this->assertSame('Dalam Penyelenggaraan', $list->viewData('assets')->first()->display_status);
        $this->assertLessThan(400_000, strlen($list->getContent()));

        $dialog = $this->get($url, $header)->assertOk()->assertSee('id="'.$dialogId.'"', false)
            ->assertDontSee('<!DOCTYPE html>', false)
            ->assertDontSee('Halaman kod aduan')->assertDontSee('name="detail_page"', false)
            ->assertSee('12,500.00')->assertDontSee('Perihal khusus')
            ->assertSee('data-edit-records-url=', false);
        $this->assertLessThan(300_000, strlen($dialog->getContent()));
        $this->assertTrue($dialog->viewData('maintenanceRecordOptionsByAsset')->get('ICT-1001')->isEmpty());

        $document = new DOMDocument;
        $document->loadHTML($dialog->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);
        $options = $xpath->query('//select[@id="detail_complaint_id_ICT-1001"]/option');
        $this->assertSame(
            ['all', ...array_map('strval', range(1000, 1))],
            array_map(fn ($option): string => $option->getAttribute('value'), iterator_to_array($options))
        );
        $this->assertTrue($options->item(0)->hasAttribute('selected'));

        $lastActivity = time() - 60;
        $summary = $this->withSession(['last_activity' => $lastActivity])
            ->get($url, [...$header, 'X-Asset-Deferred-Options' => '1'])
            ->assertOk()->assertSee('data-asset-deferred-options', false)
            ->assertSee('12,500.00')->assertDontSee('Aduan volum')->assertDontSee('Perihal khusus')
            ->assertSessionHas('last_activity', $lastActivity);
        $this->assertSame($dialog->viewData('asset')->edit_version, $summary->viewData('asset')->edit_version);
        $this->assertLessThan(strlen($dialog->getContent()), strlen($summary->getContent()));

        $this->getJson($url, $optionsHeader)
            ->assertOk()->assertJsonCount(1000)->assertJsonPath('0.c_ID', 1000)
            ->assertJsonPath('999.c_ID', 1)->assertJsonPath('999.m_status', 'Dalam Proses Penyelenggaraan')
            ->assertJsonPath('999.c_title', 'Aduan volum 1')
            ->assertJsonMissingPath('999.complaint_description')
            ->assertSessionHas('last_activity', $lastActivity);

        $this->getJson(route('asset.index', ['open_asset' => 'TIADA']), $optionsHeader)->assertNotFound();
        $this->getJson(route('asset.index', [
            'open_asset' => 'ICT-1001', 'detail_complaint_id' => ['ICT-1001' => '9999'],
        ]), $optionsHeader)->assertUnprocessable();

        $lastActivity = time() - 60;
        $deepLink = route('asset.index', ['open_asset' => 'ICT-1001', 'detail_complaint_id' => ['ICT-1001' => '1']]);
        $selected = $this->withSession(['last_activity' => $lastActivity])
            ->get($deepLink, [...$header, 'X-Asset-Dialog-Activity' => '1'])
            ->assertOk()->assertSee('Perihal khusus 1')->assertSee('Staff 2')->assertSee('RM 12.50')
            ->assertSee('RM 12,487.50')->assertDontSee('Perihal khusus 2')
            ->assertSessionHas('last_activity', fn (int $activity): bool => $activity > $lastActivity);
        $this->assertSame([1], $selected->viewData('maintenanceRecordOptionsByAsset')->get('ICT-1001')->pluck('c_ID')->all());

        $this->get($deepLink.'&detail_page=2')->assertOk()
            ->assertSee('data-open-on-load', false)->assertSee('Perihal khusus 1')->assertDontSee('Halaman kod aduan');
        $this->getJson($url, ['X-Asset-Dialog' => 'inventory-edit-records'])
            ->assertOk()->assertJsonCount(1000)->assertJsonPath('999.c_ID', 1);
        $this->withSession(['Staff_ID' => 2, 'last_activity' => time()])
            ->getJson($url, ['X-Asset-Dialog' => 'inventory-edit-records'])->assertForbidden();
    }

    public function test_asset_complaint_options_use_latest_matching_record_and_remain_visible_to_staff(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createStaff(2, 'Pegawai Aduan');
        $this->createAsset();
        $this->createAsset('ICT-1002');

        $complaintId = $this->createComplaint('ICT-1001', 'Aduan aset dipilih');
        $otherComplaintId = $this->createComplaint('ICT-1002', 'Aduan aset lain');
        $this->createMaintenance($complaintId, 'ICT-1001', 'Baru');
        $this->createMaintenance($complaintId, 'ICT-1001', 'Selesai');
        $this->createMaintenance($complaintId, 'ICT-1002', 'Dalam Proses Penyelenggaraan');
        $this->createMaintenance($otherComplaintId, 'ICT-1002', 'Baru');
        $this->createMaintenance($otherComplaintId, 'ICT-1001', 'Dalam Proses Penyelenggaraan');

        $this->withSession($this->staffSession(2))
            ->getJson(route('asset.index', ['open_asset' => 'ICT-1001']), [
                'X-Asset-Dialog' => 'inventory-complaint-options',
            ])->assertOk()->assertExactJson([
                ['c_ID' => $complaintId, 'c_title' => 'Aduan aset dipilih', 'm_status' => 'Selesai'],
            ]);
    }

    public function test_asset_details_dialog_shows_selected_complaint_and_maintenance_in_separate_pages(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createStaff(2, 'Pegawai Aduan');
        $this->createAsset();

        $otherComplaintId = $this->createComplaint('ICT-1001', 'Aduan lain');
        DB::table('complaint')->where('c_ID', $otherComplaintId)->update([
            'nama' => 'Pengadu lain',
            'department' => 'Jabatan lain',
            'c_description' => 'Butiran aduan lain',
        ]);
        $otherMaintenanceId = $this->createMaintenance($otherComplaintId, 'ICT-1001', 'Selesai');

        $selectedComplaintId = $this->createComplaint('ICT-1001', 'Komputer tidak boleh dihidupkan');
        DB::table('complaint')->where('c_ID', $selectedComplaintId)->update([
            'nama' => 'Nur Aina',
            'department' => 'Jabatan Kewangan',
            'c_description' => 'Komputer gagal dihidupkan selepas gangguan bekalan elektrik.',
            'c_date' => '2026-10-12 09:30:00',
        ]);
        $maintenanceId = $this->createMaintenance(
            $selectedComplaintId,
            'ICT-1001',
            'Dalam Proses Penyelenggaraan'
        );
        DB::table('maintenance')->where('m_ID', $maintenanceId)->update([
            'm_cost' => 125.75,
            'm_date' => '2026-10-15',
            'staff_review' => 'Bekalan kuasa telah diperiksa.',
            'staff_review_by' => 2,
        ]);
        DB::table('maintenance')->where('m_ID', $otherMaintenanceId)->update([
            'm_status' => 'Selesai',
        ]);
        DB::table('maintenance_status_history')->insert([
            'maintenance_id' => $maintenanceId,
            'change_type' => 'status',
            'status_from' => 'Baru',
            'status_to' => 'Dalam Proses Penyelenggaraan',
            'Staff_ID' => 2,
            'changed_at' => '2026-10-13 11:00:00',
        ]);

        $response = $this->withSession($this->managerSession())
            ->get(route('asset.index', [
                'category' => 'Hardware_Accessories',
                'open_asset' => 'ICT-1001',
                'detail_complaint_id' => ['ICT-1001' => (string) $selectedComplaintId],
            ]));

        $response->assertSee('Maklumat aset', false);
        $response->assertSee('Maklumat aduan', false);
        $response->assertSee('Maklumat penyelenggaraan', false);
        $response->assertSee('data-selected-page="complaint"', false);
        $response->assertSee('Komputer tidak boleh dihidupkan');
        $response->assertSee('Nur Aina');
        $response->assertSee('Jabatan Kewangan');
        $response->assertSee('Komputer gagal dihidupkan selepas gangguan bekalan elektrik.');
        $response->assertSee('12/10/2026');
        $response->assertSee('125.75');
        $response->assertSee('Bekalan kuasa telah diperiksa.');
        $response->assertSee('Baru');
        $response->assertSee('Dalam Proses Penyelenggaraan');
        $response->assertDontSee('Pengadu lain');
        $response->assertDontSee('Butiran aduan lain');
        $selectedCode = 'AD-'.str_pad((string) $selectedComplaintId, 4, '0', STR_PAD_LEFT);
        $response->assertSee('data-mobile-complaint-label="'.$selectedCode.' · Belum selesai — Komputer tidak boleh dihidupkan"', false);
        $this->assertMatchesRegularExpression(
            '/<option\s+value="'.$selectedComplaintId.'"\s+class="complaint-code-open"\s+selected\s+data-mobile-complaint-label="[^"]+"\s*>\s*'
            .$selectedCode.' — Komputer tidak boleh dihidupkan\s*<\/option>/',
            $response->getContent()
        );
        $this->assertMatchesRegularExpression(
            '/<option\s+value="'.$otherComplaintId.'"\s+class=""\s*>/',
            $response->getContent()
        );
        $response->assertSee('data-detail-dialog="asset-details-'.bin2hex('ICT-1001').'"', false);
    }

    public function test_asset_details_can_open_on_the_asset_panel_with_a_complaint_selected(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createAsset();
        $complaintId = $this->createComplaint('ICT-1001', 'Aduan daripada kad mobile');
        $this->createMaintenance($complaintId, 'ICT-1001');

        $response = $this->withSession($this->managerSession())
            ->get(route('asset.index', [
                'open_asset' => 'ICT-1001',
                'detail_complaint_id' => ['ICT-1001' => (string) $complaintId],
                'detail_tab' => 'asset',
            ]));

        $response->assertOk();
        $response->assertSee('data-open-on-load', false);
        $response->assertSee('data-selected-page="asset"', false);
        $response->assertSee('<option value="asset" selected>Maklumat Aset</option>', false);
        $response->assertSee('Aduan daripada kad mobile');
        $response->assertSee('data-asset-detail-panel="complaint"', false);
    }

    public function test_asset_details_dialog_defaults_to_general_when_only_table_complaint_is_selected(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createAsset();
        $complaintId = $this->createComplaint('ICT-1001', 'Aduan jadual');
        $maintenanceId = $this->createMaintenance($complaintId, 'ICT-1001');
        DB::table('maintenance')->where('m_ID', $maintenanceId)->update([
            'm_cost' => 125.75,
        ]);
        DB::table('asset')->where('asset_ID', 'ICT-1001')->update([
            'asset_m_grandtotal' => 300,
        ]);

        $response = $this->withSession($this->managerSession())
            ->get(route('asset.index', [
                'category' => 'Hardware_Accessories',
                'open_asset' => 'ICT-1001',
                'complaint_id' => ['ICT-1001' => (string) $complaintId],
            ]));

        $asset = $response->viewData('assets')->firstWhere('asset_ID', 'ICT-1001');
        $this->assertSame((string) $complaintId, $asset->complaint_filter);
        $this->assertSame('all', $asset->detail_complaint_filter);
        $this->assertSame(125.75, (float) $asset->maintenance_cost);
        $this->assertSame(300.0, (float) $asset->detail_maintenance_cost);
        $response->assertSee('<option value="all" selected>Umum</option>', false);
        $response->assertSee('<dt>Jumlah kos penyelenggaraan</dt><dd>RM 300.00</dd>', false);
    }

    public function test_asset_complaint_selections_share_one_database_request_and_preserve_validation(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $validSelections = [];

        foreach (['ASSET-A', 'ASSET-B', 'ASSET-C'] as $assetId) {
            $this->createCategorizedAsset($assetId);
            $complaintId = $this->createComplaint($assetId, 'Aduan ujian '.$assetId);
            $this->createMaintenance($complaintId, $assetId);
            $validSelections[$assetId] = (string) $complaintId;
        }

        DB::enableQueryLog();
        DB::flushQueryLog();
        try {
            $this->withSession($this->managerSession())->get(route('asset.index', [
                'complaint_id' => $validSelections,
                'detail_complaint_id' => $validSelections,
            ]))->assertOk();
            $selectionQueries = collect(DB::getQueryLog())
                ->filter(fn (array $query): bool => str_contains($query['query'], 'selection_0'));
            $this->assertCount(1, $selectionQueries);
            $this->assertStringNotContainsString('selection_3', $selectionQueries->first()['query']);
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }

        $this->get(route('asset.index', [
            'complaint_id' => ['ASSET-A' => $validSelections['ASSET-B']],
            'detail_complaint_id' => ['MISSING-ASSET' => 'all'],
        ]))->assertSessionHasErrors([
            'complaint_id' => 'Kod aduan yang dipilih tidak sah untuk aset ini.',
            'detail_complaint_id' => 'Kod aduan yang dipilih tidak sah untuk aset ini.',
        ]);
    }

    public function test_details_complaint_selection_does_not_change_the_general_asset_table_cost(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createAsset();
        $complaintId = $this->createComplaint('ICT-1001', 'Aduan untuk maklumat penuh');
        $maintenanceId = $this->createMaintenance($complaintId, 'ICT-1001');
        DB::table('maintenance')->where('m_ID', $maintenanceId)->update([
            'm_cost' => 125.75,
        ]);
        DB::table('asset')->where('asset_ID', 'ICT-1001')->update([
            'asset_m_grandtotal' => 300,
        ]);

        $response = $this->withSession($this->managerSession())
            ->get(route('asset.index', [
                'category' => 'Hardware_Accessories',
                'open_asset' => 'ICT-1001',
                'detail_complaint_id' => ['ICT-1001' => (string) $complaintId],
            ]));

        $asset = $response->viewData('assets')->firstWhere('asset_ID', 'ICT-1001');
        $this->assertSame('all', $asset->complaint_filter);
        $this->assertSame(300.0, (float) $asset->maintenance_cost);
        $this->assertSame((string) $complaintId, $asset->detail_complaint_filter);
        $this->assertSame(125.75, (float) $asset->detail_maintenance_cost);

        preg_match(
            '~<tr\s+id="asset-row-'.bin2hex('ICT-1001').'"[^>]*>(.*?)</tr>~s',
            $response->getContent(),
            $rowMatches
        );
        $this->assertArrayHasKey(1, $rowMatches);
        $this->assertStringContainsString('RM 300.00', $rowMatches[1]);
        $response->assertSee('<dt>Jumlah kos penyelenggaraan</dt><dd>RM 125.75</dd>', false);
        $response->assertSee('name="detail_complaint_id[ICT-1001]"', false);
        $response->assertDontSee('<th>Tarikh Dijadualkan:</th>', false);
    }

    public function test_completed_complaint_cannot_open_asset_update_form(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createAsset();
        $complaintId = $this->createComplaint('ICT-1001', 'Aduan selesai');
        $this->createMaintenance($complaintId, 'ICT-1001', 'Selesai');

        $response = $this->withSession($this->managerSession())
            ->get(route('asset.index', [
                'category' => 'Hardware_Accessories',
                'open_asset' => 'ICT-1001',
                'complaint_id' => ['ICT-1001' => (string) $complaintId],
            ]));

        $response->assertOk();
        $response->assertSee('data-update-url=', false);
        $response->assertSee('&quot;m_status&quot;:&quot;Selesai&quot;', false);
    }

    public function test_empty_asset_tables_span_all_visible_columns(): void
    {
        $this->createAssetTables();
        $this->createManager();

        $mainResponse = $this->withSession($this->managerSession())
            ->get(route('asset.index', ['category' => 'Hardware_Accessories']));
        $networkResponse = $this->withSession($this->managerSession())
            ->get(route('asset.index', ['category' => 'network']));
        $licenseResponse = $this->withSession($this->managerSession())
            ->get(route('asset.index', ['category' => 'license']));
        $serverResponse = $this->withSession($this->managerSession())
            ->get(route('asset.index', ['category' => 'server']));

        $mainResponse->assertSee('colspan="8"', false);
        $networkResponse->assertSee('colspan="8"', false);
        $licenseResponse->assertSee('colspan="7"', false);
        $serverResponse->assertSee('<td role="cell" colspan="7">Tiada rekod aset dijumpai.</td>', false);
    }

    public function test_network_table_displays_asset_cost_maintenance_total_brand_and_hardware_status_label(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createCategorizedAsset('ICT-NET-TABLE', 'network');
        DB::table('asset')
            ->where('asset_ID', 'ICT-NET-TABLE')
            ->update([
                'brand' => 'Cisco',
                'asset_cost' => 2500,
                'asset_m_grandtotal' => 475.50,
            ]);
        DB::table('network')->insert([
            'asset_ID' => 'ICT-NET-TABLE',
            'ip_address' => '192.168.1.20',
            'hardware_type' => 'Router',
            'hardware_status' => 'Baik',
        ]);

        $response = $this->withSession($this->managerSession())
            ->get(route('asset.index', ['category' => 'network']));

        $response->assertOk();
        $response->assertSeeText('Jenama Perkakasan/Rangkaian:');
        $response->assertSee('aria-label="Susun Kos Asal: menaik"', false);
        $response->assertSee('data-label="Kos asal">RM 2,500.00</td>', false);
        $response->assertDontSee('data-label="Kos aset"', false);
        $response->assertSeeText('Jumlah Kos Penyelenggaraan:');
        $response->assertSeeText('Status Perkakasan:');
        $response->assertSeeText('Cisco');
        $response->assertSeeText('RM 2,500.00');
        $response->assertSeeText('RM 475.50');
        $response->assertDontSeeText('Status:');
    }

    #[TestWith([2500, 2500, 'RM 2,500.00'])]
    #[TestWith([0, 2500, 'RM 0.00'])]
    #[TestWith([null, 1600, 'RM 1,600.00'])]
    #[TestWith([null, null, '—'])]
    public function test_network_details_show_one_original_cost(?int $assetCost, ?int $hardwarePrice, string $displayCost): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createCategorizedAsset('ICT-NET-COST', 'network');
        DB::table('asset')->where('asset_ID', 'ICT-NET-COST')->update(['asset_cost' => $assetCost]);
        DB::table('network')->insert(['asset_ID' => 'ICT-NET-COST', 'hardware_price' => $hardwarePrice]);

        $url = route('asset.index', ['category' => 'network', 'open_asset' => 'ICT-NET-COST']);
        foreach ([[], ['X-Asset-Dialog' => 'inventory']] as $headers) {
            $response = $this->withSession($this->managerSession())->get($url, $headers);
            $response->assertOk()
                ->assertSee('<dt>Kos asal</dt><dd>'.$displayCost.'</dd>', false)
                ->assertDontSee('<dt>Kos rangkaian</dt>', false);
            $this->assertSame(1, substr_count($response->getContent(), '<dt>Kos asal</dt>'));
        }
    }

    #[TestWith(['Pelayan Utama', 'Pelayan Utama'])]
    #[TestWith([null, 'Aset ICT-SERVER-NAME'])]
    public function test_server_details_show_one_labelled_name(?string $serverName, string $displayName): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createCategorizedAsset('ICT-SERVER-NAME', 'server');
        DB::table('servers')->insert(['asset_ID' => 'ICT-SERVER-NAME', 'server_name' => $serverName]);

        $url = route('asset.index', ['category' => 'server', 'open_asset' => 'ICT-SERVER-NAME']);
        foreach ([[], ['X-Asset-Dialog' => 'inventory']] as $headers) {
            $response = $this->withSession($this->managerSession())->get($url, $headers);
            $response->assertOk()
                ->assertSee('<dt>Nama pelayan</dt><dd>'.$displayName.'</dd>', false)
                ->assertDontSee('<dt>Nama aset</dt>', false)
                ->assertSee('data-asset-name="Aset ICT-SERVER-NAME"', false);
            $this->assertSame(1, substr_count($response->getContent(), '<dt>Nama pelayan</dt>'));
        }
    }

    public function test_asset_list_displays_ten_records_per_page_and_pagination_position(): void
    {
        $this->createAssetTables();
        $this->createManager();

        $this->createAsset('PAGE-01');

        $singlePageResponse = $this->withSession($this->managerSession())
            ->get(route('asset.index', ['category' => 'Hardware_Accessories']));
        $singlePageResponse->assertSeeText('Papar 1 hingga 1 daripada 1 jumlah keseluruhan rekod');
        $singlePageResponse->assertSeeText('1 daripada 1 halaman');
        $singlePageResponse->assertSee('aria-label="Halaman sebelumnya" aria-disabled="true"', false);

        for ($assetNumber = 2; $assetNumber <= 11; $assetNumber++) {
            $this->createAsset('PAGE-'.str_pad((string) $assetNumber, 2, '0', STR_PAD_LEFT));
        }

        $firstPageResponse = $this->withSession($this->managerSession())
            ->get(route('asset.index', ['category' => 'Hardware_Accessories']));
        $firstPageAssets = $firstPageResponse->viewData('assets');

        $this->assertSame(10, $firstPageAssets->perPage());
        $this->assertSame(10, $firstPageAssets->count());
        $this->assertSame(11, $firstPageAssets->total());
        $this->assertSame('PAGE-01', $firstPageAssets->first()->asset_ID);
        $this->assertSame('PAGE-10', $firstPageAssets->last()->asset_ID);
        $firstPageResponse->assertSeeText('Papar 1 hingga 10 daripada 11 jumlah keseluruhan rekod');
        $firstPageResponse->assertSeeText('1 daripada 2 halaman');
        $firstPageResponse->assertSee('<th scope="col">Bil.</th>', false);
        $firstPageResponse->assertSee('class="asset-row-number">01</td>', false);
        $firstPageResponse->assertSee('class="asset-row-number">10</td>', false);
        $firstPageResponse->assertSee('aria-label="Halaman pertama" aria-disabled="true"', false);
        $firstPageResponse->assertSee('aria-label="Halaman seterusnya"', false);
        $firstPageResponse->assertSee('data-pagination-toggle', false);
        $firstPageResponse->assertSee('name="page"', false);
        $firstPageResponse->assertSee('max="2"', false);
        $firstPageResponse->assertDontSee('record-pagination-jump-submit', false);
        $firstPageResponse->assertSee('autocomplete="off"', false);

        $secondPageResponse = $this->withSession($this->managerSession())
            ->get(route('asset.index', ['category' => 'Hardware_Accessories', 'page' => 2]));
        $secondPageAssets = $secondPageResponse->viewData('assets');

        $this->assertSame(1, $secondPageAssets->count());
        $this->assertSame('PAGE-11', $secondPageAssets->sole()->asset_ID);
        $secondPageResponse->assertSeeText('Papar 11 hingga 11 daripada 11 jumlah keseluruhan rekod');
        $secondPageResponse->assertSeeText('2 daripada 2 halaman');
        $secondPageResponse->assertSee('class="asset-row-number">11</td>', false);
        $secondPageResponse->assertSee('title="Halaman pertama"', false);
        $secondPageResponse->assertSee('aria-label="Halaman seterusnya" aria-disabled="true"', false);
    }

    public function test_asset_list_options_preserve_filters_and_open_target_on_sorted_page(): void
    {
        $this->createAssetTables();
        $this->createManager();

        for ($number = 1; $number <= 26; $number++) {
            $this->createCategorizedAsset(sprintf('MAIN-%02d', $number), 'Hardware_Accessories');
        }
        $this->createCategorizedAsset('OTHER', 'Hardware_Accessories');
        $this->withSession($this->managerSession());

        $parameters = ['category' => 'Hardware_Accessories', 'q' => 'MAIN-', 'status' => 'Baik', 'sort' => 'asc', 'per_page' => 25];
        $firstPage = $this->get(route('asset.index', $parameters))->assertOk()->viewData('assets');
        $this->assertSame(25, $firstPage->perPage());
        $this->assertSame('MAIN-01', $firstPage->first()->asset_ID);
        $this->assertSame('MAIN-25', $firstPage->last()->asset_ID);
        $this->assertSame(route('asset.index', ['category' => 'Hardware_Accessories', 'q' => 'MAIN-', 'status' => 'Baik', 'per_page' => 25, 'page' => 2]), $firstPage->nextPageUrl());

        $target = $this->get(route('asset.index', [...$parameters, 'open_asset' => 'MAIN-26']))
            ->assertOk()
            ->assertSee('data-open-on-load', false);
        $this->assertSame(2, $target->viewData('assets')->currentPage());
        $this->assertSame('MAIN-26', $target->viewData('assets')->first()->asset_ID);

        $fallback = $this->get(route('asset.index', ['sort' => ['asc'], 'per_page' => 101]))
            ->assertOk()
            ->viewData('assets');
        $this->assertSame(10, $fallback->perPage());
        $this->assertSame('MAIN-01', $fallback->first()->asset_ID);
    }

    public function test_custom_column_sort_keeps_filters_and_opens_asset_on_the_correct_page(): void
    {
        $this->createAssetTables();
        $this->createManager();

        foreach (range(1, 12) as $number) {
            $id = sprintf('SORT-%02d', $number);
            $this->createAsset($id);
            DB::table('asset')->where('asset_ID', $id)->update(['asset_cost' => 13 - $number]);
        }

        $filters = ['category' => 'Hardware_Accessories', 'q' => 'SORT-', 'status' => 'Baik', 'year' => '2025', 'sort_by' => 'cost'];
        $response = $this->withSession($this->managerSession())
            ->get(route('asset.index', $filters))->assertOk()->assertSee('aria-sort="ascending"', false);
        $assets = $response->viewData('assets');
        $this->assertSame('SORT-12', $assets->first()->asset_ID);
        $this->assertSame('SORT-03', $assets->last()->asset_ID);

        parse_str(parse_url($assets->nextPageUrl(), PHP_URL_QUERY), $next);
        $this->assertSame($filters + ['page' => '2'], array_replace(array_intersect_key($filters, $next), $next));

        $target = $this->get(route('asset.index', $filters + ['open_asset' => 'SORT-01']))->assertOk()
            ->assertSee('data-open-on-load', false)->viewData('assets');
        $this->assertSame(2, $target->currentPage());
        $this->assertSame(['SORT-02', 'SORT-01'], $target->pluck('asset_ID')->all());
    }

    #[TestWith(['all', 'Hardware_Accessories', 'name', 'Nama:'])]
    #[TestWith(['Hardware_Accessories', 'Hardware_Accessories', 'name', 'Nama:'])]
    #[TestWith(['network', 'network', 'name', 'Nama:'])]
    #[TestWith(['server', 'server', 'server_name', 'Nama Pelayan:'])]
    #[TestWith(['license', 'license', 'name', 'Nama Aset:'])]
    #[TestWith(['maintenance-heavy', 'Hardware_Accessories', 'name', 'Nama aset'])]
    #[TestWith(['maintenance-light', 'Hardware_Accessories', 'name', 'Nama aset'])]
    public function test_asset_category_column_links_cycle_through_three_sort_states(string $category, string $assetCategory, string $key, string $label): void
    {
        $this->createAssetTables();
        $this->createManager();

        foreach (['SORT-01' => 'Zulu', 'SORT-02' => 'Alfa'] as $id => $name) {
            $this->createCategorizedAsset($id, $assetCategory);
            DB::table('asset')->where('asset_ID', $id)->update(['asset_name' => $name]);

            if ($assetCategory === 'server') {
                DB::table('servers')->insert(['asset_ID' => $id, 'server_name' => $name]);
            }
            if (str_starts_with($category, 'maintenance-')) {
                $complaint = $this->createComplaint($id, 'Aduan '.$id);
                $maintenance = $this->createMaintenance($complaint, $id);
                DB::table('maintenance')->where('m_ID', $maintenance)
                    ->update(['m_cost' => $category === 'maintenance-heavy' ? 50 : 0]);
            }
        }

        $response = $this->withSession($this->managerSession())
            ->get(route('asset.index', ['category' => $category]))->assertOk()
            ->assertDontSee('<select name="sort"', false);

        foreach ([
            ["Susun {$label} menaik", 'ascending', ['SORT-02', 'SORT-01']],
            ["Susun {$label} menurun", 'descending', ['SORT-01', 'SORT-02']],
            ["Kembali ke susunan asal daripada {$label}", null, ['SORT-01', 'SORT-02']],
        ] as [$action, $state, $ids]) {
            $document = new DOMDocument;
            $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
            $xpath = new DOMXPath($document);
            $href = $xpath->evaluate('string(//thead//a[@aria-label="'.$action.'"]/@href)');
            $mobileHref = $xpath->evaluate('string(//*[@id="assetResults"]//nav[@aria-label="Susun senarai aset"]/a[@aria-label="'.$action.'"]/@href)');
            $this->assertNotSame('', $href);
            $this->assertSame($href, $mobileHref);

            $response = $this->get($href)->assertOk()->assertViewHas('sortBy', $state === null ? null : $key);
            $paginator = match ($category) {
                'maintenance-heavy' => $response->viewData('maintenanceGroups')['berat']['assets'],
                'maintenance-light' => $response->viewData('maintenanceGroups')['ringan']['assets'],
                default => $response->viewData('assets'),
            };
            $this->assertSame($ids, $paginator->pluck('asset_ID')->all());
            $this->assertSame(1, $paginator->currentPage());

            if ($state === null) {
                $response->assertDontSee('aria-sort=', false);
            } else {
                $response->assertSee('aria-sort="'.$state.'"', false);
            }
        }
    }

    public function test_descending_network_target_with_missing_hardware_uses_the_sorted_page(): void
    {
        $this->createAssetTables();
        $this->createManager();

        for ($number = 1; $number <= 25; $number++) {
            $assetId = sprintf('NETWORK-%02d', $number);
            $this->createCategorizedAsset($assetId, 'network');
            DB::table('network')->insert([
                'asset_ID' => $assetId,
                'hardware_type' => 'Router',
                'hardware_status' => 'Baik',
            ]);
        }
        $this->createCategorizedAsset('NETWORK-26', 'network');

        $response = $this->withSession($this->managerSession())
            ->get(route('asset.index', [
                'category' => 'network',
                'sort' => 'desc',
                'per_page' => 25,
                'open_asset' => 'NETWORK-26',
            ]))
            ->assertOk();

        $this->assertSame(2, $response->viewData('assets')->currentPage());
        $this->assertSame(['NETWORK-26'], $response->viewData('assets')->pluck('asset_ID')->all());
    }

    public function test_asset_sort_uses_displayed_network_cost_and_license_status(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->travelTo('2026-12-30 10:00:00');

        foreach (['NET-01' => 200, 'NET-02' => 50] as $id => $price) {
            $this->createCategorizedAsset($id, 'network');
            DB::table('asset')->where('asset_ID', $id)->update(['asset_cost' => null]);
            DB::table('network')->insert(['asset_ID' => $id, 'hardware_price' => $price]);
        }

        foreach (['LIC-01' => '2026-01-01', 'LIC-02' => '2027-01-01'] as $id => $expires) {
            $this->createCategorizedAsset($id, 'license');
            $license = DB::table('license')->insertGetId([
                'license_name' => $id,
                'license_status' => 'Aktif',
                'expiration_date' => $expires,
                'license_price' => 500,
            ]);
            DB::table('asset_license')->insert(['asset_ID' => $id, 'License_ID' => $license]);
        }

        $this->withSession($this->managerSession());

        foreach (['all', 'network'] as $category) {
            $assets = $this->get(route('asset.index', ['category' => $category, 'q' => 'NET-', 'sort_by' => 'cost']))
                ->assertOk()->viewData('assets');
            $this->assertSame(['NET-02', 'NET-01'], $assets->pluck('asset_ID')->all());
        }

        foreach (['all', 'license'] as $category) {
            $assets = $this->get(route('asset.index', ['category' => $category, 'q' => 'LIC-', 'sort_by' => 'status']))
                ->assertOk()->viewData('assets');
            $this->assertSame(['LIC-02', 'LIC-01'], $assets->pluck('asset_ID')->all());
            $this->assertSame(['Aktif', 'Tamat Tempoh'], $assets->pluck('license_status')->all());
        }
    }

    public function test_inventory_status_sort_uses_asset_workflow_in_both_directions(): void
    {
        $this->createAssetTables();
        $this->createManager();

        foreach (['SORT-01', 'SORT-02', 'SORT-03', 'SORT-04', 'SORT-05', 'SORT-06'] as $id) {
            $this->createAsset($id);
        }

        DB::table('asset')->where('asset_ID', 'SORT-01')->update(['asset_status' => 'Dilupuskan']);
        DB::table('asset')->where('asset_ID', 'SORT-03')->update(['asset_status' => 'Bermasalah']);

        $selected = [];
        foreach ([
            'SORT-02' => 'Selesai',
            'SORT-04' => 'Dalam Proses Penyelenggaraan',
            'SORT-05' => 'Dalam Proses Gantian',
            'SORT-06' => 'Selesai',
        ] as $id => $status) {
            $complaint = $this->createComplaint($id, 'Aduan '.$id);
            $this->createMaintenance($complaint, $id, $status);

            if ($id === 'SORT-06') {
                $selected[$id] = (string) $complaint;
            }
        }

        $this->withSession($this->managerSession());

        foreach (['all', 'Hardware_Accessories'] as $category) {
            foreach ([
                'asc' => ['SORT-03', 'SORT-04', 'SORT-05', 'SORT-02', 'SORT-06', 'SORT-01'],
                'desc' => ['SORT-01', 'SORT-06', 'SORT-02', 'SORT-05', 'SORT-04', 'SORT-03'],
            ] as $direction => $expected) {
                $assets = $this->get(route('asset.index', [
                    'category' => $category,
                    'sort_by' => 'status',
                    'sort' => $direction,
                    'complaint_id' => $selected,
                ]))->assertOk()->viewData('assets');

                $this->assertSame($expected, $assets->pluck('asset_ID')->all());
            }
        }
    }

    public function test_open_asset_opens_selected_main_asset_on_its_paginated_page(): void
    {
        $this->createAssetTables();
        $this->createManager();

        for ($number = 1; $number <= 11; $number++) {
            $this->createCategorizedAsset(
                'MAIN-'.str_pad((string) $number, 2, '0', STR_PAD_LEFT),
                'Hardware_Accessories'
            );
        }

        $complaintId = $this->createComplaint('MAIN-11', 'Aduan untuk aset halaman kedua');
        $this->createMaintenance($complaintId, 'MAIN-11');

        $firstPage = $this->withSession($this->managerSession())
            ->get(route('asset.index', ['category' => 'Hardware_Accessories']))
            ->assertOk();
        $firstPage->assertSee('<select id="asset-mobile-category" data-asset-mobile-category>', false);
        preg_match_all('/<select id="([^"]+)" data-asset-mobile-detail>/', $firstPage->getContent(), $mobileDetailIds);
        $this->assertCount(10, $mobileDetailIds[1]);
        $this->assertCount(10, array_unique($mobileDetailIds[1]));

        $response = $this->withSession($this->managerSession())
            ->get(route('asset.index', [
                'category' => 'Hardware_Accessories',
                'open_asset' => 'MAIN-11',
                'detail_complaint_id' => ['MAIN-11' => (string) $complaintId],
            ]));

        $response->assertOk();
        $this->assertSame(2, $response->viewData('assets')->currentPage());
        $this->assertSame(
            ['MAIN-11'],
            $response->viewData('assets')->getCollection()->pluck('asset_ID')->all()
        );
        $this->assertMatchesRegularExpression(
            '/data-asset-id="MAIN-11"\s+data-open-on-load/',
            $response->getContent()
        );
        $response->assertSee('data-selected-page="complaint"', false);
    }

    public function test_open_asset_opens_selected_network_asset_on_its_paginated_page(): void
    {
        $this->createAssetTables();
        $this->createManager();

        for ($number = 1; $number <= 11; $number++) {
            $assetId = 'NETWORK-'.str_pad((string) $number, 2, '0', STR_PAD_LEFT);
            $this->createCategorizedAsset($assetId, 'network');
            DB::table('network')->insert([
                'asset_ID' => $assetId,
                'hardware_type' => 'Router',
                'hardware_status' => 'Baik',
            ]);
        }

        $response = $this->withSession($this->managerSession())
            ->get(route('asset.index', [
                'category' => 'network',
                'open_asset' => 'NETWORK-11',
            ]));

        $response->assertOk();
        $this->assertSame(2, $response->viewData('assets')->currentPage());
        $this->assertSame(
            ['NETWORK-11'],
            $response->viewData('assets')->getCollection()->pluck('asset_ID')->all()
        );
        $this->assertMatchesRegularExpression(
            '/data-asset-id="NETWORK-11"\s+data-open-on-load/',
            $response->getContent()
        );
    }

    public function test_open_asset_opens_network_asset_without_hardware_record_on_its_paginated_page(): void
    {
        $this->createAssetTables();
        $this->createManager();

        for ($number = 1; $number <= 11; $number++) {
            $this->createCategorizedAsset(
                'NETWORK-'.str_pad((string) $number, 2, '0', STR_PAD_LEFT),
                'network'
            );
        }

        $response = $this->withSession($this->managerSession())
            ->get(route('asset.index', [
                'category' => 'network',
                'open_asset' => 'NETWORK-11',
            ]));

        $response->assertOk();
        $this->assertSame(2, $response->viewData('assets')->currentPage());
        $this->assertSame(
            ['NETWORK-11'],
            $response->viewData('assets')->getCollection()->pluck('asset_ID')->all()
        );
        $this->assertMatchesRegularExpression(
            '/data-asset-id="NETWORK-11"\s+data-open-on-load/',
            $response->getContent()
        );
    }

    public function test_open_asset_opens_selected_server_asset_on_its_paginated_page(): void
    {
        $this->createAssetTables();
        $this->createManager();

        for ($number = 1; $number <= 11; $number++) {
            $this->createCategorizedAsset(
                'SERVER-'.str_pad((string) $number, 2, '0', STR_PAD_LEFT),
                'server'
            );
        }

        $response = $this->withSession($this->managerSession())
            ->get(route('asset.index', [
                'category' => 'server',
                'open_asset' => 'SERVER-11',
            ]));

        $response->assertOk();
        $this->assertSame(2, $response->viewData('assets')->currentPage());
        $this->assertSame(
            ['SERVER-11'],
            $response->viewData('assets')->getCollection()->pluck('asset_ID')->all()
        );
        $this->assertMatchesRegularExpression(
            '/data-asset-id="SERVER-11"\s+data-open-on-load/',
            $response->getContent()
        );
    }

    public function test_license_notification_opens_the_selected_asset_on_its_paginated_page(): void
    {
        $this->createAssetTables();
        $this->createManager();

        for ($number = 1; $number <= 12; $number++) {
            $this->createCategorizedAsset('LICENSE-'.str_pad((string) $number, 2, '0', STR_PAD_LEFT), 'license');
        }

        $response = $this->withSession($this->managerSession())
            ->get(route('asset.index', [
                'category' => 'license',
                'goto_license' => 'LICENSE-11',
                'open_asset' => 'LICENSE-11',
            ]));

        $response->assertOk();
        $this->assertSame(2, $response->viewData('assets')->currentPage());
        $this->assertMatchesRegularExpression('/data-asset-id="LICENSE-11"\s+data-open-on-load/', $response->getContent());
        $response->assertSee('Maklumat lesen perisian');
    }

    public function test_missing_license_notification_target_preserves_the_requested_page(): void
    {
        $this->createAssetTables();
        $this->createManager();

        for ($number = 1; $number <= 11; $number++) {
            $this->createCategorizedAsset('LICENSE-'.str_pad((string) $number, 2, '0', STR_PAD_LEFT), 'license');
        }

        $response = $this->withSession($this->managerSession())
            ->get(route('asset.index', [
                'category' => 'license',
                'goto_license' => 'LICENSE-MISSING',
                'open_asset' => 'LICENSE-MISSING',
                'page' => 2,
            ]));

        $response->assertOk();
        $this->assertSame(2, $response->viewData('assets')->currentPage());
        $response->assertDontSee('data-asset-id="LICENSE-MISSING"', false);
    }

    public function test_asset_search_and_status_filter_submit_automatically_without_action_buttons(): void
    {
        $this->createAssetTables();
        $this->createManager();

        $response = $this->withSession($this->managerSession())
            ->get(route('asset.index', [
                'category' => 'Hardware_Accessories',
                'q' => 'ICT-',
                'status' => 'Baik',
            ]));

        $response->assertSee('data-auto-submit-search', false);
        $response->assertSee('data-auto-submit-query', false);
        $response->assertSee('data-auto-submit-filter', false);
        $response->assertSee('data-asset-category-tab', false);
        $response->assertSee('id="assetResults"', false);
        $response->assertSee('id="assetSearchStatus"', false);
        $response->assertSee('role="status" aria-live="polite"', false);
        $response->assertSee('value="ICT-"', false);
        $response->assertSee(
            'href="'.e(route('asset.index', ['category' => 'server', 'q' => 'ICT-'])).'"',
            false
        );
        $response->assertSee('<option value="Baik" selected>', false);
        $response->assertDontSee('>Carian</b>', false);
        $response->assertDontSee('asset-reset', false);

        $this->get(route('asset.index', ['q' => ['ICT-']]))
            ->assertOk()
            ->assertViewHas('search', '');
    }

    public function test_asset_forms_show_configured_unit_options(): void
    {
        $this->createAssetTables();
        $this->createManager();
        config(['departments.asset_units' => ['Unit Kewangan', 'Unit Rekod & Aset']]);

        $response = $this->withSession([
            ...$this->managerSession(),
            '_old_input' => ['asset_sub_unit' => 'Unit Rekod & Aset'],
        ])->get(route('asset.index'));

        $response->assertSeeInOrder([
            '<select id="asset_sub_unit" name="asset_sub_unit" required>',
            '<option value="Unit Kewangan"',
            '<option value="Unit Rekod &amp; Aset" selected>',
            '</select>',
            '<select id="editAssetSubUnit" name="asset_sub_unit" required>',
            '<option value="Unit Kewangan"',
            '<option value="Unit Rekod &amp; Aset"',
            '</select>',
        ], false);
    }

    public function test_manager_sees_asset_edit_and_delete_controls(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createAsset();

        $response = $this->withSession($this->managerSession())
            ->get(route('asset.index'));

        $response->assertSee('Kemaskini');
        $response->assertSee('Padam');
        $response->assertSee('assetEditDialog', false);
        $response->assertSee('id="editAssetFormTitle">Kemaskini Maklumat Aset', false);
        $response->assertSee('id="editGeneralAssetFields"', false);
        $response->assertSee('id="editAssetMaintenanceFields"', false);
        $response->assertSee('assetCreateDialog', false);
        $response->assertSee('id="editAssetStatus"', false);
        $response->assertSee('id="editSelectedComplaintStatus"', false);
        $response->assertSee('name="maintenance_status"', false);
        $response->assertSee('name="scheduled_date"', false);
        preg_match(
            '/<select id="editSelectedComplaintStatus"[^>]*>(.*?)<\/select>/s',
            $response->getContent(),
            $complaintStatusSelect
        );
        $this->assertNotEmpty($complaintStatusSelect);
        $this->assertStringNotContainsString('Dilupuskan', $complaintStatusSelect[1]);
        $response->assertSee(
            '<div id="editSelectedComplaintStatusField" class="asset-edit-maintenance-status" hidden>',
            false
        );
        $response->assertSee('id="editSelectedComplaintCode"', false);
        $response->assertSee('id="maintenanceAssetName" name="asset_name" type="hidden" disabled', false);
        $response->assertSee('id="maintenanceAssetOwner" name="asset_owner" type="hidden" disabled', false);
        $response->assertDontSee('Semua aset');
        $response->assertSee('editAssetLicenseFields', false);
        $response->assertSee('Pembaharuan Lesen');
        $response->assertSee('editExpirationDate', false);
        $response->assertDontSee('id="editAmountPaid"', false);
        $response->assertSee('editAssetBrandField', false);
        $response->assertSee('editDateReceivedValue', false);
        $response->assertSee('name="form_source" value="asset_create"', false);
        $response->assertSee('name="asset_category"', false);
        $response->assertSee('name="maintenance_record_id"', false);
        $response->assertSee('name="hardware_status"', false);
        $response->assertSee('placeholder="Masukkan jenis perkakasan"', false);
        $response->assertSee('name="hardware_type"', false);
        $response->assertSee('id="editHardwareStatus"', false);
        $response->assertSee('id="editAssetServerFields"', false);
        $response->assertSee('name="server_OS"', false);
        $response->assertSee('name="server_performance"', false);
        foreach (['Baik', 'Dalam Penyelenggaraan', 'Dalam Gantian', 'Selesai'] as $status) {
            $response->assertSee('value="'.$status.'"', false);
        }
        $response->assertSee(
            route('asset.update', ['assetId' => '__ASSET_ID__']),
            false
        );
        $response->assertSee(
            'action="'.route('asset.destroy').'"',
            false
        );
        $response->assertSee('name="aksi" value="padam_aset"', false);
        $response->assertSee('name="asset_ID" value="ICT-1001"', false);
    }

    public function test_general_asset_edits_show_info_when_no_changes_are_made(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createAsset();

        $response = $this->withSession($this->managerSession())
            ->get(route('asset.index', ['category' => 'Hardware_Accessories']));

        $response->assertSee('id="assetEditForm"', false);
        $response->assertSee('data-complaint-filter="all"', false);
        $response->assertSee('data-asset-category="Hardware_Accessories"', false);
    }

    public function test_server_edit_button_contains_server_details(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createCategorizedAsset('ICT-SERVER-1', 'server');
        DB::table('servers')->insert([
            'asset_ID' => 'ICT-SERVER-1',
            'server_OS' => 'Ubuntu Server',
            'server_performance' => 'Baik',
        ]);

        $response = $this->withSession($this->managerSession())
            ->get(route('asset.index', ['category' => 'server']));

        $response->assertSee('data-server-os="Ubuntu Server"', false);
        $response->assertSee('data-server-performance="Baik"', false);
    }

    public function test_non_manager_cannot_register_an_asset_or_see_the_create_button(): void
    {
        $this->createAssetTables();
        $this->createStaff(1, 'Pegawai Teknologi Maklumat');

        $indexResponse = $this->withSession($this->staffSession(1))
            ->get(route('asset.index'));

        $indexResponse->assertDontSee('Tambah Aset');

        $storeResponse = $this->withSession($this->staffSession(1))
            ->post(route('asset.store'), [
                'asset_ID' => 'ICT-3001',
                'asset_name' => 'Komputer baharu',
                'asset_category' => 'Hardware_Accessories',
                'asset_type' => 'Desktop',
                'asset_cost' => '3000.00',
                'asset_status' => 'Baik',
                'date_received' => '2026-10-13',
            ]);

        $storeResponse->assertForbidden();
        $this->assertDatabaseMissing('asset', ['asset_ID' => 'ICT-3001']);

        $renewResponse = $this->withSession($this->staffSession(1))
            ->post(route('asset.license.renew', ['assetId' => 'ICT-3001']), [
                'expiration_date' => '2027-12-31',
                'amount_paid' => '100.00',
            ]);

        $renewResponse->assertForbidden();
    }

    public function test_manager_sees_only_complaint_codes_linked_to_each_asset_for_maintenance_update(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createAsset();
        $this->createAsset('ICT-1002');
        $complaintId = $this->createComplaint('ICT-1001', 'Penyelenggaraan komputer');
        $maintenanceId = DB::table('maintenance')->insertGetId([
            'asset_ID' => 'ICT-1001',
            'c_ID' => $complaintId,
            'm_status' => 'Dalam Proses Penyelenggaraan',
            'm_date' => '2026-10-01',
        ]);
        $mismatchedComplaintId = $this->createComplaint('ICT-1002', 'Aduan aset lain');
        DB::table('maintenance')->insert([
            'asset_ID' => 'ICT-1001',
            'c_ID' => $mismatchedComplaintId,
            'm_status' => 'Baru',
        ]);

        $response = $this->withSession($this->managerSession())
            ->get(route('asset.index'));

        $response->assertSee('data-maintenance-records=', false);
        $response->assertSee('name="detail_complaint_id[ICT-1001]"', false);
        $response->assertSee('id="detail_complaint_id_ICT-1001"', false);
        $response->assertSee('data-complaint-filter="all"', false);
        $response->assertSee('id="editMaintenanceRecordField"', false);
        $response->assertSee('<label for="editMaintenanceRecord">Kod aduan</label>', false);
        $response->assertSee('AD-'.str_pad((string) $complaintId, 4, '0', STR_PAD_LEFT));
        $response->assertSee('&quot;m_ID&quot;:'.$maintenanceId, false);
        $response->assertSee('&quot;c_ID&quot;:'.$complaintId, false);
        $response->assertSee('Penyelenggaraan komputer');
        $response->assertDontSee('Aduan aset lain');
    }

    public function test_selected_completed_complaint_shows_its_own_status_while_asset_remains_problematic(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createAsset();
        $completedComplaintId = $this->createComplaint('ICT-1001', 'Aduan selesai');
        $openComplaintId = $this->createComplaint('ICT-1001', 'Aduan masih terbuka');
        DB::table('maintenance')->insert([
            [
                'asset_ID' => 'ICT-1001',
                'c_ID' => $completedComplaintId,
                'm_status' => 'Selesai',
            ],
            [
                'asset_ID' => 'ICT-1001',
                'c_ID' => $openComplaintId,
                'm_status' => 'Baru',
            ],
        ]);
        DB::table('asset')
            ->where('asset_ID', 'ICT-1001')
            ->update(['asset_status' => 'Bermasalah']);

        $selectedComplaintResponse = $this->withSession($this->managerSession())
            ->get(route('asset.index', [
                'complaint_id' => ['ICT-1001' => (string) $completedComplaintId],
            ]));

        $assetWithSelectedComplaint = $selectedComplaintResponse
            ->viewData('assets')
            ->firstWhere('asset_ID', 'ICT-1001');
        $this->assertSame('Selesai', $assetWithSelectedComplaint->display_status);
        $this->assertSame('Bermasalah', $assetWithSelectedComplaint->asset_status);
        $selectedComplaintResponse->assertSeeText('Selesai');

        $allComplaintsResponse = $this->withSession($this->managerSession())
            ->get(route('asset.index'));

        $assetWithAllComplaints = $allComplaintsResponse
            ->viewData('assets')
            ->firstWhere('asset_ID', 'ICT-1001');
        $this->assertSame('Bermasalah', $assetWithAllComplaints->display_status);
    }

    public function test_selected_scheduled_complaint_displays_its_status_instead_of_asset_summary(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createAsset();
        $complaintId = $this->createComplaint('ICT-1001', 'Aduan dijadualkan');
        $maintenanceId = $this->createMaintenance(
            $complaintId,
            'ICT-1001',
            'Akan dijadualkan'
        );
        DB::table('maintenance_status_history')->insert([
            'maintenance_id' => $maintenanceId,
            'status_from' => 'Baru',
            'status_to' => 'Akan dijadualkan',
            'scheduled_date_to' => '2026-03-15',
            'changed_at' => '2026-03-01 09:00:00',
        ]);

        $response = $this->withSession($this->managerSession())
            ->get(route('asset.index', [
                'complaint_id' => ['ICT-1001' => (string) $complaintId],
                'detail_complaint_id' => ['ICT-1001' => (string) $complaintId],
            ]));

        $asset = $response->viewData('assets')->firstWhere('asset_ID', 'ICT-1001');
        $this->assertSame('Akan dijadualkan', $asset->selected_complaint_status);
        $this->assertSame('2026-03-15', $asset->scheduled_date);
        $response->assertSeeText('Akan dijadualkan');
        $response->assertSee('Tarikh dijadualkan', false);
        $response->assertDontSee('Kemaskini status aduan');
        $response->assertSee('name="scheduled_date"', false);
        $response->assertSee('15/03/2026');
    }

    public function test_selected_complaint_status_is_displayed_for_network_and_server_assets(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createCategorizedAsset('ICT-NET-STATUS', 'network');
        DB::table('network')->insert([
            'asset_ID' => 'ICT-NET-STATUS',
            'hardware_type' => 'Router',
            'hardware_status' => 'Bermasalah',
        ]);
        $networkComplaintId = $this->createComplaint(
            'ICT-NET-STATUS',
            'Aduan rangkaian dijadualkan'
        );
        $this->createMaintenance(
            $networkComplaintId,
            'ICT-NET-STATUS',
            'Akan dijadualkan'
        );

        $this->createCategorizedAsset('ICT-SERVER-STATUS', 'server');
        DB::table('servers')->insert([
            'asset_ID' => 'ICT-SERVER-STATUS',
            'server_OS' => 'Linux',
            'server_performance' => 'Baik',
        ]);
        $serverComplaintId = $this->createComplaint(
            'ICT-SERVER-STATUS',
            'Aduan pelayan dalam penyelenggaraan'
        );
        $this->createMaintenance(
            $serverComplaintId,
            'ICT-SERVER-STATUS',
            'Dalam Proses Penyelenggaraan'
        );

        $networkResponse = $this->withSession($this->managerSession())
            ->get(route('asset.index', [
                'category' => 'network',
                'complaint_id' => ['ICT-NET-STATUS' => (string) $networkComplaintId],
            ]));
        $serverResponse = $this->withSession($this->managerSession())
            ->get(route('asset.index', [
                'category' => 'server',
                'complaint_id' => ['ICT-SERVER-STATUS' => (string) $serverComplaintId],
            ]));

        $networkResponse->assertSeeText('Akan dijadualkan');
        $serverResponse->assertSeeText('Dalam Proses Penyelenggaraan');
    }

    public function test_completed_network_and_server_complaints_keep_asset_status_as_good(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createCategorizedAsset('ICT-NET-COMPLETED', 'network');
        DB::table('network')->insert([
            'asset_ID' => 'ICT-NET-COMPLETED',
            'hardware_type' => 'Router',
            'hardware_status' => 'Baik',
        ]);
        $networkComplaintId = $this->createComplaint(
            'ICT-NET-COMPLETED',
            'Aduan rangkaian selesai'
        );
        $this->createMaintenance($networkComplaintId, 'ICT-NET-COMPLETED', 'Selesai');

        $this->createCategorizedAsset('ICT-SERVER-COMPLETED', 'server');
        DB::table('servers')->insert([
            'asset_ID' => 'ICT-SERVER-COMPLETED',
            'server_OS' => 'Linux',
            'server_performance' => 'Baik',
            'server_status' => 'Baik',
        ]);
        $serverComplaintId = $this->createComplaint(
            'ICT-SERVER-COMPLETED',
            'Aduan pelayan selesai'
        );
        $this->createMaintenance($serverComplaintId, 'ICT-SERVER-COMPLETED', 'Selesai');

        $networkResponse = $this->withSession($this->managerSession())
            ->get(route('asset.index', [
                'category' => 'network',
                'complaint_id' => ['ICT-NET-COMPLETED' => (string) $networkComplaintId],
                'detail_complaint_id' => ['ICT-NET-COMPLETED' => (string) $networkComplaintId],
            ]));
        $serverResponse = $this->withSession($this->managerSession())
            ->get(route('asset.index', [
                'category' => 'server',
                'complaint_id' => ['ICT-SERVER-COMPLETED' => (string) $serverComplaintId],
                'detail_complaint_id' => ['ICT-SERVER-COMPLETED' => (string) $serverComplaintId],
            ]));

        foreach ([
            [$networkResponse, 'ICT-NET-COMPLETED', 'Status perkakasan'],
            [$serverResponse, 'ICT-SERVER-COMPLETED', 'Status pelayan'],
        ] as [$response, $assetId, $assetStatusLabel]) {
            $asset = $response->viewData('assets')->firstWhere('asset_ID', $assetId);

            $this->assertSame('Baik', $asset->display_status);
            $this->assertSame('Selesai', $asset->selected_complaint_status);
            $response->assertSee('<dt>'.$assetStatusLabel.'</dt><dd>Baik</dd>', false);
            $response->assertSee('<dt>Status aduan</dt><dd>Selesai</dd>', false);
        }
    }

    public function test_selected_scheduled_complaint_is_not_reverted_when_asset_summary_is_saved(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createAsset();
        $complaintId = $this->createComplaint('ICT-1001', 'Aduan dijadualkan');
        $maintenanceId = $this->createMaintenance(
            $complaintId,
            'ICT-1001',
            'Akan dijadualkan'
        );
        DB::table('asset')
            ->where('asset_ID', 'ICT-1001')
            ->update(['asset_status' => 'Bermasalah']);

        $response = $this->withSession($this->managerSession())
            ->put(route('asset.update', ['assetId' => 'ICT-1001']), [
                'asset_name' => 'Komputer pejabat',
                'asset_type' => 'Desktop',
                'asset_owner' => 'Pemilik Ujian',
                'asset_sub_unit' => 'Unit Ujian',
                'brand' => 'Acer',
                'asset_cost' => '3000.00',
                'asset_status' => 'Bermasalah',
                'maintenance_record_id' => $maintenanceId,
                'date_received' => '2025-01-20',
            ]);

        $response->assertRedirect(route('asset.index').'#asset-row-'.bin2hex('ICT-1001'));
        $this->assertDatabaseHas('maintenance', [
            'm_ID' => $maintenanceId,
            'm_status' => 'Akan dijadualkan',
        ]);
    }

    public function test_estimated_maintenance_cost_is_saved_without_changing_actual_cost_or_total(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createAsset();
        $previousComplaintId = $this->createComplaint('ICT-1001', 'Aduan terdahulu');
        $previousMaintenanceId = $this->createMaintenance(
            $previousComplaintId,
            'ICT-1001',
            'Selesai'
        );
        DB::table('maintenance')->where('m_ID', $previousMaintenanceId)->update([
            'm_cost' => 300,
        ]);
        $complaintId = $this->createComplaint('ICT-1001', 'Aduan komputer');
        DB::table('complaint')->where('c_ID', $complaintId)->update([
            'c_reporter_position' => 'Pembantu Tadbir',
            'c_damage_date' => '2026-11-08',
        ]);
        $maintenanceId = $this->createMaintenance($complaintId, 'ICT-1001');
        DB::table('maintenance')->where('m_ID', $maintenanceId)->update([
            'previous_m_total' => 300,
            'm_cost' => null,
        ]);
        DB::table('asset')->where('asset_ID', 'ICT-1001')->update([
            'asset_m_grandtotal' => 300,
        ]);

        $response = $this->withSession($this->managerSession())
            ->put(route('asset.update', ['assetId' => 'ICT-1001']), [
                'asset_name' => 'Komputer pejabat',
                'asset_type' => 'Desktop',
                'asset_owner' => 'Pemilik Ujian',
                'asset_sub_unit' => 'Unit Ujian',
                'brand' => 'Acer',
                'asset_cost' => '3000.00',
                'asset_status' => 'Bermasalah',
                'maintenance_record_id' => $maintenanceId,
                'estimated_m_cost' => '450.00',
                'date_received' => '2025-01-20',
            ]);

        $response->assertRedirect(route('asset.index').'#asset-row-'.bin2hex('ICT-1001'));
        $this->assertDatabaseHas('maintenance', [
            'm_ID' => $maintenanceId,
            'previous_m_total' => '300.00',
            'estimated_m_cost' => '450.00',
            'm_cost' => null,
        ]);
        $this->assertDatabaseHas('asset', [
            'asset_ID' => 'ICT-1001',
            'asset_m_grandtotal' => '300.00',
        ]);

        $detailsResponse = $this->withSession($this->managerSession())
            ->get(route('asset.index', [
                'category' => 'Hardware_Accessories',
                'open_asset' => 'ICT-1001',
                'complaint_id' => ['ICT-1001' => (string) $complaintId],
                'detail_complaint_id' => ['ICT-1001' => (string) $complaintId],
            ]));

        $detailsResponse->assertSee('<dt>Jumlah kos penyelenggaraan terdahulu</dt>', false);
        $detailsResponse->assertSee('RM 300.00');
        $detailsResponse->assertSee('<dt>Anggaran kos penyelenggaraan</dt>', false);
        $detailsResponse->assertSee('RM 450.00');
        $detailsResponse->assertSee('<dt>Jawatan pengadu</dt><dd>Pembantu Tadbir</dd>', false);
        $detailsResponse->assertSee('08/11/2026');
        $detailsResponse->assertSee('name="estimated_m_cost"', false);
    }

    public function test_negative_estimated_maintenance_cost_is_rejected_without_saving(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createAsset();
        $complaintId = $this->createComplaint('ICT-1001', 'Aduan komputer');
        $maintenanceId = $this->createMaintenance($complaintId, 'ICT-1001');

        $response = $this->withSession($this->managerSession())
            ->from(route('asset.index'))
            ->put(route('asset.update', ['assetId' => 'ICT-1001']), [
                'asset_name' => 'Komputer pejabat',
                'asset_type' => 'Desktop',
                'asset_owner' => 'Pemilik Ujian',
                'asset_sub_unit' => 'Unit Ujian',
                'brand' => 'Acer',
                'asset_cost' => '3000.00',
                'asset_status' => 'Bermasalah',
                'maintenance_record_id' => $maintenanceId,
                'estimated_m_cost' => '-1.00',
                'date_received' => '2025-01-20',
            ]);

        $response->assertRedirect(route('asset.index'));
        $response->assertSessionHasErrors('estimated_m_cost');
        $this->assertDatabaseHas('maintenance', [
            'm_ID' => $maintenanceId,
            'estimated_m_cost' => null,
            'm_cost' => null,
        ]);
    }

    public function test_in_progress_maintenance_requires_an_estimated_cost_but_not_a_staff_review(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createAsset();
        $complaintId = $this->createComplaint('ICT-1001', 'Aduan kos penyelenggaraan');
        $maintenanceId = $this->createMaintenance($complaintId, 'ICT-1001');

        $response = $this->withSession($this->managerSession())
            ->from(route('asset.index'))
            ->put(route('asset.update', ['assetId' => 'ICT-1001']), [
                'asset_name' => 'Komputer pejabat',
                'asset_type' => 'Desktop',
                'asset_owner' => 'Pemilik Ujian',
                'asset_sub_unit' => 'Unit Ujian',
                'brand' => 'Acer',
                'asset_cost' => '3000.00',
                'asset_status' => 'Dalam Penyelenggaraan',
                'maintenance_status' => 'Dalam Proses Penyelenggaraan',
                'maintenance_record_id' => $maintenanceId,
                'm_date' => '2026-11-10',
                'm_cost' => '0.00',
                'date_received' => '2025-01-20',
            ]);

        $response->assertRedirect(route('asset.index'));
        $response->assertSessionHasErrors([
            'estimated_m_cost' => 'Anggaran kos penyelenggaraan wajib diisi apabila status aduan Dalam Proses Penyelenggaraan atau Selesai.',
        ]);
        $this->assertDatabaseHas('maintenance', [
            'm_ID' => $maintenanceId,
            'm_status' => 'Baru',
            'estimated_m_cost' => null,
        ]);
    }

    public function test_in_progress_maintenance_accepts_zero_estimate_without_actual_cost(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createAsset();
        $complaintId = $this->createComplaint('ICT-1001', 'Aduan kos sifar');
        $maintenanceId = $this->createMaintenance($complaintId, 'ICT-1001');

        $response = $this->withSession($this->managerSession())
            ->put(route('asset.update', ['assetId' => 'ICT-1001']), [
                'asset_name' => 'Komputer pejabat',
                'asset_type' => 'Desktop',
                'asset_owner' => 'Pemilik Ujian',
                'asset_sub_unit' => 'Unit Ujian',
                'brand' => 'Acer',
                'asset_cost' => '3000.00',
                'asset_status' => 'Dalam Penyelenggaraan',
                'maintenance_status' => 'Dalam Proses Penyelenggaraan',
                'maintenance_record_id' => $maintenanceId,
                'm_date' => '2026-11-10',
                'estimated_m_cost' => '0.00',
                'date_received' => '2025-01-20',
            ]);

        $response->assertRedirect(route('asset.index').'#asset-row-'.bin2hex('ICT-1001'));
        $this->assertDatabaseHas('maintenance', [
            'm_ID' => $maintenanceId,
            'm_status' => 'Dalam Proses Penyelenggaraan',
            'm_date' => '2026-11-10',
            'estimated_m_cost' => '0.00',
            'm_cost' => null,
        ]);
        $this->assertDatabaseHas('maintenance_status_history', [
            'maintenance_id' => $maintenanceId,
            'status_to' => 'Dalam Proses Penyelenggaraan',
            'm_date_to' => '2026-11-10',
        ]);
    }

    public function test_completing_a_complaint_requires_actual_maintenance_cost(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createAsset();
        $complaintId = $this->createComplaint('ICT-1001', 'Aduan selesai');
        $maintenanceId = $this->createMaintenance(
            $complaintId,
            'ICT-1001',
            'Dalam Proses Penyelenggaraan'
        );
        DB::table('maintenance')->where('m_ID', $maintenanceId)->update([
            'estimated_m_cost' => '500.00',
        ]);

        $response = $this->withSession($this->managerSession())
            ->from(route('asset.index'))
            ->put(route('asset.update', ['assetId' => 'ICT-1001']), [
                'asset_name' => 'Komputer pejabat',
                'asset_type' => 'Desktop',
                'asset_owner' => 'Pemilik Ujian',
                'asset_sub_unit' => 'Unit Ujian',
                'brand' => 'Acer',
                'asset_cost' => '3000.00',
                'asset_status' => 'Selesai',
                'maintenance_status' => 'Selesai',
                'maintenance_record_id' => $maintenanceId,
                'm_date' => '2026-11-10',
                'estimated_m_cost' => '500.00',
                'staff_review' => 'Penyelenggaraan selesai dan diuji.',
                'date_received' => '2025-01-20',
            ]);

        $response->assertRedirect(route('asset.index'));
        $response->assertSessionHasErrors([
            'm_cost' => 'Kos penyelenggaraan wajib diisi apabila tarikh penyelenggaraan diisi.',
        ]);
        $this->assertDatabaseHas('maintenance', [
            'm_ID' => $maintenanceId,
            'm_status' => 'Dalam Proses Penyelenggaraan',
            'm_cost' => null,
        ]);
    }

    public function test_completing_a_complaint_requires_estimated_cost_and_staff_review(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createAsset();
        $complaintId = $this->createComplaint('ICT-1001', 'Aduan selesai');
        $maintenanceId = $this->createMaintenance(
            $complaintId,
            'ICT-1001',
            'Dalam Proses Penyelenggaraan'
        );

        $response = $this->withSession($this->managerSession())
            ->from(route('asset.index'))
            ->put(route('asset.update', ['assetId' => 'ICT-1001']), [
                'asset_name' => 'Komputer pejabat',
                'asset_type' => 'Desktop',
                'asset_owner' => 'Pemilik Ujian',
                'asset_sub_unit' => 'Unit Ujian',
                'brand' => 'Acer',
                'asset_cost' => '3000.00',
                'asset_status' => 'Selesai',
                'maintenance_status' => 'Selesai',
                'maintenance_record_id' => $maintenanceId,
                'm_date' => '2026-11-10',
                'm_cost' => '0.00',
                'date_received' => '2025-01-20',
            ]);

        $response->assertRedirect(route('asset.index'));
        $response->assertSessionHasErrors([
            'estimated_m_cost' => 'Anggaran kos penyelenggaraan wajib diisi apabila status aduan Dalam Proses Penyelenggaraan atau Selesai.',
            'staff_review' => 'Ulasan dan Syor Staf wajib diisi apabila status aduan Selesai.',
        ]);
        $this->assertDatabaseHas('maintenance', [
            'm_ID' => $maintenanceId,
            'm_status' => 'Dalam Proses Penyelenggaraan',
            'estimated_m_cost' => null,
        ]);
    }

    public function test_completing_a_complaint_requires_a_staff_review_when_estimated_cost_is_provided(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createAsset();
        $complaintId = $this->createComplaint('ICT-1001', 'Aduan tanpa ulasan');
        $maintenanceId = $this->createMaintenance(
            $complaintId,
            'ICT-1001',
            'Dalam Proses Penyelenggaraan'
        );

        $response = $this->withSession($this->managerSession())
            ->from(route('asset.index'))
            ->put(route('asset.update', ['assetId' => 'ICT-1001']), [
                'asset_name' => 'Komputer pejabat',
                'asset_type' => 'Desktop',
                'asset_owner' => 'Pemilik Ujian',
                'asset_sub_unit' => 'Unit Ujian',
                'brand' => 'Acer',
                'asset_cost' => '3000.00',
                'asset_status' => 'Selesai',
                'maintenance_status' => 'Selesai',
                'maintenance_record_id' => $maintenanceId,
                'm_date' => '2026-11-10',
                'm_cost' => '0.00',
                'estimated_m_cost' => '500.00',
                'date_received' => '2025-01-20',
            ]);

        $response->assertRedirect(route('asset.index'));
        $response->assertSessionHasErrors([
            'staff_review' => 'Ulasan dan Syor Staf wajib diisi apabila status aduan Selesai.',
        ]);
        $this->assertDatabaseHas('maintenance', [
            'm_ID' => $maintenanceId,
            'm_status' => 'Dalam Proses Penyelenggaraan',
            'estimated_m_cost' => null,
        ]);
    }

    public function test_missing_maintenance_record_is_rejected_without_custom_validation_message(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createAsset();
        $complaintId = $this->createComplaint('ICT-1001', 'Aduan komputer');
        $this->createMaintenance($complaintId, 'ICT-1001');

        $response = $this->withSession($this->managerSession())
            ->from(route('asset.index'))
            ->put(route('asset.update', ['assetId' => 'ICT-1001']), [
                'asset_name' => 'Komputer pejabat',
                'asset_type' => 'Desktop',
                'asset_owner' => 'Pemilik Ujian',
                'asset_sub_unit' => 'Unit Ujian',
                'brand' => 'Acer',
                'asset_cost' => '3000.00',
                'asset_status' => 'Bermasalah',
                'date_received' => '2025-01-20',
            ]);

        $response->assertSessionHasErrors('maintenance_record_id');
        $response->assertDontSeeText(
            'Pilih kod aduan aset yang ingin disegerakkan dengan status aset.'
        );
    }

    public function test_selected_complaint_on_another_page_is_preserved_without_showing_unrelated_details(): void
    {
        $this->createAssetTables();
        $this->createManager();

        for ($assetNumber = 1; $assetNumber <= 11; $assetNumber++) {
            $this->createAsset('ICT-'.(1000 + $assetNumber));
        }

        $complaintId = $this->createComplaint('ICT-1011', 'Aduan pada halaman kedua');
        $this->createMaintenance($complaintId, 'ICT-1011');

        $response = $this->withSession($this->managerSession())
            ->get(route('asset.index', [
                'category' => 'Hardware_Accessories',
                'page' => 1,
                'complaint_id' => ['ICT-1011' => (string) $complaintId],
            ]));

        $response->assertSee('name="complaint_id[ICT-1011]"', false);
        $response->assertSee('value="'.$complaintId.'"', false);
        $response->assertDontSee('<dt>Tarikh dijadualkan</dt>', false);
        $response->assertDontSee('<dt>Tarikh penyelenggaraan</dt>', false);
        $this->assertNull($response->viewData('assets')->firstWhere('asset_ID', 'ICT-1011'));
    }

    public function test_two_open_complaints_display_the_asset_as_problematic(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createAsset();
        $firstComplaintId = $this->createComplaint('ICT-1001', 'Komputer bermasalah');
        $secondComplaintId = $this->createComplaint('ICT-1001', 'Perlu penggantian');
        DB::table('maintenance')->insert([
            [
                'asset_ID' => 'ICT-1001',
                'c_ID' => $firstComplaintId,
                'm_status' => 'Dalam Proses Penyelenggaraan',
            ],
            [
                'asset_ID' => 'ICT-1001',
                'c_ID' => $secondComplaintId,
                'm_status' => 'Dalam Proses Gantian',
            ],
        ]);

        $response = $this->withSession($this->managerSession())
            ->get(route('asset.index'));

        $asset = $response->viewData('assets')->firstWhere('asset_ID', 'ICT-1001');
        $this->assertSame('Bermasalah', $asset->display_status);
    }

    public function test_general_status_filters_match_open_complaints_for_each_asset_category(): void
    {
        $this->createAssetTables();
        $this->createManager();

        foreach (['Hardware_Accessories', 'network', 'server'] as $category) {
            foreach ([
                'two-open' => ['Dalam Proses Penyelenggaraan', 'Dalam Proses Gantian'],
                'older-open' => ['Dalam Proses Penyelenggaraan', 'Selesai'],
                'newer-open' => ['Selesai', 'Dalam Proses Gantian'],
                'completed' => ['Selesai', 'Selesai'],
                'no-complaints' => [],
                'missing-maintenance' => [],
                'disposed' => ['Dalam Proses Penyelenggaraan', 'Dalam Proses Gantian'],
            ] as $scenario => $statuses) {
                $assetId = "$category-$scenario";
                $this->createCategorizedAsset($assetId, $category);

                if ($category === 'network') {
                    DB::table('network')->insert([
                        'asset_ID' => $assetId,
                        'hardware_type' => 'Router',
                        'hardware_status' => 'Baik',
                    ]);
                } elseif ($category === 'server') {
                    DB::table('servers')->insert([
                        'asset_ID' => $assetId,
                        'server_name' => 'Pelayan ujian',
                    ]);
                }

                if ($scenario === 'disposed') {
                    DB::table('asset')->where('asset_ID', $assetId)->update(['asset_status' => 'Dilupuskan']);
                }

                if ($scenario === 'missing-maintenance') {
                    $this->createComplaint($assetId, 'Aduan tanpa rekod penyelenggaraan');
                }

                foreach ($statuses as $status) {
                    $complaintId = $this->createComplaint($assetId, 'Aduan '.$status);
                    $this->createMaintenance($complaintId, $assetId, $status);
                }
            }

            foreach ([
                'Bermasalah' => ['two-open' => 'Bermasalah', 'missing-maintenance' => 'Bermasalah'],
                'Lain-lain' => ['older-open' => 'Dalam Penyelenggaraan', 'newer-open' => 'Dalam Gantian'],
                'Baik' => ['completed' => 'Baik', 'no-complaints' => 'Baik'],
                'Dilupuskan' => ['disposed' => 'Dilupuskan'],
            ] as $filter => $expectedStatuses) {
                $response = $this->withSession($this->managerSession())
                    ->get(route('asset.index', ['category' => $category, 'status' => $filter]));

                $response->assertOk();
                $assets = $response->viewData('assets');
                $expectedIds = array_map(fn (string $scenario): string => "$category-$scenario", array_keys($expectedStatuses));
                $actualIds = $assets->pluck('asset_ID')->all();
                sort($expectedIds);
                sort($actualIds);
                $this->assertSame($expectedIds, $actualIds);

                foreach ($expectedStatuses as $scenario => $status) {
                    $this->assertSame($status, $assets->firstWhere('asset_ID', "$category-$scenario")->display_status);
                }
            }
        }
    }

    public function test_multiple_maintenance_records_for_one_complaint_count_as_one_open_complaint(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createAsset();
        $complaintId = $this->createComplaint('ICT-1001', 'Aduan terbuka');
        $this->createMaintenance($complaintId, 'ICT-1001', 'Dalam Proses Penyelenggaraan');
        $this->createMaintenance($complaintId, 'ICT-1001', 'Dalam Proses Gantian');
        $newerComplaintId = $this->createComplaint('ICT-1001', 'Aduan selesai');
        $this->createMaintenance($newerComplaintId, 'ICT-1001', 'Selesai');

        $response = $this->withSession($this->managerSession())
            ->get(route('asset.index', ['category' => 'Hardware_Accessories', 'status' => 'Lain-lain']));

        $response->assertOk();
        $asset = $response->viewData('assets')->firstWhere('asset_ID', 'ICT-1001');
        $this->assertNotNull($asset);
        $this->assertSame('Dalam Gantian', $asset->display_status);
    }

    public function test_network_asset_status_follows_latest_open_complaint_and_completed_history(): void
    {
        $this->createAssetTables();
        $this->createManager();

        foreach ([
            'ICT-NET-OPEN' => ['Selesai', 'Akan dijadualkan'],
            'ICT-NET-PROCESS' => ['Dalam Proses Penyelenggaraan'],
            'ICT-NET-DONE' => ['Selesai', 'Selesai'],
        ] as $assetId => $maintenanceStatuses) {
            $this->createCategorizedAsset($assetId, 'network');
            DB::table('network')->insert([
                'asset_ID' => $assetId,
                'hardware_type' => 'Router',
                'hardware_status' => 'Baik',
            ]);

            foreach ($maintenanceStatuses as $index => $maintenanceStatus) {
                $complaintId = $this->createComplaint(
                    $assetId,
                    'Aduan '.$assetId.' '.$index
                );
                $this->createMaintenance($complaintId, $assetId, $maintenanceStatus);
            }
        }

        $response = $this->withSession($this->managerSession())
            ->get(route('asset.index', ['category' => 'network']));

        $assets = $response->viewData('assets');
        $this->assertSame(
            'Bermasalah',
            $assets->firstWhere('asset_ID', 'ICT-NET-OPEN')->display_status
        );
        $this->assertSame(
            'Dalam Penyelenggaraan',
            $assets->firstWhere('asset_ID', 'ICT-NET-PROCESS')->display_status
        );
        $this->assertSame(
            'Baik',
            $assets->firstWhere('asset_ID', 'ICT-NET-DONE')->display_status
        );
        $response->assertSeeText('Bermasalah');
    }

    public function test_latest_complaint_status_stays_consistent_across_dashboard_and_asset_views(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createAsset();
        $assetId = 'ICT-1001';
        $completedComplaint = $this->createComplaint($assetId, 'Aduan yang sudah selesai');
        $openComplaint = $this->createComplaint($assetId, 'Aduan dalam penyelenggaraan');
        $this->createMaintenance($completedComplaint, $assetId, 'Dalam Proses Penyelenggaraan');
        $this->createMaintenance($completedComplaint, $assetId, 'Selesai');
        $this->createMaintenance($openComplaint, $assetId, 'Baru');
        $maintenance = $this->createMaintenance($openComplaint, $assetId, 'Dalam Proses Penyelenggaraan');
        DB::table('maintenance')->where('m_ID', $maintenance)->update([
            'm_date' => '2026-10-11', 'm_cost' => 0, 'estimated_m_cost' => 0, 'staff_review' => 'Ujian',
        ]);
        DB::table('asset')->where('asset_ID', $assetId)->update(['asset_status' => 'Dalam Penyelenggaraan']);

        $this->withSession($this->managerSession());
        $this->get(route('staff.dashboard'))->assertOk()->assertViewHas('sedangDiproses', 1);
        $processing = $this->get(route('complaint.index', ['status' => 'processing']))->assertOk()
            ->viewData('complaints');
        $this->assertSame([$openComplaint], $processing->pluck('c_ID')->all());
        $asset = $this->get(route('asset.index', [
            'status' => 'Lain-lain',
            'open_asset' => $assetId,
            'detail_complaint_id' => [$assetId => (string) $completedComplaint],
        ]))->assertOk()->viewData('assets')->firstWhere('asset_ID', $assetId);
        $this->assertSame('Dalam Penyelenggaraan', $asset->display_status);
        $this->assertSame('Selesai', $asset->detail_display_status);

        $this->post(route('asset.complaint.status.update', [$assetId, $openComplaint]), [
            'm_status' => 'Selesai', 'm_date' => '2026-10-11',
        ])->assertSessionHasNoErrors()->assertSessionHas('status_updated');

        $this->assertDatabaseHas('asset', ['asset_ID' => $assetId, 'asset_status' => 'Baik']);
        $this->get(route('staff.dashboard'))->assertOk()->assertViewHas('sedangDiproses', 0);
        $this->get(route('complaint.index', ['status' => 'processing']))->assertOk()
            ->assertViewHas('complaints', fn ($records) => $records->total() === 0);
        $assetAfter = $this->get(route('asset.index', ['status' => 'Baik']))->assertOk()
            ->viewData('assets')->firstWhere('asset_ID', $assetId);
        $this->assertSame('Baik', $assetAfter->display_status);
    }

    public function test_all_complaints_completed_display_asset_as_good(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createAsset();
        $completedComplaintId = $this->createComplaint('ICT-1001', 'Aduan selesai');
        DB::table('maintenance')->insert([
            'asset_ID' => 'ICT-1001',
            'c_ID' => $completedComplaintId,
            'm_status' => 'Selesai',
        ]);
        DB::table('asset')
            ->where('asset_ID', 'ICT-1001')
            ->update(['asset_status' => 'Bermasalah']);

        $response = $this->withSession($this->managerSession())
            ->get(route('asset.index'));

        $asset = $response->viewData('assets')->firstWhere('asset_ID', 'ICT-1001');
        $this->assertSame('Baik', $asset->display_status);
        $this->assertSame('Bermasalah', $asset->asset_status);
        $response->assertSeeText('Baik');
    }

    public function test_disposed_asset_keeps_its_status_when_all_complaints_are_completed(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createAsset();
        $complaintId = $this->createComplaint('ICT-1001', 'Aduan selesai');
        DB::table('maintenance')->insert([
            'asset_ID' => 'ICT-1001',
            'c_ID' => $complaintId,
            'm_status' => 'Selesai',
        ]);
        DB::table('asset')
            ->where('asset_ID', 'ICT-1001')
            ->update(['asset_status' => 'Dilupuskan']);

        $response = $this->withSession($this->managerSession())
            ->get(route('asset.index'));

        $asset = $response->viewData('assets')->firstWhere('asset_ID', 'ICT-1001');
        $this->assertSame('Dilupuskan', $asset->display_status);
        $this->assertSame('Dilupuskan', $asset->asset_status);
        $response->assertSee('Sebab pelupusan belum direkodkan untuk aset ini.');
    }

    public function test_main_asset_status_filter_uses_asset_status_not_complaint_status(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createAsset('ICT-1001');
        $this->createAsset('ICT-1002');
        $firstComplaintId = $this->createComplaint('ICT-1001', 'Aduan dilupuskan');
        $secondComplaintId = $this->createComplaint('ICT-1002', 'Aduan baru');

        DB::table('maintenance')->insert([
            [
                'asset_ID' => 'ICT-1001',
                'c_ID' => $firstComplaintId,
                'm_status' => 'Dilupuskan',
            ],
            [
                'asset_ID' => 'ICT-1002',
                'c_ID' => $secondComplaintId,
                'm_status' => 'Baru',
            ],
        ]);
        DB::table('asset')
            ->where('asset_ID', 'ICT-1002')
            ->update(['asset_status' => 'Dilupuskan']);

        $response = $this->withSession($this->managerSession())
            ->get(route('asset.index', [
                'category' => 'Hardware_Accessories',
                'status' => 'Dilupuskan',
            ]));

        $assets = $response->viewData('assets');
        $this->assertSame(['ICT-1002'], $assets->pluck('asset_ID')->all());
        $this->assertSame('Dilupuskan', $assets->first()->asset_status);
        $this->assertSame('Dilupuskan', $assets->first()->display_status);
    }

    public function test_other_asset_status_filter_only_includes_maintenance_and_replacement_asset_statuses(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createCategorizedAsset('FILTER-MAIN', 'Hardware_Accessories');
        $this->createCategorizedAsset('FILTER-NETWORK', 'network');
        $this->createCategorizedAsset('FILTER-SERVER', 'server');
        $this->createCategorizedAsset('FILTER-DISPOSED', 'Hardware_Accessories');
        $this->createCategorizedAsset('FILTER-COMPLETED', 'Hardware_Accessories');
        $this->createCategorizedAsset('FILTER-SERVER-MAINTENANCE', 'server');
        DB::table('asset')->where('asset_ID', 'FILTER-MAIN')
            ->update(['asset_status' => 'Dalam Penyelenggaraan']);
        DB::table('asset')->where('asset_ID', 'FILTER-NETWORK')
            ->update(['asset_status' => 'Bermasalah']);
        DB::table('asset')->where('asset_ID', 'FILTER-DISPOSED')
            ->update(['asset_status' => 'Dilupuskan']);
        DB::table('asset')->where('asset_ID', 'FILTER-COMPLETED')
            ->update(['asset_status' => 'Selesai']);
        DB::table('asset')->where('asset_ID', 'FILTER-SERVER-MAINTENANCE')
            ->update(['asset_status' => 'Dalam Penyelenggaraan']);
        DB::table('network')->insert([
            'asset_ID' => 'FILTER-NETWORK',
            'hardware_type' => 'Switch',
            'hardware_status' => 'Bermasalah',
        ]);
        DB::table('servers')->insert([
            [
                'asset_ID' => 'FILTER-SERVER',
                'server_name' => 'Pelayan ujian',
            ],
            [
                'asset_ID' => 'FILTER-SERVER-MAINTENANCE',
                'server_name' => 'Pelayan penyelenggaraan',
            ],
        ]);
        $scheduledComplaintId = $this->createComplaint(
            'FILTER-SERVER',
            'Aduan dijadualkan'
        );
        $disposedComplaintId = $this->createComplaint(
            'FILTER-DISPOSED',
            'Aduan masih terbuka'
        );
        $this->createMaintenance(
            $scheduledComplaintId,
            'FILTER-SERVER',
            'Akan dijadualkan'
        );
        $networkComplaintId = $this->createComplaint(
            'FILTER-NETWORK',
            'Aduan rangkaian masih diproses'
        );
        $this->createMaintenance(
            $networkComplaintId,
            'FILTER-NETWORK',
            'Dalam Proses Penyelenggaraan'
        );
        $this->createMaintenance(
            $disposedComplaintId,
            'FILTER-DISPOSED',
            'Dalam Proses Penyelenggaraan'
        );

        foreach ([
            'Hardware_Accessories' => ['FILTER-MAIN', []],
            'network' => [
                'FILTER-NETWORK',
                ['complaint_id' => ['FILTER-NETWORK' => (string) $networkComplaintId]],
            ],
            'server' => ['FILTER-SERVER-MAINTENANCE', []],
        ] as $category => [$expectedAssetId, $additionalParameters]) {
            $response = $this->withSession($this->managerSession())
                ->get(route('asset.index', [
                    'category' => $category,
                    'status' => 'Lain-lain',
                    ...$additionalParameters,
                ]));

            $assets = $response->viewData('assets');
            $this->assertSame([$expectedAssetId], $assets->pluck('asset_ID')->all());
            $response->assertSee('value="Lain-lain"', false);

            if ($category === 'network') {
                preg_match(
                    '~<tr\s+id="asset-row-'.bin2hex($expectedAssetId).'"[^>]*>(.*?)</tr>~s',
                    $response->getContent(),
                    $rowMatches
                );
                $this->assertArrayHasKey(1, $rowMatches);
                preg_match_all('~<th[^>]*>(.*?)</th>~s', $response->getContent(), $headerMatches);
                preg_match_all('~<td[^>]*>(.*?)</td>~s', $rowMatches[1], $cellMatches);
                $statusColumn = array_search(
                    'Status Perkakasan:',
                    array_map(
                        fn (string $header): string => trim(strip_tags(str_replace('↕', '', $header))),
                        $headerMatches[1]
                    ),
                    true
                );
                $this->assertNotFalse($statusColumn);
                $this->assertArrayHasKey($statusColumn, $cellMatches[1]);

                $this->assertSame(
                    'Dalam Penyelenggaraan',
                    trim(strip_tags($cellMatches[1][$statusColumn]))
                );
            }
        }

        $problematicResponse = $this->withSession($this->managerSession())
            ->get(route('asset.index', [
                'category' => 'network',
                'status' => 'Bermasalah',
            ]));

        $this->assertSame(
            [],
            $problematicResponse->viewData('assets')->pluck('asset_ID')
                ->filter(fn (string $assetId): bool => $assetId === 'FILTER-NETWORK')
                ->values()
                ->all()
        );
    }

    public function test_network_good_status_filter_matches_hardware_status(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createCategorizedAsset('FILTER-NETWORK-GOOD-ONE', 'network');
        $this->createCategorizedAsset('FILTER-NETWORK-GOOD-TWO', 'network');
        $this->createCategorizedAsset('FILTER-SERVER-GOOD', 'server');
        DB::table('asset')
            ->whereIn('asset_ID', ['FILTER-NETWORK-GOOD-TWO', 'FILTER-SERVER-GOOD'])
            ->update(['asset_status' => 'Bermasalah']);
        DB::table('network')->insert([
            [
                'asset_ID' => 'FILTER-NETWORK-GOOD-ONE',
                'hardware_type' => 'Switch',
                'hardware_status' => 'Baik',
            ],
            [
                'asset_ID' => 'FILTER-NETWORK-GOOD-TWO',
                'hardware_type' => 'Router',
                'hardware_status' => 'Baik',
            ],
        ]);
        DB::table('servers')->insert([
            'asset_ID' => 'FILTER-SERVER-GOOD',
            'server_name' => 'Pelayan selesai',
            'server_status' => 'Bermasalah',
        ]);
        $networkComplaintId = $this->createComplaint(
            'FILTER-NETWORK-GOOD-TWO',
            'Aduan rangkaian selesai'
        );
        $serverComplaintId = $this->createComplaint(
            'FILTER-SERVER-GOOD',
            'Aduan pelayan selesai'
        );
        $this->createMaintenance($networkComplaintId, 'FILTER-NETWORK-GOOD-TWO', 'Selesai');
        $this->createMaintenance($serverComplaintId, 'FILTER-SERVER-GOOD', 'Selesai');

        $response = $this->withSession($this->managerSession())
            ->get(route('asset.index', [
                'category' => 'network',
                'status' => 'Baik',
            ]));

        $this->assertSame(
            ['FILTER-NETWORK-GOOD-ONE', 'FILTER-NETWORK-GOOD-TWO'],
            $response->viewData('assets')->pluck('asset_ID')->all()
        );

        $serverResponse = $this->withSession($this->managerSession())
            ->get(route('asset.index', [
                'category' => 'server',
                'status' => 'Baik',
            ]));

        $this->assertSame(
            ['FILTER-SERVER-GOOD'],
            $serverResponse->viewData('assets')->pluck('asset_ID')->all()
        );
        $this->assertSame('Baik', $serverResponse->viewData('assets')->first()->display_status);
    }

    public function test_expired_license_status_filter_uses_expiration_date(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->travelTo('2026-11-02 12:00:00');
        $this->createCategorizedAsset('FILTER-LICENSE-EXPIRED', 'license');
        $this->createCategorizedAsset('FILTER-LICENSE-ACTIVE', 'license');

        foreach ([
            ['FILTER-LICENSE-EXPIRED', '2026-11-01'],
            ['FILTER-LICENSE-ACTIVE', '2026-11-03'],
        ] as [$assetId, $expirationDate]) {
            $licenseId = DB::table('license')->insertGetId([
                'license_name' => 'Lesen '.$assetId,
                'license_status' => 'Aktif',
                'expiration_date' => $expirationDate,
            ]);
            DB::table('asset_license')->insert([
                'asset_ID' => $assetId,
                'License_ID' => $licenseId,
            ]);
        }

        $response = $this->withSession($this->managerSession())
            ->get(route('asset.index', [
                'category' => 'license',
                'status' => 'Tamat Tempoh',
            ]));

        $assets = $response->viewData('assets');
        $this->assertSame(
            ['FILTER-LICENSE-EXPIRED'],
            $assets->pluck('asset_ID')->all()
        );
        $this->assertSame('Tamat Tempoh', $assets->first()->license_status);
    }

    public function test_manager_cannot_select_or_update_maintenance_record_without_complaint(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createAsset();
        $maintenanceId = DB::table('maintenance')->insertGetId([
            'asset_ID' => 'ICT-1001',
            'c_ID' => null,
            'm_status' => 'Selesai',
        ]);
        DB::table('maintenance_status_history')->insert([
            'maintenance_id' => $maintenanceId,
            'status_from' => 'Dalam Proses Penyelenggaraan',
            'status_to' => 'Dalam Proses Gantian',
            'changed_at' => '2026-09-14 10:00:00',
        ]);

        $indexResponse = $this->withSession($this->managerSession())
            ->get(route('asset.index'));

        $indexResponse->assertDontSee('&quot;m_ID&quot;:'.$maintenanceId, false);

        $updateResponse = $this->withSession($this->managerSession())
            ->from(route('asset.index'))
            ->put(
                route('asset.update', ['assetId' => 'ICT-1001']),
                [
                    ...$this->assetOwnerInput(),
                    'asset_name' => 'Komputer baharu',
                    'asset_type' => 'Desktop',
                    'brand' => 'Dell',
                    'asset_cost' => '3500.00',
                    'asset_status' => 'Baik',
                    'date_received' => '2026-10-01',
                    'maintenance_record_id' => $maintenanceId,
                    'm_date' => '2026-09-15',
                    'm_cost' => '25.00',
                ]
            );

        $updateResponse->assertRedirect(route('asset.index'));
        $updateResponse->assertSessionHasErrors([
            'maintenance_record_id' => 'Rekod penyelenggaraan yang dipilih tidak sah atau bukan milik aset ini.',
        ]);
        $this->assertDatabaseHas('maintenance', [
            'm_ID' => $maintenanceId,
            'asset_ID' => 'ICT-1001',
            'c_ID' => null,
            'm_date' => null,
            'm_cost' => null,
        ]);
        $this->assertDatabaseCount('maintenance', 1);
    }

    public function test_asset_categories_filter_and_show_latest_maintenance(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createAsset();
        $this->travelTo('2026-10-12 12:00:00');
        $this->createCategorizedAsset('ICT-1002', 'network');
        $this->createCategorizedAsset('ICT-1003', 'server');
        $this->createCategorizedAsset('ICT-1004', 'license');
        $this->createCategorizedAsset('ICT-1005', 'Hardware_Accessories');

        DB::table('network')->insert([
            'asset_ID' => 'ICT-1002',
            'ip_address' => '192.168.1.20',
            'hardware_type' => 'Switch',
            'hardware_status' => 'Baik',
        ]);
        DB::table('servers')->insert([
            'asset_ID' => 'ICT-1003',
            'server_name' => 'Pelayan Ujian',
            'server_status' => 'Baik',
            'receive_date' => '2025-02-01',
            'server_performance' => 'Sangat Baik',
            'last_update' => '2026-10-10 09:30:00',
            'server_OS' => 'Ubuntu Server',
            'server_cost' => 2500,
        ]);
        $mainComplaintId = $this->createComplaint('ICT-1001', 'Penyelenggaraan Perkakasan dan Aksesori');
        $networkComplaintId = $this->createComplaint('ICT-1002', 'Penyelenggaraan rangkaian');
        $serverComplaintId = $this->createComplaint('ICT-1003', 'Penyelenggaraan server');
        $previousMainComplaintId = $this->createComplaint('ICT-1001', 'Penyelenggaraan lama Perkakasan dan Aksesori');
        $otherMainComplaintId = $this->createComplaint('ICT-1005', 'Penyelenggaraan Perkakasan dan Aksesori lain');
        $previousNetworkComplaintId = $this->createComplaint('ICT-1002', 'Penyelenggaraan lama rangkaian');
        $licenseComplaintId = $this->createComplaint('ICT-1004', 'Penyelenggaraan lesen ujian');
        $licenseId = DB::table('license')->insertGetId([
            'license_name' => 'Lesen ujian',
            'license_status' => 'Aktif',
            'license_price' => 100,
            'expiration_date' => '2025-01-01',
        ]);
        DB::table('asset_license')->insert([
            'asset_ID' => 'ICT-1004',
            'License_ID' => $licenseId,
            'tarikh_pasang' => '2024-06-01',
            'renew_at' => '2024-06-01',
        ]);
        DB::table('maintenance')->insert([
            [
                'asset_ID' => 'ICT-1001',
                'c_ID' => $previousMainComplaintId,
                'm_cost' => 100,
                'm_date' => '2025-03-14',
                'm_status' => 'Selesai',
                'm_type' => 'berat',
            ],
            [
                'asset_ID' => 'ICT-1001',
                'c_ID' => $mainComplaintId,
                'm_cost' => 250,
                'm_date' => '2026-03-14',
                'm_status' => 'Selesai',
                'm_type' => 'berat',
            ],
            [
                'asset_ID' => 'ICT-1005',
                'c_ID' => $otherMainComplaintId,
                'm_cost' => 80,
                'm_date' => '2026-02-01',
                'm_status' => 'Selesai',
                'm_type' => 'berat',
            ],
            [
                'asset_ID' => 'ICT-1002',
                'c_ID' => $previousNetworkComplaintId,
                'm_cost' => 120,
                'm_date' => '2025-09-01',
                'm_status' => 'Selesai',
                'm_type' => 'berat',
            ],
            [
                'asset_ID' => 'ICT-1002',
                'c_ID' => $networkComplaintId,
                'm_cost' => 275,
                'm_date' => '2026-09-01',
                'm_status' => 'Selesai',
                'm_type' => 'berat',
            ],
            [
                'asset_ID' => 'ICT-1003',
                'c_ID' => $serverComplaintId,
                'm_cost' => 60,
                'm_date' => '2026-08-01',
                'm_status' => 'Selesai',
                'm_type' => 'berat',
            ],
            [
                'asset_ID' => 'ICT-1004',
                'c_ID' => $licenseComplaintId,
                'm_cost' => 50,
                'm_date' => '2026-01-02',
                'm_status' => 'Selesai',
                'm_type' => 'berat',
            ],
        ]);
        $latestMaintenanceId = DB::table('maintenance')
            ->where('asset_ID', 'ICT-1001')
            ->where('m_date', '2026-03-14')
            ->value('m_ID');
        DB::table('maintenance_status_history')->insert([
            'maintenance_id' => $latestMaintenanceId,
            'status_from' => 'Selesai',
            'status_to' => 'Selesai',
            'scheduled_date_to' => '2026-03-15',
            'changed_at' => '2026-03-14 10:00:00',
        ]);
        DB::table('asset')->where('asset_ID', 'ICT-1001')->update(['asset_m_grandtotal' => 350]);
        DB::table('asset')->where('asset_ID', 'ICT-1002')->update(['asset_m_grandtotal' => 395]);
        DB::table('asset')->where('asset_ID', 'ICT-1003')->update(['asset_m_grandtotal' => 60]);
        DB::table('asset')->where('asset_ID', 'ICT-1005')->update(['asset_m_grandtotal' => 80]);

        $categoryAssets = [
            'Hardware_Accessories' => ['ICT-1001', 'ICT-1005'],
            'network' => ['ICT-1002'],
            'server' => ['ICT-1003'],
            'license' => ['ICT-1004'],
            'maintenance' => ['ICT-1001', 'ICT-1003', 'ICT-1005'],
        ];
        foreach ($categoryAssets as $category => $visibleAssetIds) {
            $response = $this->withSession($this->managerSession())
                ->get(route('asset.index', ['category' => $category]));

            foreach ($visibleAssetIds as $assetId) {
                $response->assertSee($assetId);
            }

            if (in_array($category, ['Hardware_Accessories', 'network', 'server'], true)) {
                $complaintId = match ($category) {
                    'Hardware_Accessories' => $mainComplaintId,
                    'network' => $networkComplaintId,
                    'server' => $serverComplaintId,
                };

                if ($category === 'Hardware_Accessories') {
                    $response->assertSee('<h3>Kod aduan</h3>', false);
                } else {
                    $response->assertDontSee('<th>Kod aduan:</th>', false);
                    $response->assertDontSee('id="complaint_list_'.$assetId.'"', false);
                    $response->assertDontSee('>TINDAKAN:</th>', false);
                    $response->assertDontSee('<dt>Bil.</dt>', false);
                }
                $response->assertSee('name="detail_complaint_id['.$assetId.']"', false);
                $response->assertSee('AD-'.str_pad((string) $complaintId, 4, '0', STR_PAD_LEFT));
                if ($category !== 'Hardware_Accessories') {
                    $response->assertSee('>Kemaskini</button>', false);
                    $response->assertSee('>Padam</button>', false);
                }
            }
        }

        $networkAssetsResponse = $this->withSession($this->managerSession())
            ->get(route('asset.index', ['category' => 'network']));

        $networkAssetsResponse->assertSee('aria-label="Susun ID Rangkaian: menaik"', false);
        $networkAssetsResponse->assertSee('aria-label="Susun Alamat IP: menaik"', false);
        $networkAssetsResponse->assertSee('<dt>Jenis perkakasan</dt>', false);
        $networkAssetsResponse->assertSee('<dt>Status perkakasan</dt>', false);
        $networkAssetsResponse->assertSee('192.168.1.20');
        $networkAssetsResponse->assertSee('Switch');
        $networkAssetsResponse->assertSee('Baik');
        $networkAssetsResponse->assertSee('RM 395.00');
        $networkAssetsResponse->assertSee('data-detail-dialog="asset-details-'.bin2hex('ICT-1002').'"', false);
        $networkAssetsResponse->assertSee('<dt>Jumlah kos penyelenggaraan</dt>', false);
        $networkAssetsResponse->assertDontSee('<th>Jenis Perkakasan:</th>', false);
        $networkAssetsResponse->assertDontSee('<th>Tarikh penyelenggaraan:</th>', false);
        $networkAssetsResponse->assertDontSee('<th>Jenama:</th>', false);
        $networkAssetsResponse->assertDontSee('<th>Tarikh dijadualkan:</th>', false);
        $this->assertSame(1, (int) $networkAssetsResponse->viewData('assets')->first()->network_ID);

        $serverAssetsResponse = $this->withSession($this->managerSession())
            ->get(route('asset.index', ['category' => 'server']));

        $serverAssetsResponse->assertSee('aria-label="Susun ID Pelayan: menaik"', false);
        $serverAssetsResponse->assertSee('aria-label="Susun Sistem operasi: menaik"', false);
        $serverAssetsResponse->assertSee('aria-label="Susun Kos Asal: menaik"', false);
        $serverAssetsResponse->assertSee('aria-label="Susun Jumlah kos penyelenggaraan: menaik"', false);
        $serverAssetsResponse->assertSee('data-label="Kos asal">RM 1,000.00</td>', false);
        $serverAssetsResponse->assertSee('data-label="Jumlah kos penyelenggaraan">RM 60.00</td>', false);
        $serverAssetsResponse->assertSee('<dt>Prestasi pelayan</dt>', false);
        $serverAssetsResponse->assertSee('<dt>Kos asal</dt><dd>RM 1,000.00</dd>', false);
        $serverAssetsResponse->assertDontSee('<dt>Kos pelayan</dt>', false);
        $serverAssetsResponse->assertSee('Ubuntu Server');
        $serverAssetsResponse->assertSee('Sangat Baik');
        $serverAssetsResponse->assertSee('data-detail-dialog="asset-details-'.bin2hex('ICT-1003').'"', false);
        $serverAssetsResponse->assertDontSee('>Nama Pemilik aset:</th>', false);
        $serverAssetsResponse->assertDontSee('<th>Kemaskini Terakhir Pada:</th>', false);

        $selectedNetworkComplaintResponse = $this->withSession($this->managerSession())
            ->get(route('asset.index', [
                'category' => 'network',
                'complaint_id' => ['ICT-1002' => (string) $networkComplaintId],
                'detail_complaint_id' => ['ICT-1002' => (string) $networkComplaintId],
            ]));

        $selectedNetworkComplaintResponse->assertSee('RM 275.00');
        $selectedNetworkComplaintResponse->assertSee('01/09/2026');
        $selectedNetworkComplaintResponse->assertSee('<dt>Tarikh penyelenggaraan</dt>', false);
        $selectedNetworkComplaintResponse->assertSee('data-complaint-filter="'.$networkComplaintId.'"', false);

        $defaultCategoryResponse = $this->withSession($this->managerSession())
            ->get(route('asset.index'));

        $defaultCategoryResponse->assertSee('ICT-1001');
        $defaultCategoryResponse->assertSee('ICT-1005');
        $defaultCategoryResponse->assertDontSee('ICT-1002');
        $defaultCategoryResponse->assertDontSee('ICT-1003');
        $defaultCategoryResponse->assertDontSee('ICT-1004');
        $defaultCategoryResponse->assertViewHas('jumlahAsetIct', 4);
        $defaultCategoryResponse->assertSeeText('Jumlah langganan lesen perisian 1');

        $defaultCategoryResponse->assertSee('Jumlah kos penyelenggaraan:');
        $defaultCategoryResponse->assertSee('RM 350.00');
        $defaultCategoryResponse->assertDontSee('Tarikh penyelenggaraan:');
        $defaultCategoryResponse->assertDontSee('Tarikh dijadualkan:');
        $defaultCategoryResponse->assertDontSee('14/03/2026');
        $defaultCategoryResponse->assertDontSee('15/03/2026');

        $singleAssetComplaintResponse = $this->withSession($this->managerSession())
            ->get(route('asset.index', [
                'complaint_id' => ['ICT-1001' => (string) $mainComplaintId],
            ]));

        $assetsWithSingleComplaintSelected = $singleAssetComplaintResponse->viewData('assets');
        $this->assertSame(
            250.0,
            (float) $assetsWithSingleComplaintSelected->firstWhere('asset_ID', 'ICT-1001')->maintenance_cost
        );
        $this->assertSame(
            80.0,
            (float) $assetsWithSingleComplaintSelected->firstWhere('asset_ID', 'ICT-1005')->maintenance_cost
        );
        $this->assertSame(
            (string) $mainComplaintId,
            $assetsWithSingleComplaintSelected->firstWhere('asset_ID', 'ICT-1001')->complaint_filter
        );
        $singleAssetComplaintResponse->assertSee('name="detail_complaint_id[ICT-1001]"', false);

        $licenseAssetsResponse = $this->withSession($this->managerSession())
            ->get(route('asset.index', ['category' => 'license']));

        $licenseAssetsResponse->assertSee('Tarikh luput lesen');
        $licenseAssetsResponse->assertSee('01/01/2025');
        $licenseAssetsResponse->assertSee('Status Lesen:');
        $licenseAssetsResponse->assertSee('Tamat Tempoh');
        $licenseAssetsResponse->assertSee('Kos Semasa:');
        $licenseAssetsResponse->assertSee('RM 100.00');
        $licenseAssetsResponse->assertSee('Rekod sejarah pembaharuan');
        $licenseAssetsResponse->assertSee('01/06/2024');
        $licenseAssetsResponse->assertSee('aria-label="Susun Jumlah terkumpul bayaran langganan: menaik"', false);
        $licenseAssetsResponse->assertDontSee('<th>Tarikh mula dilanggan:</th>', false);
        $licenseAssetsResponse->assertDontSee('<th>Jenis:</th>', false);
        $licenseAssetsResponse->assertDontSee('<th>Tarikh diterima:</th>', false);
        $licenseAssetsResponse->assertDontSee('<th>Kos penyelenggaraan:</th>', false);

        $mainAssetsResponse = $this->withSession($this->managerSession())
            ->get(route('asset.index', ['category' => 'Hardware_Accessories']));

        foreach ([$defaultCategoryResponse, $mainAssetsResponse] as $mainPage) {
            $document = new DOMDocument;
            @$document->loadHTML($mainPage->getContent());
            $xpath = new DOMXPath($document);
            $table = '//table[contains(concat(" ", normalize-space(@class), " "), " asset-table-main ")]';

            $this->assertSame(1, $xpath->query($table)->length);
            // Medan lesen kekal tersedia dalam dialog tambah aset dan berada di luar jadual Perkakasan dan Aksesori.
            $this->assertSame(0, $xpath->query($table.'//*[self::th or self::td][contains(normalize-space(), "Tarikh luput lesen")]')->length);
            $this->assertSame(1, $xpath->query('//div[@id="assetLicenseFields"][@hidden]//input[@id="expiration_date"]')->length);
        }
    }

    public function test_maintenance_overview_separates_complaints_by_actual_cost(): void
    {
        $this->createAssetTables();
        $this->createManager();

        foreach (['ICT-1001', 'ICT-1002', 'ICT-1003', 'ICT-1004', 'ICT-1005'] as $assetId) {
            $this->createAsset($assetId);
        }
        $firstMainComplaintId = $this->createComplaint('ICT-1001', 'Penyelenggaraan berat pertama');
        $secondMainComplaintId = $this->createComplaint('ICT-1001', 'Penyelenggaraan ringan kedua');
        $anotherHeavyComplaintId = $this->createComplaint('ICT-1001', 'Penyelenggaraan berat tambahan');
        $networkComplaintId = $this->createComplaint('ICT-1002', 'Gantian rangkaian percuma');
        $serverComplaintId = $this->createComplaint('ICT-1003', 'Penyelenggaraan server percuma');
        $licenseComplaintId = $this->createComplaint('ICT-1004', 'Penyelenggaraan lesen');
        $complaintId = $this->createComplaint('ICT-1005', 'Penyelenggaraan berbayar');

        DB::table('maintenance')->insert([
            [
                'asset_ID' => 'ICT-1001',
                'c_ID' => $firstMainComplaintId,
                'm_cost' => 200,
                'm_date' => '2026-01-10',
                'm_status' => 'Selesai',
                'm_type' => 'berat',
            ],
            [
                'asset_ID' => 'ICT-1001',
                'c_ID' => $secondMainComplaintId,
                'm_cost' => 0,
                'm_date' => '2026-02-10',
                'm_status' => 'Selesai',
                'm_type' => 'ringan',
            ],
            [
                'asset_ID' => 'ICT-1001',
                'c_ID' => $anotherHeavyComplaintId,
                'm_cost' => 25,
                'm_date' => '2026-02-10',
                'm_status' => 'Selesai',
                'm_type' => 'berat',
            ],
            [
                'asset_ID' => 'ICT-1002',
                'c_ID' => $networkComplaintId,
                'm_cost' => null,
                'm_date' => '2026-02-11',
                'm_status' => 'Dalam Proses Gantian',
                'm_type' => 'ringan',
            ],
            [
                'asset_ID' => 'ICT-1003',
                'c_ID' => $serverComplaintId,
                'm_cost' => 0,
                'm_date' => '2026-02-12',
                'm_status' => 'Selesai',
                'm_type' => 'ringan',
            ],
            [
                'asset_ID' => 'ICT-1004',
                'c_ID' => $licenseComplaintId,
                'm_cost' => 120,
                'm_date' => '2026-02-13',
                'm_status' => 'Selesai',
                'm_type' => 'berat',
            ],
            [
                'asset_ID' => 'ICT-1005',
                'c_ID' => $complaintId,
                'm_cost' => 50,
                'm_date' => '2026-02-14',
                'm_status' => 'Dalam Proses Gantian',
                'm_type' => 'berat',
            ],
        ]);

        $historicalHeavyRecord = DB::table('maintenance')
            ->where('asset_ID', 'ICT-1001')
            ->where('m_cost', 200)
            ->value('m_ID');

        DB::table('maintenance_status_history')->insert([
            'maintenance_id' => $historicalHeavyRecord,
            'status_to' => 'Dalam Proses Gantian',
            'changed_at' => '2026-01-10 10:00:00',
        ]);

        $freeReplacementRecord = DB::table('maintenance')
            ->where('asset_ID', 'ICT-1003')
            ->value('m_ID');

        DB::table('maintenance_status_history')->insert([
            'maintenance_id' => $freeReplacementRecord,
            'status_to' => 'Dalam Proses Gantian',
            'changed_at' => '2026-02-12 10:00:00',
        ]);
        DB::table('asset')->where('asset_ID', 'ICT-1001')->update(['asset_m_grandtotal' => 200]);
        DB::table('asset')->where('asset_ID', 'ICT-1004')->update(['asset_m_grandtotal' => 120]);
        DB::table('asset')->where('asset_ID', 'ICT-1005')->update(['asset_m_grandtotal' => 50]);

        $response = $this->withSession($this->managerSession())
            ->get(route('asset.index', [
                'category' => 'maintenance',
                'q' => 'tiada-padanan',
            ]));

        $response->assertDontSee('class="urus-search asset-search"', false);
        $response->assertSee('Penyelenggaraan Berat');
        $response->assertSee('Penyelenggaraan Ringan');
        $response->assertSee('AD-'.str_pad((string) $complaintId, 4, '0', STR_PAD_LEFT));

        $groups = $response->viewData('maintenanceGroups');

        $this->assertSame(['ICT-1001', 'ICT-1004', 'ICT-1005'], $groups['berat']['assets']->pluck('asset_ID')->all());
        $this->assertSame(['ICT-1001', 'ICT-1003'], $groups['ringan']['assets']->pluck('asset_ID')->all());
        $this->assertSame([$anotherHeavyComplaintId, $firstMainComplaintId], $groups['berat']['records']->get('ICT-1001')->pluck('c_ID')->all());
        $this->assertSame([$secondMainComplaintId], $groups['ringan']['records']->get('ICT-1001')->pluck('c_ID')->all());
        $response->assertSee('data-detail-dialog="maintenance-berat-'.bin2hex('ICT-1001').'"', false);
        $response->assertSee('data-detail-dialog="maintenance-ringan-'.bin2hex('ICT-1001').'"', false);
        $response->assertSee('id="maintenance-berat-'.bin2hex('ICT-1001').'-complaint"', false);
        $response->assertSee('id="maintenance-ringan-'.bin2hex('ICT-1001').'-complaint"', false);
        $response->assertSee('<option value="">Pilih kod aduan</option>', false);
        $response->assertSee('data-maintenance-complaint="'.$firstMainComplaintId.'" hidden', false);
        $response->assertSee('data-maintenance-complaint="'.$anotherHeavyComplaintId.'" hidden', false);
        $response->assertSee('data-maintenance-complaint="'.$secondMainComplaintId.'" hidden', false);
        $response->assertDontSee('data-detail-dialog="maintenance-ringan-'.bin2hex('ICT-1002').'"', false);
        $response->assertDontSee('data-update-url=', false);
        $response->assertDontSee('name="aksi" value="padam_aset"', false);

        foreach ([
            ['maintenance-heavy', 'berat', 'ICT-1005', ['ICT-1005']],
            ['maintenance-light', 'ringan', 'ICT-1005', []],
            ['maintenance-light', 'ringan', 'ICT-1003', ['ICT-1003']],
            ['maintenance-light', 'ringan', 'ICT-1002', []],
        ] as [$category, $type, $term, $expected]) {
            $filtered = $this->get(route('asset.index', ['category' => $category, 'q' => $term]))
                ->assertOk()
                ->assertSee('data-auto-submit-query', false)
                ->assertSee('value="'.$term.'"', false);

            $groups = $filtered->viewData('maintenanceGroups');
            $this->assertSame($expected, $groups[$type]['assets']->pluck('asset_ID')->all());
        }
    }

    public function test_maintenance_overview_paginates_both_groups_independently(): void
    {
        $this->createAssetTables();
        $this->createManager();

        for ($i = 1; $i <= 12; $i++) {
            $assetId = sprintf('ICT-%04d', $i);
            $this->createAsset($assetId);
            $heavyId = $this->createComplaint($assetId, 'Aduan berat');
            $lightId = $this->createComplaint($assetId, 'Aduan ringan');
            DB::table('maintenance')->insert([
                ['asset_ID' => $assetId, 'c_ID' => $heavyId, 'm_cost' => 1, 'm_type' => 'ringan'],
                ['asset_ID' => $assetId, 'c_ID' => $lightId, 'm_cost' => 0, 'm_type' => 'berat'],
            ]);
        }

        $response = $this->withSession($this->managerSession())
            ->get(route('asset.index', ['category' => 'maintenance', 'page_berat' => 2, 'page_ringan' => 1]));

        $groups = $response->viewData('maintenanceGroups');
        $this->assertSame(2, $groups['berat']['assets']->currentPage());
        $this->assertSame(1, $groups['ringan']['assets']->currentPage());
        $this->assertSame(2, $groups['berat']['assets']->count());
        $this->assertSame(10, $groups['ringan']['assets']->count());
        $response->assertSee('page_ringan=1', false);
        $response->assertSee('page_berat=2', false);
        $response->assertSee('data-page-name="page_berat"', false);
        $response->assertSee('data-page-name="page_ringan"', false);
        $response->assertSee('id="maintenance-berat-page-jump-input"', false);
        $response->assertSee('id="maintenance-ringan-page-jump-input"', false);
        $response->assertSee('aria-label="Halaman pertama Penyelenggaraan Berat"', false);
        $response->assertSee('aria-label="Halaman terakhir Penyelenggaraan Ringan"', false);
        $this->assertMatchesRegularExpression(
            '/<span class="maintenance-number-desktop">11<\/span>\s*<span class="maintenance-number-mobile">11<\/span>\s*<\/td>\s*<td role="cell" data-label="Kod aset">ICT-0011<\/td>/',
            $response->getContent(),
        );
        $this->assertMatchesRegularExpression(
            '/<span class="maintenance-number-desktop">1<\/span>\s*<span class="maintenance-number-mobile">01<\/span>\s*<\/td>\s*<td role="cell" data-label="Kod aset">ICT-0001<\/td>/',
            $response->getContent(),
        );

        $customGroups = $this->get(route('asset.index', [
            'category' => 'maintenance', 'sort' => 'desc', 'per_page' => 25, 'page_ringan' => 1,
        ]))->assertOk()->viewData('maintenanceGroups');
        foreach (['berat', 'ringan'] as $type) {
            $paginator = $customGroups[$type]['assets'];
            $this->assertSame(25, $paginator->perPage());
            $this->assertSame(12, $paginator->count());
            $this->assertSame('ICT-0012', $paginator->first()->asset_ID);
            $this->assertStringContainsString('sort=desc&per_page=25', $paginator->url(2));
        }

        DB::table('asset')->where('asset_ID', '!=', 'ICT-0001')->update(['asset_owner' => 'Unit QA']);

        foreach (['maintenance-heavy' => 'berat', 'maintenance-light' => 'ringan'] as $category => $type) {
            $otherType = $type === 'berat' ? 'ringan' : 'berat';
            $separate = $this->get(route('asset.index', [
                'category' => $category,
                'page_'.$type => 2,
                'page_'.$otherType => 3,
                'sort' => 'desc',
                'q' => 'Unit QA',
            ]))->assertOk();

            $groups = $separate->viewData('maintenanceGroups');
            $this->assertSame([$type], array_keys($groups));
            $this->assertSame('ICT-0002', $groups[$type]['assets']->first()->asset_ID);
            $this->assertSame(2, $groups[$type]['assets']->currentPage());
            $this->assertSame(11, $groups[$type]['assets']->total());
            $this->assertStringContainsString('category='.$category, $groups[$type]['assets']->url(1));
            parse_str(parse_url($groups[$type]['assets']->url(1), PHP_URL_QUERY), $parameters);
            $this->assertSame('Unit QA', $parameters['q']);
            $this->assertSame('desc', $parameters['sort']);
            $this->assertStringNotContainsString('page_'.$otherType, $groups[$type]['assets']->url(1));
            $this->assertSame('Aduan '.$type, $groups[$type]['records']->first()->first()->c_title);
            $separate->assertSee('data-asset-category-tab="maintenance-heavy"', false)
                ->assertSee('data-asset-category-tab="maintenance-light"', false)
                ->assertSee('data-page-name="page_'.$type.'"', false)
                ->assertSee('data-live-search', false)
                ->assertDontSee('data-live-results', false)
                ->assertDontSee('data-page-name="page_'.$otherType.'"', false);
        }
    }

    public function test_maintenance_overview_moves_complaint_when_cost_changes_and_excludes_licenses(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createAsset('ICT-3001');
        $this->createCategorizedAsset('LIC-3001', 'license');
        $complaintId = $this->createComplaint('ICT-3001', 'Aduan kos berubah');
        $licenseComplaintId = $this->createComplaint('LIC-3001', 'Aduan lesen');
        DB::table('maintenance')->insert([
            ['asset_ID' => 'ICT-3001', 'c_ID' => $complaintId, 'm_cost' => 0, 'm_type' => 'berat'],
            ['asset_ID' => 'LIC-3001', 'c_ID' => $licenseComplaintId, 'm_cost' => 50, 'm_type' => 'berat'],
        ]);

        $before = $this->withSession($this->managerSession())->get(route('asset.index', ['category' => 'maintenance']));
        $this->assertSame(['ICT-3001'], $before->viewData('maintenanceGroups')['ringan']['assets']->pluck('asset_ID')->all());
        $this->assertSame([], $before->viewData('maintenanceGroups')['berat']['assets']->pluck('asset_ID')->all());

        DB::table('maintenance')->where('c_ID', $complaintId)->update(['m_cost' => 20]);

        $after = $this->get(route('asset.index', ['category' => 'maintenance']));
        $this->assertSame(['ICT-3001'], $after->viewData('maintenanceGroups')['berat']['assets']->pluck('asset_ID')->all());
        $this->assertSame([], $after->viewData('maintenanceGroups')['ringan']['assets']->pluck('asset_ID')->all());
        $after->assertSee('RM 20.00');
    }

    public function test_asset_list_paginates_ten_records_and_keeps_filters_in_page_links(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createCategorizedAsset('ICT-2001', 'Hardware_Accessories');

        for ($number = 1101; $number <= 1111; $number++) {
            $this->createCategorizedAsset('ICT-'.$number, 'network');
        }

        $firstPageResponse = $this->withSession($this->managerSession())
            ->get(route('asset.index', [
                'category' => 'network',
                'q' => 'Aset',
            ]));

        $firstPageResponse->assertSee('ICT-1101');
        $firstPageResponse->assertSee('ICT-1110');
        $firstPageResponse->assertDontSee('ICT-1111');
        $firstPageResponse->assertDontSee('ICT-2001');
        $firstPageResponse->assertSee('aria-label="Navigasi halaman aset"', false);
        $firstPageResponse->assertSee('title="Halaman seterusnya"', false);
        $firstPageResponse->assertSeeText('Papar 1 hingga 10 daripada 11 jumlah keseluruhan rekod');
        $firstPageResponse->assertSeeText('1 daripada 2 halaman');
        $firstPageResponse->assertSee('category=network&amp;q=Aset&amp;page=2', false);

        $secondPageResponse = $this->withSession($this->managerSession())
            ->get(route('asset.index', [
                'category' => 'network',
                'q' => 'Aset',
                'page' => 2,
            ]));

        $secondPageResponse->assertSee('ICT-1111');
        $secondPageResponse->assertDontSee('ICT-1101');
        $secondPageResponse->assertDontSee('ICT-2001');
        $secondPageResponse->assertSee('title="Halaman sebelumnya"', false);
        $secondPageResponse->assertSee('title="Halaman pertama"', false);
    }

    public function test_manager_can_update_asset_details(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createAsset();
        $complaintId = $this->createComplaint('ICT-1001', 'Servis komputer');
        $maintenanceId = DB::table('maintenance')->insertGetId([
            'asset_ID' => 'ICT-1001',
            'c_ID' => $complaintId,
            'm_status' => 'Dalam Proses Penyelenggaraan',
        ]);
        $staffReview = 'Pemeriksaan dan pembaikan telah dibuat.';

        $response = $this->followingRedirects()
            ->withSession($this->managerSession())
            ->put(
                route('asset.update', ['assetId' => 'ICT-1001']),
                [
                    'asset_owner' => 'Pemilik Ujian Dikemaskini',
                    'asset_sub_unit' => 'Unit Ujian Dikemaskini',
                    'asset_name' => 'Komputer baharu',
                    'asset_type' => 'Desktop',
                    'brand' => 'Dell',
                    'asset_cost' => '3500.00',
                    'asset_status' => 'Baik',
                    'date_received' => '2026-10-01',
                    'maintenance_record_id' => $maintenanceId,
                    'm_date' => '2026-09-15',
                    'm_cost' => '250.00',
                    'staff_review' => $staffReview,
                ]
            );

        $response->assertSee('Maklumat aset berjaya dikemaskini.');
        $response->assertSee('id="asset-page-state"', false);
        $response->assertSee('"assetSuccessMessage":"Maklumat aset berjaya dikemaskini."', false);
        $response->assertDontSee('id="assetSuccessMessage"', false);
        $this->assertDatabaseHas('asset', [
            'asset_ID' => 'ICT-1001',
            'asset_name' => 'Komputer baharu',
            'asset_type' => 'Desktop',
            'brand' => 'Dell',
            'asset_cost' => 3500,
            'asset_status' => 'Dalam Penyelenggaraan',
            'date_received' => '2026-10-01',
            'asset_owner' => 'Pemilik Ujian Dikemaskini',
            'asset_sub_unit' => 'Unit Ujian Dikemaskini',
        ]);
        $this->assertDatabaseHas('maintenance', [
            'm_ID' => $maintenanceId,
            'asset_ID' => 'ICT-1001',
            'c_ID' => $complaintId,
            'm_date' => '2026-09-15',
            'm_cost' => 250,
            'm_status' => 'Dalam Proses Penyelenggaraan',
            'staff_review' => $staffReview,
            'staff_review_by' => 1,
        ]);
        $this->assertDatabaseHas('asset', [
            'asset_ID' => 'ICT-1001',
            'asset_m_grandtotal' => 250,
        ]);
        $this->assertDatabaseCount('maintenance', 1);
    }

    public function test_completed_maintenance_cannot_be_changed_even_when_asset_status_is_unchanged(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createAsset();
        $complaintId = $this->createComplaint('ICT-1001', 'Aduan selesai');
        $maintenanceId = $this->createMaintenance($complaintId, 'ICT-1001', 'Selesai');
        DB::table('maintenance')->where('m_ID', $maintenanceId)->update([
            'm_date' => '2026-10-10', 'm_cost' => 100,
            'estimated_m_cost' => 100, 'staff_review' => 'Pembaikan selesai',
        ]);

        $response = $this->withSession($this->managerSession())
            ->put(route('asset.update', ['assetId' => 'ICT-1001']), [
                'asset_name' => 'Nama tidak patut disimpan', 'asset_type' => 'Desktop',
                'asset_cost' => '3000.00', 'asset_status' => 'Baik',
                'date_received' => '2025-01-20', 'maintenance_record_id' => $maintenanceId,
                'maintenance_status' => 'Selesai', 'm_date' => '2026-10-11',
                'm_cost' => '150.00', 'estimated_m_cost' => '150.00', 'staff_review' => 'Diubah',
            ]);

        $response->assertSessionHasErrors('maintenance_record_id');
        $this->assertDatabaseHas('maintenance', [
            'm_ID' => $maintenanceId, 'm_status' => 'Selesai', 'm_date' => '2026-10-10',
            'm_cost' => 100, 'estimated_m_cost' => 100, 'staff_review' => 'Pembaikan selesai',
            'staff_review_by' => null,
        ]);
        $this->assertDatabaseHas('asset', ['asset_ID' => 'ICT-1001', 'asset_name' => 'Komputer pejabat']);
        $this->assertDatabaseCount('maintenance_status_history', 0);
    }

    public function test_stale_asset_form_does_not_overwrite_another_staff_update(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createAsset();
        $page = $this->withSession($this->managerSession())->get(route('asset.index'));
        $version = $page->viewData('assets')->first()->edit_version;
        $page->assertSee('data-asset-version="'.$version.'"', false);
        DB::table('asset')->where('asset_ID', 'ICT-1001')->update(['asset_owner' => 'Pemilik baharu']);

        $response = $this->withSession($this->managerSession())
            ->put(route('asset.update', ['assetId' => 'ICT-1001']), [
                'asset_version' => $version, 'complaint_filter' => 'all',
                'asset_name' => 'Nama daripada borang lama', 'asset_type' => 'Desktop',
                'asset_owner' => 'Pemilik Ujian', 'asset_sub_unit' => 'Unit Ujian',
                'brand' => 'Acer', 'asset_cost' => '3000.00', 'asset_status' => 'Baik',
                'date_received' => '2025-01-20', 'preserve_asset_status' => '1',
            ]);

        $response->assertSessionHasErrors('asset_version');
        $response->assertSessionMissing('edit_asset_id');
        $this->assertDatabaseHas('asset', [
            'asset_ID' => 'ICT-1001', 'asset_owner' => 'Pemilik baharu', 'asset_name' => 'Komputer pejabat',
        ]);
    }

    public function test_current_asset_form_can_still_save_changes(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createAsset();
        $page = $this->withSession($this->managerSession())->get(route('asset.index'));
        $version = $page->viewData('assets')->first()->edit_version;

        $response = $this->withSession($this->managerSession())
            ->put(route('asset.update', ['assetId' => 'ICT-1001']), [
                'asset_version' => $version, 'complaint_filter' => 'all',
                'asset_name' => 'Nama baharu', 'asset_type' => 'Desktop',
                'asset_owner' => 'Pemilik Ujian', 'asset_sub_unit' => 'Unit Ujian',
                'brand' => 'Acer', 'asset_cost' => '3000.00', 'asset_status' => 'Baik',
                'date_received' => '2025-01-20', 'preserve_asset_status' => '1',
            ]);

        $response->assertSessionHasNoErrors();
        $this->assertDatabaseHas('asset', ['asset_ID' => 'ICT-1001', 'asset_name' => 'Nama baharu']);
    }

    public function test_browser_asset_form_requires_a_version(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createAsset();

        $response = $this->withSession($this->managerSession())
            ->put(route('asset.update', ['assetId' => 'ICT-1001']), [
                'complaint_filter' => 'all', 'asset_name' => 'Nama baharu', 'asset_type' => 'Desktop',
                'asset_cost' => 3000, 'asset_status' => 'Baik',
                'date_received' => '2025-01-20', 'preserve_asset_status' => '1',
            ]);

        $response->assertSessionHasErrors('asset_version');
        $response->assertSessionMissing('edit_asset_id');
        $this->assertDatabaseHas('asset', ['asset_ID' => 'ICT-1001', 'asset_name' => 'Komputer pejabat']);
    }

    #[TestWith(['network'])]
    #[TestWith(['server'])]
    public function test_asset_form_detects_changes_to_category_details(string $category): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createCategorizedAsset('ICT-CATEGORY', $category);
        if ($category === 'network') {
            DB::table('network')->insert([
                'asset_ID' => 'ICT-CATEGORY', 'hardware_type' => 'Switch',
                'hardware_status' => 'Baik', 'ip_address' => '10.0.0.1',
            ]);
        } else {
            DB::table('servers')->insert([
                'asset_ID' => 'ICT-CATEGORY', 'server_OS' => 'Linux',
                'server_performance' => 'Baik', 'server_status' => 'Baik',
            ]);
        }

        $page = $this->withSession($this->managerSession())
            ->get(route('asset.index', ['category' => $category]));
        $version = $page->viewData('assets')->first()->edit_version;
        $input = [
            ...$this->assetOwnerInput(),
            'asset_version' => $version, 'complaint_filter' => 'all',
            'asset_name' => 'Aset ICT-CATEGORY', 'asset_category' => $category,
            'asset_cost' => 1000, 'date_received' => '2025-01-20', 'preserve_asset_status' => '1',
        ];
        if ($category === 'network') {
            $input += ['hardware_type' => 'Switch', 'hardware_status' => 'Baik', 'ip_address' => '10.0.0.1'];
        } else {
            $input += ['server_OS' => 'Linux', 'server_performance' => 'Baik', 'asset_status' => 'Baik'];
        }
        $this->withSession($this->managerSession())
            ->put(route('asset.update', ['assetId' => 'ICT-CATEGORY']), $input)
            ->assertSessionHasNoErrors();
        $page = $this->withSession($this->managerSession())
            ->get(route('asset.index', ['category' => $category]));
        $input['asset_version'] = $page->viewData('assets')->first()->edit_version;
        $input['asset_name'] = 'Nama baharu';
        if ($category === 'network') {
            DB::table('network')->where('asset_ID', 'ICT-CATEGORY')->update(['ip_address' => '10.0.0.2']);
        } else {
            DB::table('servers')->where('asset_ID', 'ICT-CATEGORY')->update(['server_OS' => 'Windows']);
        }

        $response = $this->withSession($this->managerSession())
            ->put(route('asset.update', ['assetId' => 'ICT-CATEGORY']), $input);
        $response->assertSessionHasErrors('asset_version');
        $this->assertDatabaseHas('asset', ['asset_ID' => 'ICT-CATEGORY', 'asset_name' => 'Aset ICT-CATEGORY']);
        $this->assertDatabaseHas($category === 'network' ? 'network' : 'servers', $category === 'network'
            ? ['asset_ID' => 'ICT-CATEGORY', 'ip_address' => '10.0.0.2']
            : ['asset_ID' => 'ICT-CATEGORY', 'server_OS' => 'Windows']);
    }

    public function test_stale_maintenance_form_does_not_overwrite_another_update(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createAsset();
        $complaintId = $this->createComplaint('ICT-1001', 'Servis komputer');
        $maintenanceId = $this->createMaintenance($complaintId, 'ICT-1001', 'Dalam Proses Penyelenggaraan');
        DB::table('asset')->where('asset_ID', 'ICT-1001')->update(['asset_status' => 'Dalam Penyelenggaraan']);
        $page = $this->withSession($this->managerSession())->get(route('asset.index'));
        $version = $page->viewData('assets')->first()->edit_version;
        $input = [
            ...$this->assetOwnerInput(),
            'asset_version' => $version, 'complaint_filter' => (string) $complaintId,
            'asset_name' => 'Komputer pejabat', 'asset_type' => 'Desktop',
            'brand' => 'Acer', 'asset_cost' => 3000, 'asset_status' => 'Dalam Penyelenggaraan',
            'date_received' => '2025-01-20', 'maintenance_record_id' => $maintenanceId,
            'maintenance_status' => 'Dalam Proses Penyelenggaraan', 'm_date' => '2026-10-10',
            'm_cost' => 100, 'estimated_m_cost' => 120, 'staff_review' => 'Ulasan pertama',
        ];

        $this->withSession($this->managerSession())
            ->put(route('asset.update', ['assetId' => 'ICT-1001']), $input)
            ->assertSessionHasNoErrors();
        $historyCount = DB::table('maintenance_status_history')->count();
        $input['m_cost'] = 200;
        $input['staff_review'] = 'Ulasan lama';
        $this->withSession($this->managerSession())
            ->put(route('asset.update', ['assetId' => 'ICT-1001']), $input)
            ->assertSessionHasErrors('asset_version');

        $this->assertDatabaseHas('maintenance', [
            'm_ID' => $maintenanceId, 'm_cost' => 100, 'staff_review' => 'Ulasan pertama',
        ]);
        $this->assertDatabaseCount('maintenance_status_history', $historyCount);
    }

    public function test_current_maintenance_form_can_complete_a_complaint(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createAsset();
        $complaintId = $this->createComplaint('ICT-1001', 'Servis komputer');
        $maintenanceId = $this->createMaintenance($complaintId, 'ICT-1001', 'Dalam Proses Penyelenggaraan');
        DB::table('asset')->where('asset_ID', 'ICT-1001')->update(['asset_status' => 'Dalam Penyelenggaraan']);
        $page = $this->withSession($this->managerSession())->get(route('asset.index'));

        $this->withSession($this->managerSession())
            ->put(route('asset.update', ['assetId' => 'ICT-1001']), [
                ...$this->assetOwnerInput(),
                'asset_version' => $page->viewData('assets')->first()->edit_version,
                'complaint_filter' => (string) $complaintId,
                'asset_name' => 'Komputer pejabat', 'asset_type' => 'Desktop',
                'brand' => 'Acer', 'asset_cost' => 3000, 'asset_status' => 'Selesai',
                'date_received' => '2025-01-20', 'maintenance_record_id' => $maintenanceId,
                'maintenance_status' => 'Selesai', 'm_date' => '2026-10-10',
                'm_cost' => 100, 'estimated_m_cost' => 120, 'staff_review' => 'Pembaikan selesai',
            ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('maintenance', ['m_ID' => $maintenanceId, 'm_status' => 'Selesai']);
    }

    public function test_open_complaint_excludes_its_own_costs_and_completion_freezes_its_previous_cost(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createAsset();
        $olderComplaint = $this->createComplaint('ICT-1001', 'Aduan lama');
        $olderMaintenance = $this->createMaintenance($olderComplaint, 'ICT-1001', 'Selesai');
        DB::table('maintenance')->where('m_ID', $olderMaintenance)->update([
            'm_cost' => 500, 'previous_m_total' => 0,
        ]);
        $openComplaint = $this->createComplaint('ICT-1001', 'Aduan kedua diselesaikan');
        $olderOpenMaintenance = $this->createMaintenance($openComplaint, 'ICT-1001');
        $openMaintenance = $this->createMaintenance($openComplaint, 'ICT-1001', 'Dalam Proses Penyelenggaraan');
        $firstComplaint = $this->createComplaint('ICT-1001', 'Aduan pertama diselesaikan');
        $firstMaintenance = $this->createMaintenance($firstComplaint, 'ICT-1001', 'Dalam Proses Penyelenggaraan');
        DB::table('maintenance')->whereIn('m_ID', [$openMaintenance, $firstMaintenance])->update([
            'previous_m_total' => 500,
        ]);
        DB::table('asset')->where('asset_ID', 'ICT-1001')->update(['asset_m_grandtotal' => 500]);
        $this->withSession($this->managerSession());
        $page = $this->get(route('asset.index'))->assertOk();

        $updateUrl = route('asset.update', ['assetId' => 'ICT-1001']);
        $input = [
            ...$this->assetOwnerInput(),
            'complaint_filter' => (string) $firstComplaint,
            'asset_name' => 'Komputer pejabat', 'asset_type' => 'Desktop',
            'brand' => 'Acer', 'asset_cost' => 3000,
            'date_received' => '2025-01-20', 'maintenance_record_id' => $firstMaintenance,
            'm_date' => '2026-10-10', 'estimated_m_cost' => 450, 'staff_review' => 'Pemeriksaan aset',
        ];
        $this->put($updateUrl, [
            ...$input,
            'asset_version' => $page->viewData('assets')->first()->edit_version,
            'asset_status' => 'Dalam Penyelenggaraan', 'maintenance_status' => 'Dalam Proses Penyelenggaraan',
            'm_cost' => 150,
        ])->assertSessionHasNoErrors();
        $inProgress = $this->get(route('asset.index', [
            'open_asset' => 'ICT-1001',
            'complaint_id' => ['ICT-1001' => (string) $firstComplaint],
            'detail_complaint_id' => ['ICT-1001' => (string) $openComplaint],
        ]))->assertOk()->viewData('assets')->first();
        $this->assertSame(500.0, (float) $inProgress->selected_previous_m_total);
        $this->assertSame(650.0, (float) $inProgress->detail_selected_previous_m_total);
        $this->assertDatabaseHas('asset', ['asset_ID' => 'ICT-1001', 'asset_m_grandtotal' => 650]);

        $this->put($updateUrl, [
            ...$input, 'asset_version' => $inProgress->edit_version,
            'asset_status' => 'Selesai', 'maintenance_status' => 'Selesai', 'm_cost' => 400,
        ])->assertSessionHasNoErrors();

        $page = $this->get(route('asset.index', [
            'category' => 'Hardware_Accessories',
            'open_asset' => 'ICT-1001',
            'complaint_id' => ['ICT-1001' => (string) $openComplaint],
            'detail_complaint_id' => ['ICT-1001' => (string) $firstComplaint],
        ]));
        $asset = $page->assertOk()->viewData('assets')->first();
        $this->assertSame(900.0, (float) $asset->selected_previous_m_total);
        $this->assertSame(500.0, (float) $asset->detail_selected_previous_m_total);
        $this->assertDatabaseHas('maintenance', ['m_ID' => $openMaintenance, 'previous_m_total' => 500]);

        DB::table('maintenance')->where('m_ID', $olderOpenMaintenance)->update(['m_cost' => 25]);
        DB::table('maintenance')->where('m_ID', $openMaintenance)->update([
            'm_cost' => 125, 'estimated_m_cost' => 200, 'staff_review' => 'Pembaikan siap',
        ]);
        DB::table('asset')->where('asset_ID', 'ICT-1001')->update(['asset_m_grandtotal' => 1050]);
        $this->get(route('asset.index', ['category' => 'maintenance']))
            ->assertSee('<dt>Kos terdahulu</dt><dd>RM 900.00</dd>', false)
            ->assertDontSee('<dt>Kos terdahulu</dt><dd>RM 1,050.00</dd>', false)
            ->assertSee('<dt>Kos terdahulu</dt><dd>RM 500.00</dd>', false);

        $this->post(route('asset.complaint.status.update', [
            'assetId' => 'ICT-1001', 'complaintId' => $openComplaint,
        ]), [
            'm_status' => 'Selesai', 'm_date' => '2026-10-11',
        ])->assertSessionHas('status_updated');

        $this->assertDatabaseHas('maintenance', ['m_ID' => $openMaintenance, 'previous_m_total' => 900, 'm_status' => 'Selesai']);
        $this->assertDatabaseHas('maintenance', ['m_ID' => $firstMaintenance, 'previous_m_total' => 500, 'm_status' => 'Selesai']);
        $this->assertDatabaseHas('maintenance', ['m_ID' => $olderMaintenance, 'previous_m_total' => 0, 'm_status' => 'Selesai']);
        $this->assertDatabaseHas('maintenance', ['m_ID' => $olderOpenMaintenance, 'previous_m_total' => null, 'm_status' => 'Baru']);
        $this->assertDatabaseHas('asset', ['asset_ID' => 'ICT-1001', 'asset_m_grandtotal' => 1050]);
    }

    public function test_entering_actual_cost_on_one_open_complaint_does_not_change_its_own_previous_cost(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createAsset();
        $complaintA = $this->createComplaint('ICT-1001', 'Aduan A');
        $complaintB = $this->createComplaint('ICT-1001', 'Aduan B');
        $maintenanceA = $this->createMaintenance($complaintA, 'ICT-1001', 'Dalam Proses Penyelenggaraan');
        $maintenanceB = $this->createMaintenance($complaintB, 'ICT-1001', 'Dalam Proses Penyelenggaraan');
        DB::table('asset')->where('asset_ID', 'ICT-1001')->update(['asset_status' => 'Dalam Penyelenggaraan']);
        $this->withSession($this->managerSession());

        $displayedPreviousCosts = function () use ($complaintA, $complaintB) {
            $asset = $this->get(route('asset.index', [
                'open_asset' => 'ICT-1001',
                'complaint_id' => ['ICT-1001' => (string) $complaintA],
                'detail_complaint_id' => ['ICT-1001' => (string) $complaintB],
            ]))->assertOk()->viewData('assets')->first();

            return [
                'a' => (float) $asset->selected_previous_m_total,
                'b' => (float) $asset->detail_selected_previous_m_total,
                'version' => $asset->edit_version,
            ];
        };
        $saveCostOnA = function (int|float $cost, string $version) use ($complaintA, $maintenanceA): void {
            $this->put(route('asset.update', ['assetId' => 'ICT-1001']), [
                ...$this->assetOwnerInput(),
                'asset_version' => $version,
                'complaint_filter' => (string) $complaintA,
                'asset_name' => 'Komputer pejabat', 'asset_type' => 'Desktop',
                'brand' => 'Acer', 'asset_cost' => 3000, 'asset_status' => 'Dalam Penyelenggaraan',
                'date_received' => '2025-01-20', 'maintenance_record_id' => $maintenanceA,
                'maintenance_status' => 'Dalam Proses Penyelenggaraan', 'm_date' => '2026-10-10',
                'm_cost' => $cost, 'estimated_m_cost' => 450, 'staff_review' => 'Pemeriksaan aset',
            ])->assertSessionHasNoErrors();
        };

        $before = $displayedPreviousCosts();
        $this->assertSame(0.0, $before['a']);
        $this->assertSame(0.0, $before['b']);

        $saveCostOnA(150, $before['version']);
        $afterFirstSave = $displayedPreviousCosts();
        $this->assertSame(0.0, $afterFirstSave['a'], 'Kos terdahulu aduan A berubah selepas kos A sendiri direkod.');
        $this->assertSame(150.0, $afterFirstSave['b']);
        $this->assertDatabaseHas('asset', ['asset_ID' => 'ICT-1001', 'asset_m_grandtotal' => 150]);

        $saveCostOnA(400, $afterFirstSave['version']);
        $afterSecondSave = $displayedPreviousCosts();
        $this->assertSame(0.0, $afterSecondSave['a'], 'Kos terdahulu aduan A berubah selepas kos A dikemas kini.');
        $this->assertSame(400.0, $afterSecondSave['b']);
        $this->assertDatabaseHas('asset', ['asset_ID' => 'ICT-1001', 'asset_m_grandtotal' => 400]);

        $this->get(route('asset.index', ['category' => 'maintenance']))
            ->assertOk()
            ->assertSee('<dt>Kos terdahulu</dt><dd>RM 0.00</dd>', false)
            ->assertDontSee('<dt>Kos terdahulu</dt><dd>RM 400.00</dd>', false);
        $this->assertDatabaseHas('maintenance', ['m_ID' => $maintenanceA, 'm_cost' => 400]);
        $this->assertDatabaseHas('maintenance', ['m_ID' => $maintenanceB, 'm_cost' => null]);
    }

    public function test_completed_complaint_previous_cost_stays_frozen_when_other_complaint_cost_changes(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createAsset();
        $complaintA = $this->createComplaint('ICT-1001', 'Aduan A');
        $complaintB = $this->createComplaint('ICT-1001', 'Aduan B');
        $maintenanceA = $this->createMaintenance($complaintA, 'ICT-1001', 'Dalam Proses Penyelenggaraan');
        $maintenanceB = $this->createMaintenance($complaintB, 'ICT-1001', 'Dalam Proses Penyelenggaraan');
        DB::table('maintenance')->where('m_ID', $maintenanceA)->update([
            'm_cost' => 300, 'estimated_m_cost' => 300, 'staff_review' => 'Siap',
        ]);
        DB::table('maintenance')->where('m_ID', $maintenanceB)->update([
            'm_cost' => 80, 'estimated_m_cost' => 80, 'staff_review' => 'Siap',
        ]);
        DB::table('asset')->where('asset_ID', 'ICT-1001')->update([
            'asset_status' => 'Dalam Penyelenggaraan', 'asset_m_grandtotal' => 380,
        ]);
        $this->withSession($this->managerSession());

        $this->post(route('asset.complaint.status.update', [
            'assetId' => 'ICT-1001', 'complaintId' => $complaintA,
        ]), ['m_status' => 'Selesai', 'm_date' => '2026-10-11'])->assertSessionHas('status_updated');

        $this->assertDatabaseHas('maintenance', ['m_ID' => $maintenanceA, 'm_status' => 'Selesai', 'previous_m_total' => 80]);

        DB::table('maintenance')->where('m_ID', $maintenanceB)->update(['m_cost' => 999]);

        $asset = $this->get(route('asset.index', [
            'open_asset' => 'ICT-1001',
            'complaint_id' => ['ICT-1001' => (string) $complaintA],
            'detail_complaint_id' => ['ICT-1001' => (string) $complaintB],
        ]))->assertOk()->viewData('assets')->first();

        $this->assertSame(80.0, (float) $asset->selected_previous_m_total, 'Kos terdahulu aduan selesai tidak boleh berubah.');
        $this->assertSame(300.0, (float) $asset->detail_selected_previous_m_total);
        $this->assertDatabaseHas('maintenance', ['m_ID' => $maintenanceA, 'previous_m_total' => 80]);
    }

    public function test_stale_license_edit_does_not_overwrite_a_renewal(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createCategorizedAsset('ICT-LICENSE', 'license');
        $licenseId = DB::table('license')->insertGetId([
            'license_name' => 'Aset ICT-LICENSE', 'license_status' => 'Aktif',
            'license_price' => 500, 'expiration_date' => '2026-12-31',
        ]);
        DB::table('asset_license')->insert([
            'asset_ID' => 'ICT-LICENSE', 'License_ID' => $licenseId, 'tarikh_pasang' => '2025-01-01',
        ]);
        $page = $this->withSession($this->managerSession())->get(route('asset.index', ['category' => 'license']));
        $this->withSession($this->managerSession())
            ->put(route('asset.update', ['assetId' => 'ICT-LICENSE']), [
                ...$this->assetOwnerInput(),
                'asset_version' => $page->viewData('assets')->first()->edit_version, 'complaint_filter' => 'all',
                'asset_name' => 'Aset ICT-LICENSE', 'asset_category' => 'license',
                'asset_cost' => 500, 'expiration_date' => '2026-12-31',
                'tarikh_pasang' => '2025-01-01', 'date_received' => '2025-01-20',
            ])->assertSessionHasNoErrors();
        $page = $this->withSession($this->managerSession())->get(route('asset.index', ['category' => 'license']));
        $version = $page->viewData('assets')->first()->edit_version;
        $this->withSession($this->managerSession())
            ->post(route('asset.license.renew', ['assetId' => 'ICT-LICENSE']), [
                'amount_paid' => 700, 'expiration_date' => '2028-12-31',
            ])->assertSessionHasNoErrors();

        $this->withSession($this->managerSession())
            ->put(route('asset.update', ['assetId' => 'ICT-LICENSE']), [
                ...$this->assetOwnerInput(),
                'asset_version' => $version, 'complaint_filter' => 'all',
                'asset_name' => 'Nama lama', 'asset_category' => 'license',
                'asset_cost' => 500, 'expiration_date' => '2026-12-31',
                'tarikh_pasang' => '2025-01-01', 'date_received' => '2025-01-20',
            ])->assertSessionHasErrors('asset_version');
        $this->assertDatabaseHas('license', ['License_ID' => $licenseId, 'expiration_date' => '2028-12-31']);
        $this->assertDatabaseCount('asset_license', 2);
    }

    public function test_manager_keeps_existing_staff_review_when_review_field_is_blank(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createAsset();
        $complaintId = $this->createComplaint('ICT-1001', 'Servis komputer');
        $maintenanceId = DB::table('maintenance')->insertGetId([
            'asset_ID' => 'ICT-1001',
            'c_ID' => $complaintId,
            'm_status' => 'Dalam Proses Penyelenggaraan',
            'staff_review' => 'Pemeriksaan dan pembaikan telah dibuat.',
            'staff_review_by' => 1,
        ]);

        $response = $this->withSession($this->managerSession())
            ->put(route('asset.update', ['assetId' => 'ICT-1001']), [
                'asset_name' => 'Komputer pejabat',
                'asset_type' => 'Desktop',
                'brand' => 'Acer',
                'asset_cost' => '3000.00',
                'asset_status' => 'Baik',
                'date_received' => '2025-01-20',
                'maintenance_record_id' => $maintenanceId,
                'staff_review' => '',
            ]);

        $response->assertRedirect(route('asset.index').'#asset-row-'.bin2hex('ICT-1001'));
        $this->assertDatabaseHas('maintenance', [
            'm_ID' => $maintenanceId,
            'staff_review' => 'Pemeriksaan dan pembaikan telah dibuat.',
            'staff_review_by' => 1,
        ]);
    }

    public function test_manager_cannot_save_staff_review_with_more_than_400_characters(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createAsset();
        $complaintId = $this->createComplaint('ICT-1001', 'Servis komputer');
        $maintenanceId = DB::table('maintenance')->insertGetId([
            'asset_ID' => 'ICT-1001',
            'c_ID' => $complaintId,
            'm_status' => 'Dalam Proses Penyelenggaraan',
        ]);

        $response = $this->withSession($this->managerSession())
            ->put(route('asset.update', ['assetId' => 'ICT-1001']), [
                'asset_name' => 'Perubahan tidak sepatutnya disimpan',
                'asset_type' => 'Desktop',
                'brand' => 'Acer',
                'asset_cost' => '3000.00',
                'asset_status' => 'Baik',
                'date_received' => '2025-01-20',
                'maintenance_record_id' => $maintenanceId,
                'staff_review' => str_repeat('a', 401),
            ]);

        $response->assertSessionHasErrors([
            'staff_review' => 'Gagal, pastikan ulasan tidak melebihi 400 aksara.',
        ]);
        $this->assertDatabaseHas('maintenance', [
            'm_ID' => $maintenanceId,
            'staff_review' => null,
            'staff_review_by' => null,
        ]);
        $this->assertDatabaseHas('asset', [
            'asset_ID' => 'ICT-1001',
            'asset_name' => 'Komputer pejabat',
        ]);
    }

    public function test_selected_complaint_displays_its_staff_review_but_all_complaints_hides_reviews(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createAsset();
        $complaintId = $this->createComplaint('ICT-1001', 'Servis komputer');
        DB::table('maintenance')->insert([
            'asset_ID' => 'ICT-1001',
            'c_ID' => $complaintId,
            'm_status' => 'Dalam Proses Penyelenggaraan',
            'staff_review' => 'Menukar kabel rangkaian.',
            'staff_review_by' => 1,
        ]);

        $selectedComplaintResponse = $this->withSession($this->managerSession())
            ->get(route('asset.index', [
                'complaint_id' => ['ICT-1001' => (string) $complaintId],
                'detail_complaint_id' => ['ICT-1001' => (string) $complaintId],
            ]));

        $selectedComplaintResponse->assertSee('Menukar kabel rangkaian.');
        $selectedComplaintResponse->assertSee('dicatat oleh:');
        $selectedComplaintResponse->assertSee('Staff 1');
        $this->assertSame(
            'Menukar kabel rangkaian.',
            $selectedComplaintResponse->viewData('assets')
                ->firstWhere('asset_ID', 'ICT-1001')->staff_review
        );

        $allComplaintsResponse = $this->withSession($this->managerSession())
            ->get(route('asset.index'));

        $allComplaintsResponse->assertDontSee('<th>Ulasan dan Syor Staf:</th>', false);
        $this->assertNull(
            $allComplaintsResponse->viewData('assets')
                ->firstWhere('asset_ID', 'ICT-1001')->staff_review
        );
    }

    #[TestWith([false])]
    #[TestWith([true])]
    public function test_filtered_asset_list_returns_to_a_valid_page_even_after_another_tab_navigates(bool $anotherTabNavigates): void
    {
        $this->createAssetTables();
        $this->createManager();
        for ($number = 1; $number <= 11; $number++) {
            $this->createAsset(sprintf('QA-%02d', $number));
        }

        $lastPageUrl = route('asset.index', ['q' => 'QA-', 'page' => 2, 'sort' => 'asc', 'status' => 'Baik']);
        $this->withSession($this->managerSession())
            ->put(route('asset.update', 'QA-11'), [
                'asset_name' => 'Komputer dikemas kini',
                'asset_type' => 'Desktop',
                'brand' => 'Dell',
                'asset_cost' => '3500.00',
                'asset_status' => 'Dalam Penyelenggaraan',
                'date_received' => '2026-10-01',
                'return_q' => 'QA-',
                'return_page' => 2,
                'return_sort' => 'asc',
                'return_status' => 'Baik',
            ])
            ->assertRedirect($lastPageUrl.'#asset-row-'.bin2hex('QA-11'));

        if ($anotherTabNavigates) {
            $this->get(route('staff.dashboard'))->assertOk();
        }

        $this->get($lastPageUrl, ['X-Portal-Live-Refresh' => '1'])->assertOk()
            ->assertSee('data-live-last-page="1"', false)
            ->assertDontSee('Papar  hingga', false);
        $firstPageUrl = route('asset.index', ['q' => 'QA-', 'sort' => 'asc', 'status' => 'Baik']);
        $this->get($lastPageUrl)->assertRedirect($firstPageUrl);
        $list = $this->get($firstPageUrl)->assertViewHas('statusFilter', 'Baik');
        if (! $anotherTabNavigates) {
            $list->assertSee('Maklumat aset berjaya dikemaskini.');
        }
        $this->assertSame(10, $list->viewData('assets')->count());
        $this->assertDatabaseHas('asset', ['asset_ID' => 'QA-11', 'asset_status' => 'Dalam Penyelenggaraan']);
    }

    public function test_asset_validation_feedback_survives_redirect_from_a_stale_filtered_page(): void
    {
        $this->createAssetTables();
        $this->createManager();
        for ($number = 1; $number <= 11; $number++) {
            $this->createAsset(sprintf('QA-%02d', $number));
        }
        DB::table('asset')->where('asset_ID', 'QA-01')->update(['asset_status' => 'Dalam Penyelenggaraan']);

        $lastPageUrl = route('asset.index', ['page' => 2, 'status' => 'Baik']);
        $this->withSession($this->managerSession())->put(route('asset.update', 'QA-11'), [
            'asset_name' => '',
            'asset_type' => 'Desktop',
            'brand' => 'Dell',
            'asset_cost' => '3500.00',
            'asset_status' => 'Baik',
            'date_received' => '2026-10-01',
            'return_page' => 2,
            'return_status' => 'Baik',
        ])->assertRedirect($lastPageUrl)->assertSessionHasErrors('asset_name');
        $this->withCookie(config('session.cookie'), session()->getId());

        $firstPageUrl = route('asset.index', ['status' => 'Baik']);
        $this->get($lastPageUrl)->assertRedirect($firstPageUrl)
            ->assertSessionHasErrors('asset_name')
            ->assertSessionHasInput('brand', 'Dell');
        $this->get($firstPageUrl)->assertViewHas('statusFilter', 'Baik')
            ->assertViewHas('editAssetId', 'QA-11')
            ->assertViewHas('errors', static fn ($errors): bool => $errors->has('asset_name'));
        $this->assertDatabaseHas('asset', ['asset_ID' => 'QA-11', 'brand' => 'Acer']);
    }

    public function test_manager_can_update_asset_without_complaint_or_maintenance_selection(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createAsset();

        $response = $this->withSession($this->managerSession())
            ->put(route('asset.update', ['assetId' => 'ICT-1001']), [
                'asset_name' => 'Komputer dikemaskini',
                'asset_type' => 'Desktop',
                'brand' => 'Dell',
                'asset_cost' => '3500.00',
                'asset_status' => 'Dalam Penyelenggaraan',
                'date_received' => '2026-10-01',
            ]);

        $response->assertRedirect(
            route('asset.index').'#asset-row-'.bin2hex('ICT-1001')
        );
        $this->assertDatabaseHas('asset', [
            'asset_ID' => 'ICT-1001',
            'asset_name' => 'Komputer dikemaskini',
            'asset_status' => 'Dalam Penyelenggaraan',
        ]);
        $this->assertDatabaseCount('maintenance', 0);
    }

    #[TestWith(['Hardware_Accessories'])]
    #[TestWith(['network'])]
    #[TestWith(['server'])]
    public function test_general_update_preserves_status_and_complaints_when_displayed_status_differs(string $category): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createCategorizedAsset('GENERAL-1', $category);
        $storedAssetStatus = $category === 'network' ? 'Baik' : 'Bermasalah';
        DB::table('asset')->where('asset_ID', 'GENERAL-1')->update(['asset_status' => $storedAssetStatus]);
        if ($category === 'network') {
            DB::table('network')->insert([
                'asset_ID' => 'GENERAL-1',
                'hardware_type' => 'Switch',
                'hardware_status' => 'Bermasalah',
            ]);
        }
        $complaint = $this->createComplaint('GENERAL-1', 'Aduan dalam proses');
        $maintenance = $this->createMaintenance($complaint, 'GENERAL-1', 'Dalam Proses Penyelenggaraan');
        $maintenanceBefore = DB::table('maintenance')->where('m_ID', $maintenance)->first();

        $payload = [
            ...$this->assetOwnerInput(),
            'asset_name' => 'Nama dikemaskini',
            'asset_category' => $category,
            'asset_type' => 'Desktop',
            'asset_cost' => '1000.00',
            'date_received' => '2025-01-20',
            'preserve_asset_status' => '1',
            ...match ($category) {
                'network' => ['hardware_type' => 'Switch', 'hardware_status' => 'Dalam Penyelenggaraan'],
                'server' => ['asset_status' => 'Dalam Penyelenggaraan', 'server_OS' => 'Linux', 'server_performance' => 'Baik'],
                default => ['asset_status' => 'Dalam Penyelenggaraan'],
            },
        ];

        $response = $this->withSession($this->managerSession())
            ->put(route('asset.update', ['assetId' => 'GENERAL-1']), $payload);

        $response->assertSessionHasNoErrors();
        $response->assertSessionHas('success', 'Maklumat aset berjaya dikemaskini.');
        $this->assertDatabaseHas('asset', [
            'asset_ID' => 'GENERAL-1',
            'asset_name' => 'Nama dikemaskini',
            'asset_status' => $storedAssetStatus,
        ]);
        if ($category === 'network') {
            $this->assertDatabaseHas('network', ['asset_ID' => 'GENERAL-1', 'hardware_status' => 'Bermasalah']);
        }
        $this->assertEquals($maintenanceBefore, DB::table('maintenance')->where('m_ID', $maintenance)->first());
        $this->assertDatabaseCount('maintenance_status_history', 0);
    }

    public function test_preserving_asset_status_cannot_be_combined_with_complaint_changes(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createAsset();
        $complaint = $this->createComplaint('ICT-1001', 'Aduan dalam proses');
        $maintenance = $this->createMaintenance($complaint, 'ICT-1001', 'Dalam Proses Penyelenggaraan');

        $response = $this->withSession($this->managerSession())
            ->from(route('asset.index'))
            ->put(route('asset.update', ['assetId' => 'ICT-1001']), [
                'asset_name' => 'Tidak disimpan',
                'asset_type' => 'Desktop',
                'asset_cost' => '3000.00',
                'asset_status' => 'Selesai',
                'preserve_asset_status' => '1',
                'maintenance_record_id' => $maintenance,
                'maintenance_status' => 'Selesai',
                'm_date' => '2026-11-10',
                'm_cost' => '100.00',
                'estimated_m_cost' => '100.00',
                'staff_review' => 'Ujian selepas penyelenggaraan.',
                'date_received' => '2025-01-20',
            ]);

        $response->assertSessionHasErrors('maintenance_record_id');
        $this->assertDatabaseHas('asset', ['asset_ID' => 'ICT-1001', 'asset_name' => 'Komputer pejabat']);
        $this->assertDatabaseHas('maintenance', ['m_ID' => $maintenance, 'm_status' => 'Dalam Proses Penyelenggaraan']);
        $this->assertDatabaseCount('maintenance_status_history', 0);
    }

    public function test_manager_can_dispose_asset_without_complaint_or_maintenance_selection(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createAsset();

        $response = $this->withSession($this->managerSession())
            ->put(route('asset.update', ['assetId' => 'ICT-1001']), [
                'asset_name' => 'Komputer pejabat',
                'asset_type' => 'Desktop',
                'brand' => 'Dell',
                'asset_cost' => '3500.00',
                'asset_status' => 'Dilupuskan',
                'date_received' => '2026-10-01',
                'disposal_reason' => 'Peralatan rosak dan tidak dapat dibaiki.',
            ]);

        $response->assertRedirect(
            route('asset.index').'#asset-row-'.bin2hex('ICT-1001')
        );
        $this->assertDatabaseHas('asset', [
            'asset_ID' => 'ICT-1001',
            'asset_status' => 'Dilupuskan',
        ]);
        $this->assertDatabaseCount('maintenance', 0);
    }

    #[TestWith(['Hardware_Accessories'])]
    #[TestWith(['network'])]
    #[TestWith(['server'])]
    public function test_general_edit_cannot_reactivate_a_disposed_asset(string $category): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createCategorizedAsset('DISPOSAL-1', $category);

        $payload = [
            ...$this->assetOwnerInput(),
            'asset_name' => 'Aset DISPOSAL-1',
            'asset_category' => $category,
            'asset_type' => 'Desktop',
            'asset_cost' => '1000.00',
            'disposal_reason' => 'Alat ganti tidak lagi tersedia.',
            'date_received' => '2025-01-20',
            ...match ($category) {
                'network' => ['hardware_type' => 'Switch', 'hardware_status' => 'Dilupuskan'],
                'server' => ['asset_status' => 'Dilupuskan', 'server_OS' => 'Linux', 'server_performance' => 'Baik'],
                default => ['asset_status' => 'Dilupuskan'],
            },
        ];
        $statusField = $category === 'network' ? 'hardware_status' : 'asset_status';
        $updateUrl = route('asset.update', ['assetId' => 'DISPOSAL-1']);

        $this->withSession($this->managerSession())
            ->put($updateUrl, [...$payload, 'disposal_reason' => '   '])
            ->assertSessionHasErrors(['disposal_reason' => 'Masukkan sebab aset dilupuskan.']);
        $this->assertDatabaseCount('asset_disposals', 0);
        $this->assertDatabaseHas('asset', ['asset_ID' => 'DISPOSAL-1', 'asset_status' => 'Baik']);

        $this->withSession($this->managerSession())->put($updateUrl, $payload)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('asset_disposals', [
            'asset_ID' => 'DISPOSAL-1',
            'reason' => 'Alat ganti tidak lagi tersedia.',
            'disposed_by' => 1,
        ]);
        $page = $this->get(route('asset.index', ['category' => $category, 'open_asset' => 'DISPOSAL-1']));
        $page->assertOk();
        $page->assertSeeInOrder(['Maklumat penyelenggaraan', 'Maklumat Pelupusan']);
        $page->assertSee('Alat ganti tidak lagi tersedia.');
        $page->assertSeeInOrder([
            '>Kemaskini</button>',
            'data-sweet-alert-delete',
            '<button type="submit" class="urus-btn staff-delete" data-asset-submit>Padam</button>',
        ], false);
        $this->post(route('asset.destroy'), ['aksi' => 'padam_aset', 'asset_ID' => 'DISPOSAL-1'])
            ->assertSessionHasErrors(['asset' => 'Aset tidak boleh dipadam kerana mempunyai rekod pelupusan.'])
            ->assertSessionHas('asset_delete_error_title', 'Kemaskini gagal');

        $this->from(route('asset.index'))
            ->put($updateUrl, [...$payload, $statusField => 'Baik'])
            ->assertSessionHasErrors([$statusField => 'Maklumat aset yang telah dilupuskan tidak lagi boleh ditukar.']);

        $this->put($updateUrl, [...$payload, 'asset_name' => 'Aset arkib', 'preserve_asset_status' => '1'])
            ->assertSessionDoesntHaveErrors();

        $this->assertDatabaseHas('asset', [
            'asset_ID' => 'DISPOSAL-1',
            'asset_name' => 'Aset arkib',
            'asset_status' => 'Dilupuskan',
        ]);
        if ($category === 'network') {
            $this->assertDatabaseHas('network', ['asset_ID' => 'DISPOSAL-1', 'hardware_status' => 'Dilupuskan']);
        } elseif ($category === 'server') {
            $this->assertDatabaseHas('servers', ['asset_ID' => 'DISPOSAL-1', 'server_status' => 'Dilupuskan']);
        }
    }

    #[TestWith(['Hardware_Accessories'])]
    #[TestWith(['network'])]
    #[TestWith(['server'])]
    public function test_dedicated_disposal_form_and_details_respect_the_asset_and_complaint_status(string $category): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createCategorizedAsset('DISPOSAL-1', $category);
        if ($category === 'network') {
            DB::table('network')->insert(['asset_ID' => 'DISPOSAL-1', 'hardware_status' => 'Baik']);
        } elseif ($category === 'server') {
            DB::table('servers')->insert(['asset_ID' => 'DISPOSAL-1', 'server_status' => 'Baik']);
        }
        $complaint = $this->createComplaint('DISPOSAL-1', 'Aduan terdahulu');
        $maintenance = $this->createMaintenance($complaint, 'DISPOSAL-1');

        $assetPage = ['category' => $category, 'open_asset' => 'DISPOSAL-1'];
        $disposalPage = ['assetId' => 'DISPOSAL-1'];
        $formUrl = route('asset.disposal.create', $disposalPage);
        $saveUrl = route('asset.disposal.store', $disposalPage);
        $modalUrl = route('asset.index', ['open_disposal' => 'DISPOSAL-1']);
        $dialogHeaders = ['X-Asset-Dialog' => 'disposal'];

        $activePage = $this->withSession($this->managerSession())->get(route('asset.index', $assetPage));
        $activePage->assertOk()->assertDontSee('data-asset-detail-panel="disposal"', false);
        $activePage->assertDontSee('Lihat sebab pelupusan disekat');
        $this->assertMatchesRegularExpression('/data-asset-detail-tab="disposal"\s+disabled\b/', $activePage->getContent());

        $this->get($formUrl)->assertRedirect($modalUrl);
        $this->get($formUrl, $dialogHeaders)->assertConflict()
            ->assertJsonPath('code', 'open_complaints');
        $this->post($saveUrl, ['disposal_reason' => 'Tidak dapat dibaiki.'])
            ->assertRedirect($modalUrl)
            ->assertSessionHasErrors(['disposal_reason' => 'Aset tidak boleh dilupuskan selagi semua aduan belum selesai.']);
        $blockedPage = $this->followingRedirects()->get($modalUrl);
        $blockedPage->assertOk()
            ->assertSee('id="assetDisposalErrorFallback"', false)
            ->assertDontSee('id="assetDisposalDialog"', false);
        $this->assertDatabaseCount('asset_disposals', 0);

        DB::table('maintenance')->where('m_ID', $maintenance)->update(['m_status' => 'Selesai']);

        $this->get($formUrl, $dialogHeaders)->assertOk()
            ->assertSee('<dialog id="assetDisposalDialog" class="staff-dialog asset-edit-dialog"', false)
            ->assertDontSee('<html', false)
            ->assertSee('Sebab pelupusan');
        $this->assertDatabaseHas('asset', ['asset_ID' => 'DISPOSAL-1', 'asset_status' => 'Baik']);
        $this->post($saveUrl)->assertRedirect($modalUrl)->assertSessionHasErrors('disposal_reason');

        $this->followingRedirects()->post($saveUrl, ['disposal_reason' => 'Tidak dapat dibaiki.'])
            ->assertOk()
            ->assertSee('data-selected-page="disposal"', false)
            ->assertSee('Tidak dapat dibaiki.');
        $this->assertDatabaseHas('asset', ['asset_ID' => 'DISPOSAL-1', 'asset_status' => 'Dilupuskan']);
        $this->assertDatabaseHas('asset_disposals', ['asset_ID' => 'DISPOSAL-1', 'reason' => 'Tidak dapat dibaiki.', 'disposed_by' => 1]);
        if ($category === 'network') {
            $this->assertDatabaseHas('network', ['asset_ID' => 'DISPOSAL-1', 'hardware_status' => 'Dilupuskan']);
        } elseif ($category === 'server') {
            $this->assertDatabaseHas('servers', ['asset_ID' => 'DISPOSAL-1', 'server_status' => 'Dilupuskan']);
        }
        $this->post($saveUrl, ['disposal_reason' => 'Sebab lain.'])->assertStatus(409);
        $this->assertDatabaseCount('asset_disposals', 1);

        $selectedComplaintPage = $this->get(route('asset.index', [...$assetPage, 'detail_complaint_id' => ['DISPOSAL-1' => $complaint], 'detail_tab' => 'disposal']));
        $selectedComplaintPage
            ->assertOk()
            ->assertDontSee('data-asset-detail-panel="disposal"', false)
            ->assertDontSee('Tidak dapat dibaiki.');
        $this->assertMatchesRegularExpression('/data-asset-detail-tab="disposal"\s+disabled\b/', $selectedComplaintPage->getContent());
    }

    // Pelupusan aset tidak mengubah aduan yang selesai atau sejarah penyelenggaraannya.
    #[TestWith(['Hardware_Accessories'])]
    #[TestWith(['network'])]
    #[TestWith(['server'])]
    public function test_manager_can_dispose_asset_when_all_latest_complaints_are_completed(string $category): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createCategorizedAsset('DISPOSAL-1', $category);
        $firstComplaint = $this->createComplaint('DISPOSAL-1', 'Aduan pertama');
        $this->createMaintenance($firstComplaint, 'DISPOSAL-1', 'Baru');
        $firstCompleted = $this->createMaintenance($firstComplaint, 'DISPOSAL-1', 'Selesai');
        $secondComplaint = $this->createComplaint('DISPOSAL-1', 'Aduan kedua');
        $this->createMaintenance($secondComplaint, 'DISPOSAL-1', 'Selesai');
        DB::table('maintenance_status_history')->insert([
            'maintenance_id' => $firstCompleted,
            'status_from' => 'Dalam Proses Penyelenggaraan',
            'status_to' => 'Selesai',
            'changed_at' => '2026-10-01 10:00:00',
        ]);
        $complaintsBefore = DB::table('complaint')->orderBy('c_ID')->get()->toArray();
        $maintenanceBefore = DB::table('maintenance')->orderBy('m_ID')->get()->toArray();
        $historyBefore = DB::table('maintenance_status_history')->orderBy('id')->get()->toArray();

        $payload = [
            ...$this->assetOwnerInput(),
            'asset_name' => 'Aset DISPOSAL-1',
            'asset_category' => $category,
            'asset_type' => 'Desktop',
            'asset_cost' => '1000.00',
            'date_received' => '2025-01-20',
            'disposal_reason' => 'Kos pembaikan melebihi nilai aset.',
            ...match ($category) {
                'network' => ['hardware_type' => 'Switch', 'hardware_status' => 'Dilupuskan'],
                'server' => ['asset_status' => 'Dilupuskan', 'server_OS' => 'Linux', 'server_performance' => 'Baik'],
                default => ['asset_status' => 'Dilupuskan'],
            },
        ];

        $response = $this->withSession($this->managerSession())
            ->put(route('asset.update', ['assetId' => 'DISPOSAL-1']), $payload);

        $response->assertSessionHasNoErrors();
        $response->assertSessionHas('success', 'Maklumat aset berjaya dikemaskini.');
        $this->assertDatabaseHas('asset', ['asset_ID' => 'DISPOSAL-1', 'asset_status' => 'Dilupuskan']);
        if ($category === 'network') {
            $this->assertDatabaseHas('network', ['asset_ID' => 'DISPOSAL-1', 'hardware_status' => 'Dilupuskan']);
        } elseif ($category === 'server') {
            $this->assertDatabaseHas('servers', ['asset_ID' => 'DISPOSAL-1', 'server_status' => 'Dilupuskan']);
        }
        $this->assertEquals($complaintsBefore, DB::table('complaint')->orderBy('c_ID')->get()->toArray());
        $this->assertEquals($maintenanceBefore, DB::table('maintenance')->orderBy('m_ID')->get()->toArray());
        $this->assertEquals($historyBefore, DB::table('maintenance_status_history')->orderBy('id')->get()->toArray());
    }

    // Status terkini setiap aduan mesti selesai, termasuk aduan tanpa rekod.
    #[TestWith(['open', 'Hardware_Accessories'])]
    #[TestWith(['missing', 'Hardware_Accessories'])]
    #[TestWith(['latest_open', 'Hardware_Accessories'])]
    #[TestWith(['open', 'network'])]
    public function test_manager_cannot_dispose_asset_with_incomplete_complaints(string $scenario, string $category): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createAsset();
        if ($category === 'network') {
            DB::table('asset')->where('asset_ID', 'ICT-1001')->update(['asset_category' => 'network']);
            DB::table('network')->insert([
                'asset_ID' => 'ICT-1001',
                'hardware_type' => 'Switch',
                'hardware_status' => 'Baik',
            ]);
        }
        $completed = $this->createComplaint('ICT-1001', 'Aduan selesai');
        $this->createMaintenance($completed, 'ICT-1001', 'Selesai');
        $other = $this->createComplaint('ICT-1001', 'Aduan kedua');
        if ($scenario === 'open') {
            $this->createMaintenance($other, 'ICT-1001', 'Baru');
        } elseif ($scenario === 'latest_open') {
            $this->createMaintenance($other, 'ICT-1001', 'Selesai');
            $this->createMaintenance($other, 'ICT-1001', 'Dalam Proses Gantian');
        }
        $maintenanceBefore = DB::table('maintenance')->orderBy('m_ID')->get()->toArray();

        $this->withSession($this->managerSession())
            ->get(route('asset.disposal.create', 'ICT-1001'), ['X-Asset-Dialog' => 'disposal'])
            ->assertConflict()
            ->assertJson([
                'code' => 'open_complaints',
                'message' => 'Aset tidak boleh dilupuskan selagi semua aduan belum selesai.',
            ]);

        $this->get(route('asset.index', ['open_disposal' => 'ICT-1001']))
            ->assertRedirect(route('asset.index', ['category' => $category]))
            ->assertSessionHas('asset_disposal_error', 'Aset tidak boleh dilupuskan selagi semua aduan belum selesai.');

        $response = $this->withSession($this->managerSession())
            ->from(route('asset.index'))
            ->put(route('asset.update', ['assetId' => 'ICT-1001']), [
                'asset_name' => 'Tidak disimpan',
                'asset_type' => 'Desktop',
                'asset_cost' => '3000.00',
                'date_received' => '2025-01-20',
                ...($category === 'network'
                    ? ['asset_category' => 'network', 'hardware_type' => 'Switch', 'hardware_status' => 'Dilupuskan']
                    : ['asset_status' => 'Dilupuskan']),
            ]);

        $response->assertSessionHasErrors([
            ($category === 'network' ? 'hardware_status' : 'asset_status') => 'Aset tidak boleh dilupuskan selagi semua aduan belum selesai.',
        ]);
        $this->assertDatabaseHas('asset', [
            'asset_ID' => 'ICT-1001',
            'asset_name' => 'Komputer pejabat',
            'asset_status' => 'Baik',
        ]);
        $this->assertEquals($maintenanceBefore, DB::table('maintenance')->orderBy('m_ID')->get()->toArray());
        $this->assertDatabaseCount('maintenance_status_history', 0);
        if ($category === 'network') {
            $this->assertDatabaseHas('network', ['asset_ID' => 'ICT-1001', 'hardware_status' => 'Baik']);
        }
    }

    public function test_disposal_cannot_be_combined_with_complaint_updates(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createAsset();
        $complaint = $this->createComplaint('ICT-1001', 'Aduan selesai');
        $maintenance = $this->createMaintenance($complaint, 'ICT-1001', 'Selesai');

        $response = $this->withSession($this->managerSession())
            ->from(route('asset.index'))
            ->put(route('asset.update', ['assetId' => 'ICT-1001']), [
                'asset_name' => 'Komputer pejabat',
                'asset_type' => 'Desktop',
                'asset_cost' => '3000.00',
                'asset_status' => 'Dilupuskan',
                'maintenance_record_id' => $maintenance,
                'staff_review' => 'Tidak patut disimpan',
                'date_received' => '2025-01-20',
            ]);

        $response->assertSessionHasErrors([
            'maintenance_record_id' => 'Pelupusan aset tidak boleh digabungkan dengan kemaskini aduan.',
        ]);
        $this->assertDatabaseHas('asset', ['asset_ID' => 'ICT-1001', 'asset_status' => 'Baik']);
        $this->assertDatabaseHas('maintenance', [
            'm_ID' => $maintenance,
            'm_status' => 'Selesai',
            'staff_review' => null,
        ]);
        $this->assertDatabaseCount('maintenance_status_history', 0);
    }

    public function test_disposal_error_is_visible_in_the_general_asset_status_field(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createAsset();
        $complaint = $this->createComplaint('ICT-1001', 'Aduan belum selesai');
        $this->createMaintenance($complaint, 'ICT-1001');

        $response = $this->followingRedirects()
            ->withSession($this->managerSession())
            ->from(route('asset.index'))
            ->put(route('asset.update', ['assetId' => 'ICT-1001']), [
                'asset_name' => 'Komputer pejabat',
                'asset_type' => 'Desktop',
                'asset_cost' => '3000.00',
                'asset_status' => 'Dilupuskan',
                'date_received' => '2025-01-20',
            ]);

        $response->assertSeeInOrder([
            'id="editAssetStandardStatusField"',
            '<span class="asset-error">Aset tidak boleh dilupuskan selagi semua aduan belum selesai.</span>',
            'id="editNetworkStatusField"',
        ], false);
    }

    // Aduan yang tiba selepas semakan awal mesti disemak semula selepas kunci aset.
    public function test_disposal_rechecks_complaints_after_the_initial_validation(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createAsset();
        $complaintAdded = false;
        DB::listen(function (QueryExecuted $query) use (&$complaintAdded): void {
            if ($complaintAdded || ! str_contains($query->sql, 'LOWER(TRIM(asset_type))')) {
                return;
            }

            $complaintAdded = true;
            $complaint = $this->createComplaint('ICT-1001', 'Aduan baharu');
            $this->createMaintenance($complaint, 'ICT-1001', 'Baru');
        });

        $response = $this->withSession($this->managerSession())
            ->from(route('asset.index'))
            ->put(route('asset.update', ['assetId' => 'ICT-1001']), [
                'asset_name' => 'Komputer pejabat',
                'asset_type' => 'Desktop',
                'asset_cost' => '3000.00',
                'asset_status' => 'Dilupuskan',
                'date_received' => '2025-01-20',
            ]);

        $this->assertTrue($complaintAdded);
        $response->assertSessionHasErrors([
            'asset_status' => 'Aset tidak boleh dilupuskan selagi semua aduan belum selesai.',
        ]);
        $this->assertDatabaseHas('asset', ['asset_ID' => 'ICT-1001', 'asset_status' => 'Baik']);
    }

    public function test_manager_can_create_main_and_specialized_category_assets(): void
    {
        $this->createAssetTables();
        $this->createManager();

        $mainAssetResponse = $this->withSession($this->managerSession())->post(
            route('asset.store'),
            [
                ...$this->assetOwnerInput(),
                'asset_ID' => 'ICT-2001',
                'asset_name' => 'Projektor mesyuarat',
                'asset_category' => 'Hardware_Accessories',
                'asset_type' => 'Projektor',
                'brand' => 'Epson',
                'asset_cost' => '2500.00',
                'asset_status' => 'Baik',
                'date_received' => '2026-10-01',
            ]
        );

        $mainAssetResponse->assertRedirect(
            route('asset.index', [
                'category' => 'Hardware_Accessories',
                'q' => 'ICT-2001',
            ]).'#asset-row-'.bin2hex('ICT-2001')
        );
        $this->assertDatabaseHas('asset', [
            'asset_ID' => 'ICT-2001',
            'asset_category' => 'Hardware_Accessories',
            'asset_type' => 'Projektor',
            'asset_owner' => 'Pemilik Ujian',
            'asset_sub_unit' => 'Unit Ujian',
        ]);
        $this->assertDatabaseCount('maintenance', 0);
        $this->assertDatabaseHas('asset', [
            'asset_ID' => 'ICT-2001',
            'asset_m_grandtotal' => 0,
        ]);
        $serverAssetResponse = $this->withSession($this->managerSession())->post(
            route('asset.store'),
            [
                ...$this->assetOwnerInput(),
                'asset_ID' => 'ICT-2002',
                'asset_name' => 'Pelayan aplikasi',
                'asset_category' => 'server',
                'brand' => 'Dell',
                'asset_cost' => '8000.00',
                'asset_status' => 'Baik',
                'date_received' => '2026-10-01',
                'server_OS' => 'Ubuntu Server',
                'server_performance' => 'Baik',
            ]
        );

        $serverAssetResponse->assertRedirect(
            route('asset.index', [
                'category' => 'server',
                'q' => 'ICT-2002',
            ]).'#asset-row-'.bin2hex('ICT-2002')
        );
        $this->assertDatabaseHas('asset', [
            'asset_ID' => 'ICT-2002',
            'asset_category' => 'server',
            'asset_type' => 'Pelayan',
        ]);
        $this->assertDatabaseHas('servers', [
            'asset_ID' => 'ICT-2002',
            'server_OS' => 'Ubuntu Server',
            'server_performance' => 'Baik',
        ]);
    }

    public function test_main_asset_requires_a_brand_but_network_asset_does_not(): void
    {
        $this->createAssetTables();
        $this->createManager();

        $mainResponse = $this->withSession($this->managerSession())
            ->from(route('asset.index'))
            ->post(route('asset.store'), [
                ...$this->assetOwnerInput(),
                'asset_ID' => 'ICT-2101',
                'asset_name' => 'Komputer tanpa jenama',
                'asset_category' => 'Hardware_Accessories',
                'asset_type' => 'Desktop',
                'asset_cost' => '2500.00',
                'asset_status' => 'Baik',
                'date_received' => '2026-10-01',
            ]);

        $mainResponse->assertRedirect(route('asset.index'));
        $mainResponse->assertSessionHasErrors('brand');
        $this->assertDatabaseMissing('asset', ['asset_ID' => 'ICT-2101']);

        $networkResponse = $this->withSession($this->managerSession())
            ->post(route('asset.store'), [
                ...$this->assetOwnerInput(),
                'asset_ID' => 'ICT-2102',
                'asset_name' => 'Switch tanpa jenama',
                'asset_category' => 'network',
                'hardware_type' => 'Switch',
                'hardware_status' => 'Baik',
                'asset_cost' => '1200.00',
                'date_received' => '2026-10-01',
            ]);

        $networkResponse->assertSessionHasNoErrors();
        $this->assertDatabaseHas('asset', ['asset_ID' => 'ICT-2102', 'asset_category' => 'network']);
    }

    public function test_manager_cannot_register_an_asset_without_owner_and_sub_unit(): void
    {
        $this->createAssetTables();
        $this->createManager();

        $response = $this->withSession($this->managerSession())
            ->from(route('asset.index'))
            ->post(route('asset.store'), [
                'asset_ID' => 'ICT-2008',
                'asset_name' => 'Komputer tanpa penjaga',
                'asset_category' => 'Hardware_Accessories',
                'asset_type' => 'Desktop',
                'asset_cost' => '2500.00',
                'asset_status' => 'Baik',
                'date_received' => '2026-10-01',
            ]);

        $response->assertRedirect(route('asset.index'));
        $response->assertSessionHasErrors(['asset_owner', 'asset_sub_unit']);
        $this->assertDatabaseMissing('asset', ['asset_ID' => 'ICT-2008']);
    }

    public function test_manager_cannot_update_an_asset_without_owner_and_sub_unit(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createAsset();
        DB::table('asset')
            ->where('asset_ID', 'ICT-1001')
            ->update([
                'asset_owner' => null,
                'asset_sub_unit' => null,
            ]);

        $response = $this->withSession($this->managerSession())
            ->from(route('asset.index'))
            ->put(route('asset.update', ['assetId' => 'ICT-1001']), [
                'asset_name' => 'Nama tidak patut disimpan',
                'asset_type' => 'Desktop',
                'brand' => 'Acer',
                'asset_cost' => '3000.00',
                'asset_status' => 'Baik',
                'date_received' => '2025-01-20',
            ]);

        $response->assertRedirect(route('asset.index'));
        $response->assertSessionHasErrors(['asset_owner', 'asset_sub_unit']);
        $this->assertDatabaseHas('asset', [
            'asset_ID' => 'ICT-1001',
            'asset_name' => 'Komputer pejabat',
            'asset_owner' => null,
            'asset_sub_unit' => null,
        ]);
    }

    public function test_asset_registration_rejects_maintenance_without_a_complaint(): void
    {
        $this->createAssetTables();
        $this->createManager();

        $response = $this->withSession($this->managerSession())
            ->from(route('asset.index'))
            ->post(route('asset.store'), [
                ...$this->assetOwnerInput(),
                'asset_ID' => 'ICT-2004',
                'asset_name' => 'Komputer ujian',
                'asset_category' => 'Hardware_Accessories',
                'asset_type' => 'Desktop',
                'asset_cost' => '2500.00',
                'asset_status' => 'Baik',
                'date_received' => '2026-10-01',
                'm_date' => '2026-09-01',
                'm_cost' => '120.00',
            ]);

        $response->assertRedirect(route('asset.index'));
        $response->assertSessionHasErrors([
            'm_date' => 'Penyelenggaraan perlu direkod melalui kod aduan.',
            'm_cost' => 'Penyelenggaraan perlu direkod melalui kod aduan.',
        ]);
        $this->assertDatabaseMissing('asset', ['asset_ID' => 'ICT-2004']);
        $this->assertDatabaseCount('maintenance', 0);
    }

    public function test_manager_can_set_network_hardware_status_when_creating_and_updating_network_asset(): void
    {
        $this->createAssetTables();
        $this->createManager();

        $createResponse = $this->withSession($this->managerSession())->post(
            route('asset.store'),
            [
                ...$this->assetOwnerInput(),
                'asset_ID' => 'ICT-2003',
                'asset_name' => 'Switch pejabat',
                'asset_category' => 'network',
                'hardware_type' => 'Peranti pemancar optik',
                'hardware_status' => 'Dalam Penyelenggaraan',
                'asset_cost' => '1200.00',
                'date_received' => '2026-10-01',
            ]
        );

        $createResponse->assertRedirect(
            route('asset.index', [
                'category' => 'network',
                'q' => 'ICT-2003',
            ]).'#asset-row-'.bin2hex('ICT-2003')
        );
        $this->assertDatabaseHas('network', [
            'asset_ID' => 'ICT-2003',
            'hardware_type' => 'Peranti pemancar optik',
            'hardware_status' => 'Dalam Penyelenggaraan',
        ]);
        $this->assertDatabaseHas('asset', [
            'asset_ID' => 'ICT-2003',
            'asset_status' => 'Dalam Penyelenggaraan',
        ]);

        $updateResponse = $this->withSession($this->managerSession())->put(
            route('asset.update', ['assetId' => 'ICT-2003']),
            [
                'asset_name' => 'Switch pejabat utama',
                'asset_category' => 'network',
                'hardware_type' => 'Router Wi-Fi 7',
                'hardware_status' => 'Dalam Penyelenggaraan',
                'ip_address' => '192.168.1.21',
                'asset_cost' => '1200.00',
                'date_received' => '2026-10-01',
            ]
        );

        $updateResponse->assertRedirect(
            route('asset.index', ['category' => 'network']).'#asset-row-'.bin2hex('ICT-2003')
        );
        $updateResponse->assertSessionHas('success', 'Maklumat aset berjaya dikemaskini.');
        $this->assertDatabaseHas('network', [
            'asset_ID' => 'ICT-2003',
            'ip_address' => '192.168.1.21',
            'hardware_type' => 'Router Wi-Fi 7',
            'hardware_status' => 'Dalam Penyelenggaraan',
        ]);
        $this->assertDatabaseHas('asset', [
            'asset_ID' => 'ICT-2003',
            'asset_status' => 'Dalam Penyelenggaraan',
        ]);
    }

    public function test_manager_can_create_and_update_network_assets_with_all_supported_statuses(): void
    {
        $this->createAssetTables();
        $this->createManager();

        $initialStatuses = [
            'Baik',
            'Dalam Penyelenggaraan',
        ];
        $updateStatuses = [
            'Dalam Penyelenggaraan',
            'Dalam Gantian',
            'Selesai',
        ];

        foreach ($updateStatuses as $index => $updatedStatus) {
            $assetId = 'ICT-NET-'.($index + 1);
            $initialStatus = $initialStatuses[$index % count($initialStatuses)];

            $createResponse = $this->withSession($this->managerSession())->post(
                route('asset.store'),
                [
                    ...$this->assetOwnerInput(),
                    'asset_ID' => $assetId,
                    'asset_name' => 'Peranti rangkaian '.$index,
                    'asset_category' => 'network',
                    'hardware_type' => 'Switch',
                    'hardware_status' => $initialStatus,
                    'asset_cost' => '1200.00',
                    'date_received' => '2026-10-01',
                ]
            );

            $createResponse->assertRedirect(
                route('asset.index', [
                    'category' => 'network',
                    'q' => $assetId,
                ]).'#asset-row-'.bin2hex($assetId)
            );
            $this->assertDatabaseHas('network', [
                'asset_ID' => $assetId,
                'hardware_status' => $initialStatus,
            ]);
            $this->assertDatabaseHas('asset', [
                'asset_ID' => $assetId,
                'asset_status' => $initialStatus,
            ]);

            $complaintId = $this->createComplaint($assetId, 'Aduan rangkaian '.$index);
            $initialMaintenanceStatus = in_array($updatedStatus, ['Dalam Gantian', 'Selesai'], true)
                ? 'Dalam Proses Penyelenggaraan'
                : 'Baru';
            $maintenanceId = $this->createMaintenance(
                $complaintId,
                $assetId,
                $initialMaintenanceStatus
            );
            $updateData = [
                'asset_name' => 'Peranti rangkaian '.$index,
                'asset_category' => 'network',
                'hardware_type' => 'Switch',
                'hardware_status' => $updatedStatus,
                'maintenance_record_id' => $maintenanceId,
                'asset_cost' => '1200.00',
                'date_received' => '2026-10-01',
            ];

            if (in_array($updatedStatus, ['Dalam Penyelenggaraan', 'Selesai'], true)) {
                $updateData['m_date'] = '2026-10-24';
                $updateData['m_cost'] = '100.00';
                $updateData['estimated_m_cost'] = '200.00';
            }

            if ($updatedStatus === 'Selesai') {
                $updateData['staff_review'] = 'Penyelenggaraan selesai dan diuji.';
            }

            $updateResponse = $this->withSession($this->managerSession())->put(
                route('asset.update', ['assetId' => $assetId]),
                $updateData
            );

            $updateResponse->assertRedirect(
                route('asset.index', ['category' => 'network']).'#asset-row-'.bin2hex($assetId)
            );
            $expectedNetworkStatus = $updatedStatus === 'Selesai'
                ? 'Baik'
                : $updatedStatus;
            $this->assertDatabaseHas('network', [
                'asset_ID' => $assetId,
                'hardware_status' => $expectedNetworkStatus,
            ]);
            $this->assertDatabaseHas('asset', [
                'asset_ID' => $assetId,
                'asset_status' => $expectedNetworkStatus,
            ]);

            $maintenanceStatus = match ($updatedStatus) {
                'Dalam Penyelenggaraan' => 'Dalam Proses Penyelenggaraan',
                'Dalam Gantian' => 'Dalam Proses Gantian',
                'Selesai' => 'Selesai',
                default => null,
            };

            if ($maintenanceStatus !== null) {
                $this->assertDatabaseHas('maintenance', [
                    'm_ID' => $maintenanceId,
                    'm_status' => $maintenanceStatus,
                ]);
            }
        }
    }

    public function test_main_network_and_server_assets_follow_the_same_problem_status_update_flow(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createAsset('ICT-STATUS-MAIN');
        $this->createCategorizedAsset('ICT-STATUS-NETWORK', 'network');
        $this->createCategorizedAsset('ICT-STATUS-SERVER', 'server');
        DB::table('network')->insert([
            'asset_ID' => 'ICT-STATUS-NETWORK',
            'hardware_type' => 'Switch',
            'hardware_status' => 'Baik',
        ]);
        DB::table('servers')->insert([
            'asset_ID' => 'ICT-STATUS-SERVER',
            'server_OS' => 'Linux',
            'server_performance' => 'Baik',
            'server_status' => 'Baik',
        ]);

        foreach ([
            'Hardware_Accessories' => ['ICT-STATUS-MAIN', 'asset_status'],
            'network' => ['ICT-STATUS-NETWORK', 'hardware_status'],
            'server' => ['ICT-STATUS-SERVER', 'asset_status'],
        ] as $category => [$assetId, $statusField]) {
            $complaintId = $this->createComplaint($assetId, 'Aduan '.$category);
            $maintenanceId = $this->createMaintenance($complaintId, $assetId, 'Baru');
            $updateData = [
                ...$this->assetOwnerInput(),
                'asset_name' => 'Aset ujian '.$category,
                'asset_category' => $category,
                'asset_cost' => '1200.00',
                'date_received' => '2026-10-01',
                'maintenance_record_id' => $maintenanceId,
                $statusField => 'Bermasalah',
            ];

            if ($category === 'Hardware_Accessories') {
                $updateData['asset_type'] = 'Desktop';
            }

            if ($category === 'network') {
                $updateData['hardware_type'] = 'Switch';
            }

            if ($category === 'server') {
                $updateData['server_OS'] = 'Linux';
                $updateData['server_performance'] = 'Baik';
            }

            $response = $this->withSession($this->managerSession())->put(
                route('asset.update', ['assetId' => $assetId]),
                $updateData
            );

            $response->assertSessionHas('success', 'Maklumat aset berjaya dikemaskini.');
            $this->assertDatabaseHas('asset', [
                'asset_ID' => $assetId,
                'asset_status' => 'Bermasalah',
            ]);
            $this->assertDatabaseHas('maintenance', [
                'm_ID' => $maintenanceId,
                'm_status' => 'Baru',
            ]);

            if ($category === 'network') {
                $this->assertDatabaseHas('network', [
                    'asset_ID' => $assetId,
                    'hardware_status' => 'Bermasalah',
                ]);
            }

            if ($category === 'server') {
                $this->assertDatabaseHas('servers', [
                    'asset_ID' => $assetId,
                    'server_status' => 'Bermasalah',
                ]);
            }
        }
    }

    public function test_manager_cannot_create_network_asset_with_complaint_dependent_status(): void
    {
        $this->createAssetTables();
        $this->createManager();

        $response = $this->withSession($this->managerSession())
            ->from(route('asset.index'))
            ->post(route('asset.store'), [
                ...$this->assetOwnerInput(),
                'asset_ID' => 'ICT-NET-INVALID',
                'asset_name' => 'Peranti rangkaian',
                'asset_category' => 'network',
                'hardware_type' => 'Switch',
                'hardware_status' => 'Bermasalah',
                'asset_cost' => '1200.00',
                'date_received' => '2026-10-01',
            ]);

        $response->assertRedirect(route('asset.index'));
        $response->assertSessionHasErrors('hardware_status');
        $this->assertDatabaseMissing('asset', ['asset_ID' => 'ICT-NET-INVALID']);
    }

    public function test_manager_cannot_set_unsupported_network_hardware_status(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createCategorizedAsset('ICT-2003', 'network');

        $response = $this->withSession($this->managerSession())->put(
            route('asset.update', ['assetId' => 'ICT-2003']),
            [
                'asset_name' => 'Switch pejabat',
                'asset_category' => 'network',
                'hardware_type' => 'Switch',
                'hardware_status' => 'Status tidak sah',
                'asset_cost' => '1200.00',
                'date_received' => '2026-10-01',
            ]
        );

        $response->assertRedirect(route('asset.index'));
        $response->assertSessionHasErrors('hardware_status');
        $this->assertDatabaseMissing('network', [
            'asset_ID' => 'ICT-2003',
        ]);
        $this->assertDatabaseHas('asset', [
            'asset_ID' => 'ICT-2003',
            'asset_name' => 'Aset ICT-2003',
        ]);
    }

    public function test_manager_cannot_set_a_complaint_dependent_status_without_a_complaint(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createAsset();
        $this->createCategorizedAsset('ICT-2003', 'network');

        $mainAssetResponse = $this->withSession($this->managerSession())
            ->from(route('asset.index'))
            ->put(route('asset.update', ['assetId' => 'ICT-1001']), [
                'asset_name' => 'Komputer pejabat',
                'asset_category' => 'Hardware_Accessories',
                'asset_type' => 'Desktop',
                'asset_cost' => '3000.00',
                'asset_status' => 'Bermasalah',
                'date_received' => '2025-01-20',
            ]);

        $mainAssetResponse->assertSessionHasErrors('asset_status');
        $this->assertDatabaseHas('asset', [
            'asset_ID' => 'ICT-1001',
            'asset_status' => 'Baik',
        ]);

        $networkAssetResponse = $this->withSession($this->managerSession())
            ->from(route('asset.index'))
            ->put(route('asset.update', ['assetId' => 'ICT-2003']), [
                'asset_name' => 'Aset ICT-2003',
                'asset_category' => 'network',
                'hardware_type' => 'Switch',
                'hardware_status' => 'Bermasalah',
                'asset_cost' => '1200.00',
                'date_received' => '2026-10-01',
            ]);

        $networkAssetResponse->assertSessionHasErrors('hardware_status');
        $this->assertDatabaseHas('asset', [
            'asset_ID' => 'ICT-2003',
            'asset_status' => 'Baik',
        ]);
    }

    public function test_manager_can_register_license_assets_with_status_derived_from_expiration_date(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->travelTo('2026-01-01 12:00:00');

        foreach ([
            ['ICT-2101', '2026-01-02', 'Aktif'],
            ['ICT-2102', '2025-12-31', 'Tamat Tempoh'],
        ] as [$assetId, $expirationDate, $expectedStatus]) {
            $response = $this->withSession($this->managerSession())->post(
                route('asset.store'),
                [
                    ...$this->assetOwnerInput(),
                    'asset_ID' => $assetId,
                    'asset_name' => 'Lesen aplikasi '.$assetId,
                    'asset_category' => 'license',
                    'asset_cost' => '1200.00',
                    'amount_paid' => '1100.00',
                    'expiration_date' => $expirationDate,
                    'tarikh_pasang' => '2025-01-01',
                ]
            );

            $response->assertRedirect(
                route('asset.index', [
                    'category' => 'license',
                    'q' => $assetId,
                ]).'#asset-row-'.bin2hex($assetId)
            );

            $asset = DB::table('asset')->where('asset_ID', $assetId)->first();
            $this->assertSame('license', $asset->asset_category);
            $this->assertSame(null, $asset->asset_status);
            $this->assertSame('2025-01-01', $asset->date_received);

            $license = DB::table('license')
                ->join('asset_license', 'asset_license.License_ID', '=', 'license.License_ID')
                ->where('asset_license.asset_ID', $assetId)
                ->first();
            $this->assertSame($expectedStatus, $license->license_status);
            $this->assertSame($expirationDate, $license->expiration_date);
            $this->assertSame('2025-01-01', $license->tarikh_pasang);
            $this->assertSame(1100, $license->amount_paid);
            $this->assertSame($expirationDate, $license->license_expiration_date);
        }

        $this->assertDatabaseCount('maintenance', 0);
    }

    public function test_unchanged_completed_maintenance_is_rejected_without_duplicate_history(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createAsset();
        $complaintId = $this->createComplaint('ICT-1001', 'Servis komputer');
        $maintenanceId = DB::table('maintenance')->insertGetId([
            'asset_ID' => 'ICT-1001',
            'c_ID' => $complaintId,
            'm_date' => '2026-09-15',
            'm_cost' => 250,
            'm_status' => 'Selesai',
        ]);

        $response = $this->withSession($this->managerSession())->put(
            route('asset.update', ['assetId' => 'ICT-1001']),
            [
                'asset_name' => 'Komputer pejabat',
                'asset_type' => 'Desktop',
                'brand' => 'Acer',
                'asset_cost' => '3000.00',
                'asset_status' => 'Baik',
                'date_received' => '2025-01-20',
                'maintenance_record_id' => $maintenanceId,
                'm_date' => '2026-09-15',
                'm_cost' => '250.00',
            ]
        );

        $response->assertSessionHasErrors('maintenance_record_id');
        $this->assertDatabaseCount('maintenance', 1);
        $this->assertDatabaseCount('maintenance_status_history', 0);
    }

    public function test_asset_update_records_and_displays_maintenance_progress(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createAsset();
        $complaintId = $this->createComplaint('ICT-1001', 'Servis komputer');
        $maintenanceId = DB::table('maintenance')->insertGetId([
            'asset_ID' => 'ICT-1001',
            'c_ID' => $complaintId,
            'm_date' => '2026-09-15',
            'm_cost' => 250,
            'm_status' => 'Dalam Proses Penyelenggaraan',
        ]);
        $otherComplaintId = $this->createComplaint('ICT-1001', 'Aduan lain');
        $otherMaintenanceId = DB::table('maintenance')->insertGetId([
            'asset_ID' => 'ICT-1001',
            'c_ID' => $otherComplaintId,
            'm_status' => 'Dalam Proses Gantian',
        ]);
        DB::table('maintenance_status_history')->insert([
            'maintenance_id' => $otherMaintenanceId,
            'change_type' => 'status',
            'status_from' => 'Baru',
            'status_to' => 'Status aduan lain',
            'Staff_ID' => 1,
            'changed_at' => '2026-10-19 12:00:00',
        ]);

        $response = $this->withSession($this->managerSession())->put(
            route('asset.update', ['assetId' => 'ICT-1001']),
            [
                'asset_name' => 'Komputer pejabat',
                'asset_type' => 'Desktop',
                'brand' => 'Acer',
                'asset_cost' => '3000.00',
                'asset_status' => 'Selesai',
                'date_received' => '2025-01-20',
                'maintenance_record_id' => $maintenanceId,
                'm_date' => '2026-10-20',
                'm_cost' => '375.00',
                'estimated_m_cost' => '450.00',
                'staff_review' => 'Penyelenggaraan selesai dan diuji.',
            ]
        );

        $response->assertRedirect(route('asset.index').'#asset-row-'.bin2hex('ICT-1001'));
        $this->assertDatabaseHas('maintenance_status_history', [
            'maintenance_id' => $maintenanceId,
            'change_type' => 'status_and_details',
            'status_from' => 'Dalam Proses Penyelenggaraan',
            'status_to' => 'Selesai',
            'm_date_from' => '2026-09-15',
            'm_date_to' => '2026-10-20',
            'm_cost_from' => 250,
            'm_cost_to' => 375,
            'Staff_ID' => 1,
        ]);

        $allComplaintsResponse = $this->withSession($this->managerSession())->get(route('asset.index'));
        $allComplaintsResponse->assertDontSee('Rekod perkembangan');
        $allComplaintsResponse->assertDontSee('Status aduan lain');

        $assetResponse = $this->withSession($this->managerSession())->get(route('asset.index', [
            'complaint_id' => ['ICT-1001' => (string) $complaintId],
            'detail_complaint_id' => ['ICT-1001' => (string) $complaintId],
        ]));
        $assetResponse->assertSee('<h3>Rekod perkembangan dan sejarah</h3>', false);
        $assetResponse->assertSee('Dalam Proses Penyelenggaraan');
        $assetResponse->assertSee('20/10/2026');
        $assetResponse->assertSee('RM 250.00');
        $assetResponse->assertSee('RM 375.00');
        $assetResponse->assertSee('Staff 1');
        $assetResponse->assertDontSee('Status aduan lain');
    }

    public function test_asset_update_records_maintenance_details_without_status_change(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createAsset();
        $complaintId = $this->createComplaint('ICT-1001', 'Servis komputer');
        $maintenanceId = DB::table('maintenance')->insertGetId([
            'asset_ID' => 'ICT-1001',
            'c_ID' => $complaintId,
            'm_date' => '2026-09-15',
            'm_cost' => 250,
            'm_status' => 'Dalam Proses Penyelenggaraan',
        ]);

        $response = $this->withSession($this->managerSession())->put(
            route('asset.update', ['assetId' => 'ICT-1001']),
            [
                'asset_name' => 'Komputer pejabat',
                'asset_type' => 'Desktop',
                'brand' => 'Acer',
                'asset_cost' => '3000.00',
                'asset_status' => 'Baik',
                'date_received' => '2025-01-20',
                'maintenance_record_id' => $maintenanceId,
                'm_date' => '2026-10-20',
                'm_cost' => '375.00',
            ]
        );

        $response->assertRedirect(route('asset.index').'#asset-row-'.bin2hex('ICT-1001'));
        $this->assertDatabaseHas('maintenance_status_history', [
            'maintenance_id' => $maintenanceId,
            'change_type' => 'details',
            'status_from' => 'Dalam Proses Penyelenggaraan',
            'status_to' => 'Dalam Proses Penyelenggaraan',
            'm_date_from' => '2026-09-15',
            'm_date_to' => '2026-10-20',
            'm_cost_from' => 250,
            'm_cost_to' => 375,
            'Staff_ID' => 1,
        ]);

        $allComplaintsResponse = $this->withSession($this->managerSession())
            ->get(route('asset.index'));
        $allComplaintsResponse->assertDontSee('Rekod perkembangan');

        $assetResponse = $this->withSession($this->managerSession())->get(route('asset.index', [
            'complaint_id' => ['ICT-1001' => (string) $complaintId],
            'detail_complaint_id' => ['ICT-1001' => (string) $complaintId],
        ]));

        $assetResponse->assertSee('<h3>Rekod perkembangan dan sejarah</h3>', false);
        $assetResponse->assertSee('15/09/2026');
        $assetResponse->assertSee('20/10/2026');
        $assetResponse->assertSee('RM 250.00');
        $assetResponse->assertSee('RM 375.00');
    }

    public function test_maintenance_date_and_cost_must_be_provided_together(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createAsset();
        $complaintId = $this->createComplaint('ICT-1001', 'Servis komputer');
        $maintenanceId = DB::table('maintenance')->insertGetId([
            'asset_ID' => 'ICT-1001',
            'c_ID' => $complaintId,
            'm_status' => 'Dalam Proses Penyelenggaraan',
        ]);

        $response = $this->followingRedirects()
            ->withSession($this->managerSession())
            ->from(route('asset.index'))
            ->put(route('asset.update', ['assetId' => 'ICT-1001']), [
                'asset_name' => 'Komputer pejabat',
                'asset_type' => 'Desktop',
                'brand' => 'Acer',
                'asset_cost' => '3000.00',
                'asset_status' => 'Baik',
                'date_received' => '2025-01-20',
                'maintenance_record_id' => $maintenanceId,
                'm_date' => '2026-09-15',
            ]);

        $response->assertSee('Kos penyelenggaraan wajib diisi apabila tarikh penyelenggaraan diisi.');
        $this->assertDatabaseHas('maintenance', [
            'm_ID' => $maintenanceId,
            'm_date' => null,
            'm_cost' => null,
        ]);
    }

    public function test_manager_must_select_a_complaint_before_updating_maintenance_details(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createAsset();
        $complaintId = $this->createComplaint('ICT-1001', 'Servis komputer');
        $maintenanceId = DB::table('maintenance')->insertGetId([
            'asset_ID' => 'ICT-1001',
            'c_ID' => $complaintId,
            'm_status' => 'Dalam Proses Penyelenggaraan',
        ]);

        $response = $this->withSession($this->managerSession())
            ->from(route('asset.index'))
            ->put(route('asset.update', ['assetId' => 'ICT-1001']), [
                'asset_name' => 'Komputer pejabat',
                'asset_type' => 'Desktop',
                'brand' => 'Acer',
                'asset_cost' => '3000.00',
                'asset_status' => 'Baik',
                'date_received' => '2025-01-20',
                'm_date' => '2026-09-15',
                'm_cost' => '250.00',
            ]);

        $response->assertRedirect(route('asset.index'));
        $response->assertSessionHasErrors([
            'maintenance_record_id' => 'Pilih rekod penyelenggaraan sebelum membuat kemaskini.',
        ]);
        $this->assertDatabaseHas('maintenance', [
            'm_ID' => $maintenanceId,
            'm_date' => null,
            'm_cost' => null,
        ]);
    }

    public function test_manager_cannot_update_maintenance_for_a_different_assets_complaint(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createAsset();
        $this->createAsset('ICT-1002');
        $complaintId = $this->createComplaint('ICT-1002', 'Servis aset lain');
        $maintenanceId = DB::table('maintenance')->insertGetId([
            'asset_ID' => 'ICT-1001',
            'c_ID' => $complaintId,
            'm_date' => '2026-09-01',
            'm_cost' => 100,
            'm_status' => 'Selesai',
        ]);

        $response = $this->withSession($this->managerSession())
            ->from(route('asset.index'))
            ->put(route('asset.update', ['assetId' => 'ICT-1001']), [
                'asset_name' => 'Komputer pejabat',
                'asset_type' => 'Desktop',
                'brand' => 'Acer',
                'asset_cost' => '3000.00',
                'asset_status' => 'Baik',
                'date_received' => '2025-01-20',
                'maintenance_record_id' => $maintenanceId,
                'm_date' => '2026-09-15',
                'm_cost' => '250.00',
            ]);

        $response->assertRedirect(route('asset.index'));
        $response->assertSessionHasErrors([
            'maintenance_record_id' => 'Rekod penyelenggaraan yang dipilih tidak sah atau bukan milik aset ini.',
        ]);
        $this->assertDatabaseHas('maintenance', [
            'm_ID' => $maintenanceId,
            'asset_ID' => 'ICT-1001',
            'm_date' => '2026-09-01',
            'm_cost' => 100,
        ]);
        $this->assertDatabaseHas('asset', [
            'asset_ID' => 'ICT-1001',
            'asset_name' => 'Komputer pejabat',
        ]);
    }

    public function test_manager_can_renew_license_and_update_status(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createCategorizedAsset('ICT-2201', 'license');
        $licenseId = DB::table('license')->insertGetId([
            'license_name' => 'Lesen lama',
            'license_status' => 'Aktif',
            'license_price' => 500,
            'expiration_date' => '2026-12-31',
        ]);
        DB::table('asset_license')->insert([
            'asset_ID' => 'ICT-2201',
            'License_ID' => $licenseId,
            'tarikh_pasang' => '2025-01-01',
        ]);
        $this->travelTo('2026-01-01 12:00:00');

        $response = $this->withSession($this->managerSession())->post(
            route('asset.license.renew', ['assetId' => 'ICT-2201']),
            [
                'amount_paid' => '700.00',
                'expiration_date' => '2025-12-31',
            ]
        );

        $response->assertRedirect(
            route('asset.index', ['category' => 'license']).'#asset-row-'.bin2hex('ICT-2201')
        );
        $this->assertDatabaseHas('license', [
            'License_ID' => $licenseId,
            'license_name' => 'Lesen lama',
            'license_status' => 'Tamat Tempoh',
            'license_price' => 500,
            'expiration_date' => '2025-12-31',
        ]);
        $this->assertDatabaseHas('asset_license', [
            'asset_ID' => 'ICT-2201',
            'License_ID' => $licenseId,
            'renew_at' => '2026-01-01 12:00:00',
            'amount_paid' => '700.00',
        ]);
        $this->assertDatabaseCount('asset_license', 2);
        $this->assertDatabaseHas('asset', [
            'asset_ID' => 'ICT-2201',
            'asset_status' => 'Baik',
        ]);
    }

    public function test_license_renewal_keeps_each_expiration_date_in_the_renewal_history(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createCategorizedAsset('ICT-2203', 'license');
        $licenseId = DB::table('license')->insertGetId([
            'license_name' => 'Langganan Rekod',
            'license_status' => 'Aktif',
            'license_price' => 500,
            'expiration_date' => '2026-12-31',
        ]);
        DB::table('asset_license')->insert([
            'asset_ID' => 'ICT-2203',
            'License_ID' => $licenseId,
            'tarikh_pasang' => '2025-01-01',
            'amount_paid' => '500.00',
        ]);

        foreach ([
            ['2027-12-31', '700.00'],
            ['2028-12-31', '800.00'],
        ] as [$expirationDate, $amountPaid]) {
            $this->withSession($this->managerSession())->post(
                route('asset.license.renew', ['assetId' => 'ICT-2203']),
                [
                    'amount_paid' => $amountPaid,
                    'expiration_date' => $expirationDate,
                ]
            );
        }

        $renewalExpirationDates = DB::table('asset_license')
            ->where('asset_ID', 'ICT-2203')
            ->whereNotNull('renew_at')
            ->orderBy('asset_license_ID')
            ->pluck('license_expiration_date')
            ->all();
        $response = $this->withSession($this->managerSession())
            ->get(route('asset.index', ['category' => 'license']));

        $this->assertSame(['2027-12-31', '2028-12-31'], $renewalExpirationDates);
        $response->assertSeeText('Tarikh luput: 31/12/2027');
        $response->assertSeeText('Tarikh luput: 31/12/2028');
    }

    public function test_license_renewal_history_without_a_recorded_expiration_date_hides_the_date_line(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createCategorizedAsset('ICT-2204', 'license');
        $licenseId = DB::table('license')->insertGetId([
            'license_name' => 'Langganan Lama',
            'license_status' => 'Aktif',
            'license_price' => 500,
            'expiration_date' => '2028-12-31',
        ]);
        DB::table('asset_license')->insert([
            'asset_ID' => 'ICT-2204',
            'License_ID' => $licenseId,
            'tarikh_pasang' => '2025-01-01',
            'renew_at' => '2026-01-01 12:00:00',
            'amount_paid' => '700.00',
        ]);

        $response = $this->withSession($this->managerSession())
            ->get(route('asset.index', ['category' => 'license']));

        $response->assertSeeText('Tarikh pembaharuan: 01/01/2026 12:00');
        $response->assertDontSeeText('Tarikh luput: ');
    }

    public function test_license_renewals_are_appended_to_the_asset_license_history(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createCategorizedAsset('ICT-2202', 'license');
        $originalLicenseId = DB::table('license')->insertGetId([
            'license_name' => 'Langganan AI',
            'license_status' => 'Aktif',
            'license_price' => 500,
            'expiration_date' => '2026-12-31',
        ]);
        DB::table('asset_license')->insert([
            'asset_ID' => 'ICT-2202',
            'License_ID' => $originalLicenseId,
            'tarikh_pasang' => '2025-01-01',
            'amount_paid' => '500.00',
        ]);
        $this->travelTo('2026-10-15 12:00:00');

        foreach ([
            ['2027-12-31', '700.00'],
            ['2028-12-31', '800.00'],
        ] as [$expirationDate, $amountPaid]) {
            $payload = [
                'amount_paid' => $amountPaid,
                'expiration_date' => $expirationDate,
                'license_renewal_version' => DB::table('asset_license')->where('asset_ID', 'ICT-2202')->max('asset_license_ID'),
            ];
            $renewalUrl = route('asset.license.renew', ['assetId' => 'ICT-2202']);
            $response = $this->withSession($this->managerSession())->post(
                $renewalUrl,
                $payload
            );

            $response->assertRedirect(
                route('asset.index', ['category' => 'license']).'#asset-row-'.bin2hex('ICT-2202')
            );
            $response->assertSessionHasNoErrors();
            $this->post($renewalUrl, $payload)->assertSessionHasErrors([
                'expiration_date' => 'Rekod pembaharuan telah berubah. Semak sejarah lesen sebelum menghantar semula.',
            ]);
        }

        $renewalRecords = DB::table('asset_license as al')
            ->join('license as l', 'l.License_ID', '=', 'al.License_ID')
            ->where('al.asset_ID', 'ICT-2202')
            ->orderBy('renew_at')
            ->orderBy('asset_license_ID')
            ->get(['al.renew_at', 'al.amount_paid', 'l.license_price', 'l.expiration_date']);

        $this->assertDatabaseCount('license', 1);
        $this->assertDatabaseCount('asset_license', 3);
        $this->assertDatabaseHas('license', [
            'License_ID' => $originalLicenseId,
            'license_price' => 500,
            'expiration_date' => '2028-12-31',
        ]);
        $this->assertSame('2026-10-15 12:00:00', $renewalRecords[1]->renew_at);
        $this->assertSame(700, $renewalRecords[1]->amount_paid);
        $this->assertSame(500, $renewalRecords[1]->license_price);
        $this->assertSame('2028-12-31', $renewalRecords[1]->expiration_date);
        $this->assertSame('2026-10-15 12:00:00', $renewalRecords[2]->renew_at);
        $this->assertSame(800, $renewalRecords[2]->amount_paid);
        $this->assertSame(500, $renewalRecords[2]->license_price);
        $this->assertSame('2028-12-31', $renewalRecords[2]->expiration_date);

        $licenseListResponse = $this->withSession($this->managerSession())
            ->get(route('asset.index', ['category' => 'license']));

        $licenseListResponse->assertSee('15/10/2026 12:00');
        $licenseListResponse->assertSee('Rekod sejarah pembaharuan');
        $licenseListResponse->assertSee('31/12/2028');
        $licenseListResponse->assertSee('Jumlah terkumpul bayaran langganan:');
        $licenseListResponse->assertSee('RM 2,000.00');
        $licenseListResponse->assertDontSee('bayaran belum lengkap');
    }

    public function test_renewing_a_shared_license_does_not_change_the_other_asset(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createCategorizedAsset('ICT-2206', 'license');
        $this->createCategorizedAsset('ICT-2207', 'license');
        $licenseId = DB::table('license')->insertGetId([
            'license_name' => 'Lesen dikongsi',
            'license_status' => 'Aktif',
            'license_price' => 500,
            'expiration_date' => '2026-12-31',
        ]);
        DB::table('asset_license')->insert([
            [
                'asset_ID' => 'ICT-2206',
                'License_ID' => $licenseId,
                'tarikh_pasang' => '2025-01-01',
                'amount_paid' => '500.00',
            ],
            [
                'asset_ID' => 'ICT-2207',
                'License_ID' => $licenseId,
                'tarikh_pasang' => '2025-01-01',
                'amount_paid' => '100.00',
            ],
        ]);

        $response = $this->withSession($this->managerSession())->post(
            route('asset.license.renew', ['assetId' => 'ICT-2206']),
            [
                'expiration_date' => '2027-12-31',
                'amount_paid' => '300.00',
            ]
        );

        $response->assertRedirect(
            route('asset.index', ['category' => 'license']).'#asset-row-'.bin2hex('ICT-2206')
        );
        $this->assertDatabaseHas('license', [
            'License_ID' => $licenseId,
            'expiration_date' => '2026-12-31',
        ]);

        $otherAssetLicense = DB::table('asset_license as al')
            ->join('license as l', 'l.License_ID', '=', 'al.License_ID')
            ->where('al.asset_ID', 'ICT-2207')
            ->first(['l.expiration_date', 'al.amount_paid']);
        $this->assertSame('2026-12-31', $otherAssetLicense->expiration_date);
        $this->assertSame(100, $otherAssetLicense->amount_paid);

        $renewedAssetPayments = DB::table('asset_license')
            ->where('asset_ID', 'ICT-2206')
            ->sum('amount_paid');
        $this->assertSame(800.0, (float) $renewedAssetPayments);
        $this->assertDatabaseCount('license', 2);
    }

    public function test_license_renewal_requires_an_amount_paid(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createCategorizedAsset('ICT-2204', 'license');
        $licenseId = DB::table('license')->insertGetId([
            'license_name' => 'Lesen ujian',
            'license_status' => 'Aktif',
            'license_price' => 500,
            'expiration_date' => '2026-12-31',
        ]);
        DB::table('asset_license')->insert([
            'asset_ID' => 'ICT-2204',
            'License_ID' => $licenseId,
            'tarikh_pasang' => '2025-01-01',
            'amount_paid' => '500.00',
        ]);

        $response = $this->withSession($this->managerSession())
            ->from(route('asset.index', ['category' => 'license']))
            ->post(route('asset.license.renew', ['assetId' => 'ICT-2204']), [
                'expiration_date' => '2026-12-31',
            ]);

        $response->assertRedirect(route('asset.index', ['category' => 'license']));
        $response->assertSessionHasErrors([
            'amount_paid' => 'Masukkan amaun sebenar yang dibayar untuk pembaharuan.',
        ]);
        $this->assertDatabaseHas('license', [
            'License_ID' => $licenseId,
            'license_price' => 500,
            'expiration_date' => '2026-12-31',
        ]);
        $this->assertDatabaseCount('asset_license', 1);
    }

    public function test_license_assets_open_full_details_with_renewal_actions(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createCategorizedAsset('ICT-2205', 'license');
        $licenseId = DB::table('license')->insertGetId([
            'license_name' => 'Lesen ujian',
            'license_status' => 'Aktif',
            'license_price' => 500,
            'expiration_date' => '2026-12-31',
        ]);
        DB::table('asset_license')->insert([
            [
                'asset_ID' => 'ICT-2205',
                'License_ID' => $licenseId,
                'tarikh_pasang' => '2025-01-01',
                'renew_at' => null,
                'amount_paid' => '500.00',
            ],
            [
                'asset_ID' => 'ICT-2205',
                'License_ID' => $licenseId,
                'tarikh_pasang' => null,
                'renew_at' => '2026-01-15 12:00:00',
                'amount_paid' => '250.00',
            ],
        ]);
        $licenseResponse = $this->withSession($this->managerSession())
            ->get(route('asset.index', ['category' => 'license']));

        $licenseResponse->assertSee('data-detail-dialog="asset-details-'.bin2hex('ICT-2205').'"', false);
        $licenseResponse->assertSee('<th scope="col">Bil.</th>', false);
        $licenseResponse->assertSee('aria-label="Susun ID Aset: menaik"', false);
        $licenseResponse->assertSee('aria-label="Susun Nama Aset: menaik"', false);
        $licenseResponse->assertSee('aria-label="Susun Pemilik: menaik"', false);
        $licenseResponse->assertSee('aria-label="Susun Status Lesen: menaik"', false);
        $licenseResponse->assertSee('aria-label="Susun Kos Semasa: menaik"', false);
        $licenseResponse->assertSee('aria-label="Susun Jumlah terkumpul bayaran langganan: menaik"', false);
        $licenseResponse->assertDontSee('<th>Unit Bahagian:</th>', false);
        $licenseResponse->assertDontSee('<th>Tarikh luput lesen:</th>', false);
        $licenseResponse->assertDontSee('<th>Tarikh pembaharuan dibuat:</th>', false);
        $licenseResponse->assertSee('data-asset-detail-tab="license-history"', false);
        $licenseResponse->assertDontSee('data-asset-detail-tab="complaint"', false);
        $licenseResponse->assertSee('Rekod sejarah pembaharuan');
        $licenseResponse->assertSee('15/01/2026 12:00');
        $licenseResponse->assertSee('Amaun dibayar: RM 250.00');
        $licenseResponse->assertSee('Jumlah terkumpul bayaran langganan');
        $licenseResponse->assertSee('RM 750.00');
        $licenseResponse->assertDontSee('>TINDAKAN:</th>', false);
        $licenseResponse->assertSee('data-renew-url="'.route(
            'asset.license.renew',
            ['assetId' => '__ASSET_ID__']
        ).'"', false);
        $licenseHtml = $licenseResponse->getContent();
        $dialogPosition = strpos($licenseHtml, 'id="asset-details-'.bin2hex('ICT-2205').'"');
        $this->assertNotFalse($dialogPosition);
        $this->assertStringNotContainsString('data-renew-url=', substr($licenseHtml, 0, $dialogPosition));
        $this->assertStringNotContainsString('data-update-url=', substr($licenseHtml, 0, $dialogPosition));
        $this->assertStringNotContainsString('class="urus-btn staff-delete"', substr($licenseHtml, 0, $dialogPosition));
        $dialogMarkup = substr($licenseHtml, $dialogPosition, strpos($licenseHtml, '</dialog>', $dialogPosition) - $dialogPosition);
        $this->assertStringContainsString('data-renew-url=', $dialogMarkup);
        $this->assertStringContainsString('data-update-url=', $dialogMarkup);
        $this->assertStringContainsString('class="urus-btn staff-delete"', $dialogMarkup);
        $this->assertStringContainsString('data-sweet-alert-delete', $dialogMarkup);
        $this->assertStringNotContainsString('onsubmit="return confirm(', $dialogMarkup);
        preg_match(
            '~<tr\s+id="asset-row-'.bin2hex('ICT-2205').'"[^>]*>(.*?)</tr>~s',
            $licenseHtml,
            $rowMatches
        );
        $this->assertArrayHasKey(1, $rowMatches);
        preg_match_all('~<td(?:\s[^>]*)?>~', $rowMatches[1], $cellMatches);
        $this->assertSame(7, count($cellMatches[0]));

        $assetResponse = $this->withSession($this->managerSession())
            ->get(route('asset.index'));

        $assetResponse->assertDontSee('data-renew-url=', false);
    }

    public function test_license_details_can_be_updated_without_recording_a_payment(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createCategorizedAsset('ICT-2203', 'license');
        $licenseId = DB::table('license')->insertGetId([
            'license_name' => 'Lesen ujian',
            'license_status' => 'Aktif',
            'license_price' => 500,
            'expiration_date' => '2026-12-31',
        ]);
        DB::table('asset_license')->insert([
            'asset_ID' => 'ICT-2203',
            'License_ID' => $licenseId,
            'tarikh_pasang' => '2025-01-01',
            'amount_paid' => '500.00',
        ]);

        $response = $this->withSession($this->managerSession())->put(
            route('asset.update', ['assetId' => 'ICT-2203']),
            [
                'asset_name' => 'Lesen yang dibetulkan',
                'asset_category' => 'license',
                'asset_cost' => '750.00',
                'expiration_date' => '2027-12-31',
                'tarikh_pasang' => '2025-01-01',
                'date_received' => '2025-01-01',
            ]
        );

        $response->assertRedirect(
            route('asset.index', ['category' => 'license']).'#asset-row-'.bin2hex('ICT-2203')
        );
        $response->assertSessionHas('success', 'Maklumat lesen perisian berjaya dikemaskini.');
        $response->assertSessionHas('asset_success_title', 'Kemaskini Lesen Berjaya');

        $this->assertDatabaseCount('license', 1);
        $this->assertDatabaseCount('asset_license', 1);
        $this->assertDatabaseHas('license', [
            'License_ID' => $licenseId,
            'license_name' => 'Lesen yang dibetulkan',
            'license_price' => 750,
            'expiration_date' => '2026-12-31',
        ]);
        $this->assertDatabaseHas('asset_license', [
            'asset_ID' => 'ICT-2203',
            'renew_at' => null,
            'amount_paid' => '500.00',
        ]);

        $licenseListResponse = $this->withSession($this->managerSession())
            ->get(route('asset.index', ['category' => 'license']));

        $licenseListResponse->assertSee('Jumlah terkumpul bayaran langganan:');
        $licenseListResponse->assertSee('RM 500.00');
        $licenseListResponse->assertDontSee('bayaran belum lengkap');
    }

    public function test_changing_an_asset_to_license_requires_an_initial_payment(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createAsset('ICT-2208');

        $response = $this->withSession($this->managerSession())
            ->from(route('asset.index'))
            ->put(route('asset.update', ['assetId' => 'ICT-2208']), [
                'asset_name' => 'Lesen baharu',
                'asset_category' => 'license',
                'asset_cost' => '500.00',
                'expiration_date' => '2027-12-31',
                'tarikh_pasang' => '2026-01-01',
                'date_received' => '2025-01-01',
            ]);

        $response->assertRedirect(route('asset.index'));
        $response->assertSessionHasErrors([
            'amount_paid' => 'Masukkan amaun sebenar yang dibayar untuk pendaftaran lesen.',
        ]);
        $this->assertDatabaseHas('asset', [
            'asset_ID' => 'ICT-2208',
            'asset_category' => 'Hardware_Accessories',
        ]);
        $this->assertDatabaseCount('license', 0);
    }

    public function test_manager_cannot_change_an_asset_to_license_after_registration(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createAsset('ICT-2209');

        $response = $this->withSession($this->managerSession())
            ->from(route('asset.index'))
            ->put(
                route('asset.update', ['assetId' => 'ICT-2209']),
                [
                    'asset_name' => 'Lesen baharu',
                    'asset_category' => 'license',
                    'asset_cost' => '500.00',
                    'amount_paid' => '450.00',
                    'expiration_date' => '2027-12-31',
                    'tarikh_pasang' => '2026-01-01',
                    'date_received' => '2025-01-01',
                ]
            );

        $response->assertRedirect(route('asset.index'));
        $response->assertSessionHasErrors([
            'asset_category' => 'Kategori aset tidak boleh ditukar selepas aset didaftarkan.',
        ]);
        $this->assertDatabaseHas('asset', [
            'asset_ID' => 'ICT-2209',
            'asset_category' => 'Hardware_Accessories',
        ]);
        $this->assertDatabaseCount('license', 0);
        $this->assertDatabaseCount('asset_license', 0);
    }

    public function test_license_asset_requires_a_subscription_date(): void
    {
        $this->createAssetTables();
        $this->createManager();

        $response = $this->withSession($this->managerSession())
            ->from(route('asset.index'))
            ->post(route('asset.store'), [
                ...$this->assetOwnerInput(),
                'asset_ID' => 'ICT-2301',
                'asset_name' => 'Lesen tanpa tarikh',
                'asset_category' => 'license',
                'asset_cost' => '100.00',
                'expiration_date' => '2026-12-31',
                'date_received' => '2025-01-01',
            ]);

        $response->assertRedirect(route('asset.index'));
        $response->assertSessionHasErrors(['tarikh_pasang']);
        $this->assertDatabaseMissing('asset', ['asset_ID' => 'ICT-2301']);
        $this->assertDatabaseCount('license', 0);
    }

    public function test_license_asset_requires_an_initial_payment_amount(): void
    {
        $this->createAssetTables();
        $this->createManager();

        $response = $this->withSession($this->managerSession())
            ->from(route('asset.index'))
            ->post(route('asset.store'), [
                ...$this->assetOwnerInput(),
                'asset_ID' => 'ICT-2303',
                'asset_name' => 'Lesen tanpa amaun bayaran',
                'asset_category' => 'license',
                'asset_cost' => '100.00',
                'expiration_date' => '2026-12-31',
                'tarikh_pasang' => '2025-01-01',
            ]);

        $response->assertRedirect(route('asset.index'));
        $response->assertSessionHasErrors('amount_paid');
        $this->assertDatabaseMissing('asset', ['asset_ID' => 'ICT-2303']);
        $this->assertDatabaseCount('license', 0);
    }

    public function test_license_asset_requires_expiration_date_when_subscription_date_is_provided(): void
    {
        $this->createAssetTables();
        $this->createManager();

        $response = $this->withSession($this->managerSession())
            ->from(route('asset.index'))
            ->post(route('asset.store'), [
                ...$this->assetOwnerInput(),
                'asset_ID' => 'ICT-2302',
                'asset_name' => 'Lesen tanpa tarikh luput',
                'asset_category' => 'license',
                'asset_cost' => '100.00',
                'tarikh_pasang' => '2025-01-01',
            ]);

        $response->assertRedirect(route('asset.index'));
        $response->assertSessionHasErrors(['expiration_date']);
        $this->assertDatabaseMissing('asset', ['asset_ID' => 'ICT-2302']);
        $this->assertDatabaseCount('license', 0);
    }

    public function test_manager_cannot_change_an_asset_category_and_type_after_registration(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createAsset();

        $response = $this->withSession($this->managerSession())
            ->from(route('asset.index'))
            ->put(
                route('asset.update', ['assetId' => 'ICT-1001']),
                [
                    'asset_name' => 'Pelayan pejabat',
                    'asset_category' => 'server',
                    'asset_type' => '',
                    'brand' => 'Dell',
                    'asset_cost' => '3500.00',
                    'asset_status' => 'Baik',
                    'date_received' => '2026-10-01',
                    'server_OS' => 'Windows Server',
                    'server_performance' => 'Sederhana',
                ]
            );

        $response->assertRedirect(route('asset.index'));
        $response->assertSessionHasErrors([
            'asset_category' => 'Kategori aset tidak boleh ditukar selepas aset didaftarkan.',
        ]);
        $this->assertDatabaseHas('asset', [
            'asset_ID' => 'ICT-1001',
            'asset_name' => 'Komputer pejabat',
            'asset_category' => 'Hardware_Accessories',
        ]);
        $this->assertDatabaseMissing('servers', [
            'asset_ID' => 'ICT-1001',
        ]);
    }

    public function test_manager_cannot_change_server_category_when_server_record_exists(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createCategorizedAsset('ICT-SERVER-1', 'server');
        DB::table('servers')->insert([
            'asset_ID' => 'ICT-SERVER-1',
            'server_OS' => 'Ubuntu Server',
            'server_performance' => 'Baik',
        ]);

        $response = $this->withSession($this->managerSession())->put(
            route('asset.update', ['assetId' => 'ICT-SERVER-1']),
            [
                'asset_name' => 'Server sebagai Perkakasan dan Aksesori',
                'asset_category' => 'Hardware_Accessories',
                'asset_type' => 'Pelayan',
                'brand' => '',
                'asset_cost' => '1000.00',
                'asset_status' => 'Baik',
                'date_received' => '2025-01-20',
            ]
        );

        $response->assertSessionHasErrors([
            'asset_category' => 'Kategori aset tidak boleh ditukar selepas aset didaftarkan.',
        ]);
        $this->assertDatabaseHas('asset', [
            'asset_ID' => 'ICT-SERVER-1',
            'asset_category' => 'server',
        ]);
        $this->assertDatabaseHas('servers', [
            'asset_ID' => 'ICT-SERVER-1',
            'server_OS' => 'Ubuntu Server',
        ]);
    }

    public function test_manager_cannot_change_asset_category_without_category_record(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createAsset();

        $response = $this->withSession($this->managerSession())->put(
            route('asset.update', ['assetId' => 'ICT-1001']),
            [
                'asset_name' => 'Komputer sebagai pelayan',
                'asset_category' => 'server',
                'asset_cost' => '3500.00',
                'asset_status' => 'Baik',
                'date_received' => '2026-10-01',
                'server_OS' => 'Ubuntu Server',
                'server_performance' => 'Baik',
            ]
        );

        $response->assertSessionHasErrors([
            'asset_category' => 'Kategori aset tidak boleh ditukar selepas aset didaftarkan.',
        ]);
        $this->assertDatabaseHas('asset', [
            'asset_ID' => 'ICT-1001',
            'asset_category' => 'Hardware_Accessories',
            'asset_name' => 'Komputer pejabat',
        ]);
        $this->assertDatabaseMissing('servers', [
            'asset_ID' => 'ICT-1001',
        ]);
    }

    public function test_server_asset_update_requires_server_details(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createAsset();

        $response = $this->withSession($this->managerSession())->put(
            route('asset.update', ['assetId' => 'ICT-1001']),
            [
                'asset_name' => 'Pelayan pejabat',
                'asset_category' => 'server',
                'asset_type' => '',
                'brand' => 'Dell',
                'asset_cost' => '3500.00',
                'asset_status' => 'Baik',
                'date_received' => '2026-10-01',
            ]
        );

        $response->assertSessionHasErrors(['server_OS', 'server_performance']);
        $this->assertDatabaseHas('asset', [
            'asset_ID' => 'ICT-1001',
            'asset_category' => 'Hardware_Accessories',
        ]);
        $this->assertDatabaseMissing('servers', ['asset_ID' => 'ICT-1001']);
    }

    public function test_main_asset_requires_a_custom_type(): void
    {
        $this->createAssetTables();
        $this->createManager();

        $response = $this->followingRedirects()
            ->withSession($this->managerSession())
            ->from(route('asset.index'))
            ->post(route('asset.store'), [
                ...$this->assetOwnerInput(),
                'asset_ID' => 'ICT-2003',
                'asset_name' => 'Aset tanpa jenis',
                'form_source' => 'asset_create',
                'asset_category' => 'Hardware_Accessories',
                'asset_type' => '   ',
                'asset_cost' => '500.00',
                'asset_status' => 'Baik',
                'date_received' => '2026-10-01',
            ]);

        $response->assertSee('"form_source":"asset_create"', false);
        $response->assertSee('value="ICT-2003"', false);
        $this->assertDatabaseMissing('asset', ['asset_ID' => 'ICT-2003']);
    }

    public function test_manager_cannot_update_asset_with_invalid_status(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createAsset();

        $response = $this->withSession($this->managerSession())
            ->from(route('asset.index'))
            ->put(route('asset.update', ['assetId' => 'ICT-1001']), [
                'asset_name' => 'Komputer baharu',
                'asset_type' => 'Desktop',
                'brand' => 'Dell',
                'asset_cost' => '3500.00',
                'asset_status' => 'Status tidak sah',
                'date_received' => '2026-10-01',
            ]);

        $response->assertRedirect(route('asset.index'));
        $response->assertSessionHasErrors(['asset_status']);
        $this->assertDatabaseHas('asset', [
            'asset_ID' => 'ICT-1001',
            'asset_name' => 'Komputer pejabat',
            'asset_status' => 'Baik',
        ]);
    }

    public function test_manager_can_dispose_an_active_asset_without_complaints(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createAsset();

        $response = $this->withSession($this->managerSession())
            ->from(route('asset.index'))
            ->put(route('asset.update', ['assetId' => 'ICT-1001']), [
                'asset_name' => 'Komputer pejabat',
                'asset_type' => 'Desktop',
                'brand' => 'Acer',
                'asset_cost' => '3000.00',
                'asset_status' => 'Dilupuskan',
                'date_received' => '2025-01-20',
                'disposal_reason' => 'Peralatan rosak dan tidak dapat dibaiki.',
            ]);

        $response->assertRedirect(
            route('asset.index').'#asset-row-'.bin2hex('ICT-1001')
        );
        $response->assertSessionHas('success', 'Maklumat aset berjaya dikemaskini.');
        $this->assertDatabaseHas('asset', [
            'asset_ID' => 'ICT-1001',
            'asset_status' => 'Dilupuskan',
        ]);
    }

    public function test_manager_cannot_set_complaint_status_to_disposed_from_maintenance_edit(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createAsset();
        $complaintId = $this->createComplaint('ICT-1001', 'Aduan untuk dilupuskan');
        $maintenanceId = $this->createMaintenance($complaintId, 'ICT-1001', 'Baru');

        $response = $this->withSession($this->managerSession())
            ->from(route('asset.index'))
            ->put(route('asset.update', ['assetId' => 'ICT-1001']), [
                'asset_name' => 'Komputer pejabat',
                'asset_type' => 'Desktop',
                'asset_owner' => 'Pemilik Ujian',
                'asset_sub_unit' => 'Unit Ujian',
                'brand' => 'Acer',
                'asset_cost' => '3000.00',
                'asset_status' => 'Bermasalah',
                'maintenance_status' => 'Dilupuskan',
                'maintenance_record_id' => $maintenanceId,
                'date_received' => '2025-01-20',
            ]);

        $response->assertRedirect(route('asset.index'));
        $response->assertSessionHasErrors('maintenance_status');
        $this->assertDatabaseHas('maintenance', [
            'm_ID' => $maintenanceId,
            'm_status' => 'Baru',
        ]);
        $this->assertDatabaseHas('asset', [
            'asset_ID' => 'ICT-1001',
            'asset_status' => 'Baik',
        ]);
        $this->assertDatabaseCount('maintenance_status_history', 0);
    }

    public function test_manager_cannot_assign_an_unknown_status_to_an_active_asset(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createAsset();

        $response = $this->withSession($this->managerSession())
            ->from(route('asset.index'))
            ->put(route('asset.update', ['assetId' => 'ICT-1001']), [
                'asset_name' => 'Komputer pejabat',
                'asset_type' => 'Desktop',
                'brand' => 'Acer',
                'asset_cost' => '3000.00',
                'asset_status' => 'Status Tidak Sah',
                'date_received' => '2025-01-20',
            ]);

        $response->assertRedirect(route('asset.index'));
        $response->assertSessionHasErrors(['asset_status']);
        $this->assertDatabaseHas('asset', [
            'asset_ID' => 'ICT-1001',
            'asset_status' => 'Baik',
        ]);
    }

    public function test_manager_cannot_create_asset_with_disposed_status(): void
    {
        $this->createAssetTables();
        $this->createManager();

        $response = $this->withSession($this->managerSession())
            ->from(route('asset.index'))
            ->post(route('asset.store'), [
                ...$this->assetOwnerInput(),
                'asset_ID' => 'ICT-2007',
                'asset_name' => 'Komputer pejabat',
                'asset_category' => 'Hardware_Accessories',
                'asset_type' => 'Desktop',
                'brand' => 'Acer',
                'asset_cost' => '3000.00',
                'asset_status' => 'Dilupuskan',
                'date_received' => '2025-01-20',
            ]);

        $response->assertRedirect(route('asset.index'));
        $response->assertSessionHasErrors(['asset_status']);
        $this->assertDatabaseMissing('asset', ['asset_ID' => 'ICT-2007']);
    }

    public function test_manager_can_edit_an_existing_asset_with_a_supported_status(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createAsset();
        DB::table('asset')
            ->where('asset_ID', 'ICT-1001')
            ->update(['asset_status' => 'Baik']);

        $response = $this->withSession($this->managerSession())
            ->put(route('asset.update', ['assetId' => 'ICT-1001']), [
                'asset_name' => 'Komputer pejabat dikemas kini',
                'asset_type' => 'Desktop',
                'brand' => 'Acer',
                'asset_cost' => '3000.00',
                'asset_status' => 'Baik',
                'date_received' => '2025-01-20',
            ]);

        $response->assertRedirect(route('asset.index').'#asset-row-'.bin2hex('ICT-1001'));
        $this->assertDatabaseHas('asset', [
            'asset_ID' => 'ICT-1001',
            'asset_name' => 'Komputer pejabat dikemas kini',
            'asset_status' => 'Baik',
        ]);
    }

    public function test_manager_can_update_server_details_when_all_complaints_are_completed(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createCategorizedAsset('ICT-SERVER-COMPLETED-UPDATE', 'server');
        DB::table('asset')
            ->where('asset_ID', 'ICT-SERVER-COMPLETED-UPDATE')
            ->update(['asset_status' => 'Bermasalah']);
        DB::table('servers')->insert([
            'asset_ID' => 'ICT-SERVER-COMPLETED-UPDATE',
            'server_status' => 'Bermasalah',
            'server_performance' => 'Baik',
            'server_OS' => 'Linux',
        ]);
        $complaintId = $this->createComplaint(
            'ICT-SERVER-COMPLETED-UPDATE',
            'Aduan pelayan selesai'
        );
        $this->createMaintenance($complaintId, 'ICT-SERVER-COMPLETED-UPDATE', 'Selesai');
        $latestComplaintId = $this->createComplaint(
            'ICT-SERVER-COMPLETED-UPDATE',
            'Aduan pelayan kedua selesai'
        );
        $this->createMaintenance($latestComplaintId, 'ICT-SERVER-COMPLETED-UPDATE', 'Selesai');

        $response = $this->withSession($this->managerSession())->put(
            route('asset.update', ['assetId' => 'ICT-SERVER-COMPLETED-UPDATE']),
            [
                ...$this->assetOwnerInput(),
                'asset_name' => 'Pelayan dikemas kini',
                'asset_category' => 'server',
                'server_OS' => 'Linux',
                'server_performance' => 'Baik',
                'asset_cost' => '1200.00',
                'asset_status' => 'Baik',
                'date_received' => '2026-10-01',
            ]
        );

        $response->assertRedirect(
            route('asset.index', ['category' => 'server'])
                .'#asset-row-'.bin2hex('ICT-SERVER-COMPLETED-UPDATE')
        );
        $response->assertSessionHas('success', 'Maklumat aset berjaya dikemaskini.');
        $this->assertDatabaseHas('asset', [
            'asset_ID' => 'ICT-SERVER-COMPLETED-UPDATE',
            'asset_name' => 'Pelayan dikemas kini',
            'asset_status' => 'Baik',
            'date_received' => '2026-10-01',
        ]);
        $this->assertDatabaseHas('servers', [
            'asset_ID' => 'ICT-SERVER-COMPLETED-UPDATE',
            'server_status' => 'Baik',
        ]);
    }

    public function test_manager_can_update_network_details_when_all_complaints_are_completed(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createCategorizedAsset('ICT-NETWORK-COMPLETED-UPDATE', 'network');
        DB::table('asset')
            ->where('asset_ID', 'ICT-NETWORK-COMPLETED-UPDATE')
            ->update(['asset_status' => 'Bermasalah']);
        DB::table('network')->insert([
            'asset_ID' => 'ICT-NETWORK-COMPLETED-UPDATE',
            'hardware_type' => 'Switch',
            'hardware_status' => 'Bermasalah',
        ]);
        $complaintId = $this->createComplaint(
            'ICT-NETWORK-COMPLETED-UPDATE',
            'Aduan rangkaian selesai'
        );
        $this->createMaintenance($complaintId, 'ICT-NETWORK-COMPLETED-UPDATE', 'Selesai');
        $latestComplaintId = $this->createComplaint(
            'ICT-NETWORK-COMPLETED-UPDATE',
            'Aduan rangkaian kedua selesai'
        );
        $this->createMaintenance($latestComplaintId, 'ICT-NETWORK-COMPLETED-UPDATE', 'Selesai');

        $response = $this->withSession($this->managerSession())->put(
            route('asset.update', ['assetId' => 'ICT-NETWORK-COMPLETED-UPDATE']),
            [
                ...$this->assetOwnerInput(),
                'asset_name' => 'Rangkaian dikemas kini',
                'asset_category' => 'network',
                'hardware_type' => 'Router',
                'hardware_status' => 'Baik',
                'asset_cost' => '1200.00',
                'date_received' => '2026-10-01',
            ]
        );

        $response->assertRedirect(
            route('asset.index', ['category' => 'network'])
                .'#asset-row-'.bin2hex('ICT-NETWORK-COMPLETED-UPDATE')
        );
        $response->assertSessionHas('success', 'Maklumat aset berjaya dikemaskini.');
        $this->assertDatabaseHas('asset', [
            'asset_ID' => 'ICT-NETWORK-COMPLETED-UPDATE',
            'asset_name' => 'Rangkaian dikemas kini',
            'asset_status' => 'Baik',
            'date_received' => '2026-10-01',
        ]);
        $this->assertDatabaseHas('network', [
            'asset_ID' => 'ICT-NETWORK-COMPLETED-UPDATE',
            'hardware_type' => 'Router',
            'hardware_status' => 'Baik',
        ]);
    }

    #[TestWith([false])]
    #[TestWith([true])]
    public function test_asset_update_rejects_good_status_when_an_open_complaint_arrives_before_the_asset_is_locked(
        bool $hasCompletedComplaint
    ): void {
        $this->createAssetTables();
        $this->createManager();
        $this->createAsset();

        if ($hasCompletedComplaint) {
            $completedComplaintId = $this->createComplaint('ICT-1001', 'Aduan terdahulu');
            $this->createMaintenance($completedComplaintId, 'ICT-1001', 'Selesai');
        }

        $complaintAdded = false;
        // Aduan baharu masuk selepas semakan awal borang tetapi sebelum aset dikunci.
        DB::listen(function (QueryExecuted $query) use (&$complaintAdded): void {
            if ($complaintAdded || ! str_contains($query->sql, 'LOWER(TRIM(asset_type))')) {
                return;
            }

            $complaintAdded = true;
            $newComplaintId = $this->createComplaint('ICT-1001', 'Aduan baharu');
            $this->createMaintenance($newComplaintId, 'ICT-1001');
            DB::table('asset')->where('asset_ID', 'ICT-1001')->update(['asset_status' => 'Bermasalah']);
        });

        $response = $this->withSession($this->managerSession())
            ->from(route('asset.index'))
            ->put(route('asset.update', ['assetId' => 'ICT-1001']), [
                ...$this->assetOwnerInput(),
                'asset_name' => 'Nama tidak patut disimpan',
                'asset_type' => 'Desktop',
                'asset_cost' => '3000.00',
                'asset_status' => 'Baik',
                'date_received' => '2025-01-20',
            ]);

        $this->assertTrue($complaintAdded);
        $response->assertRedirect(route('asset.index'));
        $response->assertSessionHasErrors([
            'asset_status' => 'Status aset tidak boleh ditukar kepada Baik selagi aduan belum selesai.',
        ]);
        $this->assertDatabaseHas('asset', [
            'asset_ID' => 'ICT-1001',
            'asset_name' => 'Komputer pejabat',
            'asset_status' => 'Bermasalah',
        ]);
        $this->assertDatabaseHas('maintenance', [
            'asset_ID' => 'ICT-1001',
            'm_status' => 'Baru',
        ]);
    }

    public function test_manager_cannot_mark_server_good_while_a_complaint_is_open(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createCategorizedAsset('ICT-SERVER-OPEN-UPDATE', 'server');
        DB::table('asset')
            ->where('asset_ID', 'ICT-SERVER-OPEN-UPDATE')
            ->update(['asset_status' => 'Bermasalah']);
        DB::table('servers')->insert([
            'asset_ID' => 'ICT-SERVER-OPEN-UPDATE',
            'server_status' => 'Bermasalah',
            'server_performance' => 'Baik',
            'server_OS' => 'Linux',
        ]);
        $complaintId = $this->createComplaint(
            'ICT-SERVER-OPEN-UPDATE',
            'Aduan pelayan belum selesai'
        );
        $this->createMaintenance($complaintId, 'ICT-SERVER-OPEN-UPDATE', 'Dalam Proses Penyelenggaraan');
        $latestComplaintId = $this->createComplaint(
            'ICT-SERVER-OPEN-UPDATE',
            'Aduan pelayan kedua selesai'
        );
        $this->createMaintenance($latestComplaintId, 'ICT-SERVER-OPEN-UPDATE', 'Selesai');

        $response = $this->withSession($this->managerSession())
            ->from(route('asset.index'))
            ->put(route('asset.update', ['assetId' => 'ICT-SERVER-OPEN-UPDATE']), [
                ...$this->assetOwnerInput(),
                'asset_name' => 'Pelayan tidak sepatutnya dikemas kini',
                'asset_category' => 'server',
                'server_OS' => 'Linux',
                'server_performance' => 'Baik',
                'asset_cost' => '1200.00',
                'asset_status' => 'Baik',
                'date_received' => '2026-10-01',
            ]);

        $response->assertRedirect(route('asset.index'));
        $response->assertSessionHasErrors('asset_status');
        $this->assertDatabaseHas('asset', [
            'asset_ID' => 'ICT-SERVER-OPEN-UPDATE',
            'asset_name' => 'Aset ICT-SERVER-OPEN-UPDATE',
            'asset_status' => 'Bermasalah',
        ]);
    }

    public function test_manager_cannot_mark_network_good_while_a_complaint_is_open(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createCategorizedAsset('ICT-NETWORK-OPEN-UPDATE', 'network');
        DB::table('asset')
            ->where('asset_ID', 'ICT-NETWORK-OPEN-UPDATE')
            ->update(['asset_status' => 'Bermasalah']);
        DB::table('network')->insert([
            'asset_ID' => 'ICT-NETWORK-OPEN-UPDATE',
            'hardware_type' => 'Switch',
            'hardware_status' => 'Bermasalah',
        ]);
        $complaintId = $this->createComplaint(
            'ICT-NETWORK-OPEN-UPDATE',
            'Aduan rangkaian belum selesai'
        );
        $this->createMaintenance($complaintId, 'ICT-NETWORK-OPEN-UPDATE', 'Dalam Proses Penyelenggaraan');
        $latestComplaintId = $this->createComplaint(
            'ICT-NETWORK-OPEN-UPDATE',
            'Aduan rangkaian kedua selesai'
        );
        $this->createMaintenance($latestComplaintId, 'ICT-NETWORK-OPEN-UPDATE', 'Selesai');

        $response = $this->withSession($this->managerSession())
            ->from(route('asset.index'))
            ->put(route('asset.update', ['assetId' => 'ICT-NETWORK-OPEN-UPDATE']), [
                ...$this->assetOwnerInput(),
                'asset_name' => 'Rangkaian tidak sepatutnya dikemas kini',
                'asset_category' => 'network',
                'hardware_type' => 'Router',
                'hardware_status' => 'Baik',
                'asset_cost' => '1200.00',
                'date_received' => '2026-10-01',
            ]);

        $response->assertRedirect(route('asset.index'));
        $response->assertSessionHasErrors('hardware_status');
        $this->assertDatabaseHas('asset', [
            'asset_ID' => 'ICT-NETWORK-OPEN-UPDATE',
            'asset_name' => 'Aset ICT-NETWORK-OPEN-UPDATE',
            'asset_status' => 'Bermasalah',
        ]);
        $this->assertDatabaseHas('network', [
            'asset_ID' => 'ICT-NETWORK-OPEN-UPDATE',
            'hardware_status' => 'Bermasalah',
        ]);
    }

    public function test_manager_cannot_complete_asset_without_a_complaint(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createAsset();

        $response = $this->withSession($this->managerSession())
            ->from(route('asset.index'))
            ->put(route('asset.update', ['assetId' => 'ICT-1001']), [
                'asset_name' => 'Komputer pejabat',
                'asset_type' => 'Desktop',
                'brand' => 'Acer',
                'asset_cost' => '3000.00',
                'asset_status' => 'Selesai',
                'date_received' => '2025-01-20',
            ]);

        $response->assertRedirect(route('asset.index'));
        $response->assertSessionHasErrors('asset_status');
        $this->assertDatabaseHas('asset', [
            'asset_ID' => 'ICT-1001',
            'asset_status' => 'Baik',
        ]);
        $this->assertDatabaseCount('maintenance', 0);
    }

    public function test_manager_can_set_asset_and_complaint_status_to_damaged(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createAsset();
        $complaintId = $this->createComplaint('ICT-1001', 'Komputer rosak');
        $maintenanceId = $this->createMaintenance(
            $complaintId,
            'ICT-1001',
            'Dalam Proses Penyelenggaraan'
        );

        $response = $this->withSession($this->managerSession())
            ->from(route('asset.index'))
            ->put(route('asset.update', ['assetId' => 'ICT-1001']), [
                'asset_name' => 'Komputer pejabat',
                'asset_type' => 'Desktop',
                'brand' => 'Acer',
                'asset_cost' => '3000.00',
                'asset_status' => 'Dalam Penyelenggaraan',
                'maintenance_record_id' => $maintenanceId,
                'm_date' => '2026-10-18',
                'm_cost' => '0.00',
                'estimated_m_cost' => '450.00',
                'date_received' => '2025-01-20',
                'return_category' => 'Hardware_Accessories',
                'return_q' => 'ICT-1001',
                'return_page' => 2,
            ]);

        $response->assertRedirect(
            route('asset.index', [
                'q' => 'ICT-1001',
                'page' => 2,
            ]).'#asset-row-'.bin2hex('ICT-1001')
        );
        $this->assertDatabaseHas('maintenance', [
            'm_ID' => $maintenanceId,
            'm_status' => 'Dalam Proses Penyelenggaraan',
        ]);
        $this->assertDatabaseHas('asset', [
            'asset_ID' => 'ICT-1001',
            'asset_status' => 'Dalam Penyelenggaraan',
        ]);
    }

    public function test_asset_status_follows_open_complaint_when_newer_complaint_is_completed(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createAsset();
        $selectedComplaintId = $this->createComplaint('ICT-1001', 'Komputer perlahan');
        $otherComplaintId = $this->createComplaint('ICT-1001', 'Skrin berkelip');
        $selectedMaintenanceId = $this->createMaintenance($selectedComplaintId, 'ICT-1001');
        $otherMaintenanceId = $this->createMaintenance(
            $otherComplaintId,
            'ICT-1001',
            'Selesai'
        );

        $response = $this->withSession($this->managerSession())
            ->from(route('asset.index'))
            ->put(route('asset.update', ['assetId' => 'ICT-1001']), [
                'asset_name' => 'Komputer pejabat',
                'asset_type' => 'Desktop',
                'brand' => 'Acer',
                'asset_cost' => '3000.00',
                'asset_status' => 'Dalam Penyelenggaraan',
                'maintenance_record_id' => $selectedMaintenanceId,
                'm_date' => '2026-10-12',
                'm_cost' => '0.00',
                'estimated_m_cost' => '450.00',
                'date_received' => '2025-01-20',
            ]);

        $response->assertRedirect(route('asset.index').'#asset-row-'.bin2hex('ICT-1001'));
        $response->assertSessionHas('success', 'Maklumat aset berjaya dikemaskini.');
        $this->assertDatabaseHas('maintenance', [
            'm_ID' => $selectedMaintenanceId,
            'm_status' => 'Dalam Proses Penyelenggaraan',
        ]);
        $this->assertDatabaseHas('maintenance', [
            'm_ID' => $otherMaintenanceId,
            'm_status' => 'Selesai',
        ]);
        $this->assertDatabaseHas('maintenance_status_history', [
            'maintenance_id' => $selectedMaintenanceId,
            'status_from' => 'Baru',
            'status_to' => 'Dalam Proses Penyelenggaraan',
            'Staff_ID' => 1,
        ]);
        $this->assertDatabaseHas('asset', [
            'asset_ID' => 'ICT-1001',
            'asset_status' => 'Dalam Penyelenggaraan',
        ]);
    }

    public function test_asset_update_keeps_general_status_problematic_with_two_open_complaints(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createAsset();
        $selectedComplaintId = $this->createComplaint('ICT-1001', 'Komputer perlahan');
        $otherComplaintId = $this->createComplaint('ICT-1001', 'Skrin berkelip');
        $selectedMaintenanceId = $this->createMaintenance($selectedComplaintId, 'ICT-1001', 'Baru');
        $otherMaintenanceId = $this->createMaintenance($otherComplaintId, 'ICT-1001', 'Dalam Proses Gantian');

        $response = $this->withSession($this->managerSession())->put(
            route('asset.update', ['assetId' => 'ICT-1001']),
            [
                'asset_name' => 'Komputer pejabat',
                'asset_type' => 'Desktop',
                'brand' => 'Acer',
                'asset_cost' => '3000.00',
                'asset_status' => 'Dalam Penyelenggaraan',
                'maintenance_record_id' => $selectedMaintenanceId,
                'm_date' => '2026-10-12',
                'm_cost' => '0.00',
                'estimated_m_cost' => '450.00',
                'date_received' => '2025-01-20',
            ]
        );

        $response->assertSessionHas('success', 'Maklumat aset berjaya dikemaskini.');
        $this->assertDatabaseHas('asset', ['asset_ID' => 'ICT-1001', 'asset_status' => 'Bermasalah']);
        $this->assertDatabaseHas('maintenance', ['m_ID' => $selectedMaintenanceId, 'm_status' => 'Dalam Proses Penyelenggaraan']);
        $this->assertDatabaseHas('maintenance', ['m_ID' => $otherMaintenanceId, 'm_status' => 'Dalam Proses Gantian']);
    }

    public function test_completing_selected_complaint_keeps_asset_open_when_another_complaint_remains(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createAsset();
        $selectedComplaintId = $this->createComplaint('ICT-1001', 'Komputer perlahan');
        $otherComplaintId = $this->createComplaint('ICT-1001', 'Skrin berkelip');
        $selectedMaintenanceId = $this->createMaintenance(
            $selectedComplaintId,
            'ICT-1001',
            'Dalam Proses Penyelenggaraan'
        );
        $otherMaintenanceId = $this->createMaintenance($otherComplaintId, 'ICT-1001');

        $response = $this->withSession($this->managerSession())
            ->from(route('asset.index'))
            ->put(route('asset.update', ['assetId' => 'ICT-1001']), [
                'asset_name' => 'Komputer pejabat',
                'asset_type' => 'Desktop',
                'brand' => 'Acer',
                'asset_cost' => '3000.00',
                'asset_status' => 'Selesai',
                'maintenance_record_id' => $selectedMaintenanceId,
                'm_date' => '2026-10-18',
                'm_cost' => '0.00',
                'estimated_m_cost' => '450.00',
                'staff_review' => 'Penyelenggaraan selesai dan diuji.',
                'date_received' => '2025-01-20',
            ]);

        $response->assertRedirect(route('asset.index').'#asset-row-'.bin2hex('ICT-1001'));
        $this->assertDatabaseHas('maintenance', [
            'm_ID' => $selectedMaintenanceId,
            'm_status' => 'Selesai',
            'm_date' => '2026-10-18',
        ]);
        $this->assertDatabaseHas('maintenance', [
            'm_ID' => $otherMaintenanceId,
            'm_status' => 'Baru',
        ]);
        $this->assertDatabaseHas('maintenance_status_history', [
            'maintenance_id' => $selectedMaintenanceId,
            'status_from' => 'Dalam Proses Penyelenggaraan',
            'status_to' => 'Selesai',
            'Staff_ID' => 1,
        ]);
        $this->assertDatabaseHas('asset', [
            'asset_ID' => 'ICT-1001',
            'asset_status' => 'Bermasalah',
        ]);
    }

    public function test_asset_status_update_syncs_the_selected_current_complaint_and_asset(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createAsset();
        $completedComplaintId = $this->createComplaint('ICT-1001', 'Aduan terdahulu');
        $currentComplaintId = $this->createComplaint('ICT-1001', 'Aduan semasa');
        $this->createMaintenance($completedComplaintId, 'ICT-1001', 'Selesai');
        $currentMaintenanceId = $this->createMaintenance(
            $currentComplaintId,
            'ICT-1001',
            'Dalam Proses Penyelenggaraan'
        );
        DB::table('asset')
            ->where('asset_ID', 'ICT-1001')
            ->update(['asset_status' => 'Dalam Penyelenggaraan']);

        $response = $this->withSession($this->managerSession())
            ->from(route('asset.index'))
            ->put(route('asset.update', ['assetId' => 'ICT-1001']), [
                'asset_name' => 'Komputer pejabat',
                'asset_type' => 'Desktop',
                'brand' => 'Acer',
                'asset_cost' => '3000.00',
                'asset_status' => 'Selesai',
                'maintenance_record_id' => $currentMaintenanceId,
                'm_date' => '2026-10-30',
                'm_cost' => '0.00',
                'estimated_m_cost' => '450.00',
                'staff_review' => 'Penyelenggaraan selesai dan diuji.',
                'date_received' => '2025-01-20',
            ]);

        $response->assertRedirect(route('asset.index').'#asset-row-'.bin2hex('ICT-1001'));
        $response->assertSessionHas('success', 'Maklumat aset berjaya dikemaskini.');
        $this->assertDatabaseHas('maintenance', [
            'm_ID' => $currentMaintenanceId,
            'm_status' => 'Selesai',
            'm_date' => '2026-10-30',
        ]);
        $this->assertDatabaseHas('asset', [
            'asset_ID' => 'ICT-1001',
            'asset_status' => 'Baik',
        ]);
        $this->assertDatabaseHas('maintenance_status_history', [
            'maintenance_id' => $currentMaintenanceId,
            'status_from' => 'Dalam Proses Penyelenggaraan',
            'status_to' => 'Selesai',
        ]);
    }

    public function test_asset_update_schedules_the_selected_complaint_and_records_its_date(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createAsset();
        $complaintId = $this->createComplaint('ICT-1001', 'Aduan untuk dijadualkan');
        $maintenanceId = $this->createMaintenance($complaintId, 'ICT-1001', 'Baru');

        $response = $this->withSession($this->managerSession())
            ->from(route('asset.index'))
            ->put(route('asset.update', ['assetId' => 'ICT-1001']), [
                'asset_name' => 'Komputer pejabat',
                'asset_type' => 'Desktop',
                'brand' => 'Acer',
                'asset_cost' => '3000.00',
                'asset_status' => 'Bermasalah',
                'maintenance_record_id' => $maintenanceId,
                'maintenance_status' => 'Akan dijadualkan',
                'scheduled_date' => '2026-11-20',
                'date_received' => '2025-01-20',
            ]);

        $response->assertRedirect(route('asset.index').'#asset-row-'.bin2hex('ICT-1001'));
        $this->assertDatabaseHas('maintenance', [
            'm_ID' => $maintenanceId,
            'm_status' => 'Akan dijadualkan',
        ]);
        $this->assertDatabaseHas('asset', [
            'asset_ID' => 'ICT-1001',
            'asset_status' => 'Bermasalah',
        ]);
        $this->assertDatabaseHas('maintenance_status_history', [
            'maintenance_id' => $maintenanceId,
            'status_from' => 'Baru',
            'status_to' => 'Akan dijadualkan',
            'scheduled_date_to' => '2026-11-20',
        ]);
    }

    public function test_asset_update_requires_a_scheduled_date_for_a_scheduled_complaint(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createAsset();
        $complaintId = $this->createComplaint('ICT-1001', 'Aduan tanpa tarikh jadual');
        $maintenanceId = $this->createMaintenance($complaintId, 'ICT-1001', 'Baru');

        $response = $this->withSession($this->managerSession())
            ->from(route('asset.index'))
            ->put(route('asset.update', ['assetId' => 'ICT-1001']), [
                'asset_name' => 'Komputer pejabat',
                'asset_type' => 'Desktop',
                'brand' => 'Acer',
                'asset_cost' => '3000.00',
                'asset_status' => 'Bermasalah',
                'maintenance_record_id' => $maintenanceId,
                'maintenance_status' => 'Akan dijadualkan',
                'date_received' => '2025-01-20',
            ]);

        $response->assertSessionHasErrors('scheduled_date');
        $this->assertDatabaseHas('maintenance', [
            'm_ID' => $maintenanceId,
            'm_status' => 'Baru',
        ]);
        $this->assertDatabaseCount('maintenance_status_history', 0);
    }

    public function test_asset_status_cannot_be_reverted_to_problematic_after_maintenance_starts(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createAsset();
        $complaintId = $this->createComplaint('ICT-1001', 'Komputer rosak');
        $maintenanceId = $this->createMaintenance(
            $complaintId,
            'ICT-1001',
            'Dalam Proses Penyelenggaraan'
        );
        DB::table('asset')
            ->where('asset_ID', 'ICT-1001')
            ->update(['asset_status' => 'Dalam Penyelenggaraan']);

        $response = $this->withSession($this->managerSession())
            ->from(route('asset.index'))
            ->put(route('asset.update', ['assetId' => 'ICT-1001']), [
                'asset_name' => 'Komputer pejabat',
                'asset_type' => 'Desktop',
                'brand' => 'Acer',
                'asset_cost' => '3000.00',
                'asset_status' => 'Bermasalah',
                'maintenance_record_id' => $maintenanceId,
                'date_received' => '2025-01-20',
            ]);

        $response->assertRedirect(route('asset.index'));
        $response->assertSessionHasErrors([
            'asset_status' => "Status aduan sekarang ialah 'Dalam Proses Penyelenggaraan', anda tidak dibenarkan menukar terus ke 'Baru'. Status seterusnya yang dibenarkan ialah: Dilupuskan, Dalam Proses Gantian, Selesai.",
        ]);
        $this->assertDatabaseHas('maintenance', [
            'm_ID' => $maintenanceId,
            'm_status' => 'Dalam Proses Penyelenggaraan',
        ]);
        $this->assertDatabaseHas('asset', [
            'asset_ID' => 'ICT-1001',
            'asset_status' => 'Dalam Penyelenggaraan',
        ]);
        $this->assertDatabaseCount('maintenance_status_history', 0);
    }

    public function test_manager_cannot_skip_complaint_status_transitions_from_asset_edit(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createAsset();
        $complaintId = $this->createComplaint('ICT-1001', 'Komputer perlahan');
        $maintenanceId = $this->createMaintenance($complaintId, 'ICT-1001');

        $response = $this->withSession($this->managerSession())
            ->from(route('asset.index'))
            ->put(route('asset.update', ['assetId' => 'ICT-1001']), [
                'asset_name' => 'Komputer pejabat',
                'asset_type' => 'Desktop',
                'brand' => 'Acer',
                'asset_cost' => '3000.00',
                'asset_status' => 'Dalam Gantian',
                'maintenance_record_id' => $maintenanceId,
                'date_received' => '2025-01-20',
            ]);

        $response->assertRedirect(route('asset.index'));
        $response->assertSessionHasErrors(['asset_status']);
        $this->assertDatabaseHas('maintenance', [
            'm_ID' => $maintenanceId,
            'm_status' => 'Baru',
        ]);
        $this->assertDatabaseHas('asset', [
            'asset_ID' => 'ICT-1001',
            'asset_status' => 'Baik',
        ]);
        $this->assertDatabaseCount('maintenance_status_history', 0);
    }

    public function test_manager_cannot_sync_complaint_for_disposed_asset(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createAsset();
        DB::table('asset')
            ->where('asset_ID', 'ICT-1001')
            ->update(['asset_status' => 'Dilupuskan']);
        $complaintId = $this->createComplaint('ICT-1001', 'Komputer perlahan');
        $maintenanceId = $this->createMaintenance($complaintId, 'ICT-1001');

        $response = $this->withSession($this->managerSession())
            ->from(route('asset.index'))
            ->put(route('asset.update', ['assetId' => 'ICT-1001']), [
                'asset_name' => 'Komputer pejabat',
                'asset_type' => 'Desktop',
                'brand' => 'Acer',
                'asset_cost' => '3000.00',
                'asset_status' => 'Dalam Penyelenggaraan',
                'maintenance_record_id' => $maintenanceId,
                'm_date' => '2026-10-18',
                'm_cost' => '0.00',
                'estimated_m_cost' => '450.00',
                'date_received' => '2025-01-20',
            ]);

        $response->assertRedirect(route('asset.index'));
        $response->assertSessionHasErrors(['asset_status']);
        $this->assertDatabaseHas('asset', [
            'asset_ID' => 'ICT-1001',
            'asset_status' => 'Dilupuskan',
        ]);
        $this->assertDatabaseHas('maintenance', [
            'm_ID' => $maintenanceId,
            'm_status' => 'Baru',
        ]);
        $this->assertDatabaseCount('maintenance_status_history', 0);
    }

    public function test_completing_last_complaint_changes_active_asset_to_good(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createAsset();
        $complaintId = $this->createComplaint('ICT-1001', 'Komputer perlahan');
        $maintenanceId = $this->createMaintenance(
            $complaintId,
            'ICT-1001',
            'Dalam Proses Gantian'
        );

        $response = $this->withSession($this->managerSession())
            ->from(route('asset.index'))
            ->put(route('asset.update', ['assetId' => 'ICT-1001']), [
                'asset_name' => 'Komputer pejabat',
                'asset_type' => 'Desktop',
                'brand' => 'Acer',
                'asset_cost' => '3000.00',
                'asset_status' => 'Selesai',
                'maintenance_record_id' => $maintenanceId,
                'm_date' => '2026-10-18',
                'm_cost' => '0.00',
                'estimated_m_cost' => '450.00',
                'staff_review' => 'Penyelenggaraan selesai dan diuji.',
                'date_received' => '2025-01-20',
            ]);

        $response->assertRedirect(route('asset.index').'#asset-row-'.bin2hex('ICT-1001'));
        $this->assertDatabaseHas('maintenance', [
            'm_ID' => $maintenanceId,
            'm_status' => 'Selesai',
            'm_date' => '2026-10-18',
        ]);
        $this->assertDatabaseHas('asset', [
            'asset_ID' => 'ICT-1001',
            'asset_status' => 'Baik',
        ]);
    }

    public function test_network_maintenance_status_updates_selected_complaint_and_records_history(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createCategorizedAsset('ICT-2004', 'network');
        $complaintId = $this->createComplaint('ICT-2004', 'Router tidak stabil');
        $maintenanceId = $this->createMaintenance($complaintId, 'ICT-2004');

        $response = $this->withSession($this->managerSession())
            ->from(route('asset.index'))
            ->put(route('asset.update', ['assetId' => 'ICT-2004']), [
                'asset_name' => 'Aset ICT-2004',
                'asset_category' => 'network',
                'asset_cost' => '1000.00',
                'hardware_status' => 'Dalam Penyelenggaraan',
                'hardware_type' => 'Router',
                'maintenance_record_id' => $maintenanceId,
                'm_date' => '2026-10-18',
                'm_cost' => '0.00',
                'estimated_m_cost' => '450.00',
                'date_received' => '2025-01-20',
            ]);

        $response->assertRedirect(
            route('asset.index', ['category' => 'network']).'#asset-row-'.bin2hex('ICT-2004')
        );
        $this->assertDatabaseHas('network', [
            'asset_ID' => 'ICT-2004',
            'hardware_status' => 'Dalam Penyelenggaraan',
        ]);
        $this->assertDatabaseHas('asset', [
            'asset_ID' => 'ICT-2004',
            'asset_status' => 'Dalam Penyelenggaraan',
        ]);
        $this->assertDatabaseHas('maintenance', [
            'm_ID' => $maintenanceId,
            'm_status' => 'Dalam Proses Penyelenggaraan',
        ]);
        $this->assertDatabaseHas('maintenance_status_history', [
            'maintenance_id' => $maintenanceId,
            'change_type' => 'status_and_details',
            'status_from' => 'Baru',
            'status_to' => 'Dalam Proses Penyelenggaraan',
        ]);
        $this->assertDatabaseCount('maintenance_status_history', 1);
    }

    public function test_network_cannot_be_set_to_problematic_or_reopen_a_completed_complaint(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createCategorizedAsset('ICT-2005', 'network');
        DB::table('asset')
            ->where('asset_ID', 'ICT-2005')
            ->update(['asset_status' => 'Selesai']);
        DB::table('network')->insert([
            'asset_ID' => 'ICT-2005',
            'hardware_type' => 'Router',
            'hardware_status' => 'Selesai',
        ]);
        $complaintId = $this->createComplaint('ICT-2005', 'Router tidak stabil');
        $maintenanceId = $this->createMaintenance($complaintId, 'ICT-2005', 'Selesai');

        $response = $this->withSession($this->managerSession())
            ->from(route('asset.index'))
            ->put(route('asset.update', ['assetId' => 'ICT-2005']), [
                'asset_name' => 'Aset ICT-2005',
                'asset_category' => 'network',
                'asset_cost' => '1000.00',
                'hardware_status' => 'Bermasalah',
                'hardware_type' => 'Router',
                'maintenance_record_id' => $maintenanceId,
                'date_received' => '2025-01-20',
            ]);

        $response->assertSessionHasErrors('hardware_status');
        $this->assertDatabaseHas('network', [
            'asset_ID' => 'ICT-2005',
            'hardware_status' => 'Selesai',
        ]);
        $this->assertDatabaseHas('maintenance', [
            'm_ID' => $maintenanceId,
            'm_status' => 'Selesai',
        ]);
        $this->assertDatabaseCount('maintenance_status_history', 0);
    }

    public function test_network_cannot_change_status_after_selected_complaint_is_completed(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createCategorizedAsset('ICT-2006', 'network');
        DB::table('asset')
            ->where('asset_ID', 'ICT-2006')
            ->update(['asset_status' => 'Selesai']);
        DB::table('network')->insert([
            'asset_ID' => 'ICT-2006',
            'hardware_type' => 'Router',
            'hardware_status' => 'Selesai',
        ]);
        $complaintId = $this->createComplaint('ICT-2006', 'Router perlu diganti');
        $maintenanceId = $this->createMaintenance($complaintId, 'ICT-2006', 'Selesai');

        $response = $this->followingRedirects()->withSession($this->managerSession())
            ->from(route('asset.index'))
            ->put(route('asset.update', ['assetId' => 'ICT-2006']), [
                'asset_name' => 'Aset ICT-2006',
                'asset_category' => 'network',
                'asset_cost' => '1000.00',
                'hardware_status' => 'Dalam Gantian',
                'hardware_type' => 'Router',
                'maintenance_record_id' => $maintenanceId,
                'date_received' => '2025-01-20',
            ]);

        $response->assertSee('id="completedStatusErrorFallback"', false);
        $response->assertSee('Status aduan yang telah selesai tidak boleh diubah.');
        $response->assertSee('"assetValidationErrors":["Status aduan yang telah selesai tidak boleh diubah."]', false);
        $this->assertDatabaseHas('network', [
            'asset_ID' => 'ICT-2006',
            'hardware_status' => 'Selesai',
        ]);
        $this->assertDatabaseHas('maintenance', [
            'm_ID' => $maintenanceId,
            'm_status' => 'Selesai',
        ]);
        $this->assertDatabaseCount('maintenance_status_history', 0);
    }

    public function test_other_asset_validation_errors_remain_visible(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $response = $this->followingRedirects()->withSession($this->managerSession())
            ->from(route('asset.index'))
            ->post(route('asset.store'), []);

        $response->assertSee('wajib diisi.');
        $response->assertSee('class="status-message error" role="alert"', false);
        $response->assertDontSee('id="completedStatusErrorFallback"', false);
    }

    public function test_network_cannot_skip_complaint_status_transitions(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createCategorizedAsset('ICT-2007', 'network');
        DB::table('network')->insert([
            'asset_ID' => 'ICT-2007',
            'hardware_type' => 'Router',
            'hardware_status' => 'Baik',
        ]);
        $complaintId = $this->createComplaint('ICT-2007', 'Router rosak');
        $maintenanceId = $this->createMaintenance($complaintId, 'ICT-2007', 'Baru');

        $response = $this->withSession($this->managerSession())
            ->from(route('asset.index'))
            ->put(route('asset.update', ['assetId' => 'ICT-2007']), [
                'asset_name' => 'Aset ICT-2007',
                'asset_category' => 'network',
                'asset_cost' => '1000.00',
                'hardware_status' => 'Selesai',
                'hardware_type' => 'Router',
                'maintenance_record_id' => $maintenanceId,
                'm_date' => '2026-10-25',
                'm_cost' => '0.00',
                'estimated_m_cost' => '450.00',
                'staff_review' => 'Penyelenggaraan selesai dan diuji.',
                'date_received' => '2025-01-20',
            ]);

        $response->assertSessionHasErrors('hardware_status');
        $this->assertDatabaseHas('network', [
            'asset_ID' => 'ICT-2007',
            'hardware_status' => 'Baik',
        ]);
        $this->assertDatabaseHas('maintenance', [
            'm_ID' => $maintenanceId,
            'm_status' => 'Baru',
        ]);
        $this->assertDatabaseCount('maintenance_status_history', 0);
    }

    public function test_non_manager_cannot_update_asset(): void
    {
        $this->createAssetTables();
        $this->createStaff(1, 'Pegawai Teknologi Maklumat');
        $this->createAsset();

        $response = $this->withSession($this->staffSession(1))->put(
            route('asset.update', ['assetId' => 'ICT-1001']),
            [
                'asset_name' => 'Komputer baharu',
                'asset_type' => 'Desktop',
                'brand' => 'Dell',
                'asset_cost' => '3500.00',
                'asset_status' => 'Baik',
                'date_received' => '2026-10-01',
            ]
        );

        $response->assertForbidden();
        $this->assertDatabaseHas('asset', [
            'asset_ID' => 'ICT-1001',
            'asset_name' => 'Komputer pejabat',
        ]);
    }

    public function test_manager_can_delete_asset_without_related_records(): void
    {
        $this->createAssetTables();
        $this->createStaff(1, 'Juruteknik Komputer', 'Pentadbir');
        $this->createAsset();

        $response = $this->withSession($this->managerSession())
            ->post(route('asset.destroy'), [
                'aksi' => 'padam_aset',
                'asset_ID' => 'ICT-1001',
            ]);

        $response->assertRedirect(route('asset.index'));
        $response->assertSessionHas('success', 'Aset telah berjaya dipadam.');
        $this->assertDatabaseHas('asset', ['asset_ID' => 'ICT-1001', 'asset_status' => 'Dipadam']);
        $this->assertDatabaseHas('asset_deletions', ['asset_id' => 'ICT-1001', 'delete_by' => 1]);
        $this->get(route('asset.index'))->assertOk()->assertDontSee('ICT-1001');
        $this->put(route('asset.update', 'ICT-1001'))->assertNotFound();
        $this->post(route('asset.destroy'), [
            'aksi' => 'padam_aset', 'asset_ID' => 'ICT-1001',
        ])->assertNotFound();
        $this->assertDatabaseCount('asset_deletions', 1);
    }

    public function test_manager_stays_on_current_page_when_deleting_from_a_nonempty_page(): void
    {
        $this->createAssetTables();
        $this->createManager();

        for ($number = 1; $number <= 9; $number++) {
            $this->createAsset('ICT-'.str_pad((string) $number, 4, '0', STR_PAD_LEFT));
        }

        $response = $this->withSession($this->managerSession())
            ->post(route('asset.destroy'), [
                'aksi' => 'padam_aset',
                'asset_ID' => 'ICT-0001',
                'return_category' => 'Hardware_Accessories',
                'return_q' => 'ICT-',
                'return_page' => 2,
                'return_page_count' => 2,
            ]);

        $response->assertRedirect(route('asset.index', [
            'q' => 'ICT-',
            'page' => 2,
        ]));
        $this->assertDatabaseHas('asset', ['asset_ID' => 'ICT-0001', 'asset_status' => 'Dipadam']);
    }

    public function test_asset_delete_accepts_more_than_ten_visible_rows_and_preserves_list_options(): void
    {
        $this->createAssetTables();
        $this->createManager();

        for ($number = 1; $number <= 36; $number++) {
            $this->createAsset(sprintf('ICT-%04d', $number));
        }

        $this->withSession($this->managerSession())
            ->post(route('asset.destroy'), [
                'aksi' => 'padam_aset',
                'asset_ID' => 'ICT-0026',
                'return_category' => 'Hardware_Accessories',
                'return_q' => 'ICT-',
                'return_page' => 2,
                'return_page_count' => 11,
                'return_sort' => 'asc',
                'return_per_page' => 25,
            ])
            ->assertRedirect(route('asset.index', ['q' => 'ICT-', 'page' => 2, 'sort' => 'asc', 'per_page' => 25]));

        $this->assertDatabaseHas('asset', ['asset_ID' => 'ICT-0026', 'asset_status' => 'Dipadam']);
    }

    public function test_manager_returns_to_previous_page_when_deleting_only_asset_on_last_page(): void
    {
        $this->createAssetTables();
        $this->createManager();

        for ($number = 1; $number <= 8; $number++) {
            $this->createAsset('ICT-'.str_pad((string) $number, 4, '0', STR_PAD_LEFT));
        }

        $response = $this->withSession($this->managerSession())
            ->post(route('asset.destroy'), [
                'aksi' => 'padam_aset',
                'asset_ID' => 'ICT-0001',
                'return_category' => 'Hardware_Accessories',
                'return_q' => 'ICT-',
                'return_page' => 2,
                'return_page_count' => 1,
            ]);

        $response->assertRedirect(route('asset.index', [
            'q' => 'ICT-',
        ]));
        $this->assertDatabaseHas('asset', ['asset_ID' => 'ICT-0001', 'asset_status' => 'Dipadam']);
    }

    public function test_manager_can_delete_asset_from_a_stale_delete_form(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createAsset();

        $response = $this->withSession($this->managerSession())->delete(
            route('asset.destroy.legacy'),
            [
                'aksi' => 'padam_aset',
                'asset_ID' => 'ICT-1001',
            ]
        );

        $response->assertRedirect(route('asset.index'));
        $response->assertSessionHas('success', 'Aset telah berjaya dipadam.');
        $this->assertDatabaseHas('asset', ['asset_ID' => 'ICT-1001', 'asset_status' => 'Dipadam']);
    }

    public function test_asset_save_remains_successful_when_live_update_fails(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createAsset();
        $assetDeletedBeforeBroadcast = false;
        Event::listen(AssetInventoryUpdated::class, static function () use (&$assetDeletedBeforeBroadcast): void {
            $assetDeletedBeforeBroadcast = DB::table('asset_deletions')->where('asset_id', 'ICT-1001')->exists();

            throw new RuntimeException('Reverb tidak tersedia.');
        });

        $response = $this->withSession($this->managerSession())->post(route('asset.destroy'), [
            'aksi' => 'padam_aset',
            'asset_ID' => 'ICT-1001',
        ]);

        $response->assertSessionHas('success', 'Aset telah berjaya dipadam.');
        $this->assertTrue($assetDeletedBeforeBroadcast);
        $this->assertDatabaseHas('asset', ['asset_ID' => 'ICT-1001', 'asset_status' => 'Dipadam']);
    }

    public function test_manager_can_delete_asset_with_maintenance_without_complaint(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createAsset();
        DB::table('maintenance')->insert(['asset_ID' => 'ICT-1001']);
        Event::fake([AssetInventoryUpdated::class]);

        $response = $this->withSession($this->managerSession())
            ->post(route('asset.destroy'), [
                'aksi' => 'padam_aset',
                'asset_ID' => 'ICT-1001',
            ]);

        $response->assertRedirect(route('asset.index'));
        $response->assertSessionHas('success', 'Aset telah berjaya dipadam.');
        $this->assertDatabaseHas('asset', ['asset_ID' => 'ICT-1001', 'asset_status' => 'Dipadam']);
        $this->assertDatabaseHas('maintenance', ['asset_ID' => 'ICT-1001']);
        Event::assertDispatchedTimes(AssetInventoryUpdated::class, 1);
    }

    public function test_manager_can_delete_new_categorized_assets_without_complaints(): void
    {
        $this->createAssetTables();
        $this->createManager();

        $this->createCategorizedAsset('ICT-NETWORK', 'network');
        DB::table('network')->insert([
            'asset_ID' => 'ICT-NETWORK',
            'hardware_type' => 'Switch',
            'hardware_status' => 'Baik',
        ]);

        $this->createCategorizedAsset('ICT-SERVER', 'server');
        DB::table('servers')->insert([
            'asset_ID' => 'ICT-SERVER',
            'server_name' => 'Pelayan ujian',
        ]);

        $this->createCategorizedAsset('ICT-LICENSE', 'license');
        $licenseId = DB::table('license')->insertGetId([
            'license_name' => 'Lesen ujian',
        ]);
        DB::table('asset_license')->insert([
            'asset_ID' => 'ICT-LICENSE',
            'License_ID' => $licenseId,
        ]);

        foreach (['ICT-NETWORK', 'ICT-SERVER', 'ICT-LICENSE'] as $assetId) {
            $response = $this->withSession($this->managerSession())
                ->post(route('asset.destroy'), [
                    'aksi' => 'padam_aset',
                    'asset_ID' => $assetId,
                ]);

            $response->assertSessionHas('success', 'Aset telah berjaya dipadam.');
            $this->assertDatabaseHas('asset', ['asset_ID' => $assetId, 'asset_status' => 'Dipadam']);
        }

        $this->assertDatabaseHas('network', ['asset_ID' => 'ICT-NETWORK']);
        $this->assertDatabaseHas('servers', ['asset_ID' => 'ICT-SERVER']);
        $this->assertDatabaseHas('asset_license', ['asset_ID' => 'ICT-LICENSE']);
        $this->assertDatabaseHas('license', ['License_ID' => $licenseId]);
    }

    public function test_asset_status_is_rolled_back_if_the_deletion_audit_cannot_be_saved(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createAsset();
        DB::table('asset_deletions')->insert([
            'asset_id' => 'ICT-1001', 'delete_by' => 1, 'delete_at' => now(),
        ]);
        $status = DB::table('asset')->where('asset_ID', 'ICT-1001')->value('asset_status');

        $this->withSession($this->managerSession())->post(route('asset.destroy'), [
            'aksi' => 'padam_aset', 'asset_ID' => 'ICT-1001',
        ])->assertSessionHasErrors('asset');

        $this->assertDatabaseHas('asset', ['asset_ID' => 'ICT-1001', 'asset_status' => $status]);
        $this->assertDatabaseCount('asset_deletions', 1);
    }

    public function test_manager_cannot_delete_asset_with_a_complaint(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createAsset();
        $this->createComplaint('ICT-1001', 'Aduan komputer');
        Event::fake([AssetInventoryUpdated::class]);

        $response = $this->followingRedirects()
            ->withSession($this->managerSession())
            ->from(route('asset.index'))
            ->post(route('asset.destroy'), [
                'aksi' => 'padam_aset',
                'asset_ID' => 'ICT-1001',
            ]);

        $response->assertSee('"assetDeleteError":"Aset tidak boleh dipadam kerana sudah mempunyai rekod aduan dan penyelenggaraan."', false);
        $response->assertSee('"assetDeleteErrorTitle":"Padam aset gagal"', false);
        $response->assertSee('Aset tidak boleh dipadam kerana sudah mempunyai rekod aduan dan penyelenggaraan.');
        $response->assertDontSee('status-message error', false);
        $this->assertDatabaseHas('asset', ['asset_ID' => 'ICT-1001']);
        Event::assertNotDispatched(AssetInventoryUpdated::class);
    }

    public function test_legacy_disposed_asset_without_disposal_details_cannot_be_deleted(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createAsset();
        DB::table('asset')->where('asset_ID', 'ICT-1001')->update(['asset_status' => 'Dilupuskan']);

        $this->withSession($this->managerSession())
            ->post(route('asset.destroy'), ['aksi' => 'padam_aset', 'asset_ID' => 'ICT-1001'])
            ->assertSessionHasErrors(['asset' => 'Aset tidak boleh dipadam kerana mempunyai rekod pelupusan.'])
            ->assertSessionHas('asset_delete_error_title', 'Kemaskini gagal');

        $this->assertDatabaseHas('asset', ['asset_ID' => 'ICT-1001', 'asset_status' => 'Dilupuskan']);
        $this->assertDatabaseCount('asset_disposals', 0);
    }

    public function test_asset_deletion_rechecks_complaints_inside_the_transaction(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createAsset();

        // Simulasikan aduan yang tiba tepat sebelum pemadaman membaca rekod aset.
        Event::listen(TransactionBeginning::class, function (): void {
            $complaint = $this->createComplaint('ICT-1001', 'Aduan baharu');
            $this->createMaintenance($complaint, 'ICT-1001', 'Baru');
        });

        $this->withSession($this->managerSession())
            ->post(route('asset.destroy'), ['aksi' => 'padam_aset', 'asset_ID' => 'ICT-1001'])
            ->assertSessionHasErrors(['asset' => 'Aset tidak boleh dipadam kerana sudah mempunyai rekod aduan dan penyelenggaraan.']);

        $this->assertDatabaseHas('asset', ['asset_ID' => 'ICT-1001']);
        $this->assertDatabaseHas('complaint', ['asset_ID' => 'ICT-1001', 'c_title' => 'Aduan baharu']);
        $this->assertDatabaseHas('maintenance', ['asset_ID' => 'ICT-1001', 'm_status' => 'Baru']);
    }

    public function test_asset_year_counts_and_category_counts_follow_the_selected_year(): void
    {
        $this->travelTo('2026-12-28');
        $this->createAssetTables();
        $this->createManager();

        foreach (['M-1', 'M-2', 'M-3'] as $id) {
            $this->createCategorizedAsset($id);
        }

        $this->createCategorizedAsset('N-1', 'network');
        $this->createCategorizedAsset('L-1', 'license');
        $this->createCategorizedAsset('OLD-DELETED');

        DB::table('asset')
            ->where('asset_ID', 'OLD-DELETED')
            ->update(['asset_status' => 'Dipadam']);

        $this->createCategorizedAsset('NEW-MAIN');

        DB::table('asset')
            ->where('asset_ID', 'NEW-MAIN')
            ->update(['date_received' => '2026-01-01']);

        $response = $this->withSession($this->managerSession())
            ->get(route('asset.index', ['year' => '2025']), [
                'X-Requested-With' => 'XMLHttpRequest',
            ]);

        $response->assertOk()
            ->assertViewHas('jumlahAsetMengikutKategori', [
                'Hardware_Accessories' => 3,
                'network' => 1,
                'server' => 0,
                'license' => 1,
            ])
            ->assertViewHas(
                'jumlahAsetMengikutTahun',
                fn (array $counts): bool => (int) $counts[2025] === 5
                    && (int) $counts[2026] === 1
            )
            ->assertSee('>2025 (5)</option>', false)
            ->assertSee(
                'id="assetCategoryCount-Hardware_Accessories" class="asset-tab-count" data-live-search-value>(3)',
                false
            );

        $this->withSession($this->managerSession())
            ->get(route('asset.index'))
            ->assertViewHas('jumlahAsetMengikutKategori', [
                'Hardware_Accessories' => 4,
                'network' => 1,
                'server' => 0,
                'license' => 1,
            ]);

        $this->withSession($this->managerSession())
            ->get(route('asset.index', ['year' => '2025']), [
                'X-Requested-With' => 'XMLHttpRequest',
                'X-Portal-Live-Refresh' => '1',
            ])
            ->assertOk()
            ->assertSee('id="assetYearCount-2025"', false)
            ->assertSee('id="assetCategoryCount-Hardware_Accessories"', false);
    }

    public function test_asset_year_options_start_at_oldest_asset_and_include_new_year(): void
    {
        $this->travelTo('2026-12-31 12:00:00');
        $this->createAssetTables();
        $this->createManager();
        $this->createAsset();
        DB::table('asset')->update(['date_received' => '2024-03-01']);

        $this->withSession($this->managerSession())
            ->get(route('asset.index'))
            ->assertViewHas('tahunPilihan', [2024, 2025, 2026]);

        $this->travelTo('2027-01-01 00:00:01');

        $this->withSession($this->managerSession())
            ->get(route('asset.index'))
            ->assertViewHas('tahunPilihan', [2024, 2025, 2026, 2027]);
    }

    public function test_asset_year_filter_includes_boundaries_and_keeps_year_across_pages_and_tabs(): void
    {
        $this->travelTo('2027-06-01');
        $this->createAssetTables();
        $this->createManager();

        foreach (range(1, 9) as $number) {
            $this->createAsset('IN-'.$number);
        }
        DB::table('asset')->update(['date_received' => '2026-01-01']);
        DB::table('asset')->where('asset_ID', 'IN-9')->update(['date_received' => '2026-12-31']);
        $this->createAsset('OUT-BEFORE');
        $this->createAsset('OUT-AFTER');
        DB::table('asset')->where('asset_ID', 'OUT-AFTER')->update(['date_received' => '2027-01-01']);

        $response = $this->withSession($this->managerSession())
            ->get(route('asset.index', ['year' => '2026']));

        $response->assertOk()
            ->assertViewHas('assets', fn ($assets): bool => $assets->total() === 9
                && str_contains($assets->url(2), 'year=2026'))
            ->assertSee('data-asset-list-year="2026"', false)
            ->assertSee(e(route('asset.index', ['category' => 'network', 'year' => '2026'])), false);
    }

    #[TestWith(['1999'])]
    #[TestWith(['abc'])]
    public function test_asset_year_outside_options_shows_all_years(string $year): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createAsset();

        $this->withSession($this->managerSession())
            ->get(route('asset.index', ['year' => $year]))
            ->assertOk()
            ->assertViewHas('tahunDipilih', 'all')
            ->assertViewHas('assets', fn ($assets): bool => $assets->total() === 1);
    }

    public function test_asset_delete_returns_to_selected_year_and_column_sort(): void
    {
        $this->createAssetTables();
        $this->createManager();
        $this->createAsset();

        $this->withSession($this->managerSession())
            ->post(route('asset.destroy'), [
                'aksi' => 'padam_aset',
                'asset_ID' => 'ICT-1001',
                'return_category' => 'Hardware_Accessories',
                'return_year' => '2025',
                'return_sort' => 'desc',
                'return_sort_by' => 'name',
            ])
            ->assertRedirect(route('asset.index', ['sort' => 'desc', 'sort_by' => 'name', 'year' => '2025']));
    }

    private function createAssetTables(): void
    {
        Schema::create('staff', function (Blueprint $table): void {
            $table->string('Staff_Role')->default('Staf');
            $table->unsignedInteger('Staff_ID')->primary();
            $table->string('Staff_Name');
            $table->string('Staff_Position');
            $table->string('Staff_Status');
        });

        Schema::create('asset', function (Blueprint $table): void {
            $table->string('asset_ID')->primary();
            $table->string('asset_name');
            $table->string('asset_type');
            $table->string('asset_category')->default('Hardware_Accessories');
            $table->string('asset_owner', 100)->nullable();
            $table->string('asset_sub_unit', 100)->nullable();
            $table->string('brand')->nullable();
            $table->decimal('asset_cost', 10, 2)->nullable();
            $table->decimal('asset_m_grandtotal', 14, 2)->default(0);
            $table->string('asset_status')->nullable();
            $table->date('date_received')->nullable();
            $table->unsignedInteger('Staff_ID');
        });

        (require database_path('migrations/2026_11_18_084238_create_asset_disposals_table.php'))->up();
        (require database_path('migrations/2026_12_21_112032_create_asset_deletions_table.php'))->up();

        Schema::create('complaint', function (Blueprint $table): void {
            $table->increments('c_ID');
            $table->string('nama')->nullable();
            $table->string('department')->nullable();
            $table->string('c_reporter_position', 100)->nullable();
            $table->string('c_title')->nullable();
            $table->text('c_description')->nullable();
            $table->dateTime('c_date')->nullable();
            $table->date('c_damage_date')->nullable();
            $table->string('asset_ID');
        });

        Schema::create('servers', function (Blueprint $table): void {
            $table->increments('server_ID');
            $table->string('server_name')->nullable();
            $table->string('server_status')->nullable();
            $table->date('receive_date')->nullable();
            $table->string('server_performance')->nullable();
            $table->dateTime('last_update')->nullable();
            $table->string('server_OS')->nullable();
            $table->decimal('server_cost', 10, 2)->nullable();
            $table->string('asset_ID')->unique();
        });

        Schema::create('network', function (Blueprint $table): void {
            $table->increments('network_ID');
            $table->string('ip_address')->nullable();
            $table->string('hardware_type')->nullable();
            $table->string('hardware_status')->nullable();
            $table->string('asset_ID')->unique();
            $table->decimal('hardware_price', 10, 2)->nullable();
        });

        Schema::create('license', function (Blueprint $table): void {
            $table->increments('License_ID');
            $table->string('license_name');
            $table->string('license_status')->nullable();
            $table->decimal('license_price', 10, 2)->nullable();
            $table->date('expiration_date')->nullable();
        });

        Schema::create('asset_license', function (Blueprint $table): void {
            $table->bigIncrements('asset_license_ID');
            $table->string('asset_ID');
            $table->unsignedInteger('License_ID')->nullable();
            $table->date('tarikh_pasang')->nullable();
            $table->dateTime('renew_at')->nullable();
            $table->decimal('amount_paid', 10, 2)->nullable();
            $table->date('license_expiration_date')->nullable();
        });

        Schema::create('maintenance', function (Blueprint $table): void {
            $table->increments('m_ID');
            $table->unsignedInteger('c_ID')->nullable();
            $table->text('m_description')->nullable();
            $table->string('asset_ID');
            $table->decimal('m_cost', 10, 2)->nullable();
            $table->decimal('previous_m_total', 14, 2)->nullable();
            $table->decimal('estimated_m_cost', 10, 2)->nullable();
            $table->date('m_date')->nullable();
            $table->string('m_status')->default('Baru');
            $table->string('m_type')->default('ringan');
            $table->unsignedInteger('Staff_ID')->nullable();
            $table->text('staff_review')->nullable();
            $table->unsignedInteger('staff_review_by')->nullable();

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

        Schema::create('notification', function (Blueprint $table): void {
            $table->increments('Notification_ID');
            $table->string('Notification_title');
            $table->string('Notification_desc');
            $table->dateTime('notification_date')->nullable();
            $table->unsignedInteger('c_ID')->nullable();
            $table->string('asset_ID')->nullable();
        });

        Schema::create('staff_notification', function (Blueprint $table): void {
            $table->unsignedInteger('Staff_ID');
            $table->unsignedInteger('Notification_ID');
            $table->dateTime('read_at')->nullable();
        });

        Schema::create('notice', function (Blueprint $table): void {
            $table->increments('Notice_ID');
            $table->string('Notice_name');
            $table->text('Notice_Description');
            $table->string('Notice_type');
            $table->dateTime('Notice_date')->nullable();
        });

        Schema::create('staff_notice', function (Blueprint $table): void {
            $table->unsignedInteger('Staff_ID');
            $table->unsignedInteger('Notice_ID');
            $table->string('isRead');
        });
    }

    private function createManager(): void
    {
        $this->createStaff(1, 'Ketua Unit Teknologi Maklumat', 'Pentadbir Utama');
    }

    private function createStaff(int $staffId, string $position, string $role = 'Staf'): void
    {
        DB::table('staff')->insert([
            'Staff_ID' => $staffId,
            'Staff_Name' => 'Staff '.$staffId,
            'Staff_Position' => $position,
            'Staff_Role' => $role,
            'Staff_Status' => 'Aktif',
        ]);
    }

    private function createAsset(string $assetId = 'ICT-1001'): void
    {
        DB::table('asset')->insert([
            'asset_ID' => $assetId,
            'asset_name' => $assetId === 'ICT-1001'
                ? 'Komputer pejabat'
                : 'Komputer pejabat '.$assetId,
            'asset_type' => 'Desktop',
            'asset_category' => 'Hardware_Accessories',
            'asset_owner' => 'Pemilik Ujian',
            'asset_sub_unit' => 'Unit Ujian',
            'brand' => 'Acer',
            'asset_cost' => 3000,
            'asset_status' => 'Baik',
            'date_received' => '2025-01-20',
            'Staff_ID' => 1,
        ]);
    }

    private function createComplaint(string $assetId, string $title): int
    {
        return DB::table('complaint')->insertGetId([
            'c_title' => $title,
            'c_date' => '2026-10-01 10:00:00',
            'asset_ID' => $assetId,
        ]);
    }

    private function createMaintenance(
        int $complaintId,
        string $assetId,
        string $status = 'Baru'
    ): int {
        return DB::table('maintenance')->insertGetId([
            'c_ID' => $complaintId,
            'asset_ID' => $assetId,
            'm_status' => $status,
        ]);
    }

    private function createCategorizedAsset(string $assetId, string $category = 'Hardware_Accessories'): void
    {
        DB::table('asset')->insert([
            'asset_ID' => $assetId,
            'asset_name' => 'Aset '.$assetId,
            'asset_type' => match ($category) {
                'network' => 'Rangkaian',
                'server' => 'Server',
                'license' => 'Lesen Perisian',
                default => 'Peranti',
            },
            'asset_category' => $category,
            'asset_owner' => 'Pemilik Ujian',
            'asset_sub_unit' => 'Unit Ujian',
            'brand' => null,
            'asset_cost' => 1000,
            'asset_status' => 'Baik',
            'date_received' => '2025-01-20',
            'Staff_ID' => 1,
        ]);
    }

    /**
     * @return array{asset_owner: string, asset_sub_unit: string}
     */
    private function assetOwnerInput(): array
    {
        return [
            'asset_owner' => 'Pemilik Ujian',
            'asset_sub_unit' => 'Unit Ujian',
        ];
    }

    /**
     * @return array{Staff_ID: int, last_activity: int}
     */
    private function managerSession(): array
    {
        return $this->staffSession(1);
    }

    /**
     * @return array{Staff_ID: int, last_activity: int}
     */
    private function staffSession(int $staffId): array
    {
        return [
            'Staff_ID' => $staffId,
            'last_activity' => time(),
        ];
    }
}
