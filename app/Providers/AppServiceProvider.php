<?php

namespace App\Providers;

use App\Models\StaffRole;
use Illuminate\Auth\GenericUser;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Auth::viaRequest('staff-session', function (Request $request): ?GenericUser {
            $staffId = $request->session()->get('Staff_ID');

            if (! is_numeric($staffId)) {
                return null;
            }

            $staff = DB::table('staff')
                ->where('Staff_ID', $staffId)
                ->where('Staff_Status', 'Aktif')
                ->first(['Staff_ID', 'Staff_Role']);

            return $staff === null
                ? null
                : new GenericUser([
                    'id' => (int) $staff->Staff_ID,
                    'role' => StaffRole::tryFrom((string) $staff->Staff_Role),
                ]);
        });

        // Akses bergantung pada peranan semasa dalam pangkalan data, tanpa menilai jawatan kerja.
        foreach (['manage-assets', 'manage-staff', 'generate-reports'] as $ability) {
            Gate::define($ability, static fn (GenericUser $staff): bool => $staff->role?->canManage() === true);
        }
        foreach (['delete-staff', 'delete-reports'] as $ability) {
            Gate::define($ability, static fn (GenericUser $staff): bool => $staff->role === StaffRole::PrimaryAdministrator);
        }
        Gate::define('send-notices', static fn (GenericUser $staff): bool => $staff->role instanceof StaffRole);

        /* Hadkan penghantaran aduan awam ikut alamat IP supaya tidak dibanjiri aduan palsu. */
        RateLimiter::for('complaint', function (Request $request) {
            $onRateLimited = function (Request $request, array $headers) {
                return redirect()->route('complaint.form')
                    ->withInput()
                    ->with(
                        'complaint_failure',
                        'Terlalu banyak aduan dihantar dalam masa singkat. Sila cuba lagi sebentar lagi.'
                    )
                    ->withHeaders($headers);
            };

            return [
                Limit::perMinute(10)->by('complaint-minute|'.$request->ip())->response($onRateLimited),
                Limit::perHour(60)->by('complaint-hour|'.$request->ip())->response($onRateLimited),
            ];
        });

        /* Hadkan percubaan login ikut email dan alamat IP. */
        RateLimiter::for('login', function (Request $request) {
            $username = $request->input('username', '');
            $email = is_string($username) ? Str::lower($username) : '';

            return [Limit::perMinute(5)->by('login-email|'.hash('sha256', $email.'|'.$request->ip())
            ), Limit::perMinute(20)->by('login-ip|'.$request->ip()),
            ];
        });
    }
}
