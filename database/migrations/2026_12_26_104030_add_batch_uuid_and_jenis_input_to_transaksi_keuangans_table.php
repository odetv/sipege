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
        Schema::table('transaksi_keuangans', function (Blueprint $table) {
            if (!Schema::hasColumn('transaksi_keuangans', 'batch_uuid')) {
                $table->string('batch_uuid', 64)->nullable()->after('nomor_transaksi')->index();
            }
            if (!Schema::hasColumn('transaksi_keuangans', 'jenis_input')) {
                $table->string('jenis_input', 20)->default('tunggal')->after('batch_uuid');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('transaksi_keuangans', function (Blueprint $table) {
            $cols = array_filter(['batch_uuid', 'jenis_input'], fn ($c) => Schema::hasColumn('transaksi_keuangans', $c));
            if (!empty($cols)) {
                $table->dropColumn($cols);
            }
        });
    }
};
