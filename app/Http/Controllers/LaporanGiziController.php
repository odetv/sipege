<?php

namespace App\Http\Controllers;

use App\Models\KelompokPenerimaManfaat;
use App\Models\Penerimaan;
use App\Models\Petugas;
use App\Models\SettingKopDokumen;
use App\Models\WorkOrder;
use App\Services\HakAksesService;
use App\Support\WitaDateFormatter;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class LaporanGiziController extends Controller
{
    public function pemeriksaanBahanPangan(Request $request): Response
    {
        return $this->renderChecklistView($request, 'pemeriksaan-bahan-pangan', 'menu_pemeriksaan_bahan');
    }

    public function sampleMakanan(Request $request): Response
    {
        return $this->renderChecklistView($request, 'sample-makanan', 'menu_sample_makanan');
    }

    public function ujiOrganoleptik(Request $request): Response
    {
        return $this->renderChecklistView($request, 'uji-organoleptik', 'menu_uji_organoleptik');
    }

    public function bastDistribusi(Request $request): Response
    {
        return $this->renderChecklistView($request, 'bast-distribusi', 'menu_bast_distribusi');
    }

    private function renderChecklistView(Request $request, string $reportType, string $permAction): Response
    {
        $user = $request->user();
        if ($user && !HakAksesService::can($user, 'laporan_gizi', $permAction)) {
            abort(403, 'Anda tidak memiliki izin mengakses halaman Laporan Gizi ini.');
        }

        $unitSppg = $user?->getCachedUnitSppg();
        $unitId = $unitSppg?->id;

        $tanggal = $request->query('tanggal');
        if (!$tanggal || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) {
            $tanggal = WitaDateFormatter::now()->toDateString();
        }

        $kopConfig = $unitId
            ? SettingKopDokumen::where('unit_sppg_id', $unitId)->first()
            : null;

        $petugasList = $unitId
            ? Petugas::where('unit_sppg_id', $unitId)->where('status', 'Aktif')->get()
            : collect();

        $kepalaSppg = $petugasList->first(fn($p) => stripos((string) $p->jabatan, 'kepala') !== false)?->nama
            ?? ($unitSppg?->nama_kepala_sppg ?: '-');
        $pengawasGizi = $petugasList->first(fn($p) => stripos((string) $p->jabatan, 'pengawas gizi') !== false || stripos((string) $p->jabatan, 'plog') !== false)?->nama
            ?? '-';

        $workOrders = $unitId
            ? WorkOrder::where('unit_sppg_id', $unitId)
                ->whereDate('tanggal_distribusi', $tanggal)
                ->orderBy('id')
                ->get()
            : collect();

        $penerimaanRows = collect();
        if ($reportType === 'pemeriksaan-bahan-pangan' && $unitId) {
            $penerimaanRows = Penerimaan::with(['supplier'])
                ->where('unit_sppg_id', $unitId)
                ->whereDate('tanggal_terima', $tanggal)
                ->orderBy('id')
                ->get()
                ->map(fn($p) => [
                    'id' => $p->id,
                    'nama_bahan' => $p->nama_barang ?? '-',
                    'supplier' => $p->supplier?->nama_usaha ?? ($p->supplier_nama ?? '-'),
                    'qty' => (float) ($p->jumlah ?? 0),
                    'satuan' => $p->satuan ?? 'Kg',
                    'kondisi' => $p->kondisi ?? 'Layak',
                    'catatan' => $p->keterangan ?? '-',
                ])
                ->values();
        }

        $kpmRows = collect();
        if ($reportType === 'bast-distribusi' && $unitId) {
            $kpmRows = KelompokPenerimaManfaat::with(['rincian'])
                ->where('unit_sppg_id', $unitId)
                ->where('is_aktif', true)
                ->orderBy('nama_kelompok')
                ->get()
                ->map(function ($k) {
                    $pk = (int) ($k->rincian->sum('porsi_kecil') ?: ($k->porsi_kecil ?? 0));
                    $pb = (int) ($k->rincian->sum('porsi_besar') ?: ($k->porsi_besar ?? 0));
                    return [
                        'id' => $k->id,
                        'nama_kelompok' => $k->nama_kelompok,
                        'kategori' => $k->kategori ?? '-',
                        'pic_nama' => $k->nama_pic ?: ($k->nama_kepala ?: '-'),
                        'porsi_kecil' => $pk,
                        'porsi_besar' => $pb,
                        'total_porsi' => $pk + $pb,
                        'alamat' => $k->alamat ?? '-',
                    ];
                })
                ->values();
        }

        $menuRows = $workOrders->flatMap(function ($wo) {
            $wo->loadMissing('kelompoks');
            $menus = $wo->getNormalizedMenus();
            $isMulti = count($menus) > 1;

            return collect($menus)->map(function ($m, $idx) use ($wo, $isMulti) {
                $mKey = $m['menu_key'] ?? 'menu_1';
                $pt = is_array($m['porsi_tambahan'] ?? null)
                    ? $m['porsi_tambahan']
                    : ($idx === 0 && is_array($wo->porsi_tambahan) ? $wo->porsi_tambahan : []);
                $sampel = (int) ($pt['sampel']['pk'] ?? 0) + (int) ($pt['sampel']['pb'] ?? 0);
                $organoleptik = (int) ($pt['organoleptik']['pk'] ?? 0) + (int) ($pt['organoleptik']['pb'] ?? 0);

                if ($isMulti && $wo->kelompoks && $wo->kelompoks->isNotEmpty()) {
                    $porsiMenu = (int) $wo->kelompoks
                        ->filter(fn ($k) => ($k->is_menerima !== false) && (($k->menu_key ?: 'menu_1') === $mKey))
                        ->sum('total_penerima');
                } else {
                    $porsiMenu = (int) ($wo->total_pm ?? $wo->total_porsi ?? 0);
                }

                $displayMenu = ($m['nama_menu'] ?? '') ?: ($wo->nama_menu ?: 'Menu Harian SPPG');
                if ($isMulti) {
                    $displayMenu = '[' . ($m['label'] ?? ('Menu ' . ($idx + 1))) . '] ' . $displayMenu;
                }

                return [
                    'id' => $wo->id . '-' . $mKey,
                    'nomor_wo' => $wo->nomor_wo,
                    'nama_menu' => $displayMenu,
                    'total_porsi' => $porsiMenu,
                    'sampel_porsi' => $sampel > 0 ? $sampel : 2,
                    'organoleptik_porsi' => $organoleptik > 0 ? $organoleptik : 1,
                    'jam_distribusi' => $wo->jam_distribusi ?? '09:00 WITA',
                ];
            });
        })->values();

        return Inertia::render('Laporan/Gizi/LaporanGiziChecklist', [
            'reportType' => $reportType,
            'tanggal' => $tanggal,
            'unitMeta' => [
                'nama' => $unitSppg?->nama ?? 'SPPG',
                'id_sppg' => $unitSppg?->id_sppg ?? '-',
                'alamat' => $unitSppg?->alamat_lengkap ?? '-',
                'kepala_sppg' => $kepalaSppg,
                'pengawas_gizi' => $pengawasGizi,
            ],
            'kopConfig' => $kopConfig,
            'penerimaanRows' => $penerimaanRows,
            'menuRows' => $menuRows,
            'kpmRows' => $kpmRows,
        ]);
    }
}
