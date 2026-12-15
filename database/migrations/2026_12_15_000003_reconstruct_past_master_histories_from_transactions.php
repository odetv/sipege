<?php

use App\Services\MasterHistoryService;
use Carbon\Carbon;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Rekonstruksi riwayat bertanggal efektif (SCD Type 2) dari jejak transaksi historis
     * yang sudah tersimpan sebelumnya (absensi_petugas, work_order_kelompoks,
     * distribusi_penerima_manfaat, dan timestamp master), lalu menyinkronkan ulang
     * seluruh snapshot transaksi historis agar konsisten 100%.
     */
    public function up(): void
    {
        DB::transaction(function () {
            $now = now();

            // Helper penyambung interval berlaku_mulai .. berlaku_sampai tanpa celah/tumpang tindih
            $stitchTimeline = function (array $versions): array {
                // Coalesce tanggal efektif yang sama (ambil entri terakhir pada tanggal tersebut)
                $byDate = [];
                foreach ($versions as $v) {
                    $d = substr((string) $v['berlaku_mulai'], 0, 10);
                    $v['berlaku_mulai'] = $d;
                    $byDate[$d] = $v;
                }
                ksort($byDate);
                $ordered = array_values($byDate);
                $count = count($ordered);
                for ($i = 0; $i < $count; $i++) {
                    if ($i < $count - 1) {
                        $nextStart = Carbon::parse($ordered[$i + 1]['berlaku_mulai']);
                        $ordered[$i]['berlaku_sampai'] = $nextStart->subDay()->format('Y-m-d');
                    } else {
                        $ordered[$i]['berlaku_sampai'] = null;
                    }
                }
                return $ordered;
            };

            $resolveOnDate = function (array $versions, string $date): ?array {
                $target = substr($date, 0, 10);
                foreach (array_reverse($versions) as $v) {
                    if ($v['berlaku_mulai'] <= $target && ($v['berlaku_sampai'] === null || $v['berlaku_sampai'] >= $target)) {
                        return $v;
                    }
                }
                return $versions[0] ?? null;
            };

            // =========================================================================
            // 1. REKONSTRUKSI RIWAYAT PETUGAS DARI absensi_petugas
            // =========================================================================
            $unitAbsDates = [];
            $allAbsDateRows = DB::table('absensi_petugas')
                ->select('unit_sppg_id', 'tanggal')
                ->distinct()
                ->orderBy('unit_sppg_id')
                ->orderBy('tanggal')
                ->get();

            foreach ($allAbsDateRows as $row) {
                $uId = (int) $row->unit_sppg_id;
                $unitAbsDates[$uId][] = substr((string) $row->tanggal, 0, 10);
            }

            $absGrouped = DB::table('absensi_petugas')
                ->orderBy('tanggal')
                ->orderBy('id')
                ->get()
                ->groupBy('petugas_id');

            $petugasHistoriesById = [];
            $petugasMasterMap = [];
            $petugasRows = DB::table('petugas')->orderBy('id')->get();

            foreach ($petugasRows as $p) {
                $pId = (int) $p->id;
                $uId = (int) $p->unit_sppg_id;
                $petugasMasterMap[$pId] = $p;

                // Hanya rekonstruksi ulang bila masih berupa placeholder inisialisasi awal (atau kosong)
                $existingReasons = DB::table('petugas_histories')
                    ->where('petugas_id', $pId)
                    ->pluck('alasan_perubahan')
                    ->all();
                $canRebuild = empty($existingReasons) || collect($existingReasons)->every(
                    fn ($r) => $r === 'Inisialisasi riwayat master awal' || str_starts_with((string) $r, 'Rekonstruksi')
                );

                $absRows = ($absGrouped[$pId] ?? collect());
                $createdDate = $p->created_at ? substr((string) $p->created_at, 0, 10) : null;
                $minAbsDate = $absRows->isNotEmpty() ? substr((string) $absRows->first()->tanggal, 0, 10) : null;
                $maxAbsDate = $absRows->isNotEmpty() ? substr((string) $absRows->last()->tanggal, 0, 10) : null;

                $candidateStarts = array_filter([$createdDate, $minAbsDate]);
                $startDate = !empty($candidateStarts) ? min($candidateStarts) : Carbon::today()->format('Y-m-d');

                $buildFullSnap = function (array $override) use ($p, $uId, $pId): array {
                    return [
                        'id' => $pId,
                        'unit_sppg_id' => $uId,
                        'nama' => $override['nama'],
                        'nik' => $override['nik'],
                        'jenis_kelamin' => $p->jenis_kelamin,
                        'tempat_lahir' => $p->tempat_lahir,
                        'tanggal_lahir' => $p->tanggal_lahir ? substr((string) $p->tanggal_lahir, 0, 10) : null,
                        'alamat' => $p->alamat,
                        'no_telp' => $p->no_telp,
                        'email' => $p->email,
                        'jabatan' => $override['jabatan'],
                        'urutan' => (int) ($p->urutan ?? 0),
                        'jenis_bank' => $p->jenis_bank,
                        'nomor_rekening' => $p->nomor_rekening,
                        'jam_kerja' => $p->jam_kerja,
                        'gaji_harian_bgn' => (int) $override['gaji_harian_bgn'],
                        'bonus_harian_mitra' => (int) $override['bonus_harian_mitra'],
                        'iuran_bpjs_tk' => (int) $override['iuran_bpjs_tk'],
                        'status' => $override['status'],
                        'keterangan' => $p->keterangan,
                    ];
                };

                if (!$canRebuild) {
                    $petugasHistoriesById[$pId] = DB::table('petugas_histories')
                        ->where('petugas_id', $pId)
                        ->orderBy('berlaku_mulai')
                        ->get()
                        ->map(fn ($h) => (array) $h)
                        ->all();
                    continue;
                }

                // Coalesce absensi harian (jika 1 hari ada duplikat, ambil entri terakhir di hari itu)
                $dailyAbs = [];
                foreach ($absRows as $r) {
                    $d = substr((string) $r->tanggal, 0, 10);
                    $dailyAbs[$d] = $r;
                }
                ksort($dailyAbs);

                $versions = [];
                $prevState = null;

                foreach ($dailyAbs as $dStr => $r) {
                    $state = [
                        'nama' => $r->nama ?: $p->nama,
                        'nik' => $r->nik ?: $p->nik,
                        'jabatan' => $r->jabatan ?: $p->jabatan,
                        'gaji_harian_bgn' => (int) ($r->gaji_harian_bgn ?? 0),
                        'bonus_harian_mitra' => (int) ($r->bonus_harian_mitra ?? 0),
                        'iuran_bpjs_tk' => (int) ($r->iuran_bpjs_tk ?? 0),
                        'status' => $r->status_petugas ?: 'Aktif',
                    ];

                    if ($prevState === null) {
                        $versions[] = [
                            'state' => $state,
                            'berlaku_mulai' => $startDate,
                            'alasan_perubahan' => 'Rekonstruksi data awal (berdasarkan absensi & master)',
                        ];
                        $prevState = $state;
                        continue;
                    }

                    if ($state !== $prevState) {
                        $diffs = [];
                        if ($state['nama'] !== $prevState['nama']) {
                            $diffs[] = "Nama {$prevState['nama']} -> {$state['nama']}";
                        }
                        if ($state['jabatan'] !== $prevState['jabatan']) {
                            $diffs[] = "Jabatan {$prevState['jabatan']} -> {$state['jabatan']}";
                        }
                        if ($state['gaji_harian_bgn'] !== $prevState['gaji_harian_bgn']) {
                            $diffs[] = 'Gaji Rp' . number_format($prevState['gaji_harian_bgn'], 0, ',', '.') . ' -> Rp' . number_format($state['gaji_harian_bgn'], 0, ',', '.');
                        }
                        if ($state['bonus_harian_mitra'] !== $prevState['bonus_harian_mitra']) {
                            $diffs[] = 'Bonus Rp' . number_format($prevState['bonus_harian_mitra'], 0, ',', '.') . ' -> Rp' . number_format($state['bonus_harian_mitra'], 0, ',', '.');
                        }
                        if ($state['iuran_bpjs_tk'] !== $prevState['iuran_bpjs_tk']) {
                            $diffs[] = 'BPJS TK Rp' . number_format($prevState['iuran_bpjs_tk'], 0, ',', '.') . ' -> Rp' . number_format($state['iuran_bpjs_tk'], 0, ',', '.');
                        }
                        if ($state['status'] !== $prevState['status']) {
                            $diffs[] = "Status {$prevState['status']} -> {$state['status']}";
                        }
                        if ($state['nik'] !== $prevState['nik']) {
                            $diffs[] = 'Perubahan NIK';
                        }

                        $versions[] = [
                            'state' => $state,
                            'berlaku_mulai' => $dStr,
                            'alasan_perubahan' => 'Rekonstruksi historis: ' . implode('; ', $diffs),
                        ];
                        $prevState = $state;
                    }
                }

                // Jika belum pernah ada absensi sama sekali, pakai kondisi master saat ini
                if (empty($versions)) {
                    $masterState = [
                        'nama' => $p->nama,
                        'nik' => $p->nik,
                        'jabatan' => $p->jabatan,
                        'gaji_harian_bgn' => (int) ($p->gaji_harian_bgn ?? 0),
                        'bonus_harian_mitra' => (int) ($p->bonus_harian_mitra ?? 0),
                        'iuran_bpjs_tk' => (int) ($p->iuran_bpjs_tk ?? 0),
                        'status' => $p->status ?? 'Aktif',
                    ];
                    $versions[] = [
                        'state' => $masterState,
                        'berlaku_mulai' => $startDate,
                        'alasan_perubahan' => 'Rekonstruksi data awal master',
                    ];
                    $prevState = $masterState;
                }

                $isMasterInactive = (($p->status ?? 'Aktif') !== 'Aktif') || ($p->deleted_at !== null);
                $computedNonaktif = null;

                if ($isMasterInactive) {
                    if ($maxAbsDate) {
                        $nextOpDate = null;
                        foreach (($unitAbsDates[$uId] ?? []) as $opDate) {
                            if ($opDate > $maxAbsDate) {
                                $nextOpDate = $opDate;
                                break;
                            }
                        }
                        if ($nextOpDate) {
                            $computedNonaktif = $nextOpDate;
                            $endState = [
                                'nama' => $p->nama,
                                'nik' => $p->nik,
                                'jabatan' => $p->jabatan,
                                'gaji_harian_bgn' => (int) ($p->gaji_harian_bgn ?? 0),
                                'bonus_harian_mitra' => (int) ($p->bonus_harian_mitra ?? 0),
                                'iuran_bpjs_tk' => (int) ($p->iuran_bpjs_tk ?? 0),
                                'status' => 'Nonaktif',
                            ];
                            $versions[] = [
                                'state' => $endState,
                                'berlaku_mulai' => $computedNonaktif,
                                'alasan_perubahan' => "Rekonstruksi historis: Nonaktif setelah absensi terakhir ({$maxAbsDate})",
                            ];
                        }
                    } else {
                        $computedNonaktif = $p->tanggal_nonaktif
                            ? substr((string) $p->tanggal_nonaktif, 0, 10)
                            : ($p->updated_at ? substr((string) $p->updated_at, 0, 10) : $startDate);
                    }
                } else {
                    // Cek bila master terbaru berbeda dengan segmen absensi terakhir
                    $masterState = [
                        'nama' => $p->nama,
                        'nik' => $p->nik,
                        'jabatan' => $p->jabatan,
                        'gaji_harian_bgn' => (int) ($p->gaji_harian_bgn ?? 0),
                        'bonus_harian_mitra' => (int) ($p->bonus_harian_mitra ?? 0),
                        'iuran_bpjs_tk' => (int) ($p->iuran_bpjs_tk ?? 0),
                        'status' => $p->status ?? 'Aktif',
                    ];
                    if ($masterState !== $prevState && $maxAbsDate) {
                        $updDate = $p->updated_at ? substr((string) $p->updated_at, 0, 10) : Carbon::today()->format('Y-m-d');
                        $afterAbs = Carbon::parse($maxAbsDate)->addDay()->format('Y-m-d');
                        $effLatest = max($updDate, $afterAbs);
                        $versions[] = [
                            'state' => $masterState,
                            'berlaku_mulai' => $effLatest,
                            'alasan_perubahan' => 'Rekonstruksi sinkronisasi data master terbaru',
                        ];
                    }
                }

                // Update tanggal_mulai_aktif & tanggal_nonaktif pada tabel master petugas
                DB::table('petugas')->where('id', $pId)->update([
                    'tanggal_mulai_aktif' => $startDate,
                    'tanggal_nonaktif' => $computedNonaktif,
                ]);

                $stitched = $stitchTimeline($versions);
                DB::table('petugas_histories')->where('petugas_id', $pId)->delete();

                $insertRows = [];
                $cachedList = [];
                foreach ($stitched as $v) {
                    $st = $v['state'];
                    $fullSnap = $buildFullSnap($st);
                    $insertRows[] = [
                        'unit_sppg_id' => $uId,
                        'petugas_id' => $pId,
                        'nama' => $st['nama'],
                        'nik' => $st['nik'],
                        'jenis_kelamin' => $p->jenis_kelamin,
                        'tempat_lahir' => $p->tempat_lahir,
                        'tanggal_lahir' => $p->tanggal_lahir,
                        'alamat' => $p->alamat,
                        'no_telp' => $p->no_telp,
                        'email' => $p->email,
                        'jabatan' => $st['jabatan'],
                        'urutan' => (int) ($p->urutan ?? 0),
                        'jenis_bank' => $p->jenis_bank,
                        'nomor_rekening' => $p->nomor_rekening,
                        'jam_kerja' => $p->jam_kerja,
                        'gaji_harian_bgn' => (int) $st['gaji_harian_bgn'],
                        'bonus_harian_mitra' => (int) $st['bonus_harian_mitra'],
                        'iuran_bpjs_tk' => (int) $st['iuran_bpjs_tk'],
                        'status' => $st['status'],
                        'keterangan' => $p->keterangan,
                        'snapshot_full' => json_encode($fullSnap),
                        'berlaku_mulai' => $v['berlaku_mulai'],
                        'berlaku_sampai' => $v['berlaku_sampai'],
                        'alasan_perubahan' => $v['alasan_perubahan'],
                        'is_koreksi' => false,
                        'changed_by' => null,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                    $cachedList[] = [
                        'berlaku_mulai' => $v['berlaku_mulai'],
                        'berlaku_sampai' => $v['berlaku_sampai'],
                        'snapshot_full' => $fullSnap,
                    ];
                }
                DB::table('petugas_histories')->insert($insertRows);
                $petugasHistoriesById[$pId] = $cachedList;
            }

            // =========================================================================
            // 2. REKONSTRUKSI RIWAYAT KELOMPOK PENERIMA MANFAAT DARI work_order_kelompoks
            // =========================================================================
            $rincianMasterGrouped = DB::table('rincian_penerima_manfaat')
                ->orderBy('id')
                ->get()
                ->groupBy('kelompok_penerima_manfaat_id');

            $distGrouped = DB::table('distribusi_penerima_manfaat')
                ->orderBy('tanggal')
                ->orderBy('id')
                ->get()
                ->groupBy('kelompok_id');

            $wokGrouped = DB::table('work_order_kelompoks as wok')
                ->join('work_orders as wo', 'wo.id', '=', 'wok.work_order_id')
                ->select('wok.*', 'wo.tanggal_distribusi', 'wo.nomor_wo')
                ->orderBy('wo.tanggal_distribusi')
                ->orderBy('wok.id')
                ->get()
                ->groupBy('kelompok_id');

            $normalizeRincian = function ($raw): array {
                $arr = is_string($raw) ? (json_decode($raw, true) ?: []) : (is_array($raw) ? $raw : []);
                return collect($arr)->map(function ($r) {
                    $lk = (int) ($r['jumlah_laki_laki'] ?? 0);
                    $pr = (int) ($r['jumlah_perempuan'] ?? 0);
                    $tot = isset($r['total']) ? (int) $r['total'] : ($lk + $pr);
                    return [
                        'id' => isset($r['id']) ? (int) $r['id'] : null,
                        'sub_kategori' => (string) ($r['sub_kategori'] ?? ''),
                        'jenis_porsi' => $r['jenis_porsi'] ?? null,
                        'waktu_batas_makan' => $r['waktu_batas_makan'] ?? '11:00',
                        'jumlah_laki_laki' => $lk,
                        'jumlah_perempuan' => $pr,
                        'total' => $tot,
                    ];
                })->values()->all();
            };

            $normalizeAlergi = function ($raw): array {
                $arr = is_string($raw) ? (json_decode($raw, true) ?: []) : (is_array($raw) ? $raw : []);
                return collect($arr)->map(function ($a) {
                    return [
                        'jenis_alergi' => (string) ($a['jenis_alergi'] ?? ''),
                        'porsi_kecil' => (int) ($a['porsi_kecil'] ?? 0),
                        'porsi_besar' => (int) ($a['porsi_besar'] ?? 0),
                    ];
                })->values()->all();
            };

            $kpmHistoriesById = [];
            $kpmRows = DB::table('kelompok_penerima_manfaat')->orderBy('id')->get();

            foreach ($kpmRows as $k) {
                $kId = (int) $k->id;
                $uId = (int) $k->unit_sppg_id;

                $existingReasons = DB::table('kelompok_penerima_manfaat_histories')
                    ->where('kelompok_penerima_manfaat_id', $kId)
                    ->pluck('alasan_perubahan')
                    ->all();
                $canRebuild = empty($existingReasons) || collect($existingReasons)->every(
                    fn ($r) => $r === 'Inisialisasi riwayat master awal' || str_starts_with((string) $r, 'Rekonstruksi')
                );

                if (!$canRebuild) {
                    $kpmHistoriesById[$kId] = DB::table('kelompok_penerima_manfaat_histories')
                        ->where('kelompok_penerima_manfaat_id', $kId)
                        ->orderBy('berlaku_mulai')
                        ->get()
                        ->map(fn ($h) => [
                            'berlaku_mulai' => substr((string) $h->berlaku_mulai, 0, 10),
                            'berlaku_sampai' => $h->berlaku_sampai ? substr((string) $h->berlaku_sampai, 0, 10) : null,
                            'snapshot_full' => is_string($h->snapshot_full) ? json_decode($h->snapshot_full, true) : $h->snapshot_full,
                        ])
                        ->all();
                    continue;
                }

                $wokList = $wokGrouped[$kId] ?? collect();
                $distList = $distGrouped[$kId] ?? collect();
                $createdDate = $k->created_at ? substr((string) $k->created_at, 0, 10) : null;
                $minWoDate = $wokList->isNotEmpty() ? substr((string) $wokList->first()->tanggal_distribusi, 0, 10) : null;
                $minDistDate = $distList->isNotEmpty() ? substr((string) $distList->first()->tanggal, 0, 10) : null;
                $startDate = min(array_filter([$createdDate, $minWoDate, $minDistDate]) ?: [Carbon::today()->format('Y-m-d')]);

                // Identifikasi jumlah maksimum sub_kategori aktif pada WO lengkap untuk membedakan jadwal parsial harian (sebagian kelas libur)
                $maxNonZeroSubKat = 0;
                foreach ($wokList as $w) {
                    $rawArr = json_decode((string) $w->rincian, true) ?: [];
                    $hasDisabled = collect($rawArr)->contains(fn ($r) => array_key_exists('is_menerima', $r) && $r['is_menerima'] === false);
                    if ($hasDisabled) {
                        continue;
                    }
                    $nz = collect($rawArr)->filter(fn ($r) => ((int) ($r['total'] ?? 0)) > 0)->count();
                    if ($nz > $maxNonZeroSubKat) {
                        $maxNonZeroSubKat = $nz;
                    }
                }

                // Ambil snapshot WO lengkap (semua sub-kategori menerima) kronologis per tanggal WO
                $dailyFullWo = [];
                foreach ($wokList as $w) {
                    $rawArr = json_decode((string) $w->rincian, true) ?: [];
                    $hasDisabled = collect($rawArr)->contains(fn ($r) => array_key_exists('is_menerima', $r) && $r['is_menerima'] === false);
                    $hasZeroWithCounts = collect($rawArr)->contains(fn ($r) => ((int) ($r['total'] ?? 0)) === 0 && (((int) ($r['jumlah_laki_laki'] ?? 0)) + ((int) ($r['jumlah_perempuan'] ?? 0))) > 0);
                    $nz = collect($rawArr)->filter(fn ($r) => ((int) ($r['total'] ?? 0)) > 0)->count();

                    if ($hasDisabled || $hasZeroWithCounts || ($maxNonZeroSubKat > 0 && $nz < $maxNonZeroSubKat)) {
                        continue;
                    }

                    $d = substr((string) $w->tanggal_distribusi, 0, 10);
                    $dailyFullWo[$d] = $w;
                }
                ksort($dailyFullWo);

                $makeKpmStateFromMaster = function () use ($k, $rincianMasterGrouped, $kId, $normalizeRincian, $normalizeAlergi): array {
                    $rincianArr = ($rincianMasterGrouped[$kId] ?? collect())->map(function ($r) {
                        return [
                            'id' => (int) $r->id,
                            'sub_kategori' => (string) $r->sub_kategori,
                            'jenis_porsi' => $r->jenis_porsi ?? null,
                            'waktu_batas_makan' => $r->waktu_batas_makan ?? '11:00',
                            'jumlah_laki_laki' => (int) ($r->jumlah_laki_laki ?? 0),
                            'jumlah_perempuan' => (int) ($r->jumlah_perempuan ?? 0),
                            'total' => (int) ($r->total ?? 0),
                        ];
                    })->values()->all();

                    $alergiArr = $normalizeAlergi($k->keterangan_alergi);
                    return [
                        'nama_kelompok' => $k->nama_kelompok,
                        'kategori' => $k->kategori,
                        'is_aktif' => (bool) ($k->is_aktif ?? true),
                        'total_laki_laki' => (int) ($k->total_laki_laki ?? 0),
                        'total_perempuan' => (int) ($k->total_perempuan ?? 0),
                        'total_porsi_kecil' => (int) ($k->total_porsi_kecil ?? 0),
                        'total_porsi_besar' => (int) ($k->total_porsi_besar ?? 0),
                        'total_penerima' => (int) ($k->total_penerima ?? 0),
                        'alergi_porsi_kecil' => (int) ($k->alergi_porsi_kecil ?? 0),
                        'alergi_porsi_besar' => (int) ($k->alergi_porsi_besar ?? 0),
                        'keterangan_alergi' => $alergiArr,
                        'rincian' => $rincianArr,
                    ];
                };

                // Signature pembanding perubahan tanpa memperhitungkan ID baris rincian (karena rincian sempat di-resync ID-nya saat edit)
                $stateSignature = function (array $s): string {
                    $rincSig = array_map(fn ($r) => [
                        $r['sub_kategori'],
                        $r['jenis_porsi'],
                        (int) $r['jumlah_laki_laki'],
                        (int) $r['jumlah_perempuan'],
                        (int) $r['total'],
                    ], $s['rincian']);
                    return json_encode([
                        $s['nama_kelompok'],
                        $s['kategori'],
                        (int) $s['total_porsi_kecil'],
                        (int) $s['total_porsi_besar'],
                        (int) $s['total_penerima'],
                        (int) $s['total_laki_laki'],
                        (int) $s['total_perempuan'],
                        (int) $s['alergi_porsi_kecil'],
                        (int) $s['alergi_porsi_besar'],
                        $s['keterangan_alergi'],
                        $rincSig,
                    ]);
                };

                $versions = [];
                $prevSig = null;
                $prevState = null;
                $lastWoDate = null;

                foreach ($dailyFullWo as $dStr => $w) {
                    $rincNorm = $normalizeRincian($w->rincian);
                    $alergiNorm = $normalizeAlergi($w->detail_alergi);

                    $sumLk = collect($rincNorm)->sum('jumlah_laki_laki');
                    $sumPr = collect($rincNorm)->sum('jumlah_perempuan');
                    $alPk = collect($alergiNorm)->sum('porsi_kecil');
                    $alPb = collect($alergiNorm)->sum('porsi_besar');

                    $state = [
                        'nama_kelompok' => $w->nama_kelompok ?: $k->nama_kelompok,
                        'kategori' => $w->kategori ?: $k->kategori,
                        'is_aktif' => true,
                        'total_laki_laki' => $sumLk,
                        'total_perempuan' => $sumPr,
                        'total_porsi_kecil' => (int) $w->porsi_kecil,
                        'total_porsi_besar' => (int) $w->porsi_besar,
                        'total_penerima' => (int) $w->total_penerima,
                        'alergi_porsi_kecil' => $alPk,
                        'alergi_porsi_besar' => $alPb,
                        'keterangan_alergi' => $alergiNorm,
                        'rincian' => $rincNorm,
                    ];

                    $sig = $stateSignature($state);
                    if ($prevSig === null) {
                        $versions[] = [
                            'state' => $state,
                            'berlaku_mulai' => $startDate,
                            'alasan_perubahan' => 'Rekonstruksi data awal (berdasarkan WO & distribusi)',
                        ];
                        $prevSig = $sig;
                        $prevState = $state;
                    } elseif ($sig !== $prevSig) {
                        $diffs = [];
                        if ($state['nama_kelompok'] !== $prevState['nama_kelompok']) {
                            $diffs[] = "Nama {$prevState['nama_kelompok']} -> {$state['nama_kelompok']}";
                        }
                        if ($state['kategori'] !== $prevState['kategori']) {
                            $diffs[] = "Kategori {$prevState['kategori']} -> {$state['kategori']}";
                        }
                        if ($state['total_penerima'] !== $prevState['total_penerima'] || $state['total_porsi_kecil'] !== $prevState['total_porsi_kecil'] || $state['total_porsi_besar'] !== $prevState['total_porsi_besar']) {
                            $diffs[] = "Penerima {$prevState['total_penerima']} (PK {$prevState['total_porsi_kecil']}, PB {$prevState['total_porsi_besar']}) -> {$state['total_penerima']} (PK {$state['total_porsi_kecil']}, PB {$state['total_porsi_besar']})";
                        }
                        if ($state['keterangan_alergi'] !== $prevState['keterangan_alergi']) {
                            $diffs[] = 'Pembaruan daftar alergi';
                        }
                        if (empty($diffs)) {
                            $diffs[] = 'Pembaruan rincian sub-kategori/gender';
                        }
                        $versions[] = [
                            'state' => $state,
                            'berlaku_mulai' => $dStr,
                            'alasan_perubahan' => 'Rekonstruksi historis: ' . implode('; ', $diffs),
                        ];
                        $prevSig = $sig;
                        $prevState = $state;
                    }

                    $lastWoDate = $dStr;
                }

                $masterState = $makeKpmStateFromMaster();
                if (empty($versions)) {
                    $versions[] = [
                        'state' => $masterState,
                        'berlaku_mulai' => $startDate,
                        'alasan_perubahan' => 'Rekonstruksi data awal master',
                    ];
                } else {
                    $masterSig = $stateSignature($masterState);
                    if ($masterSig !== $prevSig || !((bool) ($k->is_aktif ?? true))) {
                        $updDate = $k->updated_at ? substr((string) $k->updated_at, 0, 10) : Carbon::today()->format('Y-m-d');
                        $afterWo = $lastWoDate ? Carbon::parse($lastWoDate)->addDay()->format('Y-m-d') : $startDate;
                        $versions[] = [
                            'state' => $masterState,
                            'berlaku_mulai' => max($updDate, $afterWo),
                            'alasan_perubahan' => 'Rekonstruksi sinkronisasi data master terbaru',
                        ];
                    }
                }

                $stitched = $stitchTimeline($versions);
                DB::table('kelompok_penerima_manfaat_histories')->where('kelompok_penerima_manfaat_id', $kId)->delete();

                $insertRows = [];
                $cachedList = [];
                foreach ($stitched as $v) {
                    $s = $v['state'];
                    $fullSnap = [
                        'id' => $kId,
                        'uid' => $k->uid ?? null,
                        'unit_sppg_id' => $uId,
                        'nama_kelompok' => $s['nama_kelompok'],
                        'is_aktif' => (bool) $s['is_aktif'],
                        'kategori' => $s['kategori'],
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
                        'total_laki_laki' => (int) $s['total_laki_laki'],
                        'total_perempuan' => (int) $s['total_perempuan'],
                        'total_porsi_kecil' => (int) $s['total_porsi_kecil'],
                        'total_porsi_besar' => (int) $s['total_porsi_besar'],
                        'total_penerima' => (int) $s['total_penerima'],
                        'alergi_porsi_kecil' => (int) $s['alergi_porsi_kecil'],
                        'alergi_porsi_besar' => (int) $s['alergi_porsi_besar'],
                        'keterangan_alergi' => $s['keterangan_alergi'],
                        'rincian' => $s['rincian'],
                    ];

                    $insertRows[] = [
                        'unit_sppg_id' => $uId,
                        'kelompok_penerima_manfaat_id' => $kId,
                        'nama_kelompok' => $s['nama_kelompok'],
                        'is_aktif' => (bool) $s['is_aktif'],
                        'kategori' => $s['kategori'],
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
                        'total_laki_laki' => (int) $s['total_laki_laki'],
                        'total_perempuan' => (int) $s['total_perempuan'],
                        'total_porsi_kecil' => (int) $s['total_porsi_kecil'],
                        'total_porsi_besar' => (int) $s['total_porsi_besar'],
                        'total_penerima' => (int) $s['total_penerima'],
                        'alergi_porsi_kecil' => (int) $s['alergi_porsi_kecil'],
                        'alergi_porsi_besar' => (int) $s['alergi_porsi_besar'],
                        'keterangan_alergi' => json_encode($s['keterangan_alergi']),
                        'rincian_snapshot' => json_encode($s['rincian']),
                        'snapshot_full' => json_encode($fullSnap),
                        'berlaku_mulai' => $v['berlaku_mulai'],
                        'berlaku_sampai' => $v['berlaku_sampai'],
                        'alasan_perubahan' => $v['alasan_perubahan'],
                        'is_koreksi' => false,
                        'changed_by' => null,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];

                    $cachedList[] = [
                        'berlaku_mulai' => $v['berlaku_mulai'],
                        'berlaku_sampai' => $v['berlaku_sampai'],
                        'snapshot_full' => $fullSnap,
                    ];
                }
                DB::table('kelompok_penerima_manfaat_histories')->insert($insertRows);
                $kpmHistoriesById[$kId] = $cachedList;
            }

            // =========================================================================
            // 3. RAPATKAN TANGGAL AWAL SUPPLIER KE TANGGAL CREATED / TRANSAKSI TERAWAL
            // =========================================================================
            foreach (DB::table('suppliers')->orderBy('id')->get() as $s) {
                $sId = (int) $s->id;
                $histRows = DB::table('supplier_histories')->where('supplier_id', $sId)->orderBy('berlaku_mulai')->get();
                if ($histRows->count() === 1 && $histRows->first()->alasan_perubahan === 'Inisialisasi riwayat master awal') {
                    $dates = array_filter([
                        $s->created_at ? substr((string) $s->created_at, 0, 10) : null,
                        DB::table('purchase_orders')->where('supplier_id', $sId)->min('tanggal'),
                        DB::table('penerimaans')->where('supplier_id', $sId)->min('tanggal_terima'),
                        DB::table('transaksi_keuangans')->where('supplier_id', $sId)->min('tanggal'),
                    ]);
                    if (!empty($dates)) {
                        $earliest = min(array_map(fn ($d) => substr((string) $d, 0, 10), $dates));
                        DB::table('supplier_histories')
                            ->where('id', $histRows->first()->id)
                            ->update([
                                'berlaku_mulai' => $earliest,
                                'alasan_perubahan' => 'Rekonstruksi data awal master supplier',
                            ]);
                    }
                }
            }

            // =========================================================================
            // 4. SINKRONKAN ULANG SNAPSHOT TRANSAKSI AGAR SESUAI VERSI HISTORIS
            // =========================================================================

            // 4a. absensi_petugas.snapshot_petugas (batch WHERE id IN (...))
            $absBatches = [];
            foreach (DB::table('absensi_petugas')->select('id', 'petugas_id', 'unit_sppg_id', 'tanggal', 'nama', 'nik', 'jabatan', 'gaji_harian_bgn', 'bonus_harian_mitra', 'iuran_bpjs_tk', 'status_petugas')->orderBy('id')->get() as $ab) {
                $pId = (int) $ab->petugas_id;
                $histVer = $resolveOnDate($petugasHistoriesById[$pId] ?? [], (string) $ab->tanggal);
                $baseSnap = $histVer['snapshot_full'] ?? [];
                $snap = array_merge($baseSnap, [
                    'id' => $pId,
                    'unit_sppg_id' => (int) $ab->unit_sppg_id,
                    'nama' => $ab->nama ?: ($baseSnap['nama'] ?? null),
                    'nik' => $ab->nik ?: ($baseSnap['nik'] ?? null),
                    'jabatan' => $ab->jabatan ?: ($baseSnap['jabatan'] ?? null),
                    'gaji_harian_bgn' => (int) ($ab->gaji_harian_bgn ?? ($baseSnap['gaji_harian_bgn'] ?? 0)),
                    'bonus_harian_mitra' => (int) ($ab->bonus_harian_mitra ?? ($baseSnap['bonus_harian_mitra'] ?? 0)),
                    'iuran_bpjs_tk' => (int) ($ab->iuran_bpjs_tk ?? ($baseSnap['iuran_bpjs_tk'] ?? 0)),
                    'status' => $ab->status_petugas ?: ($baseSnap['status'] ?? 'Aktif'),
                ]);
                $json = json_encode($snap);
                $absBatches[$json][] = (int) $ab->id;
            }
            foreach ($absBatches as $json => $ids) {
                foreach (array_chunk($ids, 500) as $chunkIds) {
                    DB::table('absensi_petugas')->whereIn('id', $chunkIds)->update(['snapshot_petugas' => $json]);
                }
            }

            // 4b. distribusi_penerima_manfaat (nama_kelompok, kategori, jumlah_kader, snapshot_kelompok per tanggal)
            $distBatches = [];
            foreach (DB::table('distribusi_penerima_manfaat')->select('id', 'kelompok_id', 'tanggal')->orderBy('id')->get() as $d) {
                $kId = (int) $d->kelompok_id;
                $histVer = $resolveOnDate($kpmHistoriesById[$kId] ?? [], (string) $d->tanggal);
                if (!$histVer || empty($histVer['snapshot_full'])) {
                    continue;
                }
                $snap = $histVer['snapshot_full'];
                $key = json_encode([
                    'nama' => $snap['nama_kelompok'],
                    'kat' => $snap['kategori'],
                    'kader' => (int) ($snap['jumlah_kader'] ?? 0),
                    'snap' => $snap,
                ]);
                $distBatches[$key][] = (int) $d->id;
            }
            foreach ($distBatches as $key => $ids) {
                $decoded = json_decode($key, true);
                $snapJson = json_encode($decoded['snap']);
                foreach (array_chunk($ids, 300) as $chunkIds) {
                    DB::table('distribusi_penerima_manfaat')->whereIn('id', $chunkIds)->update([
                        'nama_kelompok' => $decoded['nama'],
                        'kategori' => $decoded['kat'],
                        'jumlah_kader' => $decoded['kader'],
                        'snapshot_kelompok' => $snapJson,
                    ]);
                }
            }

            // 4c. work_order_kelompoks.snapshot_kelompok
            $wokBatches = [];
            $allWok = DB::table('work_order_kelompoks as wok')
                ->join('work_orders as wo', 'wo.id', '=', 'wok.work_order_id')
                ->whereNotNull('wok.kelompok_id')
                ->select('wok.id', 'wok.kelompok_id', 'wok.nama_kelompok', 'wok.kategori', 'wok.porsi_kecil', 'wok.porsi_besar', 'wok.total_penerima', 'wok.rincian', 'wok.detail_alergi', 'wo.tanggal_distribusi')
                ->get();
            foreach ($allWok as $wk) {
                $kId = (int) $wk->kelompok_id;
                $histVer = $resolveOnDate($kpmHistoriesById[$kId] ?? [], (string) $wk->tanggal_distribusi);
                if (!$histVer || empty($histVer['snapshot_full'])) {
                    continue;
                }
                $snap = $histVer['snapshot_full'];
                $snap['nama_kelompok'] = $wk->nama_kelompok ?: $snap['nama_kelompok'];
                $snap['kategori'] = $wk->kategori ?: $snap['kategori'];
                $snap['total_porsi_kecil'] = (int) $wk->porsi_kecil;
                $snap['total_porsi_besar'] = (int) $wk->porsi_besar;
                $snap['total_penerima'] = (int) $wk->total_penerima;
                if ($wk->rincian) {
                    $snap['rincian'] = is_string($wk->rincian) ? (json_decode($wk->rincian, true) ?: $snap['rincian']) : $wk->rincian;
                }
                if ($wk->detail_alergi) {
                    $snap['keterangan_alergi'] = is_string($wk->detail_alergi) ? (json_decode($wk->detail_alergi, true) ?: $snap['keterangan_alergi']) : $wk->detail_alergi;
                }
                $json = json_encode($snap);
                $wokBatches[$json][] = (int) $wk->id;
            }
            foreach ($wokBatches as $json => $ids) {
                foreach (array_chunk($ids, 300) as $chunkIds) {
                    DB::table('work_order_kelompoks')->whereIn('id', $chunkIds)->update(['snapshot_kelompok' => $json]);
                }
            }

            // 4d. work_orders.snapshot_pejabat
            foreach (DB::table('work_orders')->select('id', 'unit_sppg_id', 'tanggal_distribusi')->get() as $wo) {
                if (!$wo->unit_sppg_id || !$wo->tanggal_distribusi) {
                    continue;
                }
                $pejabat = MasterHistoryService::pejabatAsOf((int) $wo->unit_sppg_id, (string) $wo->tanggal_distribusi);
                DB::table('work_orders')->where('id', $wo->id)->update(['snapshot_pejabat' => json_encode($pejabat)]);
            }

            // 4e. mutasi_keamanan* snapshot_petugas
            if (DB::getSchemaBuilder()->hasTable('mutasi_keamanan')) {
                $mutasiDateById = [];
                foreach (DB::table('mutasi_keamanan')->select('id', 'unit_sppg_id', 'tanggal', 'petugas_id')->get() as $mk) {
                    $dStr = substr((string) $mk->tanggal, 0, 10);
                    $mutasiDateById[(int) $mk->id] = $dStr;
                    if ($mk->petugas_id) {
                        $ver = $resolveOnDate($petugasHistoriesById[(int) $mk->petugas_id] ?? [], $dStr);
                        if ($ver && !empty($ver['snapshot_full'])) {
                            DB::table('mutasi_keamanan')->where('id', $mk->id)->update(['snapshot_petugas' => json_encode($ver['snapshot_full'])]);
                        }
                    }
                }
                foreach ([
                    ['mutasi_keamanan_detail', null],
                    ['mutasi_keamanan_izin', 'tanggal_keluar'],
                    ['mutasi_keamanan_serah_terima', 'tanggal'],
                ] as [$tbl, $dateCol]) {
                    if (!DB::getSchemaBuilder()->hasTable($tbl)) {
                        continue;
                    }
                    $batches = [];
                    foreach (DB::table($tbl)->whereNotNull('petugas_id')->get() as $row) {
                        $dStr = ($dateCol && !empty($row->{$dateCol}))
                            ? substr((string) $row->{$dateCol}, 0, 10)
                            : ($mutasiDateById[(int) $row->mutasi_keamanan_id] ?? Carbon::today()->format('Y-m-d'));
                        $ver = $resolveOnDate($petugasHistoriesById[(int) $row->petugas_id] ?? [], $dStr);
                        if ($ver && !empty($ver['snapshot_full'])) {
                            $batches[json_encode($ver['snapshot_full'])][] = (int) $row->id;
                        }
                    }
                    foreach ($batches as $json => $ids) {
                        foreach (array_chunk($ids, 200) as $chunkIds) {
                            DB::table($tbl)->whereIn('id', $chunkIds)->update(['snapshot_petugas' => $json]);
                        }
                    }
                }
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Tidak ada kolom struktural yang perlu dihapus
    }
};
