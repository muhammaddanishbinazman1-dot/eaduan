<?php

namespace Tests\Feature;

use App\Events\StaffNotificationUpdated;
use App\Queries\NotificationPanelQuery;
use DOMDocument;
use DOMXPath;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class NoticeOnStaffManagementTest extends TestCase
{
    #[TestWith(['abc'])]
    #[TestWith(['99999999999999999999'])]
    public function test_staff_mutations_reject_invalid_route_ids(string $staffId): void
    {
        $this->createNoticeTables();
        $this->createStaff(1, 'Ketua Unit Teknologi Maklumat', 'Pentadbir Utama');

        $this->withSession($this->staffSession(1));
        $this->put(route('staff.update', $staffId))->assertNotFound();
        $this->delete(route('staff.destroy', $staffId))->assertNotFound();
        $this->assertDatabaseCount('staff', 1);
    }

    #[TestWith([300])]
    #[TestWith([301])]
    public function test_notice_description_limit_applies_before_saving(int $length): void
    {
        $this->createNoticeTables();
        $this->createStaff(1);
        Storage::fake('local');
        Event::fake([StaffNotificationUpdated::class]);
        $description = str_repeat('a', $length);

        $this->withSession($this->staffSession(1))->get(route('staff.index'))
            ->assertSee('Maksimum 300 aksara.')
            ->assertSee('maxlength="300"', false);

        $response = $this->from(route('staff.index'))->post(route('staff.notice.send'), [
            'Notice_name' => 'Notis ujian',
            'Notice_Description' => $description,
            'audience' => 'all',
            'images' => [$this->fakePngUpload()],
        ])->assertRedirect(route('staff.index'));

        if ($length === 300) {
            $response->assertSessionHasNoErrors();
            $this->assertDatabaseHas('notice', ['Notice_Description' => $description]);
            $this->assertDatabaseCount('notice_attachments', 1);
            Event::assertDispatched(StaffNotificationUpdated::class);

            return;
        }

        $response->assertSessionHasErrors(['Notice_Description' => 'Kandungan notis tidak boleh melebihi 300 aksara.'])
            ->assertSessionHas('reopen_notice', true);
        $this->assertDatabaseCount('notice', 0);
        $this->assertDatabaseCount('notice_attachments', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
        Event::assertNotDispatched(StaffNotificationUpdated::class);
    }

    public function test_new_staff_success_is_available_to_sweetalert_without_an_inline_message(): void
    {
        $this->createNoticeTables();
        $this->createStaff(1, 'Ketua Unit Teknologi Maklumat', 'Pentadbir Utama');

        $response = $this->withSession(array_merge($this->staffSession(1), [
            'success' => 'Staf IT baru telah berjaya ditambah.',
            'staff_created' => true,
        ]))->get(route('staff.index'));

        $response->assertSee('data-staff-created-success="Staf IT baru telah berjaya ditambah."', false);
        $response->assertDontSee('<div class="status-message success">', false);
    }

    public function test_staff_form_marks_every_field_as_required_only_when_adding_staff(): void
    {
        $this->createNoticeTables();
        $this->createStaff(1, 'Ketua Unit Teknologi Maklumat', 'Pentadbir Utama');

        $html = $this->withSession($this->staffSession(1))->get(route('staff.index'))->getContent();

        foreach (['staffName', 'staffPosition', 'staffEmail', 'staffPhone', 'staffPassword'] as $field) {
            $this->assertMatchesRegularExpression(
                '/<label for="'.$field.'">[^<]*<span class="asterisk-color staff-required-mark" aria-hidden="true">\*<\/span><\/label>/',
                $html
            );
        }

        $this->assertStringContainsString('data-create-staff', $html);
        $this->assertStringContainsString('data-edit-staff', $html);
    }

    public function test_staff_and_notice_forms_expose_submit_loading_state_markers(): void
    {
        $this->createNoticeTables();
        $this->createStaff(1, 'Ketua Unit Teknologi Maklumat', 'Pentadbir Utama');

        $this->withSession($this->staffSession(1))
            ->get(route('staff.index'))
            ->assertSee('data-staff-submit', false)
            ->assertSee('data-notice-submit', false);
    }

    public function test_staff_update_success_is_available_to_sweetalert_without_an_inline_message(): void
    {
        $this->createNoticeTables();
        $this->createStaff(1, 'Ketua Unit Teknologi Maklumat', 'Pentadbir Utama');
        $this->createStaff(2);

        $page = $this->withSession($this->staffSession(1))->get(route('staff.index'));
        $staffVersion = $page->viewData('senaraiStaff')->firstWhere('Staff_ID', 2)->edit_version;
        $page->assertSee('data-staff-version="'.$staffVersion.'"', false);

        $response = $this->followingRedirects()
            ->put(route('staff.update', 2), [
                'Staff_Name' => 'Nama Dikemas Kini',
                'Staff_Position' => 'Pegawai Teknologi Maklumat',
                'Email' => 'baharu@example.test',
                'PhoneNo' => '0198765432',
                'Staff_Status' => 'Aktif',
                'staff_version' => $staffVersion,
            ]);

        $response->assertSee('data-staff-created-success=""', false);
        $response->assertSee('data-staff-success="Kemaskini berjaya."', false);
        $response->assertDontSee('<div class="status-message success">', false);
        $this->assertDatabaseHas('staff', ['Staff_ID' => 2, 'Staff_Name' => 'Nama Dikemas Kini']);
    }

    public function test_staff_update_rejects_a_stale_form_and_allows_retry_with_the_latest_record(): void
    {
        $this->createNoticeTables();
        $this->createStaff(1, 'Ketua Unit Teknologi Maklumat', 'Pentadbir Utama');
        $this->createStaff(2);
        $url = route('staff.index');
        $updateUrl = route('staff.update', 2);
        $page = $this->withSession($this->staffSession(1))->get($url);
        $staff = $page->viewData('senaraiStaff')->firstWhere('Staff_ID', 2);
        $form = [
            'Staff_Name' => $staff->Staff_Name,
            'Staff_Position' => $staff->Staff_Position,
            'Email' => 'emel-asal@example.test',
            'PhoneNo' => '0198765432',
            'Staff_Status' => 'Aktif',
            'staff_version' => $staff->edit_version,
        ];
        $this->put($updateUrl, [...$form, 'Email' => 'emel-baharu@example.test'])
            ->assertRedirect($url)->assertSessionHasNoErrors();

        $rejected = $this->from($url)->put($updateUrl, [...$form, 'PhoneNo' => '0171234567', 'Staff_Password' => 'contoh-kata-laluan']);
        $rejected->assertRedirect($url)
            ->assertSessionHasErrors('staff_version')
            ->assertSessionMissing('_old_input.Staff_Password');
        $this->assertDatabaseHas('staff', ['Staff_ID' => 2, 'Email' => 'emel-baharu@example.test', 'PhoneNo' => '0198765432']);

        $sessionCookie = config('session.cookie');
        $page = $this->withCookie($sessionCookie, $rejected->getCookie($sessionCookie)->getValue())->get($url);
        $page->assertSee('data-staff-error="Maklumat staf telah dikemas kini.', false);
        $staff = $page->viewData('senaraiStaff')->firstWhere('Staff_ID', 2);
        $this->put($updateUrl, [
            ...$form,
            'Email' => $staff->Email,
            'PhoneNo' => '0171234567',
            'staff_version' => $staff->edit_version,
        ])->assertRedirect($url)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('staff', ['Staff_ID' => 2, 'Email' => 'emel-baharu@example.test', 'PhoneNo' => '0171234567']);
    }

    public function test_staff_session_error_is_available_to_sweetalert_without_an_inline_message(): void
    {
        $this->createNoticeTables();
        $this->createStaff(1, 'Ketua Unit Teknologi Maklumat', 'Pentadbir Utama');

        $response = $this->withSession(array_merge($this->staffSession(1), [
            'error' => 'Ralat sesi ujian.',
        ]))->get(route('staff.index'));

        $response->assertSee('data-staff-session-error="Ralat sesi ujian."', false);
        $response->assertDontSee('<div class="status-message error">', false);
    }

    public function test_staff_validation_error_is_available_to_sweetalert_without_an_inline_message(): void
    {
        $this->createNoticeTables();
        $this->createStaff(1, 'Ketua Unit Teknologi Maklumat', 'Pentadbir Utama');

        $response = $this->followingRedirects()->withSession($this->staffSession(1))
            ->from(route('staff.index'))
            ->post(route('staff.store'), [
                'Staff_Name' => 'Staf Baharu',
                'Staff_Position' => 'Pegawai Teknologi Maklumat',
                'Email' => 'baharu@example.test',
                'PhoneNo' => '0198765432',
                'Staff_Status' => 'Aktif',
                'Staff_Password' => '1234567',
            ]);

        $response->assertSee('data-staff-error="Kata laluan mesti sekurang-kurangnya 8 aksara."', false);
        $response->assertDontSee('<div class="status-message error"', false);
        $this->assertDatabaseCount('staff', 1);
    }

    #[TestWith(['all'])]
    #[TestWith(['selected'])]
    public function test_notice_success_survives_an_intervening_notification_request(string $audience): void
    {
        $this->createNoticeTables();
        $this->createStaff(1, 'Ketua Unit Teknologi Maklumat', 'Pentadbir Utama');
        $this->createStaff(2);
        Event::fake([StaffNotificationUpdated::class]);

        $response = $this->withSession($this->staffSession(1))
            ->post(route('staff.notice.send'), [
                'Notice_name' => 'Notis ujian',
                'Notice_Description' => 'Kandungan notis.',
                'audience' => $audience,
                'staff_ids' => [2],
            ]);

        $response->assertRedirect(route('staff.index'));
        $response->assertCookie('staff_notice_sent', '1');
        $cookie = $response->getCookie('staff_notice_sent', false);
        $this->withUnencryptedCookie('staff_notice_sent', $cookie->getValue());
        $this->withCredentials()->getJson(route('notification.feed'))->assertOk();
        $ajaxPage = $this->get(route('staff.index'), ['X-Requested-With' => 'XMLHttpRequest']);
        $ajaxPage->assertSee('data-notice-success=""', false);
        $ajaxPage->assertCookieMissing('staff_notice_sent');
        $page = $this->get(route('staff.index'));
        $page->assertSee('data-notice-success="Notis anda telah dihantar"', false);
        $page->assertCookieExpired('staff_notice_sent');
        unset($this->unencryptedCookies['staff_notice_sent']);
        $this->get(route('staff.index'))->assertSee('data-notice-success=""', false);
        $this->assertDatabaseHas('notice', ['Notice_name' => 'Notis ujian']);
        $this->assertDatabaseHas('staff_notice', ['Staff_ID' => 2]);
        Event::assertDispatched(StaffNotificationUpdated::class);
    }

    public function test_invalid_notice_does_not_set_a_success_cookie(): void
    {
        $this->createNoticeTables();
        $this->createStaff(1, 'Ketua Unit Teknologi Maklumat', 'Pentadbir Utama');

        $response = $this->withSession($this->staffSession(1))
            ->post(route('staff.notice.send'), [
                'Notice_name' => '',
                'Notice_Description' => 'Kandungan notis.',
                'audience' => 'all',
            ]);

        $response->assertSessionHasErrors('Notice_name');
        $response->assertCookieMissing('staff_notice_sent');
        $this->assertDatabaseCount('notice', 0);
    }

    public function test_notice_storage_failure_does_not_set_a_success_cookie(): void
    {
        $this->createNoticeTables();
        $this->createStaff(1, 'Ketua Unit Teknologi Maklumat', 'Pentadbir Utama');
        Schema::drop('staff_notice');
        Storage::fake('local');
        Event::fake([StaffNotificationUpdated::class]);

        $response = $this->withSession($this->staffSession(1))
            ->post(route('staff.notice.send'), [
                'Notice_name' => 'Notis ujian',
                'Notice_Description' => 'Kandungan notis.',
                'audience' => 'all',
                'images' => [$this->fakePngUpload()],
                'pdf' => UploadedFile::fake()->createWithContent('lampiran.pdf', "%PDF-1.4\n%%EOF\n"),
            ]);

        $response->assertSessionHasErrors('notice');
        $response->assertCookieMissing('staff_notice_sent');
        $this->assertDatabaseCount('notice', 0);
        $this->assertDatabaseCount('notice_attachments', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
        Event::assertNotDispatched(StaffNotificationUpdated::class);
    }

    public function test_notice_success_cookie_does_not_show_success_for_another_staff_member(): void
    {
        $this->createNoticeTables();
        $this->createStaff(1, 'Ketua Unit Teknologi Maklumat', 'Pentadbir Utama');
        $this->createStaff(2);
        Event::fake([StaffNotificationUpdated::class]);
        $response = $this->withSession($this->staffSession(1))
            ->post(route('staff.notice.send'), [
                'Notice_name' => 'Notis ujian',
                'Notice_Description' => 'Kandungan notis.',
                'audience' => 'all',
            ]);

        $this->assertDatabaseHas('notice', ['Notice_name' => 'Notis ujian', 'createdBy' => 1]);

        $cookie = $response->getCookie('staff_notice_sent', false);
        $page = $this->withSession($this->staffSession(2))
            ->withUnencryptedCookie('staff_notice_sent', $cookie->getValue())
            ->get(route('staff.index'));

        $page->assertSee('data-notice-success=""', false);
        $page->assertCookieExpired('staff_notice_sent');
        Event::assertDispatched(StaffNotificationUpdated::class);
    }

    #[TestWith([1])]
    #[TestWith([4])]
    public function test_sending_notice_stores_all_selected_image_attachments(int $count): void
    {
        $this->createNoticeTables();
        $this->createStaff(1, 'Ketua Unit Teknologi Maklumat', 'Pentadbir Utama');
        $this->createStaff(2);
        Storage::fake('local');
        Event::fake([StaffNotificationUpdated::class]);
        $images = array_map(fn (int $number) => $this->fakePngUpload("gambar-{$number}.png"), range(1, $count));

        $response = $this->withSession($this->staffSession(1))
            ->post(route('staff.notice.send'), [
                'Notice_name' => 'Notis bergambar',
                'Notice_Description' => 'Sila lihat gambar yang dilampirkan.',
                'audience' => 'all',
                'images' => $images,
            ]);

        $response->assertRedirect(route('staff.index'));
        $response->assertCookie('staff_notice_sent', '1');
        $cookie = $response->getCookie('staff_notice_sent', false);
        $page = $this->withUnencryptedCookie('staff_notice_sent', $cookie->getValue())
            ->get(route('staff.index'));
        $page->assertSee('data-notice-success="Notis anda telah dihantar"', false);

        $attachments = DB::table('notice_attachments')->orderBy('id')->get();
        $this->assertCount($count, $attachments);
        $noticeId = $attachments->first()->Notice_ID;
        $this->assertDatabaseHas('notice', [
            'Notice_ID' => $noticeId,
            'Notice_name' => 'Notis bergambar',
        ]);
        $this->assertDatabaseHas('staff_notice', [
            'Staff_ID' => 2,
            'Notice_ID' => $noticeId,
        ]);
        $notice = $this->get(route('notice.show', $noticeId))->assertOk();
        foreach ($attachments as $index => $attachment) {
            $this->assertSame($noticeId, $attachment->Notice_ID);
            $this->assertSame('gambar-'.($index + 1).'.png', $attachment->original_name);
            Storage::disk('local')->assertExists($attachment->path);
            $notice->assertSee($attachment->original_name);
        }
        Event::assertDispatched(StaffNotificationUpdated::class);
    }

    #[TestWith([5, 1, 'images'])]
    #[TestWith([1, 5121, 'images.0'])]
    public function test_invalid_attachment_limits_do_not_create_a_partial_notice(int $count, int $kilobytes, string $field): void
    {
        $this->createNoticeTables();
        $this->createStaff(1);
        Storage::fake('local');
        Event::fake([StaffNotificationUpdated::class]);
        $images = array_map(
            fn (int $number) => $this->fakePngUpload("gambar-{$number}.png")->size($kilobytes),
            range(1, $count)
        );

        $this->withSession($this->staffSession(1))->post(route('staff.notice.send'), [
            'Notice_name' => 'Notis bergambar',
            'Notice_Description' => 'Gambar melebihi had.',
            'audience' => 'all',
            'images' => $images,
        ])->assertSessionHasErrors($field);

        $this->assertDatabaseCount('notice', 0);
        $this->assertDatabaseCount('notice_attachments', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
        Event::assertNotDispatched(StaffNotificationUpdated::class);
    }

    #[TestWith([false])]
    #[TestWith([true])]
    public function test_notice_pdf_is_downloadable_only_by_recipients(bool $withImages): void
    {
        $this->createNoticeTables();
        $this->createStaff(1);
        $this->createStaff(2);
        Storage::fake('local');
        Event::fake([StaffNotificationUpdated::class]);
        $pdfName = 'Panduan.PDF';
        $pdf = UploadedFile::fake()->createWithContent($pdfName, "%PDF-1.4\n%%EOF\n");
        $images = $withImages
            ? array_map(fn (int $number) => $this->fakePngUpload("gambar-{$number}.png"), range(1, 4))
            : [];

        $this->withSession($this->staffSession(1))->post(route('staff.notice.send'), [
            'Notice_name' => 'Panduan kerja',
            'Notice_Description' => 'Sila muat turun panduan.',
            'audience' => 'selected',
            'staff_ids' => [2],
            'images' => $images,
            'pdf' => new UploadedFile($pdf->getPathname(), $pdfName, null, UPLOAD_ERR_OK, true),
        ])->assertRedirect(route('staff.index'))->assertSessionHasNoErrors();

        $this->assertDatabaseCount('notice_attachments', $withImages ? 5 : 1);
        $attachment = DB::table('notice_attachments')->where('original_name', $pdfName)->first();
        Storage::disk('local')->assertExists($attachment->path);
        $noticeId = $attachment->Notice_ID;
        $previewUrl = route('notice.attachment.show', [$noticeId, $attachment->id]);
        $downloadUrl = route('notice.attachment.download', [$noticeId, $attachment->id]);

        $this->get($downloadUrl)->assertNotFound();
        $this->withSession($this->staffSession(2));
        $notice = $this->get(route('notice.show', $noticeId))->assertOk()
            ->assertSee($downloadUrl, false)
            ->assertSee('aria-label="Muat turun PDF '.$pdfName.'"', false)
            ->assertSeeText($pdfName)
            ->assertDontSee('src="'.$previewUrl.'"', false);
        $this->assertMatchesRegularExpression('/<a\b[^>]*class="notice-button notice-pdf-download"[^>]*\sdownload\s/', $notice->getContent());

        if ($withImages) {
            $notice->assertSee('Cetak gambar')->assertSee('gambar-4.png');
        } else {
            $notice->assertDontSee('Cetak gambar');
        }

        $this->get($previewUrl)->assertNotFound();
        $this->get($downloadUrl)
            ->assertDownload($pdfName)
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Cache-Control', 'no-store, private');
        Event::assertDispatched(StaffNotificationUpdated::class);
    }

    #[TestWith(['content', 'Lampiran fail mestilah PDF yang sah.'])]
    #[TestWith(['extension', 'Nama lampiran PDF mesti berakhir dengan .pdf.'])]
    #[TestWith(['size', 'Fail PDF melebihi had saiz yang dibenarkan.'])]
    #[TestWith(['multiple', 'Pilih satu fail PDF sahaja.'])]
    public function test_invalid_notice_pdf_reopens_form_without_saving_attachments(string $invalid, string $message): void
    {
        $this->createNoticeTables();
        $this->createStaff(1);
        $this->createStaff(2);
        Storage::fake('local');
        Event::fake([StaffNotificationUpdated::class]);

        $fixture = UploadedFile::fake()->createWithContent('lampiran.pdf', match ($invalid) {
            'content' => 'Ini ialah teks biasa.',
            default => "%PDF-1.4\n%%EOF\n",
        });
        // Gunakan fail sebenar untuk menguji MIME kandungan walaupun klien mendakwa PDF.
        $pdf = new UploadedFile(
            $fixture->getPathname(),
            $invalid === 'extension' ? 'lampiran.txt' : 'lampiran.pdf',
            'application/pdf',
            UPLOAD_ERR_OK,
            true
        );
        $invalidPdf = match ($invalid) {
            'size' => $fixture->size(5121),
            'multiple' => [$pdf, $pdf],
            default => $pdf,
        };

        $this->withSession($this->staffSession(1))->from(route('staff.index'))->post(route('staff.notice.send'), [
            'Notice_name' => 'Tajuk asal',
            'Notice_Description' => 'Kandungan asal.',
            'audience' => 'selected',
            'staff_ids' => ['2'],
            'images' => [$this->fakePngUpload()],
            'pdf' => $invalidPdf,
        ])->assertRedirect(route('staff.index'))
            ->assertSessionHasErrors(['pdf' => $message])
            ->assertSessionHas('reopen_notice', true)
            ->assertSessionHasInput('staff_ids', ['2']);

        $this->assertDatabaseCount('notice', 0);
        $this->assertDatabaseCount('staff_notice', 0);
        $this->assertDatabaseCount('notice_attachments', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
        Event::assertNotDispatched(StaffNotificationUpdated::class);

        $page = $this->get(route('staff.index'))->assertOk()
            ->assertSee('data-reopen', false)
            ->assertSee('value="Tajuk asal"', false)
            ->assertSee('Kandungan asal.');
        $this->assertMatchesRegularExpression('/value="2"\s+selected/', $page->getContent());
    }

    public function test_notice_recipient_can_view_and_download_its_image_attachment(): void
    {
        $this->createNoticeTables();
        $this->createStaff(1);
        Storage::fake('local');

        DB::table('notice')->insert([
            'Notice_ID' => 20,
            'Notice_name' => 'Notis bergambar',
            'Notice_Description' => 'Kandungan notis.',
            'Notice_type' => 'Spesifik',
            'Notice_date' => '2026-10-05 08:00:00',
        ]);
        DB::table('staff_notice')->insert([
            'Staff_ID' => 1,
            'Notice_ID' => 20,
            'isRead' => 'Belum Dibaca',
        ]);

        $path = $this->fakePngUpload('test2.png')->store('notice-attachments', 'local');
        $attachmentId = DB::table('notice_attachments')->insertGetId([
            'Notice_ID' => 20,
            'path' => $path,
            'original_name' => 'test2.png',
        ]);

        $detailResponse = $this->withSession($this->staffSession(1))
            ->get(route('notice.show', 20));

        $detailResponse->assertSee(route('notice.attachment.show', [
            'notice' => 20,
            'attachment' => $attachmentId,
        ]), false);
        $detailResponse->assertSee(route('notice.attachment.download', [
            'notice' => 20,
            'attachment' => $attachmentId,
        ]), false);
        $detailResponse->assertSee('Cetak gambar');
        $detailResponse->assertSee('notice-print-images', false);
        $detailResponse->assertSee('test2.png');

        $this->withSession($this->staffSession(1))
            ->get(route('notice.attachment.show', [20, $attachmentId]))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('Cache-Control', 'no-store, private');

        $this->withSession($this->staffSession(1))
            ->get(route('notice.attachment.download', [20, $attachmentId]))
            ->assertDownload('test2.png')
            ->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_staff_who_is_not_a_notice_recipient_cannot_access_its_image(): void
    {
        $this->createNoticeTables();
        $this->createStaff(1);
        $this->createStaff(2);
        Storage::fake('local');

        DB::table('notice')->insert([
            'Notice_ID' => 20,
            'Notice_name' => 'Notis terhad',
            'Notice_Description' => 'Kandungan untuk penerima sahaja.',
            'Notice_type' => 'Spesifik',
            'Notice_date' => '2026-10-05 08:00:00',
        ]);
        DB::table('staff_notice')->insert([
            'Staff_ID' => 1,
            'Notice_ID' => 20,
            'isRead' => 'Belum Dibaca',
        ]);
        $path = $this->fakePngUpload('terhad.png')->store('notice-attachments', 'local');
        $attachmentId = DB::table('notice_attachments')->insertGetId([
            'Notice_ID' => 20,
            'path' => $path,
            'original_name' => 'terhad.png',
        ]);

        $this->withSession($this->staffSession(2))
            ->get(route('notice.attachment.show', [20, $attachmentId]))
            ->assertNotFound();

        $this->withSession($this->staffSession(2))
            ->get(route('notice.attachment.download', [20, $attachmentId]))
            ->assertNotFound();
    }

    public function test_notice_attachment_routes_reject_missing_and_non_image_files(): void
    {
        $this->createNoticeTables();
        $this->createStaff(1);
        Storage::fake('local');

        DB::table('notice')->insert([
            'Notice_ID' => 20,
            'Notice_name' => 'Notis',
            'Notice_Description' => 'Kandungan notis.',
            'Notice_type' => 'Spesifik',
            'Notice_date' => '2026-10-05 08:00:00',
        ]);
        DB::table('staff_notice')->insert([
            'Staff_ID' => 1,
            'Notice_ID' => 20,
            'isRead' => 'Belum Dibaca',
        ]);

        Storage::disk('local')->put('notice-attachments/document.txt', 'Bukan imej');
        $missingId = DB::table('notice_attachments')->insertGetId([
            'Notice_ID' => 20,
            'path' => 'notice-attachments/missing.png',
            'original_name' => 'missing.png',
        ]);
        $nonImageId = DB::table('notice_attachments')->insertGetId([
            'Notice_ID' => 20,
            'path' => 'notice-attachments/document.txt',
            'original_name' => 'document.txt',
        ]);

        foreach ([$missingId, $nonImageId] as $attachmentId) {
            foreach (['notice.attachment.show', 'notice.attachment.download'] as $routeName) {
                $this->withSession($this->staffSession(1))
                    ->get(route($routeName, [20, $attachmentId]))
                    ->assertNotFound();
            }
        }
    }

    public function test_sending_notice_stores_all_staff_or_specific_in_notice_type(): void
    {
        $this->createNoticeTables();
        $this->createStaff(1, 'Ketua Unit Teknologi Maklumat', 'Pentadbir Utama');
        $this->createStaff(2);

        $session = $this->staffSession(1);

        $this->withSession($session)->post(route('staff.notice.send'), [
            'Notice_name' => 'Notis semua staf',
            'Notice_Description' => 'Maklumat untuk semua.',
            'audience' => 'all',
        ])->assertRedirect(route('staff.index'));

        $allNoticeId = DB::table('notice')
            ->where('Notice_name', 'Notis semua staf')
            ->value('Notice_ID');

        $this->assertDatabaseHas('notice', [
            'Notice_ID' => $allNoticeId,
            'Notice_type' => 'Semua staf',
        ]);
        $this->assertDatabaseHas('staff_notice', [
            'Staff_ID' => 1,
            'Notice_ID' => $allNoticeId,
        ]);
        $this->assertDatabaseHas('staff_notice', [
            'Staff_ID' => 2,
            'Notice_ID' => $allNoticeId,
        ]);

        $this->withSession($session)->post(route('staff.notice.send'), [
            'Notice_name' => 'Notis spesifik',
            'Notice_Description' => 'Maklumat untuk staf tertentu.',
            'audience' => 'selected',
            'staff_ids' => [2],
        ])->assertRedirect(route('staff.index'));

        $specificNoticeId = DB::table('notice')
            ->where('Notice_name', 'Notis spesifik')
            ->value('Notice_ID');

        $this->assertDatabaseHas('notice', [
            'Notice_ID' => $specificNoticeId,
            'Notice_type' => 'Spesifik',
        ]);
        $this->assertDatabaseHas('staff_notice', [
            'Staff_ID' => 2,
            'Notice_ID' => $specificNoticeId,
        ]);
        $this->assertDatabaseMissing('staff_notice', [
            'Staff_ID' => 1,
            'Notice_ID' => $specificNoticeId,
        ]);
    }

    public function test_technician_can_send_a_notice(): void
    {
        $this->createNoticeTables();
        $this->createStaff(1, 'Juruteknik Komputer');
        $this->createStaff(2);
        $this->createStaff(3);
        $this->createStaff(4);
        DB::table('staff')
            ->where('Staff_ID', 4)
            ->update(['Staff_Status' => 'Tidak Aktif']);

        $response = $this->withSession($this->staffSession(1))
            ->post(route('staff.notice.send'), [
                'Notice_name' => 'Notis juruteknik',
                'Notice_Description' => 'Maklumat untuk semua staf.',
                'audience' => 'all',
            ]);

        $response->assertRedirect(route('staff.index'));
        $noticeId = DB::table('notice')
            ->where('Notice_name', 'Notis juruteknik')
            ->value('Notice_ID');

        $this->assertDatabaseHas('notice', [
            'Notice_ID' => $noticeId,
            'Notice_name' => 'Notis juruteknik',
            'Notice_type' => 'Semua staf',
        ]);
        $this->assertDatabaseHas('staff_notice', [
            'Staff_ID' => 1,
            'Notice_ID' => $noticeId,
        ]);
        $this->assertDatabaseHas('staff_notice', [
            'Staff_ID' => 2,
            'Notice_ID' => $noticeId,
        ]);
        $this->assertDatabaseHas('staff_notice', [
            'Staff_ID' => 3,
            'Notice_ID' => $noticeId,
        ]);
        $this->assertDatabaseMissing('staff_notice', [
            'Staff_ID' => 4,
            'Notice_ID' => $noticeId,
        ]);
    }

    public function test_staff_management_page_shows_notice_sending_but_hides_staff_management_for_technician(): void
    {
        $this->createNoticeTables();
        $this->createStaff(1, 'Juruteknik Komputer');

        $response = $this->withSession($this->staffSession(1))
            ->get(route('staff.index'));

        $response->assertOk();
        $response->assertSee('Hantar Notis');
        $response->assertSee('id="noticeDialog"', false);
        $response->assertSee('value="all"', false);
        $response->assertSee('Semua staf aktif');
        $response->assertSee('value="selected"', false);
        $response->assertDontSee('noticeAudienceHelp');
        $response->assertDontSee('Tambah Staf');
        $response->assertDontSee('id="staffDialog"', false);
        $response->assertSee('id="staff-detail-1"', false);
        $response->assertDontSee('class="staff-detail-actions"', false);
    }

    public function test_staff_details_show_management_actions_without_allowing_self_deletion(): void
    {
        $this->createNoticeTables();
        $this->createStaff(1, 'Ketua Unit Teknologi Maklumat', 'Pentadbir Utama');
        $this->createStaff(2);

        $response = $this->withSession($this->staffSession(1))
            ->get(route('staff.index', ['q' => 'Staff']));

        $response->assertSee('data-staff-detail="staff-detail-2"', false);
        $response->assertSee('id="staff-detail-title-2"', false);
        $response->assertSee('staff2@example.com');
        $document = new DOMDocument;
        @$document->loadHTML($response->getContent());
        $xpath = new DOMXPath($document);
        $this->assertSame(0, $xpath->query('//table//th[contains(normalize-space(), "Tindakan")]')->length);
        $this->assertSame(0, $xpath->query('//table//button')->length);
        $this->assertSame(0, $xpath->query('//table//form')->length);
        $this->assertSame(1, $xpath->query('//dialog[@id="staff-detail-2"]//button[normalize-space()="Kemaskini"]')->length);
        $this->assertSame(1, $xpath->query('//dialog[@id="staff-detail-2"]//form[@action="'.route('staff.destroy', 2).'"]//button[normalize-space()="Padam"]')->length);
        $this->assertSame(1, $xpath->query('//dialog[@id="staff-detail-2"]//form[@data-sweet-alert-staff-delete]')->length);
        $this->assertSame(0, $xpath->query('//dialog[@id="staff-detail-1"]//button[normalize-space()="Padam"]')->length);
    }

    public function test_staff_with_maintenance_history_cannot_be_deleted_and_shows_delete_alert(): void
    {
        $this->assertRelatedStaffDeleteShowsAlert('maintenance');
    }

    public function test_successful_staff_deletion_shows_sweetalert_without_an_inline_message(): void
    {
        $this->createNoticeTables();
        $this->createStaff(1, 'Ketua Unit Teknologi Maklumat', 'Pentadbir Utama');
        $this->createStaff(2);
        Schema::create('maintenance', function (Blueprint $table): void {
            $table->unsignedInteger('Staff_ID');
        });

        $response = $this->followingRedirects()->withSession($this->staffSession(1))
            ->delete(route('staff.destroy', 2));

        $response->assertSee('data-staff-deleted-success="Staf IT berjaya dipadam."', false);
        $response->assertDontSee('<div class="status-message success">', false);
        $this->assertDatabaseMissing('staff', ['Staff_ID' => 2]);
    }

    public function test_staff_with_asset_history_cannot_be_deleted_and_shows_delete_alert(): void
    {
        $this->assertRelatedStaffDeleteShowsAlert('asset');
    }

    public function test_self_deletion_error_keeps_the_existing_message(): void
    {
        $this->createNoticeTables();
        $this->createStaff(1, 'Ketua Unit Teknologi Maklumat', 'Pentadbir Utama');

        $response = $this->followingRedirects()->withSession($this->staffSession(1))
            ->from(route('staff.index'))
            ->delete(route('staff.destroy', 1));

        $response->assertSee('Gagal, anda tidak boleh memadam akaun sendiri.');
        $response->assertSee('data-staff-error="Gagal, anda tidak boleh memadam akaun sendiri."', false);
        $response->assertDontSee('<div class="status-message error"', false);
        $this->assertDatabaseHas('staff', ['Staff_ID' => 1]);
    }

    private function assertRelatedStaffDeleteShowsAlert(string $relatedTable): void
    {
        $this->createNoticeTables();
        $this->createStaff(1, 'Ketua Unit Teknologi Maklumat', 'Pentadbir Utama');
        $this->createStaff(2);
        Schema::create('maintenance', function (Blueprint $table): void {
            $table->unsignedInteger('Staff_ID');
        });
        $relatedRecord = $relatedTable === 'asset' ? ['asset_ID' => 'ICT-STAFF', 'Staff_ID' => 2] : ['Staff_ID' => 2];
        DB::table($relatedTable)->insert($relatedRecord);

        $response = $this->followingRedirects()->withSession($this->staffSession(1))
            ->from(route('staff.index'))
            ->delete(route('staff.destroy', 2));

        $response->assertDontSee("Gagal, staf mempunyai rekod yang berkaitan dengan sistem. Sila tukar kepada status 'Tidak Aktif'.");
        $response->assertSee('data-staff-related-records-error="1"', false);
        $response->assertSee('data-staff-error="Staf mempunyai rekod yang berkaitan dengan sistem. Sila tukar kepada status Tidak Aktif."', false);
        $response->assertDontSee('<div class="status-message error"', false);
        $this->assertDatabaseHas('staff', ['Staff_ID' => 2, 'Staff_Status' => 'Aktif']);
        $this->assertDatabaseHas($relatedTable, ['Staff_ID' => 2]);
    }

    public function test_inactive_staff_cannot_send_a_notice(): void
    {
        $this->createNoticeTables();
        $this->createStaff(1, 'Pegawai Teknologi Maklumat');
        $this->createStaff(2);
        DB::table('staff')->where('Staff_ID', 1)->update(['Staff_Status' => 'Tidak Aktif']);

        $response = $this->withSession($this->staffSession(1))
            ->post(route('staff.notice.send'), [
                'Notice_name' => 'Notis tanpa kebenaran',
                'Notice_Description' => 'Permintaan ini mesti ditolak.',
                'audience' => 'all',
            ]);

        $response->assertRedirect(route('login.form'));
        $this->assertDatabaseMissing('notice', [
            'Notice_name' => 'Notis tanpa kebenaran',
        ]);
    }

    public function test_staff_management_page_displays_notices_and_read_links(): void
    {
        $this->createNoticeTables();
        $this->createStaff(1);

        DB::table('notice')->insert([
            'Notice_ID' => 20,
            'Notice_name' => 'Notis penting',
            'Notice_Description' => 'Maklumat untuk semua staff.',
            'Notice_type' => 'Umum',
            'Notice_date' => '2026-10-05 08:00:00',
        ]);
        DB::table('staff_notice')->insert([
            'Staff_ID' => 1,
            'Notice_ID' => 20,
            'isRead' => 'Belum Dibaca',
        ]);

        $response = $this->withSession($this->staffSession(1))
            ->get(route('staff.index'));

        $response->assertOk();
        $response->assertSee('Notis penting');
        $response->assertSee('Maklumat untuk semua staff.');
        $response->assertSee('method="POST"', false);
        $response->assertSee(route('notice.read', 20), false);
        $response->assertSee('id="noticeToggle"', false);
        $response->assertSee('id="noticePanel"', false);
    }

    public function test_staff_list_paginates_ten_records_and_preserves_search(): void
    {
        $this->createNoticeTables();

        for ($staffId = 1; $staffId <= 11; $staffId++) {
            $this->createStaff($staffId);
        }

        $session = $this->staffSession(1);
        $firstPageResponse = $this->withSession($session)
            ->get(route('staff.index', ['q' => 'Staff']));
        $firstPageStaff = $firstPageResponse->viewData('senaraiStaff');

        $this->assertSame(10, $firstPageStaff->perPage());
        $this->assertSame(10, $firstPageStaff->count());
        $this->assertSame(11, $firstPageStaff->total());
        $firstPageResponse->assertSeeText('11 staff direkodkan');
        $firstPageResponse->assertSeeText('Papar 1 hingga 10 daripada 11 jumlah keseluruhan rekod');
        $firstPageResponse->assertSeeText('1 daripada 2 halaman');
        $firstPageResponse->assertSee('aria-label="Halaman sebelumnya" aria-disabled="true"', false);
        $firstPageResponse->assertSee('q=Staff&amp;page=2', false);
        $firstPageResponse->assertSee('data-pagination-toggle', false);
        $firstPageResponse->assertSee('data-page-url="'.e(route('staff.index', [
            'q' => 'Staff',
            'page' => 1,
        ])).'"', false);
        $firstPageResponse->assertSee('max="2"', false);
        $firstPageResponse->assertDontSee('record-pagination-jump-submit', false);

        $secondPageResponse = $this->withSession($session)
            ->get(route('staff.index', ['q' => 'Staff', 'page' => 2]));
        $secondPageStaff = $secondPageResponse->viewData('senaraiStaff');

        $this->assertSame(1, $secondPageStaff->count());
        $secondPageResponse->assertSeeText('Papar 11 hingga 11 daripada 11 jumlah keseluruhan rekod');
        $secondPageResponse->assertSeeText('2 daripada 2 halaman');
        $secondPageResponse->assertSee('aria-label="Halaman sebelumnya"', false);

        $noResultsResponse = $this->withSession($session)
            ->get(route('staff.index', ['q' => 'TiadaPadanan']));
        $noResultsResponse->assertSeeText('Maaf, tiada rekod ditemui untuk carian ini.');
        $noResultsResponse->assertViewHas('jumlahStaff', 11);
        $noResultsResponse->assertSee('<td colspan="7">', false);
    }

    #[TestWith([null])]
    #[TestWith(['position'])]
    public function test_staff_list_options_preserve_search_and_sort_in_pagination(?string $sortBy): void
    {
        $this->createNoticeTables();
        for ($staffId = 1; $staffId <= 26; $staffId++) {
            $this->createStaff($staffId);
        }
        $this->withSession($this->staffSession(1));

        $parameters = ['q' => 'Staff', 'sort' => 'desc', 'per_page' => 25];
        if ($sortBy !== null) {
            $parameters['sort_by'] = $sortBy;
        }
        $response = $this->get(route('staff.index', $parameters), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->assertSee('form="staff-list-search"', false);
        $firstPage = $response->viewData('senaraiStaff');
        $this->assertSame(25, $firstPage->count());
        $this->assertSame(26, $firstPage->first()->Staff_ID);
        $this->assertSame(2, $firstPage->last()->Staff_ID);
        $this->assertSame(route('staff.index', [...$parameters, 'page' => 2]), $firstPage->nextPageUrl());

        $secondPage = $this->get($firstPage->nextPageUrl())->assertOk()->viewData('senaraiStaff');
        $this->assertSame([1], $secondPage->pluck('Staff_ID')->all());

        $fallback = $this->get(route('staff.index', ['sort' => ['desc'], 'per_page' => [50]]))
            ->assertOk()
            ->viewData('senaraiStaff');
        $this->assertSame(10, $fallback->perPage());
        $this->assertSame(1, $fallback->first()->Staff_ID);
    }

    #[TestWith(['Nama', [2, 3, 1]])]
    #[TestWith(['Jawatan', [3, 2, 1]])]
    #[TestWith(['Akses', [2, 3, 1]])]
    #[TestWith(['E-mel', [3, 2, 1]])]
    #[TestWith(['Telefon', [2, 3, 1]])]
    #[TestWith(['Status', [1, 3, 2]])]
    public function test_staff_table_links_cycle_through_three_sort_states(string $label, array $ascending): void
    {
        $this->createNoticeTables();
        $this->createStaff(1, 'Zulu', 'Staf');
        $this->createStaff(2, 'Bravo', 'Pentadbir');
        $this->createStaff(3, 'Alfa', 'Pentadbir Utama');
        DB::table('staff')->where('Staff_ID', 1)->update([
            'Staff_Name' => 'Staff Zulu', 'Email' => 'z@example.com', 'PhoneNo' => '0999999999',
        ]);
        DB::table('staff')->where('Staff_ID', 2)->update([
            'Staff_Name' => 'Staff Alfa', 'Email' => 'm@example.com', 'PhoneNo' => '0111111111', 'Staff_Status' => 'Tidak Aktif',
        ]);
        DB::table('staff')->where('Staff_ID', 3)->update([
            'Staff_Name' => 'Staff Bravo', 'Email' => 'a@example.com', 'PhoneNo' => '0555555555',
        ]);

        $response = $this->withSession($this->staffSession(1))
            ->get(route('staff.index', ['q' => 'Staff', 'per_page' => 25]))
            ->assertOk()->assertDontSee('aria-sort=', false);

        foreach ([
            ["Susun {$label} menaik", 'ascending', $ascending],
            ["Susun {$label} menurun", 'descending', array_reverse($ascending)],
            ["Kembali ke susunan asal daripada {$label}", null, [1, 2, 3]],
        ] as [$action, $state, $ids]) {
            $document = new DOMDocument;
            $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
            $xpath = new DOMXPath($document);
            $href = $xpath->evaluate('string(//table[@class="staff-table"]//thead//a[@aria-label="'.$action.'"]/@href)');
            $mobileHref = $xpath->evaluate('string(//*[@id="staffResults"]//nav[@aria-label="Susun senarai staf"]/a[@aria-label="'.$action.'"]/@href)');
            $this->assertNotSame('', $href);
            $this->assertSame($href, $mobileHref);

            $response = $this->get($href)->assertOk()->assertViewHas('carian', 'Staff');
            $staff = $response->viewData('senaraiStaff');
            $this->assertSame($ids, $staff->pluck('Staff_ID')->all());
            $this->assertSame(25, $staff->perPage());

            if ($state === null) {
                $response->assertDontSee('aria-sort=', false);
            } else {
                $response->assertSee('aria-sort="'.$state.'"', false);
            }
        }
    }

    public function test_staff_list_rejects_an_unsupported_sort_column(): void
    {
        $this->createNoticeTables();
        $this->createStaff(1);

        $this->withSession($this->staffSession(1))
            ->getJson(route('staff.index', ['sort_by' => 'Staff_Password']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('sort_by');
    }

    public function test_staff_search_updates_automatically_without_search_buttons(): void
    {
        $this->createNoticeTables();
        $this->createStaff(1);

        $response = $this->withSession($this->staffSession(1))
            ->get(route('staff.index'));

        $response->assertSee('data-auto-submit-search', false);
        $response->assertSee('data-results-target="staffResults"', false);
        $response->assertSee('data-summary-target="staffSummary"', false);
        $response->assertSee('data-auto-submit-query', false);
        $response->assertSee('data-async-results', false);
        $response->assertDontSee('<b>Carian</b>', false);
        $response->assertDontSee('<b>Kembali</b>', false);

        $this->get(route('staff.index', ['q' => ['Staf']]))
            ->assertOk()
            ->assertViewHas('carian', '');
    }

    public function test_notice_summary_shortens_long_title_and_description_without_changing_notice_details(): void
    {
        $this->createNoticeTables();
        $this->createStaff(1);

        $titleWords = array_map(static fn (int $word): string => 'Tajuk'.$word, range(1, 31));
        $descriptionWords = array_map(static fn (int $word): string => 'Deskripsi'.$word, range(1, 66));
        $title = implode(' ', $titleWords);
        $description = implode(' ', $descriptionWords);

        DB::table('notice')->insert([
            'Notice_ID' => 20,
            'Notice_name' => $title,
            'Notice_Description' => $description,
            'Notice_type' => 'Umum',
            'Notice_date' => '2026-10-05 08:00:00',
        ]);
        DB::table('staff_notice')->insert([
            'Staff_ID' => 1,
            'Notice_ID' => 20,
            'isRead' => 'Belum Dibaca',
        ]);

        $summaryResponse = $this->withSession($this->staffSession(1))
            ->get(route('staff.index'));

        $summaryResponse->assertSee(implode(' ', array_slice($titleWords, 0, 30)).'...', false);
        $summaryResponse->assertSee(implode(' ', array_slice($descriptionWords, 0, 20)).'...', false);
        $summaryResponse->assertDontSee($title, false);
        $summaryResponse->assertDontSee($description, false);

        $detailResponse = $this->withSession($this->staffSession(1))
            ->get(route('notice.show', 20));

        $detailResponse->assertSee($title);
        $detailResponse->assertSee($description);
    }

    public function test_marking_all_as_read_updates_only_the_current_staff_including_items_outside_the_panel(): void
    {
        $this->createNoticeTables();
        $this->createStaff(1);
        $this->createStaff(2);
        $this->travelTo(now()->startOfSecond());

        $notifications = [];
        $notificationRecipients = [];
        for ($id = 1; $id <= 101; $id++) {
            $notifications[] = [
                'Notification_ID' => $id,
                'Notification_title' => 'Notifikasi '.$id,
                'Notification_desc' => 'Maklumat notifikasi.',
                'notification_date' => now(),
            ];
            $notificationRecipients[] = ['Staff_ID' => 1, 'Notification_ID' => $id, 'read_at' => null];
        }
        $notifications[] = [
            'Notification_ID' => 102,
            'Notification_title' => 'Notifikasi dibaca',
            'Notification_desc' => 'Maklumat notifikasi.',
            'notification_date' => now(),
        ];
        DB::table('notification')->insert($notifications);
        DB::table('staff_notification')->insert([
            ...$notificationRecipients,
            ['Staff_ID' => 2, 'Notification_ID' => 1, 'read_at' => null],
            ['Staff_ID' => 1, 'Notification_ID' => 102, 'read_at' => '2025-01-01 10:00:00'],
        ]);

        $notices = [];
        $noticeRecipients = [];
        for ($id = 1; $id <= 16; $id++) {
            $notices[] = [
                'Notice_ID' => $id,
                'Notice_name' => 'Notis '.$id,
                'Notice_Description' => 'Maklumat notis.',
                'Notice_type' => 'Spesifik',
                'Notice_date' => now(),
            ];
            $noticeRecipients[] = ['Staff_ID' => 1, 'Notice_ID' => $id, 'isRead' => 'Belum Dibaca'];
        }
        DB::table('notice')->insert($notices);
        DB::table('staff_notice')->insert([
            ...$noticeRecipients,
            ['Staff_ID' => 2, 'Notice_ID' => 1, 'isRead' => 'Belum Dibaca'],
        ]);

        $this->withSession($this->staffSession(1));
        $feed = $this->get(route('notification.feed'))->assertOk()
            ->assertJsonPath('jumlahNotification', 101)
            ->assertJsonPath('jumlahNotice', 16);
        $this->assertStringContainsString('Tandakan semua notifikasi dibaca (101)', $feed->json('html'));
        $this->assertStringContainsString('Tandakan semua notis dibaca (16)', $feed->json('htmlNotice'));

        $this->from(route('staff.dashboard'))->post(route('notification.read-all'))
            ->assertRedirect(route('staff.dashboard'));
        $this->assertSame(0, DB::table('staff_notification')->where('Staff_ID', 1)->whereNull('read_at')->count());
        $this->assertDatabaseHas('staff_notification', ['Staff_ID' => 2, 'Notification_ID' => 1, 'read_at' => null]);
        $this->assertDatabaseHas('staff_notification', ['Staff_ID' => 1, 'Notification_ID' => 102, 'read_at' => '2025-01-01 10:00:00']);
        $this->assertSame(16, DB::table('staff_notice')->where('Staff_ID', 1)->where('isRead', 'Belum Dibaca')->count());

        $this->from(route('staff.dashboard'))->post(route('notice.read-all'))
            ->assertRedirect(route('staff.dashboard'));
        $this->assertSame(0, DB::table('staff_notice')->where('Staff_ID', 1)->where('isRead', 'Belum Dibaca')->count());
        $this->assertDatabaseHas('staff_notice', ['Staff_ID' => 2, 'Notice_ID' => 1, 'isRead' => 'Belum Dibaca']);

        $feed = $this->get(route('notification.feed'))->assertJsonPath('jumlahNotification', 0)
            ->assertJsonPath('jumlahNotice', 0);
        $this->assertStringNotContainsString('Tandakan semua notifikasi dibaca', $feed->json('html'));
        $this->assertStringNotContainsString('Tandakan semua notis dibaca', $feed->json('htmlNotice'));
    }

    public function test_read_all_actions_remain_available_when_unread_items_are_outside_the_panel_limit(): void
    {
        $this->createNoticeTables();
        $this->createStaff(1);

        for ($id = 1; $id <= 101; $id++) {
            DB::table('notification')->insert([
                'Notification_ID' => $id,
                'Notification_title' => 'Notifikasi '.$id,
                'Notification_desc' => 'Maklumat notifikasi.',
                'notification_date' => $id === 1 ? '2025-01-01 10:00:00' : '2026-01-01 10:00:00',
            ]);
            DB::table('staff_notification')->insert([
                'Staff_ID' => 1,
                'Notification_ID' => $id,
                'read_at' => $id === 1 ? null : '2026-01-01 10:00:00',
            ]);
        }

        for ($id = 1; $id <= 16; $id++) {
            DB::table('notice')->insert([
                'Notice_ID' => $id,
                'Notice_name' => 'Notis '.$id,
                'Notice_Description' => 'Maklumat notis.',
                'Notice_type' => 'Spesifik',
                'Notice_date' => $id === 1 ? '2025-01-01 10:00:00' : '2026-01-01 10:00:00',
            ]);
            DB::table('staff_notice')->insert([
                'Staff_ID' => 1,
                'Notice_ID' => $id,
                'isRead' => $id === 1 ? 'Belum Dibaca' : 'Dibaca',
            ]);
        }

        $data = $this->app->make(NotificationPanelQuery::class)->forStaff(1);
        $this->assertStringContainsString('Tandakan semua notifikasi dibaca (1)', view('partials.itemnotif', $data)->render());
        $this->assertStringContainsString('Tandakan semua notis dibaca (1)', view('partials.itemnotice', $data)->render());

        $feed = $this->withSession($this->staffSession(1))->get(route('notification.feed'))->assertOk()
            ->assertJsonPath('jumlahNotification', 1)
            ->assertJsonPath('jumlahNotice', 1);
        $this->assertStringContainsString('Tandakan semua notifikasi dibaca (1)', $feed->json('html'));
        $this->assertStringContainsString('Tandakan semua notis dibaca (1)', $feed->json('htmlNotice'));
        $this->assertStringNotContainsString('Notifikasi 1</', $feed->json('html'));
        $this->assertStringNotContainsString('Notis 1</', $feed->json('htmlNotice'));
    }

    public function test_marking_all_as_read_requires_a_staff_session(): void
    {
        $this->post(route('notification.read-all'))->assertRedirect(route('login.form'));
        $this->post(route('notice.read-all'))->assertRedirect(route('login.form'));
    }

    public function test_marking_all_as_read_with_json_returns_no_content_and_updates_only_the_current_staff(): void
    {
        $this->createNoticeTables();
        $this->createStaff(1);
        $this->createStaff(2);
        DB::table('staff_notification')->insert([
            ['Staff_ID' => 1, 'Notification_ID' => 1, 'read_at' => null],
            ['Staff_ID' => 2, 'Notification_ID' => 1, 'read_at' => null],
        ]);
        DB::table('staff_notice')->insert([
            ['Staff_ID' => 1, 'Notice_ID' => 1, 'isRead' => 'Belum Dibaca'],
            ['Staff_ID' => 2, 'Notice_ID' => 1, 'isRead' => 'Belum Dibaca'],
        ]);

        $this->withSession($this->staffSession(1))
            ->postJson(route('notification.read-all'), ['Staff_ID' => 2])->assertNoContent();
        $this->assertDatabaseMissing('staff_notification', ['Staff_ID' => 1, 'Notification_ID' => 1, 'read_at' => null]);
        $this->assertDatabaseHas('staff_notification', ['Staff_ID' => 2, 'Notification_ID' => 1, 'read_at' => null]);

        $this->postJson(route('notice.read-all'), ['Staff_ID' => 2])->assertNoContent();
        $this->assertDatabaseHas('staff_notice', ['Staff_ID' => 1, 'Notice_ID' => 1, 'isRead' => 'Dibaca']);
        $this->assertDatabaseHas('staff_notice', ['Staff_ID' => 2, 'Notice_ID' => 1, 'isRead' => 'Belum Dibaca']);
    }

    public function test_marking_all_as_read_with_json_requires_a_staff_session(): void
    {
        $this->postJson(route('notification.read-all'))->assertUnauthorized();
        $this->postJson(route('notice.read-all'))->assertUnauthorized();
    }

    public function test_reading_notice_updates_only_the_current_staff_record(): void
    {
        $this->createNoticeTables();
        $this->createStaff(1);
        $this->createStaff(2);

        DB::table('notice')->insert([
            'Notice_ID' => 20,
            'Notice_name' => 'Notis untuk staf',
            'Notice_Description' => 'Kandungan notis.',
            'Notice_type' => 'Spesifik',
            'Notice_date' => '2026-10-05 08:00:00',
            'createdBy' => 2,
        ]);
        DB::table('staff_notice')->insert([
            ['Staff_ID' => 1, 'Notice_ID' => 20, 'isRead' => 'Belum Dibaca'],
            ['Staff_ID' => 2, 'Notice_ID' => 20, 'isRead' => 'Belum Dibaca'],
        ]);

        $response = $this->withSession($this->staffSession(1))
            ->post(route('notice.read', 20));

        $response->assertRedirect(route('notice.show', 20));
        $this->assertDatabaseHas('staff_notice', [
            'Staff_ID' => 1,
            'Notice_ID' => 20,
            'isRead' => 'Dibaca',
        ]);
        $this->assertDatabaseHas('staff_notice', [
            'Staff_ID' => 2,
            'Notice_ID' => 20,
            'isRead' => 'Belum Dibaca',
        ]);
    }

    public function test_reading_notice_preserves_a_non_empty_search_query(): void
    {
        $this->createNoticeTables();
        $this->createStaff(1);

        DB::table('notice')->insert([
            'Notice_ID' => 20,
            'Notice_name' => 'Notis untuk staf',
            'Notice_Description' => 'Kandungan notis.',
            'Notice_type' => 'Spesifik',
            'Notice_date' => '2026-10-05 08:00:00',
            'createdBy' => 1,
        ]);
        DB::table('staff_notice')->insert([
            'Staff_ID' => 1,
            'Notice_ID' => 20,
            'isRead' => 'Belum Dibaca',
        ]);

        $response = $this->withSession($this->staffSession(1))
            ->post(route('notice.read', 20), [
                'q' => '  carian notis  ',
                'page' => 2,
            ]);

        $response->assertRedirect(route('notice.show', [
            'notice' => 20,
            'q' => 'carian notis',
            'page' => 2,
        ]));
        $this->assertDatabaseHas('staff_notice', [
            'Staff_ID' => 1,
            'Notice_ID' => 20,
            'isRead' => 'Dibaca',
        ]);
    }

    public function test_notice_list_paginates_search_results_and_keeps_the_search_query(): void
    {
        $this->createNoticeTables();
        $this->createStaff(1);
        $this->createStaff(2);

        $notices = [];
        $staffNotices = [];

        for ($noticeId = 20; $noticeId <= 40; $noticeId++) {
            $notices[] = [
                'Notice_ID' => $noticeId,
                'Notice_name' => 'Carian pagination '.$noticeId,
                'Notice_Description' => 'Notis untuk diuji.',
                'Notice_type' => 'Spesifik',
                'Notice_date' => '2026-10-05 08:00:00',
                'createdBy' => 2,
            ];
            $staffNotices[] = [
                'Staff_ID' => 1,
                'Notice_ID' => $noticeId,
                'isRead' => 'Belum Dibaca',
            ];
        }

        DB::table('notice')->insert($notices);
        DB::table('staff_notice')->insert($staffNotices);

        $response = $this->withSession($this->staffSession(1))
            ->get(route('notice.show', [
                'notice' => 20,
                'q' => 'Carian pagination',
                'page' => 2,
            ]));

        $response->assertOk();
        $senarai = $response->viewData('senarai');
        $this->assertSame(21, $senarai->total());
        $this->assertSame(2, $senarai->currentPage());
        $this->assertSame([30, 29, 28, 27, 26, 25, 24, 23, 22, 21], $senarai->pluck('Notice_ID')->all());
        $response->assertSee('Senarai notis (21)');
        $response->assertSeeText('Papar 11 hingga 20 daripada 21 jumlah keseluruhan rekod');
        $response->assertSeeText('2 daripada 3 halaman');
        $response->assertSee('<nav class="record-pagination-nav notice-pagination"', false);
        $response->assertSee('data-pagination-toggle', false);
        $response->assertSee('data-page-url="'.e(route('notice.show', [
            'notice' => 20,
            'q' => 'Carian pagination',
            'page' => 2,
        ])).'"', false);
        $response->assertSee('max="3"', false);
        $response->assertDontSee('record-pagination-jump-submit', false);
        $response->assertSee(route('notice.show', [
            'notice' => 20,
            'q' => 'Carian pagination',
            'page' => 1,
        ]));
        $response->assertSee(route('notice.show', [
            'notice' => 20,
            'q' => 'Carian pagination',
            'page' => 3,
        ]));
    }

    public function test_notice_list_shows_only_page_one_when_notice_count_is_within_limit(): void
    {
        $this->createNoticeTables();
        $this->createStaff(1);

        $notices = [];
        $staffNotices = [];

        for ($noticeId = 20; $noticeId <= 26; $noticeId++) {
            $notices[] = [
                'Notice_ID' => $noticeId,
                'Notice_name' => 'Notis '.$noticeId,
                'Notice_Description' => 'Kandungan notis.',
                'Notice_type' => 'Spesifik',
                'Notice_date' => '2026-10-05 08:00:00',
                'createdBy' => 1,
            ];
            $staffNotices[] = [
                'Staff_ID' => 1,
                'Notice_ID' => $noticeId,
                'isRead' => 'Belum Dibaca',
            ];
        }

        DB::table('notice')->insert($notices);
        DB::table('staff_notice')->insert($staffNotices);

        $response = $this->withSession($this->staffSession(1))
            ->get(route('notice.show', 20));

        $response->assertSee('<nav class="record-pagination-nav notice-pagination"', false);
        $response->assertSeeText('1 daripada 1 halaman');
        $response->assertSee('aria-label="Halaman pertama" aria-disabled="true"', false);
        $response->assertDontSee('class="kenalan"', false);
        $response->assertSee('Hak Cipta Terpelihara &copy; Majlis Daerah Marang', false);
    }

    public function test_notice_pagination_shows_empty_summary_when_search_has_no_results(): void
    {
        $this->createNoticeTables();
        $this->createStaff(1);

        DB::table('notice')->insert([
            'Notice_ID' => 20,
            'Notice_name' => 'Notis rasmi',
            'Notice_Description' => 'Kandungan notis.',
            'Notice_type' => 'Spesifik',
            'Notice_date' => '2026-10-05 08:00:00',
            'createdBy' => 1,
        ]);
        DB::table('staff_notice')->insert([
            'Staff_ID' => 1,
            'Notice_ID' => 20,
            'isRead' => 'Belum Dibaca',
        ]);

        $response = $this->withSession($this->staffSession(1))
            ->get(route('notice.show', ['notice' => 20, 'q' => 'tiada padanan']));

        $response->assertSee('record-pagination-bar notice-pagination-bar', false);
        $response->assertSeeText('Tiada rekod untuk dipaparkan.');
        $response->assertDontSee('<nav class="record-pagination-nav notice-pagination"', false);
    }

    public function test_notice_details_are_shown_only_to_the_intended_staff(): void
    {
        $this->createNoticeTables();
        $this->createStaff(1);
        $this->createStaff(2);

        DB::table('notice')->insert([
            'Notice_ID' => 20,
            'Notice_name' => 'Notis rasmi',
            'Notice_Description' => '<script>alert("xss")</script>',
            'Notice_type' => 'Spesifik',
            'Notice_date' => '2026-10-05 14:35:00',
            'createdBy' => 2,
        ]);
        DB::table('staff_notice')->insert([
            'Staff_ID' => 1,
            'Notice_ID' => 20,
            'isRead' => 'Belum Dibaca',
        ]);

        $response = $this->withSession($this->staffSession(1))
            ->get(route('notice.show', 20));

        $response->assertOk();
        $response->assertSee('Notis rasmi');
        $response->assertSee('Staff 2');
        $response->assertSee('05/10/2026 14:35');
        $response->assertDontSee('05/10/2026 2:35 PM');
        $response->assertDontSee('Cetak gambar');
        $response->assertSee('&lt;script&gt;', false);
        $response->assertDontSee('<script>alert("xss")</script>', false);
        $response->assertSee('data-auto-submit-search', false);
        $response->assertSee('data-results-target="noticeResults"', false);
        $response->assertSee('data-summary-target="noticeListHeading"', false);
        $response->assertSee('data-auto-submit-query', false);
        $response->assertSee('id="noticeListHeading"', false);
        $response->assertSee('id="noticeResults" class="notice-results" data-async-results', false);
        $response->assertDontSee('<button type="submit"><b>Cari</b></button>', false);
        $this->assertDatabaseHas('staff_notice', [
            'Staff_ID' => 1,
            'Notice_ID' => 20,
            'isRead' => 'Belum Dibaca',
        ]);
    }

    public function test_specific_notice_shows_recipient_names_while_all_staff_notice_keeps_group_label(): void
    {
        $this->createNoticeTables();
        $this->createStaff(1);
        $this->createStaff(2);

        DB::table('notice')->insert([
            [
                'Notice_ID' => 20,
                'Notice_name' => 'Notis khusus',
                'Notice_Description' => 'Untuk staf terpilih.',
                'Notice_type' => 'Spesifik',
                'Notice_date' => '2026-10-05 08:00:00',
                'createdBy' => 2,
            ],
            [
                'Notice_ID' => 21,
                'Notice_name' => 'Notis semua',
                'Notice_Description' => 'Untuk semua staf.',
                'Notice_type' => 'Semua staf',
                'Notice_date' => '2026-10-04 08:00:00',
                'createdBy' => 2,
            ],
        ]);
        DB::table('staff_notice')->insert([
            ['Staff_ID' => 1, 'Notice_ID' => 20, 'isRead' => 'Belum Dibaca'],
            ['Staff_ID' => 2, 'Notice_ID' => 20, 'isRead' => 'Belum Dibaca'],
            ['Staff_ID' => 1, 'Notice_ID' => 21, 'isRead' => 'Belum Dibaca'],
            ['Staff_ID' => 2, 'Notice_ID' => 21, 'isRead' => 'Belum Dibaca'],
        ]);

        $specificResponse = $this->withSession($this->staffSession(1))
            ->get(route('notice.show', 20));

        $specificResponse->assertSee('Staff 1, Staff 2');

        $allStaffResponse = $this->withSession($this->staffSession(1))
            ->get(route('notice.show', 21));

        $allStaffResponse->assertSee('Semua staf IT');
    }

    public function test_staff_who_is_not_a_notice_recipient_cannot_view_its_details(): void
    {
        $this->createNoticeTables();
        $this->createStaff(1);
        $this->createStaff(2);

        DB::table('notice')->insert([
            'Notice_ID' => 20,
            'Notice_name' => 'Notis terhad',
            'Notice_Description' => 'Kandungan untuk staf pertama.',
            'Notice_type' => 'Spesifik',
            'Notice_date' => '2026-10-05 08:00:00',
            'createdBy' => 1,
        ]);
        DB::table('staff_notice')->insert([
            'Staff_ID' => 1,
            'Notice_ID' => 20,
            'isRead' => 'Belum Dibaca',
        ]);

        $response = $this->withSession($this->staffSession(2))
            ->get(route('notice.show', 20));

        $response->assertNotFound();
    }

    public function test_notice_list_search_matches_title_or_description_for_current_staff(): void
    {
        $this->createNoticeTables();
        $this->createStaff(1);
        $this->createStaff(2);

        DB::table('notice')->insert([
            [
                'Notice_ID' => 20,
                'Notice_name' => 'Notis terpilih',
                'Notice_Description' => 'Kandungan notis yang sedang dibuka.',
                'Notice_type' => 'Spesifik',
                'Notice_date' => '2026-10-05 08:00:00',
                'createdBy' => 2,
            ],
            [
                'Notice_ID' => 21,
                'Notice_name' => 'Carian Unik Tajuk',
                'Notice_Description' => 'Kandungan lain.',
                'Notice_type' => 'Spesifik',
                'Notice_date' => '2026-10-04 08:00:00',
                'createdBy' => 2,
            ],
            [
                'Notice_ID' => 22,
                'Notice_name' => 'Tajuk lain',
                'Notice_Description' => 'Kandungan carian unik.',
                'Notice_type' => 'Spesifik',
                'Notice_date' => '2026-10-03 08:00:00',
                'createdBy' => 2,
            ],
            [
                'Notice_ID' => 23,
                'Notice_name' => 'Carian Unik milik staf lain',
                'Notice_Description' => 'Jangan dipaparkan.',
                'Notice_type' => 'Spesifik',
                'Notice_date' => '2026-10-02 08:00:00',
                'createdBy' => 1,
            ],
        ]);

        DB::table('staff_notice')->insert([
            ['Staff_ID' => 1, 'Notice_ID' => 20, 'isRead' => 'Dibaca'],
            ['Staff_ID' => 1, 'Notice_ID' => 21, 'isRead' => 'Belum Dibaca'],
            ['Staff_ID' => 1, 'Notice_ID' => 22, 'isRead' => 'Belum Dibaca'],
            ['Staff_ID' => 2, 'Notice_ID' => 23, 'isRead' => 'Belum Dibaca'],
        ]);

        $response = $this->withSession($this->staffSession(1))
            ->get(route('notice.show', ['notice' => 20, 'q' => 'Carian Unik']));

        $response->assertOk();
        $response->assertViewHas('carian', 'Carian Unik');
        $response->assertViewHas('senarai', function ($senarai): bool {
            return $senarai->pluck('Notice_ID')->all() === [21, 22];
        });
    }

    public function test_notice_index_lists_only_recipient_notices_without_marking_them_as_read(): void
    {
        $this->createNoticeTables();
        $this->createStaff(1);
        $this->createStaff(2);

        DB::table('notice')->insert([
            ['Notice_ID' => 20, 'Notice_name' => 'Notis untuk anda', 'Notice_Description' => 'Butiran pertama', 'Notice_type' => 'Spesifik'],
            ['Notice_ID' => 21, 'Notice_name' => 'Notis staf lain', 'Notice_Description' => 'Butiran kedua', 'Notice_type' => 'Spesifik'],
        ]);
        DB::table('staff_notice')->insert([
            ['Staff_ID' => 1, 'Notice_ID' => 20, 'isRead' => 'Belum Dibaca'],
            ['Staff_ID' => 2, 'Notice_ID' => 21, 'isRead' => 'Belum Dibaca'],
        ]);

        $this->withSession($this->staffSession(1))->get(route('notice.index'))
            ->assertOk()
            ->assertSee('Notis untuk anda')
            ->assertDontSee('Notis staf lain')
            ->assertDontSee('Butiran pertama');

        $this->get(route('notice.index', ['q' => 'carian tidak sepadan']))
            ->assertOk()->assertSee('Maaf, tiada notis ditemui untuk carian ini.');

        $this->assertDatabaseHas('staff_notice', ['Staff_ID' => 1, 'Notice_ID' => 20, 'isRead' => 'Belum Dibaca']);
    }

    public function test_get_request_does_not_mark_notice_as_read(): void
    {
        $this->createNoticeTables();
        $this->createStaff(1);

        DB::table('staff_notice')->insert([
            'Staff_ID' => 1,
            'Notice_ID' => 20,
            'isRead' => 'Belum Dibaca',
        ]);

        $response = $this->withSession($this->staffSession(1))
            ->get(route('notice.read', 20));

        $response->assertMethodNotAllowed();
        $this->assertDatabaseHas('staff_notice', [
            'Staff_ID' => 1,
            'Notice_ID' => 20,
            'isRead' => 'Belum Dibaca',
        ]);
    }

    public function test_notification_is_marked_read_by_post_only(): void
    {
        $this->createNoticeTables();
        $this->createStaff(1);

        DB::table('notification')->insert([
            'Notification_ID' => 30,
            'Notification_title' => 'Aduan baharu',
            'Notification_desc' => 'Aduan untuk tindakan.',
            'notification_date' => now(),
            'c_ID' => null,
        ]);
        DB::table('staff_notification')->insert([
            'Staff_ID' => 1,
            'Notification_ID' => 30,
            'read_at' => null,
        ]);

        $getResponse = $this->withSession($this->staffSession(1))
            ->get(route('notification.read', 30));

        $getResponse->assertStatus(405);
        $this->assertNull(DB::table('staff_notification')
            ->where('Staff_ID', 1)
            ->where('Notification_ID', 30)
            ->value('read_at'));

        $postResponse = $this->post(route('notification.read', 30));

        $postResponse->assertRedirect(route('complaint.index'));
        $this->assertNotNull(DB::table('staff_notification')
            ->where('Staff_ID', 1)
            ->where('Notification_ID', 30)
            ->value('read_at'));
    }

    private function createNoticeTables(): void
    {
        Schema::create('staff', function (Blueprint $table): void {
            $table->string('Staff_Role')->default('Staf');
            $table->unsignedInteger('Staff_ID')->primary();
            $table->string('Staff_Name');
            $table->string('Staff_Password')->nullable();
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

        Schema::create('asset', function (Blueprint $table): void {
            $table->string('asset_ID')->primary();
            $table->string('asset_status')->nullable();
            $table->unsignedInteger('Staff_ID')->nullable();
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

        Schema::create('notice_attachments', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('Notice_ID');
            $table->string('path');
            $table->string('original_name')->nullable();
            $table->timestamps();
        });
    }

    private function createStaff(int $staffId, string $position = 'Pegawai Teknologi Maklumat', string $role = 'Staf'): void
    {
        DB::table('staff')->insert([
            'Staff_ID' => $staffId,
            'Staff_Name' => 'Staff '.$staffId,
            'Staff_Position' => $position,
            'Staff_Role' => $role,
            'Email' => "staff{$staffId}@example.com",
            'PhoneNo' => '0123456789',
            'Staff_Status' => 'Aktif',
        ]);
    }

    private function fakePngUpload(string $name = 'paparan.png'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent(
            $name,
            base64_decode(
                'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+j/s8AAAAASUVORK5CYII='
            )
        );
    }

    private function staffSession(int $staffId): array
    {
        return [
            'Staff_ID' => $staffId,
            'Staff_Name' => 'Staff '.$staffId,
            'Staff_Position' => 'Pegawai Teknologi Maklumat',
            'last_activity' => time(),
        ];
    }
}
