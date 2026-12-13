<?php

namespace App\Providers;

use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;
use App\Services\MailConfigService;
use App\Services\StorageConfigService;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Vite::prefetch(concurrency: 3);

        MailConfigService::applyConfig();
        StorageConfigService::applyConfig();

        Event::listen(MessageSent::class, function () {
            MailConfigService::recordSentEmail(config('mail.default', 'log'));
        });

        if (
            request()->header('x-forwarded-proto') === 'https' ||
            request()->server('HTTP_X_FORWARDED_PROTO') === 'https' ||
            str_starts_with(config('app.url'), 'https://')
        ) {
            URL::forceScheme('https');
        }
    }
}
