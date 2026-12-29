<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class KpmBnbaShareLink extends Model
{
    use HasFactory, BelongsToTenant;

    protected $table = 'kpm_bnba_share_links';

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::creating(function ($model) {
            if (empty($model->uid)) {
                $model->uid = (string) Str::uuid();
            }
            if (empty($model->token)) {
                $model->token = Str::random(24);
            }
        });
    }

    protected function casts(): array
    {
        return [
            'mask_nik' => 'boolean',
            'require_pin' => 'boolean',
            'is_active' => 'boolean',
            'expires_at' => 'datetime',
            'last_accessed_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'uid';
    }

    public function kelompok(): BelongsTo
    {
        return $this->belongsTo(KelompokPenerimaManfaat::class, 'kelompok_penerima_manfaat_id');
    }

    public function unitSppg(): BelongsTo
    {
        return $this->belongsTo(UnitSppg::class, 'unit_sppg_id');
    }

    public function accessLogs(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(KpmBnbaShareAccessLog::class, 'share_link_id')
            ->orderByDesc('accessed_at')
            ->orderByDesc('id');
    }

    public function isValid(): bool
    {
        if (!$this->is_active) {
            return false;
        }
        if ($this->expires_at && $this->expires_at->isPast()) {
            return false;
        }
        return true;
    }

    public function canAdd(): bool
    {
        return in_array($this->permission, ['edit', 'full'], true);
    }

    public function canEdit(): bool
    {
        return in_array($this->permission, ['edit_only', 'edit_delete', 'edit', 'full'], true);
    }

    public function canDelete(): bool
    {
        return in_array($this->permission, ['edit_delete', 'full'], true);
    }

    /**
     * Daftar sheet yang diizinkan untuk link ini (null = semua sheet).
     */
    public function getAllowedSheets(): ?array
    {
        $raw = trim((string) ($this->sub_kategori_scope ?? ''));
        if ($raw === '') {
            return null;
        }
        if (str_starts_with($raw, '[')) {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                $filtered = array_values(array_filter(array_map('strval', $decoded)));
                return empty($filtered) ? null : $filtered;
            }
        }
        return [$raw];
    }
}
