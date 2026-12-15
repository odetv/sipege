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
     * Tampilkan Halaman Laporan Harian Lintas Sektor.
     */
    public function harianLintasSektor(Request $request): Response
    {
        $user = $request->user();
        $unitSppg = $user->getCachedUnitSppg();
        $unitId = $unitSppg?->id;

        // Kop Dokumen aktif
        $kopConfig = SettingKopDokumen::getActiveConfig($unitId);

        // Kepala SPPG (dari user pemilik unit atau user aktif)
        $kepalaSppg = $unitSppg?->user?->nama_lengkap ?? $user->nama_lengkap ?? $user->nama;

        // Seluruh WO untuk kalender dan dropdown (disertai jumlah foto dokumentasi)
        $woQuery = WorkOrder::query();
        if ($unitId) {
            $woQuery->where('unit_sppg_id', $unitId);
        }
        $allWorkOrders = $woQuery
            ->withCount(['files as dokumentasi_count' => fn ($q) => $q->where('category', 'wo_dokumentasi')])
            ->orderBy('tanggal_distribusi', 'desc')
            ->get(['id', 'uuid', 'nomor_wo', 'tanggal_distribusi', 'nama_menu', 'status', 'total_pm', 'total_pk', 'total_pb']);

        // Tentukan tanggal yang dipilih (default: hari ini di timezone SPPG, atau parameter query ?tanggal=...)
        $tz = config('app.timezone', 'Asia/Makassar') ?: 'Asia/Makassar';
        $todayStr = Carbon::now($tz)->format('Y-m-d');
        $selectedDate = $request->query('tanggal') ?: $todayStr;
        $pejabatSppg = $unitId ? MasterHistoryService::pejabatAsOf($unitId, $selectedDate) : null;
        if (!empty($pejabatSppg['kepala_sppg'])) {
            $kepalaSppg = $pejabatSppg['kepala_sppg'];
        }

        // Ambil data detail Work Order untuk tanggal yang dipilih
        $workOrder = null;
        if ($selectedDate) {
            $woDateQuery = WorkOrder::query();
            if ($unitId) {
                $woDateQuery->where('unit_sppg_id', $unitId);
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
                $workOrder->setAttribute('dokumentasi_files', $this->formatDokumentasiFiles($workOrder));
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

        return Inertia::render('Laporan/HarianLintasSektor', [
            'unitSppg' => $unitSppg,
            'kopConfig' => $kopConfig,
            'kepalaSppg' => $kepalaSppg,
            'pejabatSppg' => $pejabatSppg,
            'selectedDate' => $selectedDate,
            'todayDate' => $todayStr,
            'workOrder' => $workOrder,
            'calendarWorkOrders' => $calendarWorkOrders,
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

        $kopConfig = SettingKopDokumen::getActiveConfig($unitId);
        $kepalaSppg = $unitSppg?->user?->nama_lengkap ?? $user->nama_lengkap ?? $user->nama;

        $tz = config('app.timezone', 'Asia/Makassar') ?: 'Asia/Makassar';
        $todayStr = Carbon::now($tz)->format('Y-m-d');

        // Daftar ringkas seluruh WO untuk deteksi rentang & kalender
        $woQuery = WorkOrder::query();
        if ($unitId) {
            $woQuery->where('unit_sppg_id', $unitId);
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

        // Ambil seluruh WO lengkap di rentang terpilih (urut kronologis ascending)
        $rangeQuery = WorkOrder::query();
        if ($unitId) {
            $rangeQuery->where('unit_sppg_id', $unitId);
        }
        $workOrdersInRange = $rangeQuery
            ->whereDate('tanggal_distribusi', '>=', $startDate)
            ->whereDate('tanggal_distribusi', '<=', $endDate)
            ->with([
                'items',
                'kelompoks.kelompok.rincian',
                'files' => fn ($q) => $q->where('category', 'wo_dokumentasi')->orderBy('id', 'asc'),
            ])
            ->orderBy('tanggal_distribusi', 'asc')
            ->orderBy('id', 'asc')
            ->get();

        // Hitung nomor Hari Ke- awal berdasarkan jumlah WO sebelum startDate (+1)
        $priorQuery = WorkOrder::query();
        if ($unitId) {
            $priorQuery->where('unit_sppg_id', $unitId);
        }
        $priorWoCount = $priorQuery->whereDate('tanggal_distribusi', '<', $startDate)
            ->distinct('tanggal_distribusi')
            ->count('tanggal_distribusi');
        $baseHariKe = (int) $priorWoCount + 1;

        $workOrdersFormatted = $workOrdersInRange->map(function (WorkOrder $wo) {
            $this->resolveAkgNormalForWo($wo);
            $wo->akg_alergi = $this->calculateAkgAlergiForWo($wo);

            $data = $wo->toArray();
            $data['tanggal_distribusi'] = is_string($wo->tanggal_distribusi)
                ? substr($wo->tanggal_distribusi, 0, 10)
                : ($wo->tanggal_distribusi ? $wo->tanggal_distribusi->format('Y-m-d') : null);
            $data['dokumentasi_files'] = $this->formatDokumentasiFiles($wo);

            return $data;
        })->values();

        $kelompokList = $unitId
            ? MasterHistoryService::kpmInRange($unitId, $startDate, $endDate)->filter(fn ($k) => (bool) $k->is_aktif)->values()
            : collect();
        $pejabatSppg = $unitId ? MasterHistoryService::pejabatAsOf($unitId, $endDate) : null;
        if (!empty($pejabatSppg['kepala_sppg'])) {
            $kepalaSppg = $pejabatSppg['kepala_sppg'];
        }

        return Inertia::render('Laporan/Mingguan', [
            'unitSppg' => $unitSppg,
            'kopConfig' => $kopConfig,
            'kepalaSppg' => $kepalaSppg,
            'pejabatSppg' => $pejabatSppg,
            'startDate' => $startDate,
            'endDate' => $endDate,
            'todayDate' => $todayStr,
            'baseHariKe' => $baseHariKe,
            'workOrders' => $workOrdersFormatted,
            'calendarWorkOrders' => $calendarWorkOrders,
            'kelompokList' => $kelompokList,
        ]);
    }

    /**
     * Unggah foto dokumentasi kegiatan untuk Work Order tertentu.
     */
    public function uploadDokumentasi(Request $request, WorkOrder $workOrder, TenantFileService $fileService): JsonResponse
    {
        $user = $request->user();
        $unitSppg = $user->getCachedUnitSppg();

        if ($unitSppg && (int) $workOrder->unit_sppg_id !== (int) $unitSppg->id && !$user->isSuperAdmin()) {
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

        if ($unitSppg && (int) $oldFile->unit_sppg_id !== (int) $unitSppg->id && !$user->isSuperAdmin()) {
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

        if ($unitSppg && (int) $file->unit_sppg_id !== (int) $unitSppg->id && !$user->isSuperAdmin()) {
            abort(403, 'Anda tidak memiliki akses untuk menghapus berkas ini.');
        }

        $fileService->deleteFile($file);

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

        if ($unitSppg && (int) $workOrder->unit_sppg_id !== (int) $unitSppg->id && !$user->isSuperAdmin()) {
            abort(403, 'Anda tidak memiliki akses untuk menghapus berkas Work Order ini.');
        }

        $files = $workOrder->filesByCategory('wo_dokumentasi')->get();
        $deletedCount = 0;

        foreach ($files as $file) {
            $fileService->deleteFile($file);
            $deletedCount++;
        }

        return response()->json([
            'success' => true,
            'deleted_count' => $deletedCount,
        ]);
    }

    private function formatSingleDokumentasiFile(TenantFile $file): array
    {
        return [
            'uuid' => $file->uuid,
            'original_name' => $file->original_name,
            'mime_type' => $file->mime_type,
            'size_bytes' => (int) $file->size_bytes,
            'size_formatted' => $file->size_formatted,
            'stream_url' => route('files.stream', $file->uuid),
        ];
    }

    private function formatDokumentasiFiles(WorkOrder $wo): array
    {
        return $wo->files
            ->map(fn (TenantFile $file) => $this->formatSingleDokumentasiFile($file))
            ->values()
            ->all();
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
            $matchedWo = WorkOrder::where('id', '!=', $wo->id)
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

                $matchItem = WorkOrderItem::whereRaw('LOWER(nama_sub_menu) LIKE ?', ['%' . $smClean . '%'])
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

            // Cek apakah ada WO lain yang pernah mencatat AKG untuk jenis alergi ini
            $otherAkg = WorkOrder::whereNotNull('akg_alergi')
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
