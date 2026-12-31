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

    public const STATUS_PENERIMA_OPTIONS = [
        'Aktif',
        'Nonaktif',
    ];

    public const ALERGI_OPTIONS = [
        'Nasi/Beras',
        'Telur',
        'Telur Puyuh',
        'Daging Ayam',
        'Hati Ayam',
        'Daging Sapi',
        'Ikan',
        'Ikan Tongkol',
        'Ikan Laut',
        'Ikan Teri',
        'Ikan Asin',
        'Udang',
        'Cumi-cumi',
        'Kerang',
        'Kepiting',
        'Susu dan produk olahannya',
        'Keju',
        'Kedelai',
        'Tahu',
        'Tempe',
        'Kacang Tanah',
        'Kacang Kedelai',
        'Kacang Almond',
        'Kacang Mete',
        'Kacang Hazelnut',
        'Kacang Kenari',
        'Kacang-kacangan lainnya',
        'Gandum/Tepung Terigu',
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
            'status_penerima_options' => self::STATUS_PENERIMA_OPTIONS,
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
                ['key' => 'alergi', 'label' => 'Alergi', 'width' => 165, 'type' => 'alergi', 'options' => self::ALERGI_OPTIONS],
                ['key' => 'hpht', 'label' => 'HPHT Hari Pertama Haid Terakhir (DD-MM-YYYY)', 'width' => 240, 'type' => 'date', 'required' => true, 'mono' => true],
                ['key' => 'status_penerima', 'label' => 'Status Penerima', 'width' => 175, 'type' => 'status_penerima', 'required' => true, 'options' => self::STATUS_PENERIMA_OPTIONS, 'center' => true],
            ],
            'busui' => [
                ['key' => 'nik', 'label' => 'NIK', 'width' => 155, 'type' => 'nik', 'required' => true, 'mono' => true],
                ['key' => 'nama', 'label' => 'Nama', 'width' => 185, 'type' => 'name', 'required' => true],
                ['key' => 'tanggal_lahir', 'label' => 'Tanggal Lahir (DD-MM-YYYY)', 'width' => 175, 'type' => 'date', 'required' => true, 'mono' => true],
                ['key' => 'jenis_kelamin', 'label' => 'Jenis Kelamin (L/P)', 'width' => 135, 'type' => 'gender', 'required' => true, 'center' => true],
                ['key' => 'agama', 'label' => 'Agama', 'width' => 120, 'type' => 'agama', 'required' => true, 'options' => self::AGAMA_OPTIONS],
                ['key' => 'alergi', 'label' => 'Alergi', 'width' => 165, 'type' => 'alergi', 'options' => self::ALERGI_OPTIONS],
                ['key' => 'nama_anak', 'label' => 'Nama Lengkap Anak', 'width' => 180, 'type' => 'name', 'required' => true],
                ['key' => 'nik_anak', 'label' => 'NIK Anak', 'width' => 155, 'type' => 'nik', 'required' => true, 'mono' => true],
                ['key' => 'tanggal_lahir_anak', 'label' => 'Tanggal Lahir Anak (DD-MM-YYYY)', 'width' => 195, 'type' => 'date', 'required' => true, 'mono' => true],
                ['key' => 'status_penerima', 'label' => 'Status Penerima', 'width' => 175, 'type' => 'status_penerima', 'required' => true, 'options' => self::STATUS_PENERIMA_OPTIONS, 'center' => true],
            ],
            'balita' => [
                ['key' => 'nik', 'label' => 'NIK', 'width' => 155, 'type' => 'nik', 'required' => true, 'mono' => true],
                ['key' => 'nama', 'label' => 'Nama', 'width' => 185, 'type' => 'name', 'required' => true],
                ['key' => 'tanggal_lahir', 'label' => 'Tanggal Lahir (DD-MM-YYYY)', 'width' => 175, 'type' => 'date', 'required' => true, 'mono' => true],
                ['key' => 'jenis_kelamin', 'label' => 'Jenis Kelamin (L/P)', 'width' => 135, 'type' => 'gender', 'required' => true, 'center' => true],
                ['key' => 'agama', 'label' => 'Agama', 'width' => 120, 'type' => 'agama', 'required' => true, 'options' => self::AGAMA_OPTIONS],
                ['key' => 'alergi', 'label' => 'Alergi', 'width' => 165, 'type' => 'alergi', 'options' => self::ALERGI_OPTIONS],
                ['key' => 'nama_ibu', 'label' => 'Nama Lengkap Ibu', 'width' => 180, 'type' => 'name', 'required' => true],
                ['key' => 'nik_ibu', 'label' => 'NIK Ibu', 'width' => 155, 'type' => 'nik', 'required' => true, 'mono' => true],
                ['key' => 'status_penerima', 'label' => 'Status Penerima', 'width' => 175, 'type' => 'status_penerima', 'required' => true, 'options' => self::STATUS_PENERIMA_OPTIONS, 'center' => true],
            ],
            'kader' => [
                ['key' => 'nik', 'label' => 'NIK', 'width' => 155, 'type' => 'nik', 'required' => true, 'mono' => true],
                ['key' => 'nama', 'label' => 'Nama', 'width' => 185, 'type' => 'name', 'required' => true],
                ['key' => 'jabatan', 'label' => 'Jabatan', 'width' => 150, 'type' => 'text'],
                ['key' => 'tanggal_lahir', 'label' => 'Tanggal Lahir (DD-MM-YYYY)', 'width' => 175, 'type' => 'date', 'required' => true, 'mono' => true],
                ['key' => 'jenis_kelamin', 'label' => 'Jenis Kelamin (L/P)', 'width' => 135, 'type' => 'gender', 'required' => true, 'center' => true],
                ['key' => 'agama', 'label' => 'Agama', 'width' => 120, 'type' => 'agama', 'required' => true, 'options' => self::AGAMA_OPTIONS],
                ['key' => 'status_penerima', 'label' => 'Status Penerima', 'width' => 175, 'type' => 'status_penerima', 'required' => true, 'options' => self::STATUS_PENERIMA_OPTIONS, 'center' => true, 'locked' => true, 'default' => 'Nonaktif'],
            ],
            'guru', 'tenaga_kependidikan' => [
                ['key' => 'nik', 'label' => 'NIK', 'width' => 155, 'type' => 'nik', 'required' => true, 'mono' => true],
                ['key' => 'nip', 'label' => 'NIP', 'width' => 155, 'type' => 'digits', 'mono' => true],
                ['key' => 'nama', 'label' => 'Nama', 'width' => 185, 'type' => 'name', 'required' => true],
                ['key' => 'jabatan', 'label' => 'Jabatan', 'width' => 150, 'type' => 'text'],
                ['key' => 'tanggal_lahir', 'label' => 'Tanggal Lahir (DD-MM-YYYY)', 'width' => 175, 'type' => 'date', 'required' => true, 'mono' => true],
                ['key' => 'jenis_kelamin', 'label' => 'Jenis Kelamin (L/P)', 'width' => 135, 'type' => 'gender', 'required' => true, 'center' => true],
                ['key' => 'agama', 'label' => 'Agama', 'width' => 120, 'type' => 'agama', 'required' => true, 'options' => self::AGAMA_OPTIONS],
                ['key' => 'alergi', 'label' => 'Alergi', 'width' => 165, 'type' => 'alergi', 'options' => self::ALERGI_OPTIONS],
                ['key' => 'status_penerima', 'label' => 'Status Penerima', 'width' => 175, 'type' => 'status_penerima', 'required' => true, 'options' => self::STATUS_PENERIMA_OPTIONS, 'center' => true],
            ],
            default => [
                ['key' => 'nik', 'label' => 'NIK', 'width' => 155, 'type' => 'nik', 'required' => true, 'mono' => true],
                ['key' => 'nisn', 'label' => 'NISN', 'width' => 130, 'type' => 'digits', 'required' => true, 'mono' => true],
                ['key' => 'nama', 'label' => 'Nama', 'width' => 185, 'type' => 'name', 'required' => true],
                ['key' => 'kelas', 'label' => 'Kelas', 'width' => 130, 'type' => 'kelas', 'required' => true, 'options' => $kelasOptions, 'locked' => true, 'default' => $subKategori],
                ['key' => 'tanggal_lahir', 'label' => 'Tanggal Lahir (DD-MM-YYYY)', 'width' => 175, 'type' => 'date', 'required' => true, 'mono' => true],
                ['key' => 'jenis_kelamin', 'label' => 'Jenis Kelamin (L/P)', 'width' => 135, 'type' => 'gender', 'required' => true, 'center' => true],
                ['key' => 'agama', 'label' => 'Agama', 'width' => 120, 'type' => 'agama', 'required' => true, 'options' => self::AGAMA_OPTIONS],
                ['key' => 'alergi', 'label' => 'Alergi', 'width' => 165, 'type' => 'alergi', 'options' => self::ALERGI_OPTIONS],
                ['key' => 'nama_orang_tua', 'label' => 'Nama Orang Tua/Wali', 'width' => 185, 'type' => 'name'],
                ['key' => 'status_penerima', 'label' => 'Status Penerima', 'width' => 175, 'type' => 'status_penerima', 'required' => true, 'options' => self::STATUS_PENERIMA_OPTIONS, 'center' => true],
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
            'status_penerima',
            'nama_orang_tua',
            'hpht',
            'nama_anak',
            'nik_anak',
            'tanggal_lahir_anak',
            'nama_ibu',
            'nik_ibu',
        ];
    }

    /**
     * Tentukan jenis porsi ('Porsi Kecil' / 'Porsi Besar') dari sub-kategori BNBA.
     */
    public static function resolveJenisPorsi(string $subKategori, ?string $kategori = null): string
    {
        $sub = strtolower(trim($subKategori));
        $kat = strtoupper(trim((string) $kategori));

        if (
            str_contains($sub, 'tk ') ||
            $sub === 'tk' ||
            $sub === 'ra' ||
            $sub === 'paud' ||
            str_contains($sub, 'balita') ||
            preg_match('/^kelas\s*[123]$/i', trim($subKategori))
        ) {
            return 'Porsi Kecil';
        }

        if ($sub === 'pelajar' && in_array($kat, ['TK', 'RA', 'PAUD'], true)) {
            return 'Porsi Kecil';
        }

        return 'Porsi Besar';
    }

    /**
     * Pecah & normalkan nilai kolom alergi (mendukung multi nilai dipisah koma/titik koma/garis miring).
     *
     * @return array<int, string>
     */
    public static function parseAlergiTokens(?string $raw): array
    {
        $text = trim((string) $raw);
        if ($text === '' || in_array(strtolower($text), ['-', 'tidak ada', 'nihil', 'none', 'normal'], true)) {
            return [];
        }

        $optionMap = [];
        foreach (self::ALERGI_OPTIONS as $opt) {
            $optionMap[mb_strtolower($opt)] = $opt;
        }

        $synonymMap = [
            'nasi' => 'Nasi/Beras',
            'beras' => 'Nasi/Beras',
            'telor' => 'Telur',
            'telo' => 'Telur',
            'telur ayam' => 'Telur',
            'telor ayam' => 'Telur',
            'putih telur' => 'Telur',
            'kuning telur' => 'Telur',
            'puyuh' => 'Telur Puyuh',
            'telor puyuh' => 'Telur Puyuh',
            'ayam' => 'Daging Ayam',
            'ati' => 'Hati Ayam',
            'hati' => 'Hati Ayam',
            'ampela' => 'Hati Ayam',
            'ati ampela' => 'Hati Ayam',
            'sapi' => 'Daging Sapi',
            'beef' => 'Daging Sapi',
            'iwak' => 'Ikan',
            'lele' => 'Ikan',
            'nila' => 'Ikan',
            'patin' => 'Ikan',
            'mujair' => 'Ikan',
            'gurame' => 'Ikan',
            'bandeng' => 'Ikan',
            'tongkol' => 'Ikan Tongkol',
            'pindang' => 'Ikan Tongkol',
            'tuna' => 'Ikan Laut',
            'cakalang' => 'Ikan Laut',
            'kembung' => 'Ikan Laut',
            'salmon' => 'Ikan Laut',
            'teri' => 'Ikan Teri',
            'gereh' => 'Ikan Asin',
            'jambal' => 'Ikan Asin',
            'ebi' => 'Udang',
            'rebon' => 'Udang',
            'lobster' => 'Udang',
            'cumi' => 'Cumi-cumi',
            'cumi2' => 'Cumi-cumi',
            'sotong' => 'Cumi-cumi',
            'gurita' => 'Cumi-cumi',
            'kupang' => 'Kerang',
            'tiram' => 'Kerang',
            'rajungan' => 'Kepiting',
            'susu' => 'Susu dan produk olahannya',
            'milk' => 'Susu dan produk olahannya',
            'laktosa' => 'Susu dan produk olahannya',
            'lactose' => 'Susu dan produk olahannya',
            'dairy' => 'Susu dan produk olahannya',
            'yogurt' => 'Susu dan produk olahannya',
            'yoghurt' => 'Susu dan produk olahannya',
            'mentega' => 'Susu dan produk olahannya',
            'butter' => 'Susu dan produk olahannya',
            'susu sapi' => 'Susu dan produk olahannya',
            'cheese' => 'Keju',
            'cheddar' => 'Keju',
            'mozzarella' => 'Keju',
            'kedele' => 'Kedelai',
            'soy' => 'Kedelai',
            'soya' => 'Kedelai',
            'kecap' => 'Kedelai',
            'tofu' => 'Tahu',
            'kacang' => 'Kacang Tanah',
            'selai kacang' => 'Kacang Tanah',
            'pecel' => 'Kacang Tanah',
            'almon' => 'Kacang Almond',
            'almond' => 'Kacang Almond',
            'mete' => 'Kacang Mete',
            'mede' => 'Kacang Mete',
            'jambu mete' => 'Kacang Mete',
            'hazelnut' => 'Kacang Hazelnut',
            'kenari' => 'Kacang Kenari',
            'walnut' => 'Kacang Kenari',
            'edamame' => 'Kacang-kacangan lainnya',
            'kacang hijau' => 'Kacang-kacangan lainnya',
            'kacang merah' => 'Kacang-kacangan lainnya',
            'gluten' => 'Gandum/Tepung Terigu',
            'gandum' => 'Gandum/Tepung Terigu',
            'terigu' => 'Gandum/Tepung Terigu',
            'tepung' => 'Gandum/Tepung Terigu',
            'roti' => 'Gandum/Tepung Terigu',
            'mie' => 'Gandum/Tepung Terigu',
            'pasta' => 'Gandum/Tepung Terigu',
        ];

        // Lindungi opsi resmi yang mengandung "/" atau "dan" sebelum dipecah multi-separator
        $protected = $text;
        $placeholders = [];
        foreach (self::ALERGI_OPTIONS as $opt) {
            if (str_contains($opt, '/') || preg_match('/\s+dan\s+/i', $opt)) {
                $key = '__ALRG_' . count($placeholders) . '__';
                $replaced = str_ireplace($opt, $key, $protected);
                if ($replaced !== $protected) {
                    $placeholders[$key] = $opt;
                    $protected = $replaced;
                }
            }
        }

        $rawParts = preg_split('/(?:[,;&+|\n]+|\s+(?:dan|serta|sama|atau|dengan|dg)\s+|\s*\/\s*)/i', $protected) ?: [];
        $parts = [];
        foreach ($rawParts as $rp) {
            $rp = trim(strtr($rp, $placeholders));
            if ($rp === '' || in_array(mb_strtolower($rp), ['-', 'tidak ada', 'nihil', 'none', 'normal'], true)) {
                continue;
            }
            $rpLower = mb_strtolower($rp);
            if (!isset($optionMap[$rpLower]) && !isset($synonymMap[$rpLower]) && str_contains($rp, ' ')) {
                $words = preg_split('/\s+/', $rp) ?: [];
                $allKnown = count($words) >= 2;
                if ($allKnown) {
                    foreach ($words as $w) {
                        $wl = mb_strtolower(trim($w));
                        if (!isset($optionMap[$wl]) && !isset($synonymMap[$wl])) {
                            $allKnown = false;
                            break;
                        }
                    }
                }
                if ($allKnown) {
                    array_push($parts, ...$words);
                    continue;
                }
            }
            $parts[] = $rp;
        }

        $unique = [];
        foreach ($parts as $part) {
            $clean = trim($part);
            $clean = preg_replace('/^(alergi|pantangan|tidak\s+makan|tidak\s+boleh|tdk\s+makan|ga\s+bisa\s+makan|gabisa\s+makan|gak\s+boleh|gk\s+boleh|sensitif|intoleransi|anti)\s+/i', '', $clean) ?? $clean;
            $clean = trim($clean);
            $lower = mb_strtolower($clean);
            if ($clean === '' || in_array($lower, ['-', 'tidak ada', 'nihil', 'none', 'normal'], true)) {
                continue;
            }

            $canonical = $optionMap[$lower] ?? ($synonymMap[$lower] ?? null);
            if ($canonical === null && mb_strlen($lower) >= 3) {
                $bestOpt = null;
                $bestDist = 999;
                foreach ($optionMap as $optLower => $optOrig) {
                    $dist = levenshtein($lower, $optLower);
                    $maxDist = mb_strlen($optLower) >= 6 ? 2 : 1;
                    if ($dist <= $maxDist && $dist < $bestDist) {
                        $bestDist = $dist;
                        $bestOpt = $optOrig;
                    }
                }
                $canonical = $bestOpt;
            }

            if ($canonical === null) {
                $canonical = mb_strtoupper(mb_substr($clean, 0, 1)) . mb_substr($clean, 1);
            }
            $unique[mb_strtolower($canonical)] = $canonical;
        }

        return array_values($unique);
    }

    /**
     * Rekap otomatis data alergi dari baris BNBA ke kolom alergi KPM induk.
     * Jika BNBA masih kosong (0 baris), data alergi manual di KPM tidak ditimpa.
     *
     * @return array<string, mixed>
     */
    public static function syncAlergiToKelompok(KelompokPenerimaManfaat $kpm): array
    {
        $rows = self::query()
            ->withoutGlobalScopes()
            ->whereNull('deleted_at')
            ->where('kelompok_penerima_manfaat_id', $kpm->id)
            ->get(['sub_kategori', 'alergi']);

        if ($rows->isEmpty()) {
            return [
                'synced' => false,
                'reason' => 'empty_bnba',
                'keterangan_alergi' => $kpm->keterangan_alergi ?? [],
                'alergi_porsi_kecil' => (int) ($kpm->alergi_porsi_kecil ?? 0),
                'alergi_porsi_besar' => (int) ($kpm->alergi_porsi_besar ?? 0),
            ];
        }

        $byJenis = [];
        $uniquePersons = 0;

        foreach ($rows as $row) {
            $tokens = self::parseAlergiTokens($row->alergi);
            if (empty($tokens)) {
                continue;
            }
            $uniquePersons++;
            $porsi = self::resolveJenisPorsi((string) $row->sub_kategori, $kpm->kategori);
            $isKecil = $porsi === 'Porsi Kecil';

            foreach ($tokens as $jenis) {
                if (!isset($byJenis[$jenis])) {
                    $byJenis[$jenis] = [
                        'jenis_alergi' => $jenis,
                        'porsi_kecil' => 0,
                        'porsi_besar' => 0,
                    ];
                }
                if ($isKecil) {
                    $byJenis[$jenis]['porsi_kecil']++;
                } else {
                    $byJenis[$jenis]['porsi_besar']++;
                }
            }
        }

        $list = array_values($byJenis);
        usort($list, fn (array $a, array $b) => ($b['porsi_kecil'] + $b['porsi_besar']) <=> ($a['porsi_kecil'] + $a['porsi_besar']));

        $totalPK = array_sum(array_column($list, 'porsi_kecil'));
        $totalPB = array_sum(array_column($list, 'porsi_besar'));

        $kpm->update([
            'keterangan_alergi' => $list,
            'alergi_porsi_kecil' => $totalPK,
            'alergi_porsi_besar' => $totalPB,
        ]);

        return [
            'synced' => true,
            'unique_persons' => $uniquePersons,
            'keterangan_alergi' => $list,
            'alergi_porsi_kecil' => $totalPK,
            'alergi_porsi_besar' => $totalPB,
        ];
    }

    /**
     * Validasi 1 sel berdasarkan definisi kolom BNBA.
     */
    public static function validateCellIssue(array $col, ?string $value): ?string
    {
        $val = trim((string) $value);
        if ($val === '') {
            return !empty($col['required']) ? "{$col['label']} wajib diisi" : null;
        }

        $type = $col['type'] ?? 'text';

        if ($type === 'nik') {
            return preg_match('/^\d{16}$/', $val) ? null : 'NIK wajib 16 digit angka';
        }
        if ($type === 'digits') {
            return preg_match('/^\d+$/', $val) ? null : "{$col['label']} wajib angka";
        }
        if ($type === 'name') {
            return preg_match('/[0-9]/', $val) ? "{$col['label']} hanya boleh huruf" : null;
        }
        if ($type === 'date') {
            if (!preg_match('/^(\d{2})-(\d{2})-(\d{4})$/', $val, $m)) {
                return 'Tanggal wajib format DD-MM-YYYY';
            }
            $day = (int) $m[1];
            $month = (int) $m[2];
            $year = (int) $m[3];
            if ($year < 1900 || $year > 2100 || !checkdate($month, $day, $year)) {
                return 'Tanggal tidak valid';
            }
            return null;
        }
        if ($type === 'gender') {
            return in_array(strtoupper($val), ['L', 'P'], true) ? null : 'Jenis kelamin wajib L atau P';
        }
        if ($type === 'agama') {
            $opts = $col['options'] ?? self::AGAMA_OPTIONS;
            return in_array($val, $opts, true) ? null : 'Agama tidak sesuai daftar';
        }
        if ($type === 'status_penerima') {
            $opts = $col['options'] ?? self::STATUS_PENERIMA_OPTIONS;
            return in_array($val, $opts, true) ? null : 'Status Penerima wajib Aktif atau Nonaktif';
        }
        if ($type === 'kelas') {
            $opts = $col['options'] ?? [];
            return (empty($opts) || in_array($val, $opts, true)) ? null : 'Kelas tidak sesuai sub-kategori KPM';
        }
        if ($type === 'alergi') {
            $opts = $col['options'] ?? self::ALERGI_OPTIONS;
            $optionLowerSet = [];
            foreach ($opts as $opt) {
                $optionLowerSet[mb_strtolower($opt)] = true;
            }
            $protected = $val;
            $placeholders = [];
            foreach ($opts as $opt) {
                if (str_contains($opt, '/') || preg_match('/\s+dan\s+/i', $opt)) {
                    $key = '__ALRG_' . count($placeholders) . '__';
                    $replaced = str_ireplace($opt, $key, $protected);
                    if ($replaced !== $protected) {
                        $placeholders[$key] = $opt;
                        $protected = $replaced;
                    }
                }
            }
            $sepPattern = '/(?:[,;&+|\n]+|\s+(?:dan|serta|sama|atau|dengan|dg)\s+|\s*\/\s*)/i';
            $hasAltSep = (bool) preg_match('/(?:\s+(?:dan|serta|sama|atau|dengan|dg)\s+|[;&+|\n]+|\s*\/\s*)/i', $protected);
            $rawParts = preg_split($sepPattern, $protected) ?: [];
            $tokens = [];
            $unknown = [];
            foreach ($rawParts as $rp) {
                $rp = trim(strtr($rp, $placeholders));
                $lower = mb_strtolower($rp);
                if ($rp === '' || in_array($lower, ['-', 'tidak ada', 'nihil', 'none', 'normal'], true)) {
                    continue;
                }
                $tokens[] = $rp;
                if (!isset($optionLowerSet[$lower])) {
                    $unknown[] = $rp;
                }
            }
            $closeToStandard = [];
            foreach ($tokens as $tok) {
                $tl = mb_strtolower($tok);
                if (isset($optionLowerSet[$tl])) {
                    continue;
                }
                foreach ($opts as $opt) {
                    if (str_contains($tl, mb_strtolower($opt))) {
                        $closeToStandard[] = $tok;
                        break;
                    }
                }
            }
            if ($hasAltSep && count($tokens) >= 2) {
                return 'Gunakan koma sebagai pemisah — apakah yang dimaksud "' . implode(', ', $tokens) . '"?';
            }
            if (!empty($closeToStandard)) {
                return 'Istilah alergi "' . implode(', ', $closeToStandard) . '" belum sesuai daftar standar';
            }
            return null;
        }

        return null;
    }

    /**
     * Kumpulkan daftar data tidak valid / tidak sesuai pada kumpulan baris BNBA suatu KPM.
     *
     * @param  iterable<int, array<string, mixed>|self>  $rows
     * @return array{invalid_count: int, invalid_items: array<int, array<string, mixed>>}
     */
    public static function collectInvalidIssuesForRows(array $schema, iterable $rows, int $limit = 50): array
    {
        $sheets = $schema['sheets'] ?? [];
        $grouped = [];
        $nikCounts = [];
        foreach ($rows as $row) {
            $arr = is_array($row) ? $row : $row->toArray();
            $sub = (string) ($arr['sub_kategori'] ?? '');
            if (!isset($sheets[$sub])) {
                continue;
            }
            $grouped[$sub][] = $arr;
            $nikVal = trim((string) ($arr['nik'] ?? ''));
            if ($nikVal !== '' && !str_contains($nikVal, '*')) {
                $nikCounts[$nikVal] = ($nikCounts[$nikVal] ?? 0) + 1;
            }
        }

        $invalidCount = 0;
        $invalidItems = [];

        foreach ($sheets as $sheetName => $cols) {
            $sheetRows = $grouped[$sheetName] ?? [];
            foreach ($sheetRows as $rowIdx => $rowArr) {
                $nama = trim((string) ($rowArr['nama'] ?? '')) ?: 'Tanpa Nama';
                foreach ($cols as $col) {
                    $key = $col['key'];
                    $valStr = isset($rowArr[$key]) ? trim((string) $rowArr[$key]) : '';
                    $issue = self::validateCellIssue($col, $valStr);
                    if ($issue === null && $key === 'nik' && $valStr !== '' && !str_contains($valStr, '*') && ($nikCounts[$valStr] ?? 0) > 1) {
                        $issue = 'NIK duplikat / sama dengan baris lain';
                    }
                    if ($issue !== null) {
                        $invalidCount++;
                        if (count($invalidItems) < $limit) {
                            $invalidItems[] = [
                                'sheet' => $sheetName,
                                'row_idx' => $rowIdx,
                                'row_number' => $rowIdx + 1,
                                'row_uid' => $rowArr['uid'] ?? null,
                                'nama' => $nama,
                                'col_key' => $key,
                                'col_label' => $col['label'],
                                'value' => $rowArr[$key] ?? '',
                                'message' => $issue,
                            ];
                        }
                    }
                }
            }
        }

        return [
            'invalid_count' => $invalidCount,
            'invalid_items' => $invalidItems,
        ];
    }
}
