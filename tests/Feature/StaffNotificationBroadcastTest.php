<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class StaffNotificationBroadcastTest extends TestCase
{
    public function test_active_staff_can_authorize_the_private_notification_channel(): void
    {
        $this->createStaffTable();
        DB::table('staff')->insert([
            'Staff_ID' => 1,
            'Staff_Status' => 'Aktif',
        ]);
        config([
            'broadcasting.default' => 'pusher',
            'broadcasting.connections.pusher.key' => 'test-app-key',
            'broadcasting.connections.pusher.secret' => 'test-app-secret',
            'broadcasting.connections.pusher.app_id' => 'test-app-id',
            'broadcasting.connections.pusher.options' => [
                'cluster' => 'mt1',
                'useTLS' => false,
            ],
        ]);
        require base_path('routes/channels.php');

        $lastActivity = time() - 600;
        $response = $this->withHeaders(['Accept' => 'application/json'])
            ->withSession([
                'Staff_ID' => 1,
                'last_activity' => $lastActivity,
                'success' => 'Aset berjaya didaftarkan.',
                '_flash.old' => ['success'],
            ])
            ->postJson('/broadcasting/auth', [
                'socket_id' => '1234.5678',
                'channel_name' => 'private-staff-notifications',
            ]);

        $response->assertOk()
            ->assertJsonStructure(['auth'])
            ->assertCookieMissing(config('session.cookie'))
            ->assertCookieMissing('XSRF-TOKEN')
            ->assertSessionHas('last_activity', $lastActivity)
            ->assertSessionHas('success', 'Aset berjaya didaftarkan.');
    }

    public function test_inactive_staff_cannot_authorize_the_private_notification_channel(): void
    {
        $this->createStaffTable();
        DB::table('staff')->insert([
            'Staff_ID' => 1,
            'Staff_Status' => 'Tidak Aktif',
        ]);

        $response = $this->withHeaders(['Accept' => 'application/json'])
            ->withSession([
                'Staff_ID' => 1,
                'last_activity' => time(),
            ])
            ->postJson('/broadcasting/auth', [
                'socket_id' => '1234.5678',
                'channel_name' => 'private-staff-notifications',
            ]);

        $response->assertUnauthorized();
    }

    public function test_guest_cannot_authorize_the_private_notification_channel(): void
    {
        $this->createStaffTable();

        $response = $this->postJson('/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => 'private-staff-notifications',
        ]);

        $response->assertUnauthorized();
    }

    private function createStaffTable(): void
    {
        Schema::create('staff', function (Blueprint $table): void {
            $table->string('Staff_Role')->default('Staf');
            $table->unsignedInteger('Staff_ID')->primary();
            $table->string('Staff_Status');
        });
    }
}
