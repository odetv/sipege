<?php

namespace App\Http\Controllers;

use App\Models\KelompokPenerimaManfaat;
use App\Models\Periode;
use App\Models\WorkOrder;
use App\Models\WorkOrderKelompok;
use App\Models\WorkOrderItem;
use App\Services\MasterHistoryService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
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

            $wkCols = \App\Support\SchemaCache::hasColumn('work_order_kelompoks', 'menu_key')
                ? 'kelompoks:id,work_order_id,kelompok_id,menu_key,nama_kelompok,kategori,is_menerima,porsi_kecil,porsi_besar,total_penerima,status_alergi,rincian,detail_alergi'
                : 'kelompoks:id,work_order_id,kelompok_id,nama_kelompok,kategori,is_menerima,porsi_kecil,porsi_besar,total_penerima,status_alergi,rincian,detail_alergi';

            $workOrders = WorkOrder::where('unit_sppg_id', $unitSppg->id)
                ->with([$wkCols, 'items'])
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
                    ->with([
                        \App\Support\SchemaCache::hasColumn('work_order_kelompoks', 'menu_key')
                            ? 'kelompoks:id,work_order_id,kelompok_id,menu_key,nama_kelompok,kategori,is_menerima,porsi_kecil,porsi_besar,total_penerima,status_alergi,rincian,detail_alergi'
                            : 'kelompoks:id,work_order_id,kelompok_id,nama_kelompok,kategori,is_menerima,porsi_kecil,porsi_besar,total_penerima,status_alergi,rincian,detail_alergi',
                        'items',
                    ])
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
            'menus' => ['nullable', 'array'],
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

            $menusPayload = !empty($validated['menus']) && is_array($validated['menus'])
                ? array_values(array_filter($validated['menus'], 'is_array'))
                : [];
            $primaryMenu = $menusPayload[0] ?? null;

            $subMenus = !empty($primaryMenu['sub_menus']) && is_array($primaryMenu['sub_menus'])
                ? array_values(array_filter($primaryMenu['sub_menus']))
                : ($validated['sub_menus'] ?? []);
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

            // Nama Menu: jika multi-menu gabungkan ringkasannya; jika kosong pertahankan nama lama
            $inputNamaMenu = !empty($validated['nama_menu']) ? trim($validated['nama_menu']) : null;
            if (!empty($menusPayload)) {
                $namaMenu = WorkOrder::summarizeMenuNames($menusPayload, $inputNamaMenu ?: $validated['nomor_wo']);
            } elseif (($inputNamaMenu === null || $inputNamaMenu === '' || $inputNamaMenu === $validated['nomor_wo']) && $workOrder && !empty($workOrder->nama_menu) && $workOrder->nama_menu !== $workOrder->nomor_wo) {
                $namaMenu = $workOrder->nama_menu;
            } else {
                $namaMenu = !empty($inputNamaMenu) ? $inputNamaMenu : $validated['nomor_wo'];
            }

            $catatan = $validated['catatan'] ?? ($workOrder ? $workOrder->catatan : null);
            if (is_string($catatan)) {
                $decodedCatatan = json_decode($catatan, true);
                if (is_array($decodedCatatan)) {
                    $catatan = $decodedCatatan;
                }
            }
            if ($jadwalOperasional) {
                if (is_array($catatan)) {
                    $catatan['jadwal_operasional'] = $jadwalOperasional;
                } elseif (empty($catatan)) {
                    $catatan = ['jadwal_operasional' => $jadwalOperasional];
                }
            }
            if (!empty($menusPayload)) {
                if (!is_array($catatan)) {
                    $catatan = ['catatan_teks' => (string) $catatan];
                }
                $catatan['menus'] = $menusPayload;
            }

            $resolvedPorsiTambahan = !empty($menusPayload)
                ? (WorkOrder::sumPorsiTambahanFromMenus($menusPayload) ?? ($validated['porsi_tambahan'] ?? ($workOrder ? $workOrder->porsi_tambahan : null)))
                : ($validated['porsi_tambahan'] ?? ($workOrder ? $workOrder->porsi_tambahan : null));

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
                'sub_menu_alergi' => $primaryMenu['sub_menu_alergi'] ?? $validated['sub_menu_alergi'] ?? ($workOrder ? $workOrder->sub_menu_alergi : null),
                'jadwal_operasional' => $jadwalOperasional,
                'total_pm' => $validated['total_pm'],
                'total_pk' => $validated['total_pk'],
                'total_pb' => $validated['total_pb'],
                'total_alergi' => $validated['total_alergi'] ?? 0,
                'total_kelompok' => $validated['total_kelompok'] ?? 0,
                'akg_pk' => $primaryMenu['akg_pk'] ?? $validated['akg_pk'] ?? ($workOrder ? $workOrder->akg_pk : null),
                'akg_pb' => $primaryMenu['akg_pb'] ?? $validated['akg_pb'] ?? ($workOrder ? $workOrder->akg_pb : null),
                'akg_alergi' => $primaryMenu['akg_alergi'] ?? $validated['akg_alergi'] ?? ($workOrder ? $workOrder->akg_alergi : null),
                'food_cost_pk' => $primaryMenu['food_cost_pk'] ?? $validated['food_cost_pk'] ?? ($workOrder ? $workOrder->food_cost_pk : 0),
                'food_cost_pb' => $primaryMenu['food_cost_pb'] ?? $validated['food_cost_pb'] ?? ($workOrder ? $workOrder->food_cost_pb : 0),
                'total_anggaran_master' => $validated['total_anggaran_master'] ?? ($workOrder ? $workOrder->total_anggaran_master : 0),
                'porsi_tambahan' => $resolvedPorsiTambahan,
                'snapshot_pejabat' => MasterHistoryService::pejabatAsOf($unitSppg->id, $validated['tanggal_distribusi']),
                'catatan' => $catatan,
            ];

            if (\App\Support\SchemaCache::hasColumn('work_orders', 'menus') && !empty($menusPayload)) {
                $woData['menus'] = $menusPayload;
            }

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
                $existingPo = $workOrder->purchaseOrder;
                $poDateMatches = $existingPo->tanggal && $existingPo->tanggal->format('Y-m-d') === $validated['tanggal_distribusi'];
                $nomorPo = ($poDateMatches && !empty($existingPo->nomor_po))
                    ? $existingPo->nomor_po
                    : \App\Models\PurchaseOrder::generateNextNomor($unitSppg->id, $validated['tanggal_distribusi']);
                $existingPo->update([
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
                $hasKelMenuKey = \App\Support\SchemaCache::hasColumn('work_order_kelompoks', 'menu_key');
                $workOrder->kelompoks()->delete();
                foreach ($kelompoksInput as $kel) {
                    $kelId = $kel['kelompok_id'] ?? $kel['id'] ?? null;
                    $kpmSnap = $kelId ? MasterHistoryService::kpmSnapshotOnDate($unitSppg->id, (int) $kelId, $validated['tanggal_distribusi']) : null;
                    $kelRow = [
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
                    ];
                    if ($hasKelMenuKey) {
                        $kelRow['menu_key'] = !empty($kel['menu_key']) ? (string) $kel['menu_key'] : 'menu_1';
                    }
                    $workOrder->kelompoks()->create($kelRow);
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
            'menus' => ['nullable', 'array'],
            'kelompok_menu_map' => ['nullable', 'array'],
        ]);

        $menusPayload = !empty($validated['menus']) && is_array($validated['menus'])
            ? array_values(array_filter($validated['menus'], 'is_array'))
            : [];
        $primaryMenu = $menusPayload[0] ?? null;

        $subMenus = !empty($primaryMenu['sub_menus']) && is_array($primaryMenu['sub_menus'])
            ? array_values(array_filter($primaryMenu['sub_menus']))
            : ($validated['sub_menus'] ?? $workOrder->sub_menus ?? []);

        $resolvedNamaMenu = !empty($menusPayload)
            ? WorkOrder::summarizeMenuNames($menusPayload, $validated['nama_menu'])
            : $validated['nama_menu'];

        $catatan = $validated['catatan'] ?? $workOrder->catatan;
        if (is_string($catatan)) {
            $decodedCatatan = json_decode($catatan, true);
            if (is_array($decodedCatatan)) {
                $catatan = $decodedCatatan;
            }
        }
        if (!empty($menusPayload)) {
            if (!is_array($catatan)) {
                $catatan = ['catatan_teks' => (string) $catatan];
            }
            $catatan['menus'] = $menusPayload;
        }

        $resolvedPorsiTambahan = !empty($menusPayload)
            ? (WorkOrder::sumPorsiTambahanFromMenus($menusPayload) ?? ($validated['porsi_tambahan'] ?? $workOrder->porsi_tambahan))
            : ($validated['porsi_tambahan'] ?? $workOrder->porsi_tambahan);

        $updatePayload = [
            'nama_menu' => $resolvedNamaMenu,
            'sub_menus' => $subMenus,
            'sub_menu_1' => $subMenus[0] ?? $workOrder->sub_menu_1,
            'sub_menu_2' => $subMenus[1] ?? $workOrder->sub_menu_2,
            'sub_menu_3' => $subMenus[2] ?? $workOrder->sub_menu_3,
            'sub_menu_4' => $subMenus[3] ?? $workOrder->sub_menu_4,
            'sub_menu_5' => $subMenus[4] ?? $workOrder->sub_menu_5,
            'sub_menu_alergi' => $primaryMenu['sub_menu_alergi'] ?? $validated['sub_menu_alergi'] ?? $workOrder->sub_menu_alergi,
            'jadwal_operasional' => $validated['jadwal_operasional'] ?? $workOrder->jadwal_operasional,
            'akg_pk' => $primaryMenu['akg_pk'] ?? $validated['akg_pk'] ?? $workOrder->akg_pk,
            'akg_pb' => $primaryMenu['akg_pb'] ?? $validated['akg_pb'] ?? $workOrder->akg_pb,
            'akg_alergi' => $primaryMenu['akg_alergi'] ?? $validated['akg_alergi'] ?? $workOrder->akg_alergi,
            'porsi_tambahan' => $resolvedPorsiTambahan,
            'catatan' => $catatan,
            'status' => ($validated['status'] && $validated['status'] !== 'Draft')
                ? $validated['status']
                : ($workOrder->metode_wo === 'manual' ? 'Siap Produksi' : ($validated['status'] ?? $workOrder->status)),
        ];

        if (\App\Support\SchemaCache::hasColumn('work_orders', 'menus') && !empty($menusPayload)) {
            $updatePayload['menus'] = $menusPayload;
        }

        $workOrder->update($updatePayload);

        if (!empty($validated['kelompok_menu_map']) && is_array($validated['kelompok_menu_map']) && \App\Support\SchemaCache::hasColumn('work_order_kelompoks', 'menu_key')) {
            foreach ($validated['kelompok_menu_map'] as $woKelId => $mKey) {
                if (is_numeric($woKelId) && is_string($mKey) && trim($mKey) !== '') {
                    $workOrder->kelompoks()->where('id', (int) $woKelId)->update(['menu_key' => trim($mKey)]);
                }
            }
        }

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

        if ($workOrder->purchaseOrder && $workOrder->purchaseOrder->status_po === 'Draft PO') {
            $workOrder->purchaseOrder->update([
                'status_po' => 'Menunggu Verifikasi',
            ]);
        }

        return back()->with('success', "Work Order {$workOrder->nomor_wo} berhasil diajukan ke Keuangan (Pencatatan Transaksi).");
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

    /**
     * Upload dokumen wajib untuk Work Order metode manual (PO Bahan Pangan, Food Cost, Kandungan Gizi, Catatan Kerja).
     * Format diizinkan: Excel (.xls/.xlsx), Word (.doc/.docx), PDF (.pdf). Maksimal 100 KB per file.
     */
    public function uploadManualDokumen(Request $request, $id): RedirectResponse|JsonResponse
    {
        $user = $request->user();
        $unitSppg = $user?->getCachedUnitSppg();

        if (!$unitSppg) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Unit SPPG belum terdaftar.'], 403);
            }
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

        $allowedSlots = ['po_bahan', 'food_cost', 'kandungan_gizi', 'catatan_kerja'];
        $labels = [
            'po_bahan' => 'PO Bahan Pangan',
            'food_cost' => 'Food Cost',
            'kandungan_gizi' => 'Kandungan Gizi',
            'catatan_kerja' => 'Catatan Kerja',
        ];

        $isBatch = $request->hasFile('files') || $request->has('remove_slots');
        $docs = is_array($workOrder->manual_dokumen) ? $workOrder->manual_dokumen : [];
        $targetDir = "work-orders/manual-dokumen/{$unitSppg->id}/{$workOrder->id}";

        if ($isBatch) {
            $request->validate([
                'files' => ['nullable', 'array'],
                'files.*' => ['nullable', 'file', 'mimes:xls,xlsx,doc,docx,pdf', 'max:10240'],
                'remove_slots' => ['nullable', 'array'],
                'remove_slots.*' => ['string', 'in:po_bahan,food_cost,kandungan_gizi,catatan_kerja'],
            ], [
                'files.*.mimes' => 'Format file harus Excel (.xls/.xlsx), Word (.doc/.docx), atau PDF (.pdf).',
                'files.*.max' => 'Ukuran file maksimal 10 MB sebelum dikompres.',
            ]);

            $removeSlots = is_array($request->input('remove_slots')) ? $request->input('remove_slots') : [];
            $uploadedFiles = $request->file('files', []);

            $nextDocs = $docs;
            foreach ($removeSlots as $rmSlot) {
                if (in_array($rmSlot, $allowedSlots, true) && !array_key_exists($rmSlot, $uploadedFiles)) {
                    unset($nextDocs[$rmSlot]);
                }
            }

            $prepared = [];
            $cleanupTemps = function () use (&$prepared) {
                foreach ($prepared as $item) {
                    if (!empty($item['tempPath']) && file_exists($item['tempPath'])) {
                        @unlink($item['tempPath']);
                    }
                }
            };

            foreach ($uploadedFiles as $slotKey => $uploadedFile) {
                if (!in_array($slotKey, $allowedSlots, true) || !$uploadedFile) {
                    continue;
                }
                $res = $this->prepareManualDokumenUpload($uploadedFile);
                if (!$res['ok']) {
                    $cleanupTemps();
                    if ($request->expectsJson()) {
                        return response()->json(['message' => $res['error']], 422);
                    }
                    return back()->withErrors(['file' => $res['error']]);
                }
                $prepared[$slotKey] = array_merge($res, ['uploadedFile' => $uploadedFile]);
                $nextDocs[$slotKey] = [
                    'path' => 'pending',
                    'name' => $uploadedFile->getClientOriginalName(),
                    'size' => $res['finalSize'],
                    'ext' => $res['ext'],
                    'uploaded_at' => Carbon::now()->toIso8601String(),
                ];
            }

            $missingLabels = [];
            foreach ($allowedSlots as $reqSlot) {
                if (empty($nextDocs[$reqSlot]['path'])) {
                    $missingLabels[] = $labels[$reqSlot] ?? $reqSlot;
                }
            }
            if (!empty($missingLabels)) {
                $cleanupTemps();
                $errMsg = 'Harap lengkapi seluruh 4 dokumen wajib sebelum menyimpan (' . implode(', ', $missingLabels) . ' belum terisi).';
                if ($request->expectsJson()) {
                    return response()->json(['message' => $errMsg], 422);
                }
                return back()->withErrors(['file' => $errMsg]);
            }

            foreach ($removeSlots as $rmSlot) {
                if (!empty($docs[$rmSlot]['path']) && empty($prepared[$rmSlot])) {
                    \Illuminate\Support\Facades\Storage::disk('public')->delete($docs[$rmSlot]['path']);
                }
            }

            foreach ($prepared as $slotKey => $item) {
                if (!empty($docs[$slotKey]['path'])) {
                    \Illuminate\Support\Facades\Storage::disk('public')->delete($docs[$slotKey]['path']);
                }
                $filename = $slotKey . '_' . time() . '_' . \Illuminate\Support\Str::random(6) . '.' . $item['ext'];
                if ($item['wasCompressed'] && !empty($item['tempPath'])) {
                    $path = "{$targetDir}/{$filename}";
                    \Illuminate\Support\Facades\Storage::disk('public')->put($path, file_get_contents($item['tempPath']));
                    @unlink($item['tempPath']);
                } else {
                    $path = $item['uploadedFile']->storeAs($targetDir, $filename, 'public');
                }
                $nextDocs[$slotKey]['path'] = $path;
            }

            $workOrder->update(['manual_dokumen' => $nextDocs]);
            $message = "Seluruh dokumen wajib {$workOrder->nomor_wo} berhasil disimpan.";

            if ($request->expectsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => $message,
                    'manual_dokumen' => $nextDocs,
                ]);
            }

            return back()->with('success', $message);
        }

        $validated = $request->validate([
            'slot' => ['required', 'string', 'in:po_bahan,food_cost,kandungan_gizi,catatan_kerja'],
            'file' => ['required', 'file', 'mimes:xls,xlsx,doc,docx,pdf', 'max:10240'],
        ], [
            'slot.required' => 'Jenis dokumen wajib dipilih.',
            'slot.in' => 'Jenis dokumen tidak valid.',
            'file.required' => 'File dokumen wajib dipilih.',
            'file.mimes' => 'Format file harus Excel (.xls/.xlsx), Word (.doc/.docx), atau PDF (.pdf).',
            'file.max' => 'Ukuran file maksimal 10 MB sebelum dikompres.',
        ]);

        $file = $request->file('file');
        $res = $this->prepareManualDokumenUpload($file);
        if (!$res['ok']) {
            if ($request->expectsJson()) {
                return response()->json(['message' => $res['error']], 422);
            }
            return back()->withErrors(['file' => $res['error']]);
        }

        $slot = $validated['slot'];
        if (!empty($docs[$slot]['path'])) {
            \Illuminate\Support\Facades\Storage::disk('public')->delete($docs[$slot]['path']);
        }

        $ext = $res['ext'];
        $originalSize = $res['originalSize'];
        $finalSize = $res['finalSize'];
        $wasCompressed = $res['wasCompressed'];
        $filename = $slot . '_' . time() . '_' . \Illuminate\Support\Str::random(6) . '.' . $ext;
        if ($wasCompressed && !empty($res['tempPath'])) {
            $path = "{$targetDir}/{$filename}";
            \Illuminate\Support\Facades\Storage::disk('public')->put($path, file_get_contents($res['tempPath']));
            @unlink($res['tempPath']);
        } else {
            $path = $file->storeAs($targetDir, $filename, 'public');
        }

        $docs[$slot] = [
            'path' => $path,
            'name' => $file->getClientOriginalName(),
            'size' => $finalSize,
            'ext' => $ext,
            'uploaded_at' => Carbon::now()->toIso8601String(),
        ];

        $workOrder->update(['manual_dokumen' => $docs]);

        $slotLabel = $labels[$slot] ?? $slot;
        $message = $wasCompressed
            ? "Dokumen {$slotLabel} dikompres (" . (int) ceil($originalSize / 1024) . " KB -> " . (int) ceil($finalSize / 1024) . " KB) dan berhasil diunggah."
            : "Dokumen {$slotLabel} untuk {$workOrder->nomor_wo} berhasil diunggah.";

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => $message,
                'compressed' => $wasCompressed,
                'original_size' => $originalSize,
                'final_size' => $finalSize,
                'manual_dokumen' => $docs,
            ]);
        }

        return back()->with('success', $message);
    }

    private function prepareManualDokumenUpload(\Illuminate\Http\UploadedFile $file): array
    {
        $ext = strtolower($file->getClientOriginalExtension());
        $originalSize = (int) $file->getSize();

        if ($originalSize <= 102400) {
            return [
                'ok' => true,
                'ext' => $ext,
                'originalSize' => $originalSize,
                'finalSize' => $originalSize,
                'wasCompressed' => false,
                'tempPath' => null,
            ];
        }

        if (in_array($ext, ['xlsx', 'docx'], true)) {
            $compressedTempPath = tempnam(sys_get_temp_dir(), 'wo_doc_');
            $ok = $this->compressOfficeZipToMaxBytes($file->getRealPath(), $compressedTempPath, 102400);
            if (!$ok || !file_exists($compressedTempPath) || filesize($compressedTempPath) > 102400) {
                $bestKb = ($compressedTempPath && file_exists($compressedTempPath))
                    ? (int) ceil(filesize($compressedTempPath) / 1024)
                    : (int) ceil($originalSize / 1024);
                if ($compressedTempPath && file_exists($compressedTempPath)) {
                    @unlink($compressedTempPath);
                }
                return [
                    'ok' => false,
                    'error' => "File " . strtoupper($ext) . " hasil kompresi masih {$bestKb} KB (melebihi batas 100 KB).",
                ];
            }
            return [
                'ok' => true,
                'ext' => $ext,
                'originalSize' => $originalSize,
                'finalSize' => (int) filesize($compressedTempPath),
                'wasCompressed' => true,
                'tempPath' => $compressedTempPath,
            ];
        }

        $errMsg = in_array($ext, ['xls', 'doc'], true)
            ? "File " . strtoupper($ext) . " melebihi 100 KB. Simpan sebagai .xlsx, .docx, atau .pdf agar dapat dikompres otomatis."
            : 'Ukuran file maksimal 100 KB per file.';

        return [
            'ok' => false,
            'error' => $errMsg,
        ];
    }

    /**
     * Kompres berkas Office Open XML (.xlsx / .docx) agar <= maxBytes dengan DEFLATE level 9 dan pengecilan gambar media.
     */
    private function compressOfficeZipToMaxBytes(string $sourcePath, string $destPath, int $maxBytes): bool
    {
        if (!class_exists(\ZipArchive::class)) {
            return false;
        }

        $passes = [
            ['compressMedia' => false, 'maxDim' => 0, 'jpegQuality' => 80, 'paletteColors' => 0],
            ['compressMedia' => true, 'maxDim' => 480, 'jpegQuality' => 65, 'paletteColors' => 128],
            ['compressMedia' => true, 'maxDim' => 300, 'jpegQuality' => 45, 'paletteColors' => 64],
            ['compressMedia' => true, 'maxDim' => 180, 'jpegQuality' => 28, 'paletteColors' => 32],
        ];

        foreach ($passes as $pass) {
            $srcZip = new \ZipArchive();
            if ($srcZip->open($sourcePath) !== true) {
                return false;
            }

            $outZip = new \ZipArchive();
            if ($outZip->open($destPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
                $srcZip->close();
                return false;
            }

            for ($i = 0; $i < $srcZip->numFiles; $i++) {
                $name = $srcZip->getNameIndex($i);
                if ($name === false) {
                    continue;
                }
                if (str_starts_with($name, 'docProps/thumbnail.')) {
                    continue;
                }
                if (str_ends_with($name, '/')) {
                    $outZip->addEmptyDir($name);
                    continue;
                }

                $content = $srcZip->getFromIndex($i);
                if ($content === false) {
                    continue;
                }

                if (
                    $pass['compressMedia'] &&
                    function_exists('imagecreatefromstring') &&
                    (str_starts_with($name, 'xl/media/') || str_starts_with($name, 'word/media/'))
                ) {
                    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
                    if (in_array($ext, ['png', 'jpg', 'jpeg'], true)) {
                        $compressedImg = $this->compressEmbeddedOfficeImage($content, $ext, $pass['maxDim'], $pass['jpegQuality'], $pass['paletteColors']);
                        if ($compressedImg !== null && strlen($compressedImg) < strlen($content)) {
                            $content = $compressedImg;
                        }
                    }
                }

                $outZip->addFromString($name, $content);
                $idx = $outZip->numFiles - 1;
                if ($idx >= 0) {
                    $outZip->setCompressionIndex($idx, \ZipArchive::CM_DEFLATE, 9);
                }
            }

            $srcZip->close();
            $outZip->close();

            clearstatcache(true, $destPath);
            if (file_exists($destPath) && filesize($destPath) <= $maxBytes) {
                return true;
            }
        }

        return false;
    }

    private function compressEmbeddedOfficeImage(string $rawBytes, string $ext, int $maxDim, int $jpegQuality, int $paletteColors): ?string
    {
        $im = @imagecreatefromstring($rawBytes);
        if (!$im) {
            return null;
        }

        $w = imagesx($im);
        $h = imagesy($im);
        if ($w <= 0 || $h <= 0) {
            imagedestroy($im);
            return null;
        }

        $largest = max($w, $h);
        $flattenWhite = $ext === 'png' && $paletteColors > 0 && $paletteColors <= 64;
        $target = $im;

        if (($maxDim > 0 && $largest > $maxDim) || $flattenWhite) {
            $scale = ($maxDim > 0 && $largest > $maxDim) ? ($maxDim / $largest) : 1.0;
            $newW = max(1, (int) round($w * $scale));
            $newH = max(1, (int) round($h * $scale));
            $resized = imagecreatetruecolor($newW, $newH);
            if ($ext === 'png' && !$flattenWhite) {
                imagealphablending($resized, false);
                imagesavealpha($resized, true);
                $transparent = imagecolorallocatealpha($resized, 255, 255, 255, 127);
                imagefilledrectangle($resized, 0, 0, $newW, $newH, $transparent);
            } else {
                imagealphablending($resized, true);
                $white = imagecolorallocate($resized, 255, 255, 255);
                imagefilledrectangle($resized, 0, 0, $newW, $newH, $white);
            }
            imagecopyresampled($resized, $im, 0, 0, 0, 0, $newW, $newH, $w, $h);
            imagedestroy($im);
            $target = $resized;
        }

        ob_start();
        if ($ext === 'png') {
            if ($flattenWhite) {
                @imagetruecolortopalette($target, false, $paletteColors);
            }
            imagepng($target, null, 9);
        } else {
            imagejpeg($target, null, $jpegQuality);
        }
        $out = ob_get_clean();
        imagedestroy($target);

        return ($out !== false && strlen($out) > 0) ? $out : null;
    }

    /**
     * Hapus salah satu dokumen wajib Work Order metode manual.
     */
    public function deleteManualDokumen(Request $request, $id, string $slot): RedirectResponse|JsonResponse
    {
        $user = $request->user();
        $unitSppg = $user?->getCachedUnitSppg();

        if (!$unitSppg) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Unit SPPG belum terdaftar.'], 403);
            }
            return back()->with('error', 'Unit SPPG belum terdaftar.');
        }

        if (!in_array($slot, ['po_bahan', 'food_cost', 'kandungan_gizi', 'catatan_kerja'], true)) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Jenis dokumen tidak valid.'], 422);
            }
            return back()->with('error', 'Jenis dokumen tidak valid.');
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

        $docs = is_array($workOrder->manual_dokumen) ? $workOrder->manual_dokumen : [];
        if (!empty($docs[$slot]['path'])) {
            \Illuminate\Support\Facades\Storage::disk('public')->delete($docs[$slot]['path']);
        }
        unset($docs[$slot]);

        $workOrder->update(['manual_dokumen' => $docs]);

        $labels = [
            'po_bahan' => 'PO Bahan Pangan',
            'food_cost' => 'Food Cost',
            'kandungan_gizi' => 'Kandungan Gizi',
            'catatan_kerja' => 'Catatan Kerja',
        ];
        $slotLabel = $labels[$slot] ?? $slot;
        $message = "Dokumen {$slotLabel} pada {$workOrder->nomor_wo} berhasil dihapus.";

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => $message,
                'manual_dokumen' => $docs,
            ]);
        }

        return back()->with('success', $message);
    }

    /**
     * Download dokumen wajib Work Order metode manual (hanya download, tanpa expose path/ID).
     */
    public function downloadManualDokumen(Request $request, $id, string $slot)
    {
        $user = $request->user();
        $unitSppg = $user?->getCachedUnitSppg();

        if (!$unitSppg) {
            abort(403, 'Unit SPPG belum terdaftar.');
        }

        if (!in_array($slot, ['po_bahan', 'food_cost', 'kandungan_gizi', 'catatan_kerja'], true)) {
            abort(404, 'Jenis dokumen tidak valid.');
        }

        $workOrder = WorkOrder::where('unit_sppg_id', $unitSppg->id)
            ->where(function ($query) use ($id) {
                $idStr = (string) $id;
                if (\Illuminate\Support\Str::isUuid($idStr)) {
                    $query->where('uuid', $idStr);
                } elseif (is_numeric($idStr)) {
                    $query->where('id', (int) $idStr);
                } else {
                    $query->where('nomor_wo', $idStr);
                }
            })
            ->firstOrFail();

        $docs = is_array($workOrder->manual_dokumen) ? $workOrder->manual_dokumen : [];
        $entry = $docs[$slot] ?? null;

        if (empty($entry['path']) || !\Illuminate\Support\Facades\Storage::disk('public')->exists($entry['path'])) {
            abort(404, 'File dokumen tidak ditemukan.');
        }

        $downloadName = $entry['name'] ?? ($slot . '.' . ($entry['ext'] ?? 'pdf'));
        $safeName = str_replace(['"', "\r", "\n", '/', '\\'], '_', $downloadName);
        $ext = strtolower((string) ($entry['ext'] ?? pathinfo($entry['path'], PATHINFO_EXTENSION)));

        if ($request->boolean('preview') && $ext === 'pdf') {
            return \Illuminate\Support\Facades\Storage::disk('public')->response(
                $entry['path'],
                $safeName,
                [
                    'Content-Type' => 'application/pdf',
                    'Content-Disposition' => 'inline; filename="' . $safeName . '"',
                ]
            );
        }

        return \Illuminate\Support\Facades\Storage::disk('public')->download(
            $entry['path'],
            $safeName,
            ['Content-Disposition' => 'attachment; filename="' . $safeName . '"']
        );
    }
}
