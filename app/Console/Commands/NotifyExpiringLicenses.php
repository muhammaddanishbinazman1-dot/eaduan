<?php

namespace App\Console\Commands;

use App\Events\StaffNotificationUpdated;
use App\Queries\AssetVisibility;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

#[Signature('licenses:notify-expiring')]
#[Description('Notify active staff about software licenses expiring within thirty days')]
class NotifyExpiringLicenses extends Command
{
    private const NOTIFICATION_TITLE = 'Peringatan untuk pembaharuan langganan lesen';

    public function handle(): int
    {
        $today = today()->toDateString();
        $lastExpiryDate = today()->addDays(30)->toDateString();
        $activeStaffIds = DB::table('staff')
            ->where('Staff_Status', 'Aktif')
            ->pluck('Staff_ID');

        if ($activeStaffIds->isEmpty()) {
            $this->warn('Tiada staf aktif untuk menerima notifikasi.');

            return self::SUCCESS;
        }

        // Sertakan lesen yang terlepas peringatan selagi belum melepasi tarikh luput.
        $expiringLicenses = AssetVisibility::withoutDeleted(DB::table('asset as a'), 'a.asset_status')
            ->join('asset_license as al', 'al.asset_ID', '=', 'a.asset_ID')
            ->join('license as l', 'l.License_ID', '=', 'al.License_ID')
            ->whereIn('a.asset_category', ['license', 'Lesen', 'Lesen Perisian'])
            ->whereRaw('al.asset_license_ID = (SELECT MAX(al_latest.asset_license_ID) FROM asset_license as al_latest WHERE al_latest.asset_ID = al.asset_ID AND al_latest.License_ID = al.License_ID)')
            ->whereBetween('l.expiration_date', [$today, $lastExpiryDate])
            ->select(
                'l.License_ID',
                'l.license_name',
                'l.expiration_date'
            )
            ->selectRaw('MIN(a.asset_ID) as asset_ID')
            ->groupBy('l.License_ID', 'l.license_name', 'l.expiration_date')
            ->get();

        $createdCount = 0;

        foreach ($expiringLicenses as $license) {
            $reference = "[Lesen #{$license->License_ID}]";
            $expiryDate = Carbon::parse($license->expiration_date)->format('d/m/Y');
            $suffix = "pada {$expiryDate}. Sila perbaharui langganan sebelum tarikh tersebut. Rujukan lesen {$reference}.";

            $created = DB::transaction(function () use ($activeStaffIds, $license, $suffix): bool {
                // Semak semula aset jika ia dipadam selepas pertanyaan awal.
                $asset = DB::table('asset')->where('asset_ID', $license->asset_ID)->lockForUpdate()
                    ->first(['asset_status']);
                if ($asset === null || $asset->asset_status === AssetVisibility::DELETED_STATUS) {
                    return false;
                }

                // Kunci lesen untuk mengelakkan peringatan berganda dan pembaharuan serentak.
                $currentLicense = DB::table('license')
                    ->where('License_ID', $license->License_ID)
                    ->where('expiration_date', $license->expiration_date)
                    ->lockForUpdate()
                    ->first();

                if ($currentLicense === null) {
                    return false;
                }

                // Rujukan lesen dan tarikh luput membezakan peringatan setiap pembaharuan.
                $alreadyNotified = DB::table('notification')
                    ->where('Notification_title', self::NOTIFICATION_TITLE)
                    ->where('Notification_desc', 'like', '%'.$suffix)
                    // Peringatan yang disembunyikan selepas aset dipadam tidak menyekat aset lain.
                    ->whereNotExists(static function (Builder $asset): void {
                        $asset->selectRaw('1')->from('asset')
                            ->whereColumn('asset.asset_ID', 'notification.asset_ID')
                            ->where('asset.asset_status', AssetVisibility::DELETED_STATUS);
                    })
                    ->exists();

                if ($alreadyNotified) {
                    return false;
                }

                $notificationId = DB::table('notification')->insertGetId([
                    'Notification_title' => self::NOTIFICATION_TITLE,
                    'Notification_desc' => sprintf(
                        'Langganan lesen perisian "%s" bagi aset %s akan tamat tempoh %s',
                        $currentLicense->license_name,
                        $license->asset_ID,
                        $suffix
                    ),
                    'notification_date' => now(),
                    'asset_ID' => $license->asset_ID,
                    'c_ID' => null,
                ]);

                DB::table('staff_notification')->insert(
                    $activeStaffIds
                        ->map(fn (int|string $staffId): array => [
                            'Staff_ID' => $staffId,
                            'Notification_ID' => $notificationId,
                            'read_at' => null,
                        ])
                        ->all()
                );

                return true;
            });

            if (! $created) {
                continue;
            }

            try {
                StaffNotificationUpdated::dispatch();
            } catch (Throwable $broadcastException) {
                logger()->warning('Kemas kini notifikasi lesen tidak dapat dihantar melalui Reverb.', [
                    'exception' => $broadcastException,
                ]);
            }

            $createdCount++;
        }

        $this->info("Notifikasi lesen dicipta: {$createdCount}.");

        return self::SUCCESS;
    }
}
