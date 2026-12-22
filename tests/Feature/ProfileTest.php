<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_is_displayed_for_completed_user(): void
    {
        $user = User::factory()->withUnit()->create();

        $response = $this
            ->actingAs($user)
            ->get('/dashboard');

        $response->assertOk();
    }

    public function test_user_profile_can_be_updated_without_changing_email_or_role(): void
    {
        $user = User::factory()->withUnit()->create();
        $originalEmail = $user->email;

        $response = $this
            ->actingAs($user)
            ->put(route('dashboard.user.update'), [
                'nik' => '5108052607029999',
                'nip' => '199005152020011001',
                'nama' => 'Kepala Unit Uji',
                'gelar_depan' => 'Dr.',
                'gelar_belakang' => 'M.Kom.',
                'agama' => 'Islam',
                'jenis_kelamin' => 'L',
                'tempat_lahir' => 'Singaraja',
                'tanggal_lahir' => '1990-05-15',
                'jenjang_pendidikan' => 'S-II',
                'bidang_pendidikan' => 'Ilmu Komputer',
                'status_kawin' => 'Menikah',
                'provinsi_ktp' => 'Bali',
                'kabupaten_ktp' => 'Buleleng',
                'kecamatan_ktp' => 'Sukasada',
                'desa_kelurahan_ktp' => 'Tegallinggah',
                'kode_pos_ktp' => '81161',
                'alamat_lengkap_ktp' => 'Jl. Pengujian No. 1',
                'provinsi_domisili' => 'Bali',
                'kabupaten_domisili' => 'Buleleng',
                'kecamatan_domisili' => 'Sukasada',
                'desa_kelurahan_domisili' => 'Tegallinggah',
                'kode_pos_domisili' => '81161',
                'alamat_lengkap_domisili' => 'Jl. Pengujian No. 1',
                'latitude_domisili' => -8.1568,
                'longitude_domisili' => 115.0972,
                'telepon' => '6285123456780',
                'email' => 'hijack@evil.test',
                'role' => 'superadmin',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('dashboard'));

        $user->refresh();

        $this->assertSame('Kepala Unit Uji', $user->nama);
        $this->assertSame($originalEmail, $user->email);
        $this->assertSame(User::ROLE_ADMINISTRATOR, $user->role);
        $this->assertNotNull($user->email_verified_at);
    }
}
