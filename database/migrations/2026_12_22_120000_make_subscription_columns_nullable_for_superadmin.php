<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('users')) {
            return;
        }

        if (DB::getDriverName() === 'pgsql') {
            foreach (['paket_langganan', 'siklus_langganan', 'nominal_langganan', 'status_pembayaran'] as $col) {
                if (Schema::hasColumn('users', $col)) {
                    DB::statement("ALTER TABLE users ALTER COLUMN {$col} DROP NOT NULL;");
                }
            }
        } else {
            Schema::table('users', function (Blueprint $table) {
                if (Schema::hasColumn('users', 'paket_langganan')) {
                    $table->string('paket_langganan', 50)->nullable()->default('basic')->change();
                }
                if (Schema::hasColumn('users', 'siklus_langganan')) {
                    $table->string('siklus_langganan', 30)->nullable()->default('bulanan')->change();
                }
                if (Schema::hasColumn('users', 'nominal_langganan')) {
                    $table->decimal('nominal_langganan', 15, 2)->nullable()->default(500000)->change();
                }
                if (Schema::hasColumn('users', 'status_pembayaran')) {
                    $table->string('status_pembayaran', 50)->nullable()->change();
                }
            });
        }

        DB::table('users')
            ->where('role', 'superadmin')
            ->update([
                'unit_sppg_id' => null,
                'jabatan' => null,
                'paket_langganan' => null,
                'siklus_langganan' => null,
                'nominal_langganan' => null,
                'status_pembayaran' => null,
                'tgl_pembayaran' => null,
                'tgl_berakhir_langganan' => null,
                'has_used_trial' => false,
                'trial_activated_at' => null,
                'pengajuan_langganan_at' => null,
                'bukti_pembayaran' => null,
                'catatan_pembayaran' => null,
            ]);
    }

    public function down(): void
    {
        // Penyesuaian kolom nullable untuk superadmin bersifat maju; tidak di-rollback.
    }
};
