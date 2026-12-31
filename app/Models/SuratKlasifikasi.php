<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

class SuratKlasifikasi extends Model
{
    use HasFactory, BelongsToTenant;

    protected $table = 'surat_klasifikasis';

    protected $guarded = ['id'];

    protected $casts = [
        'unit_sppg_id' => 'integer',
        'is_default' => 'boolean',
        'is_aktif' => 'boolean',
        'urutan' => 'integer',
    ];

    public const DEFAULT_FORMAT_NOMOR = '{NO}/{KLASIFIKASI}/{JENIS_SURAT}/{SINGKATAN_SPPG}/{BULAN_ROMAWI}/{TAHUN}';

    public const DEFAULT_KLASIFIKASIS = [
        ['kode' => 'UND', 'nama' => 'Undangan', 'urutan' => 1, 'is_default' => true],
        ['kode' => 'PMH', 'nama' => 'Permohonan', 'urutan' => 2, 'is_default' => false],
        ['kode' => 'PBT', 'nama' => 'Pemberitahuan', 'urutan' => 3, 'is_default' => false],
        ['kode' => 'ST', 'nama' => 'Surat Tugas', 'urutan' => 4, 'is_default' => false],
        ['kode' => 'SK', 'nama' => 'Surat Keputusan (SK)', 'urutan' => 5, 'is_default' => false],
        ['kode' => 'KET', 'nama' => 'Surat Keterangan', 'urutan' => 6, 'is_default' => false],
        ['kode' => 'BA', 'nama' => 'Berita Acara', 'urutan' => 7, 'is_default' => false],
        ['kode' => 'UM', 'nama' => 'Umum / Lainnya', 'urutan' => 8, 'is_default' => false],
    ];

    public function unitSppg(): BelongsTo
    {
        return $this->belongsTo(UnitSppg::class, 'unit_sppg_id');
    }

    /**
     * Pastikan unit SPPG memiliki daftar klasifikasi surat bawaan jika belum pernah diisi.
     */
    public static function ensureDefaultsForUnit(?int $unitId): Collection
    {
        if (!$unitId) {
            return collect();
        }

        $existing = self::where('unit_sppg_id', $unitId)
            ->orderBy('urutan')
            ->orderBy('id')
            ->get();

        if ($existing->isNotEmpty()) {
            return $existing;
        }

        foreach (self::DEFAULT_KLASIFIKASIS as $row) {
            self::firstOrCreate(
                [
                    'unit_sppg_id' => $unitId,
                    'kode' => $row['kode'],
                ],
                [
                    'nama' => $row['nama'],
                    'format_nomor' => self::DEFAULT_FORMAT_NOMOR,
                    'is_default' => $row['is_default'],
                    'is_aktif' => true,
                    'urutan' => $row['urutan'],
                ],
            );
        }

        return self::where('unit_sppg_id', $unitId)
            ->orderBy('urutan')
            ->orderBy('id')
            ->get();
    }
}
