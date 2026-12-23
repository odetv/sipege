<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

class PengaturanLayanan extends Model
{
    use HasFactory;

    private const SECRET_KEYS = ['password', 'secret_access_key', 'client_secret'];

    protected $table = 'pengaturan_layanans';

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
     * Helper cepat untuk mengambil konfigurasi layanan berdasarkan kategori (storage, mail)
     */
    public static function getKategori(string $kategori): ?self
    {
        try {
            if (!\Illuminate\Support\Facades\Schema::hasTable('pengaturan_layanans')) {
                return null;
            }

            return static::where('kategori', $kategori)->first();
        } catch (\Throwable) {
            return null;
        }
    }
}
