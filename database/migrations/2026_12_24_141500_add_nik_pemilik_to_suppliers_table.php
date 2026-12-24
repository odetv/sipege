<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tambah kolom nik_pemilik pada tabel suppliers dan supplier_histories.
     */
    public function up(): void
    {
        $addColumn = function (Blueprint $table, string $tableName) {
            if (!Schema::hasColumn($tableName, 'nik_pemilik')) {
                $table->string('nik_pemilik', 30)->nullable()->after('nama_pemilik');
            }
        };

        Schema::table('suppliers', function (Blueprint $table) use ($addColumn) {
            $addColumn($table, 'suppliers');
        });

        if (Schema::hasTable('supplier_histories')) {
            Schema::table('supplier_histories', function (Blueprint $table) use ($addColumn) {
                $addColumn($table, 'supplier_histories');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('suppliers', function (Blueprint $table) {
            if (Schema::hasColumn('suppliers', 'nik_pemilik')) {
                $table->dropColumn('nik_pemilik');
            }
        });

        if (Schema::hasTable('supplier_histories')) {
            Schema::table('supplier_histories', function (Blueprint $table) {
                if (Schema::hasColumn('supplier_histories', 'nik_pemilik')) {
                    $table->dropColumn('nik_pemilik');
                }
            });
        }
    }
};
