<?php

namespace App\Http\Controllers;

use App\Models\PengaturanApi;
use App\Models\PengaturanLayanan;
use App\Models\TenantFile;
use App\Models\UnitSppg;
use App\Services\AiResiduService;
use App\Services\DatabaseConfigService;
use App\Services\FatSecretService;
use App\Services\MailConfigService;
use App\Services\StorageConfigService;
use App\Services\TenantFileService;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\Mailer\Mailer;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

class LayananController extends Controller
{
    /**
     * Tampilkan halaman manajemen Layanan Terpadu (Database, Storage, Mail, AI)
     * Pengaturan bersifat global untuk seluruh pengguna sistem.
     */
    public function index(Request $request, AiResiduService $aiService): Response
    {
        $user = $request->user();
        $unitSppg = $user?->getCachedUnitSppg();

        // ── 1. Data Layanan AI (Global) ─────────────────────────────
        $supportedProviders = $aiService->getSupportedProviders();
        $savedConfigs = [];

        $allApiConfigs = collect();
        try {
            if (\Illuminate\Support\Facades\Schema::hasTable('pengaturan_apis')) {
                $allApiConfigs = PengaturanApi::all();
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Gagal memuat konfigurasi API AI: ' . $e->getMessage());
        }
        $apiConfigsByProvider = [];
        foreach ($allApiConfigs as $cfg) {
            $apiConfigsByProvider[$cfg->provider] = $cfg;
            $savedConfigs[$cfg->provider] = [
                'id' => $cfg->id,
                'provider' => $cfg->provider,
                'api_key' => '',
                'api_key_masked' => self::maskSecret($cfg->api_key),
                'has_api_key' => !empty($cfg->api_key),
                'model' => $cfg->model,
                'is_active' => (bool) $cfg->is_active,
                'status_koneksi' => $cfg->status_koneksi,
                'last_tested_at' => \App\Support\WitaDateFormatter::dateTime($cfg->last_tested_at),
                'pesan_koneksi' => $cfg->pesan_koneksi,
                'usage' => AiResiduService::getUsageStatsForProvider($cfg->provider, $cfg),
            ];
        }

        $activeProvider = 'gemini';
        foreach ($savedConfigs as $p => $c) {
            if (!empty($c['is_active']) && !empty($c['has_api_key'])) {
                $activeProvider = $p;
                break;
            }
        }

        $aiUsageByProvider = [];
        foreach ($supportedProviders as $sp) {
            $pid = $sp['id'];
            $aiUsageByProvider[$pid] = AiResiduService::getUsageStatsForProvider($pid, $apiConfigsByProvider[$pid] ?? null);
        }

        // ── 2. Data Layanan Database ────────────────────────────────
        $dbDefault = config('database.default', 'pgsql');
        $dbConfig = config("database.connections.{$dbDefault}", []);
        
        $dbStatus = 'terhubung';
        $dbLatency = 0;
        $dbVersion = 'Unknown';
        $dbTablesCount = 0;
        $dbSizeBytes = 0;
        $dbActiveConn = 0;
        $dbMaxConn = 0;

        try {
            $start = microtime(true);
            DB::connection()->getPdo();
            $dbLatency = round((microtime(true) - $start) * 1000, 2);

            if ($dbDefault === 'pgsql') {
                $v = DB::select("SELECT version()");
                $dbVersion = $v[0]->version ?? 'PostgreSQL';
                $tables = DB::select("SELECT count(*) as total FROM information_schema.tables WHERE table_schema = 'public'");
                $dbTablesCount = (int) ($tables[0]->total ?? 0);
                $sizeRes = DB::select("SELECT pg_database_size(current_database()) AS db_bytes");
                $dbSizeBytes = (int) ($sizeRes[0]->db_bytes ?? 0);
                $connRes = DB::select("SELECT count(*) AS active_conn FROM pg_stat_activity WHERE datname = current_database()");
                $dbActiveConn = (int) ($connRes[0]->active_conn ?? 0);
                $maxConnRes = DB::select("SHOW max_connections");
                $dbMaxConn = (int) ($maxConnRes[0]->max_connections ?? 100);
            } elseif ($dbDefault === 'mysql') {
                $v = DB::select("SELECT VERSION() as version");
                $dbVersion = $v[0]->version ?? 'MySQL';
                $tables = DB::select("SELECT count(*) as total FROM information_schema.tables WHERE table_schema = DATABASE()");
                $dbTablesCount = (int) ($tables[0]->total ?? 0);
                $sizeRes = DB::select("SELECT COALESCE(SUM(data_length + index_length), 0) AS db_bytes FROM information_schema.TABLES WHERE table_schema = DATABASE()");
                $dbSizeBytes = (int) ($sizeRes[0]->db_bytes ?? 0);
                $connRes = DB::select("SHOW STATUS LIKE 'Threads_connected'");
                $dbActiveConn = (int) ($connRes[0]->Value ?? 0);
                $maxConnRes = DB::select("SHOW VARIABLES LIKE 'max_connections'");
                $dbMaxConn = (int) ($maxConnRes[0]->Value ?? 151);
            } else {
                $dbVersion = 'SQLite / Lainnya';
                $sqlitePath = $dbConfig['database'] ?? null;
                if ($sqlitePath && file_exists($sqlitePath)) {
                    $dbSizeBytes = (int) @filesize($sqlitePath);
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Cek metadata koneksi database gagal: ' . $e->getMessage());
            $dbStatus = 'gagal';
            $dbVersion = 'Tidak terhubung';
        }

        // Masking username database
        $rawUser = (string) ($dbConfig['username'] ?? '');
        $maskedUser = strlen($rawUser) > 10 ? substr($rawUser, 0, 8) . '...' . substr($rawUser, -4) : $rawUser;

        // Ambil konfigurasi tersimpan untuk Lokal & Cloud
        $dbConfigFile = storage_path('app/database_config.json');
        $savedDbConfig = [];
        if (file_exists($dbConfigFile)) {
            $savedDbConfig = json_decode(file_get_contents($dbConfigFile), true) ?: [];
        }

        $currentEnvHost = (string) ($dbConfig['host'] ?? '127.0.0.1');
        $isCurrentLocal = in_array(strtolower($currentEnvHost), ['127.0.0.1', 'localhost', '::1', 'db']);

        $cloudConfig = $savedDbConfig['cloud'] ?? [
            'driver' => $dbDefault,
            'host' => (string) ($dbConfig['host'] ?? ''),
            'port' => (int) ($dbConfig['port'] ?? 6543),
            'database' => (string) ($dbConfig['database'] ?? 'postgres'),
            'username' => (string) ($dbConfig['username'] ?? ''),
            'password' => (string) ($dbConfig['password'] ?? ''),
            'sslmode' => (string) ($dbConfig['sslmode'] ?? 'prefer'),
        ];
        $cloudConfig['password'] = DatabaseConfigService::decryptSecret((string) ($cloudConfig['password'] ?? ''));

        $localConfig = $savedDbConfig['local'] ?? [
            'driver' => 'pgsql',
            'host' => '127.0.0.1',
            'port' => 5432,
            'database' => 'sipege',
            'username' => 'postgres',
            'password' => '',
            'sslmode' => 'prefer',
        ];
        $localConfig['password'] = DatabaseConfigService::decryptSecret((string) ($localConfig['password'] ?? ''));

        $activeTarget = $savedDbConfig['active_target'] ?? ($isCurrentLocal ? 'local' : 'cloud');

        $driverLabel = $activeTarget === 'cloud'
            ? 'PostgreSQL (Supabase Cloud)'
            : ($dbDefault === 'pgsql' ? 'PostgreSQL (Server Lokal)' : strtoupper($dbDefault) . ' (Server Lokal)');

        $freeBytes = (int) (@disk_free_space(storage_path()) ?: 0);
        $totalBytes = (int) (@disk_total_space(storage_path()) ?: 0);
        $diskUsedBytes = max(0, $totalBytes - $freeBytes);

        // Supabase Cloud Free Tier limit: 500 MB (524.288.000 bytes / 500 MiB)
        $cloudDbLimitMb = (int) ($cloudConfig['quota_limit_mb'] ?? 500);
        $cloudDbLimitBytes = max(1, $cloudDbLimitMb) * 1024 * 1024;
        $localDbLimitMb = isset($localConfig['quota_limit_mb']) ? (int) $localConfig['quota_limit_mb'] : 0;
        $localDbLimitBytes = $localDbLimitMb > 0 ? ($localDbLimitMb * 1024 * 1024) : ($totalBytes > 0 ? $totalBytes : 10 * 1024 * 1024 * 1024);

        $activeDbLimitBytes = $activeTarget === 'cloud' ? $cloudDbLimitBytes : $localDbLimitBytes;
        $dbRemainingBytes = max(0, $activeDbLimitBytes - $dbSizeBytes);
        $dbPercent = $activeDbLimitBytes > 0 ? round(min(100, ($dbSizeBytes / $activeDbLimitBytes) * 100), 2) : 0;
        $diskPercent = $totalBytes > 0 ? round(min(100, ($diskUsedBytes / $totalBytes) * 100), 1) : 0;
        $connPercent = $dbMaxConn > 0 ? round(min(100, ($dbActiveConn / $dbMaxConn) * 100), 1) : 0;

        $safeCloudConfig = $cloudConfig;
        $safeCloudConfig['has_password'] = !empty($cloudConfig['password']);
        $safeCloudConfig['password_masked'] = self::maskSecret($cloudConfig['password'] ?? '');
        $safeCloudConfig['password'] = '';

        $safeLocalConfig = $localConfig;
        $safeLocalConfig['has_password'] = !empty($localConfig['password']);
        $safeLocalConfig['password_masked'] = self::maskSecret($localConfig['password'] ?? '');
        $safeLocalConfig['password'] = '';

        $databaseInfo = [
            'driver' => $dbDefault,
            'driver_label' => $driverLabel,
            'host' => $dbConfig['host'] ?? '127.0.0.1',
            'port' => $dbConfig['port'] ?? ($dbDefault === 'pgsql' ? '5432' : '3306'),
            'database' => $dbConfig['database'] ?? '',
            'username_masked' => $maskedUser,
            'status' => $dbStatus,
            'latency_ms' => $dbLatency,
            'version' => $dbVersion,
            'tables_count' => $dbTablesCount,
            'sslmode' => $dbConfig['sslmode'] ?? 'prefer',
            // Konfigurasi 2 target (Lokal & Cloud) - password tidak dikirim plaintext ke client
            'active_target' => $activeTarget,
            'cloud' => $safeCloudConfig,
            'local' => $safeLocalConfig,
            'quota' => [
                'used_bytes' => $dbSizeBytes,
                'used_formatted' => TenantFile::formatBytes($dbSizeBytes),
                'limit_bytes' => $activeDbLimitBytes,
                'limit_formatted' => TenantFile::formatBytes($activeDbLimitBytes),
                'remaining_bytes' => $dbRemainingBytes,
                'remaining_formatted' => TenantFile::formatBytes($dbRemainingBytes),
                'percent' => $dbPercent,
                'limit_source' => $activeTarget === 'cloud'
                    ? "Supabase Free Tier ({$cloudDbLimitMb} MB)"
                    : ($localDbLimitMb > 0 ? "Limit Konfigurasi Lokal ({$localDbLimitMb} MB)" : 'Kapasitas Partisi Disk Server Lokal'),
                'connections_active' => $dbActiveConn,
                'connections_max' => $dbMaxConn,
                'connections_percent' => $connPercent,
                'disk_used_formatted' => TenantFile::formatBytes($diskUsedBytes),
                'disk_total_formatted' => TenantFile::formatBytes($totalBytes),
                'disk_percent' => $diskPercent,
            ],
        ];

        // ── 3. Data Layanan Storage (Global Database Setting) ───────
        $dbStorage = PengaturanLayanan::getKategori('storage');
        $storageDriver = $dbStorage?->driver ?? 'local';
        $storageConfig = $dbStorage?->konfigurasi ?? [
            'account_id' => '',
            'access_key_id' => '',
            'secret_access_key' => '',
            'bucket' => '',
            'region' => 'auto',
            'endpoint' => '',
            'public_domain' => '',
        ];

        $storageAppPath = storage_path('app');
        $publicStoragePath = storage_path('app/public');
        $symlinkTarget = public_path('storage');
        $isSymlinkLinked = file_exists($symlinkTarget);

        $freeGb = $freeBytes ? round($freeBytes / (1024 * 1024 * 1024), 2) : null;
        $totalGb = $totalBytes ? round($totalBytes / (1024 * 1024 * 1024), 2) : null;

        // Statistik pemakaian berkas tenant dari tabel tenant_files
        // Saat driver Storage = cloud (Cloudflare R2), disk tenant_private/tenant_public/backups otomatis diarahkan ke bucket R2.
        $r2Disks = $storageDriver === 'cloud'
            ? ['r2', 'cloud', 's3', 'tenant_private', 'tenant_public', 'backups']
            : ['r2', 'cloud', 's3'];
        $localDisks = $storageDriver === 'cloud'
            ? ['local', 'public']
            : ['local', 'public', 'tenant_private', 'tenant_public', 'backups'];

        $r2UsedBytes = 0;
        $r2FilesCount = 0;
        $localFilesUsedBytes = 0;
        $localFilesCount = 0;
        $unitStorageSummary = null;

        try {
            if (\Illuminate\Support\Facades\Schema::hasTable('tenant_files')) {
                $r2Stats = TenantFile::query()
                    ->whereIn('disk', $r2Disks)
                    ->selectRaw('COUNT(*) as total_files, COALESCE(SUM(size_bytes), 0) as total_bytes')
                    ->first();
                $localFileStats = TenantFile::query()
                    ->whereIn('disk', $localDisks)
                    ->selectRaw('COUNT(*) as total_files, COALESCE(SUM(size_bytes), 0) as total_bytes')
                    ->first();

                $r2UsedBytes = (int) ($r2Stats->total_bytes ?? 0);
                $r2FilesCount = (int) ($r2Stats->total_files ?? 0);
                $localFilesUsedBytes = (int) ($localFileStats->total_bytes ?? 0);
                $localFilesCount = (int) ($localFileStats->total_files ?? 0);

                $unitStorageSummary = $unitSppg ? app(TenantFileService::class)->getStorageUsageSummary($unitSppg->id) : null;
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Gagal memuat statistik storage tenant: ' . $e->getMessage());
        }

        $r2LimitGb = (float) ($storageConfig['quota_limit_gb'] ?? 10);
        $r2LimitBytes = (int) round(max(1, $r2LimitGb) * 1024 * 1024 * 1024);
        $r2RemainingBytes = max(0, $r2LimitBytes - $r2UsedBytes);
        $r2Percent = $r2LimitBytes > 0 ? round(min(100, ($r2UsedBytes / $r2LimitBytes) * 100), 2) : 0;

        $storageUsedBytes = $storageDriver === 'cloud' ? $r2UsedBytes : $diskUsedBytes;
        $storageLimitBytes = $storageDriver === 'cloud' ? $r2LimitBytes : $totalBytes;
        $storageRemainingBytes = max(0, $storageLimitBytes - $storageUsedBytes);
        $storagePercent = $storageDriver === 'cloud' ? $r2Percent : $diskPercent;

        $storageInfo = [
            'active_driver' => $storageDriver, // 'local' atau 'cloud' (Cloudflare R2)
            'r2_config' => [
                'account_id' => $storageConfig['account_id'] ?? '',
                'access_key_id' => $storageConfig['access_key_id'] ?? '',
                'secret_access_key' => '',
                'secret_access_key_masked' => self::maskSecret($storageConfig['secret_access_key'] ?? ''),
                'has_secret_access_key' => !empty($storageConfig['secret_access_key']),
                'bucket' => $storageConfig['bucket'] ?? '',
                'region' => $storageConfig['region'] ?? 'auto',
                'endpoint' => $storageConfig['endpoint'] ?? '',
                'public_domain' => $storageConfig['public_domain'] ?? '',
            ],
            'status_koneksi' => $dbStorage?->status_koneksi ?? 'belum_dites',
            'pesan_koneksi' => $dbStorage?->pesan_koneksi ?? null,
            'last_tested_at' => \App\Support\WitaDateFormatter::dateTime($dbStorage?->last_tested_at),
            // Info lokal
            'default_disk' => config('filesystems.default', 'local'),
            'is_app_writable' => is_writable($storageAppPath),
            'is_logs_writable' => is_writable(storage_path('logs')),
            'is_framework_writable' => is_writable(storage_path('framework')),
            'is_symlink_linked' => $isSymlinkLinked,
            'storage_path' => $storageAppPath,
            'public_path' => $publicStoragePath,
            'upload_max_filesize' => ini_get('upload_max_filesize'),
            'post_max_size' => ini_get('post_max_size'),
            'memory_limit' => ini_get('memory_limit'),
            'free_space_gb' => $freeGb,
            'total_space_gb' => $totalGb,
            'quota' => [
                'used_bytes' => $storageUsedBytes,
                'used_formatted' => TenantFile::formatBytes($storageUsedBytes),
                'limit_bytes' => $storageLimitBytes,
                'limit_formatted' => TenantFile::formatBytes($storageLimitBytes),
                'remaining_formatted' => TenantFile::formatBytes($storageRemainingBytes),
                'percent' => $storagePercent,
                'limit_source' => $storageDriver === 'cloud'
                    ? "Cloudflare R2 Free Tier ({$r2LimitGb} GB/bulan) • Berkas & Migrasi di R2 (Bukan Supabase)"
                    : 'Kapasitas Hard Disk Server Lokal',
                'cloud_bucket_name' => $storageConfig['bucket'] ?? 'sipege-bucket',
                'cloud_r2' => [
                    'used_bytes' => $r2UsedBytes,
                    'used_formatted' => TenantFile::formatBytes($r2UsedBytes),
                    'limit_formatted' => TenantFile::formatBytes($r2LimitBytes),
                    'remaining_formatted' => TenantFile::formatBytes($r2RemainingBytes),
                    'percent' => $r2Percent,
                    'files_count' => $r2FilesCount,
                ],
                'local_disk' => [
                    'used_bytes' => $diskUsedBytes,
                    'used_formatted' => TenantFile::formatBytes($diskUsedBytes),
                    'limit_formatted' => TenantFile::formatBytes($totalBytes),
                    'remaining_formatted' => TenantFile::formatBytes($freeBytes),
                    'percent' => $diskPercent,
                    'app_files_bytes' => $localFilesUsedBytes,
                    'app_files_formatted' => TenantFile::formatBytes($localFilesUsedBytes),
                    'app_files_count' => $localFilesCount,
                ],
                'unit_quota' => $unitStorageSummary,
            ],
        ];

        // ── 4. Data Layanan Mail (Global Database Setting) ──────────
        $dbMail = PengaturanLayanan::getKategori('mail');
        $mailDriver = $dbMail?->driver ?? 'log';
        $mailConfig = $dbMail?->konfigurasi ?? [
            'host' => 'smtp.gmail.com',
            'port' => 587,
            'encryption' => 'tls',
            'username' => '',
            'password' => '',
            'from_address' => '',
            'from_name' => 'SIPEGE SPPG',
        ];

        $mailInfo = [
            'active_driver' => $mailDriver, // 'smtp' (Google Mail) atau 'log'
            'smtp_config' => [
                'host' => $mailConfig['host'] ?? 'smtp.gmail.com',
                'port' => (int) ($mailConfig['port'] ?? 587),
                'encryption' => $mailConfig['encryption'] ?? 'tls',
                'username' => $mailConfig['username'] ?? '',
                'password' => '',
                'password_masked' => self::maskSecret($mailConfig['password'] ?? ''),
                'has_password' => !empty($mailConfig['password']),
                'from_address' => $mailConfig['from_address'] ?? '',
                'from_name' => $mailConfig['from_name'] ?? 'SIPEGE SPPG',
            ],
            'status_koneksi' => $dbMail?->status_koneksi ?? 'belum_dites',
            'pesan_koneksi' => $dbMail?->pesan_koneksi ?? null,
            'last_tested_at' => \App\Support\WitaDateFormatter::dateTime($dbMail?->last_tested_at),
            'templates' => MailConfigService::getTemplates(),
            // Fallback config env
            'queue_connection' => config('queue.default', 'sync'),
            'quota' => MailConfigService::getUsageSummary($dbMail),
        ];

        // ── 5. Data Layanan FatSecret (API Gizi) ────────────────────
        $dbFatsecret = PengaturanLayanan::getKategori('fatsecret');
        $fsConfig = (array) ($dbFatsecret?->konfigurasi ?? []);
        $fsCatalogCount = 0;
        try {
            $fsCatalogCount = count(app(FatSecretService::class)->getPopularFoods());
        } catch (\Throwable) {
            $fsCatalogCount = 0;
        }

        $fatsecretInfo = [
            'is_active' => (bool) ($dbFatsecret?->is_active ?? false),
            'client_id' => (string) ($fsConfig['client_id'] ?? ''),
            'client_secret' => '',
            'client_secret_masked' => self::maskSecret($fsConfig['client_secret'] ?? ''),
            'has_client_secret' => !empty($fsConfig['client_secret']),
            'status_koneksi' => $dbFatsecret?->status_koneksi ?? 'belum_dites',
            'pesan_koneksi' => $dbFatsecret?->pesan_koneksi ?? null,
            'last_tested_at' => \App\Support\WitaDateFormatter::dateTime($dbFatsecret?->last_tested_at),
            'local_catalog_count' => $fsCatalogCount,
        ];

        return Inertia::render('Pengaturan/Layanan/Index', [
            'databaseInfo' => $databaseInfo,
            'storageInfo' => $storageInfo,
            'mailInfo' => $mailInfo,
            'fatsecretInfo' => $fatsecretInfo,
            'supportedProviders' => $supportedProviders,
            'savedConfigs' => $savedConfigs,
            'aiUsageByProvider' => $aiUsageByProvider,
            'defaultActiveProvider' => $activeProvider,
            'unitSppg' => $unitSppg,
            'initialTab' => $request->query('tab', 'database'),
        ]);
    }

    /**
     * Simpan / Perbarui Konfigurasi Penyimpanan (Storage: Lokal vs Cloudflare R2)
     */
    public function updateStorage(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'driver' => ['required', 'string', 'in:local,cloud'],
            'account_id' => ['nullable', 'string', 'max:150'],
            'access_key_id' => ['nullable', 'string', 'max:150'],
            'secret_access_key' => ['nullable', 'string', 'max:250'],
            'bucket' => ['nullable', 'string', 'max:150'],
            'region' => ['nullable', 'string', 'max:50'],
            'endpoint' => ['nullable', 'string', 'max:255'],
            'public_domain' => ['nullable', 'string', 'max:255'],
            'status_koneksi' => ['nullable', 'string', 'max:30'],
            'pesan_koneksi' => ['nullable', 'string'],
        ]);

        $driver = $validated['driver'];
        $existingStorage = PengaturanLayanan::getKategori('storage');
        $storedR2Secret = (string) ($existingStorage?->konfigurasi['secret_access_key'] ?? '');
        $accountId = trim((string) ($validated['account_id'] ?? ''));
        $endpoint = trim((string) ($validated['endpoint'] ?? ''));
        if (empty($endpoint) && !empty($accountId)) {
            $endpoint = "https://{$accountId}.r2.cloudflarestorage.com";
        }

        if ($driver === 'cloud') {
            try {
                self::assertSafeNetworkTarget($endpoint, false, true);
            } catch (\InvalidArgumentException $e) {
                return back()->withErrors(['endpoint' => $e->getMessage()]);
            }
        }

        $configData = [
            'account_id' => $accountId,
            'access_key_id' => trim((string) ($validated['access_key_id'] ?? '')),
            'secret_access_key' => self::resolveIncomingSecret($validated['secret_access_key'] ?? '', $storedR2Secret),
            'bucket' => trim((string) ($validated['bucket'] ?? '')),
            'region' => trim((string) ($validated['region'] ?? 'auto')) ?: 'auto',
            'endpoint' => $endpoint,
            'public_domain' => trim((string) ($validated['public_domain'] ?? '')),
        ];

        $updateData = [
            'driver' => $driver,
            'konfigurasi' => $configData,
            'is_active' => true,
        ];

        if (isset($validated['status_koneksi'])) {
            $updateData['status_koneksi'] = $validated['status_koneksi'];
            $updateData['last_tested_at'] = now();
        }
        if (isset($validated['pesan_koneksi'])) {
            $updateData['pesan_koneksi'] = $validated['pesan_koneksi'];
        }

        PengaturanLayanan::updateOrCreate(
            ['kategori' => 'storage'],
            $updateData
        );

        StorageConfigService::applyConfig(true);

        $driverLabel = $driver === 'cloud' ? 'Cloudflare R2 (Cloud)' : 'Penyimpanan Lokal (Server)';
        return back()->with('success', "Konfigurasi Layanan Storage ({$driverLabel}) berhasil disimpan ke database secara global.");
    }

    /**
     * Uji Baca & Tulis Berkas ke Disk Storage (Lokal atau Cloudflare R2)
     */
    public function testStorage(Request $request): JsonResponse
    {
        $driver = $request->input('driver', 'local');

        if ($driver === 'cloud') {
            $existingStorage = PengaturanLayanan::getKategori('storage');
            $storedR2Secret = (string) ($existingStorage?->konfigurasi['secret_access_key'] ?? '');
            $accountId = trim((string) $request->input('account_id', ''));
            $accessKeyId = trim((string) $request->input('access_key_id', ''));
            $secretAccessKey = self::resolveIncomingSecret($request->input('secret_access_key', ''), $storedR2Secret);
            $bucket = trim((string) $request->input('bucket', ''));
            $region = trim((string) $request->input('region', 'auto')) ?: 'auto';
            $endpoint = trim((string) $request->input('endpoint', ''));
            $publicDomain = trim((string) $request->input('public_domain', ''));

            if (empty($endpoint) && !empty($accountId)) {
                $endpoint = "https://{$accountId}.r2.cloudflarestorage.com";
            }

            if (empty($accessKeyId) || empty($secretAccessKey) || empty($bucket)) {
                return response()->json([
                    'success' => false,
                    'status' => 'gagal',
                    'message' => 'Variabel Access Key ID, Secret Access Key, dan Nama Bucket Cloudflare R2 wajib diisi.',
                ], 422);
            }

            try {
                self::assertSafeNetworkTarget($endpoint, false, true);
            } catch (\InvalidArgumentException $e) {
                return response()->json([
                    'success' => false,
                    'status' => 'gagal',
                    'message' => $e->getMessage(),
                ], 422);
            }

            try {
                // Konfigurasi dinamis disk R2
                config([
                    'filesystems.disks.r2_probe' => [
                        'driver' => 's3',
                        'key' => $accessKeyId,
                        'secret' => $secretAccessKey,
                        'region' => $region,
                        'bucket' => $bucket,
                        'url' => $publicDomain ?: null,
                        'endpoint' => $endpoint,
                        'use_path_style_endpoint' => false,
                        'throw' => true,
                    ],
                ]);

                $start = microtime(true);
                $probeFile = 'sipege_r2_probe_' . time() . '.txt';
                $probeContent = 'SIPEGE R2 storage probe test executed at ' . now()->toIso8601String();

                // Put file
                Storage::disk('r2_probe')->put($probeFile, $probeContent);

                // Read file
                $readContent = Storage::disk('r2_probe')->get($probeFile);

                // Delete file
                Storage::disk('r2_probe')->delete($probeFile);

                $duration = round((microtime(true) - $start) * 1000, 2);

                if ($readContent !== $probeContent) {
                    throw new Exception('Data verifikasi berkas R2 tidak cocok.');
                }

                // Simpan status live ke DB
                PengaturanLayanan::updateOrCreate(
                    ['kategori' => 'storage'],
                    [
                        'driver' => 'cloud',
                        'status_koneksi' => 'terhubung',
                        'last_tested_at' => now(),
                        'pesan_koneksi' => "Koneksi Cloudflare R2 berhasil! Operasi tulis, baca, dan hapus berkas selesai dalam {$duration} ms.",
                    ]
                );

                return response()->json([
                    'success' => true,
                    'status' => 'terhubung',
                    'duration_ms' => $duration,
                    'message' => "Koneksi Cloudflare R2 berhasil! Operasi tulis, baca, dan hapus berkas selesai dalam {$duration} ms.",
                    'tested_at' => \App\Support\WitaDateFormatter::dateTime(\App\Support\WitaDateFormatter::now(), 'd M Y, H:i:s'),
                ]);
            } catch (\Throwable $e) {
                $errMsg = $e->getMessage();
                Log::warning("Test Cloudflare R2 Error: " . $errMsg);

                PengaturanLayanan::updateOrCreate(
                    ['kategori' => 'storage'],
                    [
                        'driver' => 'cloud',
                        'status_koneksi' => 'gagal',
                        'last_tested_at' => now(),
                        'pesan_koneksi' => "Gagal terhubung ke Cloudflare R2: " . $errMsg,
                    ]
                );

                return response()->json([
                    'success' => false,
                    'status' => 'gagal',
                    'duration_ms' => 0,
                    'message' => 'Gagal terhubung ke Cloudflare R2. Periksa kredensial, endpoint, dan izin bucket Anda.',
                    'tested_at' => \App\Support\WitaDateFormatter::dateTime(\App\Support\WitaDateFormatter::now(), 'd M Y, H:i:s'),
                ], 500);
            }
        }

        // Default: Pengujian Disk Lokal
        try {
            $start = microtime(true);
            $testFileName = 'healthcheck_local_' . time() . '.tmp';
            $testContent = 'SIPEGE local storage test at ' . now()->toIso8601String();

            Storage::disk('local')->put($testFileName, $testContent);
            $readContent = Storage::disk('local')->get($testFileName);
            Storage::disk('local')->delete($testFileName);

            $duration = round((microtime(true) - $start) * 1000, 2);

            if ($readContent !== $testContent) {
                throw new Exception('Data disk lokal tidak cocok.');
            }

            PengaturanLayanan::updateOrCreate(
                ['kategori' => 'storage'],
                [
                    'driver' => 'local',
                    'status_koneksi' => 'terhubung',
                    'last_tested_at' => now(),
                    'pesan_koneksi' => "Uji operasi baca/tulis disk lokal berhasil dalam {$duration} ms.",
                ]
            );

            return response()->json([
                'success' => true,
                'status' => 'terhubung',
                'duration_ms' => $duration,
                'message' => "Uji operasi baca/tulis disk lokal berhasil dalam {$duration} ms.",
                'tested_at' => \App\Support\WitaDateFormatter::dateTime(\App\Support\WitaDateFormatter::now(), 'd M Y, H:i:s'),
            ]);
        } catch (\Throwable $e) {
            Log::warning('Test disk lokal error: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'status' => 'gagal',
                'duration_ms' => 0,
                'message' => 'Gagal melakukan uji baca/tulis disk lokal.',
                'tested_at' => \App\Support\WitaDateFormatter::dateTime(\App\Support\WitaDateFormatter::now(), 'd M Y, H:i:s'),
            ], 500);
        }
    }

    /**
     * Simpan / Perbarui Konfigurasi Mail (Google SMTP vs Simulasi Log)
     */
    public function updateMail(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'driver' => ['required', 'string', 'in:smtp,log'],
            'host' => ['nullable', 'string', 'max:150'],
            'port' => ['nullable', 'numeric'],
            'encryption' => ['nullable', 'string', 'in:tls,ssl,none'],
            'username' => ['nullable', 'string', 'max:150'],
            'password' => ['nullable', 'string', 'max:200'],
            'from_address' => ['nullable', 'string', 'max:150'],
            'from_name' => ['nullable', 'string', 'max:150'],
            'status_koneksi' => ['nullable', 'string', 'max:30'],
            'pesan_koneksi' => ['nullable', 'string'],
            'templates' => ['nullable', 'array'],
        ]);

