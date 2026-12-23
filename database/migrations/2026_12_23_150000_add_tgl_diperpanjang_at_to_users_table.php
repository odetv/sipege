<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'tgl_diperpanjang_at')) {
            Schema::table('users', function (Blueprint $table) {
                $table->timestamp('tgl_diperpanjang_at')->nullable()->after('tgl_berakhir_langganan');
            });
        }

        // Akun staf yang masih pending setup kata sandi belum memverifikasi emailnya
        if (Schema::hasColumn('users', 'pending_password_setup')) {
            DB::table('users')
                ->where('pending_password_setup', true)
                ->update(['email_verified_at' => null]);
        }

        // Backfill tanggal perpanjangan dari riwayat perpanjangan yang sudah disetujui
        DB::table('users')
            ->whereNull('tgl_diperpanjang_at')
            ->where('status_pembayaran', 'lunas')
            ->where('catatan_pembayaran', 'like', 'Perpanjangan %')
            ->update(['tgl_diperpanjang_at' => DB::raw('updated_at')]);
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'tgl_diperpanjang_at')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('tgl_diperpanjang_at');
            });
        }
    }
};
