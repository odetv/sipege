<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tambah kolom UUID berkas PDF NIB dan NPWP pada tabel suppliers dan supplier_histories.
     */
    public function up(): void
    {
        $addColumns = function (Blueprint $table, string $tableName) {
            if (!Schema::hasColumn($tableName, 'nib_file_uuid')) {
                $table->string('nib_file_uuid', 64)->nullable()->after('nib');
            }
            if (!Schema::hasColumn($tableName, 'npwp_file_uuid')) {
                $table->string('npwp_file_uuid', 64)->nullable()->after('npwp');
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
        $cols = ['nib_file_uuid', 'npwp_file_uuid'];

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
