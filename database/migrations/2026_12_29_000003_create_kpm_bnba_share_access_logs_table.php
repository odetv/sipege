<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kpm_bnba_share_access_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('share_link_id')->constrained('kpm_bnba_share_links')->onDelete('cascade');
            $table->string('visitor_name', 120)->nullable();
            $table->string('action', 30)->default('open'); // open, edit, delete
            $table->string('detail', 255)->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamp('accessed_at');

            $table->index(['share_link_id', 'accessed_at'], 'bnba_share_log_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kpm_bnba_share_access_logs');
    }
};
