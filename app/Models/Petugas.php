<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use App\Traits\HasTenantFiles;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Petugas extends Model
{
    use HasFactory, BelongsToTenant, HasTenantFiles, SoftDeletes;

    public const JABATAN_KEPALA_SPPG = 'Kepala SPPG';
    public const JABATAN_PENGAWAS_KEUANGAN = 'Pengawas Keuangan';
    public const JABATAN_PENGAWAS_GIZI = 'Pengawas Gizi';
    public const JABATAN_ADMIN = 'Admin';
    public const JABATAN_KOORDINATOR = 'Koordinator';
    public const JABATAN_KOORDINATOR_LAPANGAN = 'Koordinator Lapangan';
    public const JABATAN_CHEF = 'Chef';
    public const JABATAN_PERSIAPAN = 'Persiapan';
    public const JABATAN_PENGOLAHAN = 'Pengolahan';
    public const JABATAN_PEMORSIAN = 'Pemorsian';
    public const JABATAN_PENGEMUDI = 'Pengemudi';
    public const JABATAN_CUCI_OMPRENG = 'Cuci Ompreng';
    public const JABATAN_KEBERSIHAN = 'Kebersihan';
    public const JABATAN_KEAMANAN = 'Keamanan';

    public const JABATAN_LIST = [
        self::JABATAN_KEPALA_SPPG => self::JABATAN_KEPALA_SPPG,
        self::JABATAN_PENGAWAS_KEUANGAN => self::JABATAN_PENGAWAS_KEUANGAN,
        self::JABATAN_PENGAWAS_GIZI => self::JABATAN_PENGAWAS_GIZI,
        self::JABATAN_ADMIN => self::JABATAN_ADMIN,
        self::JABATAN_KOORDINATOR => self::JABATAN_KOORDINATOR,
        self::JABATAN_KOORDINATOR_LAPANGAN => self::JABATAN_KOORDINATOR_LAPANGAN,
        self::JABATAN_CHEF => self::JABATAN_CHEF,
        self::JABATAN_PERSIAPAN => self::JABATAN_PERSIAPAN,
        self::JABATAN_PENGOLAHAN => self::JABATAN_PENGOLAHAN,
        self::JABATAN_PEMORSIAN => self::JABATAN_PEMORSIAN,
        self::JABATAN_PENGEMUDI => self::JABATAN_PENGEMUDI,
        self::JABATAN_CUCI_OMPRENG => self::JABATAN_CUCI_OMPRENG,
        self::JABATAN_KEBERSIHAN => self::JABATAN_KEBERSIHAN,
        self::JABATAN_KEAMANAN => self::JABATAN_KEAMANAN,
    ];

    /**
     * Normalisasi penamaan jabatan lama/snake_case menjadi salah satu dari 14 jabatan kanonik.
     */
    public static function normalizeJabatan(?string $raw): string
    {
        $clean = trim((string) $raw);
        if ($clean === '') {
            return '';
        }

        if (isset(self::JABATAN_LIST[$clean])) {
            return self::JABATAN_LIST[$clean];
        }

        $norm = trim((string) preg_replace('/\s+/', ' ', str_replace('_', ' ', strtolower($clean))));

        return match (true) {
            str_contains($norm, 'kepala sppg') => self::JABATAN_KEPALA_SPPG,
            str_contains($norm, 'pengawas keuangan') || str_contains($norm, 'plok') => self::JABATAN_PENGAWAS_KEUANGAN,
            str_contains($norm, 'pengawas gizi') || str_contains($norm, 'plog') => self::JABATAN_PENGAWAS_GIZI,
            str_contains($norm, 'koordinator lapangan') || str_contains($norm, 'asisten lapangan') || $norm === 'aslap' => self::JABATAN_KOORDINATOR_LAPANGAN,
            $norm === 'koordinator' => self::JABATAN_KOORDINATOR,
            preg_match('/\badmin\b/', $norm) === 1 => self::JABATAN_ADMIN,
            str_contains($norm, 'chef') || str_contains($norm, 'koki') || str_contains($norm, 'juru masak') => self::JABATAN_CHEF,
            str_contains($norm, 'persiapan') => self::JABATAN_PERSIAPAN,
            str_contains($norm, 'pengolahan') => self::JABATAN_PENGOLAHAN,
            str_contains($norm, 'pemorsian') => self::JABATAN_PEMORSIAN,
            str_contains($norm, 'pengemudi') || str_contains($norm, 'driver') || str_contains($norm, 'sopir') => self::JABATAN_PENGEMUDI,
            str_contains($norm, 'cuci') || str_contains($norm, 'ompreng') => self::JABATAN_CUCI_OMPRENG,
            str_contains($norm, 'kebersihan') => self::JABATAN_KEBERSIHAN,
            str_contains($norm, 'keamanan') || str_contains($norm, 'satpam') || str_contains($norm, 'security') => self::JABATAN_KEAMANAN,
            default => $clean,
        };
    }

    protected $table = 'petugas';

    protected $guarded = ['id'];

    protected $appends = ['umur'];

    protected function casts(): array
    {
        return [
            'urutan' => 'integer',
            'tanggal_lahir' => 'date',
            'tanggal_mulai_aktif' => 'date:Y-m-d',
            'tanggal_nonaktif' => 'date:Y-m-d',
            'gaji_harian_bgn' => 'integer',
            'bonus_harian_mitra' => 'integer',
            'iuran_bpjs_tk' => 'integer',
        ];
    }

    /**
     * Relasi ke Unit SPPG
     */
    public function unitSppg(): BelongsTo
    {
        return $this->belongsTo(UnitSppg::class, 'unit_sppg_id');
    }

    public function histories(): HasMany
    {
        return $this->hasMany(PetugasHistory::class, 'petugas_id')
            ->orderByDesc('berlaku_mulai')
            ->orderByDesc('id');
    }

    /**
     * Accessor untuk menghitung umur petugas berdasarkan tanggal lahir
     */
    protected function umur(): Attribute
    {
        return Attribute::make(
            get: function () {
                if (! $this->tanggal_lahir) {
                    return null;
                }

                return Carbon::parse($this->tanggal_lahir)->age;
            }
        );
    }
}
