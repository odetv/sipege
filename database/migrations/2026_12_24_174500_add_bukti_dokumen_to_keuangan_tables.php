<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('transaksi_keuangans') && !Schema::hasColumn('transaksi_keuangans', 'bukti_dokumen')) {
            Schema::table('transaksi_keuangans', function (Blueprint $table) {
                $table->json('bukti_dokumen')->nullable()->after('snapshot_supplier');
            });
        }

        if (Schema::hasTable('keuangan_penyesuaians') && !Schema::hasColumn('keuangan_penyesuaians', 'bukti_dokumen')) {
            Schema::table('keuangan_penyesuaians', function (Blueprint $table) {
                $table->json('bukti_dokumen')->nullable()->after('alasan');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('transaksi_keuangans') && Schema::hasColumn('transaksi_keuangans', 'bukti_dokumen')) {
            Schema::table('transaksi_keuangans', function (Blueprint $table) {
                $table->dropColumn('bukti_dokumen');
            });
        }

        if (Schema::hasTable('keuangan_penyesuaians') && Schema::hasColumn('keuangan_penyesuaians', 'bukti_dokumen')) {
            Schema::table('keuangan_penyesuaians', function (Blueprint $table) {
                $table->dropColumn('bukti_dokumen');
            });
        }
    }
};
