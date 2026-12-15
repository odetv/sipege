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
        // 1. SoftDeletes & kolom periode aktif pada tabel master utama
        Schema::table('petugas', function (Blueprint $table) {
            if (!Schema::hasColumn('petugas', 'tanggal_mulai_aktif')) {
                $table->date('tanggal_mulai_aktif')->nullable()->after('status');
            }
            if (!Schema::hasColumn('petugas', 'tanggal_nonaktif')) {
                $table->date('tanggal_nonaktif')->nullable()->after('tanggal_mulai_aktif');
            }
            if (!Schema::hasColumn('petugas', 'deleted_at')) {
                $table->softDeletes();
            }
        });

        Schema::table('kelompok_penerima_manfaat', function (Blueprint $table) {
            if (!Schema::hasColumn('kelompok_penerima_manfaat', 'deleted_at')) {
                $table->softDeletes();
            }
        });

        Schema::table('suppliers', function (Blueprint $table) {
            if (!Schema::hasColumn('suppliers', 'is_aktif')) {
                $table->boolean('is_aktif')->default(true)->after('unit_sppg_id');
            }
            if (!Schema::hasColumn('suppliers', 'deleted_at')) {
                $table->softDeletes();
            }
        });

        // 2. Tabel histori efektif per tanggal untuk Petugas SPPG (SCD Type 2)
        if (!Schema::hasTable('petugas_histories')) {
            Schema::create('petugas_histories', function (Blueprint $table) {
                $table->id();
                $table->foreignId('unit_sppg_id')->constrained('unit_sppg')->cascadeOnDelete();
                $table->foreignId('petugas_id')->constrained('petugas')->cascadeOnDelete();

                // Snapshot penuh seluruh atribut petugas pada rentang tanggal efektif
                $table->string('nama');
                $table->string('nik', 20)->nullable();
                $table->string('jenis_kelamin', 5)->nullable();
                $table->string('tempat_lahir', 100)->nullable();
                $table->date('tanggal_lahir')->nullable();
                $table->text('alamat')->nullable();
                $table->string('no_telp', 30)->nullable();
                $table->string('email')->nullable();
                $table->string('jabatan', 150)->nullable();
                $table->integer('urutan')->default(0);
                $table->string('jenis_bank', 50)->nullable();
                $table->string('nomor_rekening', 50)->nullable();
                $table->string('jam_kerja')->nullable();
                $table->bigInteger('gaji_harian_bgn')->default(0);
                $table->bigInteger('bonus_harian_mitra')->default(0);
                $table->bigInteger('iuran_bpjs_tk')->default(0);
                $table->string('status', 30)->default('Aktif');
                $table->text('keterangan')->nullable();
                $table->json('snapshot_full')->nullable();

                // Rentang efektif tanggal (berlaku_sampai = null -> versi aktif saat ini)
                $table->date('berlaku_mulai');
                $table->date('berlaku_sampai')->nullable();
                $table->string('alasan_perubahan', 255)->nullable();
                $table->boolean('is_koreksi')->default(false);
                $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['unit_sppg_id', 'berlaku_mulai', 'berlaku_sampai'], 'idx_pet_hist_unit_range');
                $table->index(['petugas_id', 'berlaku_mulai', 'berlaku_sampai'], 'idx_pet_hist_ent_range');
                $table->index(['unit_sppg_id', 'status'], 'idx_pet_hist_unit_status');
            });
        }

        // 3. Tabel histori efektif per tanggal untuk Kelompok Penerima Manfaat + Rinciannya (SCD Type 2)
        if (!Schema::hasTable('kelompok_penerima_manfaat_histories')) {
            Schema::create('kelompok_penerima_manfaat_histories', function (Blueprint $table) {
                $table->id();
                $table->foreignId('unit_sppg_id')->constrained('unit_sppg')->cascadeOnDelete();
                $table->unsignedBigInteger('kelompok_penerima_manfaat_id');
                $table->foreign('kelompok_penerima_manfaat_id', 'fk_kpm_hist_kpm_id')
                    ->references('id')
                    ->on('kelompok_penerima_manfaat')
                    ->cascadeOnDelete();

                // Snapshot penuh seluruh atribut KPM beserta rincian & alergi
                $table->string('nama_kelompok');
                $table->boolean('is_aktif')->default(true);
                $table->string('kategori');
                $table->string('jenis_kepemilikan')->nullable();
                $table->string('tipe_identitas')->nullable();
                $table->string('kode_identitas')->nullable();
                $table->string('nama_kepala')->nullable();
                $table->string('email_kepala')->nullable();
                $table->string('telepon_kepala')->nullable();
                $table->string('nama_pic')->nullable();
                $table->string('email_pic')->nullable();
                $table->string('telepon_pic')->nullable();
                $table->string('nama_bank', 50)->nullable();
                $table->string('nomor_rekening', 50)->nullable();
                $table->string('nama_pemilik_rekening', 150)->nullable();
                $table->string('provinsi')->nullable();
                $table->string('kabupaten')->nullable();
                $table->string('kecamatan')->nullable();
                $table->string('desa_kelurahan')->nullable();
                $table->string('kode_pos', 20)->nullable();
                $table->text('alamat_lengkap')->nullable();
                $table->decimal('latitude', 10, 7)->nullable();
                $table->decimal('longitude', 10, 7)->nullable();
                $table->unsignedInteger('jumlah_kader')->default(0);
                $table->unsignedInteger('total_laki_laki')->default(0);
                $table->unsignedInteger('total_perempuan')->default(0);
                $table->unsignedInteger('total_porsi_kecil')->default(0);
                $table->unsignedInteger('total_porsi_besar')->default(0);
                $table->unsignedInteger('total_penerima')->default(0);
                $table->unsignedInteger('alergi_porsi_kecil')->default(0);
                $table->unsignedInteger('alergi_porsi_besar')->default(0);
                $table->json('keterangan_alergi')->nullable();
                $table->json('rincian_snapshot')->nullable();
                $table->json('snapshot_full')->nullable();

                // Rentang efektif tanggal
                $table->date('berlaku_mulai');
                $table->date('berlaku_sampai')->nullable();
                $table->string('alasan_perubahan', 255)->nullable();
                $table->boolean('is_koreksi')->default(false);
                $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['unit_sppg_id', 'berlaku_mulai', 'berlaku_sampai'], 'idx_kpm_hist_unit_range');
                $table->index(['kelompok_penerima_manfaat_id', 'berlaku_mulai', 'berlaku_sampai'], 'idx_kpm_hist_ent_range');
                $table->index(['unit_sppg_id', 'is_aktif'], 'idx_kpm_hist_unit_aktif');
            });
        }

        // 4. Tabel histori efektif per tanggal untuk Supplier Rekanan (SCD Type 2)
        if (!Schema::hasTable('supplier_histories')) {
            Schema::create('supplier_histories', function (Blueprint $table) {
                $table->id();
                $table->foreignId('unit_sppg_id')->constrained('unit_sppg')->cascadeOnDelete();
                $table->foreignId('supplier_id')->constrained('suppliers')->cascadeOnDelete();

                // Snapshot penuh seluruh atribut supplier
                $table->boolean('is_aktif')->default(true);
                $table->string('jenis_supplier')->default('UMKM');
                $table->string('nama_usaha');
                $table->string('nama_pemilik')->nullable();
                $table->string('no_telp', 30)->nullable();
                $table->json('komoditas')->nullable();
                $table->string('provinsi', 100)->nullable();
                $table->string('kabupaten', 100)->nullable();
                $table->string('kecamatan', 100)->nullable();
                $table->string('kelurahan', 100)->nullable();
                $table->text('alamat_lengkap')->nullable();
                $table->string('kode_pos', 10)->nullable();
                $table->json('snapshot_full')->nullable();

                // Rentang efektif tanggal
                $table->date('berlaku_mulai');
                $table->date('berlaku_sampai')->nullable();
                $table->string('alasan_perubahan', 255)->nullable();
                $table->boolean('is_koreksi')->default(false);
                $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['unit_sppg_id', 'berlaku_mulai', 'berlaku_sampai'], 'idx_sup_hist_unit_range');
                $table->index(['supplier_id', 'berlaku_mulai', 'berlaku_sampai'], 'idx_sup_hist_ent_range');
                $table->index(['unit_sppg_id', 'is_aktif'], 'idx_sup_hist_unit_aktif');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('supplier_histories');
        Schema::dropIfExists('kelompok_penerima_manfaat_histories');
        Schema::dropIfExists('petugas_histories');

        Schema::table('suppliers', function (Blueprint $table) {
            if (Schema::hasColumn('suppliers', 'deleted_at')) {
                $table->dropSoftDeletes();
            }
            if (Schema::hasColumn('suppliers', 'is_aktif')) {
                $table->dropColumn('is_aktif');
            }
        });

        Schema::table('kelompok_penerima_manfaat', function (Blueprint $table) {
            if (Schema::hasColumn('kelompok_penerima_manfaat', 'deleted_at')) {
                $table->dropSoftDeletes();
            }
        });

        Schema::table('petugas', function (Blueprint $table) {
            if (Schema::hasColumn('petugas', 'deleted_at')) {
                $table->dropSoftDeletes();
            }
            if (Schema::hasColumn('petugas', 'tanggal_nonaktif')) {
                $table->dropColumn('tanggal_nonaktif');
            }
            if (Schema::hasColumn('petugas', 'tanggal_mulai_aktif')) {
                $table->dropColumn('tanggal_mulai_aktif');
            }
        });
    }
};
