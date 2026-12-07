<?php

use App\Http\Controllers\ProfileController;
use App\Http\Controllers\HrdController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\AbsensiController;
use App\Http\Controllers\HolidayController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Illuminate\Http\Request;
use App\Http\Controllers\PegawaiController;
use App\Models\Resign;
use App\Http\Controllers\SakitController;
use App\Http\Controllers\IzinController;
use App\Http\Controllers\CutiController;
use App\Http\Controllers\ZkAccessController;
use App\Http\Controllers\DinasLuarController;
use App\Http\Controllers\InventarisController;
use App\Http\Controllers\RolePermissionController;
use App\Http\Controllers\OrgOptionController;
use App\Http\Controllers\CompanyController;
use App\Http\Controllers\ActivityLogController;



// Token keamanan terbaru; juga menjaga sesi tetap hidup selama halaman terbuka (mencegah error 419)
Route::get('/csrf-token', function () {
    return response()
        ->json(['token' => csrf_token(), 'user' => auth()->id()])
        ->header('Cache-Control', 'no-store, private');
})->name('csrf-token');

Route::get('/tes', function () {
    return Inertia::render('tes', []);
});
    Route::post('/dokumen/file-resign/{id}', [PegawaiController::class, 'filestore']);

// Pengajuan Surat Perjalanan Dinas (Dapat diakses Publik / Tanpa Login atau dengan Login)
Route::get('/dinas-luar/pengajuan/tambah', [DinasLuarController::class, 'create'])->name('dinas-luar.create');
Route::post('/dinas-luar/pengajuan', [DinasLuarController::class, 'store'])->name('dinas-luar.store');
Route::get('/spd', [DinasLuarController::class, 'create'])->name('spd.form'); // alias short URL seperti bit.ly/SPD-2025
Route::get('/sppd', [DinasLuarController::class, 'create'])->name('sppd.form'); // alias lain untuk /spd

// Pengajuan Claim Dinas Realisasi Biaya (Dapat diakses Publik / Tanpa Login atau dengan Login)
Route::get('/dinas-luar/claim/tambah', [DinasLuarController::class, 'createKlaim'])->name('dinas-luar.claim.create');
Route::post('/dinas-luar/claim', [DinasLuarController::class, 'storeKlaim'])->name('dinas-luar.claim.store');
Route::post('/dinas-luar/claim/parse-excel', [DinasLuarController::class, 'parseKlaimExcel'])->name('dinas-luar.claim.parse-excel');
Route::get('/claim-dinas', [DinasLuarController::class, 'createKlaim'])->name('claim-dinas.form'); // alias short URL publik
Route::get('/claim', [DinasLuarController::class, 'createKlaim'])->name('claim.short'); // shortcut super singkat
Route::get('/klaim', [DinasLuarController::class, 'createKlaim'])->name('klaim.short'); // shortcut super singkat
Route::get('/dinas-luar/claim/template/download', [DinasLuarController::class, 'downloadBlankTemplate'])->name('dinas-luar.claim.template');

