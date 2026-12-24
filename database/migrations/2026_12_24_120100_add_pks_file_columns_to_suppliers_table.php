<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('suppliers', function (Blueprint $table) {
            $table->string('pks_file_uuid', 36)->nullable()->after('npwp_file_uuid')->index();
            $table->timestamp('pks_uploaded_at')->nullable()->after('pks_file_uuid');
        });
    }

    public function down(): void
    {
        Schema::table('suppliers', function (Blueprint $table) {
            $table->dropColumn(['pks_file_uuid', 'pks_uploaded_at']);
        });
    }
};
