<?php

// Sediakan panel notifikasi dan notis, serta urus tanda baca untuk notifikasi staf.

namespace App\Http\Controllers;

use App\Queries\AssetVisibility;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class NotificationController extends Controller
{
    /** Ambil kiraan belum dibaca, senarai notifikasi dan ringkasan notis bagi seorang staf. */
    public static function forStaff($staffId): array
    {
        $visibleNotifications = self::visibleNotifications($staffId);

        $notifikasi = [
            'jumlahNotification' => (clone $visibleNotifications)
                ->whereNull('sn.read_at')
                ->count(),

            'senaraiNotification' => $visibleNotifications
                ->select(
                    'sn.Notification_ID',
                    'sn.read_at',
                    'n.Notification_title',
                    'n.Notification_desc',
                    'n.notification_date',
                    'n.c_ID'
                )
                ->orderByDesc('n.notification_date')
                ->limit(100)
                ->get()
                ->map(static function (object $notification): object {
                    $notification->Notification_desc = Str::words($notification->Notification_desc, 20);

                    return $notification;
                }),

        ];

        return array_merge($notifikasi, NoticeController::forStaff($staffId));
    }

    /** Sembunyikan notifikasi aset yang dipadam daripada panel dan kiraan staf. */
    private static function visibleNotifications(int|string $staffId): Builder
    {
        return DB::table('staff_notification as sn')
            ->join('notification as n', 'n.Notification_ID', '=', 'sn.Notification_ID')
            ->where('sn.Staff_ID', $staffId)
            ->whereNotExists(static function (Builder $asset): void {
                $asset->selectRaw('1')->from('asset')
                    ->whereColumn('asset.asset_ID', 'n.asset_ID')
                    ->where('asset.asset_status', AssetVisibility::DELETED_STATUS);
            });
    }

    /** Pulangkan kiraan dan HTML panel dalam JSON untuk kemas kini tanpa muat semula halaman. */
    public function feed()
    {

        $data = self::forStaff(session('Staff_ID'));

        return response()->json([
            'jumlahNotification' => $data['jumlahNotification'],
            'jumlahNotice' => $data['jumlahNotice'],
            'html' => view('partials.itemnotif', [
                'jumlahNotification' => $data['jumlahNotification'],
                'senaraiNotification' => $data['senaraiNotification'],
            ])->render(),

            'htmlNotice' => view('partials.itemnotice', [
                'jumlahNotice' => $data['jumlahNotice'],
                'senaraiNotice' => $data['senaraiNotice'],
            ])->render(),
        ]);
    }

    /** Tandakan semua notifikasi staf semasa sebagai dibaca, termasuk yang berada di luar panel. */
    public function markAllAsRead(Request $request): RedirectResponse|Response
    {
        DB::table('staff_notification')
            ->where('Staff_ID', $request->session()->get('Staff_ID'))
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return $request->expectsJson() ? response()->noContent() : back();
    }

    /** Sahkan notifikasi milik staf semasa sebelum menanda baca dan membuka rekod berkaitan. */
    public function markAsRead(Request $request, string $notification): RedirectResponse
    {
        $recipient = DB::table('staff_notification')
            ->where('staff_notification.Staff_ID', $request->session()->get('Staff_ID'))
            ->where('staff_notification.Notification_ID', $notification);

        // Sahkan pemilikan sebelum membaca destinasi, termasuk notifikasi yang sudah dibaca.
        $notificationDetails = self::visibleNotifications($request->session()->get('Staff_ID'))
            ->where('sn.Notification_ID', $notification)
            ->first(['n.c_ID', 'n.asset_ID']);
        abort_if($notificationDetails === null, 404);

        $recipient->whereNull('read_at')->update(['read_at' => now()]);

        if ($notificationDetails->c_ID > 0) {
            return redirect()->route('complaint.index', ['goto' => $notificationDetails->c_ID]);
        }

        if (
            $notificationDetails->c_ID === null
            && $notificationDetails->asset_ID !== null
        ) {
            // Cari halaman lesen dan buka dialog bagi aset yang berkaitan.
            return redirect()->route('asset.index', [
                'category' => 'license',
                'goto_license' => $notificationDetails->asset_ID,
                'open_asset' => $notificationDetails->asset_ID,
            ]);
        }

        return redirect()->route('complaint.index');
    }
}
