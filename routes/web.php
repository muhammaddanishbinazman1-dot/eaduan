<?php

use App\Http\Controllers\AssetController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\ComplaintController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\GeneratedReportController;
use App\Http\Controllers\NoticeController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\StaffController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/* bahagian aduan */
Route::get('/aduan', [ComplaintController::class, 'create'])->name('complaint.form');
Route::get('/aduan/carian-aset', [ComplaintController::class, 'searchAssets'])
    ->middleware('throttle:120,1')
    ->name('complaint.assets.search');
Route::post('/aduan', [ComplaintController::class, 'store'])->middleware('throttle:complaint')->name('complaint.store');

/* Halaman utama untuk pengguna. */
Route::get('/', function () {
    return view('mainpage');
})->name('mainpage');

/* bahagian authenhication login staff */
Route::get('/login', [AuthController::class, 'showLoginForm'])->name('login.form');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login')->name('login.submit');
Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

Route::middleware('staff.session')->group(function () {

    // Sahkan halaman yang dipulihkan masih sepadan dengan sesi staf semasa.
    Route::get('/sesi-staf/semasa', function (Request $request) {
        $marker = $request->header('X-Portal-Session', '');

        return hash_equals(hash('sha256', $request->session()->token()), $marker)
            ? response()->noContent()
            : response()->noContent(409);
    })->name('staff.session.check');

    /* bahagian urus aduan di dashboard */
    Route::get('/urus-aduan', [ComplaintController::class, 'index'])
        ->name('complaint.index');
    Route::get('/urus-aduan/{complaint}/sejarah', [ComplaintController::class, 'history'])
        ->whereNumber('complaint')
        ->name('complaint.history');

    /* Endpoint API dalaman untuk mendapatkan notifikasi dan notis staf yang sedang log masuk. */
    Route::get('/notifikasi/semasa', [NotificationController::class, 'feed'])
        ->name('notification.feed');

    Route::post('/notifikasi/baca-semua', [NotificationController::class, 'markAllAsRead'])
        ->name('notification.read-all');

    Route::post('/notifikasi/{notification}/baca', [NotificationController::class, 'markAsRead'])
        ->name('notification.read');

    /* Baca notis dan akses lampiran yang dibenarkan. */
    Route::get('/notis', [NoticeController::class, 'show'])->name('notice.index');

    Route::post('/notis/baca-semua', [NoticeController::class, 'markAllAsRead'])
        ->name('notice.read-all');

    Route::post('/notis/{notice}/baca', [NoticeController::class, 'markAsRead'])
        ->name('notice.read');

    Route::get('/notis/{notice}', [NoticeController::class, 'show'])
        ->whereNumber('notice')
        ->name('notice.show');

    Route::get('/notis/{notice}/lampiran/{attachment}', [NoticeController::class, 'showAttachment'])
        ->whereNumber('notice')
        ->whereNumber('attachment')
        ->name('notice.attachment.show');

    Route::get('/notis/{notice}/lampiran/{attachment}/muat-turun', [NoticeController::class, 'downloadAttachment'])
        ->whereNumber('notice')
        ->whereNumber('attachment')
        ->name('notice.attachment.download');

    /* dashboard staff */
    Route::get('/dashboard', [DashboardController::class, 'index'])
        ->name('staff.dashboard');

    /* bahagian urus staf */
    Route::get('/urus-staf', [StaffController::class, 'index'])->name('staff.index');
    Route::post('/urus-staf', [StaffController::class, 'store'])->name('staff.store');
    // ID staf ialah INT dalam DB, jadi tolak aksara lain dan nombor yang terlalu panjang sebelum controller.
    Route::put('/urus-staf/{staffId}', [StaffController::class, 'update'])
        ->where('staffId', '[0-9]{1,10}')
        ->name('staff.update');
    Route::delete('/urus-staf/{staffId}', [StaffController::class, 'destroy'])
        ->where('staffId', '[0-9]{1,10}')
        ->name('staff.destroy');
    Route::post('/urus-staf/notis', [StaffController::class, 'sendNotice'])
        ->name('staff.notice.send');

    /* bahagian urus aset */
    Route::get('/aset', [AssetController::class, 'index'])->name('asset.index');
    Route::post('/aset', [AssetController::class, 'store'])->name('asset.store');
    Route::put('/aset/{assetId}', [AssetController::class, 'update'])->name('asset.update');
    Route::get('/aset/{assetId}/pelupusan', [AssetController::class, 'createDisposal'])->name('asset.disposal.create');
    Route::post('/aset/{assetId}/pelupusan', [AssetController::class, 'storeDisposal'])->name('asset.disposal.store');
    Route::post('/aset/{assetId}/aduan/{complaintId}/status', [AssetController::class, 'updateMaintenanceStatus'])
        ->name('asset.complaint.status.update');
    Route::post('/aset/padam', [AssetController::class, 'destroy'])->name('asset.destroy');
    Route::delete('/aset', [AssetController::class, 'destroy'])->name('asset.destroy.legacy');
    Route::post('/aset/{assetId}/pembaharuan-lesen', [AssetController::class, 'renewLicense'])
        ->name('asset.license.renew');

    /* laporan dan analisis( chart rujukan ) */
    Route::get('/laporan-analisis', [ReportController::class, 'index'])
        ->name('report.index');
    Route::post('/laporan-analisis/laporan', [GeneratedReportController::class, 'store'])
        ->name('report.generated.store');
    Route::get('/laporan-analisis/laporan/{report}', [GeneratedReportController::class, 'show'])
        ->whereNumber('report')
        ->name('report.generated.show');
    Route::get('/laporan-analisis/laporan/{report}/pdf', [GeneratedReportController::class, 'download'])
        ->whereNumber('report')
        ->name('report.generated.download');
    Route::delete('/laporan-analisis/laporan/{report}', [GeneratedReportController::class, 'destroy'])
        ->whereNumber('report')
        ->name('report.generated.destroy');

});
