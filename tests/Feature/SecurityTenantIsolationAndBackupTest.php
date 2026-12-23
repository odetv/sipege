<?php

namespace Tests\Feature;

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\AbsensiPetugas;
use App\Models\KeuanganPenyesuaian;
use App\Models\PengaturanApi;
use App\Models\PengaturanLayanan;
use App\Models\Periode;
use App\Models\Petugas;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\ResiduLimbah;
use App\Models\SettingKopDokumen;
use App\Models\Supplier;
use App\Models\Surat;
use App\Models\SurveiHargaPasar;
use App\Models\TenantFile;
use App\Models\UnitSppg;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\AiResiduService;
use App\Services\BackupService;
use App\Services\BackupTaskService;
use App\Services\TenantFileService;
use App\Services\TenantPathResolver;
use App\Support\HtmlSanitizer;
use App\Support\SpreadsheetSanitizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;
use ZipArchive;

class SecurityTenantIsolationAndBackupTest extends TestCase
{
    use RefreshDatabase;

    private function makeTenant(string $role = User::ROLE_ADMINISTRATOR): array
    {
        $user = $this->userFactory()->create([
            'status_onboarding' => 'selesai',
            'paket_langganan' => User::PAKET_PRO,
            'tgl_pembayaran' => now()->subDay(),
            'tgl_berakhir_langganan' => now()->addMonth(),
        ]);

        $user->forceFill([
            'role' => $role,
            'is_active' => true,
            'email_verified_at' => now(),
            'status_pembayaran' => 'lunas',
        ])->save();

        $unit = UnitSppg::create([
            'user_id' => $user->id,
            'id_sppg' => strtoupper(Str::random(8)),
            'kode_sppg' => '51.08.05.' . random_int(1000, 9999),
            'nama' => 'Unit ' . $user->id,
            'status' => 'Operasional',
            'provinsi' => 'Bali',
            'kabupaten' => 'Buleleng',
            'kecamatan' => 'Sukasada',
            'desa_kelurahan' => 'Tegallinggah',
            'latitude' => -8.15,
            'longitude' => 115.09,
            'kode_pos' => '81161',
            'alamat_lengkap' => 'Alamat Unit ' . $user->id,
            'token_keamanan' => 'sec_' . Str::random(20),
            'token_monitoring' => 'mon_' . Str::random(20),
            'token_penerimaan' => 'pen_' . Str::random(20),
        ]);

        $user->forceFill(['unit_sppg_id' => $unit->id])->save();

        return [$user->fresh(), $unit->fresh()];
    }

    public function test_role_middleware_enforces_module_boundaries(): void
    {
        [$adminA, $unitA] = $this->createTenantStaffSeed();

        $gizi = $this->userFactory()->create(['unit_sppg_id' => $unitA->id]);
        $gizi->forceFill([
            'role' => User::ROLE_MEMBER,
            'jabatan' => Petugas::JABATAN_PENGAWAS_GIZI,
            'is_active' => true,
            'status_pembayaran' => 'lunas',
        ])->save();

        $keuangan = $this->userFactory()->create(['unit_sppg_id' => $unitA->id]);
        $keuangan->forceFill([
            'role' => User::ROLE_MEMBER,
            'jabatan' => Petugas::JABATAN_PENGAWAS_KEUANGAN,
            'is_active' => true,
            'status_pembayaran' => 'lunas',
        ])->save();

        $keamanan = $this->userFactory()->create(['unit_sppg_id' => $unitA->id]);
        $keamanan->forceFill([
            'role' => User::ROLE_MEMBER,
            'jabatan' => Petugas::JABATAN_KEAMANAN,
            'is_active' => true,
            'status_pembayaran' => 'lunas',
        ])->save();

        // Pengawas Gizi (member) blocked from Keuangan, Persuratan, Aset Digital, Cadangkan & Pulihkan, and Dashboard unit update
        $this->actingAs($gizi)->get(route('keuangan.verifikasi'))->assertRedirect(route('dashboard'));
        $this->actingAs($gizi)->get(route('persuratan.index'))->assertRedirect(route('dashboard'));
        $this->actingAs($gizi)->get(route('aset-digital.index'))->assertRedirect(route('dashboard'));
        $this->actingAs($gizi)->get(route('admin.pengaturan.cadangkan-pulihkan.index'))->assertRedirect(route('dashboard'));
        $this->actingAs($gizi)->putJson(route('dashboard.unit.update'), [])->assertStatus(403);

        // Pengawas Keuangan (member) blocked from Gizi, Work Order, Persuratan, dan Aset Digital
        $this->actingAs($keuangan)->get(route('gizi.index'))->assertRedirect(route('dashboard'));
        $this->actingAs($keuangan)->get(route('work-order.index'))->assertRedirect(route('dashboard'));
        $this->actingAs($keuangan)->get(route('persuratan.index'))->assertRedirect(route('dashboard'));

        // Keamanan (member) blocked from Data Master, Keuangan, Gizi, Persuratan, and Aset Digital
        $this->actingAs($keamanan)->get(route('petugas.index'))->assertRedirect(route('dashboard'));
        $this->actingAs($keamanan)->get(route('keuangan.verifikasi'))->assertRedirect(route('dashboard'));
        $this->actingAs($keamanan)->get(route('gizi.index'))->assertRedirect(route('dashboard'));
        $this->actingAs($keamanan)->get(route('persuratan.index'))->assertRedirect(route('dashboard'));
        $this->actingAs($keamanan)->get(route('aset-digital.index'))->assertRedirect(route('dashboard'));
    }

