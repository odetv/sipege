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
        $name = trim((string) env('SUPERADMIN_NAME', ''));
        $email = strtolower(trim((string) env('SUPERADMIN_EMAIL', '')));
        $password = (string) env('SUPERADMIN_PASSWORD', '');

        if ($name === '') {
            throw new \RuntimeException(
                'SUPERADMIN_NAME wajib diisi di .env sebelum menjalankan SuperadminSeeder.'
            );
        }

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

        $existingSuperAdmin = User::where('role', User::ROLE_SUPERADMIN)
            ->orderBy('id')
            ->first();

        $emailOwner = User::whereRaw('LOWER(email) = ?', [$email])->first();

        if ($emailOwner && $existingSuperAdmin && (int) $emailOwner->id !== (int) $existingSuperAdmin->id) {
            if ($emailOwner->isSuperAdmin()) {
                $user = $emailOwner;
            } else {
                throw new \RuntimeException(
                    "Email {$email} pada SUPERADMIN_EMAIL sudah digunakan oleh akun non-superadmin (ID: {$emailOwner->id})."
                );
            }
        } else {
            $user = $existingSuperAdmin ?: ($emailOwner ?: new User());
        }

        $user->fill([
            'nama' => $name,
            'email' => $email,
            'password' => Hash::make($password),
            'status_onboarding' => 'selesai',
        ]);

        $user->forceFill(array_merge(User::superadminClearedAttributes(), [
            'role' => User::ROLE_SUPERADMIN,
            'is_active' => true,
            'alasan_nonaktif' => null,
            'dinonaktifkan_pada' => null,
            'email_verified_at' => $user->email_verified_at ?? now(),
            'pending_password_setup' => false,
            'password_setup_token' => null,
            'password_setup_expires_at' => null,
        ]))->save();

        // Bersihkan seluruh akun superadmin lain apabila masih menyimpan biodata SPPG, unit_sppg_id, jabatan, atau paket langganan sisa versi lama
        User::where('role', User::ROLE_SUPERADMIN)
            ->where(function ($q) {
                foreach (User::SUPERADMIN_NON_IDENTITY_FIELDS as $idx => $field) {
                    if ($idx === 0) {
                        $q->whereNotNull($field);
                    } else {
                        $q->orWhereNotNull($field);
                    }
                }
            })
            ->update(User::superadminClearedAttributes());

        if ($this->command) {
            $this->command->info("Superadmin Platform siap: {$email} (unit_sppg_id: null, jabatan: null)");
        }
    }
}
