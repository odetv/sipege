<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('unit_sppg', function (Blueprint $table) {
            $table->string('jenis_legalitas', 30)->default('Yayasan')->after('nama_yayasan');
        });
    }

    public function down(): void
    {
        Schema::table('unit_sppg', function (Blueprint $table) {
            $table->dropColumn('jenis_legalitas');
        });
    }
};
