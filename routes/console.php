<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Pembersihan otomatis berkas sementara di storage/app/temp setiap jam
Schedule::command('sipege:cleanup-temp --hours=2')->hourly()->withoutOverlapping();

// Pencadangan terjadwal otomatis & pemangkasan retensi setiap hari pukul 01:00
Schedule::command('sipege:backup-run --scheduled')->dailyAt('01:00')->withoutOverlapping();
