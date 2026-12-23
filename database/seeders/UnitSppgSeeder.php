<?php

namespace Database\Seeders;

use App\Models\KategoriKpm;
use App\Models\UnitSppg;
use App\Models\User;
use App\Services\PetugasSyncService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class UnitSppgSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $ownerEmail = strtolower(trim((string) env('SEED_ADMIN_EMAIL', 'admin@sipege.com')));

        // Pastikan Unit SPPG TIDAK PERNAH ditautkan ke akun Superadmin
        $user = User::whereRaw('LOWER(email) = ?', [$ownerEmail])
            ->where('role', '!=', User::ROLE_SUPERADMIN)
            ->first()
            ?: User::where('role', User::ROLE_ADMINISTRATOR)->first();

        if (!$user) {
            if ($this->command) {
                $this->command->warn('Tidak ada akun Tenant Administrator untuk UnitSppgSeeder.');
            }

            return;
        }

        $unit = UnitSppg::firstOrNew(['id_sppg' => 'QQCV0LUG']);
        if (empty($unit->uuid)) {
            $unit->uuid = (string) Str::uuid();
        }
        $unit->fill([
            'user_id' => $user->id,
            'kode_sppg' => '51.08.05.2013.03',
            'nama' => 'SPPG Buleleng Sukasada Tegallinggah',
            'status' => 'Operasional',
            'tanggal_operasional' => '2026-05-04',
            'provinsi' => 'Bali',
            'kabupaten' => 'Buleleng',
            'kecamatan' => 'Sukasada',
            'desa_kelurahan' => 'Tegallinggah',
            'latitude' => -8.1634360,
            'longitude' => 115.0771640,
            'kode_pos' => '81161',
            'alamat_lengkap' => 'Jl. Raya Angling Darma, Desa Tegallinggah, Kec. Sukasada, Kab. Buleleng, Bali',
            'photo' => null,
        ])->save();

        $user->forceFill([
            'unit_sppg_id' => $unit->id,
            'status_onboarding' => 'selesai',
        ])->save();

        if (KategoriKpm::where('unit_sppg_id', $unit->id)->count() === 0) {
            KategoriKpm::seedDefaults($unit->id);
        }

        PetugasSyncService::syncKepalaSppgFromOwner($unit, $user, $user->id);
    }
}
