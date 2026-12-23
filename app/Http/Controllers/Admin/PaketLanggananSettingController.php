<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\PaketLanggananService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class PaketLanggananSettingController extends Controller
{
    /**
     * Tampilkan halaman Pengaturan Paket Langganan untuk Admin Panel.
     */
    public function index(Request $request): Response
    {
        $currentUser = $request->user();
        abort_unless($currentUser?->isSuperAdmin(), 403, 'Hanya Superadmin yang dapat mengelola pengaturan paket langganan platform.');
        $config = PaketLanggananService::getConfig();
        $defaults = PaketLanggananService::getDefaults();

        $userBaseQuery = User::query();
        if (!$currentUser->isSuperAdmin()) {
            $unitId = $currentUser->unit_sppg_id ?? $currentUser->getCachedUnitSppg()?->id;
            if ($unitId) {
                $userBaseQuery->where('unit_sppg_id', $unitId);
            } else {
                $userBaseQuery->where('id', $currentUser->id);
            }
        }

        $packageCodes = [User::PAKET_FREE, User::PAKET_BASIC, User::PAKET_STANDART, User::PAKET_PRO];
        $packageStats = [];

        foreach ($packageCodes as $kode) {
            $q = (clone $userBaseQuery)->where('paket_langganan', $kode);
            $packageStats[$kode] = [
                'total' => (clone $q)->count(),
                'lunas_aktif' => (clone $q)
                    ->where('status_pembayaran', 'lunas')
                    ->where(function ($sub) {
                        $sub->whereNull('tgl_berakhir_langganan')
                            ->orWhere('tgl_berakhir_langganan', '>=', now());
                    })
                    ->count(),
                'menunggu' => (clone $q)->where('status_pembayaran', 'menunggu_pembayaran')->count(),
            ];
        }

        $summaryStats = [
            'total_pengguna' => (clone $userBaseQuery)->count(),
            'total_berlangganan_aktif' => (clone $userBaseQuery)
                ->where('status_pembayaran', 'lunas')
                ->where('role', '!=', User::ROLE_GUEST)
                ->where(function ($sub) {
                    $sub->whereNull('tgl_berakhir_langganan')
                        ->orWhere('tgl_berakhir_langganan', '>=', now());
                })
                ->count(),
            'menunggu_persetujuan' => (clone $userBaseQuery)
                ->where('status_pembayaran', 'menunggu_pembayaran')
                ->count(),
            'total_nominal_tercatat' => (float) (clone $userBaseQuery)
                ->where('status_pembayaran', 'lunas')
                ->sum(DB::raw('COALESCE(nominal_langganan, 0)')),
        ];

        return Inertia::render('Admin/Pengaturan/PaketLangganan', [
            'config' => $config,
            'defaults' => $defaults,
            'packageFeatures' => PaketLanggananService::getPackageFeatureMatrix(),
            'packageStats' => $packageStats,
            'summaryStats' => $summaryStats,
        ]);
    }

    /**
     * Simpan pembaruan konfigurasi paket langganan & rekening tujuan transfer.
     */
    public function update(Request $request): RedirectResponse
    {
        abort_unless($request->user()?->isSuperAdmin(), 403, 'Hanya Superadmin yang dapat mengubah konfigurasi paket langganan platform.');
        $validated = $request->validate([
            'pakets' => ['required', 'array'],
            'pakets.free' => ['required', 'array'],
            'pakets.free.nama' => ['required', 'string', 'max:60'],
            'pakets.free.badge' => ['nullable', 'string', 'max:40'],
            'pakets.free.is_active' => ['required', 'boolean'],
            'pakets.free.trial_days' => ['required', 'integer', 'min:1', 'max:30'],
            'pakets.free.keterangan' => ['required', 'string', 'max:300'],
            'pakets.free.fitur' => ['nullable', 'array', 'max:8'],
            'pakets.free.fitur.*' => ['nullable', 'string', 'max:140'],

            'pakets.basic' => ['required', 'array'],
            'pakets.basic.nama' => ['required', 'string', 'max:60'],
            'pakets.basic.badge' => ['nullable', 'string', 'max:40'],
            'pakets.basic.is_active' => ['required', 'boolean'],
            'pakets.basic.is_popular' => ['nullable', 'boolean'],
            'pakets.basic.harga_bulanan' => ['required', 'integer', 'min:0', 'max:100000000'],
            'pakets.basic.harga_tahunan' => ['required', 'integer', 'min:0', 'max:1000000000'],
            'pakets.basic.keterangan' => ['required', 'string', 'max:300'],
            'pakets.basic.fitur' => ['nullable', 'array', 'max:8'],
            'pakets.basic.fitur.*' => ['nullable', 'string', 'max:140'],

            'pakets.standart' => ['required', 'array'],
            'pakets.standart.nama' => ['required', 'string', 'max:60'],
            'pakets.standart.badge' => ['nullable', 'string', 'max:40'],
            'pakets.standart.is_active' => ['required', 'boolean'],
            'pakets.standart.is_popular' => ['nullable', 'boolean'],
            'pakets.standart.harga_bulanan' => ['required', 'integer', 'min:0', 'max:100000000'],
            'pakets.standart.harga_tahunan' => ['required', 'integer', 'min:0', 'max:1000000000'],
            'pakets.standart.keterangan' => ['required', 'string', 'max:300'],
            'pakets.standart.fitur' => ['nullable', 'array', 'max:8'],
            'pakets.standart.fitur.*' => ['nullable', 'string', 'max:140'],

            'pakets.pro' => ['required', 'array'],
            'pakets.pro.nama' => ['required', 'string', 'max:60'],
            'pakets.pro.badge' => ['nullable', 'string', 'max:40'],
            'pakets.pro.is_active' => ['required', 'boolean'],
            'pakets.pro.is_popular' => ['nullable', 'boolean'],
            'pakets.pro.harga_bulanan' => ['required', 'integer', 'min:0', 'max:100000000'],
            'pakets.pro.harga_tahunan' => ['required', 'integer', 'min:0', 'max:1000000000'],
            'pakets.pro.keterangan' => ['required', 'string', 'max:300'],
            'pakets.pro.fitur' => ['nullable', 'array', 'max:8'],
            'pakets.pro.fitur.*' => ['nullable', 'string', 'max:140'],

            'rekening' => ['required', 'array', 'min:1', 'max:5'],
            'rekening.*.bank' => ['required', 'string', 'max:30'],
            'rekening.*.nomor' => ['required', 'string', 'max:40'],
            'rekening.*.atas_nama' => ['required', 'string', 'max:100'],
            'rekening.*.is_active' => ['nullable', 'boolean'],
            'package_access' => ['nullable', 'array'],
        ], [
            'pakets.*.nama.required' => 'Nama paket wajib diisi.',
            'pakets.free.trial_days.min' => 'Durasi trial minimal 1 hari.',
            'pakets.free.trial_days.max' => 'Durasi trial maksimal 30 hari.',
            'pakets.*.harga_bulanan.required' => 'Tarif bulanan wajib diisi.',
            'pakets.*.harga_tahunan.required' => 'Tarif tahunan wajib diisi.',
            'rekening.required' => 'Minimal harus ada 1 rekening tujuan transfer.',
            'rekening.*.bank.required' => 'Nama bank wajib diisi.',
            'rekening.*.nomor.required' => 'Nomor rekening wajib diisi.',
            'rekening.*.atas_nama.required' => 'Nama pemilik rekening wajib diisi.',
        ]);

        // Pastikan minimal satu paket berbayar tetap aktif
        $anyPaidActive = !empty($validated['pakets']['basic']['is_active'])
            || !empty($validated['pakets']['standart']['is_active'])
            || !empty($validated['pakets']['pro']['is_active']);

        if (!$anyPaidActive) {
            return back()->with('error', 'Minimal satu paket berbayar (Basic, Standart, atau Pro) harus tetap aktif.');
        }

        // Pastikan minimal satu rekening aktif
        $anyActiveBank = collect($validated['rekening'])->contains(fn ($r) => (bool) ($r['is_active'] ?? true));
        if (!$anyActiveBank) {
            return back()->with('error', 'Minimal satu rekening tujuan transfer harus dalam status aktif.');
        }

        PaketLanggananService::saveConfig($validated);

        if (is_array($validated['package_access'] ?? null)) {
            PaketLanggananService::syncHakAksesFromPackageMatrix($validated['package_access']);
        }

        return back()->with('success', 'Pengaturan paket langganan, akses fitur, dan rekening transfer berhasil diperbarui.');
    }

    /**
     * Kembalikan pengaturan paket langganan & rekening ke nilai bawaan.
     */
    public function reset(Request $request): RedirectResponse
    {
        abort_unless($request->user()?->isSuperAdmin(), 403, 'Hanya Superadmin yang dapat mereset konfigurasi paket langganan platform.');
        PaketLanggananService::resetToDefault();
        PaketLanggananService::resetHakAksesPaketsToDefaults();

        return back()->with('success', 'Pengaturan paket langganan dikembalikan ke konfigurasi bawaan.');
    }

    /**
     * Ekspor seluruh konfigurasi paket langganan & rekening tujuan transfer dalam format JSON.
     */
    public function exportConfig(Request $request): SymfonyResponse
    {
        abort_unless($request->user()?->isSuperAdmin(), 403, 'Hanya Superadmin yang dapat mengekspor konfigurasi paket langganan platform.');
        $config = PaketLanggananService::getConfig();

        $payload = [
            'meta' => [
                'app' => 'SIPEGE',
                'format' => 'sipege-paket-langganan-config',
                'version' => 2,
                'exported_at' => now()->toIso8601String(),
                'exported_by' => $request->user()?->email,
            ],
            'pakets' => $config['pakets'] ?? [],
            'package_access' => PaketLanggananService::exportPackageAccessMap(),
            'rekening' => $config['rekening'] ?? [],
        ];

        $json = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $filename = 'sipege-paket-langganan-' . now()->format('Ymd-His') . '.json';

        return response((string) $json, 200, [
            'Content-Type' => 'application/json; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
        ]);
    }

    /**
     * Impor konfigurasi paket langganan & rekening tujuan transfer dari file JSON.
     */
    public function importConfig(Request $request): RedirectResponse
    {
        abort_unless($request->user()?->isSuperAdmin(), 403, 'Hanya Superadmin yang dapat mengimpor konfigurasi paket langganan platform.');
        $request->validate([
            'file' => ['required', 'file', 'mimes:json,txt', 'max:2048'],
        ], [
            'file.required' => 'Pilih file JSON konfigurasi paket langganan terlebih dahulu.',
            'file.mimes' => 'Format file harus berupa JSON (.json).',
            'file.max' => 'Ukuran file konfigurasi maksimal 2 MB.',
        ]);

        $raw = (string) file_get_contents($request->file('file')->getRealPath());
        $data = json_decode($raw, true);

        if (!is_array($data) || (!isset($data['pakets']) && !isset($data['rekening']))) {
            return back()->withErrors([
                'file' => 'Berkas JSON tidak valid atau tidak memuat konfigurasi Paket Langganan SIPEGE.',
            ]);
        }

        $currentConfig = PaketLanggananService::getConfig();
        $paketsPayload = is_array($data['pakets'] ?? null)
            ? $data['pakets']
            : ($currentConfig['pakets'] ?? []);
        $rekeningPayload = is_array($data['rekening'] ?? null)
            ? $data['rekening']
            : ($currentConfig['rekening'] ?? []);

        $saved = PaketLanggananService::saveConfig([
            'pakets' => $paketsPayload,
            'rekening' => $rekeningPayload,
        ]);

        if (is_array($data['package_access'] ?? null)) {
            PaketLanggananService::syncHakAksesFromPackageMatrix($data['package_access']);
        }

        $importedParts = [];
        if (is_array($data['pakets'] ?? null)) {
            $importedParts[] = count($saved['pakets'] ?? []) . ' Paket';
        }
        if (is_array($data['rekening'] ?? null)) {
            $importedParts[] = count($saved['rekening'] ?? []) . ' Rekening';
        }

        return back()->with('success', 'Konfigurasi Paket Langganan berhasil diimpor (' . implode(', ', $importedParts) . ').');
    }
}
