<?php

namespace App\Services;

use App\Models\PengaturanLayanan;
use App\Support\SchemaCache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Log;

class MailConfigService
{
    private static ?string $appliedSignature = null;

    public static function resetRuntimeCache(): void
    {
        self::$appliedSignature = null;
    }
    /**
     * Default template pesan email (Verifikasi & Reset Password)
     */
    public static function getDefaultTemplates(): array
    {
        return [
            'verification' => [
                'subject' => 'Verifikasi Alamat Email Akun SIPEGE Anda',
                'heading' => 'Verifikasi Alamat Email',
                'subheading' => 'Sistem Pengelolaan SPPG - Badan Gizi Nasional',
                'greeting' => 'Halo {nama},',
                'body' => 'Terima kasih telah mendaftar di SIPEGE. Untuk mengaktifkan akun dan mulai mengakses layanan operasional SPPG, silakan verifikasi alamat email Anda dengan menekan tombol di bawah ini:',
                'button_text' => 'Verifikasi Email Sekarang',
                'footer_note' => 'Tautan verifikasi ini berlaku selama {waktu_kedaluwarsa}. Jika Anda tidak merasa mendaftar di SIPEGE, abaikan email ini dengan aman.',
            ],
            'reset_password' => [
                'subject' => 'Permintaan Atur Ulang Kata Sandi SIPEGE',
                'heading' => 'Atur Ulang Kata Sandi',
                'subheading' => 'Sistem Pengelolaan SPPG - Badan Gizi Nasional',
                'greeting' => 'Halo {nama},',
                'body' => 'Kami menerima permintaan untuk mengatur ulang kata sandi akun SIPEGE Anda. Silakan klik tombol di bawah ini untuk membuat kata sandi baru akun Anda:',
                'button_text' => 'Atur Ulang Kata Sandi',
                'footer_note' => 'Tautan ini akan kedaluwarsa dalam waktu {waktu_kedaluwarsa}. Jika Anda tidak meminta pengaturan ulang kata sandi, abaikan email ini.',
            ],
        ];
    }

    /**
     * Tentukan skema transport Laravel 12 ('smtps' untuk port 465/SSL, 'smtp' untuk TLS/STARTTLS)
     */
    public static function resolveScheme(string $encryption, int $port): ?string
    {
        $enc = strtolower(trim($encryption));
        if ($enc === 'ssl' || $port === 465) {
            return 'smtps';
        }
        if ($enc === 'none') {
            return null;
        }
        return 'smtp';
    }

    /**
     * Terapkan konfigurasi mail dari database ke sistem Laravel runtime
     */
    public static function applyConfig(bool $forceRefresh = false): void
    {
        $sig = SchemaCache::connectionSignature();
        if (!$forceRefresh && self::$appliedSignature === $sig) {
            return;
        }

        try {
            self::$appliedSignature = $sig;
            $pengaturan = PengaturanLayanan::getKategori('mail');
            if (!$pengaturan) {
                // Pertahankan konfigurasi MAIL_* dari .env bila pengaturan_layanans belum diisi
                return;
            }
            if (!($pengaturan->is_active ?? true)) {
                Config::set('mail.default', 'log');
                return;
            }

            $driver = $pengaturan->driver === 'smtp' ? 'smtp' : 'log';
            $config = (array) ($pengaturan->konfigurasi ?? []);

            $host = trim((string) ($config['host'] ?? 'smtp.gmail.com')) ?: 'smtp.gmail.com';
            $port = (int) ($config['port'] ?? 587);
            $encryption = trim((string) ($config['encryption'] ?? 'tls')) ?: 'tls';
            $username = trim((string) ($config['username'] ?? ''));
            $password = trim((string) ($config['password'] ?? ''));
            $fromAddress = trim((string) ($config['from_address'] ?? '')) ?: $username;
            $fromName = trim((string) ($config['from_name'] ?? 'SIPEGE SPPG')) ?: 'SIPEGE SPPG';
            $scheme = self::resolveScheme($encryption, $port);

            if ($driver === 'smtp' && ($username === '' || $password === '')) {
                $driver = 'log';
            }

            Config::set('mail.default', $driver);
            Config::set('mail.mailers.smtp.scheme', $scheme);
            Config::set('mail.mailers.smtp.host', $host);
            Config::set('mail.mailers.smtp.port', $port);
            Config::set('mail.mailers.smtp.encryption', $encryption);
            Config::set('mail.mailers.smtp.auto_tls', $encryption !== 'none');
            Config::set('mail.mailers.smtp.username', $username ?: null);
            Config::set('mail.mailers.smtp.password', $password ?: null);
            Config::set('mail.mailers.smtp.timeout', 30);

            if (!empty($fromAddress)) {
                Config::set('mail.from.address', $fromAddress);
            }
            if (!empty($fromName)) {
                Config::set('mail.from.name', $fromName);
            }

            // Bersihkan cache mail manager agar menggunakan konfigurasi terbaru
            if (app()->bound('mail.manager')) {
                app('mail.manager')->forgetMailers();
            }
        } catch (\Throwable $e) {
            // Hindari exception saat migrasi atau CLI bootstrap
            Log::warning("Gagal memuat konfigurasi mail dinamis: " . $e->getMessage());
        }
    }

