<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('proposals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_sppg_id')->constrained('unit_sppg')->onDelete('cascade');
            $table->unsignedSmallInteger('tahun')->default(2026);
            $table->string('pihak_penerima')->nullable();
            $table->text('latar_belakang')->nullable();
            $table->json('tujuan')->nullable();
            $table->text('visi')->nullable();
            $table->json('misi')->nullable();
            $table->json('program_kerja')->nullable();
            $table->json('kegiatan')->nullable();
            $table->json('struktur_organisasi')->nullable();
            $table->string('nama_yayasan')->nullable();
            $table->string('nomor_rekening_yayasan')->nullable();
            $table->string('npwp')->nullable();
            $table->string('contact_person')->nullable();
            $table->string('perwakilan_yayasan')->nullable();
            $table->string('kepala_sppg_nama')->nullable();
            $table->string('ketua_yayasan')->nullable();
            $table->string('tempat_ttd')->nullable();
            $table->date('tanggal_ttd')->nullable();
            $table->boolean('is_completed')->default(true);
            $table->timestamps();

            $table->unique(['unit_sppg_id', 'tahun']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('proposals');
    }
};
