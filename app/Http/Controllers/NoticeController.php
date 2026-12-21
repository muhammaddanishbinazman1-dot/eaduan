<?php

// Papar notis yang diterima staf dan kawal akses kepada lampirannya.

namespace App\Http\Controllers;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class NoticeController extends Controller
{
    private const IMAGE_MIME_TYPES = ['image/jpeg', 'image/png'];

    private const PDF_MIME_TYPE = 'application/pdf';

    /** Sediakan kiraan belum dibaca dan senarai ringkas notis untuk panel portal. */
    public static function forStaff($staffId): array
    {
        return [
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
        ];
    }

    /** Tandakan semua notis penerima semasa sebagai dibaca, termasuk yang berada di luar panel. */
    public function markAllAsRead(Request $request): RedirectResponse|Response
    {
        DB::table('staff_notice')
            ->where('Staff_ID', $request->session()->get('Staff_ID'))
            ->where('isRead', 'Belum Dibaca')
            ->update(['isRead' => 'Dibaca']);

        return $request->expectsJson() ? response()->noContent() : back();
    }

    /** Tandakan satu notis sebagai dibaca dan kekalkan carian semasa membuka notis. */
    public function markAsRead(Request $request, int $notice): RedirectResponse
    {
        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        DB::table('staff_notice')
            ->where('Staff_ID', session('Staff_ID'))
            ->where('Notice_ID', $notice)
            ->where('isRead', 'Belum Dibaca')
            ->update(['isRead' => 'Dibaca']);

        $carian = trim($data['q'] ?? '');

        $routeParameters = ['notice' => $notice];

        if ($carian !== '') {
            $routeParameters['q'] = $carian;
        }

        $page = (int) ($data['page'] ?? 1);

        if ($page > 1) {
            $routeParameters['page'] = $page;
        }

        return redirect()->route('notice.show', $routeParameters);
    }

    /** Papar senarai notis dan kandungan notis terpilih untuk penerima yang sedang log masuk. */
    public function show(Request $request, ?int $notice = null): View
    {
        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        $carian = trim($data['q'] ?? '');
        $staffId = (int) session('Staff_ID');

        // Pautan menu membuka senarai tanpa menandakan sebarang notis sebagai dibaca.
        if ($notice === null) {
            return view('notice.index', [
                'notis' => null,
                'senarai' => $this->noticeList($staffId, $carian),
                'carian' => $carian,
            ]);
        }

        // Ambil notis yang memang dihantar kepada staf ini sahaja.
        $notis = DB::table('staff_notice as sn')
            ->join('notice as n', 'n.Notice_ID', '=', 'sn.Notice_ID')
            ->leftJoin('staff as s', 's.Staff_ID', '=', 'n.createdBy')
            ->where('sn.Staff_ID', $staffId)
            ->where('sn.Notice_ID', $notice)
            ->select(
                'n.Notice_ID',
                'n.Notice_name as tajuk',
                'n.Notice_Description as kandungan',
                'n.Notice_date as tarikh',
                'n.Notice_type',
                's.Staff_Name as pengirim',
                'sn.isRead'
            )
            ->first();

        abort_unless($notis, 404);

        $lampiran = DB::table('notice_attachments')
            ->where('Notice_ID', $notice)
            ->orderBy('id')
            ->get(['id', 'path', 'original_name'])
            ->each(function (object $fail): void {
                $fail->mime_type = $this->attachmentMimeType($fail->path);
            });

        // Asingkan PDF daripada imej berdasarkan kandungan fail dalam storan peribadi.
        $lampiranGambar = $lampiran->whereInStrict('mime_type', self::IMAGE_MIME_TYPES);
        $lampiranPdf = $lampiran->whereStrict('mime_type', self::PDF_MIME_TYPE);

        $penerima = 'Semua staf IT';

        if ($notis->Notice_type !== 'Semua staf') {
            $penerima = DB::table('staff_notice as sn')
                ->join('staff as s', 's.Staff_ID', '=', 'sn.Staff_ID')
                ->where('sn.Notice_ID', $notice)
                ->orderBy('s.Staff_Name')
                ->pluck('s.Staff_Name')
                ->implode(', ');
        }

        $senarai = $this->noticeList($staffId, $carian);

        return view('notice.index', compact(
            'notis',
            'senarai',
            'penerima',
            'carian',
            'lampiranGambar',
            'lampiranPdf'
        ));
    }

