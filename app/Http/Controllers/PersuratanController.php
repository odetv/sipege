<?php

namespace App\Http\Controllers;

use App\Models\Periode;
use App\Models\Petugas;
use App\Models\SettingKopDokumen;
use App\Models\Surat;
use App\Models\SuratDisposisi;
use App\Models\SuratKlasifikasi;
use App\Models\TenantFile;
use App\Models\UnitSppg;
use App\Models\User;
use App\Services\LogoResolverService;
use App\Services\TenantFileService;
use App\Support\HtmlSanitizer;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PersuratanController extends Controller
{
    public const VALID_STATUSES = [
        'draft',
        'diterima',
        'perlu_tindak_lanjut',
        'diproses',
        'terkirim',
        'selesai',
        'diarsipkan',
    ];

    public const VALID_SIFAT = [
        'biasa',
        'penting',
        'segera',
        'rahasia',
    ];

    public const VALID_DISPOSISI_STATUSES = [
        'menunggu',
        'dibaca',
        'dikerjakan',
        'selesai',
    ];

    private function canManage(User $user): bool
    {
        if ($user->isTenantAdmin() || $user->isSuperAdmin() || $user->isMember()) {
            return true;
        }

        $unitSppg = $user->getCachedUnitSppg();

        return $unitSppg && (int) $unitSppg->user_id === (int) $user->id;
    }

    private function resolveUnit(User $user): array
    {
        $unitSppg = $user->getCachedUnitSppg();
        $unitId = $unitSppg?->id;

        if (!$unitId && $user->isSuperAdmin()) {
            $unitSppg = UnitSppg::query()->first();
            $unitId = $unitSppg?->id;
        }

        if (!$unitId) {
            abort(403, 'Unit SPPG aktif Anda tidak ditemukan.');
        }

        return [$unitSppg, $unitId];
    }

    private function romanMonth(int $month): string
    {
        $map = [
            1 => 'I',
            2 => 'II',
            3 => 'III',
            4 => 'IV',
            5 => 'V',
            6 => 'VI',
            7 => 'VII',
            8 => 'VIII',
            9 => 'IX',
            10 => 'X',
            11 => 'XI',
            12 => 'XII',
        ];

        return $map[$month] ?? 'I';
    }

    private function resolveKodeUnit(?UnitSppg $unitSppg, ?SettingKopDokumen $kopConfig): string
    {
        $raw = trim((string) ($unitSppg?->id_sppg ?: $kopConfig?->id_sppg ?: $unitSppg?->kode_sppg ?: $kopConfig?->kode_unit ?: 'UNIT'));
        $clean = preg_replace('/[^A-Za-z0-9._-]/', '', $raw);

        return $clean !== '' ? strtoupper($clean) : 'UNIT';
    }

    private function resolveSingkatanSppg(?UnitSppg $unitSppg, ?SettingKopDokumen $kopConfig): string
    {
        $nama = trim((string) ($unitSppg?->nama ?: $kopConfig?->nama_sppg ?: ''));
        if ($nama !== '') {
            $rest = preg_replace('/^\s*sppg\b[\s.\-_]*/i', '', $nama);
            $tokens = preg_split('/[\s,.\-_\/]+/', trim((string) $rest), -1, PREG_SPLIT_NO_EMPTY);
            $abbr = '';
            foreach ($tokens as $tok) {
                $clean = preg_replace('/[^A-Za-z0-9]/', '', $tok);
                if ($clean === '') {
                    continue;
                }
                if (ctype_digit($clean)) {
                    $abbr .= $clean;
                } else {
                    $abbr .= strtoupper(substr($clean, 0, 1));
                }
            }
            if ($abbr !== '') {
                return 'SPPG.' . $abbr;
            }
        }

        return 'SPPG.' . $this->resolveKodeUnit($unitSppg, $kopConfig);
    }

    private function buildNextNumberPayload(
        int $unitId,
        ?UnitSppg $unitSppg,
        ?SettingKopDokumen $kopConfig,
        string $jenisSurat,
        string $kategoriKode,
        string $tanggalSurat,
        ?int $excludeSuratId = null,
        $preloadedKlasifikasi = null
    ): array {
        $date = Carbon::parse($tanggalSurat ?: now()->toDateString());
        $tahun = (int) $date->year;
        $bulan = (int) $date->month;
        $upperKode = strtoupper($kategoriKode);

        $klasifikasi = $preloadedKlasifikasi
            ? collect($preloadedKlasifikasi)->first(fn ($k) => strtoupper((string) $k->kode) === $upperKode)
            : SuratKlasifikasi::where('unit_sppg_id', $unitId)
                ->where('kode', $upperKode)
                ->first();

        $format = $klasifikasi?->format_nomor ?: SuratKlasifikasi::DEFAULT_FORMAT_NOMOR;

        $maxUrut = (int) Surat::where('unit_sppg_id', $unitId)
            ->where('jenis_surat', $jenisSurat)
            ->where('tahun_surat', $tahun)
            ->when($excludeSuratId, fn ($q) => $q->where('id', '!=', $excludeSuratId))
            ->max('nomor_urut');

        $nextUrut = $maxUrut + 1;

        // Pastikan tidak bentrok jika nomor surat sudah terpakai secara manual
        $safety = 0;
        $kodeUnit = $this->resolveKodeUnit($unitSppg, $kopConfig);
        $singkatanSppg = $this->resolveSingkatanSppg($unitSppg, $kopConfig);
        $kodeJenis = strtolower($jenisSurat) === 'masuk' ? 'S-MSK' : 'S-KLR';
        $normalizedFormat = str_replace('SPPG-{KODE_UNIT}', '{SINGKATAN_SPPG}', $format);
        $formatted = '';

        while ($safety < 100) {
            $paddedNo = str_pad((string) $nextUrut, 3, '0', STR_PAD_LEFT);
            $candidate = strtr($normalizedFormat, [
                '{NO}' => $paddedNo,
                '{JENIS_SURAT}' => $kodeJenis,
                '{SINGKATAN_SPPG}' => $singkatanSppg,
                '{KODE_UNIT}' => $kodeUnit,
                '{KLASIFIKASI}' => strtoupper($kategoriKode ?: 'UM'),
                '{BULAN_ROMAWI}' => $this->romanMonth($bulan),
                '{BULAN}' => str_pad((string) $bulan, 2, '0', STR_PAD_LEFT),
                '{TAHUN}' => (string) $tahun,
            ]);

            $exists = Surat::where('unit_sppg_id', $unitId)
                ->where('jenis_surat', $jenisSurat)
                ->where('nomor_surat', $candidate)
                ->when($excludeSuratId, fn ($q) => $q->where('id', '!=', $excludeSuratId))
                ->exists();

            if (!$exists) {
                $formatted = $candidate;
                break;
            }

            $nextUrut++;
            $safety++;
        }

        if ($formatted === '') {
            $paddedNo = str_pad((string) $nextUrut, 3, '0', STR_PAD_LEFT);
            $formatted = strtr($normalizedFormat, [
                '{NO}' => $paddedNo,
                '{JENIS_SURAT}' => $kodeJenis,
                '{SINGKATAN_SPPG}' => $singkatanSppg,
                '{KODE_UNIT}' => $kodeUnit,
                '{KLASIFIKASI}' => strtoupper($kategoriKode ?: 'UM'),
                '{BULAN_ROMAWI}' => $this->romanMonth($bulan),
                '{BULAN}' => str_pad((string) $bulan, 2, '0', STR_PAD_LEFT),
                '{TAHUN}' => (string) $tahun,
            ]);
        }

        return [
            'nomor_surat' => $formatted,
            'nomor_urut' => $nextUrut,
            'tahun_surat' => $tahun,
            'kode_unit' => $kodeUnit,
            'singkatan_sppg' => $singkatanSppg,
            'format_nomor' => $normalizedFormat,
        ];
    }

    /**
     * Halaman utama Manajemen Persuratan & Disposisi SPPG.
     */
    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        [$unitSppg, $unitId] = $this->resolveUnit($user);
        $canManage = $this->canManage($user);

        if (!$unitId) {
            return Inertia::render('Persuratan/Index', [
                'surats' => [],
                'klasifikasiList' => [],
                'petugasList' => [],
                'userList' => [],
                'periodeList' => [],
                'kopConfig' => null,
                'kopLogoSlots' => LogoResolverService::resolveAllForUnit(null),
                'pejabatSppg' => ['kepala_sppg' => 'Kepala SPPG', 'korlap' => 'Koordinator Lapangan'],
                'unitSppg' => null,
                'canManage' => $canManage,
                'tahunList' => [(int) now()->year],
                'activeTahun' => (int) now()->year,
                'stats' => [
                    'total' => 0,
                    'masuk' => 0,
                    'keluar' => 0,
                    'perlu_tindak_lanjut' => 0,
                    'terlambat' => 0,
                    'mendekati_batas' => 0,
                    'selesai' => 0,
                    'disposisi_saya' => 0,
                ],
                'nextNumbers' => [
                    'masuk' => null,
                    'keluar' => null,
                ],
            ]);
        }

        $kopConfig = $unitSppg?->settingKopDokumen ?: SettingKopDokumen::getActiveConfig($unitId);
        $kopLogoSlots = LogoResolverService::resolveAllForUnit($unitId);
        $klasifikasiList = SuratKlasifikasi::ensureDefaultsForUnit($unitId);

        $selectedTahun = $request->filled('tahun') && $request->input('tahun') !== 'semua'
            ? (int) $request->input('tahun')
            : null;

        $baseQuery = Surat::with([
            'creator:id,nama,gelar_depan,gelar_belakang',
            'disposisis' => fn ($q) => $q->with([
                'dariUser:id,nama,gelar_depan,gelar_belakang',
                'keUser:id,nama,gelar_depan,gelar_belakang',
                'kePetugas:id,nama,jabatan',
            ]),
        ])->where('unit_sppg_id', $unitId);

        if (!$canManage) {
            $baseQuery->where(function ($q) use ($user) {
                $q->where('sifat_surat', '!=', 'rahasia')
                    ->orWhereHas('disposisis', fn ($dq) => $dq->where('ke_user_id', $user->id));
            });
        }

        $allAccessibleSurats = (clone $baseQuery)
            ->orderByDesc('tanggal_surat')
            ->orderByDesc('id')
            ->limit(600)
            ->get();

        $tahunList = $allAccessibleSurats
            ->pluck('tahun_surat')
            ->filter()
            ->unique()
            ->sortDesc()
            ->values()
            ->all();

        $currentYear = (int) now()->year;
        if (!in_array($currentYear, $tahunList, true)) {
            array_unshift($tahunList, $currentYear);
        }

        $surats = $selectedTahun
            ? $allAccessibleSurats->where('tahun_surat', $selectedTahun)->values()
            : $allAccessibleSurats->values();

        // Hitung statistik yang akurat agar tidak ada surat yang terlewat
        $today = Carbon::today();
        $soonEnd = Carbon::today()->addDays(3);

        $perluTindakLanjutCount = 0;
        $terlambatCount = 0;
        $mendekatiBatasCount = 0;
        $disposisiSayaCount = 0;

        foreach ($surats as $surat) {
            $hasOpenDisposisi = $surat->disposisis->contains(
                fn ($d) => in_array($d->status_disposisi, ['menunggu', 'dibaca', 'dikerjakan'], true)
            );
            $isOpenFollowUp = $surat->perlu_tindak_lanjut
                || in_array($surat->status, Surat::OPEN_FOLLOWUP_STATUSES, true)
                || $hasOpenDisposisi;

            if ($isOpenFollowUp && !in_array($surat->status, ['selesai', 'diarsipkan'], true)) {
                $perluTindakLanjutCount++;

                if ($surat->batas_tindak_lanjut) {
                    $deadline = Carbon::parse($surat->batas_tindak_lanjut)->startOfDay();
                    if ($deadline->lt($today)) {
                        $terlambatCount++;
                    } elseif ($deadline->lte($soonEnd)) {
                        $mendekatiBatasCount++;
                    }
                }
            }

            if ($surat->disposisis->contains(
                fn ($d) => (int) $d->ke_user_id === (int) $user->id
                    && in_array($d->status_disposisi, ['menunggu', 'dibaca', 'dikerjakan'], true)
            )) {
                $disposisiSayaCount++;
            }
        }

        $petugasList = Petugas::where('unit_sppg_id', $unitId)
            ->where('status', 'Aktif')
            ->orderBy('urutan', 'asc')
            ->orderBy('nama', 'asc')
            ->get(['id', 'nama', 'jabatan', 'no_telp']);

        $pejabatSnap = $unitId ? \App\Services\MasterHistoryService::pejabatAsOf($unitId, Carbon::today()->toDateString()) : [];

        $kepalaSppg = !empty($pejabatSnap['kepala_sppg'])
            ? $pejabatSnap['kepala_sppg']
            : ($unitSppg?->nama_kepala
                ?: ($user->nama_lengkap
                ?: ($user->nama
                ?: 'Kepala SPPG')));

        $korlap = !empty($pejabatSnap['koordinator_lapangan'])
            ? $pejabatSnap['koordinator_lapangan']
            : 'Koordinator Lapangan';

        $userList = User::where('unit_sppg_id', $unitId)
            ->orderBy('nama', 'asc')
            ->get(['id', 'nama', 'gelar_depan', 'gelar_belakang', 'email', 'role', 'nip']);

        $unitSppg?->loadMissing('user:id,nama,gelar_depan,gelar_belakang,nip');
        $kepalaSppgLower = mb_strtolower(trim((string) $kepalaSppg));
        $matchedKepalaUser = $userList->first(function ($u) use ($kepalaSppgLower) {
            return mb_strtolower(trim((string) $u->nama)) === $kepalaSppgLower
                || mb_strtolower(trim((string) $u->nama_lengkap)) === $kepalaSppgLower;
        });

        $ownerUser = $unitSppg?->user;
        $ownerMatches = $ownerUser && (
            mb_strtolower(trim((string) $ownerUser->nama)) === $kepalaSppgLower
            || mb_strtolower(trim((string) $ownerUser->nama_lengkap)) === $kepalaSppgLower
        );

        $kepalaSppgNip = trim((string) (
            $matchedKepalaUser?->nip
            ?: ($ownerMatches ? $ownerUser?->nip : '')
        )) ?: null;

        $periodeList = Periode::getUntukDropdown($unitId)
            ->sortByDesc('nomor_periode')
            ->take(30)
            ->map(fn ($p) => [
                'id' => $p->id,
                'nomor_periode' => $p->nomor_periode,
                'nama' => "Periode {$p->nomor_periode} (" . ($p->tanggal_mulai?->locale('id')->translatedFormat('d M Y') ?? '-') . ' - ' . ($p->tanggal_selesai?->locale('id')->translatedFormat('d M Y') ?? '-') . ')',
                'tanggal_mulai' => $p->tanggal_mulai?->format('Y-m-d'),
                'tanggal_selesai' => $p->tanggal_selesai?->format('Y-m-d'),
            ])
            ->values();

        $defaultKode = $klasifikasiList->firstWhere('is_default', true)?->kode
            ?? $klasifikasiList->first()?->kode
            ?? 'UM';

        $todayStr = Carbon::today()->toDateString();

        return Inertia::render('Persuratan/Index', [
            'surats' => $surats->values(),
            'klasifikasiList' => $klasifikasiList->values(),
            'petugasList' => $petugasList->values(),
            'userList' => $userList->values(),
            'periodeList' => $periodeList->values(),
            'kopConfig' => $kopConfig,
            'kopLogoSlots' => $kopLogoSlots,
            'pejabatSppg' => [
                'kepala_sppg' => $kepalaSppg,
                'kepala_sppg_nip' => $kepalaSppgNip,
                'korlap' => $korlap,
            ],
            'unitSppg' => $unitSppg,
            'canManage' => $canManage,
            'currentUserId' => $user->id,
            'tahunList' => array_values($tahunList),
            'activeTahun' => $selectedTahun ?? 'semua',
            'stats' => [
                'total' => $surats->count(),
                'masuk' => $surats->where('jenis_surat', 'masuk')->count(),
                'keluar' => $surats->where('jenis_surat', 'keluar')->count(),
                'perlu_tindak_lanjut' => $perluTindakLanjutCount,
                'terlambat' => $terlambatCount,
                'mendekati_batas' => $mendekatiBatasCount,
                'selesai' => $surats->whereIn('status', ['selesai', 'diarsipkan'])->count(),
                'disposisi_saya' => $disposisiSayaCount,
            ],
            'nextNumbers' => [
                'masuk' => $this->buildNextNumberPayload($unitId, $unitSppg, $kopConfig, 'masuk', $defaultKode, $todayStr, null, $klasifikasiList),
                'keluar' => $this->buildNextNumberPayload($unitId, $unitSppg, $kopConfig, 'keluar', $defaultKode, $todayStr, null, $klasifikasiList),
            ],
        ]);
    }

    /**
     * Pratinjau nomor surat otomatis berikutnya untuk jenis, klasifikasi, & tanggal tertentu.
     */
    public function nextNumber(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        [$unitSppg, $unitId] = $this->resolveUnit($user);

        if (!$unitId) {
            return response()->json(['message' => 'Unit SPPG belum ditemukan.'], 422);
        }

        $jenis = in_array($request->input('jenis_surat'), ['masuk', 'keluar'], true)
            ? $request->input('jenis_surat')
            : 'keluar';
        $kode = strtoupper(trim((string) $request->input('kategori_kode', 'UM'))) ?: 'UM';
        $tanggal = (string) $request->input('tanggal_surat', now()->toDateString());
        $excludeId = $request->filled('exclude_id') ? (int) $request->input('exclude_id') : null;

        $kopConfig = SettingKopDokumen::getActiveConfig($unitId);

        return response()->json(
            $this->buildNextNumberPayload($unitId, $unitSppg, $kopConfig, $jenis, $kode, $tanggal, $excludeId)
        );
    }

    /**
     * Simpan surat baru (Surat Masuk / Surat Keluar).
     */
    public function store(Request $request, TenantFileService $fileService): RedirectResponse|JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        if (!$this->canManage($user)) {
            abort(403, 'Anda tidak memiliki hak akses untuk menambah data persuratan.');
        }

        [$unitSppg, $unitId] = $this->resolveUnit($user);
        if (!$unitId) {
            return back()->with('error', 'Unit SPPG belum terkonfigurasi.');
        }

        $validated = $request->validate([
            'jenis_surat' => ['required', 'in:masuk,keluar'],
            'kategori_kode' => ['required', 'string', 'max:20'],
            'kategori_nama' => ['nullable', 'string', 'max:100'],
            'nomor_surat' => ['nullable', 'string', 'max:150'],
            'nomor_urut' => ['nullable', 'integer', 'min:1'],
            'tanggal_surat' => ['required', 'date'],
            'tanggal_diterima_dikirim' => ['nullable', 'date'],
            'asal_atau_tujuan' => ['required', 'string', 'max:255'],
            'perihal' => ['required', 'string', 'max:255'],
            'lampiran' => ['nullable', 'string', 'max:120'],
            'ringkasan_isi' => ['nullable', 'string'],
            'sifat_surat' => ['required', 'in:' . implode(',', self::VALID_SIFAT)],
            'mode_pembuatan' => ['required', 'in:generator,upload'],
            'template_kode' => ['nullable', 'string', 'max:40'],
            'konten_generator' => ['nullable', 'array'],
            'status' => ['required', 'in:' . implode(',', self::VALID_STATUSES)],
            'perlu_tindak_lanjut' => ['boolean'],
            'batas_tindak_lanjut' => ['nullable', 'date'],
            'catatan_tindak_lanjut' => ['nullable', 'string'],
            'file' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:5120'],
        ], [
            'file.max' => 'Ukuran file lampiran maksimal 5 MB. Gunakan kompresi atau perkecil file terlebih dahulu.',
            'file.mimes' => 'Format lampiran surat hanya mendukung PDF, JPG, JPEG, PNG, atau WEBP.',
        ]);

        $kopConfig = SettingKopDokumen::getActiveConfig($unitId);
        $kode = strtoupper(trim($validated['kategori_kode']));
        $klasifikasi = SuratKlasifikasi::where('unit_sppg_id', $unitId)->where('kode', $kode)->first();
        $kategoriNama = trim((string) (($validated['kategori_nama'] ?? null) ?: ($klasifikasi?->nama ?: 'Umum')));

        $tanggalSurat = Carbon::parse($validated['tanggal_surat'])->toDateString();
        $tahunSurat = (int) Carbon::parse($tanggalSurat)->year;

        $nomorSurat = trim((string) ($validated['nomor_surat'] ?? ''));
        $nomorUrut = $validated['nomor_urut'] ?? null;

        if ($nomorSurat === '') {
            $generated = $this->buildNextNumberPayload($unitId, $unitSppg, $kopConfig, $validated['jenis_surat'], $kode, $tanggalSurat);
            $nomorSurat = $generated['nomor_surat'];
            $nomorUrut = $generated['nomor_urut'];
        } elseif ($nomorUrut === null && $validated['jenis_surat'] === 'keluar') {
            if (preg_match('/^(\d+)\//', $nomorSurat, $m)) {
                $nomorUrut = (int) $m[1];
            }
        }

        $duplicate = Surat::where('unit_sppg_id', $unitId)
            ->where('jenis_surat', $validated['jenis_surat'])
            ->where('nomor_surat', $nomorSurat)
            ->exists();

        if ($duplicate) {
            $msg = "Nomor surat \"{$nomorSurat}\" sudah digunakan pada Surat " . ucfirst($validated['jenis_surat']) . '.';
            if ($request->expectsJson()) {
                return response()->json(['message' => $msg, 'errors' => ['nomor_surat' => [$msg]]], 422);
            }
            return back()->withErrors(['nomor_surat' => $msg])->withInput();
        }

        $kontenGenerator = isset($validated['konten_generator'])
            ? HtmlSanitizer::sanitizeGeneratorPayload($validated['konten_generator'])
            : null;

        $surat = DB::transaction(function () use ($validated, $unitId, $user, $kode, $kategoriNama, $nomorSurat, $nomorUrut, $tahunSurat, $tanggalSurat, $kontenGenerator, $request, $fileService) {
            $perluTindakLanjut = (bool) ($validated['perlu_tindak_lanjut'] ?? false);
            if (in_array($validated['status'], Surat::OPEN_FOLLOWUP_STATUSES, true)) {
                $perluTindakLanjut = true;
            }

            $diselesaikanPada = in_array($validated['status'], ['selesai', 'diarsipkan'], true)
                ? now()
                : null;

            $surat = Surat::create([
                'unit_sppg_id' => $unitId,
                'created_by' => $user->id,
                'jenis_surat' => $validated['jenis_surat'],
                'kategori_kode' => $kode,
                'kategori_nama' => $kategoriNama,
                'nomor_surat' => $nomorSurat,
                'nomor_urut' => $nomorUrut,
                'tahun_surat' => $tahunSurat,
                'tanggal_surat' => $tanggalSurat,
                'tanggal_diterima_dikirim' => ($validated['tanggal_diterima_dikirim'] ?? null) ?: $tanggalSurat,
                'asal_atau_tujuan' => trim($validated['asal_atau_tujuan']),
                'perihal' => trim($validated['perihal']),
                'lampiran' => !empty($validated['lampiran']) ? trim($validated['lampiran']) : null,
                'ringkasan_isi' => $validated['ringkasan_isi'] ?? null,
                'sifat_surat' => $validated['sifat_surat'],
                'mode_pembuatan' => $validated['mode_pembuatan'],
                'template_kode' => $validated['template_kode'] ?? null,
                'konten_generator' => $kontenGenerator,
                'status' => $validated['status'],
                'perlu_tindak_lanjut' => $perluTindakLanjut,
                'batas_tindak_lanjut' => ($validated['batas_tindak_lanjut'] ?? null) ?: null,
                'catatan_tindak_lanjut' => $validated['catatan_tindak_lanjut'] ?? null,
                'diselesaikan_pada' => $diselesaikanPada,
            ]);

            if ($request->hasFile('file')) {
                $jenisLabel = $validated['jenis_surat'] === 'masuk' ? 'Surat Masuk' : 'Surat Keluar';
                $tenantFile = $fileService->storeUploadedFile($request->file('file'), 'lainnya', [
                    'unit_sppg_id' => $unitId,
                    'visibility' => 'private',
                    'fileable' => $surat,
                    'metadata' => [
                        'sumber' => "Persuratan ({$jenisLabel}: {$surat->nomor_surat}) — {$surat->perihal}",
                        'jenis_surat' => $surat->jenis_surat,
                        'surat_id' => $surat->id,
                    ],
                ]);

                $surat->update([
                    'file_uuid' => $tenantFile->uuid,
                    'file_nama_asli' => $tenantFile->original_name,
                ]);
            }

            return $surat->fresh(['creator:id,nama,gelar_depan,gelar_belakang', 'disposisis']);
        });

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Surat berhasil disimpan ke arsip SPPG.',
                'surat' => $surat,
            ], 201);
        }

        return back()->with('success', 'Surat berhasil disimpan.');
    }

    /**
     * Perbarui surat yang sudah ada.
     */
    public function update(Request $request, int $id, TenantFileService $fileService): RedirectResponse|JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        if (!$this->canManage($user)) {
            abort(403, 'Anda tidak memiliki hak akses untuk mengubah data persuratan.');
        }

        [, $unitId] = $this->resolveUnit($user);
        $surat = Surat::where('unit_sppg_id', $unitId)->findOrFail($id);

        $validated = $request->validate([
            'jenis_surat' => ['required', 'in:masuk,keluar'],
            'kategori_kode' => ['required', 'string', 'max:20'],
            'kategori_nama' => ['nullable', 'string', 'max:100'],
            'nomor_surat' => ['required', 'string', 'max:150'],
            'nomor_urut' => ['nullable', 'integer', 'min:1'],
            'tanggal_surat' => ['required', 'date'],
            'tanggal_diterima_dikirim' => ['nullable', 'date'],
            'asal_atau_tujuan' => ['required', 'string', 'max:255'],
            'perihal' => ['required', 'string', 'max:255'],
            'lampiran' => ['nullable', 'string', 'max:120'],
            'ringkasan_isi' => ['nullable', 'string'],
            'sifat_surat' => ['required', 'in:' . implode(',', self::VALID_SIFAT)],
            'mode_pembuatan' => ['required', 'in:generator,upload'],
            'template_kode' => ['nullable', 'string', 'max:40'],
            'konten_generator' => ['nullable', 'array'],
            'status' => ['required', 'in:' . implode(',', self::VALID_STATUSES)],
            'perlu_tindak_lanjut' => ['boolean'],
            'batas_tindak_lanjut' => ['nullable', 'date'],
            'catatan_tindak_lanjut' => ['nullable', 'string'],
            'remove_file' => ['nullable', 'boolean'],
            'file' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:5120'],
        ], [
            'file.max' => 'Ukuran file lampiran maksimal 5 MB.',
        ]);

        $nomorSurat = trim($validated['nomor_surat']);
        $duplicate = Surat::where('unit_sppg_id', $unitId)
            ->where('jenis_surat', $validated['jenis_surat'])
            ->where('nomor_surat', $nomorSurat)
            ->where('id', '!=', $surat->id)
            ->exists();

        if ($duplicate) {
            $msg = "Nomor surat \"{$nomorSurat}\" sudah digunakan pada Surat " . ucfirst($validated['jenis_surat']) . '.';
            if ($request->expectsJson()) {
                return response()->json(['message' => $msg, 'errors' => ['nomor_surat' => [$msg]]], 422);
            }
            return back()->withErrors(['nomor_surat' => $msg])->withInput();
        }

        $kode = strtoupper(trim($validated['kategori_kode']));
        $klasifikasi = SuratKlasifikasi::where('unit_sppg_id', $unitId)->where('kode', $kode)->first();
        $kategoriNama = trim((string) (($validated['kategori_nama'] ?? null) ?: ($klasifikasi?->nama ?: $surat->kategori_nama)));
        $tanggalSurat = Carbon::parse($validated['tanggal_surat'])->toDateString();
        $tahunSurat = (int) Carbon::parse($tanggalSurat)->year;

        $perluTindakLanjut = (bool) ($validated['perlu_tindak_lanjut'] ?? false);
        if (in_array($validated['status'], Surat::OPEN_FOLLOWUP_STATUSES, true)) {
            $perluTindakLanjut = true;
        }

        $diselesaikanPada = $surat->diselesaikan_pada;
        if (in_array($validated['status'], ['selesai', 'diarsipkan'], true) && !$diselesaikanPada) {
            $diselesaikanPada = now();
        } elseif (!in_array($validated['status'], ['selesai', 'diarsipkan'], true)) {
            $diselesaikanPada = null;
        }

        $kontenGenerator = isset($validated['konten_generator'])
            ? HtmlSanitizer::sanitizeGeneratorPayload($validated['konten_generator'])
            : null;

        $updated = DB::transaction(function () use ($surat, $validated, $unitId, $kode, $kategoriNama, $nomorSurat, $tanggalSurat, $tahunSurat, $perluTindakLanjut, $diselesaikanPada, $kontenGenerator, $request, $fileService) {
            $fileUuid = $surat->file_uuid;
            $fileNamaAsli = $surat->file_nama_asli;

            if ($request->boolean('remove_file') && $fileUuid) {
                $oldFile = TenantFile::where('unit_sppg_id', $unitId)->where('uuid', $fileUuid)->first();
                if ($oldFile) {
                    $fileService->deleteFile($oldFile, true);
                }
                $fileUuid = null;
                $fileNamaAsli = null;
            }

            if ($request->hasFile('file')) {
                if ($fileUuid) {
                    $oldFile = TenantFile::where('unit_sppg_id', $unitId)->where('uuid', $fileUuid)->first();
                    if ($oldFile) {
                        $fileService->deleteFile($oldFile, true);
                    }
                }

                $jenisLabel = $validated['jenis_surat'] === 'masuk' ? 'Surat Masuk' : 'Surat Keluar';
                $tenantFile = $fileService->storeUploadedFile($request->file('file'), 'lainnya', [
                    'unit_sppg_id' => $unitId,
                    'visibility' => 'private',
                    'fileable' => $surat,
                    'metadata' => [
                        'sumber' => "Persuratan ({$jenisLabel}: {$nomorSurat}) — " . trim($validated['perihal']),
                        'jenis_surat' => $validated['jenis_surat'],
                        'surat_id' => $surat->id,
                    ],
                ]);
                $fileUuid = $tenantFile->uuid;
                $fileNamaAsli = $tenantFile->original_name;
            }

            $surat->update([
                'jenis_surat' => $validated['jenis_surat'],
                'kategori_kode' => $kode,
                'kategori_nama' => $kategoriNama,
                'nomor_surat' => $nomorSurat,
                'nomor_urut' => $validated['nomor_urut'] ?? $surat->nomor_urut,
                'tahun_surat' => $tahunSurat,
                'tanggal_surat' => $tanggalSurat,
                'tanggal_diterima_dikirim' => ($validated['tanggal_diterima_dikirim'] ?? null) ?: $tanggalSurat,
                'asal_atau_tujuan' => trim($validated['asal_atau_tujuan']),
                'perihal' => trim($validated['perihal']),
                'lampiran' => !empty($validated['lampiran']) ? trim($validated['lampiran']) : null,
                'ringkasan_isi' => $validated['ringkasan_isi'] ?? null,
                'sifat_surat' => $validated['sifat_surat'],
                'mode_pembuatan' => $validated['mode_pembuatan'],
                'template_kode' => $validated['template_kode'] ?? null,
                'konten_generator' => $kontenGenerator,
                'status' => $validated['status'],
                'perlu_tindak_lanjut' => $perluTindakLanjut,
                'batas_tindak_lanjut' => ($validated['batas_tindak_lanjut'] ?? null) ?: null,
                'catatan_tindak_lanjut' => $validated['catatan_tindak_lanjut'] ?? null,
                'diselesaikan_pada' => $diselesaikanPada,
                'file_uuid' => $fileUuid,
                'file_nama_asli' => $fileNamaAsli,
            ]);

            return $surat->fresh(['creator:id,nama,gelar_depan,gelar_belakang', 'disposisis']);
        });

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Data surat berhasil diperbarui.',
                'surat' => $updated,
            ]);
        }

        return back()->with('success', 'Data surat berhasil diperbarui.');
    }

    /**
     * Hapus surat beserta file arsip fisiknya.
     */
    public function destroy(Request $request, int $id, TenantFileService $fileService): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        if (!$this->canManage($user)) {
            abort(403, 'Anda tidak memiliki hak akses untuk menghapus surat.');
        }

        [, $unitId] = $this->resolveUnit($user);
        $surat = Surat::where('unit_sppg_id', $unitId)->findOrFail($id);

        if ($surat->file_uuid) {
            $file = TenantFile::where('unit_sppg_id', $unitId)->where('uuid', $surat->file_uuid)->first();
            if ($file) {
                $fileService->deleteFile($file, true);
            }
        }

        $surat->delete();

        return back()->with('success', 'Surat berhasil dihapus.');
    }

    /**
     * Ubah status tindak lanjut surat secara cepat.
     */
    public function quickStatus(Request $request, int $id): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        if (!$this->canManage($user)) {
            abort(403, 'Hanya administrator yang dapat mengubah status utama surat.');
        }

        [, $unitId] = $this->resolveUnit($user);
        $surat = Surat::where('unit_sppg_id', $unitId)->findOrFail($id);

        $validated = $request->validate([
            'status' => ['required', 'in:' . implode(',', self::VALID_STATUSES)],
            'catatan_tindak_lanjut' => ['nullable', 'string'],
        ]);

        $isDone = in_array($validated['status'], ['selesai', 'diarsipkan'], true);
        $perluTindakLanjut = in_array($validated['status'], Surat::OPEN_FOLLOWUP_STATUSES, true)
            ? true
            : ($isDone ? false : $surat->perlu_tindak_lanjut);

        $surat->update([
            'status' => $validated['status'],
            'perlu_tindak_lanjut' => $perluTindakLanjut,
            'catatan_tindak_lanjut' => $validated['catatan_tindak_lanjut'] ?? $surat->catatan_tindak_lanjut,
            'diselesaikan_pada' => $isDone ? ($surat->diselesaikan_pada ?? now()) : null,
        ]);

        return back()->with('success', 'Status surat berhasil diperbarui.');
    }

    /**
     * Tambahkan disposisi pada surat tertentu.
     */
    public function storeDisposisi(Request $request, int $id): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        if (!$this->canManage($user)) {
            abort(403, 'Hanya administrator yang dapat membuat disposisi surat.');
        }

        [, $unitId] = $this->resolveUnit($user);
        $surat = Surat::where('unit_sppg_id', $unitId)->findOrFail($id);

        $validated = $request->validate([
            'ke_user_id' => ['nullable', 'integer'],
            'ke_petugas_id' => ['nullable', 'integer'],
            'ke_nama' => ['nullable', 'string', 'max:150'],
            'instruksi' => ['required', 'string', 'max:2000'],
            'batas_waktu' => ['nullable', 'date'],
        ]);

        $keUser = !empty($validated['ke_user_id'])
            ? User::where('unit_sppg_id', $unitId)->find($validated['ke_user_id'])
            : null;
        $kePetugas = !empty($validated['ke_petugas_id'])
            ? Petugas::where('unit_sppg_id', $unitId)->find($validated['ke_petugas_id'])
            : null;

        $keNama = trim((string) (($validated['ke_nama'] ?? null) ?: ($keUser?->nama_lengkap ?: $kePetugas?->nama ?: '')));
        if ($keNama === '') {
            return back()->withErrors(['ke_nama' => 'Pilih atau isi nama penerima disposisi.']);
        }

        SuratDisposisi::create([
            'surat_id' => $surat->id,
            'unit_sppg_id' => $unitId,
            'dari_user_id' => $user->id,
            'dari_nama' => $user->nama_lengkap ?: $user->nama,
            'ke_user_id' => $keUser?->id,
            'ke_petugas_id' => $kePetugas?->id,
            'ke_nama' => $keNama,
            'instruksi' => trim($validated['instruksi']),
            'batas_waktu' => ($validated['batas_waktu'] ?? null) ?: $surat->batas_tindak_lanjut,
            'status_disposisi' => 'menunggu',
        ]);

        if (!in_array($surat->status, ['selesai', 'diarsipkan'], true)) {
            $surat->update([
                'status' => 'diproses',
                'perlu_tindak_lanjut' => true,
            ]);
        }

        return back()->with('success', "Disposisi berhasil diteruskan ke {$keNama}.");
    }

    /**
     * Perbarui status progres atau hasil disposisi.
     */
    public function updateDisposisi(Request $request, int $disposisiId): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        [, $unitId] = $this->resolveUnit($user);

        $disposisi = SuratDisposisi::with('surat')
            ->where('unit_sppg_id', $unitId)
            ->findOrFail($disposisiId);

        $isAssignedUser = (int) $disposisi->ke_user_id === (int) $user->id;
        if (!$this->canManage($user) && !$isAssignedUser) {
            abort(403, 'Anda tidak berhak memperbarui progres disposisi ini.');
        }

        $validated = $request->validate([
            'status_disposisi' => ['required', 'in:' . implode(',', self::VALID_DISPOSISI_STATUSES)],
            'catatan_hasil' => ['nullable', 'string', 'max:2000'],
        ]);

        $isDone = $validated['status_disposisi'] === 'selesai';

        $disposisi->update([
            'status_disposisi' => $validated['status_disposisi'],
            'catatan_hasil' => $validated['catatan_hasil'] ?? $disposisi->catatan_hasil,
            'diselesaikan_pada' => $isDone ? ($disposisi->diselesaikan_pada ?? now()) : null,
        ]);

        return back()->with('success', 'Progres disposisi berhasil diperbarui.');
    }

    /**
     * Hapus baris disposisi (khusus admin).
     */
    public function destroyDisposisi(Request $request, int $disposisiId): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        if (!$this->canManage($user)) {
            abort(403, 'Anda tidak memiliki hak akses menghapus disposisi.');
        }

        [, $unitId] = $this->resolveUnit($user);
        $disposisi = SuratDisposisi::where('unit_sppg_id', $unitId)->findOrFail($disposisiId);
        $disposisi->delete();

        return back()->with('success', 'Disposisi berhasil dihapus.');
    }

    /**
     * Tambah klasifikasi / format nomor surat baru.
     */
    public function storeKlasifikasi(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        if (!$this->canManage($user)) {
            abort(403, 'Anda tidak memiliki hak akses mengelola klasifikasi surat.');
        }

        [, $unitId] = $this->resolveUnit($user);
        $validated = $request->validate([
            'kode' => ['required', 'string', 'max:20'],
            'nama' => ['required', 'string', 'max:100'],
            'format_nomor' => ['required', 'string', 'max:160'],
            'is_default' => ['boolean'],
        ]);

        $kode = strtoupper(preg_replace('/[^A-Za-z0-9._-]/', '', trim($validated['kode'])));
        if ($kode === '') {
            return back()->withErrors(['kode' => 'Kode klasifikasi tidak valid.']);
        }

        $exists = SuratKlasifikasi::where('unit_sppg_id', $unitId)->where('kode', $kode)->exists();
        if ($exists) {
            return back()->withErrors(['kode' => "Kode klasifikasi \"{$kode}\" sudah ada."]);
        }

        if (!empty($validated['is_default'])) {
            SuratKlasifikasi::where('unit_sppg_id', $unitId)->update(['is_default' => false]);
        }

        $maxUrutan = (int) SuratKlasifikasi::where('unit_sppg_id', $unitId)->max('urutan');

        SuratKlasifikasi::create([
            'unit_sppg_id' => $unitId,
            'kode' => $kode,
            'nama' => trim($validated['nama']),
            'format_nomor' => trim($validated['format_nomor']),
            'is_default' => (bool) ($validated['is_default'] ?? false),
            'is_aktif' => true,
            'urutan' => $maxUrutan + 1,
        ]);

        return back()->with('success', "Klasifikasi {$kode} berhasil ditambahkan.");
    }

    /**
     * Perbarui klasifikasi & format nomor surat.
     */
    public function updateKlasifikasi(Request $request, int $id): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        if (!$this->canManage($user)) {
            abort(403, 'Anda tidak memiliki hak akses mengubah klasifikasi surat.');
        }

        [, $unitId] = $this->resolveUnit($user);
        $klasifikasi = SuratKlasifikasi::where('unit_sppg_id', $unitId)->findOrFail($id);

        $validated = $request->validate([
            'nama' => ['required', 'string', 'max:100'],
            'format_nomor' => ['required', 'string', 'max:160'],
            'is_default' => ['boolean'],
            'is_aktif' => ['boolean'],
        ]);

        if (!empty($validated['is_default'])) {
            SuratKlasifikasi::where('unit_sppg_id', $unitId)
                ->where('id', '!=', $klasifikasi->id)
                ->update(['is_default' => false]);
        }

        $klasifikasi->update([
            'nama' => trim($validated['nama']),
            'format_nomor' => trim($validated['format_nomor']),
            'is_default' => (bool) ($validated['is_default'] ?? false),
            'is_aktif' => (bool) ($validated['is_aktif'] ?? true),
        ]);

        return back()->with('success', "Klasifikasi {$klasifikasi->kode} berhasil diperbarui.");
    }

    /**
     * Hapus klasifikasi surat (kecuali jika tersisa 1).
     */
    public function destroyKlasifikasi(Request $request, int $id): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        if (!$this->canManage($user)) {
            abort(403, 'Anda tidak memiliki hak akses menghapus klasifikasi surat.');
        }

        [, $unitId] = $this->resolveUnit($user);
        $count = SuratKlasifikasi::where('unit_sppg_id', $unitId)->count();
        if ($count <= 1) {
            return back()->with('error', 'Minimal harus ada 1 klasifikasi surat aktif.');
        }

        $klasifikasi = SuratKlasifikasi::where('unit_sppg_id', $unitId)->findOrFail($id);
        $klasifikasi->delete();

        return back()->with('success', "Klasifikasi {$klasifikasi->kode} berhasil dihapus.");
    }

    /**
     * Stream atau unduh file arsip surat pribadi (Cloudflare R2 / TenantFile).
     */
    public function streamFile(Request $request, string $uuid, TenantFileService $fileService): StreamedResponse
    {
        /** @var User $user */
        $user = $request->user();
        [, $unitId] = $this->resolveUnit($user);

        if (!$user->isSuperAdmin() && !$unitId) {
            abort(403, 'Unit SPPG aktif Anda tidak ditemukan.');
        }

        $file = TenantFile::where('uuid', $uuid)->firstOrFail();

        if (!$user->isSuperAdmin() && ($file->unit_sppg_id === null || (int) $file->unit_sppg_id !== (int) $unitId)) {
            abort(403, 'Anda tidak memiliki izin mengakses berkas surat ini.');
        }

        $surat = Surat::where('unit_sppg_id', $unitId)->where('file_uuid', $uuid)->first();
        if ($surat && $surat->sifat_surat === 'rahasia' && !$this->canManage($user) && (int) $surat->created_by !== (int) $user->id) {
            $assigned = $surat->disposisis()->where('ke_user_id', $user->id)->exists();
            if (!$assigned) {
                abort(403, 'Surat ini bersifat rahasia dan tidak didisposisikan kepada Anda.');
            }
        }

        return $fileService->streamResponse($file, $request->boolean('download'));
    }
}