Route::get('/', function () {
    if (!Auth::check()) {
        return redirect('/login');
    }
    return redirect()->route(Auth::user()->homeRouteName());
});
Route::middleware('pegawai')->group(function () {
    Route::get('/dashboard', [UserController::class, 'index'])->middleware(['auth', 'verified'])->name('dashboard');
    Route::get('/dokumen/file/resign/{id}', function ($id) {
    $resign = Resign::findOrFail($id);
    return Inertia::render('User/Pengajuan/FileResign', [
        'resign' => $resign
    ]); 
    });
    Route::get('/pegawai/absensi/{id}', [AbsensiController::class, 'absensiUser'])->name('absensi');
    Route::put('/izin/{id}', [IzinController::class, 'update'])->name('izin.update');
    Route::get('/pegawai/sakit', [SakitController::class, 'index'])->middleware(['auth', 'verified'])->name('sakit.index');
    Route::post('/sakit', [SakitController::class, 'store'])->name('sakit.store');
    Route::put('/sakit/{id}', [SakitController::class, 'update'])->name('sakit.update');
    Route::delete('/sakit/{id}', [SakitController::class, 'destroy'])->name('sakit.destroy');
    Route::get('/sakit/{id}/download', [SakitController::class, 'downloadBukti'])->name('sakit.download');

    Route::get('/pegawai/izin', [IzinController::class, 'index'])->name('pegawai.izin');
    Route::post('/izin', [IzinController::class, 'store'])->name('izin.store');
    Route::delete('/izin/{id}', [IzinController::class, 'destroy'])->name('izin.destroy');

    Route::get('/dokumen', [PegawaiController::class, 'index'])->middleware(['auth', 'verified'])->name('dashboard');
    Route::post('/dokumen/resign', [PegawaiController::class, 'store'])->name('pegawai.resign.store');
    Route::put('/dokumen/resign/{id}', [PegawaiController::class, 'update'])->name('pegawai.resign.update');

    Route::get('/pegawai/cuti', [CutiController::class, 'index'])->middleware(['auth', 'verified'])->name('pegawai.cuti');


            Route::get('/cuti', [CutiController::class, 'index'])->name('cuti.index');
    Route::get('/cuti/create', [CutiController::class, 'create'])->name('cuti.create');


});