    /** Cari dan bahagikan notis kepada halaman bagi seorang penerima. */
    private function noticeList(int $staffId, string $carian): LengthAwarePaginator
    {
        return DB::table('staff_notice as sn')
            ->join('notice as n', 'n.Notice_ID', '=', 'sn.Notice_ID')
            ->where('sn.Staff_ID', $staffId)
            ->when($carian !== '', function (Builder $query) use ($carian): void {
                $query->where(function (Builder $matching) use ($carian): void {
                    $matching->where('n.Notice_name', 'like', "%{$carian}%")
                        ->orWhere('n.Notice_Description', 'like', "%{$carian}%");
                });
            })
            ->select('n.Notice_ID', 'n.Notice_name', 'n.Notice_date', 'sn.isRead')
            ->orderByDesc('n.Notice_date')
            ->orderByDesc('n.Notice_ID')
            ->paginate(10)
            ->appends($carian !== '' ? ['q' => $carian] : []);

    }

    /** Papar lampiran imej dalam browser selepas menyemak akses penerima. */
    public function showAttachment(int $notice, int $attachment): BinaryFileResponse
    {
        $lampiran = $this->attachmentForStaff($notice, $attachment);
        abort_unless(in_array($lampiran->mime_type, self::IMAGE_MIME_TYPES, true), 404);
        $path = $lampiran->path;

        $preview = response()->file(Storage::disk('local')->path($path), [
            'Content-Type' => $lampiran->mime_type,
            'Content-Disposition' => 'inline',
            'X-Content-Type-Options' => 'nosniff',
        ]);

        // Cache kongsi tidak boleh menyimpan respons yang memerlukan semakan penerima.
        $preview->headers->set('Cache-Control', 'private, no-store');

        return $preview;
    }

    /** Beri lampiran sebagai fail muat turun selepas menyemak akses dan nama fail. */
    public function downloadAttachment(int $notice, int $attachment): BinaryFileResponse
    {
        $lampiran = $this->attachmentForStaff($notice, $attachment);
        $path = $lampiran->path;

        $originalName = $lampiran->original_name
            ?: basename(str_replace('\\', '/', $path));
        $downloadName = basename(str_replace('\\', '/', $originalName));
        $downloadName = preg_replace('/[\x00-\x1F\x7F]/', '', $downloadName) ?? '';
        $downloadName = trim($downloadName) ?: 'lampiran';

        $download = response()->download(Storage::disk('local')->path($path), $downloadName, [
            'Content-Type' => $lampiran->mime_type,
            'X-Content-Type-Options' => 'nosniff',
        ]);

        // Gunakan dasar cache peribadi yang sama untuk semua muat turun lampiran.
        $download->headers->set('Cache-Control', 'private, no-store');

        return $download;
    }

    /** Pastikan lampiran berada dalam notis yang diterima oleh staf semasa. */
    private function attachmentForStaff(int $notice, int $attachment): \stdClass
    {
        $lampiran = DB::table('notice_attachments as na')
            ->join('staff_notice as sn', 'sn.Notice_ID', '=', 'na.Notice_ID')
            ->where('na.id', $attachment)
            ->where('na.Notice_ID', $notice)
            ->where('sn.Staff_ID', session('Staff_ID'))
            ->first(['na.path', 'na.original_name']);

        abort_if($lampiran === null, 404);
        $lampiran->mime_type = $this->attachmentMimeType($lampiran->path);
        abort_if($lampiran->mime_type === null, 404);

        return $lampiran;
    }

    /** Semak lokasi dan kewujudan fail sebelum mengenal pasti jenis lampiran. */
    private function attachmentMimeType(string $path): ?string
    {
        // Fail yang dijana oleh storan notis sentiasa berada terus di dalam folder ini.
        $filename = basename(str_replace('\\', '/', $path));
        $storage = Storage::disk('local');
        if ($path !== 'notice-attachments/'.$filename || ! $storage->fileExists($path)) {
            return null;
        }

        $mimeType = $storage->mimeType($path);

        return $mimeType === self::PDF_MIME_TYPE || in_array($mimeType, self::IMAGE_MIME_TYPES, true)
            ? $mimeType
            : null;
    }
}
