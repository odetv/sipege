<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('users')) {
            // Normalisasi role lama ke 4 role kanonik: guest, member, administrator, superadmin
            DB::table('users')->where('role', 'staf_gizi')->update([
                'role' => 'member',
                'jabatan' => DB::raw("COALESCE(NULLIF(jabatan, ''), 'Pengawas Gizi')"),
            ]);

            DB::table('users')->where('role', 'staf_keuangan')->update([
                'role' => 'member',
                'jabatan' => DB::raw("COALESCE(NULLIF(jabatan, ''), 'Pengawas Keuangan')"),
            ]);

            DB::table('users')->where('role', 'petugas_keamanan')->update([
                'role' => 'member',
                'jabatan' => DB::raw("COALESCE(NULLIF(jabatan, ''), 'Keamanan')"),
            ]);

            // Pastikan akun administrator yang belum punya jabatan terisi Kepala SPPG
            DB::table('users')
                ->where('role', 'administrator')
                ->where(function ($q) {
                    $q->whereNull('jabatan')->orWhere('jabatan', '');
                })
                ->update(['jabatan' => 'Kepala SPPG']);

            // Pastikan superadmin tidak pernah terikat unit_sppg_id ataupun memiliki jabatan
            DB::table('users')
                ->where('role', 'superadmin')
                ->where(function ($q) {
                    $q->whereNotNull('unit_sppg_id')->orWhereNotNull('jabatan');
                })
                ->update([
                    'unit_sppg_id' => null,
                    'jabatan' => null,
                ]);

            $jabatanMap = [
                'kepala_sppg' => 'Kepala SPPG',
                'pengawas_keuangan' => 'Pengawas Keuangan',
                'pengawas_gizi' => 'Pengawas Gizi',
                'admin' => 'Admin',
                'koordinator' => 'Koordinator',
                'koordinator_lapangan' => 'Koordinator Lapangan',
                'asisten_lapangan' => 'Koordinator Lapangan',
                'Asisten Lapangan' => 'Koordinator Lapangan',
                'chef' => 'Chef',
                'persiapan' => 'Persiapan',
                'pengolahan' => 'Pengolahan',
                'pemorsian' => 'Pemorsian',
                'pengemudi' => 'Pengemudi',
                'cuci_ompreng' => 'Cuci Ompreng',
                'kebersihan' => 'Kebersihan',
                'keamanan' => 'Keamanan',
            ];

            foreach ($jabatanMap as $old => $canonical) {
                DB::table('users')->where('jabatan', $old)->update(['jabatan' => $canonical]);
                if (Schema::hasTable('petugas')) {
                    DB::table('petugas')->where('jabatan', $old)->update(['jabatan' => $canonical]);
                }
            }
        }
    }

    public function down(): void
    {
        // Normalisasi data bersifat maju dan kompatibel; tidak di-rollback.
    }
};
