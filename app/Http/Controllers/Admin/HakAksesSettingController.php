<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\HakAksesService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class HakAksesSettingController extends Controller
{
    public function index(Request $request): Response
    {
        abort_unless($request->user()?->isSuperAdmin(), 403, 'Hanya Superadmin yang dapat mengelola Hak Akses platform.');

        return Inertia::render('Admin/Pengaturan/HakAkses', [
            'config' => HakAksesService::getConfig(),
            'defaults' => HakAksesService::getDefaults(),
            'roleOptions' => HakAksesService::ROLE_OPTIONS,
            'paketOptions' => HakAksesService::PAKET_OPTIONS,
            'jabatanOptions' => HakAksesService::JABATAN_OPTIONS,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        abort_unless($request->user()?->isSuperAdmin(), 403, 'Hanya Superadmin yang dapat mengubah konfigurasi Hak Akses.');

        $validated = $request->validate([
            'modules' => ['required', 'array'],
            'modules.*.roles' => ['nullable', 'array'],
            'modules.*.roles.*' => ['string', 'max:50'],
            'modules.*.pakets' => ['nullable', 'array'],
            'modules.*.pakets.*' => ['string', 'max:50'],
            'modules.*.all_jabatan' => ['nullable', 'boolean'],
            'modules.*.jabatans' => ['nullable', 'array'],
            'modules.*.jabatans.*' => ['string', 'max:50'],
            'modules.*.actions' => ['nullable', 'array'],
            'modules.*.actions.*.enabled' => ['nullable', 'boolean'],
            'modules.*.actions.*.roles' => ['nullable', 'array'],
            'modules.*.actions.*.roles.*' => ['string', 'max:50'],
            'modules.*.actions.*.pakets' => ['nullable', 'array'],
            'modules.*.actions.*.pakets.*' => ['string', 'max:50'],
            'modules.*.actions.*.all_jabatan' => ['nullable', 'boolean'],
            'modules.*.actions.*.jabatans' => ['nullable', 'array'],
            'modules.*.actions.*.jabatans.*' => ['string', 'max:50'],
        ]);

        HakAksesService::saveConfig(['modules' => $validated['modules']]);

        return redirect()->back()->with('success', 'Konfigurasi Hak Akses per modul dan tindakan berhasil disimpan.');
    }

    public function reset(Request $request): RedirectResponse
    {
        abort_unless($request->user()?->isSuperAdmin(), 403, 'Hanya Superadmin yang dapat mereset Hak Akses.');

        HakAksesService::resetToDefaults();

        return redirect()->back()->with('success', 'Konfigurasi Hak Akses berhasil dikembalikan ke pengaturan default.');
    }

    public function exportConfig(Request $request): SymfonyResponse
    {
        abort_unless($request->user()?->isSuperAdmin(), 403, 'Hanya Superadmin yang dapat mengekspor konfigurasi Hak Akses.');

        $payload = [
            'app' => 'SIPEGE',
            'type' => 'hak_akses_config',
            'version' => 1,
            'exported_at' => now()->toIso8601String(),
            'config' => HakAksesService::getConfig(),
        ];

        $filename = 'sipege-hak-akses-' . now()->format('Ymd-His') . '.json';

        return response()->streamDownload(function () use ($payload) {
            echo json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }, $filename, [
            'Content-Type' => 'application/json; charset=UTF-8',
        ]);
    }

    public function importConfig(Request $request): RedirectResponse
    {
        abort_unless($request->user()?->isSuperAdmin(), 403, 'Hanya Superadmin yang dapat mengimpor konfigurasi Hak Akses.');

        $request->validate([
            'config_file' => ['required', 'file', 'max:2048'],
        ]);

        $rawContent = @file_get_contents($request->file('config_file')->getRealPath());
        $decoded = json_decode((string) $rawContent, true);

        if (!is_array($decoded)) {
            return redirect()->back()->with('error', 'Berkas JSON konfigurasi Hak Akses tidak valid.');
        }

        $modulesData = $decoded['config']['modules'] ?? $decoded['modules'] ?? null;
        if (!is_array($modulesData)) {
            return redirect()->back()->with('error', 'Struktur modul pada berkas konfigurasi Hak Akses tidak ditemukan.');
        }

        HakAksesService::saveConfig(['modules' => $modulesData]);

        return redirect()->back()->with('success', 'Konfigurasi Hak Akses berhasil diimpor dan diterapkan.');
    }
}