Route::middleware('hrd')->group(function () {
    Route::put('/user/jatah-cuti/{id}', [CutiController::class, 'update'])->name('jatah-cuti.update');
    Route::get('/user/jatah-cuti/{id}', [CutiController::class, 'show'])->name('jatah-cuti.show');
    Route::post('/user/jatah-cuti', [CutiController::class, 'store'])->name('jatah-cuti.store');
    Route::delete('/user/jatah-cuti/{id}', [CutiController::class, 'destroy'])->name('jatah-cuti.destroy');
    Route::get('/hrd/cuti', [CutiController::class, 'Admin'])->name('hrd.cuti.index');

    // Data seluruh pegawai & kehadiran: hanya untuk halaman HRD
    Route::get('/api/users', [UserController::class, 'getUsers']);
    Route::get('/api/userss', [IzinController::class, 'getUsers']);
    Route::get('/api/heads', [IzinController::class, 'getHeads']);
    Route::get('/kehadiran', [HrdController::class, 'getByDate']);

    Route::get('/api/pegawai', [UserController::class, 'getPegawai'])->middleware(['auth', 'verified'])->name('getPegawai');
    Route::get('/HRD/dashboard', [HrdController::class, 'index'])->middleware(['auth', 'verified'])->name('hrd.dashboard');
    Route::get('/pegawai/list', [UserController::class, 'pegawai'])->middleware(['auth', 'verified'])->name('pegawai');
    Route::get('/pegawai/detail-absensi/{id}', [AbsensiController::class, 'absensiPegawaiDetail'])->name('pegawai.detail-absensi');
    Route::post('/pegawai', [UserController::class, 'store'])->name('pegawai.store');
    Route::post('/pegawai/{id}/invite', [UserController::class, 'sendInvitation'])->name('pegawai.invite');
    Route::put('/pegawai/{id}', [UserController::class, 'update'])->name('pegawai.update');
    Route::delete('/pegawai/{id}', [UserController::class, 'destroy'])->name('pegawai.destroy');
    Route::get('/absensi/list', [AbsensiController::class, 'absensi'])->name('absensi');
    Route::post('absensi/save', [AbsensiController::class, 'saveAbsensi'])->name('absensi.save');
    Route::get('/absensi/input-harian', [AbsensiController::class, 'inputHarian'])->name('absensi.harian');
    Route::post('/kehadiran/update-keterangan', [AbsensiController::class, 'updateKeterangan'])->name('kehadiran.update-keterangan');

    Route::post('/kehadiran/manual', [AbsensiController::class, 'ManualInput'])->name('kehadiran.manual');
    Route::get('/absensi/input-tidak-hadir', [AbsensiController::class, 'inputTidak'])->name('absensi.tidak');
    Route::post('/hrd/absen/input-tidak', [AbsensiController::class, 'storeInputTidak'])->name('hrd.absen.input-tidak.store');
    Route::get('/absensi/dokumen', [AbsensiController::class, 'dokumen'])->name('hrd.absen.dokument');
    // Log mesin absensi: sementara hanya admin
    Route::middleware('admin')->group(function () {
        Route::get('/absensi/zkaccess', [ZkAccessController::class, 'index'])->name('absensi.zkaccess');
        Route::get('/hrd/zkaccess', [ZkAccessController::class, 'index'])->name('hrd.zkaccess');
        Route::get('/absensi/zkaccess/logs', [ZkAccessController::class, 'getLogs'])->name('absensi.zkaccess.logs');
        Route::get('/absensi/zkaccess/test', [ZkAccessController::class, 'testConnection'])->name('absensi.zkaccess.test');
        Route::post('/absensi/zkaccess/sync', [ZkAccessController::class, 'sync'])->name('absensi.zkaccess.sync');
        Route::post('/absensi/zkaccess/sync-two-days', [ZkAccessController::class, 'syncTwoDays'])->name('absensi.zkaccess.sync-two-days');
        Route::post('/absensi/zkaccess/clear-logs', [ZkAccessController::class, 'clearLogs'])->name('absensi.zkaccess.clear-logs');
    });
    Route::post('/print-absensi', [AbsensiController::class, 'printAbsensi'])->name('print.absensi');
    Route::post('/print-absensi-pdf', [AbsensiController::class, 'printAbsensiPDF'])->name('print.absensiPDF');

    Route::post('/print-katering', [AbsensiController::class, 'printKatering'])->name('print.katering');
    Route::post('/print-katering-pdf', [AbsensiController::class, 'printKateringPDF'])->name('print.kateringPDF');

    Route::get('/kehadiran/by-month', [HrdController::class, 'getByMonth']);

    Route::get('/absensi/export-tower-divisi', [HrdController::class, 'exportByTowerAndDivisi']);

    Route::get('/kehadiran/print-monthly', [AbsensiController::class, 'printAbsensiMonthly'])->name('kehadiran.print-monthly');
    Route::get('/kehadiran/print-monthly-pdf', [AbsensiController::class, 'printAbsensiMonthlyPDF'])->name('kehadiran.print-monthly-pdf');
    Route::get('/kehadiran/print-custom', [AbsensiController::class, 'printAbsensiCustom']);
    Route::get('/kehadiran/print-rekapall', [AbsensiController::class, 'printRekapAll']);

    Route::get('/holidays', [HolidayController::class, 'index'])->name('holidays.index');
    Route::post('/kehadiran/update-status', [AbsensiController::class, 'updateStatus'])->middleware(['auth']);

    Route::post('/holidays', [HolidayController::class, 'store'])->name('holidays.store');
    Route::put('/holidays/{holiday}', [HolidayController::class, 'update'])->name('holidays.update');
    Route::delete('/holidays/{holiday}', [HolidayController::class, 'destroy'])->name('holidays.destroy');

    Route::post('/holidays/delete-by-date', [HolidayController::class, 'destroyByDate'])->name('holidays.destroyByDate');

    // Halaman Resign dihilangkan; tautan lama diarahkan ke daftar pegawai (ada tab Pegawai Resign)
    Route::redirect('/pegawai/resign', '/pegawai/list');

    Route::get('/perizinan/sakit', [SakitController::class, 'admin'])->middleware(['auth', 'verified'])->name('sakit.admin');
    Route::put('/admin/sakit/{id}/status', [SakitController::class, 'updateStatus'])->name('sakit.updateStatus');
    Route::put('/admin/sakit/{id}', [SakitController::class, 'adminUpdate'])->name('sakit.adminUpdate');
    Route::post('/admin/sakit', [SakitController::class, 'adminStore'])->name('sakit.admin.store');
    Route::delete('/admin/sakit/{id}', [SakitController::class, 'adminDestroy'])->name('sakit.adminDestroy');

    Route::get('/perizinan/keluar-kantor', [IzinController::class, 'hrd'])->middleware(['auth', 'verified'])->name('perizinan.keluar');
    Route::get('/hrd/perizinan', [IzinController::class, 'hrd']);
    Route::post('/hrd/perizinan/store', [IzinController::class, 'storeByHrd']);

    Route::post('/hrd/perizinan/{id}/approve', [IzinController::class, 'approve']);
    Route::post('/hrd/perizinan/{id}/reject', [IzinController::class, 'reject']);
    
    // Delete perizinan
    Route::delete('/hrd/perizinan/{id}', [IzinController::class, 'destroy']);

    Route::get('/perizinan/cuti', [CutiController::class, 'Admin'])->middleware(['auth', 'verified'])->name('perizinan.cuti');
    Route::get('/cuti', [CutiController::class, 'index'])->name('cuti.index');
    Route::post('/cuti', [CutiController::class, 'store'])->name('hrd.cuti.store');
    Route::put('/cuti/{id}', [CutiController::class, 'update'])->name('hrd.cuti.update');
    Route::delete('/cuti/{id}', [CutiController::class, 'destroy'])->name('hrd.cuti.destroy');
    Route::post('/cuti/calculate', [CutiController::class, 'calculateCuti'])->name('hrd.cuti.calculate');


    Route::post('/hrd/cuti/store-pengajuan-admin', [CutiController::class, 'storePengajuanAdmin'])
    ->name('hrd.cuti.storePengajuanAdmin');
    Route::post('/hrd/cuti/update-status-direct/{id}', [CutiController::class, 'updateStatusDirect'])
    ->name('hrd.cuti.updateStatusDirect');

    Route::post('/hrd/cuti/store-manual', [CutiController::class, 'storeManualCuti'])->name('hrd.cuti.storeManual');
    Route::get('/cuti/download-file/{id}', [CutiController::class, 'downloadFileCuti'])->name('cuti.download-file');


    
});
Route::middleware('head')->group(function () {
    Route::get('/head/api/pegawai', [UserController::class, 'getPegawaiHead'])->name('head.getPegawai');
    Route::get('/HEAD/dashboard', [HrdController::class, 'head'])->middleware(['auth', 'verified'])->name('head.dashboard');
    Route::get('/absensi/list/{divisi}', [AbsensiController::class, 'absensiHead'])->name('absensi.head');
    Route::get('/kehadiran/divisi', [HrdController::class, 'getByDateAndDivisi']);
    // Cetak absensi divisi: hanya menyusun data yang sedang tampil di layar head
    Route::post('/head/print-absensi', [AbsensiController::class, 'printAbsensi'])->name('head.print.absensi');
    Route::post('/head/print-absensi-pdf', [AbsensiController::class, 'printAbsensiPDF'])->name('head.print.absensiPDF');
    Route::get('/pegawai/{divisi}', [UserController::class, 'pegawaiHead'])->name('pegawai.head');
});

