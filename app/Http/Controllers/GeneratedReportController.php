<?php

// Urus penjanaan, pratonton, muat turun dan pemadaman borang KEW.PA-10 yang disimpan.

namespace App\Http\Controllers;

use App\Queries\GeneratedReportQuery;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class GeneratedReportController extends Controller
{
    public function __construct(private GeneratedReportQuery $generatedReportQuery) {}

    /** Simpan salinan data KEW.PA-10 supaya laporan lama kekal sama jika rekod asal berubah. */
    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('generate-reports');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'form_type' => ['required', Rule::in([GeneratedReportQuery::FORM_TYPE_FILLED, GeneratedReportQuery::FORM_TYPE_BLANK])],
            'asset_id' => ['nullable', 'string', 'max:40'],
            'complaint_id' => ['nullable', 'integer', 'min:1'],
        ]);

        if (
            $data['form_type'] === GeneratedReportQuery::FORM_TYPE_FILLED
            && (! isset($data['asset_id']) || ! isset($data['complaint_id']))
        ) {
            throw ValidationException::withMessages([
                'asset_id' => 'Pilih aset untuk borang yang diisi.',
                'complaint_id' => 'Pilih aduan untuk borang yang diisi.',
            ]);
        }

        $details = $data['form_type'] === GeneratedReportQuery::FORM_TYPE_BLANK
            ? $this->generatedReportQuery->blankDetails()
            : $this->generatedReportQuery->details($data['asset_id'], (int) $data['complaint_id']);

        if ($details === null) {
            throw ValidationException::withMessages([
                'complaint_id' => 'Aduan tidak sepadan dengan aset yang dipilih.',
            ]);
        }

        $staff = DB::table('staff')->where('Staff_ID', $request->session()->get('Staff_ID'))
            ->first(['Staff_ID', 'Staff_Name']);

        abort_if($staff === null, 403);

        DB::table('generated_reports')->insert([
            'name' => $data['name'],
            'form_type' => $data['form_type'],
            'snapshot' => json_encode($details, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'created_by' => $staff->Staff_ID,
            'created_at' => now(),
        ]);

        return redirect()->route('report.index', [
            'section' => 'laporan',
            ...$this->generatedReportQuery->reportListParameters($this->generatedReportQuery->reportListOptions($request)),
        ])
            ->with('success', 'Laporan berjaya dijana.');
    }

    /** Padam laporan yang dipilih dan undur satu halaman jika halaman semasa menjadi kosong. */
    public function destroy(Request $request, int $report): RedirectResponse
    {
        Gate::authorize('delete-reports');

        $data = $request->validate([
            'reports_page' => ['nullable', 'integer', 'min:1'],
        ]);

        $deleted = DB::table('generated_reports')->where('id', $report)->delete();
        abort_if($deleted === 0, 404);

        // Kira halaman terakhir menggunakan saiz yang sedang dipaparkan selepas pemadaman.
        $listOptions = $this->generatedReportQuery->reportListOptions($request);
        $lastPage = max(1, (int) ceil(DB::table('generated_reports')->count() / $listOptions['per_page']));
        $page = min((int) ($data['reports_page'] ?? 1), $lastPage);

        return redirect()->route('report.index', [
            'section' => 'laporan',
            'reports_page' => $page,
            ...$this->generatedReportQuery->reportListParameters($listOptions),
        ])
            ->with('success', 'Laporan berjaya dipadam.');
    }

    /** Papar pratonton berdasarkan salinan data yang disimpan semasa laporan dijana. */
    public function show(int $report): View
    {
        $record = DB::table('generated_reports')->where('id', $report)->first();
        abort_if($record === null, 404);

        return view('report.print', [
            'report' => $record,
            'details' => json_decode($record->snapshot, false, 512, JSON_THROW_ON_ERROR),
        ]);
    }

    /** Jana PDF daripada salinan laporan dan pulangkan sebagai fail muat turun. */
    public function download(int $report): Response
    {
        $record = DB::table('generated_reports')->where('id', $report)->first();
        abort_if($record === null, 404);

        // Gunakan snapshot supaya laporan lama tidak berubah apabila aduan dikemas kini.
        $details = json_decode($record->snapshot, false, 512, JSON_THROW_ON_ERROR);
        // Masukkan logo tempatan tanpa membenarkan PDF mengambil fail dari URL luar.
        $logo = base64_encode(file_get_contents(public_path('images/mdmlogoclean.png')));

        $filename = str_replace(['<', '>', ':', '"', '/', '\\', '|', '?', '*'], '-', $record->name);
        $filename = rtrim(trim(preg_replace('/[\x00-\x1F\x7F]/u', '', $filename)), ' .');
        if (str_ends_with(strtolower($filename), '.pdf')) {
            $filename = rtrim(substr($filename, 0, -4), ' .');
        }
        $filename = rtrim(mb_strcut($filename, 0, 180, 'UTF-8'), ' .');
        if ($filename === '') {
            $filename = 'Laporan-'.$record->id;
        } elseif (preg_match('/^(CON|PRN|AUX|NUL|COM[1-9]|LPT[1-9])(\.|$)/i', $filename)) {
            $filename = 'Laporan-'.$record->id.'-'.$filename;
        }

        $response = Pdf::loadView('report.print', [
            'report' => $record,
            'details' => $details,
            'isPdf' => true,
            'pdfLogo' => $logo,
        ])
            ->setOptions(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'isJavascriptEnabled' => false], true)
            ->setPaper('a4')
            ->download($filename.'.pdf');

        // Minta cache HTTP tidak menyimpan salinan laporan yang mengandungi data aduan.
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }
}
