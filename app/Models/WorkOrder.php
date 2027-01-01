<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use App\Traits\HasTenantFiles;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

class WorkOrder extends Model
{
    use HasFactory, BelongsToTenant, HasTenantFiles;

    protected $table = 'work_orders';

    protected $guarded = ['id'];

    protected $hidden = ['snapshot_pejabat'];

    protected static function booted()
    {
        static::creating(function ($model) {
            if (empty($model->uuid)) {
                $model->uuid = (string) Str::uuid();
            }
        });
    }

    protected $casts = [
        'tanggal_distribusi' => 'date:Y-m-d',
        'siklus_ke' => 'integer',
        'current_step' => 'integer',
        'total_pm' => 'integer',
        'total_pk' => 'integer',
        'total_pb' => 'integer',
        'total_alergi' => 'integer',
        'total_kelompok' => 'integer',
        'akg_pk' => 'array',
        'akg_pb' => 'array',
        'food_cost_pk' => 'float',
        'food_cost_pb' => 'float',
        'total_anggaran_master' => 'float',
        'total_anggaran_aktual' => 'float',
        'diajukan_pada' => 'datetime',
        'disetujui_pada' => 'datetime',
        'ditolak_pada' => 'datetime',
        'riwayat_verifikasi' => 'array',
        'menus' => 'array',
        'sub_menu_alergi' => 'array',
        'sub_menus' => 'array',
        'akg_alergi' => 'array',
        'catatan' => 'array',
        'desain_menu_config' => 'array',
        'jadwal_operasional' => 'array',
        'porsi_tambahan' => 'array',
        'manual_dokumen' => 'array',
        'snapshot_pejabat' => 'array',
    ];

