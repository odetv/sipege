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
            if (!Schema::hasColumn('periodes', 'mulai_hari_ke')) {
                $table->unsignedInteger('mulai_hari_ke')->default(1)->after('nomor_periode')->comment('Nomor urut hari operasional awal untuk penyesuaian periode');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('periodes', function (Blueprint $table) {
            if (Schema::hasColumn('periodes', 'mulai_hari_ke')) {
                $table->dropColumn('mulai_hari_ke');
            }
        });
    }
};
