<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mutasi_keamanan_detail', function (Blueprint $table) {
            if (!Schema::hasColumn('mutasi_keamanan_detail', 'is_klarifikasi')) {
                $table->boolean('is_klarifikasi')->default(false)->after('uraian_kejadian');
            }
            if (!Schema::hasColumn('mutasi_keamanan_detail', 'klarifikasi_alasan')) {
                $table->string('klarifikasi_alasan', 255)->nullable()->after('is_klarifikasi');
            }
            if (!Schema::hasColumn('mutasi_keamanan_detail', 'waktu_klarifikasi')) {
                $table->timestamp('waktu_klarifikasi')->nullable()->after('klarifikasi_alasan');
            }
        });
    }

    public function down(): void
    {
        Schema::table('mutasi_keamanan_detail', function (Blueprint $table) {
            $cols = array_values(array_filter([
                Schema::hasColumn('mutasi_keamanan_detail', 'is_klarifikasi') ? 'is_klarifikasi' : null,
                Schema::hasColumn('mutasi_keamanan_detail', 'klarifikasi_alasan') ? 'klarifikasi_alasan' : null,
                Schema::hasColumn('mutasi_keamanan_detail', 'waktu_klarifikasi') ? 'waktu_klarifikasi' : null,
            ]));
            if (!empty($cols)) {
                $table->dropColumn($cols);
            }
        });
    }
};
