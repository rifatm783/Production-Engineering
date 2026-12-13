<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\AuditTrailController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DieController;
use App\Http\Controllers\HistoryController;
use App\Http\Controllers\IncomingTransactionController;
use App\Http\Controllers\InventoryParameterController;
use App\Http\Controllers\MonitoringController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OutgoingTransactionController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\CriticalityAssessmentController;
use App\Http\Controllers\ProcurementController;
use App\Http\Controllers\StockAlertController;
use App\Http\Controllers\SparePartController;
use App\Http\Controllers\SparePartImportController;
use App\Http\Controllers\StockOpnameController;
use App\Http\Controllers\TransactionCancellationController;
use App\Http\Controllers\UploadController;
use Illuminate\Support\Facades\Route;

// Tamu (belum login)
Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:60,1');
    Route::get('/registrasi', [RegisterController::class, 'create'])->name('register');
    Route::post('/registrasi', [RegisterController::class, 'store'])->middleware('throttle:5,1');
});

// Pengguna yang sudah login dan akunnya aktif (Admin/Supervisor & Operator)
Route::middleware(['auth', 'active', 'password.changed'])->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

    Route::redirect('/', '/dashboard');
    Route::get('/dashboard', DashboardController::class)->name('dashboard');

    // Master data spare part
    Route::get('/spare-part/import', [SparePartImportController::class, 'create'])->name('spare-parts.import');
    Route::post('/spare-part/import', [SparePartImportController::class, 'store'])->name('spare-parts.import.store');
    Route::post('/spare-part/import/konfirmasi', [SparePartImportController::class, 'confirm'])->name('spare-parts.import.confirm');
    Route::post('/spare-part/import/batal', [SparePartImportController::class, 'cancel'])->name('spare-parts.import.cancel');
    Route::get('/spare-part/import/template', [SparePartImportController::class, 'template'])->name('spare-parts.import.template');
    Route::patch('/spare-part/{sparePart}/status', [SparePartController::class, 'toggleStatus'])->name('spare-parts.toggle');
    Route::get('/spare-part/{sparePart}/penilaian-kritis', [CriticalityAssessmentController::class, 'create'])->name('assessments.create');
    Route::post('/spare-part/{sparePart}/penilaian-kritis', [CriticalityAssessmentController::class, 'store'])->name('assessments.store');
    Route::resource('spare-part', SparePartController::class)
        ->parameters(['spare-part' => 'sparePart'])
        ->names('spare-parts');

    // Transaksi
    Route::get('/barang-masuk', [IncomingTransactionController::class, 'index'])->name('incoming.index');
    Route::post('/barang-masuk', [IncomingTransactionController::class, 'store'])->name('incoming.store');
    Route::get('/barang-keluar', [OutgoingTransactionController::class, 'index'])->name('outgoing.index');
    Route::post('/barang-keluar', [OutgoingTransactionController::class, 'store'])->name('outgoing.store');

    // Stock opname (Admin/Supervisor & Operator; semua koreksi tercatat di audit trail)
    Route::get('/stock-opname', [StockOpnameController::class, 'index'])->name('opname.index');
    Route::get('/stock-opname/lembar-kerja', [StockOpnameController::class, 'template'])->name('opname.template');
    Route::post('/stock-opname', [StockOpnameController::class, 'store'])->name('opname.store');
    Route::post('/stock-opname/upload', [StockOpnameController::class, 'import'])->name('opname.import');

    // Pengendalian
    Route::get('/monitoring', MonitoringController::class)->name('monitoring.index');
    Route::get('/safety-stock-rop', [InventoryParameterController::class, 'index'])->name('parameters.index');
    Route::post('/safety-stock-rop/hitung', [InventoryParameterController::class, 'calculate'])->name('parameters.calculate');
    Route::get('/notifikasi-reorder', NotificationController::class)->name('notifications.index');
    Route::post('/notifikasi-reorder/{alert}/acknowledge', [StockAlertController::class, 'acknowledge'])->name('alerts.acknowledge');
    Route::post('/notifikasi-reorder/{alert}/resolve', [StockAlertController::class, 'resolve'])->name('alerts.resolve');

    // Preventive die (Monitoring Shot) + status spare part per die
    Route::get('/preventive-die', [DieController::class, 'index'])->name('dies.index');
    Route::get('/preventive-die/{die}', [DieController::class, 'show'])->whereNumber('die')->name('dies.show');
    Route::post('/preventive-die/{die}/shot', [DieController::class, 'updateShot'])->whereNumber('die')->name('dies.shot');
    Route::post('/preventive-die/{die}/masuk-maintenance', [DieController::class, 'startMaintenance'])->whereNumber('die')->name('dies.maintenance');
    Route::post('/preventive-die/{die}/preventive-selesai', [DieController::class, 'completePreventive'])->whereNumber('die')->name('dies.preventive');

    // Pengadaan (PR → PO → Delivery → Received)
    Route::get('/pengadaan', [ProcurementController::class, 'index'])->name('procurements.index');
    Route::post('/pengadaan', [ProcurementController::class, 'store'])->name('procurements.store');
    Route::put('/pengadaan/{procurement}', [ProcurementController::class, 'update'])->name('procurements.update');

    // Data
    Route::get('/riwayat-transaksi', HistoryController::class)->name('history.index');
    Route::get('/laporan', [ReportController::class, 'index'])->name('reports.index');
    Route::get('/laporan/unduh/{format}', [ReportController::class, 'export'])
        ->whereIn('format', ['excel', 'pdf'])->name('reports.export');

    // Berkas unggahan (arsip semua file yang diunggah, dapat diperiksa ulang)
    Route::get('/berkas-unggahan', [UploadController::class, 'index'])->name('uploads.index');
    Route::post('/berkas-unggahan', [UploadController::class, 'store'])->middleware('throttle:30,1')->name('uploads.store');
    Route::get('/berkas-unggahan/{upload}', [UploadController::class, 'show'])->name('uploads.show');
    Route::get('/berkas-unggahan/{upload}/unduh', [UploadController::class, 'download'])->name('uploads.download');
    Route::get('/berkas-unggahan/{upload}/lihat', [UploadController::class, 'raw'])->name('uploads.raw');

    // Profil
    Route::get('/profil', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/profil', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('/profil/kata-sandi', [ProfileController::class, 'password'])->name('profile.password');

    // Khusus Admin/Supervisor
    Route::middleware('admin')->group(function () {
        Route::delete('/berkas-unggahan/{upload}', [UploadController::class, 'destroy'])->name('uploads.destroy');
        Route::get('/manajemen-akun', [AccountController::class, 'index'])->name('accounts.index');
        Route::post('/manajemen-akun/{user}/setujui', [AccountController::class, 'approve'])->name('accounts.approve');
        Route::post('/manajemen-akun/{user}/tolak', [AccountController::class, 'reject'])->name('accounts.reject');
        Route::post('/manajemen-akun/{user}/nonaktifkan', [AccountController::class, 'deactivate'])->name('accounts.deactivate');
        Route::post('/manajemen-akun/{user}/aktifkan', [AccountController::class, 'activate'])->name('accounts.activate');
        Route::delete('/manajemen-akun/{user}', [AccountController::class, 'destroy'])->name('accounts.destroy');
        Route::post('/safety-stock-rop/{sparePart}/verifikasi', [InventoryParameterController::class, 'verify'])->name('parameters.verify');
        Route::post('/safety-stock-rop/verifikasi-semua', [InventoryParameterController::class, 'verifyAll'])->name('parameters.verify-all');
        Route::post('/manajemen-akun/{user}/reset-sandi', [AccountController::class, 'resetPassword'])->name('accounts.reset-password');
        Route::get('/audit-trail', AuditTrailController::class)->name('audit.index');
        Route::get('/preventive-die/tambah', [DieController::class, 'create'])->name('dies.create');
        Route::post('/preventive-die', [DieController::class, 'store'])->name('dies.store');
        Route::get('/preventive-die/{die}/edit', [DieController::class, 'edit'])->whereNumber('die')->name('dies.edit');
        Route::put('/preventive-die/{die}', [DieController::class, 'update'])->whereNumber('die')->name('dies.update');
        Route::post('/barang-masuk/{incoming}/batal', [TransactionCancellationController::class, 'incoming'])->name('incoming.cancel');
        Route::post('/barang-keluar/{outgoing}/batal', [TransactionCancellationController::class, 'outgoing'])->name('outgoing.cancel');
    });
});
