<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('unit_sppg', function (Blueprint $table) {
            // Identitas Yayasan
            $table->string('yayasan_nama')->nullable()->after('nama_yayasan');
            $table->string('yayasan_nama_ketua')->nullable()->after('yayasan_nama');
            $table->string('yayasan_npwp', 50)->nullable()->after('yayasan_nama_ketua');
            $table->string('yayasan_nib', 50)->nullable()->after('yayasan_npwp');
            $table->string('yayasan_provinsi', 100)->nullable()->after('yayasan_nib');
            $table->string('yayasan_kabupaten', 100)->nullable()->after('yayasan_provinsi');
            $table->string('yayasan_kecamatan', 100)->nullable()->after('yayasan_kabupaten');
            $table->string('yayasan_desa_kelurahan', 100)->nullable()->after('yayasan_kecamatan');
            $table->text('yayasan_alamat_lengkap')->nullable()->after('yayasan_desa_kelurahan');
            $table->string('yayasan_kode_pos', 10)->nullable()->after('yayasan_alamat_lengkap');
            $table->string('yayasan_no_telp', 30)->nullable()->after('yayasan_kode_pos');
            $table->string('yayasan_email')->nullable()->after('yayasan_no_telp');

            // Identitas Mitra
            $table->string('mitra_jenis_instansi', 100)->nullable()->after('yayasan_email');
            $table->string('mitra_nama_instansi')->nullable()->after('mitra_jenis_instansi');
            $table->string('mitra_nama_pimpinan')->nullable()->after('mitra_nama_instansi');
            $table->string('mitra_nik', 30)->nullable()->after('mitra_nama_pimpinan');
            $table->string('mitra_no_telp', 30)->nullable()->after('mitra_nik');
            $table->string('mitra_email')->nullable()->after('mitra_no_telp');
        });
    }

    public function down(): void
    {
        Schema::table('unit_sppg', function (Blueprint $table) {
            $table->dropColumn([
                'yayasan_nama',
                'yayasan_nama_ketua',
                'yayasan_npwp',
                'yayasan_nib',
                'yayasan_provinsi',
                'yayasan_kabupaten',
                'yayasan_kecamatan',
                'yayasan_desa_kelurahan',
                'yayasan_alamat_lengkap',
                'yayasan_kode_pos',
                'yayasan_no_telp',
                'yayasan_email',
                'mitra_jenis_instansi',
                'mitra_nama_instansi',
                'mitra_nama_pimpinan',
                'mitra_nik',
                'mitra_no_telp',
                'mitra_email',
            ]);
        });
    }
};
