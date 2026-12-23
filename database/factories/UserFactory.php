<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'nik' => fake()->numerify('################'),
            'nip' => fake()->numerify('##################'),
            'nama' => fake()->name(),
            'gelar_depan' => 'Dr.',
            'gelar_belakang' => 'S.T., M.Kom.',
            'agama' => 'Islam',
            'jenis_kelamin' => 'L',
            'tempat_lahir' => 'Denpasar',
            'tanggal_lahir' => '1990-05-15',
            'jenjang_pendidikan' => 'S-I',
            'bidang_pendidikan' => 'Teknik Informatika',
            'status_kawin' => 'Menikah',
            'provinsi_ktp' => 'Bali',
            'kabupaten_ktp' => 'Buleleng',
            'kecamatan_ktp' => 'Sukasada',
            'desa_kelurahan_ktp' => 'Tegallinggah',
            'kode_pos_ktp' => '81161',
            'alamat_lengkap_ktp' => 'Banjar Dinas Tegallinggah, RT/RW 001/002',
            'provinsi_domisili' => 'Bali',
            'kabupaten_domisili' => 'Buleleng',
            'kecamatan_domisili' => 'Sukasada',
            'desa_kelurahan_domisili' => 'Tegallinggah',
            'kode_pos_domisili' => '81161',
            'alamat_lengkap_domisili' => 'Banjar Dinas Tegallinggah, RT/RW 001/002',
            'latitude_domisili' => -8.1568224,
            'longitude_domisili' => 115.0972345,
            'telepon' => '6285123456789',
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'photo' => null,
            'role' => User::ROLE_ADMINISTRATOR,
            'jabatan' => null,
            'unit_sppg_id' => null,
            'status_onboarding' => 'selesai',
            'paket_langganan' => User::PAKET_PRO,
            'status_pembayaran' => 'lunas',
            'tgl_pembayaran' => now()->subDay(),
            'tgl_berakhir_langganan' => now()->addMonth(),
            'is_active' => true,
            'remember_token' => Str::random(10),
        ];
    }

    /**
     * Akun Superadmin Platform (khusus tanpa Unit SPPG, tanpa jabatan, dan tanpa paket langganan).
     */
    public function superadmin(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => User::ROLE_SUPERADMIN,
            'jabatan' => null,
            'unit_sppg_id' => null,
            'status_onboarding' => 'selesai',
            'status_pembayaran' => null,
            'paket_langganan' => null,
            'siklus_langganan' => null,
            'nominal_langganan' => null,
            'tgl_pembayaran' => null,
            'tgl_berakhir_langganan' => null,
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
    }

    /**
     * Akun Member / Staf Unit dengan jabatan spesifik.
     */
    public function member(string $jabatan = 'Admin'): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => User::ROLE_MEMBER,
            'jabatan' => $jabatan,
            'status_onboarding' => 'selesai',
            'status_pembayaran' => 'lunas',
            'paket_langganan' => User::PAKET_PRO,
            'tgl_pembayaran' => now()->subDay(),
            'tgl_berakhir_langganan' => now()->addMonth(),
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
    }

    /**
     * Akun Guest (baru mendaftar, belum memilih/melunasi langganan).
     */
    public function guest(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => User::ROLE_GUEST,
            'jabatan' => null,
            'unit_sppg_id' => null,
            'status_onboarding' => 'belum_mulai',
            'status_pembayaran' => 'belum_bayar',
            'tgl_pembayaran' => null,
            'tgl_berakhir_langganan' => null,
            'is_active' => true,
        ]);
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    /**
     * Indicate that the user belongs to a newly created Unit SPPG.
     * Superadmin tidak pernah dibuatkan atau ditautkan ke Unit SPPG.
     */
    public function withUnit(): static
    {
        return $this->afterCreating(function (User $user) {
            if ($user->isSuperAdmin()) {
                if ($user->unit_sppg_id !== null) {
                    $user->forceFill(['unit_sppg_id' => null])->save();
                }

                return;
            }

            if (!$user->unit_sppg_id) {
                $unit = \App\Models\UnitSppg::create([
                    'user_id' => $user->id,
                    'id_sppg' => strtoupper(Str::random(8)),
                    'kode_sppg' => '51.08.05.' . random_int(1000, 9999),
                    'nama' => 'SPPG Unit ' . $user->id,
                    'status' => 'Operasional',
                    'provinsi' => 'Bali',
                    'kabupaten' => 'Buleleng',
                    'kecamatan' => 'Sukasada',
                    'desa_kelurahan' => 'Tegallinggah',
                    'latitude' => -8.15,
                    'longitude' => 115.09,
                    'kode_pos' => '81161',
                    'alamat_lengkap' => 'Jl. Pengujian SPPG',
                ]);
                $user->forceFill(array_filter([
                    'unit_sppg_id' => $unit->id,
                    'jabatan' => ($user->role === User::ROLE_ADMINISTRATOR && empty($user->jabatan)) ? 'Kepala SPPG' : $user->jabatan,
                ], fn ($v) => $v !== null))->save();
            }
        });
    }
}
