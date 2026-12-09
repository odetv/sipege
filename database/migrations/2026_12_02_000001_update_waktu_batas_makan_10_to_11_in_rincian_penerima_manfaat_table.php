<?php

use App\Models\KelompokPenerimaManfaat;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (!Schema::hasTable('rincian_penerima_manfaat') || !Schema::hasColumn('rincian_penerima_manfaat', 'waktu_batas_makan')) {
            return;
        }

        // Ubah seluruh KPM yang masih jam 10:00 (atau kosong/null) menjadi 11:00 pagi; jam 14:00 (2 siang) dibiarkan.
        DB::table('rincian_penerima_manfaat')
            ->where(function ($query) {
                $query->whereIn('waktu_batas_makan', ['10:00', '10:00:00', '10.00', ''])
                    ->orWhereNull('waktu_batas_makan');
            })
            ->update(['waktu_batas_makan' => '11:00']);

        // Ubah default kolom waktu_batas_makan menjadi '11:00'
        $driver = DB::getDriverName();
        if ($driver === 'pgsql') {
            DB::statement("ALTER TABLE rincian_penerima_manfaat ALTER COLUMN waktu_batas_makan SET DEFAULT '11:00'");
        } elseif ($driver === 'mysql') {
            DB::statement("ALTER TABLE rincian_penerima_manfaat ALTER COLUMN waktu_batas_makan SET DEFAULT '11:00'");
        }

        // Bersihkan cache KPM seluruh unit agar UI langsung menampilkan jam 11:00
        if (Schema::hasTable('kelompok_penerima_manfaat') && Schema::hasColumn('kelompok_penerima_manfaat', 'unit_sppg_id')) {
            $unitIds = DB::table('kelompok_penerima_manfaat')
                ->whereNotNull('unit_sppg_id')
                ->distinct()
                ->pluck('unit_sppg_id');

            foreach ($unitIds as $unitId) {
                KelompokPenerimaManfaat::clearUnitCache((int) $unitId);
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (!Schema::hasTable('rincian_penerima_manfaat') || !Schema::hasColumn('rincian_penerima_manfaat', 'waktu_batas_makan')) {
            return;
        }

        DB::table('rincian_penerima_manfaat')
            ->where('waktu_batas_makan', '11:00')
            ->update(['waktu_batas_makan' => '10:00']);

        $driver = DB::getDriverName();
        if ($driver === 'pgsql' || $driver === 'mysql') {
            DB::statement("ALTER TABLE rincian_penerima_manfaat ALTER COLUMN waktu_batas_makan SET DEFAULT '10:00'");
        }
    }
};
