<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (!Schema::hasColumn('users', 'has_used_trial')) {
                $table->boolean('has_used_trial')->default(false)->after('siklus_langganan');
            }
            if (!Schema::hasColumn('users', 'trial_activated_at')) {
                $table->timestamp('trial_activated_at')->nullable()->after('has_used_trial');
            }
            if (!Schema::hasColumn('users', 'pengajuan_langganan_at')) {
                $table->timestamp('pengajuan_langganan_at')->nullable()->after('catatan_pembayaran');
            }
        });

        // Backfill akun yang sudah pernah mengaktifkan paket Free Trial 3 Hari
        DB::table('users')
            ->where(function ($q) {
                $q->where('paket_langganan', 'free')
                    ->orWhere('siklus_langganan', '3_hari');
            })
            ->whereNotNull('tgl_pembayaran')
            ->update([
                'has_used_trial' => true,
                'trial_activated_at' => DB::raw('tgl_pembayaran'),
            ]);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $cols = [];
            foreach (['has_used_trial', 'trial_activated_at', 'pengajuan_langganan_at'] as $col) {
                if (Schema::hasColumn('users', $col)) {
                    $cols[] = $col;
                }
            }
            if (!empty($cols)) {
                $table->dropColumn($cols);
            }
        });
    }
};
