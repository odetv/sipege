<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SuratDisposisi extends Model
{
    use HasFactory, BelongsToTenant;

    protected $table = 'surat_disposisis';

    protected $guarded = ['id'];

    protected $casts = [
        'surat_id' => 'integer',
        'unit_sppg_id' => 'integer',
        'dari_user_id' => 'integer',
        'ke_user_id' => 'integer',
        'ke_petugas_id' => 'integer',
        'batas_waktu' => 'date:Y-m-d',
        'diselesaikan_pada' => 'datetime',
    ];

    public function surat(): BelongsTo
    {
        return $this->belongsTo(Surat::class, 'surat_id');
    }

    public function dariUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dari_user_id');
    }

    public function keUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ke_user_id');
    }

    public function kePetugas(): BelongsTo
    {
        return $this->belongsTo(Petugas::class, 'ke_petugas_id');
    }
}
