<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('unit_sppg', function (Blueprint $table) {
            if (!Schema::hasColumn('unit_sppg', 'email')) {
                $table->string('email')->nullable()->after('nama');
            }
            if (!Schema::hasColumn('unit_sppg', 'nama_yayasan')) {
                $table->string('nama_yayasan')->nullable()->after('email');
            }
        });

        // Backfill email & nama_yayasan secara aman dan bersihkan kop bawaan Unit 1 pada unit lain
        $hasKopTable = Schema::hasTable('setting_kop_dokumens');
        $units = DB::table('unit_sppg')->orderBy('id')->get();
        foreach ($units as $unit) {
            $kop = $hasKopTable
                ? DB::table('setting_kop_dokumens')
                    ->where('unit_sppg_id', $unit->id)
                    ->where('is_aktif', true)
                    ->first()
                : null;

            $ownerEmail = $unit->user_id
                ? DB::table('users')->where('id', $unit->user_id)->value('email')
                : null;

            if ((int) $unit->id === 1) {
                $emailVal = $unit->email ?: ($kop?->email ?: null);
                $yayasanVal = $unit->nama_yayasan ?: ($kop?->nama_instansi_2 ?: null);
                DB::table('unit_sppg')->where('id', $unit->id)->update([
                    'email' => $emailVal,
                    'nama_yayasan' => $yayasanVal,
                ]);
                continue;
            }

            // Untuk unit lain (bukan Unit 1), jangan biarkan identitas kop Unit 1 atau email akun pribadi terbawa
            $isLeakedKop = $kop && (
                $kop->nama_instansi_2 === 'YAYASAN PESANTREN MIFTAHUL ULUM'
                || $kop->email === 'sppgsukasadategallinggah@gmail.com'
            );

            $rawKopEmail = $isLeakedKop ? null : ($kop?->email ?: null);
            $cleanEmail = $unit->email ?: ($rawKopEmail && $rawKopEmail !== $ownerEmail ? $rawKopEmail : null);
            if ($cleanEmail === $ownerEmail) {
                $cleanEmail = null;
            }
            $cleanYayasan = $unit->nama_yayasan ?: ($isLeakedKop ? '' : ($kop?->nama_instansi_2 ?: ''));

            DB::table('unit_sppg')->where('id', $unit->id)->update([
                'email' => $cleanEmail,
                'nama_yayasan' => $cleanYayasan ?: null,
            ]);

            if ($isLeakedKop && $hasKopTable) {
                DB::table('setting_kop_dokumens')->where('id', $kop->id)->update([
                    'nama_instansi_1' => strtoupper(trim((string) ($unit->nama ?: 'UNIT SPPG'))),
                    'nama_instansi_2' => $cleanYayasan,
                    'nama_unit' => $unit->nama ?: '',
                    'kode_unit' => $unit->kode_sppg ?: '',
                    'id_sppg' => $unit->id_sppg ?: '',
                    'alamat_lengkap' => $unit->alamat_lengkap ?: '',
                    'desa_kelurahan' => $unit->desa_kelurahan ?: '',
                    'kecamatan' => $unit->kecamatan ?: '',
                    'kabupaten' => $unit->kabupaten ?: '',
                    'provinsi' => $unit->provinsi ?: '',
                    'kode_pos' => $unit->kode_pos ?: '',
                    'email' => $cleanEmail,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('unit_sppg', function (Blueprint $table) {
            if (Schema::hasColumn('unit_sppg', 'nama_yayasan')) {
                $table->dropColumn('nama_yayasan');
            }
            if (Schema::hasColumn('unit_sppg', 'email')) {
                $table->dropColumn('email');
            }
        });
    }
};
