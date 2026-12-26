<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transaksi_keuangans', function (Blueprint $table) {
            if (!Schema::hasColumn('transaksi_keuangans', 'tanggal_kedatangan')) {
                $table->date('tanggal_kedatangan')->nullable()->after('tanggal_pesanan');
            }
        });
    }

    public function down(): void
    {
        Schema::table('transaksi_keuangans', function (Blueprint $table) {
            if (Schema::hasColumn('transaksi_keuangans', 'tanggal_kedatangan')) {
                $table->dropColumn('tanggal_kedatangan');
            }
        });
    }
};
