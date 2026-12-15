<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use App\Traits\HasTenantFiles;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class Penerimaan extends Model
{
    use HasFactory, BelongsToTenant, HasTenantFiles;

    public const KATEGORI_BAHAN_BAKU = 'Bahan Baku';
    public const KATEGORI_OPERASIONAL = 'Operasional';

    protected $table = 'penerimaans';

    protected $fillable = [
        'uuid',
        'unit_sppg_id',
        'work_order_id',
        'supplier_id',
        'supplier_nama',
        'snapshot_supplier',
        'penerima_petugas_id',
        'penerima_nama',
        'snapshot_petugas',
        'nama_barang',
        'kategori',
        'kondisi',
        'jumlah',
        'satuan',
        'tanggal_terima',
        'waktu_terima',
        'keterangan',
        'created_by',
    ];

    protected $casts = [
        'tanggal_terima' => 'date:Y-m-d',
        'jumlah' => 'float',
        'snapshot_supplier' => 'array',
        'snapshot_petugas' => 'array',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $model) {
            if (empty($model->uuid)) {
                $model->uuid = (string) Str::uuid();
            }
        });
    }

    public function unitSppg(): BelongsTo
    {
        return $this->belongsTo(UnitSppg::class, 'unit_sppg_id');
    }

    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class, 'work_order_id');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'supplier_id')->withTrashed();
    }

    public function penerimaPetugas(): BelongsTo
    {
        return $this->belongsTo(Petugas::class, 'penerima_petugas_id')->withTrashed();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
