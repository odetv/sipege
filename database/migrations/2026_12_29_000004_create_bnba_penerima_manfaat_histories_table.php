<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bnba_penerima_manfaat_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_sppg_id')->constrained('unit_sppg')->onDelete('cascade');
            $table->foreignId('kelompok_penerima_manfaat_id')->constrained('kelompok_penerima_manfaat')->onDelete('cascade');
            $table->date('berlaku_mulai');
            $table->string('alasan', 255)->nullable();
            $table->unsignedInteger('total_bnba')->default(0);
            $table->json('snapshot_rows');
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['kelompok_penerima_manfaat_id', 'berlaku_mulai'], 'bnba_hist_kpm_date_idx');
            $table->index(['unit_sppg_id', 'berlaku_mulai'], 'bnba_hist_unit_date_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bnba_penerima_manfaat_histories');
    }
};
