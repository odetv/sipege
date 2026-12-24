<?php

namespace App\Http\Controllers;

use App\Models\Penerimaan;
use App\Models\Periode;
use App\Models\Petugas;
use App\Models\Supplier;
use App\Models\TenantFile;
use App\Models\UnitSppg;
use App\Models\WorkOrder;
use App\Services\MasterHistoryService;
use App\Services\TenantFileService;
use App\Services\TenantPathResolver;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PenerimaanController extends Controller
{
    public const MAX_PHOTOS = 10;
    public const MIN_PHOTOS = 1;

    /**
     * Halaman utama Penerimaan Bahan Baku & Barang Operasional.
     */
    public function index(Request $request): Response
    {
        $user = $request->user();
        $unitSppg = $user?->getCachedUnitSppg();
        $unitSppg?->loadMissing('settingKopDokumen');
        if ($unitSppg && empty($unitSppg->token_penerimaan)) {
            $unitSppg->token_penerimaan = Str::random(40);
            $unitSppg->save();
        }
        $unitId = $unitSppg?->id;
        if (!$unitId && !$user?->isSuperAdmin()) {
            abort(403, 'Unit SPPG aktif Anda tidak ditemukan.');
        }

        $periodeList = Periode::getUntukDropdown($unitId)
            ->sortByDesc('nomor_periode')
            ->values();

        $isAllTime = filter_var($request->query('is_all_time') ?? $request->query('isAllTime'), FILTER_VALIDATE_BOOLEAN);
        $todayStr = Carbon::now('Asia/Makassar')->format('Y-m-d');

        $requestedPeriodeId = $request->query('periode_id');
        $hasExplicitStart = $request->filled('tanggal_mulai') || $request->filled('start_date');
        $mode = $request->query('mode');
        if (!$mode) {
            if ($requestedPeriodeId && $requestedPeriodeId !== 'all') {
                $mode = 'periode';
            } elseif ($hasExplicitStart) {
                $mode = 'rentang';
            } else {
                $mode = 'hari_ini';
            }
        }

        $activePeriode = null;
        if ($requestedPeriodeId && $requestedPeriodeId !== 'all') {
            $activePeriode = $periodeList->firstWhere('id', (int) $requestedPeriodeId);
        }
        if (!$activePeriode && $mode === 'periode') {
            $activePeriode = $periodeList->first();
        }

        $startDate = $request->query('tanggal_mulai') ?: $request->query('start_date');
        $endDate = $request->query('tanggal_selesai') ?: $request->query('end_date');

        if ($isAllTime) {
            $startDate = null;
            $endDate = null;
        } elseif ($mode === 'hari_ini') {
            $startDate = $todayStr;
            $endDate = $todayStr;
            $activePeriode = null;
        } elseif ($mode === 'rentang') {
            $startDate = $startDate ?: ($activePeriode ? Carbon::parse($activePeriode->tanggal_mulai)->format('Y-m-d') : $todayStr);
            $endDate = $endDate ?: ($activePeriode ? Carbon::parse($activePeriode->tanggal_selesai)->format('Y-m-d') : $todayStr);
        } elseif ($activePeriode) {
            $mode = 'periode';
            $startDate = Carbon::parse($activePeriode->tanggal_mulai)->format('Y-m-d');
            $endDate = Carbon::parse($activePeriode->tanggal_selesai)->format('Y-m-d');
        } else {
            $mode = 'hari_ini';
            $startDate = $todayStr;
            $endDate = $todayStr;
        }

        $query = Penerimaan::with([
            'workOrder:id,uuid,nomor_wo,tanggal_distribusi,nama_menu,status',
            'supplier:id,nama_usaha,jenis_supplier',
            'penerimaPetugas:id,nama,jabatan',
            'files' => fn ($q) => $q->where('category', 'penerimaan_foto')->orderBy('id'),
        ])->when(!$user?->isSuperAdmin() || $unitId, fn ($q) => $q->where('unit_sppg_id', $unitId ?: -1));

        if (!$isAllTime && $startDate && $endDate) {
            $query->whereBetween('tanggal_terima', [$startDate, $endDate]);
        }

        $search = trim((string) ($request->query('cari') ?: $request->query('search') ?: ''));
        $kategori = $request->query('kategori', 'all');
        $kondisi = $request->query('kondisi', 'all');
        $woFilter = $request->query('work_order_id', 'all');

        $memo = null;
        $resolve = function () use (&$memo, $query, $search, $kategori, $kondisi, $woFilter, $unitId, $user): array {
            if ($memo !== null) {
                return $memo;
            }

            if ($search !== '') {
                $like = '%' . \App\Support\SqlHelper::escapeLike($search) . '%';
                $query->where(function ($q) use ($like) {
                    $q->where('nama_barang', 'ilike', $like)
                        ->orWhere('supplier_nama', 'ilike', $like)
                        ->orWhere('penerima_nama', 'ilike', $like)
                        ->orWhere('keterangan', 'ilike', $like)
                        ->orWhereHas('workOrder', fn ($wq) => $wq
                            ->where('nomor_wo', 'ilike', $like)
                            ->orWhere('nama_menu', 'ilike', $like));
                });
            }

            if ($kategori && $kategori !== 'all') {
                $query->where('kategori', $kategori);
            }

            if ($kondisi && $kondisi !== 'all') {
                $query->where('kondisi', $kondisi);
            }

            if ($woFilter === 'linked') {
                $query->whereNotNull('work_order_id');
            } elseif ($woFilter === 'unlinked') {
                $query->whereNull('work_order_id');
            } elseif (is_numeric($woFilter) && (int) $woFilter > 0) {
                $query->where('work_order_id', (int) $woFilter);
            }

            $items = $query
                ->orderByDesc('tanggal_terima')
                ->orderByDesc('waktu_terima')
                ->orderByDesc('id')
                ->get()
                ->map(fn (Penerimaan $item) => $this->formatPenerimaan($item))
                ->values();

            $summary = [
                'total_catatan' => $items->count(),
                'total_bahan_baku' => $items->where('kategori', Penerimaan::KATEGORI_BAHAN_BAKU)->count(),
                'total_operasional' => $items->where('kategori', Penerimaan::KATEGORI_OPERASIONAL)->count(),
                'total_terkait_wo' => $items->whereNotNull('work_order_id')->count(),
                'total_foto' => $items->sum(fn ($i) => count($i['dokumentasi_files'] ?? [])),
            ];

            $suppliersList = Supplier::query()
                ->when(!$user?->isSuperAdmin() || $unitId, fn ($q) => $q->where('unit_sppg_id', $unitId ?: -1))
                ->where(fn ($q) => $q->whereNull('is_aktif')->orWhere('is_aktif', true))
                ->orderBy('nama_usaha')
                ->get(['id', 'nama_usaha', 'jenis_supplier']);

            $petugasList = Petugas::query()
                ->when(!$user?->isSuperAdmin() || $unitId, fn ($q) => $q->where('unit_sppg_id', $unitId ?: -1))
                ->where(function ($q) {
                    $q->whereNull('status')->orWhere('status', '!=', 'Nonaktif');
                })
                ->orderBy('urutan')
                ->orderBy('nama')
                ->get(['id', 'nama', 'jabatan'])
                ->map(fn ($p) => [
                    'id' => $p->id,
                    'nama' => $p->nama,
                    'jabatan' => Petugas::JABATAN_LIST[$p->jabatan] ?? $p->jabatan,
                ]);

            $workOrdersList = WorkOrder::query()
                ->when(!$user?->isSuperAdmin() || $unitId, fn ($q) => $q->where('unit_sppg_id', $unitId ?: -1))
                ->orderByDesc('tanggal_distribusi')
                ->limit(90)
                ->get(['id', 'uuid', 'nomor_wo', 'tanggal_distribusi', 'nama_menu', 'status'])
                ->map(fn ($wo) => [
                    'id' => $wo->id,
                    'uuid' => $wo->uuid,
                    'nomor_wo' => $wo->nomor_wo,
                    'tanggal_distribusi' => $wo->tanggal_distribusi?->format('Y-m-d'),
                    'nama_menu' => $wo->nama_menu,
                    'status' => $wo->status,
                ]);

            return $memo = [
                'summary' => $summary,
                'penerimaanList' => $items,
                'suppliersList' => $suppliersList,
                'petugasList' => $petugasList,
                'workOrdersList' => $workOrdersList,
            ];
        };

        $formPublicUrl = $unitSppg?->token_penerimaan
            ? route('penerimaan.public-form', ['token' => $unitSppg->token_penerimaan])
            : null;

        $recordedDates = Penerimaan::query()
            ->when(!$user?->isSuperAdmin() || $unitId, fn ($q) => $q->where('unit_sppg_id', $unitId ?: -1))
            ->selectRaw('DATE(tanggal_terima) as tgl')
            ->distinct()
            ->orderBy('tgl')
            ->pluck('tgl')
            ->filter()
            ->map(fn ($d) => Carbon::parse($d)->format('Y-m-d'))
            ->values();

        return Inertia::render('Penerimaan/Index', [
            'unitSppg' => $unitSppg,
            'tokenPenerimaan' => $unitSppg?->token_penerimaan,
            'formPublicUrl' => $formPublicUrl,
            'periodeList' => $periodeList,
            'activePeriode' => $activePeriode,
            'todayDate' => $todayStr,
            'recordedDates' => $recordedDates,
            'filters' => [
                'tanggal_mulai' => $startDate ?? '',
                'tanggal_selesai' => $endDate ?? '',
                'mode' => $mode,
                'periode_id' => $activePeriode?->id,
                'is_all_time' => $isAllTime,
                'isAllTime' => $isAllTime,
                'cari' => $search,
                'kategori' => $kategori,
                'kondisi' => $kondisi,
                'work_order_id' => $woFilter,
                'start_date' => $startDate ?? '',
                'end_date' => $endDate ?? '',
            ],
            'summary' => Inertia::defer(fn () => $resolve()['summary']),
            'penerimaanList' => Inertia::defer(fn () => $resolve()['penerimaanList']),
            'suppliersList' => Inertia::defer(fn () => $resolve()['suppliersList']),
            'petugasList' => Inertia::defer(fn () => $resolve()['petugasList']),
            'workOrdersList' => Inertia::defer(fn () => $resolve()['workOrdersList']),
        ]);
    }

    /**
     * Ambil seluruh catatan penerimaan pada 1 tanggal tunggal (untuk ekspor PDF per hari).
     */
    public function byDate(Request $request): JsonResponse
    {
        $request->validate([
            'tanggal' => ['required', 'date'],
        ], [
            'tanggal.required' => 'Tanggal ekspor wajib dipilih.',
            'tanggal.date' => 'Format tanggal tidak valid.',
        ]);

        $user = $request->user();
        $unitSppg = $user?->getCachedUnitSppg();
        $unitId = $unitSppg?->id;

        if (!$unitId && !$user?->isSuperAdmin()) {
            abort(403, 'Unit SPPG belum terhubung dengan akun Anda.');
        }

        $targetDate = Carbon::parse($request->query('tanggal'))->format('Y-m-d');

        $items = Penerimaan::with([
            'workOrder:id,uuid,nomor_wo,tanggal_distribusi,nama_menu,status',
            'supplier:id,nama_usaha,jenis_supplier',
            'penerimaPetugas:id,nama,jabatan',
            'files' => fn ($q) => $q->where('category', 'penerimaan_foto')->orderBy('id'),
        ])
            ->when($unitId && !$user?->isSuperAdmin(), fn ($q) => $q->where('unit_sppg_id', $unitId))
            ->when($unitId && $user?->isSuperAdmin(), fn ($q) => $q->where('unit_sppg_id', $unitId))
            ->whereDate('tanggal_terima', $targetDate)
            ->orderBy('waktu_terima')
            ->orderBy('id')
            ->get()
            ->map(fn (Penerimaan $item) => $this->formatPenerimaan($item))
            ->values();

        return response()->json([
            'success' => true,
            'tanggal' => $targetDate,
            'items' => $items,
        ]);
    }

    /**
     * Buat ulang token link formulir publik penerimaan; link lama otomatis dinonaktifkan.
     */
    public function regenerateToken(Request $request): RedirectResponse
    {
        $user = $request->user();
        $unitSppg = $user?->getCachedUnitSppg();

        if ($unitSppg) {
            $oldTokens = $unitSppg->old_tokens_penerimaan ?? [];
            if (!empty($unitSppg->token_penerimaan)) {
                $oldTokens[] = $unitSppg->token_penerimaan;
            }

            $unitSppg->update([
                'token_penerimaan' => Str::random(40),
                'old_tokens_penerimaan' => array_values(array_unique($oldTokens)),
            ]);
        }

        return back()->with('success', 'Link formulir penerimaan berhasil diperbarui! Link lama otomatis dinonaktifkan.');
    }

    /**
     * Tampilan formulir mandiri penerimaan barang via link unik (tanpa login).
     */
    public function publicForm(string $token): Response
    {
        $unitSppg = UnitSppg::where('token_penerimaan', $token)->first();

        if (!$unitSppg) {
            $unitOld = UnitSppg::whereJsonContains('old_tokens_penerimaan', $token)->first();
            if ($unitOld) {
                return Inertia::render('Keamanan/LinkBerubah', [
                    'unitSppg' => null,
                    'isOldToken' => true,
                    'title' => 'Tautan Formulir Penerimaan Telah Berubah',
                    'message' => 'Tautan formulir penerimaan bahan baku & operasional yang Anda buka telah diganti atau diperbarui oleh pengelola SPPG.',
                ]);
            }
            abort(404, 'Tautan formulir penerimaan tidak ditemukan atau telah kedaluwarsa.');
        }

        $unitId = $unitSppg->id;
        $nowWita = Carbon::now('Asia/Makassar');
        $todayStr = $nowWita->format('Y-m-d');

        $suppliersList = Supplier::query()
            ->where('unit_sppg_id', $unitId)
            ->where(fn ($q) => $q->whereNull('is_aktif')->orWhere('is_aktif', true))
            ->orderBy('nama_usaha')
            ->get(['id', 'nama_usaha', 'jenis_supplier']);

        $petugasList = Petugas::query()
            ->where('unit_sppg_id', $unitId)
            ->where(function ($q) {
                $q->whereNull('status')->orWhere('status', '!=', 'Nonaktif');
            })
            ->orderBy('urutan')
            ->orderBy('nama')
            ->get(['id', 'nama', 'jabatan'])
            ->map(fn ($p) => [
                'id' => $p->id,
                'nama' => $p->nama,
                'jabatan' => Petugas::JABATAN_LIST[$p->jabatan] ?? $p->jabatan,
            ]);

        $workOrdersList = WorkOrder::query()
            ->where('unit_sppg_id', $unitId)
            ->orderByDesc('tanggal_distribusi')
            ->limit(60)
            ->get(['id', 'uuid', 'nomor_wo', 'tanggal_distribusi', 'nama_menu', 'status'])
            ->map(fn ($wo) => [
                'id' => $wo->id,
                'uuid' => $wo->uuid,
                'nomor_wo' => $wo->nomor_wo,
                'tanggal_distribusi' => $wo->tanggal_distribusi?->format('Y-m-d'),
                'nama_menu' => $wo->nama_menu,
                'status' => $wo->status,
            ]);

        $recentTodayFn = fn () => Penerimaan::with([
            'workOrder:id,nomor_wo',
            'files' => fn ($q) => $q->where('category', 'penerimaan_foto')
                ->orderBy('id')
                ->select(['id', 'uuid', 'original_name', 'size_bytes', 'fileable_id', 'fileable_type']),
        ])
            ->where('unit_sppg_id', $unitId)
            ->whereDate('tanggal_terima', $todayStr)
            ->orderByDesc('waktu_terima')
            ->orderByDesc('id')
            ->limit(30)
            ->get()
            ->map(fn (Penerimaan $item) => [
                'id' => $item->id,
                'nama_barang' => $item->nama_barang,
                'kategori' => $item->kategori,
                'kondisi' => $item->kondisi,
                'jumlah' => (float) $item->jumlah,
                'satuan' => $item->satuan,
                'supplier_nama' => $item->supplier_nama,
                'penerima_nama' => $item->penerima_nama,
                'tanggal_terima' => $item->tanggal_terima?->format('Y-m-d'),
                'waktu_terima' => $item->waktu_terima,
                'nomor_wo' => $item->workOrder?->nomor_wo,
                'foto_count' => $item->files->count(),
                'dokumentasi_files' => $item->files->map(fn (TenantFile $f) => [
                    'uuid' => $f->uuid,
                    'original_name' => $f->original_name,
                    'size_bytes' => (int) $f->size_bytes,
                    'stream_url' => route('penerimaan.public-foto-stream', ['token' => $token, 'uuid' => $f->uuid]),
                ])->values()->all(),
            ])
            ->values();

        return Inertia::render('Penerimaan/PublicForm', [
            'unitSppg' => $unitSppg->only(['id', 'nama', 'kode_sppg', 'alamat_lengkap', 'kabupaten']),
            'token' => $token,
            'todayDate' => $todayStr,
            'serverTimeWita' => $nowWita->format('H:i'),
            'suppliersList' => $suppliersList,
            'petugasList' => $petugasList,
            'workOrdersList' => $workOrdersList,
            'recentToday' => Inertia::defer($recentTodayFn),
        ]);
    }

    /**
     * Stream foto dokumentasi riwayat hari ini pada formulir publik berbasis token aktif.
     */
    public function publicStreamFoto(string $token, string $uuid, TenantFileService $fileService): StreamedResponse
    {
        $unitSppg = UnitSppg::where('token_penerimaan', $token)->firstOrFail();
        $todayStr = Carbon::now('Asia/Makassar')->format('Y-m-d');

        $file = TenantFile::where('uuid', $uuid)
            ->where('category', 'penerimaan_foto')
            ->where('unit_sppg_id', $unitSppg->id)
            ->where('fileable_type', Penerimaan::class)
            ->firstOrFail();

        Penerimaan::where('id', $file->fileable_id)
            ->where('unit_sppg_id', $unitSppg->id)
            ->whereDate('tanggal_terima', $todayStr)
            ->firstOrFail();

        return $fileService->streamResponse($file, false);
    }

    /**
     * Simpan penerimaan baru dari formulir publik (link unik tanpa login).
     */
    public function publicStore(Request $request, string $token, TenantFileService $fileService): JsonResponse|RedirectResponse
    {
        $unitSppg = UnitSppg::where('token_penerimaan', $token)->first();
        if (!$unitSppg) {
            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Tautan formulir tidak valid atau sudah diganti oleh pengelola SPPG.',
                ], 404);
            }
            abort(404, 'Tautan formulir penerimaan tidak valid.');
        }

        return $this->persistPenerimaanRequest($request, $unitSppg->id, null, false, $fileService);
    }

    /**
     * Simpan penerimaan baru (single atau multi-barang) beserta minimal 1 s/d 10 foto dokumentasi.
     */
    public function store(Request $request, TenantFileService $fileService): JsonResponse|RedirectResponse
    {
        $user = $request->user();
        $unitSppg = $user?->getCachedUnitSppg();
        $unitSppg?->loadMissing('settingKopDokumen');
        $unitId = $unitSppg?->id;

        if (!$unitId && !$user?->isSuperAdmin()) {
            abort(403, 'Unit SPPG belum terhubung dengan akun Anda.');
        }

        return $this->persistPenerimaanRequest($request, $unitId, $user?->id, (bool) ($user?->isSuperAdmin()), $fileService);
    }

    private function persistPenerimaanRequest(
        Request $request,
        ?int $unitId,
        ?int $userId,
        bool $isSuperAdmin,
        TenantFileService $fileService
    ): JsonResponse|RedirectResponse {

        $isMulti = is_array($request->input('items'));

        $baseRules = [
            'supplier_id' => ['nullable', 'integer', 'exists:suppliers,id'],
            'supplier_nama' => ['nullable', 'string', 'max:255'],
            'penerima_petugas_id' => ['nullable', 'integer', 'exists:petugas,id'],
            'penerima_nama' => ['nullable', 'string', 'max:255'],
            'tanggal_terima' => ['required', 'date'],
            'waktu_terima' => ['required', 'string', 'max:10'],
            'work_order_id' => ['nullable', 'integer', 'exists:work_orders,id'],
            'keterangan' => ['nullable', 'string', 'max:2000'],
        ];

        $itemRules = $isMulti
            ? [
                'items' => ['required', 'array', 'min:1', 'max:50'],
                'items.*.nama_barang' => ['required', 'string', 'max:255'],
                'items.*.kategori' => ['required', 'string', 'in:Bahan Baku,Operasional'],
                'items.*.kondisi' => ['required', 'string', 'max:100'],
                'items.*.jumlah' => ['required', 'numeric', 'min:0.01'],
                'items.*.satuan' => ['required', 'string', 'max:40'],
                'items.*.keterangan' => ['nullable', 'string', 'max:2000'],
                'items.*.photos' => ['required', 'array', 'min:' . self::MIN_PHOTOS, 'max:' . self::MAX_PHOTOS],
                'items.*.photos.*' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:100'],
            ]
            : [
                'nama_barang' => ['required', 'string', 'max:255'],
                'kategori' => ['required', 'string', 'in:Bahan Baku,Operasional'],
                'kondisi' => ['required', 'string', 'max:100'],
                'jumlah' => ['required', 'numeric', 'min:0.01'],
                'satuan' => ['required', 'string', 'max:40'],
                'photos' => ['required', 'array', 'min:' . self::MIN_PHOTOS, 'max:' . self::MAX_PHOTOS],
                'photos.*' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:100'],
            ];

        $validated = $request->validate(array_merge($baseRules, $itemRules), [
            'items.required' => 'Minimal harus ada 1 bahan atau barang yang dicatat.',
            'items.min' => 'Minimal harus ada 1 bahan atau barang yang dicatat.',
            'items.*.nama_barang.required' => 'Nama bahan atau barang pada setiap baris wajib diisi.',
            'items.*.kategori.required' => 'Kategori pada setiap baris wajib dipilih.',
            'items.*.kondisi.required' => 'Kondisi barang pada setiap baris wajib dipilih.',
            'items.*.jumlah.required' => 'Jumlah pada setiap baris wajib diisi.',
            'items.*.jumlah.min' => 'Jumlah barang harus lebih dari 0.',
            'items.*.satuan.required' => 'Satuan pada setiap baris wajib dipilih.',
            'items.*.photos.required' => 'Setiap bahan atau barang wajib melampirkan minimal 1 foto bukti.',
            'items.*.photos.min' => 'Setiap bahan atau barang wajib melampirkan minimal 1 foto bukti.',
            'items.*.photos.max' => 'Maksimal 10 foto bukti penerimaan untuk setiap barang.',
            'items.*.photos.*.max' => 'Ukuran setiap foto maksimal 100 KB. Silakan kompres terlebih dahulu.',
            'nama_barang.required' => 'Nama bahan atau barang wajib diisi.',
            'kategori.required' => 'Kategori penerimaan wajib dipilih.',
            'kondisi.required' => 'Kondisi barang wajib diisi.',
            'jumlah.required' => 'Jumlah barang wajib diisi.',
            'satuan.required' => 'Satuan barang wajib diisi.',
            'tanggal_terima.required' => 'Tanggal terima wajib diisi.',
            'waktu_terima.required' => 'Waktu terima wajib diisi.',
            'photos.required' => 'Wajib mengunggah minimal 1 foto bukti penerimaan.',
            'photos.min' => 'Wajib mengunggah minimal 1 foto bukti penerimaan.',
            'photos.max' => 'Maksimal 10 foto bukti penerimaan per catatan.',
            'photos.*.max' => 'Ukuran setiap foto maksimal 100 KB. Silakan kompres terlebih dahulu.',
        ]);

        $itemsInput = $isMulti
            ? $validated['items']
            : [0 => [
                'nama_barang' => $validated['nama_barang'],
                'kategori' => $validated['kategori'],
                'kondisi' => $validated['kondisi'],
                'jumlah' => $validated['jumlah'],
                'satuan' => $validated['satuan'],
                'keterangan' => $validated['keterangan'] ?? null,
            ]];

        // Validasi kepemilikan relasi lintas tenant (fail-closed bagi non-superadmin)
        $supplier = null;
        if (!empty($validated['supplier_id'])) {
            $supplier = Supplier::when(!$isSuperAdmin || $unitId, fn ($q) => $q->where('unit_sppg_id', $unitId ?: -1))
                ->findOrFail($validated['supplier_id']);
        }
        $supplierNama = trim((string) ($validated['supplier_nama'] ?? '')) ?: $supplier?->nama_usaha;
        if (empty($supplierNama)) {
            return $this->validationErrorResponse($request, 'supplier_nama', 'Supplier wajib dipilih atau diisi.');
        }

        $petugas = null;
        if (!empty($validated['penerima_petugas_id'])) {
            $petugas = Petugas::when(!$isSuperAdmin || $unitId, fn ($q) => $q->where('unit_sppg_id', $unitId ?: -1))
                ->findOrFail($validated['penerima_petugas_id']);
        }
        $penerimaNama = trim((string) ($validated['penerima_nama'] ?? '')) ?: $petugas?->nama;
        if (empty($penerimaNama)) {
            return $this->validationErrorResponse($request, 'penerima_nama', 'Nama penerima barang wajib dipilih atau diisi.');
        }

        $workOrder = null;
        if (!empty($validated['work_order_id'])) {
            $workOrder = WorkOrder::when(!$isSuperAdmin || $unitId, fn ($q) => $q->where('unit_sppg_id', $unitId ?: -1))
                ->findOrFail($validated['work_order_id']);
        }

        $storedRecords = [];

        try {
            $createdItems = DB::transaction(function () use (
                $isMulti,
                $request,
                $itemsInput,
                $validated,
                $unitId,
                $supplier,
                $supplierNama,
                $petugas,
                $penerimaNama,
                $workOrder,
                $userId,
                $fileService,
                &$storedRecords
            ) {
                $sharedNote = !empty($validated['keterangan']) ? trim($validated['keterangan']) : null;
                $created = [];
                $scopeUnitId = (int) ($unitId ?? $workOrder?->unit_sppg_id ?? 0);
                $tglTerimaStr = MasterHistoryService::normalizeDate($validated['tanggal_terima']);
                $snapshotSupplier = ($supplier && $scopeUnitId > 0)
                    ? (MasterHistoryService::supplierSnapshotOnDate($scopeUnitId, $supplier->id, $tglTerimaStr) ?? MasterHistoryService::buildSupplierSnapshot($supplier))
                    : ($supplier ? MasterHistoryService::buildSupplierSnapshot($supplier) : null);
                $snapshotPetugas = ($petugas && $scopeUnitId > 0)
                    ? (MasterHistoryService::petugasSnapshotOnDate($scopeUnitId, $petugas->id, $tglTerimaStr) ?? MasterHistoryService::buildPetugasSnapshot($petugas))
                    : ($petugas ? MasterHistoryService::buildPetugasSnapshot($petugas) : null);

                foreach ($itemsInput as $origKey => $row) {
                    $rowNote = !empty($row['keterangan']) ? trim($row['keterangan']) : $sharedNote;
                    $item = Penerimaan::create([
                        'unit_sppg_id' => $unitId ?? $workOrder?->unit_sppg_id,
                        'work_order_id' => $workOrder?->id,
                        'supplier_id' => $supplier?->id,
                        'supplier_nama' => $supplierNama,
                        'snapshot_supplier' => $snapshotSupplier,
                        'penerima_petugas_id' => $petugas?->id,
                        'penerima_nama' => $penerimaNama,
                        'snapshot_petugas' => $snapshotPetugas,
                        'nama_barang' => trim($row['nama_barang']),
                        'kategori' => $row['kategori'],
                        'kondisi' => trim($row['kondisi']),
                        'jumlah' => $row['jumlah'],
                        'satuan' => trim($row['satuan']),
                        'tanggal_terima' => $validated['tanggal_terima'],
                        'waktu_terima' => trim($row['waktu_terima'] ?? $validated['waktu_terima']),
                        'keterangan' => $rowNote,
                        'created_by' => $userId,
                    ]);

                    $itemPhotos = $isMulti
                        ? $request->file("items.{$origKey}.photos", [])
                        : $request->file('photos', []);

                    foreach ($itemPhotos as $photo) {
                        $ext = strtolower($photo->getClientOriginalExtension() ?: 'jpg');
                        $customName = $this->buildFotoFilename($item, $photo->getClientOriginalName() ?: 'foto', $ext);
                        $storedRecords[] = $fileService->storeUploadedFile(
                            $photo,
                            'penerimaan_foto',
                            [
                                'unit_sppg_id' => $item->unit_sppg_id,
                                'uploaded_by' => $userId,
                                'visibility' => 'private',
                                'fileable' => $item,
                                'optimize_image' => false,
                                'date_partition' => true,
                                'custom_filename' => $customName,
                            ]
                        );
                    }

                    $created[] = $item;
                }

                return $created;
            });

            foreach ($createdItems as $createdItem) {
                $createdItem->load([
                    'workOrder:id,uuid,nomor_wo,tanggal_distribusi,nama_menu,status',
                    'supplier:id,nama_usaha,jenis_supplier',
                    'penerimaPetugas:id,nama,jabatan',
                    'files' => fn ($q) => $q->where('category', 'penerimaan_foto')->orderBy('id'),
                ]);
            }

            $formattedItems = array_map(fn ($i) => $this->formatPenerimaan($i), $createdItems);
            $count = count($formattedItems);
            $successMsg = $count > 1
                ? "{$count} data penerimaan barang beserta foto bukti berhasil disimpan."
                : 'Data penerimaan barang beserta foto bukti berhasil disimpan.';

            if ($request->expectsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => $successMsg,
                    'count' => $count,
                    'item' => $formattedItems[0] ?? null,
                    'items' => $formattedItems,
                ]);
            }

            return back()->with('success', $successMsg);
        } catch (\Throwable $e) {
            foreach ($storedRecords as $rec) {
                try {
                    $fileService->deleteFile($rec);
                } catch (\Throwable $ignore) {
                }
            }

            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => $e->getMessage() ?: 'Gagal menyimpan data penerimaan.',
                ], 422);
            }

            return back()->with('error', $e->getMessage());
        }
    }

    /**
     * Perbarui data penerimaan.
     */
    public function update(Request $request, $id): JsonResponse|RedirectResponse
    {
        $user = $request->user();
        $unitId = $user?->getCachedUnitSppg()?->id;

        $penerimaan = Penerimaan::when(!$user?->isSuperAdmin(), fn ($q) => $q->where('unit_sppg_id', $unitId ?: -1))
            ->findOrFail($id);

        $validated = $request->validate([
            'nama_barang' => ['required', 'string', 'max:255'],
            'kategori' => ['required', 'string', 'in:Bahan Baku,Operasional'],
            'kondisi' => ['required', 'string', 'max:100'],
            'supplier_id' => ['nullable', 'integer', 'exists:suppliers,id'],
            'supplier_nama' => ['nullable', 'string', 'max:255'],
            'jumlah' => ['required', 'numeric', 'min:0.01'],
            'satuan' => ['required', 'string', 'max:40'],
            'penerima_petugas_id' => ['nullable', 'integer', 'exists:petugas,id'],
            'penerima_nama' => ['nullable', 'string', 'max:255'],
            'tanggal_terima' => ['required', 'date'],
            'waktu_terima' => ['required', 'string', 'max:10'],
            'work_order_id' => ['nullable', 'integer', 'exists:work_orders,id'],
            'keterangan' => ['nullable', 'string', 'max:2000'],
        ]);

        $scopeUnitId = $penerimaan->unit_sppg_id ?? $unitId;

        $supplier = null;
        if (!empty($validated['supplier_id'])) {
            $supplier = Supplier::when($scopeUnitId && !$user?->isSuperAdmin(), fn ($q) => $q->where('unit_sppg_id', $scopeUnitId))
                ->findOrFail($validated['supplier_id']);
        }
        $supplierNama = trim((string) ($validated['supplier_nama'] ?? '')) ?: $supplier?->nama_usaha;
        if (empty($supplierNama)) {
            return $this->validationErrorResponse($request, 'supplier_nama', 'Supplier wajib dipilih atau diisi.');
        }

        $petugas = null;
        if (!empty($validated['penerima_petugas_id'])) {
            $petugas = Petugas::when($scopeUnitId && !$user?->isSuperAdmin(), fn ($q) => $q->where('unit_sppg_id', $scopeUnitId))
                ->findOrFail($validated['penerima_petugas_id']);
        }
        $penerimaNama = trim((string) ($validated['penerima_nama'] ?? '')) ?: $petugas?->nama;
        if (empty($penerimaNama)) {
            return $this->validationErrorResponse($request, 'penerima_nama', 'Nama penerima barang wajib dipilih atau diisi.');
        }

        $workOrder = null;
        if (!empty($validated['work_order_id'])) {
            $workOrder = WorkOrder::when($scopeUnitId && !$user?->isSuperAdmin(), fn ($q) => $q->where('unit_sppg_id', $scopeUnitId))
                ->findOrFail($validated['work_order_id']);
        }

        $tglTerimaStr = MasterHistoryService::normalizeDate($validated['tanggal_terima']);
        $snapshotSupplier = ($supplier && $scopeUnitId)
            ? (MasterHistoryService::supplierSnapshotOnDate((int) $scopeUnitId, $supplier->id, $tglTerimaStr) ?? MasterHistoryService::buildSupplierSnapshot($supplier))
            : ($supplier ? MasterHistoryService::buildSupplierSnapshot($supplier) : null);
        $snapshotPetugas = ($petugas && $scopeUnitId)
            ? (MasterHistoryService::petugasSnapshotOnDate((int) $scopeUnitId, $petugas->id, $tglTerimaStr) ?? MasterHistoryService::buildPetugasSnapshot($petugas))
            : ($petugas ? MasterHistoryService::buildPetugasSnapshot($petugas) : null);

        $penerimaan->update([
            'work_order_id' => $workOrder?->id,
            'supplier_id' => $supplier?->id,
            'supplier_nama' => $supplierNama,
            'snapshot_supplier' => $snapshotSupplier,
            'penerima_petugas_id' => $petugas?->id,
            'penerima_nama' => $penerimaNama,
            'snapshot_petugas' => $snapshotPetugas,
            'nama_barang' => trim($validated['nama_barang']),
            'kategori' => $validated['kategori'],
            'kondisi' => trim($validated['kondisi']),
            'jumlah' => $validated['jumlah'],
            'satuan' => trim($validated['satuan']),
            'tanggal_terima' => $validated['tanggal_terima'],
            'waktu_terima' => trim($validated['waktu_terima']),
            'keterangan' => !empty($validated['keterangan']) ? trim($validated['keterangan']) : null,
        ]);

        $penerimaan->load([
            'workOrder:id,uuid,nomor_wo,tanggal_distribusi,nama_menu,status',
            'supplier:id,nama_usaha,jenis_supplier',
            'penerimaPetugas:id,nama,jabatan',
            'files' => fn ($q) => $q->where('category', 'penerimaan_foto')->orderBy('id'),
        ]);

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Data penerimaan berhasil diperbarui.',
                'item' => $this->formatPenerimaan($penerimaan),
            ]);
        }

        return back()->with('success', 'Data penerimaan berhasil diperbarui.');
    }

    /**
     * Hapus catatan penerimaan beserta seluruh fotonya.
     */
    public function destroy(Request $request, $id, TenantFileService $fileService): RedirectResponse
    {
        $user = $request->user();
        $unitId = $user?->getCachedUnitSppg()?->id;

        $penerimaan = Penerimaan::when(!$user?->isSuperAdmin(), fn ($q) => $q->where('unit_sppg_id', $unitId ?: -1))
            ->findOrFail($id);

        foreach ($penerimaan->filesByCategory('penerimaan_foto')->get() as $file) {
            $fileService->deleteFile($file);
        }

        $nama = $penerimaan->nama_barang;
        $penerimaan->delete();

        return back()->with('success', "Catatan penerimaan \"{$nama}\" berhasil dihapus.");
    }

    /**
     * Unggah 1 foto tambahan ke catatan penerimaan (maks 10 foto, <= 100 KB).
     */
    public function uploadFoto(Request $request, Penerimaan $penerimaan, TenantFileService $fileService): JsonResponse
    {
        $user = $request->user();
        $unitId = $user?->getCachedUnitSppg()?->id;

        if (!$user?->isSuperAdmin() && (int) $penerimaan->unit_sppg_id !== (int) $unitId) {
            abort(403, 'Anda tidak memiliki akses ke data penerimaan ini.');
        }

        $request->validate([
            'file' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:100'],
        ], [
            'file.max' => 'Ukuran setiap foto maksimal 100 KB. Silakan kompres terlebih dahulu.',
        ]);

        $existingCount = $penerimaan->filesByCategory('penerimaan_foto')->count();
        if ($existingCount >= self::MAX_PHOTOS) {
            return response()->json([
                'success' => false,
                'message' => 'Maksimal ' . self::MAX_PHOTOS . ' foto penerimaan telah tercapai.',
            ], 422);
        }

        try {
            $uploaded = $request->file('file');
            $ext = strtolower($uploaded->getClientOriginalExtension() ?: 'jpg');
            $customName = $this->buildFotoFilename($penerimaan, $uploaded->getClientOriginalName() ?: 'foto', $ext);

            $record = $fileService->storeUploadedFile(
                $uploaded,
                'penerimaan_foto',
                [
                    'unit_sppg_id' => $penerimaan->unit_sppg_id,
                    'uploaded_by' => $user?->id,
                    'visibility' => 'private',
                    'fileable' => $penerimaan,
                    'optimize_image' => false,
                    'date_partition' => true,
                    'custom_filename' => $customName,
                ]
            );

            return response()->json([
                'success' => true,
                'file' => $this->formatFotoFile($record),
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Ganti foto tersimpan dengan versi terkompresi (<= 100 KB).
     */
    public function replaceCompressedFoto(Request $request, string $uuid, TenantFileService $fileService): JsonResponse
    {
        $user = $request->user();
        $unitId = $user?->getCachedUnitSppg()?->id;

        $oldFile = TenantFile::where('uuid', $uuid)
            ->where('category', 'penerimaan_foto')
            ->firstOrFail();

        if (!$user?->isSuperAdmin() && (int) $oldFile->unit_sppg_id !== (int) $unitId) {
            abort(403, 'Anda tidak memiliki akses untuk memperbarui berkas ini.');
        }

        $request->validate([
            'file' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:100'],
        ], [
            'file.max' => 'Ukuran hasil kompresi foto harus maksimal 100 KB.',
        ]);

        try {
            $uploaded = $request->file('file');
            $penerimaan = $oldFile->fileable_id ? Penerimaan::find($oldFile->fileable_id) : null;
            $ext = strtolower($uploaded->getClientOriginalExtension() ?: 'jpg');
            $customName = $this->buildFotoFilename(
                $penerimaan,
                $oldFile->original_name ?: $uploaded->getClientOriginalName() ?: 'foto',
                $ext
            );

            $record = $fileService->storeUploadedFile(
                $uploaded,
                'penerimaan_foto',
                [
                    'unit_sppg_id' => $oldFile->unit_sppg_id,
                    'uploaded_by' => $user?->id,
                    'visibility' => 'private',
                    'fileable_type' => $oldFile->fileable_type,
                    'fileable_id' => $oldFile->fileable_id,
                    'optimize_image' => false,
                    'skip_quota' => true,
                    'date_partition' => true,
                    'custom_filename' => $customName,
                ]
            );

            $fileService->deleteFile($oldFile);

            return response()->json([
                'success' => true,
                'replaced_uuid' => $uuid,
                'file' => $this->formatFotoFile($record),
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Hapus 1 foto penerimaan.
     */
    public function destroyFoto(Request $request, string $uuid, TenantFileService $fileService): JsonResponse
    {
        $user = $request->user();
        $unitId = $user?->getCachedUnitSppg()?->id;

        $file = TenantFile::where('uuid', $uuid)
            ->where('category', 'penerimaan_foto')
            ->firstOrFail();

        if (!$user?->isSuperAdmin() && (int) $file->unit_sppg_id !== (int) $unitId) {
            abort(403, 'Anda tidak memiliki akses untuk menghapus berkas ini.');
        }

        $fileService->deleteFile($file);

        return response()->json(['success' => true]);
    }

    /**
     * Hapus seluruh foto bukti pada 1 catatan penerimaan.
     */
    public function destroyAllFoto(Request $request, Penerimaan $penerimaan, TenantFileService $fileService): JsonResponse
    {
        $user = $request->user();
        $unitId = $user?->getCachedUnitSppg()?->id;

        if (!$user?->isSuperAdmin() && (int) $penerimaan->unit_sppg_id !== (int) $unitId) {
            abort(403, 'Anda tidak memiliki akses untuk menghapus berkas penerimaan ini.');
        }

        $files = $penerimaan->filesByCategory('penerimaan_foto')->get();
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

    private function validationErrorResponse(Request $request, string $field, string $message): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            return response()->json([
                'success' => false,
                'message' => $message,
                'errors' => [$field => [$message]],
            ], 422);
        }

        return back()->withErrors([$field => $message])->withInput();
    }

    private function formatPenerimaan(Penerimaan $item): array
    {
        return [
            'id' => $item->id,
            'uuid' => $item->uuid,
            'unit_sppg_id' => $item->unit_sppg_id,
            'work_order_id' => $item->work_order_id,
            'work_order' => $item->workOrder ? [
                'id' => $item->workOrder->id,
                'uuid' => $item->workOrder->uuid,
                'nomor_wo' => $item->workOrder->nomor_wo,
                'tanggal_distribusi' => $item->workOrder->tanggal_distribusi?->format('Y-m-d'),
                'nama_menu' => $item->workOrder->nama_menu,
                'status' => $item->workOrder->status,
            ] : null,
            'supplier_id' => $item->supplier_id,
            'supplier_nama' => $item->supplier_nama ?: ($item->snapshot_supplier['nama_usaha'] ?? ($item->supplier?->nama_usaha ?? '-')),
            'snapshot_supplier' => $item->snapshot_supplier,
            'penerima_petugas_id' => $item->penerima_petugas_id,
            'penerima_nama' => $item->penerima_nama ?: ($item->snapshot_petugas['nama'] ?? ($item->penerimaPetugas?->nama ?? '-')),
            'snapshot_petugas' => $item->snapshot_petugas,
            'nama_barang' => $item->nama_barang,
            'kategori' => $item->kategori,
            'kondisi' => $item->kondisi,
            'jumlah' => (float) $item->jumlah,
            'satuan' => $item->satuan,
            'tanggal_terima' => $item->tanggal_terima?->format('Y-m-d'),
            'waktu_terima' => $item->waktu_terima,
            'keterangan' => $item->keterangan,
            'dokumentasi_files' => $item->files->map(fn (TenantFile $f) => $this->formatFotoFile($f))->values()->all(),
        ];
    }

    private function formatFotoFile(TenantFile $file): array
    {
        return [
            'uuid' => $file->uuid,
            'original_name' => $file->original_name,
            'mime_type' => $file->mime_type,
            'size_bytes' => (int) $file->size_bytes,
            'size_formatted' => $file->size_formatted,
            'stream_url' => $file->stream_url,
            'download_url' => $file->download_url,
        ];
    }

    private function buildFotoFilename(?Penerimaan $penerimaan, string $originalName, string $ext): string
    {
        $datePrefix = $penerimaan?->tanggal_terima
            ? Carbon::parse($penerimaan->tanggal_terima)->format('Y-m-d')
            : now()->format('Y-m-d');
        $barangSlug = Str::slug((string) ($penerimaan?->nama_barang ?? 'barang'), '_');
        $stem = pathinfo(TenantPathResolver::sanitizeFilename($originalName), PATHINFO_FILENAME);

        return "{$datePrefix}_Penerimaan_{$barangSlug}_{$stem}_" . Str::lower(Str::random(8)) . ".{$ext}";
    }
}
