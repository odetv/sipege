<?php

use App\Models\UnitSppg;
use App\Models\User;
use App\Services\PaketLanggananService;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        UnitSppg::with('user')
            ->whereNotNull('user_id')
            ->chunkById(100, function ($units) {
                foreach ($units as $unit) {
                    $owner = $unit->user;
                    if (!$owner || $owner->isSuperAdmin()) {
                        continue;
                    }

                    PaketLanggananService::syncChildrenFromParent($owner, $unit);
                }
            });
    }

    public function down(): void
    {
        // Data synchronization migration; no destructive rollback needed.
    }
};
