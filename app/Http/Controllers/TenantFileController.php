<?php

namespace App\Http\Controllers;

use App\Models\MutasiKeamanan;
use App\Models\MutasiKeamananSerahTerima;
use App\Models\Penerimaan;
use App\Models\Petugas;
use App\Models\PurchaseOrder;
use App\Models\ResiduLimbah;
use App\Models\Surat;
use App\Models\Supplier;
use App\Models\TenantFile;
use App\Models\TransaksiKeuangan;
use App\Models\UnitSppg;
use App\Models\WorkOrder;
use App\Services\TenantFileService;
use App\Services\TenantPathResolver;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TenantFileController extends Controller
{
    private const FILEABLE_MAP = [
        'transaksi_keuangan' => TransaksiKeuangan::class,
        'purchase_order' => PurchaseOrder::class,
        'residu_limbah' => ResiduLimbah::class,
        'penerimaan' => Penerimaan::class,
        'mutasi_keamanan' => MutasiKeamanan::class,
        'serah_terima' => MutasiKeamananSerahTerima::class,
        'petugas' => Petugas::class,
        'supplier' => Supplier::class,
        'work_order' => WorkOrder::class,
        'unit_sppg' => UnitSppg::class,
    ];

    public function __construct(private readonly TenantFileService $fileService)
    {
    }

    /**
     * Daftar berkas milik tenant aktif beserta ringkasan pemakaian kuota storage.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        if ($user?->isGuest()) {
            return response()->json(['success' => false, 'message' => 'Akun Guest tidak dapat mengakses berkas SPPG.'], 403);
        }
        $unitId = $user?->getCachedUnitSppg()?->id;

        $query = TenantFile::query()->latest();
        if (!$user?->isSuperAdmin()) {
            if (!$unitId) {
                return response()->json(['success' => false, 'message' => 'Unit SPPG aktif Anda tidak ditemukan.'], 403);
            }
            $query->where('unit_sppg_id', $unitId)
                ->whereNotIn('category', ['backup', 'restore_log', 'bukti_pembayaran_langganan']);
        } elseif ($unitId) {
            $query->where('unit_sppg_id', $unitId);
        }

        if ($category = $request->query('category')) {
            $query->where('category', $category);
        }

        if (($alias = $request->query('fileable_type')) && ($fileableId = $request->query('fileable_id'))) {
            $morphClass = self::FILEABLE_MAP[$alias] ?? null;
            if ($morphClass) {
                $query->where('fileable_type', $morphClass)->where('fileable_id', (int) $fileableId);
            }
        }

        $files = $query->limit(min(200, max(10, (int) $request->query('limit', 100))))->get();

        return response()->json([
            'success' => true,
            'files' => $files,
            'usage' => $this->fileService->getStorageUsageSummary($unitId),
        ]);
    }

    /**
     * Unggah berkas lampiran operasional (nota PO, foto residu, bukti keamanan, dokumen petugas, dll).
     */
    public function upload(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'file' => 'required|file|max:15360|mimes:jpg,jpeg,png,webp,svg,pdf,doc,docx,xls,xlsx,csv,txt,zip',
            'category' => 'required|string|max:64',
            'visibility' => 'nullable|string|in:private,public',
            'fileable_type' => 'nullable|string|in:' . implode(',', array_keys(self::FILEABLE_MAP)),
            'fileable_id' => 'nullable|integer|min:1',
            'optimize_image' => 'nullable|boolean',
            'keterangan' => 'nullable|string|max:255',
        ]);

        $user = $request->user();
        if ($user?->isGuest()) {
            return response()->json(['success' => false, 'message' => 'Akun Guest tidak diizinkan mengunggah berkas.'], 403);
        }
        $unitId = $user?->getCachedUnitSppg()?->id ?? TenantPathResolver::resolveUnitId();

        if (!$user?->isSuperAdmin()) {
            if (!$unitId) {
                return response()->json(['success' => false, 'message' => 'Unit SPPG aktif Anda tidak ditemukan.'], 403);
            }
            if (in_array(strtolower((string) $validated['category']), ['backup', 'restore_log', 'bukti_pembayaran_langganan'], true)) {
                return response()->json(['success' => false, 'message' => 'Kategori berkas tidak diizinkan untuk unggahan langsung.'], 403);
            }
        }

        $fileable = null;
        if (!empty($validated['fileable_type']) && !empty($validated['fileable_id'])) {
            $modelClass = self::FILEABLE_MAP[$validated['fileable_type']];
            $fileable = $this->resolveAuthorizedFileable($modelClass, (int) $validated['fileable_id'], $unitId, $user?->isSuperAdmin() ?? false);
            if (!$fileable) {
                return response()->json([
                    'success' => false,
                    'message' => 'Entitas tujuan tidak ditemukan atau bukan milik Unit SPPG Anda.',
                ], 403);
            }
        }

        try {
            $record = $this->fileService->storeUploadedFile(
                $request->file('file'),
                $validated['category'],
                [
                    'unit_sppg_id' => $unitId,
                    'uploaded_by' => $user?->id,
                    'visibility' => $validated['visibility'] ?? 'private',
                    'date_partition' => true,
                    'optimize_image' => (bool) ($validated['optimize_image'] ?? true),
                    'fileable' => $fileable,
                    'metadata' => !empty($validated['keterangan']) ? ['keterangan' => $validated['keterangan']] : [],
                ]
            );

            return response()->json([
                'success' => true,
                'message' => 'Berkas berhasil diunggah dan tercatat di registry tenant.',
                'file' => $record,
                'usage' => $this->fileService->getStorageUsageSummary($unitId),
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Stream inline berkas tenant dengan verifikasi kepemilikan tenant.
     */
    public function stream(Request $request, string $uuid): StreamedResponse
    {
        $file = TenantFile::where('uuid', $uuid)->firstOrFail();
        $this->authorizeRead($request, $file);

        return $this->fileService->streamResponse($file, false);
    }

    /**
     * Download berkas tenant dengan verifikasi kepemilikan tenant.
     * Memanfaatkan presigned URL Cloudflare R2 / BinaryFileResponse agar unduhan langsung dimulai browser.
     */
    public function download(Request $request, string $uuid): Response
    {
        $file = TenantFile::where('uuid', $uuid)->firstOrFail();
        $this->authorizeRead($request, $file);

        // Lepaskan lock session sebelum mengirim/mengalihkan unduhan berkas besar
        if ($request->hasSession()) {
            $request->session()->save();
        }

        return $this->fileService->downloadResponse($file);
    }

    /**
     * Hapus berkas milik tenant.
     */
    public function destroy(Request $request, string $uuid): JsonResponse
    {
        $file = TenantFile::where('uuid', $uuid)->firstOrFail();
        $user = $request->user();
        $unitId = $user?->getCachedUnitSppg()?->id;

        if (!$user?->isSuperAdmin() && ($user?->isGuest() || !$unitId || (int) $file->unit_sppg_id !== (int) $unitId || in_array($file->category, ['backup', 'restore_log', 'bukti_pembayaran_langganan'], true))) {
            return response()->json([
                'success' => false,
                'message' => 'Anda tidak memiliki izin untuk menghapus berkas ini.',
            ], 403);
        }

        $this->fileService->deleteFile($file);

        return response()->json([
            'success' => true,
            'message' => 'Berkas berhasil dihapus.',
            'usage' => $this->fileService->getStorageUsageSummary($unitId),
        ]);
    }

    private function authorizeRead(Request $request, TenantFile $file): void
    {
        $isSvg = strtolower((string) $file->extension) === 'svg' || str_contains(strtolower((string) $file->mime_type), 'svg');
        $sensitiveCategories = ['backup', 'restore_log', 'bukti_pembayaran_langganan'];

        if ($file->visibility === 'public' && !$isSvg && !in_array($file->category, $sensitiveCategories, true)) {
            return;
        }

        $user = $request->user();
        if (!$user || $user->isGuest() || !$user->hasVerifiedEmail() || !$user->isActiveAccount() || !$user->isSubscriptionActive()) {
            abort(403, 'Akses ditolak.');
        }

        if ($user->isSuperAdmin()) {
            return;
        }

        $unitId = $user->getCachedUnitSppg()?->id;
        if (!$unitId || $file->unit_sppg_id === null || (int) $file->unit_sppg_id !== (int) $unitId) {
            abort(403, 'Berkas ini bukan milik Unit SPPG Anda.');
        }

        if ($file->category === 'bukti_pembayaran_langganan') {
            abort(403, 'Bukti pembayaran hanya dapat diakses melalui endpoint langganan terotorisasi.');
        }

        if (in_array($file->category, ['backup', 'restore_log'], true) && !\App\Services\HakAksesService::can($user, 'cadangkan_pulihkan', 'view')) {
            abort(403, 'Akun Anda tidak memiliki izin untuk mengakses berkas cadangan & pemulihan.');
        }

        if ($file->fileable_type === Surat::class && $file->fileable_id) {
            $surat = Surat::where('unit_sppg_id', $unitId)->find($file->fileable_id);
            if ($surat && $surat->sifat_surat === 'rahasia' && !$user->isAdministrator() && !$user->isMember() && (int) $surat->created_by !== (int) $user->id) {
                $assigned = $surat->disposisis()->where('ke_user_id', $user->id)->exists();
                if (!$assigned) {
                    abort(403, 'Surat ini bersifat rahasia dan tidak didisposisikan kepada Anda.');
                }
            }
        }
    }

    private function resolveAuthorizedFileable(string $modelClass, int $id, ?int $unitId, bool $isSuperAdmin): ?Model
    {
        $query = $modelClass::query()->whereKey($id);

        if (!$isSuperAdmin) {
            $scopeId = $unitId ?: -1;
            if ($modelClass === UnitSppg::class) {
                $query->where('id', $scopeId);
            } elseif ($modelClass === MutasiKeamananSerahTerima::class) {
                $query->whereHas('mutasi', fn($q) => $q->where('unit_sppg_id', $scopeId));
            } else {
                $query->where('unit_sppg_id', $scopeId);
            }
        }

        return $query->first();
    }
}
