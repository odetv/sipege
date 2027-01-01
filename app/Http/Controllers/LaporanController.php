<?php

namespace App\Http\Controllers;

use App\Models\KelompokPenerimaManfaat;
use App\Models\Periode;
use App\Models\SettingKopDokumen;
use App\Models\TenantFile;
use App\Models\UnitSppg;
use App\Models\WorkOrder;
use App\Models\WorkOrderItem;
use App\Services\MasterHistoryService;
use App\Services\TenantFileService;
use App\Services\TenantPathResolver;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class LaporanController extends Controller
{
    /**
     * Halaman utama Laporan Umum: arahkan ke sub-menu pertama yang diizinkan (Harian atau Mingguan).
     */
    public function index(Request $request): Response|\Illuminate\Http\RedirectResponse
    {
        $user = $request->user();
        if ($user && !\App\Services\HakAksesService::can($user, 'laporan', 'menu_harian')) {
            if (\App\Services\HakAksesService::can($user, 'laporan', 'menu_mingguan')) {
                return redirect()->route('laporan.laporan-mingguan');
            }
            return redirect()->route('dashboard')->with('error', 'Akses ke Laporan Umum dibatasi.');
        }

        return $this->harianLintasSektor($request);
    }

    /**
     * Tampilkan Halaman Laporan Harian Lintas Sektor.
     */
    public function harianLintasSektor(Request $request): Response
    {
        $user = $request->user();
        $unitSppg = $user->getCachedUnitSppg();
        $unitId = $unitSppg?->id;
        if (!$unitId && !$user->isSuperAdmin()) {
            abort(403, 'Unit SPPG aktif Anda tidak ditemukan.');
        }

        $tz = config('app.timezone', 'Asia/Makassar') ?: 'Asia/Makassar';
        $todayStr = Carbon::now($tz)->format('Y-m-d');
        $selectedDate = $request->query('tanggal') ?: $todayStr;

        $memoHarian = null;
        $resolveHarian = function () use (&$memoHarian, $user, $unitSppg, $unitId, $selectedDate): array {
            if ($memoHarian !== null) {
                return $memoHarian;
            }

            // Kop Dokumen aktif
            $kopConfig = SettingKopDokumen::getActiveConfig($unitId);

            // Kepala SPPG (dari user pemilik unit atau user aktif)
            $kepalaSppg = $unitSppg?->user?->nama_lengkap ?? $user->nama_lengkap ?? $user->nama;

            // Seluruh WO untuk kalender dan dropdown (disertai jumlah foto dokumentasi)
            $woQuery = WorkOrder::query();
            if ($unitId || !$user->isSuperAdmin()) {
                $woQuery->where('unit_sppg_id', $unitId ?: -1);
            }
            $allWorkOrders = $woQuery
                ->withCount(['files as dokumentasi_count' => fn ($q) => $q->where('category', 'wo_dokumentasi')])
                ->orderBy('tanggal_distribusi', 'desc')
                ->get(['id', 'uuid', 'nomor_wo', 'tanggal_distribusi', 'nama_menu', 'status', 'total_pm', 'total_pk', 'total_pb']);

            $pejabatSppg = $unitId ? MasterHistoryService::pejabatAsOf($unitId, $selectedDate) : null;
            if (!empty($pejabatSppg['kepala_sppg'])) {
                $kepalaSppg = $pejabatSppg['kepala_sppg'];
            }

            // Ambil data detail Work Order untuk tanggal yang dipilih
            $workOrder = null;
            if ($selectedDate) {
                $woDateQuery = WorkOrder::query();
                if ($unitId || !$user->isSuperAdmin()) {
                    $woDateQuery->where('unit_sppg_id', $unitId ?: -1);
                }
                $workOrder = $woDateQuery->whereDate('tanggal_distribusi', $selectedDate)
                    ->with([
                        'items',
                        'kelompoks.kelompok.rincian',
                        'unitSppg.user',
                        'files' => fn ($q) => $q->where('category', 'wo_dokumentasi')->orderBy('id', 'asc'),
                    ])
                    ->latest()
                    ->first();

                if ($workOrder) {
                    $this->resolveAkgNormalForWo($workOrder);
                    $workOrder->akg_alergi = $this->calculateAkgAlergiForWo($workOrder);
                    $workOrder->setAttribute('menus', $workOrder->getNormalizedMenus());
                    $workOrder->setAttribute('dokumentasi_files', $this->formatDokumentasiFiles($workOrder));
                    $workOrder->setAttribute('desain_menu_config', $this->enrichDesainMenuConfig($workOrder));
                }
            }

            // Map seluruh WO untuk indikator kalender
            $calendarWorkOrders = $allWorkOrders->map(function ($item) {
                $tgl = $item->tanggal_distribusi;
                $tglStr = is_string($tgl) ? substr($tgl, 0, 10) : ($tgl ? $tgl->format('Y-m-d') : null);

                return [
                    'id' => $item->id,
                    'uuid' => $item->uuid,
                    'nomor_wo' => $item->nomor_wo,
                    'tanggal' => $tglStr,
                    'nama_menu' => $item->nama_menu,
                    'status' => $item->status,
                    'total_pm' => $item->total_pm,
                    'dokumentasi_count' => (int) ($item->dokumentasi_count ?? 0),
                ];
            });

            return $memoHarian = [
                'kopConfig' => $kopConfig,
                'kepalaSppg' => $kepalaSppg,
                'pejabatSppg' => $pejabatSppg,
                'workOrder' => $workOrder,
                'calendarWorkOrders' => $calendarWorkOrders,
            ];
        };

        return Inertia::render('Laporan/Umum/HarianLintasSektor', [
            'unitSppg' => $unitSppg,
            'kopConfig' => Inertia::defer(fn () => $resolveHarian()['kopConfig']),
            'kepalaSppg' => Inertia::defer(fn () => $resolveHarian()['kepalaSppg']),
            'pejabatSppg' => Inertia::defer(fn () => $resolveHarian()['pejabatSppg']),
            'selectedDate' => $selectedDate,
            'todayDate' => $todayStr,
            'workOrder' => Inertia::defer(fn () => $resolveHarian()['workOrder']),
            'calendarWorkOrders' => Inertia::defer(fn () => $resolveHarian()['calendarWorkOrders']),
        ]);
    }

    /**
     * Tampilkan Halaman Laporan Mingguan (Generate PDF sesuai data WO pada rentang terpilih).
     */
    public function laporanMingguan(Request $request): Response
    {
        $user = $request->user();
        $unitSppg = $user->getCachedUnitSppg();
        $unitId = $unitSppg?->id;
        if (!$unitId && !$user->isSuperAdmin()) {
            abort(403, 'Unit SPPG aktif Anda tidak ditemukan.');
        }

        $kopConfig = SettingKopDokumen::getActiveConfig($unitId);
        $kepalaSppg = $unitSppg?->user?->nama_lengkap ?? $user->nama_lengkap ?? $user->nama;

        $tz = config('app.timezone', 'Asia/Makassar') ?: 'Asia/Makassar';
        $todayStr = Carbon::now($tz)->format('Y-m-d');

        // Daftar ringkas seluruh WO untuk deteksi rentang & kalender
        $woQuery = WorkOrder::query();
        if ($unitId || !$user->isSuperAdmin()) {
            $woQuery->where('unit_sppg_id', $unitId ?: -1);
        }
        $allWorkOrders = $woQuery->orderBy('tanggal_distribusi', 'desc')
            ->get(['id', 'uuid', 'nomor_wo', 'tanggal_distribusi', 'nama_menu', 'status', 'total_pm', 'total_pk', 'total_pb']);

        $calendarWorkOrders = $allWorkOrders->map(function ($item) {
            $tgl = $item->tanggal_distribusi;
            $tglStr = is_string($tgl) ? substr($tgl, 0, 10) : ($tgl ? $tgl->format('Y-m-d') : null);

            return [
                'id' => $item->id,
                'uuid' => $item->uuid,
                'nomor_wo' => $item->nomor_wo,
                'tanggal' => $tglStr,
                'nama_menu' => $item->nama_menu,
                'status' => $item->status,
                'total_pm' => $item->total_pm,
                'dokumentasi_count' => (int) ($item->dokumentasi_count ?? 0),
            ];
        });

        // Tentukan rentang tanggal default: query -> periode yang memuat hari ini -> periode terbaru -> minggu WO terbaru -> minggu ini
        $startDate = $request->query('start_date');
        $endDate = $request->query('end_date');

        if (!$startDate || !$endDate) {
            $periodes = Periode::getUntukDropdown($unitId);
            $activePeriode = $periodes->first(function ($p) use ($todayStr) {
                $s = $p->tanggal_mulai ? $p->tanggal_mulai->format('Y-m-d') : '';
                $e = $p->tanggal_selesai ? $p->tanggal_selesai->format('Y-m-d') : '';
                return $s && $e && $todayStr >= $s && $todayStr <= $e;
            });

            // Jika periode aktif belum punya WO, cari periode yang memiliki WO terbaru
            $targetPeriode = $activePeriode;
            if ($targetPeriode) {
                $pStart = $targetPeriode->tanggal_mulai->format('Y-m-d');
                $pEnd = $targetPeriode->tanggal_selesai->format('Y-m-d');
                $hasWoInActive = $calendarWorkOrders->contains(fn ($w) => $w['tanggal'] && $w['tanggal'] >= $pStart && $w['tanggal'] <= $pEnd);
                if (!$hasWoInActive && $calendarWorkOrders->isNotEmpty()) {
                    $latestWoDate = $calendarWorkOrders->first()['tanggal'];
                    $periodeWithLatestWo = $periodes->first(function ($p) use ($latestWoDate) {
                        $s = $p->tanggal_mulai ? $p->tanggal_mulai->format('Y-m-d') : '';
                        $e = $p->tanggal_selesai ? $p->tanggal_selesai->format('Y-m-d') : '';
                        return $s && $e && $latestWoDate >= $s && $latestWoDate <= $e;
                    });
                    if ($periodeWithLatestWo) {
                        $targetPeriode = $periodeWithLatestWo;
                    }
                }
            } elseif ($calendarWorkOrders->isNotEmpty()) {
                $latestWoDate = $calendarWorkOrders->first()['tanggal'];
                $targetPeriode = $periodes->first(function ($p) use ($latestWoDate) {
                    $s = $p->tanggal_mulai ? $p->tanggal_mulai->format('Y-m-d') : '';
                    $e = $p->tanggal_selesai ? $p->tanggal_selesai->format('Y-m-d') : '';
                    return $s && $e && $latestWoDate >= $s && $latestWoDate <= $e;
                }) ?: $periodes->first();
            }

            if ($targetPeriode) {
                $startDate = $startDate ?: $targetPeriode->tanggal_mulai->format('Y-m-d');
                $endDate = $endDate ?: $targetPeriode->tanggal_selesai->format('Y-m-d');
            } elseif ($calendarWorkOrders->isNotEmpty()) {
                $latestDate = Carbon::parse($calendarWorkOrders->first()['tanggal']);
                $startDate = $startDate ?: $latestDate->copy()->startOfWeek(Carbon::MONDAY)->format('Y-m-d');
                $endDate = $endDate ?: $latestDate->copy()->endOfWeek(Carbon::SUNDAY)->format('Y-m-d');
            } else {
                $now = Carbon::now($tz);
                $startDate = $startDate ?: $now->copy()->startOfWeek(Carbon::MONDAY)->format('Y-m-d');
                $endDate = $endDate ?: $now->copy()->endOfWeek(Carbon::SUNDAY)->format('Y-m-d');
            }
        }

        if ($startDate > $endDate) {
            [$startDate, $endDate] = [$endDate, $startDate];
        }

        $memoMingguan = null;
        $resolveMingguan = function () use (&$memoMingguan, $user, $unitSppg, $unitId, $startDate, $endDate, $kopConfig, $kepalaSppg): array {
            if ($memoMingguan !== null) {
                return $memoMingguan;
            }

            // Ambil seluruh WO lengkap di rentang terpilih (urut kronologis ascending)
            $rangeQuery = WorkOrder::query();
            if ($unitId || !$user->isSuperAdmin()) {
                $rangeQuery->where('unit_sppg_id', $unitId ?: -1);
            }
            $workOrdersInRange = $rangeQuery
                ->whereDate('tanggal_distribusi', '>=', $startDate)
                ->whereDate('tanggal_distribusi', '<=', $endDate)
                ->with([
                    'items:id,work_order_id,tipe_porsi,jenis_alergi,sub_menu_key,nama_sub_menu,nutrisi_pk,nutrisi_pb',
                    'kelompoks:id,work_order_id,kelompok_id,nama_kelompok,kategori,is_menerima,porsi_kecil,porsi_besar,total_penerima,rincian',
                    'kelompoks.kelompok:id,nama_kelompok,kategori,total_porsi_kecil,total_porsi_besar',
                    'kelompoks.kelompok.rincian:id,kelompok_penerima_manfaat_id,sub_kategori,total,jumlah_laki_laki,jumlah_perempuan',
                    'files' => fn ($q) => $q->select(['id', 'uuid', 'fileable_type', 'fileable_id', 'original_name', 'mime_type', 'size_bytes', 'metadata'])
                        ->where('category', 'wo_dokumentasi')
                        ->orderBy('id', 'asc'),
                ])
                ->orderBy('tanggal_distribusi', 'asc')
                ->orderBy('id', 'asc')
                ->get();

            // Hitung nomor Hari Ke- awal berdasarkan penyesuaian periode + jumlah hari distribusi riil (WO aktif dengan porsi > 0, termasuk Sabtu/Minggu bila ada distribusi) sebelum startDate
            $priorQuery = WorkOrder::query();
            if ($unitId || !$user->isSuperAdmin()) {
                $priorQuery->where('unit_sppg_id', $unitId ?: -1);
            }
            $priorWoCount = $priorQuery->whereDate('tanggal_distribusi', '<', $startDate)
                ->where(function ($q) {
                    $q->whereRaw('(COALESCE(total_pm, 0) > 0 OR (COALESCE(total_pk, 0) + COALESCE(total_pb, 0)) > 0)')
                      ->orWhereHas('kelompoks', fn ($kq) => $kq->where('is_menerima', true));
                })
                ->where(function ($q) {
                    $q->whereNull('status')->orWhereNotIn('status', ['Dibatalkan', 'Ditolak']);
                })
                ->distinct('tanggal_distribusi')
                ->count('tanggal_distribusi');

            $mulaiHariOffset = 0;
            if ($unitId) {
                $penyesuaianPeriode = \App\Models\Periode::where('unit_sppg_id', $unitId)
                    ->where('is_penyesuaian', true)
                    ->orderBy('nomor_periode', 'asc')
                    ->first()
                    ?? \App\Models\Periode::where('unit_sppg_id', $unitId)
                        ->orderBy('nomor_periode', 'asc')
                        ->first();
                if ($penyesuaianPeriode) {
                    $prev = (int) ($penyesuaianPeriode->penyaluran_sebelumnya ?? 0);
                    $mulaiHariOffset = $prev > 0
                        ? $prev
                        : max(0, ((int) ($penyesuaianPeriode->mulai_hari_ke ?? 1)) - 1);
                }
            }
            $baseHariKe = max(1, $mulaiHariOffset + (int) $priorWoCount + 1);

            $workOrdersFormatted = $workOrdersInRange->map(
                fn (WorkOrder $wo) => $this->formatWorkOrderForWeekly($wo)
            )->values();

            $kelompokList = $unitId
                ? MasterHistoryService::kpmInRange($unitId, $startDate, $endDate)
                    ->filter(fn ($k) => (bool) $k->is_aktif)
                    ->map(fn ($k) => [
                        'id' => $k->id,
                        'nama_kelompok' => $k->nama_kelompok,
                        'kategori' => $k->kategori,
                        'kabupaten' => $k->kabupaten,
                        'kecamatan' => $k->kecamatan,
                        'desa_kelurahan' => $k->desa_kelurahan,
                        'total_penerima' => (int) ($k->total_penerima ?? 0),
                        'total_porsi_kecil' => (int) ($k->total_porsi_kecil ?? 0),
                        'total_porsi_besar' => (int) ($k->total_porsi_besar ?? 0),
                        'rincian' => collect($k->rincian ?? [])->map(fn ($r) => [
                            'sub_kategori' => $r->sub_kategori ?? ($r['sub_kategori'] ?? ''),
                            'total' => $r->total ?? ($r['total'] ?? null),
                            'jumlah_laki_laki' => (int) ($r->jumlah_laki_laki ?? ($r['jumlah_laki_laki'] ?? 0)),
                            'jumlah_perempuan' => (int) ($r->jumlah_perempuan ?? ($r['jumlah_perempuan'] ?? 0)),
                        ])->values()->all(),
                    ])
                    ->values()
                : collect();
            $pejabatSppg = $unitId ? MasterHistoryService::pejabatAsOf($unitId, $endDate) : null;
            $resolvedKepala = !empty($pejabatSppg['kepala_sppg']) ? $pejabatSppg['kepala_sppg'] : $kepalaSppg;

            return $memoMingguan = [
                'kepalaSppg' => $resolvedKepala,
                'pejabatSppg' => $pejabatSppg,
                'baseHariKe' => $baseHariKe,
                'workOrders' => $workOrdersFormatted,
                'kelompokList' => $kelompokList,
            ];
        };

        return Inertia::render('Laporan/Umum/Mingguan', [
            'unitSppg' => fn () => $unitSppg,
            'kopConfig' => fn () => $kopConfig,
            'kepalaSppg' => Inertia::defer(fn () => $resolveMingguan()['kepalaSppg']),
            'pejabatSppg' => Inertia::defer(fn () => $resolveMingguan()['pejabatSppg']),
            'startDate' => $startDate,
            'endDate' => $endDate,
            'todayDate' => $todayStr,
            'baseHariKe' => Inertia::defer(fn () => $resolveMingguan()['baseHariKe']),
            'workOrders' => Inertia::defer(fn () => $resolveMingguan()['workOrders']),
            'calendarWorkOrders' => fn () => $calendarWorkOrders,
            'kelompokList' => Inertia::defer(fn () => $resolveMingguan()['kelompokList']),
        ]);
    }

    /**
     * Unggah foto dokumentasi kegiatan untuk Work Order tertentu.
     */
    public function uploadDokumentasi(Request $request, WorkOrder $workOrder, TenantFileService $fileService): JsonResponse
    {
        $user = $request->user();
        $unitSppg = $user->getCachedUnitSppg();

        if (!$user->isSuperAdmin() && (!$unitSppg || (int) $workOrder->unit_sppg_id !== (int) $unitSppg->id)) {
            abort(403, 'Anda tidak memiliki akses ke Work Order ini.');
        }

        $request->validate(
            [
                'file' => 'required|image|mimes:jpg,jpeg,png,webp|max:100',
            ],
            [
                'file.max' => 'Ukuran setiap foto dokumentasi maksimal 100 KB. Silakan kompres foto terlebih dahulu sebelum mengunggah.',
            ]
        );

        $existingCount = $workOrder->filesByCategory('wo_dokumentasi')->count();
        if ($existingCount >= 8) {
            return response()->json([
                'success' => false,
                'message' => 'Maksimal 8 foto dokumentasi per Work Order telah tercapai.',
            ], 422);
        }

        try {
            $uploadedFile = $request->file('file');
            $ext = strtolower($uploadedFile->getClientOriginalExtension() ?: 'jpg');
            $customFilename = $this->buildDokumentasiFilename(
                $workOrder,
                $uploadedFile->getClientOriginalName() ?: 'foto',
                $ext
            );

            $record = $fileService->storeUploadedFile(
                $uploadedFile,
                'wo_dokumentasi',
                [
                    'unit_sppg_id' => $workOrder->unit_sppg_id,
                    'uploaded_by' => $user->id,
                    'visibility' => 'private',
                    'fileable' => $workOrder,
                    'optimize_image' => false,
                    'date_partition' => true,
                    'custom_filename' => $customFilename,
                ]
            );

            return response()->json([
                'success' => true,
                'file' => $this->formatSingleDokumentasiFile($record),
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Ganti foto dokumentasi yang sudah tersimpan dengan versi terkompresi (<= 100 KB).
     */
    public function replaceCompressedDokumentasi(Request $request, string $uuid, TenantFileService $fileService): JsonResponse
    {
        $user = $request->user();
        $unitSppg = $user->getCachedUnitSppg();

        $oldFile = TenantFile::where('uuid', $uuid)
            ->where('category', 'wo_dokumentasi')
            ->firstOrFail();

        if (!$user->isSuperAdmin() && (!$unitSppg || (int) $oldFile->unit_sppg_id !== (int) $unitSppg->id)) {
            abort(403, 'Anda tidak memiliki akses untuk memperbarui berkas ini.');
        }

        $request->validate(
            [
                'file' => 'required|image|mimes:jpg,jpeg,png,webp|max:100',
            ],
            [
                'file.max' => 'Ukuran hasil kompresi foto harus maksimal 100 KB.',
            ]
        );

        try {
            $uploadedFile = $request->file('file');
            $workOrder = $oldFile->fileable_id ? WorkOrder::find($oldFile->fileable_id) : null;
            $ext = strtolower($uploadedFile->getClientOriginalExtension() ?: 'jpg');
            $customFilename = $this->buildDokumentasiFilename(
                $workOrder,
                $oldFile->original_name ?: $uploadedFile->getClientOriginalName() ?: 'foto',
                $ext
            );

            $record = $fileService->storeUploadedFile(
                $uploadedFile,
                'wo_dokumentasi',
                [
                    'unit_sppg_id' => $oldFile->unit_sppg_id,
                    'uploaded_by' => $user->id,
                    'visibility' => 'private',
                    'fileable_type' => $oldFile->fileable_type,
                    'fileable_id' => $oldFile->fileable_id,
                    'optimize_image' => false,
                    'skip_quota' => true,
                    'date_partition' => true,
                    'custom_filename' => $customFilename,
                ]
            );

            $fileService->deleteFile($oldFile);

            return response()->json([
                'success' => true,
                'replaced_uuid' => $uuid,
                'file' => $this->formatSingleDokumentasiFile($record),
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Hapus foto dokumentasi kegiatan Work Order.
     */
    public function destroyDokumentasi(Request $request, string $uuid, TenantFileService $fileService): JsonResponse
    {
        $user = $request->user();
        $unitSppg = $user->getCachedUnitSppg();

        $file = TenantFile::where('uuid', $uuid)
            ->where('category', 'wo_dokumentasi')
            ->firstOrFail();

        if (!$user->isSuperAdmin() && (!$unitSppg || (int) $file->unit_sppg_id !== (int) $unitSppg->id)) {
            abort(403, 'Anda tidak memiliki akses untuk menghapus berkas ini.');
        }

        $fileService->deleteFile($file);

        if ($file->fileable_id) {
            $wo = WorkOrder::find($file->fileable_id);
            if ($wo && is_array($wo->desain_menu_config) && ($wo->desain_menu_config['poster_file_uuid'] ?? null) === $uuid) {
                $cfg = $wo->desain_menu_config;
                $cfg['poster_file_uuid'] = null;
                $wo->desain_menu_config = $cfg;
                $wo->save();
            }
        }

        return response()->json([
            'success' => true,
        ]);
    }

    /**
     * Hapus seluruh foto dokumentasi kegiatan pada satu Work Order.
     */
    public function destroyAllDokumentasi(Request $request, WorkOrder $workOrder, TenantFileService $fileService): JsonResponse
    {
        $user = $request->user();
        $unitSppg = $user->getCachedUnitSppg();

        if (!$user->isSuperAdmin() && (!$unitSppg || (int) $workOrder->unit_sppg_id !== (int) $unitSppg->id)) {
            abort(403, 'Anda tidak memiliki akses untuk menghapus berkas Work Order ini.');
        }

        $files = $workOrder->filesByCategory('wo_dokumentasi')->get();
        $deletedCount = 0;

        foreach ($files as $file) {
            $fileService->deleteFile($file);
            $deletedCount++;
        }

        if (is_array($workOrder->desain_menu_config) && !empty($workOrder->desain_menu_config['poster_file_uuid'])) {
            $cfg = $workOrder->desain_menu_config;
            $cfg['poster_file_uuid'] = null;
            $workOrder->desain_menu_config = $cfg;
            $workOrder->save();
        }

        return response()->json([
            'success' => true,
            'deleted_count' => $deletedCount,
        ]);
    }

    /**
     * Simpan / perbarui konfigurasi Desain Menu Harian per WO dan sinkronkan hasilnya ke Dokumentasi Foto WO.
     */
    public function saveDesainMenu(Request $request, WorkOrder $workOrder, TenantFileService $fileService): JsonResponse
    {
        $user = $request->user();
        $unitSppg = $user->getCachedUnitSppg();

        if (!$user->isSuperAdmin() && (!$unitSppg || (int) $workOrder->unit_sppg_id !== (int) $unitSppg->id)) {
            abort(403, 'Anda tidak memiliki akses ke Work Order ini.');
        }

        $request->validate(
            [
                'poster_file' => 'required|image|mimes:jpg,jpeg,png,webp|max:100',
                'pb_photo' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:100',
                'pk_photo' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:100',
                'extra_logo' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:100',
                'clear_pb_photo' => 'nullable|boolean',
                'clear_pk_photo' => 'nullable|boolean',
                'clear_extra_logo' => 'nullable|boolean',
                'config' => 'required',
            ],
            [
                'poster_file.max' => 'Ukuran hasil gambar desain menu maksimal 100 KB untuk dokumentasi.',
                'pb_photo.max' => 'Ukuran foto Porsi Besar maksimal 100 KB.',
                'pk_photo.max' => 'Ukuran foto Porsi Kecil maksimal 100 KB.',
                'extra_logo.max' => 'Ukuran logo tambahan maksimal 100 KB.',
            ]
        );

        $rawConfig = $request->input('config');
        $incomingConfig = is_string($rawConfig) ? (json_decode($rawConfig, true) ?: []) : (is_array($rawConfig) ? $rawConfig : []);
        $oldConfig = is_array($workOrder->desain_menu_config) ? $workOrder->desain_menu_config : [];
        $targetMenuKey = !empty($incomingConfig['menu_key']) && is_string($incomingConfig['menu_key'])
            ? trim($incomingConfig['menu_key'])
            : 'menu_1';
        $oldMenuMap = is_array($oldConfig['by_menu'] ?? null) ? $oldConfig['by_menu'] : [];
        $oldSlotCfg = is_array($oldMenuMap[$targetMenuKey] ?? null)
            ? $oldMenuMap[$targetMenuKey]
            : ($targetMenuKey === 'menu_1' ? $oldConfig : []);

        // Cari file poster dokumentasi desain menu sebelumnya untuk menu_key ini agar langsung tergantikan
        $oldPosterFile = null;
        $prevPosterUuid = $oldSlotCfg['poster_file_uuid'] ?? null;
        if (!empty($prevPosterUuid)) {
            $oldPosterFile = TenantFile::where('uuid', $prevPosterUuid)
                ->where('category', 'wo_dokumentasi')
                ->where('fileable_type', $workOrder->getMorphClass())
                ->where('fileable_id', $workOrder->id)
                ->first();
        }
        if (!$oldPosterFile && $targetMenuKey === 'menu_1') {
            $oldPosterFile = $workOrder->filesByCategory('wo_dokumentasi')
                ->get()
                ->first(fn (TenantFile $tf) => ($tf->metadata['source'] ?? null) === 'desain_menu' && (($tf->metadata['menu_key'] ?? 'menu_1') === 'menu_1'));
        }

        $existingDocsCount = $workOrder->filesByCategory('wo_dokumentasi')->count();
        if (!$oldPosterFile && $existingDocsCount >= 8) {
            return response()->json([
                'success' => false,
                'message' => 'Slot Dokumentasi Foto penuh (maksimal 8 foto per Work Order). Hapus 1 foto lama terlebih dahulu sebelum memasukkan Desain Menu baru.',
            ], 422);
        }

        try {
            $tz = config('app.timezone', 'Asia/Makassar') ?: 'Asia/Makassar';

            // 1. Simpan/update gambar hasil poster 3:4 ke wo_dokumentasi (Cloudflare R2 / penyimpanan aktif)
            $posterUpload = $request->file('poster_file');
            $posterExt = strtolower($posterUpload->getClientOriginalExtension() ?: 'jpg');
            $woDate = $workOrder->tanggal_distribusi
                ? Carbon::parse($workOrder->tanggal_distribusi)->format('Ymd')
                : date('Ymd');
            $posterSuffix = $targetMenuKey !== 'menu_1' ? "_{$targetMenuKey}" : '';
            $posterFilename = "Desain_Menu_MBG_{$woDate}_{$workOrder->nomor_wo}{$posterSuffix}.{$posterExt}";

            $newPosterRecord = $fileService->storeUploadedFile(
                $posterUpload,
                'wo_dokumentasi',
                [
                    'unit_sppg_id' => $workOrder->unit_sppg_id,
                    'uploaded_by' => $user->id,
                    'visibility' => 'private',
                    'fileable' => $workOrder,
                    'optimize_image' => false,
                    'skip_quota' => (bool) $oldPosterFile,
                    'date_partition' => true,
                    'custom_filename' => $posterFilename,
                    'metadata' => [
                        'source' => 'desain_menu',
                        'menu_key' => $targetMenuKey,
                        'title' => "Desain Menu MBG Harian ({$workOrder->nomor_wo}" . ($targetMenuKey !== 'menu_1' ? ' - ' . strtoupper(str_replace('_', ' ', $targetMenuKey)) : '') . ')',
                        'keterangan' => 'Desain gambar menu 4:5 portrait (1080x1350) yang dibuat pada Laporan Harian',
                    ],
                ]
            );

            if ($oldPosterFile && $oldPosterFile->uuid !== $newPosterRecord->uuid) {
                $fileService->deleteFile($oldPosterFile);
            }

            // 2. Simpan/update komponen foto bahan agar bisa diedit ulang kapan saja
            $pbPhotoUuid = $this->syncDesignAssetUpload(
                $request->file('pb_photo'),
                (bool) $request->boolean('clear_pb_photo'),
                $oldSlotCfg['pb_photo_uuid'] ?? null,
                'pb_photo',
                $workOrder,
                $user->id,
                $fileService
            );
            $pkPhotoUuid = $this->syncDesignAssetUpload(
                $request->file('pk_photo'),
                (bool) $request->boolean('clear_pk_photo'),
                $oldSlotCfg['pk_photo_uuid'] ?? null,
                'pk_photo',
                $workOrder,
                $user->id,
                $fileService
            );
            $extraLogoUuid = $this->syncDesignAssetUpload(
                $request->file('extra_logo'),
                (bool) $request->boolean('clear_extra_logo'),
                $oldSlotCfg['extra_logo_uuid'] ?? null,
                'extra_logo',
                $workOrder,
                $user->id,
                $fileService
            );

            // 3. Persist JSON konfigurasi harian di WorkOrder
            $allowedKeys = [
                'template_id',
                'poster_title',
                'nama_sppg',
                'nama_yayasan',
                'tanggal_label',
                'date_prefix',
                'menu_section_label',
                'menu_text',
                'pm_section_label',
                'total_penerima',
                'pm_unit_label',
                'pb_title',
                'pb_subtitle',
                'pk_title',
                'pk_subtitle',
                'left_tags',
                'right_sign_lines',
                'nutrition_labels',
            ];
            $cleanConfig = [];
            foreach ($allowedKeys as $key) {
                if (array_key_exists($key, $incomingConfig)) {
                    $cleanConfig[$key] = $incomingConfig[$key];
                }
            }
            $cleanConfig['menu_key'] = $targetMenuKey;
            $cleanConfig['poster_file_uuid'] = $newPosterRecord->uuid;
            $cleanConfig['pb_photo_uuid'] = $pbPhotoUuid;
            $cleanConfig['pk_photo_uuid'] = $pkPhotoUuid;
            $cleanConfig['extra_logo_uuid'] = $extraLogoUuid;
            $cleanConfig['updated_at'] = Carbon::now($tz)->format('d M Y, H:i') . ' WITA';

            $oldMenuMap[$targetMenuKey] = $cleanConfig;
            $topConfig = ($targetMenuKey === 'menu_1' || empty($oldConfig['poster_file_uuid']))
                ? $cleanConfig
                : array_diff_key($oldConfig, ['by_menu' => true]);
            $topConfig['by_menu'] = $oldMenuMap;

            $workOrder->desain_menu_config = $topConfig;
            $workOrder->save();

            $freshDocs = $workOrder->files()
                ->where('category', 'wo_dokumentasi')
                ->orderBy('id', 'asc')
                ->get()
                ->map(fn (TenantFile $file) => $this->formatSingleDokumentasiFile($file))
                ->values()
                ->all();

            return response()->json([
                'success' => true,
                'message' => $oldPosterFile
                    ? 'Desain menu berhasil diperbarui dan otomatis mengupdate foto di Dokumentasi Kegiatan.'
                    : 'Desain menu berhasil disimpan dan otomatis ditambahkan ke Dokumentasi Kegiatan.',
                'desain_menu_config' => $this->enrichDesainMenuConfig($workOrder),
                'dokumentasi_files' => $freshDocs,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    private function syncDesignAssetUpload(
        ?\Illuminate\Http\UploadedFile $uploadedFile,
        bool $shouldClear,
        ?string $existingUuid,
        string $role,
        WorkOrder $workOrder,
        int $userId,
        TenantFileService $fileService
    ): ?string {
        $oldFile = null;
        if (!empty($existingUuid)) {
            $oldFile = TenantFile::where('uuid', $existingUuid)
                ->where('unit_sppg_id', $workOrder->unit_sppg_id)
                ->first();
        }

        if ($uploadedFile) {
            $ext = strtolower($uploadedFile->getClientOriginalExtension() ?: 'jpg');
            $customName = "design_{$role}_{$workOrder->nomor_wo}_" . Str::lower(Str::random(5)) . ".{$ext}";
            $newRecord = $fileService->storeUploadedFile(
                $uploadedFile,
                'desain_menu_asset',
                [
                    'unit_sppg_id' => $workOrder->unit_sppg_id,
                    'uploaded_by' => $userId,
                    'visibility' => 'private',
                    'fileable' => $workOrder,
                    'optimize_image' => false,
                    'skip_quota' => (bool) $oldFile,
                    'date_partition' => true,
                    'custom_filename' => $customName,
                    'metadata' => [
                        'role' => $role,
                        'title' => match ($role) {
                            'pb_photo' => "Foto Menu PB - {$workOrder->nomor_wo}",
                            'pk_photo' => "Foto Menu PK - {$workOrder->nomor_wo}",
                            'extra_logo' => "Logo Tambahan Desain Menu - {$workOrder->nomor_wo}",
                            default => "Aset Desain Menu - {$workOrder->nomor_wo}",
                        },
                        'keterangan' => "Komponen Desain Menu MBG Harian ({$workOrder->nomor_wo})",
                    ],
                ]
            );
            if ($oldFile && $oldFile->uuid !== $newRecord->uuid) {
                $fileService->deleteFile($oldFile);
            }
            return $newRecord->uuid;
        }

        if ($shouldClear) {
            if ($oldFile) {
                $fileService->deleteFile($oldFile);
            }
            return null;
        }

        return $oldFile?->uuid;
    }

    private function enrichDesainMenuConfig(?WorkOrder $wo): ?array
    {
        if (!$wo || !is_array($wo->desain_menu_config) || empty($wo->desain_menu_config)) {
            return null;
        }

        $cfg = $wo->desain_menu_config;
        $uuids = [
            $cfg['poster_file_uuid'] ?? null,
            $cfg['pb_photo_uuid'] ?? null,
            $cfg['pk_photo_uuid'] ?? null,
            $cfg['extra_logo_uuid'] ?? null,
        ];
        if (!empty($cfg['by_menu']) && is_array($cfg['by_menu'])) {
            foreach ($cfg['by_menu'] as $mCfg) {
                if (!is_array($mCfg)) {
                    continue;
                }
                $uuids[] = $mCfg['poster_file_uuid'] ?? null;
                $uuids[] = $mCfg['pb_photo_uuid'] ?? null;
                $uuids[] = $mCfg['pk_photo_uuid'] ?? null;
                $uuids[] = $mCfg['extra_logo_uuid'] ?? null;
            }
        }
        $uuids = array_values(array_unique(array_filter($uuids)));

        $existingMap = !empty($uuids)
            ? TenantFile::whereIn('uuid', $uuids)->pluck('uuid')->flip()->all()
            : [];

        $hydrateSlot = static function (array $slot) use ($existingMap): array {
            foreach ([
                'poster_file_uuid' => 'poster_url',
                'pb_photo_uuid' => 'pb_photo_url',
                'pk_photo_uuid' => 'pk_photo_url',
                'extra_logo_uuid' => 'extra_logo_url',
            ] as $uuidKey => $urlKey) {
                $u = $slot[$uuidKey] ?? null;
                if ($u && isset($existingMap[$u])) {
                    $slot[$urlKey] = route('files.stream', $u, false);
                } else {
                    $slot[$uuidKey] = null;
                    $slot[$urlKey] = null;
                }
            }
            return $slot;
        };

        $cfg = $hydrateSlot($cfg);
        if (!empty($cfg['by_menu']) && is_array($cfg['by_menu'])) {
            foreach ($cfg['by_menu'] as $mk => $mCfg) {
                if (is_array($mCfg)) {
                    $cfg['by_menu'][$mk] = $hydrateSlot($mCfg);
                }
            }
        }

        return $cfg;
    }

    private function formatSingleDokumentasiFile(TenantFile $file): array
    {
        $meta = is_array($file->metadata) ? $file->metadata : [];
        return [
            'uuid' => $file->uuid,
            'original_name' => $file->original_name,
            'mime_type' => $file->mime_type,
            'size_bytes' => (int) $file->size_bytes,
            'size_formatted' => $file->size_formatted,
            'stream_url' => route('files.stream', $file->uuid, false),
            'source' => $meta['source'] ?? null,
            'title' => $meta['title'] ?? null,
        ];
    }

    private function formatDokumentasiFiles(WorkOrder $wo): array
    {
        return $wo->files
            ->map(fn (TenantFile $file) => $this->formatSingleDokumentasiFile($file))
            ->values()
            ->all();
    }

    /**
     * Format payload ringkas WorkOrder untuk halaman Laporan Mingguan & ekspor PDF
     * tanpa menyertakan kolom/relasi duplikat berukuran besar.
     */
    private function formatWorkOrderForWeekly(WorkOrder $wo): array
    {
        $this->resolveAkgNormalForWo($wo);
        $akgAlergi = $this->calculateAkgAlergiForWo($wo);

        $kelompoks = ($wo->kelompoks ?? collect())->map(function ($k) {
            $kel = $k->kelompok;
            $rawRincian = is_array($k->rincian) ? $k->rincian : [];
            $hasValidRincian = collect($rawRincian)->contains(fn ($r) => (float) ($r['total'] ?? 0) > 0);
            $effectiveRincian = $hasValidRincian
                ? $rawRincian
                : (($kel && $kel->rincian) ? $kel->rincian->map(fn ($r) => [
                    'sub_kategori' => $r->sub_kategori,
                    'total' => $r->total,
                    'jumlah_laki_laki' => (int) ($r->jumlah_laki_laki ?? 0),
                    'jumlah_perempuan' => (int) ($r->jumlah_perempuan ?? 0),
                ])->values()->all() : $rawRincian);

            $trimmedRincian = collect($effectiveRincian)->map(fn ($r) => [
                'is_menerima' => $r['is_menerima'] ?? true,
                'menu_key' => $r['menu_key'] ?? ($k->menu_key ?: 'menu_1'),
                'sub_kategori' => $r['sub_kategori'] ?? '',
                'total' => $r['total'] ?? null,
                'jumlah_laki_laki' => (int) ($r['jumlah_laki_laki'] ?? 0),
                'jumlah_perempuan' => (int) ($r['jumlah_perempuan'] ?? 0),
            ])->values()->all();

            return [
                'id' => $k->id,
                'kelompok_id' => $k->kelompok_id,
                'menu_key' => $k->menu_key ?: 'menu_1',
                'nama_kelompok' => $k->nama_kelompok ?: ($kel?->nama_kelompok),
                'kategori' => $k->kategori ?: ($kel?->kategori),
                'is_menerima' => (bool) ($k->is_menerima ?? true),
                'porsi_kecil' => (int) ($k->porsi_kecil ?? ($kel?->total_porsi_kecil ?? 0)),
                'porsi_besar' => (int) ($k->porsi_besar ?? ($kel?->total_porsi_besar ?? 0)),
                'total_penerima' => (int) ($k->total_penerima ?? 0),
                'rincian' => $trimmedRincian,
            ];
        })->values()->all();

        $items = ($wo->items ?? collect())->map(fn ($it) => [
            'id' => $it->id,
            'menu_key' => $it->menu_key ?: 'menu_1',
            'tipe_porsi' => $it->tipe_porsi,
            'jenis_alergi' => $it->jenis_alergi,
            'sub_menu_key' => $it->sub_menu_key,
            'nama_sub_menu' => $it->nama_sub_menu,
            'nutrisi_pk' => $it->nutrisi_pk,
            'nutrisi_pb' => $it->nutrisi_pb,
        ])->values()->all();

        return [
            'id' => $wo->id,
            'uuid' => $wo->uuid,
            'nomor_wo' => $wo->nomor_wo,
            'tanggal_distribusi' => is_string($wo->tanggal_distribusi)
                ? substr($wo->tanggal_distribusi, 0, 10)
                : ($wo->tanggal_distribusi ? $wo->tanggal_distribusi->format('Y-m-d') : null),
            'nama_menu' => $wo->nama_menu,
            'menus' => $wo->getNormalizedMenus(),
            'status' => $wo->status,
            'total_pm' => (int) ($wo->total_pm ?? 0),
            'total_pk' => (int) ($wo->total_pk ?? 0),
            'total_pb' => (int) ($wo->total_pb ?? 0),
            'total_alergi' => (int) ($wo->total_alergi ?? 0),
            'porsi_tambahan' => $wo->porsi_tambahan,
            'sub_menus' => $wo->sub_menus,
            'sub_menu_1' => $wo->sub_menu_1,
            'sub_menu_2' => $wo->sub_menu_2,
            'sub_menu_3' => $wo->sub_menu_3,
            'sub_menu_4' => $wo->sub_menu_4,
            'sub_menu_5' => $wo->sub_menu_5,
            'sub_menu_alergi' => $wo->sub_menu_alergi,
            'akg_pk' => $wo->akg_pk,
            'akg_pb' => $wo->akg_pb,
            'akg_alergi' => $akgAlergi,
            'items' => $items,
            'kelompoks' => $kelompoks,
            'dokumentasi_files' => $this->formatDokumentasiFiles($wo),
        ];
    }

    private function buildDokumentasiFilename(?WorkOrder $workOrder, string $fallbackName, string $ext): string
    {
        $woDate = $workOrder
            ? (is_string($workOrder->tanggal_distribusi)
                ? substr($workOrder->tanggal_distribusi, 0, 10)
                : ($workOrder->tanggal_distribusi ? $workOrder->tanggal_distribusi->format('Y-m-d') : date('Y-m-d')))
            : date('Y-m-d');
        $woNomor = $workOrder
            ? strtoupper(TenantPathResolver::sanitizeSegment((string) ($workOrder->nomor_wo ?: ('wo-' . $workOrder->id))))
            : 'WO';
        $origStem = pathinfo(
            TenantPathResolver::sanitizeFilename($fallbackName),
            PATHINFO_FILENAME
        );

        return "{$woDate}_{$woNomor}_{$origStem}_" . Str::lower(Str::random(8)) . ".{$ext}";
    }

    /**
     * Pastikan nilai AKG PK & PB normal selalu tersedia (termasuk untuk WO manual)
     */
    /**
     * Pastikan nilai AKG PK & PB normal selalu tersedia (termasuk untuk WO manual)
     */
    private function resolveAkgNormalForWo(WorkOrder $wo): void
    {
        $rawPk = $wo->getRawOriginal('akg_pk');
        $rawPb = $wo->getRawOriginal('akg_pb');

        // Jika kedua porsi sudah tersimpan di database (meski salah satunya atau keduanya 0), hormati data tersimpan
        if ($rawPk !== null && $rawPb !== null) {
            return;
        }

        $hasPk = !empty($wo->akg_pk) && is_array($wo->akg_pk) && (float)($wo->akg_pk['energi'] ?? 0) > 0;
        $hasPb = !empty($wo->akg_pb) && is_array($wo->akg_pb) && (float)($wo->akg_pb['energi'] ?? 0) > 0;

        if ($hasPk && $hasPb) {
            return;
        }

        // 1. Cek dan hitung dari items jika tersedia
        $items = $wo->items;
        if ($items && $items->isNotEmpty()) {
            $akgPk = ['energi' => 0, 'protein' => 0, 'lemak' => 0, 'karbohidrat' => 0, 'serat' => 0];
            $akgPb = ['energi' => 0, 'protein' => 0, 'lemak' => 0, 'karbohidrat' => 0, 'serat' => 0];

            foreach ($items as $it) {
                if ($it->tipe_porsi === 'normal') {
                    $npk = $it->nutrisi_pk ?: [];
                    $npb = $it->nutrisi_pb ?: [];
                    foreach (['energi', 'protein', 'lemak', 'karbohidrat', 'serat'] as $nut) {
                        $akgPk[$nut] += (float)($npk[$nut] ?? 0);
                        $akgPb[$nut] += (float)($npb[$nut] ?? 0);
                    }
                }
            }

            foreach (['energi', 'protein', 'lemak', 'karbohidrat', 'serat'] as $nut) {
                $akgPk[$nut] = round($akgPk[$nut], 1);
                $akgPb[$nut] = round($akgPb[$nut], 1);
            }

            if ($akgPk['energi'] > 0 || $akgPb['energi'] > 0) {
                if ($rawPk === null && $akgPk['energi'] > 0) $wo->akg_pk = $akgPk;
                if ($rawPb === null && $akgPb['energi'] > 0) $wo->akg_pb = $akgPb;
                return;
            }
        }

        // 2. Cek apakah ada Work Order lain dengan nama menu yang sama yang memiliki data AKG
        if (!empty($wo->nama_menu)) {
            $cleanName = trim(strtolower($wo->nama_menu));
            $matchedWo = WorkOrder::where('unit_sppg_id', $wo->unit_sppg_id)
                ->where('id', '!=', $wo->id)
                ->whereNotNull('akg_pk')
                ->where(function ($q) use ($cleanName) {
                    $q->whereRaw('LOWER(nama_menu) = ?', [$cleanName])
                      ->orWhereRaw('LOWER(nama_menu) LIKE ?', ['%' . $cleanName . '%']);
                })
                ->latest()
                ->get()
                ->first(function ($other) {
                    return !empty($other->akg_pk) && (float)($other->akg_pk['energi'] ?? 0) > 0;
                });

            if ($matchedWo) {
                if ($rawPk === null && !empty($matchedWo->akg_pk) && (float)($matchedWo->akg_pk['energi'] ?? 0) > 0) {
                    $wo->akg_pk = $matchedWo->akg_pk;
                }
                if ($rawPb === null && !empty($matchedWo->akg_pb) && (float)($matchedWo->akg_pb['energi'] ?? 0) > 0) {
                    $wo->akg_pb = $matchedWo->akg_pb;
                }
                return;
            }
        }

        // 3. Cek dari sub_menus (mencocokkan komponen sub menu dengan resep/items historis)
        $subMenus = is_array($wo->sub_menus) ? $wo->sub_menus : array_filter([
            $wo->sub_menu_1, $wo->sub_menu_2, $wo->sub_menu_3, $wo->sub_menu_4, $wo->sub_menu_5
        ]);

        if (!empty($subMenus)) {
            $akgPk = ['energi' => 0, 'protein' => 0, 'lemak' => 0, 'karbohidrat' => 0, 'serat' => 0];
            $akgPb = ['energi' => 0, 'protein' => 0, 'lemak' => 0, 'karbohidrat' => 0, 'serat' => 0];
            $foundAny = false;

            foreach ($subMenus as $smName) {
                $smClean = trim(strtolower($smName));
                if (!$smClean) continue;

                $matchItem = WorkOrderItem::whereHas('workOrder', fn ($q) => $q->where('unit_sppg_id', $wo->unit_sppg_id))
                    ->whereRaw('LOWER(nama_sub_menu) LIKE ?', ['%' . $smClean . '%'])
                    ->whereNotNull('nutrisi_pb')
                    ->latest()
                    ->first();

                if ($matchItem) {
                    $foundAny = true;
                    $npk = $matchItem->nutrisi_pk ?: [];
                    $npb = $matchItem->nutrisi_pb ?: [];
                    foreach (['energi', 'protein', 'lemak', 'karbohidrat', 'serat'] as $nut) {
                        $akgPk[$nut] += (float)($npk[$nut] ?? 0);
                        $akgPb[$nut] += (float)($npb[$nut] ?? 0);
                    }
                }
            }

            if ($foundAny && ($akgPk['energi'] > 0 || $akgPb['energi'] > 0)) {
                foreach (['energi', 'protein', 'lemak', 'karbohidrat', 'serat'] as $nut) {
                    $akgPk[$nut] = round($akgPk[$nut], 1);
                    $akgPb[$nut] = round($akgPb[$nut], 1);
                }
                if ($rawPk === null && $akgPk['energi'] > 0) $wo->akg_pk = $akgPk;
                if ($rawPb === null && $akgPb['energi'] > 0) $wo->akg_pb = $akgPb;
                return;
            }
        }

        // 4. Default Standar AKG MBG Kemenkes HANYA jika data di DB sama sekali belum pernah diisi (keduanya null)
        if ($rawPk === null && $rawPb === null) {
            $hasPkRecipients = (int)($wo->total_porsi_kecil ?? 0) > 0;
            $hasPbRecipients = (int)($wo->total_porsi_besar ?? 0) > 0;

            if (!$hasPkRecipients && !$hasPbRecipients && $wo->relationLoaded('kelompoks')) {
                foreach ($wo->kelompoks as $k) {
                    if ((int)($k->total_porsi_kecil ?? $k->porsi_kecil ?? 0) > 0) $hasPkRecipients = true;
                    if ((int)($k->total_porsi_besar ?? $k->porsi_besar ?? 0) > 0) $hasPbRecipients = true;
                }
            }

            if (!$hasPkRecipients && !$hasPbRecipients) {
                $hasPkRecipients = true;
                $hasPbRecipients = true;
            }

            if ($hasPkRecipients) {
                $wo->akg_pk = [
                    'energi' => 385.0,
                    'protein' => 12.5,
                    'lemak' => 12.0,
                    'karbohidrat' => 54.0,
                    'serat' => 3.5,
                ];
            } else {
                $wo->akg_pk = ['energi' => 0, 'protein' => 0, 'lemak' => 0, 'karbohidrat' => 0, 'serat' => 0];
            }

            if ($hasPbRecipients) {
                $wo->akg_pb = [
                    'energi' => 670.0,
                    'protein' => 24.5,
                    'lemak' => 21.0,
                    'karbohidrat' => 92.0,
                    'serat' => 6.5,
                ];
            } else {
                $wo->akg_pb = ['energi' => 0, 'protein' => 0, 'lemak' => 0, 'karbohidrat' => 0, 'serat' => 0];
            }
        }
    }

    /**
     * Hitung nilai AKG spesifik per jenis alergi berdasarkan data di Work Order
     */
    private function calculateAkgAlergiForWo(WorkOrder $wo): array
    {
        $items = $wo->items;
        $rawAlergi = $wo->sub_menu_alergi ?: [];

        $configuredAllergies = [];
        if (is_array($rawAlergi)) {
            foreach ($rawAlergi as $subKey => $arr) {
                if (is_array($arr)) {
                    foreach ($arr as $rep) {
                        if (!is_array($rep)) continue;
                        $rawJ = $rep['jenis_alergi'] ?? '';
                        $j = trim(is_array($rawJ) ? ($rawJ['value'] ?? $rawJ['label'] ?? implode(',', $rawJ)) : (string)$rawJ);
                        if ($j && !in_array($j, $configuredAllergies)) {
                            $configuredAllergies[] = $j;
                        }
                    }
                }
            }
        }

        if ($items && $items->isNotEmpty()) {
            foreach ($items as $it) {
                if ($it->tipe_porsi === 'alergi' && !empty($it->jenis_alergi)) {
                    $j = trim($it->jenis_alergi);
                    if ($j && !in_array($j, $configuredAllergies)) {
                        $configuredAllergies[] = $j;
                    }
                }
            }
        }

        if (!empty($wo->akg_alergi) && is_array($wo->akg_alergi)) {
            foreach (array_keys($wo->akg_alergi) as $akgKey) {
                $trimmedKey = trim((string)$akgKey);
                if ($trimmedKey && !in_array($trimmedKey, $configuredAllergies)) {
                    $configuredAllergies[] = $trimmedKey;
                }
            }
        }

        // 1. Jika Work Order memiliki akg_alergi riil yang tersimpan, prioritaskan itu HANYA untuk jenis alergi yang memang dikonfigurasi/dipilih
        $result = [];
        if (!empty($wo->akg_alergi) && is_array($wo->akg_alergi)) {
            $filteredAkg = [];
            foreach ($configuredAllergies as $cJenis) {
                foreach ($wo->akg_alergi as $j => $data) {
                    if (strcasecmp(trim($j), $cJenis) === 0 && is_array($data)) {
                        $pkEnergi = (float)($data['akg_pk']['energi'] ?? $data['pk']['energi'] ?? 0);
                        $pbEnergi = (float)($data['akg_pb']['energi'] ?? $data['pb']['energi'] ?? 0);
                        $pkProtein = (float)($data['akg_pk']['protein'] ?? $data['pk']['protein'] ?? 0);
                        $pbProtein = (float)($data['akg_pb']['protein'] ?? $data['pb']['protein'] ?? 0);

                        if ($pkEnergi > 0 || $pbEnergi > 0 || $pkProtein > 0 || $pbProtein > 0) {
                            $stdData = $data;
                            if (isset($data['pk']) && !isset($data['akg_pk'])) {
                                $stdData['akg_pk'] = $data['pk'];
                            }
                            if (isset($data['pb']) && !isset($data['akg_pb'])) {
                                $stdData['akg_pb'] = $data['pb'];
                            }
                            if (isset($data['akg_pk']) && !isset($data['pk'])) {
                                $stdData['pk'] = $data['akg_pk'];
                            }
                            if (isset($data['akg_pb']) && !isset($data['pb'])) {
                                $stdData['pb'] = $data['akg_pb'];
                            }
                            $filteredAkg[$cJenis] = $stdData;
                            break;
                        }
                    }
                }
            }
            if (!empty($filteredAkg)) {
                $allCovered = true;
                foreach ($configuredAllergies as $cJenis) {
                    if (!isset($filteredAkg[$cJenis])) {
                        $allCovered = false;
                        break;
                    }
                }
                if ($allCovered) {
                    return $filteredAkg;
                }
                $result = $filteredAkg;
            }
        }

        // Jika ada items dengan formulasi alergi, hitung secara presisi
        if ($items && $items->isNotEmpty()) {
            foreach ($configuredAllergies as $jenis) {
                $replacedSubMenuKeys = [];
                if (is_array($rawAlergi)) {
                    foreach ($rawAlergi as $subKey => $arr) {
                        if (is_array($arr)) {
                            foreach ($arr as $rep) {
                                if (!is_array($rep)) continue;
                                $rawJ2 = $rep['jenis_alergi'] ?? '';
                                $jStr = trim(is_array($rawJ2) ? ($rawJ2['value'] ?? $rawJ2['label'] ?? implode(',', $rawJ2)) : (string)$rawJ2);
                                if (strcasecmp($jStr, $jenis) === 0) {
                                    $replacedSubMenuKeys[] = $subKey;
                                }
                            }
                        }
                    }
                }

                $akgPB = ['energi' => 0, 'protein' => 0, 'lemak' => 0, 'karbohidrat' => 0, 'serat' => 0];
                $akgPK = ['energi' => 0, 'protein' => 0, 'lemak' => 0, 'karbohidrat' => 0, 'serat' => 0];

                foreach ($items as $it) {
                    if ($it->tipe_porsi === 'normal') {
                        if (in_array($it->sub_menu_key, $replacedSubMenuKeys)) {
                            continue;
                        }
                        if (!empty($it->alergen) && $this->matchesAllergenExact($it->alergen, $jenis)) {
                            continue;
                        }

                        $npb = $it->nutrisi_pb ?: [];
                        $npk = $it->nutrisi_pk ?: [];
                        foreach (['energi', 'protein', 'lemak', 'karbohidrat', 'serat'] as $nut) {
                            $akgPB[$nut] += (float)($npb[$nut] ?? 0);
                            $akgPK[$nut] += (float)($npk[$nut] ?? 0);
                        }
                    }
                }

                foreach ($items as $it) {
                    if ($it->tipe_porsi === 'alergi' && strcasecmp(trim($it->jenis_alergi ?? ''), $jenis) === 0) {
                        $npb = $it->nutrisi_pb ?: [];
                        $npk = $it->nutrisi_pk ?: [];
                        foreach (['energi', 'protein', 'lemak', 'karbohidrat', 'serat'] as $nut) {
                            $akgPB[$nut] += (float)($npb[$nut] ?? 0);
                            $akgPK[$nut] += (float)($npk[$nut] ?? 0);
                        }
                    }
                }

                foreach (['energi', 'protein', 'lemak', 'karbohidrat', 'serat'] as $nut) {
                    $akgPB[$nut] = round($akgPB[$nut], 1);
                    $akgPK[$nut] = round($akgPK[$nut], 1);
                }

                if ($akgPB['energi'] > 0 || $akgPK['energi'] > 0) {
                    $result[$jenis] = [
                        'akg_pb' => $akgPB,
                        'akg_pk' => $akgPK,
                    ];
                }
            }
        }

        // Untuk alergi yang belum memiliki angka AKG (misal WO manual tanpa items formulasi),
        // ambil referensi dari WO lain atau gunakan baseline AKG normal WO
        foreach ($configuredAllergies as $jenis) {
            if (isset($result[$jenis])) {
                continue;
            }

            // Cek apakah ada WO lain pada unit yang sama yang pernah mencatat AKG untuk jenis alergi ini
            $otherAkg = WorkOrder::where('unit_sppg_id', $wo->unit_sppg_id)
                ->whereNotNull('akg_alergi')
                ->where('id', '!=', $wo->id)
                ->latest()
                ->get()
                ->first(function ($other) use ($jenis) {
                    $item = $other->akg_alergi[$jenis] ?? null;
                    return is_array($item) && (!empty($item['akg_pb']) || !empty($item['akg_pk']) || !empty($item['pb']) || !empty($item['pk']));
                });

            if ($otherAkg && !empty($otherAkg->akg_alergi[$jenis])) {
                $result[$jenis] = $otherAkg->akg_alergi[$jenis];
            } else {
                $pkEnergy = (float)($wo->akg_pk['energi'] ?? 0);
                $pbEnergy = (float)($wo->akg_pb['energi'] ?? 0);

                $basePk = ($pkEnergy > 0 && is_array($wo->akg_pk))
                    ? $wo->akg_pk
                    : ['energi' => 0, 'protein' => 0, 'lemak' => 0, 'karbohidrat' => 0, 'serat' => 0];

                $basePb = ($pbEnergy > 0 && is_array($wo->akg_pb))
                    ? $wo->akg_pb
                    : ['energi' => 0, 'protein' => 0, 'lemak' => 0, 'karbohidrat' => 0, 'serat' => 0];

                if ($pkEnergy > 0 || $pbEnergy > 0) {
                    $result[$jenis] = [
                        'akg_pk' => $basePk,
                        'akg_pb' => $basePb,
                    ];
                }
            }
        }

        return $result;
    }

    private function matchesAllergenExact(string $text, string $jenis): bool
    {
        $textLower = strtolower(trim($text));
        $jenisLower = strtolower(trim($jenis));
        if ($jenisLower === 'telur' || $jenisLower === 'telur ayam') {
            if (str_contains($textLower, 'puyuh')) {
                return false;
            }
            return (bool)preg_match('/\b(telur|egg|dadar|ceplok|omelet)\b/i', $textLower);
        }
        if ($jenisLower === 'telur puyuh') {
            return str_contains($textLower, 'puyuh');
        }
        if ($jenisLower === 'daging ayam' || $jenisLower === 'ayam') {
            if (str_contains($textLower, 'hati') || str_contains($textLower, 'ati')) {
                return false;
            }
            return (bool)preg_match('/\b(ayam|chicken)\b/i', $textLower);
        }
        if ($jenisLower === 'ikan' || $jenisLower === 'seafood') {
            return (bool)preg_match('/\b(ikan|fish|tongkol|lele|nila|patin|tenggiri|salmon|tuna|udang|cumi)\b/i', $textLower);
        }
        if ($jenisLower === 'udang') {
            return (bool)preg_match('/\b(udang|shrimp|prawn)\b/i', $textLower);
        }
        if ($jenisLower === 'kacang' || $jenisLower === 'kacang tanah') {
            return (bool)preg_match('/\b(kacang|peanut)\b/i', $textLower);
        }
        return str_contains($textLower, $jenisLower);
    }
}