    private function createTenantStaffSeed(): array
    {
        return $this->makeTenant(User::ROLE_ADMINISTRATOR);
    }

    public function test_cross_tenant_idor_guards_on_survei_penyesuaian_periode_residu_po_and_presensi(): void
    {
        [$userA, $unitA] = $this->makeTenant();
        [$userB, $unitB] = $this->makeTenant();

        // Survei Harga Pasar
        $surveiA = SurveiHargaPasar::create([
            'uid' => (string) Str::uuid(),
            'unit_sppg_id' => $unitA->id,
            'user_id' => $userA->id,
            'no_dokumen' => '001/SHP/A',
            'tanggal_survei' => now()->toDateString(),
            'status' => 'Selesai',
            'items' => [['nama' => 'Beras', 'harga' => 15000]],
        ]);

        $this->actingAs($userB)
            ->put(route('keuangan.survei-harga-pasar.update', $surveiA->id), [
                'tanggal_survei' => now()->toDateString(),
                'items' => [['nama' => 'Hack', 'harga' => 1]],
            ])
            ->assertStatus(404);

        $this->actingAs($userB)
            ->delete(route('keuangan.survei-harga-pasar.destroy', $surveiA->id))
            ->assertStatus(404);

        $this->assertDatabaseHas('survei_harga_pasars', ['id' => $surveiA->id]);

        // KeuanganPenyesuaian
        $adjA = KeuanganPenyesuaian::create([
            'unit_sppg_id' => $unitA->id,
            'user_id' => $userA->id,
            'nomor_penyesuaian' => 'ADJ-TEST-001',
            'tanggal' => now()->toDateString(),
            'arah' => 'masuk',
            'jenis' => 'Koreksi',
            'jumlah' => 100000,
            'alasan' => 'Test',
        ]);

        $this->actingAs($userB)
            ->delete(route('keuangan.penyesuaian.destroy', $adjA->id))
            ->assertStatus(404);

        // Periode
        $periodeA = Periode::create([
            'unit_sppg_id' => $unitA->id,
            'nomor_periode' => 1,
            'tanggal_mulai' => '2026-01-01',
            'tanggal_selesai' => '2026-01-14',
        ]);
        $this->actingAs($userB)
            ->delete(route('periode.destroy', $periodeA->id))
            ->assertStatus(403);

        // Residu
        $residuA = ResiduLimbah::create([
            'unit_sppg_id' => $unitA->id,
            'tanggal' => now()->toDateString(),
            'nama_limbah' => 'Sisa Nasi A',
            'jumlah' => 5.5,
            'satuan' => 'Kg',
            'jenis_limbah' => 'Organik',
            'sumber_limbah' => 'Pengolahan',
            'metode_penanganan' => 'Kompos',
            'status_berbahaya' => 'Tidak Berbahaya',
        ]);
        $this->actingAs($userB)
            ->delete(route('residu.destroy', $residuA->id))
            ->assertStatus(404);

        // Foreign supplier in PO creation & negative prices in verifikasiPo
        $supplierA = Supplier::create([
            'unit_sppg_id' => $unitA->id,
            'nama_usaha' => 'CV Pemasok Unit A',
            'jenis_supplier' => 'Bahan Baku',
        ]);

        $this->actingAs($userB)
            ->post(route('keuangan.po.store'), [
                'source' => 'manual',
                'nomor_po' => 'PO-B-FOREIGN-SUP',
                'nama_menu' => 'Menu B',
                'tanggal' => now()->toDateString(),
                'supplier_id' => $supplierA->id,
                'items' => [['nama' => 'Beras', 'gross_kg' => 10, 'harga_aktual' => 12000]],
            ])
            ->assertStatus(404);

        $woB = WorkOrder::create([
            'unit_sppg_id' => $unitB->id,
            'nomor_wo' => 'WO-B-001',
            'tanggal_distribusi' => now()->toDateString(),
            'nama_menu' => 'Menu B',
            'status' => 'Diajukan ke Keuangan',
        ]);
        $poB = PurchaseOrder::create([
            'unit_sppg_id' => $unitB->id,
            'work_order_id' => $woB->id,
            'nomor_po' => 'PO-B-001',
            'tanggal' => now()->toDateString(),
            'status_po' => 'Menunggu Verifikasi',
        ]);
        $poItemB = PurchaseOrderItem::create([
            'purchase_order_id' => $poB->id,
            'nama' => 'Beras',
            'gross_kg' => 10,
            'harga_master' => 15000,
            'harga_aktual' => 15000,
            'subtotal_aktual' => 150000,
        ]);

        // Reject negative price & arbitrary status in verifikasiPo
        $this->actingAs($userB)
            ->post(route('keuangan.po.verifikasi', $poB->id), [
                'status_po' => 'ArbitraryEvilStatus',
                'items' => [['id' => $poItemB->id, 'harga_aktual' => -500]],
            ])
            ->assertSessionHasErrors(['status_po', 'items.0.harga_aktual']);

        // Finalize PO and ensure WorkOrder status cannot be reverted/deleted
        $poB->update(['status_po' => 'Terverifikasi']);
        $this->actingAs($userB)
            ->post(route('work-order.update-status', $woB->id), ['status' => 'Draft'])
            ->assertSessionHas('error');
        $this->assertSame('Diajukan ke Keuangan', $woB->fresh()->status);

        $this->actingAs($userB)
            ->delete(route('work-order.destroy', $woB->id))
            ->assertSessionHas('error');
        $this->assertDatabaseHas('work_orders', ['id' => $woB->id]);

        // simpanPresensi ignores foreign petugas_id
        $petugasA = Petugas::create([
            'unit_sppg_id' => $unitA->id,
            'nik' => fake()->numerify('################'),
            'nama' => 'Petugas Unit A',
            'jenis_kelamin' => 'L',
            'tempat_lahir' => 'Singaraja',
            'tanggal_lahir' => '1994-05-01',
            'alamat' => 'Jl. A',
            'no_telp' => '6285111000111',
            'email' => 'petugasa@sipege.test',
            'jabatan' => 'Staff Dapur',
            'jam_kerja' => '08:00 - 16:00',
            'status' => 'Aktif',
        ]);
        $this->actingAs($userB)
            ->post(route('petugas.rekap-kehadiran.simpan'), [
                'items' => [
                    ['petugas_id' => $petugasA->id, 'tanggal' => now()->toDateString(), 'status' => 'H'],
                ],
            ])
            ->assertRedirect();
        $this->assertSame(0, AbsensiPetugas::where('petugas_id', $petugasA->id)->count());
    }

