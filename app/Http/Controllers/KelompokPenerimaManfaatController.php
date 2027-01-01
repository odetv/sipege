<?php

namespace App\Http\Controllers;

use App\Models\BnbaPenerimaManfaat;
use App\Models\DistribusiPenerimaManfaat;
use App\Models\KelompokPenerimaManfaat;
use App\Models\Periode;
use App\Models\Petugas;
use App\Models\RincianPenerimaManfaat;
use App\Models\TenantFile;
use App\Models\TransaksiKeuangan;
use App\Models\WorkOrder;
use App\Models\WorkOrderKelompok;
use App\Services\KpmExcelService;
use App\Services\MasterHistoryService;
use App\Services\TenantFileService;
use App\Services\TenantPathResolver;
use App\Support\MasterExcelHelper;
use App\Support\SpreadsheetSanitizer;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class KelompokPenerimaManfaatController extends Controller
{
    /**
     * Display a listing of Kelompok Penerima Manfaat.
     */
    public function index(Request $request): Response
    {
        $user = $request->user();
        $unitSppg = $user->getCachedUnitSppg();

        if (!$unitSppg) {
            return Inertia::render('DataMaster/PenerimaManfaat/Index', [
                'user' => $user,
                'unitSppg' => null,
                'kelompokList' => [],
                'stats' => [
                    'total_kelompok' => 0,
                    'total_laki_laki' => 0,
                    'total_perempuan' => 0,
                    'total_penerima' => 0,
                ],
                'filters' => $request->only(['search', 'kategori', 'jenis_kepemilikan']),
            ]);
        }

        $asOfDate = $request->filled('tanggal') ? MasterHistoryService::normalizeDate($request->input('tanggal')) : null;
        $memoPayload = null;
        $resolvePayload = function () use (&$memoPayload, $request, $unitSppg, $asOfDate): array {
            if ($memoPayload !== null) {
                return $memoPayload;
            }

            $hasFilter = $request->filled('search') || $request->filled('kategori') || $request->filled('jenis_kepemilikan') || $request->filled('status');

            $filterCollection = function ($collection) use ($request) {
                if ($request->filled('search')) {
                    $search = mb_strtolower(trim((string) $request->input('search')));
                    $collection = $collection->filter(function ($k) use ($search) {
                        return str_contains(mb_strtolower((string) $k->nama_kelompok), $search)
                            || str_contains(mb_strtolower((string) $k->kode_identitas), $search)
                            || str_contains(mb_strtolower((string) $k->nama_kepala), $search)
                            || str_contains(mb_strtolower((string) $k->nama_pic), $search)
                            || str_contains(mb_strtolower((string) $k->desa_kelurahan), $search)
                            || str_contains(mb_strtolower((string) $k->kecamatan), $search)
                            || str_contains(mb_strtolower((string) $k->kabupaten), $search);
                    });
                }
                if ($request->filled('kategori')) {
                    $kat = $request->input('kategori');
                    $collection = $collection->filter(fn ($k) => $k->kategori === $kat);
                }
                if ($request->filled('jenis_kepemilikan')) {
                    $jk = $request->input('jenis_kepemilikan');
                    $collection = $collection->filter(fn ($k) => $k->jenis_kepemilikan === $jk);
                }
                if ($request->filled('status')) {
                    $statusVal = strtolower(trim((string) $request->input('status')));
                    if ($statusVal === 'aktif') {
                        $collection = $collection->filter(fn ($k) => (bool) $k->is_aktif);
                    } elseif ($statusVal === 'nonaktif') {
                        $collection = $collection->filter(fn ($k) => !(bool) $k->is_aktif);
                    }
                }
                return $collection->values();
            };

            if ($asOfDate) {
                $histGrouped = \App\Models\KelompokPenerimaManfaatHistory::where('unit_sppg_id', $unitSppg->id)
                    ->with('changedByUser:id,nama')
                    ->orderByDesc('berlaku_mulai')
                    ->orderByDesc('id')
                    ->get()
                    ->groupBy('kelompok_penerima_manfaat_id');

                $allKelompok = MasterHistoryService::kpmAsOf($unitSppg->id, $asOfDate)
                    ->map(function ($k) use ($histGrouped) {
                        $k->setAttribute('histories', ($histGrouped[$k->id] ?? collect())->take(40)->values());
                        return $k;
                    });
                $kelompokList = $hasFilter ? $filterCollection($allKelompok) : $allKelompok;
            } else {
                $allKelompok = KelompokPenerimaManfaat::where('unit_sppg_id', $unitSppg->id)
                    ->with([
                        'rincian',
                        'histories' => fn ($q) => $q->with('changedByUser:id,nama')->limit(40),
                    ])
                    ->orderBy('is_aktif', 'desc')
                    ->orderBy('id', 'asc')
                    ->get();
                $kelompokList = $hasFilter ? $filterCollection($allKelompok) : $allKelompok;
            }

            $pksUuids = $allKelompok->pluck('pks_file_uuid')->filter()->unique()->values();
            $pksFileMap = [];
            if ($pksUuids->isNotEmpty()) {
                $pksFiles = TenantFile::whereIn('uuid', $pksUuids)
                    ->where('unit_sppg_id', $unitSppg->id)
                    ->get(['uuid', 'original_name', 'size_bytes', 'mime_type', 'created_at']);
                foreach ($pksFiles as $tf) {
                    $pksFileMap[$tf->uuid] = [
                        'uuid' => $tf->uuid,
                        'original_name' => $tf->original_name,
                        'size_bytes' => (int) $tf->size_bytes,
                        'size_kb' => round(((int) $tf->size_bytes) / 1024, 1),
                        'stream_url' => route('files.stream', ['uuid' => $tf->uuid], false),
                        'download_url' => route('files.download', ['uuid' => $tf->uuid], false),
                    ];
                }
            }
            $bnbaAggMap = [];
            if (!$asOfDate && $allKelompok->isNotEmpty()) {
                $kpmIds = $allKelompok->pluck('id')->all();
                $aggRows = BnbaPenerimaManfaat::whereIn('kelompok_penerima_manfaat_id', $kpmIds)
                    ->selectRaw("kelompok_penerima_manfaat_id, TRIM(COALESCE(sub_kategori, '')) as sub_kategori, UPPER(TRIM(COALESCE(jenis_kelamin, ''))) as jk, COUNT(*) as cnt")
                    ->groupByRaw("kelompok_penerima_manfaat_id, TRIM(COALESCE(sub_kategori, '')), UPPER(TRIM(COALESCE(jenis_kelamin, '')))")
                    ->get();
                foreach ($aggRows as $ar) {
                    $kid = (int) $ar->kelompok_penerima_manfaat_id;
                    $sheet = trim((string) $ar->sub_kategori);
                    if ($sheet === '') {
                        continue;
                    }
                    $jk = strtoupper(trim((string) $ar->jk));
                    if (!isset($bnbaAggMap[$kid][$sheet])) {
                        $bnbaAggMap[$kid][$sheet] = ['l' => 0, 'p' => 0, 'unknown' => 0, 'total' => 0];
                    }
                    $cnt = (int) $ar->cnt;
                    if ($jk === 'L') {
                        $bnbaAggMap[$kid][$sheet]['l'] += $cnt;
                    } elseif ($jk === 'P') {
                        $bnbaAggMap[$kid][$sheet]['p'] += $cnt;
                    } else {
                        $bnbaAggMap[$kid][$sheet]['unknown'] += $cnt;
                    }
                    $bnbaAggMap[$kid][$sheet]['total'] += $cnt;
                }
            }

            $kelompokList = $kelompokList->map(function ($k) use ($pksFileMap, $bnbaAggMap, $asOfDate) {
                $k->setAttribute('pks_file', $k->pks_file_uuid ? ($pksFileMap[$k->pks_file_uuid] ?? null) : null);
                $k->setAttribute(
                    'bnba_sync',
                    $asOfDate ? null : self::buildBnbaSyncComparison($k, $bnbaAggMap[$k->id] ?? [])
                );
                return $k;
            });

            $allKelompokAktif = $allKelompok->where('is_aktif', true);
            $allKelompokNonaktif = $allKelompok->where('is_aktif', false);

            $totalAktif = $allKelompokAktif->count();
            $totalNonaktif = $allKelompokNonaktif->count();

            $totalSekolahAktif = $allKelompokAktif->where('kategori', '!=', 'Posyandu')->count();
            $totalPosyanduAktif = $allKelompokAktif->where('kategori', 'Posyandu')->count();
            $totalSekolahNonaktif = $allKelompokNonaktif->where('kategori', '!=', 'Posyandu')->count();
            $totalPosyanduNonaktif = $allKelompokNonaktif->where('kategori', 'Posyandu')->count();

            $summary = [
                'total_kelompok' => $allKelompok->count(),
                'total_aktif' => $totalAktif,
                'total_nonaktif' => $totalNonaktif,
                'total_sekolah' => $allKelompok->where('kategori', '!=', 'Posyandu')->count(),
                'total_posyandu' => $allKelompok->where('kategori', 'Posyandu')->count(),
                'total_sekolah_aktif' => $totalSekolahAktif,
                'total_posyandu_aktif' => $totalPosyanduAktif,
                'total_sekolah_nonaktif' => $totalSekolahNonaktif,
                'total_posyandu_nonaktif' => $totalPosyanduNonaktif,
                // Statistik utama dihitung dari KPM aktif dilayani
                'total_penerima' => (int) $allKelompokAktif->sum('total_penerima'),
                'total_penerima_nonaktif' => (int) $allKelompokNonaktif->sum('total_penerima'),
                'total_penerima_semua' => (int) $allKelompok->sum('total_penerima'),
                'total_laki_laki' => (int) $allKelompokAktif->sum('total_laki_laki'),
                'total_laki_laki_nonaktif' => (int) $allKelompokNonaktif->sum('total_laki_laki'),
                'total_perempuan' => (int) $allKelompokAktif->sum('total_perempuan'),
                'total_perempuan_nonaktif' => (int) $allKelompokNonaktif->sum('total_perempuan'),
                'total_porsi_kecil' => (int) $allKelompokAktif->sum('total_porsi_kecil'),
                'total_porsi_kecil_nonaktif' => (int) $allKelompokNonaktif->sum('total_porsi_kecil'),
                'total_porsi_besar' => (int) $allKelompokAktif->sum('total_porsi_besar'),
                'total_porsi_besar_nonaktif' => (int) $allKelompokNonaktif->sum('total_porsi_besar'),
            ];

            $historyDates = MasterHistoryService::historyDateSummary(
                \App\Models\KelompokPenerimaManfaatHistory::class,
                $unitSppg->id
            );

            return $memoPayload = [
                'kelompokList' => $kelompokList,
                'summary' => $summary,
                'historyDates' => $historyDates,
            ];
        };

        $kepalaPetugas = Petugas::where('unit_sppg_id', $unitSppg->id)
            ->where('status', 'Aktif')
            ->where(function ($q) {
                $q->whereRaw('LOWER(jabatan) LIKE ?', ['%kepala sppg%'])
                  ->orWhereRaw('LOWER(jabatan) LIKE ?', ['%kepala unit%']);
            })
            ->first();
        $kepalaSppg = (string) ($kepalaPetugas?->nama ?: ($unitSppg->user?->nama ?? ''));

        return Inertia::render('DataMaster/PenerimaManfaat/Index', [
            'user' => $user,
            'unitSppg' => $unitSppg,
            'kepalaSppg' => $kepalaSppg,
            'kelompokList' => Inertia::defer(fn () => $resolvePayload()['kelompokList']),
            'stats' => Inertia::defer(fn () => $resolvePayload()['summary']),
            'summary' => Inertia::defer(fn () => $resolvePayload()['summary']),
            'historyDates' => Inertia::defer(fn () => $resolvePayload()['historyDates']),
            'asOfDate' => $asOfDate,
            'filters' => [
                'search' => $request->input('search', ''),
                'kategori' => $request->input('kategori', ''),
                'jenis_kepemilikan' => $request->input('jenis_kepemilikan', ''),
                'status' => $request->input('status', ''),
                'tanggal' => $asOfDate ?? '',
            ],
        ]);
    }

    /**
     * Show the form for creating a new Kelompok Penerima Manfaat.
     */
    public function create(Request $request): Response|RedirectResponse
    {
        $user = $request->user();
        $unitSppg = $user?->getCachedUnitSppg();

        if (!$unitSppg) {
            return redirect()->route('dashboard')->with('error', 'Silakan lengkapi profil Unit SPPG terlebih dahulu.');
        }

        return Inertia::render('DataMaster/PenerimaManfaat/Create', [
            'user' => $user,
            'unitSppg' => $unitSppg,
        ]);
    }

    /**
     * Store a newly created Kelompok Penerima Manfaat in storage.
     */
    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $unitSppg = $user?->getCachedUnitSppg();

        if (!$unitSppg) {
            return redirect()->route('dashboard')->with('error', 'Data Unit SPPG tidak ditemukan.');
        }

        $validated = $request->validate([
            'nama_kelompok' => ['required', 'string', 'max:255'],
            'is_aktif' => ['nullable', 'boolean'],
            'kategori' => ['required', 'string', 'in:TK,RA,PAUD,SD,MI,SMP,MTs,SMA,SMK,MA,MAK,Posyandu,SD/MI,SMP/MTs,SMA/MA,TK/RA'],
            'jenis_kepemilikan' => ['required', 'string', 'in:Negeri,Swasta'],
            'tipe_identitas' => ['required', 'string', 'in:NPSN,NSPP,NSM,NSNP,TPK,Lainnya'],
            'kode_identitas' => ['required', 'string', 'max:100'],
            'nama_kepala' => ['required', 'string', 'max:255'],
            'email_kepala' => ['required', 'email', 'max:255'],
            'telepon_kepala' => ['required', 'string', 'regex:/^62[0-9]{8,15}$/'],
            'nama_pic' => ['required', 'string', 'max:255'],
            'email_pic' => ['required', 'email', 'max:255'],
            'telepon_pic' => ['required', 'string', 'regex:/^62[0-9]{8,15}$/'],
            'provinsi' => ['required', 'string', 'max:100'],
            'kabupaten' => ['required', 'string', 'max:100'],
            'kecamatan' => ['required', 'string', 'max:100'],
            'desa_kelurahan' => ['required', 'string', 'max:100'],
            'kode_pos' => ['required', 'numeric', 'digits:5'],
            'alamat_lengkap' => ['required', 'string'],
            'latitude' => ['required', 'numeric'],
            'longitude' => ['required', 'numeric'],
            'jumlah_kader' => $request->input('kategori') === 'Posyandu' ? ['required', 'integer', 'min:1'] : ['nullable'],
            'alergi_porsi_kecil' => ['nullable', 'integer', 'min:0'],
            'alergi_porsi_besar' => ['nullable', 'integer', 'min:0'],
            'keterangan_alergi' => ['nullable', 'array'],
            'keterangan_alergi.*' => ['nullable'],
            'rincian' => ['required', 'array', 'min:1'],
            'rincian.*.sub_kategori' => ['required', 'string', 'max:255'],
            'rincian.*.waktu_batas_makan' => ['required', 'string', 'max:10'],
            'rincian.*.jumlah_laki_laki' => ['required', 'integer', 'min:0'],
            'rincian.*.jumlah_perempuan' => ['required', 'integer', 'min:0'],
            'berlaku_mulai' => ['nullable', 'date'],
            'alasan_perubahan' => ['nullable', 'string', 'max:255'],
        ], [
            'nama_kelompok.required' => 'Nama kelompok penerima manfaat wajib diisi.',
            'kategori.required' => 'Kategori penerima manfaat wajib dipilih.',
            'jenis_kepemilikan.required' => 'Jenis kepemilikan wajib dipilih.',
            'tipe_identitas.required' => 'Tipe identitas wajib dipilih.',
            'kode_identitas.required' => 'Kode identitas wajib diisi.',
            'nama_kepala.required' => 'Nama Kepala Satuan / Pimpinan wajib diisi.',
            'email_kepala.required' => 'Email Kepala Satuan / Pimpinan wajib diisi.',
            'email_kepala.email' => 'Format email Kepala Satuan tidak valid.',
            'telepon_kepala.required' => 'Nomor telepon Kepala Satuan wajib diisi.',
            'telepon_kepala.regex' => 'Format nomor telepon Kepala Satuan harus diawali 62 (contoh: 6281234567890).',
            'nama_pic.required' => 'Nama PIC wajib diisi.',
            'email_pic.required' => 'Email PIC wajib diisi.',
            'email_pic.email' => 'Format email PIC tidak valid.',
            'telepon_pic.required' => 'Nomor telepon PIC wajib diisi.',
            'telepon_pic.regex' => 'Format nomor telepon PIC harus diawali 62 (contoh: 6281234567890).',
            'kode_pos.digits' => 'Kode pos harus 5 digit angka.',
            'alamat_lengkap.required' => 'Alamat lengkap wajib diisi.',
            'latitude.required' => 'Titik koordinat (Latitude) wajib ditentukan.',
            'longitude.required' => 'Titik koordinat (Longitude) wajib ditentukan.',
            'jumlah_kader.required_if' => 'Jumlah kader posyandu wajib diisi minimal 1 orang.',
            'jumlah_kader.min' => 'Jumlah kader posyandu minimal 1 orang.',
            'rincian.required' => 'Rincian jumlah penerima manfaat wajib diisi.',
            'rincian.*.waktu_batas_makan.required' => 'Waktu batas makan setiap sub kategori wajib diisi.',
        ]);

        $isAktif = $request->has('is_aktif') ? $request->boolean('is_aktif') : true;
        $validated['is_aktif'] = $isAktif;
        $effectiveDate = MasterHistoryService::normalizeDate($validated['berlaku_mulai'] ?? null);
        $alasan = trim((string) ($validated['alasan_perubahan'] ?? '')) ?: 'Pendaftaran kelompok penerima manfaat baru';

        DB::transaction(function () use ($validated, $unitSppg, $request, $effectiveDate, $alasan, $user) {
            $totalLakiLaki = 0;
            $totalPerempuan = 0;
            $totalPorsiKecil = 0;
            $totalPorsiBesar = 0;

            foreach ($validated['rincian'] as $item) {
                $l = (int) ($item['jumlah_laki_laki'] ?? 0);
                $p = (int) ($item['jumlah_perempuan'] ?? 0);
                $tot = $l + $p;
                $totalLakiLaki += $l;
                $totalPerempuan += $p;

                $jenisPorsi = self::determineJenisPorsi($item['sub_kategori'], $validated['kategori']);
                if ($jenisPorsi === 'Porsi Kecil') {
                    $totalPorsiKecil += $tot;
                } else {
                    $totalPorsiBesar += $tot;
                }
            }

            $totalPenerima = $totalLakiLaki + $totalPerempuan;

            $alergiData = self::processAlergiData(
                $validated['keterangan_alergi'] ?? [],
                $validated['alergi_porsi_kecil'] ?? 0,
                $validated['alergi_porsi_besar'] ?? 0
            );

            $kelompok = KelompokPenerimaManfaat::create([
                'unit_sppg_id' => $unitSppg->id,
                'nama_kelompok' => $validated['nama_kelompok'],
                'is_aktif' => $validated['is_aktif'],
                'kategori' => $validated['kategori'],
                'jenis_kepemilikan' => $validated['jenis_kepemilikan'],
                'tipe_identitas' => $validated['tipe_identitas'],
                'kode_identitas' => $validated['kode_identitas'],
                'nama_kepala' => $validated['nama_kepala'],
                'email_kepala' => $validated['email_kepala'],
                'telepon_kepala' => $validated['telepon_kepala'],
                'nama_pic' => $validated['nama_pic'],
                'email_pic' => $validated['email_pic'],
                'telepon_pic' => $validated['telepon_pic'],
                'provinsi' => $validated['provinsi'],
                'kabupaten' => $validated['kabupaten'],
                'kecamatan' => $validated['kecamatan'],
                'desa_kelurahan' => $validated['desa_kelurahan'],
                'kode_pos' => $validated['kode_pos'],
                'alamat_lengkap' => $validated['alamat_lengkap'],
                'latitude' => $validated['latitude'],
                'longitude' => $validated['longitude'],
                'jumlah_kader' => $validated['kategori'] === 'Posyandu' ? (int) ($validated['jumlah_kader'] ?? 0) : 0,
                'total_laki_laki' => $totalLakiLaki,
                'total_perempuan' => $totalPerempuan,
                'total_porsi_kecil' => $totalPorsiKecil,
                'total_porsi_besar' => $totalPorsiBesar,
                'total_penerima' => $totalPenerima,
                'alergi_porsi_kecil' => $alergiData['alergi_porsi_kecil'],
                'alergi_porsi_besar' => $alergiData['alergi_porsi_besar'],
                'keterangan_alergi' => $alergiData['keterangan_alergi'],
            ]);

            $sortedRincian = self::sortRincianArray($validated['rincian'], $validated['kategori']);
            foreach ($sortedRincian as $item) {
                $l = (int) ($item['jumlah_laki_laki'] ?? 0);
                $p = (int) ($item['jumlah_perempuan'] ?? 0);
                $jenisPorsi = self::determineJenisPorsi($item['sub_kategori'], $validated['kategori']);

                RincianPenerimaManfaat::create([
                    'kelompok_penerima_manfaat_id' => $kelompok->id,
                    'sub_kategori' => $item['sub_kategori'],
                    'jenis_porsi' => $jenisPorsi,
                    'waktu_batas_makan' => $item['waktu_batas_makan'] ?? '11:00',
                    'jumlah_laki_laki' => $l,
                    'jumlah_perempuan' => $p,
                    'total' => $l + $p,
                ]);
            }
            MasterHistoryService::recordKpmVersion(
                $kelompok->fresh(['rincian']),
                $effectiveDate,
                'versioned',
                $alasan,
                $user->id
            );
            KelompokPenerimaManfaat::clearUnitCache($unitSppg->id);
        });

        return redirect()->route('penerima-manfaat.index')->with('success', 'Data Kelompok Penerima Manfaat berhasil disimpan.');
    }

    /**
     * Show the form for editing the specified Kelompok Penerima Manfaat.
     */
    public function edit(Request $request, KelompokPenerimaManfaat $penerima_manfaat): Response|RedirectResponse
    {
        $user = $request->user();
        $unitSppg = $user?->getCachedUnitSppg();

        if (!$unitSppg || $penerima_manfaat->unit_sppg_id !== $unitSppg->id) {
            return redirect()->route('penerima-manfaat.index')->with('error', 'Akses tidak diizinkan atau data tidak ditemukan.');
        }

        $penerima_manfaat->load('rincian');

        return Inertia::render('DataMaster/PenerimaManfaat/Edit', [
            'user' => $user,
            'unitSppg' => $unitSppg,
            'kelompok' => $penerima_manfaat,
            'bnbaSync' => self::buildBnbaSyncComparison($penerima_manfaat),
        ]);
    }

    /**
     * Dapatkan daftar urutan resmi subkategori berdasarkan jenjang / kategori.
     */
    public static function getSubKategoriOrder(string $kategori): array
    {
        return match ($kategori) {
            'TK', 'RA', 'PAUD', 'TK/RA', 'TK/RA/PAUD' => [
                'Pelajar',
                'Pendukung (Guru)',
                'Pendukung (Tenaga Kependidikan)',
                'Pendukung (Satpam)',
                'Pendukung (Lainnya)',
            ],
            'SD', 'MI', 'SD/MI' => [
                'Kelas 1',
                'Kelas 2',
                'Kelas 3',
                'Kelas 4',
                'Kelas 5',
                'Kelas 6',
                'Pendukung (Guru)',
                'Pendukung (Tenaga Kependidikan)',
                'Pendukung (Satpam)',
                'Pendukung (Lainnya)',
            ],
            'SMP', 'MTs', 'SMP/MTs' => [
                'Kelas 7',
                'Kelas 8',
                'Kelas 9',
                'Pendukung (Guru)',
                'Pendukung (Tenaga Kependidikan)',
                'Pendukung (Satpam)',
                'Pendukung (Lainnya)',
            ],
            'SMA', 'SMK', 'MA', 'MAK', 'SMA/MA', 'SMA/SMK', 'SMA/SMK/MA' => [
                'Kelas 10',
                'Kelas 11',
                'Kelas 12',
                'Pendukung (Guru)',
                'Pendukung (Tenaga Kependidikan)',
                'Pendukung (Satpam)',
                'Pendukung (Lainnya)',
            ],
            'Posyandu' => [
                'Ibu Hamil',
                'Ibu Menyusui',
                'Balita',
                'Pendukung (Lainnya)',
            ],
            default => [
                'Penerima Utama',
                'Pendukung (Guru)',
                'Pendukung (Tenaga Kependidikan)',
                'Pendukung (Satpam)',
                'Pendukung (Lainnya)',
            ],
        };
    }

    /**
     * Urutkan array rincian sesuai urutan resmi kategori.
     */
    public static function sortRincianArray(array $rincianList, string $kategori): array
    {
        $order = self::getSubKategoriOrder($kategori);
        usort($rincianList, function ($a, $b) use ($order) {
            $subA = $a['sub_kategori'] ?? '';
            $subB = $b['sub_kategori'] ?? '';
            $posA = array_search($subA, $order);
            $posB = array_search($subB, $order);
            $idxA = $posA === false ? 999 : $posA;
            $idxB = $posB === false ? 999 : $posB;
            return $idxA <=> $idxB;
        });
        return $rincianList;
    }

    /**
     * Helper untuk menentukan jenis porsi secara otomatis berdasarkan subkategori & jenjang.
     */
    public static function determineJenisPorsi(string $subKategori, string $kategori): string
    {
        $porsiMap = [
            'Pelajar' => 'Porsi Kecil',
            'Kelas 1' => 'Porsi Kecil',
            'Kelas 2' => 'Porsi Kecil',
            'Kelas 3' => 'Porsi Kecil',
            'Kelas 4' => 'Porsi Besar',
            'Kelas 5' => 'Porsi Besar',
            'Kelas 6' => 'Porsi Besar',
            'Kelas 7' => 'Porsi Besar',
            'Kelas 8' => 'Porsi Besar',
            'Kelas 9' => 'Porsi Besar',
            'Kelas 10' => 'Porsi Besar',
            'Kelas 11' => 'Porsi Besar',
            'Kelas 12' => 'Porsi Besar',
            'Ibu Hamil' => 'Porsi Besar',
            'Ibu Menyusui' => 'Porsi Besar',
            'Balita' => 'Porsi Kecil',
            'Pendukung (Guru)' => 'Porsi Besar',
            'Pendukung (Tenaga Kependidikan)' => 'Porsi Besar',
            'Pendukung (Satpam)' => 'Porsi Besar',
            'Pendukung (Lainnya)' => 'Porsi Besar',
        ];

        if (isset($porsiMap[$subKategori])) {
            return $porsiMap[$subKategori];
        }

        if (
            str_contains($subKategori, 'Balita') ||
            str_contains($subKategori, 'Kelas 1') ||
            str_contains($subKategori, 'Kelas 2') ||
            str_contains($subKategori, 'Kelas 3') ||
            ($subKategori === 'Pelajar' && in_array($kategori, ['TK', 'RA', 'PAUD']))
        ) {
            return 'Porsi Kecil';
        }

        return 'Porsi Besar';
    }

    /**
     * Update the specified Kelompok Penerima Manfaat in storage.
     */
    public function update(Request $request, KelompokPenerimaManfaat $penerima_manfaat): RedirectResponse
    {
        $user = $request->user();
        $unitSppg = $user?->getCachedUnitSppg();

        if (!$unitSppg || $penerima_manfaat->unit_sppg_id !== $unitSppg->id) {
            return redirect()->route('penerima-manfaat.index')->with('error', 'Akses tidak diizinkan.');
        }

        $validated = $request->validate([
            'nama_kelompok' => ['required', 'string', 'max:255'],
            'is_aktif' => ['nullable', 'boolean'],
            'kategori' => ['required', 'string', 'in:TK,RA,PAUD,SD,MI,SMP,MTs,SMA,SMK,MA,MAK,Posyandu,SD/MI,SMP/MTs,SMA/MA,TK/RA'],
            'jenis_kepemilikan' => ['required', 'string', 'in:Negeri,Swasta'],
            'tipe_identitas' => ['required', 'string', 'in:NPSN,NSPP,NSM,NSNP,TPK,Lainnya'],
            'kode_identitas' => ['required', 'string', 'max:100'],
            'nama_kepala' => ['required', 'string', 'max:255'],
            'email_kepala' => ['required', 'email', 'max:255'],
            'telepon_kepala' => ['required', 'string', 'regex:/^62[0-9]{8,15}$/'],
            'nama_pic' => ['required', 'string', 'max:255'],
            'email_pic' => ['required', 'email', 'max:255'],
            'telepon_pic' => ['required', 'string', 'regex:/^62[0-9]{8,15}$/'],
            'provinsi' => ['required', 'string', 'max:100'],
            'kabupaten' => ['required', 'string', 'max:100'],
            'kecamatan' => ['required', 'string', 'max:100'],
            'desa_kelurahan' => ['required', 'string', 'max:100'],
            'kode_pos' => ['required', 'numeric', 'digits:5'],
            'alamat_lengkap' => ['required', 'string'],
            'latitude' => ['required', 'numeric'],
            'longitude' => ['required', 'numeric'],
            'jumlah_kader' => $request->input('kategori') === 'Posyandu' ? ['required', 'integer', 'min:1'] : ['nullable'],
            'alergi_porsi_kecil' => ['nullable', 'integer', 'min:0'],
            'alergi_porsi_besar' => ['nullable', 'integer', 'min:0'],
            'keterangan_alergi' => ['nullable', 'array'],
            'keterangan_alergi.*' => ['nullable'],
            'rincian' => ['required', 'array', 'min:1'],
            'rincian.*.sub_kategori' => ['required', 'string', 'max:255'],
            'rincian.*.waktu_batas_makan' => ['required', 'string', 'max:10'],
            'rincian.*.jumlah_laki_laki' => ['required', 'integer', 'min:0'],
            'rincian.*.jumlah_perempuan' => ['required', 'integer', 'min:0'],
            'history_mode' => ['nullable', 'string', 'in:versioned,typo'],
            'berlaku_mulai' => ['nullable', 'date'],
            'alasan_perubahan' => ['nullable', 'string', 'max:255'],
        ], [
            'nama_kelompok.required' => 'Nama kelompok penerima manfaat wajib diisi.',
            'kategori.required' => 'Kategori penerima manfaat wajib dipilih.',
            'jenis_kepemilikan.required' => 'Jenis kepemilikan wajib dipilih.',
            'tipe_identitas.required' => 'Tipe identitas wajib dipilih.',
            'kode_identitas.required' => 'Kode identitas wajib diisi.',
            'nama_kepala.required' => 'Nama Kepala Satuan / Pimpinan wajib diisi.',
            'email_kepala.required' => 'Email Kepala Satuan / Pimpinan wajib diisi.',
            'email_kepala.email' => 'Format email Kepala Satuan tidak valid.',
            'telepon_kepala.required' => 'Nomor telepon Kepala Satuan wajib diisi.',
            'telepon_kepala.regex' => 'Format nomor telepon Kepala Satuan harus diawali 62 (contoh: 6281234567890).',
            'nama_pic.required' => 'Nama PIC wajib diisi.',
            'email_pic.required' => 'Email PIC wajib diisi.',
            'email_pic.email' => 'Format email PIC tidak valid.',
            'telepon_pic.required' => 'Nomor telepon PIC wajib diisi.',
            'telepon_pic.regex' => 'Format nomor telepon PIC harus diawali 62 (contoh: 6281234567890).',
            'kode_pos.digits' => 'Kode pos harus 5 digit angka.',
            'alamat_lengkap.required' => 'Alamat lengkap wajib diisi.',
            'latitude.required' => 'Titik koordinat (Latitude) wajib ditentukan.',
            'longitude.required' => 'Titik koordinat (Longitude) wajib ditentukan.',
            'jumlah_kader.required_if' => 'Jumlah kader posyandu wajib diisi minimal 1 orang.',
            'jumlah_kader.min' => 'Jumlah kader posyandu minimal 1 orang.',
            'rincian.required' => 'Rincian jumlah penerima manfaat wajib diisi.',
            'rincian.*.waktu_batas_makan.required' => 'Waktu batas makan setiap sub kategori wajib diisi.',
        ]);

        $isAktif = $request->has('is_aktif') ? $request->boolean('is_aktif') : $penerima_manfaat->is_aktif;
        $validated['is_aktif'] = $isAktif;
        $historyMode = $validated['history_mode'] ?? 'versioned';
        $effectiveDate = MasterHistoryService::normalizeDate($validated['berlaku_mulai'] ?? null);
        $alasan = trim((string) ($validated['alasan_perubahan'] ?? '')) ?: ($historyMode === 'typo' ? 'Koreksi salah ketik data PM' : 'Pembaruan data kelompok penerima manfaat');

        DB::transaction(function () use ($validated, $penerima_manfaat, $unitSppg, $request, $historyMode, $effectiveDate, $alasan, $user) {
            $totalLakiLaki = 0;
            $totalPerempuan = 0;
            $totalPorsiKecil = 0;
            $totalPorsiBesar = 0;

            foreach ($validated['rincian'] as $item) {
                $l = (int) ($item['jumlah_laki_laki'] ?? 0);
                $p = (int) ($item['jumlah_perempuan'] ?? 0);
                $tot = $l + $p;
                $totalLakiLaki += $l;
                $totalPerempuan += $p;

                $jenisPorsi = self::determineJenisPorsi($item['sub_kategori'], $validated['kategori']);
                if ($jenisPorsi === 'Porsi Kecil') {
                    $totalPorsiKecil += $tot;
                } else {
                    $totalPorsiBesar += $tot;
                }
            }

            $totalPenerima = $totalLakiLaki + $totalPerempuan;

            $alergiData = self::processAlergiData(
                $validated['keterangan_alergi'] ?? [],
                $validated['alergi_porsi_kecil'] ?? 0,
                $validated['alergi_porsi_besar'] ?? 0
            );

            $penerima_manfaat->update([
                'nama_kelompok' => $validated['nama_kelompok'],
                'is_aktif' => $validated['is_aktif'],
                'kategori' => $validated['kategori'],
                'jenis_kepemilikan' => $validated['jenis_kepemilikan'],
                'tipe_identitas' => $validated['tipe_identitas'],
                'kode_identitas' => $validated['kode_identitas'],
                'nama_kepala' => $validated['nama_kepala'],
                'email_kepala' => $validated['email_kepala'],
                'telepon_kepala' => $validated['telepon_kepala'],
                'nama_pic' => $validated['nama_pic'],
                'email_pic' => $validated['email_pic'],
                'telepon_pic' => $validated['telepon_pic'],
                'provinsi' => $validated['provinsi'],
                'kabupaten' => $validated['kabupaten'],
                'kecamatan' => $validated['kecamatan'],
                'desa_kelurahan' => $validated['desa_kelurahan'],
                'kode_pos' => $validated['kode_pos'],
                'alamat_lengkap' => $validated['alamat_lengkap'],
                'latitude' => $validated['latitude'],
                'longitude' => $validated['longitude'],
                'jumlah_kader' => $validated['kategori'] === 'Posyandu' ? (int) ($validated['jumlah_kader'] ?? 0) : 0,
                'total_laki_laki' => $totalLakiLaki,
                'total_perempuan' => $totalPerempuan,
                'total_porsi_kecil' => $totalPorsiKecil,
                'total_porsi_besar' => $totalPorsiBesar,
                'total_penerima' => $totalPenerima,
                'alergi_porsi_kecil' => $alergiData['alergi_porsi_kecil'],
                'alergi_porsi_besar' => $alergiData['alergi_porsi_besar'],
                'keterangan_alergi' => $alergiData['keterangan_alergi'],
            ]);

            // Sync rincian: delete old and recreate
            $penerima_manfaat->rincian()->delete();

            $sortedRincian = self::sortRincianArray($validated['rincian'], $validated['kategori']);
            foreach ($sortedRincian as $item) {
                $l = (int) ($item['jumlah_laki_laki'] ?? 0);
                $p = (int) ($item['jumlah_perempuan'] ?? 0);
                $jenisPorsi = self::determineJenisPorsi($item['sub_kategori'], $validated['kategori']);

                RincianPenerimaManfaat::create([
                    'kelompok_penerima_manfaat_id' => $penerima_manfaat->id,
                    'sub_kategori' => $item['sub_kategori'],
                    'jenis_porsi' => $jenisPorsi,
                    'waktu_batas_makan' => $item['waktu_batas_makan'] ?? '11:00',
                    'jumlah_laki_laki' => $l,
                    'jumlah_perempuan' => $p,
                    'total' => $l + $p,
                ]);
            }
            MasterHistoryService::recordKpmVersion(
                $penerima_manfaat->fresh(['rincian']),
                $effectiveDate,
                $historyMode,
                $alasan,
                $user->id
            );
            KelompokPenerimaManfaat::clearUnitCache($unitSppg->id);
        });

        return redirect()->route('penerima-manfaat.index')->with('success', 'Data Kelompok Penerima Manfaat berhasil diperbarui (riwayat tanggal efektif terjaga).');
    }

    /**
     * Mengarsipkan Kelompok Penerima Manfaat (soft delete + riwayat nonaktif).
     */
    public function destroy(Request $request, KelompokPenerimaManfaat $penerima_manfaat): RedirectResponse
    {
        $user = $request->user();
        $unitSppg = $user?->getCachedUnitSppg();

        if (!$unitSppg || $penerima_manfaat->unit_sppg_id !== $unitSppg->id) {
            return redirect()->route('penerima-manfaat.index')->with('error', 'Akses tidak diizinkan.');
        }

        $effectiveDate = MasterHistoryService::normalizeDate($request->input('berlaku_mulai'));
        DB::transaction(function () use ($penerima_manfaat, $unitSppg, $effectiveDate, $user) {
            $penerima_manfaat->update(['is_aktif' => false]);
            MasterHistoryService::recordKpmVersion(
                $penerima_manfaat->fresh(['rincian']),
                $effectiveDate,
                'versioned',
                'Diarsipkan / Dinonaktifkan dari daftar aktif',
                $user->id
            );
            $penerima_manfaat->delete();
            KelompokPenerimaManfaat::clearUnitCache($unitSppg->id);
        });

        return redirect()->route('penerima-manfaat.index')->with('success', 'Kelompok Penerima Manfaat berhasil diarsipkan (jejak WO, distribusi & insentif lama tetap terjaga).');
    }

    /**
     * Setel status aktif atau nonaktif KPM.
     */
    public function toggleStatus(Request $request, KelompokPenerimaManfaat $penerima_manfaat): RedirectResponse
    {
        $user = $request->user();
        $unitSppg = $user?->getCachedUnitSppg();

        if (!$unitSppg || $penerima_manfaat->unit_sppg_id !== $unitSppg->id) {
            return redirect()->route('penerima-manfaat.index')->with('error', 'Akses tidak diizinkan.');
        }

        $newStatus = !$penerima_manfaat->is_aktif;
        $effectiveDate = MasterHistoryService::normalizeDate($request->input('berlaku_mulai'));
        $alasan = trim((string) $request->input('alasan_perubahan', '')) ?: ($newStatus ? 'Kelompok PM diaktifkan kembali' : 'Kelompok PM dinonaktifkan');

        DB::transaction(function () use ($penerima_manfaat, $newStatus, $effectiveDate, $alasan, $user, $unitSppg) {
            $penerima_manfaat->update(['is_aktif' => $newStatus]);
            MasterHistoryService::recordKpmVersion(
                $penerima_manfaat->fresh(['rincian']),
                $effectiveDate,
                'versioned',
                $alasan,
                $user->id
            );
            KelompokPenerimaManfaat::clearUnitCache($unitSppg->id);
        });

        $statusText = $newStatus ? 'diaktifkan' : 'dinonaktifkan';
        return back()->with('success', "Kelompok {$penerima_manfaat->nama_kelompok} berhasil {$statusText}.");
    }

    /**
     * Hitung perbandingan jumlah rincian sub-kategori KPM vs data BNBA saat ini.
     */
    public static function buildBnbaSyncComparison(KelompokPenerimaManfaat $kpm, ?array $sheetStats = null): array
    {
        if ($sheetStats === null) {
            $sheetStats = [];
            $aggRows = BnbaPenerimaManfaat::where('kelompok_penerima_manfaat_id', $kpm->id)
                ->selectRaw("TRIM(COALESCE(sub_kategori, '')) as sub_kategori, UPPER(TRIM(COALESCE(jenis_kelamin, ''))) as jk, COUNT(*) as cnt")
                ->groupByRaw("TRIM(COALESCE(sub_kategori, '')), UPPER(TRIM(COALESCE(jenis_kelamin, '')))")
                ->get();
            foreach ($aggRows as $ar) {
                $sheet = trim((string) $ar->sub_kategori);
                if ($sheet === '') {
                    continue;
                }
                $jk = strtoupper(trim((string) $ar->jk));
                if (!isset($sheetStats[$sheet])) {
                    $sheetStats[$sheet] = ['l' => 0, 'p' => 0, 'unknown' => 0, 'total' => 0];
                }
                $cnt = (int) $ar->cnt;
                if ($jk === 'L') {
                    $sheetStats[$sheet]['l'] += $cnt;
                } elseif ($jk === 'P') {
                    $sheetStats[$sheet]['p'] += $cnt;
                } else {
                    $sheetStats[$sheet]['unknown'] += $cnt;
                }
                $sheetStats[$sheet]['total'] += $cnt;
            }
        }

        $rincianList = $kpm->relationLoaded('rincian')
            ? $kpm->rincian
            : $kpm->rincian()->orderBy('id')->get();

        $schemaSheets = array_keys(BnbaPenerimaManfaat::getSchemaForKelompok($kpm)['sheets']);
        $sheetStats = array_intersect_key($sheetStats, array_flip($schemaSheets));

        $rincianMap = [];
        foreach ($rincianList as $r) {
            $key = trim((string) $r->sub_kategori);
            if ($key !== '') {
                $rincianMap[$key] = $r;
            }
        }

        $allSubs = array_values(array_unique(array_merge(array_keys($rincianMap), array_keys($sheetStats))));
        if ($kpm->kategori === 'Posyandu' && (int) $kpm->jumlah_kader > 0 && !in_array('Kader', $allSubs, true)) {
            $allSubs[] = 'Kader';
        }
        $allSubs = BnbaPenerimaManfaat::sortSubKategoris($allSubs);

        $rows = [];
        $bnbaTotalRows = 0;
        $bnbaTotalL = 0;
        $bnbaTotalP = 0;
        $kpmTotalRows = 0;
        $diffSubCount = 0;
        $unknownGenderCount = 0;
        $zeroSheetCount = 0;

        foreach ($allSubs as $sub) {
            $r = $rincianMap[$sub] ?? null;
            $st = $sheetStats[$sub] ?? ['l' => 0, 'p' => 0, 'unknown' => 0, 'total' => 0];
            $isKader = $kpm->kategori === 'Posyandu' && strcasecmp($sub, 'Kader') === 0 && !$r;

            $kpmL = $isKader ? 0 : ($r ? (int) $r->jumlah_laki_laki : 0);
            $kpmP = $isKader ? 0 : ($r ? (int) $r->jumlah_perempuan : 0);
            $kpmTot = $isKader ? (int) $kpm->jumlah_kader : ($r ? (int) $r->total : 0);

            $bnbaL = (int) ($st['l'] ?? 0);
            $bnbaP = (int) ($st['p'] ?? 0);
            $bnbaUnknown = (int) ($st['unknown'] ?? 0);
            $bnbaTot = (int) ($st['total'] ?? 0);

            $hasDiff = $isKader
                ? ($kpmTot !== $bnbaTot)
                : (($kpmL !== $bnbaL) || ($kpmP !== $bnbaP) || ($kpmTot !== $bnbaTot) || (!$r && $bnbaTot > 0));

            if ($hasDiff) {
                $diffSubCount++;
            }
            if ($kpmTot > 0 && $bnbaTot === 0) {
                $zeroSheetCount++;
            }

            if (!$isKader) {
                $bnbaTotalRows += $bnbaTot;
                $bnbaTotalL += $bnbaL;
                $bnbaTotalP += $bnbaP;
                $kpmTotalRows += $kpmTot;
                $unknownGenderCount += $bnbaUnknown;
            }

            $rows[] = [
                'sub_kategori' => $sub,
                'is_kader' => $isKader,
                'in_kpm' => (bool) $r || $isKader,
                'jenis_porsi' => $r?->jenis_porsi ?: self::determineJenisPorsi($sub, (string) $kpm->kategori),
                'waktu_batas_makan' => $r?->waktu_batas_makan ?: '11:00',
                'kpm_l' => $kpmL,
                'kpm_p' => $kpmP,
                'kpm_total' => $kpmTot,
                'bnba_l' => $bnbaL,
                'bnba_p' => $bnbaP,
                'bnba_unknown' => $bnbaUnknown,
                'bnba_total' => $bnbaTot,
                'diff_l' => $bnbaL - $kpmL,
                'diff_p' => $bnbaP - $kpmP,
                'diff_total' => $bnbaTot - $kpmTot,
                'has_diff' => $hasDiff,
            ];
        }

        return [
            'bnba_total' => $bnbaTotalRows,
            'bnba_l' => $bnbaTotalL,
            'bnba_p' => $bnbaTotalP,
            'kpm_total' => $kpmTotalRows,
            'has_diff' => $bnbaTotalRows > 0 && $diffSubCount > 0,
            'diff_sub_count' => $diffSubCount,
            'unknown_gender_count' => $unknownGenderCount,
            'zero_sheet_count' => $zeroSheetCount,
            'rows' => $rows,
        ];
    }

    /**
     * Sinkronkan jumlah rincian sub-kategori KPM dari data BNBA saat ini.
     */
    public function syncFromBnba(Request $request, KelompokPenerimaManfaat $penerima_manfaat): RedirectResponse
    {
        $user = $request->user();
        $unitSppg = $user?->getCachedUnitSppg();

        if (!$unitSppg || $penerima_manfaat->unit_sppg_id !== $unitSppg->id) {
            return redirect()->route('penerima-manfaat.index')->with('error', 'Akses tidak diizinkan.');
        }

        $penerima_manfaat->load('rincian');
        $comparison = self::buildBnbaSyncComparison($penerima_manfaat);

        if (($comparison['bnba_total'] ?? 0) === 0) {
            return back()->with('error', "Data BNBA untuk {$penerima_manfaat->nama_kelompok} masih kosong, sehingga belum dapat disinkronkan.");
        }
        if (($comparison['unknown_gender_count'] ?? 0) > 0) {
            return back()->with('error', "Terdapat {$comparison['unknown_gender_count']} baris BNBA yang belum memiliki Jenis Kelamin (L/P). Lengkapi kolom Jenis Kelamin di BNBA terlebih dahulu.");
        }

        $effectiveDate = MasterHistoryService::normalizeDate($request->input('berlaku_mulai'));
        $historyMode = in_array($request->input('history_mode'), ['versioned', 'corrective'], true)
            ? $request->input('history_mode')
            : 'versioned';
        $alasan = trim((string) $request->input('alasan_perubahan', ''))
            ?: 'Sinkronisasi jumlah rincian sub-kategori dari data BNBA';

        DB::transaction(function () use ($penerima_manfaat, $comparison, $effectiveDate, $historyMode, $alasan, $user, $unitSppg) {
            $newRincianItems = [];
            $newJumlahKader = (int) $penerima_manfaat->jumlah_kader;

            foreach ($comparison['rows'] as $row) {
                if (!empty($row['is_kader'])) {
                    $newJumlahKader = (int) $row['bnba_total'];
                    continue;
                }
                if (empty($row['in_kpm']) && (int) $row['bnba_total'] === 0) {
                    continue;
                }
                $newRincianItems[] = [
                    'sub_kategori' => $row['sub_kategori'],
                    'waktu_batas_makan' => $row['waktu_batas_makan'] ?: '11:00',
                    'jumlah_laki_laki' => (int) $row['bnba_l'],
                    'jumlah_perempuan' => (int) $row['bnba_p'],
                    'total' => (int) $row['bnba_total'],
                ];
            }

            $totalLakiLaki = 0;
            $totalPerempuan = 0;
            $totalPorsiKecil = 0;
            $totalPorsiBesar = 0;

            foreach ($newRincianItems as $item) {
                $l = (int) $item['jumlah_laki_laki'];
                $p = (int) $item['jumlah_perempuan'];
                $tot = (int) $item['total'];
                $totalLakiLaki += $l;
                $totalPerempuan += $p;

                $jenisPorsi = self::determineJenisPorsi($item['sub_kategori'], (string) $penerima_manfaat->kategori);
                if ($jenisPorsi === 'Porsi Kecil') {
                    $totalPorsiKecil += $tot;
                } else {
                    $totalPorsiBesar += $tot;
                }
            }

            $penerima_manfaat->update([
                'jumlah_kader' => $penerima_manfaat->kategori === 'Posyandu' ? $newJumlahKader : 0,
                'total_laki_laki' => $totalLakiLaki,
                'total_perempuan' => $totalPerempuan,
                'total_porsi_kecil' => $totalPorsiKecil,
                'total_porsi_besar' => $totalPorsiBesar,
                'total_penerima' => $totalLakiLaki + $totalPerempuan,
            ]);

            $penerima_manfaat->rincian()->delete();
            $sortedRincian = self::sortRincianArray($newRincianItems, (string) $penerima_manfaat->kategori);
            foreach ($sortedRincian as $item) {
                $l = (int) $item['jumlah_laki_laki'];
                $p = (int) $item['jumlah_perempuan'];
                $tot = (int) $item['total'];
                $jenisPorsi = self::determineJenisPorsi($item['sub_kategori'], (string) $penerima_manfaat->kategori);

                RincianPenerimaManfaat::create([
                    'kelompok_penerima_manfaat_id' => $penerima_manfaat->id,
                    'sub_kategori' => $item['sub_kategori'],
                    'jenis_porsi' => $jenisPorsi,
                    'waktu_batas_makan' => $item['waktu_batas_makan'] ?: '11:00',
                    'jumlah_laki_laki' => $l,
                    'jumlah_perempuan' => $p,
                    'total' => $tot,
                ]);
            }

            MasterHistoryService::recordKpmVersion(
                $penerima_manfaat->fresh(['rincian']),
                $effectiveDate,
                $historyMode,
                $alasan,
                $user->id
            );
            KelompokPenerimaManfaat::clearUnitCache($unitSppg->id);
        });

        return back()->with('success', "Rincian KPM {$penerima_manfaat->nama_kelompok} berhasil disinkronkan dengan data BNBA ({$comparison['bnba_total']} PM).");
    }

    /**
     * Process, validate, and compute allergy totals per allergen item.
     */
    protected static function processAlergiData(?array $alergiList, $directPK = 0, $directPB = 0): array
    {
        $cleanedList = [];
        $totalPK = 0;
        $totalPB = 0;

        if (!empty($alergiList) && is_array($alergiList)) {
            foreach ($alergiList as $item) {
                if (is_array($item) && !empty($item['jenis_alergi'])) {
                    $pk = max(0, (int) ($item['porsi_kecil'] ?? 0));
                    $pb = max(0, (int) ($item['porsi_besar'] ?? 0));
                    $totalPK += $pk;
                    $totalPB += $pb;
                    $cleanedList[] = [
                        'jenis_alergi' => trim($item['jenis_alergi']),
                        'porsi_kecil' => $pk,
                        'porsi_besar' => $pb,
                    ];
                } elseif (is_string($item) && trim($item) !== '') {
                    $cleanedList[] = [
                        'jenis_alergi' => trim($item),
                        'porsi_kecil' => 0,
                        'porsi_besar' => 0,
                    ];
                }
            }
        }

        $finalPK = $totalPK > 0 ? $totalPK : max(0, (int) $directPK);
        $finalPB = $totalPB > 0 ? $totalPB : max(0, (int) $directPB);

        return [
            'keterangan_alergi' => array_values($cleanedList),
            'alergi_porsi_kecil' => $finalPK,
            'alergi_porsi_besar' => $finalPB,
        ];
    }

    /**
     * Sub-menu 2: Rekap Distribusi Penerima Manfaat (Gaya Presensi / Matriks Harian)
     */
    public function rekapDistribusi(Request $request): Response
    {
        $user = $request->user();
        $unitSppg = $user->getCachedUnitSppg();

        // Format dropdown periode lengkap dengan rentang tanggalnya (identik Rekap Kehadiran)
        $periodes = Periode::getUntukDropdown()->map(function ($p) {
            $mulai = \App\Support\WitaDateFormatter::date($p->tanggal_mulai, 'd M Y', '-');
            $selesai = \App\Support\WitaDateFormatter::date($p->tanggal_selesai, 'd M Y', '-');
            return [
                'id' => $p->id,
                'nomor_periode' => $p->nomor_periode,
                'tanggal_mulai' => $p->tanggal_mulai ? $p->tanggal_mulai->format('Y-m-d') : null,
                'tanggal_selesai' => $p->tanggal_selesai ? $p->tanggal_selesai->format('Y-m-d') : null,
                'status' => $p->status,
                'label' => "Periode {$p->nomor_periode} ({$mulai} – {$selesai})",
            ];
        });

        $tglMulai = $request->input('tanggal_mulai');
        $tglSelesai = $request->input('tanggal_selesai');
        $periodeId = $request->input('periode_id', 'all');
        $mode = $request->input('mode');
        $kategoriFilter = $request->input('kategori', 'all');
        $statusFilter = $request->input('status', 'all');
        $search = trim($request->input('search', ''));
        $komponenSekolah = $request->input('komponen_sekolah', 'siswa');
        if (!in_array($komponenSekolah, ['siswa', 'semua', 'guru', 'tendik', 'guru_tendik'], true)) {
            $komponenSekolah = 'siswa';
        }

        // Helper perhitungan alokasi porsi KPM berdasarkan komponen sekolah terpilih
        $countPorsiByKomponen = function ($rincianItems, string $komponen, bool $isPosyandu, int $fallbackPk = 0, int $fallbackPb = 0, int $fallbackTotal = 0, int $fallbackL = 0, int $fallbackP = 0, string $kategoriKpm = '') {
            if ($isPosyandu) {
                return [
                    'pk' => $fallbackPk,
                    'pb' => $fallbackPb,
                    'total' => $fallbackTotal > 0 ? $fallbackTotal : ($fallbackPk + $fallbackPb),
                    'l' => $fallbackL,
                    'p' => $fallbackP,
                ];
            }

            if (empty($rincianItems) || (is_countable($rincianItems) && count($rincianItems) === 0)) {
                return [
                    'pk' => $fallbackPk,
                    'pb' => $fallbackPb,
                    'total' => $fallbackTotal > 0 ? $fallbackTotal : ($fallbackPk + $fallbackPb),
                    'l' => $fallbackL,
                    'p' => $fallbackP,
                ];
            }

            $sumPk = 0;
            $sumPb = 0;
            $sumL = 0;
            $sumP = 0;

            foreach ($rincianItems as $r) {
                $sub = is_array($r) ? ($r['sub_kategori'] ?? '') : ($r->sub_kategori ?? '');
                $l = is_array($r) ? (int)($r['jumlah_laki_laki'] ?? 0) : (int)($r->jumlah_laki_laki ?? 0);
                $p = is_array($r) ? (int)($r['jumlah_perempuan'] ?? 0) : (int)($r->jumlah_perempuan ?? 0);
                $total = is_array($r) ? (int)($r['total'] ?? ($l + $p)) : (int)($r->total ?? ($l + $p));
                $jenisPorsi = is_array($r) ? ($r['jenis_porsi'] ?? null) : ($r->jenis_porsi ?? null);
                if (!$jenisPorsi) {
                    $jenisPorsi = self::determineJenisPorsi($sub, $kategoriKpm);
                }

                $subLower = strtolower($sub);
                $isGuru = str_contains($subLower, 'guru');
                $isTendik = str_contains($subLower, 'tenaga kependidikan')
                    || str_contains($subLower, 'tendik')
                    || str_contains($subLower, 'satpam')
                    || (str_starts_with($sub, 'Pendukung') && !$isGuru);
                $isSiswa = !$isGuru && !$isTendik;

                $included = false;
                if ($komponen === 'semua') {
                    $included = true;
                } elseif ($komponen === 'siswa' && $isSiswa) {
                    $included = true;
                } elseif ($komponen === 'guru' && $isGuru) {
                    $included = true;
                } elseif ($komponen === 'tendik' && $isTendik) {
                    $included = true;
                } elseif ($komponen === 'guru_tendik' && ($isGuru || $isTendik)) {
                    $included = true;
                }

                if ($included) {
                    if ($jenisPorsi === 'Porsi Kecil') {
                        $sumPk += $total;
                    } else {
                        $sumPb += $total;
                    }
                    $sumL += $l;
                    $sumP += $p;
                }
            }

            return [
                'pk' => $sumPk,
                'pb' => $sumPb,
                'total' => $sumPk + $sumPb,
                'l' => $sumL,
                'p' => $sumP,
            ];
        };

        // Normalisasi mode jika ada format lama
        if ($mode === 'periodik') $mode = 'periode';
        if ($mode === 'bulanan' || $mode === 'custom') $mode = 'rentang';

        // 1. Jika mode eksplisit adalah 'hari_ini'
        if ($mode === 'hari_ini') {
            $startDate = Carbon::today();
            $endDate = Carbon::today();
            $periodeId = 'all';
        }
        // 2. Jika mode eksplisit adalah 'periode' dan periode_id valid
        elseif ($mode === 'periode' && $periodeId && $periodeId !== 'all') {
            $p = Periode::where('unit_sppg_id', $unitSppg?->id ?: -1)->find($periodeId);
            if ($p && $p->tanggal_mulai && $p->tanggal_selesai) {
                $startDate = $p->tanggal_mulai->copy()->startOfDay();
                $endDate = $p->tanggal_selesai->copy()->startOfDay();
            } else {
                $periodeId = 'all';
                $startDate = Carbon::today();
                $endDate = Carbon::today();
            }
        }
        // 3. Jika dikirim parameter tanggal_mulai dan tanggal_selesai (misal mode Rentang)
        elseif ($tglMulai && $tglSelesai) {
            $startDate = Carbon::parse($tglMulai)->startOfDay();
            $endDate = Carbon::parse($tglSelesai)->startOfDay();
            if (!$mode) {
                $mode = $startDate->eq($endDate) ? 'hari_ini' : 'rentang';
            }
        }
        // 4. Default saat pertama kali buka: Sesuai permintaan user, default dengan PERIODE bukan hari ini
        else {
            $defaultPeriode = Periode::where('unit_sppg_id', $unitSppg?->id ?: -1)
                ->orderBy('nomor_periode', 'desc')
                ->orderBy('tanggal_mulai', 'desc')
                ->first();

            if ($defaultPeriode && $defaultPeriode->tanggal_mulai && $defaultPeriode->tanggal_selesai) {
                $startDate = $defaultPeriode->tanggal_mulai->copy()->startOfDay();
                $endDate = $defaultPeriode->tanggal_selesai->copy()->startOfDay();
                $mode = 'periode';
                $periodeId = (string) $defaultPeriode->id;
            } else {
                $startDate = Carbon::today();
                $endDate = Carbon::today();
                $mode = 'hari_ini';
                $periodeId = 'all';
            }
        }

        // Pastikan endDate >= startDate
        if ($endDate->lt($startDate)) {
            $endDate = $startDate->copy();
        }

        // Sinkronisasi otomatis jika rentang tanggal cocok dengan salah satu periode
        if ((!$periodeId || $periodeId === 'all') && $startDate->ne($endDate)) {
            $matchedPeriode = Periode::where('unit_sppg_id', $unitSppg?->id ?: -1)
                ->whereDate('tanggal_mulai', $startDate->format('Y-m-d'))
                ->whereDate('tanggal_selesai', $endDate->format('Y-m-d'))
                ->first();
            if ($matchedPeriode) {
                $periodeId = (string) $matchedPeriode->id;
            }
        }

        $activePeriode = $periodes->firstWhere('id', (int) $periodeId) ?: ($periodes->firstWhere('status', 'aktif') ?: $periodes->first());

        $unitIdTarget = $unitSppg?->id ?: -1;

        // Ambil catatan distribusi dan WO dalam rentang lebih dulu untuk menjaga data PM yang pernah terlayani pada rentang ini
        $distribusiRecordsPre = DistribusiPenerimaManfaat::where('unit_sppg_id', $unitIdTarget)
            ->whereBetween('tanggal', [$startDate->format('Y-m-d'), $endDate->format('Y-m-d')])
            ->get();
        $extraKpmIds = $distribusiRecordsPre->pluck('kelompok_id')->unique()->map(fn ($id) => (int) $id)->all();

        $allKelompok = MasterHistoryService::kpmInRange(
            $unitIdTarget,
            $startDate->format('Y-m-d'),
            $endDate->format('Y-m-d'),
            $extraKpmIds
        )->filter(fn ($k) => (bool) $k->is_aktif || in_array((int) $k->id, $extraKpmIds, true));

        if (!empty($search)) {
            $sLower = mb_strtolower($search);
            $allKelompok = $allKelompok->filter(function ($k) use ($sLower) {
                return str_contains(mb_strtolower((string) $k->nama_kelompok), $sLower)
                    || str_contains(mb_strtolower((string) $k->kode_identitas), $sLower)
                    || str_contains(mb_strtolower((string) $k->nama_pic), $sLower)
                    || str_contains(mb_strtolower((string) $k->desa_kelurahan), $sLower);
            });
        }

        if (!empty($kategoriFilter) && $kategoriFilter !== 'all') {
            if ($kategoriFilter === 'Sekolah') {
                $allKelompok = $allKelompok->filter(fn ($k) => $k->kategori !== 'Posyandu');
            } elseif ($kategoriFilter === 'Posyandu') {
                $allKelompok = $allKelompok->filter(fn ($k) => $k->kategori === 'Posyandu');
            } else {
                $allKelompok = $allKelompok->filter(fn ($k) => $k->kategori === $kategoriFilter);
            }
        }
        $allKelompok = $allKelompok->values();

        // Hitung selisih hari
        $totalHari = (int) $startDate->diffInDays($endDate) + 1;

        // Ambil data Work Order yang dibuat dalam rentang tanggal beserta rincian kelompoknya
        $workOrders = WorkOrder::where('unit_sppg_id', $unitSppg?->id ?: -1)
            ->whereBetween('tanggal_distribusi', [$startDate->format('Y-m-d'), $endDate->format('Y-m-d')])
            ->with(['kelompoks'])
            ->get();

        $woByDateMap = [];
        foreach ($workOrders as $wo) {
            $tglKey = $wo->tanggal_distribusi instanceof Carbon
                ? $wo->tanggal_distribusi->format('Y-m-d')
                : substr((string)$wo->tanggal_distribusi, 0, 10);

            $subMenus = $wo->sub_menus ?: array_values(array_filter([
                $wo->sub_menu_1,
                $wo->sub_menu_2,
                $wo->sub_menu_3,
                $wo->sub_menu_4,
                $wo->sub_menu_5,
            ]));

            $woKelompoks = $wo->kelompoks->map(function ($wk) use ($komponenSekolah, $countPorsiByKomponen) {
                $isPosyanduWk = $wk->kategori === 'Posyandu';
                $porsiWk = $countPorsiByKomponen(
                    $wk->rincian ?: [],
                    $komponenSekolah,
                    $isPosyanduWk,
                    (int) $wk->porsi_kecil,
                    (int) $wk->porsi_besar,
                    (int) $wk->total_penerima,
                    0,
                    0,
                    $wk->kategori ?? ''
                );

                return [
                    'id' => $wk->id,
                    'kelompok_id' => $wk->kelompok_id,
                    'menu_key' => $wk->menu_key ?: 'menu_1',
                    'nama_kelompok' => $wk->nama_kelompok,
                    'kategori' => $wk->kategori,
                    'is_menerima' => (bool) $wk->is_menerima,
                    'porsi_kecil' => $porsiWk['pk'],
                    'porsi_besar' => $porsiWk['pb'],
                    'total_penerima' => $porsiWk['total'],
                    'status_alergi' => (bool) $wk->status_alergi,
                    'detail_alergi' => $wk->detail_alergi ?: [],
                    'rincian' => $wk->rincian ?: [],
                ];
            });

            $woByDateMap[$tglKey] = [
                'id' => $wo->id,
                'uuid' => $wo->uuid,
                'nomor_wo' => $wo->nomor_wo,
                'nama_menu' => $wo->nama_menu,
                'menus' => $wo->getNormalizedMenus(),
                'status' => $wo->status,
                'siklus_ke' => (int) $wo->siklus_ke,
                'total_pm' => (int) $wo->total_pm,
                'total_pk' => (int) $wo->total_pk,
                'total_pb' => (int) $wo->total_pb,
                'total_alergi' => (int) $wo->total_alergi,
                'total_kelompok' => (int) $wo->total_kelompok,
                'sub_menus' => $subMenus,
                'kelompoks' => $woKelompoks,
                'total_kelompok_menerima' => $woKelompoks->where('is_menerima', true)->count(),
                'total_kelompok_libur' => $woKelompoks->where('is_menerima', false)->count(),
            ];
        }

        // Ambil data catatan distribusi yang tersimpan di database
        $distribusiRecords = DistribusiPenerimaManfaat::where('unit_sppg_id', $unitSppg?->id ?: -1)
            ->whereBetween('tanggal', [$startDate->format('Y-m-d'), $endDate->format('Y-m-d')])
            ->get();

        $savedDistribusiMap = [];
        foreach ($distribusiRecords as $rec) {
            $tglStr = $rec->tanggal instanceof Carbon ? $rec->tanggal->format('Y-m-d') : substr((string)$rec->tanggal, 0, 10);
            $savedDistribusiMap[$rec->kelompok_id][$tglStr] = $rec->status;
        }

        // Bangun matrixDetailMap dan matrixDistribusiMap
        $matrixDistribusiMap = [];
        $matrixDetailMap = [];

        foreach ($allKelompok as $kpm) {
            $kId = $kpm->id;
            $matrixDetailMap[$kId] = [];
            $matrixDistribusiMap[$kId] = [];
            $isPosyandu = $kpm->kategori === 'Posyandu';
            $basePorsi = $countPorsiByKomponen(
                $kpm->rincian,
                $komponenSekolah,
                $isPosyandu,
                (int)$kpm->total_porsi_kecil,
                (int)$kpm->total_porsi_besar,
                (int)$kpm->total_penerima,
                (int)$kpm->total_laki_laki,
                (int)$kpm->total_perempuan,
                $kpm->kategori ?? ''
            );
            $basePk = $basePorsi['pk'];
            $basePb = $basePorsi['pb'];
            $baseTotal = $basePorsi['total'];

            $curDate = $startDate->copy();
            while ($curDate->lte($endDate)) {
                $dateStr = $curDate->format('Y-m-d');
                $isWeekend = $curDate->isWeekend(); // Sabtu & Minggu

                $woInfo = $woByDateMap[$dateStr] ?? null;
                $wok = null;

                if ($woInfo && !empty($woInfo['kelompoks'])) {
                    $wok = collect($woInfo['kelompoks'])->first(function ($item) use ($kId, $kpm) {
                        return (int)$item['kelompok_id'] === (int)$kId || $item['nama_kelompok'] === $kpm->nama_kelompok;
                    });
                }

                // Tentukan status distribusi untuk tanggal ini:
                $savedStatus = $savedDistribusiMap[$kId][$dateStr] ?? null;

                if ($woInfo && $wok) {
                    if (!$wok['is_menerima']) {
                        $finalStatus = 'L'; // Libur / tidak menerima di WO
                    } else {
                        $woStatus = strtolower((string)$woInfo['status']);
                        if (in_array($woStatus, ['selesai', 'siap produksi', 'terkirim'])) {
                            $finalStatus = 'T'; // Terkirim / Siap Produksi
                        } elseif ($savedStatus !== null && $savedStatus !== '') {
                            $finalStatus = $savedStatus;
                        } else {
                            $finalStatus = 'P'; // Proses/Terjadwal
                        }
                    }
                } elseif ($savedStatus !== null && $savedStatus !== '') {
                    $finalStatus = $savedStatus;
                } elseif ($isWeekend) {
                    $finalStatus = 'L'; // Sabtu & Minggu otomatis default libur (namun tetap bisa diubah)
                } else {
                    $finalStatus = '';
                }

                $curPk = $basePk;
                $curPb = $basePb;
                $curTotal = $baseTotal;
                if ($wok) {
                    $curPk = (int)$wok['porsi_kecil'];
                    $curPb = (int)$wok['porsi_besar'];
                    $curTotal = (int)$wok['total_penerima'];
                }

                $matrixDistribusiMap[$kId][$dateStr] = $finalStatus;

                $cellNamaMenu = $woInfo ? $woInfo['nama_menu'] : null;
                $cellSubMenus = $woInfo ? $woInfo['sub_menus'] : [];
                $cellMenuKey = $wok ? ($wok['menu_key'] ?? 'menu_1') : 'menu_1';
                if ($woInfo && !empty($woInfo['menus']) && count($woInfo['menus']) > 1) {
                    $matchedMenu = collect($woInfo['menus'])->firstWhere('menu_key', $cellMenuKey) ?: $woInfo['menus'][0];
                    if ($matchedMenu) {
                        $cellNamaMenu = $matchedMenu['nama_menu'] ?: $cellNamaMenu;
                        $cellSubMenus = !empty($matchedMenu['sub_menus']) ? $matchedMenu['sub_menus'] : $cellSubMenus;
                    }
                }

                $matrixDetailMap[$kId][$dateStr] = [
                    'dateStr' => $dateStr,
                    'status' => $finalStatus,
                    'has_wo' => $woInfo !== null,
                    'wo_id' => $woInfo ? $woInfo['id'] : null,
                    'wo_uuid' => $woInfo ? $woInfo['uuid'] : null,
                    'nomor_wo' => $woInfo ? $woInfo['nomor_wo'] : null,
                    'menu_key' => $cellMenuKey,
                    'nama_menu' => $cellNamaMenu,
                    'menus' => $woInfo ? ($woInfo['menus'] ?? []) : [],
                    'wo_status' => $woInfo ? $woInfo['status'] : null,
                    'sub_menus' => $cellSubMenus,
                    'is_menerima' => $wok ? $wok['is_menerima'] : ($woInfo ? false : null),
                    'porsi_kecil' => $curPk,
                    'porsi_besar' => $curPb,
                    'total_penerima' => $curTotal,
                    'status_alergi' => $wok ? $wok['status_alergi'] : false,
                    'detail_alergi' => $wok ? $wok['detail_alergi'] : [],
                    'rincian' => $wok ? $wok['rincian'] : ($kpm->rincian ?? []),
                ];

                $curDate->addDay();
            }
        }

        $distribusiList = $allKelompok->map(function ($kpm) use ($matrixDistribusiMap, $matrixDetailMap, $totalHari, $komponenSekolah, $countPorsiByKomponen) {
            $kId = $kpm->id;
            $isPosyandu = $kpm->kategori === 'Posyandu';
            $basePorsi = $countPorsiByKomponen(
                $kpm->rincian,
                $komponenSekolah,
                $isPosyandu,
                (int) $kpm->total_porsi_kecil,
                (int) $kpm->total_porsi_besar,
                (int) $kpm->total_penerima,
                (int) $kpm->total_laki_laki,
                (int) $kpm->total_perempuan,
                $kpm->kategori ?? ''
            );

            $basePk = $basePorsi['pk'];
            $basePb = $basePorsi['pb'];
            $baseTotal = $basePorsi['total'];
            $totalPorsiHarian = $basePk + $basePb;
            $baseL = $basePorsi['l'];
            $baseP = $basePorsi['p'];

            // Hitung akumulasi riil dari porsi WO pada tanggal-tanggal berstatus 'T'
            $kpmDates = $matrixDistribusiMap[$kId] ?? [];
            $kpmDetails = $matrixDetailMap[$kId] ?? [];

            $totalHariKirim = 0;
            $totalPkAkumulasi = 0;
            $totalPbAkumulasi = 0;
            $totalPorsiAkumulasi = 0;

            foreach ($kpmDates as $dStr => $st) {
                if ($st === 'T') {
                    $totalHariKirim++;
                    $det = $kpmDetails[$dStr] ?? null;
                    if ($det && $det['has_wo']) {
                        $totalPkAkumulasi += (int) $det['porsi_kecil'];
                        $totalPbAkumulasi += (int) $det['porsi_besar'];
                        $totalPorsiAkumulasi += (int) $det['total_penerima'];
                    } else {
                        $totalPkAkumulasi += $basePk;
                        $totalPbAkumulasi += $basePb;
                        $totalPorsiAkumulasi += $totalPorsiHarian;
                    }
                }
            }

            return [
                'id' => $kpm->id,
                'uid' => $kpm->uid,
                'nama_kelompok' => $kpm->nama_kelompok,
                'kategori' => $kpm->kategori,
                'jenis_kepemilikan' => $kpm->jenis_kepemilikan,
                'tipe_identitas' => $kpm->tipe_identitas,
                'kode_identitas' => $kpm->kode_identitas,
                'desa_kelurahan' => $kpm->desa_kelurahan,
                'kecamatan' => $kpm->kecamatan,
                'alamat_lengkap' => $kpm->alamat_lengkap,
                'nama_pic' => $kpm->nama_pic,
                'telepon_pic' => $kpm->telepon_pic,
                'nama_kepala' => $kpm->nama_kepala,
                'telepon_kepala' => $kpm->telepon_kepala,
                'total_laki_laki' => $baseL,
                'total_perempuan' => $baseP,
                'total_penerima' => $baseTotal,
                'jumlah_kader' => (int) $kpm->jumlah_kader,
                'porsi_kecil_harian' => $basePk,
                'porsi_besar_harian' => $basePb,
                'total_porsi_harian' => $totalPorsiHarian,
                'total_hari_kirim' => $totalHariKirim,
                'total_pk_akumulasi' => $totalPkAkumulasi,
                'total_pb_akumulasi' => $totalPbAkumulasi,
                'total_porsi_akumulasi' => $totalPorsiAkumulasi,
                'status_distribusi' => $totalHariKirim > 0 ? 'Terkirim Sebagian' : 'Belum Ada Pengiriman',
                'persentase_layanan' => $totalHari > 0 ? round(($totalHariKirim / $totalHari) * 100) : 0,
                'history_dates' => $kpmDates,
                'history_details' => $kpmDetails,
                'rincian' => $kpm->rincian ?? [],
            ];
        });

        $totalPorsiHarian = $distribusiList->sum('total_porsi_harian');
        $totalPorsiAkumulasi = $distribusiList->sum('total_porsi_akumulasi');
        $totalPenerimaJiwa = $distribusiList->sum('total_penerima');

        $summary = [
            'total_kelompok' => $distribusiList->count(),
            'total_sekolah' => $distribusiList->where('kategori', '!=', 'Posyandu')->count(),
            'total_posyandu' => $distribusiList->where('kategori', 'Posyandu')->count(),
            'total_penerima' => $totalPenerimaJiwa,
            'total_porsi_kecil_harian' => $distribusiList->sum('porsi_kecil_harian'),
            'total_porsi_besar_harian' => $distribusiList->sum('porsi_besar_harian'),
            'total_porsi_harian' => $totalPorsiHarian,
            'total_porsi_akumulasi' => $totalPorsiAkumulasi,
            'total_hari' => $totalHari,
            'persentase_layanan' => 100,
            'rata_rata_porsi_per_kelompok' => $distribusiList->count() > 0 ? round($totalPorsiHarian / $distribusiList->count()) : 0,
        ];

        return Inertia::render('Laporan/Penyaluran/RekapDistribusi', [
            'user' => $user,
            'unitSppg' => $unitSppg,
            'periodes' => $periodes,
            'activePeriode' => $activePeriode,
            'petugas' => Petugas::where('unit_sppg_id', $unitSppg?->id ?: -1)->get(),
            'distribusiList' => $distribusiList,
            'summary' => $summary,
            'stats' => $summary,
            'komponenSekolah' => $komponenSekolah,
            'initialMode' => $mode,
            'initialTanggalMulai' => $startDate->format('Y-m-d'),
            'initialTanggalSelesai' => $endDate->format('Y-m-d'),
            'initialPeriodeId' => $periodeId ?? 'all',
            'initialDistribusiMap' => $matrixDistribusiMap,
            'woByDateMap' => $woByDateMap,
            'matrixDetailMap' => $matrixDetailMap,
            'filters' => [
                'mode' => $mode,
                'tanggal_mulai' => $startDate->format('Y-m-d'),
                'tanggal_selesai' => $endDate->format('Y-m-d'),
                'periode_id' => $periodeId ?? 'all',
                'kategori' => $kategoriFilter,
                'status' => $statusFilter,
                'search' => $search,
                'komponen_sekolah' => $komponenSekolah,
            ],
        ]);
    }

    /**
     * Menyimpan data rekap distribusi penerima manfaat harian ke database.
     */
    public function simpanDistribusi(Request $request): RedirectResponse
    {
        $user = $request->user();
        $unitSppg = $user?->getCachedUnitSppg();

        if (!$unitSppg) {
            return back()->with('error', 'Unit SPPG tidak ditemukan.');
        }

        $matrix = [];
        if ($request->filled('json_data')) {
            $matrix = json_decode($request->input('json_data'), true) ?? [];
        }

        if (empty($matrix)) {
            return back()->with('error', 'Tidak ada data distribusi yang dikirim.');
        }

        $allowedStatuses = ['T', 'P', 'L'];
        $now = Carbon::now();
        $records = [];
        $deleteByKelompok = [];

        $kelompoks = KelompokPenerimaManfaat::withTrashed()->with('rincian')->where('unit_sppg_id', $unitSppg->id)->get()->keyBy('id');

        // Kumpulkan semua tanggal unik untuk mencari referensi Work Order yang relevan
        $allDates = [];
        foreach ($matrix as $dates) {
            if (is_array($dates)) {
                foreach (array_keys($dates) as $d) {
                    $allDates[$d] = true;
                }
            }
        }
        $datesList = array_keys($allDates);
        $wos = WorkOrder::where('unit_sppg_id', $unitSppg->id)
            ->whereIn('tanggal_distribusi', $datesList)
            ->with('kelompoks')
            ->get();
        $wosByDate = [];
        foreach ($wos as $wo) {
            $tKey = $wo->tanggal_distribusi instanceof Carbon ? $wo->tanggal_distribusi->format('Y-m-d') : substr((string)$wo->tanggal_distribusi, 0, 10);
            $wosByDate[$tKey] = $wo->kelompoks->keyBy('kelompok_id');
        }

        foreach ($matrix as $kelompokId => $dates) {
            if (!is_array($dates)) continue;
            $kpm = $kelompoks->get((int) $kelompokId);
            if (!$kpm) {
                continue;
            }
            $basePk = (int) $kpm->total_porsi_kecil;
            $basePb = (int) $kpm->total_porsi_besar;
            $baseTotal = $basePk + $basePb;

            foreach ($dates as $tgl => $status) {
                if (in_array($status, $allowedStatuses)) {
                    $woKel = $wosByDate[$tgl][(int) $kelompokId] ?? null;
                    $kpmSnap = MasterHistoryService::kpmSnapshotOnDate($unitSppg->id, (int) $kelompokId, $tgl);
                    $snapPk = $kpmSnap ? (int) ($kpmSnap['total_porsi_kecil'] ?? 0) : $basePk;
                    $snapPb = $kpmSnap ? (int) ($kpmSnap['total_porsi_besar'] ?? 0) : $basePb;
                    $snapTotal = $snapPk + $snapPb;

                    $pk = $woKel ? (int) $woKel->porsi_kecil : $snapPk;
                    $pb = $woKel ? (int) $woKel->porsi_besar : $snapPb;
                    $total = $woKel ? (int) $woKel->total_penerima : $snapTotal;

                    $fullSnap = $kpmSnap ?: [];
                    if ($woKel) {
                        $fullSnap['wo_snapshot'] = [
                            'porsi_kecil' => (int) $woKel->porsi_kecil,
                            'porsi_besar' => (int) $woKel->porsi_besar,
                            'total_penerima' => (int) $woKel->total_penerima,
                            'rincian' => $woKel->rincian,
                            'detail_alergi' => $woKel->detail_alergi,
                        ];
                    }

                    $records[] = [
                        'kelompok_id' => (int) $kelompokId,
                        'unit_sppg_id' => $unitSppg->id,
                        'nama_kelompok' => $woKel?->nama_kelompok ?: ($kpmSnap['nama_kelompok'] ?? ($kpm?->nama_kelompok ?? 'Kelompok')),
                        'kategori' => $woKel?->kategori ?: ($kpmSnap['kategori'] ?? ($kpm?->kategori ?? 'Sekolah')),
                        'tanggal' => $tgl,
                        'status' => $status,
                        'porsi_kecil' => $pk,
                        'porsi_besar' => $pb,
                        'total_porsi' => $total,
                        'jumlah_kader' => (int) ($kpmSnap['jumlah_kader'] ?? ($kpm?->jumlah_kader ?? 0)),
                        'keterangan' => null,
                        'snapshot_kelompok' => json_encode($fullSnap),
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                } elseif ($status === '' || $status === null || $status === '-') {
                    $deleteByKelompok[(int) $kelompokId][] = $tgl;
                }
            }
        }

        if (!empty($records)) {
            foreach (array_chunk($records, 500) as $chunk) {
                DistribusiPenerimaManfaat::upsert(
                    $chunk,
                    ['kelompok_id', 'tanggal'],
                    ['nama_kelompok', 'kategori', 'status', 'porsi_kecil', 'porsi_besar', 'total_porsi', 'jumlah_kader', 'snapshot_kelompok', 'updated_at']
                );
            }
        }

        if (!empty($deleteByKelompok)) {
            foreach ($deleteByKelompok as $kId => $tgls) {
                DistribusiPenerimaManfaat::where('unit_sppg_id', $unitSppg->id)
                    ->where('kelompok_id', $kId)
                    ->whereIn('tanggal', $tgls)
                    ->delete();
            }
        }

        return back()->with('success', 'Data rekap distribusi penerima manfaat berhasil disimpan.');
    }

    /**
     * Sub-menu 3: Pembayaran Insentif Penerima Manfaat (Tunai Langsung - Skema Resmi BGN)
     */
    public function pembayaranInsentif(Request $request): Response
    {
        $user = $request->user();
        $unitSppg = $user->getCachedUnitSppg();

        // Format dropdown periode lengkap dengan rentang tanggalnya (identik Pembayaran Gaji)
        $periodes = Periode::getUntukDropdown()->map(function ($p) {
            $mulai = \App\Support\WitaDateFormatter::date($p->tanggal_mulai, 'd M Y', '-');
            $selesai = \App\Support\WitaDateFormatter::date($p->tanggal_selesai, 'd M Y', '-');
            return [
                'id' => $p->id,
                'nomor_periode' => $p->nomor_periode,
                'tanggal_mulai' => $p->tanggal_mulai ? $p->tanggal_mulai->format('Y-m-d') : null,
                'tanggal_selesai' => $p->tanggal_selesai ? $p->tanggal_selesai->format('Y-m-d') : null,
                'label' => "Periode {$p->nomor_periode} ({$mulai} – {$selesai})",
            ];
        });
        $activePeriode = $periodes->firstWhere('status', 'aktif') ?: $periodes->first();

        $tglMulai = $request->input('tanggal_mulai');
        $tglSelesai = $request->input('tanggal_selesai');
        $periodeId = $request->input('periode_id');
        $mode = $request->input('mode') ?: $request->input('mode_skala');
        $search = trim($request->input('search', ''));
        $kategoriFilter = $request->input('kategori', 'all');
        $aturan = $request->input('aturan') ?: $request->input('aturan_insentif', 'aturan_2');
        if (!in_array($aturan, ['aturan_1', 'aturan_2'], true)) {
            $aturan = 'aturan_2';
        }

        $komponenSekolah = $request->input('komponen_sekolah') ?: $request->input('komponen', 'siswa');
        if (!in_array($komponenSekolah, ['semua', 'siswa', 'guru', 'tendik', 'guru_tendik'], true)) {
            $komponenSekolah = 'siswa';
        }

        // Normalisasi mode jika ada format lama
        if ($mode === 'periodik') $mode = 'periode';
        if ($mode === 'bulanan' || $mode === 'custom') $mode = 'rentang';

        // 1. Jika mode eksplisit adalah 'hari_ini'
        if ($mode === 'hari_ini') {
            $startDate = Carbon::today();
            $endDate = Carbon::today();
            $periodeId = 'all';
        }
        // 2. Jika mode eksplisit adalah 'periode' dan periodeId valid
        elseif ($mode === 'periode' && $periodeId && $periodeId !== 'all') {
            $p = Periode::where('unit_sppg_id', $unitSppg?->id ?: -1)->find($periodeId);
            if ($p && $p->tanggal_mulai && $p->tanggal_selesai) {
                $startDate = $p->tanggal_mulai->copy()->startOfDay();
                $endDate = $p->tanggal_selesai->copy()->startOfDay();
            } else {
                $periodeId = 'all';
                $startDate = Carbon::today();
                $endDate = Carbon::today();
            }
        }
        // 3. Jika dikirim parameter tanggal_mulai dan tanggal_selesai
        elseif ($tglMulai && $tglSelesai) {
            $startDate = Carbon::parse($tglMulai)->startOfDay();
            $endDate = Carbon::parse($tglSelesai)->startOfDay();
            if (!$mode) {
                $mode = $startDate->eq($endDate) ? 'hari_ini' : 'rentang';
            }
        }
        // 4. Default: Sesuai permintaan user, pembayaran insentif defaultnya HARI INI
        else {
            $startDate = Carbon::today();
            $endDate = Carbon::today();
            $mode = 'hari_ini';
            $periodeId = 'all';
        }

        // Pastikan endDate >= startDate (Mendukung 1 hari penuh jika startDate == endDate)
        if ($endDate->lt($startDate)) {
            $endDate = $startDate->copy();
        }

        // Sinkronisasi otomatis jika rentang tanggal cocok dengan salah satu periode
        if (!$periodeId || $periodeId === 'all') {
            $matchedPeriode = Periode::where('unit_sppg_id', $unitSppg?->id ?: -1)
                ->whereDate('tanggal_mulai', $startDate->format('Y-m-d'))
                ->whereDate('tanggal_selesai', $endDate->format('Y-m-d'))
                ->first();
            if ($matchedPeriode) {
                $periodeId = (string) $matchedPeriode->id;
            }
        }

        // Hitung jumlah hari operasional (Jika 1 hari, hasilnya 1)
        $hariOperasional = (int) $startDate->diffInDays($endDate) + 1;

        // Ambil data Work Order dalam rentang tanggal beserta rincian kelompoknya
        $workOrders = WorkOrder::where('unit_sppg_id', $unitSppg?->id ?: -1)
            ->whereBetween('tanggal_distribusi', [$startDate->format('Y-m-d'), $endDate->format('Y-m-d')])
            ->with(['kelompoks'])
            ->get();

        $woByDateMap = [];
        foreach ($workOrders as $wo) {
            $tglKey = $wo->tanggal_distribusi instanceof Carbon
                ? $wo->tanggal_distribusi->format('Y-m-d')
                : substr((string)$wo->tanggal_distribusi, 0, 10);

            $woKelompoks = $wo->kelompoks->map(function ($wk) {
                return [
                    'id' => $wk->id,
                    'kelompok_id' => $wk->kelompok_id,
                    'nama_kelompok' => $wk->nama_kelompok,
                    'kategori' => $wk->kategori,
                    'is_menerima' => (bool) $wk->is_menerima,
                    'porsi_kecil' => (int) $wk->porsi_kecil,
                    'porsi_besar' => (int) $wk->porsi_besar,
                    'total_penerima' => (int) $wk->total_penerima,
                    'rincian' => $wk->rincian,
                ];
            });

            $woByDateMap[$tglKey] = [
                'id' => $wo->id,
                'nomor_wo' => $wo->nomor_wo,
                'status' => $wo->status,
                'kelompoks' => $woKelompoks,
            ];
        }

        // Ambil data catatan distribusi yang tersimpan di database untuk rentang ini
        $distribusiRecords = DistribusiPenerimaManfaat::where('unit_sppg_id', $unitSppg?->id ?: -1)
            ->whereBetween('tanggal', [$startDate->format('Y-m-d'), $endDate->format('Y-m-d')])
            ->get();

        $savedDistribusiMap = [];
        foreach ($distribusiRecords as $rec) {
            $tglStr = $rec->tanggal instanceof Carbon ? $rec->tanggal->format('Y-m-d') : substr((string)$rec->tanggal, 0, 10);
            $savedDistribusiMap[$rec->kelompok_id][$tglStr] = $rec->status;
        }

        $extraKpmIdsInsentif = $distribusiRecords->pluck('kelompok_id')->unique()->map(fn ($id) => (int) $id)->all();
        $unitIdInsentif = $unitSppg?->id ?: -1;
        $rangeKelompokAll = MasterHistoryService::kpmInRange(
            $unitIdInsentif,
            $startDate->format('Y-m-d'),
            $endDate->format('Y-m-d'),
            $extraKpmIdsInsentif
        )->filter(fn ($k) => (bool) $k->is_aktif || in_array((int) $k->id, $extraKpmIdsInsentif, true));

        $allKelompok = $rangeKelompokAll;
        if (!empty($search)) {
            $sLower = mb_strtolower($search);
            $allKelompok = $allKelompok->filter(function ($k) use ($sLower) {
                return str_contains(mb_strtolower((string) $k->nama_kelompok), $sLower)
                    || str_contains(mb_strtolower((string) $k->nama_pic), $sLower)
                    || str_contains(mb_strtolower((string) $k->desa_kelurahan), $sLower);
            });
        }

        if (!empty($kategoriFilter) && $kategoriFilter !== 'all') {
            if ($kategoriFilter === 'Sekolah') {
                $allKelompok = $allKelompok->filter(fn ($k) => $k->kategori !== 'Posyandu');
            } elseif ($kategoriFilter === 'Posyandu') {
                $allKelompok = $allKelompok->filter(fn ($k) => $k->kategori === 'Posyandu');
            } else {
                $allKelompok = $allKelompok->filter(fn ($k) => $k->kategori === $kategoriFilter);
            }
        }

        $allKelompok = $allKelompok->values();

        // Helper penghitung jumlah PM sekolah berdasarkan filter komponen (Semua, Siswa, Guru, Tendik, Guru & Tendik)
        $countPmByKomponen = function ($rincianItems, string $komponen): int {
            if (empty($rincianItems)) return 0;
            $sum = 0;
            foreach ($rincianItems as $r) {
                $sub = is_array($r) ? ($r['sub_kategori'] ?? '') : ($r->sub_kategori ?? '');
                $total = is_array($r) ? (int)($r['total'] ?? 0) : (int)($r->total ?? 0);
                $subLower = strtolower($sub);

                $isGuru = str_contains($subLower, 'guru');
                $isTendik = str_contains($subLower, 'tenaga kependidikan')
                    || str_contains($subLower, 'tendik')
                    || str_contains($subLower, 'satpam')
                    || (str_starts_with($sub, 'Pendukung') && !$isGuru);
                $isSiswa = !$isGuru && !$isTendik;

                if ($komponen === 'semua') {
                    $sum += $total;
                } elseif ($komponen === 'siswa' && $isSiswa) {
                    $sum += $total;
                } elseif ($komponen === 'guru' && $isGuru) {
                    $sum += $total;
                } elseif ($komponen === 'tendik' && $isTendik) {
                    $sum += $total;
                } elseif ($komponen === 'guru_tendik' && ($isGuru || $isTendik)) {
                    $sum += $total;
                }
            }
            return $sum;
        };

        // Helper mapper untuk kelompok individual (sekolah, dan posyandu versi lama)
        $mapKelompokItem = function ($kpm) use ($startDate, $endDate, $hariOperasional, $woByDateMap, $savedDistribusiMap, $mode, $komponenSekolah, $countPmByKomponen) {
            $kId = $kpm->id;
            $isPosyandu = $kpm->kategori === 'Posyandu';
            
            // Tentukan master PM sesuai pilihan komponen untuk sekolah
            if ($isPosyandu) {
                $masterPm = (int) $kpm->total_penerima;
            } else {
                if ($kpm->rincian && $kpm->rincian->isNotEmpty()) {
                    $masterPm = $countPmByKomponen($kpm->rincian, $komponenSekolah);
                } else {
                    $masterPm = ($komponenSekolah === 'semua' || $komponenSekolah === 'siswa') ? (int) $kpm->total_penerima : 0;
                }
            }

            $hariDistribusi = 0;
            $totalInsentif = 0;
            $totalPmAkumulasi = 0;
            $rincianHarian = [];
            $lastWoKpm = null;

            $curDate = $startDate->copy();
            while ($curDate->lte($endDate)) {
                $dateStr = $curDate->format('Y-m-d');

                $woInfo = $woByDateMap[$dateStr] ?? null;
                $wok = null;
                if ($woInfo && !empty($woInfo['kelompoks'])) {
                    $wok = collect($woInfo['kelompoks'])->first(function ($item) use ($kId, $kpm) {
                        return (int)$item['kelompok_id'] === (int)$kId || $item['nama_kelompok'] === $kpm->nama_kelompok;
                    });
                }

                if ($wok) {
                    $lastWoKpm = $wok;
                }

                // Tentukan status distribusi tanggal ini
                $savedStatus = $savedDistribusiMap[$kId][$dateStr] ?? null;
                $isT = false;

                if ($woInfo && $wok) {
                    if (!$wok['is_menerima'] || $wok['total_penerima'] <= 0) {
                        $isT = false;
                    } else {
                        $woStatus = strtolower((string)$woInfo['status']);
                        if (in_array($woStatus, ['selesai', 'siap produksi', 'terkirim'])) {
                            $isT = true;
                        } elseif ($savedStatus !== null && $savedStatus !== '') {
                            $isT = ($savedStatus === 'T');
                        } elseif ($mode === 'hari_ini') {
                            $isT = true;
                        }
                    }
                } elseif ($savedStatus !== null && $savedStatus !== '') {
                    $isT = ($savedStatus === 'T');
                }

                if ($isT) {
                    $hariDistribusi++;
                    if ($isPosyandu) {
                        $pmHariIni = ($wok && isset($wok['total_penerima'])) ? (int)$wok['total_penerima'] : $masterPm;
                    } else {
                        if ($wok && !empty($wok['rincian'])) {
                            $pmHariIni = $countPmByKomponen($wok['rincian'], $komponenSekolah);
                        } else {
                            $pmHariIni = $masterPm;
                        }
                    }
                    $totalPmAkumulasi += $pmHariIni;

                    if ($isPosyandu) {
                        $tarifHariIni = $pmHariIni * 1000;
                    } else {
                        if ($pmHariIni <= 0) {
                            $tarifHariIni = 0;
                        } elseif ($pmHariIni < 100) {
                            $tarifHariIni = 20000;
                        } elseif ($pmHariIni <= 500) {
                            $tarifHariIni = 30000;
                        } elseif ($pmHariIni <= 750) {
                            $tarifHariIni = 50000;
                        } elseif ($pmHariIni <= 1000) {
                            $tarifHariIni = 60000;
                        } elseif ($pmHariIni <= 2000) {
                            $tarifHariIni = 100000;
                        } else {
                            $tarifHariIni = 200000;
                        }
                    }
                    $totalInsentif += $tarifHariIni;
                    $rincianHarian[] = [
                        'tanggal' => $dateStr,
                        'jumlah' => $pmHariIni,
                        'tarif' => $tarifHariIni,
                    ];
                }

                $curDate->addDay();
            }

            if ($hariDistribusi > 0) {
                $totalPm = (int) round($totalPmAkumulasi / $hariDistribusi);
                $tarifHarian = (int) round($totalInsentif / $hariDistribusi);
            } elseif ($lastWoKpm) {
                if ($isPosyandu) {
                    $totalPm = (int) ($lastWoKpm['total_penerima'] ?? $masterPm);
                    $tarifHarian = $totalPm * 1000;
                } else {
                    $totalPm = !empty($lastWoKpm['rincian'])
                        ? $countPmByKomponen($lastWoKpm['rincian'], $komponenSekolah)
                        : $masterPm;
                    if ($totalPm <= 0) $tarifHarian = 0;
                    elseif ($totalPm < 100) $tarifHarian = 20000;
                    elseif ($totalPm <= 500) $tarifHarian = 30000;
                    elseif ($totalPm <= 750) $tarifHarian = 50000;
                    elseif ($totalPm <= 1000) $tarifHarian = 60000;
                    elseif ($totalPm <= 2000) $tarifHarian = 100000;
                    else $tarifHarian = 200000;
                }
            } else {
                $totalPm = $masterPm;
                if ($isPosyandu) {
                    $tarifHarian = $totalPm * 1000;
                } else {
                    if ($totalPm <= 0) $tarifHarian = 0;
                    elseif ($totalPm < 100) $tarifHarian = 20000;
                    elseif ($totalPm <= 500) $tarifHarian = 30000;
                    elseif ($totalPm <= 750) $tarifHarian = 50000;
                    elseif ($totalPm <= 1000) $tarifHarian = 60000;
                    elseif ($totalPm <= 2000) $tarifHarian = 100000;
                    else $tarifHarian = 200000;
                }
            }

            if ($isPosyandu) {
                $skemaTier = "Aturan 1 (SK No. 401.1 Th 2025): Rp 1.000 / PM / hari";
                $tipePenerima = "Kader Posyandu (3B)";
                $deskripsiTarif = "{$totalPm} PM × Rp 1.000 / hari";
            } else {
                $komponenLabel = match ($komponenSekolah) {
                    'siswa' => 'Siswa',
                    'guru' => 'Guru',
                    'tendik' => 'Tendik',
                    'guru_tendik' => 'Guru & Tendik',
                    default => 'PM',
                };

                if ($totalPm <= 0) {
                    $skemaTier = "0 {$komponenLabel} (Rp 0/hari)";
                } elseif ($totalPm < 100) {
                    $skemaTier = "< 100 {$komponenLabel} (Tier 1)";
                } elseif ($totalPm <= 500) {
                    $skemaTier = "100 - 500 {$komponenLabel} (Tier 2)";
                } elseif ($totalPm <= 750) {
                    $skemaTier = "501 - 750 {$komponenLabel} (Tier 3)";
                } elseif ($totalPm <= 1000) {
                    $skemaTier = "751 - 1.000 {$komponenLabel} (Tier 4)";
                } elseif ($totalPm <= 2000) {
                    $skemaTier = "1.001 - 2.000 {$komponenLabel} (Tier 5)";
                } else {
                    $skemaTier = "2.001 - 3.000 {$komponenLabel} (Tier 6)";
                }
                $tipePenerima = "PJ Satuan Pendidikan (PIC)";
                $deskripsiTarif = "Rp " . number_format($tarifHarian, 0, ',', '.') . "/hari";
            }

            return [
                'id' => $kpm->id,
                'uid' => $kpm->uid,
                'nama_kelompok' => $kpm->nama_kelompok,
                'kategori' => $kpm->kategori,
                'tipe_penerima' => $tipePenerima,
                'nama_pic' => $kpm->nama_pic,
                'telepon_pic' => $kpm->telepon_pic,
                'email_pic' => $kpm->email_pic ?: '',
                'total_penerima' => $totalPm,
                'total_pm_akumulasi' => $totalPmAkumulasi,
                'satuan_pm_label' => $isPosyandu ? 'PM' : $komponenLabel,
                'rincian_harian' => $rincianHarian,
                'skema_tier' => $skemaTier,
                'deskripsi_tarif' => $deskripsiTarif,
                'tarif_harian' => $tarifHarian,
                'hari_operasional' => $hariDistribusi,
                'hari_rentang' => $hariOperasional,
                'hari_distribusi' => $hariDistribusi,
                'amount' => $totalInsentif,
                'metode_bayar' => 'Tunai Langsung',
                'desa_kelurahan' => $kpm->desa_kelurahan,
                'is_valid' => $totalInsentif > 0,
                'status_label' => $totalInsentif > 0 ? 'Siap Disalurkan (Tunai)' : 'Belum Ada Distribusi',
                'has_wo' => $lastWoKpm !== null,
                'is_wo_menerima' => $lastWoKpm ? $lastWoKpm['is_menerima'] : null,
                'breakdown_pm' => [
                    'semua' => $isPosyandu ? (int)$kpm->total_penerima : $countPmByKomponen($kpm->rincian, 'semua'),
                    'siswa' => $isPosyandu ? 0 : $countPmByKomponen($kpm->rincian, 'siswa'),
                    'guru' => $isPosyandu ? 0 : $countPmByKomponen($kpm->rincian, 'guru'),
                    'tendik' => $isPosyandu ? 0 : $countPmByKomponen($kpm->rincian, 'tendik'),
                    'guru_tendik' => $isPosyandu ? 0 : $countPmByKomponen($kpm->rincian, 'guru_tendik'),
                ],
                'komponen_sekolah' => $komponenSekolah,
            ];
        };

        // Pilihan Aturan Perhitungan:
        // Aturan 1: Sekolah (Tabel 2/3) + Posyandu individual Rp 1.000 / PM / hari (Lampiran 26)
        // Aturan 2: Sekolah (Tabel 2/3) + 3B Posyandu Kompulir se-SPPG Tabel 1 (Default / Terbaru)
        $isGlobal3bMode = ($aturan === 'aturan_2');

        if (!$isGlobal3bMode) {
            // Aturan 1: Semua sekolah dan masing-masing posyandu tampil individual dengan tarif Rp 1.000 / PM / hari
            $insentifList = $allKelompok->map($mapKelompokItem);
        } else {
            // Aturan 2:
            // 1. Satuan pendidikan (Sekolah) tetap individual
            $sekolahList = $allKelompok->filter(fn($k) => $k->kategori !== 'Posyandu')->map($mapKelompokItem);

            // 2. Kategori Posyandu 3B seluruhnya dikompulir/ditotal secara per SPPG menjadi 1 baris
            $posyanduList = collect();
            if ($kategoriFilter !== 'Sekolah') {
                $posyanduKelompoks = $rangeKelompokAll->filter(fn ($k) => $k->kategori === 'Posyandu')->values();

                $matchSearch = true;
                if (!empty($search)) {
                    $s = strtolower($search);
                    $matchSearch = str_contains('3b posyandu', $s)
                        || str_contains('posyandu', $s)
                        || str_contains('kader', $s)
                        || str_contains('tpk', $s)
                        || str_contains('3b', $s)
                        || $posyanduKelompoks->contains(function ($p) use ($s) {
                            return str_contains(strtolower($p->nama_kelompok), $s)
                                || str_contains(strtolower($p->nama_pic ?? ''), $s);
                        });
                }

                if ($matchSearch && $posyanduKelompoks->isNotEmpty()) {
                    $hariDistribusiGlobal = 0;
                    $totalInsentifGlobal = 0;
                    $totalPmAkumulasiGlobal = 0;

                    $posyanduStats = [];
                    foreach ($posyanduKelompoks as $pos) {
                        $posyanduStats[$pos->id] = [
                            'hari_distribusi' => 0,
                            'total_pm_akumulasi' => 0,
                            'last_pm' => (int)$pos->total_penerima,
                        ];
                    }

                    $curDate = $startDate->copy();
                    while ($curDate->lte($endDate)) {
                        $dateStr = $curDate->format('Y-m-d');
                        $woInfo = $woByDateMap[$dateStr] ?? null;

                        $dailyPm3b = 0;
                        $hasDistributionToday = false;

                        foreach ($posyanduKelompoks as $pos) {
                            $kId = $pos->id;
                            $savedStatus = $savedDistribusiMap[$kId][$dateStr] ?? null;
                            $wok = null;
                            if ($woInfo && !empty($woInfo['kelompoks'])) {
                                $wok = collect($woInfo['kelompoks'])->first(function ($item) use ($kId, $pos) {
                                    return (int)$item['kelompok_id'] === (int)$kId || $item['nama_kelompok'] === $pos->nama_kelompok;
                                });
                            }

                            $isT = false;
                            if ($woInfo && $wok) {
                                if ($wok['is_menerima'] && $wok['total_penerima'] > 0) {
                                    $woStatus = strtolower((string)$woInfo['status']);
                                    if (in_array($woStatus, ['selesai', 'siap produksi', 'terkirim'])) {
                                        $isT = true;
                                    } elseif ($savedStatus !== null && $savedStatus !== '') {
                                        $isT = ($savedStatus === 'T');
                                    } elseif ($mode === 'hari_ini') {
                                        $isT = true;
                                    }
                                }
                            } elseif ($savedStatus !== null && $savedStatus !== '') {
                                $isT = ($savedStatus === 'T');
                            }

                            if ($isT) {
                                $hasDistributionToday = true;
                                $pmPos = ($wok && isset($wok['total_penerima'])) ? (int)$wok['total_penerima'] : (int)$pos->total_penerima;
                                $dailyPm3b += $pmPos;
                                $posyanduStats[$pos->id]['hari_distribusi']++;
                                $posyanduStats[$pos->id]['total_pm_akumulasi'] += $pmPos;
                                $posyanduStats[$pos->id]['last_pm'] = $pmPos;
                            }
                        }

                        if ($hasDistributionToday) {
                            $hariDistribusiGlobal++;
                            $totalPmAkumulasiGlobal += $dailyPm3b;

                            // Skema Insentif Harian Penanggung Jawab 3B (Kader/TPK) per SPPG (Aturan 2 - SK No. 63551 Tahun 2026)
                            if ($dailyPm3b <= 0) $tarifHariIni = 0;
                            elseif ($dailyPm3b <= 60) $tarifHariIni = $dailyPm3b * 1000; // Tingkat Khusus: Rp 1.000 / PM
                            elseif ($dailyPm3b <= 100) $tarifHariIni = 60000; // Tingkat 1: Rp 60.000
                            elseif ($dailyPm3b <= 150) $tarifHariIni = $dailyPm3b * 1000; // Tingkat Khusus: Rp 1.000 / PM
                            elseif ($dailyPm3b <= 300) $tarifHariIni = 150000; // Tingkat 2: Rp 150.000
                            elseif ($dailyPm3b <= 500) $tarifHariIni = 250000; // Tingkat 3: Rp 250.000
                            elseif ($dailyPm3b <= 1000) $tarifHariIni = 400000; // Tingkat 4: Rp 400.000
                            elseif ($dailyPm3b <= 1500) $tarifHariIni = 550000; // Tingkat 5: Rp 550.000
                            else $tarifHariIni = 700000; // Tingkat 6: Rp 700.000

                            $totalInsentifGlobal += $tarifHariIni;
                        }

                        $curDate->addDay();
                    }

                    if ($hariDistribusiGlobal > 0) {
                        $totalPmGlobal = (int) round($totalPmAkumulasiGlobal / $hariDistribusiGlobal);
                        $tarifHarianGlobal = (int) round($totalInsentifGlobal / $hariDistribusiGlobal);
                    } else {
                        $totalPmGlobal = (int) $posyanduKelompoks->sum('total_penerima');
                        if ($totalPmGlobal <= 0) $tarifHarianGlobal = 0;
                        elseif ($totalPmGlobal <= 60) $tarifHarianGlobal = $totalPmGlobal * 1000;
                        elseif ($totalPmGlobal <= 100) $tarifHarianGlobal = 60000;
                        elseif ($totalPmGlobal <= 150) $tarifHarianGlobal = $totalPmGlobal * 1000;
                        elseif ($totalPmGlobal <= 300) $tarifHarianGlobal = 150000;
                        elseif ($totalPmGlobal <= 500) $tarifHarianGlobal = 250000;
                        elseif ($totalPmGlobal <= 1000) $tarifHarianGlobal = 400000;
                        elseif ($totalPmGlobal <= 1500) $tarifHarianGlobal = 550000;
                        else $tarifHarianGlobal = 700000;
                        $totalInsentifGlobal = 0;
                    }

                    // Tentukan Label Tingkat Skema 3B (SK No. 63551 Tahun 2026)
                    if ($totalPmGlobal <= 0) $skemaTier = "0 PM 3B (Tidak Ada Sasaran)";
                    elseif ($totalPmGlobal <= 60) $skemaTier = "1 - 60 PM 3B (Tingkat Khusus: Rp 1.000/PM)";
                    elseif ($totalPmGlobal <= 100) $skemaTier = "61 - 100 PM 3B (Tingkat 1: Rp 60.000/hari)";
                    elseif ($totalPmGlobal <= 150) $skemaTier = "101 - 150 PM 3B (Tingkat Khusus: Rp 1.000/PM)";
                    elseif ($totalPmGlobal <= 300) $skemaTier = "151 - 300 PM 3B (Tingkat 2: Rp 150.000/hari)";
                    elseif ($totalPmGlobal <= 500) $skemaTier = "301 - 500 PM 3B (Tingkat 3: Rp 250.000/hari)";
                    elseif ($totalPmGlobal <= 1000) $skemaTier = "501 - 1.000 PM 3B (Tingkat 4: Rp 400.000/hari)";
                    elseif ($totalPmGlobal <= 1500) $skemaTier = "1.001 - 1.500 PM 3B (Tingkat 5: Rp 550.000/hari)";
                    else $skemaTier = "> 1.500 PM 3B (Tingkat 6: Rp 700.000/hari)";

                    $deskripsiTarif = "Rp " . number_format($tarifHarianGlobal, 0, ',', '.') . "/hari";

                    // Rincian posyandu penyusun skema 3B
                    $countPos = $posyanduKelompoks->count();
                    $rincianPosyandu = [];
                    $allocatedSum = 0;

                    $sortedPosyandus = $posyanduKelompoks->sortByDesc('total_penerima')->values();
                    // Filter posyandu yang benar-benar ada catatan distribusi (hari_distribusi > 0)
                    $activePosyandus = $sortedPosyandus->filter(function ($pos) use ($posyanduStats) {
                        return (int)($posyanduStats[$pos->id]['hari_distribusi'] ?? 0) > 0;
                    })->values();

                    $totalPmActive = $activePosyandus->sum('total_penerima');
                    $activeCount = $activePosyandus->count();

                    foreach ($sortedPosyandus as $pos) {
                        $pStats = $posyanduStats[$pos->id] ?? [
                            'hari_distribusi' => 0,
                            'total_pm_akumulasi' => 0,
                            'last_pm' => (int)$pos->total_penerima
                        ];
                        $pDays = (int)($pStats['hari_distribusi'] ?? 0);
                        $pPm = (int)$pos->total_penerima;

                        if ($pDays > 0 && $totalInsentifGlobal > 0) {
                            $persentase = $totalPmActive > 0 ? ($pPm / $totalPmActive) * 100 : ($activeCount > 0 ? 100 / $activeCount : 0);
                            $activeIdx = $activePosyandus->search(fn($item) => $item->id === $pos->id);
                            if ($activeIdx === $activeCount - 1) {
                                $nominalProporsional = max(0, $totalInsentifGlobal - $allocatedSum);
                            } else {
                                $nominalProporsional = (int) round(($persentase / 100) * $totalInsentifGlobal);
                                $allocatedSum += $nominalProporsional;
                            }
                            $tarifHarianPos = $pDays > 0 ? (int) round($nominalProporsional / $pDays) : 0;
                        } else {
                            $persentase = 0;
                            $nominalProporsional = 0;
                            $tarifHarianPos = 0;
                        }

                        $rincianPosyandu[] = [
                            'id' => $pos->id,
                            'uid' => $pos->uid,
                            'parent_id' => 99999,
                            'nama_kelompok' => $pos->nama_kelompok,
                            'kategori' => 'Posyandu',
                            'tipe_penerima' => 'Kader Posyandu (3B)',
                            'nama_pic' => $pos->nama_pic ?: 'Kader Posyandu',
                            'telepon_pic' => $pos->telepon_pic ?: '',
                            'email_pic' => $pos->email_pic ?: '',
                            'desa_kelurahan' => $pos->desa_kelurahan ?: ($unitSppg?->desa_kelurahan ?: '-'),
                            'total_penerima' => $pPm,
                            'persentase_pm' => round($persentase, 1),
                            'hari_distribusi' => $pDays,
                            'hari_operasional' => $pDays,
                            'hari_rentang' => $hariOperasional,
                            'nominal_proporsional' => $nominalProporsional,
                            'nominal_rata' => $activeCount > 0 ? (int) floor($totalInsentifGlobal / $activeCount) : 0,
                            'amount' => $nominalProporsional,
                            'tarif_harian' => $tarifHarianPos,
                            'skema_tier' => 'Porsi ' . round($persentase, 1) . '% (' . $pPm . ' PM)',
                            'deskripsi_tarif' => 'Rp ' . number_format($tarifHarianPos, 0, ',', '.') . ' / hari',
                            'metode_bayar' => 'Tunai Langsung',
                            'is_valid' => $nominalProporsional > 0,
                            'status_label' => $nominalProporsional > 0 ? 'Siap Disalurkan (Tunai)' : 'Belum Ada Distribusi',
                        ];
                    }

                    $global3bRow = [
                        'id' => 99999,
                        'uid' => 'posyandu-3b',
                        'nama_kelompok' => '3B Posyandu',
                        'kategori' => 'Posyandu',
                        'tipe_penerima' => 'Kader Posyandu (3B)',
                        'nama_pic' => '',
                        'telepon_pic' => '',
                        'email_pic' => '',
                        'total_penerima' => $totalPmGlobal,
                        'skema_tier' => $skemaTier,
                        'deskripsi_tarif' => $deskripsiTarif,
                        'tarif_harian' => $tarifHarianGlobal,
                        'hari_operasional' => $hariDistribusiGlobal,
                        'hari_rentang' => $hariOperasional,
                        'hari_distribusi' => $hariDistribusiGlobal,
                        'amount' => $totalInsentifGlobal,
                        'metode_bayar' => 'Tunai Langsung',
                        'desa_kelurahan' => '',
                        'is_valid' => $totalInsentifGlobal > 0,
                        'status_label' => $totalInsentifGlobal > 0 ? 'Siap Disalurkan (Tunai)' : 'Belum Ada Distribusi',
                        'has_wo' => true,
                        'is_wo_menerima' => true,
                        'rincian_posyandu' => $rincianPosyandu,
                    ];

                    $posyanduList->push($global3bRow);
                }
            }

            $insentifList = $sekolahList->concat($posyanduList)->values();
        }

        $totalAnggaran = $insentifList->sum('amount');
        $insentifSekolah = $insentifList->where('kategori', '!=', 'Posyandu')->sum('amount');
        $insentifPosyandu = $insentifList->where('kategori', 'Posyandu')->sum('amount');

        $actualPosyanduCount = isset($posyanduKelompoks) && $posyanduKelompoks->isNotEmpty()
            ? $posyanduKelompoks->count()
            : $insentifList->where('kategori', 'Posyandu')->count();
        $actualSekolahCount = $insentifList->where('kategori', '!=', 'Posyandu')->count();
        $actualTotalTitik = $actualSekolahCount + $actualPosyanduCount;

        $summary = [
            'total_kelompok' => $actualTotalTitik,
            'total_rows' => $actualTotalTitik,
            'total_sekolah' => $actualSekolahCount,
            'total_posyandu' => $actualPosyanduCount,
            'total_penerima_jiwa' => $insentifList->sum('total_penerima'),
            'hari_operasional' => $hariOperasional,
            'total_anggaran' => $totalAnggaran,
            'insentif_sekolah' => $insentifSekolah,
            'insentif_posyandu' => $insentifPosyandu,
            'rata_rata_insentif' => $actualTotalTitik > 0 ? round($totalAnggaran / $actualTotalTitik) : 0,
        ];

        $distribusiCountMap = [];
        foreach ($insentifList as $item) {
            $distribusiCountMap[$item['id']] = $item['hari_distribusi'];
        }

        // Cek status transaksi pengajuan pembayaran insentif untuk rentang tanggal aktif
        $refTag = "[REF:INSENTIF-KPM:{$startDate->format('Y-m-d')}_{$endDate->format('Y-m-d')}]";
        $activeTrxs = TransaksiKeuangan::where('unit_sppg_id', $unitSppg?->id)
            ->whereIn('kategori', ['Operasional', 'Insentif Fasilitas', 'Insentif PIC PM'])
            ->where('arus', 'Keluar')
            ->where('keterangan', 'like', "%{$refTag}%")
            ->whereNotIn('status', ['Dibatalkan', 'Ditolak'])
            ->orderByDesc('id')
            ->get();

        $submittedRecipientKeys = [];
        foreach ($activeTrxs as $t) {
            $pList = is_array($t->snapshot_supplier) ? ($t->snapshot_supplier['penerima_list'] ?? []) : [];
            foreach ($pList as $p) {
                if (!empty($p['kpm_id'])) {
                    $submittedRecipientKeys[] = 'id:' . $p['kpm_id'];
                }
                if (!empty($p['jabatan']) && $p['jabatan'] !== '-') {
                    $submittedRecipientKeys[] = 'jab:' . strtolower(trim($p['jabatan']));
                }
            }
        }
        $submittedRecipientKeys = array_values(array_unique($submittedRecipientKeys));

        // Kumpulkan semua titik yang berhak diajukan (hari_distribusi > 0 && amount > 0)
        $eligibleTitik = [];
        foreach ($insentifList as $item) {
            if (!empty($item['rincian_posyandu'])) {
                foreach ($item['rincian_posyandu'] as $sub) {
                    if ((int)($sub['hari_distribusi'] ?? 0) > 0 && (float)($sub['amount'] ?? 0) > 0) {
                        $eligibleTitik[] = [
                            'id' => $sub['id'] ?? null,
                            'jab' => 'PIC ' . ($sub['nama_kelompok'] ?? $sub['nama_posyandu'] ?? $item['nama_kelompok'] ?? 'Posyandu'),
                        ];
                    }
                }
            } else {
                if ((int)($item['hari_distribusi'] ?? 0) > 0 && (float)($item['amount'] ?? 0) > 0) {
                    $eligibleTitik[] = [
                        'id' => $item['id'] ?? null,
                        'jab' => 'PIC ' . ($item['nama_kelompok'] ?? $item['kategori'] ?? 'KPM'),
                    ];
                }
            }
        }

        $allSubmitted = $activeTrxs->isNotEmpty() && (
            empty($submittedRecipientKeys) ||
            (count($eligibleTitik) > 0 && collect($eligibleTitik)->every(function ($et) use ($submittedRecipientKeys) {
                return ($et['id'] && in_array('id:' . $et['id'], $submittedRecipientKeys, true))
                    || in_array('jab:' . strtolower(trim($et['jab'])), $submittedRecipientKeys, true);
            }))
        );

        $latestTrx = $activeTrxs->first();
        $transaksiPengajuan = ($allSubmitted && $latestTrx) ? [
            'id' => $latestTrx->id,
            'nomor_transaksi' => $latestTrx->nomor_transaksi,
            'status' => $latestTrx->status,
            'nominal' => (float) $latestTrx->nominal,
        ] : null;

        return Inertia::render('Laporan/Penyaluran/PembayaranInsentif', [
            'user' => $user,
            'unitSppg' => $unitSppg,
            'periodes' => $periodes,
            'activePeriode' => $activePeriode,
            'insentifList' => $insentifList,
            'distribusiCountMap' => $distribusiCountMap,
            'summary' => $summary,
            'stats' => $summary,
            'aturan' => $aturan,
            'komponenSekolah' => $komponenSekolah,
            'initialMode' => $mode,
            'initialTanggalMulai' => $startDate->format('Y-m-d'),
            'initialTanggalSelesai' => $endDate->format('Y-m-d'),
            'initialPeriodeId' => $periodeId ?? 'all',
            'transaksiPengajuan' => $transaksiPengajuan,
            'statusPengajuan' => $transaksiPengajuan['status'] ?? null,
            'submittedRecipientKeys' => $submittedRecipientKeys,
            'filters' => [
                'mode' => $mode,
                'tanggal_mulai' => $startDate->format('Y-m-d'),
                'tanggal_selesai' => $endDate->format('Y-m-d'),
                'periode_id' => $periodeId ?? 'all',
                'kategori' => $kategoriFilter,
                'search' => $search,
                'aturan' => $aturan,
                'komponen_sekolah' => $komponenSekolah,
            ],
        ]);
    }

    /**
     * Generate BNI Direct Bulk Transfer CSV for Insentif PM
     */
    public function generateInsentifCsv(Request $request)
    {
        $validated = $request->validate([
            'rek_debet' => 'required|string|max:20',
            'tgl_transaksi' => 'required|string',
            'remark' => 'nullable|string|max:100',
            'remark1' => 'nullable|string|max:100',
            'remark2' => 'nullable|string|max:100',
            'items' => 'required|array|min:1',
            'items.*.rek_tujuan' => 'required|string',
            'items.*.nama' => 'required|string',
            'items.*.amount' => 'required|numeric|min:0',
            'items.*.email' => 'nullable|string',
        ]);

        $rekDebet = preg_replace('/\D/', '', $validated['rek_debet']);
        $tglTransaksiRaw = $validated['tgl_transaksi'];
        $tglTransaksi = Carbon::parse($tglTransaksiRaw)->format('Ymd');

        $rawRemark = $validated['remark'] ?? $validated['remark1'] ?? null;
        if (!$rawRemark) {
            $tglIndo = Carbon::parse($tglTransaksiRaw)->format('d-m-Y');
            $rawRemark = "Insentif PM SPPG {$tglIndo}";
        }

        list($rem1, $rem2) = $this->splitBniRemark($rawRemark, $validated['remark2'] ?? null);

        $now = Carbon::now();
        $timestampCreation = $now->format('Y/m/d_H:i:s');
        $timestampFile = $now->format('Ymd_His');

        $items = $validated['items'];
        $totalRecords = count($items);
        $totalAmount = 0;
        foreach ($items as $it) {
            $totalAmount += (int) $it['amount'];
        }

        // Baris 1: Timestamp dan total baris (records + 2 baris header), diikuti 18 koma (total 20 kolom)
        $totalLinesInCsv = $totalRecords + 2;
        $line1 = $timestampCreation . ',' . $totalLinesInCsv . str_repeat(',', 18);

        // Baris 2: 'P', TglTransaksi, RekDebet, TotalRecord, TotalAmount, diikuti 15 koma (total 20 kolom)
        $line2 = 'P,' . $tglTransaksi . ',' . $rekDebet . ',' . $totalRecords . ',' . $totalAmount . str_repeat(',', 15);

        $csvLines = [$line1, $line2];

        // Baris 3+: Data Rows (20 Kolom)
        foreach ($items as $it) {
            $rekTujuan = preg_replace('/\D/', '', (string) ($it['rek_tujuan'] ?? ''));
            $namaClean = $this->sanitizeBniText($it['nama'] ?? '', 40);
            $amount = (int) ($it['amount'] ?? 0);
            $email = SpreadsheetSanitizer::sanitizeCsvEmail($it['email'] ?? '');
            $emailFlag = $email !== '' ? 'Y' : 'N';

            $cols = [
                $rekTujuan,
                $namaClean,
                $amount,
                $rem1,
                $rem2,
                '',
                '',
                '',
                '',
                '',
                '',
                '',
                '',
                '',
                '',
                '',
                $emailFlag === 'Y' ? 'Y' : 'N',
                $emailFlag === 'Y' ? $email : '',
                '',
                'N',
            ];

            $csvLines[] = implode(',', $cols);
        }

        // BNI Direct mewajibkan pemisah baris CRLF (\r\n) dan diakhiri \r\n
        $csvContent = implode("\r\n", $csvLines) . "\r\n";
        $filename = "Uploadfile_IH_Insentif_PM_{$timestampFile}.csv";

        return response($csvContent, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            'Pragma' => 'no-cache',
            'Cache-Control' => 'must-revalidate, post-check=0, pre-check=0',
            'Expires' => '0',
        ]);
    }

    /**
     * Membagi keterangan remark ke Remark1 (maks 33) dan Remark2 (maks 50) sesuai spesifikasi BNI Direct
     */
    private function splitBniRemark(string $fullRemark, ?string $explicitRem2 = null): array
    {
        $cleaned = $this->sanitizeBniText($fullRemark, 83);
        if ($explicitRem2 !== null && $explicitRem2 !== '') {
            return [
                $this->sanitizeBniText($cleaned, 33),
                $this->sanitizeBniText($explicitRem2, 50),
            ];
        }

        if (mb_strlen($cleaned) <= 33) {
            return [$cleaned, ''];
        }

        $slice33 = mb_substr($cleaned, 0, 33);
        $lastSpace = mb_strrpos($slice33, ' ');

        if ($lastSpace !== false && $lastSpace > 15) {
            $rem1 = trim(mb_substr($cleaned, 0, $lastSpace));
            $rem2 = trim(mb_substr($cleaned, $lastSpace + 1, 50));
            return [$rem1, $rem2];
        }

        $rem1 = trim(mb_substr($cleaned, 0, 33));
        $rem2 = trim(mb_substr($cleaned, 33, 50));
        return [$rem1, $rem2];
    }

    /**
     * Download template resmi Daftar Nominatif Pembayaran Relawan Harian (.xlsx) untuk Insentif Penerima Manfaat.
     * Mengisi sheet Daftar_Relawan dengan:
     * - Kolom B (Nama Relawan): Nama Sekolah / Nama Posyandu yang terdistribusi
     * - Kolom C (Peran): 'Penanggung Jawab Satuan Pendidikan' (untuk sekolah) atau 'Kader Posyandu' (untuk posyandu)
     * - Kolom D (Hari Kerja): Hari distribusi
     * - Kolom E (Besaran Harian): Tarif harian insentif
     * - Kolom F: Formula Jumlah Diterima
     * - Kolom G (Metode Bayar): 'Tunai'
     * - Kolom H (Tanggal Bayar): Tanggal transaksi/bayar
     * - Kolom I (Keterangan): Info tambahan (misal PIC: ...)
     * - Kolom J: Formula Status Baris
     */
    public function downloadInsentifRelawanHarian(Request $request)
    {
        $validated = $request->validate([
            'items' => 'required|array|min:1',
            'items.*.nama_kelompok' => 'required|string',
            'items.*.kategori' => 'nullable|string',
            'items.*.peran' => 'nullable|string',
            'items.*.hari_distribusi' => 'nullable|numeric',
            'items.*.tarif_harian' => 'nullable|numeric',
            'items.*.amount' => 'nullable|numeric',
            'items.*.metode_bayar' => 'nullable|string',
            'items.*.tanggal_bayar' => 'nullable|string',
            'items.*.keterangan' => 'nullable|string',
            'items.*.nama_pic' => 'nullable|string',
            'tgl_transaksi' => 'nullable|string',
            'tanggal_mulai' => 'nullable|string',
            'tanggal_selesai' => 'nullable|string',
            'periode_label' => 'nullable|string',
        ]);

        $templatePath = TenantPathResolver::systemTemplatePath('sipgn-template-payroll-erp-sipgn.xlsx');
        if (!$templatePath) {
            return response()->json(['error' => 'Template file sipgn-template-payroll-erp-sipgn.xlsx tidak ditemukan.'], 404);
        }

        // Tanggal bayar pada template resmi adalah tanggal saat proses download dilakukan
        $tglSaatDownload = Carbon::now()->format('d-m-Y');

        try {
            $reader = new \PhpOffice\PhpSpreadsheet\Reader\Xlsx();
            $spreadsheet = $reader->load($templatePath);
            $sheet = $spreadsheet->getSheetByName('Daftar_Relawan');

            if (!$sheet) {
                return response()->json(['error' => 'Sheet Daftar_Relawan tidak ditemukan dalam template.'], 422);
            }

            $startRow = 9;
            // Filter tegas server side: HANYA yang benar-benar terdistribusi aktif (hari_distribusi > 0 dan amount > 0)
            $items = array_values(array_filter($validated['items'], function ($it) {
                $hari = (float)($it['hari_distribusi'] ?? 0);
                $amt = (float)($it['amount'] ?? 0);
                return $hari > 0 && $amt > 0;
            }));
            $count = count($items);

            if ($count === 0) {
                return response()->json(['error' => 'Tidak ada data relawan yang terdistribusi (hari distribusi > 0) untuk diunduh.'], 422);
            }

            for ($i = 0; $i < $count; $i++) {
                $item = $items[$i];
                $row = $startRow + $i;

                $namaKelompok = trim((string)($item['nama_kelompok'] ?? ''));
                $kategori = trim((string)($item['kategori'] ?? ''));
                $isPosyandu = strtolower($kategori) === 'posyandu' || str_contains(strtolower($namaKelompok), 'posyandu');

                // Khusus Pembayaran Insentif:
                // Posyandu -> 'Kader Posyandu'
                // Satuan Pendidikan / Sekolah -> 'Penanggung Jawab Satuan Pendidikan'
                $peran = $isPosyandu ? 'Kader Posyandu' : 'Penanggung Jawab Satuan Pendidikan';
                if (!empty($item['peran']) && in_array($item['peran'], ['Penanggung Jawab Satuan Pendidikan', 'Kader Posyandu'], true)) {
                    $peran = $item['peran'];
                }

                $hariKerja = (float)($item['hari_distribusi'] ?? 0);
                if ($hariKerja <= 0) {
                    continue;
                }

                $besaranHarian = (float)($item['tarif_harian'] ?? 0);
                if ($besaranHarian <= 0 && !empty($item['amount']) && $hariKerja > 0) {
                    $besaranHarian = round((float)$item['amount'] / $hariKerja);
                }

                // Sesuai permintaan, pembayaran insentif menggunakan metode Tunai
                $metodeBayar = 'Tunai';

                $pic = trim((string)($item['nama_pic'] ?? ''));
                $keterangan = trim((string)($item['keterangan'] ?? ''));
                if (empty($keterangan) && !empty($pic)) {
                    $keterangan = "PIC: {$pic}";
                }

                // Col A: No
                $sheet->setCellValue("A{$row}", $i + 1);
                // Col B: Nama Relawan (Nama Sekolah / Posyandu)
                $sheet->setCellValueExplicit("B{$row}", \App\Support\SpreadsheetSanitizer::neutralizeFormula($namaKelompok), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                // Col C: Peran (Penanggung Jawab Satuan Pendidikan / Kader Posyandu)
                $sheet->setCellValueExplicit("C{$row}", \App\Support\SpreadsheetSanitizer::neutralizeFormula($peran), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                // Col D: Hari Kerja (Hari Distribusi)
                $sheet->setCellValue("D{$row}", $hariKerja);
                // Col E: Besaran Harian (Rp)
                $sheet->setCellValue("E{$row}", $besaranHarian);
                // Col F: Formula Jumlah Diterima (Rp)
                $sheet->setCellValue("F{$row}", "=IF(OR(D{$row}=\"\",E{$row}=\"\"),\"\",D{$row}*E{$row})");
                // Col G: Metode Bayar (Tunai)
                $sheet->setCellValueExplicit("G{$row}", $metodeBayar, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                // Col H: Tanggal Bayar (tanggal saat download)
                $sheet->setCellValueExplicit("H{$row}", (string) $tglSaatDownload, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                // Col I: Keterangan
                $sheet->setCellValueExplicit("I{$row}", \App\Support\SpreadsheetSanitizer::neutralizeFormula($keterangan), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                // Col J: Formula Status Baris
                $sheet->setCellValue("J{$row}", "=IF(B{$row}=\"\",\"\",IF(COUNTIF(\$B\$9:\$B\$108,B{$row})>1,\"DUPLIKAT NAMA\",IF(OR(C{$row}=\"\",D{$row}=\"\",E{$row}=\"\",G{$row}=\"\",H{$row}=\"\"),\"BELUM LENGKAP\",\"OK\")))");
            }

            // Kosongkan sisa baris sampai baris 108 agar format bersih sesuai standar ERP
            for ($row = $startRow + $count; $row <= 108; $row++) {
                $sheet->setCellValue("A{$row}", $row - $startRow + 1);
                $sheet->setCellValue("B{$row}", null);
                $sheet->setCellValue("C{$row}", null);
                $sheet->setCellValue("D{$row}", null);
                $sheet->setCellValue("E{$row}", null);
                $sheet->setCellValue("F{$row}", null);
                $sheet->setCellValue("G{$row}", null);
                $sheet->setCellValue("H{$row}", null);
                $sheet->setCellValue("I{$row}", null);
                $sheet->setCellValue("J{$row}", null);
            }

            // Sinkronisasi baris total di sheet Rekap_Per_Peran
            $sheetRekap = $spreadsheet->getSheetByName('Rekap_Per_Peran');
            if ($sheetRekap) {
                $sheetRekap->setCellValue('D19', '=IF(D18=Daftar_Relawan!F110,"OK","PERIKSA: ada baris tanpa peran")');
            }

            // Pastikan sheet aktif saat file dibuka adalah Daftar_Relawan
            $spreadsheet->setActiveSheetIndexByName('Daftar_Relawan');

            $tempFile = TenantPathResolver::tempFilePath('Daftar_Insentif_PIC_PM', 'xlsx', 'exports');

            $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
            $writer->setPreCalculateFormulas(true);
            $writer->save($tempFile);

            $formatDmy = function (?string $val): string {
                if (!$val) return Carbon::now()->format('d-m-Y');
                try {
                    return Carbon::parse($val)->format('d-m-Y');
                } catch (\Throwable $e) {
                    return $val;
                }
            };

            $mulai = $validated['tanggal_mulai'] ?? null;
            $selesai = $validated['tanggal_selesai'] ?? null;
            if ($mulai && $selesai && $mulai !== $selesai) {
                $dateLabel = "{$formatDmy($mulai)}_sd_{$formatDmy($selesai)}";
            } elseif ($mulai) {
                $dateLabel = $formatDmy($mulai);
            } elseif (!empty($validated['tgl_transaksi'])) {
                $dateLabel = $formatDmy($validated['tgl_transaksi']);
            } else {
                $dateLabel = Carbon::now()->format('d-m-Y');
            }
            $filename = "Payroll ERP Insentif PIC KPM {$dateLabel}.xlsx";

            if ($request->boolean('archive')) {
                try {
                    app(TenantFileService::class)->storeLocalFile(
                        $tempFile,
                        'export_payroll',
                        $filename,
                        [
                            'unit_sppg_id' => $request->user()?->getCachedUnitSppg()?->id,
                            'uploaded_by' => $request->user()?->id,
                            'visibility' => 'private',
                            'date_partition' => true,
                            'metadata' => ['jenis' => 'insentif_pic_kpm', 'total_records' => $count],
                        ]
                    );
                } catch (\Throwable $e) {
                    Log::warning('Gagal mengarsipkan Insentif PIC KPM: ' . $e->getMessage());
                }
            }

            return response()->download($tempFile, $filename, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ])->deleteFileAfterSend(true);
        } catch (\Throwable $e) {
            \Log::error('Error generate Payroll ERP Insentif PIC KPM: ' . $e->getMessage(), ['trace' => $e->getTraceAsString()]);
            return response()->json([
                'error' => 'Gagal memproses file template Payroll ERP Insentif PIC KPM.'
            ], 500);
        }
    }

    /**
     * Helper membersihkan karakter terlarang sesuai sheet 'Restricted Characters' BNI Direct
     */
    private function sanitizeBniText(string $text, int $maxLen = 40): string
    {
        $restricted = [',', '`', '~', '!', '@', '#', '$', '%', '^', '&', '*', '_', '{', '}', '<', '>', '[', ']', '=', '\\', ';', '"', "'"];
        $cleaned = str_replace($restricted, ' ', $text);
        $cleaned = preg_replace('/\s+/', ' ', $cleaned);
        $cleaned = ltrim(trim($cleaned), "=+-@\t\r ");
        return mb_substr($cleaned, 0, $maxLen);
    }

    /**
     * Ajukan Transaksi Pembayaran Insentif Penanggung Jawab KPM ke Menu Keuangan (Status Ditunda).
     */
    public function ajukanPembayaranInsentif(Request $request)
    {
        $validated = $request->validate([
            'tanggal_transaksi' => ['required', 'date'],
            'tanggal_mulai' => ['nullable', 'date'],
            'tanggal_selesai' => ['nullable', 'date'],
            'periode_id' => ['nullable'],
            'periode_label' => ['nullable', 'string', 'max:255'],
            'nominal' => ['required', 'numeric', 'min:1'],
            'total_titik' => ['nullable', 'integer'],
            'total_pm' => ['nullable', 'integer'],
            'metode_bayar' => ['nullable', 'string', 'max:50'],
            'penerima_nama' => ['nullable', 'string', 'max:255'],
            'penerima_details' => ['nullable', 'array'],
        ]);

        $user = $request->user();
        $unitSppg = $user->getCachedUnitSppg();
        if (!$unitSppg) {
            abort(403, 'Unit SPPG aktif Anda tidak ditemukan.');
        }
        $tglTransaksi = $validated['tanggal_transaksi'];
        $tglMulai = $validated['tanggal_mulai'] ?: $tglTransaksi;
        $tglSelesai = $validated['tanggal_selesai'] ?: $tglTransaksi;
        $tglRangeStr = $tglMulai === $tglSelesai
            ? Carbon::parse($tglMulai)->locale('id')->translatedFormat('d F Y')
            : Carbon::parse($tglMulai)->locale('id')->translatedFormat('d M Y') . ' s/d ' . Carbon::parse($tglSelesai)->locale('id')->translatedFormat('d M Y');
        $label = $validated['periode_label']
            ? "{$validated['periode_label']} ({$tglRangeStr})"
            : $tglRangeStr;

        $namaTransaksi = "Pembayaran Insentif Penanggung Jawab KPM - " . $label;
        $refTag = "[REF:INSENTIF-KPM:{$tglMulai}_{$tglSelesai}]";

        // Cek apakah KPM yang dipilih sudah pernah diajukan pada rentang tanggal ini (yang belum dibatalkan)
        $activeTrxs = TransaksiKeuangan::where('unit_sppg_id', $unitSppg?->id)
            ->whereIn('kategori', ['Operasional', 'Insentif Fasilitas', 'Insentif PIC PM'])
            ->where('arus', 'Keluar')
            ->where('keterangan', 'like', "%{$refTag}%")
            ->whereNotIn('status', ['Dibatalkan', 'Ditolak'])
            ->orderByDesc('id')
            ->get();

        $alreadySubmittedIds = [];
        $alreadySubmittedJabs = [];
        foreach ($activeTrxs as $t) {
            $pList = is_array($t->snapshot_supplier) ? ($t->snapshot_supplier['penerima_list'] ?? []) : [];
            foreach ($pList as $p) {
                if (!empty($p['kpm_id'])) {
                    $alreadySubmittedIds[(string) $p['kpm_id']] = $t;
                }
                if (!empty($p['jabatan']) && $p['jabatan'] !== '-') {
                    $alreadySubmittedJabs[strtolower(trim($p['jabatan']))] = $t;
                }
            }
        }

        $incomingDetails = is_array($validated['penerima_details'] ?? null) ? $validated['penerima_details'] : [];
        $filteredDetails = [];
        if (count($incomingDetails) > 0) {
            foreach ($incomingDetails as $det) {
                $kid = isset($det['kpm_id']) ? (string) $det['kpm_id'] : '';
                $kjab = strtolower(trim((string) ($det['jabatan'] ?? '')));
                $isDup = ($kid !== '' && isset($alreadySubmittedIds[$kid])) || ($kjab !== '' && isset($alreadySubmittedJabs[$kjab]));
                if (!$isDup) {
                    $filteredDetails[] = $det;
                }
            }
            if (count($filteredDetails) === 0) {
                $refTrx = $activeTrxs->first();
                return response()->json([
                    'status' => in_array($refTrx?->status, ['Disetujui', 'Berhasil'], true) ? 'already_approved' : 'already_pending',
                    'message' => "Seluruh KPM yang dipilih sudah pernah diajukan pada periode ini ({$refTrx?->nomor_transaksi}). Pilih KPM lain yang belum diajukan.",
                    'data' => $refTrx,
                ], 422);
            }
        } elseif ($activeTrxs->isNotEmpty()) {
            $refTrx = $activeTrxs->first();
            return response()->json([
                'status' => in_array($refTrx->status, ['Disetujui', 'Berhasil'], true) ? 'already_approved' : 'already_pending',
                'message' => "Pengajuan pembayaran insentif untuk periode ini sudah pernah diajukan ({$refTrx->nomor_transaksi}).",
                'data' => $refTrx,
            ], 422);
        }

        $finalDetails = count($filteredDetails) > 0 ? $filteredDetails : $incomingDetails;
        $titikCount = count($finalDetails) > 0 ? count($finalDetails) : ($validated['total_titik'] ?? 0);
        $pmCount = count($filteredDetails) > 0 && count($filteredDetails) < count($incomingDetails)
            ? array_sum(array_map(fn ($d) => (int) ($d['jumlah_pm'] ?? 0), $filteredDetails))
            : ($validated['total_pm'] ?? 0);
        $finalNominal = count($filteredDetails) > 0 && count($filteredDetails) < count($incomingDetails)
            ? array_sum(array_map(fn ($d) => (float) ($d['nominal'] ?? 0), $filteredDetails))
            : $validated['nominal'];
        $firstPic = $finalDetails[0]['nama'] ?? '';
        $penerimaNama = count($finalDetails) === 1 && $firstPic && $firstPic !== '-'
            ? $firstPic
            : ($firstPic && $firstPic !== '-'
                ? "{$firstPic} dkk. ({$titikCount} Titik KPM)"
                : (!empty($validated['penerima_nama']) ? $validated['penerima_nama'] : ($titikCount > 0 ? "{$titikCount} PIC Penerima Manfaat" : "PIC Penerima Manfaat")));
        $snapshotData = [
            'tipe' => 'insentif_kpm',
            'periode_label' => $label,
            'tanggal_mulai' => $tglMulai,
            'tanggal_selesai' => $tglSelesai,
            'total_penerima' => $titikCount,
            'total_pm' => $pmCount,
            'penerima_list' => $finalDetails,
        ];
        $keteranganDetail = "Pengajuan otomatis Pembayaran Insentif Penanggung Jawab KPM {$refTag}";

        // Buat transaksi baru
        $nomorTrx = TransaksiKeuangan::generateNextNomor($unitSppg?->id, $tglTransaksi);

        $newTrx = TransaksiKeuangan::create([
            'unit_sppg_id' => $unitSppg?->id,
            'user_id' => $user->id,
            'nomor_transaksi' => $nomorTrx,
            'tanggal' => $tglTransaksi,
            'tanggal_pesanan' => $tglTransaksi,
            'kategori' => 'Insentif PIC PM',
            'arus' => 'Keluar',
            'nama_transaksi' => $namaTransaksi,
            'volume' => $titikCount > 0 ? $titikCount : 1,
            'satuan' => 'Titik',
            'nominal' => $finalNominal,
            'status' => 'Tertunda',
            'perlu_npo' => false,
            'metode_bayar' => 'Kas Bank',
            'vendor' => $penerimaNama,
            'snapshot_supplier' => $snapshotData,
            'keterangan' => $keteranganDetail,
        ]);

        return response()->json([
            'status' => 'created',
            'message' => "Pengajuan pembayaran insentif sebesar Rp " . number_format($validated['nominal'], 0, ',', '.') . " berhasil masuk ke Menu Transaksi dengan status DITUNDA (Nomor: {$newTrx->nomor_transaksi}). Silakan disetujui di Menu Keuangan agar sah terhitung.",
            'data' => $newTrx,
        ]);
    }

    public function downloadTemplate(Request $request, KpmExcelService $excelService): StreamedResponse|RedirectResponse
    {
        $unitSppg = $request->user()?->getCachedUnitSppg();
        if (!$unitSppg) {
            return back()->with('error', 'Unit SPPG tidak ditemukan.');
        }

        return MasterExcelHelper::streamSpreadsheet(
            $excelService->buildTemplateSpreadsheet($unitSppg),
            MasterExcelHelper::templateFileName('Daftar KPM')
        );
    }

    public function exportExcel(Request $request, KpmExcelService $excelService): StreamedResponse|RedirectResponse
    {
        $unitSppg = $request->user()?->getCachedUnitSppg();
        if (!$unitSppg) {
            return back()->with('error', 'Unit SPPG tidak ditemukan.');
        }

        $asOfDate = $request->filled('tanggal') ? MasterHistoryService::normalizeDate($request->input('tanggal')) : null;
        if ($asOfDate) {
            $kpmList = MasterHistoryService::kpmAsOf($unitSppg->id, $asOfDate);
        } else {
            $kpmList = KelompokPenerimaManfaat::where('unit_sppg_id', $unitSppg->id)
                ->with('rincian')
                ->orderByDesc('is_aktif')
                ->orderBy('id')
                ->get();
        }

        return MasterExcelHelper::streamSpreadsheet(
            $excelService->buildExportSpreadsheet($kpmList, $unitSppg),
            MasterExcelHelper::exportFileName('Daftar KPM', $unitSppg, $asOfDate)
        );
    }

    public function importExcel(Request $request, KpmExcelService $excelService): \Symfony\Component\HttpFoundation\Response
    {
        $user = $request->user();
        $unitSppg = $user?->getCachedUnitSppg();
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
                $user->id,
                $validated['berlaku_mulai'] ?? null,
                (string) ($validated['mode'] ?? 'upsert'),
                $validated['alasan_perubahan'] ?? null,
                $dryRun
            ),
            fn (array $res) => "Import Data KPM selesai: {$res['created']} ditambahkan, {$res['updated']} diperbarui" . ($res['skipped'] > 0 ? ", {$res['skipped']} dilewati" : '') . '.'
        );
    }

    /**
     * Unggah berkas PDF PKS (Surat Pernyataan Kesediaan) yang sudah ditandatangani untuk KPM tertentu.
     */
    public function uploadPks(Request $request, KelompokPenerimaManfaat $penerima_manfaat, TenantFileService $fileService): RedirectResponse
    {
        $user = $request->user();
        $unitSppg = $user?->getCachedUnitSppg();

        if (!$unitSppg || (int) $penerima_manfaat->unit_sppg_id !== (int) $unitSppg->id) {
            abort(403, 'Anda tidak memiliki akses untuk mengunggah PKS KPM ini.');
        }

        $request->validate([
            'pks_file' => ['required', 'file', 'mimes:pdf', 'max:500'],
        ], [
            'pks_file.required' => 'Berkas PDF PKS wajib dipilih.',
            'pks_file.mimes' => 'Berkas PKS harus berformat PDF.',
            'pks_file.max' => 'Ukuran berkas PDF PKS maksimal 500 KB.',
        ]);

        if (!empty($penerima_manfaat->pks_file_uuid)) {
            $oldFile = TenantFile::where('uuid', $penerima_manfaat->pks_file_uuid)
                ->where('unit_sppg_id', $unitSppg->id)
                ->first();
            if ($oldFile) {
                $fileService->deleteFile($oldFile);
            }
        }

        $uploaded = $request->file('pks_file');
        $slugKpm = Str::slug((string) ($penerima_manfaat->nama_kelompok ?: 'kpm'), '_');
        $customFilename = "pks_kpm_{$slugKpm}_{$penerima_manfaat->id}_" . time() . '.pdf';

        $record = $fileService->storeUploadedFile(
            $uploaded,
            'kpm_pks',
            [
                'unit_sppg_id' => $unitSppg->id,
                'uploaded_by' => $user->id,
                'visibility' => 'private',
                'fileable' => $penerima_manfaat,
                'optimize_image' => false,
                'date_partition' => true,
                'custom_filename' => $customFilename,
            ]
        );

        $penerima_manfaat->pks_file_uuid = $record->uuid;
        $penerima_manfaat->pks_uploaded_at = now();
        $penerima_manfaat->save();

        KelompokPenerimaManfaat::clearUnitCache((int) $unitSppg->id);

        return back()->with('success', "File PDF PKS untuk {$penerima_manfaat->nama_kelompok} berhasil diunggah.");
    }

    /**
     * Hapus berkas PDF PKS yang sudah diunggah untuk KPM tertentu.
     */
    public function deletePks(Request $request, KelompokPenerimaManfaat $penerima_manfaat, TenantFileService $fileService): RedirectResponse
    {
        $user = $request->user();
        $unitSppg = $user?->getCachedUnitSppg();

        if (!$unitSppg || (int) $penerima_manfaat->unit_sppg_id !== (int) $unitSppg->id) {
            abort(403, 'Anda tidak memiliki akses untuk menghapus PKS KPM ini.');
        }

        if (!empty($penerima_manfaat->pks_file_uuid)) {
            $oldFile = TenantFile::where('uuid', $penerima_manfaat->pks_file_uuid)
                ->where('unit_sppg_id', $unitSppg->id)
                ->first();
            if ($oldFile) {
                $fileService->deleteFile($oldFile);
            }
        }

        $penerima_manfaat->pks_file_uuid = null;
        $penerima_manfaat->pks_uploaded_at = null;
        $penerima_manfaat->save();

        KelompokPenerimaManfaat::clearUnitCache((int) $unitSppg->id);

        return back()->with('success', "Berkas PDF PKS untuk {$penerima_manfaat->nama_kelompok} berhasil dihapus.");
    }
}
