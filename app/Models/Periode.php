<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

class Periode extends Model
{
    use BelongsToTenant;

    protected $table = 'periodes';

    protected static function booted(): void
    {
        $flush = static function (self $periode): void {
            if ($periode->unit_sppg_id) {
                Cache::forget("periodes_dropdown_v1_{$periode->unit_sppg_id}");
            }
        };

        static::saved($flush);
        static::deleted($flush);
    }

    protected $fillable = [
        'unit_sppg_id',
        'nomor_periode',
        'mulai_hari_ke',
        'penyaluran_sebelumnya',
        'tanggal_mulai',
        'tanggal_selesai',
        'is_penyesuaian',
        'tampilkan_di_list',
        'keterangan',
    ];

    protected $casts = [
        'unit_sppg_id'      => 'integer',
        'mulai_hari_ke'          => 'integer',
        'penyaluran_sebelumnya'  => 'integer',
        'tanggal_mulai'          => 'date',
        'tanggal_selesai'   => 'date',
        'is_penyesuaian'    => 'boolean',
        'tampilkan_di_list' => 'boolean',
    ];

    /**
     * Scope untuk mengambil periode yang diizinkan tampil di dropdown & list umum
     */
    public function scopeUntukList($query)
    {
        return $query->where('tampilkan_di_list', true);
    }

    /**
     * Helper untuk mengambil list periode untuk dropdown (mengikuti preferensi tampilkan_di_list pengguna & tenant aktif)
     */
    public static function getUntukDropdown($unitSppgId = null)
    {
        $tenantId = $unitSppgId ?: static::resolveCurrentTenantId();
        if (!$tenantId) {
            return collect();
        }

        $rows = Cache::remember("periodes_dropdown_v1_{$tenantId}", 300, function () use ($tenantId) {
            $list = static::untukList()
                ->where('unit_sppg_id', $tenantId)
                ->orderBy('nomor_periode', 'asc')
                ->get();
            if ($list->isEmpty()) {
                $list = static::where('unit_sppg_id', $tenantId)->orderBy('nomor_periode', 'asc')->get();
            }

            return $list->map(fn (self $p) => $p->getAttributes())->values()->all();
        });

        return static::hydrate(is_array($rows) ? $rows : []);
    }

    /**
     * Status otomatis berdasarkan tanggal hari ini:
     * - 'aktif'       : hari ini berada dalam rentang periode
     * - 'selesai'     : periode sudah lewat
     * - 'akan_datang' : periode belum dimulai
     */
    public function getStatusAttribute(): string
    {
        $today = Carbon::today();

        if ($today->between($this->tanggal_mulai, $this->tanggal_selesai)) {
            return 'aktif';
        }

        if ($today->gt($this->tanggal_selesai)) {
            return 'selesai';
        }

        return 'akan_datang';
    }

    /**
     * Label singkat periode, misal: "Periode 1 (04–16 Mei 2026)".
     */
    public function getLabelAttribute(): string
    {
        $mulai   = \App\Support\WitaDateFormatter::date($this->tanggal_mulai, 'd M Y', '-');
        $selesai = \App\Support\WitaDateFormatter::date($this->tanggal_selesai, 'd M Y', '-');

        return "Periode {$this->nomor_periode} ({$mulai} – {$selesai})";
    }
}
