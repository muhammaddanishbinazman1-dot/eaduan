<?php

namespace Tests\Feature;

use Barryvdh\DomPDF\Facade\Pdf;
use DOMDocument;
use DOMXPath;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class GeneratedReportTest extends TestCase
{
    public function test_report_shows_saved_asset_owner_and_completed_maintenance_date(): void
    {
        $this->createTables();
        $this->seedData();
        DB::table('asset')->where('asset_ID', 'PC1')->update(['asset_owner' => 'Pemilik <asal>']);
        DB::table('maintenance')->where('m_ID', 2)->update(['m_date' => '2026-11-05']);

        $session = ['Staff_ID' => 1, 'last_activity' => time()];
        $this->withSession($session)->post(route('report.generated.store'), [
            'name' => 'Laporan',
            'form_type' => 'KEW.PA-10',
            'asset_id' => 'PC1',
            'complaint_id' => 1,
        ]);
        DB::table('asset')->where('asset_ID', 'PC1')->update(['asset_owner' => 'Pemilik baharu']);
        DB::table('maintenance')->where('m_ID', 2)->update(['m_date' => '2026-11-10']);

        $this->withSession($session)->get(route('report.generated.show', 1))
            ->assertSee('<td class="field-number">3.</td><td class="field-label">Pengguna Terakhir</td><td class="field-colon">:</td><td class="field-value">Pemilik &lt;asal&gt;</td>', false)
            ->assertSee('<td class="field-number">13.</td><td class="field-label">Tarikh</td><td class="field-colon">:</td><td class="field-value">05/11/2026</td>', false)
            ->assertDontSee('Pemilik baharu');

        $pdfViewData = null;
        View::composer('report.print', function ($view) use (&$pdfViewData): void {
            $pdfViewData = $view->getData();
        });
        $this->withSession($session)->get(route('report.generated.download', 1))->assertOk();
        $html = view('report.print', $pdfViewData)->render();
        $this->assertStringContainsString('Pemilik &lt;asal&gt;', $html);
        $this->assertStringContainsString('05/11/2026', $html);
    }

    public function test_report_does_not_show_a_maintenance_date_before_completion(): void
    {
        $this->createTables();
        $this->seedData();
        DB::table('maintenance')->where('m_ID', 2)->update([
            'm_status' => 'Dalam Proses Penyelenggaraan',
            'm_date' => '2026-11-05',
        ]);

        $session = ['Staff_ID' => 1, 'last_activity' => time()];
        $this->withSession($session)->post(route('report.generated.store'), [
            'name' => 'Laporan',
            'form_type' => 'KEW.PA-10',
            'asset_id' => 'PC1',
            'complaint_id' => 1,
        ]);

        $this->withSession($session)->get(route('report.generated.show', 1))
            ->assertSee('<td class="field-number">3.</td><td class="field-label">Pengguna Terakhir</td><td class="field-colon">:</td><td class="field-value">Tidak direkodkan</td>', false)
            ->assertSee('<td class="field-number">13.</td><td class="field-label">Tarikh</td><td class="field-colon">:</td><td class="field-value">Tidak direkodkan</td>', false);
    }

    public function test_report_saves_a_snapshot_of_the_selected_complaint_and_can_be_printed(): void
    {
        $this->createTables();
        $this->seedData();

        $response = $this->withSession(['Staff_ID' => 1, 'last_activity' => time()])
            ->post(route('report.generated.store'), [
                'name' => 'Laporan <ujian>',
                'form_type' => 'KEW.PA-10',
                'asset_id' => 'PC1',
                'complaint_id' => 1,
            ]);

        $response->assertRedirect(route('report.index', ['section' => 'laporan']));
        $this->assertDatabaseHas('generated_reports', ['name' => 'Laporan <ujian>', 'created_by' => 1]);
        DB::table('complaint')->where('c_ID', 1)->update([
            'c_description' => 'Diubah kemudian',
            'c_date' => '2026-11-03 15:30:00',
        ]);
        DB::table('maintenance')->where('m_ID', 2)->update(['m_cost' => 99]);

        $this->withSession(['Staff_ID' => 1, 'last_activity' => time()])
            ->get(route('report.generated.show', 1))
            ->assertSee('Laporan &lt;ujian&gt;', false)
            ->assertSee('Dijana pada:')
            ->assertDontSee('Nama laporan:')
            ->assertDontSee('Kod aduan:')
            ->assertSee('Kerosakan asal')
            ->assertDontSee('Diubah kemudian')
            ->assertSee('<td class="field-number">7.</td><td class="field-label">Tarikh</td><td class="field-colon">:</td><td class="field-value">01/11/2026</td>', false)
            ->assertSee('<td class="field-number">13.</td><td class="field-label">Tarikh</td><td class="field-colon">:</td><td class="field-value">Tidak direkodkan</td>', false)
            ->assertSee('Bahagian I (Untuk diisi oleh Pengadu)')
            ->assertSee('Bahagian II (Untuk diisi oleh Pegawai Aset/ Pegawai Teknikal)')
            ->assertSee('Bahagian III (Keputusan Ketua Jabatan/ Bahagian/ Seksyen/ Unit)')
            ->assertSee('Diluluskan/ Tidak Diluluskan*')
            ->assertSee('Nota: * Potong mana yang tidak berkenaan.')
            ->assertSee('alt="Logo Majlis Daerah Marang"', false)
            ->assertSeeInOrder([
                'Jenis Aset', 'Nombor Siri Pendaftaran Aset/ Komponen', 'Pengguna Terakhir',
                'Tarikh Kerosakan', 'Perihal Kerosakan', 'Nama Dan Jawatan',
                'Jumlah Kos Penyelenggaraan Terdahulu', 'Anggaran Kos Penyelenggaraan',
                'Syor Dan Ulasan', 'Nama Dan Jawatan', 'Diluluskan/ Tidak Diluluskan*',
                'Ulasan:', 'Tandatangan', 'Nama:', 'Jawatan:', 'Tarikh:',
            ])
            ->assertDontSee('DRAF')
            ->assertDontSee('Maklumat sistem:');
    }

    public function test_new_report_uses_current_cost_for_open_complaint_and_saved_cost_for_completed_complaint(): void
    {
        $this->createTables();
        $this->seedData();
        DB::table('asset')->insert(['asset_ID' => 'PC2', 'asset_name' => 'Komputer lain']);
        DB::table('complaint')->insert([
            ['c_ID' => 2, 'asset_ID' => 'PC1', 'c_title' => 'Aduan lain', 'c_description' => 'Kos berasingan', 'nama' => 'Pengadu'],
            ['c_ID' => 3, 'asset_ID' => 'PC2', 'c_title' => 'Aset lain', 'c_description' => 'Kos aset lain', 'nama' => 'Pengadu'],
        ]);
        DB::table('maintenance')->insert([
            ['c_ID' => 2, 'asset_ID' => 'PC1', 'm_cost' => 872, 'm_status' => 'Dalam Proses Penyelenggaraan'],
            ['c_ID' => 3, 'asset_ID' => 'PC2', 'm_cost' => 75, 'm_status' => 'Dalam Proses Penyelenggaraan'],
        ]);
        DB::table('asset')->where('asset_ID', 'PC1')->update(['asset_m_grandtotal' => 900]);
        DB::table('maintenance')->where('m_ID', 2)->update([
            'm_status' => 'Dalam Proses Penyelenggaraan', 'previous_m_total' => 500,
        ]);
        $this->withSession(['Staff_ID' => 1, 'last_activity' => time()]);
        $report = ['name' => 'Laporan', 'form_type' => 'KEW.PA-10', 'asset_id' => 'PC1', 'complaint_id' => 1];

        $this->post(route('report.generated.store'), $report)->assertSessionHasNoErrors();
        DB::table('maintenance')->where('c_ID', 2)->update(['m_cost' => 1022]);
        DB::table('asset')->where('asset_ID', 'PC1')->update(['asset_m_grandtotal' => 1050]);
        DB::table('maintenance')->where('m_ID', 2)->update(['m_status' => 'Selesai']);
        $this->post(route('report.generated.store'), $report)->assertSessionHasNoErrors();

        $costCell = '<td class="field-label">Jumlah Kos Penyelenggaraan Terdahulu</td><td class="field-colon">:</td><td class="field-value">';
        $this->get(route('report.generated.show', 1))->assertSee($costCell.'RM 872.00</td>', false);
        $this->get(route('report.generated.show', 2))->assertSee($costCell.'RM 500.00</td>', false);
        $this->post(route('report.generated.store'), [...$report, 'asset_id' => 'PC2', 'complaint_id' => 3])->assertSessionHasNoErrors();
        $this->get(route('report.generated.show', 3))->assertSee($costCell.'RM 0.00</td>', false);
    }

    public function test_it_rejects_an_aduan_that_does_not_belong_to_the_selected_asset(): void
    {
        $this->createTables();
        $this->seedData();

        $response = $this->withSession(['Staff_ID' => 1, 'last_activity' => time()])
            ->post(route('report.generated.store'), [
                'name' => 'Laporan',
                'form_type' => 'KEW.PA-10',
                'asset_id' => 'LAIN',
                'complaint_id' => 1,
            ]);

        $response->assertSessionHasErrors(['complaint_id' => 'Aduan tidak sepadan dengan aset yang dipilih.']);
        $this->assertDatabaseCount('generated_reports', 0);
    }

    public function test_it_rejects_missing_or_unsupported_report_inputs(): void
    {
        $this->createTables();
        $this->seedData();

        $response = $this->withSession(['Staff_ID' => 1, 'last_activity' => time()])
            ->post(route('report.generated.store'), ['form_type' => 'lain']);

        $response->assertSessionHasErrors(['name', 'form_type']);
        $this->assertDatabaseCount('generated_reports', 0);
    }

    public function test_filled_form_requires_asset_and_complaint_selection(): void
    {
        $this->createTables();
        $this->seedData();

        $response = $this->withSession(['Staff_ID' => 1, 'last_activity' => time()])
            ->post(route('report.generated.store'), [
                'name' => 'Laporan diisi',
                'form_type' => 'KEW.PA-10',
            ]);

        $response->assertSessionHasErrors([
            'asset_id' => 'Pilih aset untuk borang yang diisi.',
            'complaint_id' => 'Pilih aduan untuk borang yang diisi.',
        ]);
        $this->assertDatabaseCount('generated_reports', 0);
    }

    public function test_blank_form_can_be_generated_without_auto_filled_details(): void
    {
        $this->createTables();
        $this->seedData();

        $this->withSession(['Staff_ID' => 1, 'last_activity' => time()])
            ->post(route('report.generated.store'), [
                'name' => 'Laporan kosong',
                'form_type' => 'KEW.PA-10(Kosong)',
            ])->assertRedirect(route('report.index', ['section' => 'laporan']));

        $this->assertDatabaseHas('generated_reports', [
            'name' => 'Laporan kosong',
            'form_type' => 'KEW.PA-10(Kosong)',
            'created_by' => 1,
        ]);

        $this->withSession(['Staff_ID' => 1, 'last_activity' => time()])
            ->get(route('report.generated.show', 1))
            ->assertDontSee('Nama laporan:')
            ->assertDontSee('Dijana pada:')
            ->assertDontSee('Kod aduan:')
            ->assertSee('<td class="field-number">1.</td><td class="field-label">Jenis Aset</td><td class="field-colon">:</td><td class="field-value"></td>', false)
            ->assertSee('<td class="field-number">13.</td><td class="field-label">Tarikh</td><td class="field-colon">:</td><td class="field-value"></td>', false);
    }

    public function test_only_primary_administrator_can_delete_reports_and_staff_can_view_them(): void
    {
        $this->createTables();
        $this->seedData();
        $session = ['Staff_ID' => 1, 'last_activity' => time()];
        $data = ['name' => 'Laporan peranan', 'form_type' => 'KEW.PA-10(Kosong)'];

        DB::table('staff')->where('Staff_ID', 1)->update(['Staff_Role' => 'Pentadbir']);
        $this->withSession($session)->post(route('report.generated.store'), $data)->assertSessionHasNoErrors();
        $this->delete(route('report.generated.destroy', 1))->assertForbidden();

        DB::table('staff')->where('Staff_ID', 1)->update(['Staff_Role' => 'Staf']);
        $this->get(route('report.generated.show', 1))->assertOk();
        $this->post(route('report.generated.store'), $data)->assertForbidden();
        $this->delete(route('report.generated.destroy', 1))->assertForbidden();
        $this->assertDatabaseCount('generated_reports', 1);

        DB::table('staff')->where('Staff_ID', 1)->update(['Staff_Role' => 'Pentadbir Utama']);
        $this->delete(route('report.generated.destroy', 1))->assertRedirect();
        $this->assertDatabaseCount('generated_reports', 0);
    }

    public function test_report_endpoints_require_a_staff_session(): void
    {
        $this->get(route('report.generated.show', 1))->assertRedirect(route('login.form'));
        $this->get(route('report.generated.download', 1))->assertRedirect(route('login.form'));
        $this->post(route('report.generated.store'))->assertRedirect(route('login.form'));
    }

    public function test_download_uses_saved_snapshot_and_returns_a_pdf(): void
    {
        $this->createTables();
        $this->seedData();
        $this->withSession(['Staff_ID' => 1, 'last_activity' => time()])
            ->post(route('report.generated.store'), [
                'name' => 'Laporan asal',
                'form_type' => 'KEW.PA-10',
                'asset_id' => 'PC1',
                'complaint_id' => 1,
            ]);
        DB::table('complaint')->where('c_ID', 1)->update(['c_description' => 'Diubah kemudian']);

        $pdfViewData = null;
        View::composer('report.print', function ($view) use (&$pdfViewData): void {
            $pdfViewData = $view->getData();
        });

        $response = $this->withSession(['Staff_ID' => 1, 'last_activity' => time()])
            ->get(route('report.generated.download', 1));

        $response->assertOk()
            ->assertDownload('Laporan asal.pdf')
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->assertStringStartsWith('%PDF-', $response->getContent());
        $this->assertStringContainsString('/Subtype /Image', $response->getContent());
        $this->assertSame('Kerosakan asal', $pdfViewData['details']->c_description);

        $html = view('report.print', $pdfViewData)->render();
        $this->assertStringNotContainsString('DRAF', $html);
        $this->assertStringNotContainsString('Maklumat sistem:', $html);
        $this->assertStringContainsString('<td class="field-number">7.</td><td class="field-label">Tarikh</td><td class="field-colon">:</td><td class="field-value">01/11/2026</td>', $html);
        $this->assertStringContainsString('data:image/png;base64,', $html);
        $this->assertStringNotContainsString('onclick="window.print()"', $html);

        $standardViewData = $pdfViewData;
        $standardViewData['details'] = clone $pdfViewData['details'];
        $standardViewData['details']->c_description = 'Pencetak tidak dapat digunakan selepas pemeriksaan.';
        $standardViewData['details']->staff_review = 'Pembaikan diperlukan.';
        $standardViewData['details']->reviewer_name = 'Pegawai Teknologi Maklumat';
        $standardViewData['details']->reviewer_position = 'Ketua Unit Teknologi Maklumat';
        $standardPdf = Pdf::loadView('report.print', $standardViewData)->setPaper('a4');
        $document = $standardPdf->getDomPDF();
        $noteBottom = null;
        $columnPositions = ['field-label' => [], 'field-value' => []];
        $document->setCallbacks([[
            'event' => 'end_frame',
            'f' => function ($frame) use (&$noteBottom, &$columnPositions): void {
                $node = $frame->get_node();
                if ($node->nodeName === 'p' && str_contains($node->textContent, 'Nota: * Potong')) {
                    $noteBottom = $frame->get_position('y') + $frame->get_margin_height();
                }
                if ($node->nodeName === 'td' && isset($columnPositions[$node->getAttribute('class')])) {
                    $columnPositions[$node->getAttribute('class')][] = $frame->get_position('x');
                }
            },
        ]]);
        $standardPdf->render();
        // Satu baris tambahan disediakan untuk tandatangan pengadu.
        $this->assertCount(13, $columnPositions['field-label']);
        $this->assertCount(13, $columnPositions['field-value']);
        $pageWidth = $document->getCanvas()->get_width();
        $this->assertLessThan($pageWidth * 0.1, max($columnPositions['field-label']));
        $this->assertGreaterThan($pageWidth * 0.4, min($columnPositions['field-value']));
        $this->assertLessThan($pageWidth * 0.52, max($columnPositions['field-value']));
        $this->assertNotNull($noteBottom);
        $this->assertSame(1, $document->getCanvas()->get_page_count());
        $pageHeight = $document->getCanvas()->get_height();
        $this->assertGreaterThan($pageHeight * 0.8, $noteBottom);
        $this->assertLessThan($pageHeight * 0.95, $noteBottom);

        $pdfViewData['details']->c_description = str_repeat('Komputer tidak dapat dihidupkan selepas pemeriksaan. ', 4);
        $pdfViewData['details']->staff_review = str_repeat('Ulasan pembaikan perlu direkodkan di unit ICT. ', 8);
        $pdf = Pdf::loadView('report.print', $pdfViewData)->setPaper('a4');
        $longReportHasNote = false;
        $longReportText = '';
        $pdf->getDomPDF()->setCallbacks([[
            'event' => 'end_frame',
            'f' => function ($frame) use (&$longReportHasNote, &$longReportText): void {
                $node = $frame->get_node();
                if ($node->nodeName === 'p' && str_contains($node->textContent, 'Nota: * Potong')) {
                    $longReportHasNote = true;
                }
                if ($frame->is_text_node()) {
                    $longReportText .= $node->nodeValue;
                }
            },
        ]]);
        $pdf->render();
        $this->assertTrue($longReportHasNote);
        $this->assertSame(4, substr_count($longReportText, 'Komputer'));
        $this->assertSame(8, substr_count($longReportText, 'pembaikan'));
        $this->assertSame(1, $pdf->getDomPDF()->getCanvas()->get_page_count());

        $fullViewData = $pdfViewData;
        $fullViewData['details'] = clone $pdfViewData['details'];
        $fullViewData['details']->c_description = str_repeat('A', 80).str_repeat('Z', 70);
        $fullViewData['details']->staff_review = substr(str_repeat('Ulasan pembaikan perlu direkodkan di unit ICT. ', 10), 0, 400);
        $fullViewData['details']->nama = substr(str_repeat('Nama Pengadu ', 8), 0, 100);
        $fullViewData['details']->c_reporter_position = substr(str_repeat('Jawatan Pengadu ', 7), 0, 100);
        $fullViewData['details']->reviewer_name = substr(str_repeat('Pegawai Penyelenggaraan ', 5), 0, 100);
        $fullViewData['details']->reviewer_position = substr(str_repeat('Teknologi Maklumat ', 3), 0, 50);
        $fullViewData['details']->asset_owner = substr(str_repeat('Pemilik Aset ', 8), 0, 100);
        $fullPdf = Pdf::loadView('report.print', $fullViewData)->setPaper('a4');
        $fullPdf->render();
        $this->assertSame(1, $fullPdf->getDomPDF()->getCanvas()->get_page_count());

        $blankViewData = $pdfViewData;
        $blankViewData['report'] = clone $pdfViewData['report'];
        $blankViewData['report']->form_type = 'KEW.PA-10(Kosong)';
        $blankPdf = Pdf::loadView('report.print', $blankViewData)->setPaper('a4');
        $blankPdf->render();
        $this->assertSame(1, $blankPdf->getDomPDF()->getCanvas()->get_page_count());
    }

    #[TestWith(['Laporan Kerosakan', 'Laporan Kerosakan.pdf'])]
    #[TestWith(['Laporan: PC/Monitor', 'Laporan- PC-Monitor.pdf'])]
    #[TestWith(['Laporan.pdf', 'Laporan.pdf'])]
    #[TestWith(['-Laporan-', '-Laporan-.pdf'])]
    #[TestWith(['.Laporan', '.Laporan.pdf'])]
    #[TestWith(['***', '---.pdf'])]
    #[TestWith(['...', 'Laporan-1.pdf'])]
    #[TestWith(['CON', 'Laporan-1-CON.pdf'])]
    public function test_download_uses_a_safe_report_name_as_the_filename(string $name, string $filename): void
    {
        $this->createTables();
        $this->seedData();
        $session = ['Staff_ID' => 1, 'last_activity' => time()];
        $this->withSession($session)->post(route('report.generated.store'), [
            'name' => $name,
            'form_type' => 'KEW.PA-10(Kosong)',
        ])->assertRedirect();

        $this->withSession($session)->get(route('report.generated.download', 1))
            ->assertDownload($filename);
    }

    public function test_download_preserves_unicode_report_names_in_the_filename_header(): void
    {
        $this->createTables();
        $this->seedData();
        $session = ['Staff_ID' => 1, 'last_activity' => time()];
        $this->withSession($session)->post(route('report.generated.store'), [
            'name' => 'Laporan Café',
            'form_type' => 'KEW.PA-10(Kosong)',
        ])->assertRedirect();

        $this->withSession($session)->get(route('report.generated.download', 1))
            ->assertDownload('Laporan Cafe.pdf')
            ->assertHeaderContains('Content-Disposition', "filename*=utf-8''Laporan%20Caf%C3%A9.pdf");
    }

    public function test_download_limits_long_multibyte_filenames_without_cutting_characters(): void
    {
        $this->createTables();
        $this->seedData();
        $session = ['Staff_ID' => 1, 'last_activity' => time()];
        $this->withSession($session)->post(route('report.generated.store'), [
            'name' => str_repeat('é', 100),
            'form_type' => 'KEW.PA-10(Kosong)',
        ])->assertRedirect();

        $this->withSession($session)->get(route('report.generated.download', 1))
            ->assertDownload(str_repeat('e', 90).'.pdf')
            ->assertHeaderContains('Content-Disposition', "filename*=utf-8''".rawurlencode(str_repeat('é', 90).'.pdf'));
    }

    public function test_download_rejects_missing_and_non_numeric_reports(): void
    {
        $this->createTables();
        $this->seedData();

        $this->withSession(['Staff_ID' => 1, 'last_activity' => time()])
            ->get(route('report.generated.download', 999))->assertNotFound();
        $this->withSession(['Staff_ID' => 1, 'last_activity' => time()])
            ->get('/laporan-analisis/laporan/bukan-nombor/pdf')->assertNotFound();
    }

    public function test_report_shows_missing_complaint_submission_date_as_not_recorded(): void
    {
        $this->createTables();
        $this->seedData();
        DB::table('complaint')->where('c_ID', 1)->update(['c_date' => null]);

        $this->withSession(['Staff_ID' => 1, 'last_activity' => time()])
            ->post(route('report.generated.store'), [
                'name' => 'Laporan',
                'form_type' => 'KEW.PA-10',
                'asset_id' => 'PC1',
                'complaint_id' => 1,
            ]);

        $this->withSession(['Staff_ID' => 1, 'last_activity' => time()])
            ->get(route('report.generated.show', 1))
            ->assertSee('<td class="field-number">7.</td><td class="field-label">Tarikh</td><td class="field-colon">:</td><td class="field-value">Tidak direkodkan</td>', false);
    }

    public function test_blank_generator_panel_ignores_asset_and_complaint_selection(): void
    {
        $this->createTables();
        $this->seedData();
        $parameters = [
            'form_type' => 'KEW.PA-10(Kosong)',
            'asset_id' => 'PC1',
            'complaint_id' => 1,
        ];
        $this->withSession(['Staff_ID' => 1, 'last_activity' => time()]);

        $panel = $this->get(route('report.index', $parameters), [
            'X-Report-Fragment' => 'reportGenerator',
        ])->assertOk()->viewData('panel');

        $this->assertTrue($panel['isBlankForm']);
        $this->assertNull($panel['assetId']);
        $this->assertNull($panel['complaintId']);
        $this->assertNull($panel['details']);
        $this->assertTrue($panel['assets']->isEmpty());
        $this->assertTrue($panel['complaints']->isEmpty());
    }

    public function test_generator_lists_all_eligible_assets_in_the_dropdown(): void
    {
        $this->createTables();
        $this->seedData();

        foreach (range(1, 12) as $number) {
            $assetId = sprintf('QA-%02d', $number);
            DB::table('asset')->insert([
                'asset_ID' => $assetId,
                'asset_name' => $number === 12 ? 'Pengimbas Unit IT' : 'Komputer QA',
            ]);
            DB::table('complaint')->insert([
                'asset_ID' => $assetId, 'c_title' => 'Aduan ujian',
                'c_description' => 'Kerosakan ujian', 'nama' => 'Pengadu ujian',
            ]);
        }
        DB::table('asset')->insert(['asset_ID' => 'QA-99', 'asset_name' => 'Pengimbas tanpa aduan']);

        $fragment = ['X-Report-Fragment' => 'reportGenerator'];
        $this->withSession(['Staff_ID' => 1, 'last_activity' => time()]);
        $panel = $this->get(route('report.index'), $fragment)->assertOk()
            ->assertSee('name="asset_id"', false)
            ->assertSee('value="QA-12"', false)
            ->assertDontSee('Cari aset lain')
            ->assertDontSee('Pengimbas tanpa aduan')
            ->viewData('panel');

        $expected = ['PC1', ...array_map(static fn (int $number): string => sprintf('QA-%02d', $number), range(1, 12))];
        $this->assertSame($expected, $panel['assets']->pluck('asset_ID')->all());

        $complaintId = DB::table('complaint')->where('asset_ID', 'QA-12')->value('c_ID');
        $selected = $this->get(route('report.index', [
            'asset_search' => 'tiada hasil', 'asset_page' => 2,
            'asset_id' => 'QA-12', 'complaint_id' => $complaintId,
        ]), $fragment)->assertOk()->viewData('panel');

        $this->assertSame($expected, $selected['assets']->pluck('asset_ID')->all());
        $this->assertSame([$complaintId], $selected['complaints']->pluck('c_ID')->all());
        $this->assertSame($complaintId, $selected['details']->c_ID);
    }

    public function test_report_list_sorts_and_limits_records_without_changing_the_generator_selection(): void
    {
        $this->createTables();
        $this->seedData();

        foreach (range(1, 26) as $number) {
            DB::table('generated_reports')->insert([
                'name' => 'Laporan '.$number,
                'form_type' => 'KEW.PA-10(Kosong)',
                'snapshot' => '{}',
                'created_by' => 1,
                'created_at' => now(),
            ]);
        }

        $this->withSession(['Staff_ID' => 1, 'last_activity' => time()]);
        $fragment = ['X-Report-Fragment' => 'reportGenerator'];
        $options = ['section' => 'laporan', 'asset_id' => 'PC1', 'complaint_id' => 1, 'sort' => 'asc', 'per_page' => 25];
        $response = $this->get(route('report.index', $options), $fragment)->assertOk();
        $panel = $response->viewData('panel');
        $response->assertSee('form="report-list-filters"', false);
        $this->assertSame('PC1', $panel['assetId']);
        $this->assertEquals(1, $panel['complaintId']);
        $this->assertSame(range(1, 25), $panel['reports']->pluck('id')->all());
        $this->assertSame(route('report.index', ['section' => 'laporan', 'asset_id' => 'PC1', 'complaint_id' => 1, 'per_page' => 25, 'reports_page' => 2]), $panel['reports']->nextPageUrl());

        $next = $this->get($panel['reports']->nextPageUrl(), $fragment)->assertOk()->viewData('panel');
        $this->assertSame([26], $next['reports']->pluck('id')->all());

        foreach ([50, 100] as $pageSize) {
            $reports = $this->get(route('report.index', ['per_page' => $pageSize]), $fragment)
                ->assertOk()->viewData('panel')['reports'];
            $this->assertSame($pageSize, $reports->perPage());
            $this->assertSame(26, $reports->count());
        }

        $fallback = $this->get(route('report.index', ['sort' => ['asc'], 'sort_by' => ['snapshot'], 'per_page' => 101]), $fragment)
            ->assertOk()->viewData('panel');
        $this->assertSame(10, $fallback['reports']->perPage());
        $this->assertSame(range(1, 10), $fallback['reports']->pluck('id')->all());
        $this->assertSame(route('report.index', ['reports_page' => 2]), $fallback['reports']->nextPageUrl());

        $descending = $this->get(route('report.index', ['sort' => 'desc']), $fragment)
            ->assertOk()->viewData('panel');
        $this->assertSame(range(26, 17), $descending['reports']->pluck('id')->all());
        $this->assertSame(route('report.index', ['sort' => 'desc', 'reports_page' => 2]), $descending['reports']->nextPageUrl());

        $this->post(route('report.generated.store'), [
            'name' => 'Laporan baharu', 'form_type' => 'KEW.PA-10(Kosong)', 'sort' => 'asc', 'per_page' => 25,
            'sort_by' => 'name',
        ])->assertRedirect(route('report.index', ['section' => 'laporan', 'per_page' => 25, 'sort_by' => 'name']));
        $this->assertDatabaseHas('generated_reports', ['name' => 'Laporan baharu']);
    }

    #[TestWith(['Nama laporan', [2, 3, 1]])]
    #[TestWith(['Dijana pada', [3, 1, 2]])]
    #[TestWith(['Jenis borang', [2, 1, 3]])]
    public function test_report_column_links_cycle_through_three_sort_states(string $label, array $ascending): void
    {
        $this->createTables();
        $this->seedData();

        DB::table('generated_reports')->insert([
            ['name' => 'Zulu', 'form_type' => 'KEW.PA-10(Kosong)', 'created_at' => '2026-01-02', 'created_by' => 1, 'snapshot' => '{}'],
            ['name' => 'Alfa', 'form_type' => 'KEW.PA-10', 'created_at' => '2026-01-03', 'created_by' => 1, 'snapshot' => '{}'],
            ['name' => 'Bravo', 'form_type' => 'KEW.PA-10(Kosong)', 'created_at' => '2026-01-01', 'created_by' => 1, 'snapshot' => '{}'],
        ]);

        $fragment = ['X-Report-Fragment' => 'reportGenerator'];
        $response = $this->withSession(['Staff_ID' => 1, 'last_activity' => time()])
            ->get(route('report.index', ['asset_id' => 'PC1', 'complaint_id' => 1, 'per_page' => 25]), $fragment)
            ->assertOk()->assertDontSee('<select name="sort"', false);

        foreach ([
            ["Susun {$label} menaik", 'ascending', $ascending],
            ["Susun {$label} menurun", 'descending', array_reverse($ascending)],
            ["Kembali ke susunan asal daripada {$label}", null, [1, 2, 3]],
        ] as [$action, $state, $ids]) {
            $document = new DOMDocument;
            $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
            $xpath = new DOMXPath($document);
            $href = $xpath->evaluate('string(//thead//a[@aria-label="'.$action.'"]/@href)');
            $this->assertNotSame('', $href);
            $this->assertSame($href, $xpath->evaluate('string(//a[@data-report-sort-mobile and @aria-label="'.$action.'"]/@href)'));

            $response = $this->get($href, $fragment)->assertOk();
            $panel = $response->viewData('panel');
            $this->assertSame($ids, $panel['reports']->pluck('id')->all());
            $this->assertSame(1, $panel['reports']->currentPage());
            $this->assertSame(25, $panel['reports']->perPage());
            $this->assertSame('PC1', $panel['assetId']);
            $this->assertEquals(1, $panel['complaintId']);

            if ($state === null) {
                $response->assertDontSee('aria-sort=', false);
            } else {
                $response->assertSee('aria-sort="'.$state.'"', false);
            }
        }
    }

    #[TestWith([10, 'desc', ['sort' => 'desc']])]
    #[TestWith([25, 'asc', ['per_page' => 25]])]
    #[TestWith([25, 'asc', ['per_page' => 25, 'sort_by' => 'form_type']])]
    public function test_report_can_be_deleted_and_the_list_steps_back_when_the_page_becomes_empty(int $pageSize, string $sort, array $redirectOptions): void
    {
        $this->createTables();
        $this->seedData();

        foreach (range(1, $pageSize + 1) as $number) {
            DB::table('generated_reports')->insert([
                'name' => 'Laporan '.$number,
                'form_type' => 'KEW.PA-10(Kosong)',
                'snapshot' => '{}',
                'created_by' => 1,
                'created_at' => now(),
            ]);
        }

        $lastReportId = $sort === 'asc' ? $pageSize + 1 : 1;
        $listOptions = ['sort' => $sort, 'per_page' => $pageSize] + $redirectOptions;
        $this->withSession(['Staff_ID' => 1, 'last_activity' => time()])
            ->delete(route('report.generated.destroy', $lastReportId), ['reports_page' => 2, ...$listOptions])
            ->assertRedirect(route('report.index', ['section' => 'laporan', 'reports_page' => 1, ...$redirectOptions]))
            ->assertSessionHas('success', 'Laporan berjaya dipadam.');

        $this->assertDatabaseMissing('generated_reports', ['id' => $lastReportId]);
        $this->assertDatabaseCount('generated_reports', $pageSize);

        $this->withSession(['Staff_ID' => 1, 'last_activity' => time()])
            ->delete(route('report.generated.destroy', $lastReportId))
            ->assertNotFound();
    }

    public function test_report_delete_requires_a_staff_session(): void
    {
        $this->delete(route('report.generated.destroy', 1))->assertRedirect(route('login.form'));
    }

    private function createTables(): void
    {
        Schema::create('staff', function (Blueprint $table): void {
            $table->string('Staff_Role')->default('Pentadbir Utama');
            $table->integer('Staff_ID')->primary();
            $table->string('Staff_Name');
            $table->string('Staff_Position')->nullable();
            $table->string('Staff_Status');
        });
        Schema::create('asset', function (Blueprint $table): void {
            $table->string('asset_ID')->primary();
            $table->string('asset_name');
            $table->string('asset_type')->nullable();
            $table->string('asset_owner')->nullable();
            $table->decimal('asset_m_grandtotal', 14, 2)->default(0);
        });
        Schema::create('complaint', function (Blueprint $table): void {
            $table->increments('c_ID');
            $table->string('asset_ID');
            $table->string('c_title');
            $table->text('c_description');
            $table->dateTime('c_date')->nullable();
            $table->date('c_damage_date')->nullable();
            $table->string('nama');
            $table->string('c_reporter_position')->nullable();
        });
        Schema::create('maintenance', function (Blueprint $table): void {
            $table->increments('m_ID');
            $table->integer('c_ID');
            $table->string('asset_ID');
            $table->integer('Staff_ID')->nullable();
            $table->integer('staff_review_by')->nullable();
            $table->string('m_status')->nullable();
            $table->decimal('m_cost', 10, 2)->nullable();
            $table->date('m_date')->nullable();
            $table->decimal('previous_m_total', 14, 2)->nullable();
            $table->decimal('estimated_m_cost', 10, 2)->nullable();
            $table->text('staff_review')->nullable();
        });
        $migration = require database_path('migrations/2026_11_16_121226_create_generated_reports_table.php');
        $migration->up();
    }

    private function seedData(): void
    {
        DB::table('staff')->insert([
            'Staff_ID' => 1,
            'Staff_Name' => 'Staf Teknikal',
            'Staff_Position' => 'Pegawai',
            'Staff_Status' => 'Aktif',
        ]);
        DB::table('asset')->insert(['asset_ID' => 'PC1', 'asset_name' => 'Komputer', 'asset_type' => 'PC']);
        DB::table('complaint')->insert([
            'c_ID' => 1, 'asset_ID' => 'PC1', 'c_title' => 'Rosak',
            'c_description' => 'Kerosakan asal', 'nama' => 'Pengadu',
            'c_date' => '2026-11-01 10:00:00',
        ]);
        DB::table('maintenance')->insert([
            ['m_ID' => 1, 'c_ID' => 1, 'asset_ID' => 'PC1', 'm_status' => 'Baru', 'm_cost' => 3, 'Staff_ID' => null],
            ['m_ID' => 2, 'c_ID' => 1, 'asset_ID' => 'PC1', 'm_status' => 'Selesai', 'm_cost' => 25, 'Staff_ID' => 1],
        ]);
    }
}
