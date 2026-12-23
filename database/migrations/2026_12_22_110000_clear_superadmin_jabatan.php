<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('users')) {
            DB::table('users')
                ->where('role', 'superadmin')
                ->where(function ($q) {
                    $q->whereNotNull('unit_sppg_id')->orWhereNotNull('jabatan');
                })
                ->update([
                    'unit_sppg_id' => null,
                    'jabatan' => null,
                ]);
        }
    }

    public function down(): void
    {
        // Pembersihan jabatan & unit pada superadmin bersifat maju; tidak di-rollback.
    }
};
