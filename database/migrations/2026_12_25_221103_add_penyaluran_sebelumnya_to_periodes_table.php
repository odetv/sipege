<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('periodes', function (Blueprint $table) {
            if (!Schema::hasColumn('periodes', 'penyaluran_sebelumnya')) {
                $table->unsignedInteger('penyaluran_sebelumnya')->default(0)->after('mulai_hari_ke')->comment('Jumlah hari penyaluran MBG sebelum menggunakan aplikasi');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('periodes', function (Blueprint $table) {
            if (Schema::hasColumn('periodes', 'penyaluran_sebelumnya')) {
                $table->dropColumn('penyaluran_sebelumnya');
            }
        });
    }
};
