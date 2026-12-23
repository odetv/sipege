<?php

namespace App\Providers;

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Periode;
use App\Models\Petugas;
use App\Models\RekeningBank;
use App\Models\SettingKopDokumen;
use App\Models\Supplier;
use App\Models\Surat;
use App\Models\SuratDisposisi;
use App\Models\TenantFile;
use App\Models\WorkOrder;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use App\Services\DatabaseConfigService;
use App\Services\MailConfigService;
use App\Services\StorageConfigService;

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

        $registerUnitCacheReset(Periode::class, ['periodes', 'periode_alert', 'lh_warn']);
        $registerUnitCacheReset(WorkOrder::class, ['lh_warn']);
        $registerUnitCacheReset(TenantFile::class, ['lh_warn', 'logos']);
        $registerUnitCacheReset(SettingKopDokumen::class, ['logos']);
        $registerUnitCacheReset(RekeningBank::class, ['kas_bank']);
        $registerUnitCacheReset(Supplier::class, ['supplier_warn']);
        $registerUnitCacheReset(Surat::class, ['persuratan_warn']);
        $registerUnitCacheReset(SuratDisposisi::class, ['persuratan_warn']);
        Petugas::saved(function ($model) {
            if ($model->unit_sppg_id) {
                HandleInertiaRequests::forgetUnitCache((int) $model->unit_sppg_id);
            }
        });
        Petugas::deleted(function ($model) {
            if ($model->unit_sppg_id) {
                HandleInertiaRequests::forgetUnitCache((int) $model->unit_sppg_id);
            }
        });

        $appUrl = (string) config('app.url');
        if (!app()->isLocal() && !app()->runningUnitTests() && $appUrl !== '') {
            URL::forceRootUrl(rtrim($appUrl, '/'));
        }

        if (
            str_starts_with($appUrl, 'https://') ||
            request()->isSecure()
        ) {
            URL::forceScheme('https');
        }
    }
}
