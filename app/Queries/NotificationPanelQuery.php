<?php

namespace App\Queries;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class NotificationPanelQuery
{
    public function forStaff(int|string $staffId): array
    {
        $visibleNotifications = $this->visibleNotifications($staffId);

        $notifications = [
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

        return array_merge($notifications, [
            'jumlahNotice' => DB::table('staff_notice')
                ->where('Staff_ID', $staffId)
                ->where('isRead', 'Belum Dibaca')
                ->count(),
            'senaraiNotice' => DB::table('staff_notice as sn')
                ->join('notice as n', 'n.Notice_ID', '=', 'sn.Notice_ID')
                ->where('sn.Staff_ID', $staffId)
                ->select(
                    'sn.Notice_ID',
                    'sn.isRead',
                    'n.Notice_name as Notice_title',
                    'n.Notice_Description as Notice_desc',
                    'n.Notice_type',
                    'n.Notice_date as notice_date'
                )
                ->orderByDesc('n.Notice_date')
                ->orderByDesc('n.Notice_ID')
                ->limit(15)
                ->get()
                ->map(static function (object $notice): object {
                    $notice->Notice_title = Str::words($notice->Notice_title, 30);
                    $notice->Notice_desc = Str::words($notice->Notice_desc, 20);

                    return $notice;
                }),
        ]);
    }

    public function visibleNotifications(int|string $staffId): Builder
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
}
