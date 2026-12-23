<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Crypt;

class PengaturanApi extends Model
{
    use HasFactory;

    protected $table = 'pengaturan_apis';

    protected $hidden = ['api_key'];

    protected $fillable = [
        'unit_sppg_id',
        'provider',
        'api_key',
        'model',
        'is_active',
        'status_koneksi',
        'last_tested_at',
        'pesan_koneksi',
        'extra_config',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'last_tested_at' => 'datetime',
        'extra_config' => 'array',
    ];

    /**
     * Enkripsi api_key saat disimpan di database dengan dukungan baca transparan nilai legacy.
     */
    protected function apiKey(): Attribute
    {
        return Attribute::make(
            get: function ($value) {
                $raw = (string) ($value ?? '');
                if ($raw === '') {
                    return '';
                }
                try {
                    return Crypt::decryptString($raw);
                } catch (\Throwable) {
                    return $raw;
                }
            },
            set: function ($value) {
                $clean = trim((string) ($value ?? ''));
                if ($clean === '') {
                    return '';
                }
                return Crypt::encryptString($clean);
            },
        );
    }

    public function unitSppg(): BelongsTo
    {
        return $this->belongsTo(UnitSppg::class, 'unit_sppg_id');
    }
}
