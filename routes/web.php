<?php

use App\Http\Controllers\Admin\PenggunaController;
use App\Http\Controllers\AsetDigitalController;
use App\Http\Controllers\Auth\OnboardingController;
use App\Http\Controllers\Auth\PaketLanggananController;
use App\Http\Controllers\BackupRestoreController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\GiziController;
use App\Http\Controllers\KategoriKpmController;
use App\Http\Controllers\KelompokPenerimaManfaatController;
use App\Http\Controllers\KasBankController;
use App\Http\Controllers\KeuanganController;
use App\Http\Controllers\LabelController;
use App\Http\Controllers\LaporanController;
use App\Http\Controllers\PeriodeController;
use App\Http\Controllers\PersuratanController;
use App\Http\Controllers\PenerimaanController;
use App\Http\Controllers\PetugasController;
use App\Http\Controllers\PetunjukController;
use App\Http\Controllers\ResiduController;
use App\Http\Controllers\KeamananController;
use App\Http\Controllers\SupplierController;
use App\Http\Controllers\TenantFileController;
use App\Http\Controllers\WilayahController;
use App\Http\Controllers\WorkOrderController;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return Inertia::render('Welcome', [
        'canLogin' => Route::has('login'),
        'canRegister' => Route::has('register'),
        'laravelVersion' => Application::VERSION,
        'phpVersion' => PHP_VERSION,
    ]);
})->name('home');

// Stream & Download terpusat untuk berkas TenantFile (mendukung disk Lokal maupun Cloudflare R2)
Route::get('/files/{uuid}/stream', [TenantFileController::class, 'stream'])->name('files.stream');
Route::get('/files/{uuid}/download', [TenantFileController::class, 'download'])->name('files.download');

// Akses Publik Terbuka khusus berkas Aset Digital yang ditandai 'public' (tanpa login)
Route::get('/aset-digital/public/{uuid}', [AsetDigitalController::class, 'publicStream'])->name('aset-digital.public-stream');
Route::get('/aset-digital/public/{uuid}/download', [AsetDigitalController::class, 'publicDownload'])->name('aset-digital.public-download');
Route::get('/aset-digital/global-logo/{filename}/download', [AsetDigitalController::class, 'publicDownloadGlobalLogo'])
    ->where('filename', '[^/\\\\]+')
    ->name('aset-digital.global-logo-download');

// API Proxy Wilayah Indonesia (cahyadsn/wilayah via wilayah.id / fallback)
Route::prefix('api/wilayah')->middleware('throttle:60,1')->group(function () {
    Route::get('/provinces', [WilayahController::class, 'provinces']);
    Route::get('/regencies/{provinceCode}', [WilayahController::class, 'regencies']);
    Route::get('/districts/{regencyCode}', [WilayahController::class, 'districts']);
    Route::get('/villages/{districtCode}', [WilayahController::class, 'villages']);
});

// Link Mandiri Formulir Input Petugas Keamanan (Akses Cepat Smartphone Tanpa Login Ala Google Form)
Route::prefix('lapor-keamanan')->middleware('throttle:60,1')->name('keamanan.public-')->group(function () {
    Route::get('/{token}', [KeamananController::class, 'publicForm'])->name('form');
    Route::post('/{token}/jam', [KeamananController::class, 'publicStoreJam'])->name('store-jam');
    Route::post('/{token}/klarifikasi', [KeamananController::class, 'publicStoreKlarifikasi'])->name('store-klarifikasi');
    Route::post('/{token}/izin', [KeamananController::class, 'publicStoreIzin'])->name('store-izin');
    Route::put('/{token}/izin/{id}/kembali', [KeamananController::class, 'publicKembaliIzin'])->name('kembali-izin');
    Route::post('/{token}/sedang-diluar', [KeamananController::class, 'publicStoreSedangDiluar'])->name('store-sedang-diluar');
    Route::post('/{token}/kembali-jaga', [KeamananController::class, 'publicStoreKembaliJaga'])->name('store-kembali-jaga');
    Route::post('/{token}/serah-terima', [KeamananController::class, 'publicStoreSerahTerima'])->name('store-serah-terima');
    Route::get('/{token}/reverse-geocode', [KeamananController::class, 'reverseGeocodePublic'])->name('reverse-geocode');
    Route::get('/{token}/logo/{uuid}', [KeamananController::class, 'publicStreamLogo'])->name('logo');
});

// Link Khusus Monitoring Keamanan Realtime (Tampilan Data Terkini Masing-Masing Petugas)
Route::get('/monitoring-keamanan/{token}', [KeamananController::class, 'publicMonitoring'])
    ->middleware('throttle:60,1')
    ->name('keamanan.public-monitoring');
Route::get('/monitoring-keamanan/{token}/foto/{uuid}', [KeamananController::class, 'publicStreamFoto'])
    ->middleware('throttle:180,1')
    ->name('keamanan.public-foto');

// Link Mandiri Formulir Input Penerimaan Barang (Akses Cepat Smartphone Tanpa Login)
Route::prefix('lapor-penerimaan')->name('penerimaan.public-')->group(function () {
    Route::get('/{token}', [PenerimaanController::class, 'publicForm'])->middleware('throttle:60,1')->name('form');
    Route::post('/{token}', [PenerimaanController::class, 'publicStore'])->middleware('throttle:60,1')->name('store');
    Route::get('/{token}/foto/{uuid}', [PenerimaanController::class, 'publicStreamFoto'])->middleware('throttle:180,1')->name('foto-stream');
});

