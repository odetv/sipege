<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('kpm_bnba_share_links', function (Blueprint $table) {
            $table->boolean('require_pin')->default(true)->after('mask_nik');
        });
    }

    public function down(): void
    {
        Schema::table('kpm_bnba_share_links', function (Blueprint $table) {
            $table->dropColumn('require_pin');
        });
    }
};
