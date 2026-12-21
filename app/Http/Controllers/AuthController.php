<?php

// Urus borang log masuk, sesi staf dan sejarah log masuk.

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    /** Papar borang log masuk dengan arahan supaya pelayar tidak menyimpannya dalam cache. */
    public function showLoginForm()
    {
        // Minta cache HTTP tidak menyimpan borang log masuk yang mengandungi token CSRF.
        return response()
            ->view('auth.login')
            ->header('Cache-Control', 'no-store, private');
    }

    /** Tutup sesi lama, semak kelayakan staf dan mulakan sesi baharu jika sah. */
    public function login(Request $request)
    {
        // Tutup sesi lama dahulu supaya sejarah login tidak tertinggal.
        $this->closeLoginHistory($request, 'session reset');

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        $request->validate([
            // Pastikan pengesah kata laluan hanya menerima input teks.
            'username' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ]);

        $staff = DB::table('staff')
            ->where('Email', $request->username)
            ->first();

        // Hanya akaun aktif dengan kata laluan yang betul boleh masuk
        if ($staff && $staff->Staff_Status === 'Aktif' && Hash::check($request->password, $staff->Staff_Password)) {
            $request->session()->regenerate();

            $now = now();
            $loginHistoryId = DB::table('staff_login_history')->insertGetId([
                'Staff_ID' => $staff->Staff_ID,
                'login_at' => $now,
                'logout_at' => null,
                'logout_reason' => null,
            ]);

            $request->session()->put([
                'Staff_ID' => $staff->Staff_ID,
                'Staff_Name' => $staff->Staff_Name,
                'Staff_Position' => $staff->Staff_Position,
                'last_activity' => $now->timestamp,
                'login_history_id' => $loginHistoryId,
            ]);

            return redirect()->route('staff.dashboard')->with('success', 'Log masuk berjaya, Selamat datang ke portal staf IT.');
        }

        return back()->withErrors([
            'login' => 'E-mel atau kata laluan mungkin tidak sah, atau akaun anda berkemungkinan tidak aktif.',
        ]);
    }

    /** Tutup rekod log masuk dan tamatkan sesi sebelum kembali ke borang. */
    public function logout(Request $request)
    {
        $this->closeLoginHistory($request, 'logout');

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login.form');
    }

    /** Tandakan rekod sesi semasa sebagai tamat dengan sebab yang diterima. */
    private function closeLoginHistory(Request $request, string $reason): void
    {
        $loginHistoryId = $request->session()->get('login_history_id');
        $staffId = $request->session()->get('Staff_ID');

        if (! $loginHistoryId || ! $staffId) {
            return;
        }

        $updatedRows = DB::table('staff_login_history')
            ->where('id', $loginHistoryId)
            ->where('Staff_ID', $staffId)
            ->whereNull('logout_at')
            ->update([
                'logout_at' => now(),
                'logout_reason' => $reason,
            ]);

        if ($updatedRows === 0) {
            logger()->warning('Rekod login aktif tidak dikemas kini semasa penutupan session.', [
                'login_history_id' => $loginHistoryId,
                'staff_id' => $staffId,
                'reason' => $reason,
            ]);
        }

        $request->session()->forget('login_history_id');
    }
}
