<?php

namespace App\Http\Controllers;

use App\Models\KelompokPenerimaManfaat;
use App\Models\Petugas;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\WorkOrder;
use App\Models\WorkOrderItem;
use App\Models\WorkOrderKelompok;
use App\Models\Periode;
use App\Models\Resep;
use App\Services\MasterHistoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class GiziController extends Controller
{
    /**
     * Tampilkan halaman utama gizi (default ke sub menu Database Pangan).
     */
    public function index(Request $request): Response|RedirectResponse
    {
        $user = $request->user();
        $tabMap = [
            'database-pangan' => 'menu_database_pangan',
            'tkpi' => 'menu_database_pangan',
            'analisa-pm' => 'menu_analisa_pm',
            'rancang-menu' => 'menu_rancang_otomatis',
            'rancang-menu-otomatis' => 'menu_rancang_otomatis',
            'buat-menu' => 'menu_rancang_otomatis',
            'rancang-menu-manual' => 'menu_rancang_manual',
            'daftar-menu' => 'menu_daftar_menu',
            'kalender-menu' => 'menu_kalender_menu',
            'resep' => 'menu_resep',
        ];

        $tab = $request->query('tab');
        if ($tab) {
            $requiredAction = $tabMap[$tab] ?? 'menu_database_pangan';
            if ($user && !\App\Services\HakAksesService::can($user, 'gizi', $requiredAction)) {
                return redirect()->route('dashboard')->with('error', 'Akses ditolak untuk sub-menu Gizi yang dipilih.');
            }
            if ($tab === 'rancang-menu-manual') {
                return $this->rancangMenuManual($request);
            }
            if ($tab === 'rancang-menu' || $tab === 'rancang-menu-otomatis' || $tab === 'buat-menu') {
                return $this->rancangMenu($request);
            }
            if ($tab === 'daftar-menu') {
                return $this->daftarMenu($request);
            }
            if ($tab === 'analisa-pm') {
                return $this->analisaPm($request);
            }
            if ($tab === 'kalender-menu') {
                return $this->kalenderMenu($request);
            }
            if ($tab === 'resep') {
                return $this->resep($request);
            }
            return $this->renderGiziView($request, $tab);
        }

        $fallbackOrder = [
            'menu_database_pangan' => fn() => $this->renderGiziView($request, 'database-pangan'),
            'menu_analisa_pm' => fn() => $this->analisaPm($request),
            'menu_rancang_otomatis' => fn() => $this->rancangMenuOtomatis($request),
            'menu_rancang_manual' => fn() => $this->rancangMenuManual($request),
            'menu_daftar_menu' => fn() => $this->daftarMenu($request),
            'menu_kalender_menu' => fn() => $this->kalenderMenu($request),
            'menu_resep' => fn() => $this->resep($request),
        ];

        foreach ($fallbackOrder as $action => $handler) {
            if (!$user || \App\Services\HakAksesService::can($user, 'gizi', $action)) {
                return $handler();
            }
        }

        return $this->renderGiziView($request, 'database-pangan');
    }

    /**
     * Sub-menu 1: Database Pangan (NutriSurvey Indo .fta & Kemenkes .csv).
     */
    public function databasePangan(Request $request): Response
    {
        return $this->renderGiziView($request, 'database-pangan');
    }

    /**
     * Alias backwards-compatibility untuk route /gizi/tkpi.
     */
    public function tkpi(Request $request): Response
    {
        return $this->databasePangan($request);
    }

    /**
     * Sub-menu 2: Analisa PM (Analisa Penerima Manfaat & Porsi Sasaran).
     */
    public function analisaPm(Request $request): Response
    {
        return $this->renderGiziView($request, 'analisa-pm');
    }

    /**
     * Sub-menu 3: Daftar Menu (Jadwal & Siklus Menu Harian MBG).
     */
    public function daftarMenu(Request $request): Response
    {
        return $this->renderGiziView($request, 'daftar-menu');
    }

    /**
     * Sub-menu 4: Rancang Menu (Perencanaan Produksi & Formulasi Gizi).
     */
    public function rancangMenu(Request $request): Response|RedirectResponse
    {
        $rawTarget = $request->query('id') ?: ($request->query('uuid') ?: $request->query('wo_id'));

        // Jika ada target WO (id, uuid, wo_id) atau tanggal, pastikan redirect serentak ke ?id=[uuid nya]
        if ($rawTarget || $request->has('tanggal')) {
            $user = $request->user();
            $unitSppg = $user?->getCachedUnitSppg();
            if ($unitSppg) {
                $query = WorkOrder::where('unit_sppg_id', $unitSppg->id);
                if ($rawTarget) {
                    $rawTargetStr = (string) $rawTarget;
                    $query->where(function ($q) use ($rawTargetStr) {
                        if (is_numeric($rawTargetStr)) {
                            $q->where('id', (int) $rawTargetStr);
                        } elseif (\Illuminate\Support\Str::isUuid($rawTargetStr)) {
                            $q->where('uuid', $rawTargetStr);
                        } else {
                            $q->where('nomor_wo', $rawTargetStr);
                        }
                    });
                } elseif ($request->has('tanggal')) {
                    $query->where('tanggal_distribusi', $request->query('tanggal'));
                }
                $targetWo = $query->first();
                if ($targetWo) {
                    if (empty($targetWo->uuid)) {
                        $targetWo->uuid = (string) \Illuminate\Support\Str::uuid();
                        $targetWo->saveQuietly();
                    }
                    // Jika URL saat ini belum menggunakan ?id=[uuid], redirect serentak ke ?id=[uuid nya]
                    if ($request->query('id') !== $targetWo->uuid) {
                        $params = ['id' => $targetWo->uuid];
                        if ($request->has('step')) {
                            $params['step'] = $request->query('step');
                        }
                        if ($request->filled('from')) {
                            $params['from'] = $request->query('from');
                        }
                        if ($request->filled('return_tanggal')) {
                            $params['return_tanggal'] = $request->query('return_tanggal');
                        }
                        return redirect()->route('gizi.rancang-menu', $params);
                    }
                }
            }
        }

        return $this->renderGiziView($request, 'rancang-menu', $request->query('step'));
    }

    /**
     * Sub-menu 4a: Rancang Menu Otomatis.
     */
    public function rancangMenuOtomatis(Request $request): Response|RedirectResponse
    {
        return $this->rancangMenu($request);
    }

    /**
     * Sub-menu 4b: Rancang Menu Manual (Formulasi Gizi & Menu Secara Mandiri per Work Order).
     */
    public function rancangMenuManual(Request $request): Response|RedirectResponse
    {
        $rawTarget = $request->query('id') ?: ($request->query('uuid') ?: $request->query('wo_id'));

        if ($rawTarget || $request->has('tanggal')) {
            $user = $request->user();
            $unitSppg = $user?->getCachedUnitSppg();
            if ($unitSppg) {
                $query = WorkOrder::where('unit_sppg_id', $unitSppg->id);
                if ($rawTarget) {
                    $rawTargetStr = (string) $rawTarget;
                    $query->where(function ($q) use ($rawTargetStr) {
                        if (is_numeric($rawTargetStr)) {
                            $q->where('id', (int) $rawTargetStr);
                        } elseif (\Illuminate\Support\Str::isUuid($rawTargetStr)) {
                            $q->where('uuid', $rawTargetStr);
                        } else {
                            $q->where('nomor_wo', $rawTargetStr);
                        }
                    });
                } elseif ($request->has('tanggal')) {
                    $query->where('tanggal_distribusi', $request->query('tanggal'));
                }
                $targetWo = $query->first();
                if ($targetWo) {
                    if (empty($targetWo->uuid)) {
                        $targetWo->uuid = (string) \Illuminate\Support\Str::uuid();
                        $targetWo->saveQuietly();
                    }
                    if ($request->query('id') !== $targetWo->uuid) {
                        $params = ['id' => $targetWo->uuid];
                        if ($request->filled('from')) {
                            $params['from'] = $request->query('from');
                        }
                        if ($request->filled('return_tanggal')) {
                            $params['return_tanggal'] = $request->query('return_tanggal');
                        }
                        return redirect()->route('gizi.rancang-menu-manual', $params);
                    }
                }
            }
        }

        return $this->renderGiziView($request, 'rancang-menu-manual');
    }

    /**
     * Alias Buat Menu.
     */
    public function buatMenu(Request $request): Response|RedirectResponse
    {
        return $this->rancangMenu($request);
    }

    /**
     * Sub-menu 5: Kalender Menu (Jadwal & Siklus Menu Harian MBG).
     */
    public function kalenderMenu(Request $request): Response
    {
        return $this->renderGiziView($request, 'kalender-menu');
    }

    /**
     * Sub-menu 6: Koleksi Resep Menu & Sub Menu MBG.
     */
    public function resep(Request $request): Response
    {
        return $this->renderGiziView($request, 'resep');
    }

    /**
     * API: Ambil daftar koleksi resep (sub_menu maupun paket_menu).
     */
    public function getResepList(Request $request): JsonResponse
    {
        $user = $request->user();
        $unitSppg = $user?->getCachedUnitSppg();
        if (!$unitSppg) {
            return response()->json(['success' => false, 'data' => []]);
        }

        $query = Resep::where('unit_sppg_id', $unitSppg->id);

        if ($request->filled('tipe') && $request->query('tipe') !== 'all') {
            $query->where('tipe', $request->query('tipe'));
        }

        if ($request->filled('kategori') && $request->query('kategori') !== 'all') {
            $query->where('kategori', $request->query('kategori'));
        }

        if ($request->filled('search')) {
            $s = \App\Support\SqlHelper::escapeLike(trim((string) $request->query('search')));
            $query->where(function ($q) use ($s) {
                $q->where('nama_resep', 'ilike', "%{$s}%")
                  ->orWhere('asal_menu', 'ilike', "%{$s}%")
                  ->orWhere('kategori', 'ilike', "%{$s}%");
            });
        }

        $reseps = $query->orderBy('created_at', 'desc')->get();

        return response()->json([
            'success' => true,
            'data' => $reseps,
        ]);
    }

    /**
     * API: Simpan resep baru (baik per sub-menu maupun 1 keseluruhan paket menu).
     */
    public function storeResep(Request $request): JsonResponse
    {
        $user = $request->user();
        $unitSppg = $user?->getCachedUnitSppg();
        if (!$unitSppg) {
            return response()->json(['success' => false, 'message' => 'Unit SPPG tidak ditemukan.'], 403);
        }

        $validated = $request->validate([
            'nama_resep' => 'required|string|max:255',
            'tipe' => 'required|string|in:sub_menu,paket_menu',
            'kategori' => 'nullable|string|max:100',
            'asal_menu' => 'nullable|string|max:255',
            'deskripsi' => 'nullable|string',
            'data_resep' => 'required|array',
        ]);

        $resep = Resep::create([
            'unit_sppg_id' => $unitSppg->id,
            'user_id' => $user->id,
            'nama_resep' => $validated['nama_resep'],
            'tipe' => $validated['tipe'],
            'kategori' => $validated['kategori'] ?? ($validated['tipe'] === 'paket_menu' ? 'Paket Lengkap' : 'Lainnya'),
            'asal_menu' => $validated['asal_menu'] ?? null,
            'deskripsi' => $validated['deskripsi'] ?? null,
            'data_resep' => $validated['data_resep'],
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Resep berhasil disimpan ke Koleksi Resep.',
            'data' => $resep,
        ]);
    }

    /**
     * API: Perbarui data resep yang tersimpan.
     */
    public function updateResep(Request $request, $id): JsonResponse
    {
        $user = $request->user();
        $unitSppg = $user?->getCachedUnitSppg();
        if (!$unitSppg) {
            return response()->json(['success' => false, 'message' => 'Unit SPPG tidak ditemukan.'], 403);
        }

        $resep = Resep::where('unit_sppg_id', $unitSppg->id)
            ->where(function ($q) use ($id) {
                if (is_numeric($id)) {
                    $q->where('id', (int) $id);
                } else {
                    $q->where('uuid', (string) $id);
                }
            })->first();

        if (!$resep) {
            return response()->json(['success' => false, 'message' => 'Resep tidak ditemukan.'], 404);
        }

        $validated = $request->validate([
            'nama_resep' => 'sometimes|required|string|max:255',
            'tipe' => 'sometimes|required|string|in:sub_menu,paket_menu',
            'kategori' => 'nullable|string|max:100',
            'asal_menu' => 'nullable|string|max:255',
            'deskripsi' => 'nullable|string',
            'data_resep' => 'sometimes|required|array',
        ]);

        $resep->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'Resep berhasil diperbarui.',
            'data' => $resep,
        ]);
    }

    /**
     * API: Hapus resep yang tersimpan.
     */
    public function destroyResep(Request $request, $id): JsonResponse
    {
        $user = $request->user();
        $unitSppg = $user?->getCachedUnitSppg();
        if (!$unitSppg) {
            return response()->json(['success' => false, 'message' => 'Unit SPPG tidak ditemukan.'], 403);
        }

        $resep = Resep::where('unit_sppg_id', $unitSppg->id)
            ->where(function ($q) use ($id) {
                if (is_numeric($id)) {
                    $q->where('id', (int) $id);
                } else {
                    $q->where('uuid', (string) $id);
                }
            })->first();

        if (!$resep) {
            return response()->json(['success' => false, 'message' => 'Resep tidak ditemukan.'], 404);
        }

        $resep->delete();

        return response()->json([
            'success' => true,
            'message' => 'Resep berhasil dihapus.',
        ]);
    }

    /**
     * Simpan (Create / Update) Work Order beserta Items, Kelompoks, dan Otomatisasi PO Keuangan.
     */
    public function storeWorkOrder(Request $request): RedirectResponse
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
            'nama_menu' => ['required', 'string', 'max:255'],
            'siklus_ke' => ['nullable', 'integer'],
            'status' => ['required', 'string'],
            'database_pangan' => ['nullable', 'string', 'max:30'],
            'sub_menus' => ['nullable', 'array'],
            'sub_menu_1' => ['nullable', 'string'],
            'sub_menu_2' => ['nullable', 'string'],
            'sub_menu_3' => ['nullable', 'string'],
            'sub_menu_4' => ['nullable', 'string'],
            'sub_menu_5' => ['nullable', 'string'],
            'sub_menu_alergi' => ['nullable', 'array'],
            'komponen_energi' => ['nullable', 'string'],
            'komponen_protein' => ['nullable', 'string'],
            'komponen_lemak' => ['nullable', 'string'],
            'komponen_karbohidrat' => ['nullable', 'string'],
            'komponen_serat' => ['nullable', 'string'],
            'total_pm' => ['required', 'integer'],
            'total_pk' => ['required', 'integer'],
            'total_pb' => ['required', 'integer'],
            'total_alergi' => ['nullable', 'integer'],
            'total_kelompok' => ['nullable', 'integer'],
            'akg_pk' => ['nullable', 'array'],
            'akg_pb' => ['nullable', 'array'],
            'food_cost_pk' => ['nullable', 'numeric'],
            'food_cost_pb' => ['nullable', 'numeric'],
            'current_step' => ['nullable', 'integer'],
            'total_anggaran_master' => ['nullable', 'numeric'],
            'items' => ['nullable', 'array'],
            'kelompoks' => ['nullable', 'array'],
            'catatan' => ['nullable'],
            'jadwal_operasional' => ['nullable', 'array'],
            'porsi_tambahan' => ['nullable', 'array'],
            'akg_alergi' => ['nullable', 'array'],
            'metode_wo' => ['nullable', 'string'],
            'menus' => ['nullable', 'array'],
        ]);

        $targetId = $validated['id'] ?? ($request->route('id') ?? $request->input('uuid'));

        // Validasi 1 Work Order per 1 Tanggal Distribusi dalam unit SPPG
        $existingWoOnDate = WorkOrder::where('unit_sppg_id', $unitSppg->id)
            ->where('tanggal_distribusi', $validated['tanggal_distribusi'])
            ->first();

        if ($existingWoOnDate) {
            $isSameWo = false;
            if (!empty($validated['id']) && is_numeric($validated['id']) && (int) $existingWoOnDate->id === (int) $validated['id']) {
                $isSameWo = true;
            } elseif (!empty($validated['uuid']) && (string) $existingWoOnDate->uuid === (string) $validated['uuid']) {
                $isSameWo = true;
            } elseif ($targetId) {
                if (is_numeric($targetId) && (int) $existingWoOnDate->id === (int) $targetId) {
                    $isSameWo = true;
                } elseif (\Illuminate\Support\Str::isUuid((string) $targetId) && (string) $existingWoOnDate->uuid === (string) $targetId) {
                    $isSameWo = true;
                } elseif ($existingWoOnDate->nomor_wo === (string) $targetId) {
                    $isSameWo = true;
                }
            } elseif ($existingWoOnDate->nomor_wo === $validated['nomor_wo']) {
                $isSameWo = true;
            }

            if (!$isSameWo) {
                return back()->with('error', 'Hanya diperbolehkan 1 Work Order per tanggal distribusi. Tanggal ' . $validated['tanggal_distribusi'] . ' sudah terdaftar untuk menu "' . $existingWoOnDate->nama_menu . '" (' . $existingWoOnDate->nomor_wo . ').');
            }
        }

        DB::transaction(function () use ($unitSppg, $validated, $targetId) {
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
                    $validated['sub_menu_1'] ?? $validated['komponen_energi'] ?? null,
                    $validated['sub_menu_2'] ?? $validated['komponen_protein'] ?? null,
                    $validated['sub_menu_3'] ?? $validated['komponen_lemak'] ?? null,
                    $validated['sub_menu_4'] ?? $validated['komponen_karbohidrat'] ?? null,
                    $validated['sub_menu_5'] ?? $validated['komponen_serat'] ?? null,
                ]));
            }
            if (empty($subMenus) && $workOrder && !empty($workOrder->sub_menus)) {
                $subMenus = $workOrder->sub_menus;
            }

            $jadwalOperasional = $validated['jadwal_operasional'] ?? ($validated['catatan']['jadwal_operasional'] ?? null);
            if (empty($jadwalOperasional) && $workOrder && !empty($workOrder->jadwal_operasional)) {
                $jadwalOperasional = $workOrder->jadwal_operasional;
            }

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
                'status' => $validated['status'],
                'database_pangan' => $validated['database_pangan'] ?? ($workOrder ? $workOrder->database_pangan : 'tkpi2020'),
                'current_step' => $validated['current_step'] ?? ($workOrder ? $workOrder->current_step : 1),
                'sub_menus' => $subMenus,
                'sub_menu_1' => $subMenus[0] ?? ($workOrder ? $workOrder->sub_menu_1 : null),
                'sub_menu_2' => $subMenus[1] ?? ($workOrder ? $workOrder->sub_menu_2 : null),
                'sub_menu_3' => $subMenus[2] ?? ($workOrder ? $workOrder->sub_menu_3 : null),
                'sub_menu_4' => $subMenus[3] ?? ($workOrder ? $workOrder->sub_menu_4 : null),
                'sub_menu_5' => $subMenus[4] ?? ($workOrder ? $workOrder->sub_menu_5 : null),
                'sub_menu_alergi' => $primaryMenu['sub_menu_alergi'] ?? $validated['sub_menu_alergi'] ?? ($workOrder ? $workOrder->sub_menu_alergi : null),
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
                'catatan' => $catatan,
                'jadwal_operasional' => $jadwalOperasional,
                'porsi_tambahan' => $resolvedPorsiTambahan,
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

            // Sync Items jika disediakan di request
            if (isset($validated['items'])) {
                $hasItemMenuKey = \App\Support\SchemaCache::hasColumn('work_order_items', 'menu_key');
                $workOrder->items()->delete();
                foreach ($validated['items'] as $item) {
                    $itemRow = [
                        'sub_menu_key' => $item['sub_menu_key'] ?? null,
                        'sub_menu_block_id' => $item['sub_menu_block_id'] ?? null,
                        'nama_sub_menu' => $item['nama_sub_menu'] ?? null,
                        'tkpi_id' => $item['tkpi_id'] ?? $item['id'] ?? null,
                        'nama' => $item['nama'] ?? 'Bahan',
                        'nama_po' => $item['nama_po'] ?? $item['nama'] ?? 'Bahan',
                        'kategori' => $item['kategori'] ?? 'Lainnya',
                        'satuan' => $item['satuan'] ?? 'Kg',
                        'jenis' => $item['jenis'] ?? 'bahan_baku',
                        'tipe_porsi' => $item['tipe_porsi'] ?? 'normal',
                        'jenis_alergi' => $item['jenis_alergi'] ?? null,
                        'alergen' => $item['alergen'] ?? null,
                        'gram_pk' => $item['gram_pk'] ?? 0,
                        'gram_pb' => $item['gram_pb'] ?? 0,
                        'bdd' => $item['bdd'] ?? 100,
                        'buffer' => $item['buffer'] ?? 0,
                        'gross_kg_pk' => $item['grossKgPK'] ?? 0,
                        'gross_kg_pb' => $item['grossKgPB'] ?? 0,
                        'total_gross_kg' => $item['totalGrossKg'] ?? 0,
                        'harga_master' => $item['harga_master'] ?? 0,
                        'subtotal_master' => $item['subtotalMaster'] ?? 0,
                        'nutrisi_pk' => $item['nutrisiPK'] ?? null,
                        'nutrisi_pb' => $item['nutrisiPB'] ?? null,
                        'keterangan' => $item['keterangan'] ?? null,
                    ];
                    if ($hasItemMenuKey) {
                        $itemRow['menu_key'] = !empty($item['menu_key']) ? (string) $item['menu_key'] : 'menu_1';
                    }
                    $workOrder->items()->create($itemRow);
                }
            }

            // Sync Kelompoks snapshot
            if (!empty($validated['kelompoks'])) {
                $hasKelMenuKey = \App\Support\SchemaCache::hasColumn('work_order_kelompoks', 'menu_key');
                $workOrder->kelompoks()->delete();
                foreach ($validated['kelompoks'] as $kel) {
                    $kelRow = [
                        'kelompok_id' => $kel['kelompok_id'] ?? $kel['id'] ?? null,
                        'nama_kelompok' => $kel['nama_kelompok'] ?? 'Kelompok',
                        'kategori' => $kel['kategori'] ?? 'Sekolah',
                        'is_menerima' => $kel['is_menerima'] ?? true,
                        'porsi_kecil' => $kel['total_porsi_kecil'] ?? $kel['porsi_kecil'] ?? 0,
                        'porsi_besar' => $kel['total_porsi_besar'] ?? $kel['porsi_besar'] ?? 0,
                        'total_penerima' => $kel['total_penerima'] ?? 0,
                        'status_alergi' => $kel['status_alergi'] ?? null,
                        'rincian' => $kel['rincian'] ?? null,
                        'detail_alergi' => $kel['detail_alergi'] ?? null,
                    ];
                    if ($hasKelMenuKey) {
                        $kelRow['menu_key'] = !empty($kel['menu_key']) ? (string) $kel['menu_key'] : 'menu_1';
                    }
                    $workOrder->kelompoks()->create($kelRow);
                }
            }

            // Otomatisasi Purchase Order (PO) ke tabel Keuangan (hanya jika PO belum diverifikasi/difinalisasi)
            $existingPo = PurchaseOrder::where('work_order_id', $workOrder->id)->first();
            $poDateMatches = $existingPo && $existingPo->tanggal && $existingPo->tanggal->format('Y-m-d') === $validated['tanggal_distribusi'];
            $nomorPo = ($poDateMatches && !empty($existingPo->nomor_po))
                ? $existingPo->nomor_po
                : PurchaseOrder::generateNextNomor($unitSppg->id, $validated['tanggal_distribusi']);
            $poStatus = ($validated['status'] === 'Diajukan ke Keuangan' || $validated['status'] === 'Siap Produksi') ? 'Menunggu Verifikasi' : 'Draft PO';

            if ($existingPo && in_array($existingPo->status_po, ['Terverifikasi', 'Selesai', 'Lunas'], true)) {
                throw new \RuntimeException("Purchase Order terkait ({$existingPo->nomor_po}) sudah berstatus {$existingPo->status_po} dan tidak dapat ditimpa dari rancangan menu.");
            }

            $po = PurchaseOrder::updateOrCreate(
                [
                    'work_order_id' => $workOrder->id,
                ],
                [
                    'unit_sppg_id' => $unitSppg->id,
                    'nomor_po' => $nomorPo,
                    'tanggal' => $validated['tanggal_distribusi'],
                    'supplier_id' => $existingPo ? $existingPo->supplier_id : null,
                    'vendor' => $existingPo ? $existingPo->vendor : null,
                    'jenis_transaksi' => $existingPo ? $existingPo->jenis_transaksi : null,
                    'items_count' => count($validated['items'] ?? []),
                    'total_nominal_master' => $validated['total_anggaran_master'] ?? 0,
                    'total_nominal_aktual' => $validated['total_anggaran_master'] ?? 0,
                    'status_po' => $poStatus,
                    'status_bayar' => $existingPo ? $existingPo->status_bayar : 'Belum Bayar',
                    'catatan' => 'Dibuat dari ' . $workOrder->nomor_wo . ' - ' . $workOrder->nama_menu,
                    'riwayat_verifikasi' => $existingWoLogs ?? ($existingPo ? $existingPo->riwayat_verifikasi : null),
                ]
            );

            $po->items()->delete();
            $groupedItems = [];
            foreach ($workOrder->items as $woItem) {
                $rawName = $woItem->nama_po ?: $woItem->nama;
                $normName = mb_strtolower(trim($rawName));
                $normSatuan = mb_strtolower(trim($woItem->satuan ?? 'kg'));
                $normJenis = mb_strtolower(trim($woItem->jenis ?? 'bahan_baku'));
                $groupKey = $normName . '|' . $normSatuan . '|' . $normJenis;

                if (!isset($groupedItems[$groupKey])) {
                    $groupedItems[$groupKey] = [
                        'work_order_item_id' => $woItem->id,
                        'nama' => $rawName,
                        'kategori' => $woItem->kategori,
                        'satuan' => $woItem->satuan ?? 'Kg',
                        'jenis' => $woItem->jenis ?? 'bahan_baku',
                        'tipe' => $woItem->tipe_porsi === 'alergi' ? 'Alergi' : 'Normal',
                        'gross_kg' => 0,
                        'stok_digunakan_kg' => 0,
                        'qty_beli_po_kg' => 0,
                        'sumber_pengadaan' => 'Beli PO',
                        'harga_master' => (float) $woItem->harga_master,
                        'harga_aktual' => (float) $woItem->harga_master,
                        'subtotal_aktual' => 0,
                        'keterangan_list' => [],
                    ];
                }

                $gross = (float) $woItem->total_gross_kg;
                $groupedItems[$groupKey]['gross_kg'] += $gross;
                $groupedItems[$groupKey]['qty_beli_po_kg'] += $gross;
                if ($woItem->tipe_porsi === 'alergi') {
                    $groupedItems[$groupKey]['tipe'] = 'Alergi';
                }
                if ($woItem->keterangan && $woItem->keterangan !== '-' && !in_array($woItem->keterangan, $groupedItems[$groupKey]['keterangan_list'])) {
                    $groupedItems[$groupKey]['keterangan_list'][] = $woItem->keterangan;
                }
            }

            foreach ($groupedItems as $gItem) {
                $subtotal = round($gItem['qty_beli_po_kg'] * $gItem['harga_aktual']);
                $po->items()->create([
                    'work_order_item_id' => $gItem['work_order_item_id'],
                    'nama' => $gItem['nama'],
                    'kategori' => $gItem['kategori'],
                    'satuan' => $gItem['satuan'],
                    'jenis' => $gItem['jenis'],
                    'tipe' => $gItem['tipe'],
                    'gross_kg' => round($gItem['gross_kg'], 4),
                    'stok_digunakan_kg' => 0,
                    'qty_beli_po_kg' => round($gItem['qty_beli_po_kg'], 4),
                    'sumber_pengadaan' => 'Beli PO',
                    'harga_master' => $gItem['harga_master'],
                    'harga_aktual' => $gItem['harga_aktual'],
                    'subtotal_aktual' => $subtotal,
                    'keterangan' => !empty($gItem['keterangan_list']) ? implode('; ', $gItem['keterangan_list']) : null,
                ]);
            }

            $po->update([
                'items_count' => count($groupedItems),
                'total_nominal_master' => $po->items()->sum('subtotal_aktual'),
                'total_nominal_aktual' => $po->items()->sum('subtotal_aktual'),
            ]);
        });

        $returnTanggal = $validated['tanggal_distribusi'] ?? $request->input('return_tanggal');
        if ($request->input('return_to') === 'laporan-harian') {
            if ($request->boolean('tetap_di_halaman') || $request->input('tetap_di_halaman')) {
                return redirect()->route('gizi.rancang-menu', array_filter([
                    'id' => $workOrder->uuid,
                    'step' => $request->input('tab_tujuan', 'work_order'),
                    'from' => 'laporan-harian',
                    'return_tanggal' => $returnTanggal,
                ]))->with('success', 'Draft rancangan menu berhasil disimpan.');
            }

            return redirect()->route('laporan.harian-lintas-sektor', array_filter([
                'tanggal' => $returnTanggal,
            ]))->with('success', 'Rancangan menu berhasil diperbarui.');
        }

        if (($validated['metode_wo'] ?? null) === 'manual' || $request->input('metode_wo') === 'manual') {
            return redirect()->route('gizi.rancang-menu-manual')->with('success', 'Work Order Manual (' . $workOrder->nomor_wo . ') berhasil disimpan.');
        }

        return redirect()->route('gizi.daftar-menu')->with('success', 'Rancangan menu berhasil disimpan ke database.');
    }

    /**
     * Update Work Order (alias untuk storeWorkOrder).
     */
    public function updateWorkOrder(Request $request, $id): RedirectResponse
    {
        if (!$request->has('id')) {
            $request->merge(['id' => $id]);
        }
        return $this->storeWorkOrder($request);
    }

    /**
     * Duplikat Work Order sebagai Draft baru untuk tanggal tertentu.
     */
    public function duplicateWorkOrder(Request $request, $id): RedirectResponse
    {
        $user = $request->user();
        $unitSppg = $user?->getCachedUnitSppg();

        if (!$unitSppg) {
            return back()->with('error', 'Unit SPPG belum terdaftar.');
        }

        $query = WorkOrder::where('unit_sppg_id', $unitSppg->id);
        $idStr = (string) $id;
        if (is_numeric($idStr)) {
            $query->where('id', (int) $idStr);
        } elseif (\Illuminate\Support\Str::isUuid($idStr)) {
            $query->where('uuid', $idStr);
        } else {
            $query->where('nomor_wo', $idStr);
        }
        $source = $query->with(['items', 'kelompoks'])->firstOrFail();

        $validated = $request->validate([
            'tanggal_distribusi' => ['required', 'date'],
            'nama_menu' => ['required', 'string', 'max:255'],
            'redirect_to_edit' => ['nullable', 'boolean'],
        ]);

        // Cek apakah tanggal distribusi sudah digunakan
        $existing = WorkOrder::where('unit_sppg_id', $unitSppg->id)
            ->where('tanggal_distribusi', $validated['tanggal_distribusi'])
            ->first();

        if ($existing) {
            return back()->with('error', 'Tanggal ' . $validated['tanggal_distribusi'] . ' sudah terdaftar untuk menu "' . $existing->nama_menu . '" (' . $existing->nomor_wo . '). Silakan pilih tanggal distribusi lain.');
        }

        // Nomor WO baru berdasarkan tanggal distribusi (format: WO-MBG-YYYYMMDD)
        $datePart = str_replace('-', '', $validated['tanggal_distribusi']);
        $newNomorWo = 'WO-MBG-' . $datePart;

        // Pastikan nomor WO unik
        $counter = 1;
        $baseNomor = $newNomorWo;
        while (WorkOrder::where('unit_sppg_id', $unitSppg->id)->where('nomor_wo', $newNomorWo)->exists()) {
            $newNomorWo = $baseNomor . '-' . $counter++;
        }

        $newWo = DB::transaction(function () use ($unitSppg, $source, $validated, $newNomorWo) {
            // Replicate WorkOrder attribute
            $woData = $source->replicate([
                'id', 'uuid', 'created_at', 'updated_at',
                'diajukan_pada', 'disetujui_pada', 'ditolak_pada',
                'catatan_keuangan', 'alasan_penolakan', 'riwayat_verifikasi'
            ])->toArray();

            $woData['unit_sppg_id'] = $unitSppg->id;
            $woData['nomor_wo'] = $newNomorWo;
            $woData['tanggal_distribusi'] = $validated['tanggal_distribusi'];
            $woData['nama_menu'] = $validated['nama_menu'];
            $woData['status'] = 'Draft';
            $woData['current_step'] = 1;

            $newWo = WorkOrder::create($woData);

            // Replicate Items
            foreach ($source->items as $item) {
                $itemData = $item->replicate(['id', 'work_order_id', 'created_at', 'updated_at'])->toArray();
                $itemData['work_order_id'] = $newWo->id;
                WorkOrderItem::create($itemData);
            }

            // Replicate Kelompoks
            foreach ($source->kelompoks as $kelompok) {
                $kelompokData = $kelompok->replicate(['id', 'work_order_id', 'created_at', 'updated_at'])->toArray();
                $kelompokData['work_order_id'] = $newWo->id;
                WorkOrderKelompok::create($kelompokData);
            }

            return $newWo;
        });

        if ($request->boolean('redirect_to_edit', true)) {
            return redirect()->route('gizi.rancang-menu', ['id' => $newWo->uuid])
                ->with('success', 'Menu berhasil diduplikat sebagai Draft (' . $newWo->nomor_wo . '). Anda dapat langsung mengeditnya.');
        }

        return redirect()->route('gizi.daftar-menu')
            ->with('success', 'Menu berhasil diduplikat sebagai Draft (' . $newWo->nomor_wo . ').');
    }

    /**
     * Hapus Work Order.
     */
    public function destroyWorkOrder(Request $request, $id): RedirectResponse
    {
        $user = $request->user();
        $unitSppg = $user?->getCachedUnitSppg();
        $query = WorkOrder::when(!$user?->isSuperAdmin(), fn($q) => $q->where('unit_sppg_id', $unitSppg?->id ?: -1));
        $idStr = (string) $id;
        if (is_numeric($idStr)) {
            $query->where('id', (int) $idStr);
        } elseif (\Illuminate\Support\Str::isUuid($idStr)) {
            $query->where('uuid', $idStr);
        } else {
            $query->where('nomor_wo', $idStr);
        }
        $workOrder = $query->firstOrFail();

        $statusAllowed = ['Draft', 'Ditolak', 'Ditolak Keuangan'];
        if (!in_array($workOrder->status, $statusAllowed)) {
            return back()->with('error', 'Hanya menu dengan status Draft atau Ditolak yang dapat dihapus.');
        }

        // Hapus juga purchase order terkait jika ada
        if ($workOrder->purchaseOrder) {
            $workOrder->purchaseOrder->items()->delete();
            $workOrder->purchaseOrder->delete();
        }

        $workOrder->items()->delete();
        $workOrder->kelompoks()->delete();
        $workOrder->delete();

        return back()->with('success', 'Work Order berhasil dihapus.');
    }

    /**
     * Helper render view Gizi dengan data lengkap dan activeTab.
     */
    private function renderGiziView(Request $request, string $activeTab, ?string $step = null): Response
    {
        $user = $request->user();
        $unitSppg = $user->getCachedUnitSppg();

        $selectedFta = $request->query('fta', 'indo.fta');
        $returnTo = $request->query('from');
        $returnTanggal = $request->query('return_tanggal');

        $memoGizi = null;
        $resolveGizi = function () use (&$memoGizi, $request, $user, $unitSppg, $activeTab, $selectedFta): array {
            if ($memoGizi !== null) {
                return $memoGizi;
            }

            $needsKelompoks = in_array($activeTab, ['analisa-pm', 'rancang-menu', 'rancang-menu-otomatis', 'rancang-menu-manual', 'buat-menu'], true);
            $needsWorkOrders = in_array($activeTab, ['daftar-menu', 'kalender-menu', 'rancang-menu', 'rancang-menu-otomatis', 'rancang-menu-manual', 'buat-menu'], true);
            $needsReseps = in_array($activeTab, ['resep', 'resep-makanan', 'rancang-menu', 'rancang-menu-otomatis', 'rancang-menu-manual', 'buat-menu'], true);
            $needsFullTkpi = in_array($activeTab, ['database-pangan', 'tkpi', 'rancang-menu', 'rancang-menu-otomatis', 'rancang-menu-manual', 'buat-menu', 'resep', 'resep-makanan'], true);
            $needsPeriodes = in_array($activeTab, ['daftar-menu', 'kalender-menu', 'rancang-menu', 'rancang-menu-otomatis', 'rancang-menu-manual', 'buat-menu'], true);
            $needsPejabat = in_array($activeTab, ['kalender-menu', 'daftar-menu'], true);

            $kelompokList = collect();
            $totalPenerima = 0;
            $totalPorsiKecil = 0;
            $totalPorsiBesar = 0;
            $kategoriCount = [];
            $workOrders = [];
            $activeWorkOrder = null;
            $resepsList = [];

            if ($unitSppg) {
                if ($needsReseps) {
                    $resepsList = Resep::where('unit_sppg_id', $unitSppg->id)
                        ->orderBy('created_at', 'desc')
                        ->get();
                }

                if ($needsKelompoks) {
                    $kelompokList = KelompokPenerimaManfaat::getCachedListForUnit($unitSppg->id);

                    $totalPenerima = $kelompokList->sum('total_porsi_kecil') + $kelompokList->sum('total_porsi_besar')
                        ?: $kelompokList->sum('total_penerima');
                    $totalPenerima = $kelompokList->sum('total_penerima');
                    $totalPorsiKecil = $kelompokList->sum('total_porsi_kecil');
                    $totalPorsiBesar = $kelompokList->sum('total_porsi_besar');

                    $kategoriCount = $kelompokList->groupBy('kategori')->map(function ($items) {
                        return [
                            'count' => $items->count(),
                            'total_penerima' => $items->sum('total_penerima'),
                            'total_porsi_kecil' => $items->sum('total_porsi_kecil'),
                            'total_porsi_besar' => $items->sum('total_porsi_besar'),
                        ];
                    });
                }

                if ($needsWorkOrders) {
                    $wkCols = \App\Support\SchemaCache::hasColumn('work_order_kelompoks', 'menu_key')
                        ? 'kelompoks:id,work_order_id,kelompok_id,menu_key,nama_kelompok,kategori,is_menerima,porsi_kecil,porsi_besar,total_penerima,status_alergi,rincian,detail_alergi'
                        : 'kelompoks:id,work_order_id,kelompok_id,nama_kelompok,kategori,is_menerima,porsi_kecil,porsi_besar,total_penerima,status_alergi,rincian,detail_alergi';
                    $workOrders = WorkOrder::where('unit_sppg_id', $unitSppg->id)
                        ->with(['items', $wkCols, 'purchaseOrder.items'])
                        ->orderBy('tanggal_distribusi', 'desc')
                        ->get();

                    foreach ($workOrders as $wo) {
                        if (empty($wo->uuid)) {
                            $wo->uuid = (string) \Illuminate\Support\Str::uuid();
                            $wo->saveQuietly();
                        }
                    }

                    $woQuery = $request->query('id') ?: ($request->query('uuid') ?: $request->query('wo_id'));
                    if ($woQuery) {
                        $woQueryStr = (string) $woQuery;
                        $activeWorkOrder = WorkOrder::where('unit_sppg_id', $unitSppg->id)
                            ->where(function ($q) use ($woQueryStr) {
                                if (is_numeric($woQueryStr)) {
                                    $q->where('id', (int) $woQueryStr);
                                } elseif (\Illuminate\Support\Str::isUuid($woQueryStr)) {
                                    $q->where('uuid', $woQueryStr);
                                } else {
                                    $q->where('nomor_wo', $woQueryStr);
                                }
                            })
                            ->with(['items', $wkCols, 'purchaseOrder.items'])
                            ->first();
                    } elseif ($request->query('tanggal')) {
                        $activeWorkOrder = WorkOrder::where('unit_sppg_id', $unitSppg->id)
                            ->where('tanggal_distribusi', $request->query('tanggal'))
                            ->with(['items', $wkCols, 'purchaseOrder.items'])
                            ->first();
                    }

                    if ($activeWorkOrder && empty($activeWorkOrder->uuid)) {
                        $activeWorkOrder->uuid = (string) \Illuminate\Support\Str::uuid();
                        $activeWorkOrder->saveQuietly();
                    }
                }
            }

            $nutrisurveyCatalog = $needsFullTkpi ? $this->getNutrisurveyFileCatalog() : [];
            $validFtaFiles = array_column($nutrisurveyCatalog, 'filename');
            $resolvedFta = in_array($selectedFta, $validFtaFiles) ? $selectedFta : 'indo.fta';

            $ftaPath = $needsFullTkpi ? $this->getNutrisurveyPath($resolvedFta) : '';
            $ftaKey = $needsFullTkpi ? \App\Services\PanganPathResolver::cacheKeyWithMtime("tkpi_fta_data_parsed_v2_{$resolvedFta}", $ftaPath) : '';
            $ftaData = $needsFullTkpi ? Cache::rememberForever($ftaKey, function () use ($ftaPath) {
                return file_exists($ftaPath) ? $this->parseFtaData($ftaPath) : [];
            }) : [];

            $csvPath = $needsFullTkpi ? $this->getTkpiCsvPath() : '';
            $csvKey = $needsFullTkpi ? \App\Services\PanganPathResolver::cacheKeyWithMtime('tkpi_csv_data_parsed_v2', $csvPath) : '';
            $csvData = $needsFullTkpi ? Cache::rememberForever($csvKey, function () use ($csvPath) {
                return file_exists($csvPath) ? $this->parseCsvData($csvPath) : [];
            }) : [];

            $xlsxPath = $needsFullTkpi ? $this->getTkpiXlsxPath() : '';
            $xlsxKey = $needsFullTkpi ? \App\Services\PanganPathResolver::cacheKeyWithMtime('tkpi_xlsx_data_parsed_v2', $xlsxPath) : '';
            $xlsxData = $needsFullTkpi ? Cache::rememberForever($xlsxKey, function () use ($xlsxPath) {
                return file_exists($xlsxPath) ? $this->parseXlsxData($xlsxPath) : [];
            }) : [];

            $fatsecretService = $needsFullTkpi ? app(\App\Services\FatSecretService::class) : null;
            $fatsecretData = $needsFullTkpi ? $fatsecretService->getPopularFoods() : [];

            $defaultSource = ($activeWorkOrder && !empty($activeWorkOrder->database_pangan))
                ? $activeWorkOrder->database_pangan
                : 'tkpi2020';

            $periodes = $needsPeriodes ? Periode::getUntukDropdown($unitSppg?->id)->map(function ($p) {
                return [
                    'id'              => $p->id,
                    'nomor_periode'   => $p->nomor_periode,
                    'tanggal_mulai'   => $p->tanggal_mulai?->format('Y-m-d'),
                    'tanggal_selesai' => $p->tanggal_selesai?->format('Y-m-d'),
                    'status'          => $p->status,
                ];
            }) : collect();

            $pejabatHistory = ($unitSppg && $needsPejabat)
                ? MasterHistoryService::pejabatAsOf($unitSppg->id, $request->query('tanggal') ?: now()->toDateString())
                : null;

            $pejabatSppg = $needsPejabat ? [
                'kepala_sppg' => !empty($pejabatHistory['kepala_sppg'])
                    ? $pejabatHistory['kepala_sppg']
                    : ($unitSppg?->nama_kepala ?: ($user?->nama_lengkap ?: ($user?->nama ?: ''))),
                'pengawas_gizi' => $pejabatHistory['pengawas_gizi'] ?? '',
                'pengawas_keuangan' => $pejabatHistory['pengawas_keuangan'] ?? '',
                'kota' => $unitSppg?->kabupaten ?: ($unitSppg?->kecamatan ?: ''),
            ] : ['kepala_sppg' => '', 'pengawas_gizi' => '', 'pengawas_keuangan' => '', 'kota' => ''];

            return $memoGizi = [
                'pejabatSppg' => $pejabatSppg,
                'kelompokList' => $kelompokList,
                'defaultSource' => $defaultSource,
                'tkpiDatasets' => [
                    'fta' => $ftaData,
                    'csv' => $csvData,
                    'tkpi2020' => $xlsxData,
                    'fatsecret' => $fatsecretData,
                ],
                'nutrisurveyFiles' => $nutrisurveyCatalog,
                'workOrdersList' => $workOrders,
                'activeWorkOrder' => $activeWorkOrder,
                'periodes' => $periodes,
                'resepsList' => $resepsList,
                'stats' => [
                    'total_kelompok' => count($kelompokList),
                    'total_sekolah' => $kelompokList->where('kategori', '!=', 'Posyandu')->count(),
                    'total_posyandu' => $kelompokList->where('kategori', 'Posyandu')->count(),
                    'total_penerima' => $totalPenerima,
                    'total_porsi_kecil' => $totalPorsiKecil,
                    'total_porsi_besar' => $totalPorsiBesar,
                    'kategori_breakdown' => $kategoriCount,
                ],
            ];
        };

        return Inertia::render('Gizi/Index', [
            'user' => $user,
            'unitSppg' => $unitSppg,
            'pejabatSppg' => Inertia::defer(fn () => $resolveGizi()['pejabatSppg']),
            'kelompokList' => Inertia::defer(fn () => $resolveGizi()['kelompokList']),
            'defaultSource' => Inertia::defer(fn () => $resolveGizi()['defaultSource']),
            'tkpiList' => [],
            'tkpiDatasets' => Inertia::defer(fn () => $resolveGizi()['tkpiDatasets']),
            'nutrisurveyFiles' => Inertia::defer(fn () => $resolveGizi()['nutrisurveyFiles']),
            'selectedFtaFile' => $selectedFta,
            'activeTab' => $activeTab,
            'initialStep' => $step,
            'returnTo' => $returnTo,
            'returnTanggal' => $returnTanggal,
            'workOrdersList' => Inertia::defer(fn () => $resolveGizi()['workOrdersList']),
            'activeWorkOrder' => Inertia::defer(fn () => $resolveGizi()['activeWorkOrder']),
            'periodes' => Inertia::defer(fn () => $resolveGizi()['periodes']),
            'resepsList' => Inertia::defer(fn () => $resolveGizi()['resepsList']),
            'stats' => Inertia::defer(fn () => $resolveGizi()['stats']),
        ]);
    }

    /**
     * Membaca dan mem-parsing data resmi TKPI dari database/data/database-pangan/nutrisurvey/indo.fta (NutriSurvey Indonesian Food Composition Table)
     * dengan fallback ke CSV/XLSX jika file .fta tidak ditemukan.
     *
     * @return array<int, array<string, mixed>>
     */
    private function getTkpiData(): array
    {
        $ftaPath = $this->getNutrisurveyPath('indo.fta');
        if (file_exists($ftaPath)) {
            return $this->parseFtaData($ftaPath);
        }

        $csvPath = $this->getTkpiCsvPath();
        if (file_exists($csvPath)) {
            return $this->parseCsvData($csvPath);
        }

        $xlsxPath = $this->getTkpiXlsxPath();
        if (file_exists($xlsxPath)) {
            return $this->parseXlsxData($xlsxPath);
        }

        return [];
    }

    /**
     * Parse NutriSurvey .fta binary database (1105 Indonesian Food Records).
     *
     * @param string $ftaPath
     * @return array<int, array<string, mixed>>
     */
    private function parseFtaData(string $ftaPath): array
    {
        $data = file_get_contents($ftaPath);
        if ($data === false) {
            return [];
        }

        $recordSize = 1156;
        $total = (int)(strlen($data) / $recordSize);
        $items = [];
        $tkpiBddMap = $this->getTkpiBddLookup();
        $seenCodes = [];

        for ($r = 0; $r < $total; $r++) {
            $rec = substr($data, $r * $recordSize, $recordSize);

            $codeLen = ord($rec[0]);
            $code = substr($rec, 1, $codeLen);
            if (!mb_check_encoding($code, 'UTF-8')) {
                $code = mb_convert_encoding($code, 'UTF-8', 'Windows-1252');
            }
            $code = trim(iconv('UTF-8', 'UTF-8//IGNORE', $code));

            $nameLen = ord($rec[8]);
            $name = substr($rec, 9, $nameLen);
            if (!mb_check_encoding($name, 'UTF-8')) {
                $name = mb_convert_encoding($name, 'UTF-8', 'Windows-1252');
            }
            $name = trim(iconv('UTF-8', 'UTF-8//IGNORE', $name));
            if ($name === '') {
                continue;
            }

            // Jamin keunikan ID jika kode makanan di database FTA ada yang duplikat
            $uniqueId = $code;
            if (isset($seenCodes[$code])) {
                $seenCodes[$code]++;
                $uniqueId = $code . '_' . $seenCodes[$code];
            } else {
                $seenCodes[$code] = 1;
            }

            $energyKj = unpack('f', substr($rec, 210, 4))[1] ?? 0;
            $energy = (!is_nan($energyKj) && $energyKj > 0) ? round($energyKj / 4.184, 1) : 0;

            $protein = unpack('f', substr($rec, 218, 4))[1] ?? 0;
            $protein = (!is_nan($protein) && $protein >= 0) ? round($protein, 1) : 0;

            $fat = unpack('f', substr($rec, 222, 4))[1] ?? 0;
            $fat = (!is_nan($fat) && $fat >= 0) ? round($fat, 1) : 0;

            $carb = unpack('f', substr($rec, 226, 4))[1] ?? 0;
            $carb = (!is_nan($carb) && $carb >= 0) ? round($carb, 1) : 0;

            $fiber = unpack('f', substr($rec, 230, 4))[1] ?? 0;
            $fiber = (!is_nan($fiber) && $fiber >= 0) ? round($fiber, 1) : 0;

            $unpackFloat = function (int $offset) use ($rec): ?float {
                $v = unpack('f', substr($rec, $offset, 4))[1] ?? null;
                if ($v === null || is_nan($v) || $v < 0 || $v > 500000) {
                    return null;
                }
                return round($v, 2);
            };

            $thiamin = $unpackFloat(274);
            $riboflavin = $unpackFloat(278);
            $niasin = $unpackFloat(282);
            $vitaminC = $unpackFloat(306);
            $sodium = $unpackFloat(318);
            $potassium = $unpackFloat(322);
            $calcium = $unpackFloat(326);
            $phosphorus = $unpackFloat(334);
            $iron = $unpackFloat(338);
            $zinc = $unpackFloat(350);
            $copper = $unpackFloat(354);

            $namaFormatted = mb_convert_case(mb_strtolower($name, 'UTF-8'), MB_CASE_TITLE, 'UTF-8');
            $nameLower = ' ' . mb_strtolower($name, 'UTF-8') . ' ';
            $kategori = $this->categorizeFtaFood($nameLower);
            $alergen = $this->detectFtaAllergen($nameLower);
            $bdd = $this->resolveFtaBdd($name, $tkpiBddMap);

            $items[] = [
                'id' => $uniqueId,
                'code' => $code,
                'nama' => $namaFormatted,
                'kategori' => $kategori,
                'kategori_raw' => $kategori,
                'sumber' => 'NutriSurvey (' . basename($ftaPath) . ')',
                'air' => null,
                'energi' => $energy,
                'protein' => $protein,
                'lemak' => $fat,
                'karbohidrat' => $carb,
                'serat' => $fiber,
                'abu' => null,
                'kalsium' => $calcium,
                'fosfor' => $phosphorus,
                'besi' => $iron,
                'natrium' => $sodium,
                'kalium' => $potassium,
                'tembaga' => $copper,
                'seng' => $zinc,
                'retinol' => null,
                'b_karoten' => null,
                'karoten_total' => null,
                'tiamin' => $thiamin,
                'riboflavin' => $riboflavin,
                'niasin' => $niasin,
                'vitamin_c' => $vitaminC,
                'bdd' => $bdd,
                'fmm' => 100,
                'buffer' => 4,
                'harga_master' => null,
                'alergen' => $alergen,
            ];
        }

        return $items;
    }

    private function categorizeFtaFood(string $nl): string
    {
        if (str_contains($nl, 'beras') || str_contains($nl, 'nasi') || str_contains($nl, 'terigu') || str_contains($nl, 'gandum') || str_contains($nl, 'jagung') || str_contains($nl, 'oat') || str_contains($nl, 'mie') || str_contains($nl, 'bihun') || str_contains($nl, 'sereal') || str_contains($nl, 'roti') || str_contains($nl, 'havermout') || str_contains($nl, 'biskuit') || str_contains($nl, 'makaroni')) {
            return 'Serealia & Hasil Olahannya';
        }
        if (str_contains($nl, 'singkong') || str_contains($nl, 'ubi') || str_contains($nl, 'kentang') || str_contains($nl, 'talas') || str_contains($nl, 'tapioka') || str_contains($nl, 'sagu') || str_contains($nl, 'gaplek')) {
            return 'Umbi-umbian & Olahannya';
        }
        if (str_contains($nl, 'tempe') || str_contains($nl, 'tahu') || str_contains($nl, 'kedelai') || str_contains($nl, 'kacang') || str_contains($nl, 'oncom') || str_contains($nl, 'wijen')) {
            return 'Kacang-kacangan & Olahannya';
        }
        if (str_contains($nl, 'daging sapi') || str_contains($nl, 'daging ayam') || str_contains($nl, 'ayam') || str_contains($nl, 'sapi') || str_contains($nl, 'kambing') || str_contains($nl, 'bebek') || str_contains($nl, 'unggas') || str_contains($nl, 'kornet') || str_contains($nl, 'sosis') || str_contains($nl, 'bakso') || str_contains($nl, 'hati') || str_contains($nl, 'daging')) {
            return 'Daging & Unggas';
        }
        if (str_contains($nl, 'ikan') || str_contains($nl, 'udang') || str_contains($nl, 'cumi') || str_contains($nl, 'kepiting') || str_contains($nl, 'kerang') || preg_match('/\bteri\b/', $nl) || str_contains($nl, 'bandeng') || str_contains($nl, 'tuna') || str_contains($nl, 'tongkol') || str_contains($nl, 'belut')) {
            return 'Ikan & Hasil Laut';
        }
        if (str_contains($nl, 'telur')) {
            return 'Telur';
        }
        if (str_contains($nl, 'susu') || str_contains($nl, 'keju') || str_contains($nl, 'yogurt') || str_contains($nl, 'butter') || str_contains($nl, 'lactogen') || str_contains($nl, 'sgm') || str_contains($nl, 'sustagen')) {
            return 'Susu & Olahannya';
        }
        if (str_contains($nl, 'minyak') || str_contains($nl, 'mentega') || str_contains($nl, 'margarin') || str_contains($nl, 'lemak') || str_contains($nl, 'santan') || str_contains($nl, 'kelapa')) {
            return 'Minyak & Lemak';
        }
        if (str_contains($nl, 'gula') || str_contains($nl, 'madu') || str_contains($nl, 'sirup') || str_contains($nl, 'permen') || str_contains($nl, 'cokelat') || str_contains($nl, 'coklat')) {
            return 'Gula & Manisan';
        }
        if (str_contains($nl, 'bayam') || str_contains($nl, 'kangkung') || str_contains($nl, 'sawi') || str_contains($nl, 'wortel') || str_contains($nl, 'tomat') || str_contains($nl, 'buncis') || str_contains($nl, 'labu') || str_contains($nl, 'terong') || str_contains($nl, 'timun') || str_contains($nl, 'mentimun') || str_contains($nl, 'kacang panjang') || str_contains($nl, 'kubis') || str_contains($nl, 'kol') || str_contains($nl, 'daun') || str_contains($nl, 'jamur') || str_contains($nl, 'sayur') || str_contains($nl, 'tauge') || str_contains($nl, 'togé') || str_contains($nl, 'rebung') || str_contains($nl, 'pare')) {
            return 'Sayuran & Olahan Sayur';
        }
        if (str_contains($nl, 'pisang') || str_contains($nl, 'pepaya') || str_contains($nl, 'jeruk') || str_contains($nl, 'mangga') || str_contains($nl, 'apel') || str_contains($nl, 'semangka') || str_contains($nl, 'melon') || str_contains($nl, 'nanas') || str_contains($nl, 'jambu') || str_contains($nl, 'alpukat') || str_contains($nl, 'anggur') || str_contains($nl, 'durian') || str_contains($nl, 'rambutan') || str_contains($nl, 'buah') || str_contains($nl, 'salak') || str_contains($nl, 'nangka') || str_contains($nl, 'belimbing') || str_contains($nl, 'sawo') || str_contains($nl, 'duku') || str_contains($nl, 'sirsak')) {
            return 'Buah-buahan';
        }
        return 'Makanan Campuran & Olahan';
    }

    private function matchAllergenKeywords(string $text, array $keywords): bool
    {
        foreach ($keywords as $kw) {
            $kw = trim($kw);
            if ($kw === '') {
                continue;
            }
            $escaped = preg_quote($kw, '/');
            if (preg_match('/(?<![a-zA-Z0-9])' . $escaped . '(?![a-zA-Z0-9])/i', $text)) {
                return true;
            }
        }
        return false;
    }

    private function detectFtaAllergen(string $nl): ?string
    {
        if ($this->matchAllergenKeywords($nl, ['telur puyuh', 'puyuh'])) {
            return 'Telur Puyuh';
        }
        if ($this->matchAllergenKeywords($nl, ['telur', 'egg', 'dadar', 'ceplok', 'omelet', 'mayones', 'mayonnaise', 'telur bebek', 'telur asin', 'telor'])) {
            return 'Telur';
        }
        if ($this->matchAllergenKeywords($nl, ['hati ayam', 'ati ayam'])) {
            return 'Hati Ayam';
        }
        if ($this->matchAllergenKeywords($nl, ['ikan tongkol', 'tongkol'])) {
            return 'Ikan Tongkol';
        }
        if ($this->matchAllergenKeywords($nl, ['ikan teri', 'teri nasi', 'teri medan', 'teri'])) {
            return 'Ikan Teri';
        }
        if ($this->matchAllergenKeywords($nl, ['ikan asin', 'asin peda'])) {
            return 'Ikan Asin';
        }
        if ($this->matchAllergenKeywords($nl, ['sosis', 'sausage'])) {
            return 'Sosis';
        }
        if ($this->matchAllergenKeywords($nl, ['nugget', 'nagget'])) {
            return 'Nugget';
        }
        if ($this->matchAllergenKeywords($nl, ['jamur', 'mushroom'])) {
            return 'Jamur';
        }
        if ($this->matchAllergenKeywords($nl, ['santan', 'kara'])) {
            return 'Santan';
        }
        if ($this->matchAllergenKeywords($nl, ['saos', 'saus'])) {
            return 'Saos';
        }
        if ($this->matchAllergenKeywords($nl, ['udang', 'shrimp', 'prawn', 'ebi', 'rebon'])) {
            return 'Udang';
        }
        if ($this->matchAllergenKeywords($nl, ['kepiting', 'crab', 'rajungan', 'lobster'])) {
            return 'Kepiting';
        }
        if ($this->matchAllergenKeywords($nl, ['cumi', 'cumi-cumi', 'squid', 'sotong', 'gurita', 'octopus'])) {
            return 'Cumi-Cumi';
        }
        if ($this->matchAllergenKeywords($nl, ['kerang', 'clam', 'mussel', 'scallop', 'tiram', 'remis', 'kupang'])) {
            return 'Kerang';
        }
        if ($this->matchAllergenKeywords($nl, ['ikan', 'fish', 'tuna', 'bandeng', 'belut', 'lele', 'gurame', 'gurami', 'nila', 'kakap', 'tenggiri', 'kembung', 'pindang', 'dori', 'salmon', 'patin', 'bawal', 'cakalang', 'mujair', 'ikan mas', 'gabus'])) {
            return 'Ikan Laut';
        }
        if ($this->matchAllergenKeywords($nl, ['susu', 'milk', 'dairy', 'laktosa', 'yogurt', 'yoghurt', 'butter', 'mentega', 'krim', 'cream', 'lactogen', 'sgm'])) {
            return 'Susu Sapi';
        }
        if ($this->matchAllergenKeywords($nl, ['keju', 'cheese', 'cheddar', 'mozzarella', 'parmesan'])) {
            return 'Keju';
        }
        if ($this->matchAllergenKeywords($nl, ['kacang tanah', 'peanut', 'bumbu kacang', 'pecel', 'gado-gado', 'saus kacang'])) {
            return 'Kacang Tanah';
        }
        if ($this->matchAllergenKeywords($nl, ['kacang kedelai', 'soybean', 'biji kedelai'])) {
            return 'Kacang Kedelai';
        }
        if ($this->matchAllergenKeywords($nl, ['tahu', 'tofu'])) {
            return 'Tahu';
        }
        if ($this->matchAllergenKeywords($nl, ['tempe', 'tempeh'])) {
            return 'Tempe';
        }
        if ($this->matchAllergenKeywords($nl, ['kedelai', 'soy', 'soya', 'tauco', 'kecap', 'edamame'])) {
            return 'Kacang Kedelai';
        }
        if ($this->matchAllergenKeywords($nl, ['almond', 'badam', 'kacang almond'])) {
            return 'Kacang Almond';
        }
        if ($this->matchAllergenKeywords($nl, ['mete', 'mede', 'cashew', 'kacang mete', 'kacang mede'])) {
            return 'Kacang Mete';
        }
        if ($this->matchAllergenKeywords($nl, ['hazelnut', 'kacang hazelnut'])) {
            return 'Kacang Hazelnut';
        }
        if ($this->matchAllergenKeywords($nl, ['kenari', 'walnut', 'kacang kenari'])) {
            return 'Kacang Kenari';
        }
        if ($this->matchAllergenKeywords($nl, ['kacang merah', 'kacang hijau', 'kacang polong', 'kacang tolo', 'pistachio', 'macadamia', 'kacang'])) {
            return 'Kacang-Kacangan';
        }
        if ($this->matchAllergenKeywords($nl, ['gandum', 'terigu', 'roti', 'biskuit', 'mie', 'bakmi', 'pasta', 'spageti', 'spaghetti', 'makaroni', 'tepung terigu'])) {
            return 'Tepung Terigu';
        }
        if ($this->matchAllergenKeywords($nl, ['gluten', 'seitan'])) {
            return 'Gandum';
        }
        if ($this->matchAllergenKeywords($nl, ['wijen', 'sesame', 'tahini', 'biji wijen'])) {
            return 'Wijen';
        }
        if ($this->matchAllergenKeywords($nl, ['ayam', 'chicken', 'bebek', 'unggas', 'kalkun', 'dada ayam', 'paha ayam', 'fillet ayam'])) {
            return 'Daging Ayam';
        }
        if ($this->matchAllergenKeywords($nl, ['sapi', 'beef', 'kornet', 'rendang', 'rawon', 'empal', 'iga sapi', 'buntut sapi', 'daging sapi'])) {
            return 'Daging Sapi';
        }
        if ($this->matchAllergenKeywords($nl, ['cokelat', 'coklat', 'kakao', 'cocoa', 'chocolate'])) {
            return 'Coklat';
        }
        if ($this->matchAllergenKeywords($nl, ['madu', 'honey'])) {
            return 'Madu';
        }
        if ($this->matchAllergenKeywords($nl, ['nanas', 'nenas', 'pineapple'])) {
            return 'Nanas';
        }
        if ($this->matchAllergenKeywords($nl, ['tomat', 'tomato'])) {
            return 'Tomat';
        }
        if ($this->matchAllergenKeywords($nl, ['jagung', 'corn', 'maizena'])) {
            return 'Jagung';
        }
        if ($this->matchAllergenKeywords($nl, ['kentang', 'potato'])) {
            return 'Kentang';
        }
        if ($this->matchAllergenKeywords($nl, ['wortel', 'carrot'])) {
            return 'Wortel';
        }
        if ($this->matchAllergenKeywords($nl, ['stroberi', 'strawberry'])) {
            return 'Stroberi';
        }
        if ($this->matchAllergenKeywords($nl, ['mangga', 'mango'])) {
            return 'Mangga';
        }
        if ($this->matchAllergenKeywords($nl, ['melon', 'cantaloupe', 'honeydew'])) {
            return 'Melon';
        }
        if ($this->matchAllergenKeywords($nl, ['pisang', 'banana'])) {
            return 'Pisang';
        }
        if ($this->matchAllergenKeywords($nl, ['alpukat', 'avokad', 'avocado'])) {
            return 'Alpukat';
        }
        if ($this->matchAllergenKeywords($nl, ['jeruk', 'orange', 'citrus', 'lemon', 'mandarin'])) {
            return 'Jeruk';
        }
        if ($this->matchAllergenKeywords($nl, ['buah naga', 'dragon fruit'])) {
            return 'Buah Naga';
        }
        return null;
    }

    private function parseCsvData(string $csvPath): array
    {
        $items = [];
        if (($handle = fopen($csvPath, 'r')) !== false) {
            fgetcsv($handle);
            while (($row = fgetcsv($handle)) !== false) {
                if (count($row) < 28) {
                    continue;
                }

                $catRaw = $row[3] ?? 'Lainnya';
                $catClean = preg_replace('/^\d+\.\d+\.\s*/', '', $catRaw);
                $catClean = ucwords(strtolower(trim($catClean)));

                $parseNum = function ($val): ?float {
                    $v = trim((string) $val);
                    if ($v === '' || $v === '-' || !is_numeric($v)) {
                        return null;
                    }
                    return round((float) $v, 2);
                };

                $code = trim($row[0] ?? '');
                $name = trim($row[1] ?? '');
                $source = trim($row[2] ?? '');
                $air = $parseNum($row[6] ?? null);
                $energy = (float) ($row[7] ?? 0);
                $protein = (float) ($row[8] ?? 0);
                $fat = (float) ($row[9] ?? 0);
                $carb = (float) ($row[10] ?? 0);
                $fiber = $parseNum($row[11] ?? null);
                $ash = $parseNum($row[12] ?? null);
                $calcium = $parseNum($row[13] ?? null);
                $phosphorus = $parseNum($row[14] ?? null);
                $iron = $parseNum($row[15] ?? null);
                $sodium = $parseNum($row[16] ?? null);
                $potassium = $parseNum($row[17] ?? null);
                $copper = $parseNum($row[18] ?? null);
                $zinc = $parseNum($row[19] ?? null);
                $retinol = $parseNum($row[20] ?? null);
                $betaCarotene = $parseNum($row[21] ?? null);
                $caroteneTotal = $parseNum($row[22] ?? null);
                $thiamin = $parseNum($row[23] ?? null);
                $riboflavin = $parseNum($row[24] ?? null);
                $niacin = $parseNum($row[25] ?? null);
                $vitaminC = $parseNum($row[26] ?? null);
                $bdd = (float) ($row[27] ?? 100);

                $nameLower = ' ' . strtolower($name) . ' ';
                $alergen = $this->detectFtaAllergen($nameLower);

                $items[] = [
                    'id' => $code,
                    'code' => $code,
                    'nama' => $name,
                    'kategori' => $catClean ?: 'Lainnya',
                    'kategori_raw' => $catRaw,
                    'sumber' => $source ? "Kemenkes (tkpi2020.csv) - $source" : 'Kemenkes (tkpi2020.csv)',
                    'air' => $air,
                    'energi' => $energy,
                    'protein' => $protein,
                    'lemak' => $fat,
                    'karbohidrat' => $carb,
                    'serat' => $fiber,
                    'abu' => $ash,
                    'kalsium' => $calcium,
                    'fosfor' => $phosphorus,
                    'besi' => $iron,
                    'natrium' => $sodium,
                    'kalium' => $potassium,
                    'tembaga' => $copper,
                    'seng' => $zinc,
                    'retinol' => $retinol,
                    'b_karoten' => $betaCarotene,
                    'karoten_total' => $caroteneTotal,
                    'tiamin' => $thiamin,
                    'riboflavin' => $riboflavin,
                    'niasin' => $niacin,
                    'vitamin_c' => $vitaminC,
                    'bdd' => $bdd > 0 ? $bdd : 100,
                    'fmm' => 100,
                    'buffer' => 4,
                    'harga_master' => null,
                    'alergen' => $alergen,
                ];
            }
            fclose($handle);
        }

        return $items;
    }

    /**
     * Membaca dan mem-parsing data resmi TKPI dari database/data/TKPI2020.xlsx (Excel TKPI 2020).
     *
     * @param string $xlsxPath
     * @return array<int, array<string, mixed>>
     */
    private function parseXlsxData(string $xlsxPath): array
    {
        if (!file_exists($xlsxPath)) {
            return [];
        }

        $zip = new \ZipArchive();
        if ($zip->open($xlsxPath) !== true) {
            return [];
        }

        // 1. Baca shared strings
        $sharedStrings = [];
        $ssXml = $zip->getFromName('xl/sharedStrings.xml');
        if ($ssXml) {
            $xml = simplexml_load_string($ssXml);
            if ($xml && isset($xml->si)) {
                foreach ($xml->si as $si) {
                    if (isset($si->t)) {
                        $sharedStrings[] = (string) $si->t;
                    } elseif (isset($si->r)) {
                        $t = '';
                        foreach ($si->r as $r) {
                            $t .= (string) $r->t;
                        }
                        $sharedStrings[] = $t;
                    } else {
                        $sharedStrings[] = '';
                    }
                }
            }
        }

        // 2. Baca sheet1.xml
        $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();

        if (!$sheetXml) {
            return [];
        }

        $xml = simplexml_load_string($sheetXml);
        if (!$xml || !isset($xml->sheetData)) {
            return [];
        }

        $categoryPrefixMap = [
            'A' => ['Serealia & Hasil Olahannya', '4.1. SEREALIA DAN HASIL OLAHANNYA'],
            'B' => ['Umbi-umbian & Olahannya', '4.2. UMBI BERPATI DAN HASIL OLAHANNYA'],
            'C' => ['Kacang-kacangan & Olahannya', '4.3. KACANG, BIJI, BEAN DAN HASIL OLAHANNYA'],
            'D' => ['Sayuran & Olahan Sayur', '4.4. SAYURAN DAN HASIL OLAHANNYA'],
            'E' => ['Buah-buahan', '4.5. BUAH DAN HASIL OLAHANNYA'],
            'F' => ['Daging & Unggas', '4.6. DAGING, UNGGAS DAN HASIL OLAHANNYA'],
            'G' => ['Ikan & Hasil Laut', '4.7. IKAN, KERANG, UDANG DAN HASIL OLAHANNYA'],
            'H' => ['Telur', '4.8. TELUR DAN HASIL OLAHANNYA'],
            'J' => ['Susu & Olahannya', '4.9. SUSU DAN HASIL OLAHANNYA'],
            'K' => ['Minyak & Lemak', '4.10. LEMAK DAN MINYAK'],
            'M' => ['Gula & Manisan', '4.11. GULA, SIRUP DAN KONFEKSIONERI'],
            'N' => ['Bumbu', '4.12. BUMBU'],
            'Q' => ['Minuman & Olahan Lainnya', '4.13. MINUMAN'],
        ];

        $parseNum = function ($val): ?float {
            if ($val === null || $val === '') {
                return null;
            }
            $v = trim((string) $val);
            if ($v === '' || $v === '-' || !is_numeric($v)) {
                return null;
            }
            return round((float) $v, 2);
        };

        $items = [];
        $isHeader = true;

        foreach ($xml->sheetData->row as $row) {
            if ($isHeader) {
                $isHeader = false;
                continue;
            }

            $rowCells = [];
            foreach ($row->c as $cell) {
                $cellRef = (string) $cell['r'];
                if (!preg_match('/([A-Z]+)(\d+)/', $cellRef, $matches)) {
                    continue;
                }
                $colLetters = $matches[1];
                $colIdx = 0;
                for ($i = 0; $i < strlen($colLetters); $i++) {
                    $colIdx = $colIdx * 26 + (ord($colLetters[$i]) - ord('A') + 1);
                }
                $colIdx--;

                $type = (string) $cell['t'];
                $val = isset($cell->v) ? (string) $cell->v : '';
                if ($type === 's') {
                    $val = $sharedStrings[(int) $val] ?? '';
                }
                $rowCells[$colIdx] = $val;
            }

            $code = trim($rowCells[1] ?? '');
            $name = trim($rowCells[2] ?? '');
            if ($code === '' && $name === '') {
                continue;
            }

            $source = trim($rowCells[3] ?? '');
            $prefixChar = strtoupper(substr($code, 0, 1));
            $nameLower = ' ' . strtolower($name) . ' ';

            if (isset($categoryPrefixMap[$prefixChar])) {
                $catClean = $categoryPrefixMap[$prefixChar][0];
                $catRaw = $categoryPrefixMap[$prefixChar][1];
            } else {
                $catClean = $this->categorizeFtaFood($nameLower);
                $catRaw = '4.14. ' . strtoupper($catClean);
            }

            $alergen = $this->detectFtaAllergen($nameLower);

            $bddVal = $parseNum($rowCells[5] ?? null);
            $bdd = ($bddVal !== null && $bddVal > 0) ? $bddVal : 100.0;

            $air = $parseNum($rowCells[6] ?? null);
            $energy = (float) ($parseNum($rowCells[7] ?? null) ?? 0);
            $protein = (float) ($parseNum($rowCells[8] ?? null) ?? 0);
            $fat = (float) ($parseNum($rowCells[9] ?? null) ?? 0);
            $carb = (float) ($parseNum($rowCells[10] ?? null) ?? 0);
            $fiber = $parseNum($rowCells[11] ?? null);
            $ash = $parseNum($rowCells[12] ?? null);
            $calcium = $parseNum($rowCells[13] ?? null);
            $phosphorus = $parseNum($rowCells[14] ?? null);
            $iron = $parseNum($rowCells[15] ?? null);
            $sodium = $parseNum($rowCells[16] ?? null);
            $potassium = $parseNum($rowCells[17] ?? null);
            $copper = $parseNum($rowCells[18] ?? null);
            $zinc = $parseNum($rowCells[19] ?? null);
            $retinol = $parseNum($rowCells[20] ?? null);
            $betaCarotene = $parseNum($rowCells[21] ?? null);
            $caroteneTotal = $parseNum($rowCells[22] ?? null);
            $thiamin = $parseNum($rowCells[23] ?? null);
            $riboflavin = $parseNum($rowCells[24] ?? null);
            $niacin = $parseNum($rowCells[25] ?? null);
            $vitaminC = $parseNum($rowCells[26] ?? null);

            $id = $code ?: ('TKPI-' . (count($items) + 1));

            $items[] = [
                'id' => $id,
                'code' => $code,
                'nama' => $name,
                'kategori' => $catClean,
                'kategori_raw' => $catRaw,
                'sumber' => $source ? "Modifikasi (tkpi2020.xlsx) - $source" : 'Modifikasi (tkpi2020.xlsx)',
                'air' => $air,
                'energi' => $energy,
                'protein' => $protein,
                'lemak' => $fat,
                'karbohidrat' => $carb,
                'serat' => $fiber,
                'abu' => $ash,
                'kalsium' => $calcium,
                'fosfor' => $phosphorus,
                'besi' => $iron,
                'natrium' => $sodium,
                'kalium' => $potassium,
                'tembaga' => $copper,
                'seng' => $zinc,
                'retinol' => $retinol,
                'b_karoten' => $betaCarotene,
                'karoten_total' => $caroteneTotal,
                'tiamin' => $thiamin,
                'riboflavin' => $riboflavin,
                'niasin' => $niacin,
                'vitamin_c' => $vitaminC,
                'bdd' => $bdd,
                'fmm' => 100,
                'buffer' => 4,
                'harga_master' => null,
                'alergen' => $alergen,
            ];
        }

        return $items;
    }

    /**
     * Membaca tabel lookup BDD resmi dari file TKPI 2020 CSV (Kemenkes RI).
     *
     * @return array<string, float>
     */
    private function getTkpiBddLookup(): array
    {
        $csvPath = $this->getTkpiCsvPath();
        if (!file_exists($csvPath)) {
            return [];
        }

        $lookup = [];
        if (($handle = fopen($csvPath, 'r')) !== false) {
            $header = fgetcsv($handle);
            $bddIdx = array_search('bdd_percent', $header);
            $nameIdx = array_search('name', $header);

            if ($bddIdx !== false && $nameIdx !== false) {
                while (($row = fgetcsv($handle)) !== false) {
                    if (count($row) <= $bddIdx) {
                        continue;
                    }
                    $name = trim($row[$nameIdx] ?? '');
                    $bdd = (float) ($row[$bddIdx] ?? 100);
                    $clean = strtolower((string) preg_replace('/[^a-z0-9]/', '', $name));
                    if ($clean !== '') {
                        $lookup[$clean] = $bdd > 0 ? $bdd : 100;
                    }
                }
            }
            fclose($handle);
        }

        return $lookup;
    }

    /**
     * Menentukan nilai BDD (Berat Dapat Dimakan / Edible Portion %) resmi untuk bahan pangan FTA.
     * Menggunakan matching database resmi TKPI Kemenkes dan standar DKBM Indonesia.
     *
     * @param string $rawName
     * @param array<string, float> $tkpiMap
     * @return float
     */
    private function resolveFtaBdd(string $rawName, array $tkpiMap): float
    {
        $name = strtolower(trim($rawName));
        $clean = strtolower((string) preg_replace('/[^a-z0-9]/', '', $name));

        // 1. Exact match di TKPI
        if (isset($tkpiMap[$clean])) {
            return $tkpiMap[$clean];
        }

        // 2. Olahan matang / bubuk / tepung / minyak / kecap / susu cair / bumbu instan / nasi = BDD 100%
        if (preg_match('/\b(tepung|goreng|rebus|kukus|panggang|bakar|asin|kering|bubuk|saus|kecap|sirup|jus|susu|minyak|mentega|margarin|gula|nasi|bubur|kerupuk|krupuk|biskuit|kue|mie|bihun|soun|roti|dodol|selai|olahan|tim|tumis|bacem|gulai|semur|rendang|opor|sup|sop|soto|abon|dendeng|sosis|nugget|bakso|siomay|pempek|tahu|tempe|oncom)\b/i', $name)) {
            return 100;
        }

        // 3. Substring match pada database resmi TKPI Kemenkes
        foreach ($tkpiMap as $tName => $tBdd) {
            if ($tBdd < 100 && (str_contains($clean, $tName) || str_contains($tName, $clean))) {
                return $tBdd;
            }
        }

        // 4. Standar Resmi DKBM / TKPI Kemenkes untuk Bahan Baku Mentah Segar
        // Telur utuh berkulit cangkang
        if (preg_match('/\btelur\b/i', $name)) {
            if (preg_match('/(putih|kuning)/i', $name)) return 100;
            if (preg_match('/(bebek|itik|puyuh)/i', $name)) return 90;
            return 89; // Telur ayam ras / kampung utuh segar (89%)
        }

        // Daging Unggas (Ayam, Bebek, Burung) mentah utuh
        if (preg_match('/\b(ayam|bebek|itik|burung dara|burung puyuh)\b/i', $name)) {
            if (preg_match('/(fillet|dada tanpa tulang|hati|ampela|rempelo|jantung|usus|otak|darah)/i', $name)) return 100;
            return 58; // Daging ayam mentah segar (TKPI resmi 58%)
        }

        // Daging Sapi / Kambing
        if (preg_match('/\b(sapi|kambing|domba|kerbau)\b/i', $name)) {
            if (preg_match('/(iga|buntut|tulang|kaki|tetelan)/i', $name)) return 70;
            return 100;
        }

        // Ikan & Seafood mentah segar
        if (preg_match('/\b(ikan|bandeng|tongkol|tenggiri|lele|mas|nila|gurame|kakap|kembung|mujair|patin|belut|gabus|bawal|teri segar)\b/i', $name)) {
            if (preg_match('/(fillet|giling|asin|kering|kaleng|sarden)/i', $name)) return 100;
            if (preg_match('/belut/i', $name)) return 84;
            if (preg_match('/teri/i', $name)) return 100;
            return 80; // Standar rata-rata BDD ikan segar TKPI 80%
        }
        if (preg_match('/\b(udang)\b/i', $name)) {
            if (preg_match('/kering|rebon|tanpa kulit|kupas/i', $name)) return 100;
            return 68; // Udang segar berkulit (68%)
        }
        if (preg_match('/\b(cumi|kepiting|rajungan|kerang)\b/i', $name)) {
            if (preg_match('/kepiting|rajungan/i', $name)) return 45;
            if (preg_match('/kerang/i', $name)) return 20;
            return 80; // Cumi-cumi segar
        }

        // Buah-buahan segar
        if (preg_match('/\b(pisang)\b/i', $name)) {
            if (preg_match('/(ambon|raja|barangan|susu|kepok)/i', $name)) return 75;
            if (preg_match('/mas/i', $name)) return 85;
            return 75;
        }
        if (preg_match('/\b(semangka)\b/i', $name)) return 46;
        if (preg_match('/\b(melon)\b/i', $name)) return 58;
        if (preg_match('/\b(pepaya)\b/i', $name)) return 75;
        if (preg_match('/\b(jeruk)\b/i', $name)) {
            if (preg_match('/bali/i', $name)) return 62;
            if (preg_match('/nipis|purut/i', $name)) return 76;
            return 72;
        }
        if (preg_match('/\b(mangga)\b/i', $name)) return 65;
        if (preg_match('/\b(nenas|nanas)\b/i', $name)) return 53;
        if (preg_match('/\b(apel)\b/i', $name)) return 88;
        if (preg_match('/\b(pir|pear)\b/i', $name)) return 88;
        if (preg_match('/\b(jambu biji|jambu merah|jambu klutuk)\b/i', $name)) return 82;
        if (preg_match('/\b(jambu air)\b/i', $name)) return 90;
        if (preg_match('/\b(alpukat|avokad)\b/i', $name)) return 61;
        if (preg_match('/\b(salak)\b/i', $name)) return 52;
        if (preg_match('/\b(rambutan)\b/i', $name)) return 40;
        if (preg_match('/\b(kelengkeng|lengkeng)\b/i', $name)) return 60;
        if (preg_match('/\b(durian)\b/i', $name)) return 22;
        if (preg_match('/\b(sirsak)\b/i', $name)) return 68;
        if (preg_match('/\b(sawo)\b/i', $name)) return 77;
        if (preg_match('/\b(kedondong)\b/i', $name)) return 58;
        if (preg_match('/\b(belimbing)\b/i', $name)) return 86;
        if (preg_match('/\b(manggis)\b/i', $name)) return 29;
        if (preg_match('/\b(nangka masak|nangka matang)\b/i', $name)) return 28;
        if (preg_match('/\b(kelapa tua|kelapa muda|kelapa setengah tua)\b/i', $name)) return 53;

        // Sayuran segar mentah
        if (preg_match('/\b(bayam)\b/i', $name)) return 71;
        if (preg_match('/\b(kangkung)\b/i', $name)) return 70;
        if (preg_match('/\b(daun singkong|daun ubi)\b/i', $name)) return 87;
        if (preg_match('/\b(daun kelor)\b/i', $name)) return 65;
        if (preg_match('/\b(daun katuk)\b/i', $name)) return 69;
        if (preg_match('/\b(daun pepaya)\b/i', $name)) return 71;
        if (preg_match('/\b(daun bawang)\b/i', $name)) return 67;
        if (preg_match('/\b(wortel)\b/i', $name)) return 88;
        if (preg_match('/\b(buncis)\b/i', $name)) return 90;
        if (preg_match('/\b(kacang panjang)\b/i', $name)) return 92;
        if (preg_match('/\b(terong|terung)\b/i', $name)) return 90;
        if (preg_match('/\b(labu siam|jepang)\b/i', $name)) return 83;
        if (preg_match('/\b(labu kuning|waluh)\b/i', $name)) return 77;
        if (preg_match('/\b(labu air)\b/i', $name)) return 70;
        if (preg_match('/\b(tomat)\b/i', $name)) return 95;
        if (preg_match('/\b(mentimun|timun)\b/i', $name)) return 70;
        if (preg_match('/\b(sawi|caisim|pakcoy|pokcoy)\b/i', $name)) return 87;
        if (preg_match('/\b(kembang kol|bunga kol)\b/i', $name)) return 57;
        if (preg_match('/\b(brokoli)\b/i', $name)) return 60;
        if (preg_match('/\b(kubis|kol)\b/i', $name)) return 75;
        if (preg_match('/\b(pare|paria)\b/i', $name)) return 75;
        if (preg_match('/\b(gambas|oyong)\b/i', $name)) return 85;
        if (preg_match('/\b(jantung pisang)\b/i', $name)) return 25;
        if (preg_match('/\b(rebung)\b/i', $name)) return 42;
        if (preg_match('/\b(nangka muda|gori)\b/i', $name)) return 80;
        if (preg_match('/\b(jamur)\b/i', $name)) return 90;

        // Umbi-umbian mentah
        if (preg_match('/\b(singkong|ubi kayu)\b/i', $name)) return 75;
        if (preg_match('/\b(kentang)\b/i', $name)) return 85;
        if (preg_match('/\b(ubi jalar|ubi manis)\b/i', $name)) return 85;
        if (preg_match('/\b(talas)\b/i', $name)) return 90;
        if (preg_match('/\b(gadung|ganyong|gembili|garut)\b/i', $name)) return 80;

        // Bumbu dapur mentah
        if (preg_match('/\b(bawang merah|bawang putih|bawang bombay)\b/i', $name)) return 90;
        if (preg_match('/\b(cabai|cabe)\b/i', $name)) return 90;
        if (preg_match('/\b(jahe|kunyit|lengkuas|kencur|temulawak)\b/i', $name)) return 85;

        // Kacang-kacangan berkulit
        if (preg_match('/\b(petai|pete)\b/i', $name)) return 36;
        if (preg_match('/\b(jengkol)\b/i', $name)) return 58;
        if (preg_match('/\b(kacang tanah muda|kacang tanah kulit)\b/i', $name)) return 43;

        return 100;
    }

    /**
     * Endpoint API AJAX untuk pencarian bahan pangan live via FatSecret API
     */
    public function searchFatSecret(\Illuminate\Http\Request $request, \App\Services\FatSecretService $fatSecretService)
    {
        $query = (string) $request->query('q', '');
        $page = (int) $request->query('page', 0);

        if (empty(trim($query))) {
            $popular = $fatSecretService->getPopularFoods();
            return response()->json([
                'success' => true,
                'data' => $popular,
                'total' => count($popular),
            ]);
        }

        $result = $fatSecretService->searchFoods($query, $page);
        return response()->json($result);
    }

    /**
     * Endpoint API AJAX untuk mengambil detail gizi bahan pangan FatSecret
     */
    public function getFatSecretFood(string $id, \App\Services\FatSecretService $fatSecretService)
    {
        $food = $fatSecretService->getFoodDetails($id);
        if (!$food) {
            return response()->json([
                'success' => false,
                'message' => 'Detail bahan tidak ditemukan pada FatSecret API.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => $food,
        ]);
    }

    /**
     * Resolusi path file CSV TKPI
     */
    private function getTkpiCsvPath(): string
    {
        return \App\Services\PanganPathResolver::tkpiCsvPath();
    }

    /**
     * Resolusi path file Excel XLSX TKPI
     */
    private function getTkpiXlsxPath(): string
    {
        return \App\Services\PanganPathResolver::tkpiXlsxPath();
    }

    /**
     * Resolusi path file database NutriSurvey (.fta / .dat)
     */
    private function getNutrisurveyPath(string $filename = 'indo.fta'): string
    {
        return \App\Services\PanganPathResolver::nutrisurveyFilePath($filename);
    }

    /**
     * Mengambil katalog seluruh file database NutriSurvey (.fta / .dat) dari berbagai negara
     *
     * @return array<int, array<string, mixed>>
     */
    public function getNutrisurveyFileCatalog(): array
    {
        $dir = \App\Services\PanganPathResolver::nutrisurveyDir();

        $meta = [
            'indo.fta' => ['country' => 'Indonesia', 'label' => 'Indonesia (DKBM / TKPI)', 'flag' => '🇮🇩'],
            'usda_sr28.fta' => ['country' => 'Amerika Serikat', 'label' => 'Amerika Serikat (USDA SR28)', 'flag' => '🇺🇸'],
            'blsges.fta' => ['country' => 'Jerman', 'label' => 'Jerman (Bundeslebensmittelschlüssel / BLS)', 'flag' => '🇩🇪'],
            'brasil.fta' => ['country' => 'Brasil', 'label' => 'Brasil (Tabela Brasileira)', 'flag' => '🇧🇷'],
            'peru.fta' => ['country' => 'Peru', 'label' => 'Peru (Tablas Peruanas)', 'flag' => '🇵🇪'],
            'french_bls.dat' => ['country' => 'Prancis', 'label' => 'Prancis (French BLS / CIQUAL)', 'flag' => '🇫🇷'],
            'guatemala.fta' => ['country' => 'Guatemala', 'label' => 'Guatemala (INCAP / Amerika Tengah)', 'flag' => '🇬🇹'],
            'bolivia.fta' => ['country' => 'Bolivia', 'label' => 'Bolivia', 'flag' => '🇧🇴'],
            'vietnam.fta' => ['country' => 'Vietnam', 'label' => 'Vietnam', 'flag' => '🇻🇳'],
            'mali.fta' => ['country' => 'Mali', 'label' => 'Mali (Afrika Barat)', 'flag' => '🇲🇱'],
            'thai.fta' => ['country' => 'Thailand', 'label' => 'Thailand', 'flag' => '🇹🇭'],
            'mexico.fta' => ['country' => 'Meksiko', 'label' => 'Meksiko (INNSZ)', 'flag' => '🇲🇽'],
            'senegal.fta' => ['country' => 'Senegal', 'label' => 'Senegal', 'flag' => '🇸🇳'],
            'egypt.fta' => ['country' => 'Mesir', 'label' => 'Mesir (Egypt FCT)', 'flag' => '🇪🇬'],
            'fao-ml.fta' => ['country' => 'FAO', 'label' => 'FAO (Food and Agriculture Organization)', 'flag' => '🌐'],
            'kenya.fta' => ['country' => 'Kenya', 'label' => 'Kenya', 'flag' => '🇰🇪'],
            'india.fta' => ['country' => 'India', 'label' => 'India (NIN / ICMR)', 'flag' => '🇮🇳'],
        ];

        $files = is_dir($dir) ? scandir($dir) : [];
        $catalog = [];

        foreach ($files as $file) {
            if ($file === '.' || $file === '..') continue;
            $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
            if ($ext !== 'fta' && $ext !== 'dat') continue;

            $fullPath = $dir . DIRECTORY_SEPARATOR . $file;
            $sizeBytes = filesize($fullPath);
            $recordCount = (int) ($sizeBytes / 1156);
            $info = $meta[$file] ?? [
                'country' => ucfirst(pathinfo($file, PATHINFO_FILENAME)),
                'label' => ucfirst(pathinfo($file, PATHINFO_FILENAME)),
                'flag' => '🌐',
            ];

            $catalog[] = [
                'filename' => $file,
                'country' => $info['country'],
                'label' => $info['label'],
                'flag' => $info['flag'],
                'count' => $recordCount,
                'size_formatted' => $sizeBytes >= 1048576 
                    ? round($sizeBytes / 1048576, 1) . ' MB' 
                    : round($sizeBytes / 1024, 0) . ' KB',
            ];
        }

        // Urutkan: indo.fta selalu pertama, lalu abjad nama negara
        usort($catalog, function ($a, $b) {
            if ($a['filename'] === 'indo.fta') return -1;
            if ($b['filename'] === 'indo.fta') return 1;
            return strcmp($a['country'], $b['country']);
        });

        return $catalog;
    }

    /**
     * API untuk memuat data database NutriSurvey secara dinamis berdasarkan file yang dipilih
     */
    public function getNutrisurveyData(Request $request): JsonResponse
    {
        $file = basename($request->query('file', 'indo.fta'));
        $path = $this->getNutrisurveyPath($file);
        if (!file_exists($path)) {
            return response()->json(['success' => false, 'message' => 'File tidak ditemukan', 'data' => []], 404);
        }

        $cacheKey = \App\Services\PanganPathResolver::cacheKeyWithMtime("tkpi_fta_data_parsed_unique_v2_{$file}", $path);
        $data = Cache::rememberForever($cacheKey, function () use ($path) {
            return $this->parseFtaData($path);
        });

        return response()->json([
            'success' => true,
            'filename' => $file,
            'count' => count($data),
            'data' => $data,
        ], 200, ['Content-Type' => 'application/json; charset=utf-8'], JSON_INVALID_UTF8_SUBSTITUTE);
    }
}