    /**
     * Dapatkan konfigurasi template email tersimpan (digabung dengan default)
     */
    public static function getTemplates(): array
    {
        $defaults = self::getDefaultTemplates();
        try {
            $pengaturan = PengaturanLayanan::getKategori('mail');
            $custom = $pengaturan?->konfigurasi['templates'] ?? [];
            return array_replace_recursive($defaults, $custom);
        } catch (\Throwable $e) {
            return $defaults;
        }
    }

    /**
     * Render string template dengan menggantikan placeholder
     */
    public static function interpolate(string $text, array $variables): string
    {
        foreach ($variables as $key => $value) {
            $text = str_replace('{' . $key . '}', (string) $value, $text);
        }
        return $text;
    }

    /**
     * Catat pengiriman email harian, bulanan, dan total ke konfigurasi mail
     */
    public static function recordSentEmail(string $driver = 'smtp', int $count = 1): void
    {
        try {
            if (!SchemaCache::hasTable('pengaturan_layanans')) {
                return;
            }

            $setting = PengaturanLayanan::firstOrCreate(
                ['kategori' => 'mail'],
                ['driver' => $driver, 'konfigurasi' => [], 'is_active' => true]
            );

            $konfig = (array) ($setting->konfigurasi ?? []);
            $usage = (array) ($konfig['usage'] ?? []);
            $today = now()->format('Y-m-d');
            $week = now()->format('o-\WW');
            $month = now()->format('Y-m');

            $dailySent = (($usage['daily_date'] ?? '') === $today) ? (int) ($usage['daily_sent'] ?? 0) : 0;
            $weeklySent = (($usage['weekly_week'] ?? '') === $week) ? (int) ($usage['weekly_sent'] ?? 0) : 0;
            $monthlySent = (($usage['monthly_month'] ?? '') === $month) ? (int) ($usage['monthly_sent'] ?? 0) : 0;

            $konfig['usage'] = [
                'daily_date' => $today,
                'daily_sent' => $dailySent + $count,
                'weekly_week' => $week,
                'weekly_sent' => $weeklySent + $count,
                'monthly_month' => $month,
                'monthly_sent' => $monthlySent + $count,
                'total_sent' => (int) ($usage['total_sent'] ?? 0) + $count,
                'last_sent_at' => now()->toIso8601String(),
            ];

            $setting->konfigurasi = $konfig;
            $setting->save();
        } catch (\Throwable $e) {
            Log::warning("Gagal mencatat metrik pengiriman email: " . $e->getMessage());
        }
    }

    /**
     * Ringkasan pemakaian, batas kuota, dan persentase layanan Email
     */
    public static function getUsageSummary(?PengaturanLayanan $mailSetting = null): array
    {
        $setting = $mailSetting ?? PengaturanLayanan::getKategori('mail');
        $driver = $setting?->driver ?? 'log';
        $konfig = (array) ($setting?->konfigurasi ?? []);
        $usage = (array) ($konfig['usage'] ?? []);

        $today = now()->format('Y-m-d');
        $week = now()->format('o-\WW');
        $month = now()->format('Y-m');

        $dailySent = (($usage['daily_date'] ?? '') === $today) ? (int) ($usage['daily_sent'] ?? 0) : 0;
        $weeklySent = (($usage['weekly_week'] ?? '') === $week) ? (int) ($usage['weekly_sent'] ?? 0) : 0;
        $monthlySent = (($usage['monthly_month'] ?? '') === $month) ? (int) ($usage['monthly_sent'] ?? 0) : 0;
        $totalSent = (int) ($usage['total_sent'] ?? 0);

        $emailAddress = strtolower(trim((string) ($konfig['username'] ?? $konfig['from_address'] ?? '')));
        $isConsumerGmail = empty($emailAddress)
            || str_ends_with($emailAddress, '@gmail.com')
            || str_ends_with($emailAddress, '@googlemail.com');

        if ($driver === 'smtp') {
            $dailyLimit = $isConsumerGmail ? 500 : 2000;
            $limitSource = $isConsumerGmail ? 'Gmail SMTP Gratis (500/hari)' : 'Google Workspace SMTP (2.000/hari)';
            $isUnlimited = false;
        } else {
            // Mode Log tetap dibandingkan dengan kuota simulasi 500/hari sebagai referensi visual atau tanpa batas nyata
            $dailyLimit = null;
            $limitSource = 'Mode Simulasi Log Lokal (Tanpa Kuota Eksternal)';
            $isUnlimited = true;
        }

        $percent = (!$isUnlimited && $dailyLimit > 0)
            ? round(min(100, ($dailySent / $dailyLimit) * 100), 2)
            : 0;

        return [
            'driver' => $driver,
            'is_unlimited' => $isUnlimited,
            'daily_used' => $dailySent,
            'daily_limit' => $dailyLimit,
            'daily_remaining' => (!$isUnlimited && $dailyLimit !== null) ? max(0, $dailyLimit - $dailySent) : null,
            'daily_percent' => $percent,
            'weekly_used' => $weeklySent,
            'monthly_used' => $monthlySent,
            'total_sent' => $totalSent,
            'max_attachment_mb' => 25,
            'limit_period' => $isUnlimited ? 'Tanpa Batas' : 'Reset Harian (24 Jam)',
            'limit_source' => $limitSource,
            'last_sent_at' => !empty($usage['last_sent_at']) ? \App\Support\WitaDateFormatter::dateTime($usage['last_sent_at']) : null,
        ];
    }
}

