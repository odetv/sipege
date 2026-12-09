<?php

namespace Tests\Feature;

use App\Models\PengaturanLayanan;
use App\Models\TenantFile;
use App\Models\UnitSppg;
use App\Models\User;
use App\Services\BackupService;
use App\Services\PanganPathResolver;
use App\Services\StorageConfigService;
use App\Services\TenantFileService;
use App\Services\TenantPathResolver;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class StorageAndFileManagementTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropAllTables();

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('nama');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->string('role')->default('member');
            $table->unsignedBigInteger('unit_sppg_id')->nullable();
            $table->string('paket_langganan')->nullable();
            $table->string('status_pembayaran')->nullable();
            $table->timestamp('tgl_berakhir_langganan')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('unit_sppg', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('nama')->nullable();
            $table->string('kode_sppg')->nullable();
            $table->string('id_sppg')->nullable();
            $table->text('alamat_lengkap')->nullable();
            $table->timestamps();
        });

        Schema::create('pengaturan_layanans', function (Blueprint $table) {
            $table->id();
            $table->string('kategori')->unique();
            $table->string('driver')->default('local');
            $table->json('konfigurasi')->nullable();
            $table->boolean('is_active')->default(true);
            $table->string('status_koneksi')->nullable();
            $table->timestamp('last_tested_at')->nullable();
            $table->text('pesan_koneksi')->nullable();
            $table->timestamps();
        });

        $migration = require database_path('migrations/2026_12_01_000001_create_tenant_files_table.php');
        $migration->up();
    }

    private function makeUnitWithOwner(string $paket = User::PAKET_BASIC, string $role = User::ROLE_ADMINISTRATOR): array
    {
        $owner = User::create([
            'nama' => 'Penguji ' . uniqid(),
            'email' => 'test_' . uniqid() . '@sipege.test',
            'email_verified_at' => now(),
            'password' => bcrypt('secret123'),
            'role' => $role,
            'paket_langganan' => $paket,
            'status_pembayaran' => 'lunas',
            'tgl_berakhir_langganan' => now()->addMonth(),
        ]);

        $unit = UnitSppg::create([
            'user_id' => $owner->id,
            'nama' => 'SPPG Test ' . $owner->id,
            'kode_sppg' => '51.08.05.' . rand(1000, 9999),
            'id_sppg' => 'SPPG' . rand(1000, 9999),
            'alamat_lengkap' => 'Jl. Pengujian No. 1',
        ]);

        $owner->update(['unit_sppg_id' => $unit->id]);

        return [$owner->fresh(), $unit];
    }

    public function test_storage_config_service_switches_between_local_and_r2(): void
    {
        StorageConfigService::resetToLocalDisks();
        $this->assertFalse(StorageConfigService::isCloudActive());
        $this->assertSame('local', StorageConfigService::getActiveDriver());

        PengaturanLayanan::create([
            'kategori' => 'storage',
            'driver' => 'cloud',
            'is_active' => true,
            'konfigurasi' => [
                'account_id' => 'demo_acc',
                'access_key_id' => 'AKIA_TEST_KEY',
                'secret_access_key' => 'SECRET_TEST_KEY',
                'bucket' => 'sipege-bucket',
                'region' => 'auto',
                'endpoint' => 'https://demo_acc.r2.cloudflarestorage.com',
                'public_domain' => 'https://cdn.sipege.test',
            ],
        ]);

        StorageConfigService::applyConfig(true);

        $this->assertTrue(StorageConfigService::isCloudActive());
        $this->assertSame('cloud', StorageConfigService::getActiveDriver());
        $this->assertSame('s3', config('filesystems.disks.tenant_private.driver'));
        $this->assertSame('s3', config('filesystems.disks.tenant_public.driver'));
        $this->assertSame('s3', config('filesystems.disks.backups.driver'));

        StorageConfigService::resetToLocalDisks();
    }

    public function test_path_resolvers_find_system_templates_assets_docs_and_pangan_files(): void
    {
        $this->assertNotNull(TenantPathResolver::systemTemplatePath('BNIDIRECT-EXCEL_TEMPLATE_v1.9.6.xls'));
        $this->assertNotNull(TenantPathResolver::systemTemplatePath('Template_Daftar_Relawan_Harian.xlsx'));
        $this->assertNotNull(TenantPathResolver::systemAssetPath('logo', 'BGN_LOGO_MAIN.png'));
        $this->assertNotNull(TenantPathResolver::systemDocDir('sop'));
        $this->assertTrue(is_file(PanganPathResolver::tkpiCsvPath()));
        $this->assertTrue(is_file(PanganPathResolver::nutrisurveyFilePath('indo.fta')));
        $this->assertSame('tenants/unit_42/operasional/keuangan/nota.pdf', TenantPathResolver::tenantPath('bukti_keuangan', '../nota.pdf', 42));
    }

    public function test_tenant_file_upload_deduplication_safe_delete_and_cross_tenant_isolation(): void
    {
        Storage::fake('tenant_private');
        Storage::fake('tenant_public');

        [$userA, $unitA] = $this->makeUnitWithOwner();
        [$userB, $unitB] = $this->makeUnitWithOwner();

        $service = app(TenantFileService::class);
        $this->actingAs($userA);

        $file1 = UploadedFile::fake()->create('nota_belanja.pdf', 25, 'application/pdf');
        $file2 = UploadedFile::fake()->create('salinan_nota.pdf', 25, 'application/pdf');

        // Samakan konten agar SHA-256 identik untuk menguji deduplikasi
        file_put_contents($file2->getRealPath(), file_get_contents($file1->getRealPath()));

        $rec1 = $service->storeUploadedFile($file1, 'bukti_keuangan', ['unit_sppg_id' => $unitA->id]);
        $rec2 = $service->storeUploadedFile($file2, 'bukti_keuangan', ['unit_sppg_id' => $unitA->id]);

        $this->assertSame($rec1->sha256_hash, $rec2->sha256_hash);
        $this->assertSame($rec1->path, $rec2->path);
        $this->assertTrue((bool) ($rec2->metadata['deduplicated'] ?? false));
        Storage::disk('tenant_private')->assertExists($rec1->path);

        // Tenant A bisa akses stream file privatnya
        $this->get($rec1->stream_url)->assertStatus(200);

        // Tenant B dilarang mengakses atau menghapus file privat milik Tenant A
        $this->actingAs($userB);
        $this->get($rec1->stream_url)->assertStatus(403);
        $this->deleteJson(route('api.files.destroy', ['uuid' => $rec1->uuid]))->assertStatus(403);

        // Hapus rec1 -> berkas fisik tetap ada karena rec2 masih memakainya
        $this->actingAs($userA);
        $service->deleteFile($rec1);
        Storage::disk('tenant_private')->assertExists($rec2->path);

        // Hapus rec2 -> sekarang berkas fisik baru ikut terhapus
        $service->deleteFile($rec2);
        Storage::disk('tenant_private')->assertMissing($rec2->path);
    }

    public function test_tenant_quota_is_enforced_based_on_plan(): void
    {
        Storage::fake('tenant_private');
        [$userFree, $unitFree] = $this->makeUnitWithOwner(User::PAKET_FREE);

        $service = app(TenantFileService::class);
        $this->assertSame(100 * 1024 * 1024, $service->getQuotaBytesForUnit($unitFree->id));

        $this->expectException(\RuntimeException::class);
        $service->assertWithinQuota($unitFree->id, 101 * 1024 * 1024);
    }

    public function test_aset_digital_and_petunjuk_tenant_upload_isolation(): void
    {
        Storage::fake('tenant_private');
        Storage::fake('tenant_public');

        [$userA, $unitA] = $this->makeUnitWithOwner();
        [$userB, $unitB] = $this->makeUnitWithOwner();

        $this->actingAs($userA);

        $kopResp = $this->postJson(route('aset-digital.kop-dokumen.upload-logo'), [
            'logo' => UploadedFile::fake()->image('logo_unit_a.png', 200, 200),
            'position' => 'kiri',
        ]);
        $kopResp->assertStatus(200)->assertJsonPath('success', true);

        $this->post(route('aset-digital.upload'), [
            'file' => UploadedFile::fake()->image('denah_a.png', 600, 400),
            'category' => 'denah',
        ])->assertRedirect();

        $this->post(route('petunjuk.upload'), [
            'file' => UploadedFile::fake()->create('pedoman_unit_a.pdf', 100, 'application/pdf'),
            'type' => 'pedoman',
            'title' => 'Pedoman Internal Unit A',
        ])->assertRedirect();

        $this->assertDatabaseHas('tenant_files', [
            'unit_sppg_id' => $unitA->id,
            'category' => 'aset_denah',
        ]);
        $this->assertDatabaseHas('tenant_files', [
            'unit_sppg_id' => $unitA->id,
            'category' => 'petunjuk_pedoman',
        ]);

        // Tenant B tidak bisa menghapus dokumen milik Tenant A
        $docA = TenantFile::where('unit_sppg_id', $unitA->id)->where('category', 'petunjuk_pedoman')->first();
        $this->actingAs($userB);
        $this->delete(route('petunjuk.destroy', ['uuid' => $docA->uuid]))->assertStatus(403);
    }

    public function test_backup_service_creates_encrypted_zip_runs_dry_run_and_direct_restore(): void
    {
        Storage::fake('tenant_private');
        Storage::fake('backups');

        [$admin, $unit] = $this->makeUnitWithOwner(User::PAKET_PRO, User::ROLE_ADMINISTRATOR);
        $this->actingAs($admin);

        // Simpan 1 berkas media agar ikut terbackup
        $fileService = app(TenantFileService::class);
        $media = $fileService->storeUploadedFile(
            UploadedFile::fake()->create('bukti_test.pdf', 15, 'application/pdf'),
            'bukti_keuangan',
            ['unit_sppg_id' => $unit->id]
        );

        $backupService = app(BackupService::class);
        $backupFile = $backupService->createBackup([
            'lingkup' => 'full',
            'unit_sppg_id' => $unit->id,
            'is_full_system' => false,
            'gunakan_enkripsi' => true,
            'kata_sandi' => 'rahasia123',
            'catatan' => 'Backup uji integrasi',
            'dibuat_oleh' => 'Penguji',
            'user_id' => $admin->id,
        ]);

        $this->assertSame('backup', $backupFile->category);
        Storage::disk('backups')->assertExists($backupFile->path);

        $localZip = TenantPathResolver::copyTenantFileToLocalReadable($backupFile);
        $this->assertNotNull($localZip);

        // Dry run dengan kata sandi yang benar harus berhasil
        $dryRun = $backupService->inspectOrRestoreFromZip(
            $localZip['path'],
            'dry_run',
            'rahasia123',
            $unit->id,
            false
        );

        $this->assertTrue($dryRun['valid']);
        $this->assertGreaterThan(0, $dryRun['total_tables']);
        $this->assertSame(1, $dryRun['media_count']);

        // Hapus media lalu uji Direct Restore -> berkas media harus kembali
        $fileService->deleteFile($media, true);
        Storage::disk('tenant_private')->assertMissing($media->path);

        $restore = $backupService->inspectOrRestoreFromZip(
            $localZip['path'],
            'direct',
            'rahasia123',
            $unit->id,
            false
        );

        $this->assertTrue($restore['valid']);
        $this->assertSame(1, $restore['media_restored']);
        Storage::disk('tenant_private')->assertExists($media->path);

        if ($localZip['cleanup'] && is_file($localZip['path'])) {
            @unlink($localZip['path']);
        }
    }

    public function test_cleanup_temp_files_command_removes_expired_temp_files(): void
    {
        $staleFile = TenantPathResolver::tempFilePath('stale_test', 'tmp', 'tests');
        file_put_contents($staleFile, 'old temp content');
        touch($staleFile, now()->subHours(5)->getTimestamp());

        $freshFile = TenantPathResolver::tempFilePath('fresh_test', 'tmp', 'tests');
        file_put_contents($freshFile, 'fresh temp content');

        $this->artisan('sipege:cleanup-temp', ['--hours' => 2])->assertExitCode(0);

        $this->assertFileDoesNotExist($staleFile);
        $this->assertFileExists($freshFile);
        @unlink($freshFile);
    }
}
