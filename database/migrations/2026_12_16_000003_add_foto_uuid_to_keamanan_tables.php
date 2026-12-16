<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('mutasi_keamanan_detail') && !Schema::hasColumn('mutasi_keamanan_detail', 'foto_uuid')) {
            Schema::table('mutasi_keamanan_detail', function (Blueprint $table) {
                $table->string('foto_uuid', 64)->nullable()->after('lokasi_nama');
            });
        }

        if (Schema::hasTable('mutasi_keamanan_izin')) {
            Schema::table('mutasi_keamanan_izin', function (Blueprint $table) {
                if (!Schema::hasColumn('mutasi_keamanan_izin', 'foto_keluar_uuid')) {
                    $table->string('foto_keluar_uuid', 64)->nullable()->after('lng_tujuan');
                }
                if (!Schema::hasColumn('mutasi_keamanan_izin', 'foto_diluar_uuid')) {
                    $table->string('foto_diluar_uuid', 64)->nullable()->after('foto_keluar_uuid');
                }
                if (!Schema::hasColumn('mutasi_keamanan_izin', 'foto_kembali_uuid')) {
                    $table->string('foto_kembali_uuid', 64)->nullable()->after('lng_kembali');
                }
            });
        }

        if (Schema::hasTable('mutasi_keamanan_serah_terima') && !Schema::hasColumn('mutasi_keamanan_serah_terima', 'foto_uuid')) {
            Schema::table('mutasi_keamanan_serah_terima', function (Blueprint $table) {
                $table->string('foto_uuid', 64)->nullable()->after('lokasi_nama');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('mutasi_keamanan_detail') && Schema::hasColumn('mutasi_keamanan_detail', 'foto_uuid')) {
            Schema::table('mutasi_keamanan_detail', function (Blueprint $table) {
                $table->dropColumn('foto_uuid');
            });
        }

        if (Schema::hasTable('mutasi_keamanan_izin')) {
            Schema::table('mutasi_keamanan_izin', function (Blueprint $table) {
                $cols = [];
                foreach (['foto_keluar_uuid', 'foto_diluar_uuid', 'foto_kembali_uuid'] as $c) {
                    if (Schema::hasColumn('mutasi_keamanan_izin', $c)) {
                        $cols[] = $c;
                    }
                }
                if (!empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }

        if (Schema::hasTable('mutasi_keamanan_serah_terima') && Schema::hasColumn('mutasi_keamanan_serah_terima', 'foto_uuid')) {
            Schema::table('mutasi_keamanan_serah_terima', function (Blueprint $table) {
                $table->dropColumn('foto_uuid');
            });
        }
    }
};
