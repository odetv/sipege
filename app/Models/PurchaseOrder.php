<?php

namespace App\Models;

use App\Traits\HasTenantFiles;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PurchaseOrder extends Model
{
    use HasFactory, HasTenantFiles;

    protected $table = 'purchase_orders';

    protected $guarded = ['id'];

    protected $casts = [
        'tanggal' => 'date:Y-m-d',
        'items_count' => 'integer',
        'total_nominal_master' => 'float',
        'total_nominal_aktual' => 'float',
        'diverifikasi_pada' => 'datetime',
        'riwayat_verifikasi' => 'array',
        'snapshot_supplier' => 'array',
        'snapshot_pejabat' => 'array',
    ];

    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class, 'work_order_id');
    }

    public function unitSppg(): BelongsTo
    {
        return $this->belongsTo(UnitSppg::class, 'unit_sppg_id');
    }

    public function verifikator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diverifikasi_oleh');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'supplier_id')->withTrashed();
    }

    public function items(): HasMany
    {
        return $this->hasMany(PurchaseOrderItem::class, 'purchase_order_id')->orderBy('id');
    }

    /**
     * Generate nomor PO unik per unit SPPG & tanggal (format: PO-YYYYMMDD-001).
     */
    public static function generateNextNomor(?int $unitSppgId, string $tanggal): string
    {
        $tglStr = date('Ymd', strtotime($tanggal));
        $prefix = 'PO-' . $tglStr . '-';

        $maxPoSeq = static::query()
            ->when($unitSppgId, fn ($q) => $q->where('unit_sppg_id', $unitSppgId))
            ->where('nomor_po', 'like', $prefix . '%')
            ->pluck('nomor_po')
            ->reduce(function (int $max, $no) use ($prefix) {
                $tail = substr((string) $no, strlen($prefix));
                if (preg_match('/^(\d+)/', $tail, $m)) {
                    return max($max, (int) $m[1]);
                }
                return $max;
            }, 0);

        $maxTrxSeq = TransaksiKeuangan::query()
            ->when($unitSppgId, fn ($q) => $q->where('unit_sppg_id', $unitSppgId))
            ->where('nomor_transaksi', 'like', $prefix . '%')
            ->pluck('nomor_transaksi')
            ->reduce(function (int $max, $no) use ($prefix) {
                $tail = substr((string) $no, strlen($prefix));
                if (preg_match('/^(\d+)/', $tail, $m)) {
                    return max($max, (int) $m[1]);
                }
                return $max;
            }, 0);

        $nextSeq = max($maxPoSeq, $maxTrxSeq) + 1;

        return $prefix . str_pad((string) $nextSeq, 3, '0', STR_PAD_LEFT);
    }
}
