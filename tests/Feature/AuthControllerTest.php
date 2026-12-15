<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Vite;
use Tests\TestCase;

class AuthControllerTest extends TestCase
{
    public function test_failed_login_clears_the_previous_staff_session(): void
    {
        $this->createStaffTable();

        $response = $this->from(route('login.form'))
            ->withSession([
                'Staff_ID' => 1,
                'Staff_Name' => 'Staf Lama',
                'Staff_Position' => 'Jawatan Lama',
                'last_activity' => time(),
            ])
            ->post(route('login.submit'), [
                'username' => 'staf-baru@example.test',
                'password' => 'salah',
            ]);

        $response->assertRedirect(route('login.form'));
        $response->assertSessionHasErrors([
            'login' => 'E-mel atau kata laluan mungkin tidak sah, atau akaun anda berkemungkinan tidak aktif.',
        ]);
        $response->assertSessionMissing('Staff_ID');
        $response->assertSessionMissing('Staff_Position');
    }

    public function test_failed_login_renders_the_error_for_sweetalert2(): void
    {
        $this->createStaffTable();

        $response = $this->followingRedirects()
            ->from(route('login.form'))
            ->post(route('login.submit'), [
                'username' => 'staf-baru@example.test',
                'password' => 'salah',
            ]);

        $response->assertSee(
            'data-login-error="E-mel atau kata laluan mungkin tidak sah, atau akaun anda berkemungkinan tidak aktif."',
            false
        );
        $response->assertSee(Vite::asset('resources/js/public-feedback.js'));
        $response->assertDontSee('<div class="mesej-ralat">', false);
    }

    public function test_login_validation_rejects_non_text_password_and_displays_the_error(): void
    {
        $this->createStaffTable();
        DB::table('staff')->insert([
            'Staff_ID' => 2,
            'Staff_Name' => 'Staf Ujian',
            'Staff_Position' => 'Juruteknik',
            'Email' => 'ujian@example.test',
            'Staff_Password' => Hash::make('rahsia'),
            'Staff_Status' => 'Aktif',
        ]);

        $response = $this->from(route('login.form'))->post(route('login.submit'), [
            'username' => 'ujian@example.test',
            'password' => ['ralat jenis data'],
        ]);

        $response->assertRedirect(route('login.form'))
            ->assertSessionHasErrors(['password' => 'Kata laluan mesti teks.'])
            ->assertSessionMissing('Staff_ID');

        $sessionCookie = config('session.cookie');
        $this->withCookie($sessionCookie, $response->getCookie($sessionCookie)->getValue())
            ->get(route('login.form'))
            ->assertSee('data-login-error="Kata laluan mesti teks."', false);
    }

    public function test_session_error_is_attached_to_the_login_page_body(): void
    {
        $response = $this->withSession(['error' => 'Sesi tamat, sila log masuk semula.'])
            ->get(route('login.form'));

        $response->assertSee('data-session-error="Sesi tamat, sila log masuk semula."', false);
        $this->assertMatchesRegularExpression(
            '/<body\b[^>]*data-session-error="Sesi tamat, sila log masuk semula\."[^>]*>/',
            $response->getContent()
        );
        $this->assertSame(1, preg_match_all('/<body\b/i', $response->getContent()));
    }

