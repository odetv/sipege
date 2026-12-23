<?php

use App\Models\PengaturanApi;
use App\Models\PengaturanLayanan;
use App\Services\DatabaseConfigService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('pengaturan_apis')) {
            foreach (PengaturanApi::query()->get() as $apiRow) {
                $raw = DB::table('pengaturan_apis')->where('id', $apiRow->id)->value('api_key');
                if (is_string($raw) && $raw !== '') {
                    $plain = $apiRow->api_key;
                    $apiRow->api_key = $plain;
                    $apiRow->save();
                }
            }
        }

        if (Schema::hasTable('pengaturan_layanans')) {
            foreach (PengaturanLayanan::query()->get() as $svcRow) {
                $cfg = $svcRow->konfigurasi;
                if (is_array($cfg) && !empty($cfg)) {
                    $svcRow->konfigurasi = $cfg;
                    $svcRow->save();
                }
            }
        }

        $dbConfigFile = storage_path('app/database_config.json');
        if (is_file($dbConfigFile) && !app()->runningUnitTests()) {
            $parsed = json_decode((string) file_get_contents($dbConfigFile), true);
            if (is_array($parsed)) {
                $changed = false;
                foreach (['cloud', 'local'] as $k) {
                    if (!empty($parsed[$k]['password']) && is_string($parsed[$k]['password']) && !str_starts_with($parsed[$k]['password'], 'enc:')) {
                        $parsed[$k]['password'] = DatabaseConfigService::encryptSecret($parsed[$k]['password']);
                        $changed = true;
                    }
                }
                if ($changed) {
                    @file_put_contents($dbConfigFile, json_encode($parsed, JSON_PRETTY_PRINT));
                    @chmod($dbFile = $dbConfigFile, 0600);
                }
            }
        }
    }

    public function down(): void
    {
        // Enkripsi satu arah yang aman dibiarkan terenkripsi
    }
};
