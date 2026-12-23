<?php

namespace Tests\Feature;

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\KelompokPenerimaManfaat;
use App\Models\PengaturanApi;
use App\Models\PengaturanLayanan;
use App\Models\Petugas;
use App\Models\PetugasHistory;
use App\Models\RincianPenerimaManfaat;
use App\Models\Surat;
use App\Models\SuratDisposisi;
use App\Models\TenantFile;
use App\Models\UnitSppg;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderItem;
use App\Services\BackupService;
use App\Services\BackupTaskService;
use App\Services\HakAksesService;
use App\Services\TenantFileService;
use App\Services\TenantPathResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class BackupRestoreCompleteTest extends TestCase
{
    use RefreshDatabase;

    private function makeUnitWithUser(string $role = User::ROLE_ADMINISTRATOR, string $jabatan = Petugas::JABATAN_KEPALA_SPPG): array
    {
        $user = $this->userFactory()->create([
            'status_onboarding' => 'selesai',
            'paket_langganan' => User::PAKET_PRO,
            'tgl_pembayaran' => now()->subDay(),
            'tgl_berakhir_langganan' => now()->addMonth(),
        ]);

        $user->forceFill([
            'role' => $role,
            'jabatan' => $jabatan,
            'is_active' => true,
            'email_verified_at' => now(),
            'status_pembayaran' => 'lunas',
        ])->save();

        $unit = UnitSppg::create([
            'user_id' => $user->id,
            'id_sppg' => strtoupper(Str::random(8)),
            'kode_sppg' => '51.08.05.' . random_int(1000, 9999),
            'nama' => 'SPPG Uji ' . $user->id,
            'status' => 'Operasional',
            'provinsi' => 'Bali',
            'kabupaten' => 'Buleleng',
            'kecamatan' => 'Sukasada',
            'desa_kelurahan' => 'Tegallinggah',
            'latitude' => -8.15,
            'longitude' => 115.09,
            'kode_pos' => '81161',
            'alamat_lengkap' => 'Jl. Pengujian No. ' . $user->id,
        ]);

        $user->forceFill(['unit_sppg_id' => $unit->id])->save();

        return [$user->fresh(), $unit->fresh()];
    }

    public function test_member_kepala_sppg_can_backup_preview_download_dry_run_restore_with_payment_proof_and_child_tables(): void
    {
        Storage::fake('tenant_private');
        Storage::fake('tenant_public');
        Storage::fake('backups');

        [$kepalaMember, $unit] = $this->makeUnitWithUser(User::ROLE_MEMBER, Petugas::JABATAN_KEPALA_SPPG);

        $fileService = app(TenantFileService::class);

        // Pemilik/kepala unit memiliki bukti_pembayaran_langganan (unit_sppg_id = null)
        $proofFile = $fileService->storeUploadedFile(
            UploadedFile::fake()->image('bukti_tf.png', 200, 200),
            'bukti_pembayaran_langganan',
            ['unit_sppg_id' => null, 'skip_quota' => true]
        );
        $kepalaMember->forceFill(['bukti_pembayaran' => $proofFile->uuid])->save();

        // Media operasional milik unit
        $unitMedia = $fileService->storeUploadedFile(
            UploadedFile::fake()->create('lampiran_surat.pdf', 12, 'application/pdf'),
            'lampiran_surat',
            ['unit_sppg_id' => $unit->id]
        );

        // Tabel relasi anak (child tables) & PengaturanApi unit
        $petugas = Petugas::create([
            'unit_sppg_id' => $unit->id,
            'nik' => '5108051212900001',
            'nama' => 'Staf Arsip',
            'jenis_kelamin' => 'L',
            'tempat_lahir' => 'Singaraja',
            'tanggal_lahir' => '1990-12-12',
            'alamat' => 'Jl. Dapur',
            'no_telp' => '6281234567890',
            'email' => 'staf@sipege.test',
            'jabatan' => Petugas::JABATAN_ADMIN,
            'jam_kerja' => '08:00 - 16:00',
            'status' => 'Aktif',
        ]);
        $petHistory = PetugasHistory::create([
            'unit_sppg_id' => $unit->id,
            'petugas_id' => $petugas->id,
            'nama' => $petugas->nama,
            'nik' => $petugas->nik,
            'jabatan' => $petugas->jabatan,
            'status' => 'Aktif',
            'berlaku_mulai' => now()->toDateString(),
            'changed_by' => $kepalaMember->id,
            'alasan_perubahan' => 'Initial seed',
        ]);

        $kelompok = KelompokPenerimaManfaat::create([
            'unit_sppg_id' => $unit->id,
            'nama_kelompok' => 'SDN 1 Uji',
            'kategori' => 'SD/MI Kelas 1–3',
            'jenis_kepemilikan' => 'Negeri',
            'tipe_identitas' => 'NPSN',
            'kode_identitas' => '50100101',
            'nama_kepala' => 'Kepala Sekolah Uji',
            'email_kepala' => 'kasek@sipege.test',
            'telepon_kepala' => '08123456789',
            'nama_pic' => 'PIC Sekolah',
            'email_pic' => 'pic@sipege.test',
            'telepon_pic' => '08123456780',
            'provinsi' => 'Bali',
            'kabupaten' => 'Buleleng',
            'kecamatan' => 'Sukasada',
            'desa_kelurahan' => 'Tegallinggah',
            'kode_pos' => '81161',
            'alamat_lengkap' => 'Jl. Pendidikan No. 1',
            'latitude' => -8.15,
            'longitude' => 115.09,
            'total_laki_laki' => 25,
            'total_perempuan' => 25,
            'total_penerima' => 50,
        ]);
        $rincian = RincianPenerimaManfaat::create([
            'kelompok_penerima_manfaat_id' => $kelompok->id,
            'sub_kategori' => 'Kelas 1',
            'jumlah_laki_laki' => 12,
            'jumlah_perempuan' => 13,
            'total' => 25,
        ]);

        $surat = Surat::create([
            'unit_sppg_id' => $unit->id,
            'created_by' => $kepalaMember->id,
            'jenis_surat' => 'masuk',
            'kategori_kode' => 'UND',
            'kategori_nama' => 'Undangan',
            'nomor_surat' => '001/UND/2026',
            'tahun_surat' => 2026,
            'tanggal_surat' => now()->toDateString(),
            'asal_atau_tujuan' => 'Dinas Pendidikan',
            'perihal' => 'Rapat Koordinasi',
            'sifat_surat' => 'biasa',
            'mode_pembuatan' => 'upload',
            'status' => 'diterima',
        ]);
        $disposisi = SuratDisposisi::create([
            'surat_id' => $surat->id,
            'unit_sppg_id' => $unit->id,
            'dari_user_id' => $kepalaMember->id,
            'ke_petugas_id' => $petugas->id,
            'ke_nama' => $petugas->nama,
            'instruksi' => 'Tindak lanjuti',
            'status_disposisi' => 'menunggu',
        ]);

        $wo = WorkOrder::create([
            'unit_sppg_id' => $unit->id,
            'nomor_wo' => 'WO-UJI-01',
            'tanggal_distribusi' => now()->toDateString(),
            'nama_menu' => 'Nasi Ayam',
            'status' => 'Draft',
        ]);
        $woItem = WorkOrderItem::create([
            'work_order_id' => $wo->id,
            'nama' => 'Daging Ayam',
            'gram_pk' => 50,
            'gram_pb' => 70,
        ]);

        $apiCfg = PengaturanApi::create([
            'unit_sppg_id' => $unit->id,
            'provider' => 'gemini',
            'api_key' => 'UNIT_AI_SECRET_KEY',
            'model' => 'auto',
            'is_active' => true,
        ]);

        $this->actingAs($kepalaMember);

        // Member Kepala SPPG bisa akses halaman /cadangkan-pulihkan dan melihat deferred props
        $this->get(route('cadangkan-pulihkan.index'))->assertStatus(200);
        $version = (string) (app(HandleInertiaRequests::class)->version(request()) ?? '');
        $this->withHeaders([
            'X-Inertia' => 'true',
            'X-Inertia-Version' => $version,
            'X-Inertia-Partial-Component' => 'Pengaturan/BackupRestore',
            'X-Inertia-Partial-Data' => 'isSuperAdmin,allUnitsSppg,summary,backupHistory,storageUsage,activeTasks',
        ])->get(route('cadangkan-pulihkan.index'))
            ->assertStatus(200)
            ->assertJsonPath('props.isSuperAdmin', false)
            ->assertJsonCount(1, 'props.allUnitsSppg')
            ->assertJsonPath('props.storageUsage.unit_sppg_id', $unit->id);
        $this->flushHeaders();

        // 1. Buat cadangan full TERENKRIPSI langsung lewat BackupService (simulasi worker eksekusi)
        $backupService = app(BackupService::class);
        $encArchive = $backupService->createBackup([
            'lingkup' => 'full',
            'unit_sppg_id' => $unit->id,
            'is_full_system' => false,
            'gunakan_enkripsi' => true,
            'kata_sandi' => 'sandikuat99',
            'dibuat_oleh' => $kepalaMember->nama,
            'user_id' => $kepalaMember->id,
        ]);

        // Pastikan bukti_pembayaran_langganan TIDAK ikut ke archive unit, sedangkan media operasional unit ikut
        $this->get(route('cadangkan-pulihkan.preview', $encArchive->uuid) . '?password=sandikuat99')
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('preview.media_count', 1);

        // Member Kepala SPPG dapat mengunduh file cadangan unitnya sendiri
        $this->get(route('files.download', $encArchive->uuid))->assertStatus(200);

        // 2. Dry Run via HTTP endpoint harus LOLOS 100% walaupun pemilik punya bukti_pembayaran_langganan!
        $dryRes = $this->postJson(route('cadangkan-pulihkan.restore', $encArchive->uuid), [
            'mode' => 'dry_run',
            'password' => 'sandikuat99',
        ]);
        $dryRes->assertStatus(200)->assertJsonPath('success', true)->assertJsonPath('valid', true);
        $validationToken = $dryRes->json('validation_token');
        $this->assertNotEmpty($validationToken);

        // 3. Hapus child rows, PengaturanApi, dan media unit, lalu pulihkan lewat task engine
        $disposisi->delete();
        $rincian->delete();
        $woItem->delete();
        $petHistory->delete();
        $apiCfg->delete();
        $fileService->deleteFile($unitMedia, true);
        Storage::disk('tenant_private')->assertMissing($unitMedia->path);

        $localEnc = TenantPathResolver::copyTenantFileToLocalReadable($encArchive);
        try {
            $restored = $backupService->inspectOrRestoreFromArchive(
                $localEnc['path'],
                'direct',
                'sandikuat99',
                $unit->id,
                false,
                $encArchive->original_name
            );
            $this->assertTrue($restored['valid']);
            $this->assertSame(1, $restored['media_restored']);
        } finally {
            if (!empty($localEnc['cleanup']) && is_file($localEnc['path'])) {
                @unlink($localEnc['path']);
            }
        }

        // Semua child tables, API key unit, media unit, DAN bukti_pembayaran_langganan tetap utuh!
        $this->assertDatabaseHas('surat_disposisis', ['id' => $disposisi->id, 'instruksi' => 'Tindak lanjuti']);
        $this->assertDatabaseHas('rincian_penerima_manfaat', ['id' => $rincian->id, 'sub_kategori' => 'Kelas 1']);
        $this->assertDatabaseHas('work_order_items', ['id' => $woItem->id, 'nama' => 'Daging Ayam']);
        $this->assertDatabaseHas('petugas_histories', ['id' => $petHistory->id]);
        $this->assertDatabaseHas('pengaturan_apis', ['id' => $apiCfg->id, 'unit_sppg_id' => $unit->id]);
        $this->assertDatabaseHas('tenant_files', ['uuid' => $proofFile->uuid, 'category' => 'bukti_pembayaran_langganan']);
        Storage::disk('tenant_private')->assertExists($unitMedia->path);

        // 4. Backup NON-ENKRIPSI lalu restore -> PengaturanApi aktif unit TIDAK boleh terhapus!
        $plainArchive = $backupService->createBackup([
            'lingkup' => 'database',
            'unit_sppg_id' => $unit->id,
            'is_full_system' => false,
            'gunakan_enkripsi' => false,
            'user_id' => $kepalaMember->id,
        ]);
        $localPlain = TenantPathResolver::copyTenantFileToLocalReadable($plainArchive);
        try {
            $backupService->inspectOrRestoreFromArchive($localPlain['path'], 'direct', null, $unit->id, false);
        } finally {
            if (!empty($localPlain['cleanup']) && is_file($localPlain['path'])) {
                @unlink($localPlain['path']);
            }
        }
        $this->assertDatabaseHas('pengaturan_apis', ['id' => $apiCfg->id, 'unit_sppg_id' => $unit->id]);

        // Non-superadmin dilarang mengubah jadwal otomatis global
        $this->postJson(route('cadangkan-pulihkan.schedule'), [
            'auto_backup' => true,
            'frekuensi' => 'harian',
            'jam_eksekusi' => '01:00',
            'retensi_hari' => 14,
        ])->assertStatus(403);

        // Delete arsip berjalan normal
        $this->deleteJson(route('cadangkan-pulihkan.destroy', $plainArchive->uuid))
            ->assertStatus(200)
            ->assertJsonPath('success', true);
    }

    public function test_granular_hak_akses_enforces_create_preview_restore_and_delete_actions(): void
    {
        [$adminUnit, $unit] = $this->makeUnitWithUser(User::ROLE_ADMINISTRATOR, Petugas::JABATAN_ADMIN);

        $backupService = app(BackupService::class);
        $archive = $backupService->createBackup([
            'lingkup' => 'database',
            'unit_sppg_id' => $unit->id,
            'is_full_system' => false,
            'user_id' => $adminUnit->id,
        ]);

        // Cabut izin create, preview, restore, delete pada cadangkan_pulihkan (sisakan view saja)
        $cfg = HakAksesService::getDefaults();
        foreach (['create', 'preview', 'restore', 'delete'] as $act) {
            $cfg['modules']['cadangkan_pulihkan']['actions'][$act]['roles'] = [User::ROLE_SUPERADMIN];
            $cfg['modules']['cadangkan_pulihkan']['actions'][$act]['jabatans'] = [];
        }
        HakAksesService::saveConfig($cfg);

        $this->actingAs($adminUnit);
        $this->get(route('cadangkan-pulihkan.index'))->assertStatus(200);
        $this->postJson(route('cadangkan-pulihkan.store'), ['lingkup' => 'database'])->assertStatus(403);
        $this->getJson(route('cadangkan-pulihkan.preview', $archive->uuid))->assertStatus(403);
        $this->postJson(route('cadangkan-pulihkan.restore', $archive->uuid), ['mode' => 'dry_run'])->assertStatus(403);
        $this->deleteJson(route('cadangkan-pulihkan.destroy', $archive->uuid))->assertStatus(403);
    }

    public function test_superadmin_platform_backup_restore_preserves_configs_and_clears_caches(): void
    {
        Storage::fake('tenant_private');
        Storage::fake('backups');

        [$superAdmin] = $this->makeUnitWithUser(User::ROLE_SUPERADMIN, '-');
        $superAdmin->forceFill(['unit_sppg_id' => null, 'jabatan' => null])->save();
        UnitSppg::where('user_id', $superAdmin->id)->delete();

        [$ownerA, $unitA] = $this->makeUnitWithUser(User::ROLE_ADMINISTRATOR, Petugas::JABATAN_KEPALA_SPPG);
        [$ownerB, $unitB] = $this->makeUnitWithUser(User::ROLE_ADMINISTRATOR, Petugas::JABATAN_KEPALA_SPPG);

        $fileService = app(TenantFileService::class);
        $fileService->storeUploadedFile(
            UploadedFile::fake()->create('dok_a.pdf', 10, 'application/pdf'),
            'lainnya',
            ['unit_sppg_id' => $unitA->id]
        );

        PengaturanLayanan::updateOrCreate(
            ['kategori' => 'fatsecret'],
            [
                'driver' => 'oauth2',
                'is_active' => true,
                'konfigurasi' => ['client_id' => 'FS_LIVE_ID', 'client_secret' => 'FS_LIVE_SECRET'],
            ]
        );

        // Superadmin index memuat global storageUsage (> 0 bytes) & seluruh unit SPPG
        // serta tidak memicu resolvedLogos / unit operational warnings
        $this->actingAs($superAdmin);
        $this->get(route('dashboard'))
            ->assertStatus(200)
            ->assertInertia(fn ($page) => $page
                ->where('auth.isSuperAdmin', true)
                ->where('unitSppg', null)
                ->where('resolvedLogos', [])
                ->where('kasBankStatus.missing_rekening', false)
                ->where('supplierWarning', null)
                ->where('persuratanWarning', null)
            );
        $version = (string) (app(HandleInertiaRequests::class)->version(request()) ?? '');
        $this->withHeaders([
            'X-Inertia' => 'true',
            'X-Inertia-Version' => $version,
            'X-Inertia-Partial-Component' => 'Pengaturan/BackupRestore',
            'X-Inertia-Partial-Data' => 'isSuperAdmin,allUnitsSppg,summary,backupHistory,storageUsage,activeTasks',
        ])->get(route('admin.pengaturan.cadangkan-pulihkan.index'))
            ->assertStatus(200)
            ->assertJsonPath('props.isSuperAdmin', true)
            ->assertJsonPath('props.storageUsage.is_global', true)
            ->assertJsonCount(2, 'props.allUnitsSppg');
        $this->flushHeaders();

        // 1. Arsip non-enkripsi Semua SPPG saat dipulihkan TIDAK boleh menghapus PengaturanLayanan yang aktif
        $backupService = app(BackupService::class);
        $plainAll = $backupService->createBackup([
            'lingkup' => 'database',
            'is_full_system' => true,
            'gunakan_enkripsi' => false,
            'user_id' => $superAdmin->id,
        ]);
        $localPlainAll = TenantPathResolver::copyTenantFileToLocalReadable($plainAll);
        try {
            $backupService->inspectOrRestoreFromArchive($localPlainAll['path'], 'direct', null, null, true);
        } finally {
            if (!empty($localPlainAll['cleanup']) && is_file($localPlainAll['path'])) {
                @unlink($localPlainAll['path']);
            }
        }
        $this->assertDatabaseHas('pengaturan_layanans', ['kategori' => 'fatsecret']);

        // 2. Arsip multi-SPPG selektif TIDAK dapat dipreview atau dipulihkan oleh owner Unit A
        $selectiveArchive = $backupService->createBackup([
            'lingkup' => 'database',
            'unit_sppg_ids' => [$unitA->id, $unitB->id],
            'is_full_system' => false,
            'user_id' => $superAdmin->id,
        ]);
        $this->assertNull($selectiveArchive->unit_sppg_id);

        $localSel = TenantPathResolver::copyTenantFileToLocalReadable($selectiveArchive);
        try {
            $threwPreview = false;
            try {
                $backupService->previewBackupArchive($selectiveArchive, null, $unitA->id, false);
            } catch (\RuntimeException) {
                $threwPreview = true;
            }
            $this->assertTrue($threwPreview, 'Tenant non-superadmin tidak boleh mempratinjau arsip multi-SPPG.');
        } finally {
            if (!empty($localSel['cleanup']) && is_file($localSel['path'])) {
                @unlink($localSel['path']);
            }
        }

        // 3. Validasi target_unit_ids kosong saat restore selektif tidak mengonsumsi validation_token
        $dryRes = $this->actingAs($superAdmin)->postJson(
            route('admin.pengaturan.cadangkan-pulihkan.restore', $selectiveArchive->uuid),
            ['mode' => 'dry_run']
        )->assertStatus(200);
        $token = $dryRes->json('validation_token');

        $this->postJson(route('admin.pengaturan.cadangkan-pulihkan.restore', $selectiveArchive->uuid), [
            'mode' => 'direct',
            'validation_token' => $token,
            'target_unit_ids' => [],
        ])->assertStatus(422);

        // Token masih berlaku bila target_unit_ids diperbaiki menjadi valid
        $this->postJson(route('admin.pengaturan.cadangkan-pulihkan.restore', $selectiveArchive->uuid), [
            'mode' => 'direct',
            'validation_token' => $token,
            'target_unit_ids' => [$unitA->id],
        ])->assertStatus(202)->assertJsonPath('success', true);

        // 4. Superadmin dapat mengubah jadwal global & Cache HakAksesService dibersihkan saat full restore
        $this->postJson(route('admin.pengaturan.cadangkan-pulihkan.schedule'), [
            'auto_backup' => true,
            'frekuensi' => 'mingguan',
            'jam_eksekusi' => '02:00',
            'retensi_hari' => 30,
            'tipe_default' => 'full',
        ])->assertStatus(200)->assertJsonPath('schedule.frekuensi', 'mingguan');

        Cache::put(HakAksesService::CACHE_KEY, ['stale' => true], 600);
        $encAll = $backupService->createBackup([
            'lingkup' => 'database',
            'is_full_system' => true,
            'gunakan_enkripsi' => true,
            'kata_sandi' => 'superpass99',
            'user_id' => $superAdmin->id,
        ]);
        $localEncAll = TenantPathResolver::copyTenantFileToLocalReadable($encAll);
        try {
            $backupService->inspectOrRestoreFromArchive($localEncAll['path'], 'direct', 'superpass99', null, true);
        } finally {
            if (!empty($localEncAll['cleanup']) && is_file($localEncAll['path'])) {
                @unlink($localEncAll['path']);
            }
        }
        $this->assertFalse(Cache::has(HakAksesService::CACHE_KEY));

        // 5. Upload Restore 2-Langkah: Step 1 (dry_run) stage file; Step 2 (direct) boleh reuse tanpa unggah ulang
        $localEncAll = TenantPathResolver::copyTenantFileToLocalReadable($encAll);
        $this->assertNotNull($localEncAll);
        try {
            $uploadedArchive = new UploadedFile($localEncAll['path'], $encAll->original_name, 'application/zip', null, true);
            $dryUpload = $this->actingAs($superAdmin)->postJson(
                route('admin.pengaturan.cadangkan-pulihkan.upload-restore'),
                [
                    'file' => $uploadedArchive,
                    'mode' => 'dry_run',
                    'password' => 'superpass99',
                ]
            )->assertStatus(200)->assertJsonPath('valid', true);

            $uploadToken = $dryUpload->json('validation_token');
            $this->assertNotEmpty($uploadToken);

            // Langkah 2 tanpa mengirim ulang 'file', hanya validation_token & password
            $this->actingAs($superAdmin)->postJson(
                route('admin.pengaturan.cadangkan-pulihkan.upload-restore'),
                [
                    'mode' => 'direct',
                    'password' => 'superpass99',
                    'validation_token' => $uploadToken,
                    'target_unit_ids' => [$unitA->id],
                ]
            )->assertStatus(202)->assertJsonPath('success', true);
        } finally {
            if (!empty($localEncAll['cleanup']) && is_file($localEncAll['path'])) {
                @unlink($localEncAll['path']);
            }
        }
    }
}
