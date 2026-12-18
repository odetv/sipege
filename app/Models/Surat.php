<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use App\Traits\HasTenantFiles;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Surat extends Model
{
    use HasFactory, BelongsToTenant, HasTenantFiles, SoftDeletes;

    protected $table = 'surats';

    protected $guarded = ['id'];

    protected $casts = [
        'unit_sppg_id' => 'integer',
        'created_by' => 'integer',
        'nomor_urut' => 'integer',
        'tahun_surat' => 'integer',
        'tanggal_surat' => 'date:Y-m-d',
        'tanggal_diterima_dikirim' => 'date:Y-m-d',
        'batas_tindak_lanjut' => 'date:Y-m-d',
        'perlu_tindak_lanjut' => 'boolean',
        'konten_generator' => 'array',
        'diselesaikan_pada' => 'datetime',
    ];

    public const OPEN_FOLLOWUP_STATUSES = [
        'perlu_tindak_lanjut',
        'diproses',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $surat): void {
            if (empty($surat->uuid)) {
                $surat->uuid = (string) Str::uuid();
            }
        });
    }

    public function unitSppg(): BelongsTo
    {
        return $this->belongsTo(UnitSppg::class, 'unit_sppg_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function disposisis(): HasMany
    {
        return $this->hasMany(SuratDisposisi::class, 'surat_id')->orderByDesc('id');
    }
}