        $driver = $validated['driver'];
        $existingMail = PengaturanLayanan::getKategori('mail');
        $storedMailPass = (string) ($existingMail?->konfigurasi['password'] ?? '');
        $port = (int) ($validated['port'] ?? 587);
        $encryption = trim((string) ($validated['encryption'] ?? ($port === 465 ? 'ssl' : 'tls'))) ?: 'tls';
        $username = trim((string) ($validated['username'] ?? ''));
        $password = self::resolveIncomingSecret($validated['password'] ?? '', $storedMailPass);
        $host = trim((string) ($validated['host'] ?? 'smtp.gmail.com')) ?: 'smtp.gmail.com';
        $fromAddress = trim((string) ($validated['from_address'] ?? '')) ?: $username;
        $fromName = trim((string) ($validated['from_name'] ?? 'SIPEGE SPPG')) ?: 'SIPEGE SPPG';

        if ($driver === 'smtp') {
            try {
                self::assertSafeNetworkTarget($host, false, false);
            } catch (\InvalidArgumentException $e) {
                return back()->withErrors(['host' => $e->getMessage()]);
            }
            if ($username === '' || $password === '') {
                return back()->withErrors([
                    'username' => $username === '' ? 'Alamat email akun SMTP wajib diisi.' : null,
                    'password' => $password === '' ? 'Sandi Aplikasi SMTP wajib diisi.' : null,
                ]);
            }
        }