Route::middleware('auth')->group(function () {
    // Izin cuti penyetuju (Head, SPV, Manager, atau yang ditunjuk): controller memeriksa haknya
    Route::get('/head/cuti', [CutiController::class, 'indexHead'])->name('cuti.head');
    // Persetujuan cuti: controller memastikan hanya penyetuju yang ditunjuk
    Route::post('/hrd/cuti/approval', [CutiController::class, 'approval'])->name('hrd.cuti.approval');
    Route::get('/api/holidays', [UserController::class, 'holiday']);
    // Kalender libur (hanya lihat) untuk semua yang sudah login
    Route::get('/kalender-libur', [HolidayController::class, 'kalender'])->name('kalender.libur');
    Route::delete('/cuti/pengajuan/{id}', [CutiController::class, 'destroyPengajuan'])->name('cuti.destroy-pengajuan');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
    Route::get('/izin/{id}/pdf', [IzinController::class, 'generatePdf'])->name('izin.pdf');
    Route::get('/api/kehadiran/by-user', [HrdController::class, 'getByUser']);
    Route::get('/cuti/download-pdf/{id}', [CutiController::class, 'downloadPdf'])->name('cuti.download-pdf');
    
        Route::post('/perizinan/{id}/approve', [IzinController::class, 'approve'])->name('izin.approve');
    Route::post('/perizinan/{id}/reject', [IzinController::class, 'reject'])->name('izin.reject');

    Route::post('/cuti/store', [CutiController::class, 'storePengajuan'])->name('cuti.store');
    Route::get('/cuti/rekan-kerja', [CutiController::class, 'getRekanKerja'])->name('cuti.rekan-kerja');
    Route::get('/cuti/approvers', [CutiController::class, 'getApprovers'])->name('cuti.approvers');
    Route::get('/hrd/cuti/download-file/{id}', [CutiController::class, 'downloadFileCuti'])
    ->name('cuti.download-Manual');

    // Dinas Luar
    Route::get('/dinas-luar/pengajuan', [DinasLuarController::class, 'pengajuan'])->name('dinas-luar.pengajuan');
    Route::post('/dinas-luar/pengajuan/{id}/approve-atasan', [DinasLuarController::class, 'approveAtasan'])->name('dinas-luar.approve-atasan');
    Route::put('/dinas-luar/pengajuan/{id}/status', [DinasLuarController::class, 'updateStatus'])->name('dinas-luar.update-status');
    Route::delete('/dinas-luar/pengajuan/{id}', [DinasLuarController::class, 'destroy'])->name('dinas-luar.destroy');
    Route::get('/dinas-luar/pengajuan/{id}/pdf', [DinasLuarController::class, 'downloadPdf'])->name('dinas-luar.pdf');
    Route::post('/dinas-luar/settings', [DinasLuarController::class, 'updateTtdSettings'])->name('dinas-luar.settings.update');
    Route::get('/dinas-luar/pencatatan', [DinasLuarController::class, 'pencatatan'])->name('dinas-luar.pencatatan');
    Route::get('/dinas-luar/claim', [DinasLuarController::class, 'pencatatan'])->name('dinas-luar.claim'); // alias nama menu Claim Dinas
    Route::put('/dinas-luar/claim/{id}/status', [DinasLuarController::class, 'updateStatusKlaim'])->name('dinas-luar.claim.update-status');
    Route::delete('/dinas-luar/claim/{id}', [DinasLuarController::class, 'destroyKlaim'])->name('dinas-luar.claim.destroy');
    Route::get('/dinas-luar/claim/{id}/excel', [DinasLuarController::class, 'downloadKlaimExcel'])->name('dinas-luar.claim.excel');
    Route::get('/dinas-luar/claim/{id}/nota', [DinasLuarController::class, 'downloadNotaPdf'])->name('dinas-luar.claim.nota');

    // Inventaris (Khusus Eksekutif & IT)
    Route::middleware('inventaris')->group(function () {
        Route::get('/inventaris', [InventarisController::class, 'index'])->name('inventaris.index');
        Route::post('/inventaris', [InventarisController::class, 'store'])->name('inventaris.store');
        Route::put('/inventaris/{id}', [InventarisController::class, 'update'])->name('inventaris.update');
        Route::delete('/inventaris/{id}', [InventarisController::class, 'destroy'])->name('inventaris.destroy');
    });

    // Pilihan divisi & jabatan
    Route::post('/org-options', [OrgOptionController::class, 'store'])->name('org-options.store');
    Route::delete('/org-options/{id}', [OrgOptionController::class, 'destroy'])->name('org-options.destroy');
    Route::post('/companies', [CompanyController::class, 'store'])->name('companies.store');
    Route::delete('/companies/{id}', [CompanyController::class, 'destroy'])->name('companies.destroy');

    // Manajemen Role & Permission
    Route::get('/roles', [RolePermissionController::class, 'index'])->name('roles.index');
    Route::post('/roles', [RolePermissionController::class, 'store'])->name('roles.store');
    Route::put('/roles/{id}/permissions', [RolePermissionController::class, 'updatePermissions'])->name('roles.update-permissions');
    Route::delete('/roles/{id}', [RolePermissionController::class, 'destroy'])->name('roles.destroy');
    Route::post('/roles/sync-users', [RolePermissionController::class, 'syncExistingUsers'])->name('roles.sync-users');

});

// Log aktivitas user: khusus admin
Route::get('/log-aktivitas', [ActivityLogController::class, 'index'])->middleware(['auth', 'admin'])->name('log-aktivitas');

require __DIR__.'/auth.php';
Route::fallback(function () {
    return Inertia::render('NotFound');
});
