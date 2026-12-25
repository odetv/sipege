<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('keuangan_penyesuaians', function (Blueprint $table) {
            if (!Schema::hasColumn('keuangan_penyesuaians', 'metode_bayar')) {
                $table->string('metode_bayar', 50)->default('Kas Bank')->after('jenis');
            }
        });
    }

    public function down(): void
    {
        Schema::table('keuangan_penyesuaians', function (Blueprint $table) {
            if (Schema::hasColumn('keuangan_penyesuaians', 'metode_bayar')) {
                $table->dropColumn('metode_bayar');
            }
        });
    }
};