        $configData = [
            'host' => $host,
            'port' => $port,
            'encryption' => $encryption,
            'username' => $username,
            'password' => $password,
            'from_address' => $fromAddress,
            'from_name' => $fromName,
            'templates' => $request->input('templates', MailConfigService::getDefaultTemplates()),
        ];
        if (!empty($existingMail?->konfigurasi['usage'])) {
            $configData['usage'] = $existingMail->konfigurasi['usage'];
        }

        $updateData = [
            'driver' => $driver,
            'konfigurasi' => $configData,
            'is_active' => true,
        ];

        if (isset($validated['status_koneksi'])) {
            $updateData['status_koneksi'] = $validated['status_koneksi'];
            $updateData['last_tested_at'] = now();
        }
        if (isset($validated['pesan_koneksi'])) {
            $updateData['pesan_koneksi'] = $validated['pesan_koneksi'];
        }

        PengaturanLayanan::updateOrCreate(
            ['kategori' => 'mail'],
            $updateData
        );

        MailConfigService::applyConfig();

        $driverLabel = $driver === 'smtp' ? 'Google Mail (SMTP)' : 'Simulasi Local Log';
        return back()->with('success', "Konfigurasi Layanan Mail ({$driverLabel}) dan template pesan berhasil disimpan di Pengaturan Layanan.");
    }

    /**
     * Uji Kirim Email Pratinjau Template (Verifikasi Email atau Reset Password)
     */
    public function testMailTemplate(Request $request): JsonResponse
    {
        $type = $request->input('type', 'verification');
        $targetEmail = trim((string) $request->input('target_email', ''));
        $templateData = (array) $request->input('template', []);

        if (empty($targetEmail)) {
            return response()->json([
                'success' => false,
                'message' => 'Alamat email tujuan uji kirim template wajib diisi.',
            ], 422);
        }

        try {
            \App\Services\MailConfigService::applyConfig();

            $variables = [
                'nama' => auth()->user()?->nama_lengkap ?? (auth()->user()?->nama ?? 'Pengguna Uji SIPEGE'),
                'email' => $targetEmail,
                'link_aksi' => url('/'),
                'link_verifikasi' => url('/verify-email/demo-sample-link'),
                'link_reset' => url('/reset-password/demo-token?email=' . urlencode($targetEmail)),
                'nama_aplikasi' => 'SIPEGE SPPG',
                'waktu_kedaluwarsa' => '60 menit',
            ];

            $subject = \App\Services\MailConfigService::interpolate($templateData['subject'] ?? 'Pratinjau Template Email SIPEGE', $variables);
            $heading = \App\Services\MailConfigService::interpolate($templateData['heading'] ?? 'Uji Tampilan Email SIPEGE', $variables);
            $subheading = \App\Services\MailConfigService::interpolate($templateData['subheading'] ?? 'Sistem Pengelolaan SPPG - Badan Gizi Nasional', $variables);
            $greeting = \App\Services\MailConfigService::interpolate($templateData['greeting'] ?? 'Halo {nama},', $variables);
            $body = \App\Services\MailConfigService::interpolate($templateData['body'] ?? 'Ini adalah contoh isi pesan email yang telah dipoles.', $variables);
            $buttonText = \App\Services\MailConfigService::interpolate($templateData['button_text'] ?? 'Tombol Aksi Uji', $variables);
            $footerNote = \App\Services\MailConfigService::interpolate($templateData['footer_note'] ?? 'Catatan keamanan uji.', $variables);

            \Illuminate\Support\Facades\Mail::send('emails.auth_notification', [
                'heading' => $heading,
                'subheading' => $subheading,
                'greeting' => $greeting,
                'body' => $body,
                'actionUrl' => $variables['link_aksi'],
                'buttonText' => $buttonText,
                'footerNote' => $footerNote,
            ], function ($m) use ($targetEmail, $subject) {
                $m->to($targetEmail)->subject('[UJI TEMPLATE] ' . $subject);
            });

            return response()->json([
                'success' => true,
                'message' => "Email uji template ({$type}) berhasil dikirimkan ke {$targetEmail}. Silakan cek kotak masuk email Anda!",
            ]);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning("Gagal mengirim email uji template: " . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => "Gagal mengirim email: " . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Uji Koneksi Mailer (Autentikasi Google SMTP atau Uji Kirim Email)
     */
    public function testMail(Request $request): JsonResponse
    {
        $driver = $request->input('driver', 'smtp');

        if ($driver === 'smtp') {
            $existingMail = PengaturanLayanan::getKategori('mail');
            $storedMailPass = (string) ($existingMail?->konfigurasi['password'] ?? '');
            $host = trim((string) $request->input('host', 'smtp.gmail.com')) ?: 'smtp.gmail.com';
            $port = (int) $request->input('port', 587);
            $encryption = trim((string) $request->input('encryption', 'tls')) ?: 'tls';
            $username = trim((string) $request->input('username', ''));
            $password = self::resolveIncomingSecret($request->input('password', ''), $storedMailPass);
            $fromAddress = trim((string) $request->input('from_address', '')) ?: $username;
            $fromName = trim((string) $request->input('from_name', 'SIPEGE SPPG')) ?: 'SIPEGE SPPG';
            $sendRealEmail = (bool) $request->input('send_real_email', false);

            if (empty($username) || empty($password)) {
                return response()->json([
                    'success' => false,
                    'status' => 'gagal',
                    'message' => 'Alamat email Google dan Sandi Aplikasi (Google App Password) wajib diisi.',
                ], 422);
            }

            if ($port < 1 || $port > 65535 || !in_array(strtolower($encryption), ['tls', 'ssl', 'starttls', 'none'], true)) {
                return response()->json([
                    'success' => false,
                    'status' => 'gagal',
                    'message' => 'Port atau mode enkripsi SMTP tidak valid.',
                ], 422);
            }

            try {
                self::assertSafeNetworkTarget($host, false, false);
            } catch (\InvalidArgumentException $e) {
                return response()->json([
                    'success' => false,
                    'status' => 'gagal',
                    'message' => $e->getMessage(),
                ], 422);
            }

            try {
                $isSsl = ($encryption === 'ssl' || $port === 465);
                $transport = new EsmtpTransport($host, $port, $isSsl);
                $transport->setUsername($username);
                $transport->setPassword($password);

                $start = microtime(true);
                // Handshake & Autentikasi dengan server Google SMTP
                $transport->start();
                $latency = round((microtime(true) - $start) * 1000, 2);

                if ($sendRealEmail && !empty($fromAddress)) {
                    $mailer = new Mailer($transport);
                    $email = (new Email())
                        ->from(new Address($fromAddress, $fromName))
                        ->to(new Address($username))
                        ->subject('Uji Koneksi Layanan Email SIPEGE')
                        ->text("Halo,\n\nEmail ini dikirim secara otomatis untuk menguji konfigurasi Google SMTP pada sistem SIPEGE.\n\nWaktu verifikasi: " . \App\Support\WitaDateFormatter::dateTime(\App\Support\WitaDateFormatter::now(), 'd M Y, H:i:s') . "\nStatus: Autentikasi SMTP Berhasil Terhubung.\n\nSalam,\nSIPEGE SPPG");

                    $mailer->send($email);
                    $transport->stop();
                    MailConfigService::recordSentEmail('smtp');

                    $msg = "Autentikasi Google SMTP ({$username}) sukses dan email uji berhasil terkirim ke {$username} (Latency: {$latency} ms)!";
                } else {
                    $transport->stop();
                    $msg = "Autentikasi Google SMTP ({$username}) sukses terhubung ke {$host}:{$port} (Latency: {$latency} ms)!";
                }

                PengaturanLayanan::updateOrCreate(
                    ['kategori' => 'mail'],
                    [
                        'driver' => 'smtp',
                        'status_koneksi' => 'terhubung',
                        'last_tested_at' => now(),
                        'pesan_koneksi' => $msg,
                    ]
                );

                return response()->json([
                    'success' => true,
                    'status' => 'terhubung',
                    'latency_ms' => $latency,
                    'message' => $msg,
                    'tested_at' => \App\Support\WitaDateFormatter::dateTime(\App\Support\WitaDateFormatter::now(), 'd M Y, H:i:s'),
                ]);
            } catch (\Throwable $e) {
                $errMsg = $e->getMessage();
                Log::warning("Test Google SMTP Error: " . $errMsg);

                PengaturanLayanan::updateOrCreate(
                    ['kategori' => 'mail'],
                    [
                        'driver' => 'smtp',
                        'status_koneksi' => 'gagal',
                        'last_tested_at' => now(),
                        'pesan_koneksi' => "Gagal terhubung ke Google SMTP: " . $errMsg,
                    ]
                );

                return response()->json([
                    'success' => false,
                    'status' => 'gagal',
                    'latency_ms' => 0,
                    'message' => 'Gagal terhubung ke server SMTP. Periksa host, port, dan sandi aplikasi Anda.',
                    'tested_at' => \App\Support\WitaDateFormatter::dateTime(\App\Support\WitaDateFormatter::now(), 'd M Y, H:i:s'),
                ], 500);
            }
        }

        // Mode Log Simulasi
        try {
            Log::info("Uji simulasi mailer log SIPEGE pada " . now());

            PengaturanLayanan::updateOrCreate(
                ['kategori' => 'mail'],
                [
                    'driver' => 'log',
                    'status_koneksi' => 'terhubung',
                    'last_tested_at' => now(),
                    'pesan_koneksi' => "Driver simulasi log aktif. Email dicatat ke storage/logs/laravel.log tanpa pengiriman eksternal.",
                ]
            );

            return response()->json([
                'success' => true,
                'status' => 'terhubung',
                'latency_ms' => 0.5,
                'message' => "Driver email lokal (Log Simulasi) aktif dan siap digunakan untuk pencatatan email.",
                'tested_at' => \App\Support\WitaDateFormatter::dateTime(\App\Support\WitaDateFormatter::now(), 'd M Y, H:i:s'),
            ]);
        } catch (\Throwable $e) {
            Log::warning('Gagal menguji mailer log: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'status' => 'gagal',
                'latency_ms' => 0,
                'message' => 'Gagal menguji driver email lokal.',
                'tested_at' => \App\Support\WitaDateFormatter::dateTime(\App\Support\WitaDateFormatter::now(), 'd M Y, H:i:s'),
            ], 500);
        }
    }

    /**
     * Simpan / Perbarui Pengaturan Kunci API untuk platform tertentu (Tab AI)
     * Bersifat global untuk seluruh sistem.
     */
    public function updateAi(Request $request): RedirectResponse
    {
        $user = $request->user();
        $unitSppg = $user?->getCachedUnitSppg();
        $unitId = $unitSppg?->id;

        $validated = $request->validate([
            'provider' => ['required', 'string', 'max:50'],
            'api_key' => ['nullable', 'string', 'max:500'],
            'model' => ['required', 'string', 'max:150'],
            'is_active' => ['required', 'boolean'],
            'status_koneksi' => ['nullable', 'string', 'max:30'],
            'pesan_koneksi' => ['nullable', 'string'],
        ]);

        $provider = strtolower(trim($validated['provider']));
        $isActive = (bool) $validated['is_active'];
        $existingApi = PengaturanApi::where('unit_sppg_id', $unitId)
            ->where('provider', $provider)
            ->first();
        $resolvedApiKey = self::resolveIncomingSecret($validated['api_key'] ?? '', $existingApi?->api_key);

        if ($isActive) {
            PengaturanApi::where('provider', '!=', $provider)
                ->update(['is_active' => false]);
        }

        $updateData = [
            'api_key' => $resolvedApiKey,
            'model' => trim($validated['model'] ?? 'auto'),
            'is_active' => $isActive,
        ];

        if (isset($validated['status_koneksi'])) {
            $updateData['status_koneksi'] = $validated['status_koneksi'];
            $updateData['last_tested_at'] = now();
        }
        if (isset($validated['pesan_koneksi'])) {
            $updateData['pesan_koneksi'] = $validated['pesan_koneksi'];
        }

        PengaturanApi::updateOrCreate(
            [
                'unit_sppg_id' => $unitId,
                'provider' => $provider,
            ],
            $updateData
        );

        $providerName = AiResiduService::PROVIDERS[$provider]['name'] ?? strtoupper($provider);
        return back()->with('success', "Pengaturan Layanan AI ({$providerName}) berhasil disimpan secara global.");
    }

    /**
     * Uji Koneksi & Ambil Daftar Model secara Realtime dari platform AI
     */
    public function testKoneksiAi(Request $request, AiResiduService $aiService): JsonResponse
    {
        $user = $request->user();
        $unitSppg = $user?->getCachedUnitSppg();
        $unitId = $unitSppg?->id;

        $provider = strtolower(trim((string) $request->input('provider', 'gemini')));
        $existingApi = PengaturanApi::where('unit_sppg_id', $unitId)
            ->where('provider', $provider)
            ->first();
        $apiKey = self::resolveIncomingSecret($request->input('api_key', ''), $existingApi?->api_key);
        $selectedModel = trim((string) $request->input('model', ''));

        if (empty($apiKey)) {
            return response()->json([
                'success' => false,
                'status' => 'gagal',
                'provider' => $provider,
                'message' => 'API Key belum diisi. Silakan masukkan token platform terlebih dahulu.',
                'models' => [],
            ], 422);
        }

        $result = $aiService->testConnection($provider, $apiKey, $selectedModel);

        try {
            PengaturanApi::updateOrCreate(
                [
                    'unit_sppg_id' => $unitId,
                    'provider' => $provider,
                ],
                [
                    'api_key' => $apiKey,
                    'model' => $selectedModel ?: ($result['models'][0]['id'] ?? 'auto'),
                    'status_koneksi' => $result['status'],
                    'last_tested_at' => now(),
                    'pesan_koneksi' => $result['message'],
                ]
            );
        } catch (\Throwable $e) {
            Log::warning("Auto-save AI test connection error: " . $e->getMessage());
        }

        return response()->json($result);
    }

    /**
     * Simpan & Terapkan Konfigurasi Database (Lokal vs Cloud)
     */
    public function updateDatabase(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'active_target' => ['required', 'string', 'in:local,cloud'],
            'cloud' => ['required', 'array'],
            'cloud.driver' => ['required', 'string', 'in:pgsql,mysql,mariadb,sqlite'],
            'cloud.host' => ['required', 'string'],
            'cloud.port' => ['required', 'numeric'],
            'cloud.database' => ['required', 'string'],
            'cloud.username' => ['nullable', 'string'],
            'cloud.password' => ['nullable', 'string'],
            'cloud.sslmode' => ['nullable', 'string'],
            'local' => ['required', 'array'],
            'local.driver' => ['required', 'string', 'in:pgsql,mysql,mariadb,sqlite'],
            'local.host' => ['required', 'string'],
            'local.port' => ['required', 'numeric'],
            'local.database' => ['required', 'string'],
            'local.username' => ['nullable', 'string'],
            'local.password' => ['nullable', 'string'],
            'local.sslmode' => ['nullable', 'string'],
        ]);

        $activeTarget = $validated['active_target'];
        $cloudConfig = $validated['cloud'];
        $localConfig = $validated['local'];

        try {
            $cloudConfig['host'] = self::sanitizeDsnToken((string) ($cloudConfig['host'] ?? ''), 'cloud.host');
            $cloudConfig['database'] = self::sanitizeDsnToken((string) ($cloudConfig['database'] ?? ''), 'cloud.database');
            if ($cloudConfig['driver'] !== 'sqlite') {
                self::assertSafeNetworkTarget($cloudConfig['host'], false, false);
            }
            $localConfig['host'] = self::sanitizeDsnToken((string) ($localConfig['host'] ?? ''), 'local.host');
            $localConfig['database'] = self::sanitizeDsnToken((string) ($localConfig['database'] ?? ''), 'local.database');
            if ($localConfig['driver'] !== 'sqlite') {
                self::assertSafeNetworkTarget($localConfig['host'], true, false);
            }
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['cloud.host' => $e->getMessage()]);
        }

        $dbConfigFile = storage_path('app/database_config.json');
        $prevDbConfig = file_exists($dbConfigFile) ? (json_decode(file_get_contents($dbConfigFile), true) ?: []) : [];
        $prevCloudPass = DatabaseConfigService::decryptSecret((string) ($prevDbConfig['cloud']['password'] ?? ''));
        $prevLocalPass = DatabaseConfigService::decryptSecret((string) ($prevDbConfig['local']['password'] ?? ''));
        $fallbackPass = (string) config('database.connections.' . config('database.default', 'pgsql') . '.password', '');

        $cloudPlainPass = self::resolveIncomingSecret($cloudConfig['password'] ?? '', $prevCloudPass !== '' ? $prevCloudPass : $fallbackPass);
        $localPlainPass = self::resolveIncomingSecret($localConfig['password'] ?? '', $prevLocalPass);

        $cloudForDb = array_merge($cloudConfig, ['password' => $cloudPlainPass]);
        $localForDb = array_merge($localConfig, ['password' => $localPlainPass]);
        $cloudForJson = array_merge($cloudConfig, ['password' => DatabaseConfigService::encryptSecret($cloudPlainPass)]);
        $localForJson = array_merge($localConfig, ['password' => DatabaseConfigService::encryptSecret($localPlainPass)]);

        // 1. Simpan salinan konfigurasi lokal dan cloud ke storage file JSON dengan password terenkripsi
        @file_put_contents($dbConfigFile, json_encode([
            'active_target' => $activeTarget,
            'cloud' => $cloudForJson,
            'local' => $localForJson,
            'updated_at' => now()->toIso8601String(),
        ], JSON_PRETTY_PRINT));
        @chmod($dbConfigFile, 0600);

        // 2. Simpan juga ke PengaturanLayanan jika koneksi database aktif
        try {
            PengaturanLayanan::updateOrCreate(
                ['kategori' => 'database'],
                [
                    'driver' => $activeTarget,
                    'konfigurasi' => [
                        'active_target' => $activeTarget,
                        'cloud' => $cloudForDb,
                        'local' => $localForDb,
                    ],
                    'is_active' => true,
                ]
            );
        } catch (\Throwable $e) {
            Log::warning("Gagal menyimpan database config ke tabel pengaturan_layanans: " . $e->getMessage());
        }

        // 3. Terapkan konfigurasi target terpilih langsung dari Pengaturan Layanan (tanpa tulis ulang .env)
        DatabaseConfigService::applyConfig(true);

        $targetLabel = $activeTarget === 'cloud' ? 'Cloud (Supabase)' : 'Lokal (Server)';
        return back()->with('success', "Konfigurasi Database {$targetLabel} berhasil disimpan di Pengaturan Layanan.");
    }

    /**
     * Ekspor seluruh konfigurasi layanan (Database, Storage, Mail, AI) sebagai berkas JSON.
     */
    public function exportConfig(Request $request): \Symfony\Component\HttpFoundation\Response
    {
        $dbConfigFile = storage_path('app/database_config.json');
        $dbJson = file_exists($dbConfigFile)
            ? (json_decode((string) file_get_contents($dbConfigFile), true) ?: null)
            : null;
        if (!$dbJson) {
            $dbRecord = PengaturanLayanan::getKategori('database');
            $dbJson = $dbRecord?->konfigurasi ?? null;
        }
        if (is_array($dbJson)) {
            foreach (['cloud', 'local'] as $targetKey) {
                if (isset($dbJson[$targetKey]) && is_array($dbJson[$targetKey])) {
                    $dbJson[$targetKey]['has_password'] = !empty($dbJson[$targetKey]['password']);
                    $dbJson[$targetKey]['password'] = '';
                }
            }
        }

        $storageRecord = PengaturanLayanan::getKategori('storage');
        $mailRecord = PengaturanLayanan::getKategori('mail');
        $fatsecretRecord = PengaturanLayanan::getKategori('fatsecret');

        $redactConfig = static function (?array $cfg, array $secretKeys): array {
            $arr = (array) ($cfg ?? []);
            foreach ($secretKeys as $sk) {
                if (array_key_exists($sk, $arr)) {
                    $arr['has_' . $sk] = !empty($arr[$sk]);
                    $arr[$sk] = '';
                }
            }
            return $arr;
        };

        $aiRecords = PengaturanApi::query()
            ->orderBy('id')
            ->get()
            ->map(fn ($cfg) => [
                'provider' => $cfg->provider,
                'api_key' => '',
                'has_api_key' => !empty($cfg->api_key),
                'model' => $cfg->model ?: 'auto',
                'is_active' => (bool) $cfg->is_active,
            ])
            ->values()
            ->all();

        $payload = [
            'meta' => [
                'app' => 'SIPEGE',
                'format' => 'sipege-layanan-config',
                'version' => 2,
                'secrets_redacted' => true,
                'exported_at' => now()->toIso8601String(),
                'exported_by' => $request->user()?->email,
            ],
            'database' => $dbJson,
            'storage' => $storageRecord ? [
                'driver' => $storageRecord->driver,
                'is_active' => (bool) $storageRecord->is_active,
                'konfigurasi' => $redactConfig($storageRecord->konfigurasi, ['secret_access_key']),
            ] : null,
            'mail' => $mailRecord ? [
                'driver' => $mailRecord->driver,
                'is_active' => (bool) $mailRecord->is_active,
                'konfigurasi' => $redactConfig($mailRecord->konfigurasi, ['password']),
            ] : null,
            'fatsecret' => $fatsecretRecord ? [
                'driver' => $fatsecretRecord->driver ?: 'oauth2',
                'is_active' => (bool) $fatsecretRecord->is_active,
                'konfigurasi' => $redactConfig($fatsecretRecord->konfigurasi, ['client_secret']),
            ] : null,
            'ai' => $aiRecords,
        ];

        $filename = 'sipege-layanan-config-' . now()->format('Y-m-d-His') . '.json';

        return response()->json(
            $payload,
            200,
            ['Content-Disposition' => 'attachment; filename="' . $filename . '"'],
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        );
    }

    /**
     * Impor dan terapkan seluruh konfigurasi layanan (Database, Storage, Mail, AI) dari berkas JSON.
     */
    public function importConfig(Request $request): RedirectResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:json,txt', 'max:2048'],
        ]);

        $raw = (string) file_get_contents($request->file('file')->getRealPath());
        $data = json_decode($raw, true);

        if (!is_array($data) || (!isset($data['database']) && !isset($data['storage']) && !isset($data['mail']) && !isset($data['fatsecret']) && !isset($data['ai']))) {
            return back()->withErrors([
                'file' => 'Berkas JSON tidak valid atau tidak memuat konfigurasi layanan SIPEGE.',
            ]);
        }

        $importedSections = [];

        if (!empty($data['database']) && is_array($data['database'])) {
            $cloud = is_array($data['database']['cloud'] ?? null) ? $data['database']['cloud'] : [];
            $local = is_array($data['database']['local'] ?? null) ? $data['database']['local'] : [];

            $dbFilePath = storage_path('app/database_config.json');
            $prevDb = is_file($dbFilePath) ? (json_decode((string) file_get_contents($dbFilePath), true) ?: []) : [];

            $sanitizeDbEntry = static function (array $cfg, bool $allowLoopback, string $prevStoredPass): array {
                $driver = in_array((string) ($cfg['driver'] ?? 'pgsql'), ['pgsql', 'mysql', 'mariadb', 'sqlite'], true)
                    ? (string) $cfg['driver']
                    : 'pgsql';
                $host = self::sanitizeDsnToken((string) ($cfg['host'] ?? ''), 'host');
                if ($driver !== 'sqlite') {
                    self::assertSafeNetworkTarget($host, $allowLoopback, false);
                }
                $port = max(1, min(65535, (int) ($cfg['port'] ?? ($driver === 'pgsql' ? 5432 : 3306))));
                $database = self::sanitizeDsnToken((string) ($cfg['database'] ?? 'postgres'), 'database');
                $sslmode = in_array((string) ($cfg['sslmode'] ?? 'prefer'), ['disable', 'allow', 'prefer', 'require', 'verify-ca', 'verify-full'], true)
                    ? (string) $cfg['sslmode']
                    : 'prefer';
                $plainPass = self::resolveIncomingSecret($cfg['password'] ?? '', DatabaseConfigService::decryptSecret($prevStoredPass));

                return [
                    'driver' => $driver,
                    'host' => $host,
                    'port' => $port,
                    'database' => $database,
                    'username' => trim((string) ($cfg['username'] ?? '')),
                    'password' => $plainPass,
                    'sslmode' => $sslmode,
                ];
            };

            try {
                $cloudEntry = $sanitizeDbEntry($cloud, false, (string) ($prevDb['cloud']['password'] ?? ''));
                $localEntry = $sanitizeDbEntry($local, true, (string) ($prevDb['local']['password'] ?? ''));
            } catch (\InvalidArgumentException $e) {
                return back()->withErrors(['file' => $e->getMessage()]);
            }

            $cloudJson = array_merge($cloudEntry, ['password' => DatabaseConfigService::encryptSecret($cloudEntry['password'])]);
            $localJson = array_merge($localEntry, ['password' => DatabaseConfigService::encryptSecret($localEntry['password'])]);

            $activeTargetImported = ($data['database']['active_target'] ?? '') === 'local' ? 'local' : 'cloud';
            @file_put_contents($dbFilePath, json_encode([
                'active_target' => $activeTargetImported,
                'cloud' => $cloudJson,
                'local' => $localJson,
                'updated_at' => now()->toIso8601String(),
            ], JSON_PRETTY_PRINT));
            @chmod($dbFilePath, 0600);

            try {
                PengaturanLayanan::updateOrCreate(
                    ['kategori' => 'database'],
                    [
                        'driver' => $activeTargetImported,
                        'konfigurasi' => [
                            'active_target' => $activeTargetImported,
                            'cloud' => $cloudEntry,
                            'local' => $localEntry,
                        ],
                        'is_active' => true,
                    ]
                );
            } catch (\Throwable $e) {
                Log::warning('Import database config ke tabel pengaturan_layanans gagal: ' . $e->getMessage());
            }

            DatabaseConfigService::applyConfig(true);
            $importedSections[] = 'Database';
        }

        if (!empty($data['storage']) && is_array($data['storage'])) {
            $stDriver = ($data['storage']['driver'] ?? '') === 'cloud' ? 'cloud' : 'local';
            $existingSt = PengaturanLayanan::getKategori('storage');
            $stCfg = (array) ($data['storage']['konfigurasi'] ?? []);
            if ($stDriver === 'cloud' && !empty($stCfg['endpoint'])) {
                try {
                    self::assertSafeNetworkTarget((string) $stCfg['endpoint'], false, true);
                } catch (\InvalidArgumentException $e) {
                    return back()->withErrors(['file' => $e->getMessage()]);
                }
            }
            $stCfg['secret_access_key'] = self::resolveIncomingSecret($stCfg['secret_access_key'] ?? '', (string) ($existingSt?->konfigurasi['secret_access_key'] ?? ''));
            PengaturanLayanan::updateOrCreate(
                ['kategori' => 'storage'],
                [
                    'driver' => $stDriver,
                    'konfigurasi' => $stCfg,
                    'is_active' => (bool) ($data['storage']['is_active'] ?? true),
                ]
            );
            StorageConfigService::applyConfig(true);
            $importedSections[] = 'Storage';
        }

        if (!empty($data['mail']) && is_array($data['mail'])) {
            $mailDriver = ($data['mail']['driver'] ?? '') === 'smtp' ? 'smtp' : 'log';
            $existingMail = PengaturanLayanan::getKategori('mail');
            $mailConfig = (array) ($data['mail']['konfigurasi'] ?? []);
            if ($mailDriver === 'smtp' && !empty($mailConfig['host'])) {
                try {
                    self::assertSafeNetworkTarget((string) $mailConfig['host'], false, false);
                } catch (\InvalidArgumentException $e) {
                    return back()->withErrors(['file' => $e->getMessage()]);
                }
            }
            $mailConfig['password'] = self::resolveIncomingSecret($mailConfig['password'] ?? '', (string) ($existingMail?->konfigurasi['password'] ?? ''));
            if (empty($mailConfig['usage']) && !empty($existingMail?->konfigurasi['usage'])) {
                $mailConfig['usage'] = $existingMail->konfigurasi['usage'];
            }
            PengaturanLayanan::updateOrCreate(
                ['kategori' => 'mail'],
                [
                    'driver' => $mailDriver,
                    'konfigurasi' => $mailConfig,
                    'is_active' => (bool) ($data['mail']['is_active'] ?? true),
                ]
            );
            MailConfigService::applyConfig();
            $importedSections[] = 'Mail';
        }

        if (!empty($data['ai']) && is_array($data['ai'])) {
            $user = $request->user();
            $unitId = $user?->getCachedUnitSppg()?->id;
            $aiCount = 0;

            foreach ($data['ai'] as $entry) {
                if (!is_array($entry) || empty($entry['provider'])) {
                    continue;
                }
                $provider = strtolower(trim((string) $entry['provider']));
                $existingAi = PengaturanApi::where('provider', $provider)->first();
                $targetUnitId = $existingAi ? $existingAi->unit_sppg_id : $unitId;
                $resolvedKey = self::resolveIncomingSecret($entry['api_key'] ?? '', (string) ($existingAi?->api_key ?? ''));

                PengaturanApi::updateOrCreate(
                    [
                        'unit_sppg_id' => $targetUnitId,
                        'provider' => $provider,
                    ],
                    [
                        'api_key' => $resolvedKey,
                        'model' => trim((string) ($entry['model'] ?? 'auto')) ?: 'auto',
                        'is_active' => (bool) ($entry['is_active'] ?? false),
                    ]
                );
                $aiCount++;
            }

            if ($aiCount > 0) {
                $importedSections[] = "AI ({$aiCount} provider)";
            }
        }

        if (!empty($data['fatsecret']) && is_array($data['fatsecret'])) {
            $fsConf = (array) ($data['fatsecret']['konfigurasi'] ?? []);
            $existingFs = PengaturanLayanan::getKategori('fatsecret');
            PengaturanLayanan::updateOrCreate(
                ['kategori' => 'fatsecret'],
                [
                    'driver' => trim((string) ($data['fatsecret']['driver'] ?? 'oauth2')) ?: 'oauth2',
                    'konfigurasi' => [
                        'client_id' => trim((string) ($fsConf['client_id'] ?? '')),
                        'client_secret' => self::resolveIncomingSecret($fsConf['client_secret'] ?? '', (string) ($existingFs?->konfigurasi['client_secret'] ?? '')),
                    ],
                    'is_active' => (bool) ($data['fatsecret']['is_active'] ?? true),
                ]
            );
            FatSecretService::clearTokenCache();
            $importedSections[] = 'FatSecret';
        }

        if (empty($importedSections)) {
            return back()->withErrors([
                'file' => 'Tidak ada bagian konfigurasi layanan yang valid ditemukan pada berkas tersebut.',
            ]);
        }

        $summaryLabel = implode(', ', $importedSections);
        return back()->with('success', "Berhasil mengimpor dan menerapkan konfigurasi: {$summaryLabel}.");
    }

    /**
     * Simpan / Perbarui Konfigurasi FatSecret Platform API (Gizi)
     */
    public function updateFatsecret(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'is_active' => ['required', 'boolean'],
            'client_id' => ['nullable', 'string', 'max:150'],
            'client_secret' => ['nullable', 'string', 'max:250'],
            'status_koneksi' => ['nullable', 'string', 'max:30'],
            'pesan_koneksi' => ['nullable', 'string'],
        ]);

        $existing = PengaturanLayanan::getKategori('fatsecret');
        $storedSecret = (string) ($existing?->konfigurasi['client_secret'] ?? '');

        $clientId = trim((string) ($validated['client_id'] ?? ''));
        $clientSecret = self::resolveIncomingSecret($validated['client_secret'] ?? '', $storedSecret);
        $isActive = (bool) $validated['is_active'];

        if ($isActive && ($clientId === '' || $clientSecret === '')) {
            return back()->withErrors([
                'client_id' => 'Client ID dan Client Secret wajib diisi saat layanan FatSecret API diaktifkan.',
            ]);
        }

        $updateData = [
            'driver' => 'oauth2',
            'konfigurasi' => [
                'client_id' => $clientId,
                'client_secret' => $clientSecret,
            ],
            'is_active' => $isActive,
        ];

        if (isset($validated['status_koneksi'])) {
            $updateData['status_koneksi'] = $validated['status_koneksi'];
            $updateData['last_tested_at'] = now();
        }
        if (isset($validated['pesan_koneksi'])) {
            $updateData['pesan_koneksi'] = $validated['pesan_koneksi'];
        }

        PengaturanLayanan::updateOrCreate(
            ['kategori' => 'fatsecret'],
            $updateData
        );

        FatSecretService::clearTokenCache();

        $label = $isActive ? 'diaktifkan dan disimpan' : 'dinonaktifkan (menggunakan katalog lokal)';
        return back()->with('success', "Konfigurasi FatSecret API berhasil {$label}.");
    }

    /**
     * Uji Koneksi Live OAuth 2.0 & Search API FatSecret
     */
    public function testFatsecret(Request $request, FatSecretService $fatSecretService): JsonResponse
    {
        $existing = PengaturanLayanan::getKategori('fatsecret');
        $storedCid = trim((string) ($existing?->konfigurasi['client_id'] ?? ''));
        $storedSecret = trim((string) ($existing?->konfigurasi['client_secret'] ?? ''));

        $clientId = trim((string) $request->input('client_id', '')) ?: $storedCid;
        $clientSecret = self::resolveIncomingSecret($request->input('client_secret', ''), $storedSecret);

        if ($clientId === '' || $clientSecret === '') {
            return response()->json([
                'success' => false,
                'status' => 'gagal',
                'message' => 'Harap lengkapi Client ID dan Client Secret FatSecret terlebih dahulu.',
                'tested_at' => \App\Support\WitaDateFormatter::dateTime(\App\Support\WitaDateFormatter::now(), 'd M Y, H:i:s'),
            ], 422);
        }

        try {
            $start = microtime(true);
            $token = $fatSecretService->getAccessToken($clientId, $clientSecret);
            if (!$token) {
                $failMsg = 'Gagal otentikasi OAuth 2.0 ke FatSecret. Periksa kembali Client ID & Client Secret Anda.';
                if ($existing) {
                    $existing->update([
                        'status_koneksi' => 'gagal',
                        'pesan_koneksi' => $failMsg,
                        'last_tested_at' => now(),
                    ]);
                }

                return response()->json([
                    'success' => false,
                    'status' => 'gagal',
                    'message' => $failMsg,
                    'tested_at' => \App\Support\WitaDateFormatter::dateTime(\App\Support\WitaDateFormatter::now(), 'd M Y, H:i:s'),
                ], 422);
            }

            $res = \Illuminate\Support\Facades\Http::withToken($token)
                ->timeout(12)
                ->get('https://platform.fatsecret.com/rest/server.api', [
                    'method' => 'foods.search',
                    'search_expression' => 'ayam',
                    'format' => 'json',
                    'max_results' => 1,
                ]);
            $latency = round((microtime(true) - $start) * 1000, 2);
            $json = $res->json();

            if (isset($json['error'])) {
                $code = (int) ($json['error']['code'] ?? 0);
                $errMsg = (string) ($json['error']['message'] ?? 'Kesalahan API FatSecret.');
                if ($code === 21) {
                    preg_match("/'([0-9\.]+)'/", $errMsg, $m);
                    $ip = $m[1] ?? '';
                    $ipHint = $ip ? " (IP server terdeteksi: {$ip})" : '';
                    $failMsg = "OAuth berhasil, tetapi FatSecret memblokir akses karena IP Restriction{$ipHint}. Tambahkan IP server di menu App Settings > IP Restrictions pada platform.fatsecret.com.";
                } else {
                    $failMsg = "OAuth berhasil, namun API mengembalikan error [{$code}]: {$errMsg}";
                }

                if ($existing) {
                    $existing->update([
                        'status_koneksi' => 'gagal',
                        'pesan_koneksi' => $failMsg,
                        'last_tested_at' => now(),
                    ]);
                }

                return response()->json([
                    'success' => false,
                    'status' => 'gagal',
                    'latency_ms' => $latency,
                    'message' => $failMsg,
                    'tested_at' => \App\Support\WitaDateFormatter::dateTime(\App\Support\WitaDateFormatter::now(), 'd M Y, H:i:s'),
                ], 422);
            }

            $okMsg = "Koneksi FatSecret Platform API terhubung (OAuth 2.0 & Search aktif, latency {$latency} ms).";
            if ($existing) {
                $existing->update([
                    'status_koneksi' => 'terhubung',
                    'pesan_koneksi' => $okMsg,
                    'last_tested_at' => now(),
                ]);
            }

            return response()->json([
                'success' => true,
                'status' => 'terhubung',
                'latency_ms' => $latency,
                'message' => $okMsg,
                'tested_at' => \App\Support\WitaDateFormatter::dateTime(\App\Support\WitaDateFormatter::now(), 'd M Y, H:i:s'),
            ]);
        } catch (\Throwable $e) {
            Log::warning('FatSecret API test error: ' . $e->getMessage());
            $errMsg = 'Gagal terhubung ke FatSecret API. Periksa Client ID, Client Secret, dan konektivitas server.';
            if ($existing) {
                $existing->update([
                    'status_koneksi' => 'gagal',
                    'pesan_koneksi' => $errMsg,
                    'last_tested_at' => now(),
                ]);
            }

            return response()->json([
                'success' => false,
                'status' => 'gagal',
                'message' => $errMsg,
                'tested_at' => \App\Support\WitaDateFormatter::dateTime(\App\Support\WitaDateFormatter::now(), 'd M Y, H:i:s'),
            ], 500);
        }
    }

    /**
     * Uji Koneksi / Ping Database (Mendukung parameter form langsung atau koneksi default sistem)
     */
    public function testDatabase(Request $request): JsonResponse
    {
        $host = trim((string) $request->input('host', ''));

        // Jika user mengoper parameter form, lakukan live test via PDO
        if (!empty($host)) {
            $driver = (string) $request->input('driver', 'pgsql');
            $port = (int) $request->input('port', $driver === 'pgsql' ? 5432 : 3306);
            $database = trim((string) $request->input('database', 'postgres'));
            $username = trim((string) $request->input('username', ''));
            $dbConfigFile = storage_path('app/database_config.json');
            $prevDbConfig = file_exists($dbConfigFile) ? (json_decode(file_get_contents($dbConfigFile), true) ?: []) : [];
            $isLocalHost = in_array(strtolower($host), ['127.0.0.1', 'localhost', '::1', 'db'], true);

            try {
                if (!in_array($driver, ['pgsql', 'mysql', 'mariadb'], true)) {
                    throw new \InvalidArgumentException("Driver {$driver} tidak didukung untuk live test.");
                }
                if ($port < 1 || $port > 65535) {
                    throw new \InvalidArgumentException('Port database tidak valid (1-65535).');
                }
                $safeHost = self::sanitizeDsnToken($host, 'host');
                $safeDatabase = self::sanitizeDsnToken($database, 'database');
                $sslmode = trim((string) $request->input('sslmode', 'prefer'));
                if (!in_array($sslmode, ['disable', 'allow', 'prefer', 'require', 'verify-ca', 'verify-full'], true)) {
                    throw new \InvalidArgumentException('Parameter sslmode tidak valid.');
                }
                self::assertSafeNetworkTarget($safeHost, $isLocalHost, false);
            } catch (\InvalidArgumentException $e) {
                return response()->json([
                    'success' => false,
                    'status' => 'gagal',
                    'latency_ms' => 0,
                    'message' => $e->getMessage(),
                    'tested_at' => \App\Support\WitaDateFormatter::dateTime(\App\Support\WitaDateFormatter::now(), 'd M Y, H:i:s'),
                ], 422);
            }

            $storedDbPass = $isLocalHost
                ? DatabaseConfigService::decryptSecret((string) ($prevDbConfig['local']['password'] ?? ''))
                : DatabaseConfigService::decryptSecret((string) ($prevDbConfig['cloud']['password'] ?? ''));
            if ($storedDbPass === '' && !$isLocalHost) {
                $storedDbPass = (string) config('database.connections.' . config('database.default', 'pgsql') . '.password', '');
            }
            $password = self::resolveIncomingSecret($request->input('password', ''), $storedDbPass);

            try {
                $start = microtime(true);
                if ($driver === 'pgsql') {
                    $dsn = "pgsql:host={$safeHost};port={$port};dbname={$safeDatabase};sslmode={$sslmode}";
                    $pdo = new \PDO($dsn, $username, $password, [
                        \PDO::ATTR_TIMEOUT => 6,
                        \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
                        \PDO::ATTR_EMULATE_PREPARES => DatabaseConfigService::shouldEmulatePgsqlPrepares($safeHost, $port),
                    ]);
                    $latency = round((microtime(true) - $start) * 1000, 2);
                    $v = $pdo->query("SELECT version()")->fetchColumn();
                    $t = $pdo->query("SELECT count(*) FROM information_schema.tables WHERE table_schema = 'public'")->fetchColumn();
                } else {
                    $dsn = "mysql:host={$safeHost};port={$port};dbname={$safeDatabase};charset=utf8mb4";
                    $pdo = new \PDO($dsn, $username, $password, [
                        \PDO::ATTR_TIMEOUT => 6,
                        \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
                    ]);
                    $latency = round((microtime(true) - $start) * 1000, 2);
                    $v = $pdo->query("SELECT VERSION()")->fetchColumn();
                    $t = $pdo->query("SELECT count(*) FROM information_schema.tables WHERE table_schema = DATABASE()")->fetchColumn();
                }

                return response()->json([
                    'success' => true,
                    'status' => 'terhubung',
                    'latency_ms' => $latency,
                    'version' => $v,
                    'tables_count' => (int) $t,
                    'message' => "Koneksi database ({$driver}://{$host}:{$port}) berhasil dihubungi dengan latency {$latency} ms.",
                    'tested_at' => \App\Support\WitaDateFormatter::dateTime(\App\Support\WitaDateFormatter::now(), 'd M Y, H:i:s'),
                ]);
            } catch (\Throwable $e) {
                Log::warning('Test database PDO error: ' . $e->getMessage());
                return response()->json([
                    'success' => false,
                    'status' => 'gagal',
                    'latency_ms' => 0,
                    'version' => null,
                    'tables_count' => 0,
                    'message' => 'Gagal menghubungi server database dengan parameter tersebut.',
                    'tested_at' => \App\Support\WitaDateFormatter::dateTime(\App\Support\WitaDateFormatter::now(), 'd M Y, H:i:s'),
                ], 500);
            }
        }

        // Fallback: Uji koneksi aktif sistem saat ini
        try {
            $start = microtime(true);
            DB::connection()->getPdo();
            $latency = round((microtime(true) - $start) * 1000, 2);

            $dbDefault = config('database.default', 'pgsql');
            $version = 'Active';
            $tablesCount = 0;
            if ($dbDefault === 'pgsql') {
                $v = DB::select("SELECT version()");
                $version = $v[0]->version ?? 'PostgreSQL';
                $tables = DB::select("SELECT count(*) as total FROM information_schema.tables WHERE table_schema = 'public'");
                $tablesCount = (int) ($tables[0]->total ?? 0);
            } elseif ($dbDefault === 'mysql') {
                $v = DB::select("SELECT VERSION() as version");
                $version = $v[0]->version ?? 'MySQL';
                $tables = DB::select("SELECT count(*) as total FROM information_schema.tables WHERE table_schema = DATABASE()");
                $tablesCount = (int) ($tables[0]->total ?? 0);
            }

            return response()->json([
                'success' => true,
                'status' => 'terhubung',
                'latency_ms' => $latency,
                'version' => $version,
                'tables_count' => $tablesCount,
                'message' => "Koneksi database aktif ({$dbDefault}) berhasil dihubungi dengan latency {$latency} ms.",
                'tested_at' => \App\Support\WitaDateFormatter::dateTime(\App\Support\WitaDateFormatter::now(), 'd M Y, H:i:s'),
            ]);
        } catch (\Throwable $e) {
            Log::warning('Test active database error: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'status' => 'gagal',
                'latency_ms' => 0,
                'version' => null,
                'tables_count' => 0,
                'message' => 'Gagal menghubungi koneksi database aktif.',
                'tested_at' => \App\Support\WitaDateFormatter::dateTime(\App\Support\WitaDateFormatter::now(), 'd M Y, H:i:s'),
            ], 500);
        }
    }

    private static function sanitizeDsnToken(string $value, string $field): string
    {
        $clean = trim($value);
        if ($clean === '' || !preg_match('/^[a-zA-Z0-9\.\-_\:\[\]]+$/', $clean)) {
            throw new \InvalidArgumentException("Nilai {$field} mengandung karakter yang tidak diizinkan.");
        }
        return $clean;
    }

    private static function assertSafeNetworkTarget(string $target, bool $allowLoopbackLocal = false, bool $requireHttpsUrl = false): void
    {
        $clean = trim($target);
        if ($clean === '' || preg_match('/[\s;\\\\\x00-\x1f]/', $clean)) {
            throw new \InvalidArgumentException('Host atau endpoint jaringan tidak valid.');
        }

        if ($requireHttpsUrl) {
            $parsed = parse_url($clean);
            if (!is_array($parsed) || strtolower((string) ($parsed['scheme'] ?? '')) !== 'https' || empty($parsed['host'])) {
                throw new \InvalidArgumentException('Endpoint storage harus menggunakan protokol https:// yang valid.');
            }
            $host = (string) $parsed['host'];
        } else {
            $parsed = parse_url(str_contains($clean, '://') ? $clean : 'tcp://' . $clean);
            $host = is_array($parsed) && !empty($parsed['host']) ? (string) $parsed['host'] : $clean;
        }

        $hostLower = strtolower(trim($host, '[]'));
        if ($hostLower === '' || str_ends_with($hostLower, '.internal') || str_ends_with($hostLower, '.local')) {
            throw new \InvalidArgumentException('Host jaringan internal tidak diperbolehkan.');
        }

        if (in_array($hostLower, ['localhost', '127.0.0.1', '::1', 'db'], true)) {
            if ($allowLoopbackLocal) {
                return;
            }
            throw new \InvalidArgumentException('Host loopback lokal tidak diperbolehkan untuk layanan eksternal.');
        }

        $checkIp = static function (string $ip) use ($allowLoopbackLocal): void {
            $ipLower = strtolower($ip);
            if ($ipLower === '0.0.0.0' || $ipLower === '::' || str_starts_with($ipLower, '169.254.') || str_starts_with($ipLower, 'fe80:')) {
                throw new \InvalidArgumentException('Alamat IP metadata/link-local diblokir demi keamanan SSRF.');
            }
            if (str_starts_with($ipLower, '::ffff:')) {
                $mappedV4 = substr($ipLower, 7);
                if (filter_var($mappedV4, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
                    if ($allowLoopbackLocal && $mappedV4 === '127.0.0.1') {
                        return;
                    }
                    if (filter_var($mappedV4, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                        throw new \InvalidArgumentException("Alamat IP privat/tercadang ({$ip}) diblokir demi keamanan SSRF.");
                    }
                }
            }
            if ($allowLoopbackLocal && in_array($ipLower, ['127.0.0.1', '::1'], true)) {
                return;
            }
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                throw new \InvalidArgumentException("Alamat IP privat/tercadang ({$ip}) diblokir demi keamanan SSRF.");
            }
        };

        if (filter_var($hostLower, FILTER_VALIDATE_IP) !== false) {
            $checkIp($hostLower);
            return;
        }

        $dnsRecords = @dns_get_record($hostLower, DNS_A | DNS_AAAA);
        if (is_array($dnsRecords) && !empty($dnsRecords)) {
            foreach ($dnsRecords as $rec) {
                $ip = $rec['ip'] ?? $rec['ipv6'] ?? null;
                if (is_string($ip) && $ip !== '') {
                    $checkIp($ip);
                }
            }
            return;
        }

        $resolvedIps = @gethostbynamel($hostLower);
        if (is_array($resolvedIps)) {
            foreach ($resolvedIps as $ip) {
                $checkIp($ip);
            }
        }
    }

    private static function maskSecret(?string $value): string
    {
        $val = trim((string) $value);
        if ($val === '') {
            return '';
        }
        if (strlen($val) >= 10) {
            return substr($val, 0, 4) . '••••••••' . substr($val, -4);
        }
        return '••••••••';
    }

    private static function resolveIncomingSecret(?string $incoming, ?string $stored): string
    {
        $clean = trim((string) $incoming);
        if ($clean === '' || str_contains($clean, '••••')) {
            return (string) ($stored ?? '');
        }
        return $clean;
    }

    /**
     * Tulis / Perbarui pasangan key=value pada berkas .env sistem
     */
    protected function setEnvValues(array $values): void
    {
        $envPath = base_path('.env');
        if (!file_exists($envPath)) {
            return;
        }

        $envContent = file_get_contents($envPath);

        foreach ($values as $key => $value) {
            $escaped = (str_contains($value, ' ') || str_contains($value, '#') || str_contains($value, '$') || str_contains($value, '"'))
                ? '"' . addcslashes($value, '"\\$') . '"'
                : $value;

            if (preg_match("/^{$key}=.*/m", $envContent)) {
                $envContent = preg_replace("/^{$key}=.*/m", "{$key}={$escaped}", $envContent);
            } else {
                $envContent .= "\n{$key}={$escaped}";
            }
        }

        @file_put_contents($envPath, $envContent);
    }
}
