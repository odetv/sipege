<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class SuperadminSeeder extends Seeder
{
    /**
     * Buat atau perbarui akun Superadmin Platform dari environment variable (.env).
     * Akun Superadmin tidak boleh terikat atau memiliki Unit SPPG mana pun.
     */
    public function run(): void
    {
        $email = strtolower(trim((string) env('SUPERADMIN_EMAIL', '')));
        $password = (string) env('SUPERADMIN_PASSWORD', '');
        $name = trim((string) env('SUPERADMIN_NAME', 'Superadmin SIPEGE')) ?: 'Superadmin SIPEGE';

        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new \RuntimeException(
                'SUPERADMIN_EMAIL wajib diisi dengan alamat email yang valid di .env sebelum menjalankan SuperadminSeeder.'
            );
        }

        if ($password === '') {
            throw new \RuntimeException(
                'SUPERADMIN_PASSWORD wajib diisi di .env sebelum menjalankan SuperadminSeeder.'
            );
        }

        $user = User::whereRaw('LOWER(email) = ?', [$email])->first()
            ?: new User(['email' => $email]);

        $user->fill([
            'nama' => $name,
            'email' => $email,
            'password' => Hash::make($password),
            'paket_langganan' => null,
            'siklus_langganan' => null,
            'nominal_langganan' => null,
            'status_onboarding' => 'selesai',
            'jabatan' => null,
        ]);

        $user->forceFill([
            'role' => User::ROLE_SUPERADMIN,
            'unit_sppg_id' => null,
            'is_active' => true,
            'alasan_nonaktif' => null,
            'dinonaktifkan_pada' => null,
            'email_verified_at' => $user->email_verified_at ?? now(),
            'status_pembayaran' => null,
            'tgl_pembayaran' => null,
            'tgl_berakhir_langganan' => null,
            'pending_password_setup' => false,
            'password_setup_token' => null,
            'password_setup_expires_at' => null,
        ])->save();

        // Bersihkan seluruh akun superadmin lain apabila masih menyimpan unit_sppg_id, jabatan, atau paket langganan sisa versi lama
        User::where('role', User::ROLE_SUPERADMIN)
            ->where(function ($q) {
                $q->whereNotNull('unit_sppg_id')
                    ->orWhereNotNull('jabatan')
                    ->orWhereNotNull('paket_langganan')
                    ->orWhereNotNull('siklus_langganan')
                    ->orWhereNotNull('nominal_langganan')
                    ->orWhereNotNull('status_pembayaran')
                    ->orWhereNotNull('tgl_pembayaran')
                    ->orWhereNotNull('tgl_berakhir_langganan');
            })
            ->update([
                'unit_sppg_id' => null,
                'jabatan' => null,
                'paket_langganan' => null,
                'siklus_langganan' => null,
                'nominal_langganan' => null,
                'status_pembayaran' => null,
                'tgl_pembayaran' => null,
                'tgl_berakhir_langganan' => null,
            ]);

        if ($this->command) {
            $this->command->info("Superadmin Platform siap: {$email} (unit_sppg_id: null, jabatan: null)");
        }
    }
}
