<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use App\Traits\HasTenantFiles;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TransaksiKeuangan extends Model
{
    use HasFactory, BelongsToTenant, HasTenantFiles;

    protected $table = 'transaksi_keuangans';

    protected $fillable = [
        'unit_sppg_id',
        'user_id',
        'nomor_transaksi',
        'batch_uuid',
        'jenis_input',
        'tanggal',
        'tanggal_pesanan',
        'tanggal_kedatangan',
        'kategori',
        'arus',
        'nama_transaksi',
        'volume',
        'satuan',
        'nominal',
        'status',
        'perlu_npo',
        'supplier_id',
        'work_order_id',
        'vendor',
        'snapshot_supplier',
        'bukti_dokumen',
        'keterangan',
        'metode_bayar',
    ];

    protected $casts = [
        'tanggal' => 'date',
        'tanggal_pesanan' => 'date',
        'tanggal_kedatangan' => 'date',
        'volume' => 'float',
        'nominal' => 'float',
        'perlu_npo' => 'boolean',
        'snapshot_supplier' => 'array',
        'bukti_dokumen' => 'array',
    ];

    public function unitSppg(): BelongsTo
    {
        return $this->belongsTo(UnitSppg::class, 'unit_sppg_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'supplier_id')->withTrashed();
    }

    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class, 'work_order_id');
    }

    /**
     * Generate nomor transaksi unik per unit SPPG & tanggal (format: TRX-YYYYMMDD-0001).
     */
    public static function generateNextNomor(?int $unitSppgId, string $tanggalBayar): string
    {
        $tglStr = date('Ymd', strtotime($tanggalBayar));
        $prefix = 'TRX-' . $tglStr . '-';

        $maxSeq = static::query()
            ->when($unitSppgId, fn ($q) => $q->where('unit_sppg_id', $unitSppgId))
            ->where('nomor_transaksi', 'like', $prefix . '%')
            ->pluck('nomor_transaksi')
            ->reduce(function (int $max, $no) use ($prefix) {
                $tail = substr((string) $no, strlen($prefix));
                $num = ctype_digit($tail) ? (int) $tail : 0;
                return max($max, $num);
            }, 0);

        return $prefix . str_pad((string) ($maxSeq + 1), 4, '0', STR_PAD_LEFT);
    }
}
