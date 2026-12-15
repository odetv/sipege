<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SupplierHistory extends Model
{
    use BelongsToTenant;

    protected $table = 'supplier_histories';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'is_aktif' => 'boolean',
            'komoditas' => 'array',
            'snapshot_full' => 'array',
            'berlaku_mulai' => 'date:Y-m-d',
            'berlaku_sampai' => 'date:Y-m-d',
            'is_koreksi' => 'boolean',
        ];
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'supplier_id')->withTrashed();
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
