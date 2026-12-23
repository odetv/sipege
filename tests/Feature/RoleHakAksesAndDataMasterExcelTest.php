<?php

namespace Tests\Feature;

use App\Models\KelompokPenerimaManfaat;
use App\Models\KeuanganSaldoAwal;
use App\Models\Periode;
use App\Models\Petugas;
use App\Models\RekeningBank;
use App\Models\Supplier;
use App\Models\UnitSppg;
use App\Models\User;
use App\Services\HakAksesService;
use App\Services\KasBankExcelService;
use App\Services\KpmExcelService;
use App\Services\PeriodeExcelService;
use App\Services\PetugasExcelService;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\SuperadminSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class RoleHakAksesAndDataMasterExcelTest extends TestCase
{
    use RefreshDatabase;

    private function writeTempXlsx(Spreadsheet $spreadsheet): string
    {
        $path = tempnam(sys_get_temp_dir(), 'sipege_xlsx_');
        $xlsxPath = $path . '.xlsx';
        @unlink($path);
        (new Xlsx($spreadsheet))->save($xlsxPath);

        return $xlsxPath;
    }

    public function test_onboarding_and_petugas_index_auto_sync_kepala_sppg_for_owner_and_member(): void
    {
        $user = User::factory()->create([
            'nama' => 'Budi Kepala SPPG',
            'role' => User::ROLE_MEMBER,
            'jabatan' => null,
            'unit_sppg_id' => null,
            'status_onboarding' => 'belum_mulai',
            'status_pembayaran' => 'lunas',
            'paket_langganan' => User::PAKET_PRO,
        ]);

        $this->actingAs($user)->from(route('onboarding.index'))->post(route('onboarding.store'), [
            'nik' => '5108050101900001',
            'nip' => '199001012025011001',
            'gelar_depan' => '',
            'nama' => 'Budi Kepala SPPG',
            'gelar_belakang' => 'S.Gz',
            'agama' => 'Islam',
            'jenis_kelamin' => 'L',
            'tempat_lahir' => 'Denpasar',
            'tanggal_lahir' => '1990-01-01',
            'jenjang_pendidikan' => 'S-I',
            'bidang_pendidikan' => 'Ilmu Gizi',
            'status_kawin' => 'Menikah',
            'provinsi_ktp' => 'Bali',
            'kabupaten_ktp' => 'Buleleng',
            'kecamatan_ktp' => 'Sukasada',
            'desa_kelurahan_ktp' => 'Tegallinggah',
            'kode_pos_ktp' => '81161',
            'alamat_lengkap_ktp' => 'Jl. Merdeka No 1',
            'provinsi_domisili' => 'Bali',
            'kabupaten_domisili' => 'Buleleng',
            'kecamatan_domisili' => 'Sukasada',
            'desa_kelurahan_domisili' => 'Tegallinggah',
            'kode_pos_domisili' => '81161',
            'alamat_lengkap_domisili' => 'Jl. Merdeka No 1',
            'latitude_domisili' => -8.15,
            'longitude_domisili' => 115.09,
            'telepon' => '6281234567890',
            'id_sppg' => 'AUTO0001',
            'kode_sppg' => '51.08.05.9001',
            'unit_nama' => 'SPPG Onboarding Auto',
            'unit_email' => 'unit.auto@sipege.test',
            'nama_yayasan' => 'Yayasan Uji Mandiri',
            'status' => 'Operasional',
            'unit_provinsi' => 'Bali',
            'unit_kabupaten' => 'Buleleng',
            'unit_kecamatan' => 'Sukasada',
            'unit_desa_kelurahan' => 'Tegallinggah',
            'kode_pos' => '81161',
            'alamat_lengkap' => 'Jl. Raya Unit No 1',
            'unit_latitude' => -8.16,
            'unit_longitude' => 115.08,
        ])->assertSessionHasNoErrors()->assertRedirect(route('onboarding.index'));

        $unit = UnitSppg::where('id_sppg', 'AUTO0001')->firstOrFail();
        $kepalaRow = Petugas::where('unit_sppg_id', $unit->id)
            ->where('jabatan', Petugas::JABATAN_KEPALA_SPPG)
            ->first();

        $this->assertNotNull($kepalaRow, 'Onboarding harus membuat baris Petugas Kepala SPPG secara otomatis.');

        // Member baru di unit yang sama harus dapat melihat Kepala SPPG pada Daftar Petugas
        $member = User::factory()->member('Pengawas Gizi')->create(['unit_sppg_id' => $unit->id]);
        $inertiaVersion = (string) (app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request()) ?? '');

        $this->actingAs($member)
            ->withHeaders([
                'X-Inertia' => 'true',
                'X-Inertia-Version' => $inertiaVersion,
                'X-Inertia-Partial-Component' => 'Petugas/Index',
                'X-Inertia-Partial-Data' => 'petugas',
            ])
            ->get(route('petugas.index'))
            ->assertStatus(200)
            ->assertJsonPath('props.petugas.0.jabatan', Petugas::JABATAN_KEPALA_SPPG);

        // Skenario unit lama tanpa baris Kepala SPPG: akses Daftar Petugas otomatis memulihkan barisnya
        Petugas::where('id', $kepalaRow->id)->forceDelete();
        $this->assertDatabaseCount('petugas', 0);

        $this->actingAs($member)
            ->withHeaders([
                'X-Inertia' => 'true',
                'X-Inertia-Version' => $inertiaVersion,
                'X-Inertia-Partial-Component' => 'Petugas/Index',
                'X-Inertia-Partial-Data' => 'petugas',
            ])
            ->get(route('petugas.index'))
            ->assertStatus(200);

        $this->assertDatabaseHas('petugas', [
            'unit_sppg_id' => $unit->id,
            'jabatan' => Petugas::JABATAN_KEPALA_SPPG,
        ]);
    }

    public function test_staff_account_creation_supports_admin_koordinator_and_koordinator_lapangan(): void
    {
        Notification::fake();

        $owner = User::factory()->withUnit()->create();
        $unit = $owner->getCachedUnitSppg();

        $eligibleRoles = [
            'admin' => ['jabatan' => Petugas::JABATAN_ADMIN, 'expected_role' => User::ROLE_MEMBER, 'expected_label' => 'Admin'],
            'korlap' => ['jabatan' => Petugas::JABATAN_KOORDINATOR_LAPANGAN, 'expected_role' => User::ROLE_MEMBER, 'expected_label' => 'Koordinator Lapangan'],
            'koor' => ['jabatan' => Petugas::JABATAN_KOORDINATOR, 'expected_role' => User::ROLE_MEMBER, 'expected_label' => 'Koordinator'],
            'masak' => ['jabatan' => Petugas::JABATAN_PENGOLAHAN, 'expected_role' => null, 'expected_label' => null],
        ];

        foreach ($eligibleRoles as $key => $meta) {
            $petugas = Petugas::create([
                'unit_sppg_id' => $unit->id,
                'nama' => 'Petugas ' . $key,
                'nik' => '510805010191' . str_pad((string) rand(1000, 9999), 4, '0', STR_PAD_LEFT),
                'jenis_kelamin' => 'L',
                'tempat_lahir' => 'Singaraja',
                'tanggal_lahir' => '1993-02-02',
                'alamat' => 'Jl. Pengujian',
                'no_telp' => '628111222333',
                'email' => "{$key}.staff@sipege.test",
                'jabatan' => $meta['jabatan'],
                'jam_kerja' => '07.00 - 16.00',
                'status' => 'Aktif',
            ]);

            $resp = $this->actingAs($owner)->post(route('petugas.create-account', $petugas));
            $resp->assertRedirect();

            if ($meta['expected_role'] !== null) {
                $createdUser = User::where('email', "{$key}.staff@sipege.test")->first();
                $this->assertNotNull($createdUser, "Akun login harus terbuat untuk jabatan {$meta['jabatan']}.");
                $this->assertSame($meta['expected_role'], $createdUser->role);
                $this->assertSame($meta['expected_label'], $createdUser->jabatan);
                $this->assertSame($unit->id, $createdUser->unit_sppg_id);
            } else {
                $this->assertNull(User::where('email', "{$key}.staff@sipege.test")->first());
            }
        }
    }

    public function test_granular_hak_akses_defaults_and_superadmin_customization(): void
    {
        $ownerAdmin = User::factory()->withUnit()->create();
        $unit = $ownerAdmin->getCachedUnitSppg();

        $memberAdmin = User::factory()->member('Admin')->create(['unit_sppg_id' => $unit->id]);
        $memberKorlap = User::factory()->member('Koordinator Lapangan')->create(['unit_sppg_id' => $unit->id]);
        $memberKoor = User::factory()->member('Koordinator')->create(['unit_sppg_id' => $unit->id]);
        $memberGizi = User::factory()->member('Pengawas Gizi')->create(['unit_sppg_id' => $unit->id]);
        $memberKeuangan = User::factory()->member('Pengawas Keuangan')->create(['unit_sppg_id' => $unit->id]);
        $superAdmin = User::factory()->superadmin()->create();

        // 1. Default matrix check sesuai ketentuan user
        // Admin (member) dapat akses Data Master, Persuratan, Aset Digital, Cadangkan & Pulihkan; diblokir di Gizi, Keuangan, Pengguna, Pengaturan
        $this->assertTrue(HakAksesService::can($memberAdmin, 'data_master', 'view'));
        $this->assertTrue(HakAksesService::can($memberAdmin, 'persuratan', 'view'));
        $this->assertTrue(HakAksesService::can($memberAdmin, 'aset_digital', 'view'));
        $this->assertTrue(HakAksesService::can($memberAdmin, 'cadangkan_pulihkan', 'view'));
        $this->assertFalse(HakAksesService::can($memberAdmin, 'gizi', 'view'));
        $this->assertFalse(HakAksesService::can($memberAdmin, 'keuangan', 'view'));
        $this->assertFalse(HakAksesService::can($memberAdmin, 'pengguna', 'view'));
        $this->assertFalse(HakAksesService::can($memberAdmin, 'pengaturan', 'view'));

        // Tenant Admin (Kepala SPPG) dapat akses semua modul unit termasuk Cadangkan & Pulihkan, tapi DIBLOKIR di Pengguna & Pengaturan
        $this->assertTrue(HakAksesService::can($ownerAdmin, 'data_master', 'create_account'));
        $this->assertTrue(HakAksesService::can($ownerAdmin, 'cadangkan_pulihkan', 'view'));
        $this->assertFalse(HakAksesService::can($ownerAdmin, 'pengguna', 'view'));
        $this->assertFalse(HakAksesService::can($ownerAdmin, 'pengaturan', 'view'));

        // Koordinator & Korlap bisa Penerimaan, Residu, Keamanan, Laporan, Label, Petunjuk; tidak bisa Gizi/Keuangan/Data Master/Persuratan
        $this->assertTrue(HakAksesService::can($memberKorlap, 'penerimaan', 'create'));
        $this->assertTrue(HakAksesService::can($memberKoor, 'residu', 'create'));
        $this->assertFalse(HakAksesService::can($memberKorlap, 'data_master', 'view'));
        $this->assertFalse(HakAksesService::can($memberKoor, 'persuratan', 'view'));

        // Pengawas Gizi -> Gizi ya, Keuangan tidak; Pengawas Keuangan -> Keuangan ya, Gizi tidak
        $this->assertTrue(HakAksesService::can($memberGizi, 'gizi', 'view'));
        $this->assertFalse(HakAksesService::can($memberGizi, 'keuangan', 'view'));
        $this->assertTrue(HakAksesService::can($memberKeuangan, 'keuangan', 'approve'));
        $this->assertFalse(HakAksesService::can($memberKeuangan, 'gizi', 'view'));

        // Enforce runtime route access
        $this->actingAs($memberAdmin)->get(route('admin.pengaturan.cadangkan-pulihkan.index'))->assertStatus(200);
        $this->actingAs($memberAdmin)->get(route('persuratan.index'))->assertStatus(200);
        $this->actingAs($memberKorlap)->get(route('persuratan.index'))->assertRedirect(route('dashboard'));
        $this->actingAs($ownerAdmin)->get(route('admin.pengguna.index'))->assertRedirect(route('dashboard'));
        $this->actingAs($ownerAdmin)->get(route('admin.sppg.index'))->assertRedirect(route('dashboard'));
        $this->actingAs($ownerAdmin)->get(route('admin.pengaturan.hak-akses.index'))->assertRedirect(route('dashboard'));

        // 2. Superadmin mengubah matriks secara rinci hingga sub-halaman & tindakan:
        //    nonaktifkan 'import' di data_master untuk Pengawas Gizi, buka sub-menu database pangan & rancang otomatis untuk Admin,
        //    serta uji pembatasan granular pada sub-halaman Data Master, Keuangan, Laporan Petugas, Aset Digital & Petunjuk
        $config = HakAksesService::getDefaults();
        $config['modules']['data_master']['actions']['import']['jabatans'] = [Petugas::JABATAN_KEPALA_SPPG, Petugas::JABATAN_ADMIN];
        $config['modules']['gizi']['jabatans'][] = Petugas::JABATAN_ADMIN;
        $config['modules']['gizi']['actions']['menu_database_pangan']['jabatans'][] = Petugas::JABATAN_ADMIN;

        $this->actingAs($superAdmin)
            ->put(route('admin.pengaturan.hak-akses.update'), ['modules' => $config['modules']])
            ->assertRedirect();

        $this->assertFalse(HakAksesService::can($memberGizi, 'data_master', 'import'));
        $this->assertTrue(HakAksesService::can($memberAdmin, 'gizi', 'view'));
        $this->actingAs($memberAdmin)->get(route('gizi.index'))->assertStatus(200);
        $this->actingAs($memberAdmin)->get(route('gizi.analisa-pm'))->assertRedirect(route('dashboard'));
        $this->actingAs($memberGizi)
            ->postJson(route('petugas.import-excel'), [])
            ->assertStatus(403);

        // Uji blokir sub-menu spesifik Data Master, Keuangan, Laporan Petugas, Aset Digital & Petunjuk per jabatan
        $config['modules']['data_master']['actions']['menu_petugas']['jabatans'] = [Petugas::JABATAN_KEPALA_SPPG];
        $config['modules']['keuangan']['actions']['menu_persetujuan']['jabatans'] = [Petugas::JABATAN_KEPALA_SPPG];
        $config['modules']['laporan_petugas']['actions']['menu_pembayaran_gaji']['jabatans'] = [Petugas::JABATAN_KEPALA_SPPG];
        $config['modules']['aset_digital']['actions']['kop_dokumen']['jabatans'] = [Petugas::JABATAN_KEPALA_SPPG];
        $config['modules']['petunjuk']['actions']['menu_sop']['all_jabatan'] = false;
        $config['modules']['petunjuk']['actions']['menu_sop']['jabatans'] = [Petugas::JABATAN_KEPALA_SPPG];

        $this->actingAs($superAdmin)
            ->put(route('admin.pengaturan.hak-akses.update'), ['modules' => $config['modules']])
            ->assertRedirect();

        $this->actingAs($memberAdmin)->get(route('petugas.index'))->assertRedirect(route('dashboard'));
        $this->actingAs($memberAdmin)->get(route('supplier.index'))->assertStatus(200);
        $this->actingAs($memberKeuangan)->get(route('keuangan.persetujuan'))->assertRedirect(route('dashboard'));
        $this->actingAs($memberKeuangan)->get(route('keuangan.index'))->assertStatus(200);
        $this->actingAs($memberAdmin)->get(route('petugas.pembayaran-gaji'))->assertRedirect(route('dashboard'));
        $this->actingAs($memberAdmin)->get(route('petugas.rekap-kehadiran'))->assertStatus(200);
        $this->actingAs($memberAdmin)->get(route('aset-digital.kop-dokumen'))->assertRedirect(route('dashboard'));
        $this->actingAs($memberAdmin)->get(route('aset-digital.index'))->assertStatus(200);
        $this->actingAs($memberKorlap)->get(route('petunjuk.sop'))->assertRedirect(route('dashboard'));
        $this->actingAs($memberKorlap)->get(route('petunjuk.juknis'))->assertStatus(200);

        // Reset kembali ke default
        $this->actingAs($superAdmin)
            ->post(route('admin.pengaturan.hak-akses.reset'))
            ->assertRedirect();
        $this->assertFalse(HakAksesService::can($memberAdmin, 'gizi', 'view'));
        $this->assertTrue(HakAksesService::can($memberGizi, 'data_master', 'import'));
        $this->actingAs($memberAdmin)->get(route('petugas.index'))->assertStatus(200);
    }

    public function test_paket_langganan_tier_limits_and_child_inheritance_in_hak_akses(): void
    {
        $superAdmin = User::factory()->superadmin()->create();

        $basicOwner = User::factory()->withUnit()->create([
            'paket_langganan' => User::PAKET_BASIC,
            'jabatan' => Petugas::JABATAN_KEPALA_SPPG,
        ]);
        $basicOwner->forceFill(['role' => User::ROLE_ADMINISTRATOR, 'status_pembayaran' => 'lunas'])->save();

        $standartOwner = User::factory()->withUnit()->create([
            'paket_langganan' => User::PAKET_STANDART,
            'jabatan' => Petugas::JABATAN_KEPALA_SPPG,
        ]);
        $standartOwner->forceFill(['role' => User::ROLE_ADMINISTRATOR, 'status_pembayaran' => 'lunas'])->save();

        $proOwner = User::factory()->withUnit()->create([
            'paket_langganan' => User::PAKET_PRO,
            'jabatan' => Petugas::JABATAN_KEPALA_SPPG,
        ]);
        $proOwner->forceFill(['role' => User::ROLE_ADMINISTRATOR, 'status_pembayaran' => 'lunas'])->save();

        $freeOwner = User::factory()->withUnit()->create([
            'paket_langganan' => User::PAKET_FREE,
            'jabatan' => Petugas::JABATAN_KEPALA_SPPG,
        ]);
        $freeOwner->forceFill(['role' => User::ROLE_ADMINISTRATOR, 'status_pembayaran' => 'lunas'])->save();

        // 1. Basic: Utama (Dashboard, Data Master incl. Import/Export/Buat Akun), Operasional (Penerimaan, Gizi, Label), Laporan Umum, Petunjuk diizinkan.
        //    Keuangan, Keamanan, Laporan Petugas, Laporan PM, Residu, Aset Digital, Surat, & Cadangkan Pulihkan dibatasi.
        $this->assertTrue(HakAksesService::can($basicOwner, 'dashboard', 'view'));
        $this->assertTrue(HakAksesService::can($basicOwner, 'data_master', 'view'));
        $this->assertTrue(HakAksesService::can($basicOwner, 'data_master', 'import'));
        $this->assertTrue(HakAksesService::can($basicOwner, 'data_master', 'export'));
        $this->assertTrue(HakAksesService::can($basicOwner, 'data_master', 'create_account'));
        $this->assertTrue(HakAksesService::can($basicOwner, 'penerimaan', 'view'));
        $this->assertTrue(HakAksesService::can($basicOwner, 'gizi', 'create'));
        $this->assertTrue(HakAksesService::can($basicOwner, 'label', 'create'));
        $this->assertTrue(HakAksesService::can($basicOwner, 'laporan', 'view'));
        $this->assertTrue(HakAksesService::can($basicOwner, 'petunjuk', 'view'));

        $this->assertFalse(HakAksesService::can($basicOwner, 'data_master', 'rekap_distribusi'));
        $this->assertFalse(HakAksesService::can($basicOwner, 'data_master', 'presensi_gaji'));
        $this->assertFalse(HakAksesService::can($basicOwner, 'gizi', 'submit_finance'));
        $this->assertFalse(HakAksesService::can($basicOwner, 'keuangan', 'view'));
        $this->assertFalse(HakAksesService::can($basicOwner, 'keamanan', 'view'));
        $this->assertFalse(HakAksesService::can($basicOwner, 'residu', 'view'));
        $this->assertFalse(HakAksesService::can($basicOwner, 'residu', 'ai_parse'));
        $this->assertFalse(HakAksesService::can($basicOwner, 'aset_digital', 'view'));
        $this->assertFalse(HakAksesService::can($basicOwner, 'persuratan', 'view'));
        $this->assertFalse(HakAksesService::can($basicOwner, 'cadangkan_pulihkan', 'view'));

        $this->actingAs($basicOwner)->get(route('keuangan.index'))->assertRedirect(route('dashboard'));
        $this->actingAs($basicOwner)->get(route('penerima-manfaat.rekap-distribusi'))->assertRedirect(route('dashboard'));
        $this->actingAs($basicOwner)->postJson(route('residu.ai-parse'), ['mode' => 'text', 'prompt' => 'test'])->assertStatus(403);

        // 2. Standart: membuka Keuangan, Laporan Petugas, Laporan PM (Rekap Distribusi & Insentif), Aset Digital, & Cadangkan & Pulihkan,
        //    sedangkan Keamanan, Laporan Residu, & Surat dibatasi ke Pro / Trial
        $this->assertTrue(HakAksesService::can($standartOwner, 'data_master', 'rekap_distribusi'));
        $this->assertTrue(HakAksesService::can($standartOwner, 'data_master', 'presensi_gaji'));
        $this->assertTrue(HakAksesService::can($standartOwner, 'gizi', 'submit_finance'));
        $this->assertTrue(HakAksesService::can($standartOwner, 'keuangan', 'approve'));
        $this->assertTrue(HakAksesService::can($standartOwner, 'aset_digital', 'view'));
        $this->assertTrue(HakAksesService::can($standartOwner, 'cadangkan_pulihkan', 'view'));
        $this->assertFalse(HakAksesService::can($standartOwner, 'keamanan', 'view'));
        $this->assertFalse(HakAksesService::can($standartOwner, 'residu', 'view'));
        $this->assertFalse(HakAksesService::can($standartOwner, 'residu', 'ai_parse'));
        $this->assertFalse(HakAksesService::can($standartOwner, 'persuratan', 'view'));

        $this->actingAs($standartOwner)->get(route('keuangan.index'))->assertStatus(200);
        $this->actingAs($standartOwner)->get(route('penerima-manfaat.rekap-distribusi'))->assertStatus(200);
        $this->actingAs($standartOwner)->postJson(route('residu.ai-parse'), ['mode' => 'text', 'prompt' => 'test'])->assertStatus(403);

        // 3. Pro & Free: seluruh modul & aksi (Keamanan, Laporan Residu AI, Surat, Cadangkan & Pulihkan) dibuka
        $this->assertTrue(HakAksesService::can($proOwner, 'residu', 'ai_parse'));
        $this->assertTrue(HakAksesService::can($proOwner, 'keamanan', 'view'));
        $this->assertTrue(HakAksesService::can($proOwner, 'persuratan', 'view'));
        $this->assertTrue(HakAksesService::can($proOwner, 'cadangkan_pulihkan', 'view'));
        $this->assertTrue(HakAksesService::can($freeOwner, 'keamanan', 'view'));
        $this->assertTrue(HakAksesService::can($freeOwner, 'residu', 'ai_parse'));
        $this->assertTrue(HakAksesService::can($freeOwner, 'persuratan', 'view'));

        // 4. Child user dengan kolom paket_langganan lama 'pro' tetap mengikuti paket induknya ('basic')
        $basicChild = User::factory()->member(Petugas::JABATAN_PENGAWAS_KEUANGAN)->create([
            'unit_sppg_id' => $basicOwner->unit_sppg_id,
            'paket_langganan' => User::PAKET_PRO,
        ]);
        $this->assertSame(User::PAKET_BASIC, HakAksesService::resolveUserPaket($basicChild));
        $this->assertFalse(HakAksesService::can($basicChild, 'keuangan', 'view'));

        // 5. Superadmin dapat mengubah izin paket dari Hak Akses Editor (mis. buka Keuangan untuk Basic)
        $config = HakAksesService::getDefaults();
        $config['modules']['keuangan']['pakets'][] = User::PAKET_BASIC;
        $config['modules']['keuangan']['actions']['menu_persetujuan']['pakets'][] = User::PAKET_BASIC;

        $this->actingAs($superAdmin)
            ->put(route('admin.pengaturan.hak-akses.update'), ['modules' => $config['modules']])
            ->assertRedirect();

        $this->assertTrue(HakAksesService::can($basicOwner, 'keuangan', 'view'));
        $this->assertTrue(HakAksesService::can($basicChild, 'keuangan', 'view'));

        $this->actingAs($superAdmin)
            ->post(route('admin.pengaturan.hak-akses.reset'))
            ->assertRedirect();

        // 6. Superadmin mengelola paket langganan & checklist fiturnya dari /admin/paket-langganan:
        //    perubahan langsung tersinkron ke HakAksesService dan kartu pengguna
        $adminPaketRes = $this->actingAs($superAdmin)->get(route('admin.pengaturan.paket-langganan.index'));
        $adminPaketRes->assertOk();
        $adminProps = $adminPaketRes->viewData('page')['props'];
        $this->assertSame(7, $adminProps['packageFeatures']['basic']['included_count']);

        $defaultsPaket = \App\Services\PaketLanggananService::getDefaults();
        $packageAccess = \App\Services\PaketLanggananService::exportPackageAccessMap();
        $packageAccess['basic']['keuangan'] = true;
        $packageAccess['basic']['laporan_petugas'] = true;
        $packageAccess['standart']['persuratan'] = true;

        $this->actingAs($superAdmin)
            ->put(route('admin.pengaturan.paket-langganan.update'), [
                'pakets' => $defaultsPaket['pakets'],
                'rekening' => $defaultsPaket['rekening'],
                'package_access' => $packageAccess,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertTrue(HakAksesService::can($basicOwner, 'keuangan', 'view'));
        $this->assertTrue(HakAksesService::can($basicOwner, 'data_master', 'presensi_gaji'));
        $this->assertTrue(HakAksesService::can($standartOwner, 'persuratan', 'view'));

        $updatedMatrix = \App\Services\PaketLanggananService::getPackageFeatureMatrix();
        $this->assertSame(9, $updatedMatrix['basic']['included_count']);
        $this->assertSame(13, $updatedMatrix['standart']['included_count']);

        $this->actingAs($superAdmin)
            ->post(route('admin.pengaturan.paket-langganan.reset'))
            ->assertRedirect();

        $this->assertFalse(HakAksesService::can($basicOwner, 'keuangan', 'view'));
        $this->assertFalse(HakAksesService::can($basicOwner, 'data_master', 'presensi_gaji'));
        $this->assertFalse(HakAksesService::can($standartOwner, 'persuratan', 'view'));
    }

    public function test_superadmin_has_no_sppg_can_manage_all_sppg_and_register_blocks_role_superadmin(): void
    {
        $superAdmin = User::factory()->superadmin()->withUnit()->create();
        $this->assertNull($superAdmin->fresh()->unit_sppg_id);
        $this->assertNull($superAdmin->fresh()->jabatan);
        $this->assertNull($superAdmin->fresh()->paket_langganan);
        $this->assertNull($superAdmin->fresh()->siklus_langganan);
        $this->assertNull($superAdmin->fresh()->nominal_langganan);
        $this->assertNull($superAdmin->fresh()->status_pembayaran);
        $this->assertNull($superAdmin->getCachedUnitSppg());
        $this->assertSame([], HakAksesService::resolveUserJabatans($superAdmin));
        $this->assertSame(0, UnitSppg::where('user_id', $superAdmin->id)->count());

        // Superadmin dilarang masuk / membuat SPPG via onboarding
        $this->actingAs($superAdmin)->get(route('onboarding.index'))->assertRedirect(route('dashboard'));
        $this->actingAs($superAdmin)->post(route('onboarding.store'), ['unit_nama' => 'Hack'])->assertRedirect(route('dashboard'));

        // Superadmin dapat mengakses /dashboard dan seluruh halaman khusus Superadmin tanpa SPPG
        $owner = User::factory()->withUnit()->create();
        $unit = $owner->getCachedUnitSppg();

        $this->actingAs($superAdmin)->get(route('dashboard'))->assertStatus(200);
        $this->actingAs($superAdmin)->get(route('admin.sppg.index'))->assertStatus(200);
        $this->actingAs($superAdmin)->get(route('admin.sppg.index', ['search' => 'tegallinggah', 'status' => 'Operasional']))->assertStatus(200);
        $this->actingAs($superAdmin)->get(route('admin.pengguna.index'))->assertStatus(200);
        $this->actingAs($superAdmin)->get(route('admin.pengaturan.paket-langganan.index'))->assertStatus(200);
        $this->actingAs($superAdmin)->get(route('admin.pengaturan.hak-akses.index'))->assertStatus(200);
        $this->actingAs($superAdmin)->get(route('admin.pengaturan.layanan.index'))->assertStatus(200);
        $this->actingAs($superAdmin)->get(route('admin.pengaturan.cadangkan-pulihkan.index'))->assertStatus(200);
        $this->actingAs($superAdmin)->put(route('admin.sppg.update', $unit->uuid), [
            'nama' => 'SPPG Dikelola Superadmin',
            'status' => 'Suspend Ringan',
            'user_id' => $owner->id,
        ])->assertRedirect();

        $this->assertSame('SPPG Dikelola Superadmin', $unit->fresh()->nama);
        $this->assertSame('Suspend Ringan', $unit->fresh()->status);

        // Menjadikan superadmin sebagai pemilik unit lewat /admin/sppg ditolak
        $this->actingAs($superAdmin)->put(route('admin.sppg.update', $unit->uuid), [
            'nama' => 'SPPG Invalid',
            'status' => 'Operasional',
            'user_id' => $superAdmin->id,
        ])->assertSessionHas('error');

        // Registrasi publik oleh tamu wajib menolak parameter role=superadmin atau role=administrator
        $this->app['auth']->logout();
        $this->post(route('register'), [
            'nama' => 'Penyerang',
            'email' => 'attacker@sipege.test',
            'password' => 'Rahasia!12345',
            'password_confirmation' => 'Rahasia!12345',
            'role' => 'superadmin',
        ])->assertSessionHasErrors('role');

        $this->assertNull(User::where('email', 'attacker@sipege.test')->first());

        // Endpoint simulasi verifikasi email tidak boleh ada di aplikasi
        $this->assertFalse(\Illuminate\Support\Facades\Route::has('verification.simulate'));
        $unverified = User::factory()->unverified()->guest()->create();
        $this->actingAs($unverified)->post('/email/simulate-verify')->assertStatus(404);
    }

    public function test_superadmin_seeder_and_database_seeder_work_without_linking_sppg_to_superadmin(): void
    {
        putenv('SUPERADMIN_EMAIL=root.superadmin@sipege.test');
        putenv('SUPERADMIN_PASSWORD=SuperSecure!Pass2026');
        putenv('SUPERADMIN_NAME=Root Superadmin');
        $_ENV['SUPERADMIN_EMAIL'] = 'root.superadmin@sipege.test';
        $_ENV['SUPERADMIN_PASSWORD'] = 'SuperSecure!Pass2026';
        $_ENV['SUPERADMIN_NAME'] = 'Root Superadmin';
        $_SERVER['SUPERADMIN_EMAIL'] = 'root.superadmin@sipege.test';
        $_SERVER['SUPERADMIN_PASSWORD'] = 'SuperSecure!Pass2026';
        $_SERVER['SUPERADMIN_NAME'] = 'Root Superadmin';

        $this->seed(DatabaseSeeder::class);

        $superadmin = User::where('email', 'root.superadmin@sipege.test')->first();
        $this->assertNotNull($superadmin);
        $this->assertSame(User::ROLE_SUPERADMIN, $superadmin->role);
        $this->assertNull($superadmin->unit_sppg_id);
        $this->assertNull($superadmin->jabatan);
        $this->assertNull($superadmin->paket_langganan);
        $this->assertNull($superadmin->siklus_langganan);
        $this->assertNull($superadmin->nominal_langganan);
        $this->assertNull($superadmin->status_pembayaran);
        $this->assertSame(0, UnitSppg::where('user_id', $superadmin->id)->count());

        $demoUnit = UnitSppg::where('id_sppg', 'QQCV0LUG')->first();
        $this->assertNotNull($demoUnit);
        $this->assertNotSame($superadmin->id, $demoUnit->user_id);
        $this->assertSame(9, Periode::where('unit_sppg_id', $demoUnit->id)->count());
        $this->assertGreaterThan(0, Supplier::where('unit_sppg_id', $demoUnit->id)->count());
        $this->assertGreaterThan(0, Petugas::where('unit_sppg_id', $demoUnit->id)->count());
        $this->assertGreaterThan(0, KelompokPenerimaManfaat::where('unit_sppg_id', $demoUnit->id)->count());

        // Jalankan ulang SuperadminSeeder saja untuk memastikan idempotensi & zero SPPG tetap terjaga
        $this->seed(SuperadminSeeder::class);
        $this->assertNull($superadmin->fresh()->unit_sppg_id);
    }

    public function test_data_master_full_export_and_import_excel_for_petugas_kpm_periode_and_kas_bank(): void
    {
        $owner = User::factory()->withUnit()->create();
        $unit = $owner->getCachedUnitSppg();

        // ─── 1. Petugas Export & Import Roundtrip (+ formula injection check) ──
        $petugasExcel = app(PetugasExcelService::class);
        $petugas = Petugas::create([
            'unit_sppg_id' => $unit->id,
            'urutan' => 1,
            'nama' => '=CMD|calc',
            'nik' => '5108051212900099',
            'jenis_kelamin' => 'L',
            'tempat_lahir' => 'Buleleng',
            'tanggal_lahir' => '1990-12-12',
            'alamat' => 'Jl. Mawar',
            'no_telp' => '6281222333444',
            'email' => 'import.uji@sipege.test',
            'jabatan' => 'Admin',
            'jenis_bank' => 'BNI',
            'nomor_rekening' => '1234567890',
            'jam_kerja' => '07.00 - 16.00',
            'gaji_harian_bgn' => 100000,
            'bonus_harian_mitra' => 25000,
            'iuran_bpjs_tk' => 16800,
            'status' => 'Aktif',
        ]);

        $exportedPetugasFile = $this->writeTempXlsx($petugasExcel->buildExportSpreadsheet(collect([$petugas]), $unit));
        $loadedPetugas = IOFactory::load($exportedPetugasFile);
        $exportedNama = (string) $loadedPetugas->getSheetByName('Daftar Petugas')->getCell('C2')->getValue();
        $this->assertStringStartsWith("'", $exportedNama);

        $petugas->forceDelete();
        $uploadedPetugas = new UploadedFile($exportedPetugasFile, 'petugas.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
        $this->actingAs($owner)->post(route('petugas.import-excel'), ['file' => $uploadedPetugas, 'mode' => 'upsert'])
            ->assertRedirect();
        $this->assertDatabaseHas('petugas', ['unit_sppg_id' => $unit->id, 'nik' => '5108051212900099', 'jabatan' => 'Admin']);
        @unlink($exportedPetugasFile);

        // ─── 2. Daftar KPM Export & Import 2-Sheet Roundtrip ──
        $kpmExcel = app(KpmExcelService::class);
        $kpm = KelompokPenerimaManfaat::create([
            'unit_sppg_id' => $unit->id,
            'nama_kelompok' => 'SD Negeri 1 Uji',
            'is_aktif' => true,
            'kategori' => 'SD',
            'jenis_kepemilikan' => 'Negeri',
            'tipe_identitas' => 'NPSN',
            'kode_identitas' => '50100100',
            'nama_kepala' => 'Kepala SD',
            'email_kepala' => 'kepala@sd.test',
            'telepon_kepala' => '628111111111',
            'nama_pic' => 'PIC SD',
            'email_pic' => 'pic@sd.test',
            'telepon_pic' => '628222222222',
            'provinsi' => 'Bali',
            'kabupaten' => 'Buleleng',
            'kecamatan' => 'Sukasada',
            'desa_kelurahan' => 'Tegallinggah',
            'kode_pos' => '81161',
            'alamat_lengkap' => 'Jl. Pendidikan No 5',
            'latitude' => -8.15,
            'longitude' => 115.09,
            'total_laki_laki' => 10,
            'total_perempuan' => 15,
            'total_porsi_kecil' => 25,
            'total_porsi_besar' => 0,
            'total_penerima' => 25,
        ]);
        $kpm->rincian()->create([
            'sub_kategori' => 'Kelas 1 - 3',
            'jenis_porsi' => 'Porsi Kecil',
            'waktu_batas_makan' => '10:30',
            'jumlah_laki_laki' => 10,
            'jumlah_perempuan' => 15,
            'total' => 25,
        ]);
        $kpm->load('rincian');

        $exportedKpmFile = $this->writeTempXlsx($kpmExcel->buildExportSpreadsheet(collect([$kpm]), $unit));
        $kpm->rincian()->delete();
        $kpm->forceDelete();

        $uploadedKpm = new UploadedFile($exportedKpmFile, 'kpm.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
        $this->actingAs($owner)->post(route('penerima-manfaat.import-excel'), ['file' => $uploadedKpm, 'mode' => 'upsert'])
            ->assertRedirect();
        $restoredKpm = KelompokPenerimaManfaat::where('unit_sppg_id', $unit->id)->where('nama_kelompok', 'SD Negeri 1 Uji')->first();
        $this->assertNotNull($restoredKpm);
        $this->assertSame(25, $restoredKpm->total_penerima);
        $this->assertSame(1, $restoredKpm->rincian()->count());
        @unlink($exportedKpmFile);

        // ─── 3. Periode Export & Import Roundtrip ──
        $periodeExcel = app(PeriodeExcelService::class);
        $periode = Periode::create([
            'unit_sppg_id' => $unit->id,
            'nomor_periode' => 1,
            'tanggal_mulai' => '2026-05-04',
            'tanggal_selesai' => '2026-05-16',
            'is_penyesuaian' => false,
            'tampilkan_di_list' => true,
            'keterangan' => 'Periode Awal Uji',
        ]);
        $exportedPeriodeFile = $this->writeTempXlsx($periodeExcel->buildExportSpreadsheet(collect([$periode]), $unit));
        $periode->delete();

        $uploadedPeriode = new UploadedFile($exportedPeriodeFile, 'periode.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
        $this->actingAs($owner)->post(route('periode.import-excel'), ['file' => $uploadedPeriode, 'mode' => 'upsert'])
            ->assertRedirect();
        $this->assertDatabaseHas('periodes', ['unit_sppg_id' => $unit->id, 'nomor_periode' => 1, 'keterangan' => 'Periode Awal Uji']);
        @unlink($exportedPeriodeFile);

        // ─── 4. Kas & Bank Export & Import (Rekening Bank + Saldo Awal) Roundtrip ──
        $kasExcel = app(KasBankExcelService::class);
        $rek = RekeningBank::create([
            'unit_sppg_id' => $unit->id,
            'user_id' => $owner->id,
            'jenis_bank' => 'BNI',
            'nama_rekening' => 'SPPG Unit Uji',
            'nomor_rekening' => '9876543210',
            'nomor_virtual_account' => '888800001234',
            'kantor_cabang' => 'Singaraja',
            'is_utama' => true,
            'status_aktif' => true,
        ]);
        $saldo = KeuanganSaldoAwal::create([
            'unit_sppg_id' => $unit->id,
            'user_id' => $owner->id,
            'tanggal' => '2026-05-01',
            'nominal' => 50000000,
            'is_locked' => true,
            'keterangan' => 'Saldo Pembukaan Uji',
        ]);

        $exportedKasFile = $this->writeTempXlsx($kasExcel->buildExportSpreadsheet(collect([$rek]), $saldo, $unit));
        $rek->delete();
        $saldo->delete();

        $uploadedKas = new UploadedFile($exportedKasFile, 'kas_bank.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
        $this->actingAs($owner)->post(route('kas-bank.import-excel'), ['file' => $uploadedKas, 'mode' => 'upsert'])
            ->assertRedirect();
        $this->assertDatabaseHas('rekening_banks', ['unit_sppg_id' => $unit->id, 'nomor_rekening' => '9876543210', 'is_utama' => true]);
        $this->assertDatabaseHas('keuangan_saldo_awals', ['unit_sppg_id' => $unit->id, 'nominal' => 50000000.0]);
        @unlink($exportedKasFile);

        // Pastikan endpoint template-excel & export-excel HTTP merespons 200 untuk seluruh Data Master
        foreach ([
            'petugas.template-excel',
            'petugas.export-excel',
            'penerima-manfaat.template-excel',
            'penerima-manfaat.export-excel',
            'supplier.template-excel',
            'supplier.export-excel',
            'periode.template-excel',
            'periode.export-excel',
            'kas-bank.template-excel',
            'kas-bank.export-excel',
        ] as $routeName) {
            $this->actingAs($owner)->get(route($routeName))->assertStatus(200);
        }
    }

    public function test_superadmin_kelola_sppg_detail_tabs_and_role_eligibility_rules(): void
    {
        $superAdmin = User::factory()->superadmin()->create();

        $ownerUnitA = User::factory()->withUnit()->create();
        $unitA = $ownerUnitA->getCachedUnitSppg();

        $ownerUnitB = User::factory()->withUnit()->create();
        $unitB = $ownerUnitB->getCachedUnitSppg();

        $memberUnitB = User::factory()->member()->create([
            'unit_sppg_id' => $unitB->id,
            'status_onboarding' => 'selesai',
        ]);

        $freeUserKepala = User::factory()->guest()->create(['unit_sppg_id' => null]);
        $freeUserGizi = User::factory()->guest()->create(['unit_sppg_id' => null]);
        $freeUserKeuangan = User::factory()->guest()->create(['unit_sppg_id' => null]);

        // Non-superadmin ditolak mengakses detail SPPG
        $this->actingAs($ownerUnitA)->get(route('admin.sppg.show', $unitA->uuid))
            ->assertRedirect(route('dashboard'));

        // URL dengan numeric ID wajib ditolak (404), harus pakai UUID
        $this->assertTrue(\Illuminate\Support\Str::isUuid($unitA->uuid));
        $this->actingAs($superAdmin)->get("/admin/kelola-sppg/{$unitA->id}")->assertStatus(404);

        // Superadmin melihat Show SPPG & eligibleUsers tidak boleh memuat user dari unit B atau superadmin
        $response = $this->actingAs($superAdmin)->get(route('admin.sppg.show', $unitA->uuid));
        $response->assertStatus(200);
        $response->assertInertia(fn ($page) => $page
            ->component('Admin/Sppg/Show')
            ->where('unitSppg.id', $unitA->id)
            ->etc()
        );

        $eligibleIds = collect($response->viewData('page')['props']['eligibleUsers'])->pluck('id')->all();
        $this->assertContains($freeUserKepala->id, $eligibleIds);
        $this->assertNotContains($ownerUnitB->id, $eligibleIds);
        $this->assertNotContains($memberUnitB->id, $eligibleIds);
        $this->assertNotContains($superAdmin->id, $eligibleIds);

        // Menetapkan user dari unit B sebagai Kepala SPPG / Pengawas unit A wajib ditolak
        $this->actingAs($superAdmin)->put(route('admin.sppg.kepala.update', $unitA->uuid), [
            'action_type' => 'assign_user',
            'user_id' => $memberUnitB->id,
        ])->assertSessionHas('error');

        $this->actingAs($superAdmin)->put(route('admin.sppg.pengawas.update', ['unitSppg' => $unitA->uuid, 'type' => 'gizi']), [
            'action_type' => 'assign_user',
            'user_id' => $ownerUnitB->id,
        ])->assertSessionHas('error');

        // Menetapkan pengguna yang belum tertaut SPPG sebagai Kepala SPPG unit A berhasil
        $this->actingAs($superAdmin)->put(route('admin.sppg.kepala.update', $unitA->uuid), [
            'action_type' => 'assign_user',
            'user_id' => $freeUserKepala->id,
        ])->assertSessionHas('success');

        $this->assertSame($freeUserKepala->id, $unitA->fresh()->user_id);
        $this->assertSame($unitA->id, $freeUserKepala->fresh()->unit_sppg_id);
        $this->assertSame(User::ROLE_ADMINISTRATOR, $freeUserKepala->fresh()->role);
        $this->assertSame(Petugas::JABATAN_KEPALA_SPPG, $freeUserKepala->fresh()->jabatan);

        // Menetapkan Pengawas Gizi & Pengawas Keuangan dari pengguna yang belum tertaut SPPG berhasil
        $this->actingAs($superAdmin)->put(route('admin.sppg.pengawas.update', ['unitSppg' => $unitA->uuid, 'type' => 'gizi']), [
            'action_type' => 'assign_user',
            'user_id' => $freeUserGizi->id,
        ])->assertSessionHas('success');

        $this->actingAs($superAdmin)->put(route('admin.sppg.pengawas.update', ['unitSppg' => $unitA->uuid, 'type' => 'keuangan']), [
            'action_type' => 'assign_user',
            'user_id' => $freeUserKeuangan->id,
        ])->assertSessionHas('success');

        $this->assertSame($unitA->id, $freeUserGizi->fresh()->unit_sppg_id);
        $this->assertSame(Petugas::JABATAN_PENGAWAS_GIZI, $freeUserGizi->fresh()->jabatan);
        $this->assertSame($unitA->id, $freeUserKeuangan->fresh()->unit_sppg_id);
        $this->assertSame(Petugas::JABATAN_PENGAWAS_KEUANGAN, $freeUserKeuangan->fresh()->jabatan);

        $this->assertDatabaseHas('petugas', [
            'unit_sppg_id' => $unitA->id,
            'email' => $freeUserGizi->email,
            'jabatan' => Petugas::JABATAN_PENGAWAS_GIZI,
            'status' => 'Aktif',
        ]);
        $this->assertDatabaseHas('petugas', [
            'unit_sppg_id' => $unitA->id,
            'email' => $freeUserKeuangan->email,
            'jabatan' => Petugas::JABATAN_PENGAWAS_KEUANGAN,
            'status' => 'Aktif',
        ]);

        // Memperbarui data Pengawas Gizi langsung dari tab Pengawas Gizi berhasil
        $this->actingAs($superAdmin)->put(route('admin.sppg.pengawas.update', ['unitSppg' => $unitA->uuid, 'type' => 'gizi']), [
            'action_type' => 'update_petugas',
            'nama' => 'Ahli Gizi Diperbarui',
            'nik' => '5108051203900007',
            'email' => $freeUserGizi->email,
            'no_telp' => '6281234567890',
            'jenis_kelamin' => 'P',
            'jam_kerja' => '06.00 - 14.00',
            'jenis_bank' => 'BRI',
            'nomor_rekening' => '1122334455',
            'gaji_harian_bgn' => 150000,
            'bonus_harian_mitra' => 25000,
            'iuran_bpjs_tk' => 18000,
            'status' => 'Aktif',
            'alamat' => 'Jl. Anggrek No. 12',
        ])->assertSessionHas('success');

        $this->assertDatabaseHas('petugas', [
            'unit_sppg_id' => $unitA->id,
            'jabatan' => Petugas::JABATAN_PENGAWAS_GIZI,
            'nama' => 'Ahli Gizi Diperbarui',
            'jam_kerja' => '06.00 - 14.00',
            'jenis_bank' => 'BRI',
        ]);
    }

    public function test_profile_page_works_for_superadmin_and_auto_syncs_other_roles_to_petugas_and_dashboard(): void
    {
        $validPayload = static fn (string $nik, string $nama, string $gelarBelakang = 'S.Gz.'): array => [
            'nik' => $nik,
            'nip' => '199005152020011001',
            'nama' => $nama,
            'gelar_depan' => 'Apt.',
            'gelar_belakang' => $gelarBelakang,
            'agama' => 'Islam',
            'jenis_kelamin' => 'L',
            'tempat_lahir' => 'Singaraja',
            'tanggal_lahir' => '1991-04-12',
            'jenjang_pendidikan' => 'S-I',
            'bidang_pendidikan' => 'Ilmu Gizi',
            'status_kawin' => 'Menikah',
            'provinsi_ktp' => 'Bali',
            'kabupaten_ktp' => 'Buleleng',
            'kecamatan_ktp' => 'Sukasada',
            'desa_kelurahan_ktp' => 'Tegallinggah',
            'kode_pos_ktp' => '81161',
            'alamat_lengkap_ktp' => 'Jl. Merdeka No. 1',
            'provinsi_domisili' => 'Bali',
            'kabupaten_domisili' => 'Buleleng',
            'kecamatan_domisili' => 'Buleleng',
            'desa_kelurahan_domisili' => 'Kampung Kajanan',
            'kode_pos_domisili' => '81114',
            'alamat_lengkap_domisili' => 'Jl. Pahlawan No. 88',
            'latitude_domisili' => -8.112345,
            'longitude_domisili' => 115.088765,
            'telepon' => '6281234567890',
        ];

        // 1. Superadmin dapat membuka & memperbarui profil lengkap tanpa membuat Petugas atau menautkan Unit SPPG
        $superAdmin = User::factory()->superadmin()->create();
        $this->actingAs($superAdmin)->get(route('profile.index'))->assertStatus(200);
        $this->actingAs($superAdmin)->put(route('profile.update'), $validPayload('5108011204910001', 'Superadmin Baru', 'M.Kom.'))
            ->assertRedirect(route('profile.index'))
            ->assertSessionHas('success');

        $freshSuper = $superAdmin->fresh();
        $this->assertSame('Superadmin Baru', $freshSuper->nama);
        $this->assertSame('5108011204910001', $freshSuper->nik);
        $this->assertNull($freshSuper->unit_sppg_id);
        $this->assertNull($freshSuper->jabatan);

        // 2. Role Administrator (Kepala SPPG) otomatis sinkron ke baris Kepala SPPG di Daftar Petugas
        $owner = User::factory()->withUnit()->create();
        $unit = $owner->getCachedUnitSppg();
        \App\Services\PetugasSyncService::syncKepalaSppgFromOwner($unit, $owner, $owner->id);

        $this->actingAs($owner)->get(route('profile.index'))->assertStatus(200);
        $this->actingAs($owner)->put(route('profile.update'), $validPayload('5108011204910002', 'Kepala Unit Terupdate', 'S.E.'))
            ->assertRedirect(route('profile.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('petugas', [
            'unit_sppg_id' => $unit->id,
            'email' => $owner->email,
            'nik' => '5108011204910002',
            'nama' => 'Apt. Kepala Unit Terupdate, S.E.',
            'no_telp' => '6281234567890',
            'tempat_lahir' => 'Singaraja',
            'jabatan' => Petugas::JABATAN_KEPALA_SPPG,
        ]);

        // 3. Role Member (mis. Pengawas Gizi) otomatis sinkron ke Daftar Petugas dan tampil lengkap di Dashboard
        $giziUser = User::factory()->member()->create([
            'unit_sppg_id' => $unit->id,
            'jabatan' => Petugas::JABATAN_PENGAWAS_GIZI,
            'status_onboarding' => 'selesai',
            'email' => 'gizi.sync@sipege.test',
        ]);
        \App\Services\PetugasSyncService::assignOrSyncSlotFromUser($unit, $giziUser, Petugas::JABATAN_PENGAWAS_GIZI, $owner->id);

        $this->actingAs($giziUser)->get(route('profile.index'))->assertStatus(200);
        $this->actingAs($giziUser)->put(route('profile.update'), $validPayload('5108011204910003', 'Pengawas Gizi Baru', 'S.Gz.'))
            ->assertRedirect(route('profile.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('petugas', [
            'unit_sppg_id' => $unit->id,
            'email' => 'gizi.sync@sipege.test',
            'nik' => '5108011204910003',
            'nama' => 'Apt. Pengawas Gizi Baru, S.Gz.',
            'no_telp' => '6281234567890',
            'jabatan' => Petugas::JABATAN_PENGAWAS_GIZI,
        ]);
        $this->assertStringContainsString('Jl. Pahlawan No. 88', (string) Petugas::where('unit_sppg_id', $unit->id)->where('email', 'gizi.sync@sipege.test')->value('alamat'));
    }

    public function test_pengguna_index_separates_pending_review_table_from_main_users_table(): void
    {
        $superAdmin = User::factory()->superadmin()->create();
        $lunasUser = User::factory()->member()->create([
            'status_pembayaran' => 'lunas',
            'email' => 'lunas.user@sipege.test',
        ]);
        $pendingUser = User::factory()->guest()->create([
            'status_pembayaran' => 'menunggu_pembayaran',
            'paket_langganan' => User::PAKET_BASIC,
            'pengajuan_langganan_at' => now(),
            'email' => 'pending.review@sipege.test',
        ]);

        $response = $this->actingAs($superAdmin)->get(route('admin.pengguna.index'));
        $response->assertStatus(200);
        $response->assertInertia(fn ($page) => $page
            ->component('Admin/Pengguna/Index')
            ->loadDeferredProps(function ($reload) use ($pendingUser, $lunasUser) {
                $reload->has('pendingUsers', 1)
                    ->where('pendingUsers.0.id', $pendingUser->id)
                    ->where('users.data', function ($rows) use ($pendingUser, $lunasUser) {
                        $ids = collect($rows)->pluck('id')->all();
                        $this->assertContains($lunasUser->id, $ids);
                        $this->assertNotContains($pendingUser->id, $ids);

                        return true;
                    })
                    ->etc();
            })
        );
    }
}
