<?php

namespace Tests\Feature;

use App\Models\Petugas;
use App\Models\UnitSppg;
use App\Models\User;
use App\Services\SystemGuideCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class PetunjukSistemAccessTest extends TestCase
{
    use RefreshDatabase;

    private function makeTenantUser(array $overrides = [], ?User $owner = null): User
    {
        $user = $this->userFactory()->create(array_merge([
            'role' => User::ROLE_ADMINISTRATOR,
            'jabatan' => Petugas::JABATAN_KEPALA_SPPG,
            'unit_sppg_id' => $owner?->unit_sppg_id,
            'paket_langganan' => $owner ? $owner->paket_langganan : User::PAKET_PRO,
            'status_pembayaran' => 'lunas',
            'status_onboarding' => 'selesai',
            'email_verified_at' => now(),
        ], $overrides));

        if (!$owner) {
            $suffix = strtoupper(substr(md5(uniqid('', true)), 0, 6));
            $unit = UnitSppg::create([
                'user_id' => $user->id,
                'id_sppg' => 'SP' . $suffix,
                'kode_sppg' => '51.08.' . substr($suffix, 0, 4),
                'nama' => 'SPPG Uji Petunjuk',
                'status' => 'Operasional',
                'provinsi' => 'Bali',
                'kabupaten' => 'Buleleng',
                'kecamatan' => 'Sukasada',
                'desa_kelurahan' => 'Tegallinggah',
                'latitude' => -8.1500000,
                'longitude' => 115.0900000,
                'kode_pos' => '81161',
                'alamat_lengkap' => 'Jl. Raya Uji Petunjuk No. 1',
            ]);
            $user->forceFill(['unit_sppg_id' => $unit->id])->save();
            $user->refresh();
        }

        return $user;
    }

    public function test_all_system_guide_routes_exist_and_have_no_superadmin_routes(): void
    {
        $guides = SystemGuideCatalog::all();
        $this->assertCount(20, $guides);

        foreach ($guides as $guide) {
            $this->assertNotEmpty($guide['steps'], "Guide {$guide['code']} must have steps.");

            if (!empty($guide['target_route'])) {
                $this->assertFalse(str_starts_with($guide['target_route'], 'admin.'));
                $this->assertTrue(
                    Route::has($guide['target_route']),
                    "Missing target_route {$guide['target_route']} on {$guide['code']}"
                );
            }

            foreach ($guide['quick_links'] ?? [] as $link) {
                $this->assertFalse(str_starts_with($link['route'], 'admin.'));
                $this->assertTrue(
                    Route::has($link['route']),
                    "Missing quick_link route {$link['route']} on {$guide['code']}"
                );
            }
        }
    }

    public function test_pro_administrator_sees_full_system_guides_including_finance_submit_step(): void
    {
        $adminPro = $this->makeTenantUser(['paket_langganan' => User::PAKET_PRO]);
        $guides = SystemGuideCatalog::forUser($adminPro);
        $codes = array_column($guides, 'code');

        $this->assertCount(20, $guides);
        $this->assertContains('SYS-10', $codes);
        $this->assertContains('SYS-13', $codes);
        $this->assertContains('SYS-17', $codes);
        $this->assertContains('SYS-19', $codes);
        $this->assertContains('SYS-20', $codes);

        $giziMenuGuide = collect($guides)->firstWhere('code', 'SYS-09');
        $stepTitles = array_column($giziMenuGuide['steps'], 'title');
        $this->assertContains('Ajukan Work Order ke Modul Keuangan (Proses PO & RAB)', $stepTitles);
    }

    public function test_basic_administrator_only_receives_basic_guides_and_steps(): void
    {
        $adminBasic = $this->makeTenantUser(['paket_langganan' => User::PAKET_BASIC]);
        $guides = SystemGuideCatalog::forUser($adminBasic);
        $codes = array_column($guides, 'code');

        // Diperbolehkan pada paket Basic
        foreach (['SYS-01', 'SYS-02', 'SYS-03', 'SYS-04', 'SYS-05', 'SYS-06', 'SYS-07', 'SYS-08', 'SYS-09', 'SYS-12', 'SYS-14'] as $expected) {
            $this->assertContains($expected, $codes, "Basic user should see {$expected}");
        }

        // Dikecualikan dari paket Basic
        foreach (['SYS-10', 'SYS-11', 'SYS-13', 'SYS-15', 'SYS-16', 'SYS-17', 'SYS-18', 'SYS-19', 'SYS-20'] as $excluded) {
            $this->assertNotContains($excluded, $codes, "Basic user must NOT see {$excluded}");
        }

        // Di dalam SYS-09, langkah pengajuan ke Keuangan juga ikut disembunyikan
        $giziMenuGuide = collect($guides)->firstWhere('code', 'SYS-09');
        $stepTitles = array_column($giziMenuGuide['steps'], 'title');
        $this->assertNotContains('Ajukan Work Order ke Modul Keuangan (Proses PO & RAB)', $stepTitles);
    }

    public function test_standart_administrator_receives_standart_modules_and_excludes_pro_modules(): void
    {
        $adminStandart = $this->makeTenantUser(['paket_langganan' => User::PAKET_STANDART]);
        $codes = array_column(SystemGuideCatalog::forUser($adminStandart), 'code');

        foreach (['SYS-10', 'SYS-11', 'SYS-15', 'SYS-16', 'SYS-18', 'SYS-20'] as $standartCode) {
            $this->assertContains($standartCode, $codes, "Standart user should see {$standartCode}");
        }

        foreach (['SYS-13', 'SYS-17', 'SYS-19'] as $proOnlyCode) {
            $this->assertNotContains($proOnlyCode, $codes, "Standart user must NOT see {$proOnlyCode}");
        }
    }

    public function test_member_keamanan_sees_only_permitted_guides_and_inherits_parent_package(): void
    {
        $ownerPro = $this->makeTenantUser(['paket_langganan' => User::PAKET_PRO]);
        $memberKeamanan = $this->makeTenantUser([
            'role' => User::ROLE_MEMBER,
            'jabatan' => Petugas::JABATAN_KEAMANAN,
            'paket_langganan' => User::PAKET_BASIC, // sengaja berbeda; harus ikut induk Pro
        ], $ownerPro);

        $guides = SystemGuideCatalog::forUser($memberKeamanan);
        $codes = array_column($guides, 'code');

        foreach (['SYS-01', 'SYS-07', 'SYS-12', 'SYS-13', 'SYS-14', 'SYS-17'] as $expected) {
            $this->assertContains($expected, $codes, "Member Keamanan (induk Pro) should see {$expected}");
        }

        foreach (['SYS-02', 'SYS-03', 'SYS-08', 'SYS-09', 'SYS-10', 'SYS-11', 'SYS-15', 'SYS-16', 'SYS-18', 'SYS-19', 'SYS-20'] as $excluded) {
            $this->assertNotContains($excluded, $codes, "Member Keamanan must NOT see {$excluded}");
        }

        // Di dalam SYS-01, Member Keamanan tidak melihat step update_unit
        $dashGuide = collect($guides)->firstWhere('code', 'SYS-01');
        $dashStepTitles = array_column($dashGuide['steps'], 'title');
        $this->assertNotContains('Perbarui Data Unit SPPG, Pin Peta & Foto Unit 4:3', $dashStepTitles);
        $this->assertEquals(count($dashGuide['steps']) . ' Langkah', $dashGuide['size_formatted']);
    }

    public function test_http_petunjuk_stream_and_download_enforce_user_feature_access(): void
    {
        $adminBasic = $this->makeTenantUser(['paket_langganan' => User::PAKET_BASIC]);

        // Panduan Basic boleh diakses
        $this->actingAs($adminBasic)
            ->get(route('petunjuk.stream', ['type' => 'sistem', 'filename' => 'panduan-operasional-label-kemasan']))
            ->assertOk()
            ->assertSee('SYS-12');

        // Panduan Keuangan / Surat (di luar paket Basic) wajib ditolak 403
        $this->actingAs($adminBasic)
            ->get(route('petunjuk.stream', ['type' => 'sistem', 'filename' => 'panduan-keuangan-persetujuan-penyesuaian-rab']))
            ->assertForbidden();

        $this->actingAs($adminBasic)
            ->get(route('petunjuk.download', ['type' => 'sistem', 'filename' => 'panduan-arsip-surat']))
            ->assertForbidden();

        // Slug tidak dikenal -> 404
        $this->actingAs($adminBasic)
            ->get(route('petunjuk.stream', ['type' => 'sistem', 'filename' => 'panduan-tidak-ada']))
            ->assertNotFound();
    }

    public function test_petunjuk_sistem_page_returns_filtered_summary_and_documents(): void
    {
        $adminBasic = $this->makeTenantUser(['paket_langganan' => User::PAKET_BASIC]);

        $inertiaVersion = (string) (app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request()) ?? '');

        $response = $this->actingAs($adminBasic)
            ->withHeaders([
                'X-Inertia' => 'true',
                'X-Inertia-Version' => $inertiaVersion,
                'X-Inertia-Partial-Component' => 'Petunjuk/Index',
                'X-Inertia-Partial-Data' => 'documents,categories,summary',
            ])
            ->get(route('petunjuk.sistem'));

        $response->assertOk();
        $props = $response->json('props');

        $this->assertSame(11, $props['summary']['total_sistem']);
        $sistemDocs = array_values(array_filter($props['documents'], fn ($d) => $d['type'] === 'sistem'));
        $this->assertCount(11, $sistemDocs);
        $codes = array_column($sistemDocs, 'code');
        $this->assertNotContains('SYS-10', $codes);
        $this->assertNotContains('SYS-19', $codes);
    }
}
