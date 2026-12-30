<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class KelompokPenerimaManfaat extends Model
{
    use HasFactory, BelongsToTenant, SoftDeletes;

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'kelompok_penerima_manfaat';

    /**
     * The attributes that aren't mass assignable.
     *
     * @var array<string>|bool
     */
    protected $guarded = ['id'];

    /**
     * The "booted" method of the model.
     */
    protected static function booted(): void
    {
        static::creating(function ($model) {
            if (empty($model->uid)) {
                $model->uid = (string) Str::uuid();
            }
        });
    }

    /**
     * Get the route key for the model.
     */
    public function getRouteKeyName(): string
    {
        return 'uid';
    }

    /**
     * Resolve route binding dengan aman untuk UUID, numeric ID, maupun nilai tidak valid.
     */
    public function resolveRouteBinding($value, $field = null)
    {
        if ($field) {
            if ($field === 'uid' && !Str::isUuid((string) $value)) {
                return null;
            }
            return $this->where($field, $value)->first();
        }

        if (Str::isUuid((string) $value)) {
            return $this->where('uid', $value)->first();
        }

        if (ctype_digit((string) $value)) {
            return $this->where('id', (int) $value)->first();
        }

        return null;
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_aktif' => 'boolean',
            'latitude' => 'float',
            'longitude' => 'float',
            'jumlah_kader' => 'integer',
            'total_laki_laki' => 'integer',
            'total_perempuan' => 'integer',
            'total_penerima' => 'integer',
            'total_porsi_kecil' => 'integer',
            'total_porsi_besar' => 'integer',
            'alergi_porsi_kecil' => 'integer',
            'alergi_porsi_besar' => 'integer',
            'keterangan_alergi' => 'array',
        ];
    }

    /**
     * Scope untuk kelompok yang aktif.
     */
    public function scopeAktif($query)
    {
        return $query->where('is_aktif', true);
    }

    /**
     * Get the unit SPPG that owns the kelompok.
     */
    public function unitSppg(): BelongsTo
    {
        return $this->belongsTo(UnitSppg::class);
    }

    /**
     * Get the rincian penerima manfaat for the kelompok.
     */
    public function rincian(): HasMany
    {
        return $this->hasMany(RincianPenerimaManfaat::class);
    }

    public function histories(): HasMany
    {
        return $this->hasMany(KelompokPenerimaManfaatHistory::class, 'kelompok_penerima_manfaat_id')
            ->orderByDesc('berlaku_mulai')
            ->orderByDesc('id');
    }

    public function bnbaPenerimaManfaat(): HasMany
    {
        return $this->hasMany(BnbaPenerimaManfaat::class, 'kelompok_penerima_manfaat_id')
            ->orderBy('urutan')
            ->orderBy('id');
    }

    public function bnbaShareLinks(): HasMany
    {
        return $this->hasMany(KpmBnbaShareLink::class, 'kelompok_penerima_manfaat_id')
            ->orderByDesc('id');
    }

    /**
     * Get list of kelompok for a unit.
     */
    public static function getCachedListForUnit(?int $unitId, bool $onlyActive = true)
    {
        if (!$unitId) {
            return collect();
        }
        $query = static::where('unit_sppg_id', $unitId)->with('rincian')->orderBy('is_aktif', 'desc')->orderBy('id', 'asc');
        if ($onlyActive) {
            $query->where('is_aktif', true);
        }
        return $query->get();
    }

    /**
     * Invalidate cached list for a unit.
     */
    public static function clearUnitCache(?int $unitId): void
    {
        if ($unitId) {
            \App\Http\Middleware\HandleInertiaRequests::forgetUnitCache($unitId, 'kpm_spk_warn');
            \App\Http\Middleware\HandleInertiaRequests::forgetUnitCache($unitId, 'bnba_warn');
        }
    }
}
