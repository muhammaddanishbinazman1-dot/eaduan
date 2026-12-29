<?php

// Sediakan kiraan kad, aduan terkini dan ringkasan aset untuk halaman utama portal staf.

namespace App\Http\Controllers;

use App\Queries\AssetVisibility;
use App\Queries\NotificationPanelQuery;
use App\Services\AssetOperations;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    /** Kira ringkasan dashboard menggunakan status terkini bagi setiap aduan. */
    public function index(NotificationPanelQuery $notificationPanelQuery)
    {
        $staff = DB::table('staff')
            ->where('Staff_ID', session('Staff_ID'))
            ->first();

        $staffName = $staff->Staff_Name ?? session('Staff_Name');
        $staffPosition = $staff?->Staff_Position;

        session([
            'Staff_Name' => $staffName,
            'Staff_Position' => $staffPosition,
        ]);

        // Pilih rekod terkini yang sepadan sekali bagi setiap aduan sebelum menapis status kad.
        $latestMatchedMaintenance = DB::table('maintenance as eligible_m')
            ->join('complaint as matched_c', function (JoinClause $join): void {
                $join->on('matched_c.c_ID', '=', 'eligible_m.c_ID')
                    ->on('matched_c.asset_ID', '=', 'eligible_m.asset_ID');
            })
            ->select('eligible_m.c_ID')
            ->selectRaw('MAX(eligible_m.m_ID) as latest_m_ID')
            ->groupBy('eligible_m.c_ID');

        // Aduan tanpa rekod penyelenggaraan dikira Baru, seperti dalam senarai aduan terkini.
        $statusCounts = DB::table('complaint as c')
            ->leftJoinSub($latestMatchedMaintenance, 'latest_m', 'latest_m.c_ID', '=', 'c.c_ID')
            ->leftJoin('maintenance as m', 'm.m_ID', '=', 'latest_m.latest_m_ID')
            ->selectRaw('COUNT(*) as jumlah_aduan')
            ->selectRaw('COUNT(CASE WHEN COALESCE(m.m_status, ?) = ? THEN 1 END) as baru', ['Baru', 'Baru'])
            // Gunakan tiga status yang sama seperti penapis Sedang diproses pada halaman Aduan.
            ->selectRaw('COUNT(CASE WHEN m.m_status IN (?, ?, ?) THEN 1 END) as sedang_diproses', [
                'Akan dijadualkan', 'Dalam Proses Penyelenggaraan', 'Dalam Proses Gantian',
            ])
            ->selectRaw('COUNT(CASE WHEN m.m_status = ? THEN 1 END) as selesai', ['Selesai'])
            ->first();

        // Kekalkan pertanyaan senarai aduan terkini yang terhad kepada empat hasil.
        $complaintsWithLatestMaintenance = DB::table('complaint as c')
            ->leftJoin('maintenance as m', function (JoinClause $join): void {
                $join->on('m.c_ID', '=', 'c.c_ID')
                    ->on('m.asset_ID', '=', 'c.asset_ID')
                    ->whereRaw('m.m_ID = (
                        SELECT MAX(latest_m.m_ID)
                        FROM maintenance as latest_m
                        WHERE latest_m.c_ID = c.c_ID AND latest_m.asset_ID = c.asset_ID
                    )');
            });

        return view('dashboard', array_merge($notificationPanelQuery->forStaff(session('Staff_ID')), [
            'staffName' => $staffName,
            'staffRole' => $staff->Staff_Role ?? '—',
            'jumlahAduan' => (int) $statusCounts->jumlah_aduan,
            'aduanBaru' => (int) $statusCounts->baru,
            'sedangDiproses' => (int) $statusCounts->sedang_diproses,
            'selesai' => (int) $statusCounts->selesai,
            'asetDilupuskan' => DB::table('asset')
                ->whereIn('asset_category', AssetOperations::ASSET_CATEGORY_DATABASE_VALUES['Hardware_Accessories'])
                ->where('asset_status', 'Dilupuskan')
                ->count(),
            'aduanTerkini' => $complaintsWithLatestMaintenance
                ->select('c.c_ID', 'c.c_title', 'c.department')
                ->selectRaw('COALESCE(m.m_status, ?) as status_semasa', ['Baru'])
                ->orderByDesc('c.c_date')
                ->orderByDesc('c.c_ID')
                ->limit(4)
                ->get(),
            'ringkasanAset' => AssetVisibility::withoutDeleted(DB::table('asset'))
                ->select('asset_type', DB::raw('COUNT(*) as jumlah'))
                ->groupBy('asset_type')
                ->limit(7)
                ->get(),
        ]));
    }
}
