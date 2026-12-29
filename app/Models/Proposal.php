<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Proposal extends Model
{
    use HasFactory, BelongsToTenant;

    protected $table = 'proposals';

    protected $fillable = [
        'unit_sppg_id',
        'tahun',
        'rab_tahunan_mode',
        'pihak_penerima',
        'latar_belakang',
        'tujuan',
        'visi',
        'misi',
        'program_kerja',
        'kegiatan',
        'struktur_organisasi',
        'nama_yayasan',
        'nomor_rekening_yayasan',
        'npwp',
        'contact_person',
        'perwakilan_yayasan',
        'kepala_sppg_nama',
        'ketua_yayasan',
        'tempat_ttd',
        'tanggal_ttd',
        'is_completed',
    ];

    protected $casts = [
        'tahun' => 'integer',
        'tujuan' => 'array',
        'misi' => 'array',
        'program_kerja' => 'array',
        'kegiatan' => 'array',
        'struktur_organisasi' => 'array',
        'tanggal_ttd' => 'date:Y-m-d',
        'is_completed' => 'boolean',
    ];

    public function unitSppg(): BelongsTo
    {
        return $this->belongsTo(UnitSppg::class, 'unit_sppg_id');
    }
}
