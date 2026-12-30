<?php

namespace App\Http\Controllers;

use App\Models\KategoriKpm;
use App\Models\UnitSppg;
use App\Services\KategoriKpmExcelService;
use App\Support\MasterExcelHelper;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class KategoriKpmController extends Controller
{
    /**
     * Tampilkan daftar Kategori KPM beserta Pagu per Porsi.
     */
    public function index(Request $request): Response
    {
        $user = $request->user();
        $unitSppg = $user?->getCachedUnitSppg();
        $unitId = $unitSppg?->id;

        if (!$unitId) {
            abort(403, 'Unit SPPG aktif Anda tidak ditemukan.');
        }

        $memo = null;
        $resolve = function () use (&$memo, $unitId): array {
            if ($memo !== null) {
                return $memo;
            }
            $count = KategoriKpm::where('unit_sppg_id', $unitId)->count();
            if ($count === 0) {
                KategoriKpm::seedDefaults($unitId);
            }

            $kategoriList = KategoriKpm::where('unit_sppg_id', $unitId)
                ->orderBy('urutan', 'asc')
                ->orderBy('id', 'asc')
                ->get();

            $summary = [
                'total_kategori' => $kategoriList->count(),
                'total_pagu_8000' => $kategoriList->where('pagu_per_porsi', 8000)->count(),
                'total_pagu_10000' => $kategoriList->where('pagu_per_porsi', 10000)->count(),
                'total_aktif' => $kategoriList->where('status', 'Aktif')->count(),
                'rata_rata_pagu' => (int) round($kategoriList->avg('pagu_per_porsi') ?: 0),
            ];

            return $memo = ['kategoriList' => $kategoriList, 'summary' => $summary];
        };

        return Inertia::render('DataMaster/PenerimaManfaat/KategoriKpm', [
            'kategoriList' => Inertia::defer(fn () => $resolve()['kategoriList']),
            'summary' => Inertia::defer(fn () => $resolve()['summary']),
            'unitSppg' => $unitSppg,
        ]);
    }

    /**
     * Simpan kategori KPM baru.
     */
    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $unitSppg = $user?->getCachedUnitSppg();
        if (!$unitSppg) {
            abort(403, 'Unit SPPG aktif Anda tidak ditemukan.');
        }

        $validated = $request->validate([
            'nama' => ['required', 'string', 'max:255'],
            'pagu_per_porsi' => ['required', 'integer', 'min:0'],
            'jenis_porsi' => ['nullable', 'string', 'max:100'],
            'keterangan' => ['nullable', 'string', 'max:500'],
            'status' => ['nullable', 'string', 'in:Aktif,Nonaktif'],
        ], [
            'nama.required' => 'Nama Kategori KPM wajib diisi.',
            'pagu_per_porsi.required' => 'Pagu setiap porsi wajib diisi (angka).',
            'pagu_per_porsi.min' => 'Pagu porsi tidak boleh bernilai negatif.',
        ]);

        $maxUrutan = (int) KategoriKpm::where('unit_sppg_id', $unitSppg->id)->max('urutan');
        $validated['urutan'] = $maxUrutan + 1;
        $validated['unit_sppg_id'] = $unitSppg->id;
        $validated['status'] = $validated['status'] ?? 'Aktif';

        KategoriKpm::create($validated);

        return back()->with('success', "Kategori KPM '{$validated['nama']}' berhasil ditambahkan.");
    }

    /**
     * Update kategori KPM.
     */
    public function update(Request $request, $id): RedirectResponse
    {
        $user = $request->user();
        $unitSppg = $user?->getCachedUnitSppg();
        if (!$unitSppg) {
            abort(403, 'Unit SPPG aktif Anda tidak ditemukan.');
        }

        $kategori = KategoriKpm::where('unit_sppg_id', $unitSppg->id)->findOrFail($id);

        $validated = $request->validate([
            'nama' => ['required', 'string', 'max:255'],
            'pagu_per_porsi' => ['required', 'integer', 'min:0'],
            'jenis_porsi' => ['nullable', 'string', 'max:100'],
            'keterangan' => ['nullable', 'string', 'max:500'],
            'status' => ['nullable', 'string', 'in:Aktif,Nonaktif'],
        ], [
            'nama.required' => 'Nama Kategori KPM wajib diisi.',
            'pagu_per_porsi.required' => 'Pagu setiap porsi wajib diisi (angka).',
            'pagu_per_porsi.min' => 'Pagu porsi tidak boleh bernilai negatif.',
        ]);

        $kategori->update($validated);

        return back()->with('success', "Kategori KPM '{$kategori->nama}' berhasil diperbarui.");
    }

    /**
     * Hapus kategori KPM.
     */
    public function destroy(Request $request, $id): RedirectResponse
    {
        $user = $request->user();
        $unitSppg = $user?->getCachedUnitSppg();
        if (!$unitSppg) {
            abort(403, 'Unit SPPG aktif Anda tidak ditemukan.');
        }

        $kategori = KategoriKpm::where('unit_sppg_id', $unitSppg->id)->findOrFail($id);
        $nama = $kategori->nama;
        $kategori->delete();

        return back()->with('success', "Kategori KPM '{$nama}' berhasil dihapus.");
    }

    /**
     * Reset kategori KPM ke 11 default standar BGN.
     */
    public function resetDefaults(Request $request): RedirectResponse
    {
        $user = $request->user();
        $unitSppg = $user?->getCachedUnitSppg();
        $unitId = $unitSppg?->id;
        if (!$unitId) {
            abort(403, 'Unit SPPG aktif Anda tidak ditemukan.');
        }

        KategoriKpm::where('unit_sppg_id', $unitId)->delete();
        KategoriKpm::seedDefaults($unitId);

        return back()->with('success', 'Kategori KPM berhasil direset ke 11 kategori standar default BGN.');
    }

    public function downloadTemplate(Request $request, KategoriKpmExcelService $excelService): StreamedResponse|RedirectResponse
    {
        $unitSppg = $request->user()?->getCachedUnitSppg();
        if (!$unitSppg) {
            return back()->with('error', 'Data Unit SPPG tidak ditemukan.');
        }

        return MasterExcelHelper::streamSpreadsheet(
            $excelService->buildTemplateSpreadsheet($unitSppg),
            MasterExcelHelper::templateFileName('Kategori KPM')
        );
    }

    public function exportExcel(Request $request, KategoriKpmExcelService $excelService): StreamedResponse|RedirectResponse
    {
        $unitSppg = $request->user()?->getCachedUnitSppg();
        if (!$unitSppg) {
            return back()->with('error', 'Data Unit SPPG tidak ditemukan.');
        }

        $items = KategoriKpm::where('unit_sppg_id', $unitSppg->id)
            ->orderBy('urutan')
            ->orderBy('id')
            ->get();

        return MasterExcelHelper::streamSpreadsheet(
            $excelService->buildExportSpreadsheet($items, $unitSppg),
            MasterExcelHelper::exportFileName('Kategori KPM', $unitSppg)
        );
    }

    public function importExcel(Request $request, KategoriKpmExcelService $excelService): \Symfony\Component\HttpFoundation\Response
    {
        $unitSppg = $request->user()?->getCachedUnitSppg();
        if (!$unitSppg) {
            return $request->boolean('validate_only') || $request->expectsJson()
                ? response()->json(['valid' => false, 'message' => 'Data Unit SPPG tidak ditemukan.'], 422)
                : back()->with('error', 'Data Unit SPPG tidak ditemukan.');
        }

        return MasterExcelHelper::handleExcelImportRequest(
            $request,
            fn (array $validated, bool $dryRun) => $excelService->importFromPath(
                $validated['file']->getRealPath(),
                $unitSppg->id,
                (string) ($validated['mode'] ?? 'upsert'),
                $dryRun
            ),
            fn (array $res) => "Import Kategori KPM selesai: {$res['created']} ditambahkan, {$res['updated']} diperbarui" . ($res['skipped'] > 0 ? ", {$res['skipped']} dilewati" : '') . '.'
        );
    }
}
