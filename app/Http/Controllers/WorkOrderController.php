<?php

namespace App\Http\Controllers;

use App\Models\KelompokPenerimaManfaat;
use App\Models\Periode;
use App\Models\WorkOrder;
use App\Models\WorkOrderKelompok;
use App\Models\WorkOrderItem;
use App\Services\MasterHistoryService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class WorkOrderController extends Controller
{
    /**
     * Tampilkan Halaman Menu Khusus Work Order (Redirect ke Perencanaan / Daftar)
     */
    public function index(Request $request): RedirectResponse
    {
        if ($request->query('tab') === 'daftar') {
            return redirect()->route('work-order.daftar');
        }
        return redirect()->route('work-order.buat', $request->query());
    }

    /**
     * Tampilkan Halaman Perencanaan Produksi
     */
    public function perencanaan(Request $request): Response
    {
        $user = $request->user();
        $unitSppg = $user?->getCachedUnitSppg();

        $kelompokList = [];
        $workOrders = [];

        if ($unitSppg) {
            $kelompokList = KelompokPenerimaManfaat::getCachedListForUnit($unitSppg->id);

            $workOrders = WorkOrder::where('unit_sppg_id', $unitSppg->id)
                ->with(['kelompoks:id,work_order_id,kelompok_id,nama_kelompok,kategori,is_menerima,porsi_kecil,porsi_besar,total_penerima,status_alergi,rincian,detail_alergi', 'items'])
                ->orderBy('tanggal_distribusi', 'desc')
                ->get();

            foreach ($workOrders as $wo) {
                if (empty($wo->uuid)) {
                    $wo->uuid = (string) \Illuminate\Support\Str::uuid();
                    $wo->saveQuietly();
                }
            }
        }

        $editWoId = $request->route('id') ?: ($request->query('id') ?: ($request->query('uuid') ?: $request->query('edit_id')));
        $editWo = null;

        if ($editWoId && !empty($workOrders)) {
            $editWoStr = (string) $editWoId;
            if (is_numeric($editWoStr)) {
                $editWo = $workOrders->firstWhere('id', (int) $editWoStr)
                    ?: $workOrders->firstWhere('uuid', $editWoStr)
                    ?: $workOrders->firstWhere('nomor_wo', $editWoStr);
            } else {
                $editWo = $workOrders->firstWhere('uuid', $editWoStr)
                    ?: $workOrders->firstWhere('nomor_wo', $editWoStr);
            }
        }

        return Inertia::render('WorkOrder/Perencanaan', [
            'user' => $user,
            'unitSppg' => $unitSppg,
            'kelompokList' => $kelompokList,
            'workOrdersList' => $workOrders,
            'editWorkOrder' => $editWo,
        ]);
    }

    /**
     * Tampilkan Halaman Daftar Seluruh Work Order
     */
    public function daftar(Request $request): Response
    {
        $user = $request->user();
        $unitSppg = $user?->getCachedUnitSppg();

        $memo = null;
        $resolve = function () use (&$memo, $unitSppg): array {
            if ($memo !== null) {
                return $memo;
            }

            $kelompokList = [];
            $workOrders = [];

            if ($unitSppg) {
                $kelompokList = KelompokPenerimaManfaat::getCachedListForUnit($unitSppg->id);

                $workOrders = WorkOrder::where('unit_sppg_id', $unitSppg->id)
                    ->with(['kelompoks:id,work_order_id,kelompok_id,nama_kelompok,kategori,is_menerima,porsi_kecil,porsi_besar,total_penerima,status_alergi,rincian,detail_alergi', 'items'])
                    ->orderBy('tanggal_distribusi', 'desc')
                    ->get();

                foreach ($workOrders as $wo) {
                    if (empty($wo->uuid)) {
                        $wo->uuid = (string) \Illuminate\Support\Str::uuid();
                        $wo->saveQuietly();
                    }
                }
            }

            return $memo = ['kelompokList' => $kelompokList, 'workOrdersList' => $workOrders];
        };

        $periodes = Periode::getUntukDropdown()->map(function ($p) {
            $mulai = $p->tanggal_mulai ? $p->tanggal_mulai->translatedFormat('d M Y') : '-';
            $selesai = $p->tanggal_selesai ? $p->tanggal_selesai->translatedFormat('d M Y') : '-';
            return [
                'id' => $p->id,
                'nomor_periode' => $p->nomor_periode,
                'tanggal_mulai' => $p->tanggal_mulai ? $p->tanggal_mulai->format('Y-m-d') : null,
                'tanggal_selesai' => $p->tanggal_selesai ? $p->tanggal_selesai->format('Y-m-d') : null,
                'label' => "Periode {$p->nomor_periode} ({$mulai} – {$selesai})",
            ];
        });

        return Inertia::render('WorkOrder/Daftar', [
            'user' => $user,
            'unitSppg' => $unitSppg,
            'kelompokList' => Inertia::defer(fn () => $resolve()['kelompokList']),
            'workOrdersList' => Inertia::defer(fn () => $resolve()['workOrdersList']),
            'periodes' => $periodes,
        ]);
    }

    /**
     * Simpan / Perbarui Perencanaan Produksi Work Order
     */
    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $unitSppg = $user?->getCachedUnitSppg();

        if (!$unitSppg) {
            return back()->with('error', 'Unit SPPG belum terdaftar.');
        }

        $validated = $request->validate([
            'id' => ['nullable'],
            'uuid' => ['nullable', 'string'],
            'nomor_wo' => ['required', 'string'],
            'tanggal_distribusi' => ['required', 'date'],
            'nama_menu' => ['nullable', 'string', 'max:255'],
            'siklus_ke' => ['nullable', 'integer'],
            'status' => ['nullable', 'string'],
            'metode_wo' => ['nullable', 'string', 'in:sistem,manual'],
            'database_pangan' => ['nullable', 'string', 'max:30'],
            'sub_menus' => ['nullable', 'array'],
            'sub_menu_1' => ['nullable', 'string'],
            'sub_menu_2' => ['nullable', 'string'],
            'sub_menu_3' => ['nullable', 'string'],
            'sub_menu_4' => ['nullable', 'string'],
            'sub_menu_5' => ['nullable', 'string'],
            'sub_menu_alergi' => ['nullable', 'array'],
            'jadwal_operasional' => ['nullable', 'array'],
            'lanjut_ke_rancang_menu' => ['nullable', 'boolean'],
            'total_pm' => ['required', 'integer'],
            'total_pk' => ['required', 'integer'],
            'total_pb' => ['required', 'integer'],
            'total_alergi' => ['nullable', 'integer'],
            'total_kelompok' => ['nullable', 'integer'],
            'akg_pk' => ['nullable', 'array'],
            'akg_pb' => ['nullable', 'array'],
            'akg_alergi' => ['nullable', 'array'],
            'food_cost_pk' => ['nullable', 'numeric'],
            'food_cost_pb' => ['nullable', 'numeric'],
            'total_anggaran_master' => ['nullable', 'numeric'],
            'porsi_tambahan' => ['nullable', 'array'],
            'catatan' => ['nullable'],
            'kelompoks' => ['nullable', 'array'],
        ]);

        $targetId = $validated['id'] ?? ($request->route('id') ?? $request->input('uuid'));

        // Cek duplikasi tanggal distribusi dalam unit yang sama (1 WO per tanggal)
        $existingWo = WorkOrder::where('unit_sppg_id', $unitSppg->id)
            ->where('tanggal_distribusi', $validated['tanggal_distribusi'])
            ->first();

        if ($existingWo) {
            $isSameWo = false;
            if (!empty($validated['id']) && is_numeric($validated['id']) && (int) $existingWo->id === (int) $validated['id']) {
                $isSameWo = true;
            } elseif (!empty($validated['uuid']) && (string) $existingWo->uuid === (string) $validated['uuid']) {
                $isSameWo = true;
            } elseif ($targetId) {
                if (is_numeric($targetId) && (int) $existingWo->id === (int) $targetId) {
                    $isSameWo = true;
                } elseif (\Illuminate\Support\Str::isUuid((string) $targetId) && (string) $existingWo->uuid === (string) $targetId) {
                    $isSameWo = true;
                } elseif ($existingWo->nomor_wo === (string) $targetId) {
                    $isSameWo = true;
                }
            } elseif ($existingWo->nomor_wo === $validated['nomor_wo']) {
                $isSameWo = true;
            }

            if (!$isSameWo) {
                return back()->with('error', 'Tanggal distribusi ' . $validated['tanggal_distribusi'] . ' sudah digunakan oleh Work Order ' . $existingWo->nomor_wo . ' (' . $existingWo->nama_menu . ').');
            }
        }

        DB::transaction(function () use ($unitSppg, $validated, $targetId, &$workOrder) {
            $workOrder = null;
            if (!empty($validated['id']) && is_numeric($validated['id'])) {
                $workOrder = WorkOrder::where('unit_sppg_id', $unitSppg->id)
                    ->where('id', (int) $validated['id'])
                    ->first();
            }

            if (!$workOrder && !empty($validated['uuid']) && \Illuminate\Support\Str::isUuid((string) $validated['uuid'])) {
                $workOrder = WorkOrder::where('unit_sppg_id', $unitSppg->id)
                    ->where('uuid', (string) $validated['uuid'])
                    ->first();
            }

            if (!$workOrder && $targetId) {
                $targetIdStr = (string) $targetId;
                if (is_numeric($targetIdStr)) {
                    $workOrder = WorkOrder::where('unit_sppg_id', $unitSppg->id)
                        ->where('id', (int) $targetIdStr)
                        ->first();
                } elseif (\Illuminate\Support\Str::isUuid($targetIdStr)) {
                    $workOrder = WorkOrder::where('unit_sppg_id', $unitSppg->id)
                        ->where('uuid', $targetIdStr)
                        ->first();
                } else {
                    $workOrder = WorkOrder::where('unit_sppg_id', $unitSppg->id)
                        ->where('nomor_wo', $targetIdStr)
                        ->first();
                }
            }

            if (!$workOrder && !empty($validated['nomor_wo'])) {
                $workOrder = WorkOrder::where('unit_sppg_id', $unitSppg->id)
                    ->where('nomor_wo', $validated['nomor_wo'])
                    ->first();
            }

            $subMenus = $validated['sub_menus'] ?? [];
            if (empty($subMenus)) {
                $subMenus = array_values(array_filter([
                    $validated['sub_menu_1'] ?? null,
                    $validated['sub_menu_2'] ?? null,
                    $validated['sub_menu_3'] ?? null,
                    $validated['sub_menu_4'] ?? null,
                    $validated['sub_menu_5'] ?? null,
                ]));
            }
            if (empty($subMenus) && $workOrder && !empty($workOrder->sub_menus)) {
                $subMenus = $workOrder->sub_menus;
            }

            $status = $validated['status'] ?? null;
            if (!$status || ($status === 'Draft' && ($validated['metode_wo'] ?? '') === 'manual')) {
                $status = ($validated['metode_wo'] === 'manual') ? 'Siap Produksi' : 'Draft';
            }

            $jadwalOperasional = $validated['jadwal_operasional'] ?? ($validated['catatan']['jadwal_operasional'] ?? null);
            if (empty($jadwalOperasional) && $workOrder && !empty($workOrder->jadwal_operasional)) {
                $jadwalOperasional = $workOrder->jadwal_operasional;
            }

            // Nama Menu: jika kosong atau sama dengan nomor WO tapi WO sudah punya nama menu asli, pertahankan nama lama
            $inputNamaMenu = !empty($validated['nama_menu']) ? trim($validated['nama_menu']) : null;
            if (($inputNamaMenu === null || $inputNamaMenu === '' || $inputNamaMenu === $validated['nomor_wo']) && $workOrder && !empty($workOrder->nama_menu) && $workOrder->nama_menu !== $workOrder->nomor_wo) {
                $namaMenu = $workOrder->nama_menu;
            } else {
                $namaMenu = !empty($inputNamaMenu) ? $inputNamaMenu : $validated['nomor_wo'];
            }

            $catatan = $validated['catatan'] ?? ($workOrder ? $workOrder->catatan : null);
            if ($jadwalOperasional) {
                if (is_array($catatan)) {
                    $catatan['jadwal_operasional'] = $jadwalOperasional;
                } elseif (empty($catatan)) {
                    $catatan = ['jadwal_operasional' => $jadwalOperasional];
                }
            }

            $woData = [
                'nomor_wo' => $validated['nomor_wo'],
                'tanggal_distribusi' => $validated['tanggal_distribusi'],
                'nama_menu' => $namaMenu,
                'siklus_ke' => $validated['siklus_ke'] ?? ($workOrder ? $workOrder->siklus_ke : 1),
                'status' => $status,
                'metode_wo' => $validated['metode_wo'] ?? ($workOrder ? $workOrder->metode_wo : 'sistem'),
                'database_pangan' => $validated['database_pangan'] ?? ($workOrder ? $workOrder->database_pangan : 'tkpi2020'),
                'current_step' => 1,
                'sub_menus' => $subMenus,
                'sub_menu_1' => $subMenus[0] ?? ($workOrder ? $workOrder->sub_menu_1 : null),
                'sub_menu_2' => $subMenus[1] ?? ($workOrder ? $workOrder->sub_menu_2 : null),
                'sub_menu_3' => $subMenus[2] ?? ($workOrder ? $workOrder->sub_menu_3 : null),
                'sub_menu_4' => $subMenus[3] ?? ($workOrder ? $workOrder->sub_menu_4 : null),
                'sub_menu_5' => $subMenus[4] ?? ($workOrder ? $workOrder->sub_menu_5 : null),
                'sub_menu_alergi' => $validated['sub_menu_alergi'] ?? ($workOrder ? $workOrder->sub_menu_alergi : null),
                'jadwal_operasional' => $jadwalOperasional,
                'total_pm' => $validated['total_pm'],
                'total_pk' => $validated['total_pk'],
                'total_pb' => $validated['total_pb'],
                'total_alergi' => $validated['total_alergi'] ?? 0,
                'total_kelompok' => $validated['total_kelompok'] ?? 0,
                'akg_pk' => $validated['akg_pk'] ?? ($workOrder ? $workOrder->akg_pk : null),
                'akg_pb' => $validated['akg_pb'] ?? ($workOrder ? $workOrder->akg_pb : null),
                'akg_alergi' => $validated['akg_alergi'] ?? ($workOrder ? $workOrder->akg_alergi : null),
                'food_cost_pk' => $validated['food_cost_pk'] ?? ($workOrder ? $workOrder->food_cost_pk : 0),
                'food_cost_pb' => $validated['food_cost_pb'] ?? ($workOrder ? $workOrder->food_cost_pb : 0),
                'total_anggaran_master' => $validated['total_anggaran_master'] ?? ($workOrder ? $workOrder->total_anggaran_master : 0),
                'porsi_tambahan' => $validated['porsi_tambahan'] ?? ($workOrder ? $workOrder->porsi_tambahan : null),
                'snapshot_pejabat' => MasterHistoryService::pejabatAsOf($unitSppg->id, $validated['tanggal_distribusi']),
                'catatan' => $catatan,
            ];

            if ($workOrder) {
                $workOrder->update($woData);
            } else {
                $workOrder = WorkOrder::create(array_merge($woData, [
                    'unit_sppg_id' => $unitSppg->id,
                ]));
            }

            // Pastikan UUID selalu ada
            if (empty($workOrder->uuid)) {
                $workOrder->uuid = (string) \Illuminate\Support\Str::uuid();
                $workOrder->saveQuietly();
            }

            // Sync PurchaseOrder jika sudah ada PO terhubung
            if ($workOrder->purchaseOrder) {
                $tglStr = str_replace('-', '', $validated['tanggal_distribusi']);
                $nomorPo = 'PO-' . $tglStr . '-' . str_pad($workOrder->id, 3, '0', STR_PAD_LEFT);
                $workOrder->purchaseOrder->update([
                    'tanggal' => $validated['tanggal_distribusi'],
                    'nomor_po' => $nomorPo,
                    'catatan' => 'Dibuat dari ' . $workOrder->nomor_wo . ' - ' . $workOrder->nama_menu,
                ]);
            }

            // Simpan snapshot kelompok penerima manfaat
            $kelompoksInput = $validated['kelompoks'] ?? [];
            if (empty($kelompoksInput)) {
                // Jika WO sudah memiliki snapshot kelompoks tersimpan di database, pertahankan snapshot tersebut
                if (!$workOrder->kelompoks()->exists()) {
                    $masterKelompoks = MasterHistoryService::kpmAsOf($unitSppg->id, $validated['tanggal_distribusi'], true);
                    if ($masterKelompoks->isEmpty()) {
                        $masterKelompoks = KelompokPenerimaManfaat::getCachedListForUnit($unitSppg->id);
                    }
                    foreach ($masterKelompoks as $mk) {
                        $kelompoksInput[] = [
                            'kelompok_id' => $mk->id,
                            'nama_kelompok' => $mk->nama_kelompok,
                            'kategori' => $mk->kategori,
                            'is_menerima' => true,
                            'total_penerima' => $mk->total_penerima,
                            'total_porsi_kecil' => $mk->total_porsi_kecil,
                            'total_porsi_besar' => $mk->total_porsi_besar,
                            'rincian' => $mk->rincian,
                            'detail_alergi' => $mk->keterangan_alergi,
                        ];
                    }
                }
            }

            if (!empty($kelompoksInput)) {
                $workOrder->kelompoks()->delete();
                foreach ($kelompoksInput as $kel) {
                    $kelId = $kel['kelompok_id'] ?? $kel['id'] ?? null;
                    $kpmSnap = $kelId ? MasterHistoryService::kpmSnapshotOnDate($unitSppg->id, (int) $kelId, $validated['tanggal_distribusi']) : null;
                    $workOrder->kelompoks()->create([
                        'kelompok_id' => $kelId,
                        'nama_kelompok' => $kel['nama_kelompok'] ?? ($kpmSnap['nama_kelompok'] ?? 'Kelompok'),
                        'kategori' => $kel['kategori'] ?? ($kpmSnap['kategori'] ?? 'SD'),
                        'is_menerima' => isset($kel['is_menerima']) ? (bool) $kel['is_menerima'] : true,
                        'total_penerima' => $kel['total_penerima'] ?? 0,
                        'porsi_kecil' => $kel['total_porsi_kecil'] ?? $kel['porsi_kecil'] ?? 0,
                        'porsi_besar' => $kel['total_porsi_besar'] ?? $kel['porsi_besar'] ?? 0,
                        'status_alergi' => !empty($kel['detail_alergi']) || !empty($kel['keterangan_alergi']) || !empty($kel['status_alergi']),
                        'rincian' => $kel['rincian'] ?? ($kpmSnap['rincian'] ?? null),
                        'detail_alergi' => $kel['detail_alergi'] ?? $kel['keterangan_alergi'] ?? [],
                        'snapshot_kelompok' => $kpmSnap,
                    ]);
                }
            }
        });

        if ($request->boolean('lanjut_ke_rancang_menu') || $request->input('lanjut_ke_rancang_menu')) {
            $step = $request->input('step', 'work_order');
            if ($validated['metode_wo'] === 'manual') {
                return redirect()->route('gizi.rancang-menu-manual')
                    ->with('success', 'Work Order Manual (' . $workOrder->nomor_wo . ') berhasil disimpan.');
            }
            return redirect()->route('gizi.rancang-menu', ['id' => $workOrder->uuid, 'step' => $step])
                ->with('success', 'Work Order (' . $workOrder->nomor_wo . ') berhasil dibuat. Silakan lengkapi data Perencanaan Produksi sebelum melanjutkan.');
        }

        if ($request->boolean('tetap_di_halaman') || $request->input('tetap_di_halaman')) {
            $tab = $request->input('tab_tujuan', 'perencanaan');
            if ($validated['metode_wo'] === 'manual' || str_contains($request->header('Referer', ''), 'rancang-menu-manual')) {
                $manualParams = ['id' => $workOrder->uuid, 'tab' => $tab];
                if ($request->input('return_to') === 'laporan-harian') {
                    $manualParams['from'] = 'laporan-harian';
                    $manualParams['return_tanggal'] = $validated['tanggal_distribusi'] ?? $request->input('return_tanggal');
                }
                return redirect()->route('gizi.rancang-menu-manual', $manualParams)
                    ->with('success', 'Work Order (' . $workOrder->nomor_wo . ') berhasil disimpan.');
            }
            return redirect()->route('work-order.buat', ['id' => $workOrder->uuid, 'tab' => $tab])
                ->with('success', 'Work Order (' . $workOrder->nomor_wo . ') berhasil disimpan.');
        }

        if ($request->input('return_to') === 'laporan-harian') {
            $targetTanggal = $validated['tanggal_distribusi'] ?? $request->input('return_tanggal');
            return redirect()->route('laporan.harian-lintas-sektor', array_filter([
                'tanggal' => $targetTanggal,
            ]))->with('success', 'Work Order (' . $workOrder->nomor_wo . ') berhasil diperbarui.');
        }

        $msg = $validated['metode_wo'] === 'manual'
            ? 'Work Order Manual (' . $workOrder->nomor_wo . ') berhasil disimpan.'
            : 'Work Order (' . $workOrder->nomor_wo . ') berhasil dibuat. Silakan lengkapi data Perencanaan Produksi sebelum melanjutkan.';

        if ($validated['metode_wo'] === 'manual') {
            return redirect()->route('gizi.rancang-menu-manual')->with('success', $msg);
        }

        // Untuk metode otomatis, selalu arahkan ke rancang menu otomatis pada tab Perencanaan Produksi
        return redirect()->route('gizi.rancang-menu', ['id' => $workOrder->uuid, 'step' => 'work_order'])->with('success', $msg);
    }

    /**
     * Update Data Manual Work Order (Komponen Sub Menu, Nilai Gizi AKG, dan Alergi)
     */
    public function updateManual(Request $request, $id): RedirectResponse
    {
        $user = $request->user();
        $unitSppg = $user?->getCachedUnitSppg();

        if (!$unitSppg) {
            return back()->with('error', 'Unit SPPG belum terdaftar.');
        }

        $workOrder = WorkOrder::where('unit_sppg_id', $unitSppg->id)
            ->where('id', $id)
            ->firstOrFail();

        $validated = $request->validate([
            'nama_menu' => ['required', 'string', 'max:255'],
            'sub_menus' => ['nullable', 'array'],
            'sub_menu_alergi' => ['nullable', 'array'],
            'jadwal_operasional' => ['nullable', 'array'],
            'akg_pk' => ['nullable', 'array'],
            'akg_pb' => ['nullable', 'array'],
            'akg_alergi' => ['nullable', 'array'],
            'porsi_tambahan' => ['nullable', 'array'],
            'catatan' => ['nullable'],
            'status' => ['nullable', 'string'],
        ]);

        $subMenus = $validated['sub_menus'] ?? $workOrder->sub_menus ?? [];

        $workOrder->update([
            'nama_menu' => $validated['nama_menu'],
            'sub_menus' => $subMenus,
            'sub_menu_1' => $subMenus[0] ?? $workOrder->sub_menu_1,
            'sub_menu_2' => $subMenus[1] ?? $workOrder->sub_menu_2,
            'sub_menu_3' => $subMenus[2] ?? $workOrder->sub_menu_3,
            'sub_menu_4' => $subMenus[3] ?? $workOrder->sub_menu_4,
            'sub_menu_5' => $subMenus[4] ?? $workOrder->sub_menu_5,
            'sub_menu_alergi' => $validated['sub_menu_alergi'] ?? $workOrder->sub_menu_alergi,
            'jadwal_operasional' => $validated['jadwal_operasional'] ?? $workOrder->jadwal_operasional,
            'akg_pk' => $validated['akg_pk'] ?? $workOrder->akg_pk,
            'akg_pb' => $validated['akg_pb'] ?? $workOrder->akg_pb,
            'akg_alergi' => $validated['akg_alergi'] ?? $workOrder->akg_alergi,
            'porsi_tambahan' => $validated['porsi_tambahan'] ?? $workOrder->porsi_tambahan,
            'catatan' => $validated['catatan'] ?? $workOrder->catatan,
            'status' => ($validated['status'] && $validated['status'] !== 'Draft') 
                ? $validated['status'] 
                : ($workOrder->metode_wo === 'manual' ? 'Siap Produksi' : ($validated['status'] ?? $workOrder->status)),
        ]);

        return back()->with('success', 'Data Manual Work Order berhasil diperbarui.');
    }

    /**
     * Ajukan Work Order ke Keuangan
     */
    public function ajukanKeuangan(Request $request, $id): RedirectResponse
    {
        $user = $request->user();
        $unitSppg = $user?->getCachedUnitSppg();

        if (!$unitSppg) {
            return back()->with('error', 'Unit SPPG belum terdaftar.');
        }

        $workOrder = WorkOrder::where('unit_sppg_id', $unitSppg->id)
            ->where('id', $id)
            ->firstOrFail();

        if ($workOrder->purchaseOrder && in_array($workOrder->purchaseOrder->status_po, ['Terverifikasi', 'Selesai', 'Lunas'], true)) {
            return back()->with('error', 'Work Order tidak dapat diajukan ulang karena Purchase Order sudah diverifikasi.');
        }

        $workOrder->update([
            'status' => 'Diajukan ke Keuangan',
            'diajukan_pada' => Carbon::now(),
        ]);

        return back()->with('success', "Work Order {$workOrder->nomor_wo} berhasil diajukan ke Keuangan.");
    }

    /**
     * Perbarui Status Work Order (misal: Draft <-> Siap Produksi)
     */
    public function updateStatus(Request $request, $id): RedirectResponse
    {
        $user = $request->user();
        $unitSppg = $user?->getCachedUnitSppg();

        if (!$unitSppg) {
            return back()->with('error', 'Unit SPPG belum terdaftar.');
        }

        $request->validate([
            'status' => ['required', 'string', 'in:Draft,Siap Produksi,Diajukan ke Keuangan,Ditolak'],
        ]);

        $workOrder = WorkOrder::where('unit_sppg_id', $unitSppg->id)
            ->where(function ($query) use ($id) {
                $idStr = (string) $id;
                if (is_numeric($idStr)) {
                    $query->where('id', (int) $idStr);
                } elseif (\Illuminate\Support\Str::isUuid($idStr)) {
                    $query->where('uuid', $idStr);
                } else {
                    $query->where('nomor_wo', $idStr);
                }
            })
            ->firstOrFail();

        if ($workOrder->purchaseOrder && in_array($workOrder->purchaseOrder->status_po, ['Terverifikasi', 'Selesai', 'Lunas'], true)) {
            return back()->with('error', "Status Work Order {$workOrder->nomor_wo} terkunci karena PO terkait sudah {$workOrder->purchaseOrder->status_po}.");
        }

        $newStatus = $request->input('status');
        $workOrder->update([
            'status' => $newStatus,
        ]);

        return back()->with('success', "Status Work Order {$workOrder->nomor_wo} berhasil diubah menjadi {$newStatus}.");
    }

    /**
     * Perbarui Status Banyak Work Order Sekaligus (Bulk Status Update)
     */
    public function bulkUpdateStatus(Request $request): RedirectResponse
    {
        $user = $request->user();
        $unitSppg = $user?->getCachedUnitSppg();

        if (!$unitSppg) {
            return back()->with('error', 'Unit SPPG belum terdaftar.');
        }

        $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'status' => ['required', 'string', 'in:Draft,Siap Produksi,Diajukan ke Keuangan,Ditolak'],
        ]);

        $ids = $request->input('ids', []);
        $newStatus = $request->input('status');

        $numericIds = array_values(array_filter($ids, 'is_numeric'));
        $uuidList = array_values(array_filter($ids, fn($val) => !is_numeric($val) && is_string($val)));

        $updatedCount = WorkOrder::where('unit_sppg_id', $unitSppg->id)
            ->whereDoesntHave('purchaseOrder', fn($pq) => $pq->whereIn('status_po', ['Terverifikasi', 'Selesai', 'Lunas']))
            ->where(function ($query) use ($numericIds, $uuidList) {
                if (!empty($numericIds) && !empty($uuidList)) {
                    $query->whereIn('id', $numericIds)
                        ->orWhereIn('uuid', $uuidList);
                } elseif (!empty($numericIds)) {
                    $query->whereIn('id', $numericIds);
                } elseif (!empty($uuidList)) {
                    $query->whereIn('uuid', $uuidList);
                } else {
                    $query->whereRaw('1 = 0');
                }
            })
            ->update([
                'status' => $newStatus,
            ]);

        return back()->with('success', "{$updatedCount} Work Order berhasil diubah statusnya menjadi {$newStatus}.");
    }

    /**
     * Hapus Banyak Work Order Sekaligus (Bulk Delete)
     */
    public function bulkDestroy(Request $request): RedirectResponse
    {
        $user = $request->user();
        $unitSppg = $user?->getCachedUnitSppg();
        if (!$unitSppg) {
            abort(403, 'Unit SPPG aktif Anda tidak ditemukan.');
        }

        $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['required'],
        ]);

        $ids = $request->input('ids', []);

        $numericIds = array_values(array_filter($ids, 'is_numeric'));
        $uuidList = array_values(array_filter($ids, fn($val) => !is_numeric($val) && is_string($val)));

        $workOrders = WorkOrder::where('unit_sppg_id', $unitSppg->id)
            ->where(function ($query) use ($numericIds, $uuidList) {
                if (!empty($numericIds) && !empty($uuidList)) {
                    $query->whereIn('id', $numericIds)
                        ->orWhereIn('uuid', $uuidList);
                } elseif (!empty($numericIds)) {
                    $query->whereIn('id', $numericIds);
                } elseif (!empty($uuidList)) {
                    $query->whereIn('uuid', $uuidList);
                } else {
                    $query->whereRaw('1 = 0');
                }
            })
            ->get();

        if ($workOrders->isEmpty()) {
            return back()->with('error', 'Tidak ada Work Order yang ditemukan untuk dihapus.');
        }

        $deletedCount = 0;
        $skippedCount = 0;

        DB::transaction(function () use ($workOrders, &$deletedCount) {
            foreach ($workOrders as $wo) {
                // Hapus purchase order terkait jika ada
                if ($wo->purchaseOrder) {
                    $wo->purchaseOrder->items()->delete();
                    $wo->purchaseOrder->delete();
                }
                $wo->items()->delete();
                $wo->kelompoks()->delete();
                $wo->delete();
                $deletedCount++;
            }
        });

        return back()->with('success', "{$deletedCount} Work Order berhasil dihapus sekaligus.");
    }

    /**
     * Hapus Work Order
     */
    public function destroy(Request $request, $id): RedirectResponse
    {
        $user = $request->user();
        $unitSppg = $user?->getCachedUnitSppg();

        if (!$unitSppg) {
            return back()->with('error', 'Unit SPPG belum terdaftar.');
        }

        $workOrder = WorkOrder::where('unit_sppg_id', $unitSppg->id)
            ->where(function ($query) use ($id) {
                $idStr = (string) $id;
                if (is_numeric($idStr)) {
                    $query->where('id', (int) $idStr);
                } elseif (\Illuminate\Support\Str::isUuid($idStr)) {
                    $query->where('uuid', $idStr);
                } else {
                    $query->where('nomor_wo', $idStr);
                }
            })
            ->firstOrFail();

        if ($workOrder->purchaseOrder && in_array($workOrder->purchaseOrder->status_po, ['Terverifikasi', 'Selesai', 'Lunas'], true)) {
            return back()->with('error', "Work Order {$workOrder->nomor_wo} tidak dapat dihapus karena Purchase Order terkait sudah {$workOrder->purchaseOrder->status_po}.");
        }

        DB::transaction(function () use ($workOrder) {
            if ($workOrder->purchaseOrder) {
                $workOrder->purchaseOrder->items()->delete();
                $workOrder->purchaseOrder->delete();
            }
            $workOrder->items()->delete();
            $workOrder->kelompoks()->delete();
            $workOrder->delete();
        });

        return back()->with('success', "Work Order {$workOrder->nomor_wo} berhasil dihapus.");
    }
}
