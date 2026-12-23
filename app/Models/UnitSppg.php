<?php

namespace App\Models;

use App\Traits\HasTenantFiles;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class UnitSppg extends Model
{
    use HasFactory, HasTenantFiles;

    protected static function booted(): void
    {
        static::creating(function (UnitSppg $unit) {
            if (empty($unit->uuid)) {
                $unit->uuid = (string) Str::uuid();
            }
        });
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function resolveRouteBinding($value, $field = null)
    {
        $column = $field ?: $this->getRouteKeyName();

        if ($column === 'uuid' && !Str::isUuid((string) $value)) {
            return null;
        }

        return $this->where($column, $value)->first();
    }

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'unit_sppg';

    /**
     * The attributes that aren't mass assignable.
     *
     * @var array<string>|bool
     */
    protected $guarded = ['id'];

    protected $hidden = [
        'token_keamanan',
        'token_monitoring',
        'token_penerimaan',
        'old_tokens_keamanan',
        'old_tokens_monitoring',
        'old_tokens_penerimaan',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tanggal_operasional' => 'date',
            'latitude' => 'float',
            'longitude' => 'float',
            'old_tokens_keamanan' => 'array',
            'old_tokens_monitoring' => 'array',
            'old_tokens_penerimaan' => 'array',
        ];
    }

    /**
     * Get the user that owns the unit SPPG (Owner/Pendaftar).
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Semua pengguna / staf yang bertugas di Unit SPPG ini.
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class, 'unit_sppg_id');
    }

    /**
     * Semua periode operasional milik Unit SPPG ini.
     */
    public function periodes(): HasMany
    {
        return $this->hasMany(Periode::class, 'unit_sppg_id');
    }

    /**
     * Get the kelompok penerima manfaat for the unit SPPG.
     */
    public function kelompokPenerimaManfaat(): HasMany
    {
        return $this->hasMany(KelompokPenerimaManfaat::class);
    }
    /**
     * Get the setting kop dokumen for the unit SPPG.
     */
    public function settingKopDokumen(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(SettingKopDokumen::class);
    }

    /**
     * Get all petugas for the unit SPPG.
     */
    public function petugas(): HasMany
    {
        return $this->hasMany(Petugas::class, 'unit_sppg_id')->orderBy('urutan', 'asc')->orderBy('id', 'asc');
    }

    /**
     * Get all pengaturan API for the unit SPPG.
     */
    public function pengaturanApis(): HasMany
    {
        return $this->hasMany(PengaturanApi::class, 'unit_sppg_id');
    }
}
