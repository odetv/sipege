<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class KelompokPenerimaManfaatHistory extends Model
{
    use BelongsToTenant;

    protected $table = 'kelompok_penerima_manfaat_histories';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'is_aktif' => 'boolean',
            'latitude' => 'float',
            'longitude' => 'float',
            'jumlah_kader' => 'integer',
            'total_laki_laki' => 'integer',
            'total_perempuan' => 'integer',
            'total_porsi_kecil' => 'integer',
            'total_porsi_besar' => 'integer',
            'total_penerima' => 'integer',
            'alergi_porsi_kecil' => 'integer',
            'alergi_porsi_besar' => 'integer',
            'keterangan_alergi' => 'array',
            'rincian_snapshot' => 'array',
            'snapshot_full' => 'array',
            'berlaku_mulai' => 'date:Y-m-d',
            'berlaku_sampai' => 'date:Y-m-d',
            'is_koreksi' => 'boolean',
        ];
    }

    public function kelompok(): BelongsTo
    {
        return $this->belongsTo(KelompokPenerimaManfaat::class, 'kelompok_penerima_manfaat_id')->withTrashed();
    }

    public function changedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }

    public function scopeEffectiveOn($query, string $date)
    {
        return $query->whereDate('berlaku_mulai', '<=', $date)
            ->where(function ($q) use ($date) {
                $q->whereNull('berlaku_sampai')
                    ->orWhereDate('berlaku_sampai', '>=', $date);
            });
    }

    public function scopeEffectiveInRange($query, string $startDate, string $endDate)
    {
        return $query->whereDate('berlaku_mulai', '<=', $endDate)
            ->where(function ($q) use ($startDate) {
                $q->whereNull('berlaku_sampai')
                    ->orWhereDate('berlaku_sampai', '>=', $startDate);
            });
    }
}