    /**
     * Normalisasi daftar varian menu di dalam Work Order.
     * Kompatibel penuh dengan Work Order lama (1 menu) maupun Work Order multi-menu (Menu 1, Menu 2, dst.).
     *
     * @return array<int, array<string, mixed>>
     */
    public function getNormalizedMenus(): array
    {
        $rawMenus = is_array($this->menus) ? $this->menus : [];
        if (empty($rawMenus) && is_array($this->catatan) && !empty($this->catatan['menus']) && is_array($this->catatan['menus'])) {
            $rawMenus = $this->catatan['menus'];
        }

        $fallbackSubMenus = !empty($this->sub_menus) && is_array($this->sub_menus)
            ? array_values(array_filter($this->sub_menus, fn ($v) => is_string($v) && trim($v) !== ''))
            : array_values(array_filter([
                $this->sub_menu_1,
                $this->sub_menu_2,
                $this->sub_menu_3,
                $this->sub_menu_4,
                $this->sub_menu_5,
            ], fn ($v) => is_string($v) && trim($v) !== ''));

        if (empty($rawMenus)) {
            return [[
                'menu_key' => 'menu_1',
                'label' => 'Menu 1',
                'nama_menu' => (string) ($this->nama_menu ?: $this->nomor_wo ?: 'Menu 1'),
                'sub_menus' => $fallbackSubMenus,
                'sub_menu_kategori' => is_array($this->catatan) ? ($this->catatan['sub_menu_kategori'] ?? []) : [],
                'sub_menu_alergi' => is_array($this->sub_menu_alergi) ? $this->sub_menu_alergi : [],
                'akg_pk' => is_array($this->akg_pk) ? $this->akg_pk : null,
                'akg_pb' => is_array($this->akg_pb) ? $this->akg_pb : null,
                'akg_alergi' => is_array($this->akg_alergi) ? $this->akg_alergi : [],
                'food_cost_pk' => (float) ($this->food_cost_pk ?? 0),
                'food_cost_pb' => (float) ($this->food_cost_pb ?? 0),
                'porsi_tambahan' => is_array($this->porsi_tambahan) ? $this->porsi_tambahan : null,
                'catatan_resep' => is_array($this->catatan) ? ($this->catatan['catatan_resep'] ?? $this->catatan) : null,
            ]];
        }

        $normalized = [];
        foreach (array_values($rawMenus) as $idx => $m) {
            if (!is_array($m)) {
                continue;
            }
            $num = $idx + 1;
            $key = !empty($m['menu_key']) && is_string($m['menu_key']) ? trim($m['menu_key']) : "menu_{$num}";
            $subs = !empty($m['sub_menus']) && is_array($m['sub_menus'])
                ? array_values(array_filter($m['sub_menus'], fn ($v) => is_string($v) && trim($v) !== ''))
                : ($idx === 0 ? $fallbackSubMenus : []);

            $normalized[] = [
                'menu_key' => $key,
                'label' => !empty($m['label']) ? (string) $m['label'] : "Menu {$num}",
                'nama_menu' => trim((string) ($m['nama_menu'] ?? '')) ?: ($idx === 0 ? (string) ($this->nama_menu ?: "Menu {$num}") : "Menu {$num}"),
                'sub_menus' => $subs,
                'sub_menu_kategori' => is_array($m['sub_menu_kategori'] ?? null) ? $m['sub_menu_kategori'] : [],
                'sub_menu_alergi' => is_array($m['sub_menu_alergi'] ?? null) ? $m['sub_menu_alergi'] : ($idx === 0 && is_array($this->sub_menu_alergi) ? $this->sub_menu_alergi : []),
                'akg_pk' => is_array($m['akg_pk'] ?? null) ? $m['akg_pk'] : ($idx === 0 && is_array($this->akg_pk) ? $this->akg_pk : null),
                'akg_pb' => is_array($m['akg_pb'] ?? null) ? $m['akg_pb'] : ($idx === 0 && is_array($this->akg_pb) ? $this->akg_pb : null),
                'akg_alergi' => is_array($m['akg_alergi'] ?? null) ? $m['akg_alergi'] : ($idx === 0 && is_array($this->akg_alergi) ? $this->akg_alergi : []),
                'food_cost_pk' => isset($m['food_cost_pk']) ? (float) $m['food_cost_pk'] : ($idx === 0 ? (float) ($this->food_cost_pk ?? 0) : 0.0),
                'food_cost_pb' => isset($m['food_cost_pb']) ? (float) $m['food_cost_pb'] : ($idx === 0 ? (float) ($this->food_cost_pb ?? 0) : 0.0),
                'porsi_tambahan' => is_array($m['porsi_tambahan'] ?? null) ? $m['porsi_tambahan'] : ($idx === 0 && is_array($this->porsi_tambahan) ? $this->porsi_tambahan : null),
                'catatan_resep' => $m['catatan_resep'] ?? null,
            ];
        }

        $result = !empty($normalized) ? $normalized : [[
            'menu_key' => 'menu_1',
            'label' => 'Menu 1',
            'nama_menu' => (string) ($this->nama_menu ?: $this->nomor_wo ?: 'Menu 1'),
            'sub_menus' => $fallbackSubMenus,
            'sub_menu_kategori' => [],
            'sub_menu_alergi' => is_array($this->sub_menu_alergi) ? $this->sub_menu_alergi : [],
            'akg_pk' => is_array($this->akg_pk) ? $this->akg_pk : null,
            'akg_pb' => is_array($this->akg_pb) ? $this->akg_pb : null,
            'akg_alergi' => is_array($this->akg_alergi) ? $this->akg_alergi : [],
            'food_cost_pk' => (float) ($this->food_cost_pk ?? 0),
            'food_cost_pb' => (float) ($this->food_cost_pb ?? 0),
            'porsi_tambahan' => is_array($this->porsi_tambahan) ? $this->porsi_tambahan : null,
            'catatan_resep' => null,
        ]];

        if ($this->relationLoaded('items') && $this->items && $this->items->isNotEmpty()) {
            foreach ($result as &$m) {
                $mKey = $m['menu_key'];
                $menuItems = $this->items->filter(fn ($it) => (($it->menu_key ?: 'menu_1') === $mKey));
                if ($menuItems->isEmpty() && count($result) === 1) {
                    $menuItems = $this->items;
                }
                if ($menuItems->isEmpty()) {
                    continue;
                }

                $normalItems = $menuItems->filter(fn ($it) => ($it->tipe_porsi ?? 'normal') !== 'alergi');
                $hasAkgPk = is_array($m['akg_pk']) && ((float) ($m['akg_pk']['energi'] ?? 0) > 0);
                $hasAkgPb = is_array($m['akg_pb']) && ((float) ($m['akg_pb']['energi'] ?? 0) > 0);

                if ((!$hasAkgPk || !$hasAkgPb) && $normalItems->isNotEmpty()) {
                    $sumPk = ['energi' => 0.0, 'protein' => 0.0, 'lemak' => 0.0, 'karbohidrat' => 0.0, 'serat' => 0.0];
                    $sumPb = ['energi' => 0.0, 'protein' => 0.0, 'lemak' => 0.0, 'karbohidrat' => 0.0, 'serat' => 0.0];
                    foreach ($normalItems as $ni) {
                        $npk = is_array($ni->nutrisi_pk) ? $ni->nutrisi_pk : [];
                        $npb = is_array($ni->nutrisi_pb) ? $ni->nutrisi_pb : [];
                        foreach (['energi', 'protein', 'lemak', 'karbohidrat', 'serat'] as $nk) {
                            $sumPk[$nk] += (float) ($npk[$nk] ?? 0);
                            $sumPb[$nk] += (float) ($npb[$nk] ?? 0);
                        }
                    }
                    if (!$hasAkgPk && $sumPk['energi'] > 0) {
                        $m['akg_pk'] = array_map(fn ($v) => round($v, 1), $sumPk);
                    }
                    if (!$hasAkgPb && $sumPb['energi'] > 0) {
                        $m['akg_pb'] = array_map(fn ($v) => round($v, 1), $sumPb);
                    }
                }
            }
            unset($m);
        }

        return $result;
    }

