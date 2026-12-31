<?php

namespace App\Models;

use App\Support\SchemaCache;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;

class PengaturanLayanan extends Model
{
    use HasFactory;

    private const SECRET_KEYS = ['password', 'secret_access_key', 'client_secret'];

    /** @var array<string, self|null> */
    private static array $kategoriMemory = [];

    private static bool $dbFailedThisRequest = false;

    protected $table = 'pengaturan_layanans';

    protected static function booted(): void
    {
        static::saved(function (self $model): void {
            if (!empty($model->kategori)) {
                self::forgetKategoriCache((string) $model->kategori);
            }
        });

        static::deleted(function (self $model): void {
            if (!empty($model->kategori)) {
                self::forgetKategoriCache((string) $model->kategori);
            }
        });
    }

    protected $hidden = ['konfigurasi'];

    protected $fillable = [
        'kategori',
        'driver',
        'konfigurasi',
        'is_active',
        'status_koneksi',
        'last_tested_at',
        'pesan_koneksi',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'last_tested_at' => 'datetime',
    ];

    /**
     * Enkripsi/dekripsi otomatis sub-kunci rahasia dalam JSON konfigurasi.
     */
    protected function konfigurasi(): Attribute
    {
        return Attribute::make(
            get: function ($value) {
                $decoded = is_array($value) ? $value : json_decode((string) ($value ?? '[]'), true);
                if (!is_array($decoded)) {
                    return [];
                }
                return self::transformSecrets($decoded, false);
            },
            set: function ($value) {
                $arr = is_array($value) ? $value : [];
                $encrypted = self::transformSecrets($arr, true);
                return json_encode($encrypted, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
            },
        );
    }

    private static function transformSecrets(array $data, bool $encrypt): array
    {
        foreach ($data as $key => $val) {
            if (is_array($val)) {
                $data[$key] = self::transformSecrets($val, $encrypt);
                continue;
            }
            if (!in_array((string) $key, self::SECRET_KEYS, true) || !is_string($val) || $val === '') {
                continue;
            }
            if ($encrypt) {
                $data[$key] = str_starts_with($val, 'enc:') ? $val : 'enc:' . Crypt::encryptString($val);
            } elseif (str_starts_with($val, 'enc:')) {
                try {
                    $data[$key] = Crypt::decryptString(substr($val, 4));
                } catch (\Throwable) {
                    $data[$key] = '';
                }
            }
        }

        return $data;
    }

    /**
     * Helper cepat & ter-cache untuk mengambil konfigurasi layanan berdasarkan kategori (storage, mail, dll.).
     */
    public static function getKategori(string $kategori): ?self
    {
        if (self::$dbFailedThisRequest) {
            return null;
        }

        $sig = SchemaCache::connectionSignature();
        $memKey = "{$sig}:{$kategori}";

        if (array_key_exists($memKey, self::$kategoriMemory)) {
            return self::$kategoriMemory[$memKey];
        }

        try {
            if (app()->runningUnitTests()) {
                if (!SchemaCache::hasTable('pengaturan_layanans')) {
                    return null;
                }
                return static::where('kategori', $kategori)->first();
            }

            $attributes = Cache::remember("pengaturan_layanan_v1_{$sig}_{$kategori}", 1800, function () use ($kategori) {
                if (!SchemaCache::hasTable('pengaturan_layanans')) {
                    return null;
                }

                $found = static::where('kategori', $kategori)->first();

                return $found ? $found->getAttributes() : null;
            });

            if (is_array($attributes) && !empty($attributes)) {
                $hydrated = new static();
                $hydrated->setRawAttributes($attributes, true);
                $hydrated->exists = true;
                self::$kategoriMemory[$memKey] = $hydrated;
            } else {
                self::$kategoriMemory[$memKey] = null;
            }

            return self::$kategoriMemory[$memKey];
        } catch (\Throwable) {
            self::$dbFailedThisRequest = true;
            return null;
        }
    }

    public static function forgetKategoriCache(?string $kategori = null): void
    {
        $sig = SchemaCache::connectionSignature();
        if ($kategori !== null) {
            unset(self::$kategoriMemory["{$sig}:{$kategori}"]);
            Cache::forget("pengaturan_layanan_v1_{$sig}_{$kategori}");
            return;
        }

        self::$kategoriMemory = [];
    }

    public static function flushMemory(): void
    {
        self::$kategoriMemory = [];
        self::$dbFailedThisRequest = false;
    }
}
