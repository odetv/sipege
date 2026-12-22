<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (!Schema::hasColumn('users', 'is_active')) {
                $table->boolean('is_active')->default(true)->after('role');
            }
            if (!Schema::hasColumn('users', 'alasan_nonaktif')) {
                $table->text('alasan_nonaktif')->nullable()->after('is_active');
            }
            if (!Schema::hasColumn('users', 'dinonaktifkan_pada')) {
                $table->timestamp('dinonaktifkan_pada')->nullable()->after('alasan_nonaktif');
            }
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (Schema::hasColumn('users', 'dinonaktifkan_pada')) {
                $table->dropColumn('dinonaktifkan_pada');
            }
            if (Schema::hasColumn('users', 'alasan_nonaktif')) {
                $table->dropColumn('alasan_nonaktif');
            }
            if (Schema::hasColumn('users', 'is_active')) {
                $table->dropColumn('is_active');
            }
        });
    }
};
