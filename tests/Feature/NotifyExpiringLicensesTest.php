<?php

namespace Tests\Feature;

use App\Events\StaffNotificationUpdated;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class NotifyExpiringLicensesTest extends TestCase
{
    public function test_licenses_expiring_in_thirty_days_notify_all_active_staff_once(): void
    {
        $this->createLicenseNotificationTables();
        $this->travelTo('2026-10-08 08:00:00');
        Event::fake([StaffNotificationUpdated::class]);

        DB::table('staff')->insert([
            ['Staff_ID' => 1, 'Staff_Status' => 'Aktif'],
            ['Staff_ID' => 2, 'Staff_Status' => 'Aktif'],
            ['Staff_ID' => 3, 'Staff_Status' => 'Tidak Aktif'],
        ]);
        DB::table('asset')->insert([
            ['asset_ID' => 'ICT-2001', 'asset_category' => 'Lesen'],
            ['asset_ID' => 'ICT-2002', 'asset_category' => 'Lesen Perisian'],
            ['asset_ID' => 'ICT-2003', 'asset_category' => 'Hardware_Accessories'],
            ['asset_ID' => 'ICT-2004', 'asset_category' => 'license'],
        ]);

        DB::table('asset')->insert(['asset_ID' => 'ICT-2000', 'asset_category' => 'license', 'asset_status' => 'Dipadam']);

        $expiringLicenseId = DB::table('license')->insertGetId([
            'license_name' => 'Lesen antivirus',
            'expiration_date' => '2026-11-07',
        ]);
        $licenseExpiringEarlierId = DB::table('license')->insertGetId([
            'license_name' => 'Lesen sudah tamat',
            'expiration_date' => '2026-10-07',
        ]);
        $licenseExpiringLaterId = DB::table('license')->insertGetId([
            'license_name' => 'Lesen tamat kemudian',
            'expiration_date' => '2026-11-08',
        ]);
        $renewedLicenseId = DB::table('license')->insertGetId([
            'license_name' => 'Langganan yang telah diperbaharui',
            'expiration_date' => '2027-10-15',
        ]);

        DB::table('asset_license')->insert([
            ['asset_ID' => 'ICT-2000', 'License_ID' => $expiringLicenseId, 'renew_at' => null],
            ['asset_ID' => 'ICT-2001', 'License_ID' => $expiringLicenseId, 'renew_at' => null],
            ['asset_ID' => 'ICT-2002', 'License_ID' => $expiringLicenseId, 'renew_at' => null],
            ['asset_ID' => 'ICT-2001', 'License_ID' => $licenseExpiringEarlierId, 'renew_at' => null],
            ['asset_ID' => 'ICT-2001', 'License_ID' => $licenseExpiringLaterId, 'renew_at' => null],
            ['asset_ID' => 'ICT-2004', 'License_ID' => $renewedLicenseId, 'renew_at' => null],
            [
                'asset_ID' => 'ICT-2004',
                'License_ID' => $renewedLicenseId,
                'renew_at' => '2026-10-01',
            ],
        ]);

        $this->artisan('licenses:notify-expiring')
            ->expectsOutput('Notifikasi lesen dicipta: 1.')
            ->assertSuccessful();

        $this->assertDatabaseCount('notification', 1);
        $this->assertDatabaseHas('notification', [
            'Notification_title' => 'Peringatan untuk pembaharuan langganan lesen',
            'Notification_desc' => 'Langganan lesen perisian "Lesen antivirus" bagi aset ICT-2001 akan tamat tempoh pada 07/11/2026. Sila perbaharui langganan sebelum tarikh tersebut. Rujukan lesen [Lesen #1].',
            'asset_ID' => 'ICT-2001',
            'c_ID' => null,
        ]);
        $this->assertSame(2, DB::table('staff_notification')->count());
        $this->assertDatabaseHas('staff_notification', [
            'Staff_ID' => 1,
            'read_at' => null,
        ]);
        $this->assertDatabaseHas('staff_notification', [
            'Staff_ID' => 2,
            'read_at' => null,
        ]);
        $this->assertDatabaseMissing('staff_notification', [
            'Staff_ID' => 3,
        ]);
        Event::assertDispatched(StaffNotificationUpdated::class);

        $this->artisan('licenses:notify-expiring')
            ->expectsOutput('Notifikasi lesen dicipta: 0.')
            ->assertSuccessful();

        $this->assertDatabaseCount('notification', 1);
        $this->assertSame(2, DB::table('staff_notification')->count());
    }

    public function test_missed_reminders_are_sent_once_per_license_expiry_and_again_after_renewal(): void
    {
        $this->createLicenseNotificationTables();
        $this->travelTo('2026-11-16 08:00:00');
        Event::fake([StaffNotificationUpdated::class]);

        DB::table('staff')->insert(['Staff_ID' => 1, 'Staff_Status' => 'Aktif']);
        DB::table('asset')->insert([
            ['asset_ID' => 'ICT-1', 'asset_category' => 'license'],
            ['asset_ID' => 'ICT-2', 'asset_category' => 'license'],
            ['asset_ID' => 'ICT-3', 'asset_category' => 'license'],
            ['asset_ID' => 'ICT-4', 'asset_category' => 'license'],
        ]);
        DB::table('license')->insert([
            ['License_ID' => 1, 'license_name' => 'Terlepas', 'expiration_date' => '2026-11-27'],
            ['License_ID' => 2, 'license_name' => 'Tamat hari ini', 'expiration_date' => '2026-11-16'],
            ['License_ID' => 3, 'license_name' => 'Sudah tamat', 'expiration_date' => '2026-11-15'],
            ['License_ID' => 4, 'license_name' => 'Lebih 30 hari', 'expiration_date' => '2026-12-17'],
        ]);
        foreach (range(1, 4) as $id) {
            DB::table('asset_license')->insert(['asset_ID' => 'ICT-'.$id, 'License_ID' => $id]);
        }

        $this->artisan('licenses:notify-expiring')
            ->expectsOutput('Notifikasi lesen dicipta: 2.')
            ->assertSuccessful();
        $this->assertDatabaseCount('notification', 2);
        $this->assertDatabaseHas('notification', [
            'asset_ID' => 'ICT-1',
            'Notification_desc' => 'Langganan lesen perisian "Terlepas" bagi aset ICT-1 akan tamat tempoh pada 27/11/2026. Sila perbaharui langganan sebelum tarikh tersebut. Rujukan lesen [Lesen #1].',
        ]);
        $this->assertDatabaseHas('notification', ['asset_ID' => 'ICT-2']);

        $this->travelTo('2026-11-17 08:00:00');
        $this->artisan('licenses:notify-expiring')
            ->expectsOutput('Notifikasi lesen dicipta: 1.')
            ->assertSuccessful();
        $this->assertDatabaseCount('notification', 3);
        $this->assertDatabaseHas('notification', ['asset_ID' => 'ICT-4']);

        DB::table('license')->where('License_ID', 1)->update(['expiration_date' => '2026-12-10']);
        $this->artisan('licenses:notify-expiring')
            ->expectsOutput('Notifikasi lesen dicipta: 1.')
            ->assertSuccessful();
        $this->assertDatabaseCount('notification', 4);
        $this->assertDatabaseHas('notification', [
            'asset_ID' => 'ICT-1',
            'Notification_desc' => 'Langganan lesen perisian "Terlepas" bagi aset ICT-1 akan tamat tempoh pada 10/12/2026. Sila perbaharui langganan sebelum tarikh tersebut. Rujukan lesen [Lesen #1].',
        ]);
    }

    public function test_shared_license_gets_one_replacement_reminder_when_the_original_asset_is_deleted(): void
    {
        $this->createLicenseNotificationTables();
        $this->travelTo('2026-11-16 08:00:00');
        Event::fake([StaffNotificationUpdated::class]);

        DB::table('staff')->insert(['Staff_ID' => 1, 'Staff_Status' => 'Aktif']);
        $licenseId = DB::table('license')->insertGetId([
            'license_name' => 'Lesen dikongsi',
            'expiration_date' => '2026-11-27',
        ]);
        foreach (['ICT-A', 'ICT-B'] as $assetId) {
            DB::table('asset')->insert(['asset_ID' => $assetId, 'asset_category' => 'license', 'asset_status' => 'Baik']);
            DB::table('asset_license')->insert(['asset_ID' => $assetId, 'License_ID' => $licenseId]);
        }

        $this->artisan('licenses:notify-expiring')->expectsOutput('Notifikasi lesen dicipta: 1.')->assertSuccessful();
        $this->assertDatabaseHas('notification', ['asset_ID' => 'ICT-A']);
        $this->assertDatabaseMissing('notification', ['asset_ID' => 'ICT-B']);
        DB::table('asset')->where('asset_ID', 'ICT-A')->update(['asset_status' => 'Dipadam']);

        $this->artisan('licenses:notify-expiring')->expectsOutput('Notifikasi lesen dicipta: 1.')->assertSuccessful();
        $this->assertDatabaseHas('notification', ['asset_ID' => 'ICT-A']);
        $this->assertDatabaseHas('notification', ['asset_ID' => 'ICT-B']);
        $this->assertDatabaseCount('staff_notification', 2);

        DB::table('staff_notification')->update(['read_at' => now()]);
        $this->artisan('licenses:notify-expiring')->expectsOutput('Notifikasi lesen dicipta: 0.')->assertSuccessful();

        DB::table('asset')->where('asset_ID', 'ICT-B')->update(['asset_status' => 'Dipadam']);
        $this->artisan('licenses:notify-expiring')->expectsOutput('Notifikasi lesen dicipta: 0.')->assertSuccessful();
        $this->assertDatabaseCount('notification', 2);
        Event::assertDispatchedTimes(StaffNotificationUpdated::class, 2);
    }

    private function createLicenseNotificationTables(): void
    {
        Schema::create('staff', function (Blueprint $table): void {
            $table->unsignedInteger('Staff_ID')->primary();
            $table->string('Staff_Status');
        });

        Schema::create('asset', function (Blueprint $table): void {
            $table->string('asset_ID')->primary();
            $table->string('asset_category');
            $table->string('asset_status')->nullable();
        });

        Schema::create('license', function (Blueprint $table): void {
            $table->increments('License_ID');
            $table->string('license_name');
            $table->date('expiration_date')->nullable();
        });

        Schema::create('asset_license', function (Blueprint $table): void {
            $table->bigIncrements('asset_license_ID');
            $table->string('asset_ID');
            $table->unsignedInteger('License_ID')->nullable();
            $table->date('renew_at')->nullable();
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
