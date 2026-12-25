<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('kelompok_penerima_manfaat', function (Blueprint $table) {
            if (!Schema::hasColumn('kelompok_penerima_manfaat', 'pks_file_uuid')) {
                $table->string('pks_file_uuid', 36)->nullable()->index();
            }
            if (!Schema::hasColumn('kelompok_penerima_manfaat', 'pks_uploaded_at')) {
                $table->timestamp('pks_uploaded_at')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('kelompok_penerima_manfaat', function (Blueprint $table) {
            $dropCols = [];
            if (Schema::hasColumn('kelompok_penerima_manfaat', 'pks_file_uuid')) {
                $dropCols[] = 'pks_file_uuid';
            }
            if (Schema::hasColumn('kelompok_penerima_manfaat', 'pks_uploaded_at')) {
                $dropCols[] = 'pks_uploaded_at';
            }
            if (!empty($dropCols)) {
                $table->dropColumn($dropCols);
            }
        });
    }
};