    public function test_backup_restore_blocks_privilege_escalation_cross_tenant_and_traversal(): void
    {
        Storage::fake('tenant_private');
        Storage::fake('backups');

        [$adminA, $unitA] = $this->makeTenant();
        [$adminB, $unitB] = $this->makeTenant();
        $backupService = app(BackupService::class);

        // Craft malicious archive claiming to be tenant B backup while trying to escalate user & drop PHP file
        $maliciousZip = TenantPathResolver::tempFilePath('evil_backup', 'zip', 'tests');
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($maliciousZip, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true);

        $usersPayload = [[
            'id' => $adminB->id,
            'nama' => $adminB->nama,
            'email' => $adminB->email,
            'password' => $adminB->password,
            'role' => User::ROLE_SUPERADMIN,
            'unit_sppg_id' => $unitB->id,
        ]];
        $manifest = [
            'app' => 'SIPEGE',
            'version' => '3.0',
            'lingkup' => 'full',
            'is_full_system' => false,
            'tenant_id' => $unitB->id,
            'table_counts' => ['users' => 1],
            'media_count' => 1,
        ];
        $zip->addFromString('manifest.json', json_encode($manifest));
        $zip->addFromString('schema_meta.json', json_encode(['driver' => 'sqlite', 'tables' => []]));
        $zip->addFromString('media_manifest.json', '[]');
        $zip->addFromString('database/users.json', json_encode($usersPayload));
        $zip->addFromString('storage_assets/shell.php', '<?php echo 1;');
        $zip->close();

        // Direct restore as tenant admin B must NOT escalate role to superadmin or write shell.php
        $backupService->inspectOrRestoreFromArchive($maliciousZip, 'direct', null, $unitB->id, false, 'evil.zip');
        @unlink($maliciousZip);

        $this->assertSame(User::ROLE_ADMINISTRATOR, $adminB->fresh()->role);
        $this->assertFileDoesNotExist(storage_path('app/public/shell.php'));

        // Tenant admin B cannot inspect a backup belonging to unit A
        $archiveA = $backupService->createBackup([
            'lingkup' => 'database',
            'unit_sppg_id' => $unitA->id,
            'is_full_system' => false,
            'user_id' => $adminA->id,
        ]);
        $localA = TenantPathResolver::copyTenantFileToLocalReadable($archiveA);
        $this->expectException(\RuntimeException::class);
        try {
            $backupService->inspectOrRestoreFromArchive($localA['path'], 'dry_run', null, $unitB->id, false);
        } finally {
            if (!empty($localA['cleanup']) && is_file($localA['path'])) {
                @unlink($localA['path']);
            }
        }
    }

