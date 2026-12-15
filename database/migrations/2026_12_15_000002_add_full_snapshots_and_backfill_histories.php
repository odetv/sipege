<?php

use Carbon\Carbon;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // 1. Tambahkan kolom snapshot lengkap pada seluruh tabel transaksi agar arsip mandiri & tahan perubahan master
        Schema::table('distribusi_penerima_manfaat', function (Blueprint $table) {
            if (!Schema::hasColumn('distribusi_penerima_manfaat', 'nama_kelompok')) {
                $table->string('nama_kelompok')->nullable()->after('unit_sppg_id');
            }
            if (!Schema::hasColumn('distribusi_penerima_manfaat', 'kategori')) {
                $table->string('kategori', 100)->nullable()->after('nama_kelompok');
            }
            if (!Schema::hasColumn('distribusi_penerima_manfaat', 'jumlah_kader')) {
                $table->unsignedInteger('jumlah_kader')->default(0)->after('total_porsi');
            }
            if (!Schema::hasColumn('distribusi_penerima_manfaat', 'snapshot_kelompok')) {
                $table->json('snapshot_kelompok')->nullable()->after('keterangan');
            }
        });

        Schema::table('work_orders', function (Blueprint $table) {
            if (!Schema::hasColumn('work_orders', 'snapshot_pejabat')) {
                $table->json('snapshot_pejabat')->nullable()->after('porsi_tambahan');
            }
        });

        Schema::table('work_order_kelompoks', function (Blueprint $table) {
            if (!Schema::hasColumn('work_order_kelompoks', 'snapshot_kelompok')) {
                $table->json('snapshot_kelompok')->nullable()->after('detail_alergi');
            }
        });

        Schema::table('purchase_orders', function (Blueprint $table) {
            if (!Schema::hasColumn('purchase_orders', 'snapshot_supplier')) {
                $table->json('snapshot_supplier')->nullable()->after('vendor');
            }
            if (!Schema::hasColumn('purchase_orders', 'snapshot_pejabat')) {
                $table->json('snapshot_pejabat')->nullable()->after('snapshot_supplier');
            }
        });

        Schema::table('purchase_order_items', function (Blueprint $table) {
            if (!Schema::hasColumn('purchase_order_items', 'supplier_nama')) {
                $table->string('supplier_nama')->nullable()->after('supplier_id');
            }
            if (!Schema::hasColumn('purchase_order_items', 'snapshot_supplier')) {
                $table->json('snapshot_supplier')->nullable()->after('supplier_nama');
            }
        });

        Schema::table('transaksi_keuangans', function (Blueprint $table) {
            if (!Schema::hasColumn('transaksi_keuangans', 'snapshot_supplier')) {
                $table->json('snapshot_supplier')->nullable()->after('vendor');
            }
        });

        Schema::table('penerimaans', function (Blueprint $table) {
            if (!Schema::hasColumn('penerimaans', 'snapshot_supplier')) {
                $table->json('snapshot_supplier')->nullable()->after('supplier_nama');
            }
            if (!Schema::hasColumn('penerimaans', 'snapshot_petugas')) {
                $table->json('snapshot_petugas')->nullable()->after('penerima_nama');
            }
        });

        Schema::table('rab_anggarans', function (Blueprint $table) {
            if (!Schema::hasColumn('rab_anggarans', 'snapshot_master')) {
                $table->json('snapshot_master')->nullable()->after('npwp');
            }
        });

        foreach (['mutasi_keamanan', 'mutasi_keamanan_detail', 'mutasi_keamanan_izin', 'mutasi_keamanan_serah_terima'] as $tbl) {
            if (Schema::hasTable($tbl)) {
                Schema::table($tbl, function (Blueprint $table) use ($tbl) {
                    if (!Schema::hasColumn($tbl, 'snapshot_petugas')) {
                        $table->json('snapshot_petugas')->nullable();
                    }
                });
            }
        }

        // 2. Hitung tanggal baseline paling awal per unit agar histori awal mencakup seluruh transaksi terdahulu
        $unitMinDates = [];
        $candidateTables = [
            ['absensi_petugas', 'tanggal'],
            ['work_orders', 'tanggal_distribusi'],
            ['purchase_orders', 'tanggal'],
            ['transaksi_keuangans', 'tanggal'],
            ['distribusi_penerima_manfaat', 'tanggal'],
            ['penerimaans', 'tanggal_terima'],
        ];

        foreach ($candidateTables as [$tbl, $col]) {
            if (Schema::hasTable($tbl) && Schema::hasColumn($tbl, 'unit_sppg_id') && Schema::hasColumn($tbl, $col)) {
                $rows = DB::table($tbl)
                    ->select('unit_sppg_id', DB::raw("MIN({$col}) as min_date"))
                    ->whereNotNull('unit_sppg_id')
                    ->whereNotNull($col)
                    ->groupBy('unit_sppg_id')
                    ->get();
                foreach ($rows as $row) {
                    $dStr = substr((string) $row->min_date, 0, 10);
                    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $dStr)) {
                        $uId = (int) $row->unit_sppg_id;
                        if (!isset($unitMinDates[$uId]) || $dStr < $unitMinDates[$uId]) {
                            $unitMinDates[$uId] = $dStr;
                        }
                    }
                }
            }
        }

        $now = now();

        // 3. Backfill histori awal Petugas
        $petugasMap = [];
        $petugasRows = DB::table('petugas')->get();
        foreach ($petugasRows as $p) {
            $petugasMap[(int) $p->id] = $p;
            $uId = (int) $p->unit_sppg_id;
            $createdDate = $p->created_at ? substr((string) $p->created_at, 0, 10) : Carbon::today()->format('Y-m-d');
            $baseline = $unitMinDates[$uId] ?? $createdDate;
            if ($createdDate < $baseline) {
                $baseline = $createdDate;
            }
            $effectiveStart = $p->tanggal_mulai_aktif ?: $baseline;

            if (!$p->tanggal_mulai_aktif) {
                DB::table('petugas')->where('id', $p->id)->update(['tanggal_mulai_aktif' => $effectiveStart]);
            }

            $fullSnap = [
                'id' => (int) $p->id,
                'unit_sppg_id' => $uId,
                'nama' => $p->nama,
                'nik' => $p->nik,
                'jenis_kelamin' => $p->jenis_kelamin,
                'tempat_lahir' => $p->tempat_lahir,
                'tanggal_lahir' => $p->tanggal_lahir ? substr((string) $p->tanggal_lahir, 0, 10) : null,
                'alamat' => $p->alamat,
                'no_telp' => $p->no_telp,
                'email' => $p->email,
                'jabatan' => $p->jabatan,
                'urutan' => (int) ($p->urutan ?? 0),
                'jenis_bank' => $p->jenis_bank,
                'nomor_rekening' => $p->nomor_rekening,
                'jam_kerja' => $p->jam_kerja,
                'gaji_harian_bgn' => (int) ($p->gaji_harian_bgn ?? 0),
                'bonus_harian_mitra' => (int) ($p->bonus_harian_mitra ?? 0),
                'iuran_bpjs_tk' => (int) ($p->iuran_bpjs_tk ?? 0),
                'status' => $p->status ?? 'Aktif',
                'keterangan' => $p->keterangan,
            ];

            $exists = DB::table('petugas_histories')->where('petugas_id', $p->id)->exists();
            if (!$exists) {
                DB::table('petugas_histories')->insert([
                    'unit_sppg_id' => $uId,
                    'petugas_id' => $p->id,
                    'nama' => $p->nama,
                    'nik' => $p->nik,
                    'jenis_kelamin' => $p->jenis_kelamin,
                    'tempat_lahir' => $p->tempat_lahir,
                    'tanggal_lahir' => $p->tanggal_lahir,
                    'alamat' => $p->alamat,
                    'no_telp' => $p->no_telp,
                    'email' => $p->email,
                    'jabatan' => $p->jabatan,
                    'urutan' => (int) ($p->urutan ?? 0),
                    'jenis_bank' => $p->jenis_bank,
                    'nomor_rekening' => $p->nomor_rekening,
                    'jam_kerja' => $p->jam_kerja,
                    'gaji_harian_bgn' => (int) ($p->gaji_harian_bgn ?? 0),
                    'bonus_harian_mitra' => (int) ($p->bonus_harian_mitra ?? 0),
                    'iuran_bpjs_tk' => (int) ($p->iuran_bpjs_tk ?? 0),
                    'status' => $p->status ?? 'Aktif',
                    'keterangan' => $p->keterangan,
                    'snapshot_full' => json_encode($fullSnap),
                    'berlaku_mulai' => $effectiveStart,
                    'berlaku_sampai' => null,
                    'alasan_perubahan' => 'Inisialisasi riwayat master awal',
                    'is_koreksi' => false,
                    'changed_by' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        // 4. Backfill histori awal Kelompok Penerima Manfaat + rincian
        $kpmMap = [];
        $rincianGrouped = DB::table('rincian_penerima_manfaat')->orderBy('id')->get()->groupBy('kelompok_penerima_manfaat_id');
        $kpmRows = DB::table('kelompok_penerima_manfaat')->get();

        foreach ($kpmRows as $k) {
            $uId = (int) $k->unit_sppg_id;
            $createdDate = $k->created_at ? substr((string) $k->created_at, 0, 10) : Carbon::today()->format('Y-m-d');
            $baseline = $unitMinDates[$uId] ?? $createdDate;
            if ($createdDate < $baseline) {
                $baseline = $createdDate;
            }

            $rincianArr = ($rincianGrouped[$k->id] ?? collect())->map(function ($r) {
                return [
                    'id' => (int) $r->id,
                    'sub_kategori' => $r->sub_kategori,
                    'jenis_porsi' => $r->jenis_porsi ?? null,
                    'waktu_batas_makan' => $r->waktu_batas_makan ?? '11:00',
                    'jumlah_laki_laki' => (int) ($r->jumlah_laki_laki ?? 0),
                    'jumlah_perempuan' => (int) ($r->jumlah_perempuan ?? 0),
                    'total' => (int) ($r->total ?? 0),
                ];
            })->values()->all();

            $ketAlergi = is_string($k->keterangan_alergi) ? (json_decode($k->keterangan_alergi, true) ?: []) : ($k->keterangan_alergi ?: []);

            $fullSnap = [
                'id' => (int) $k->id,
                'uid' => $k->uid ?? null,
                'unit_sppg_id' => $uId,
                'nama_kelompok' => $k->nama_kelompok,
                'is_aktif' => (bool) $k->is_aktif,
                'kategori' => $k->kategori,
                'jenis_kepemilikan' => $k->jenis_kepemilikan,
                'tipe_identitas' => $k->tipe_identitas,
                'kode_identitas' => $k->kode_identitas,
                'nama_kepala' => $k->nama_kepala,
                'email_kepala' => $k->email_kepala,
                'telepon_kepala' => $k->telepon_kepala,
                'nama_pic' => $k->nama_pic,
                'email_pic' => $k->email_pic,
                'telepon_pic' => $k->telepon_pic,
                'nama_bank' => $k->nama_bank ?? null,
                'nomor_rekening' => $k->nomor_rekening ?? null,
                'nama_pemilik_rekening' => $k->nama_pemilik_rekening ?? null,
                'provinsi' => $k->provinsi,
                'kabupaten' => $k->kabupaten,
                'kecamatan' => $k->kecamatan,
                'desa_kelurahan' => $k->desa_kelurahan,
                'kode_pos' => $k->kode_pos,
                'alamat_lengkap' => $k->alamat_lengkap,
                'latitude' => $k->latitude !== null ? (float) $k->latitude : null,
                'longitude' => $k->longitude !== null ? (float) $k->longitude : null,
                'jumlah_kader' => (int) ($k->jumlah_kader ?? 0),
                'total_laki_laki' => (int) ($k->total_laki_laki ?? 0),
                'total_perempuan' => (int) ($k->total_perempuan ?? 0),
                'total_porsi_kecil' => (int) ($k->total_porsi_kecil ?? 0),
                'total_porsi_besar' => (int) ($k->total_porsi_besar ?? 0),
                'total_penerima' => (int) ($k->total_penerima ?? 0),
                'alergi_porsi_kecil' => (int) ($k->alergi_porsi_kecil ?? 0),
                'alergi_porsi_besar' => (int) ($k->alergi_porsi_besar ?? 0),
                'keterangan_alergi' => $ketAlergi,
                'rincian' => $rincianArr,
            ];
            $kpmMap[(int) $k->id] = $fullSnap;

            $exists = DB::table('kelompok_penerima_manfaat_histories')
                ->where('kelompok_penerima_manfaat_id', $k->id)
                ->exists();
            if (!$exists) {
                DB::table('kelompok_penerima_manfaat_histories')->insert([
                    'unit_sppg_id' => $uId,
                    'kelompok_penerima_manfaat_id' => $k->id,
                    'nama_kelompok' => $k->nama_kelompok,
                    'is_aktif' => (bool) $k->is_aktif,
                    'kategori' => $k->kategori,
                    'jenis_kepemilikan' => $k->jenis_kepemilikan,
                    'tipe_identitas' => $k->tipe_identitas,
                    'kode_identitas' => $k->kode_identitas,
                    'nama_kepala' => $k->nama_kepala,
                    'email_kepala' => $k->email_kepala,
                    'telepon_kepala' => $k->telepon_kepala,
                    'nama_pic' => $k->nama_pic,
                    'email_pic' => $k->email_pic,
                    'telepon_pic' => $k->telepon_pic,
                    'nama_bank' => $k->nama_bank ?? null,
                    'nomor_rekening' => $k->nomor_rekening ?? null,
                    'nama_pemilik_rekening' => $k->nama_pemilik_rekening ?? null,
                    'provinsi' => $k->provinsi,
                    'kabupaten' => $k->kabupaten,
                    'kecamatan' => $k->kecamatan,
                    'desa_kelurahan' => $k->desa_kelurahan,
                    'kode_pos' => $k->kode_pos,
                    'alamat_lengkap' => $k->alamat_lengkap,
                    'latitude' => $k->latitude,
                    'longitude' => $k->longitude,
                    'jumlah_kader' => (int) ($k->jumlah_kader ?? 0),
                    'total_laki_laki' => (int) ($k->total_laki_laki ?? 0),
                    'total_perempuan' => (int) ($k->total_perempuan ?? 0),
                    'total_porsi_kecil' => (int) ($k->total_porsi_kecil ?? 0),
                    'total_porsi_besar' => (int) ($k->total_porsi_besar ?? 0),
                    'total_penerima' => (int) ($k->total_penerima ?? 0),
                    'alergi_porsi_kecil' => (int) ($k->alergi_porsi_kecil ?? 0),
                    'alergi_porsi_besar' => (int) ($k->alergi_porsi_besar ?? 0),
                    'keterangan_alergi' => json_encode($ketAlergi),
                    'rincian_snapshot' => json_encode($rincianArr),
                    'snapshot_full' => json_encode($fullSnap),
                    'berlaku_mulai' => $baseline,
                    'berlaku_sampai' => null,
                    'alasan_perubahan' => 'Inisialisasi riwayat master awal',
                    'is_koreksi' => false,
                    'changed_by' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        // 5. Backfill histori awal Supplier
        $supplierMap = [];
        $supplierRows = DB::table('suppliers')->get();
        foreach ($supplierRows as $s) {
            $uId = (int) $s->unit_sppg_id;
            $createdDate = $s->created_at ? substr((string) $s->created_at, 0, 10) : Carbon::today()->format('Y-m-d');
            $baseline = $unitMinDates[$uId] ?? $createdDate;
            if ($createdDate < $baseline) {
                $baseline = $createdDate;
            }

            $komoditasArr = is_string($s->komoditas) ? (json_decode($s->komoditas, true) ?: []) : ($s->komoditas ?: []);
            $fullSnap = [
                'id' => (int) $s->id,
                'unit_sppg_id' => $uId,
                'is_aktif' => (bool) ($s->is_aktif ?? true),
                'jenis_supplier' => $s->jenis_supplier,
                'nama_usaha' => $s->nama_usaha,
                'nama_pemilik' => $s->nama_pemilik,
                'no_telp' => $s->no_telp,
                'komoditas' => $komoditasArr,
                'provinsi' => $s->provinsi,
                'kabupaten' => $s->kabupaten,
                'kecamatan' => $s->kecamatan,
                'kelurahan' => $s->kelurahan,
                'alamat_lengkap' => $s->alamat_lengkap,
                'kode_pos' => $s->kode_pos,
            ];
            $supplierMap[(int) $s->id] = $fullSnap;

            $exists = DB::table('supplier_histories')->where('supplier_id', $s->id)->exists();
            if (!$exists) {
                DB::table('supplier_histories')->insert([
                    'unit_sppg_id' => $uId,
                    'supplier_id' => $s->id,
                    'is_aktif' => (bool) ($s->is_aktif ?? true),
                    'jenis_supplier' => $s->jenis_supplier,
                    'nama_usaha' => $s->nama_usaha,
                    'nama_pemilik' => $s->nama_pemilik,
                    'no_telp' => $s->no_telp,
                    'komoditas' => json_encode($komoditasArr),
                    'provinsi' => $s->provinsi,
                    'kabupaten' => $s->kabupaten,
                    'kecamatan' => $s->kecamatan,
                    'kelurahan' => $s->kelurahan,
                    'alamat_lengkap' => $s->alamat_lengkap,
                    'kode_pos' => $s->kode_pos,
                    'snapshot_full' => json_encode($fullSnap),
                    'berlaku_mulai' => $baseline,
                    'berlaku_sampai' => null,
                    'alasan_perubahan' => 'Inisialisasi riwayat master awal',
                    'is_koreksi' => false,
                    'changed_by' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        // 6. Backfill snapshot pada tabel-tabel transaksi yang sudah ada
        foreach (DB::table('distribusi_penerima_manfaat')->whereNull('snapshot_kelompok')->get() as $d) {
            if (isset($kpmMap[(int) $d->kelompok_id])) {
                $snap = $kpmMap[(int) $d->kelompok_id];
                DB::table('distribusi_penerima_manfaat')->where('id', $d->id)->update([
                    'nama_kelompok' => $d->nama_kelompok ?: $snap['nama_kelompok'],
                    'kategori' => $d->kategori ?: $snap['kategori'],
                    'jumlah_kader' => $d->jumlah_kader ?: $snap['jumlah_kader'],
                    'snapshot_kelompok' => json_encode($snap),
                ]);
            }
        }

        foreach (DB::table('work_order_kelompoks')->whereNull('snapshot_kelompok')->whereNotNull('kelompok_id')->get() as $wk) {
            if (isset($kpmMap[(int) $wk->kelompok_id])) {
                DB::table('work_order_kelompoks')->where('id', $wk->id)->update([
                    'snapshot_kelompok' => json_encode($kpmMap[(int) $wk->kelompok_id]),
                ]);
            }
        }

        foreach (DB::table('purchase_orders')->whereNull('snapshot_supplier')->whereNotNull('supplier_id')->get() as $po) {
            if (isset($supplierMap[(int) $po->supplier_id])) {
                $supSnap = $supplierMap[(int) $po->supplier_id];
                DB::table('purchase_orders')->where('id', $po->id)->update([
                    'vendor' => $po->vendor ?: $supSnap['nama_usaha'],
                    'snapshot_supplier' => json_encode($supSnap),
                ]);
            }
        }

        foreach (DB::table('purchase_order_items')->whereNull('snapshot_supplier')->whereNotNull('supplier_id')->get() as $poi) {
            if (isset($supplierMap[(int) $poi->supplier_id])) {
                $supSnap = $supplierMap[(int) $poi->supplier_id];
                DB::table('purchase_order_items')->where('id', $poi->id)->update([
                    'supplier_nama' => $poi->supplier_nama ?: $supSnap['nama_usaha'],
                    'snapshot_supplier' => json_encode($supSnap),
                ]);
            }
        }

        foreach (DB::table('transaksi_keuangans')->whereNull('snapshot_supplier')->whereNotNull('supplier_id')->get() as $trx) {
            if (isset($supplierMap[(int) $trx->supplier_id])) {
                $supSnap = $supplierMap[(int) $trx->supplier_id];
                DB::table('transaksi_keuangans')->where('id', $trx->id)->update([
                    'vendor' => $trx->vendor ?: $supSnap['nama_usaha'],
                    'snapshot_supplier' => json_encode($supSnap),
                ]);
            }
        }

        foreach (DB::table('penerimaans')->where(function ($q) {
            $q->whereNull('snapshot_supplier')->orWhereNull('snapshot_petugas');
        })->get() as $pen) {
            $updates = [];
            if (!$pen->snapshot_supplier && $pen->supplier_id && isset($supplierMap[(int) $pen->supplier_id])) {
                $updates['snapshot_supplier'] = json_encode($supplierMap[(int) $pen->supplier_id]);
            }
            if (!$pen->snapshot_petugas && $pen->penerima_petugas_id && isset($petugasMap[(int) $pen->penerima_petugas_id])) {
                $p = $petugasMap[(int) $pen->penerima_petugas_id];
                $updates['snapshot_petugas'] = json_encode([
                    'id' => (int) $p->id,
                    'nama' => $p->nama,
                    'nik' => $p->nik,
                    'jabatan' => $p->jabatan,
                    'no_telp' => $p->no_telp,
                    'status' => $p->status,
                ]);
            }
            if (!empty($updates)) {
                DB::table('penerimaans')->where('id', $pen->id)->update($updates);
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        foreach (['mutasi_keamanan', 'mutasi_keamanan_detail', 'mutasi_keamanan_izin', 'mutasi_keamanan_serah_terima'] as $tbl) {
            if (Schema::hasTable($tbl) && Schema::hasColumn($tbl, 'snapshot_petugas')) {
                Schema::table($tbl, fn (Blueprint $t) => $t->dropColumn('snapshot_petugas'));
            }
        }

        Schema::table('rab_anggarans', function (Blueprint $table) {
            if (Schema::hasColumn('rab_anggarans', 'snapshot_master')) {
                $table->dropColumn('snapshot_master');
            }
        });

        Schema::table('penerimaans', function (Blueprint $table) {
            $cols = array_filter(['snapshot_supplier', 'snapshot_petugas'], fn ($c) => Schema::hasColumn('penerimaans', $c));
            if ($cols) $table->dropColumn($cols);
        });

        Schema::table('transaksi_keuangans', function (Blueprint $table) {
            if (Schema::hasColumn('transaksi_keuangans', 'snapshot_supplier')) {
                $table->dropColumn('snapshot_supplier');
            }
        });

        Schema::table('purchase_order_items', function (Blueprint $table) {
            $cols = array_filter(['supplier_nama', 'snapshot_supplier'], fn ($c) => Schema::hasColumn('purchase_order_items', $c));
            if ($cols) $table->dropColumn($cols);
        });

        Schema::table('purchase_orders', function (Blueprint $table) {
            $cols = array_filter(['snapshot_supplier', 'snapshot_pejabat'], fn ($c) => Schema::hasColumn('purchase_orders', $c));
            if ($cols) $table->dropColumn($cols);
        });

        Schema::table('work_order_kelompoks', function (Blueprint $table) {
            if (Schema::hasColumn('work_order_kelompoks', 'snapshot_kelompok')) {
                $table->dropColumn('snapshot_kelompok');
            }
        });

        Schema::table('work_orders', function (Blueprint $table) {
            if (Schema::hasColumn('work_orders', 'snapshot_pejabat')) {
                $table->dropColumn('snapshot_pejabat');
            }
        });

        Schema::table('distribusi_penerima_manfaat', function (Blueprint $table) {
            $cols = array_filter(['nama_kelompok', 'kategori', 'jumlah_kader', 'snapshot_kelompok'], fn ($c) => Schema::hasColumn('distribusi_penerima_manfaat', $c));
            if ($cols) $table->dropColumn($cols);
        });
    }
};
