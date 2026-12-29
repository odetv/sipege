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
        Schema::create('bnba_penerima_manfaat', function (Blueprint $table) {
            $table->id();
            $table->uuid('uid')->unique();
            $table->foreignId('unit_sppg_id')->constrained('unit_sppg')->onDelete('cascade');
            $table->foreignId('kelompok_penerima_manfaat_id')->constrained('kelompok_penerima_manfaat')->onDelete('cascade');
            $table->string('sub_kategori', 60);
            $table->unsignedInteger('urutan')->default(0);

            // Kolom identitas umum & pendidikan
            $table->string('nik', 32)->nullable();
            $table->string('nisn', 32)->nullable();
            $table->string('nip', 32)->nullable();
            $table->string('nama', 255)->nullable();
            $table->string('kelas', 50)->nullable();
            $table->string('jabatan', 120)->nullable();
            $table->string('tanggal_lahir', 20)->nullable();
            $table->string('jenis_kelamin', 5)->nullable();
            $table->string('agama', 40)->nullable();
            $table->string('alergi', 255)->nullable();
            $table->string('nama_orang_tua', 255)->nullable();

            // Kolom khusus Posyandu (Bumil, Busui, Balita)
            $table->string('hpht', 20)->nullable();
            $table->string('nama_anak', 255)->nullable();
            $table->string('nik_anak', 32)->nullable();
            $table->string('tanggal_lahir_anak', 20)->nullable();
            $table->string('nama_ibu', 255)->nullable();
            $table->string('nik_ibu', 32)->nullable();

            // Audit & realtime sync metadata
            $table->string('updated_by_name', 120)->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['kelompok_penerima_manfaat_id', 'sub_kategori', 'urutan'], 'bnba_kpm_sub_urutan_idx');
            $table->index(['unit_sppg_id', 'updated_at'], 'bnba_unit_updated_idx');
        });

        Schema::create('kpm_bnba_share_links', function (Blueprint $table) {
            $table->id();
            $table->uuid('uid')->unique();
            $table->foreignId('unit_sppg_id')->constrained('unit_sppg')->onDelete('cascade');
            $table->foreignId('kelompok_penerima_manfaat_id')->constrained('kelompok_penerima_manfaat')->onDelete('cascade');
            $table->string('label', 120)->nullable();
            $table->string('token', 64)->unique();
            $table->string('permission', 20)->default('edit'); // view, edit, full
            $table->string('sub_kategori_scope', 60)->nullable(); // null = semua sheet KPM
            $table->boolean('mask_nik')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('last_accessed_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['kelompok_penerima_manfaat_id', 'is_active'], 'kpm_share_active_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('kpm_bnba_share_links');
        Schema::dropIfExists('bnba_penerima_manfaat');
    }
};
