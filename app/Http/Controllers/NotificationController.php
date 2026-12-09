<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class NotificationController extends Controller
{
    // Ambil notifikasi dan notis untuk staf yang sedang log masuk.
    public static function forStaff($staffId): array
    {
        $notifikasi = [
            'jumlahNotification' => DB::table('staff_notification')
                ->where('Staff_ID', $staffId)
                ->whereNull('read_at')
                ->count(),

            'senaraiNotification' => DB::table('staff_notification as sn')
                ->join('notification as n', 'n.Notification_ID', '=', 'sn.Notification_ID')
                ->where('sn.Staff_ID', $staffId)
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

    /**
     * Respons API mengandungi kiraan belum dibaca dan HTML kedua-dua panel dalam format JSON.
     */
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

    /** Tandakan semua notifikasi belum dibaca milik staf semasa, termasuk yang tidak dipaparkan. */
    public function markAllAsRead(Request $request): RedirectResponse|Response
    {
        DB::table('staff_notification')
            ->where('Staff_ID', $request->session()->get('Staff_ID'))
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return $request->expectsJson() ? response()->noContent() : back();
    }

    /* Tandakan notifikasi sebagai dibaca dan buka halaman berkaitan. */
    public function markAsRead(Request $request, string $notification): RedirectResponse
    {
        $recipient = DB::table('staff_notification')
            ->where('staff_notification.Staff_ID', $request->session()->get('Staff_ID'))
            ->where('staff_notification.Notification_ID', $notification);

        // Sahkan pemilikan sebelum membaca destinasi, termasuk notifikasi yang sudah dibaca.
        $notificationDetails = (clone $recipient)
            ->join('notification as n', 'n.Notification_ID', '=', 'staff_notification.Notification_ID')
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
