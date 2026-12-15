<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PurchaseOrderItem extends Model
{
    use HasFactory;

    protected $table = 'purchase_order_items';

    protected $guarded = ['id'];

    protected $casts = [
        'gross_kg' => 'float',
        'stok_digunakan_kg' => 'float',
        'qty_beli_po_kg' => 'float',
        'harga_master' => 'float',
        'harga_aktual' => 'float',
        'subtotal_aktual' => 'float',
        'perlu_npo' => 'boolean',
        'snapshot_supplier' => 'array',
    ];

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class, 'purchase_order_id');
    }

    public function workOrderItem(): BelongsTo
    {
        return $this->belongsTo(WorkOrderItem::class, 'work_order_item_id');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'supplier_id')->withTrashed();
    }
}
