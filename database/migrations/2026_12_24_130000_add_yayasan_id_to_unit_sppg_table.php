<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('unit_sppg', function (Blueprint $table) {
            $table->string('yayasan_id', 50)->nullable()->after('yayasan_nama');
        });
    }

    public function down(): void
    {
        Schema::table('unit_sppg', function (Blueprint $table) {
            $table->dropColumn('yayasan_id');
        });
    }
};