// Alur Pendaftaran Bertahap: Paket Langganan & Onboarding Pengisian Data
Route::middleware(['auth'])->group(function () {

    // 1. Pilihan Paket Langganan Aplikasi
    Route::get('/paket-langganan', [PaketLanggananController::class, 'index'])->name('paket-langganan.index');
    Route::post('/paket-langganan/pilih', [PaketLanggananController::class, 'updatePaket'])->name('paket-langganan.update-paket');
    Route::post('/paket-langganan/ajukan-free', [PaketLanggananController::class, 'ajukanFree'])->name('paket-langganan.ajukan-free');
    Route::post('/paket-langganan/konfirmasi', [PaketLanggananController::class, 'konfirmasi'])->name('paket-langganan.konfirmasi');
    Route::get('/paket-langganan/bukti-transfer/{uuid}', [PaketLanggananController::class, 'streamBukti'])
        ->whereUuid('uuid')
        ->name('paket-langganan.bukti-transfer');

    // Alias redirect URL lama /pembayaran-sewa -> /paket-langganan
    Route::get('/pembayaran-sewa', fn () => redirect()->route('paket-langganan.index'))->name('pembayaran.index');





    // 2. Onboarding Lengkapi Data Profil Kepala SPPG & Data Unit SPPG (setelah paket langganan aktif)
    Route::get('/onboarding', [OnboardingController::class, 'index'])->name('onboarding.index');
    Route::post('/onboarding', [OnboardingController::class, 'store'])->name('onboarding.store');

    // 3. Halaman Peringatan Akun Dinonaktifkan
    Route::get('/akun-dinonaktifkan', function (\Illuminate\Http\Request $request) {
        $user = $request->user();
        if (!$user || $user->isSuperAdmin() || $user->isActiveAccount()) {
            return redirect()->route('dashboard');
        }

        $unitSppg = $user->getCachedUnitSppg();

        return Inertia::render('Auth/AccountDeactivated', [
            'user' => [
                'nama' => $user->nama_lengkap ?: $user->nama,
                'email' => $user->email,
                'role' => $user->role,
            ],
            'unitNama' => $unitSppg?->nama,
            'alasan' => $user->alasan_nonaktif,
            'dinonaktifkanPada' => $user->dinonaktifkan_pada?->format('d M Y, H:i'),
        ]);
    })->name('account.deactivated');

    // 4. Halaman Peringatan Masa Aktif Langganan Berakhir
    Route::get('/langganan-berakhir', function (\Illuminate\Http\Request $request) {
        $user = $request->user();
        if (!$user || $user->isSuperAdmin()) {
            return redirect()->route('dashboard');
        }

        if ($user->isGuest() && !$user->isPaymentVerified()) {
            return redirect()->route('paket-langganan.index');
        }

        if ($user->isSubscriptionActive() && !$user->isGuest()) {
            return $user->isProfileCompleted()
                ? redirect()->route('dashboard')
                : redirect()->route('onboarding.index');
        }

        $unitSppg = $user->getCachedUnitSppg();
        $paketKey = $user->paket_langganan ?? \App\Models\User::PAKET_BASIC;
        $daftarPaket = \App\Services\PaketLanggananService::getDaftarPaket();
        $infoPaket = $daftarPaket[$paketKey] ?? ['nama' => ucfirst($paketKey)];
        $trialDays = \App\Services\PaketLanggananService::getTrialDays();
        $siklusLabel = match ($user->siklus_langganan) {
            \App\Models\User::SIKLUS_TRIAL_3_HARI => "{$trialDays} Hari",
            \App\Models\User::SIKLUS_TAHUNAN => 'Tahunan',
            default => 'Bulanan',
        };

        return Inertia::render('Auth/SubscriptionExpired', [
            'user' => [
                'nama' => $user->nama_lengkap ?: $user->nama,
                'email' => $user->email,
                'role' => $user->role,
            ],
            'unitNama' => $unitSppg?->nama,
            'paketNama' => $infoPaket['nama'] ?? ucfirst($paketKey),
            'siklusLabel' => $siklusLabel,
            'tglMulai' => $user->tgl_pembayaran?->format('d M Y, H:i'),
            'tglBerakhir' => $user->tgl_berakhir_langganan?->format('d M Y, H:i'),
        ]);
    })->name('subscription.expired');
});

