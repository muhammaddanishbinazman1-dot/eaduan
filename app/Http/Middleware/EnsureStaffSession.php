<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class EnsureStaffSession
{
    /* Semak akses staf, status akaun dan had masa session. */
    public function handle(Request $request, Closure $next): Response
    {
        $readOnlyRequest = $request->attributes->getBoolean(StartPortalSession::READ_ONLY_REQUEST);
        $staffId = $request->session()->get('Staff_ID');

        if (! $staffId) {
            if ($readOnlyRequest || $request->expectsJson()) {
                return response()->json(['login' => false], 401);
            }

            return redirect()->route('login.form')
                ->with('error', 'Sesi tamat, sila log masuk semula.');
        }

        /* Akaun tidak aktif tak boleh terus guna session lama. */
        $staffStatus = DB::table('staff')
            ->where('Staff_ID', $staffId)
            ->value('Staff_Status');

        if ($staffStatus !== 'Aktif') {
            if ($readOnlyRequest) {
                return response()->json(['login' => false], 401);
            }

            $loginHistoryId = $request->session()->get('login_history_id');

            if ($loginHistoryId) {
                DB::table('staff_login_history')
                    ->where('id', $loginHistoryId)
                    ->where('Staff_ID', $staffId)
                    ->whereNull('logout_at')
                    ->update([
                        'logout_at' => now(),
                        'logout_reason' => 'account disabled',
                    ]);
            }

            $request->session()->forget([
                'Staff_ID',
                'Staff_Name',
                'Staff_Position',
                'last_activity',
                'login_history_id',
            ]);

            if ($request->expectsJson()) {
                return response()->json(['login' => false], 401);
            }

            return redirect()
                ->route('login.form')
                ->with('error', 'Akaun staff tidak aktif.');
        }

        /* Had sesi: tamatkan akses bila staf sudah lama tak aktif. 15 minit sja */

        $lastActivity = $request->session()->get('last_activity');
        $timeout = (int) config('session.staff_idle_timeout_minutes', 15) * 60;

        if (! $lastActivity || time() - $lastActivity >= $timeout) {
            // Navigasi biasa mengurus penamatan sesi dan sejarah log masuk.
            if ($readOnlyRequest) {
                return response()->json(['login' => false], 401);
            }

            $loginHistoryId = $request->session()->get('login_history_id');

            if ($loginHistoryId) {
                $logoutAt = $lastActivity
                    ? Carbon::createFromTimestamp((int) $lastActivity, config('app.timezone'))->addSeconds($timeout)
                    : now();

                DB::table('staff_login_history')
                    ->where('id', $loginHistoryId)
                    ->where('Staff_ID', $staffId)
                    ->whereNull('logout_at')
                    ->update([
                        'logout_at' => $logoutAt,
                        'logout_reason' => 'session end',
                    ]);
            }

            $request->session()->invalidate();
            $request->session()->regenerateToken();

            if ($request->expectsJson()) {
                return response()->json(['login' => false], 401);
            }

            return redirect()
                ->route('login.form')
                ->with('error', 'Sesi tamat, sila log masuk semula.');
        }

        if (! $readOnlyRequest) {
            $request->session()->put('last_activity', time());
        }

        // Muatkan peranan semasa pada setiap permintaan, termasuk sesi yang sudah dibuka.
        Auth::guard('staff-session')->forgetUser();
        Auth::shouldUse('staff-session');

        $response = $next($request);

        // Minta cache HTTP tidak menyimpan halaman portal yang mengandungi maklumat staf.
        if ($request->isMethod('GET') && str_starts_with((string) $response->headers->get('Content-Type'), 'text/html')) {
            $response->headers->set('Cache-Control', 'private, no-store');
        }

        return $response;
    }
}
