<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

class NoticeOperations
{
    public function send(array $data, array $staffIds, int $senderId): bool
    {
        $noticeType = $data['audience'] === 'all' ? 'Semua staf' : 'Spesifik';
        // Gunakan storan peribadi dan pembersihan yang sama untuk semua lampiran.
        $uploads = $data['images'] ?? [];
        if (isset($data['pdf'])) {
            $uploads[] = $data['pdf'];
        }
        $storedAttachments = [];

        try {
            foreach ($uploads as $upload) {
                $path = $upload->store('notice-attachments', 'local');

                if ($path === false) {
                    throw new \RuntimeException('Gagal menyimpan lampiran notis.');
                }

                $storedAttachments[] = [
                    'path' => $path,
                    'original_name' => $upload->getClientOriginalName(),
                ];
            }

            DB::transaction(function () use (
                $data,
                $staffIds,
                $noticeType,
                $senderId,
                $storedAttachments
            ): void {
                $noticeId = DB::table('notice')->insertGetId([
                    'Notice_name' => $data['Notice_name'],
                    'Notice_Description' => $data['Notice_Description'],
                    'Notice_type' => $noticeType,
                    'Notice_date' => now('Asia/Kuala_Lumpur')->toDateTimeString(),
                    'createdBy' => $senderId,
                ]);

                $recipients = array_map(
                    static fn ($staffId): array => [
                        'Staff_ID' => $staffId,
                        'Notice_ID' => $noticeId,
                        'isRead' => 'Belum Dibaca',
                    ],
                    $staffIds
                );

                DB::table('staff_notice')->insert($recipients);

                if ($storedAttachments !== []) {
                    $attachments = array_map(
                        static fn (array $attachment): array => [
                            'Notice_ID' => $noticeId,
                            'path' => $attachment['path'],
                            'original_name' => $attachment['original_name'],
                            'created_at' => now(),
                            'updated_at' => now(),
                        ],
                        $storedAttachments
                    );

                    DB::table('notice_attachments')->insert($attachments);
                }
            });
        } catch (Throwable $exception) {
            report($exception);
            // Fail yang sudah disimpan perlu dipadam jika notis gagal direkodkan.
            Storage::disk('local')->delete(
                array_column($storedAttachments, 'path')
            );

            return false;
        }

        return true;
    }
}
