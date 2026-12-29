<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('work_orders') && !Schema::hasColumn('work_orders', 'manual_dokumen')) {
            Schema::table('work_orders', function (Blueprint $table) {
                $table->json('manual_dokumen')->nullable()->after('porsi_tambahan');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('work_orders') && Schema::hasColumn('work_orders', 'manual_dokumen')) {
            Schema::table('work_orders', function (Blueprint $table) {
                $table->dropColumn('manual_dokumen');
            });
        }
    }
};
