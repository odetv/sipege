<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (!Schema::hasColumn('users', 'onboarding_draft')) {
                $table->json('onboarding_draft')->nullable()->after('status_onboarding');
            }
            if (!Schema::hasColumn('users', 'onboarding_step')) {
                $table->unsignedTinyInteger('onboarding_step')->nullable()->after('onboarding_draft');
            }
            if (!Schema::hasColumn('users', 'onboarding_progress')) {
                $table->unsignedTinyInteger('onboarding_progress')->default(0)->after('onboarding_step');
            }
            if (!Schema::hasColumn('users', 'onboarding_draft_saved_at')) {
                $table->timestamp('onboarding_draft_saved_at')->nullable()->after('onboarding_progress');
            }
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $columns = ['onboarding_draft', 'onboarding_step', 'onboarding_progress', 'onboarding_draft_saved_at'];
            foreach ($columns as $col) {
                if (Schema::hasColumn('users', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
