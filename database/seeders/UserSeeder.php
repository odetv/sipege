<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $email = strtolower(trim((string) env('SEED_ADMIN_EMAIL', 'admin@sipege.com')));

        $user = User::updateOrCreate(
            ['email' => $email],
            [
                'nik' => '5108052607020004',
                'nip' => '200207262026211008',
                'nama' => 'I Gede Gelgel Abdiutama',
                'gelar_depan' => null,
                'gelar_belakang' => 'S.Kom.',
                'agama' => 'Hindu',
                'jenis_kelamin' => 'L',
                'tempat_lahir' => 'Buleleng',
                'tanggal_lahir' => '2002-07-26',
                'jenjang_pendidikan' => 'S-I',
                'bidang_pendidikan' => 'Ilmu Komputer',
                'status_kawin' => 'Belum Menikah',
                'provinsi_ktp' => 'Bali',
                'kabupaten_ktp' => 'Buleleng',
                'kecamatan_ktp' => 'Sukasada',
                'desa_kelurahan_ktp' => 'Sukasada',
                'kode_pos_ktp' => '81161',
                'alamat_lengkap_ktp' => 'Lingkungan Lumbanan, Kel. Sukasada, Kec. Sukasada, Kab. Buleleng, Bali',
                'provinsi_domisili' => 'Bali',
                'kabupaten_domisili' => 'Buleleng',
                'kecamatan_domisili' => 'Sukasada',
                'desa_kelurahan_domisili' => 'Sukasada',
                'kode_pos_domisili' => '81161',
                'alamat_lengkap_domisili' => 'Lingkungan Lumbanan, Kel. Sukasada, Kec. Sukasada, Kab. Buleleng, Bali',
                'latitude_domisili' => -8.16056370112416,
                'longitude_domisili' => 115.11315832651155,
                'telepon' => '6285739683673',
                'password' => Hash::make((string) env('SEED_ADMIN_PASSWORD', \Illuminate\Support\Str::random(24))),
                'photo' => null,
                'jabatan' => 'Kepala SPPG',
                'paket_langganan' => User::PAKET_PRO,
                'status_onboarding' => 'selesai',
            ]
        );

        $user->forceFill([
            'email_verified_at' => now(),
            'role' => User::ROLE_ADMINISTRATOR,
            'is_active' => true,
            'status_pembayaran' => 'lunas',
            'tgl_pembayaran' => now(),
            'tgl_berakhir_langganan' => now()->addYear(),
        ])->save();
    }
}
