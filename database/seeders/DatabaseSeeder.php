<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        if (app()->isProduction() && !app()->runningUnitTests()) {
            $this->command?->warn('DatabaseSeeder demo dinonaktifkan pada environment produksi. Gunakan SuperadminSeeder secara eksplisit.');
            if (filled(env('SUPERADMIN_EMAIL')) && filled(env('SUPERADMIN_PASSWORD'))) {
                $this->call(SuperadminSeeder::class);
            }
            return;
        }

        // 0. Reset seluruh tabel demo & sequence ID agar bersih dan bebas konflik FK
        $driver = DB::getDriverName();
        $tables = [
            'rincian_penerima_manfaat',
            'kelompok_penerima_manfaat',
            'kategori_kpm',
            'petugas_histories',
            'petugas',
            'suppliers',
            'periodes',
            'rekening_banks',
            'keuangan_saldo_awals',
            'residu_limbah',
            'unit_sppg',
            'users',
        ];
        $existingTables = array_values(array_filter($tables, fn (string $t) => Schema::hasTable($t)));

        if ($driver === 'pgsql' && !empty($existingTables)) {
            $tableSql = implode(', ', $existingTables);
            DB::statement("TRUNCATE TABLE {$tableSql} RESTART IDENTITY CASCADE;");
        } elseif ($driver === 'mysql') {
            Schema::disableForeignKeyConstraints();
            foreach ($existingTables as $tbl) {
                DB::table($tbl)->truncate();
            }
            Schema::enableForeignKeyConstraints();
        } elseif ($driver === 'sqlite') {
            DB::statement('PRAGMA foreign_keys = OFF;');
            foreach ($existingTables as $tbl) {
                DB::table($tbl)->delete();
            }
            if (!empty($existingTables)) {
                $placeholders = implode(', ', array_fill(0, count($existingTables), '?'));
                DB::statement("DELETE FROM sqlite_sequence WHERE name IN ({$placeholders});", $existingTables);
            }
            DB::statement('PRAGMA foreign_keys = ON;');
        }

        // 0b. Seeder Superadmin Platform dari environment variable (.env) - tanpa Unit SPPG
        if (filled(env('SUPERADMIN_EMAIL')) && filled(env('SUPERADMIN_PASSWORD'))) {
            $this->call(SuperadminSeeder::class);
        }

        // 1. Seeder User Tenant Admin (Kepala SPPG demo)
        $this->call(UserSeeder::class);

        // 2. Seeder Unit SPPG (QQCV0LUG) & tautan ke Tenant Admin (bukan Superadmin)
        $this->call(UnitSppgSeeder::class);

        // 3. Seeder Kelompok Penerima Manfaat
        $this->call(KelompokPenerimaManfaatSeeder::class);

        // 4. Seeder Rincian Penerima Manfaat
        $this->call(RincianPenerimaManfaatSeeder::class);

        // 5. Seeder Periode Operasional SPPG
        $this->call(PeriodeSeeder::class);

        // 6. Seeder Supplier Rekanan
        $this->call(SupplierSeeder::class);

        // 7. Seeder Petugas SPPG
        $this->call(PetugasSeeder::class);
    }
}
