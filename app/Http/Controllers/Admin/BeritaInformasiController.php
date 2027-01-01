<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\BeritaInformasiService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class BeritaInformasiController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Admin/BeritaInformasi', [
            'config' => BeritaInformasiService::getConfig(),
            'kategoriOptions' => BeritaInformasiService::KATEGORI_LIST,
            'landingPreview' => BeritaInformasiService::getActiveForLanding(),
        ]);
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'is_modal_enabled' => ['required', 'boolean'],
            'modal_title' => ['nullable', 'string', 'max:150'],
            'show_once_per_session' => ['required', 'boolean'],
        ]);

        $config = BeritaInformasiService::getConfig();
        $config['is_modal_enabled'] = (bool) $validated['is_modal_enabled'];
        $config['modal_title'] = trim((string) ($validated['modal_title'] ?? '')) ?: 'Informasi & Berita Terkini';
        $config['show_once_per_session'] = (bool) $validated['show_once_per_session'];

        BeritaInformasiService::saveConfig($config);

        return back()->with(
            'success',
            $config['is_modal_enabled']
                ? 'Pengaturan modal Berita & Informasi diaktifkan.'
                : 'Modal Berita & Informasi di tampilan awal dinonaktifkan.'
        );
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validateItem($request);
        $nowWita = Carbon::now(BeritaInformasiService::WITA_TIMEZONE)->format('Y-m-d H:i:s') . ' WITA';

        $config = BeritaInformasiService::getConfig();
        $config['items'][] = BeritaInformasiService::normalizeItem([
            ...$validated,
            'id' => (string) Str::uuid(),
            'created_at' => $nowWita,
            'updated_at' => $nowWita,
        ]);

        BeritaInformasiService::saveConfig($config);

        return back()->with('success', 'Berita / Informasi berhasil ditambahkan.');
    }

    public function update(Request $request, string $id): RedirectResponse
    {
        $validated = $this->validateItem($request, $id);
        $nowWita = Carbon::now(BeritaInformasiService::WITA_TIMEZONE)->format('Y-m-d H:i:s') . ' WITA';

        $config = BeritaInformasiService::getConfig();
        $found = false;
        foreach ($config['items'] as $idx => $item) {
            if (($item['id'] ?? '') === $id) {
                $config['items'][$idx] = BeritaInformasiService::normalizeItem([
                    ...$item,
                    ...$validated,
                    'id' => $id,
                    'updated_at' => $nowWita,
                ]);
                $found = true;
                break;
            }
        }

        if (!$found) {
            return back()->with('error', 'Data berita / informasi tidak ditemukan.');
        }

        BeritaInformasiService::saveConfig($config);

        return back()->with('success', 'Berita / Informasi berhasil diperbarui.');
    }

    public function toggleItem(string $id): RedirectResponse
    {
        $nowWita = Carbon::now(BeritaInformasiService::WITA_TIMEZONE)->format('Y-m-d H:i:s') . ' WITA';
        $config = BeritaInformasiService::getConfig();
        $found = false;
        $newStatus = false;

        foreach ($config['items'] as $idx => $item) {
            if (($item['id'] ?? '') === $id) {
                $newStatus = !((bool) ($item['is_active'] ?? true));
                $config['items'][$idx]['is_active'] = $newStatus;
                $config['items'][$idx]['updated_at'] = $nowWita;
                $found = true;
                break;
            }
        }

        if (!$found) {
            return back()->with('error', 'Data berita / informasi tidak ditemukan.');
        }

        BeritaInformasiService::saveConfig($config);

        return back()->with(
            'success',
            $newStatus ? 'Berita / Informasi diaktifkan.' : 'Berita / Informasi dinonaktifkan.'
        );
    }

    public function destroy(string $id): RedirectResponse
    {
        $config = BeritaInformasiService::getConfig();
        $beforeCount = count($config['items']);
        $config['items'] = array_values(array_filter(
            $config['items'],
            fn (array $item) => ($item['id'] ?? '') !== $id
        ));

        if (count($config['items']) === $beforeCount) {
            return back()->with('error', 'Data berita / informasi tidak ditemukan.');
        }

        BeritaInformasiService::saveConfig($config);

        return back()->with('success', 'Berita / Informasi berhasil dihapus.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validateItem(Request $request, ?string $ignoreId = null): array
    {
        $validated = $request->validate([
            'judul' => ['required', 'string', 'max:200'],
            'kategori' => ['required', 'string', Rule::in(BeritaInformasiService::KATEGORI_LIST)],
            'ringkasan' => ['nullable', 'string', 'max:500'],
            'konten' => ['required', 'string', 'max:10000'],
            'tautan_label' => ['nullable', 'string', 'max:100'],
            'tautan_url' => ['nullable', 'url:http,https', 'max:500'],
            'tanggal_mulai' => ['nullable', 'date'],
            'waktu_mulai' => ['nullable', 'date_format:H:i'],
            'tanggal_selesai' => ['nullable', 'date', 'after_or_equal:tanggal_mulai'],
            'waktu_selesai' => ['nullable', 'date_format:H:i'],
            'is_active' => ['boolean'],
            'is_pinned' => ['boolean'],
            'urutan' => ['required', 'integer', 'min:1', 'max:9999'],
        ], [
            'judul.required' => 'Judul berita/informasi wajib diisi.',
            'konten.required' => 'Isi konten berita/informasi wajib diisi.',
            'tautan_url.url' => 'URL tautan harus berupa URL yang valid (diawali http:// atau https://).',
            'waktu_mulai.date_format' => 'Format waktu mulai harus JJ:MM.',
            'waktu_selesai.date_format' => 'Format waktu selesai harus JJ:MM.',
            'tanggal_selesai.after_or_equal' => 'Tanggal selesai tidak boleh lebih awal dari tanggal mulai.',
            'urutan.required' => 'Urutan tampil wajib diisi.',
            'urutan.integer' => 'Urutan tampil harus berupa angka.',
            'urutan.min' => 'Urutan tampil minimal 1.',
        ]);

        $urutan = (int) $validated['urutan'];
        $config = BeritaInformasiService::getConfig();
        foreach ($config['items'] as $existing) {
            if ($ignoreId !== null && ($existing['id'] ?? '') === $ignoreId) {
                continue;
            }
            if ((int) ($existing['urutan'] ?? 0) === $urutan) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'urutan' => "Urutan tampil {$urutan} sudah digunakan oleh \"{$existing['judul']}\".",
                ]);
            }
        }

        return $validated;
    }
}
