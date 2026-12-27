<?php

// Sediakan panel notifikasi dan notis, serta urus tanda baca untuk notifikasi staf.

namespace App\Http\Controllers;

use App\Queries\NotificationPanelQuery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class NotificationController extends Controller
{
    /** Pulangkan kiraan dan HTML panel dalam JSON untuk kemas kini tanpa muat semula halaman. */
    public function feed(NotificationPanelQuery $notificationPanelQuery)
    {
        $data = $notificationPanelQuery->forStaff(session('Staff_ID'));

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
    public function markAsRead(Request $request, string $notification, NotificationPanelQuery $notificationPanelQuery): RedirectResponse
    {
        $recipient = DB::table('staff_notification')
            ->where('staff_notification.Staff_ID', $request->session()->get('Staff_ID'))
            ->where('staff_notification.Notification_ID', $notification);

        // Sahkan pemilikan sebelum membaca destinasi, termasuk notifikasi yang sudah dibaca.
        $notificationDetails = $notificationPanelQuery->visibleNotifications($request->session()->get('Staff_ID'))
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
