<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     * Hanya menyiapkan akun Superadmin Platform dari environment variable (.env).
     */
    public function run(): void
    {
        if (filled(env('SUPERADMIN_NAME')) && filled(env('SUPERADMIN_EMAIL')) && filled(env('SUPERADMIN_PASSWORD'))) {
            $this->call(SuperadminSeeder::class);
            return;
        }

        $this->command?->warn('SUPERADMIN_NAME, SUPERADMIN_EMAIL, dan SUPERADMIN_PASSWORD belum diisi di .env; tidak ada data yang di-seed.');
    }
}
