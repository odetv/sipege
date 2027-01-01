<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('work_orders') && !Schema::hasColumn('work_orders', 'menus')) {
            Schema::table('work_orders', function (Blueprint $table) {
                $table->json('menus')->nullable()->after('nama_menu');
            });
        }

        if (Schema::hasTable('work_order_items') && !Schema::hasColumn('work_order_items', 'menu_key')) {
            Schema::table('work_order_items', function (Blueprint $table) {
                $table->string('menu_key', 32)->default('menu_1')->after('work_order_id')->index();
            });
        }

        if (Schema::hasTable('work_order_kelompoks') && !Schema::hasColumn('work_order_kelompoks', 'menu_key')) {
            Schema::table('work_order_kelompoks', function (Blueprint $table) {
                $table->string('menu_key', 32)->default('menu_1')->after('kelompok_id')->index();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('work_order_kelompoks') && Schema::hasColumn('work_order_kelompoks', 'menu_key')) {
            Schema::table('work_order_kelompoks', function (Blueprint $table) {
                $table->dropColumn('menu_key');
            });
        }

        if (Schema::hasTable('work_order_items') && Schema::hasColumn('work_order_items', 'menu_key')) {
            Schema::table('work_order_items', function (Blueprint $table) {
                $table->dropColumn('menu_key');
            });
        }

        if (Schema::hasTable('work_orders') && Schema::hasColumn('work_orders', 'menus')) {
            Schema::table('work_orders', function (Blueprint $table) {
                $table->dropColumn('menus');
            });
        }
    }
};
