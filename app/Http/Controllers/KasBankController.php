<?php

namespace App\Http\Controllers;

use App\Models\KeuanganSaldoAwal;
use App\Models\RekeningBank;
use App\Services\KasBankExcelService;
use App\Support\MasterExcelHelper;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class KasBankController extends Controller
{
    /**
     * Halaman tunggal Kas & Bank SPPG (Rekening Bank + Saldo Awal dalam tab).
     */
    public function index(Request $request): Response
    {
        $requestedTab = $request->query('tab') === 'saldo-awal' ? 'saldo-awal' : 'rekening';
        return $this->renderUnifiedKasBank($request, $requestedTab);
    }

    /**
     * Alias kompatibilitas: Rekening Bank SPPG.
     */
    public function rekeningBank(Request $request): Response
    {
        return $this->renderUnifiedKasBank($request, 'rekening');
    }

    /**
     * Bangun response halaman terpadu Kas & Bank.
     */
    private function renderUnifiedKasBank(Request $request, string $activeTab = 'rekening'): Response
    {
        $user = $request->user();
        $unitSppg = $user?->getCachedUnitSppg();

        $memo = null;
        $resolve = function () use (&$memo, $unitSppg): array {
            if ($memo !== null) {
                return $memo;
            }

            $rekeningList = [];
            $saldoAwal = null;

            if ($unitSppg) {
                $rekeningList = RekeningBank::where('unit_sppg_id', $unitSppg->id)
                    ->orderBy('is_utama', 'desc')
                    ->orderBy('created_at', 'desc')
                    ->get();

                $saldoAwal = KeuanganSaldoAwal::where('unit_sppg_id', $unitSppg->id)->first();
            }

            return $memo = [
                'rekeningList' => $rekeningList,
                'saldoAwal' => $saldoAwal ? [
                    'id' => $saldoAwal->id,
                    'tanggal' => $saldoAwal->tanggal ? $saldoAwal->tanggal->format('Y-m-d') : null,
                    'nominal' => $saldoAwal->nominal,
                    'keterangan' => $saldoAwal->keterangan,
                    'is_locked' => $saldoAwal->is_locked,
                    'user_name' => $saldoAwal->user ? $saldoAwal->user->name : null,
                    'updated_at' => $saldoAwal->updated_at ? $saldoAwal->updated_at->toISOString() : null,
                ] : null,
            ];
        };

        return Inertia::render('KasBank/Index', [
            'unitSppg' => $unitSppg,
            'rekeningList' => Inertia::defer(fn () => $resolve()['rekeningList']),
            'saldoAwal' => Inertia::defer(fn () => $resolve()['saldoAwal']),
            'activeTab' => $activeTab,
        ]);
    }

    /**
     * Validasi payload rekening bank (hanya menggunakan Nomor Virtual Account / VA).
     */
    private function validateRekeningPayload(Request $request, bool $includeStatus = false): array
    {
        $rules = [
            'jenis_bank' => ['required', 'string', 'max:50'],
            'nama_bank_lainnya' => ['nullable', 'required_if:jenis_bank,Lainnya', 'string', 'max:100'],
            'nama_rekening' => ['required', 'string', 'max:255'],
            'nomor_virtual_account' => ['required', 'string', 'regex:/^[0-9]+$/', 'max:50'],
            'kantor_cabang' => ['required', 'string', 'max:100'],
            'is_utama' => ['nullable', 'boolean'],
        ];

        if ($includeStatus) {
            $rules['status_aktif'] = ['nullable', 'boolean'];
        }

        return $request->validate($rules, [
            'jenis_bank.required' => 'Jenis bank wajib dipilih.',
            'nama_bank_lainnya.required_if' => 'Nama bank lainnya wajib diisi.',
            'nama_rekening.required' => 'Nama rekening wajib diisi.',
            'nomor_virtual_account.required' => 'Nomor Virtual Account (VA) wajib diisi.',
            'nomor_virtual_account.regex' => 'Nomor Virtual Account (VA) hanya boleh berisi angka.',
            'kantor_cabang.required' => 'Kantor cabang (KCP) wajib diisi.',
        ]);
    }

    /**
     * Simpan Rekening Bank Baru (maksimal 1 rekening per SPPG).
     */
    public function storeRekening(Request $request): RedirectResponse
    {
        $user = $request->user();
        $unitSppg = $user->getCachedUnitSppg();

        if (!$unitSppg) {
            return back()->with('error', 'Unit SPPG tidak ditemukan.');
        }

        if (RekeningBank::where('unit_sppg_id', $unitSppg->id)->exists()) {
            throw ValidationException::withMessages([
                'limit' => 'Setiap SPPG hanya dapat mengisi 1 rekening bank. Silakan ubah atau hapus rekening yang sudah ada.',
            ]);
        }

        $validated = $this->validateRekeningPayload($request, false);

        RekeningBank::create([
            'unit_sppg_id' => $unitSppg->id,
            'user_id' => $user->id,
            'jenis_bank' => trim($validated['jenis_bank']),
            'nama_bank_lainnya' => $validated['jenis_bank'] === 'Lainnya' ? trim((string) ($validated['nama_bank_lainnya'] ?? '')) : null,
            'nama_rekening' => trim($validated['nama_rekening']),
            'nomor_rekening' => trim($validated['nomor_virtual_account']),
            'nomor_virtual_account' => trim($validated['nomor_virtual_account']),
            'kantor_cabang' => trim($validated['kantor_cabang']),
            'keterangan' => null,
            'is_utama' => true,
            'status_aktif' => true,
        ]);

        return back()->with('success', 'Rekening bank berhasil disimpan.');
    }

    /**
     * Update Rekening Bank.
     */
    public function updateRekening(Request $request, $id): RedirectResponse
    {
        $user = $request->user();
        $unitSppg = $user->getCachedUnitSppg();

        if (!$unitSppg) {
            return back()->with('error', 'Unit SPPG tidak ditemukan.');
        }

        $rekening = RekeningBank::where('unit_sppg_id', $unitSppg->id)->findOrFail($id);

        $validated = $this->validateRekeningPayload($request, true);

        $rekening->update([
            'jenis_bank' => trim($validated['jenis_bank']),
            'nama_bank_lainnya' => $validated['jenis_bank'] === 'Lainnya' ? trim((string) ($validated['nama_bank_lainnya'] ?? '')) : null,
            'nama_rekening' => trim($validated['nama_rekening']),
            'nomor_rekening' => trim($validated['nomor_virtual_account']),
            'nomor_virtual_account' => trim($validated['nomor_virtual_account']),
            'kantor_cabang' => trim($validated['kantor_cabang']),
            'keterangan' => null,
            'is_utama' => true,
            'status_aktif' => $validated['status_aktif'] ?? $rekening->status_aktif,
        ]);

        return back()->with('success', 'Rekening bank berhasil diperbarui.');
    }

    /**
     * Hapus Rekening Bank.
     */
    public function destroyRekening(Request $request, $id): RedirectResponse
    {
        $user = $request->user();
        $unitSppg = $user->getCachedUnitSppg();

        if (!$unitSppg) {
            return back()->with('error', 'Unit SPPG tidak ditemukan.');
        }

        $rekening = RekeningBank::where('unit_sppg_id', $unitSppg->id)->findOrFail($id);
        $wasUtama = $rekening->is_utama;
        $rekening->delete();

        if ($wasUtama) {
            $next = RekeningBank::where('unit_sppg_id', $unitSppg->id)->first();
            if ($next) {
                $next->update(['is_utama' => true]);
            }
        }

        return back()->with('success', 'Rekening bank berhasil dihapus.');
    }

    /**
     * Tetapkan Rekening Utama.
     */
    public function setUtama(Request $request, $id): RedirectResponse
    {
        $user = $request->user();
        $unitSppg = $user->getCachedUnitSppg();

        if (!$unitSppg) {
            return back()->with('error', 'Unit SPPG tidak ditemukan.');
        }

        RekeningBank::where('unit_sppg_id', $unitSppg->id)->update(['is_utama' => false]);
        $rekening = RekeningBank::where('unit_sppg_id', $unitSppg->id)->findOrFail($id);
        $rekening->update(['is_utama' => true]);

        return back()->with('success', 'Rekening utama berhasil diperbarui.');
    }

    /**
     * Alias kompatibilitas: Saldo Awal Kas / Bank.
     */
    public function saldoAwal(Request $request): Response
    {
        return $this->renderUnifiedKasBank($request, 'saldo-awal');
    }

    public function downloadTemplate(Request $request, KasBankExcelService $excelService): StreamedResponse|RedirectResponse
    {
        $unitSppg = $request->user()?->getCachedUnitSppg();
        if (!$unitSppg) {
            return back()->with('error', 'Unit SPPG tidak ditemukan.');
        }

        return MasterExcelHelper::streamSpreadsheet(
            $excelService->buildTemplateSpreadsheet($unitSppg),
            'Template_Import_Kas_Bank_SIPEGE.xlsx'
        );
    }

    public function exportExcel(Request $request, KasBankExcelService $excelService): StreamedResponse|RedirectResponse
    {
        $unitSppg = $request->user()?->getCachedUnitSppg();
        if (!$unitSppg) {
            return back()->with('error', 'Unit SPPG tidak ditemukan.');
        }

        $rekeningList = RekeningBank::where('unit_sppg_id', $unitSppg->id)
            ->orderByDesc('is_utama')
            ->orderByDesc('id')
            ->get();
        $saldoAwal = KeuanganSaldoAwal::where('unit_sppg_id', $unitSppg->id)->first();

        $slug = Str::slug($unitSppg->nama ?: 'sppg', '_');
        $dateSuffix = Carbon::now('Asia/Makassar')->format('Y-m-d');

        return MasterExcelHelper::streamSpreadsheet(
            $excelService->buildExportSpreadsheet($rekeningList, $saldoAwal, $unitSppg),
            "Data_Kas_Bank_{$slug}_{$dateSuffix}.xlsx"
        );
    }

    public function importExcel(Request $request, KasBankExcelService $excelService): RedirectResponse
    {
        $user = $request->user();
        $unitSppg = $user?->getCachedUnitSppg();
        if (!$unitSppg) {
            return back()->with('error', 'Unit SPPG tidak ditemukan.');
        }

        $validated = $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,xls', 'max:5120'],
            'mode' => ['nullable', 'string', 'in:upsert,create_only'],
        ]);

        try {
            $res = $excelService->importFromPath(
                $request->file('file')->getRealPath(),
                $unitSppg->id,
                $user->id,
                $validated['mode'] ?? 'upsert'
            );
        } catch (\InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with(
            'success',
            "Import Kas & Bank selesai: {$res['rekening_created']} rekening ditambahkan, {$res['rekening_updated']} rekening diperbarui" . ($res['saldo_updated'] ? ', saldo awal disinkronkan.' : '.')
        );
    }
}

