<?php

namespace App\Http\Controllers;

use App\Models\Supplier;
use App\Services\MasterHistoryService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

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

        $suppliers = [];
        $summary = [
            'total_supplier' => 0,
            'total_aktif' => 0,
            'total_nonaktif' => 0,
            'total_kdmp_koperasi' => 0,
            'total_umkm' => 0,
            'total_komoditas' => 0,
        ];

        if ($unitSppg) {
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
        }

        return Inertia::render('Supplier/Index', [
            'suppliers' => $suppliers,
            'summary' => $summary,
            'unitSppg' => $unitSppg,
            'asOfDate' => $asOfDate,
        ]);
    }

    /**
     * Validasi atribut supplier untuk store dan update secara seragam.
     */
    private function validateSupplierPayload(Request $request, bool $isUpdate = false): array
    {
        $rules = [
            'is_aktif' => ['nullable', 'boolean'],
            'jenis_supplier' => ['required', 'string', 'in:KDMP,Koperasi,Bumdes,Bumdesma,UMKM,UD,CV,PT,Lainnya'],
            'nama_usaha' => ['required', 'string', 'max:255'],
            'nama_pemilik' => ['nullable', 'string', 'max:255'],
            'no_telp' => ['nullable', 'string', 'regex:/^[0-9]+$/', 'max:30'],
            'nib' => ['required', 'string', 'regex:/^[0-9]+$/', 'max:50'],
            'nama_sesuai_nib' => ['required', 'string', 'max:255'],
            'npwp' => ['required', 'string', 'regex:/^[0-9]+$/', 'max:50'],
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
            'nama_sesuai_nib.required' => 'Nama sesuai NIB wajib diisi.',
            'npwp.required' => 'NPWP wajib diisi.',
            'npwp.regex' => 'NPWP hanya boleh berisi angka.',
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

        return $validated;
    }

    /**
     * Menyimpan data supplier baru.
     */
    public function store(Request $request): RedirectResponse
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

        DB::transaction(function () use ($validated, $effectiveDate, $alasan, $user) {
            $supplier = Supplier::create($validated);
            MasterHistoryService::recordSupplierVersion($supplier, $effectiveDate, 'versioned', $alasan, $user->id);
        });

        return back()->with('success', 'Data Supplier Rekanan berhasil ditambahkan.');
    }

    /**
     * Memperbarui data supplier.
     */
    public function update(Request $request, $id): RedirectResponse
    {
        $user = $request->user();
        $unitSppg = $user?->getCachedUnitSppg();

        if (!$unitSppg) {
            return back()->with('error', 'Unit SPPG tidak ditemukan.');
        }

        $supplier = Supplier::where('unit_sppg_id', $unitSppg->id)->findOrFail($id);

        $validated = $this->validateSupplierPayload($request, true);

        $historyMode = $validated['history_mode'] ?? 'versioned';
        $effectiveDate = MasterHistoryService::normalizeDate($validated['berlaku_mulai'] ?? null);
        $alasan = trim((string) ($validated['alasan_perubahan'] ?? '')) ?: ($historyMode === 'typo' ? 'Koreksi salah ketik data supplier' : 'Pembaruan data supplier');
        unset($validated['history_mode'], $validated['berlaku_mulai'], $validated['alasan_perubahan']);

        if (array_key_exists('is_aktif', $validated)) {
            $validated['is_aktif'] = (bool) $validated['is_aktif'];
        } else {
            $validated['is_aktif'] = (bool) ($supplier->is_aktif ?? true);
        }

        DB::transaction(function () use ($supplier, $validated, $effectiveDate, $historyMode, $alasan, $user) {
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
}
