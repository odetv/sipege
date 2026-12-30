<?php

namespace App\Providers;

use App\Http\Controllers\DashboardController;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\KelompokPenerimaManfaat;
use App\Models\KeuanganPenyesuaian;
use App\Models\KeuanganSaldoAwal;
use App\Models\PengaturanLayanan;
use App\Models\Periode;
use App\Models\Petugas;
use App\Models\Proposal;
use App\Models\PurchaseOrder;
use App\Models\RekeningBank;
use App\Models\SettingKopDokumen;
use App\Models\Supplier;
use App\Models\Surat;
use App\Models\SuratDisposisi;
use App\Models\TenantFile;
use App\Models\TransaksiKeuangan;
use App\Models\UnitSppg;
use App\Models\User;
use App\Models\WorkOrder;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use App\Services\DatabaseConfigService;
use App\Services\HakAksesService;
use App\Services\MailConfigService;
use App\Services\StorageConfigService;
use App\Support\SchemaCache;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        if (!app()->runningUnitTests()) {
            DatabaseConfigService::applyConfig();
        }
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        date_default_timezone_set((string) config('app.timezone', 'Asia/Makassar'));
        \Carbon\Carbon::setLocale((string) config('app.locale', 'id'));
        Vite::prefetch(concurrency: 3);

        Password::defaults(function () {
            $rule = Password::min(8)->letters()->numbers()->mixedCase();

            return app()->isProduction()
                ? $rule->symbols()->uncompromised()
                : $rule;
        });

        if (!app()->runningUnitTests()) {
            MailConfigService::applyConfig();
            StorageConfigService::applyConfig();
        }

        Event::listen(MessageSent::class, function () {
            MailConfigService::recordSentEmail(config('mail.default', 'log'));
        });

        // Invalidasi instan cache Inertia shared props ketika data master/operasional berubah
        $registerUnitCacheReset = function (string $modelClass, array $buckets): void {
            $flush = static function ($model) use ($buckets): void {
                $unitId = $model->unit_sppg_id ?? null;
                if ($unitId) {
                    foreach ($buckets as $b) {
                        HandleInertiaRequests::forgetUnitCache((int) $unitId, $b);
                    }
                }
            };
            $modelClass::saved($flush);
            $modelClass::deleted($flush);
            if (method_exists($modelClass, 'restored')) {
                $modelClass::restored($flush);
            }
        };

        $registerUnitCacheReset(Periode::class, ['periodes', 'periode_alert', 'lh_warn', 'setup_warn']);
        $registerUnitCacheReset(WorkOrder::class, ['lh_warn', 'gizi_manual_warn']);
        $registerUnitCacheReset(TransaksiKeuangan::class, ['keuangan_pending']);
        $registerUnitCacheReset(Petugas::class, ['setup_warn']);
        $registerUnitCacheReset(KeuanganSaldoAwal::class, ['setup_warn']);
        if (class_exists(Proposal::class)) {
            $registerUnitCacheReset(Proposal::class, ['setup_warn']);
        }
        $registerUnitCacheReset(KelompokPenerimaManfaat::class, ['kpm_spk_warn', 'bnba_warn']);
        $registerUnitCacheReset(TenantFile::class, ['lh_warn', 'logos']);
        $registerUnitCacheReset(SettingKopDokumen::class, ['logos']);
        $registerUnitCacheReset(RekeningBank::class, ['kas_bank']);
        $registerUnitCacheReset(Supplier::class, ['supplier_warn']);
        $registerUnitCacheReset(Surat::class, ['persuratan_warn']);
        $registerUnitCacheReset(SuratDisposisi::class, ['persuratan_warn']);

        // Invalidasi cache konteks Unit SPPG (User::getCachedUnitSppg)
        $flushUnitContext = static function (int $unitId): void {
            User::forgetUnitContextCache($unitId);
            HandleInertiaRequests::forgetUnitCache($unitId);
        };
        UnitSppg::saved(fn (UnitSppg $u) => $flushUnitContext((int) $u->id));
        UnitSppg::deleted(fn (UnitSppg $u) => $flushUnitContext((int) $u->id));
        SettingKopDokumen::saved(function (SettingKopDokumen $k) use ($flushUnitContext): void {
            if ($k->unit_sppg_id) {
                $flushUnitContext((int) $k->unit_sppg_id);
            }
        });
        SettingKopDokumen::deleted(function (SettingKopDokumen $k) use ($flushUnitContext): void {
            if ($k->unit_sppg_id) {
                $flushUnitContext((int) $k->unit_sppg_id);
            }
        });
        User::saved(function (User $u): void {
            if ($u->unit_sppg_id) {
                User::forgetUnitContextCache((int) $u->unit_sppg_id);
                HandleInertiaRequests::forgetUserJabatanCache((int) $u->id);
            }
        });
        User::deleted(function (User $u): void {
            if ($u->unit_sppg_id) {
                User::forgetUnitContextCache((int) $u->unit_sppg_id);
                HandleInertiaRequests::forgetUserJabatanCache((int) $u->id);
            }
        });

        // Invalidasi cache Dashboard ringkasan unit
        foreach ([
            WorkOrder::class,
            PurchaseOrder::class,
            KeuanganSaldoAwal::class,
            KeuanganPenyesuaian::class,
            TransaksiKeuangan::class,
            KelompokPenerimaManfaat::class,
        ] as $dashModel) {
            $flushDash = static function ($m): void {
                if (!empty($m->unit_sppg_id)) {
                    DashboardController::forgetUnitDashboardCache((int) $m->unit_sppg_id);
                }
            };
            $dashModel::saved($flushDash);
            $dashModel::deleted($flushDash);
        }

        Petugas::saved(function ($model) {
            if ($model->unit_sppg_id) {
                HandleInertiaRequests::forgetUnitCache((int) $model->unit_sppg_id);
                DashboardController::forgetUnitDashboardCache((int) $model->unit_sppg_id);
            }
        });
        Petugas::deleted(function ($model) {
            if ($model->unit_sppg_id) {
                HandleInertiaRequests::forgetUnitCache((int) $model->unit_sppg_id);
                DashboardController::forgetUnitDashboardCache((int) $model->unit_sppg_id);
            }
        });

        $appUrl = (string) config('app.url');
        if (!app()->isLocal() && !app()->runningUnitTests() && $appUrl !== '') {
            URL::forceRootUrl(rtrim($appUrl, '/'));
        }

        if (
            str_starts_with($appUrl, 'https://') ||
            (app()->bound('request') && request()->isSecure())
        ) {
            URL::forceScheme('https');
        }

        // Pastikan worker Laravel Octane (RoadRunner / FrankenPHP / Swoole) bebas state basi antar request
        if (class_exists(\Laravel\Octane\Events\RequestReceived::class)) {
            $dbConfigPath = storage_path('app/database_config.json');
            $lastDbConfigMtime = file_exists($dbConfigPath) ? (int) @filemtime($dbConfigPath) : 0;

            $syncOctaneWorkerState = static function () use ($dbConfigPath, &$lastDbConfigMtime): void {
                User::flushUnitContextMemory();
                HakAksesService::flushMemory();
                PengaturanLayanan::flushMemory();

                $currentMtime = file_exists($dbConfigPath) ? (int) @filemtime($dbConfigPath) : 0;
                if ($currentMtime !== $lastDbConfigMtime) {
                    $lastDbConfigMtime = $currentMtime;
                    DatabaseConfigService::applyConfig(true);
                    SchemaCache::flushMemory();
                    StorageConfigService::applyConfig(true);
                    MailConfigService::applyConfig(true);
                }
            };

            Event::listen(\Laravel\Octane\Events\RequestReceived::class, $syncOctaneWorkerState);
            Event::listen(\Laravel\Octane\Events\TaskReceived::class, $syncOctaneWorkerState);
        }
    }
}
