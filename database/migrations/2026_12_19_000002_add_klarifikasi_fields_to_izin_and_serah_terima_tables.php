<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mutasi_keamanan_serah_terima', function (Blueprint $table) {
            if (!Schema::hasColumn('mutasi_keamanan_serah_terima', 'is_klarifikasi')) {
                $table->boolean('is_klarifikasi')->default(false)->after('catatan');
            }
            if (!Schema::hasColumn('mutasi_keamanan_serah_terima', 'klarifikasi_alasan')) {
                $table->string('klarifikasi_alasan', 255)->nullable()->after('is_klarifikasi');
            }
            if (!Schema::hasColumn('mutasi_keamanan_serah_terima', 'waktu_klarifikasi')) {
                $table->timestamp('waktu_klarifikasi')->nullable()->after('klarifikasi_alasan');
            }
        });

        Schema::table('mutasi_keamanan_izin', function (Blueprint $table) {
            if (!Schema::hasColumn('mutasi_keamanan_izin', 'is_klarifikasi_keluar')) {
                $table->boolean('is_klarifikasi_keluar')->default(false)->after('laporan_kegiatan');
            }
            if (!Schema::hasColumn('mutasi_keamanan_izin', 'is_klarifikasi_diluar')) {
                $table->boolean('is_klarifikasi_diluar')->default(false)->after('is_klarifikasi_keluar');
            }
            if (!Schema::hasColumn('mutasi_keamanan_izin', 'is_klarifikasi_kembali')) {
                $table->boolean('is_klarifikasi_kembali')->default(false)->after('is_klarifikasi_diluar');
            }
            if (!Schema::hasColumn('mutasi_keamanan_izin', 'klarifikasi_alasan')) {
                $table->string('klarifikasi_alasan', 255)->nullable()->after('is_klarifikasi_kembali');
            }
            if (!Schema::hasColumn('mutasi_keamanan_izin', 'waktu_klarifikasi')) {
                $table->timestamp('waktu_klarifikasi')->nullable()->after('klarifikasi_alasan');
            }
        });
    }

    public function down(): void
    {
        Schema::table('mutasi_keamanan_serah_terima', function (Blueprint $table) {
            $cols = array_values(array_filter([
                Schema::hasColumn('mutasi_keamanan_serah_terima', 'is_klarifikasi') ? 'is_klarifikasi' : null,
                Schema::hasColumn('mutasi_keamanan_serah_terima', 'klarifikasi_alasan') ? 'klarifikasi_alasan' : null,
                Schema::hasColumn('mutasi_keamanan_serah_terima', 'waktu_klarifikasi') ? 'waktu_klarifikasi' : null,
            ]));
            if (!empty($cols)) {
                $table->dropColumn($cols);
            }
        });

        Schema::table('mutasi_keamanan_izin', function (Blueprint $table) {
            $cols = array_values(array_filter([
                Schema::hasColumn('mutasi_keamanan_izin', 'is_klarifikasi_keluar') ? 'is_klarifikasi_keluar' : null,
                Schema::hasColumn('mutasi_keamanan_izin', 'is_klarifikasi_diluar') ? 'is_klarifikasi_diluar' : null,
                Schema::hasColumn('mutasi_keamanan_izin', 'is_klarifikasi_kembali') ? 'is_klarifikasi_kembali' : null,
                Schema::hasColumn('mutasi_keamanan_izin', 'klarifikasi_alasan') ? 'klarifikasi_alasan' : null,
                Schema::hasColumn('mutasi_keamanan_izin', 'waktu_klarifikasi') ? 'waktu_klarifikasi' : null,
            ]));
            if (!empty($cols)) {
                $table->dropColumn($cols);
            }
        });
    }
};
