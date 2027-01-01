<?php

use App\Http\Controllers\Admin\PenggunaController;
use App\Http\Controllers\AsetDigitalController;
use App\Http\Controllers\Auth\OnboardingController;
use App\Http\Controllers\Auth\PaketLanggananController;
use App\Http\Controllers\BackupRestoreController;
use App\Http\Controllers\BnbaPenerimaManfaatController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\GiziController;
use App\Http\Controllers\KategoriKpmController;
use App\Http\Controllers\KelompokPenerimaManfaatController;
use App\Http\Controllers\KasBankController;
use App\Http\Controllers\KeuanganController;
use App\Http\Controllers\LabelController;
use App\Http\Controllers\LaporanController;
use App\Http\Controllers\LaporanGiziController;
use App\Http\Controllers\LaporanPenggunaanDanaController;
use App\Http\Controllers\PeriodeController;
use App\Http\Controllers\PersuratanController;
use App\Http\Controllers\PenerimaanController;
use App\Http\Controllers\PetugasController;
use App\Http\Controllers\PetunjukController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ProposalController;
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
        'beritaInformasiModal' => \App\Services\BeritaInformasiService::getActiveForLanding(),
    ]);
})->name('home');

Route::get('/layanan-terganggu', function (\Illuminate\Http\Request $request) {
    $primary = (string) $request->query('primary', 'Layanan Database');
    $services = \App\Support\ServiceHealthDetector::detectAffectedServices($primary);

    return response()->view('errors.env-not-ready', ['services' => $services], 503);
})->name('system.service-unavailable');

// Stream & Download terpusat untuk berkas TenantFile (mendukung disk Lokal maupun Cloudflare R2)
Route::get('/files/{uuid}/stream', [TenantFileController::class, 'stream'])->name('files.stream');
Route::get('/files/{uuid}/download', [TenantFileController::class, 'download'])->name('files.download');

Route::get('/sedang-perbaikan', function (\Illuminate\Http\Request $request) {
    $lock = \App\Support\SystemMaintenance::getActiveLock();
    if ($lock === null) {
        return $request->user()
            ? redirect()->route('dashboard')
            : redirect()->route('home');
    }

    return Inertia::render('Auth/SystemMaintenance', [
        'message' => (string) ($lock['message'] ?? 'Sistem sedang dalam pemeliharaan dan pemulihan data oleh Administrator.'),
        'startedAt' => $lock['started_at'] ?? null,
        'isAuthenticated' => (bool) $request->user(),
    ]);
})->name('system.maintenance');

Route::get('/sedang-perbaikan/status', function () {
    return response()->json([
        'active' => \App\Support\SystemMaintenance::getActiveLock() === null,
    ]);
})->name('system.maintenance.status');

// Akses Publik Terbuka khusus berkas Aset Digital yang ditandai 'public' (tanpa login)
Route::middleware('throttle:120,1')->group(function () {
    Route::get('/aset-digital/public/{uuid}', [AsetDigitalController::class, 'publicStream'])->name('aset-digital.public-stream');
    Route::get('/aset-digital/public/{uuid}/download', [AsetDigitalController::class, 'publicDownload'])->name('aset-digital.public-download');
    Route::get('/aset-digital/global-logo/{filename}/download', [AsetDigitalController::class, 'publicDownloadGlobalLogo'])
        ->where('filename', '[^/\\\\]+')
        ->name('aset-digital.global-logo-download');
});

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

// Link Khusus BNBA Spreadsheet (Akses Tanpa Login dengan Token & Scope Izin)
Route::prefix('bnba/s')->middleware('throttle:120,1')->name('bnba.')->group(function () {
    Route::get('/{token}', [BnbaPenerimaManfaatController::class, 'publicShow'])->name('public-show');
    Route::post('/{token}/verify-pin', [BnbaPenerimaManfaatController::class, 'publicVerifyPin'])->middleware('throttle:10,1')->name('public-verify-pin');
    Route::post('/{token}/bulk-upsert', [BnbaPenerimaManfaatController::class, 'publicBulkUpsert'])->name('public-bulk-upsert');
    Route::delete('/{token}/rows', [BnbaPenerimaManfaatController::class, 'publicDestroyRows'])->name('public-destroy-rows');
    Route::get('/{token}/changes', [BnbaPenerimaManfaatController::class, 'publicChanges'])->name('public-changes');
});
Route::get('/bnba/hub/{token}', [BnbaPenerimaManfaatController::class, 'publicHub'])
    ->middleware('throttle:120,1')
    ->name('bnba.public-hub');

// Alur Pendaftaran Bertahap: Paket Langganan & Onboarding Pengisian Data (mewajibkan email terverifikasi)
Route::middleware(['auth', 'verified'])->group(function () {
    // 1. Pilihan & Perpanjangan Paket Langganan Aplikasi
    Route::get('/paket-langganan', [PaketLanggananController::class, 'index'])->middleware('throttle:60,1')->name('paket-langganan.index');
    Route::get('/paket-langganan/perpanjang', [PaketLanggananController::class, 'perpanjang'])->middleware('throttle:60,1')->name('paket-langganan.perpanjang');
    Route::post('/paket-langganan/pilih', [PaketLanggananController::class, 'updatePaket'])->middleware('throttle:30,1')->name('paket-langganan.update-paket');
    Route::post('/paket-langganan/ajukan-free', [PaketLanggananController::class, 'ajukanFree'])->middleware('throttle:10,1')->name('paket-langganan.ajukan-free');
    Route::post('/paket-langganan/konfirmasi', [PaketLanggananController::class, 'konfirmasi'])->middleware('throttle:10,1')->name('paket-langganan.konfirmasi');
    Route::get('/paket-langganan/bukti-transfer/{uuid}', [PaketLanggananController::class, 'streamBukti'])
        ->middleware('throttle:60,1')
        ->whereUuid('uuid')
        ->name('paket-langganan.bukti-transfer');

    // Alias redirect URL lama /pembayaran-sewa -> /paket-langganan
    Route::get('/pembayaran-sewa', fn () => redirect()->route('paket-langganan.index'))->name('pembayaran.index');

    // 2. Onboarding Lengkapi Data Profil Kepala SPPG & Data Unit SPPG (setelah paket langganan aktif)
    Route::get('/onboarding', [OnboardingController::class, 'index'])->name('onboarding.index');
    Route::post('/onboarding/cek-id-sppg', [OnboardingController::class, 'checkIdSppgAvailability'])
        ->middleware('throttle:30,1')
        ->name('onboarding.cek-id-sppg');
    Route::post('/onboarding/draft', [OnboardingController::class, 'saveDraft'])->name('onboarding.draft');
    Route::post('/onboarding', [OnboardingController::class, 'store'])->name('onboarding.store');
});

Route::middleware(['auth'])->group(function () {
    // Keluar dari mode tinjau akun pengguna lain (kembali ke akun Superadmin)
    Route::post('/impersonate/leave', [PenggunaController::class, 'leaveImpersonation'])->name('impersonate.leave');

    // 3. Halaman Peringatan Akun Dinonaktifkan
    Route::get('/akun-dinonaktifkan', function (\Illuminate\Http\Request $request) {
        $user = $request->user();
        if (!$user || $user->isSuperAdmin() || $user->isActiveAccount()) {
            return redirect()->route('dashboard');
        }

        $unitSppg = $user->getCachedUnitSppg();
        $parentAccount = $user->resolveParentAccount();
        $alasan = $user->alasan_nonaktif;
        $dinonaktifkanPada = $user->dinonaktifkan_pada;

        if (($user->is_active ?? true) && $parentAccount && !($parentAccount->is_active ?? true)) {
            $parentLabel = $parentAccount->nama_lengkap ?: $parentAccount->nama;
            $alasan = $parentAccount->alasan_nonaktif
                ? "Akun pengelola induk unit ({$parentLabel}) dinonaktifkan: {$parentAccount->alasan_nonaktif}"
                : "Akun pengelola induk unit ({$parentLabel}) sedang dinonaktifkan oleh Administrator.";
            $dinonaktifkanPada = $parentAccount->dinonaktifkan_pada ?? $dinonaktifkanPada;
        } elseif (($user->is_active ?? true) && !$user->isActiveAccount()) {
            $alasan = $alasan ?: 'Status keaktifan petugas Anda telah dinonaktifkan oleh pengelola Unit SPPG.';
        }

        return Inertia::render('Auth/AccountDeactivated', [
            'user' => [
                'nama' => $user->nama_lengkap ?: $user->nama,
                'email' => $user->email,
                'role' => $user->role,
            ],
            'unitNama' => $unitSppg?->nama,
            'alasan' => $alasan,
            'dinonaktifkanPada' => \App\Support\WitaDateFormatter::dateTime($dinonaktifkanPada),
        ]);
    })->name('account.deactivated');

    // 4. Halaman Peringatan Masa Aktif Langganan Berakhir
    Route::get('/langganan-berakhir', function (\Illuminate\Http\Request $request) {
        $user = $request->user();
        if (!$user || $user->isSuperAdmin()) {
            return redirect()->route('dashboard');
        }

        if (!$user->isChildOfUnitOwner() && $user->isGuest() && !$user->isPaymentVerified()) {
            return redirect()->route('paket-langganan.index');
        }

        if ($user->isSubscriptionActive() && !$user->isGuest()) {
            return $user->isProfileCompleted()
                ? redirect()->route('dashboard')
                : redirect()->route('onboarding.index');
        }

        $unitSppg = $user->getCachedUnitSppg();
        $billingOwner = $user->resolveSubscriptionOwner();
        $isChildAccount = (int) $billingOwner->id !== (int) $user->id;
        $paketKey = $billingOwner->paket_langganan ?? \App\Models\User::PAKET_BASIC;
        $daftarPaket = \App\Services\PaketLanggananService::getDaftarPaket();
        $infoPaket = $daftarPaket[$paketKey] ?? ['nama' => ucfirst($paketKey)];
        $trialDays = \App\Services\PaketLanggananService::getTrialDays();
        $siklusLabel = match ($billingOwner->siklus_langganan) {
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
            'tglMulai' => \App\Support\WitaDateFormatter::dateTime($billingOwner->tgl_pembayaran),
            'tglBerakhir' => \App\Support\WitaDateFormatter::dateTime($billingOwner->tgl_berakhir_langganan),
            'isChildAccount' => $isChildAccount,
            'parentNama' => $isChildAccount ? ($billingOwner->nama_lengkap ?: $billingOwner->nama) : null,
        ]);
    })->name('subscription.expired');
});

