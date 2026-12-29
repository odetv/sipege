<?php

namespace App\Services;

use App\Models\BnbaPenerimaManfaat;
use App\Models\BnbaPenerimaManfaatHistory;
use App\Models\KelompokPenerimaManfaat;
use App\Models\KelompokPenerimaManfaatHistory;
use App\Models\Petugas;
use App\Models\PetugasHistory;
use App\Models\RincianPenerimaManfaat;
use App\Models\Supplier;
use App\Models\SupplierHistory;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class MasterHistoryService
{
    /**
     * Normalisasi string tanggal menjadi format Y-m-d.
     */
    public static function normalizeDate(?string $date): string
    {
        if (!$date || trim($date) === '') {
            return Carbon::today()->format('Y-m-d');
        }

        return Carbon::parse($date)->format('Y-m-d');
    }

    /**
     * Ambil ringkasan tanggal yang memiliki catatan riwayat perubahan (Y-m-d => jumlah).
     *
     * @param  class-string<\Illuminate\Database\Eloquent\Model>  $historyModelClass
     * @return array<string, int>
     */
    public static function historyDateSummary(string $historyModelClass, int $unitId): array
    {
        return $historyModelClass::where('unit_sppg_id', $unitId)
            ->select('berlaku_mulai')
            ->selectRaw('COUNT(*) as total')
            ->groupBy('berlaku_mulai')
            ->orderByDesc('berlaku_mulai')
            ->get()
            ->mapWithKeys(function ($row) {
                $raw = $row->getRawOriginal('berlaku_mulai') ?? $row->berlaku_mulai;
                $dateStr = $raw instanceof Carbon
                    ? $raw->format('Y-m-d')
                    : substr((string) $raw, 0, 10);

                return [$dateStr => (int) $row->total];
            })
            ->filter(fn ($count, $date) => $date !== '')
            ->all();
    }

    /**
     * Bangun payload snapshot lengkap untuk entitas Petugas.
     */
    public static function buildPetugasSnapshot(Petugas $p): array
    {
        $tglLahir = $p->tanggal_lahir instanceof Carbon
            ? $p->tanggal_lahir->format('Y-m-d')
            : ($p->tanggal_lahir ? substr((string) $p->tanggal_lahir, 0, 10) : null);

        return [
            'id' => (int) $p->id,
            'unit_sppg_id' => (int) $p->unit_sppg_id,
            'nama' => $p->nama,
            'nik' => $p->nik,
            'jenis_kelamin' => $p->jenis_kelamin,
            'tempat_lahir' => $p->tempat_lahir,
            'tanggal_lahir' => $tglLahir,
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
    }

    /**
     * Bangun payload snapshot lengkap untuk entitas Kelompok Penerima Manfaat (beserta rincian & alergi).
     */
    public static function buildKpmSnapshot(KelompokPenerimaManfaat $kpm, ?iterable $rincianOverride = null): array
    {
        $rincianSource = $rincianOverride ?? ($kpm->relationLoaded('rincian') ? $kpm->rincian : $kpm->rincian()->orderBy('id')->get());
        $rincianArr = [];
        foreach ($rincianSource as $r) {
            $arr = is_array($r) ? $r : $r->toArray();
            $rincianArr[] = [
                'id' => isset($arr['id']) ? (int) $arr['id'] : null,
                'sub_kategori' => $arr['sub_kategori'] ?? '',
                'jenis_porsi' => $arr['jenis_porsi'] ?? null,
                'waktu_batas_makan' => $arr['waktu_batas_makan'] ?? '11:00',
                'jumlah_laki_laki' => (int) ($arr['jumlah_laki_laki'] ?? 0),
                'jumlah_perempuan' => (int) ($arr['jumlah_perempuan'] ?? 0),
                'total' => (int) ($arr['total'] ?? ((int) ($arr['jumlah_laki_laki'] ?? 0) + (int) ($arr['jumlah_perempuan'] ?? 0))),
            ];
        }

        $ketAlergi = is_array($kpm->keterangan_alergi)
            ? $kpm->keterangan_alergi
            : (is_string($kpm->keterangan_alergi) ? (json_decode($kpm->keterangan_alergi, true) ?: []) : []);

        return [
            'id' => (int) $kpm->id,
            'uid' => $kpm->uid ?? null,
            'unit_sppg_id' => (int) $kpm->unit_sppg_id,
            'nama_kelompok' => $kpm->nama_kelompok,
            'is_aktif' => (bool) $kpm->is_aktif,
            'kategori' => $kpm->kategori,
            'jenis_kepemilikan' => $kpm->jenis_kepemilikan,
            'tipe_identitas' => $kpm->tipe_identitas,
            'kode_identitas' => $kpm->kode_identitas,
            'nama_kepala' => $kpm->nama_kepala,
            'email_kepala' => $kpm->email_kepala,
            'telepon_kepala' => $kpm->telepon_kepala,
            'nama_pic' => $kpm->nama_pic,
            'email_pic' => $kpm->email_pic,
            'telepon_pic' => $kpm->telepon_pic,
            'nama_bank' => $kpm->nama_bank,
            'nomor_rekening' => $kpm->nomor_rekening,
            'nama_pemilik_rekening' => $kpm->nama_pemilik_rekening,
            'provinsi' => $kpm->provinsi,
            'kabupaten' => $kpm->kabupaten,
            'kecamatan' => $kpm->kecamatan,
            'desa_kelurahan' => $kpm->desa_kelurahan,
            'kode_pos' => $kpm->kode_pos,
            'alamat_lengkap' => $kpm->alamat_lengkap,
            'latitude' => $kpm->latitude !== null ? (float) $kpm->latitude : null,
            'longitude' => $kpm->longitude !== null ? (float) $kpm->longitude : null,
            'jumlah_kader' => (int) ($kpm->jumlah_kader ?? 0),
            'total_laki_laki' => (int) ($kpm->total_laki_laki ?? 0),
            'total_perempuan' => (int) ($kpm->total_perempuan ?? 0),
            'total_porsi_kecil' => (int) ($kpm->total_porsi_kecil ?? 0),
            'total_porsi_besar' => (int) ($kpm->total_porsi_besar ?? 0),
            'total_penerima' => (int) ($kpm->total_penerima ?? 0),
            'alergi_porsi_kecil' => (int) ($kpm->alergi_porsi_kecil ?? 0),
            'alergi_porsi_besar' => (int) ($kpm->alergi_porsi_besar ?? 0),
            'keterangan_alergi' => $ketAlergi,
            'rincian' => $rincianArr,
        ];
    }

    /**
     * Bangun payload snapshot lengkap untuk entitas Supplier.
     */
    public static function buildSupplierSnapshot(Supplier $s): array
    {
        $komoditas = is_array($s->komoditas)
            ? $s->komoditas
            : (is_string($s->komoditas) ? (json_decode($s->komoditas, true) ?: []) : []);

        return [
            'id' => (int) $s->id,
            'unit_sppg_id' => (int) $s->unit_sppg_id,
            'is_aktif' => (bool) ($s->is_aktif ?? true),
            'jenis_supplier' => $s->jenis_supplier,
            'jenis_usaha' => $s->jenis_usaha,
            'nama_usaha' => $s->nama_usaha,
            'nama_pemilik' => $s->nama_pemilik,
            'nik_pemilik' => $s->nik_pemilik,
            'no_telp' => $s->no_telp,
            'nib' => $s->nib,
            'nib_file_uuid' => $s->nib_file_uuid,
            'nama_sesuai_nib' => $s->nama_sesuai_nib,
            'npwp' => $s->npwp,
            'npwp_file_uuid' => $s->npwp_file_uuid,
            'nama_bank' => $s->nama_bank,
            'nomor_rekening' => $s->nomor_rekening,
            'nama_pemilik_rekening' => $s->nama_pemilik_rekening,
            'komoditas' => array_values($komoditas),
            'provinsi' => $s->provinsi,
            'kabupaten' => $s->kabupaten,
            'kecamatan' => $s->kecamatan,
            'kelurahan' => $s->kelurahan,
            'alamat_lengkap' => $s->alamat_lengkap,
            'kode_pos' => $s->kode_pos,
        ];
    }

    /**
     * Catat versi histori baru atau koreksi in-place untuk Petugas.
     */
    public static function recordPetugasVersion(
        Petugas $petugas,
        string $effectiveDate,
        string $mode = 'versioned',
        ?string $alasan = null,
        ?int $changedBy = null
    ): PetugasHistory {
        $snap = self::buildPetugasSnapshot($petugas);
        $payload = [
            'unit_sppg_id' => $petugas->unit_sppg_id,
            'petugas_id' => $petugas->id,
            'nama' => $snap['nama'],
            'nik' => $snap['nik'],
            'jenis_kelamin' => $snap['jenis_kelamin'],
            'tempat_lahir' => $snap['tempat_lahir'],
            'tanggal_lahir' => $snap['tanggal_lahir'],
            'alamat' => $snap['alamat'],
            'no_telp' => $snap['no_telp'],
            'email' => $snap['email'],
            'jabatan' => $snap['jabatan'],
            'urutan' => $snap['urutan'],
            'jenis_bank' => $snap['jenis_bank'],
            'nomor_rekening' => $snap['nomor_rekening'],
            'jam_kerja' => $snap['jam_kerja'],
            'gaji_harian_bgn' => $snap['gaji_harian_bgn'],
            'bonus_harian_mitra' => $snap['bonus_harian_mitra'],
            'iuran_bpjs_tk' => $snap['iuran_bpjs_tk'],
            'status' => $snap['status'],
            'keterangan' => $snap['keterangan'],
            'snapshot_full' => $snap,
        ];

        return self::upsertTimelineVersion(
            PetugasHistory::class,
            'petugas_id',
            (int) $petugas->id,
            $payload,
            self::normalizeDate($effectiveDate),
            $mode,
            $alasan,
            $changedBy
        );
    }

    /**
     * Catat versi histori baru atau koreksi in-place untuk Kelompok Penerima Manfaat.
     */
    public static function recordKpmVersion(
        KelompokPenerimaManfaat $kpm,
        string $effectiveDate,
        string $mode = 'versioned',
        ?string $alasan = null,
        ?int $changedBy = null,
        ?iterable $rincianOverride = null
    ): KelompokPenerimaManfaatHistory {
        $snap = self::buildKpmSnapshot($kpm, $rincianOverride);
        $payload = [
            'unit_sppg_id' => $kpm->unit_sppg_id,
            'kelompok_penerima_manfaat_id' => $kpm->id,
            'nama_kelompok' => $snap['nama_kelompok'],
            'is_aktif' => $snap['is_aktif'],
            'kategori' => $snap['kategori'],
            'jenis_kepemilikan' => $snap['jenis_kepemilikan'],
            'tipe_identitas' => $snap['tipe_identitas'],
            'kode_identitas' => $snap['kode_identitas'],
            'nama_kepala' => $snap['nama_kepala'],
            'email_kepala' => $snap['email_kepala'],
            'telepon_kepala' => $snap['telepon_kepala'],
            'nama_pic' => $snap['nama_pic'],
            'email_pic' => $snap['email_pic'],
            'telepon_pic' => $snap['telepon_pic'],
            'nama_bank' => $snap['nama_bank'],
            'nomor_rekening' => $snap['nomor_rekening'],
            'nama_pemilik_rekening' => $snap['nama_pemilik_rekening'],
            'provinsi' => $snap['provinsi'],
            'kabupaten' => $snap['kabupaten'],
            'kecamatan' => $snap['kecamatan'],
            'desa_kelurahan' => $snap['desa_kelurahan'],
            'kode_pos' => $snap['kode_pos'],
            'alamat_lengkap' => $snap['alamat_lengkap'],
            'latitude' => $snap['latitude'],
            'longitude' => $snap['longitude'],
            'jumlah_kader' => $snap['jumlah_kader'],
            'total_laki_laki' => $snap['total_laki_laki'],
            'total_perempuan' => $snap['total_perempuan'],
            'total_porsi_kecil' => $snap['total_porsi_kecil'],
            'total_porsi_besar' => $snap['total_porsi_besar'],
            'total_penerima' => $snap['total_penerima'],
            'alergi_porsi_kecil' => $snap['alergi_porsi_kecil'],
            'alergi_porsi_besar' => $snap['alergi_porsi_besar'],
            'keterangan_alergi' => $snap['keterangan_alergi'],
            'rincian_snapshot' => $snap['rincian'],
            'snapshot_full' => $snap,
        ];

        $kpmHistory = self::upsertTimelineVersion(
            KelompokPenerimaManfaatHistory::class,
            'kelompok_penerima_manfaat_id',
            (int) $kpm->id,
            $payload,
            self::normalizeDate($effectiveDate),
            $mode,
            $alasan,
            $changedBy
        );

        self::syncBnbaWithKpmVersion(
            $kpm,
            self::normalizeDate($effectiveDate),
            $alasan,
            $changedBy,
            $rincianOverride
        );

        return $kpmHistory;
    }

    /**
     * Simpan snapshot BNBA sebelum/saat KPM berubah, lalu sesuaikan BNBA aktif
     * agar tetap menjadi BNBA terbaru yang selaras dengan rincian KPM terbaru.
     */
    public static function syncBnbaWithKpmVersion(
        KelompokPenerimaManfaat $kpm,
        string $effectiveDate,
        ?string $alasan = null,
        ?int $changedBy = null,
        ?iterable $rincianOverride = null
    ): void {
        if (!\Illuminate\Support\Facades\Schema::hasTable('bnba_penerima_manfaat')) {
            return;
        }

        $activeBnbaRows = BnbaPenerimaManfaat::query()
            ->withoutGlobalScopes()
            ->whereNull('deleted_at')
            ->where('kelompok_penerima_manfaat_id', $kpm->id)
            ->orderBy('urutan')
            ->orderBy('id')
            ->get();

        // 1. Jadikan data BNBA saat ini sebagai riwayat pada tanggal efektif perubahan KPM
        if (\Illuminate\Support\Facades\Schema::hasTable('bnba_penerima_manfaat_histories')) {
            $snapshotPayload = $activeBnbaRows->map(fn (BnbaPenerimaManfaat $row) => [
                'uid' => $row->uid,
                'sub_kategori' => $row->sub_kategori,
                'urutan' => (int) $row->urutan,
                'nik' => $row->nik,
                'nisn' => $row->nisn,
                'nip' => $row->nip,
                'nama' => $row->nama,
                'kelas' => $row->kelas,
                'jabatan' => $row->jabatan,
                'tanggal_lahir' => $row->tanggal_lahir,
                'jenis_kelamin' => $row->jenis_kelamin,
                'agama' => $row->agama,
                'alergi' => $row->alergi,
                'nama_orang_tua' => $row->nama_orang_tua,
                'hpht' => $row->hpht,
                'nama_anak' => $row->nama_anak,
                'nik_anak' => $row->nik_anak,
                'tanggal_lahir_anak' => $row->tanggal_lahir_anak,
                'nama_ibu' => $row->nama_ibu,
                'nik_ibu' => $row->nik_ibu,
            ])->values()->all();

            BnbaPenerimaManfaatHistory::query()
                ->withoutGlobalScopes()
                ->updateOrCreate(
                    [
                        'kelompok_penerima_manfaat_id' => $kpm->id,
                        'berlaku_mulai' => $effectiveDate,
                    ],
                    [
                        'unit_sppg_id' => $kpm->unit_sppg_id,
                        'alasan' => $alasan ?: 'Sinkronisasi perubahan KPM',
                        'total_bnba' => count($snapshotPayload),
                        'snapshot_rows' => $snapshotPayload,
                        'changed_by' => $changedBy,
                    ]
                );
        }

        if ($activeBnbaRows->isEmpty()) {
            return;
        }

        // 2. Sesuaikan sub_kategori & kolom kelas pada BNBA terbaru agar selaras dengan rincian KPM terbaru
        $rincianItems = $rincianOverride !== null
            ? collect($rincianOverride)
            : $kpm->rincian()->orderBy('id')->get();

        $newSubKategoris = $rincianItems
            ->map(fn ($r) => trim((string) (is_array($r) ? ($r['sub_kategori'] ?? '') : ($r->sub_kategori ?? ''))))
            ->filter()
            ->unique()
            ->values()
            ->all();

        if (empty($newSubKategoris)) {
            return;
        }

        $kelasOptions = array_values(array_filter(
            $newSubKategoris,
            fn ($s) => BnbaPenerimaManfaat::detectSubKategoriKind($s) === 'peserta_didik'
        ));

        foreach ($activeBnbaRows as $row) {
            $dirty = false;
            $currentSub = (string) $row->sub_kategori;

            if (!in_array($currentSub, $newSubKategoris, true)) {
                $kind = BnbaPenerimaManfaat::detectSubKategoriKind($currentSub);
                $replacement = collect($newSubKategoris)->first(
                    fn ($s) => BnbaPenerimaManfaat::detectSubKategoriKind($s) === $kind
                );
                if ($replacement) {
                    $row->sub_kategori = $replacement;
                    $dirty = true;
                }
            }

            if (BnbaPenerimaManfaat::detectSubKategoriKind((string) $row->sub_kategori) === 'peserta_didik') {
                if (!empty($kelasOptions) && (!in_array((string) $row->kelas, $kelasOptions, true))) {
                    if (in_array((string) $row->sub_kategori, $kelasOptions, true)) {
                        $row->kelas = $row->sub_kategori;
                        $dirty = true;
                    }
                }
            }

            if ($dirty) {
                $row->version = (int) $row->version + 1;
                $row->save();
            }
        }
    }

    /**
     * Catat versi histori baru atau koreksi in-place untuk Supplier.
     */
    public static function recordSupplierVersion(
        Supplier $supplier,
        string $effectiveDate,
        string $mode = 'versioned',
        ?string $alasan = null,
        ?int $changedBy = null
    ): SupplierHistory {
        $snap = self::buildSupplierSnapshot($supplier);
        $payload = [
            'unit_sppg_id' => $supplier->unit_sppg_id,
            'supplier_id' => $supplier->id,
            'is_aktif' => $snap['is_aktif'],
            'jenis_supplier' => $snap['jenis_supplier'],
            'jenis_usaha' => $snap['jenis_usaha'],
            'nama_usaha' => $snap['nama_usaha'],
            'nama_pemilik' => $snap['nama_pemilik'],
            'nik_pemilik' => $snap['nik_pemilik'],
            'no_telp' => $snap['no_telp'],
            'nib' => $snap['nib'],
            'nib_file_uuid' => $snap['nib_file_uuid'],
            'nama_sesuai_nib' => $snap['nama_sesuai_nib'],
            'npwp' => $snap['npwp'],
            'npwp_file_uuid' => $snap['npwp_file_uuid'],
            'nama_bank' => $snap['nama_bank'],
            'nomor_rekening' => $snap['nomor_rekening'],
            'nama_pemilik_rekening' => $snap['nama_pemilik_rekening'],
            'komoditas' => $snap['komoditas'],
            'provinsi' => $snap['provinsi'],
            'kabupaten' => $snap['kabupaten'],
            'kecamatan' => $snap['kecamatan'],
            'kelurahan' => $snap['kelurahan'],
            'alamat_lengkap' => $snap['alamat_lengkap'],
            'kode_pos' => $snap['kode_pos'],
            'snapshot_full' => $snap,
        ];

        return self::upsertTimelineVersion(
            SupplierHistory::class,
            'supplier_id',
            (int) $supplier->id,
            $payload,
            self::normalizeDate($effectiveDate),
            $mode,
            $alasan,
            $changedBy
        );
    }

    /**
     * Mesin pengelola timeline SCD Type 2 generik:
     * - Mendukung mode 'typo' (koreksi in-place tanpa memecah tanggal)
     * - Mendukung same-day coalescing (1 tanggal efektif = maksimal 1 baris versi)
     * - Otomatis men-stitch seluruh interval berlaku_mulai..berlaku_sampai agar bebas celah & tumpang tindih
     */
    private static function upsertTimelineVersion(
        string $historyClass,
        string $foreignKey,
        int $entityId,
        array $payload,
        string $effectiveDate,
        string $mode,
        ?string $alasan,
        ?int $changedBy
    ) {
        return DB::transaction(function () use ($historyClass, $foreignKey, $entityId, $payload, $effectiveDate, $mode, $alasan, $changedBy) {
            if ($mode === 'typo') {
                $latest = $historyClass::where($foreignKey, $entityId)
                    ->orderByDesc('berlaku_mulai')
                    ->orderByDesc('id')
                    ->first();

                if ($latest) {
                    $updateData = array_merge($payload, [
                        'is_koreksi' => true,
                        'changed_by' => $changedBy ?? $latest->changed_by,
                    ]);
                    if ($alasan !== null && trim($alasan) !== '') {
                        $updateData['alasan_perubahan'] = trim($alasan);
                    }
                    $latest->update($updateData);
                    return $latest->fresh();
                }
            }

            $existingOnDate = $historyClass::where($foreignKey, $entityId)
                ->whereDate('berlaku_mulai', $effectiveDate)
                ->first();

            if ($existingOnDate) {
                $existingOnDate->update(array_merge($payload, [
                    'alasan_perubahan' => ($alasan !== null && trim($alasan) !== '') ? trim($alasan) : $existingOnDate->alasan_perubahan,
                    'is_koreksi' => false,
                    'changed_by' => $changedBy ?? $existingOnDate->changed_by,
                ]));
                $target = $existingOnDate;
            } else {
                $target = $historyClass::create(array_merge($payload, [
                    'berlaku_mulai' => $effectiveDate,
                    'berlaku_sampai' => null,
                    'alasan_perubahan' => ($alasan !== null && trim($alasan) !== '') ? trim($alasan) : 'Pembaruan data master',
                    'is_koreksi' => false,
                    'changed_by' => $changedBy,
                ]));
            }

            // Re-stitch seluruh interval kronologis agar selalu rapi dan bebas overlap
            $timeline = $historyClass::where($foreignKey, $entityId)
                ->orderBy('berlaku_mulai', 'asc')
                ->orderBy('id', 'asc')
                ->get();

            $total = $timeline->count();
            foreach ($timeline as $idx => $row) {
                $expectedEnd = null;
                if ($idx < $total - 1) {
                    $nextStart = $timeline[$idx + 1]->berlaku_mulai;
                    $nextCarbon = $nextStart instanceof Carbon ? $nextStart->copy() : Carbon::parse($nextStart);
                    $expectedEnd = $nextCarbon->subDay()->format('Y-m-d');
                }

                $currentEnd = $row->berlaku_sampai instanceof Carbon
                    ? $row->berlaku_sampai->format('Y-m-d')
                    : ($row->berlaku_sampai ? substr((string) $row->berlaku_sampai, 0, 10) : null);

                if ($currentEnd !== $expectedEnd) {
                    $row->update(['berlaku_sampai' => $expectedEnd]);
                }
            }

            return $target->fresh();
        });
    }

    /**
     * Rehidrasi model Petugas dari baris PetugasHistory.
     */
    public static function hydratePetugas(PetugasHistory $h): Petugas
    {
        $model = new Petugas();
        $model->setRawAttributes([
            'id' => (int) $h->petugas_id,
            'unit_sppg_id' => (int) $h->unit_sppg_id,
            'nama' => $h->nama,
            'nik' => $h->nik,
            'jenis_kelamin' => $h->jenis_kelamin,
            'tempat_lahir' => $h->tempat_lahir,
            'tanggal_lahir' => $h->tanggal_lahir instanceof Carbon ? $h->tanggal_lahir->format('Y-m-d') : $h->tanggal_lahir,
            'alamat' => $h->alamat,
            'no_telp' => $h->no_telp,
            'email' => $h->email,
            'jabatan' => $h->jabatan,
            'urutan' => (int) ($h->urutan ?? 0),
            'jenis_bank' => $h->jenis_bank,
            'nomor_rekening' => $h->nomor_rekening,
            'jam_kerja' => $h->jam_kerja,
            'gaji_harian_bgn' => (int) ($h->gaji_harian_bgn ?? 0),
            'bonus_harian_mitra' => (int) ($h->bonus_harian_mitra ?? 0),
            'iuran_bpjs_tk' => (int) ($h->iuran_bpjs_tk ?? 0),
            'status' => $h->status ?? 'Aktif',
            'keterangan' => $h->keterangan,
        ], true);
        $model->exists = true;
        $model->setAttribute('history_berlaku_mulai', $h->berlaku_mulai instanceof Carbon ? $h->berlaku_mulai->format('Y-m-d') : $h->berlaku_mulai);
        $model->setAttribute('history_berlaku_sampai', $h->berlaku_sampai instanceof Carbon ? $h->berlaku_sampai->format('Y-m-d') : $h->berlaku_sampai);

        return $model;
    }

    /**
     * Rehidrasi model KelompokPenerimaManfaat beserta relasi rincian dari KelompokPenerimaManfaatHistory.
     */
    public static function hydrateKpm(KelompokPenerimaManfaatHistory $h): KelompokPenerimaManfaat
    {
        $snap = is_array($h->snapshot_full) ? $h->snapshot_full : [];
        $model = new KelompokPenerimaManfaat();
        $model->setRawAttributes([
            'id' => (int) $h->kelompok_penerima_manfaat_id,
            'uid' => $snap['uid'] ?? null,
            'unit_sppg_id' => (int) $h->unit_sppg_id,
            'nama_kelompok' => $h->nama_kelompok,
            'is_aktif' => (bool) $h->is_aktif,
            'kategori' => $h->kategori,
            'jenis_kepemilikan' => $h->jenis_kepemilikan,
            'tipe_identitas' => $h->tipe_identitas,
            'kode_identitas' => $h->kode_identitas,
            'nama_kepala' => $h->nama_kepala,
            'email_kepala' => $h->email_kepala,
            'telepon_kepala' => $h->telepon_kepala,
            'nama_pic' => $h->nama_pic,
            'email_pic' => $h->email_pic,
            'telepon_pic' => $h->telepon_pic,
            'nama_bank' => $h->nama_bank,
            'nomor_rekening' => $h->nomor_rekening,
            'nama_pemilik_rekening' => $h->nama_pemilik_rekening,
            'provinsi' => $h->provinsi,
            'kabupaten' => $h->kabupaten,
            'kecamatan' => $h->kecamatan,
            'desa_kelurahan' => $h->desa_kelurahan,
            'kode_pos' => $h->kode_pos,
            'alamat_lengkap' => $h->alamat_lengkap,
            'latitude' => $h->latitude,
            'longitude' => $h->longitude,
            'jumlah_kader' => (int) ($h->jumlah_kader ?? 0),
            'total_laki_laki' => (int) ($h->total_laki_laki ?? 0),
            'total_perempuan' => (int) ($h->total_perempuan ?? 0),
            'total_porsi_kecil' => (int) ($h->total_porsi_kecil ?? 0),
            'total_porsi_besar' => (int) ($h->total_porsi_besar ?? 0),
            'total_penerima' => (int) ($h->total_penerima ?? 0),
            'alergi_porsi_kecil' => (int) ($h->alergi_porsi_kecil ?? 0),
            'alergi_porsi_besar' => (int) ($h->alergi_porsi_besar ?? 0),
            'keterangan_alergi' => is_string($h->keterangan_alergi) ? $h->keterangan_alergi : json_encode($h->keterangan_alergi ?? []),
        ], true);
        $model->exists = true;

        $rincianRows = collect($h->rincian_snapshot ?: [])->map(function ($r) use ($h) {
            $rm = new RincianPenerimaManfaat();
            $rm->setRawAttributes([
                'id' => (int) ($r['id'] ?? 0),
                'kelompok_penerima_manfaat_id' => (int) $h->kelompok_penerima_manfaat_id,
                'sub_kategori' => $r['sub_kategori'] ?? '',
                'jenis_porsi' => $r['jenis_porsi'] ?? null,
                'waktu_batas_makan' => $r['waktu_batas_makan'] ?? '11:00',
                'jumlah_laki_laki' => (int) ($r['jumlah_laki_laki'] ?? 0),
                'jumlah_perempuan' => (int) ($r['jumlah_perempuan'] ?? 0),
                'total' => (int) ($r['total'] ?? 0),
            ], true);
            $rm->exists = true;
            return $rm;
        });

        $model->setRelation('rincian', $rincianRows);
        $model->setAttribute('history_berlaku_mulai', $h->berlaku_mulai instanceof Carbon ? $h->berlaku_mulai->format('Y-m-d') : $h->berlaku_mulai);
        $model->setAttribute('history_berlaku_sampai', $h->berlaku_sampai instanceof Carbon ? $h->berlaku_sampai->format('Y-m-d') : $h->berlaku_sampai);

        return $model;
    }

    /**
     * Rehidrasi model Supplier dari baris SupplierHistory.
     */
    public static function hydrateSupplier(SupplierHistory $h): Supplier
    {
        $model = new Supplier();
        $model->setRawAttributes([
            'id' => (int) $h->supplier_id,
            'unit_sppg_id' => (int) $h->unit_sppg_id,
            'is_aktif' => (bool) $h->is_aktif,
            'jenis_supplier' => $h->jenis_supplier,
            'jenis_usaha' => $h->jenis_usaha,
            'nama_usaha' => $h->nama_usaha,
            'nama_pemilik' => $h->nama_pemilik,
            'nik_pemilik' => $h->nik_pemilik,
            'no_telp' => $h->no_telp,
            'nib' => $h->nib,
            'nib_file_uuid' => $h->nib_file_uuid,
            'nama_sesuai_nib' => $h->nama_sesuai_nib,
            'npwp' => $h->npwp,
            'npwp_file_uuid' => $h->npwp_file_uuid,
            'nama_bank' => $h->nama_bank,
            'nomor_rekening' => $h->nomor_rekening,
            'nama_pemilik_rekening' => $h->nama_pemilik_rekening,
            'komoditas' => is_string($h->komoditas) ? $h->komoditas : json_encode($h->komoditas ?? []),
            'provinsi' => $h->provinsi,
            'kabupaten' => $h->kabupaten,
            'kecamatan' => $h->kecamatan,
            'kelurahan' => $h->kelurahan,
            'alamat_lengkap' => $h->alamat_lengkap,
            'kode_pos' => $h->kode_pos,
        ], true);
        $model->exists = true;
        $model->setAttribute('history_berlaku_mulai', $h->berlaku_mulai instanceof Carbon ? $h->berlaku_mulai->format('Y-m-d') : $h->berlaku_mulai);
        $model->setAttribute('history_berlaku_sampai', $h->berlaku_sampai instanceof Carbon ? $h->berlaku_sampai->format('Y-m-d') : $h->berlaku_sampai);

        return $model;
    }

    /**
     * Ambil daftar Petugas riil yang berlaku pada tanggal tertentu.
     */
    public static function petugasAsOf(int $unitId, string $date, bool $onlyActive = false): Collection
    {
        $targetDate = self::normalizeDate($date);
        $rows = PetugasHistory::where('unit_sppg_id', $unitId)
            ->effectiveOn($targetDate)
            ->orderByDesc('berlaku_mulai')
            ->orderByDesc('id')
            ->get()
            ->unique('petugas_id');

        $hydrated = $rows->map(fn ($h) => self::hydratePetugas($h));

        if ($onlyActive) {
            $hydrated = $hydrated->filter(fn ($p) => ($p->status ?? 'Aktif') === 'Aktif');
        }

        return $hydrated->sort(function ($a, $b) {
            $sa = ($a->status ?? 'Aktif') === 'Nonaktif' ? 1 : 0;
            $sb = ($b->status ?? 'Aktif') === 'Nonaktif' ? 1 : 0;
            if ($sa !== $sb) {
                return $sa <=> $sb;
            }
            if ((int) $a->urutan !== (int) $b->urutan) {
                return (int) $a->urutan <=> (int) $b->urutan;
            }
            return (int) $a->id <=> (int) $b->id;
        })->values();
    }

    /**
     * Ambil snapshot satu petugas pada tanggal tertentu (untuk presensi/penerimaan/dokumen backdated).
     */
    public static function petugasSnapshotOnDate(int $unitId, int $petugasId, string $date): ?array
    {
        $targetDate = self::normalizeDate($date);
        $hist = PetugasHistory::where('unit_sppg_id', $unitId)
            ->where('petugas_id', $petugasId)
            ->effectiveOn($targetDate)
            ->orderByDesc('berlaku_mulai')
            ->orderByDesc('id')
            ->first();

        if ($hist) {
            return $hist->snapshot_full ?: self::buildPetugasSnapshot(self::hydratePetugas($hist));
        }

        // Fallback bila transaksi mendahului tanggal awal histori
        $earliest = PetugasHistory::where('unit_sppg_id', $unitId)
            ->where('petugas_id', $petugasId)
            ->orderBy('berlaku_mulai', 'asc')
            ->orderBy('id', 'asc')
            ->first();

        if ($earliest) {
            return $earliest->snapshot_full ?: self::buildPetugasSnapshot(self::hydratePetugas($earliest));
        }

        $master = Petugas::withTrashed()->where('unit_sppg_id', $unitId)->find($petugasId);
        return $master ? self::buildPetugasSnapshot($master) : null;
    }

    /**
     * Ambil seluruh Petugas yang sempat aktif/terlibat dalam rentang tanggal + peta histori harian.
     */
    public static function petugasInRange(int $unitId, string $startDate, string $endDate, array $extraPetugasIds = []): Collection
    {
        $start = self::normalizeDate($startDate);
        $end = self::normalizeDate($endDate);

        $histories = PetugasHistory::where('unit_sppg_id', $unitId)
            ->effectiveInRange($start, $end)
            ->orderByDesc('berlaku_mulai')
            ->orderByDesc('id')
            ->get();

        // Untuk setiap petugas yang muncul dalam rentang, ambil versi terbaru yang masuk ke rentang
        $byPetugas = $histories->groupBy('petugas_id');
        $result = collect();

        foreach ($byPetugas as $pId => $vers) {
            // Prioritaskan versi yang aktif di rentang, kalau pernah nonaktif di tengah rentang tetap tampilkan orangnya
            $hasActiveInRange = $vers->contains(fn ($v) => ($v->status ?? 'Aktif') === 'Aktif');
            $chosen = $vers->first();
            if ($hasActiveInRange || in_array((int) $pId, $extraPetugasIds, true)) {
                $result->push(self::hydratePetugas($chosen));
            }
        }

        // Pastikan petugas yang punya catatan presensi di rentang tetap muncul meski histori missing/deleted
        $presentIds = $result->pluck('id')->map(fn ($id) => (int) $id)->all();
        $missingIds = array_diff(array_map('intval', $extraPetugasIds), $presentIds);
        if (!empty($missingIds)) {
            $fallbackMasters = Petugas::withTrashed()
                ->where('unit_sppg_id', $unitId)
                ->whereIn('id', $missingIds)
                ->get();
            foreach ($fallbackMasters as $fm) {
                $result->push($fm);
            }
        }

        return $result->sort(function ($a, $b) {
            $sa = ($a->status ?? 'Aktif') === 'Nonaktif' ? 1 : 0;
            $sb = ($b->status ?? 'Aktif') === 'Nonaktif' ? 1 : 0;
            if ($sa !== $sb) {
                return $sa <=> $sb;
            }
            if ((int) $a->urutan !== (int) $b->urutan) {
                return (int) $a->urutan <=> (int) $b->urutan;
            }
            return (int) $a->id <=> (int) $b->id;
        })->values();
    }

    /**
     * Ambil pejabat penanda tangan SPPG riil pada tanggal tertentu.
     */
    public static function pejabatAsOf(int $unitId, string $date): array
    {
        $list = self::petugasAsOf($unitId, $date, true);
        if ($list->isEmpty()) {
            $list = Petugas::where('unit_sppg_id', $unitId)->where('status', 'Aktif')->get();
        }

        $findByRole = function (array $keywords) use ($list) {
            return $list->first(function ($p) use ($keywords) {
                $jab = str_replace('_', ' ', strtolower((string) ($p->jabatan ?? '')));
                foreach ($keywords as $kw) {
                    if (str_contains($jab, strtolower($kw))) {
                        return true;
                    }
                }
                return false;
            });
        };

        $kepala = $findByRole(['kepala sppg']);
        $keuangan = $findByRole(['pengawas keuangan', 'plok']);
        $gizi = $findByRole(['pengawas gizi', 'ahli gizi', 'plog', 'gizi']);
        $korlap = $findByRole(['koordinator lapangan', 'asisten lapangan', 'koordinator']);

        $kepalaNama = $kepala?->nama ?? '';
        if ($kepalaNama === '') {
            $unit = \App\Models\UnitSppg::with('user:id,nama,gelar_depan,gelar_belakang')->find($unitId);
            $kepalaNama = $unit?->nama_kepala
                ?: ($unit?->user?->nama_lengkap ?: ($unit?->user?->nama ?: ''));
        }

        return [
            'kepala_sppg' => $kepalaNama,
            'pengawas_keuangan' => $keuangan?->nama ?? '',
            'pengawas_gizi' => $gizi?->nama ?? '',
            'koordinator_lapangan' => $korlap?->nama ?? '',
            'details' => [
                'kepala_sppg' => $kepala ? self::buildPetugasSnapshot($kepala) : null,
                'pengawas_keuangan' => $keuangan ? self::buildPetugasSnapshot($keuangan) : null,
                'pengawas_gizi' => $gizi ? self::buildPetugasSnapshot($gizi) : null,
                'koordinator_lapangan' => $korlap ? self::buildPetugasSnapshot($korlap) : null,
            ],
            'as_of_date' => self::normalizeDate($date),
        ];
    }

    /**
     * Ambil daftar Kelompok Penerima Manfaat riil yang berlaku pada tanggal tertentu.
     */
    public static function kpmAsOf(int $unitId, string $date, bool $onlyActive = false): Collection
    {
        $targetDate = self::normalizeDate($date);
        $rows = KelompokPenerimaManfaatHistory::where('unit_sppg_id', $unitId)
            ->effectiveOn($targetDate)
            ->orderByDesc('berlaku_mulai')
            ->orderByDesc('id')
            ->get()
            ->unique('kelompok_penerima_manfaat_id');

        $hydrated = $rows->map(fn ($h) => self::hydrateKpm($h));

        if ($onlyActive) {
            $hydrated = $hydrated->filter(fn ($k) => (bool) $k->is_aktif);
        }

        return $hydrated->sort(function ($a, $b) {
            $aa = $a->is_aktif ? 0 : 1;
            $ab = $b->is_aktif ? 0 : 1;
            if ($aa !== $ab) {
                return $aa <=> $ab;
            }
            return (int) $a->id <=> (int) $b->id;
        })->values();
    }

    /**
     * Ambil seluruh Kelompok Penerima Manfaat yang sempat aktif/terlibat dalam rentang tanggal.
     */
    public static function kpmInRange(int $unitId, string $startDate, string $endDate, array $extraKpmIds = []): Collection
    {
        $start = self::normalizeDate($startDate);
        $end = self::normalizeDate($endDate);

        $histories = KelompokPenerimaManfaatHistory::where('unit_sppg_id', $unitId)
            ->effectiveInRange($start, $end)
            ->orderByDesc('berlaku_mulai')
            ->orderByDesc('id')
            ->get();

        $byKpm = $histories->groupBy('kelompok_penerima_manfaat_id');
        $result = collect();

        foreach ($byKpm as $kId => $vers) {
            $hasActiveInRange = $vers->contains(fn ($v) => (bool) $v->is_aktif);
            $chosen = $vers->first();
            if ($hasActiveInRange || in_array((int) $kId, $extraKpmIds, true)) {
                $result->push(self::hydrateKpm($chosen));
            }
        }

        $presentIds = $result->pluck('id')->map(fn ($id) => (int) $id)->all();
        $missingIds = array_diff(array_map('intval', $extraKpmIds), $presentIds);
        if (!empty($missingIds)) {
            $fallbackMasters = KelompokPenerimaManfaat::withTrashed()
                ->with('rincian')
                ->where('unit_sppg_id', $unitId)
                ->whereIn('id', $missingIds)
                ->get();
            foreach ($fallbackMasters as $fm) {
                $result->push($fm);
            }
        }

        return $result->sort(function ($a, $b) {
            $aa = $a->is_aktif ? 0 : 1;
            $ab = $b->is_aktif ? 0 : 1;
            if ($aa !== $ab) {
                return $aa <=> $ab;
            }
            return (int) $a->id <=> (int) $b->id;
        })->values();
    }

    /**
     * Ambil snapshot KPM pada tanggal tertentu (berikut rincian kelasnya).
     */
    public static function kpmSnapshotOnDate(int $unitId, int $kpmId, string $date): ?array
    {
        $targetDate = self::normalizeDate($date);
        $hist = KelompokPenerimaManfaatHistory::where('unit_sppg_id', $unitId)
            ->where('kelompok_penerima_manfaat_id', $kpmId)
            ->effectiveOn($targetDate)
            ->orderByDesc('berlaku_mulai')
            ->orderByDesc('id')
            ->first();

        if ($hist) {
            return $hist->snapshot_full ?: self::buildKpmSnapshot(self::hydrateKpm($hist));
        }

        $earliest = KelompokPenerimaManfaatHistory::where('unit_sppg_id', $unitId)
            ->where('kelompok_penerima_manfaat_id', $kpmId)
            ->orderBy('berlaku_mulai', 'asc')
            ->orderBy('id', 'asc')
            ->first();

        if ($earliest) {
            return $earliest->snapshot_full ?: self::buildKpmSnapshot(self::hydrateKpm($earliest));
        }

        $master = KelompokPenerimaManfaat::withTrashed()->with('rincian')->where('unit_sppg_id', $unitId)->find($kpmId);
        return $master ? self::buildKpmSnapshot($master) : null;
    }

    /**
     * Ambil daftar Supplier riil yang berlaku pada tanggal tertentu.
     */
    public static function supplierAsOf(int $unitId, string $date, bool $onlyActive = false): Collection
    {
        $targetDate = self::normalizeDate($date);
        $rows = SupplierHistory::where('unit_sppg_id', $unitId)
            ->effectiveOn($targetDate)
            ->orderByDesc('berlaku_mulai')
            ->orderByDesc('id')
            ->get()
            ->unique('supplier_id');

        $hydrated = $rows->map(fn ($h) => self::hydrateSupplier($h));

        if ($onlyActive) {
            $hydrated = $hydrated->filter(fn ($s) => (bool) $s->is_aktif);
        }

        return $hydrated->sortByDesc('id')->values();
    }

    /**
     * Ambil snapshot satu Supplier pada tanggal tertentu (atau fallback ke master).
     */
    public static function supplierSnapshotOnDate(int $unitId, int $supplierId, string $date): ?array
    {
        $targetDate = self::normalizeDate($date);
        $hist = SupplierHistory::where('unit_sppg_id', $unitId)
            ->where('supplier_id', $supplierId)
            ->effectiveOn($targetDate)
            ->orderByDesc('berlaku_mulai')
            ->orderByDesc('id')
            ->first();

        if ($hist) {
            return $hist->snapshot_full ?: self::buildSupplierSnapshot(self::hydrateSupplier($hist));
        }

        $master = Supplier::withTrashed()->where('unit_sppg_id', $unitId)->find($supplierId);
        return $master ? self::buildSupplierSnapshot($master) : null;
    }
}
