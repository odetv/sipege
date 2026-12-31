<?php

namespace App\Support;

use Aws\S3\S3Client;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class ServiceHealthDetector
{
    public const ALLOWED_PRIMARY_SERVICES = [
        'Keamanan Aplikasi',
        'Layanan Database',
        'Layanan Cloud Storage',
        'Layanan Email',
        'Layanan FatSecret',
        'Layanan AI',
    ];

    /**
     * Kumpulkan daftar layanan yang benar-benar bermasalah (kosong atau gagal terhubung/kredensial salah).
     * Hanya dipanggil saat halaman gangguan (503) dirender, sehingga tidak membebani request normal.
     *
     * @return list<string>
     */
    public static function detectAffectedServices(string $primaryService): array
    {
        $services = in_array($primaryService, self::ALLOWED_PRIMARY_SERVICES, true)
            ? [$primaryService]
            : ['Layanan Database'];

        if (!in_array('Keamanan Aplikasi', $services, true)) {
            $appKey = trim((string) config('app.key', ''));
            if ($appKey === '') {
                $services[] = 'Keamanan Aplikasi';
            }
        }

        if (!in_array('Layanan Database', $services, true)) {
            try {
                DB::connection()->getPdo();
            } catch (\Throwable) {
                $services[] = 'Layanan Database';
            }
        }

        if (!in_array('Layanan Cloud Storage', $services, true) && self::isStorageFailing()) {
            $services[] = 'Layanan Cloud Storage';
        }

        if (!in_array('Layanan Email', $services, true) && self::isMailFailing()) {
            $services[] = 'Layanan Email';
        }

        if (!in_array('Layanan FatSecret', $services, true) && self::isFatSecretFailing()) {
            $services[] = 'Layanan FatSecret';
        }

        if (!in_array('Layanan AI', $services, true) && self::isAiFailing()) {
            $services[] = 'Layanan AI';
        }

        return array_values(array_unique($services));
    }

    private static function isStorageFailing(): bool
    {
        $r2Key = trim((string) (config('filesystems.disks.r2.key') ?: env('R2_ACCESS_KEY_ID', '')));
        $r2Secret = trim((string) (config('filesystems.disks.r2.secret') ?: env('R2_SECRET_ACCESS_KEY', '')));
        $r2Bucket = trim((string) (config('filesystems.disks.r2.bucket') ?: env('R2_BUCKET', '')));
        $r2AccountId = trim((string) env('R2_ACCOUNT_ID', ''));
        $r2Endpoint = trim((string) (
            config('filesystems.disks.r2.endpoint')
            ?: env('R2_ENDPOINT', '')
            ?: ($r2AccountId !== '' ? "https://{$r2AccountId}.r2.cloudflarestorage.com" : '')
        ));

        if ($r2Key === '' || $r2Secret === '' || $r2Bucket === '' || $r2Endpoint === '') {
            return true;
        }

        try {
            $client = new S3Client([
                'version' => 'latest',
                'region' => (string) (config('filesystems.disks.r2.region') ?: env('R2_DEFAULT_REGION', 'auto')),
                'endpoint' => $r2Endpoint,
                'use_path_style_endpoint' => (bool) config('filesystems.disks.r2.use_path_style_endpoint', true),
                'credentials' => [
                    'key' => $r2Key,
                    'secret' => $r2Secret,
                ],
                'http' => [
                    'connect_timeout' => 2,
                    'timeout' => 2,
                ],
            ]);
            $client->listObjectsV2([
                'Bucket' => $r2Bucket,
                'MaxKeys' => 1,
            ]);

            return false;
        } catch (\Throwable) {
            return true;
        }
    }

    private static function isMailFailing(): bool
    {
        $mailer = strtolower(trim((string) (config('mail.default') ?: env('MAIL_MAILER', 'smtp'))));
        $mailHost = trim((string) (config('mail.mailers.smtp.host') ?: env('MAIL_HOST', '')));
        if ($mailHost === '' || $mailHost === '127.0.0.1') {
            return true;
        }

        if ($mailer !== 'smtp') {
            return false;
        }

        $port = (int) (config('mail.mailers.smtp.port') ?: env('MAIL_PORT', 587));
        $username = trim((string) (config('mail.mailers.smtp.username') ?: env('MAIL_USERNAME', '')));
        $password = (string) (config('mail.mailers.smtp.password') ?: env('MAIL_PASSWORD', ''));

        try {
            $tls = $port === 465;
            $transport = new \Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport($mailHost, $port, $tls);
            $transport->getStream()->setTimeout(2);
            if ($username !== '') {
                $transport->setUsername($username);
            }
            if ($password !== '') {
                $transport->setPassword($password);
            }
            $transport->start();
            $transport->stop();

            return false;
        } catch (\Throwable) {
            return true;
        }
    }

    private static function isFatSecretFailing(): bool
    {
        $fsId = trim((string) (config('services.fatsecret.client_id') ?: env('FATSECRET_CLIENT_ID', '')));
        $fsSecret = trim((string) (config('services.fatsecret.client_secret') ?: env('FATSECRET_CLIENT_SECRET', '')));
        if ($fsId === '' || $fsSecret === '') {
            return true;
        }

        try {
            $res = Http::asForm()
                ->timeout(2)
                ->withBasicAuth($fsId, $fsSecret)
                ->post('https://oauth.fatsecret.com/connect/token', [
                    'grant_type' => 'client_credentials',
                    'scope' => 'basic',
                ]);

            return !$res->successful();
        } catch (\Throwable) {
            return true;
        }
    }

    private static function isAiFailing(): bool
    {
        $geminiKey = trim((string) (config('services.gemini.api_key') ?: env('GEMINI_API_KEY', '')));
        $openaiKey = trim((string) env('OPENAI_API_KEY', ''));
        $aiKey = trim((string) env('AI_API_KEY', ''));

        if ($geminiKey === '' && $openaiKey === '' && $aiKey === '') {
            return true;
        }

        try {
            if ($geminiKey !== '') {
                $res = Http::timeout(2)->get('https://generativelanguage.googleapis.com/v1beta/models', [
                    'key' => $geminiKey,
                ]);
                return !$res->successful();
            }

            $key = $openaiKey !== '' ? $openaiKey : $aiKey;
            $res = Http::timeout(2)->withToken($key)->get('https://api.openai.com/v1/models');
            return !$res->successful();
        } catch (\Throwable) {
            return true;
        }
    }
}
