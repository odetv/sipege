<?php

namespace App\Http\Controllers;

use App\Models\Periode;
use App\Models\UnitSppg;
use App\Models\WorkOrder;
use App\Services\PeriodeExcelService;
use App\Support\MasterExcelHelper;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PeriodeController extends Controller
{
    /**
     * Tampilkan daftar periode beserta summary cards.
     */
    public function index(Request $request): Response
    {
        $user = $request->user();
        $unitSppg = $user?->getCachedUnitSppg();
        $unitId = $unitSppg?->id;

        if (!$user?->isSuperAdmin() && !$unitId) {
            abort(403, 'Unit SPPG aktif Anda tidak ditemukan.');
        }

        $periodesQuery = Periode::query();
        if ($unitId) {
            $periodesQuery->where('unit_sppg_id', $unitId);
        }

        $periodes = $periodesQuery->orderBy('nomor_periode')->get()->map(function ($p) {
            return [
                'id'                    => $p->id,
                'nomor_periode'         => $p->nomor_periode,
                'mulai_hari_ke'         => (int) ($p->mulai_hari_ke ?? 1),
                'penyaluran_sebelumnya' => (int) ($p->penyaluran_sebelumnya ?? 0),
                'tanggal_mulai'         => $p->tanggal_mulai?->format('Y-m-d'),
                'tanggal_selesai'   => $p->tanggal_selesai?->format('Y-m-d'),
                'is_penyesuaian'    => (bool) $p->is_penyesuaian,
                'tampilkan_di_list' => (bool) $p->tampilkan_di_list,
                'keterangan'        => $p->keterangan,
                'status'            => $p->status,
            ];
        });

        $today        = Carbon::today();
        $aktif        = $periodes->firstWhere('status', 'aktif');
        $periodeAwal  = $periodes->first();

        // Hari sejak operasional dimulai = selisih dari tanggal_operasional unit SPPG atau tanggal_mulai Periode 1 ke hari ini
        $tglAwal = $unitSppg?->tanggal_operasional 
            ? $unitSppg->tanggal_operasional->format('Y-m-d') 
            : ($periodeAwal ? $periodeAwal['tanggal_mulai'] : null);

        $hariSejak = $tglAwal
            ? Carbon::parse($tglAwal)->diffInDays($today)
            : 0;

        // Cari periode aplikasi pertama (periode pertama yang bukan penyesuaian lampau)
        $periodeMulaiAplikasi = $periodes->firstWhere('is_penyesuaian', false) ?? $periodeAwal;

        // Hitung total penyaluran MBG: riwayat sebelum pakai web + jumlah hari distribusi riil di web
        $penyesuaianAwal = $periodes->firstWhere('is_penyesuaian', true) ?? $periodeAwal;
        $penyaluranSebelumnya = $penyesuaianAwal
            ? ((int) ($penyesuaianAwal['penyaluran_sebelumnya'] ?? 0) > 0
                ? (int) $penyesuaianAwal['penyaluran_sebelumnya']
                : max(0, ((int) ($penyesuaianAwal['mulai_hari_ke'] ?? 1)) - 1))
            : 0;

        $penyaluranDiAplikasi = 0;
        if ($unitId) {
            $penyaluranDiAplikasi = (int) WorkOrder::where('unit_sppg_id', $unitId)
                ->whereDate('tanggal_distribusi', '<=', $today->toDateString())
                ->where(function ($q) {
                    $q->whereRaw('(COALESCE(total_pm, 0) > 0 OR (COALESCE(total_pk, 0) + COALESCE(total_pb, 0)) > 0)')
                      ->orWhereHas('kelompoks', fn ($kq) => $kq->where('is_menerima', true));
                })
                ->where(function ($q) {
                    $q->whereNull('status')->orWhereNotIn('status', ['Dibatalkan', 'Ditolak']);
                })
                ->distinct('tanggal_distribusi')
                ->count('tanggal_distribusi');
        }

        $summary = [
            'periode_berlalu'        => $periodes->where('status', 'selesai')->count(),
            'periode_aktif'          => $aktif ? "Periode {$aktif['nomor_periode']}" : '—',
            'tgl_awal_program'       => $tglAwal,
            'hari_sejak_awal'        => (int) $hariSejak,
            'total_periode'          => $periodes->count(),
            'total_penyesuaian'      => $periodes->where('is_penyesuaian', true)->count(),
            'total_tampil_list'      => $periodes->where('tampilkan_di_list', true)->count(),
            'nomor_periode_aplikasi' => $periodeMulaiAplikasi ? $periodeMulaiAplikasi['nomor_periode'] : 1,
            'lampau_tampil_count'    => $periodes->where('is_penyesuaian', true)->where('tampilkan_di_list', true)->count(),
            'penyaluran_sebelumnya'  => $penyaluranSebelumnya,
            'penyaluran_di_aplikasi' => $penyaluranDiAplikasi,
            'total_penyaluran_mbg'   => $penyaluranSebelumnya + $penyaluranDiAplikasi,
        ];

        return Inertia::render('DataMaster/Periode/Index', [
            'periodes' => $periodes,
            'summary'  => $summary,
            'unitSppg' => $unitSppg ? $unitSppg->only(['id', 'nama', 'tanggal_operasional']) : null,
        ]);
    }

    /**
     * Simpan periode baru — nomor_periode otomatis (max + 1).
     */
    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $unitSppg = $user?->getCachedUnitSppg();
        $unitId = $unitSppg?->id;

        if (!$unitId) {
            abort(403, 'Unit SPPG aktif Anda tidak ditemukan.');
        }

        $validated = $request->validate([
            'tanggal_mulai'     => 'required|date',
            'tanggal_selesai'   => 'required|date|after_or_equal:tanggal_mulai',
            'is_penyesuaian'    => 'nullable|boolean',
            'tampilkan_di_list' => 'nullable|boolean',
            'keterangan'        => 'nullable|string|max:255',
        ], [
            'tanggal_selesai.after_or_equal' => 'Tanggal selesai harus sama atau setelah tanggal mulai.',
        ]);

        // Cek tumpang tindih dengan periode yang sudah ada milik tenant ini
        $overlap = Periode::where('unit_sppg_id', $unitId)
            ->where(function ($query) use ($validated) {
                $query->where('tanggal_mulai', '<=', $validated['tanggal_selesai'])
                      ->where('tanggal_selesai', '>=', $validated['tanggal_mulai']);
            })->first();

        if ($overlap) {
            return back()->withErrors([
                'tanggal_mulai' => "Rentang tanggal bertabrakan dengan Periode {$overlap->nomor_periode} (" .
                    \App\Support\WitaDateFormatter::date($overlap->tanggal_mulai) . " – " . \App\Support\WitaDateFormatter::date($overlap->tanggal_selesai) . ").",
            ]);
        }

        $nextNomor = (Periode::where('unit_sppg_id', $unitId)->max('nomor_periode') ?? 0) + 1;
        $validated['unit_sppg_id'] = $unitId;
        $validated['nomor_periode'] = $nextNomor;
        $validated['is_penyesuaian'] = $validated['is_penyesuaian'] ?? false;
        $validated['tampilkan_di_list'] = $validated['tampilkan_di_list'] ?? true;

        Periode::create($validated);

        return back()->with('success', "Periode {$nextNomor} berhasil ditambahkan.");
    }

    /**
     * Update tanggal & status visibilitas periode.
     */
    public function update(Request $request, Periode $periode): RedirectResponse
    {
        $user = $request->user();
        $unitSppg = $user?->getCachedUnitSppg();
        $unitId = $unitSppg?->id;

        if (!$user?->isSuperAdmin() && (!$unitId || (int) $periode->unit_sppg_id !== (int) $unitId)) {
            abort(403, 'Anda tidak memiliki izin mengubah periode milik Unit SPPG lain.');
        }

        $validated = $request->validate([
            'tanggal_mulai'     => 'required|date',
            'tanggal_selesai'   => 'required|date|after_or_equal:tanggal_mulai',
            'is_penyesuaian'    => 'nullable|boolean',
            'tampilkan_di_list' => 'nullable|boolean',
            'keterangan'        => 'nullable|string|max:255',
        ], [
            'tanggal_selesai.after_or_equal' => 'Tanggal selesai harus sama atau setelah tanggal mulai.',
        ]);

        // Cek tumpang tindih dengan periode lain milik tenant ini
        $scopeUnitId = $periode->unit_sppg_id ?: $unitId;
        $overlap = Periode::where('unit_sppg_id', $scopeUnitId)
            ->where('id', '!=', $periode->id)
            ->where(function ($query) use ($validated) {
                $query->where('tanggal_mulai', '<=', $validated['tanggal_selesai'])
                      ->where('tanggal_selesai', '>=', $validated['tanggal_mulai']);
            })->first();

        if ($overlap) {
            return back()->withErrors([
                'tanggal_mulai' => "Rentang tanggal bertabrakan dengan Periode {$overlap->nomor_periode} (" .
                    \App\Support\WitaDateFormatter::date($overlap->tanggal_mulai) . " – " . \App\Support\WitaDateFormatter::date($overlap->tanggal_selesai) . ").",
            ]);
        }

        $periode->update($validated);

        return back()->with('success', "Periode {$periode->nomor_periode} berhasil diperbarui.");
    }

    /**
     * Hapus periode.
     */
    public function destroy(Request $request, Periode $periode): RedirectResponse
    {
        $user = $request->user();
        $unitId = $user?->getCachedUnitSppg()?->id;

        if (!$user?->isSuperAdmin() && (!$unitId || (int) $periode->unit_sppg_id !== (int) $unitId)) {
            abort(403, 'Anda tidak memiliki izin menghapus periode milik Unit SPPG lain.');
        }

        $nomor = $periode->nomor_periode;
        $periode->delete();

        return back()->with('success', "Periode {$nomor} berhasil dihapus.");
    }

    /**
     * Fitur Penyesuaian Periode Awal / Lampau.
     * Menyesuaikan urutan periode awal, rentang tanggal awal (mulai & selesai),
     * serta preferensi tampil/sembunyi di list/dropdown.
     * Periode normal lainnya tetap terjaga dan tidak diubah menjadi penyesuaian lampau.
     */
    public function penyesuaian(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'nomor_periode'         => 'required|integer|min:1',
            'penyaluran_sebelumnya' => 'required|integer|min:0',
            'tanggal_mulai'         => 'required|date',
            'tanggal_selesai'       => 'required|date|after_or_equal:tanggal_mulai',
            'tampilkan_di_list'     => 'required|boolean',
            'keterangan'            => 'nullable|string|max:255',
        ], [
            'nomor_periode.required'         => 'Urutan nomor periode awal wajib diisi.',
            'nomor_periode.min'              => 'Urutan nomor periode minimal 1.',
            'penyaluran_sebelumnya.required' => 'Total penyaluran MBG sebelum pakai web wajib diisi.',
            'penyaluran_sebelumnya.integer'  => 'Total penyaluran MBG harus berupa angka.',
            'penyaluran_sebelumnya.min'      => 'Total penyaluran MBG minimal 0.',
            'tanggal_mulai.required'         => 'Tanggal mulai periode awal wajib diisi.',
            'tanggal_selesai.required'       => 'Tanggal selesai periode awal wajib diisi.',
            'tanggal_selesai.after_or_equal' => 'Tanggal selesai harus sama atau setelah tanggal mulai.',
        ]);

        $user = $request->user();
        $unitSppg = $user?->getCachedUnitSppg();
        $unitId = $unitSppg?->id;

        if (!$unitId) {
            abort(403, 'Unit SPPG aktif Anda tidak ditemukan.');
        }

        $nomorPeriode = (int) $validated['nomor_periode'];
        $penyaluranSebelumnya = (int) $validated['penyaluran_sebelumnya'];
        $mulaiHariKe = $penyaluranSebelumnya + 1;
        $tglMulai = Carbon::parse($validated['tanggal_mulai']);
        $tglSelesai = Carbon::parse($validated['tanggal_selesai']);
        $tampilkanDiList = (bool) $validated['tampilkan_di_list'];
        $keterangan = !empty(trim($validated['keterangan'] ?? ''))
            ? trim($validated['keterangan'])
            : "Penyesuaian periode awal sebelum penggunaan aplikasi";

        // Cek apakah ada periode lain milik tenant ini yang tanggalnya bertabrakan
        $existingPeriode = Periode::where('unit_sppg_id', $unitId)
            ->where('nomor_periode', $nomorPeriode)->first();

        $overlap = Periode::where('unit_sppg_id', $unitId)
            ->when($existingPeriode, function ($q) use ($existingPeriode) {
                return $q->where('id', '!=', $existingPeriode->id);
            }, function ($q) use ($nomorPeriode) {
                return $q->where('nomor_periode', '!=', $nomorPeriode);
            })
            ->where(function ($query) use ($validated) {
                $query->where('tanggal_mulai', '<=', $validated['tanggal_selesai'])
                      ->where('tanggal_selesai', '>=', $validated['tanggal_mulai']);
            })->first();

        if ($overlap) {
            return back()->withErrors([
                'tanggal_mulai' => "Rentang tanggal bertabrakan dengan Periode {$overlap->nomor_periode} (" .
                    \App\Support\WitaDateFormatter::date($overlap->tanggal_mulai) . " – " . \App\Support\WitaDateFormatter::date($overlap->tanggal_selesai) . ").",
            ]);
        }

        // Buat atau perbarui periode penyesuaian khusus ini saja
        if ($existingPeriode) {
            $existingPeriode->update([
                'mulai_hari_ke'         => $mulaiHariKe,
                'penyaluran_sebelumnya' => $penyaluranSebelumnya,
                'tanggal_mulai'         => $tglMulai->toDateString(),
                'tanggal_selesai'       => $tglSelesai->toDateString(),
                'is_penyesuaian'        => true,
                'tampilkan_di_list'     => $tampilkanDiList,
                'keterangan'            => $keterangan,
            ]);
        } else {
            Periode::create([
                'unit_sppg_id'          => $unitId,
                'nomor_periode'         => $nomorPeriode,
                'mulai_hari_ke'         => $mulaiHariKe,
                'penyaluran_sebelumnya' => $penyaluranSebelumnya,
                'tanggal_mulai'         => $tglMulai->toDateString(),
                'tanggal_selesai'       => $tglSelesai->toDateString(),
                'is_penyesuaian'        => true,
                'tampilkan_di_list'     => $tampilkanDiList,
                'keterangan'            => $keterangan,
            ]);
        }

        // Sinkronkan tanggal operasional unit SPPG jika periode ini adalah tanggal paling awal
        $minTanggal = Periode::where('unit_sppg_id', $unitId)->min('tanggal_mulai');
        if ($minTanggal && $unitSppg) {
            $unitSppg->update(['tanggal_operasional' => $minTanggal]);
        }

        $statusList = $tampilkanDiList ? 'dimunculkan di daftar pilihan periode' : 'disembunyikan dari daftar pilihan periode';
        return back()->with('success', "Penyesuaian Periode {$nomorPeriode} (" . \App\Support\WitaDateFormatter::date($tglMulai) . " – " . \App\Support\WitaDateFormatter::date($tglSelesai) . ") berhasil disimpan dan {$statusList}. Periode normal lainnya tetap terjaga normal.");
    }

    /**
     * Toggle cepat visibilitas periode di list/dropdown aplikasi.
     */
    public function toggleVisibility(Request $request, Periode $periode): RedirectResponse
    {
        $user = $request->user();
        $unitId = $user?->getCachedUnitSppg()?->id;

        if (!$user?->isSuperAdmin() && (!$unitId || (int) $periode->unit_sppg_id !== (int) $unitId)) {
            abort(403, 'Anda tidak memiliki izin mengubah visibilitas periode milik Unit SPPG lain.');
        }

        $newStatus = !$periode->tampilkan_di_list;
        $periode->update(['tampilkan_di_list' => $newStatus]);

        $status = $newStatus ? 'dimunculkan di' : 'disembunyikan dari';
        return back()->with('success', "Periode {$periode->nomor_periode} sekarang {$status} list pilihan periode.");
    }

    public function downloadTemplate(Request $request, PeriodeExcelService $excelService): StreamedResponse|RedirectResponse
    {
        $unitSppg = $request->user()?->getCachedUnitSppg();
        if (!$unitSppg) {
            return back()->with('error', 'Unit SPPG tidak ditemukan.');
        }

        return MasterExcelHelper::streamSpreadsheet(
            $excelService->buildTemplateSpreadsheet($unitSppg),
            MasterExcelHelper::templateFileName('Periode')
        );
    }

    public function exportExcel(Request $request, PeriodeExcelService $excelService): StreamedResponse|RedirectResponse
    {
        $unitSppg = $request->user()?->getCachedUnitSppg();
        if (!$unitSppg) {
            return back()->with('error', 'Unit SPPG tidak ditemukan.');
        }

        $periodes = Periode::where('unit_sppg_id', $unitSppg->id)
            ->orderBy('nomor_periode', 'asc')
            ->get();

        return MasterExcelHelper::streamSpreadsheet(
            $excelService->buildExportSpreadsheet($periodes, $unitSppg),
            MasterExcelHelper::exportFileName('Periode', $unitSppg)
        );
    }

    public function importExcel(Request $request, PeriodeExcelService $excelService): \Symfony\Component\HttpFoundation\Response
    {
        $unitSppg = $request->user()?->getCachedUnitSppg();
        if (!$unitSppg) {
            return $request->boolean('validate_only') || $request->expectsJson()
                ? response()->json(['valid' => false, 'message' => 'Unit SPPG tidak ditemukan.'], 422)
                : back()->with('error', 'Unit SPPG tidak ditemukan.');
        }

        return MasterExcelHelper::handleExcelImportRequest(
            $request,
            fn (array $validated, bool $dryRun) => $excelService->importFromPath(
                $validated['file']->getRealPath(),
                $unitSppg->id,
                (string) ($validated['mode'] ?? 'upsert'),
                $dryRun
            ),
            fn (array $res) => "Import Data Periode selesai: {$res['created']} ditambahkan, {$res['updated']} diperbarui" . ($res['skipped'] > 0 ? ", {$res['skipped']} dilewati" : '') . '.'
        );
    }
}
