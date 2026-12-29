<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BnbaPenerimaManfaatHistory extends Model
{
    use HasFactory, BelongsToTenant;

    protected $table = 'bnba_penerima_manfaat_histories';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'berlaku_mulai' => 'date:Y-m-d',
            'total_bnba' => 'integer',
            'snapshot_rows' => 'array',
        ];
    }

    public function kelompok(): BelongsTo
    {
        return $this->belongsTo(KelompokPenerimaManfaat::class, 'kelompok_penerima_manfaat_id');
    }
}