Route::middleware(['auth', 'verified', 'subscription.active'])->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::put('/dashboard/user-profile', [DashboardController::class, 'updateUserProfile'])->name('dashboard.user.update');
    Route::put('/dashboard/unit-sppg', [DashboardController::class, 'updateUnitSppg'])->name('dashboard.unit.update');
    Route::post('/dashboard/unit-sppg/photo', [DashboardController::class, 'uploadUnitPhoto'])->name('dashboard.unit.photo.upload');
    Route::delete('/dashboard/unit-sppg/photo', [DashboardController::class, 'deleteUnitPhoto'])->name('dashboard.unit.photo.delete');

    // Kelompok Penerima Manfaat (Daftar KPM, Kategori KPM, Rekap Distribusi, Pembayaran Insentif)
    Route::middleware('role:superadmin,administrator,member,staf_gizi,staf_keuangan')->group(function () {
        Route::prefix('penerima-manfaat')->name('penerima-manfaat.')->group(function () {
        Route::get('/daftar-kpm', [KelompokPenerimaManfaatController::class, 'index'])->name('daftar-kpm');
        Route::get('/daftar-pm', fn() => redirect()->route('penerima-manfaat.daftar-kpm'))->name('daftar-pm');
        Route::get('/rekap-distribusi', [KelompokPenerimaManfaatController::class, 'rekapDistribusi'])->name('rekap-distribusi');
        Route::post('/rekap-distribusi/simpan', [KelompokPenerimaManfaatController::class, 'simpanDistribusi'])->name('rekap-distribusi.simpan');
        Route::get('/pembayaran-insentif', [KelompokPenerimaManfaatController::class, 'pembayaranInsentif'])->name('pembayaran-insentif');
        Route::post('/pembayaran-insentif/generate-csv', [KelompokPenerimaManfaatController::class, 'generateInsentifCsv'])->name('pembayaran-insentif.generate-csv');
        Route::post('/pembayaran-insentif/download-relawan-harian', [KelompokPenerimaManfaatController::class, 'downloadInsentifRelawanHarian'])->name('pembayaran-insentif.download-relawan-harian');
        Route::post('/pembayaran-insentif/ajukan-pembayaran', [KelompokPenerimaManfaatController::class, 'ajukanPembayaranInsentif'])->name('pembayaran-insentif.ajukan-pembayaran');
        Route::patch('/{penerima_manfaat}/toggle-status', [KelompokPenerimaManfaatController::class, 'toggleStatus'])->name('toggle-status');

        // Kategori KPM
        Route::prefix('kategori-kpm')->name('kategori-kpm.')->group(function () {
            Route::get('/', [KategoriKpmController::class, 'index'])->name('index');
            Route::post('/', [KategoriKpmController::class, 'store'])->name('store');
            Route::put('/{id}', [KategoriKpmController::class, 'update'])->name('update');
            Route::delete('/{id}', [KategoriKpmController::class, 'destroy'])->name('destroy');
            Route::post('/reset', [KategoriKpmController::class, 'resetDefaults'])->name('reset');
        });
        });
        Route::resource('penerima-manfaat', KelompokPenerimaManfaatController::class)->except(['show']);
    });

    // Work Order SPPG (Menu Khusus Buat WO & Manajemen WO)
    Route::prefix('work-order')->middleware('role:superadmin,administrator,member,staf_gizi')->name('work-order.')->group(function () {
        Route::get('/', [WorkOrderController::class, 'index'])->name('index');
        Route::get('/buat', [WorkOrderController::class, 'perencanaan'])->name('buat');
        Route::get('/buat-wo', [WorkOrderController::class, 'perencanaan'])->name('buat-wo');
        Route::get('/edit-manual', function (\Illuminate\Http\Request $request) {
            $id = $request->query('id') ?: ($request->query('uuid') ?: $request->query('edit_id'));
            return redirect()->route('gizi.rancang-menu-manual', array_filter(['id' => $id]));
        })->name('edit-manual');
        Route::get('/edit-manual/{id}', function (\Illuminate\Http\Request $request, $id) {
            return redirect()->route('gizi.rancang-menu-manual', array_merge(['id' => $id], $request->query()));
        });
        Route::get('/perencanaan', fn(\Illuminate\Http\Request $request) => redirect()->route('work-order.buat', $request->query()))->name('perencanaan');
        Route::get('/daftar', [WorkOrderController::class, 'daftar'])->name('daftar');
        Route::get('/daftar-wo', [WorkOrderController::class, 'daftar'])->name('daftar-wo');
        Route::post('/', [WorkOrderController::class, 'store'])->name('store');
        Route::put('/{id}/manual', [WorkOrderController::class, 'updateManual'])->name('update-manual');
        Route::match(['post', 'patch'], '/bulk-status', [WorkOrderController::class, 'bulkUpdateStatus'])->name('bulk-status');
        Route::match(['post', 'patch'], '/{id}/status', [WorkOrderController::class, 'updateStatus'])->name('update-status');
        Route::post('/{id}/ajukan', [WorkOrderController::class, 'ajukanKeuangan'])->name('ajukan');
        Route::delete('/bulk-delete', [WorkOrderController::class, 'bulkDestroy'])->name('bulk-destroy');
        Route::delete('/{id}', [WorkOrderController::class, 'destroy'])->name('destroy');
    });

    // Gizi SPPG (dengan sub-menu Database Pangan, Analisa PM, Daftar Menu, Buat Menu)
    Route::prefix('gizi')->middleware('role:superadmin,administrator,member,staf_gizi')->name('gizi.')->group(function () {
        Route::get('/', [GiziController::class, 'index'])->name('index');
        Route::get('/database-pangan', [GiziController::class, 'databasePangan'])->name('database-pangan');
        Route::get('/tkpi', [GiziController::class, 'databasePangan'])->name('tkpi');
        Route::get('/analisa-pm', [GiziController::class, 'analisaPm'])->name('analisa-pm');
        Route::get('/daftar-menu', [GiziController::class, 'daftarMenu'])->name('daftar-menu');
        Route::get('/rancang-menu-otomatis', [GiziController::class, 'rancangMenuOtomatis'])->name('rancang-menu-otomatis');
        Route::get('/rancang-menu-manual', [GiziController::class, 'rancangMenuManual'])->name('rancang-menu-manual');
        Route::get('/rancang-menu', [GiziController::class, 'rancangMenu'])->name('rancang-menu');
        Route::get('/buat-menu', [GiziController::class, 'rancangMenu'])->name('buat-menu');
        Route::get('/kalender-menu', [GiziController::class, 'kalenderMenu'])->name('kalender-menu');
        Route::get('/resep-makanan', [GiziController::class, 'resep'])->name('resep-makanan');
        Route::get('/resep', [GiziController::class, 'resep'])->name('resep');

        // Resep API Actions
        Route::get('/api/resep', [GiziController::class, 'getResepList'])->name('api.resep.index');
        Route::post('/api/resep', [GiziController::class, 'storeResep'])->name('api.resep.store');
        Route::put('/api/resep/{id}', [GiziController::class, 'updateResep'])->name('api.resep.update');
        Route::delete('/api/resep/{id}', [GiziController::class, 'destroyResep'])->name('api.resep.destroy');

        // Work Order Actions
        Route::post('/work-order', [GiziController::class, 'storeWorkOrder'])->name('work-order.store');
        Route::post('/work-order/{id}/duplicate', [GiziController::class, 'duplicateWorkOrder'])->name('work-order.duplicate');
        Route::put('/work-order/{id}', [GiziController::class, 'updateWorkOrder'])->name('work-order.update');
        Route::delete('/work-order/{id}', [GiziController::class, 'destroyWorkOrder'])->name('work-order.destroy');

        // FatSecret API Proxy & Search
        Route::get('/api/fatsecret/search', [GiziController::class, 'searchFatSecret'])->name('fatsecret.search');
        Route::get('/api/fatsecret/food/{id}', [GiziController::class, 'getFatSecretFood'])->name('fatsecret.food');

        // NutriSurvey Dynamic Database API
        Route::get('/api/nutrisurvey/data', [GiziController::class, 'getNutrisurveyData'])->name('nutrisurvey.data');
    });

    // Kas & Bank SPPG (Menu Tunggal: Rekening Bank & Saldo Awal)
    Route::prefix('kas-bank')->middleware('role:superadmin,administrator,member,staf_keuangan')->name('kas-bank.')->group(function () {
        Route::get('/', [KasBankController::class, 'index'])->name('index');
        Route::get('/rekening-bank', [KasBankController::class, 'rekeningBank'])->name('rekening-bank');
        Route::post('/rekening-bank', [KasBankController::class, 'storeRekening'])->name('rekening-bank.store');
        Route::put('/rekening-bank/{id}', [KasBankController::class, 'updateRekening'])->name('rekening-bank.update');
        Route::delete('/rekening-bank/{id}', [KasBankController::class, 'destroyRekening'])->name('rekening-bank.destroy');
        Route::patch('/rekening-bank/{id}/set-utama', [KasBankController::class, 'setUtama'])->name('rekening-bank.set-utama');

        Route::get('/saldo-awal', [KasBankController::class, 'saldoAwal'])->name('saldo-awal');
        Route::post('/saldo-awal', [KeuanganController::class, 'storeSaldoAwal'])->name('saldo-awal.store');
        Route::put('/saldo-awal', [KeuanganController::class, 'updateSaldoAwal'])->name('saldo-awal.update');
        Route::delete('/saldo-awal', [KeuanganController::class, 'destroySaldoAwal'])->name('saldo-awal.destroy');
    });

    // Keuangan SPPG (Sub-menu Lengkap)
    Route::prefix('keuangan')->middleware('role:superadmin,administrator,member,staf_keuangan')->name('keuangan.')->group(function () {
        Route::get('/', [KeuanganController::class, 'persetujuan'])->name('index');
        Route::get('/persetujuan', [KeuanganController::class, 'persetujuan'])->name('persetujuan');
        Route::get('/rab', [KeuanganController::class, 'rab'])->name('rab');
        Route::post('/rab', [KeuanganController::class, 'storeRab'])->name('rab.store');
        Route::delete('/rab/{id}', [KeuanganController::class, 'destroyRab'])->name('rab.destroy');
        Route::get('/penyesuaian', [KeuanganController::class, 'penyesuaian'])->name('penyesuaian');
        Route::post('/saldo-awal', [KeuanganController::class, 'storeSaldoAwal'])->name('saldo-awal.store');
        Route::put('/saldo-awal', [KeuanganController::class, 'updateSaldoAwal'])->name('saldo-awal.update');
        Route::delete('/saldo-awal', [KeuanganController::class, 'destroySaldoAwal'])->name('saldo-awal.destroy');
        Route::post('/penyesuaian', [KeuanganController::class, 'storePenyesuaian'])->name('penyesuaian.store');
        Route::put('/penyesuaian/{id}', [KeuanganController::class, 'updatePenyesuaian'])->name('penyesuaian.update');
        Route::delete('/penyesuaian/{id}', [KeuanganController::class, 'destroyPenyesuaian'])->name('penyesuaian.destroy');
        Route::get('/persetujuan', [KeuanganController::class, 'persetujuan'])->name('persetujuan');
        Route::get('/verifikasi', [KeuanganController::class, 'verifikasiPoIndex'])->name('verifikasi');
        Route::get('/verifikasi-po', [KeuanganController::class, 'verifikasiPoIndex'])->name('verifikasi-po');
        Route::get('/verifikasi_po', [KeuanganController::class, 'verifikasiPoIndex'])->name('verifikasi_po');
        Route::get('/transaksi', [KeuanganController::class, 'transaksi'])->name('transaksi');
        Route::post('/transaksi', [KeuanganController::class, 'storeTransaksi'])->name('transaksi.store');
        Route::post('/transaksi/batch', [KeuanganController::class, 'storeTransaksiBatch'])->name('transaksi.store-batch');
        Route::post('/transaksi/bulk-destroy', [KeuanganController::class, 'bulkDestroyTransaksi'])->name('transaksi.bulk-destroy');
        Route::put('/transaksi/{id}', [KeuanganController::class, 'updateTransaksi'])->name('transaksi.update');
        Route::patch('/transaksi/{id}/status', [KeuanganController::class, 'updateStatusTransaksi'])->name('transaksi.update-status');
        Route::delete('/transaksi/{id}', [KeuanganController::class, 'destroyTransaksi'])->name('transaksi.destroy');
        Route::get('/anggaran', [KeuanganController::class, 'anggaran'])->name('anggaran');
        Route::get('/daftar-po', [KeuanganController::class, 'daftarPo'])->name('daftar-po');
        Route::get('/daftar_po', [KeuanganController::class, 'daftarPo'])->name('daftar_po');
        Route::get('/bku', [KeuanganController::class, 'bku'])->name('bku');
        Route::get('/bp-bank', [KeuanganController::class, 'bpBank'])->name('bp-bank');
        Route::get('/bp-petty-cash', [KeuanganController::class, 'bpPettyCash'])->name('bp-petty-cash');
        
        // Pembelanjaan Sub-menus
        Route::get('/bp-bahan-baku', [KeuanganController::class, 'bpBahanBaku'])->name('bp-bahan-baku');
        Route::get('/pembelanjaan/bahan-baku', [KeuanganController::class, 'bpBahanBaku'])->name('pembelanjaan.bahan-baku');
        Route::get('/bp-operasional', [KeuanganController::class, 'bpOperasional'])->name('bp-operasional');
        Route::get('/pembelanjaan/operasional', [KeuanganController::class, 'bpOperasional'])->name('pembelanjaan.operasional');
        Route::get('/bp-fasilitas', [KeuanganController::class, 'bpFasilitas'])->name('bp-fasilitas');
        Route::get('/pembelanjaan/insentif-fasilitas', [KeuanganController::class, 'bpFasilitas'])->name('pembelanjaan.insentif-fasilitas');

        Route::get('/lpa', [KeuanganController::class, 'lpa'])->name('lpa');
        Route::get('/sptj', [KeuanganController::class, 'sptj'])->name('sptj');
        Route::get('/bapsd', [KeuanganController::class, 'bapsd'])->name('bapsd');
        Route::get('/stok', [KeuanganController::class, 'stok'])->name('stok');
        Route::get('/laporan-harian', [KeuanganController::class, 'laporanHarian'])->name('laporan-harian');
        Route::get('/laporan-periodik', [KeuanganController::class, 'laporanPeriodik'])->name('laporan-periodik');
        Route::get('/survei-harga-pasar', [KeuanganController::class, 'surveiHarga'])->name('survei-harga-pasar');
        Route::get('/survei-harga', [KeuanganController::class, 'surveiHarga'])->name('survei-harga');
        Route::post('/survei-harga-pasar', [KeuanganController::class, 'storeSurveiHarga'])->name('survei-harga-pasar.store');
        Route::put('/survei-harga-pasar/{id}', [KeuanganController::class, 'updateSurveiHarga'])->name('survei-harga-pasar.update');
        Route::delete('/survei-harga-pasar/{id}', [KeuanganController::class, 'destroySurveiHarga'])->name('survei-harga-pasar.destroy');
        Route::post('/survei-harga', [KeuanganController::class, 'storeSurveiHarga'])->name('survei-harga.store');
        Route::put('/survei-harga/{id}', [KeuanganController::class, 'updateSurveiHarga'])->name('survei-harga.update');
        Route::delete('/survei-harga/{id}', [KeuanganController::class, 'destroySurveiHarga'])->name('survei-harga.destroy');

        // PO Actions
        Route::post('/po', [KeuanganController::class, 'storePo'])->name('po.store');
        Route::delete('/po/{id}', [KeuanganController::class, 'destroyPo'])->name('po.destroy');
        Route::post('/po/{id}/verifikasi', [KeuanganController::class, 'verifikasiPo'])->name('po.verifikasi');
        Route::put('/po/{id}/supplier', [KeuanganController::class, 'updatePoSupplier'])->name('po.update-supplier');
        Route::post('/po/{id}/supplier', [KeuanganController::class, 'updatePoSupplier'])->name('po.update-supplier-post');
    });

    // Supplier Rekanan SPPG
    Route::middleware('role:superadmin,administrator,member,staf_keuangan,staf_gizi')->group(function () {
        Route::get('/supplier/template-excel', [SupplierController::class, 'downloadTemplate'])->name('supplier.template-excel');
        Route::get('/supplier/export-excel', [SupplierController::class, 'exportExcel'])->name('supplier.export-excel');
        Route::post('/supplier/import-excel', [SupplierController::class, 'importExcel'])->name('supplier.import-excel');
        Route::patch('/supplier/{id}/toggle-status', [SupplierController::class, 'toggleStatus'])->name('supplier.toggle-status');
        Route::resource('supplier', SupplierController::class)->only(['index', 'store', 'update', 'destroy']);
    });

    // Petugas SPPG (Daftar Petugas, Rekap Kehadiran, Rekap Bonus & Pembayaran Gaji BNI Direct)
    Route::middleware('role:superadmin,administrator,member,staf_keuangan,staf_gizi')->group(function () {
        Route::get('/petugas/daftar-petugas', fn() => redirect()->route('petugas.index'))->name('petugas.daftar-petugas');
        Route::get('/petugas/shifting', fn() => redirect()->route('petugas.index'))->name('petugas.shifting');
        Route::get('/petugas/rekap-kehadiran', [PetugasController::class, 'rekapKehadiran'])->name('petugas.rekap-kehadiran');
        Route::post('/petugas/rekap-kehadiran/simpan', [PetugasController::class, 'simpanPresensi'])->name('petugas.rekap-kehadiran.simpan');
        Route::post('/petugas/rekap-kehadiran/update-gaji-harian', [PetugasController::class, 'updateGajiHarianPresensi'])->name('petugas.rekap-kehadiran.update-gaji-harian');
        Route::get('/petugas/kehadiran', [PetugasController::class, 'rekapKehadiran'])->name('petugas.kehadiran');
        Route::get('/petugas/rekap-bonus', [PetugasController::class, 'rekapBonus'])->name('petugas.rekap-bonus');
        Route::get('/petugas/pembayaran-gaji', [PetugasController::class, 'pembayaranGaji'])->name('petugas.pembayaran-gaji');
        Route::post('/petugas/pembayaran-gaji/generate-bni-csv', [PetugasController::class, 'generateBniDirectCsv'])->name('petugas.pembayaran-gaji.generate-csv');
        Route::post('/petugas/pembayaran-gaji/download-xls', [PetugasController::class, 'downloadBniDirectXls'])->name('petugas.pembayaran-gaji.download-xls');
        Route::post('/petugas/pembayaran-gaji/download-relawan-harian', [PetugasController::class, 'downloadDaftarRelawanHarian'])->name('petugas.pembayaran-gaji.download-relawan-harian');
        Route::post('/petugas/pembayaran-gaji/ajukan-pembayaran', [PetugasController::class, 'ajukanPembayaranGaji'])->name('petugas.pembayaran-gaji.ajukan-pembayaran');
        Route::post('/petugas/{petuga}/create-account', [PetugasController::class, 'createAccount'])
            ->middleware('admin')
            ->whereNumber('petuga')
            ->name('petugas.create-account');
        Route::post('/petugas/{petuga}/resend-account-setup', [PetugasController::class, 'resendAccountSetup'])
            ->middleware('admin')
            ->whereNumber('petuga')
            ->name('petugas.resend-account-setup');
        Route::resource('petugas', PetugasController::class)
            ->only(['index', 'store', 'update', 'destroy'])
            ->whereNumber('petuga');
    });

    // Label SPPG (Menu Langsung)
    Route::prefix('label')->middleware('role:superadmin,administrator,member,staf_gizi')->name('label.')->group(function () {
        Route::get('/', [LabelController::class, 'index'])->name('index');
        Route::get('/buat', [LabelController::class, 'buat'])->name('buat');
        Route::get('/daftar', [LabelController::class, 'daftar'])->name('daftar');
    });

    // Menu Residu (Pencatatan Limbah Harian SPPG)
    Route::prefix('residu')->middleware('role:superadmin,administrator,member,staf_gizi,staf_keuangan')->name('residu.')->group(function () {
        Route::get('/', [ResiduController::class, 'index'])->name('index');
        Route::post('/', [ResiduController::class, 'store'])->name('store');
        Route::post('/ai-parse', [ResiduController::class, 'aiParse'])->middleware('throttle:15,1')->name('ai-parse');
        Route::post('/bulk-store', [ResiduController::class, 'bulkStore'])->name('bulk-store');
        Route::post('/bulk-destroy', [ResiduController::class, 'bulkDestroy'])->name('bulk-destroy');
        Route::put('/{id}', [ResiduController::class, 'update'])->name('update');
        Route::delete('/{id}', [ResiduController::class, 'destroy'])->name('destroy');
    });

    // Menu Penerimaan (Pencatatan Penerimaan Bahan Baku & Barang Operasional)
    Route::prefix('penerimaan')->middleware('role:superadmin,administrator,member,staf_gizi,staf_keuangan')->name('penerimaan.')->group(function () {
        Route::get('/', [PenerimaanController::class, 'index'])->name('index');
        Route::get('/export-tanggal', [PenerimaanController::class, 'byDate'])->name('by-date');
        Route::post('/regenerate-token', [PenerimaanController::class, 'regenerateToken'])->name('regenerate-token');
        Route::post('/', [PenerimaanController::class, 'store'])->name('store');
        Route::put('/{id}', [PenerimaanController::class, 'update'])->name('update');
        Route::delete('/{id}', [PenerimaanController::class, 'destroy'])->name('destroy');
        Route::post('/{penerimaan}/foto', [PenerimaanController::class, 'uploadFoto'])->name('foto.upload');
        Route::post('/foto/{uuid}/replace-compressed', [PenerimaanController::class, 'replaceCompressedFoto'])->name('foto.replace-compressed');
        Route::delete('/foto/item/{penerimaan}', [PenerimaanController::class, 'destroyAllFoto'])->name('foto.destroy-all');
        Route::delete('/foto/{uuid}', [PenerimaanController::class, 'destroyFoto'])->name('foto.destroy');
    });

    // Menu Keamanan (Laporan Mutasi & Patroli Keamanan)
    Route::prefix('keamanan')->middleware('role:superadmin,administrator,member,petugas_keamanan')->name('keamanan.')->group(function () {
        Route::get('/', [KeamananController::class, 'index'])->name('index');
        Route::post('/', [KeamananController::class, 'storeOrUpdate'])->name('store');
        Route::post('/quick-check', [KeamananController::class, 'quickCheck'])->name('quick-check');
        Route::delete('/detail/{id}', [KeamananController::class, 'destroyDetail'])->name('detail.destroy');
        Route::post('/izin', [KeamananController::class, 'storeIzin'])->name('izin.store');
        Route::put('/izin/{id}', [KeamananController::class, 'updateIzin'])->name('izin.update');
        Route::put('/izin/{id}/kembali', [KeamananController::class, 'updateIzinKembali'])->name('izin.kembali');
        Route::delete('/izin/{id}', [KeamananController::class, 'destroyIzin'])->name('izin.destroy');
        Route::put('/serah-terima/{id}', [KeamananController::class, 'updateSerahTerima'])->name('serah-terima.update');
        Route::delete('/serah-terima/{id}', [KeamananController::class, 'destroySerahTerima'])->name('serah-terima.destroy');
        Route::post('/regenerate-token', [KeamananController::class, 'regenerateToken'])->name('regenerate-token');
        Route::post('/regenerate-monitoring-token', [KeamananController::class, 'regenerateMonitoringToken'])->name('regenerate-monitoring-token');
        Route::get('/reverse-geocode', [KeamananController::class, 'reverseGeocodeAuth'])->name('reverse-geocode');
        Route::get('/export-data', [KeamananController::class, 'exportData'])->name('export-data');
        Route::delete('/{id}', [KeamananController::class, 'destroy'])->name('destroy');
    });

    // Menu Persuratan & Disposisi SPPG
    Route::prefix('persuratan')->middleware('role:superadmin,administrator,member,staf_gizi,staf_keuangan,petugas_keamanan')->name('persuratan.')->group(function () {
        Route::get('/', [PersuratanController::class, 'index'])->name('index');
        Route::get('/next-number', [PersuratanController::class, 'nextNumber'])->name('next-number');
        Route::get('/file/{uuid}', [PersuratanController::class, 'streamFile'])->name('file.stream');
        Route::post('/', [PersuratanController::class, 'store'])->name('store');
        Route::put('/{id}', [PersuratanController::class, 'update'])->name('update');
        Route::delete('/{id}', [PersuratanController::class, 'destroy'])->name('destroy');
        Route::patch('/{id}/status', [PersuratanController::class, 'quickStatus'])->name('status');
        Route::post('/{id}/disposisi', [PersuratanController::class, 'storeDisposisi'])->name('disposisi.store');
        Route::patch('/disposisi/{disposisiId}', [PersuratanController::class, 'updateDisposisi'])->name('disposisi.update');
        Route::delete('/disposisi/{disposisiId}', [PersuratanController::class, 'destroyDisposisi'])->name('disposisi.destroy');
        Route::post('/klasifikasi', [PersuratanController::class, 'storeKlasifikasi'])->name('klasifikasi.store');
        Route::put('/klasifikasi/{id}', [PersuratanController::class, 'updateKlasifikasi'])->name('klasifikasi.update');
        Route::delete('/klasifikasi/{id}', [PersuratanController::class, 'destroyKlasifikasi'])->name('klasifikasi.destroy');
    });

    // Menu Laporan SPPG
    Route::prefix('laporan')->middleware('role:superadmin,administrator,member,staf_gizi,staf_keuangan')->name('laporan.')->group(function () {
        Route::get('/', [LaporanController::class, 'harianLintasSektor'])->name('index');
        Route::get('/laporan-harian', [LaporanController::class, 'harianLintasSektor'])->name('laporan-harian');
        Route::get('/harian', [LaporanController::class, 'harianLintasSektor'])->name('harian');
        Route::get('/harian-lintas-sektor', [LaporanController::class, 'harianLintasSektor'])->name('harian-lintas-sektor');
        Route::post('/harian/desain-menu/{workOrder}', [LaporanController::class, 'saveDesainMenu'])->name('harian.desain-menu.save');
        Route::get('/laporan-mingguan', [LaporanController::class, 'laporanMingguan'])->name('laporan-mingguan');
        Route::get('/mingguan', [LaporanController::class, 'laporanMingguan'])->name('mingguan');
        Route::post('/laporan-mingguan/dokumentasi/{workOrder}', [LaporanController::class, 'uploadDokumentasi'])->name('mingguan.dokumentasi.upload');
        Route::post('/laporan-mingguan/dokumentasi/{uuid}/replace-compressed', [LaporanController::class, 'replaceCompressedDokumentasi'])->name('mingguan.dokumentasi.replace-compressed');
        Route::delete('/laporan-mingguan/dokumentasi/work-order/{workOrder}', [LaporanController::class, 'destroyAllDokumentasi'])->name('mingguan.dokumentasi.destroy-all');
        Route::delete('/laporan-mingguan/dokumentasi/{uuid}', [LaporanController::class, 'destroyDokumentasi'])->name('mingguan.dokumentasi.destroy');
    });

    // Periode Operasional SPPG
    Route::middleware('role:superadmin,administrator,member,staf_gizi,staf_keuangan')->group(function () {
        Route::post('periode/penyesuaian', [PeriodeController::class, 'penyesuaian'])->name('periode.penyesuaian');
        Route::patch('periode/{periode}/toggle-visibility', [PeriodeController::class, 'toggleVisibility'])->name('periode.toggle-visibility');
        Route::resource('periode', PeriodeController::class)
            ->names('periode')
            ->only(['index', 'store', 'update', 'destroy']);
    });

    // Redirect kompatibilitas URL lama periode
    Route::redirect('/pengaturan/periode', '/periode');

    // Menu Petunjuk (SOP, Juknis & Pedoman) SPPG (Publik Read-Only)
    Route::prefix('petunjuk')->name('petunjuk.')->group(function () {
        Route::get('/', [PetunjukController::class, 'index'])->name('index');
        Route::get('/sop', [PetunjukController::class, 'sop'])->name('sop');
        Route::get('/juknis', [PetunjukController::class, 'juknis'])->name('juknis');
        Route::get('/pedoman', [PetunjukController::class, 'pedoman'])->name('pedoman');
        Route::get('/sistem', [PetunjukController::class, 'sistem'])->name('sistem');
        Route::get('/stream/{type}/{filename}', [PetunjukController::class, 'stream'])->name('stream');
        Route::get('/download/{type}/{filename}', [PetunjukController::class, 'download'])->name('download');
    });

    // API Manajemen Berkas & Kuota Storage Tenant (Lokal / Cloudflare R2)
    Route::prefix('api/files')->middleware('role:superadmin,administrator,member,staf_gizi,staf_keuangan,petugas_keamanan')->name('api.files.')->group(function () {
        Route::get('/', [TenantFileController::class, 'index'])->name('index');
        Route::post('/upload', [TenantFileController::class, 'upload'])->name('upload');
        Route::delete('/{uuid}', [TenantFileController::class, 'destroy'])->name('destroy');
    });

    // Menu Aset Digital (Logo, Denah, Struktur, Plang Ruangan, Poster — terisolasi per Unit SPPG)
    Route::prefix('aset-digital')->middleware('role:superadmin,administrator,member,staf_gizi,staf_keuangan')->name('aset-digital.')->group(function () {
        Route::get('/', [AsetDigitalController::class, 'index'])->name('index');
        Route::get('/logo', [AsetDigitalController::class, 'logo'])->name('logo');
        Route::get('/denah', [AsetDigitalController::class, 'denah'])->name('denah');
        Route::get('/struktur', [AsetDigitalController::class, 'struktur'])->name('struktur');
        Route::get('/plang-ruangan', [AsetDigitalController::class, 'plangRuangan'])->name('plang-ruangan');
        Route::get('/poster', [AsetDigitalController::class, 'poster'])->name('poster');
        Route::get('/lainnya', [AsetDigitalController::class, 'lainnya'])->name('lainnya');
        Route::post('/upload', [AsetDigitalController::class, 'uploadAsset'])->name('upload');
        Route::patch('/item/{uuid}', [AsetDigitalController::class, 'updateAsset'])->name('update-item');
        Route::put('/item/{uuid}', [AsetDigitalController::class, 'updateAsset'])->name('update-item.put');
        Route::patch('/item/{uuid}/visibility', [AsetDigitalController::class, 'toggleVisibility'])->name('toggle-visibility');
        Route::post('/item/{uuid}/replace-compressed', [AsetDigitalController::class, 'replaceCompressedAsset'])->name('replace-compressed');
        Route::delete('/item/{uuid}', [AsetDigitalController::class, 'destroyAsset'])->name('destroy-item');
        Route::post('/logo-slots', [AsetDigitalController::class, 'saveLogoSlot'])->name('save-logo-slot');
        Route::delete('/logo-slots/{slot}', [AsetDigitalController::class, 'resetLogoSlot'])->name('reset-logo-slot');
        Route::get('/kop-dokumen', [AsetDigitalController::class, 'kopDokumen'])->name('kop-dokumen');
        Route::post('/kop-dokumen', [AsetDigitalController::class, 'saveKopDokumen'])->name('kop-dokumen.save');
        Route::post('/kop-dokumen/upload-logo', [AsetDigitalController::class, 'uploadKopLogo'])->name('kop-dokumen.upload-logo');
        Route::get('/kop-dokumen/template/{format}', [AsetDigitalController::class, 'downloadKopTemplate'])->name('kop-dokumen.download-template');
        Route::get('/stream/{category}/{filename}', [AsetDigitalController::class, 'stream'])->name('stream');
        Route::get('/download/{category}/{filename}', [AsetDigitalController::class, 'download'])->name('download');
    });

    // Backward-compatibility / shortcut routes untuk SOP
    Route::prefix('sop')->name('sop.')->group(function () {
        Route::get('/', [PetunjukController::class, 'sop'])->name('index');
        Route::get('/stream/{filename}', fn($filename) => redirect()->route('petunjuk.stream', ['type' => 'sop', 'filename' => $filename]))->name('stream');
        Route::get('/download/{filename}', fn($filename) => redirect()->route('petunjuk.download', ['type' => 'sop', 'filename' => $filename]))->name('download');
    });
});