    public function test_login_form_is_not_cached_by_the_browser(): void
    {
        $this->get(route('login.form'))
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_successful_login_replaces_the_previous_staff_session(): void
    {
        $this->createStaffTable();
        $this->createStaffLoginHistoryTable();

        DB::table('staff')->insert([
            'Staff_ID' => 2,
            'Staff_Name' => 'Staf Semasa',
            'Staff_Position' => 'Pentadbir Sistem',
            'Email' => 'semasa@example.test',
            'Staff_Password' => Hash::make('rahsia'),
            'Staff_Status' => 'Aktif',
        ]);

        $response = $this->withSession([
            'Staff_ID' => 1,
            'Staff_Name' => 'Staf Lama',
            'Staff_Position' => 'Jawatan Lama',
            'last_activity' => time(),
        ])->post(route('login.submit'), [
            'username' => 'semasa@example.test',
            'password' => 'rahsia',
        ]);

        $response->assertRedirect(route('staff.dashboard'));
        $response->assertSessionHas('Staff_ID', 2);
        $response->assertSessionHas('Staff_Name', 'Staf Semasa');
        $response->assertSessionHas('Staff_Position', 'Pentadbir Sistem');

        $this->assertDatabaseHas('staff_login_history', [
            'Staff_ID' => 2,
            'logout_at' => null,
            'logout_reason' => null,
        ]);
        $this->assertSame(
            1,
            DB::table('staff_login_history')->where('Staff_ID', 2)->count()
        );
        $this->assertNotNull(
            DB::table('staff_login_history')->where('Staff_ID', 2)->value('login_at')
        );
    }

    public function test_logout_closes_the_active_login_history_with_logout_reason(): void
    {
        $this->createStaffTable();
        $this->createStaffLoginHistoryTable();

        DB::table('staff')->insert([
            'Staff_ID' => 1,
            'Staff_Name' => 'Staf Ujian',
            'Staff_Position' => 'Pentadbir Sistem',
            'Email' => 'ujian@example.test',
            'Staff_Password' => Hash::make('rahsia'),
            'Staff_Status' => 'Aktif',
        ]);

        $loginAt = now()->subMinutes(5);
        $loginHistoryId = DB::table('staff_login_history')->insertGetId([
            'Staff_ID' => 1,
            'login_at' => $loginAt,
            'logout_at' => null,
            'logout_reason' => null,
        ]);

        $response = $this->withSession([
            'Staff_ID' => 1,
            'login_history_id' => $loginHistoryId,
        ])->post(route('logout'));

        $response->assertRedirect(route('login.form'));
        $this->assertDatabaseHas('staff_login_history', [
            'id' => $loginHistoryId,
            'Staff_ID' => 1,
            'logout_reason' => 'logout',
        ]);
        $this->assertNotNull(
            DB::table('staff_login_history')->where('id', $loginHistoryId)->value('logout_at')
        );
        $this->assertSame(
            $loginAt->format('Y-m-d H:i:s'),
            DB::table('staff_login_history')
                ->where('id', $loginHistoryId)
                ->value('login_at')
        );
    }

    public function test_staff_page_request_does_not_change_login_at(): void
    {
        $this->createStaffTable();
        $this->createStaffLoginHistoryTable();
        $this->travelTo(now()->startOfMinute());

        DB::table('staff')->insert([
            'Staff_ID' => 1,
            'Staff_Name' => 'Staf Ujian',
            'Staff_Position' => 'Pentadbir Sistem',
            'Email' => 'ujian@example.test',
            'Staff_Password' => Hash::make('rahsia'),
            'Staff_Status' => 'Aktif',
        ]);

        $loginAt = now()->subHour();
        $loginHistoryId = DB::table('staff_login_history')->insertGetId([
            'Staff_ID' => 1,
            'login_at' => $loginAt,
            'logout_at' => null,
            'logout_reason' => null,
        ]);

        Route::middleware(['web', 'staff.session'])
            ->get('/_test/staff-activity', static fn () => response()->noContent());

        $response = $this->withSession([
            'Staff_ID' => 1,
            'login_history_id' => $loginHistoryId,
            'last_activity' => now()->timestamp,
        ])->get('/_test/staff-activity');

        $response->assertNoContent();
        $this->assertSame(
            $loginAt->format('Y-m-d H:i:s'),
            DB::table('staff_login_history')
                ->where('id', $loginHistoryId)
                ->value('login_at')
        );
    }

    public function test_staff_html_responses_are_not_cached(): void
    {
        $this->createStaffTable();
        DB::table('staff')->insert([
            'Staff_ID' => 1,
            'Staff_Name' => 'Staf Ujian',
            'Staff_Password' => 'unused',
            'Staff_Status' => 'Aktif',
        ]);
        Route::middleware(['web', 'staff.session'])
            ->get('/_test/private-page', static fn () => response('<h1>Portal</h1>'));

        $response = $this->withSession(['Staff_ID' => 1, 'last_activity' => time()])
            ->get('/_test/private-page');

        $response->assertOk()->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_session_check_accepts_original_session_without_extending_activity(): void
    {
        $this->createStaffTable();
        DB::table('staff')->insert([
            'Staff_ID' => 1,
            'Staff_Name' => 'Staf Ujian',
            'Staff_Password' => 'unused',
            'Staff_Status' => 'Aktif',
        ]);
        $lastActivity = time() - 60;

        $response = $this->withSession([
            'Staff_ID' => 1,
            'last_activity' => $lastActivity,
            '_token' => 'original-token',
        ])->withHeaders([
            'Accept' => 'application/json',
            'X-Portal-Session' => hash('sha256', 'original-token'),
        ])->get(route('staff.session.check'));

        $response->assertNoContent()->assertHeader('Cache-Control', 'no-store, private');
        $response->assertSessionHas('last_activity', $lastActivity);
    }

    public function test_session_check_rejects_a_page_from_another_session(): void
    {
        $this->createStaffTable();
        DB::table('staff')->insert([
            'Staff_ID' => 1,
            'Staff_Name' => 'Staf Ujian',
            'Staff_Password' => 'unused',
            'Staff_Status' => 'Aktif',
        ]);

        $response = $this->withSession([
            'Staff_ID' => 1,
            'last_activity' => time(),
            '_token' => 'new-token',
        ])->withHeaders([
            'Accept' => 'application/json',
            'X-Portal-Session' => hash('sha256', 'original-token'),
        ])->get(route('staff.session.check'));

        $response->assertConflict();
    }

    public function test_session_check_rejects_a_logged_out_visitor(): void
    {
        $this->getJson(route('staff.session.check'))->assertUnauthorized();
    }

    public function test_session_check_rejects_an_expired_session(): void
    {
        $this->createStaffTable();
        DB::table('staff')->insert([
            'Staff_ID' => 1,
            'Staff_Name' => 'Staf Ujian',
            'Staff_Password' => 'unused',
            'Staff_Status' => 'Aktif',
        ]);
        $this->app['config']->set('session.staff_idle_timeout_minutes', 15);

        $this->withSession([
            'Staff_ID' => 1,
            'last_activity' => time() - 901,
            '_token' => 'original-token',
        ])->withHeaders([
            'Accept' => 'application/json',
            'X-Portal-Session' => hash('sha256', 'original-token'),
        ])->get(route('staff.session.check'))->assertUnauthorized();
    }

    private function createStaffTable(): void
    {
        Schema::create('staff', function (Blueprint $table): void {
            $table->unsignedInteger('Staff_ID')->primary();
            $table->string('Staff_Name');
            $table->string('Staff_Position')->nullable();
            $table->string('Email')->nullable();
            $table->string('Staff_Password');
            $table->string('Staff_Status')->nullable();
        });
    }

    private function createStaffLoginHistoryTable(): void
    {
        Schema::create('staff_login_history', function (Blueprint $table): void {
            $table->id();
            $table->integer('Staff_ID');
            $table->timestamp('login_at');
            $table->timestamp('logout_at')->nullable();
            $table->string('logout_reason', 32)->nullable();
            $table->foreign('Staff_ID')
                ->references('Staff_ID')
                ->on('staff')
                ->restrictOnDelete();
            $table->index(['Staff_ID', 'login_at']);
        });
    }
}
