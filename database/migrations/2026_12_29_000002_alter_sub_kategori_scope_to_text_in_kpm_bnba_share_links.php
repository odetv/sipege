<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('kpm_bnba_share_links', function (Blueprint $table) {
            $table->text('sub_kategori_scope')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('kpm_bnba_share_links', function (Blueprint $table) {
            $table->string('sub_kategori_scope', 60)->nullable()->change();
        });
    }
};
