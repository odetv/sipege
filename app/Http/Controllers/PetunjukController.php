<?php

namespace App\Http\Controllers;

use App\Services\HakAksesService;
use App\Services\SystemGuideCatalog;
use App\Services\TenantPathResolver;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\File;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class PetunjukController extends Controller
{
    /**
     * Halaman Utama Menu Petunjuk (SOP, Juknis, Pedoman).
     */
    public function index(Request $request): Response
    {
        $activeType = $request->query('type', 'all');
        return $this->renderPetunjukView($activeType, $request);
    }

    /**
     * Sub-menu SOP.
     */
    public function sop(Request $request): Response
    {
        return $this->renderPetunjukView('sop', $request);
    }

    /**
     * Sub-menu Juknis.
     */
    public function juknis(Request $request): Response
    {
        return $this->renderPetunjukView('juknis', $request);
    }

    /**
     * Sub-menu Pedoman.
     */
    public function pedoman(Request $request): Response
    {
        return $this->renderPetunjukView('pedoman', $request);
    }

    /**
     * Sub-menu Buku Saku.
     */
    public function bukuSaku(Request $request): Response
    {
        return $this->renderPetunjukView('buku-saku', $request);
    }

    /**
     * Sub-menu Sistem (Panduan Tata Cara Penggunaan Fitur SIPEGE).
     */
    public function sistem(Request $request): Response
    {
        return $this->renderPetunjukView('sistem', $request);
    }

    /**
     * Stream / Preview dokumen secara inline di browser.
     */
    public function stream(Request $request, string $type, string $filename): BinaryFileResponse|HttpResponse
    {
        $cleanType = strtolower($type);
        $user = $request->user();

        if ($cleanType === 'sistem') {
            if (!HakAksesService::can($user, 'petunjuk', 'menu_sistem')) {
                abort(403, 'Anda tidak memiliki akses ke panduan sistem.');
            }
            $guide = SystemGuideCatalog::findBySlugForUser($filename, $user);
            if (!$guide) {
                if (SystemGuideCatalog::findBySlug($filename)) {
                    abort(403, 'Anda tidak memiliki akses ke panduan fitur ini.');
                }
                abort(404, 'Panduan sistem tidak ditemukan.');
            }
            return response()->view('petunjuk.sistem-guide', ['guide' => $guide]);
        }

        if (!in_array($cleanType, ['sop', 'juknis', 'pedoman', 'buku-saku'])) {
            abort(404, 'Kategori petunjuk tidak valid.');
        }

        $permKey = $cleanType === 'buku-saku' ? 'menu_buku_saku' : 'menu_' . $cleanType;
        if (!HakAksesService::can($user, 'petunjuk', $permKey)) {
            abort(403, 'Anda tidak memiliki akses ke kategori petunjuk ini.');
        }

        $cleanFilename = basename($filename);
        $path = TenantPathResolver::systemDocPath($cleanType, $cleanFilename);

        if (!$path || !File::exists($path)) {
            abort(404, 'Dokumen tidak ditemukan.');
        }

        return response()->file($path, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . $cleanFilename . '"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }

    /**
     * Download dokumen PDF / Panduan Sistem.
     */
    public function download(Request $request, string $type, string $filename): BinaryFileResponse|HttpResponse
    {
        $cleanType = strtolower($type);
        $user = $request->user();

        if ($cleanType === 'sistem') {
            if (!HakAksesService::can($user, 'petunjuk', 'menu_sistem')) {
                abort(403, 'Anda tidak memiliki akses ke panduan sistem.');
            }
            $guide = SystemGuideCatalog::findBySlugForUser($filename, $user);
            if (!$guide) {
                if (SystemGuideCatalog::findBySlug($filename)) {
                    abort(403, 'Anda tidak memiliki akses ke panduan fitur ini.');
                }
                abort(404, 'Panduan sistem tidak ditemukan.');
            }
            $html = view('petunjuk.sistem-guide', ['guide' => $guide])->render();
            $downloadName = $guide['code'] . ' - ' . $guide['short_title'] . '.html';
            return response($html, 200, [
                'Content-Type' => 'text/html; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="' . $downloadName . '"',
            ]);
        }

        if (!in_array($cleanType, ['sop', 'juknis', 'pedoman', 'buku-saku'])) {
            abort(404, 'Kategori petunjuk tidak valid.');
        }

        $permKey = $cleanType === 'buku-saku' ? 'menu_buku_saku' : 'menu_' . $cleanType;
        if (!HakAksesService::can($user, 'petunjuk', $permKey)) {
            abort(403, 'Anda tidak memiliki akses ke kategori petunjuk ini.');
        }

        $cleanFilename = basename($filename);
        $path = TenantPathResolver::systemDocPath($cleanType, $cleanFilename);

        if (!$path || !File::exists($path)) {
            abort(404, 'Dokumen tidak ditemukan.');
        }

        return response()->download($path, $cleanFilename);
    }

    /**
     * Helper render view ke Inertia dengan seluruh dokumen sesuai hak akses user.
     */
    private function renderPetunjukView(string $activeType, Request $request): Response
    {
        $user = $request->user();
        $allDocuments = [];

        // 1. Scan SOP Documents (jika diizinkan)
        if (HakAksesService::can($user, 'petunjuk', 'menu_sop')) {
            $sopDir = TenantPathResolver::systemDocDir('sop');
            if ($sopDir && File::exists($sopDir)) {
                $files = File::files($sopDir);
                foreach ($files as $file) {
                    if (strtolower($file->getExtension()) !== 'pdf') continue;
                    $filename = $file->getFilename();
                    $allDocuments[] = $this->parseSopMetadata($filename, $file->getSize());
                }
            }
        }

        // 2. Scan Juknis Documents (jika diizinkan)
        if (HakAksesService::can($user, 'petunjuk', 'menu_juknis')) {
            $juknisDir = TenantPathResolver::systemDocDir('juknis');
            if ($juknisDir && File::exists($juknisDir)) {
                $files = File::files($juknisDir);
                $juknisCounter = 1;
                foreach ($files as $file) {
                    if (strtolower($file->getExtension()) !== 'pdf') continue;
                    $filename = $file->getFilename();
                    $allDocuments[] = $this->parseJuknisMetadata($filename, $file->getSize(), $juknisCounter++);
                }
            }
        }

        // 3. Scan Pedoman Documents (jika diizinkan)
        if (HakAksesService::can($user, 'petunjuk', 'menu_pedoman')) {
            $pedomanDir = TenantPathResolver::systemDocDir('pedoman');
            if ($pedomanDir && File::exists($pedomanDir)) {
                $files = File::files($pedomanDir);
                $pedomanCounter = 1;
                foreach ($files as $file) {
                    if (strtolower($file->getExtension()) !== 'pdf') continue;
                    $filename = $file->getFilename();
                    $allDocuments[] = $this->parsePedomanMetadata($filename, $file->getSize(), $pedomanCounter++);
                }
            }
        }

        // 3b. Scan Buku Saku Documents (jika diizinkan)
        if (HakAksesService::can($user, 'petunjuk', 'menu_buku_saku')) {
            $bukuSakuDir = TenantPathResolver::systemDocDir('buku-saku');
            if ($bukuSakuDir && File::exists($bukuSakuDir)) {
                $files = File::files($bukuSakuDir);
                $bukuSakuCounter = 1;
                foreach ($files as $file) {
                    if (strtolower($file->getExtension()) !== 'pdf') continue;
                    $filename = $file->getFilename();
                    $allDocuments[] = $this->parseBukuSakuMetadata($filename, $file->getSize(), $bukuSakuCounter++);
                }
            }
        }

        // 4. Panduan Sistem SIPEGE (difilter per Role, Paket Langganan, Jabatan & Aksi)
        if (HakAksesService::can($user, 'petunjuk', 'menu_sistem')) {
            foreach (SystemGuideCatalog::forUser($user) as $guide) {
                $allDocuments[] = $guide;
            }
        }

        // Urutkan dokumen: SOP urut nomor, Juknis, Pedoman, Buku Saku, dan Sistem sesuai urutan
        usort($allDocuments, function ($a, $b) {
            $typePriority = ['sop' => 1, 'juknis' => 2, 'pedoman' => 3, 'buku-saku' => 4, 'sistem' => 5];
            $pA = $typePriority[$a['type']] ?? 99;
            $pB = $typePriority[$b['type']] ?? 99;
            if ($pA !== $pB) {
                return $pA <=> $pB;
            }
            return ($a['number'] ?? 0) <=> ($b['number'] ?? 0);
        });

        $memo = null;
        $resolve = function () use (&$memo, $allDocuments): array {
            if ($memo !== null) {
                return $memo;
            }

            // Hitung statistik
            $sopCount = count(array_filter($allDocuments, fn($d) => $d['type'] === 'sop'));
            $juknisCount = count(array_filter($allDocuments, fn($d) => $d['type'] === 'juknis'));
            $pedomanCount = count(array_filter($allDocuments, fn($d) => $d['type'] === 'pedoman'));
            $bukuSakuCount = count(array_filter($allDocuments, fn($d) => $d['type'] === 'buku-saku'));
            $sistemCount = count(array_filter($allDocuments, fn($d) => $d['type'] === 'sistem'));

            // Hitung kategori untuk filter
            $categories = [
                'Semua' => count($allDocuments),
            ];

            foreach ($allDocuments as $doc) {
                $cat = $doc['category'];
                if (isset($categories[$cat])) {
                    $categories[$cat]++;
                } else {
                    $categories[$cat] = 1;
                }
            }

            $summary = [
                'total_petunjuk' => count($allDocuments),
                'total_sop' => $sopCount,
                'total_juknis' => $juknisCount,
                'total_pedoman' => $pedomanCount,
                'total_buku_saku' => $bukuSakuCount,
                'total_sistem' => $sistemCount,
                'standar' => 'BGN & Kemenkes RI',
                'status' => 'Terverifikasi & Berlaku',
            ];

            return $memo = [
                'documents' => $allDocuments,
                'categories' => $categories,
                'summary' => $summary,
            ];
        };

        return Inertia::render('Petunjuk/Index', [
            'documents' => Inertia::defer(fn () => $resolve()['documents']),
            'categories' => Inertia::defer(fn () => $resolve()['categories']),
            'summary' => Inertia::defer(fn () => $resolve()['summary']),
            'activeType' => $activeType,
            'selectedId' => $request->query('id') ? (string) $request->query('id') : null,
        ]);
    }

    /**
     * Parse SOP Metadata
     */
    private function parseSopMetadata(string $filename, int $sizeBytes): array
    {
        $pattern = '/^(\d+)\.\s*(.+)\.pdf$/i';
        $number = 999;
        $title = $filename;

        if (preg_match($pattern, trim($filename), $matches)) {
            $number = (int) $matches[1];
            $title = trim($matches[2]);
        }

        $cleanTitle = preg_replace('/^SOP\s+/i', '', $title);

        if ($number >= 1 && $number <= 2) {
            $category = 'Perencanaan & Pengadaan';
            $desc = 'Pedoman teknis penyusunan rencana menu bergizi seimbang dan tata cara survei harga pasar komoditas.';
        } elseif ($number >= 3 && $number <= 8) {
            $category = 'Penerimaan & Penyimpanan Bahan';
            $desc = 'Standar penerimaan kualitas, sortasi, penimbangan, dan tata cara penyimpanan bahan baku segar & kering.';
        } elseif ($number >= 9 && $number <= 17) {
            $category = 'Persiapan & Pengolahan Makanan';
            $desc = 'Instruksi kerja persiapan bahan, pencucian, pemotongan, dan pengolahan pangan sesuai target sasaran.';
        } elseif ($number >= 18 && $number <= 20) {
            $category = 'Pemorsian & Distribusi';
            $desc = 'Prosedur pemorsian ompreng, penempelan label nutrisi/alergen, serta logistik pengantaran ke titik bagi.';
        } elseif ($number >= 21 && $number <= 28) {
            $category = 'Pengendalian Mutu & Keamanan Pangan';
            $desc = 'Protokol uji organoleptik, kalibrasi alat ukur, penyimpanan sampel pangan, dan mitigasi kedaruratan.';
        } else {
            $category = 'Sanitasi, Higiene & Pemeliharaan';
            $desc = 'Standar kebersihan personel, sanitasi ruangan/alat, pest control, dan pengelolaan limbah (Grease Trap/IPAL).';
        }

        return [
            'id' => 'sop-' . $number,
            'type' => 'sop',
            'type_label' => 'SOP',
            'number' => $number,
            'code' => sprintf('SOP-%02d', $number),
            'filename' => $filename,
            'title' => 'SOP ' . $cleanTitle,
            'short_title' => $cleanTitle,
            'category' => $category,
            'description' => '',
            'size_bytes' => $sizeBytes,
            'size_formatted' => $this->formatFileSize($sizeBytes),
            'file_url' => asset('files/sop/' . $filename),
            'stream_url' => route('petunjuk.stream', ['type' => 'sop', 'filename' => $filename]),
            'download_url' => route('petunjuk.download', ['type' => 'sop', 'filename' => $filename]),
            'visibility' => 'public',
            'is_public' => true,
            'is_readonly' => true,
        ];
    }

    /**
     * Parse Juknis Metadata
     */
    private function parseJuknisMetadata(string $filename, int $sizeBytes, int $counter): array
    {
        $cleanName = preg_replace('/\.pdf$/i', '', $filename);
        $cleanName = preg_replace('/^\d+_\s*/', '', $cleanName);

        return [
            'id' => 'juknis-' . $counter,
            'type' => 'juknis',
            'type_label' => 'Petunjuk Teknis (Juknis)',
            'number' => $counter,
            'code' => sprintf('JUKNIS-%02d', $counter),
            'filename' => $filename,
            'title' => $cleanName,
            'short_title' => $cleanName,
            'category' => 'Petunjuk Teknis (Juknis)',
            'description' => '',
            'size_bytes' => $sizeBytes,
            'size_formatted' => $this->formatFileSize($sizeBytes),
            'file_url' => asset('files/juknis/' . $filename),
            'stream_url' => route('petunjuk.stream', ['type' => 'juknis', 'filename' => $filename]),
            'download_url' => route('petunjuk.download', ['type' => 'juknis', 'filename' => $filename]),
            'visibility' => 'public',
            'is_public' => true,
            'is_readonly' => true,
        ];
    }

    /**
     * Parse Pedoman Metadata
     */
    private function parsePedomanMetadata(string $filename, int $sizeBytes, int $counter): array
    {
        $cleanName = preg_replace('/\.pdf$/i', '', $filename);

        return [
            'id' => 'pedoman-' . $counter,
            'type' => 'pedoman',
            'type_label' => 'Pedoman Operasional',
            'number' => $counter,
            'code' => sprintf('PEDOMAN-%02d', $counter),
            'filename' => $filename,
            'title' => $cleanName,
            'short_title' => $cleanName,
            'category' => 'Pedoman Operasional',
            'description' => '',
            'size_bytes' => $sizeBytes,
            'size_formatted' => $this->formatFileSize($sizeBytes),
            'file_url' => asset('files/pedoman/' . $filename),
            'stream_url' => route('petunjuk.stream', ['type' => 'pedoman', 'filename' => $filename]),
            'download_url' => route('petunjuk.download', ['type' => 'pedoman', 'filename' => $filename]),
            'visibility' => 'public',
            'is_public' => true,
            'is_readonly' => true,
        ];
    }

    /**
     * Parse Buku Saku Metadata
     */
    private function parseBukuSakuMetadata(string $filename, int $sizeBytes, int $counter): array
    {
        $cleanName = preg_replace('/\.pdf$/i', '', $filename);
        $cleanName = preg_replace('/^FIX_/', '', $cleanName);
        $cleanName = trim(str_replace('_', ' ', $cleanName));

        return [
            'id' => 'buku-saku-' . $counter,
            'type' => 'buku-saku',
            'type_label' => 'Buku Saku',
            'number' => $counter,
            'code' => sprintf('BUKU-SAKU-%02d', $counter),
            'filename' => $filename,
            'title' => $cleanName,
            'short_title' => $cleanName,
            'category' => 'Buku Saku',
            'description' => '',
            'size_bytes' => $sizeBytes,
            'size_formatted' => $this->formatFileSize($sizeBytes),
            'file_url' => asset('files/buku-saku/' . $filename),
            'stream_url' => route('petunjuk.stream', ['type' => 'buku-saku', 'filename' => $filename]),
            'download_url' => route('petunjuk.download', ['type' => 'buku-saku', 'filename' => $filename]),
            'visibility' => 'public',
            'is_public' => true,
            'is_readonly' => true,
        ];
    }

    private function formatFileSize(int $sizeBytes): string
    {
        $sizeKb = round($sizeBytes / 1024, 1);
        if ($sizeKb >= 1024) {
            return round($sizeKb / 1024, 2) . ' MB';
        }
        return round($sizeKb) . ' KB';
    }
}
