<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('unit_sppg', 'uuid')) {
            Schema::table('unit_sppg', function (Blueprint $table) {
                $table->uuid('uuid')->nullable()->after('id');
            });
        }

        foreach (DB::table('unit_sppg')->whereNull('uuid')->get(['id']) as $unit) {
            DB::table('unit_sppg')->where('id', $unit->id)->update([
                'uuid' => (string) Str::uuid(),
            ]);
        }

        Schema::table('unit_sppg', function (Blueprint $table) {
            $table->uuid('uuid')->nullable(false)->unique()->change();
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('unit_sppg', 'uuid')) {
            Schema::table('unit_sppg', function (Blueprint $table) {
                $table->dropUnique(['uuid']);
                $table->dropColumn('uuid');
            });
        }
    }
};