// Admin Panel: Khusus Administrator & Superadmin
Route::middleware(['auth', 'verified', 'subscription.active', 'admin'])->prefix('admin')->name('admin.')->group(function () {
    // 1. Monitoring & Manajemen Pengguna
    Route::get('/pengguna', [PenggunaController::class, 'index'])->name('pengguna.index');
    Route::put('/pengguna/{user}/role', [PenggunaController::class, 'updateRole'])->name('pengguna.update-role');
    Route::post('/pengguna/{user}/approve-subscription', [PenggunaController::class, 'approveSubscription'])->name('pengguna.approve-subscription');
    Route::post('/pengguna/{user}/reject-subscription', [PenggunaController::class, 'rejectSubscription'])->name('pengguna.reject-subscription');
    Route::patch('/pengguna/{user}/toggle-status', [PenggunaController::class, 'toggleStatus'])->name('pengguna.toggle-status');
    Route::post('/pengguna/{user}/verify-email', [PenggunaController::class, 'verifyEmailManual'])->name('pengguna.verify-email');
    Route::delete('/pengguna/{user}', [PenggunaController::class, 'destroy'])->name('pengguna.destroy');

    // 2. Pengaturan Sistem & Layanan Admin Panel
    Route::prefix('pengaturan')->name('pengaturan.')->group(function () {
        // Pengaturan Paket Langganan Pengguna (Khusus Superadmin Platform)
        Route::prefix('paket-langganan')->middleware('superadmin')->name('paket-langganan.')->group(function () {
            Route::get('/', [\App\Http\Controllers\Admin\PaketLanggananSettingController::class, 'index'])->name('index');
            Route::get('/export', [\App\Http\Controllers\Admin\PaketLanggananSettingController::class, 'exportConfig'])->name('export');
            Route::post('/import', [\App\Http\Controllers\Admin\PaketLanggananSettingController::class, 'importConfig'])->name('import');
            Route::put('/', [\App\Http\Controllers\Admin\PaketLanggananSettingController::class, 'update'])->name('update');
            Route::post('/reset', [\App\Http\Controllers\Admin\PaketLanggananSettingController::class, 'reset'])->name('reset');
        });

        // Cadangkan & Pulihkan Sistem
        Route::prefix('cadangkan-pulihkan')->name('cadangkan-pulihkan.')->group(function () {
            Route::get('/', [BackupRestoreController::class, 'index'])->name('index');
            Route::post('/', [BackupRestoreController::class, 'store'])->name('store');
            Route::get('/tasks/active', [BackupRestoreController::class, 'activeTasks'])->name('tasks.active');
            Route::get('/tasks/{taskId}', [BackupRestoreController::class, 'taskStatus'])->name('tasks.status');
            Route::get('/{uuid}/preview', [BackupRestoreController::class, 'preview'])->name('preview');
            Route::post('/upload-restore', [BackupRestoreController::class, 'uploadRestore'])->name('upload-restore');
            Route::post('/schedule', [BackupRestoreController::class, 'updateSchedule'])->name('schedule');
            Route::post('/{uuid}/restore', [BackupRestoreController::class, 'restore'])->name('restore');
            Route::delete('/{uuid}', [BackupRestoreController::class, 'destroy'])->name('destroy');
        });
        Route::redirect('/backup-restore', '/admin/pengaturan/cadangkan-pulihkan');

        // Layanan Terpadu (Database, Storage, Mail, AI - Khusus Superadmin Platform)
        Route::prefix('layanan')->name('layanan.')->middleware('superadmin')->group(function () {
            Route::get('/', [\App\Http\Controllers\LayananController::class, 'index'])->name('index');
            Route::get('/export', [\App\Http\Controllers\LayananController::class, 'exportConfig'])->name('export');
            Route::post('/import', [\App\Http\Controllers\LayananController::class, 'importConfig'])->name('import');
            Route::post('/database', [\App\Http\Controllers\LayananController::class, 'updateDatabase'])->name('update-database');
            Route::post('/storage', [\App\Http\Controllers\LayananController::class, 'updateStorage'])->name('update-storage');
            Route::post('/mail', [\App\Http\Controllers\LayananController::class, 'updateMail'])->name('update-mail');
            Route::post('/fatsecret', [\App\Http\Controllers\LayananController::class, 'updateFatsecret'])->name('update-fatsecret');
            Route::post('/ai',  [\App\Http\Controllers\LayananController::class, 'updateAi'])->name('update-ai');
            Route::post('/ai/test-koneksi', [\App\Http\Controllers\LayananController::class, 'testKoneksiAi'])->name('test-koneksi-ai');
            Route::post('/test-database', [\App\Http\Controllers\LayananController::class, 'testDatabase'])->name('test-database');
            Route::post('/test-storage', [\App\Http\Controllers\LayananController::class, 'testStorage'])->name('test-storage');
            Route::post('/test-mail', [\App\Http\Controllers\LayananController::class, 'testMail'])->name('test-mail');
            Route::post('/test-mail-template', [\App\Http\Controllers\LayananController::class, 'testMailTemplate'])->name('test-mail-template');
            Route::post('/test-fatsecret', [\App\Http\Controllers\LayananController::class, 'testFatsecret'])->name('test-fatsecret');
        });
    });
});

// Redirect kompatibilitas URL lama Pengaturan ke /admin/pengaturan/...
Route::redirect('/pengaturan/cadangkan-pulihkan', '/admin/pengaturan/cadangkan-pulihkan');
Route::redirect('/pengaturan/backup-restore', '/admin/pengaturan/cadangkan-pulihkan');
Route::redirect('/pengaturan/layanan', '/admin/pengaturan/layanan');
Route::redirect('/pengaturan', '/admin/pengaturan/layanan');
Route::redirect('/layanan', '/admin/pengaturan/layanan');
Route::redirect('/kunci-api', '/admin/pengaturan/layanan?tab=ai');
Route::redirect('/api-key', '/admin/pengaturan/layanan?tab=ai');

require __DIR__ . '/auth.php';

