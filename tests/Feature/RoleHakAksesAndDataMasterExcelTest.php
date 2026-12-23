<?php

namespace Tests\Feature;

use App\Models\KategoriKpm;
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
use App\Services\KategoriKpmExcelService;
use App\Services\KpmExcelService;
use App\Services\PeriodeExcelService;
use App\Services\PetugasExcelService;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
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
        $user = $this->userFactory()->create([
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
        $member = $this->userFactory()->member('Pengawas Gizi')->create(['unit_sppg_id' => $unit->id]);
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

        $owner = $this->userFactory()->withUnit()->create();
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
        $ownerAdmin = $this->userFactory()->withUnit()->create();
        $unit = $ownerAdmin->getCachedUnitSppg();

        $memberAdmin = $this->userFactory()->member('Admin')->create(['unit_sppg_id' => $unit->id]);
        $memberKorlap = $this->userFactory()->member('Koordinator Lapangan')->create(['unit_sppg_id' => $unit->id]);
        $memberKoor = $this->userFactory()->member('Koordinator')->create(['unit_sppg_id' => $unit->id]);
        $memberGizi = $this->userFactory()->member('Pengawas Gizi')->create(['unit_sppg_id' => $unit->id]);
        $memberKeuangan = $this->userFactory()->member('Pengawas Keuangan')->create(['unit_sppg_id' => $unit->id]);
        $superAdmin = $this->userFactory()->superadmin()->create();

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
        $superAdmin = $this->userFactory()->superadmin()->create();

        $basicOwner = $this->userFactory()->withUnit()->create([
            'paket_langganan' => User::PAKET_BASIC,
            'jabatan' => Petugas::JABATAN_KEPALA_SPPG,
        ]);
        $basicOwner->forceFill(['role' => User::ROLE_ADMINISTRATOR, 'status_pembayaran' => 'lunas'])->save();

        $standartOwner = $this->userFactory()->withUnit()->create([
            'paket_langganan' => User::PAKET_STANDART,
            'jabatan' => Petugas::JABATAN_KEPALA_SPPG,
        ]);
        $standartOwner->forceFill(['role' => User::ROLE_ADMINISTRATOR, 'status_pembayaran' => 'lunas'])->save();

        $proOwner = $this->userFactory()->withUnit()->create([
            'paket_langganan' => User::PAKET_PRO,
            'jabatan' => Petugas::JABATAN_KEPALA_SPPG,
        ]);
        $proOwner->forceFill(['role' => User::ROLE_ADMINISTRATOR, 'status_pembayaran' => 'lunas'])->save();

        $freeOwner = $this->userFactory()->withUnit()->create([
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
        $basicChild = $this->userFactory()->member(Petugas::JABATAN_PENGAWAS_KEUANGAN)->create([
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
        $superAdmin = $this->userFactory()->superadmin()->withUnit()->create();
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
        $owner = $this->userFactory()->withUnit()->create();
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
        $unverified = $this->userFactory()->unverified()->guest()->create();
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
        $this->assertNull($superadmin->nik);
        $this->assertNull($superadmin->telepon);
        $this->assertNull($superadmin->paket_langganan);
        $this->assertNull($superadmin->siklus_langganan);
        $this->assertNull($superadmin->nominal_langganan);
        $this->assertNull($superadmin->status_pembayaran);
        $this->assertSame(0, UnitSppg::count());
        $this->assertSame(0, Periode::count());
        $this->assertSame(0, Supplier::count());
        $this->assertSame(0, Petugas::count());
        $this->assertSame(0, KelompokPenerimaManfaat::count());
        $this->assertSame(1, User::count());

        // Jalankan ulang SuperadminSeeder saja untuk memastikan idempotensi & zero SPPG tetap terjaga
        $this->seed(SuperadminSeeder::class);
        $this->assertNull($superadmin->fresh()->unit_sppg_id);
        $this->assertSame(1, User::count());

        // Ubah SUPERADMIN_EMAIL & SUPERADMIN_NAME lalu seed ulang -> tetap 1 akun superadmin (tidak menggandakan akun)
        putenv('SUPERADMIN_EMAIL=updated.superadmin@sipege.test');
        putenv('SUPERADMIN_NAME=Updated Superadmin');
        $_ENV['SUPERADMIN_EMAIL'] = 'updated.superadmin@sipege.test';
        $_ENV['SUPERADMIN_NAME'] = 'Updated Superadmin';
        $_SERVER['SUPERADMIN_EMAIL'] = 'updated.superadmin@sipege.test';
        $_SERVER['SUPERADMIN_NAME'] = 'Updated Superadmin';

        $this->seed(DatabaseSeeder::class);
        $this->assertSame(1, User::where('role', User::ROLE_SUPERADMIN)->count());
        $this->assertSame(1, User::count());
        $syncedSuper = $superadmin->fresh();
        $this->assertSame('updated.superadmin@sipege.test', $syncedSuper->email);
        $this->assertSame('Updated Superadmin', $syncedSuper->nama);
        $this->assertNull($syncedSuper->unit_sppg_id);
        $this->assertNull($syncedSuper->nik);

        // Kosongkan SUPERADMIN_NAME -> SuperadminSeeder wajib gagal karena nama wajib diisi
        putenv('SUPERADMIN_NAME=');
        $_ENV['SUPERADMIN_NAME'] = '';
        $_SERVER['SUPERADMIN_NAME'] = '';
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('SUPERADMIN_NAME wajib diisi');
        $this->seed(SuperadminSeeder::class);
    }

    public function test_data_master_full_export_and_import_excel_for_petugas_kpm_periode_and_kas_bank(): void
    {
        $owner = $this->userFactory()->withUnit()->create();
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

        // Pastikan endpoint template-excel & export-excel HTTP merespons 200 dengan format nama file resmi
        $todayDmy = now('Asia/Makassar')->format('d-m-Y');
        $sppgName = $unit->nama;

        $expectedDownloads = [
            'petugas.template-excel' => 'Template Import Petugas SIPEGE.xlsx',
            'petugas.export-excel' => "Data Petugas {$sppgName} {$todayDmy}.xlsx",
            'penerima-manfaat.kategori-kpm.template-excel' => 'Template Import Kategori KPM SIPEGE.xlsx',
            'penerima-manfaat.kategori-kpm.export-excel' => "Data Kategori KPM {$sppgName} {$todayDmy}.xlsx",
            'penerima-manfaat.template-excel' => 'Template Import Daftar KPM SIPEGE.xlsx',
            'penerima-manfaat.export-excel' => "Data Daftar KPM {$sppgName} {$todayDmy}.xlsx",
            'supplier.template-excel' => 'Template Import Supplier SIPEGE.xlsx',
            'supplier.export-excel' => "Data Supplier {$sppgName} {$todayDmy}.xlsx",
            'periode.template-excel' => 'Template Import Periode SIPEGE.xlsx',
            'periode.export-excel' => "Data Periode {$sppgName} {$todayDmy}.xlsx",
            'kas-bank.template-excel' => 'Template Import Kas & Bank SIPEGE.xlsx',
            'kas-bank.export-excel' => "Data Kas & Bank {$sppgName} {$todayDmy}.xlsx",
        ];

        foreach ($expectedDownloads as $routeName => $expectedFile) {
            $resp = $this->actingAs($owner)->get(route($routeName))->assertStatus(200);
            $disposition = (string) $resp->headers->get('Content-Disposition');
            $this->assertStringContainsString($expectedFile, $disposition, "Nama file download untuk {$routeName} tidak sesuai.");
        }
    }

    public function test_all_six_data_master_excel_workbooks_have_dropdown_locks_and_kpm_has_zero_raw_json(): void
    {
        $owner = $this->userFactory()->withUnit()->create();
        $unit = $owner->getCachedUnitSppg();

        // ─── 1. Kategori KPM: Export, Dropdown & Header Lock, dan Import Roundtrip ──
        KategoriKpm::seedDefaults($unit->id);
        $kategoriExcel = app(KategoriKpmExcelService::class);
        $katItems = KategoriKpm::where('unit_sppg_id', $unit->id)->orderBy('urutan')->get();
        $exportedKatFile = $this->writeTempXlsx($kategoriExcel->buildExportSpreadsheet($katItems, $unit));
        $loadedKat = IOFactory::load($exportedKatFile);
        $katSheet = $loadedKat->getSheetByName('Kategori KPM');
        $this->assertNotNull($katSheet);
        $this->assertTrue((bool) $katSheet->getProtection()->getSheet());
        $this->assertSame(DataValidation::TYPE_LIST, $katSheet->getCell('E2')->getDataValidation()->getType());
        $this->assertSame(DataValidation::STYLE_STOP, $katSheet->getCell('E2')->getDataValidation()->getErrorStyle());
        $this->assertSame(DataValidation::TYPE_LIST, $katSheet->getCell('G2')->getDataValidation()->getType());

        KategoriKpm::where('unit_sppg_id', $unit->id)->delete();
        $uploadedKat = new UploadedFile($exportedKatFile, 'kategori_kpm.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
        $this->actingAs($owner)->post(route('penerima-manfaat.kategori-kpm.import-excel'), ['file' => $uploadedKat, 'mode' => 'upsert'])
            ->assertRedirect()
            ->assertSessionHas('success');
        $this->assertSame(11, KategoriKpm::where('unit_sppg_id', $unit->id)->count());
        $this->assertDatabaseHas('kategori_kpm', ['unit_sppg_id' => $unit->id, 'nama' => 'PAUD/TK/RA', 'pagu_per_porsi' => 8000, 'jenis_porsi' => 'Porsi Kecil']);
        @unlink($exportedKatFile);

        // ─── 2. Daftar KPM: Alergi Tanpa JSON (Sheet 3 Rincian Alergi) + Bank + Dropdown Terkunci ──
        $kpmExcel = app(KpmExcelService::class);
        $kpm = KelompokPenerimaManfaat::create([
            'unit_sppg_id' => $unit->id,
            'nama_kelompok' => 'SDN 1 Tegallinggah',
            'is_aktif' => true,
            'kategori' => 'SD',
            'jenis_kepemilikan' => 'Negeri',
            'tipe_identitas' => 'NPSN',
            'kode_identitas' => '50100123',
            'nama_kepala' => 'Ni Luh Kepala',
            'email_kepala' => 'kepala.sd1@sipege.test',
            'telepon_kepala' => '628123450001',
            'nama_pic' => 'Made PIC',
            'email_pic' => 'pic.sd1@sipege.test',
            'telepon_pic' => '628123450002',
            'provinsi' => 'Bali',
            'kabupaten' => 'Buleleng',
            'kecamatan' => 'Sukasada',
            'desa_kelurahan' => 'Tegallinggah',
            'kode_pos' => '81161',
            'alamat_lengkap' => 'Jl. Raya Tegallinggah No. 1',
            'latitude' => -8.1512,
            'longitude' => 115.0912,
            'nama_bank' => 'BPD Bali',
            'nomor_rekening' => '01001234567',
            'nama_pemilik_rekening' => 'SDN 1 Tegallinggah',
            'alergi_porsi_kecil' => 1,
            'alergi_porsi_besar' => 4,
            'keterangan_alergi' => [
                ['jenis_alergi' => 'Telur', 'porsi_kecil' => 1, 'porsi_besar' => 1],
                ['jenis_alergi' => 'Udang', 'porsi_kecil' => 0, 'porsi_besar' => 3],
            ],
            'total_laki_laki' => 18,
            'total_perempuan' => 22,
            'total_porsi_kecil' => 15,
            'total_porsi_besar' => 25,
            'total_penerima' => 40,
        ]);
        $kpm->rincian()->createMany([
            ['sub_kategori' => 'Kelas 1', 'jenis_porsi' => 'Porsi Kecil', 'waktu_batas_makan' => '10:30', 'jumlah_laki_laki' => 7, 'jumlah_perempuan' => 8, 'total' => 15],
            ['sub_kategori' => 'Kelas 4', 'jenis_porsi' => 'Porsi Besar', 'waktu_batas_makan' => '11:30', 'jumlah_laki_laki' => 11, 'jumlah_perempuan' => 14, 'total' => 25],
        ]);
        $kpm->load('rincian');

        $exportedKpmFile = $this->writeTempXlsx($kpmExcel->buildExportSpreadsheet(collect([$kpm]), $unit));
        $loadedKpm = IOFactory::load($exportedKpmFile);
        $kpmSheet = $loadedKpm->getSheetByName('Daftar KPM');
        $rincianSheet = $loadedKpm->getSheetByName('Rincian Sub Kategori');
        $alergiSheet = $loadedKpm->getSheetByName('Rincian Alergi');
        $refSheetKpm = $loadedKpm->getSheetByName('_Referensi');

        $this->assertNotNull($kpmSheet);
        $this->assertNotNull($rincianSheet);
        $this->assertNotNull($alergiSheet);
        $this->assertNotNull($refSheetKpm);
        $this->assertTrue((bool) $kpmSheet->getProtection()->getSheet());

        // Pastikan TIDAK ADA teks JSON mentah di seluruh sel Daftar KPM maupun Rincian Alergi
        foreach ($kpmSheet->toArray(null, true, false, false) as $rowArr) {
            foreach ($rowArr as $cellVal) {
                $str = (string) $cellVal;
                $this->assertStringNotContainsString('"jenis_alergi"', $str);
                $this->assertStringNotContainsString('[{"', $str);
            }
        }
        $this->assertSame('2 jenis alergi (PK: 1, PB: 4)', (string) $kpmSheet->getCell('AB2')->getCalculatedValue());
        $this->assertSame(1, (int) $kpmSheet->getCell('Z2')->getCalculatedValue());
        $this->assertSame(4, (int) $kpmSheet->getCell('AA2')->getCalculatedValue());
        $this->assertSame(18, (int) $kpmSheet->getCell('AC2')->getCalculatedValue());
        $this->assertSame(22, (int) $kpmSheet->getCell('AD2')->getCalculatedValue());
        $this->assertSame(15, (int) $kpmSheet->getCell('AE2')->getCalculatedValue());
        $this->assertSame(25, (int) $kpmSheet->getCell('AF2')->getCalculatedValue());
        $this->assertSame(40, (int) $kpmSheet->getCell('AG2')->getCalculatedValue());
        $this->assertSame('Telur', (string) $alergiSheet->getCell('C2')->getValue());
        $this->assertSame('Udang', (string) $alergiSheet->getCell('C3')->getValue());

        // Simulasikan pengguna mengisi Template kosong KPM langsung di Excel:
        // Jenis Porsi (Sheet 2 D2), Total baris (Sheet 2 H2 & Sheet 3 F2), serta Rekap & Alergi di Sheet 1 harus langsung terhitung otomatis!
        $tplKpm = $kpmExcel->buildTemplateSpreadsheet($unit);
        $tplSheet1 = $tplKpm->getSheetByName('Daftar KPM');
        $tplSheet2 = $tplKpm->getSheetByName('Rincian Sub Kategori');
        $tplSheet3 = $tplKpm->getSheetByName('Rincian Alergi');
        $tplSheet1->setCellValue('B2', 'SMPN 1 Simulasi');
        $tplSheet2->setCellValue('B2', 'SMPN 1 Simulasi')->setCellValue('C2', 'Kelas 7')->setCellValue('F2', 12)->setCellValue('G2', 13);
        $tplSheet3->setCellValue('B2', 'SMPN 1 Simulasi')->setCellValue('C2', 'Susu Sapi')->setCellValue('D2', 0)->setCellValue('E2', 2);

        $this->assertSame(1, (int) $tplSheet1->getCell('A2')->getCalculatedValue());
        $this->assertSame('Porsi Besar', (string) $tplSheet2->getCell('D2')->getCalculatedValue());
        $this->assertSame(25, (int) $tplSheet2->getCell('H2')->getCalculatedValue());
        $this->assertSame(2, (int) $tplSheet3->getCell('F2')->getCalculatedValue());
        $this->assertSame(12, (int) $tplSheet1->getCell('AC2')->getCalculatedValue());
        $this->assertSame(13, (int) $tplSheet1->getCell('AD2')->getCalculatedValue());
        $this->assertSame(25, (int) $tplSheet1->getCell('AF2')->getCalculatedValue());
        $this->assertSame(25, (int) $tplSheet1->getCell('AG2')->getCalculatedValue());
        $this->assertSame(2, (int) $tplSheet1->getCell('AA2')->getCalculatedValue());
        $this->assertSame('1 jenis alergi (PK: 0, PB: 2)', (string) $tplSheet1->getCell('AB2')->getCalculatedValue());

        // Dropdown wajib & validasi email pada KPM Sheet 1, Sheet 2, Sheet 3
        foreach (['C', 'D', 'E', 'G', 'N', 'V'] as $col) {
            $this->assertSame(DataValidation::TYPE_LIST, $kpmSheet->getCell("{$col}2")->getDataValidation()->getType(), "Kolom {$col} Daftar KPM wajib punya dropdown.");
        }
        $this->assertSame(DataValidation::TYPE_CUSTOM, $kpmSheet->getCell('I2')->getDataValidation()->getType());
        $this->assertSame(DataValidation::STYLE_STOP, $kpmSheet->getCell('I2')->getDataValidation()->getErrorStyle());
        $this->assertSame(DataValidation::TYPE_CUSTOM, $kpmSheet->getCell('L2')->getDataValidation()->getType());
        $this->assertSame(DataValidation::STYLE_STOP, $kpmSheet->getCell('L2')->getDataValidation()->getErrorStyle());
        $this->assertSame(DataValidation::TYPE_LIST, $rincianSheet->getCell('C2')->getDataValidation()->getType());
        $this->assertSame(DataValidation::TYPE_LIST, $rincianSheet->getCell('D2')->getDataValidation()->getType());
        $this->assertSame(DataValidation::TYPE_LIST, $alergiSheet->getCell('C2')->getDataValidation()->getType());

        // Uji penolakan server saat Excel KPM membawa format email tidak valid
        $badKpmBook = IOFactory::load($exportedKpmFile);
        $badKpmBook->getSheetByName('Daftar KPM')->setCellValue('I2', 'bukan-format-email');
        $badKpmPath = $this->writeTempXlsx($badKpmBook);
        $badKpmUpload = new UploadedFile($badKpmPath, 'kpm_bad_email.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
        $this->actingAs($owner)->post(route('penerima-manfaat.import-excel'), ['file' => $badKpmUpload, 'mode' => 'upsert'])
            ->assertRedirect()
            ->assertSessionHas('error');
        @unlink($badKpmPath);

        // Hapus KPM lalu uji Validasi Dry-Run (validate_only=1) sebelum Import sungguhan
        $kpm->rincian()->delete();
        $kpm->forceDelete();

        // Langkah 1: Validasi dry-run wajib mengembalikan ringkasan valid=true TANPA menulis ke DB
        $uploadedKpmDry = new UploadedFile($exportedKpmFile, 'kpm_dry.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
        $this->actingAs($owner)->postJson(route('penerima-manfaat.import-excel'), [
            'file' => $uploadedKpmDry,
            'mode' => 'upsert',
            'validate_only' => 1,
        ])->assertStatus(200)
            ->assertJson([
                'valid' => true,
                'summary' => [
                    'created' => 1,
                    'updated' => 0,
                    'skipped' => 0,
                    'total' => 1,
                    'rincian_count' => 2,
                    'alergi_count' => 2,
                ],
            ]);
        $this->assertDatabaseMissing('kelompok_penerima_manfaat', ['unit_sppg_id' => $unit->id, 'nama_kelompok' => 'SDN 1 Tegallinggah']);

        // Langkah 2: Import commit 3 sheet utuh (data alergi & rekening kembali identik)
        $uploadedKpm = new UploadedFile($exportedKpmFile, 'kpm_lengkap.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
        $this->actingAs($owner)->post(route('penerima-manfaat.import-excel'), ['file' => $uploadedKpm, 'mode' => 'upsert'])
            ->assertRedirect()
            ->assertSessionHas('success');

        $restoredKpm = KelompokPenerimaManfaat::where('unit_sppg_id', $unit->id)->where('nama_kelompok', 'SDN 1 Tegallinggah')->firstOrFail();
        $this->assertSame(1, $restoredKpm->alergi_porsi_kecil);
        $this->assertSame(4, $restoredKpm->alergi_porsi_besar);
        $this->assertSame('BPD Bali', $restoredKpm->nama_bank);
        $this->assertSame('01001234567', $restoredKpm->nomor_rekening);
        $this->assertSame([
            ['jenis_alergi' => 'Telur', 'porsi_kecil' => 1, 'porsi_besar' => 1],
            ['jenis_alergi' => 'Udang', 'porsi_kecil' => 0, 'porsi_besar' => 3],
        ], $restoredKpm->keterangan_alergi);
        @unlink($exportedKpmFile);

        // ─── 3. Verifikasi Dropdown, Email Validation & Proteksi pada Petugas, Periode, Kas & Bank, dan Supplier ──
        $petugasTemplatePath = $this->writeTempXlsx(app(PetugasExcelService::class)->buildTemplateSpreadsheet($unit));
        $petugasTemplate = IOFactory::load($petugasTemplatePath);
        $petugasSheet = $petugasTemplate->getSheetByName('Daftar Petugas');
        $this->assertTrue((bool) $petugasSheet->getProtection()->getSheet());
        foreach (['E', 'K', 'L', 'N', 'R'] as $col) {
            $this->assertSame(DataValidation::TYPE_LIST, $petugasSheet->getCell("{$col}2")->getDataValidation()->getType(), "Kolom {$col} Daftar Petugas wajib punya dropdown.");
        }
        $this->assertSame(DataValidation::TYPE_CUSTOM, $petugasSheet->getCell('J2')->getDataValidation()->getType());
        $this->assertSame(DataValidation::STYLE_STOP, $petugasSheet->getCell('J2')->getDataValidation()->getErrorStyle());

        // Simulasikan pengisian baris Petugas di Excel Template -> No, Umur & Total Harian langsung terhitung otomatis
        $petugasTplSim = app(PetugasExcelService::class)->buildTemplateSpreadsheet($unit);
        $pSimSheet = $petugasTplSim->getSheetByName('Daftar Petugas');
        $pSimSheet->setCellValue('C2', 'Made Simulasi')->setCellValue('G2', '1995-01-01')->setCellValue('O2', 120000)->setCellValue('P2', 30000);
        $this->assertSame(1, (int) $pSimSheet->getCell('A2')->getCalculatedValue());
        $this->assertGreaterThanOrEqual(25, (int) $pSimSheet->getCell('V2')->getCalculatedValue());
        $this->assertSame(150000, (int) $pSimSheet->getCell('W2')->getCalculatedValue());

        // Uji penolakan server baik saat dry-run validate_only maupun saat import jika email Petugas invalid
        $petugasSheet->setCellValue('C2', 'Petugas Email Invalid');
        $petugasSheet->setCellValue('D2', '5108051212900777');
        $petugasSheet->setCellValue('J2', 'email-tanpa-domain@');
        $badPetugasPath = $this->writeTempXlsx($petugasTemplate);
        $badPetugasDryUpload = new UploadedFile($badPetugasPath, 'petugas_bad_dry.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
        $this->actingAs($owner)->postJson(route('petugas.import-excel'), ['file' => $badPetugasDryUpload, 'mode' => 'upsert', 'validate_only' => 1])
            ->assertStatus(422)
            ->assertJson(['valid' => false]);
        $badPetugasUpload = new UploadedFile($badPetugasPath, 'petugas_bad_email.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
        $this->actingAs($owner)->post(route('petugas.import-excel'), ['file' => $badPetugasUpload, 'mode' => 'upsert'])
            ->assertRedirect()
            ->assertSessionHas('error');
        $this->assertDatabaseMissing('petugas', ['nik' => '5108051212900777']);
        @unlink($badPetugasPath);
        @unlink($petugasTemplatePath);

        $periodeTemplatePath = $this->writeTempXlsx(app(PeriodeExcelService::class)->buildTemplateSpreadsheet($unit));
        $periodeTemplate = IOFactory::load($periodeTemplatePath);
        $periodeSheet = $periodeTemplate->getSheetByName('Daftar Periode');
        $this->assertTrue((bool) $periodeSheet->getProtection()->getSheet());
        $this->assertSame(DataValidation::TYPE_LIST, $periodeSheet->getCell('E2')->getDataValidation()->getType());
        $this->assertSame(DataValidation::TYPE_LIST, $periodeSheet->getCell('F2')->getDataValidation()->getType());

        // Simulasikan pengisian tanggal Periode di Template -> No, Status Otomatis & Durasi langsung muncul
        $periodeSim = app(PeriodeExcelService::class)->buildTemplateSpreadsheet($unit);
        $perSimSheet = $periodeSim->getSheetByName('Daftar Periode');
        $perSimSheet->setCellValue('B2', 1)->setCellValue('C2', '2026-05-04')->setCellValue('D2', '2026-05-16');
        $this->assertSame(1, (int) $perSimSheet->getCell('A2')->getCalculatedValue());
        $this->assertSame('Selesai', (string) $perSimSheet->getCell('G2')->getCalculatedValue());
        $this->assertSame(13, (int) $perSimSheet->getCell('H2')->getCalculatedValue());

        @unlink($periodeTemplatePath);

        $kasTemplatePath = $this->writeTempXlsx(app(KasBankExcelService::class)->buildTemplateSpreadsheet($unit));
        $kasTemplate = IOFactory::load($kasTemplatePath);
        $rekSheet = $kasTemplate->getSheetByName('Rekening Bank');
        $saldoSheet = $kasTemplate->getSheetByName('Saldo Awal');
        $this->assertTrue((bool) $rekSheet->getProtection()->getSheet());
        $this->assertTrue((bool) $saldoSheet->getProtection()->getSheet());
        foreach (['B', 'H', 'I'] as $col) {
            $this->assertSame(DataValidation::TYPE_LIST, $rekSheet->getCell("{$col}2")->getDataValidation()->getType(), "Kolom {$col} Rekening Bank wajib punya dropdown.");
        }
        $this->assertSame(DataValidation::TYPE_LIST, $saldoSheet->getCell('C2')->getDataValidation()->getType());
        @unlink($kasTemplatePath);

        $supplierTemplatePath = $this->writeTempXlsx(app(\App\Services\SupplierExcelService::class)->buildTemplateSpreadsheet($unit));
        $supplierTemplate = IOFactory::load($supplierTemplatePath);
        $supplierSheet = $supplierTemplate->getSheetByName('Detail');
        $this->assertTrue((bool) $supplierSheet->getProtection()->getSheet());
        foreach (['B', 'C', 'L', 'R'] as $col) {
            $this->assertSame(DataValidation::TYPE_LIST, $supplierSheet->getCell("{$col}2")->getDataValidation()->getType(), "Kolom {$col} Detail Supplier wajib punya dropdown.");
        }
        @unlink($supplierTemplatePath);
    }

    public function test_superadmin_kelola_sppg_detail_tabs_and_role_eligibility_rules(): void
    {
        $superAdmin = $this->userFactory()->superadmin()->create();

        $ownerUnitA = $this->userFactory()->withUnit()->create();
        $unitA = $ownerUnitA->getCachedUnitSppg();

        $ownerUnitB = $this->userFactory()->withUnit()->create();
        $unitB = $ownerUnitB->getCachedUnitSppg();

        $memberUnitB = $this->userFactory()->member()->create([
            'unit_sppg_id' => $unitB->id,
            'status_onboarding' => 'selesai',
        ]);

        $freeUserKepala = $this->userFactory()->guest()->create(['unit_sppg_id' => null]);
        $freeUserGizi = $this->userFactory()->guest()->create(['unit_sppg_id' => null]);
        $freeUserKeuangan = $this->userFactory()->guest()->create(['unit_sppg_id' => null]);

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

        // Memperbarui data Kepala SPPG secara parsial maupun lengkap oleh Superadmin tetap tersimpan & tersinkron ke Petugas
        $this->actingAs($superAdmin)->put(route('admin.sppg.kepala.update', $unitA->uuid), [
            'action_type' => 'update_profile',
            'nama' => 'Kepala Parsial Baru',
            'nik' => '5108051203900099',
            'nip' => '199102022022011005',
            'telepon' => '6285739683673',
            'agama' => 'Hindu',
            'jenis_kelamin' => 'L',
            'tempat_lahir' => 'Singaraja',
            'tanggal_lahir' => '1991-02-02',
            'jenjang_pendidikan' => 'S-I',
            'bidang_pendidikan' => 'Ilmu Komputer',
            'status_kawin' => 'Menikah',
            'alamat_lengkap_domisili' => 'Jl. Raya Sukasada No. 10',
            'desa_kelurahan_domisili' => 'Sukasada',
            'kecamatan_domisili' => 'Sukasada',
            'kabupaten_domisili' => 'Buleleng',
            'provinsi_domisili' => 'Bali',
            'kode_pos_domisili' => '81161',
        ])->assertSessionHas('success');

        $this->assertDatabaseHas('users', [
            'id' => $freeUserKepala->id,
            'nama' => 'Kepala Parsial Baru',
            'nik' => '5108051203900099',
            'nip' => '199102022022011005',
            'telepon' => '6285739683673',
            'bidang_pendidikan' => 'Ilmu Komputer',
        ]);
        $this->assertDatabaseHas('petugas', [
            'unit_sppg_id' => $unitA->id,
            'jabatan' => Petugas::JABATAN_KEPALA_SPPG,
            'nik' => '5108051203900099',
            'no_telp' => '6285739683673',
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

        // 1. Superadmin hanya memperbarui identitas inti (Nama, Email, Password) tanpa menyimpan biodata SPPG / NIK / Unit SPPG
        $superAdmin = $this->userFactory()->superadmin()->create([
            'password' => \Illuminate\Support\Facades\Hash::make('SuperPass123!'),
            'nik' => '5108011204919999',
            'telepon' => '6281234560000',
            'gelar_belakang' => 'S.Kom.',
        ]);
        $otherAccount = $this->userFactory()->member()->create([
            'email' => 'taken.email@sipege.test',
        ]);
        $this->actingAs($superAdmin)->get(route('profile.index'))->assertStatus(200);

        // Mengganti email tanpa current_password wajib ditolak
        $this->actingAs($superAdmin)->from(route('profile.index'))->put(route('profile.update'), [
            'nama' => 'Superadmin Baru',
            'email' => 'super.baru@sipege.test',
        ])->assertSessionHasErrors('current_password');

        // Mengganti ke email yang sudah dipakai akun lain (case-insensitive) wajib ditolak
        $this->actingAs($superAdmin)->from(route('profile.index'))->put(route('profile.update'), [
            'nama' => 'Superadmin Baru',
            'email' => 'TAKEN.EMAIL@sipege.test',
            'current_password' => 'SuperPass123!',
        ])->assertSessionHasErrors('email');

        // Mengganti nama dan email dengan current_password valid berhasil & kolom non-identitas tetap bersih
        $this->actingAs($superAdmin)->put(route('profile.update'), array_merge(
            $validPayload('5108011204910001', 'Superadmin Baru', 'M.Kom.'),
            [
                'email' => 'Super.Baru@sipege.test',
                'current_password' => 'SuperPass123!',
            ]
        ))
            ->assertRedirect(route('profile.index'))
            ->assertSessionHas('success');

        $freshSuper = $superAdmin->fresh();
        $this->assertSame('Superadmin Baru', $freshSuper->nama);
        $this->assertSame('super.baru@sipege.test', $freshSuper->email);
        $this->assertNotNull($freshSuper->email_verified_at);
        $this->assertNull($freshSuper->nik);
        $this->assertNull($freshSuper->nip);
        $this->assertNull($freshSuper->telepon);
        $this->assertNull($freshSuper->gelar_depan);
        $this->assertNull($freshSuper->gelar_belakang);
        $this->assertNull($freshSuper->provinsi_ktp);
        $this->assertNull($freshSuper->provinsi_domisili);
        $this->assertNull($freshSuper->unit_sppg_id);
        $this->assertNull($freshSuper->jabatan);

        // 2. Role Administrator (Kepala SPPG) otomatis sinkron ke baris Kepala SPPG di Daftar Petugas
        $owner = $this->userFactory()->withUnit()->create();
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
        $giziUser = $this->userFactory()->member()->create([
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
        $superAdmin = $this->userFactory()->superadmin()->create();
        $lunasUser = $this->userFactory()->member()->create([
            'status_pembayaran' => 'lunas',
            'email' => 'lunas.user@sipege.test',
        ]);
        $pendingUser = $this->userFactory()->guest()->create([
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
