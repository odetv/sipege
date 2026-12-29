<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class BnbaPenerimaManfaat extends Model
{
    use HasFactory, BelongsToTenant, SoftDeletes;

    protected $table = 'bnba_penerima_manfaat';

    protected $guarded = ['id'];

    public const AGAMA_OPTIONS = [
        'Islam',
        'Kristen',
        'Katolik',
        'Hindu',
        'Buddha',
        'Konghucu',
    ];

    protected static function booted(): void
    {
        static::creating(function ($model) {
            if (empty($model->uid)) {
                $model->uid = (string) Str::uuid();
            }
        });
    }

    protected function casts(): array
    {
        return [
            'urutan' => 'integer',
            'version' => 'integer',
        ];
    }

    public function kelompok(): BelongsTo
    {
        return $this->belongsTo(KelompokPenerimaManfaat::class, 'kelompok_penerima_manfaat_id');
    }

    public function unitSppg(): BelongsTo
    {
        return $this->belongsTo(UnitSppg::class, 'unit_sppg_id');
    }

    /**
     * Tentukan tipe satuan (pendidikan vs posyandu) dari kategori KPM.
     */
    public static function resolveSatuanType(?string $kategori): string
    {
        $kat = mb_strtolower(trim((string) $kategori));
        if (str_contains($kat, 'posyandu') || str_contains($kat, 'b3')) {
            return 'posyandu';
        }
        return 'pendidikan';
    }

    /**
     * Cek apakah sub_kategori termasuk kategori non-peserta-didik.
     */
    public static function detectSubKategoriKind(string $subKategori): string
    {
        $s = mb_strtolower(trim($subKategori));
        if (str_contains($s, 'tenaga') || str_contains($s, 'tendik') || str_contains($s, 'kependidikan')) {
            return 'tenaga_kependidikan';
        }
        if (str_contains($s, 'guru')) {
            return 'guru';
        }
        if (str_contains($s, 'bumil') || str_contains($s, 'hamil')) {
            return 'bumil';
        }
        if (str_contains($s, 'busui') || str_contains($s, 'menyusui')) {
            return 'busui';
        }
        if (str_contains($s, 'balita') || str_contains($s, 'batita')) {
            return 'balita';
        }
        if (str_contains($s, 'kader')) {
            return 'kader';
        }
        return 'peserta_didik';
    }

    /**
     * Bangun skema sheet dinamis sesuai sub_kategori yang terdaftar di KPM.
     */
    public static function getSchemaForKelompok(KelompokPenerimaManfaat $kpm): array
    {
        $satuanType = self::resolveSatuanType($kpm->kategori);
        $rincianList = $kpm->relationLoaded('rincian')
            ? $kpm->rincian
            : $kpm->rincian()->orderBy('id')->get();

        $subKategoris = $rincianList
            ->pluck('sub_kategori')
            ->map(fn ($v) => trim((string) $v))
            ->filter()
            ->unique()
            ->values()
            ->all();

        if ($satuanType === 'posyandu' && (int) $kpm->jumlah_kader > 0) {
            $hasKader = collect($subKategoris)->contains(
                fn ($s) => self::detectSubKategoriKind($s) === 'kader'
            );
            if (!$hasKader) {
                $subKategoris[] = 'Kader';
            }
        }

        // Fallback jika KPM belum memiliki rincian sama sekali
        if (empty($subKategoris)) {
            $subKategoris = $satuanType === 'posyandu'
                ? ['Ibu Hamil', 'Ibu Menyusui', 'Anak Balita (6-59 bulan)', 'Kader']
                : ['Peserta Didik', 'Guru', 'Tenaga Kependidikan'];
        }

        // Urutkan sheet: peserta didik (kelas terendah -> terbesar), lalu Guru, lalu Tendik / Kader terakhir
        $subKategoris = self::sortSubKategoris($subKategoris);

        // Opsi dropdown Kelas diambil dari sub-kategori peserta didik di KPM tersebut
        $kelasOptions = array_values(array_filter(
            $subKategoris,
            fn ($s) => self::detectSubKategoriKind($s) === 'peserta_didik'
        ));

        $rincianMap = $rincianList->mapWithKeys(function ($item) {
            return [trim((string) $item->sub_kategori) => (int) $item->total];
        });

        $targetsBySheet = [];
        $sheets = [];
        foreach ($subKategoris as $subKat) {
            $sheets[$subKat] = self::getColumnsForSubKategori($subKat, $kelasOptions);
            if ($rincianMap->has($subKat)) {
                $targetsBySheet[$subKat] = (int) $rincianMap->get($subKat);
            } elseif (self::detectSubKategoriKind($subKat) === 'kader') {
                $targetsBySheet[$subKat] = (int) $kpm->jumlah_kader;
            } else {
                $targetsBySheet[$subKat] = 0;
            }
        }

        return [
            'satuan_label' => $satuanType === 'posyandu' ? 'Satuan Posyandu' : 'Satuan Pendidikan',
            'agama_options' => self::AGAMA_OPTIONS,
            'kelas_options' => $kelasOptions,
            'targets_by_sheet' => $targetsBySheet,
            'sheets' => $sheets,
        ];
    }

    /**
     * Definisi kolom untuk setiap jenis sub-kategori.
     */
    public static function getColumnsForSubKategori(string $subKategori, array $kelasOptions = []): array
    {
        $kind = self::detectSubKategoriKind($subKategori);

        return match ($kind) {
            'bumil' => [
                ['key' => 'nik', 'label' => 'NIK', 'width' => 155, 'type' => 'nik', 'required' => true, 'mono' => true],
                ['key' => 'nama', 'label' => 'Nama', 'width' => 185, 'type' => 'name', 'required' => true],
                ['key' => 'tanggal_lahir', 'label' => 'Tanggal Lahir (DD-MM-YYYY)', 'width' => 175, 'type' => 'date', 'required' => true, 'mono' => true],
                ['key' => 'jenis_kelamin', 'label' => 'Jenis Kelamin (L/P)', 'width' => 135, 'type' => 'gender', 'required' => true, 'center' => true],
                ['key' => 'agama', 'label' => 'Agama', 'width' => 120, 'type' => 'agama', 'required' => true, 'options' => self::AGAMA_OPTIONS],
                ['key' => 'alergi', 'label' => 'Alergi', 'width' => 140, 'type' => 'text'],
                ['key' => 'hpht', 'label' => 'HPHT Hari Pertama Haid Terakhir (DD-MM-YYYY)', 'width' => 240, 'type' => 'date', 'required' => true, 'mono' => true],
            ],
            'busui' => [
                ['key' => 'nik', 'label' => 'NIK', 'width' => 155, 'type' => 'nik', 'required' => true, 'mono' => true],
                ['key' => 'nama', 'label' => 'Nama', 'width' => 185, 'type' => 'name', 'required' => true],
                ['key' => 'tanggal_lahir', 'label' => 'Tanggal Lahir (DD-MM-YYYY)', 'width' => 175, 'type' => 'date', 'required' => true, 'mono' => true],
                ['key' => 'jenis_kelamin', 'label' => 'Jenis Kelamin (L/P)', 'width' => 135, 'type' => 'gender', 'required' => true, 'center' => true],
                ['key' => 'agama', 'label' => 'Agama', 'width' => 120, 'type' => 'agama', 'required' => true, 'options' => self::AGAMA_OPTIONS],
                ['key' => 'alergi', 'label' => 'Alergi', 'width' => 140, 'type' => 'text'],
                ['key' => 'nama_anak', 'label' => 'Nama Lengkap Anak', 'width' => 180, 'type' => 'name', 'required' => true],
                ['key' => 'nik_anak', 'label' => 'NIK Anak', 'width' => 155, 'type' => 'nik', 'required' => true, 'mono' => true],
                ['key' => 'tanggal_lahir_anak', 'label' => 'Tanggal Lahir Anak (DD-MM-YYYY)', 'width' => 195, 'type' => 'date', 'required' => true, 'mono' => true],
            ],
            'balita' => [
                ['key' => 'nik', 'label' => 'NIK', 'width' => 155, 'type' => 'nik', 'required' => true, 'mono' => true],
                ['key' => 'nama', 'label' => 'Nama', 'width' => 185, 'type' => 'name', 'required' => true],
                ['key' => 'tanggal_lahir', 'label' => 'Tanggal Lahir (DD-MM-YYYY)', 'width' => 175, 'type' => 'date', 'required' => true, 'mono' => true],
                ['key' => 'jenis_kelamin', 'label' => 'Jenis Kelamin (L/P)', 'width' => 135, 'type' => 'gender', 'required' => true, 'center' => true],
                ['key' => 'agama', 'label' => 'Agama', 'width' => 120, 'type' => 'agama', 'required' => true, 'options' => self::AGAMA_OPTIONS],
                ['key' => 'alergi', 'label' => 'Alergi', 'width' => 140, 'type' => 'text'],
                ['key' => 'nama_ibu', 'label' => 'Nama Lengkap Ibu', 'width' => 180, 'type' => 'name', 'required' => true],
                ['key' => 'nik_ibu', 'label' => 'NIK Ibu', 'width' => 155, 'type' => 'nik', 'required' => true, 'mono' => true],
            ],
            'kader' => [
                ['key' => 'nik', 'label' => 'NIK', 'width' => 155, 'type' => 'nik', 'required' => true, 'mono' => true],
                ['key' => 'nama', 'label' => 'Nama', 'width' => 185, 'type' => 'name', 'required' => true],
                ['key' => 'jabatan', 'label' => 'Jabatan', 'width' => 150, 'type' => 'text'],
                ['key' => 'tanggal_lahir', 'label' => 'Tanggal Lahir (DD-MM-YYYY)', 'width' => 175, 'type' => 'date', 'required' => true, 'mono' => true],
                ['key' => 'jenis_kelamin', 'label' => 'Jenis Kelamin (L/P)', 'width' => 135, 'type' => 'gender', 'required' => true, 'center' => true],
                ['key' => 'agama', 'label' => 'Agama', 'width' => 120, 'type' => 'agama', 'required' => true, 'options' => self::AGAMA_OPTIONS],
            ],
            'guru', 'tenaga_kependidikan' => [
                ['key' => 'nik', 'label' => 'NIK', 'width' => 155, 'type' => 'nik', 'required' => true, 'mono' => true],
                ['key' => 'nip', 'label' => 'NIP', 'width' => 155, 'type' => 'digits', 'mono' => true],
                ['key' => 'nama', 'label' => 'Nama', 'width' => 185, 'type' => 'name', 'required' => true],
                ['key' => 'jabatan', 'label' => 'Jabatan', 'width' => 150, 'type' => 'text'],
                ['key' => 'tanggal_lahir', 'label' => 'Tanggal Lahir (DD-MM-YYYY)', 'width' => 175, 'type' => 'date', 'required' => true, 'mono' => true],
                ['key' => 'jenis_kelamin', 'label' => 'Jenis Kelamin (L/P)', 'width' => 135, 'type' => 'gender', 'required' => true, 'center' => true],
                ['key' => 'agama', 'label' => 'Agama', 'width' => 120, 'type' => 'agama', 'required' => true, 'options' => self::AGAMA_OPTIONS],
                ['key' => 'alergi', 'label' => 'Alergi', 'width' => 140, 'type' => 'text'],
            ],
            default => [
                ['key' => 'nik', 'label' => 'NIK', 'width' => 155, 'type' => 'nik', 'required' => true, 'mono' => true],
                ['key' => 'nisn', 'label' => 'NISN', 'width' => 130, 'type' => 'digits', 'required' => true, 'mono' => true],
                ['key' => 'nama', 'label' => 'Nama', 'width' => 185, 'type' => 'name', 'required' => true],
                ['key' => 'kelas', 'label' => 'Kelas', 'width' => 130, 'type' => 'kelas', 'required' => true, 'options' => $kelasOptions],
                ['key' => 'tanggal_lahir', 'label' => 'Tanggal Lahir (DD-MM-YYYY)', 'width' => 175, 'type' => 'date', 'required' => true, 'mono' => true],
                ['key' => 'jenis_kelamin', 'label' => 'Jenis Kelamin (L/P)', 'width' => 135, 'type' => 'gender', 'required' => true, 'center' => true],
                ['key' => 'agama', 'label' => 'Agama', 'width' => 120, 'type' => 'agama', 'required' => true, 'options' => self::AGAMA_OPTIONS],
                ['key' => 'alergi', 'label' => 'Alergi', 'width' => 140, 'type' => 'text'],
                ['key' => 'nama_orang_tua', 'label' => 'Nama Orang Tua/Wali', 'width' => 185, 'type' => 'name'],
            ],
        };
    }

    /**
     * Urutkan sub-kategori secara rapi:
     * - Pendidikan: kelas/tingkat terendah ke terbesar (Kelas 1..12, TK A/B), lalu Guru, lalu Tendik
     * - Posyandu: Bumil -> Busui -> Balita -> Kader
     */
    public static function sortSubKategoris(array $subKategoris): array
    {
        $priorityMap = [
            'peserta_didik' => 1,
            'bumil' => 1,
            'busui' => 2,
            'balita' => 3,
            'guru' => 4,
            'tenaga_kependidikan' => 5,
            'kader' => 6,
        ];

        usort($subKategoris, function (string $a, string $b) use ($priorityMap) {
            $kindA = self::detectSubKategoriKind($a);
            $kindB = self::detectSubKategoriKind($b);

            $prioA = $priorityMap[$kindA] ?? 99;
            $prioB = $priorityMap[$kindB] ?? 99;

            if ($prioA !== $prioB) {
                return $prioA <=> $prioB;
            }

            // Jika sama-sama peserta_didik, urutkan angka kelas secara natural (1, 2, ..., 10, 11, 12)
            if (preg_match('/(\d+)/', $a, $mA) && preg_match('/(\d+)/', $b, $mB)) {
                $numA = (int) $mA[1];
                $numB = (int) $mB[1];
                if ($numA !== $numB) {
                    return $numA <=> $numB;
                }
            }

            return strnatcasecmp($a, $b);
        });

        return array_values($subKategoris);
    }

    /**
     * Daftar semua kolom yang diizinkan untuk disimpan.
     */
    public static function allowedDataColumns(): array
    {
        return [
            'nik',
            'nisn',
            'nip',
            'nama',
            'kelas',
            'jabatan',
            'tanggal_lahir',
            'jenis_kelamin',
            'agama',
            'alergi',
            'nama_orang_tua',
            'hpht',
            'nama_anak',
            'nik_anak',
            'tanggal_lahir_anak',
            'nama_ibu',
            'nik_ibu',
        ];
    }
}
