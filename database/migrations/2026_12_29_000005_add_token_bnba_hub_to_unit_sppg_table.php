<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('unit_sppg', function (Blueprint $table) {
            $table->string('token_bnba_hub', 64)->nullable()->unique();
            $table->boolean('bnba_hub_active')->default(true);
        });
    }

    public function down(): void
    {
        Schema::table('unit_sppg', function (Blueprint $table) {
            $table->dropColumn(['token_bnba_hub', 'bnba_hub_active']);
        });
    }
};
