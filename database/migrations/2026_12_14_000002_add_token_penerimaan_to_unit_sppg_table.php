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
        Schema::table('unit_sppg', function (Blueprint $table) {
            if (!Schema::hasColumn('unit_sppg', 'token_penerimaan')) {
                $table->string('token_penerimaan', 64)->nullable()->unique()->after('old_tokens_monitoring');
            }
            if (!Schema::hasColumn('unit_sppg', 'old_tokens_penerimaan')) {
                $table->json('old_tokens_penerimaan')->nullable()->after('token_penerimaan');
            }
        });

        DB::table('unit_sppg')
            ->whereNull('token_penerimaan')
            ->orderBy('id')
            ->each(function ($unit) {
                DB::table('unit_sppg')
                    ->where('id', $unit->id)
                    ->update(['token_penerimaan' => Str::random(24)]);
            });
    }

    public function down(): void
    {
        Schema::table('unit_sppg', function (Blueprint $table) {
            if (Schema::hasColumn('unit_sppg', 'old_tokens_penerimaan')) {
                $table->dropColumn('old_tokens_penerimaan');
            }
            if (Schema::hasColumn('unit_sppg', 'token_penerimaan')) {
                $table->dropColumn('token_penerimaan');
            }
        });
    }
};
