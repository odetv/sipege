<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'password_setup_token')) {
                $table->string('password_setup_token', 64)->nullable()->after('jabatan');
            }
            if (! Schema::hasColumn('users', 'pending_password_setup')) {
                $table->boolean('pending_password_setup')->default(false)->after('password_setup_token');
            }
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $dropCols = [];
            if (Schema::hasColumn('users', 'pending_password_setup')) {
                $dropCols[] = 'pending_password_setup';
            }
            if (Schema::hasColumn('users', 'password_setup_token')) {
                $dropCols[] = 'password_setup_token';
            }
            if (! empty($dropCols)) {
                $table->dropColumn($dropCols);
            }
        });
    }
};
