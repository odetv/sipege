<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('surat_klasifikasis', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_sppg_id')->constrained('unit_sppg')->cascadeOnDelete();
            $table->string('kode', 20);
            $table->string('nama', 100);
            $table->string('format_nomor', 160)->default('{NO}/SPPG-{KODE_UNIT}/{KLASIFIKASI}/{BULAN_ROMAWI}/{TAHUN}');
            $table->boolean('is_default')->default(false);
            $table->boolean('is_aktif')->default(true);
            $table->integer('urutan')->default(0);
            $table->timestamps();

            $table->unique(['unit_sppg_id', 'kode']);
        });

        Schema::create('surats', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('unit_sppg_id')->constrained('unit_sppg')->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('jenis_surat', 20); // 'masuk' | 'keluar'
            $table->string('kategori_kode', 20)->default('UM');
            $table->string('kategori_nama', 100)->default('Umum');
            $table->string('nomor_surat', 150);
            $table->unsignedInteger('nomor_urut')->nullable();
            $table->smallInteger('tahun_surat');
            $table->date('tanggal_surat');
            $table->date('tanggal_diterima_dikirim')->nullable();
            $table->string('asal_atau_tujuan', 255);
            $table->string('perihal', 255);
            $table->string('lampiran', 120)->nullable();
            $table->text('ringkasan_isi')->nullable();
            $table->string('sifat_surat', 30)->default('biasa'); // biasa | penting | segera | rahasia
            $table->string('mode_pembuatan', 20)->default('upload'); // generator | upload
            $table->string('template_kode', 40)->nullable();
            $table->json('konten_generator')->nullable();
            $table->string('status', 40)->default('diterima'); // draft | diterima | perlu_tindak_lanjut | diproses | terkirim | selesai | diarsipkan
            $table->boolean('perlu_tindak_lanjut')->default(false);
            $table->date('batas_tindak_lanjut')->nullable();
            $table->text('catatan_tindak_lanjut')->nullable();
            $table->timestamp('diselesaikan_pada')->nullable();
            $table->string('file_uuid', 64)->nullable();
            $table->string('file_nama_asli', 255)->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['unit_sppg_id', 'jenis_surat', 'tanggal_surat'], 'surats_unit_jenis_tgl_idx');
            $table->index(['unit_sppg_id', 'status'], 'surats_unit_status_idx');
            $table->index(['unit_sppg_id', 'batas_tindak_lanjut'], 'surats_unit_deadline_idx');
        });

        Schema::create('surat_disposisis', function (Blueprint $table) {
            $table->id();
            $table->foreignId('surat_id')->constrained('surats')->cascadeOnDelete();
            $table->foreignId('unit_sppg_id')->constrained('unit_sppg')->cascadeOnDelete();
            $table->foreignId('dari_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('dari_nama', 150)->nullable();
            $table->foreignId('ke_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('ke_petugas_id')->nullable()->constrained('petugas')->nullOnDelete();
            $table->string('ke_nama', 150);
            $table->text('instruksi');
            $table->date('batas_waktu')->nullable();
            $table->string('status_disposisi', 30)->default('menunggu'); // menunggu | dibaca | dikerjakan | selesai
            $table->text('catatan_hasil')->nullable();
            $table->timestamp('diselesaikan_pada')->nullable();
            $table->timestamps();

            $table->index(['unit_sppg_id', 'status_disposisi'], 'surat_disposisis_unit_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('surat_disposisis');
        Schema::dropIfExists('surats');
        Schema::dropIfExists('surat_klasifikasis');
    }
};
