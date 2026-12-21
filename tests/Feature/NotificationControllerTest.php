<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class NotificationControllerTest extends TestCase
{
    public function test_notification_feed_limits_both_descriptions_to_twenty_words(): void
    {
        $description = 'word01 word02 word03 word04 word05 word06 word07 word08 word09 word10 word11 word12 word13 word14 word15 word16 word17 word18 word19 word20 word21';

        $this->createNotificationTables();

        Schema::create('notice', function (Blueprint $table): void {
            $table->unsignedInteger('Notice_ID')->primary();
            $table->string('Notice_name');
            $table->text('Notice_Description');
            $table->string('Notice_type');
            $table->dateTime('Notice_date')->nullable();
        });

        Schema::create('staff_notice', function (Blueprint $table): void {
            $table->unsignedInteger('Staff_ID');
            $table->unsignedInteger('Notice_ID');
            $table->string('isRead')->nullable();
        });

        DB::table('staff')->insert([
            'Staff_ID' => 1,
            'Staff_Status' => 'Aktif',
        ]);
        DB::table('notification')->insert([
            'Notification_ID' => 15,
            'Notification_title' => 'Notifikasi panjang',
            'Notification_desc' => $description,
            'notification_date' => now(),
        ]);
        DB::table('staff_notification')->insert([
            'Staff_ID' => 1,
            'Notification_ID' => 15,
        ]);
        DB::table('asset')->insert(['asset_ID' => 'ICT-HIDDEN', 'asset_status' => 'Dipadam']);
        DB::table('notification')->insert([
            'Notification_ID' => 16,
            'Notification_title' => 'Peringatan aset dipadam',
            'Notification_desc' => 'Lesen untuk ICT-HIDDEN akan tamat tempoh.',
            'notification_date' => now(),
            'asset_ID' => 'ICT-HIDDEN',
        ]);
        DB::table('staff_notification')->insert(['Staff_ID' => 1, 'Notification_ID' => 16]);
        DB::table('notice')->insert([
            'Notice_ID' => 20,
            'Notice_name' => 'Notis panjang',
            'Notice_Description' => $description,
            'Notice_type' => 'Semua staf',
            'Notice_date' => now(),
        ]);
        DB::table('staff_notice')->insert([
            'Staff_ID' => 1,
            'Notice_ID' => 20,
            'isRead' => 'Belum Dibaca',
        ]);

        $response = $this->withSession([
            'Staff_ID' => 1,
            'last_activity' => time(),
        ])->get(route('notification.feed'));

        $expectedDescription = 'word01 word02 word03 word04 word05 word06 word07 word08 word09 word10 word11 word12 word13 word14 word15 word16 word17 word18 word19 word20';
        $notificationHtml = $response->json('html');
        $noticeHtml = $response->json('htmlNotice');

        $response->assertOk()
            ->assertCookieMissing(config('session.cookie'))
            ->assertCookieMissing('XSRF-TOKEN');
        $response->assertJsonPath('jumlahNotification', 1);
        $this->assertStringNotContainsString('ICT-HIDDEN', $notificationHtml);
        $this->post(route('notification.read', 16))->assertNotFound();
        $this->assertDatabaseHas('staff_notification', ['Notification_ID' => 16, 'read_at' => null]);
        $this->assertStringContainsString($expectedDescription, $notificationHtml);
        $this->assertStringNotContainsString('word21', $notificationHtml);
        $this->assertStringContainsString($expectedDescription, $noticeHtml);
        $this->assertStringNotContainsString('word21', $noticeHtml);
        $this->assertDatabaseHas('notification', [
            'Notification_ID' => 15,
            'Notification_desc' => $description,
        ]);
        $this->assertDatabaseHas('notice', [
            'Notice_ID' => 20,
            'Notice_Description' => $description,
        ]);
    }

    public function test_reading_a_license_expiry_notification_opens_the_selected_license(): void
    {
        $this->createNotificationTables();

        DB::table('staff')->insert([
            'Staff_ID' => 1,
            'Staff_Status' => 'Aktif',
        ]);
        DB::table('notification')->insert([
            'Notification_ID' => 15,
            'Notification_title' => 'Lesen perisian hampir tamat tempoh',
            'Notification_desc' => 'Lesen antivirus akan tamat tempoh.',
            'notification_date' => now(),
            'c_ID' => null,
            'asset_ID' => 'ICT-2001',
        ]);
        DB::table('staff_notification')->insert([
            'Staff_ID' => 1,
            'Notification_ID' => 15,
            'read_at' => null,
        ]);

        $response = $this->withSession([
            'Staff_ID' => 1,
            'last_activity' => time(),
        ])->post(route('notification.read', 15));

        $licenseUrl = route('asset.index', [
            'category' => 'license',
            'goto_license' => 'ICT-2001',
            'open_asset' => 'ICT-2001',
        ]);
        $response->assertRedirect($licenseUrl);
        $readAt = DB::table('staff_notification')->where('Staff_ID', 1)->where('Notification_ID', 15)->value('read_at');
        $this->assertNotNull($readAt);

        $this->travel(1)->minutes();
        $this->post(route('notification.read', 15))->assertRedirect($licenseUrl);
        $this->assertDatabaseHas('staff_notification', [
            'Staff_ID' => 1,
            'Notification_ID' => 15,
            'read_at' => $readAt,
        ]);
    }

    public function test_staff_cannot_open_notifications_assigned_to_another_staff_member(): void
    {
        $this->createNotificationTables();
        DB::table('staff')->insert([
            ['Staff_ID' => 1, 'Staff_Status' => 'Aktif'],
            ['Staff_ID' => 2, 'Staff_Status' => 'Aktif'],
        ]);
        DB::table('notification')->insert([
            'Notification_ID' => 16,
            'Notification_title' => 'Aduan baharu',
            'Notification_desc' => 'Aduan untuk staf lain.',
            'c_ID' => 42,
        ]);
        DB::table('staff_notification')->insert(['Staff_ID' => 2, 'Notification_ID' => 16, 'read_at' => null]);

        $this->withSession(['Staff_ID' => 1, 'last_activity' => time()])
            ->post(route('notification.read', 16))
            ->assertNotFound();
        $this->post(route('notification.read', 999))->assertNotFound();

        $this->assertDatabaseHas('staff_notification', [
            'Staff_ID' => 2,
            'Notification_ID' => 16,
            'read_at' => null,
        ]);
    }

    private function createNotificationTables(): void
    {
        Schema::create('staff', function (Blueprint $table): void {
            $table->unsignedInteger('Staff_ID')->primary();
            $table->string('Staff_Status');
        });

        Schema::create('asset', function (Blueprint $table): void {
            $table->string('asset_ID')->primary();
            $table->string('asset_status')->nullable();
        });

        Schema::create('notification', function (Blueprint $table): void {
            $table->increments('Notification_ID');
            $table->string('Notification_title');
            $table->text('Notification_desc');
            $table->dateTime('notification_date')->nullable();
            $table->unsignedInteger('c_ID')->nullable();
            $table->string('asset_ID')->nullable();
        });

        Schema::create('staff_notification', function (Blueprint $table): void {
            $table->unsignedInteger('Staff_ID');
            $table->unsignedInteger('Notification_ID');
            $table->dateTime('read_at')->nullable();
        });
    }
}