// Halaman Profil Saya (dapat diakses semua role terverifikasi; non-superadmin tersinkron otomatis ke Daftar Petugas & Dashboard)
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/profil', [ProfileController::class, 'index'])->name('profile.index');
    Route::put('/profil', [ProfileController::class, 'update'])->name('profile.update');
    Route::post('/profil/cek-nik', [ProfileController::class, 'checkNikAvailability'])->middleware('throttle:30,1')->name('profile.check-nik');
});

Route::middleware(['auth', 'verified', 'subscription.active'])->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->middleware('module:dashboard,view')->name('dashboard');
    Route::post('/dashboard/system-status', [DashboardController::class, 'updateSystemStatus'])->middleware('superadmin')->name('dashboard.system-status.update');
    Route::put('/dashboard/user-profile', [DashboardController::class, 'updateUserProfile'])->middleware('module:dashboard,update_profile')->name('dashboard.user.update');
    Route::put('/dashboard/unit-sppg', [DashboardController::class, 'updateUnitSppg'])->middleware('module:dashboard,update_unit')->name('dashboard.unit.update');
    Route::put('/dashboard/yayasan', [DashboardController::class, 'updateYayasan'])->middleware('module:dashboard,update_unit')->name('dashboard.yayasan.update');
    Route::put('/dashboard/mitra', [DashboardController::class, 'updateMitra'])->middleware('module:dashboard,update_unit')->name('dashboard.mitra.update');
    Route::post('/dashboard/unit-sppg/photo', [DashboardController::class, 'uploadUnitPhoto'])->middleware('module:dashboard,update_unit')->name('dashboard.unit.photo.upload');
    Route::delete('/dashboard/unit-sppg/photo', [DashboardController::class, 'deleteUnitPhoto'])->middleware('module:dashboard,update_unit')->name('dashboard.unit.photo.delete');

    // Data Master -> Daftar KPM, Kategori KPM (/data-master/...)
    Route::middleware('module:data_master')->prefix('data-master')->group(function () {
        // Redirect kompatibilitas URL lama ke /data-master/penerima-manfaat/*
        Route::redirect('/daftar-kpm', '/data-master/penerima-manfaat/daftar-kpm');
        Route::redirect('/daftar-bnba', '/data-master/penerima-manfaat/daftar-bnba');
        Route::redirect('/kategori-kpm', '/data-master/penerima-manfaat/kategori-kpm');

        Route::prefix('penerima-manfaat')->group(function () {
            Route::get('/daftar-kpm', [KelompokPenerimaManfaatController::class, 'index'])->middleware('module:data_master,menu_daftar_kpm')->name('penerima-manfaat.daftar-kpm');

            Route::prefix('daftar-bnba')->middleware('module:data_master,menu_daftar_bnba')->name('penerima-manfaat.bnba.')->group(function () {
                Route::get('/', [BnbaPenerimaManfaatController::class, 'index'])->name('index');
                Route::post('/hub-link/toggle', [BnbaPenerimaManfaatController::class, 'toggleHubLink'])->name('hub-link.toggle');
                Route::post('/hub-link/regenerate', [BnbaPenerimaManfaatController::class, 'regenerateHubToken'])->name('hub-link.regenerate');
                Route::post('/bulk-share-links', [BnbaPenerimaManfaatController::class, 'bulkShareLinks'])->name('bulk-share-links');
                Route::get('/{penerima_manfaat}', [BnbaPenerimaManfaatController::class, 'show'])->name('show');
                Route::get('/{penerima_manfaat}/export-data', [BnbaPenerimaManfaatController::class, 'exportData'])->name('export-data');
                Route::get('/{penerima_manfaat}/export-sipgn', [BnbaPenerimaManfaatController::class, 'exportSipgn'])->name('export-sipgn');
                Route::post('/{penerima_manfaat}/bulk-upsert', [BnbaPenerimaManfaatController::class, 'bulkUpsert'])->name('bulk-upsert');
                Route::delete('/{penerima_manfaat}/rows', [BnbaPenerimaManfaatController::class, 'destroyRows'])->name('destroy-rows');
                Route::get('/{penerima_manfaat}/changes', [BnbaPenerimaManfaatController::class, 'changes'])->name('changes');
                Route::post('/{penerima_manfaat}/share-links', [BnbaPenerimaManfaatController::class, 'storeShareLink'])->name('share-links.store');
                Route::patch('/{penerima_manfaat}/share-links/{shareLink}', [BnbaPenerimaManfaatController::class, 'updateShareLink'])->name('share-links.update');
                Route::post('/{penerima_manfaat}/share-links/{shareLink}/regenerate', [BnbaPenerimaManfaatController::class, 'regenerateShareLink'])->name('share-links.regenerate');
                Route::delete('/{penerima_manfaat}/share-links/{shareLink}', [BnbaPenerimaManfaatController::class, 'destroyShareLink'])->name('share-links.destroy');
            });

            Route::get('/kategori-kpm', [KategoriKpmController::class, 'index'])->middleware('module:data_master,menu_kategori_kpm')->name('penerima-manfaat.kategori-kpm.index');
            Route::prefix('kategori-kpm')->name('penerima-manfaat.kategori-kpm.')->group(function () {
                Route::get('/template-excel', [KategoriKpmController::class, 'downloadTemplate'])->middleware('module:data_master,menu_kategori_kpm+export')->name('template-excel');
                Route::get('/export-excel', [KategoriKpmController::class, 'exportExcel'])->middleware('module:data_master,menu_kategori_kpm+export')->name('export-excel');
                Route::post('/import-excel', [KategoriKpmController::class, 'importExcel'])->middleware('module:data_master,menu_kategori_kpm+import')->name('import-excel');
                Route::post('/', [KategoriKpmController::class, 'store'])->middleware('module:data_master,menu_kategori_kpm+create')->name('store');
                Route::put('/{id}', [KategoriKpmController::class, 'update'])->middleware('module:data_master,menu_kategori_kpm+update')->name('update');
                Route::delete('/{id}', [KategoriKpmController::class, 'destroy'])->middleware('module:data_master,menu_kategori_kpm+delete')->name('destroy');
                Route::post('/reset', [KategoriKpmController::class, 'resetDefaults'])->middleware('module:data_master,menu_kategori_kpm+update')->name('reset');
            });
        });

        Route::prefix('penerima-manfaat')->name('penerima-manfaat.')->group(function () {
            Route::get('/template-excel', [KelompokPenerimaManfaatController::class, 'downloadTemplate'])->middleware('module:data_master,menu_daftar_kpm+export')->name('template-excel');
            Route::get('/export-excel', [KelompokPenerimaManfaatController::class, 'exportExcel'])->middleware('module:data_master,menu_daftar_kpm+export')->name('export-excel');
            Route::post('/import-excel', [KelompokPenerimaManfaatController::class, 'importExcel'])->middleware('module:data_master,menu_daftar_kpm+import')->name('import-excel');
            Route::patch('/{penerima_manfaat}/toggle-status', [KelompokPenerimaManfaatController::class, 'toggleStatus'])->middleware('module:data_master,menu_daftar_kpm+update')->name('toggle-status');
            Route::post('/{penerima_manfaat}/sync-bnba', [KelompokPenerimaManfaatController::class, 'syncFromBnba'])->middleware('module:data_master,menu_daftar_kpm+update')->name('sync-bnba');
            Route::post('/{penerima_manfaat}/upload-pks', [KelompokPenerimaManfaatController::class, 'uploadPks'])->middleware('module:data_master,menu_daftar_kpm+update')->name('upload-pks');
            Route::delete('/{penerima_manfaat}/pks', [KelompokPenerimaManfaatController::class, 'deletePks'])->middleware('module:data_master,menu_daftar_kpm+update')->name('delete-pks');
        });
        Route::get('/penerima-manfaat', [KelompokPenerimaManfaatController::class, 'index'])->middleware('module:data_master,menu_daftar_kpm')->name('penerima-manfaat.index');
        Route::get('/penerima-manfaat/create', [KelompokPenerimaManfaatController::class, 'create'])->middleware('module:data_master,menu_daftar_kpm+create')->name('penerima-manfaat.create');
        Route::post('/penerima-manfaat', [KelompokPenerimaManfaatController::class, 'store'])->middleware('module:data_master,menu_daftar_kpm+create')->name('penerima-manfaat.store');
        Route::get('/penerima-manfaat/{penerima_manfaat}/edit', [KelompokPenerimaManfaatController::class, 'edit'])->middleware('module:data_master,menu_daftar_kpm+update')->name('penerima-manfaat.edit');
        Route::match(['put', 'patch'], '/penerima-manfaat/{penerima_manfaat}', [KelompokPenerimaManfaatController::class, 'update'])->middleware('module:data_master,menu_daftar_kpm+update')->name('penerima-manfaat.update');
        Route::delete('/penerima-manfaat/{penerima_manfaat}', [KelompokPenerimaManfaatController::class, 'destroy'])->middleware('module:data_master,menu_daftar_kpm+delete')->name('penerima-manfaat.destroy');
    });

    // Redirect kompatibilitas URL lama Penerima Manfaat
    Route::redirect('/penerima-manfaat/daftar-kpm', '/data-master/penerima-manfaat/daftar-kpm');
    Route::redirect('/penerima-manfaat/daftar-pm', '/data-master/penerima-manfaat/daftar-kpm');
    Route::redirect('/penerima-manfaat/kategori-kpm', '/data-master/penerima-manfaat/kategori-kpm');
    Route::redirect('/penerima-manfaat/rekap-distribusi', '/laporan-penyaluran/rekap-distribusi');
    Route::redirect('/penerima-manfaat/pembayaran-insentif', '/laporan-penyaluran/pembayaran-insentif-pic-pm');
    Route::redirect('/penerima-manfaat', '/data-master/penerima-manfaat/daftar-kpm');

    // Laporan Penyaluran -> Rekap Distribusi & Pembayaran Insentif PIC PM (/laporan-penyaluran/...)
    Route::prefix('laporan-penyaluran')->name('penerima-manfaat.')->group(function () {
        Route::get('/rekap-distribusi', [KelompokPenerimaManfaatController::class, 'rekapDistribusi'])->middleware('module:laporan_pm,menu_rekap_distribusi')->name('rekap-distribusi');
        Route::post('/rekap-distribusi/simpan', [KelompokPenerimaManfaatController::class, 'simpanDistribusi'])->middleware('module:laporan_pm,menu_rekap_distribusi+update')->name('rekap-distribusi.simpan');
        Route::get('/pembayaran-insentif-pic-pm', [KelompokPenerimaManfaatController::class, 'pembayaranInsentif'])->middleware('module:laporan_pm,menu_pembayaran_insentif')->name('pembayaran-insentif');
        Route::post('/pembayaran-insentif/generate-csv', [KelompokPenerimaManfaatController::class, 'generateInsentifCsv'])->middleware('module:laporan_pm,menu_pembayaran_insentif+export')->name('pembayaran-insentif.generate-csv');
        Route::post('/pembayaran-insentif/download-relawan-harian', [KelompokPenerimaManfaatController::class, 'downloadInsentifRelawanHarian'])->middleware('module:laporan_pm,menu_pembayaran_insentif+export')->name('pembayaran-insentif.download-relawan-harian');
        Route::post('/pembayaran-insentif/ajukan-pembayaran', [KelompokPenerimaManfaatController::class, 'ajukanPembayaranInsentif'])->middleware('module:laporan_pm,menu_pembayaran_insentif+submit_payment')->name('pembayaran-insentif.ajukan-pembayaran');
    });
    Route::redirect('/laporan-pm/rekap-distribusi', '/laporan-penyaluran/rekap-distribusi');
    Route::redirect('/laporan-pm/pembayaran-insentif', '/laporan-penyaluran/pembayaran-insentif-pic-pm');

    // Work Order SPPG (Menu Khusus Buat WO & Manajemen WO)
    Route::prefix('work-order')->middleware('module:gizi')->name('work-order.')->group(function () {
        Route::get('/', [WorkOrderController::class, 'index'])->name('index');
        Route::get('/buat', [WorkOrderController::class, 'perencanaan'])->middleware('module:gizi,menu_rancang_otomatis')->name('buat');
        Route::get('/edit-manual', function (\Illuminate\Http\Request $request) {
            $id = $request->query('id') ?: ($request->query('uuid') ?: $request->query('edit_id'));
            return redirect()->route('gizi.rancang-menu-manual', array_filter(['id' => $id]));
        })->middleware('module:gizi,menu_rancang_manual')->name('edit-manual');
        Route::get('/edit-manual/{id}', function (\Illuminate\Http\Request $request, $id) {
            return redirect()->route('gizi.rancang-menu-manual', array_merge(['id' => $id], $request->query()));
        })->middleware('module:gizi,menu_rancang_manual');
        Route::get('/perencanaan', fn(\Illuminate\Http\Request $request) => redirect()->route('work-order.buat', $request->query()))->middleware('module:gizi,menu_rancang_otomatis')->name('perencanaan');
        Route::get('/daftar', [WorkOrderController::class, 'daftar'])->middleware('module:gizi,menu_daftar_menu')->name('daftar');
        Route::post('/', [WorkOrderController::class, 'store'])->name('store');
        Route::put('/{id}/manual', [WorkOrderController::class, 'updateManual'])->name('update-manual');
        Route::match(['post', 'patch'], '/bulk-status', [WorkOrderController::class, 'bulkUpdateStatus'])->middleware('module:gizi,update')->name('bulk-status');
        Route::match(['post', 'patch'], '/{id}/status', [WorkOrderController::class, 'updateStatus'])->middleware('module:gizi,update')->name('update-status');
        Route::post('/{id}/ajukan', [WorkOrderController::class, 'ajukanKeuangan'])->middleware('module:gizi,submit_finance')->name('ajukan');
        Route::post('/{id}/manual-dokumen', [WorkOrderController::class, 'uploadManualDokumen'])->middleware('module:gizi,manual_dokumen')->name('manual-dokumen.upload');
        Route::get('/{id}/manual-dokumen/{slot}/download', [WorkOrderController::class, 'downloadManualDokumen'])->middleware('module:gizi,menu_daftar_menu')->name('manual-dokumen.download');
        Route::delete('/{id}/manual-dokumen/{slot}', [WorkOrderController::class, 'deleteManualDokumen'])->middleware('module:gizi,manual_dokumen')->name('manual-dokumen.delete');
        Route::delete('/bulk-delete', [WorkOrderController::class, 'bulkDestroy'])->middleware('module:gizi,delete')->name('bulk-destroy');
        Route::delete('/{id}', [WorkOrderController::class, 'destroy'])->name('destroy');
    });

    // Gizi SPPG (dengan sub-menu terperinci: Database Pangan, Analisa PM, Rancang Menu, Daftar Menu, Kalender, Resep)
    Route::prefix('gizi')->middleware('module:gizi')->name('gizi.')->group(function () {
        Route::get('/', [GiziController::class, 'index'])->name('index');
        Route::get('/database-pangan', [GiziController::class, 'databasePangan'])->middleware('module:gizi,menu_database_pangan')->name('database-pangan');
        Route::get('/tkpi', [GiziController::class, 'databasePangan'])->middleware('module:gizi,menu_database_pangan')->name('tkpi');
        Route::get('/analisa-pm', [GiziController::class, 'analisaPm'])->middleware('module:gizi,menu_analisa_pm')->name('analisa-pm');
        Route::get('/daftar-menu', [GiziController::class, 'daftarMenu'])->middleware('module:gizi,menu_daftar_menu')->name('daftar-menu');
        Route::get('/rancang-menu/otomatis', [GiziController::class, 'rancangMenuOtomatis'])->middleware('module:gizi,menu_rancang_otomatis')->name('rancang-menu-otomatis');
        Route::get('/rancang-menu/manual', [GiziController::class, 'rancangMenuManual'])->middleware('module:gizi,menu_rancang_manual')->name('rancang-menu-manual');
        Route::get('/rancang-menu', fn(\Illuminate\Http\Request $request) => redirect()->route('gizi.rancang-menu-otomatis', $request->query()))->middleware('module:gizi,menu_rancang_otomatis')->name('rancang-menu');
        Route::get('/rancang-menu-otomatis', fn(\Illuminate\Http\Request $request) => redirect()->route('gizi.rancang-menu-otomatis', $request->query()))->middleware('module:gizi,menu_rancang_otomatis');
        Route::get('/rancang-menu-manual', fn(\Illuminate\Http\Request $request) => redirect()->route('gizi.rancang-menu-manual', $request->query()))->middleware('module:gizi,menu_rancang_manual');
        Route::get('/buat-menu', fn(\Illuminate\Http\Request $request) => redirect()->route('gizi.rancang-menu-otomatis', $request->query()))->middleware('module:gizi,menu_rancang_otomatis')->name('buat-menu');
        Route::get('/kalender-menu', [GiziController::class, 'kalenderMenu'])->middleware('module:gizi,menu_kalender_menu')->name('kalender-menu');
        Route::get('/resep-makanan', [GiziController::class, 'resep'])->middleware('module:gizi,menu_resep')->name('resep-makanan');
        Route::get('/resep', [GiziController::class, 'resep'])->middleware('module:gizi,menu_resep')->name('resep');

        // Resep API Actions
        Route::get('/api/resep', [GiziController::class, 'getResepList'])->middleware('module:gizi,menu_resep')->name('api.resep.index');
        Route::post('/api/resep', [GiziController::class, 'storeResep'])->middleware('module:gizi,menu_resep+create')->name('api.resep.store');
        Route::put('/api/resep/{id}', [GiziController::class, 'updateResep'])->middleware('module:gizi,menu_resep+update')->name('api.resep.update');
        Route::delete('/api/resep/{id}', [GiziController::class, 'destroyResep'])->middleware('module:gizi,menu_resep+delete')->name('api.resep.destroy');

        // Work Order Actions
        Route::post('/work-order', [GiziController::class, 'storeWorkOrder'])->middleware('module:gizi,create')->name('work-order.store');
        Route::post('/work-order/{id}/duplicate', [GiziController::class, 'duplicateWorkOrder'])->middleware('module:gizi,create')->name('work-order.duplicate');
        Route::put('/work-order/{id}', [GiziController::class, 'updateWorkOrder'])->middleware('module:gizi,update')->name('work-order.update');
        Route::delete('/work-order/{id}', [GiziController::class, 'destroyWorkOrder'])->middleware('module:gizi,delete')->name('work-order.destroy');

        // FatSecret API Proxy & Search
        Route::get('/api/fatsecret/search', [GiziController::class, 'searchFatSecret'])->middleware('module:gizi,menu_database_pangan')->name('fatsecret.search');
        Route::get('/api/fatsecret/food/{id}', [GiziController::class, 'getFatSecretFood'])->middleware('module:gizi,menu_database_pangan')->name('fatsecret.food');

        // NutriSurvey Dynamic Database API
        Route::get('/api/nutrisurvey/data', [GiziController::class, 'getNutrisurveyData'])->middleware('module:gizi,menu_database_pangan')->name('nutrisurvey.data');
    });

    // Kas & Bank SPPG (/data-master/kas-bank)
    Route::prefix('data-master/kas-bank')->middleware('module:data_master,menu_kas_bank')->name('kas-bank.')->group(function () {
        Route::get('/', [KasBankController::class, 'index'])->name('index');
        Route::get('/template-excel', [KasBankController::class, 'downloadTemplate'])->middleware('module:data_master,menu_kas_bank+export')->name('template-excel');
        Route::get('/export-excel', [KasBankController::class, 'exportExcel'])->middleware('module:data_master,menu_kas_bank+export')->name('export-excel');
        Route::post('/import-excel', [KasBankController::class, 'importExcel'])->middleware('module:data_master,menu_kas_bank+import')->name('import-excel');
        Route::get('/rekening-bank', [KasBankController::class, 'rekeningBank'])->name('rekening-bank');
        Route::post('/rekening-bank', [KasBankController::class, 'storeRekening'])->middleware('module:data_master,menu_kas_bank+create')->name('rekening-bank.store');
        Route::put('/rekening-bank/{id}', [KasBankController::class, 'updateRekening'])->middleware('module:data_master,menu_kas_bank+update')->name('rekening-bank.update');
        Route::delete('/rekening-bank/{id}', [KasBankController::class, 'destroyRekening'])->middleware('module:data_master,menu_kas_bank+delete')->name('rekening-bank.destroy');
        Route::patch('/rekening-bank/{id}/set-utama', [KasBankController::class, 'setUtama'])->middleware('module:data_master,menu_kas_bank+update')->name('rekening-bank.set-utama');

        Route::get('/saldo-awal', [KasBankController::class, 'saldoAwal'])->name('saldo-awal');
        Route::post('/saldo-awal', [KeuanganController::class, 'storeSaldoAwal'])->middleware('module:data_master,menu_kas_bank+create')->name('saldo-awal.store');
        Route::put('/saldo-awal', [KeuanganController::class, 'updateSaldoAwal'])->middleware('module:data_master,menu_kas_bank+update')->name('saldo-awal.update');
        Route::delete('/saldo-awal', [KeuanganController::class, 'destroySaldoAwal'])->middleware('module:data_master,menu_kas_bank+delete')->name('saldo-awal.destroy');
    });
    Route::redirect('/kas-bank', '/data-master/kas-bank');

    // Keuangan SPPG (Sub-menu terperinci: Persetujuan Transaksi, Penyesuaian Kas, Perencanaan, Pencatatan Transaksi)
    Route::prefix('keuangan')->middleware('module:keuangan')->name('keuangan.')->group(function () {
        Route::get('/', [KeuanganController::class, 'index'])->name('index');
        Route::get('/persetujuan-transaksi', [KeuanganController::class, 'persetujuan'])->middleware('module:keuangan,menu_persetujuan')->name('persetujuan-transaksi');
        Route::get('/persetujuan', fn () => redirect()->route('keuangan.persetujuan-transaksi'))->middleware('module:keuangan,menu_persetujuan')->name('persetujuan');
        Route::get('/perencanaan', fn () => redirect()->route('proposal.index', ['tab' => 'rab']))->name('perencanaan');
        Route::get('/rab', fn () => redirect()->route('proposal.index', ['tab' => 'rab']))->name('rab');
        Route::post('/rab', [KeuanganController::class, 'storeRab'])->name('rab.store');
        Route::delete('/rab/{id}', [KeuanganController::class, 'destroyRab'])->name('rab.destroy');
        Route::get('/penyesuaian-kas', [KeuanganController::class, 'penyesuaian'])->middleware('module:keuangan,menu_penyesuaian')->name('penyesuaian-kas');
        Route::get('/penyesuaian', fn () => redirect()->route('keuangan.penyesuaian-kas'))->middleware('module:keuangan,menu_penyesuaian')->name('penyesuaian');
        Route::post('/saldo-awal', [KeuanganController::class, 'storeSaldoAwal'])->middleware('module:keuangan,menu_penyesuaian+create')->name('saldo-awal.store');
        Route::put('/saldo-awal', [KeuanganController::class, 'updateSaldoAwal'])->middleware('module:keuangan,menu_penyesuaian+update')->name('saldo-awal.update');
        Route::delete('/saldo-awal', [KeuanganController::class, 'destroySaldoAwal'])->middleware('module:keuangan,menu_penyesuaian+delete')->name('saldo-awal.destroy');
        Route::post('/penyesuaian', [KeuanganController::class, 'storePenyesuaian'])->middleware('module:keuangan,menu_penyesuaian+create')->name('penyesuaian.store');
        Route::put('/penyesuaian/{id}', [KeuanganController::class, 'updatePenyesuaian'])->middleware('module:keuangan,menu_penyesuaian+update')->name('penyesuaian.update');
        Route::delete('/penyesuaian/{id}', [KeuanganController::class, 'destroyPenyesuaian'])->middleware('module:keuangan,menu_penyesuaian+delete')->name('penyesuaian.destroy');
        Route::get('/verifikasi', [KeuanganController::class, 'verifikasiPoIndex'])->middleware('module:keuangan,menu_persetujuan')->name('verifikasi');
        Route::get('/verifikasi-po', [KeuanganController::class, 'verifikasiPoIndex'])->middleware('module:keuangan,menu_persetujuan')->name('verifikasi-po');
        Route::get('/pencatatan-transaksi', [KeuanganController::class, 'transaksi'])->middleware('module:keuangan,menu_transaksi')->name('pencatatan-transaksi');
        Route::get('/transaksi', fn () => redirect()->route('keuangan.pencatatan-transaksi'))->middleware('module:keuangan,menu_transaksi')->name('transaksi');
        Route::post('/transaksi', [KeuanganController::class, 'storeTransaksi'])->middleware('module:keuangan,menu_transaksi+create')->name('transaksi.store');
        Route::post('/transaksi/batch', [KeuanganController::class, 'storeTransaksiBatch'])->middleware('module:keuangan,menu_transaksi+create')->name('transaksi.store-batch');
        Route::post('/transaksi/bulk-destroy', [KeuanganController::class, 'bulkDestroyTransaksi'])->middleware('module:keuangan,menu_transaksi+delete')->name('transaksi.bulk-destroy');
        Route::put('/transaksi/{id}', [KeuanganController::class, 'updateTransaksi'])->middleware('module:keuangan,menu_transaksi+update')->name('transaksi.update');
        Route::post('/transaksi/{id}/upload-bukti', [KeuanganController::class, 'uploadBuktiTransaksi'])->middleware('module:keuangan,menu_transaksi+update')->name('transaksi.upload-bukti');
        Route::patch('/transaksi/{id}/status', [KeuanganController::class, 'updateStatusTransaksi'])->middleware('module:keuangan,approve')->name('transaksi.update-status');
        Route::delete('/transaksi/{id}', [KeuanganController::class, 'destroyTransaksi'])->middleware('module:keuangan,menu_transaksi+delete')->name('transaksi.destroy');

        // Buku Bantu Transaksi Sub-menus
        Route::prefix('buku-bantu')->middleware('module:keuangan,menu_transaksi')->name('buku-bantu.')->group(function () {
            Route::get('/bahan-baku', [KeuanganController::class, 'bukuBantuBahanBaku'])->name('bahan-baku');
            Route::get('/operasional', [KeuanganController::class, 'bukuBantuOperasional'])->name('operasional');
            Route::get('/gaji-pengawas-gizi', [KeuanganController::class, 'bukuBantuGajiPengawasGizi'])->name('gaji-pengawas-gizi');
            Route::get('/gaji-pengawas-keuangan', [KeuanganController::class, 'bukuBantuGajiPengawasKeuangan'])->name('gaji-pengawas-keuangan');
            Route::get('/insentif-fasilitas', [KeuanganController::class, 'bukuBantuInsentifFasilitas'])->name('insentif-fasilitas');
            Route::get('/dana-bantuan-pemerintah', [KeuanganController::class, 'bukuBantuDanaBantuanPemerintah'])->name('dana-bantuan-pemerintah');
            Route::get('/petty-cash', [KeuanganController::class, 'bukuBantuPettyCash'])->name('petty-cash');
            Route::get('/neraca-besar', [KeuanganController::class, 'bukuBantuNeracaBesar'])->name('neraca-besar');
        });
        Route::get('/anggaran', [KeuanganController::class, 'anggaran'])->middleware('module:keuangan,menu_persetujuan')->name('anggaran');
        Route::get('/daftar-po', [KeuanganController::class, 'daftarPo'])->middleware('module:keuangan,menu_rab')->name('daftar-po');
        Route::get('/daftar_po', [KeuanganController::class, 'daftarPo'])->middleware('module:keuangan,menu_rab')->name('daftar_po');
        Route::get('/bku', [KeuanganController::class, 'bku'])->middleware('module:keuangan,menu_rab')->name('bku');
        Route::get('/bp-bank', [KeuanganController::class, 'bpBank'])->middleware('module:keuangan,menu_transaksi')->name('bp-bank');
        Route::get('/bp-petty-cash', [KeuanganController::class, 'bpPettyCash'])->middleware('module:keuangan,menu_transaksi')->name('bp-petty-cash');
        
        // Pembelanjaan Sub-menus
        Route::get('/bp-bahan-baku', [KeuanganController::class, 'bpBahanBaku'])->middleware('module:keuangan,menu_pembelanjaan_bahan_baku')->name('bp-bahan-baku');
        Route::get('/pembelanjaan/bahan-baku', [KeuanganController::class, 'bpBahanBaku'])->middleware('module:keuangan,menu_pembelanjaan_bahan_baku')->name('pembelanjaan.bahan-baku');
        Route::get('/bp-operasional', [KeuanganController::class, 'bpOperasional'])->middleware('module:keuangan,menu_pembelanjaan_operasional')->name('bp-operasional');
        Route::get('/pembelanjaan/operasional', [KeuanganController::class, 'bpOperasional'])->middleware('module:keuangan,menu_pembelanjaan_operasional')->name('pembelanjaan.operasional');
        Route::get('/bp-fasilitas', [KeuanganController::class, 'bpFasilitas'])->middleware('module:keuangan,menu_pembelanjaan_fasilitas')->name('bp-fasilitas');
        Route::get('/pembelanjaan/insentif-fasilitas', [KeuanganController::class, 'bpFasilitas'])->middleware('module:keuangan,menu_pembelanjaan_fasilitas')->name('pembelanjaan.insentif-fasilitas');

        Route::get('/lpa', [KeuanganController::class, 'lpa'])->middleware('module:keuangan,menu_rab')->name('lpa');
        Route::get('/sptj', [KeuanganController::class, 'sptj'])->middleware('module:keuangan,menu_rab')->name('sptj');
        Route::get('/bapsd', [KeuanganController::class, 'bapsd'])->middleware('module:keuangan,menu_rab')->name('bapsd');
        Route::get('/stok', [KeuanganController::class, 'stok'])->middleware('module:keuangan,menu_pembelanjaan_bahan_baku')->name('stok');
        Route::get('/laporan-harian', [KeuanganController::class, 'laporanHarian'])->middleware('module:keuangan,menu_transaksi')->name('laporan-harian');
        Route::get('/laporan-periodik', [KeuanganController::class, 'laporanPeriodik'])->middleware('module:keuangan,menu_transaksi')->name('laporan-periodik');
        Route::get('/survei-harga-pasar', [KeuanganController::class, 'surveiHarga'])->middleware('module:keuangan,menu_rab')->name('survei-harga-pasar');
        Route::get('/survei-harga', [KeuanganController::class, 'surveiHarga'])->middleware('module:keuangan,menu_rab')->name('survei-harga');
        Route::post('/survei-harga-pasar', [KeuanganController::class, 'storeSurveiHarga'])->middleware('module:keuangan,menu_rab+create')->name('survei-harga-pasar.store');
        Route::put('/survei-harga-pasar/{id}', [KeuanganController::class, 'updateSurveiHarga'])->middleware('module:keuangan,menu_rab+update')->name('survei-harga-pasar.update');
        Route::delete('/survei-harga-pasar/{id}', [KeuanganController::class, 'destroySurveiHarga'])->middleware('module:keuangan,menu_rab+delete')->name('survei-harga-pasar.destroy');
        Route::post('/survei-harga', [KeuanganController::class, 'storeSurveiHarga'])->middleware('module:keuangan,menu_rab+create')->name('survei-harga.store');
        Route::put('/survei-harga/{id}', [KeuanganController::class, 'updateSurveiHarga'])->middleware('module:keuangan,menu_rab+update')->name('survei-harga.update');
        Route::delete('/survei-harga/{id}', [KeuanganController::class, 'destroySurveiHarga'])->middleware('module:keuangan,menu_rab+delete')->name('survei-harga.destroy');

        // PO Actions
        Route::post('/po', [KeuanganController::class, 'storePo'])->middleware('module:keuangan,create')->name('po.store');
        Route::delete('/po/{id}', [KeuanganController::class, 'destroyPo'])->middleware('module:keuangan,delete')->name('po.destroy');
        Route::post('/po/{id}/verifikasi', [KeuanganController::class, 'verifikasiPo'])->middleware('module:keuangan,approve')->name('po.verifikasi');
        Route::put('/po/{id}/supplier', [KeuanganController::class, 'updatePoSupplier'])->middleware('module:keuangan,update')->name('po.update-supplier');
        Route::post('/po/{id}/supplier', [KeuanganController::class, 'updatePoSupplier'])->middleware('module:keuangan,update')->name('po.update-supplier-post');
    });

    // Supplier Rekanan SPPG (/data-master/supplier)
    Route::middleware('module:data_master,menu_supplier')->prefix('data-master')->group(function () {
        Route::get('/supplier/template-excel', [SupplierController::class, 'downloadTemplate'])->middleware('module:data_master,menu_supplier+export')->name('supplier.template-excel');
        Route::get('/supplier/export-excel', [SupplierController::class, 'exportExcel'])->middleware('module:data_master,menu_supplier+export')->name('supplier.export-excel');
        Route::post('/supplier/import-excel', [SupplierController::class, 'importExcel'])->middleware('module:data_master,menu_supplier+import')->name('supplier.import-excel');
        Route::patch('/supplier/{id}/toggle-status', [SupplierController::class, 'toggleStatus'])->middleware('module:data_master,menu_supplier+update')->name('supplier.toggle-status');
        Route::post('/supplier/{supplier}/upload-pks', [SupplierController::class, 'uploadPks'])->middleware('module:data_master,menu_supplier+update')->name('supplier.upload-pks');
        Route::delete('/supplier/{supplier}/pks', [SupplierController::class, 'deletePks'])->middleware('module:data_master,menu_supplier+update')->name('supplier.delete-pks');
        Route::get('/supplier', [SupplierController::class, 'index'])->name('supplier.index');
        Route::post('/supplier', [SupplierController::class, 'store'])->middleware('module:data_master,menu_supplier+create')->name('supplier.store');
        Route::match(['put', 'patch'], '/supplier/{supplier}', [SupplierController::class, 'update'])->middleware('module:data_master,menu_supplier+update')->name('supplier.update');
        Route::delete('/supplier/{supplier}', [SupplierController::class, 'destroy'])->middleware('module:data_master,menu_supplier+delete')->name('supplier.destroy');
    });
    Route::redirect('/supplier', '/data-master/supplier');

    // Petugas SPPG (/data-master/petugas)
    Route::middleware('module:data_master,menu_petugas')->prefix('data-master')->group(function () {
        Route::get('/petugas/template-excel', [PetugasController::class, 'downloadTemplate'])->middleware('module:data_master,menu_petugas+export')->name('petugas.template-excel');
        Route::get('/petugas/export-excel', [PetugasController::class, 'exportExcel'])->middleware('module:data_master,menu_petugas+export')->name('petugas.export-excel');
        Route::post('/petugas/import-excel', [PetugasController::class, 'importExcel'])->middleware('module:data_master,menu_petugas+import')->name('petugas.import-excel');
        Route::post('/petugas/{petuga}/create-account', [PetugasController::class, 'createAccount'])
            ->middleware('module:data_master,menu_petugas+create_account')
            ->whereNumber('petuga')
            ->name('petugas.create-account');
        Route::post('/petugas/{petuga}/resend-account-setup', [PetugasController::class, 'resendAccountSetup'])
            ->middleware('module:data_master,menu_petugas+create_account')
            ->whereNumber('petuga')
            ->name('petugas.resend-account-setup');
        Route::get('/petugas', [PetugasController::class, 'index'])->name('petugas.index');
        Route::post('/petugas', [PetugasController::class, 'store'])->middleware('module:data_master,menu_petugas+create')->name('petugas.store');
        Route::match(['put', 'patch'], '/petugas/{petuga}', [PetugasController::class, 'update'])->middleware('module:data_master,menu_petugas+update')->whereNumber('petuga')->name('petugas.update');
        Route::delete('/petugas/{petuga}', [PetugasController::class, 'destroy'])->middleware('module:data_master,menu_petugas+delete')->whereNumber('petuga')->name('petugas.destroy');
    });

    // Laporan Petugas (/laporan-petugas/...)
    Route::prefix('laporan-petugas')->group(function () {
        Route::get('/rekap-kehadiran', [PetugasController::class, 'rekapKehadiran'])->middleware('module:laporan_petugas,menu_rekap_kehadiran')->name('petugas.rekap-kehadiran');
        Route::post('/rekap-kehadiran/simpan', [PetugasController::class, 'simpanPresensi'])->middleware('module:laporan_petugas,menu_rekap_kehadiran+update')->name('petugas.rekap-kehadiran.simpan');
        Route::post('/rekap-kehadiran/update-gaji-harian', [PetugasController::class, 'updateGajiHarianPresensi'])->middleware('module:laporan_petugas,menu_rekap_kehadiran+update')->name('petugas.rekap-kehadiran.update-gaji-harian');
        Route::get('/kehadiran', [PetugasController::class, 'rekapKehadiran'])->middleware('module:laporan_petugas,menu_rekap_kehadiran')->name('petugas.kehadiran');
        Route::get('/rekap-bonus', [PetugasController::class, 'rekapBonus'])->middleware('module:laporan_petugas,menu_rekap_bonus')->name('petugas.rekap-bonus');
        Route::get('/pembayaran-gaji', [PetugasController::class, 'pembayaranGaji'])->middleware('module:laporan_petugas,menu_pembayaran_gaji')->name('petugas.pembayaran-gaji');
        Route::redirect('/pembayaran-gaji-pengawas-gizi', '/laporan-petugas/pembayaran-gaji');
        Route::redirect('/pembayaran-gaji-pengawas-keuangan', '/laporan-petugas/pembayaran-gaji');
        Route::redirect('/pembayaran-gaji-relawan', '/laporan-petugas/pembayaran-gaji');
        Route::post('/pembayaran-gaji/generate-bni-csv', [PetugasController::class, 'generateBniDirectCsv'])->middleware('module:laporan_petugas,menu_pembayaran_gaji+export')->name('petugas.pembayaran-gaji.generate-csv');
        Route::post('/pembayaran-gaji/download-xls', [PetugasController::class, 'downloadBniDirectXls'])->middleware('module:laporan_petugas,menu_pembayaran_gaji+export')->name('petugas.pembayaran-gaji.download-xls');
        Route::post('/pembayaran-gaji/download-relawan-harian', [PetugasController::class, 'downloadDaftarRelawanHarian'])->middleware('module:laporan_petugas,menu_pembayaran_gaji+export')->name('petugas.pembayaran-gaji.download-relawan-harian');
        Route::post('/pembayaran-gaji/ajukan-pembayaran', [PetugasController::class, 'ajukanPembayaranGaji'])->middleware('module:laporan_petugas,menu_pembayaran_gaji+submit_payment')->name('petugas.pembayaran-gaji.ajukan-pembayaran');
    });

    // Redirect kompatibilitas URL lama Petugas
    Route::redirect('/petugas/rekap-kehadiran', '/laporan-petugas/rekap-kehadiran');
    Route::redirect('/petugas/kehadiran', '/laporan-petugas/rekap-kehadiran');
    Route::redirect('/petugas/rekap-bonus', '/laporan-petugas/rekap-bonus');
    Route::redirect('/petugas/pembayaran-gaji', '/laporan-petugas/pembayaran-gaji');
    Route::redirect('/petugas', '/data-master/petugas');

    // Label Kemasan SPPG (/label-kemasan)
    Route::prefix('label-kemasan')->middleware('module:label')->name('label.')->group(function () {
        Route::get('/', [LabelController::class, 'index'])->name('index');
        Route::get('/buat', [LabelController::class, 'buat'])->middleware('module:label,menu_buat')->name('buat');
        Route::get('/daftar', [LabelController::class, 'daftar'])->middleware('module:label,menu_daftar')->name('daftar');
    });
    Route::redirect('/label', '/label-kemasan');

    // Menu Laporan Residu (/laporan-residu)
    Route::prefix('laporan-residu')->middleware('module:residu')->name('residu.')->group(function () {
        Route::get('/', [ResiduController::class, 'index'])->name('index');
        Route::post('/', [ResiduController::class, 'store'])->name('store');
        Route::post('/ai-parse', [ResiduController::class, 'aiParse'])->middleware(['throttle:15,1', 'module:residu,ai_parse'])->name('ai-parse');
        Route::post('/bulk-store', [ResiduController::class, 'bulkStore'])->name('bulk-store');
        Route::post('/bulk-destroy', [ResiduController::class, 'bulkDestroy'])->middleware('module:residu,delete')->name('bulk-destroy');
        Route::put('/{id}', [ResiduController::class, 'update'])->name('update');
        Route::delete('/{id}', [ResiduController::class, 'destroy'])->name('destroy');
    });
    Route::redirect('/residu', '/laporan-residu');

    // Menu Penerimaan (Pencatatan Penerimaan Bahan Baku & Barang Operasional)
    Route::prefix('penerimaan')->middleware('module:penerimaan')->name('penerimaan.')->group(function () {
        Route::get('/', [PenerimaanController::class, 'index'])->name('index');
        Route::get('/export-tanggal', [PenerimaanController::class, 'byDate'])->middleware('module:penerimaan,export')->name('by-date');
        Route::post('/regenerate-token', [PenerimaanController::class, 'regenerateToken'])->middleware('module:penerimaan,manage_token')->name('regenerate-token');
        Route::post('/', [PenerimaanController::class, 'store'])->name('store');
        Route::put('/{id}', [PenerimaanController::class, 'update'])->name('update');
        Route::delete('/{id}', [PenerimaanController::class, 'destroy'])->name('destroy');
        Route::post('/{penerimaan}/foto', [PenerimaanController::class, 'uploadFoto'])->middleware('module:penerimaan,update')->name('foto.upload');
        Route::post('/foto/{uuid}/replace-compressed', [PenerimaanController::class, 'replaceCompressedFoto'])->middleware('module:penerimaan,update')->name('foto.replace-compressed');
        Route::delete('/foto/item/{penerimaan}', [PenerimaanController::class, 'destroyAllFoto'])->middleware('module:penerimaan,delete')->name('foto.destroy-all');
        Route::delete('/foto/{uuid}', [PenerimaanController::class, 'destroyFoto'])->middleware('module:penerimaan,delete')->name('foto.destroy');
    });

    // Menu Keamanan (Laporan Mutasi & Patroli Keamanan)
    Route::prefix('keamanan')->middleware('module:keamanan')->name('keamanan.')->group(function () {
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
        Route::post('/regenerate-token', [KeamananController::class, 'regenerateToken'])->middleware('module:keamanan,manage_token')->name('regenerate-token');
        Route::post('/regenerate-monitoring-token', [KeamananController::class, 'regenerateMonitoringToken'])->middleware('module:keamanan,manage_token')->name('regenerate-monitoring-token');
        Route::get('/reverse-geocode', [KeamananController::class, 'reverseGeocodeAuth'])->name('reverse-geocode');
        Route::get('/export-data', [KeamananController::class, 'exportData'])->middleware('module:keamanan,export')->name('export-data');
        Route::delete('/{id}', [KeamananController::class, 'destroy'])->name('destroy');
    });

    // Menu Surat & Disposisi SPPG (/surat)
    Route::prefix('surat')->middleware('module:persuratan')->name('persuratan.')->group(function () {
        Route::get('/', [PersuratanController::class, 'index'])->name('index');
        Route::get('/next-number', [PersuratanController::class, 'nextNumber'])->name('next-number');
        Route::get('/file/{uuid}', [PersuratanController::class, 'streamFile'])->name('file.stream');
        Route::post('/', [PersuratanController::class, 'store'])->name('store');
        Route::put('/{id}', [PersuratanController::class, 'update'])->name('update');
        Route::delete('/{id}', [PersuratanController::class, 'destroy'])->name('destroy');
        Route::patch('/{id}/status', [PersuratanController::class, 'quickStatus'])->name('status');
        Route::post('/{id}/disposisi', [PersuratanController::class, 'storeDisposisi'])->middleware('module:persuratan,disposisi')->name('disposisi.store');
        Route::patch('/disposisi/{disposisiId}', [PersuratanController::class, 'updateDisposisi'])->middleware('module:persuratan,disposisi')->name('disposisi.update');
        Route::delete('/disposisi/{disposisiId}', [PersuratanController::class, 'destroyDisposisi'])->middleware('module:persuratan,disposisi')->name('disposisi.destroy');
        Route::post('/klasifikasi', [PersuratanController::class, 'storeKlasifikasi'])->middleware('module:persuratan,klasifikasi')->name('klasifikasi.store');
        Route::put('/klasifikasi/{id}', [PersuratanController::class, 'updateKlasifikasi'])->middleware('module:persuratan,klasifikasi')->name('klasifikasi.update');
        Route::delete('/klasifikasi/{id}', [PersuratanController::class, 'destroyKlasifikasi'])->middleware('module:persuratan,klasifikasi')->name('klasifikasi.destroy');
    });
    Route::redirect('/persuratan', '/surat');

    // Menu Laporan Umum SPPG (/laporan-umum/harian & /laporan-umum/mingguan)
    Route::prefix('laporan-umum')->middleware('module:laporan')->name('laporan.')->group(function () {
        Route::get('/', [LaporanController::class, 'index'])->name('index');
        Route::get('/harian', [LaporanController::class, 'harianLintasSektor'])->middleware('module:laporan,menu_harian')->name('laporan-harian');
        Route::get('/harian-lintas-sektor', [LaporanController::class, 'harianLintasSektor'])->middleware('module:laporan,menu_harian')->name('harian-lintas-sektor');
        Route::get('/harian-tab', [LaporanController::class, 'harianLintasSektor'])->middleware('module:laporan,menu_harian')->name('harian');
        Route::post('/harian/desain-menu/{workOrder}', [LaporanController::class, 'saveDesainMenu'])->middleware('module:laporan,menu_harian+create')->name('harian.desain-menu.save');
        Route::get('/mingguan', [LaporanController::class, 'laporanMingguan'])->middleware('module:laporan,menu_mingguan')->name('laporan-mingguan');
        Route::get('/mingguan-tab', [LaporanController::class, 'laporanMingguan'])->middleware('module:laporan,menu_mingguan')->name('mingguan');
        Route::post('/laporan-mingguan/dokumentasi/{workOrder}', [LaporanController::class, 'uploadDokumentasi'])->middleware('module:laporan,menu_mingguan+create')->name('mingguan.dokumentasi.upload');
        Route::post('/laporan-mingguan/dokumentasi/{uuid}/replace-compressed', [LaporanController::class, 'replaceCompressedDokumentasi'])->middleware('module:laporan,menu_mingguan+create')->name('mingguan.dokumentasi.replace-compressed');
        Route::delete('/laporan-mingguan/dokumentasi/work-order/{workOrder}', [LaporanController::class, 'destroyAllDokumentasi'])->middleware('module:laporan,menu_mingguan+delete')->name('mingguan.dokumentasi.destroy-all');
        Route::delete('/laporan-mingguan/dokumentasi/{uuid}', [LaporanController::class, 'destroyDokumentasi'])->middleware('module:laporan,menu_mingguan+delete')->name('mingguan.dokumentasi.destroy');
    });
    Route::redirect('/laporan/laporan-harian', '/laporan-umum/harian');
    Route::redirect('/laporan/harian', '/laporan-umum/harian');
    Route::redirect('/laporan/laporan-mingguan', '/laporan-umum/mingguan');
    Route::redirect('/laporan/mingguan', '/laporan-umum/mingguan');
    Route::redirect('/laporan', '/laporan-umum/harian');

    // Data Master -> Proposal SPPG (/data-master/proposal) & redirect rute lama
    Route::middleware('module:data_master,menu_proposal')->prefix('data-master')->group(function () {
        Route::get('/proposal', [ProposalController::class, 'index'])->name('proposal.index');
        Route::post('/proposal', [ProposalController::class, 'store'])->middleware('module:data_master,create')->name('proposal.store');
        Route::patch('/proposal/tahunan-mode', [ProposalController::class, 'updateTahunanMode'])->name('proposal.tahunan-mode');
        Route::delete('/proposal', [ProposalController::class, 'destroy'])->name('proposal.destroy');
        Route::post('/proposal/rab', [KeuanganController::class, 'storeRab'])->middleware('module:data_master,create')->name('proposal.rab.store');
        Route::delete('/proposal/rab/{id}', [KeuanganController::class, 'destroyRab'])->middleware('module:data_master,delete')->name('proposal.rab.destroy');
    });
    Route::redirect('/proposal', '/data-master/proposal');
    Route::redirect('/laporan/proposal', '/data-master/proposal');
    Route::redirect('/laporan/proposal/bulanan', '/data-master/proposal');
    Route::redirect('/laporan/proposal/tahunan', '/data-master/proposal?tab=rab');

    // Laporan Gizi (/laporan-gizi/...)
    Route::prefix('laporan-gizi')->middleware('module:laporan_gizi')->name('laporan-gizi.')->group(function () {
        Route::get('/checklist-pemeriksaan-bahan-pangan', [LaporanGiziController::class, 'pemeriksaanBahanPangan'])->middleware('module:laporan_gizi,menu_pemeriksaan_bahan')->name('pemeriksaan-bahan-pangan');
        Route::get('/checklist-sample-makanan', [LaporanGiziController::class, 'sampleMakanan'])->middleware('module:laporan_gizi,menu_sample_makanan')->name('sample-makanan');
        Route::get('/checklist-uji-organoleptik', [LaporanGiziController::class, 'ujiOrganoleptik'])->middleware('module:laporan_gizi,menu_uji_organoleptik')->name('uji-organoleptik');
        Route::get('/rekapitulasi-perhitungan-porsi', [LaporanPenggunaanDanaController::class, 'rekapitulasiPorsi'])->middleware('module:laporan_gizi,menu_rekap_porsi')->name('rekapitulasi-porsi');
        Route::get('/bast-distribusi', [LaporanGiziController::class, 'bastDistribusi'])->middleware('module:laporan_gizi,menu_bast_distribusi')->name('bast-distribusi');
    });

    // Laporan Keuangan (/laporan-keuangan/...)
    Route::prefix('laporan-keuangan')->middleware('module:laporan_penggunaan_dana')->name('laporan-keuangan.')->group(function () {
        Route::get('/laporan-harian', [LaporanPenggunaanDanaController::class, 'harian'])->middleware('module:laporan_penggunaan_dana,menu_harian')->name('harian');
        Route::get('/laporan-2-mingguan', [LaporanPenggunaanDanaController::class, 'duaMingguan'])->middleware('module:laporan_penggunaan_dana,menu_2_mingguan')->name('2-mingguan');
        Route::get('/laporan-bulanan', [LaporanPenggunaanDanaController::class, 'bulanan'])->middleware('module:laporan_penggunaan_dana,menu_bulanan')->name('bulanan');
    });

    // Laporan Penggunaan Dana BGN TA 2026 (Lampiran IX.a, IX.b, IX.c, X.a) - alias/data endpoint
    Route::prefix('laporan-penggunaan-dana')->middleware('module:laporan_penggunaan_dana')->name('laporan-penggunaan-dana.')->group(function () {
        Route::get('/', fn () => redirect()->route('laporan-keuangan.harian'))->name('index');
        Route::get('/data', [LaporanPenggunaanDanaController::class, 'data'])->name('data');
    });

    // Periode Operasional SPPG (/data-master/periode)
    Route::middleware('module:data_master,menu_periode')->prefix('data-master')->group(function () {
        Route::get('periode/template-excel', [PeriodeController::class, 'downloadTemplate'])->middleware('module:data_master,menu_periode+export')->name('periode.template-excel');
        Route::get('periode/export-excel', [PeriodeController::class, 'exportExcel'])->middleware('module:data_master,menu_periode+export')->name('periode.export-excel');
        Route::post('periode/import-excel', [PeriodeController::class, 'importExcel'])->middleware('module:data_master,menu_periode+import')->name('periode.import-excel');
        Route::post('periode/penyesuaian', [PeriodeController::class, 'penyesuaian'])->middleware('module:data_master,menu_periode+update')->name('periode.penyesuaian');
        Route::patch('periode/{periode}/toggle-visibility', [PeriodeController::class, 'toggleVisibility'])->middleware('module:data_master,menu_periode+update')->name('periode.toggle-visibility');
        Route::get('periode', [PeriodeController::class, 'index'])->name('periode.index');
        Route::post('periode', [PeriodeController::class, 'store'])->middleware('module:data_master,menu_periode+create')->name('periode.store');
        Route::match(['put', 'patch'], 'periode/{periode}', [PeriodeController::class, 'update'])->middleware('module:data_master,menu_periode+update')->name('periode.update');
        Route::delete('periode/{periode}', [PeriodeController::class, 'destroy'])->middleware('module:data_master,menu_periode+delete')->name('periode.destroy');
    });

    // Redirect kompatibilitas URL lama periode
    Route::redirect('/periode', '/data-master/periode');
    Route::redirect('/pengaturan/periode', '/data-master/periode');

    // Menu Petunjuk (SOP, Juknis, Pedoman, Sistem) SPPG
    Route::prefix('petunjuk')->middleware('module:petunjuk')->name('petunjuk.')->group(function () {
        Route::get('/', [PetunjukController::class, 'index'])->name('index');
        Route::get('/sop', [PetunjukController::class, 'sop'])->middleware('module:petunjuk,menu_sop')->name('sop');
        Route::get('/juknis', [PetunjukController::class, 'juknis'])->middleware('module:petunjuk,menu_juknis')->name('juknis');
        Route::get('/pedoman', [PetunjukController::class, 'pedoman'])->middleware('module:petunjuk,menu_pedoman')->name('pedoman');
        Route::get('/buku-saku', [PetunjukController::class, 'bukuSaku'])->middleware('module:petunjuk,menu_buku_saku')->name('buku-saku');
        Route::get('/sistem', [PetunjukController::class, 'sistem'])->middleware('module:petunjuk,menu_sistem')->name('sistem');
        Route::get('/stream/{type}/{filename}', [PetunjukController::class, 'stream'])->middleware('module:petunjuk,export')->name('stream');
        Route::get('/download/{type}/{filename}', [PetunjukController::class, 'download'])->middleware('module:petunjuk,export')->name('download');
    });

    // API Manajemen Berkas & Kuota Storage Tenant (Lokal / Cloudflare R2)
    Route::prefix('api/files')->middleware('module:aset_digital')->name('api.files.')->group(function () {
        Route::get('/', [TenantFileController::class, 'index'])->name('index');
        Route::post('/upload', [TenantFileController::class, 'upload'])->name('upload');
        Route::delete('/{uuid}', [TenantFileController::class, 'destroy'])->name('destroy');
    });

    // Menu Aset Digital (Logo, Denah, Struktur, Plang Ruangan, Poster — terisolasi per Unit SPPG)
    Route::prefix('aset-digital')->middleware('module:aset_digital')->name('aset-digital.')->group(function () {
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
        Route::get('/kop-dokumen', [AsetDigitalController::class, 'kopDokumen'])->middleware('module:aset_digital,kop_dokumen')->name('kop-dokumen');
        Route::post('/kop-dokumen', [AsetDigitalController::class, 'saveKopDokumen'])->middleware('module:aset_digital,kop_dokumen')->name('kop-dokumen.save');
        Route::post('/kop-dokumen/upload-logo', [AsetDigitalController::class, 'uploadKopLogo'])->middleware('module:aset_digital,kop_dokumen')->name('kop-dokumen.upload-logo');
        Route::get('/kop-dokumen/template/{format}', [AsetDigitalController::class, 'downloadKopTemplate'])->middleware('module:aset_digital,kop_dokumen')->name('kop-dokumen.download-template');
        Route::get('/stream/{category}/{filename}', [AsetDigitalController::class, 'stream'])->name('stream');
        Route::get('/download/{category}/{filename}', [AsetDigitalController::class, 'download'])->name('download');
    });

    // Cadangkan & Pulihkan Operasional Unit (/cadangkan-pulihkan)
    Route::prefix('cadangkan-pulihkan')->middleware('module:cadangkan_pulihkan')->name('cadangkan-pulihkan.')->group(function () {
        Route::get('/', [BackupRestoreController::class, 'index'])->name('index');
        Route::post('/', [BackupRestoreController::class, 'store'])->middleware('module:cadangkan_pulihkan,create')->name('store');
        Route::get('/tasks/active', [BackupRestoreController::class, 'activeTasks'])->name('tasks.active');
        Route::get('/tasks/{taskId}', [BackupRestoreController::class, 'taskStatus'])->name('tasks.status');
        Route::get('/{uuid}/preview', [BackupRestoreController::class, 'preview'])->middleware('module:cadangkan_pulihkan,preview')->name('preview');
        Route::post('/upload-restore', [BackupRestoreController::class, 'uploadRestore'])->middleware('module:cadangkan_pulihkan,restore')->name('upload-restore');
        Route::post('/schedule', [BackupRestoreController::class, 'updateSchedule'])->middleware('module:cadangkan_pulihkan,update_schedule')->name('schedule');
        Route::post('/{uuid}/restore', [BackupRestoreController::class, 'restore'])->middleware('module:cadangkan_pulihkan,restore')->name('restore');
        Route::delete('/{uuid}', [BackupRestoreController::class, 'destroy'])->middleware('module:cadangkan_pulihkan,delete')->name('destroy');
    });
});

