<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tambah kolom jenis_usaha (Badan Usaha / Perorangan) pada tabel suppliers dan supplier_histories.
     */
    public function up(): void
    {
        $addColumn = function (Blueprint $table, string $tableName) {
            if (!Schema::hasColumn($tableName, 'jenis_usaha')) {
                $table->string('jenis_usaha', 50)->nullable()->after('jenis_supplier');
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
            if (Schema::hasColumn('suppliers', 'jenis_usaha')) {
                $table->dropColumn('jenis_usaha');
            }
        });

        if (Schema::hasTable('supplier_histories')) {
            Schema::table('supplier_histories', function (Blueprint $table) {
                if (Schema::hasColumn('supplier_histories', 'jenis_usaha')) {
                    $table->dropColumn('jenis_usaha');
                }
            });
        }
    }
};
