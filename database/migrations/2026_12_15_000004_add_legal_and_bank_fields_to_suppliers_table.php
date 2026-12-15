<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tambah kolom legalitas (NIB, Nama Sesuai NIB, NPWP) dan data rekening
     * pada tabel suppliers dan supplier_histories.
     */
    public function up(): void
    {
        $addColumns = function (Blueprint $table, string $tableName) {
            if (!Schema::hasColumn($tableName, 'nib')) {
                $table->string('nib', 50)->nullable()->after('no_telp');
            }
            if (!Schema::hasColumn($tableName, 'nama_sesuai_nib')) {
                $table->string('nama_sesuai_nib', 255)->nullable()->after('nib');
            }
            if (!Schema::hasColumn($tableName, 'npwp')) {
                $table->string('npwp', 50)->nullable()->after('nama_sesuai_nib');
            }
            if (!Schema::hasColumn($tableName, 'nama_bank')) {
                $table->string('nama_bank', 100)->nullable()->after('npwp');
            }
            if (!Schema::hasColumn($tableName, 'nomor_rekening')) {
                $table->string('nomor_rekening', 50)->nullable()->after('nama_bank');
            }
            if (!Schema::hasColumn($tableName, 'nama_pemilik_rekening')) {
                $table->string('nama_pemilik_rekening', 255)->nullable()->after('nomor_rekening');
            }
        };

        Schema::table('suppliers', function (Blueprint $table) use ($addColumns) {
            $addColumns($table, 'suppliers');
        });

        if (Schema::hasTable('supplier_histories')) {
            Schema::table('supplier_histories', function (Blueprint $table) use ($addColumns) {
                $addColumns($table, 'supplier_histories');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $cols = [
            'nib',
            'nama_sesuai_nib',
            'npwp',
            'nama_bank',
            'nomor_rekening',
            'nama_pemilik_rekening',
        ];

        Schema::table('suppliers', function (Blueprint $table) use ($cols) {
            $drop = array_values(array_filter($cols, fn ($c) => Schema::hasColumn('suppliers', $c)));
            if (!empty($drop)) {
                $table->dropColumn($drop);
            }
        });

        if (Schema::hasTable('supplier_histories')) {
            Schema::table('supplier_histories', function (Blueprint $table) use ($cols) {
                $drop = array_values(array_filter($cols, fn ($c) => Schema::hasColumn('supplier_histories', $c)));
                if (!empty($drop)) {
                    $table->dropColumn($drop);
                }
            });
        }
    }
};