// Admin Panel & Pengaturan Sistem
Route::middleware(['auth', 'verified', 'subscription.active'])->prefix('admin')->name('admin.')->group(function () {
    // 0. Manajemen Unit SPPG Platform (Khusus Superadmin Platform)
    Route::redirect('/sppg', '/admin/kelola-sppg');
    Route::prefix('kelola-sppg')->middleware('superadmin')->name('sppg.')->group(function () {
        Route::get('/', [\App\Http\Controllers\Admin\SppgController::class, 'index'])->name('index');
        Route::get('/{unitSppg}', [\App\Http\Controllers\Admin\SppgController::class, 'show'])->name('show');
        Route::put('/{unitSppg}', [\App\Http\Controllers\Admin\SppgController::class, 'update'])->name('update');
        Route::put('/{unitSppg}/yayasan', [\App\Http\Controllers\Admin\SppgController::class, 'updateYayasan'])->name('yayasan.update');
        Route::put('/{unitSppg}/mitra', [\App\Http\Controllers\Admin\SppgController::class, 'updateMitra'])->name('mitra.update');
        Route::put('/{unitSppg}/kepala-sppg', [\App\Http\Controllers\Admin\SppgController::class, 'updateKepalaSppg'])->name('kepala.update');
        Route::put('/{unitSppg}/pengawas/{type}', [\App\Http\Controllers\Admin\SppgController::class, 'updatePengawas'])
            ->whereIn('type', ['gizi', 'keuangan'])
            ->name('pengawas.update');
        Route::post('/{unitSppg}/sync-kepala-sppg', [\App\Http\Controllers\Admin\SppgController::class, 'syncKepalaSppg'])->name('sync-kepala-sppg');
        Route::post('/{unitSppg}/regenerate-tokens', [\App\Http\Controllers\Admin\SppgController::class, 'regenerateTokens'])->name('regenerate-tokens');
        Route::delete('/{unitSppg}', [\App\Http\Controllers\Admin\SppgController::class, 'destroy'])->name('destroy');
    });

    // 1. Monitoring & Manajemen Pengguna (Khusus Superadmin Platform)
    Route::redirect('/pengguna', '/admin/kelola-pengguna');
    Route::middleware('superadmin')->group(function () {
        Route::get('/kelola-pengguna', [PenggunaController::class, 'index'])->name('pengguna.index');
        Route::post('/pengguna/{user}/impersonate', [PenggunaController::class, 'impersonate'])->name('pengguna.impersonate');
        Route::put('/pengguna/{user}/role', [PenggunaController::class, 'updateRole'])->name('pengguna.update-role');
        Route::post('/pengguna/{user}/approve-subscription', [PenggunaController::class, 'approveSubscription'])->name('pengguna.approve-subscription');
        Route::post('/pengguna/{user}/reject-subscription', [PenggunaController::class, 'rejectSubscription'])->name('pengguna.reject-subscription');
        Route::patch('/pengguna/{user}/toggle-status', [PenggunaController::class, 'toggleStatus'])->name('pengguna.toggle-status');
        Route::post('/pengguna/{user}/verify-email', [PenggunaController::class, 'verifyEmailManual'])->name('pengguna.verify-email');
        Route::post('/pengguna/{user}/resend-setup', [PenggunaController::class, 'resendAccountSetup'])->name('pengguna.resend-setup');
        Route::delete('/pengguna/{user}', [PenggunaController::class, 'destroy'])->name('pengguna.destroy');
    });

    // Berita & Informasi Tampilan Awal (Khusus Superadmin Platform: /admin/berita-informasi)
    Route::prefix('berita-informasi')->middleware('superadmin')->name('berita-informasi.')->group(function () {
        Route::get('/', [\App\Http\Controllers\Admin\BeritaInformasiController::class, 'index'])->name('index');
        Route::put('/settings', [\App\Http\Controllers\Admin\BeritaInformasiController::class, 'updateSettings'])->name('settings');
        Route::post('/', [\App\Http\Controllers\Admin\BeritaInformasiController::class, 'store'])->name('store');
        Route::put('/{id}', [\App\Http\Controllers\Admin\BeritaInformasiController::class, 'update'])->name('update');
        Route::patch('/{id}/toggle', [\App\Http\Controllers\Admin\BeritaInformasiController::class, 'toggleItem'])->name('toggle');
        Route::delete('/{id}', [\App\Http\Controllers\Admin\BeritaInformasiController::class, 'destroy'])->name('destroy');
    });

    // Paket Langganan & Hak Akses (Menu Utama Platform Admin: /admin/paket-langganan & /admin/hak-akses)
    Route::prefix('paket-langganan')->middleware('superadmin')->name('pengaturan.paket-langganan.')->group(function () {
        Route::get('/', [\App\Http\Controllers\Admin\PaketLanggananSettingController::class, 'index'])->name('index');
        Route::get('/export', [\App\Http\Controllers\Admin\PaketLanggananSettingController::class, 'exportConfig'])->name('export');
        Route::post('/import', [\App\Http\Controllers\Admin\PaketLanggananSettingController::class, 'importConfig'])->name('import');
        Route::put('/', [\App\Http\Controllers\Admin\PaketLanggananSettingController::class, 'update'])->name('update');
        Route::post('/reset', [\App\Http\Controllers\Admin\PaketLanggananSettingController::class, 'reset'])->name('reset');
    });

    Route::prefix('hak-akses')->middleware('superadmin')->name('pengaturan.hak-akses.')->group(function () {
        Route::get('/', [\App\Http\Controllers\Admin\HakAksesSettingController::class, 'index'])->name('index');
        Route::get('/export', [\App\Http\Controllers\Admin\HakAksesSettingController::class, 'exportConfig'])->name('export');
        Route::post('/import', [\App\Http\Controllers\Admin\HakAksesSettingController::class, 'importConfig'])->name('import');
        Route::put('/', [\App\Http\Controllers\Admin\HakAksesSettingController::class, 'update'])->name('update');
        Route::post('/reset', [\App\Http\Controllers\Admin\HakAksesSettingController::class, 'reset'])->name('reset');
    });

    // Layanan Terpadu (Database, Storage, Mail, AI - Khusus Superadmin Platform: /admin/layanan)
    Route::prefix('layanan')->name('pengaturan.layanan.')->middleware('superadmin')->group(function () {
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

    // Cadangkan & Pulihkan Platform (/admin/cadangkan-pulihkan)
    Route::prefix('cadangkan-pulihkan')->middleware('module:cadangkan_pulihkan')->name('pengaturan.cadangkan-pulihkan.')->group(function () {
        Route::get('/', [BackupRestoreController::class, 'index'])->name('index');
        Route::post('/', [BackupRestoreController::class, 'store'])->middleware('module:cadangkan_pulihkan,create')->name('store');
        Route::get('/tasks/active', [BackupRestoreController::class, 'activeTasks'])->name('tasks.active');
        Route::get('/tasks/{taskId}', [BackupRestoreController::class, 'taskStatus'])->name('tasks.status');
        Route::get('/{uuid}/preview', [BackupRestoreController::class, 'preview'])->middleware('module:cadangkan_pulihkan,preview')->name('preview');
        Route::post('/upload-restore', [BackupRestoreController::class, 'uploadRestore'])->middleware('module:cadangkan_pulihkan,restore')->name('upload-restore');
        Route::post('/schedule', [BackupRestoreController::class, 'updateSchedule'])->middleware('module:cadangkan_pulihkan,update_schedule')->name('schedule');
        Route::post('/{uuid}/restore', [BackupRestoreController::class, 'restore'])->middleware('module:cadangkan_pulihkan,restore')->name('restore');
        Route::delete('/{uuid}', [BackupRestoreController::class, 'destroy'])->middleware('module:cadangkan_pulihkan,delete')->name('destroy');
    });

    // Redirect kompatibilitas URL lama Pengaturan Admin
    Route::prefix('pengaturan')->group(function () {
        Route::redirect('/paket-langganan', '/admin/paket-langganan');
        Route::redirect('/hak-akses', '/admin/hak-akses');
        Route::redirect('/layanan', '/admin/layanan');
        Route::redirect('/cadangkan-pulihkan', '/admin/cadangkan-pulihkan');
        Route::redirect('/backup-restore', '/admin/cadangkan-pulihkan');
    });
});

// Redirect kompatibilitas URL lama Pengaturan ke rute Platform Admin baru
Route::redirect('/pengaturan/cadangkan-pulihkan', '/admin/cadangkan-pulihkan');
Route::redirect('/pengaturan/backup-restore', '/admin/cadangkan-pulihkan');
Route::redirect('/pengaturan/layanan', '/admin/layanan');
Route::redirect('/pengaturan', '/admin/layanan');
Route::redirect('/layanan', '/admin/layanan');
Route::redirect('/kunci-api', '/admin/layanan?tab=ai');
Route::redirect('/api-key', '/admin/layanan?tab=ai');

require __DIR__ . '/auth.php';