    /**
     * Gabungkan nama-nama menu untuk tampilan ringkas (misal: "Paket Ayam / Paket Ikan").
     */
    public static function summarizeMenuNames(array $menus, string $fallback = ''): string
    {
        $names = [];
        foreach ($menus as $m) {
            if (!is_array($m)) {
                continue;
            }
            $n = trim((string) ($m['nama_menu'] ?? ''));
            if ($n !== '' && !in_array($n, $names, true)) {
                $names[] = $n;
            }
        }

        if (empty($names)) {
            return $fallback;
        }

        return mb_substr(implode(' / ', $names), 0, 250);
    }

    /**
     * Akumulasikan porsi_tambahan dari seluruh varian menu.
     */
    public static function sumPorsiTambahanFromMenus(array $menus): ?array
    {
        $hasAny = false;
        $sum = [
            'organoleptik' => ['pk' => 0, 'pb' => 0, 'total' => 0],
            'sampel' => ['pk' => 0, 'pb' => 0, 'total' => 0],
            'buffer' => ['pk' => 0, 'pb' => 0, 'total' => 0],
            'total_pk' => 0,
            'total_pb' => 0,
            'total' => 0,
        ];

        foreach ($menus as $m) {
            $pt = is_array($m) ? ($m['porsi_tambahan'] ?? null) : null;
            if (!is_array($pt)) {
                continue;
            }
            $hasAny = true;
            foreach (['organoleptik', 'sampel', 'buffer'] as $bucket) {
                $pk = (int) ($pt[$bucket]['pk'] ?? 0);
                $pb = (int) ($pt[$bucket]['pb'] ?? 0);
                $sum[$bucket]['pk'] += $pk;
                $sum[$bucket]['pb'] += $pb;
                $sum[$bucket]['total'] += ($pk + $pb);
                $sum['total_pk'] += $pk;
                $sum['total_pb'] += $pb;
                $sum['total'] += ($pk + $pb);
            }
        }

        return $hasAny ? $sum : null;
    }

    public function unitSppg(): BelongsTo
    {
        return $this->belongsTo(UnitSppg::class, 'unit_sppg_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(WorkOrderItem::class, 'work_order_id');
    }

    public function kelompoks(): HasMany
    {
        return $this->hasMany(WorkOrderKelompok::class, 'work_order_id');
    }

    public function purchaseOrder(): HasOne
    {
        return $this->hasOne(PurchaseOrder::class, 'work_order_id');
    }
}