    public function test_zip_traversal_and_backup_task_null_unit_isolation(): void
    {
        $backupService = app(BackupService::class);
        $traversalZip = TenantPathResolver::tempFilePath('trav', 'zip', 'tests');
        $zip = new ZipArchive();
        $zip->open($traversalZip, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('../../outside.txt', 'pwned');
        $zip->close();

        $this->expectException(\RuntimeException::class);
        try {
            $backupService->inspectOrRestoreFromArchive($traversalZip, 'dry_run', null, 1, true);
        } finally {
            @unlink($traversalZip);
        }
    }

    public function test_backup_task_status_rejects_null_unit_for_non_superadmin(): void
    {
        [$adminA, $unitA] = $this->makeTenant();
        $orphanTaskUser = $this->userFactory()->create(['unit_sppg_id' => null, 'status_onboarding' => 'selesai', 'paket_langganan' => User::PAKET_PRO, 'tgl_berakhir_langganan' => now()->addMonth()]);
        $orphanTaskUser->forceFill(['role' => User::ROLE_ADMINISTRATOR, 'is_active' => true, 'status_pembayaran' => 'lunas'])->save();
        // Give orphan admin an owned unit only? No, test BackupTaskService::listRecentTasks directly when unitId is null!
        $taskService = app(BackupTaskService::class);
        $tasksForNull = $taskService->listRecentTasks(null, false);
        $this->assertSame([], $tasksForNull);

        $this->assertSame([], $taskService->listRecentTasks($unitA->id, false));
        $this->assertNotNull($adminA);
    }

    public function test_superadmin_selective_multi_sppg_backup_and_restore(): void
    {
        Storage::fake('tenant_private');
        Storage::fake('tenant_public');
        Storage::fake('backups');

        [$superAdmin] = $this->makeTenant(User::ROLE_SUPERADMIN);
        [, $unitA] = $this->makeTenant();
        [, $unitB] = $this->makeTenant();
        [, $unitC] = $this->makeTenant();

        $makePetugas = fn (UnitSppg $unit, string $nama, string $nikSuffix) => Petugas::create([
            'unit_sppg_id' => $unit->id,
            'nik' => '510805010190' . $nikSuffix,
            'nama' => $nama,
            'jenis_kelamin' => 'L',
            'tempat_lahir' => 'Singaraja',
            'tanggal_lahir' => '1992-01-01',
            'alamat' => 'Jl. Pengujian',
            'no_telp' => '6281112223334',
            'email' => strtolower($nikSuffix) . '@sipege.test',
            'jabatan' => Petugas::JABATAN_ADMIN,
            'jam_kerja' => '07.00 - 16.00',
            'status' => 'Aktif',
        ]);

        $petA = $makePetugas($unitA, 'Petugas Unit A', '0001');
        $petB = $makePetugas($unitB, 'Petugas Unit B', '0002');
        $makePetugas($unitC, 'Petugas Unit C', '0003');

        $backupService = app(BackupService::class);

        // 1. Cadangan selektif hanya untuk Unit A dan B (Unit C dikecualikan)
        $archiveAB = $backupService->createBackup([
            'lingkup' => 'database',
            'unit_sppg_ids' => [$unitA->id, $unitB->id],
            'is_full_system' => false,
            'user_id' => $superAdmin->id,
        ]);

        $includedIds = array_column((array) ($archiveAB->metadata['included_units'] ?? []), 'id');
        sort($includedIds);
        $expectedAB = [$unitA->id, $unitB->id];
        sort($expectedAB);
        $this->assertSame($expectedAB, $includedIds);

        // 2. Ubah database langsung: hapus Petugas Unit A, ubah Petugas Unit B, biarkan Unit C tetap ada
        Petugas::where('id', $petA->id)->forceDelete();
        Petugas::where('id', $petB->id)->update(['nama' => 'Petugas Unit B Terubah']);
        $this->assertDatabaseMissing('petugas', ['id' => $petA->id]);

        // 3. Pulihkan selektif HANYA Unit A dari arsip A+B: Unit A kembali, perubahan Unit B & data Unit C tetap aman
        $localAB = TenantPathResolver::copyTenantFileToLocalReadable($archiveAB);
        $this->assertNotNull($localAB);
        try {
            $dry = $backupService->inspectOrRestoreFromArchive($localAB['path'], 'dry_run', null, null, true);
            $this->assertCount(2, $dry['included_units']);

            $res = $backupService->inspectOrRestoreFromArchive(
                $localAB['path'],
                'direct',
                null,
                null,
                true,
                $archiveAB->original_name,
                null,
                [$unitA->id]
            );
            $this->assertSame([$unitA->id], $res['restored_unit_ids']);
            $this->assertCount(1, $res['included_units']);
        } finally {
            if (!empty($localAB['cleanup']) && is_file($localAB['path'])) {
                @unlink($localAB['path']);
            }
        }

        $this->assertDatabaseHas('petugas', ['id' => $petA->id, 'nama' => 'Petugas Unit A']);
        $this->assertDatabaseHas('petugas', ['id' => $petB->id, 'nama' => 'Petugas Unit B Terubah']);
        $this->assertDatabaseHas('petugas', ['unit_sppg_id' => $unitC->id, 'nama' => 'Petugas Unit C']);
    }

    public function test_svg_upload_sanitization_xss_sanitization_and_formula_neutralization(): void
    {
        Storage::fake('tenant_private');
        Storage::fake('tenant_public');

        [$admin, $unit] = $this->makeTenant();
        $this->actingAs($admin);

        // SVG containing <script>, <foreignObject>, and onload handler must be sanitized & forced private
        $maliciousSvg = '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"><script>alert(2)</script><foreignObject><b>hi</b></foreignObject><rect width="10" height="10" onclick="alert(3)" /></svg>';
        $tmpSvg = tempnam(sys_get_temp_dir(), 'svg');
        file_put_contents($tmpSvg, $maliciousSvg);
        $uploadedSvg = new UploadedFile($tmpSvg, 'logo.svg', 'image/svg+xml', null, true);

        $fileService = app(TenantFileService::class);
        $record = $fileService->storeUploadedFile($uploadedSvg, 'aset_logo', [
            'unit_sppg_id' => $unit->id,
            'visibility' => 'public',
        ]);
        @unlink($tmpSvg);

        $this->assertSame('private', $record->visibility);
        $storedContent = Storage::disk('tenant_private')->get($record->path);
        $this->assertStringNotContainsString('<script', strtolower($storedContent));
        $this->assertStringNotContainsString('foreignobject', strtolower($storedContent));
        $this->assertStringNotContainsString('onload', strtolower($storedContent));
        $this->assertStringNotContainsString('onclick', strtolower($storedContent));

        $streamResp = $this->get(route('files.stream', $record->uuid));
        $streamResp->assertStatus(200);
        $this->assertStringContainsString('attachment', (string) $streamResp->headers->get('Content-Disposition'));
        $this->assertStringContainsString('sandbox', (string) $streamResp->headers->get('Content-Security-Policy'));

        // Secret letter file streaming denied to unassigned user
        $stafGizi = $this->userFactory()->create(['unit_sppg_id' => $unit->id]);
        $stafGizi->forceFill([
            'role' => User::ROLE_MEMBER,
            'jabatan' => Petugas::JABATAN_PENGAWAS_GIZI,
            'is_active' => true,
            'status_pembayaran' => 'lunas',
        ])->save();

        $suratFile = TenantFile::create([
            'unit_sppg_id' => $unit->id,
            'uploaded_by' => $admin->id,
            'disk' => 'tenant_private',
            'path' => 'tenants/secret.pdf',
            'original_name' => 'rahasia.pdf',
            'extension' => 'pdf',
            'mime_type' => 'application/pdf',
            'size_bytes' => 50,
            'category' => 'lainnya',
            'visibility' => 'private',
        ]);
        $surat = Surat::create([
            'unit_sppg_id' => $unit->id,
            'created_by' => $admin->id,
            'jenis_surat' => 'masuk',
            'kategori_kode' => 'RHS',
            'kategori_nama' => 'Rahasia',
            'nomor_surat' => '001/RHS/2026',
            'tahun_surat' => 2026,
            'tanggal_surat' => now()->toDateString(),
            'asal_atau_tujuan' => 'BGN Pusat',
            'perihal' => 'Rahasia',
            'sifat_surat' => 'rahasia',
            'mode_pembuatan' => 'upload',
            'status' => 'diterima',
            'file_uuid' => $suratFile->uuid,
        ]);
        $suratFile->update(['fileable_type' => Surat::class, 'fileable_id' => $surat->id]);

        $this->actingAs($stafGizi)
            ->get(route('persuratan.file.stream', $suratFile->uuid))
            ->assertRedirect(route('dashboard'));

        $this->actingAs($stafGizi)
            ->getJson(route('persuratan.file.stream', $suratFile->uuid))
            ->assertStatus(403);

        // HtmlSanitizer preserves safe HTML and strips XSS
        $cleanHtml = HtmlSanitizer::sanitizeRichHtml('<p style="text-align: center; background-image: url(evil)">Judul <b onclick="alert(1)">Resmi</b><script>alert(1)</script><a href="javascript:alert(1)">Bad</a><a href="https://example.com" target="_blank">Good</a></p>');
        $this->assertStringNotContainsString('<script', $cleanHtml);
        $this->assertStringNotContainsString('onclick', $cleanHtml);
        $this->assertStringNotContainsString('javascript:', $cleanHtml);
        $this->assertStringNotContainsString('url(evil)', $cleanHtml);
        $this->assertStringContainsString('<b', $cleanHtml);
        $this->assertStringContainsString('https://example.com', $cleanHtml);

        // Kop print template escapes HTML
        $this->actingAs($admin);
        SettingKopDokumen::create([
            'unit_sppg_id' => $unit->id,
            'nama_unit' => '<script>alert(9)</script>SPPG',
            'nama_instansi_1' => '<img src=x onerror=alert(1)>',
            'layout_logo' => 'dual',
            'is_aktif' => true,
        ]);
        $kopHtmlResp = $this->get(route('aset-digital.kop-dokumen.download-template', ['format' => 'html']));
        $kopHtmlResp->assertStatus(200);
        $this->assertStringNotContainsString('<script>alert(9)</script>', $kopHtmlResp->getContent());
        $this->assertStringContainsString('&lt;script&gt;alert(9)&lt;/script&gt;', $kopHtmlResp->getContent());

        // Spreadsheet & CSV formula sanitization
        $this->assertSame("'=cmd|'/C calc'!A0", SpreadsheetSanitizer::neutralizeFormula("=cmd|'/C calc'!A0"));
        $this->assertSame("'+SUM(A1:A2)", SpreadsheetSanitizer::neutralizeFormula('+SUM(A1:A2)'));
        $this->assertSame("'-1+1", SpreadsheetSanitizer::neutralizeFormula('-1+1'));
        $this->assertSame("'@SUM(1,1)", SpreadsheetSanitizer::neutralizeFormula('@SUM(1,1)'));
        $this->assertSame('Beras Premium', SpreadsheetSanitizer::neutralizeFormula('Beras Premium'));
        $this->assertSame('', SpreadsheetSanitizer::sanitizeCsvEmail("=HYPERLINK(\"http://evil\")@test.com"));
        $this->assertSame('user@example.com', SpreadsheetSanitizer::sanitizeCsvEmail("user@example.com\n"));

        // TenantPathResolver blocks directory traversal and cross-unit file reads
        $this->assertNull(TenantPathResolver::resolveLocalReadablePath('../../.env'));
        $this->assertNull(TenantPathResolver::resolveLocalReadablePath('/files/' . $suratFile->uuid . '/stream', null, $unit->id + 999));
    }

    public function test_layanan_secrets_ssrf_guards_public_keamanan_tokens_and_ai_config_isolation(): void
    {
        [$superAdmin] = $this->makeTenant(User::ROLE_SUPERADMIN);
        [$adminA, $unitA] = $this->makeTenant(User::ROLE_ADMINISTRATOR);
        [$adminB, $unitB] = $this->makeTenant(User::ROLE_ADMINISTRATOR);

        PengaturanLayanan::create([
            'kategori' => 'storage',
            'driver' => 'cloud',
            'is_active' => true,
            'konfigurasi' => [
                'account_id' => 'acc',
                'access_key_id' => 'AKIA_KEY',
                'secret_access_key' => 'SUPER_SECRET_R2',
                'bucket' => 'bkt',
                'endpoint' => 'https://acc.r2.cloudflarestorage.com',
            ],
        ]);
        PengaturanLayanan::create([
            'kategori' => 'mail',
            'driver' => 'smtp',
            'is_active' => true,
            'konfigurasi' => ['host' => 'smtp.gmail.com', 'port' => 587, 'encryption' => 'tls', 'username' => 'a@b.com', 'password' => 'MAIL_SECRET'],
        ]);
        PengaturanLayanan::create([
            'kategori' => 'fatsecret',
            'driver' => 'oauth2',
            'is_active' => true,
            'konfigurasi' => ['client_id' => 'fs_id', 'client_secret' => 'FS_SECRET'],
        ]);
        PengaturanApi::create([
            'unit_sppg_id' => $unitA->id,
            'provider' => 'gemini',
            'api_key' => 'TENANT_A_GEMINI_KEY',
            'model' => 'auto',
            'is_active' => true,
        ]);

        // Layanan index masks and omits plaintext secrets from Inertia props
        $this->actingAs($superAdmin)
            ->get(route('admin.pengaturan.layanan.index'))
            ->assertStatus(200)
            ->assertInertia(fn ($page) => $page
                ->where('storageInfo.r2_config.secret_access_key', '')
                ->where('storageInfo.r2_config.has_secret_access_key', true)
                ->where('mailInfo.smtp_config.password', '')
                ->where('mailInfo.smtp_config.has_password', true)
                ->where('fatsecretInfo.client_secret', '')
                ->where('fatsecretInfo.has_client_secret', true)
                ->where('savedConfigs.gemini.api_key', '')
                ->where('savedConfigs.gemini.has_api_key', true)
            );

        // SSRF & DSN injection guards
        $this->actingAs($superAdmin)
            ->postJson(route('admin.pengaturan.layanan.test-storage'), [
                'driver' => 'cloud',
                'access_key_id' => 'k',
                'secret_access_key' => 's',
                'bucket' => 'b',
                'endpoint' => 'http://169.254.169.254/latest/meta-data/',
            ])
            ->assertStatus(422);

        $this->actingAs($superAdmin)
            ->postJson(route('admin.pengaturan.layanan.test-mail'), [
                'driver' => 'smtp',
                'host' => '127.0.0.1',
                'port' => 25,
                'username' => 'u',
                'password' => 'p',
            ])
            ->assertStatus(422);

        $this->actingAs($superAdmin)
            ->postJson(route('admin.pengaturan.layanan.test-database'), [
                'driver' => 'pgsql',
                'host' => 'db.example.com;sslrootcert=/etc/passwd',
                'port' => 5432,
                'database' => 'postgres',
            ])
            ->assertStatus(422);

        // Public monitoring token must NOT accept token_keamanan
        $this->get(route('keamanan.public-monitoring', ['token' => $unitA->token_keamanan]))
            ->assertStatus(404);

        // Public monitoring must NOT leak petugas phone numbers
        Petugas::create([
            'unit_sppg_id' => $unitA->id,
            'nik' => fake()->numerify('################'),
            'nama' => 'Satpam Rahasia',
            'jenis_kelamin' => 'L',
            'tempat_lahir' => 'Singaraja',
            'tanggal_lahir' => '1992-03-01',
            'alamat' => 'Jl. Keamanan',
            'no_telp' => '6281112223334',
            'email' => 'satpam@sipege.test',
            'jabatan' => Petugas::JABATAN_KEAMANAN,
            'jam_kerja' => '24 Jam',
            'status' => 'Aktif',
        ]);
        $monResp = $this->get(route('keamanan.public-monitoring', ['token' => $unitA->token_monitoring]));
        $monResp->assertStatus(200);
        $this->assertStringNotContainsString('6281112223334', $monResp->getContent());

        // Wilayah invalid code validation
        $this->getJson('/api/wilayah/regencies/../../etc')->assertStatus(404);
        $this->getJson('/api/wilayah/regencies/abc;drop')->assertStatus(422);

        // AiResiduService must NOT resolve Tenant A's API key for Tenant B
        $this->actingAs($adminB);
        HandleInertiaRequests::forgetUnitCache($unitB->id);
        $resolvedForB = app(AiResiduService::class)->resolveActiveConfig();
        if ($resolvedForB) {
            $this->assertNotSame('TENANT_A_GEMINI_KEY', $resolvedForB->api_key);
        } else {
            $this->assertNull($resolvedForB);
        }
    }

    public function test_member_user_can_render_all_operational_modules_and_deferred_props(): void
    {
        [$member, $unit] = $this->makeTenant(User::ROLE_MEMBER);
        $member->forceFill(['jabatan' => 'Kepala SPPG'])->save();
        $this->actingAs($member->fresh());

        $pages = [
            ['url' => route('dashboard'), 'component' => null, 'deferred' => null],
            ['url' => route('penerimaan.index'), 'component' => 'Penerimaan/Index', 'deferred' => 'summary,penerimaanList,suppliersList,petugasList,workOrdersList'],
            ['url' => route('residu.index'), 'component' => 'Residu/Index', 'deferred' => 'summary,allTimeSummary,residuList'],
            ['url' => route('laporan.harian-lintas-sektor'), 'component' => 'Laporan/HarianLintasSektor', 'deferred' => 'kopConfig,kepalaSppg,pejabatSppg,workOrder,calendarWorkOrders'],
            ['url' => route('laporan.laporan-mingguan'), 'component' => 'Laporan/Mingguan', 'deferred' => 'kepalaSppg,pejabatSppg,baseHariKe,workOrders,kelompokList'],
            ['url' => route('keuangan.verifikasi'), 'component' => 'Keuangan/Index', 'deferred' => 'verifikasiPoList'],
            ['url' => route('penerima-manfaat.kategori-kpm.index'), 'component' => 'Pengaturan/KategoriKpm', 'deferred' => 'kategoriList,summary'],
            ['url' => route('penerima-manfaat.daftar-kpm'), 'component' => null, 'deferred' => null],
            ['url' => route('work-order.buat'), 'component' => null, 'deferred' => null],
            ['url' => route('work-order.daftar'), 'component' => null, 'deferred' => null],
            ['url' => route('gizi.index'), 'component' => null, 'deferred' => null],
            ['url' => route('kas-bank.index'), 'component' => null, 'deferred' => null],
            ['url' => route('keuangan.transaksi'), 'component' => 'Keuangan/Index', 'deferred' => 'manualTransaksi'],
            ['url' => route('keuangan.daftar-po'), 'component' => 'Keuangan/Index', 'deferred' => 'poList'],
            ['url' => route('supplier.index'), 'component' => null, 'deferred' => null],
            ['url' => route('petugas.index'), 'component' => null, 'deferred' => null],
            ['url' => route('petugas.rekap-kehadiran'), 'component' => null, 'deferred' => null],
            ['url' => route('petugas.rekap-bonus'), 'component' => null, 'deferred' => null],
            ['url' => route('petugas.pembayaran-gaji'), 'component' => null, 'deferred' => null],
            ['url' => route('keamanan.index'), 'component' => null, 'deferred' => null],
            ['url' => route('persuratan.index'), 'component' => null, 'deferred' => null],
            ['url' => route('periode.index'), 'component' => null, 'deferred' => null],
            ['url' => route('label.index'), 'component' => null, 'deferred' => null],
            ['url' => route('aset-digital.index'), 'component' => null, 'deferred' => null],
            ['url' => route('petunjuk.index'), 'component' => null, 'deferred' => null],
        ];

        foreach ($pages as $entry) {
            $resp = $this->get($entry['url']);
            $this->assertSame(
                200,
                $resp->getStatusCode(),
                "Unexpected status for {$entry['url']} (redirect: " . ($resp->headers->get('Location') ?: 'none') . ')'
            );

            if ($entry['component'] && $entry['deferred']) {
                $version = (string) (app(HandleInertiaRequests::class)->version(request()) ?? '');
                $partialResp = $this->withHeaders([
                    'X-Inertia' => 'true',
                    'X-Inertia-Version' => $version,
                    'X-Inertia-Partial-Component' => $entry['component'],
                    'X-Inertia-Partial-Data' => $entry['deferred'],
                ])->get($entry['url']);

                $this->assertSame(200, $partialResp->getStatusCode(), "Deferred reload failed for {$entry['url']}");
            }
        }
    }
}
