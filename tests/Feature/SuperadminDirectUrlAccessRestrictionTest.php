<?php

namespace Tests\Feature;

use App\Models\Petugas;
use App\Models\UnitSppg;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SuperadminDirectUrlAccessRestrictionTest extends TestCase
{
    use RefreshDatabase;

    public function test_superadmin_is_blocked_from_direct_operational_urls_and_receives_kelola_pengguna_warning(): void
    {
        $superAdmin = $this->userFactory()->superadmin()->create();

        $blockedUrls = [
            route('petugas.index'),
            route('penerima-manfaat.kategori-kpm.index'),
            route('penerima-manfaat.daftar-kpm'),
            route('supplier.index'),
            route('periode.index'),
            route('kas-bank.index'),
            route('penerimaan.index'),
            route('gizi.database-pangan'),
            route('work-order.index'),
            route('keuangan.transaksi'),
            route('label.index'),
            route('keamanan.index'),
            route('laporan.laporan-harian'),
            route('petugas.rekap-kehadiran'),
            route('penerima-manfaat.rekap-distribusi'),
            route('residu.index'),
            route('aset-digital.index'),
            route('persuratan.index'),
            route('petunjuk.index'),
            route('cadangkan-pulihkan.index'),
            route('paket-langganan.index'),
            route('paket-langganan.perpanjang'),
            route('onboarding.index'),
        ];

        foreach ($blockedUrls as $url) {
            $response = $this->actingAs($superAdmin)->get($url);

            $response->assertRedirect(route('dashboard'));
            $response->assertSessionHas('warning');
            $response->assertSessionHas('superadmin_access_warning', function ($payload) {
                return is_array($payload)
                    && ($payload['kelola_pengguna_url'] ?? null) === route('admin.pengguna.index')
                    && str_contains((string) ($payload['message'] ?? ''), 'Kelola Pengguna');
            });
        }

        // JSON request gets 403 with superadmin_restricted flag
        $this->actingAs($superAdmin)
            ->getJson(route('persuratan.index'))
            ->assertStatus(403)
            ->assertJsonPath('superadmin_restricted', true)
            ->assertJsonPath('kelola_pengguna_url', route('admin.pengguna.index'));

        // Non-GET operational mutation returns 403
        $this->actingAs($superAdmin)
            ->post(route('persuratan.store'), [])
            ->assertStatus(403);
        $this->actingAs($superAdmin)
            ->put(route('dashboard.unit.update'), [])
            ->assertStatus(403);
    }

    public function test_superadmin_can_still_access_platform_routes_and_can_try_features_via_impersonation(): void
    {
        $superAdmin = $this->userFactory()->superadmin()->create();
        $tenantAdmin = $this->userFactory()->create([
            'role' => User::ROLE_ADMINISTRATOR,
            'jabatan' => Petugas::JABATAN_KEPALA_SPPG,
            'paket_langganan' => User::PAKET_PRO,
            'status_pembayaran' => 'terverifikasi',
            'status_onboarding' => 'selesai',
            'tgl_pembayaran' => now(),
            'tgl_berakhir_langganan' => now()->addDays(30),
        ]);
        $unit = UnitSppg::create([
            'user_id' => $tenantAdmin->id,
            'id_sppg' => 'SPPG-TEST-001',
            'kode_sppg' => 'SPPG-TEST-001',
            'nama' => 'SPPG Uji Pembatasan',
            'email' => 'sppg-uji@example.com',
            'provinsi' => 'Bali',
            'kabupaten' => 'Buleleng',
            'kecamatan' => 'Sukasada',
            'desa_kelurahan' => 'Tegallinggah',
            'kode_pos' => '81161',
            'alamat_lengkap' => 'Jl. Uji Pembatasan No. 1',
            'latitude' => -8.12,
            'longitude' => 115.09,
            'alamat' => 'Jl. Uji Pembatasan No. 1',
            'status' => 'operasional',
        ]);
        $tenantAdmin->forceFill(['unit_sppg_id' => $unit->id])->save();

        // Platform routes remain accessible for Superadmin
        $this->actingAs($superAdmin)->get(route('dashboard'))->assertStatus(200);
        $this->actingAs($superAdmin)->get(route('profile.index'))->assertStatus(200);
        $this->actingAs($superAdmin)->get(route('admin.pengguna.index'))->assertStatus(200);
        $this->actingAs($superAdmin)->get(route('admin.sppg.index'))->assertStatus(200);
        $this->actingAs($superAdmin)->get(route('admin.pengaturan.paket-langganan.index'))->assertStatus(200);
        $this->actingAs($superAdmin)->get(route('admin.pengaturan.hak-akses.index'))->assertStatus(200);
        $this->actingAs($superAdmin)->get(route('admin.pengaturan.layanan.index'))->assertStatus(200);
        $this->actingAs($superAdmin)->get(route('admin.pengaturan.cadangkan-pulihkan.index'))->assertStatus(200);

        // When Superadmin enters via Kelola Pengguna (impersonate), operational URLs open normally
        $this->actingAs($superAdmin)
            ->post(route('admin.pengguna.impersonate', $tenantAdmin))
            ->assertRedirect(route('dashboard'));

        $this->get(route('persuratan.index'))->assertStatus(200);
        $this->get(route('petugas.index'))->assertStatus(200);
    }
}
