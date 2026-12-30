<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bnba_penerima_manfaat', function (Blueprint $table) {
            if (!Schema::hasColumn('bnba_penerima_manfaat', 'status_penerima')) {
                $table->string('status_penerima', 20)->nullable()->after('agama');
            }
        });

        // Set seluruh data yang sudah ada saat ini menjadi Aktif, kecuali Kader menjadi Nonaktif
        DB::table('bnba_penerima_manfaat')
            ->whereNull('status_penerima')
            ->whereRaw("LOWER(TRIM(COALESCE(sub_kategori, ''))) LIKE '%kader%'")
            ->update(['status_penerima' => 'Nonaktif']);

        DB::table('bnba_penerima_manfaat')
            ->whereNull('status_penerima')
            ->update(['status_penerima' => 'Aktif']);
    }

    public function down(): void
    {
        Schema::table('bnba_penerima_manfaat', function (Blueprint $table) {
            if (Schema::hasColumn('bnba_penerima_manfaat', 'status_penerima')) {
                $table->dropColumn('status_penerima');
            }
        });
    }
};
