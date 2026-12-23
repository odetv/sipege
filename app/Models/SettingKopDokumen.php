<?php

namespace App\Models;

use App\Support\SchemaCache;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Cache;

class SettingKopDokumen extends Model
{
    use HasFactory;

    protected $table = 'setting_kop_dokumens';

    protected static function booted(): void
    {
        $flush = static function (self $model): void {
            if ($model->unit_sppg_id) {
                $sig = SchemaCache::connectionSignature();
                Cache::forget("kop_dokumen_active_v1_{$sig}_{$model->unit_sppg_id}");
            }
        };

        static::saved($flush);
        static::deleted($flush);
    }

    protected $fillable = [
        'unit_sppg_id',
        'nama_instansi_1',
        'nama_instansi_2',
        'nama_unit',
        'kode_unit',
        'id_sppg',
        'alamat_lengkap',
        'desa_kelurahan',
        'kecamatan',
        'kabupaten',
        'provinsi',
        'kode_pos',
        'telepon',
        'whatsapp',
        'email',
        'website',
        'logo_kiri_url',
        'logo_kanan_url',
        'layout_logo',
        'gaya_garis',
        'template_style',
        'is_aktif',
        'extra_attributes',
    ];

    protected $casts = [
        'is_aktif' => 'boolean',
        'extra_attributes' => 'array',
    ];

    public function unitSppg(): BelongsTo
    {
        return $this->belongsTo(UnitSppg::class, 'unit_sppg_id');
    }

    /**
     * Dapatkan konfigurasi kop aktif untuk unit SPPG atau buat default jika belum ada.
     */
    public static function getActiveConfig(?int $unitSppgId = null): self
    {
        $sig = SchemaCache::connectionSignature();
        if ($unitSppgId && !app()->runningUnitTests()) {
            $cached = Cache::get("kop_dokumen_active_v1_{$sig}_{$unitSppgId}");
            if (is_array($cached) && !empty($cached)) {
                $hydrated = new self();
                $hydrated->setRawAttributes($cached, true);
                $hydrated->exists = true;
                return $hydrated;
            }
        }

        $query = self::query()->where('is_aktif', true);
        if ($unitSppgId) {
            $query->where('unit_sppg_id', $unitSppgId);
        }

        $config = $query->first();

        if (!$config) {
            $unitId = $unitSppgId ?: (\Illuminate\Support\Facades\Auth::check() ? \Illuminate\Support\Facades\Auth::user()?->getCachedUnitSppg()?->id : null);
            $unit = $unitId ? UnitSppg::find($unitId) : null;
            $config = self::createDefaultFromUnit($unit);
        }

        if ($unitSppgId && $config && !app()->runningUnitTests()) {
            Cache::put("kop_dokumen_active_v1_{$sig}_{$unitSppgId}", $config->getAttributes(), 300);
        }

        return $config;
    }

    /**
     * Buat data default berdasarkan data unit SPPG.
     */
    public static function createDefaultFromUnit(?UnitSppg $unit = null): self
    {
        $unitNama = trim((string) ($unit?->nama ?? ''));
        $unitYayasan = trim((string) ($unit?->nama_yayasan ?? ''));
        $unitEmail = trim((string) ($unit?->email ?? '')) ?: null;

        return self::create([
            'unit_sppg_id' => $unit?->id,
            'nama_instansi_1' => $unitNama !== '' ? strtoupper($unitNama) : 'UNIT SPPG',
            'nama_instansi_2' => $unitYayasan !== '' ? strtoupper($unitYayasan) : '',
            'nama_unit' => $unitNama,
            'kode_unit' => (string) ($unit?->kode_sppg ?? ''),
            'id_sppg' => (string) ($unit?->id_sppg ?? ''),
            'alamat_lengkap' => (string) ($unit?->alamat_lengkap ?? ''),
            'desa_kelurahan' => (string) ($unit?->desa_kelurahan ?? ''),
            'kecamatan' => (string) ($unit?->kecamatan ?? ''),
            'kabupaten' => (string) ($unit?->kabupaten ?? ''),
            'provinsi' => (string) ($unit?->provinsi ?? ''),
            'kode_pos' => (string) ($unit?->kode_pos ?? ''),
            'telepon' => null,
            'whatsapp' => null,
            'email' => $unitEmail,
            'website' => null,
            'logo_kiri_url' => '/images/logo/BGN_LOGO_MAIN.png',
            'logo_kanan_url' => '/images/logo/Logo_Yayasan.png',
            'layout_logo' => 'dual',
            'gaya_garis' => 'ganda_kedinasan',
            'template_style' => 'klasik_formal',
            'is_aktif' => true,
        ]);
    }

    /**
     * Sinkronkan data identitas Unit SPPG (nama, kode, alamat, email, yayasan) ke Kop Dokumen aktif unit.
     */
    public static function syncFromUnit(UnitSppg $unit): self
    {
        $config = self::getActiveConfig($unit->id);
        $unitNama = trim((string) ($unit->nama ?? ''));
        $unitYayasan = trim((string) ($unit->nama_yayasan ?? ''));

        $config->update([
            'nama_instansi_1' => $unitNama !== '' ? strtoupper($unitNama) : ($config->nama_instansi_1 ?: 'UNIT SPPG'),
            'nama_instansi_2' => $unitYayasan !== '' ? strtoupper($unitYayasan) : (string) ($config->nama_instansi_2 ?? ''),
            'nama_unit' => $unitNama,
            'kode_unit' => (string) ($unit->kode_sppg ?? ''),
            'id_sppg' => (string) ($unit->id_sppg ?? ''),
            'alamat_lengkap' => (string) ($unit->alamat_lengkap ?? ''),
            'desa_kelurahan' => (string) ($unit->desa_kelurahan ?? ''),
            'kecamatan' => (string) ($unit->kecamatan ?? ''),
            'kabupaten' => (string) ($unit->kabupaten ?? ''),
            'provinsi' => (string) ($unit->provinsi ?? ''),
            'kode_pos' => (string) ($unit->kode_pos ?? ''),
            'email' => trim((string) ($unit->email ?? '')) ?: null,
        ]);

        return $config->fresh();
    }
}
