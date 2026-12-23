<?php

namespace App\Http\Controllers;

use App\Models\Supplier;
use App\Models\TenantFile;
use App\Services\MasterHistoryService;
use App\Services\SupplierExcelService;
use App\Services\TenantFileService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SupplierController extends Controller
{
    /**
     * Menampilkan daftar seluruh supplier rekanan SPPG.
     */
    public function index(Request $request): Response
    {
        $user = $request->user();
        $unitSppg = $user?->getCachedUnitSppg();
        $asOfDate = $request->filled('tanggal') ? MasterHistoryService::normalizeDate($request->input('tanggal')) : null;

        $memo = null;
        $resolve = function () use (&$memo, $unitSppg, $asOfDate): array {
            if ($memo !== null) {
                return $memo;
            }

            $suppliers = [];
            $historyDates = [];
            $summary = [
                'total_supplier' => 0,
                'total_aktif' => 0,
                'total_nonaktif' => 0,
                'total_kdmp_koperasi' => 0,
                'total_umkm' => 0,
                'total_komoditas' => 0,
            ];

            if ($unitSppg) {
                $historyDates = MasterHistoryService::historyDateSummary(
                    \App\Models\SupplierHistory::class,
                    $unitSppg->id
                );
                if ($asOfDate) {
                    $poCounts = \App\Models\PurchaseOrder::where('unit_sppg_id', $unitSppg->id)
                        ->whereNotNull('supplier_id')
                        ->select('supplier_id', DB::raw('COUNT(*) as aggregate'))
                        ->groupBy('supplier_id')
                        ->pluck('aggregate', 'supplier_id');

                    $histGrouped = \App\Models\SupplierHistory::where('unit_sppg_id', $unitSppg->id)
                        ->with('changedByUser:id,nama')
                        ->orderByDesc('berlaku_mulai')
                        ->orderByDesc('id')
                        ->get()
                        ->groupBy('supplier_id');

                    $suppliers = MasterHistoryService::supplierAsOf($unitSppg->id, $asOfDate)
                        ->map(function ($s) use ($poCounts, $histGrouped) {
                            $s->setAttribute('purchase_orders_count', (int) ($poCounts[$s->id] ?? 0));
                            $s->setAttribute('histories', ($histGrouped[$s->id] ?? collect())->take(40)->values());
                            return $s;
                        });
                } else {
                    $suppliers = Supplier::where('unit_sppg_id', $unitSppg->id)
                        ->withCount('purchaseOrders')
                        ->with(['histories' => fn ($q) => $q->with('changedByUser:id,nama')->limit(40)])
                        ->orderBy('is_aktif', 'desc')
                        ->orderBy('created_at', 'desc')
                        ->get();
                }

                $aktifSuppliers = $suppliers->filter(fn ($s) => (bool) ($s->is_aktif ?? true));
                $allKomoditas = [];
                foreach ($aktifSuppliers as $s) {
                    if (is_array($s->komoditas)) {
                        foreach ($s->komoditas as $k) {
                            if (trim($k)) {
                                $allKomoditas[strtolower(trim($k))] = true;
                            }
                        }
                    }
                }

                $summary['total_supplier'] = $suppliers->count();
                $summary['total_aktif'] = $aktifSuppliers->count();
                $summary['total_nonaktif'] = $suppliers->count() - $aktifSuppliers->count();
                $summary['total_kdmp_koperasi'] = $aktifSuppliers->filter(function ($s) {
                    return in_array($s->jenis_supplier, ['KDMP', 'Koperasi', 'Bumdes', 'Bumdesma']);
                })->count();
                $summary['total_umkm'] = $aktifSuppliers->filter(function ($s) {
                    return $s->jenis_supplier === 'UMKM';
                })->count();
                $summary['total_komoditas'] = count($allKomoditas);

                $fileUuids = $suppliers
                    ->flatMap(fn ($s) => [$s->nib_file_uuid, $s->npwp_file_uuid])
                    ->filter()
                    ->unique()
                    ->values();

                $fileMetaMap = [];
                if ($fileUuids->isNotEmpty()) {
                    $files = TenantFile::whereIn('uuid', $fileUuids)->get([
                        'uuid',
                        'original_name',
                        'size_bytes',
                        'mime_type',
                        'created_at',
                    ]);
                    foreach ($files as $tf) {
                        $fileMetaMap[$tf->uuid] = [
                            'uuid' => $tf->uuid,
                            'original_name' => $tf->original_name,
                            'size_bytes' => (int) $tf->size_bytes,
                            'size_kb' => round(((int) $tf->size_bytes) / 1024, 1),
                            'stream_url' => route('files.stream', ['uuid' => $tf->uuid]),
                            'download_url' => route('files.download', ['uuid' => $tf->uuid]),
                        ];
                    }
                }

                $suppliers = $suppliers->map(function ($s) use ($fileMetaMap) {
                    $s->setAttribute('nib_file', $s->nib_file_uuid ? ($fileMetaMap[$s->nib_file_uuid] ?? null) : null);
                    $s->setAttribute('npwp_file', $s->npwp_file_uuid ? ($fileMetaMap[$s->npwp_file_uuid] ?? null) : null);
                    return $s;
                });
            }

            return $memo = [
                'suppliers' => $suppliers,
                'summary' => $summary,
                'historyDates' => $historyDates,
            ];
        };

        return Inertia::render('Supplier/Index', [
            'suppliers' => Inertia::defer(fn () => $resolve()['suppliers']),
            'summary' => Inertia::defer(fn () => $resolve()['summary']),
            'historyDates' => Inertia::defer(fn () => $resolve()['historyDates']),
            'unitSppg' => $unitSppg,
            'asOfDate' => $asOfDate,
        ]);
    }

    /**
     * Validasi atribut supplier untuk store dan update secara seragam.
     */
    private function validateSupplierPayload(Request $request, bool $isUpdate = false, ?Supplier $existing = null): array
    {
        $requireNibPdf = !$isUpdate || empty($existing?->nib_file_uuid);
        $requireNpwpPdf = !$isUpdate || empty($existing?->npwp_file_uuid);

        $rules = [
            'is_aktif' => ['nullable', 'boolean'],
            'jenis_supplier' => ['required', 'string', 'in:KDMP,Koperasi,Bumdes,Bumdesma,UMKM,UD,CV,PT,Lainnya'],
            'nama_usaha' => ['required', 'string', 'max:255'],
            'nama_pemilik' => ['nullable', 'string', 'max:255'],
            'no_telp' => ['nullable', 'string', 'regex:/^[0-9]+$/', 'max:30'],
            'nib' => ['required', 'string', 'regex:/^[0-9]+$/', 'max:50'],
            'nib_file' => [$requireNibPdf ? 'required' : 'nullable', 'file', 'mimes:pdf', 'max:1024'],
            'nama_sesuai_nib' => ['required', 'string', 'max:255'],
            'npwp' => ['required', 'string', 'regex:/^[0-9]+$/', 'max:50'],
            'npwp_file' => [$requireNpwpPdf ? 'required' : 'nullable', 'file', 'mimes:pdf', 'max:1024'],
            'nama_bank' => ['required', 'string', 'max:100'],
            'nomor_rekening' => ['required', 'string', 'regex:/^[0-9]+$/', 'max:50'],
            'nama_pemilik_rekening' => ['required', 'string', 'max:255'],
            'komoditas' => ['nullable', 'array'],
            'provinsi' => ['nullable', 'string', 'max:100'],
            'kabupaten' => ['nullable', 'string', 'max:100'],
            'kecamatan' => ['nullable', 'string', 'max:100'],
            'kelurahan' => ['nullable', 'string', 'max:100'],
            'alamat_lengkap' => ['nullable', 'string'],
            'kode_pos' => ['nullable', 'string', 'regex:/^[0-9]+$/', 'max:10'],
            'berlaku_mulai' => ['nullable', 'date'],
            'alasan_perubahan' => ['nullable', 'string', 'max:255'],
        ];

        if ($isUpdate) {
            $rules['history_mode'] = ['nullable', 'string', 'in:versioned,typo'];
        }

        $validated = $request->validate($rules, [
            'jenis_supplier.required' => 'Jenis supplier wajib dipilih.',
            'nama_usaha.required' => 'Nama dagang toko / usaha wajib diisi.',
            'no_telp.regex' => 'No. Telp / WhatsApp hanya boleh berisi angka.',
            'nib.required' => 'NIB wajib diisi.',
            'nib.regex' => 'NIB hanya boleh berisi angka.',
            'nib_file.required' => 'File PDF NIB wajib diunggah.',
            'nib_file.file' => 'File NIB tidak valid.',
            'nib_file.mimes' => 'File NIB harus berformat PDF (.pdf).',
            'nib_file.max' => 'Ukuran file PDF NIB maksimal 1 MB.',
            'nama_sesuai_nib.required' => 'Nama sesuai NIB wajib diisi.',
            'npwp.required' => 'NPWP wajib diisi.',
            'npwp.regex' => 'NPWP hanya boleh berisi angka.',
            'npwp_file.required' => 'File PDF NPWP wajib diunggah.',
            'npwp_file.file' => 'File NPWP tidak valid.',
            'npwp_file.mimes' => 'File NPWP harus berformat PDF (.pdf).',
            'npwp_file.max' => 'Ukuran file PDF NPWP maksimal 1 MB.',
            'nama_bank.required' => 'Nama bank wajib dipilih atau diisi.',
            'nomor_rekening.required' => 'Nomor rekening wajib diisi.',
            'nomor_rekening.regex' => 'Nomor rekening hanya boleh berisi angka.',
            'nama_pemilik_rekening.required' => 'Nama pemilik rekening wajib diisi.',
            'kode_pos.regex' => 'Kode pos hanya boleh berisi angka.',
        ]);

        foreach (['nama_usaha', 'nib', 'nama_sesuai_nib', 'npwp', 'nama_bank', 'nomor_rekening', 'nama_pemilik_rekening'] as $field) {
            if (isset($validated[$field]) && is_string($validated[$field])) {
                $validated[$field] = trim($validated[$field]);
            }
        }

        unset($validated['nib_file'], $validated['npwp_file']);

        return $validated;
    }

    /**
     * Simpan file PDF legalitas supplier ke storage tenant aktif (Lokal / Cloudflare R2).
     */
    private function storeLegalPdfForSupplier(
        Request $request,
        Supplier $supplier,
        string $inputKey,
        string $docType,
        int $unitId,
        ?int $userId,
        TenantFileService $fileService
    ): ?string {
        if (!$request->hasFile($inputKey)) {
            return null;
        }

        $record = $fileService->storeUploadedFile(
            $request->file($inputKey),
            'dokumen_supplier',
            [
                'unit_sppg_id' => $unitId,
                'uploaded_by' => $userId,
                'visibility' => 'private',
                'date_partition' => true,
                'optimize_image' => false,
                'fileable' => $supplier,
                'metadata' => [
                    'supplier_id' => $supplier->id,
                    'dokumen' => $docType,
                ],
            ]
        );

        return $record->uuid;
    }

    /**
     * Menyimpan data supplier baru.
     */
    public function store(Request $request, TenantFileService $fileService): RedirectResponse
    {
        $user = $request->user();
        $unitSppg = $user?->getCachedUnitSppg();

        if (!$unitSppg) {
            return back()->with('error', 'Unit SPPG tidak ditemukan.');
        }

        $validated = $this->validateSupplierPayload($request, false);

        $effectiveDate = MasterHistoryService::normalizeDate($validated['berlaku_mulai'] ?? null);
        $alasan = trim((string) ($validated['alasan_perubahan'] ?? '')) ?: 'Pendaftaran supplier rekanan baru';
        unset($validated['berlaku_mulai'], $validated['alasan_perubahan']);

        $validated['unit_sppg_id'] = $unitSppg->id;
        $validated['is_aktif'] = array_key_exists('is_aktif', $validated) ? (bool) $validated['is_aktif'] : true;

        DB::transaction(function () use ($request, $validated, $effectiveDate, $alasan, $user, $unitSppg, $fileService) {
            $supplier = Supplier::create($validated);

            $updates = [];
            if ($nibUuid = $this->storeLegalPdfForSupplier($request, $supplier, 'nib_file', 'nib', $unitSppg->id, $user->id, $fileService)) {
                $updates['nib_file_uuid'] = $nibUuid;
            }
            if ($npwpUuid = $this->storeLegalPdfForSupplier($request, $supplier, 'npwp_file', 'npwp', $unitSppg->id, $user->id, $fileService)) {
                $updates['npwp_file_uuid'] = $npwpUuid;
            }
            if (!empty($updates)) {
                $supplier->update($updates);
            }

            MasterHistoryService::recordSupplierVersion($supplier->fresh(), $effectiveDate, 'versioned', $alasan, $user->id);
        });

        return back()->with('success', 'Data Supplier Rekanan berhasil ditambahkan.');
    }

    /**
     * Memperbarui data supplier.
     */
    public function update(Request $request, $id, TenantFileService $fileService): RedirectResponse
    {
        $user = $request->user();
        $unitSppg = $user?->getCachedUnitSppg();

        if (!$unitSppg) {
            return back()->with('error', 'Unit SPPG tidak ditemukan.');
        }

        $supplier = Supplier::where('unit_sppg_id', $unitSppg->id)->findOrFail($id);

        $validated = $this->validateSupplierPayload($request, true, $supplier);

        $historyMode = $validated['history_mode'] ?? 'versioned';
        $effectiveDate = MasterHistoryService::normalizeDate($validated['berlaku_mulai'] ?? null);
        $alasan = trim((string) ($validated['alasan_perubahan'] ?? '')) ?: ($historyMode === 'typo' ? 'Koreksi salah ketik data supplier' : 'Pembaruan data supplier');
        unset($validated['history_mode'], $validated['berlaku_mulai'], $validated['alasan_perubahan']);

        if (array_key_exists('is_aktif', $validated)) {
            $validated['is_aktif'] = (bool) $validated['is_aktif'];
        } else {
            $validated['is_aktif'] = (bool) ($supplier->is_aktif ?? true);
        }

        DB::transaction(function () use ($request, $supplier, $validated, $effectiveDate, $historyMode, $alasan, $user, $unitSppg, $fileService) {
            if ($nibUuid = $this->storeLegalPdfForSupplier($request, $supplier, 'nib_file', 'nib', $unitSppg->id, $user->id, $fileService)) {
                $validated['nib_file_uuid'] = $nibUuid;
            }
            if ($npwpUuid = $this->storeLegalPdfForSupplier($request, $supplier, 'npwp_file', 'npwp', $unitSppg->id, $user->id, $fileService)) {
                $validated['npwp_file_uuid'] = $npwpUuid;
            }

            $supplier->update($validated);
            MasterHistoryService::recordSupplierVersion($supplier->fresh(), $effectiveDate, $historyMode, $alasan, $user->id);
        });

        return back()->with('success', 'Data Supplier Rekanan berhasil diperbarui (riwayat tanggal efektif terjaga).');
    }

    /**
     * Mengaktifkan / menonaktifkan supplier rekanan dengan pencatatan histori per tanggal.
     */
    public function toggleStatus(Request $request, $id): RedirectResponse
    {
        $user = $request->user();
        $unitSppg = $user?->getCachedUnitSppg();

        if (!$unitSppg) {
            return back()->with('error', 'Unit SPPG tidak ditemukan.');
        }

        $supplier = Supplier::where('unit_sppg_id', $unitSppg->id)->findOrFail($id);
        $newStatus = !(bool) ($supplier->is_aktif ?? true);
        $effectiveDate = MasterHistoryService::normalizeDate($request->input('berlaku_mulai'));
        $alasan = trim((string) $request->input('alasan_perubahan', '')) ?: ($newStatus ? 'Supplier diaktifkan kembali' : 'Supplier dinonaktifkan');

        DB::transaction(function () use ($supplier, $newStatus, $effectiveDate, $alasan, $user) {
            $supplier->update(['is_aktif' => $newStatus]);
            MasterHistoryService::recordSupplierVersion($supplier->fresh(), $effectiveDate, 'versioned', $alasan, $user->id);
        });

        return back()->with('success', "Status supplier {$supplier->nama_usaha} berhasil diubah.");
    }

    /**
     * Mengarsipkan data supplier (soft delete + riwayat nonaktif agar histori PO/Transaksi tetap utuh).
     */
    public function destroy(Request $request, $id): RedirectResponse
    {
        $user = $request->user();
        $unitSppg = $user?->getCachedUnitSppg();

        if (!$unitSppg) {
            return back()->with('error', 'Unit SPPG tidak ditemukan.');
        }

        $supplier = Supplier::where('unit_sppg_id', $unitSppg->id)->findOrFail($id);
        $effectiveDate = MasterHistoryService::normalizeDate($request->input('berlaku_mulai'));

        DB::transaction(function () use ($supplier, $effectiveDate, $user) {
            $supplier->update(['is_aktif' => false]);
            MasterHistoryService::recordSupplierVersion(
                $supplier->fresh(),
                $effectiveDate,
                'versioned',
                'Diarsipkan / Dinonaktifkan dari daftar aktif',
                $user->id
            );
            $supplier->delete();
        });

        return back()->with('success', 'Data Supplier berhasil diarsipkan (jejak histori transaksi lama tetap terjaga).');
    }

    /**
     * Download Template Excel pakem import supplier sesuai contoh data-supplier.xlsx.
     */
    public function downloadTemplate(Request $request, SupplierExcelService $excelService): StreamedResponse|RedirectResponse
    {
        $user = $request->user();
        $unitSppg = $user?->getCachedUnitSppg();

        if (!$unitSppg) {
            return back()->with('error', 'Unit SPPG tidak ditemukan.');
        }

        $spreadsheet = $excelService->buildTemplateSpreadsheet($unitSppg);
        $fileName = 'Template_Import_Supplier_SIPEGE.xlsx';

        return response()->streamDownload(function () use ($spreadsheet) {
            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
        }, $fileName, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'max-age=0',
        ]);
    }

    /**
     * Download / Export seluruh data supplier SPPG ke format Excel pakem (.xlsx).
     */
    public function exportExcel(Request $request, SupplierExcelService $excelService): StreamedResponse|RedirectResponse
    {
        $user = $request->user();
        $unitSppg = $user?->getCachedUnitSppg();

        if (!$unitSppg) {
            return back()->with('error', 'Unit SPPG tidak ditemukan.');
        }

        $asOfDate = $request->filled('tanggal') ? MasterHistoryService::normalizeDate($request->input('tanggal')) : null;
        if ($asOfDate) {
            $suppliers = MasterHistoryService::supplierAsOf($unitSppg->id, $asOfDate);
        } else {
            $suppliers = Supplier::where('unit_sppg_id', $unitSppg->id)
                ->orderBy('is_aktif', 'desc')
                ->orderBy('id', 'asc')
                ->get();
        }

        $spreadsheet = $excelService->buildExportSpreadsheet($suppliers, $unitSppg);
        $slugSppg = Str::slug($unitSppg->nama ?: 'sppg', '_');
        $dateSuffix = Carbon::now('Asia/Makassar')->format('Y-m-d');
        $fileName = "Data_Supplier_{$slugSppg}_{$dateSuffix}.xlsx";

        return response()->streamDownload(function () use ($spreadsheet) {
            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
        }, $fileName, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'max-age=0',
        ]);
    }

    /**
     * Import & sinkronisasi data supplier dari file Excel (.xlsx / .xls).
     */
    public function importExcel(Request $request, SupplierExcelService $excelService): RedirectResponse
    {
        $user = $request->user();
        $unitSppg = $user?->getCachedUnitSppg();

        if (!$unitSppg) {
            return back()->with('error', 'Unit SPPG tidak ditemukan.');
        }

        $validated = $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,xls', 'max:5120'],
            'mode' => ['nullable', 'string', 'in:upsert,create_only'],
            'berlaku_mulai' => ['nullable', 'date'],
            'alasan_perubahan' => ['nullable', 'string', 'max:255'],
        ], [
            'file.required' => 'File Excel (.xlsx atau .xls) wajib dipilih.',
            'file.file' => 'File Excel yang diunggah tidak valid.',
            'file.mimes' => 'Format file harus Excel (.xlsx atau .xls).',
            'file.max' => 'Ukuran file Excel maksimal 5 MB.',
        ]);

        try {
            $result = $excelService->importFromPath(
                $request->file('file')->getRealPath(),
                $unitSppg->id,
                $user->id,
                $validated['berlaku_mulai'] ?? null,
                $validated['mode'] ?? 'upsert',
                $validated['alasan_perubahan'] ?? null
            );
        } catch (\InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Gagal memproses file Excel supplier: ' . $e->getMessage());
            return back()->with('error', 'Gagal memproses file Excel supplier. Pastikan format template sesuai.');
        }

        if ($result['total_processed'] === 0) {
            return back()->with('error', 'Tidak ada baris supplier yang valid untuk diimpor dari file Excel tersebut.');
        }

        $msgParts = [];
        if ($result['updated'] > 0) {
            $msgParts[] = "{$result['updated']} supplier diperbarui";
        }
        if ($result['created'] > 0) {
            $msgParts[] = "{$result['created']} supplier baru ditambahkan";
        }
        if ($result['skipped'] > 0) {
            $msgParts[] = "{$result['skipped']} baris dilewati";
        }

        return back()->with('success', 'Import Excel selesai: ' . implode(', ', $msgParts) . '.');
    }
}
