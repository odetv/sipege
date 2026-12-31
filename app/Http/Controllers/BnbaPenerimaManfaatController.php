<?php

namespace App\Http\Controllers;

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\BnbaPenerimaManfaat;
use App\Models\BnbaPenerimaManfaatHistory;
use App\Models\KelompokPenerimaManfaat;
use App\Models\KelompokPenerimaManfaatHistory;
use App\Models\KpmBnbaShareAccessLog;
use App\Models\KpmBnbaShareLink;
use App\Models\UnitSppg;
use App\Services\MasterHistoryService;
use App\Services\TenantPathResolver;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class BnbaPenerimaManfaatController extends Controller
{
    /**
     * Tampilan awal menu Daftar BNBA: daftar KPM beserta progres pengisian per sheet.
     */
    public function index(Request $request): Response
    {
        $user = $request->user();
        $unitSppg = $user->getCachedUnitSppg();

        if (!$unitSppg) {
            return Inertia::render('DataMaster/PenerimaManfaat/BnbaIndex', [
                'unitSppg' => null,
                'kpmList' => [],
                'accessLogs' => [],
                'historyDates' => [],
                'asOfDate' => null,
                'filters' => $request->only(['search', 'satuan']),
            ]);
        }

        $asOfDate = $request->filled('tanggal')
            ? MasterHistoryService::normalizeDate($request->input('tanggal'))
            : null;

        $historyDates = MasterHistoryService::historyDateSummary(
            KelompokPenerimaManfaatHistory::class,
            $unitSppg->id
        );

        if ($asOfDate) {
            $kelompokList = MasterHistoryService::kpmAsOf($unitSppg->id, $asOfDate)
                ->filter(fn ($k) => (bool) $k->is_aktif)
                ->sortBy('id')
                ->values();

            $bnbaHistories = BnbaPenerimaManfaatHistory::query()
                ->withoutGlobalScopes()
                ->where('unit_sppg_id', $unitSppg->id)
                ->where('berlaku_mulai', '<=', $asOfDate)
                ->orderByDesc('berlaku_mulai')
                ->orderByDesc('id')
                ->get()
                ->unique('kelompok_penerima_manfaat_id')
                ->keyBy('kelompok_penerima_manfaat_id');

            $fallbackEndOfDay = Carbon::parse($asOfDate)->endOfDay();
            $fallbackCounts = BnbaPenerimaManfaat::query()
                ->withTrashed()
                ->withoutGlobalScopes()
                ->where('unit_sppg_id', $unitSppg->id)
                ->where('created_at', '<=', $fallbackEndOfDay)
                ->where(function ($q) use ($fallbackEndOfDay) {
                    $q->whereNull('deleted_at')
                        ->orWhere('deleted_at', '>', $fallbackEndOfDay);
                })
                ->select('kelompok_penerima_manfaat_id', 'sub_kategori', DB::raw('COUNT(*) as total'))
                ->groupBy('kelompok_penerima_manfaat_id', 'sub_kategori')
                ->get()
                ->groupBy('kelompok_penerima_manfaat_id');
        } else {
            $kelompokList = KelompokPenerimaManfaat::query()
                ->where('unit_sppg_id', $unitSppg->id)
                ->aktif()
                ->with('rincian')
                ->orderBy('id', 'asc')
                ->get([
                    'id',
                    'uid',
                    'nama_kelompok',
                    'kategori',
                    'kode_identitas',
                    'desa_kelurahan',
                    'kecamatan',
                    'jumlah_kader',
                    'total_penerima',
                    'total_laki_laki',
                    'total_perempuan',
                    'is_aktif',
                ]);

            $bnbaHistories = collect();
            $fallbackCounts = collect();

            $bnbaCounts = BnbaPenerimaManfaat::query()
                ->where('unit_sppg_id', $unitSppg->id)
                ->select('kelompok_penerima_manfaat_id', 'sub_kategori', DB::raw('COUNT(*) as total'))
                ->groupBy('kelompok_penerima_manfaat_id', 'sub_kategori')
                ->get()
                ->groupBy('kelompok_penerima_manfaat_id');

            $bnbaAllRowsByKpm = BnbaPenerimaManfaat::query()
                ->withoutGlobalScopes()
                ->whereNull('deleted_at')
                ->where('unit_sppg_id', $unitSppg->id)
                ->orderBy('urutan')
                ->orderBy('id')
                ->get([
                    'uid',
                    'kelompok_penerima_manfaat_id',
                    'sub_kategori',
                    'nik',
                    'nisn',
                    'nip',
                    'nama',
                    'kelas',
                    'jabatan',
                    'tanggal_lahir',
                    'jenis_kelamin',
                    'agama',
                    'alergi',
                    'status_penerima',
                    'nama_orang_tua',
                    'hpht',
                    'nama_anak',
                    'nik_anak',
                    'tanggal_lahir_anak',
                    'nama_ibu',
                    'nik_ibu',
                ])
                ->groupBy('kelompok_penerima_manfaat_id');
        }

        $activeShareLinksByKpm = KpmBnbaShareLink::query()
            ->where('unit_sppg_id', $unitSppg->id)
            ->where('is_active', true)
            ->where(function ($q) {
                $q->whereNull('expires_at')->orWhere('expires_at', '>', now());
            })
            ->orderByDesc('id')
            ->get(['kelompok_penerima_manfaat_id', 'token'])
            ->groupBy('kelompok_penerima_manfaat_id');

        $kpmList = $kelompokList->map(function (KelompokPenerimaManfaat $kpm) use ($asOfDate, $bnbaHistories, $fallbackCounts, $activeShareLinksByKpm, &$bnbaCounts, &$bnbaAllRowsByKpm) {
            $satuanType = BnbaPenerimaManfaat::resolveSatuanType($kpm->kategori);
            $schema = BnbaPenerimaManfaat::getSchemaForKelompok($kpm);

            if ($asOfDate) {
                $hist = $bnbaHistories->get($kpm->id);
                if ($hist && is_array($hist->snapshot_rows)) {
                    $countsForKpm = collect($hist->snapshot_rows)
                        ->groupBy('sub_kategori')
                        ->map->count();
                    $rowsForKpm = $hist->snapshot_rows;
                    $invalidSummary = BnbaPenerimaManfaat::collectInvalidIssuesForRows($schema, $hist->snapshot_rows);
                } else {
                    $countsForKpm = ($fallbackCounts->get($kpm->id) ?? collect())->pluck('total', 'sub_kategori');
                    $rowsForKpm = collect();
                    $invalidSummary = ['invalid_count' => 0, 'invalid_items' => []];
                }
            } else {
                $countsForKpm = ($bnbaCounts->get($kpm->id) ?? collect())->pluck('total', 'sub_kategori');
                $rowsForKpm = $bnbaAllRowsByKpm->get($kpm->id) ?? collect();
                $invalidSummary = BnbaPenerimaManfaat::collectInvalidIssuesForRows($schema, $rowsForKpm);
            }

            $sipgnStatus = $this->computeSipgnOptionStatuses($kpm, $satuanType, $rowsForKpm);

            $sheetsSummary = [];
            $totalBnba = 0;
            foreach (array_keys($schema['sheets']) as $sheetName) {
                $count = (int) ($countsForKpm[$sheetName] ?? 0);
                $target = (int) ($schema['targets_by_sheet'][$sheetName] ?? 0);
                $isKaderSheet = $satuanType === 'posyandu'
                    && BnbaPenerimaManfaat::detectSubKategoriKind($sheetName) === 'kader';
                $sheetsSummary[] = [
                    'name' => $sheetName,
                    'count' => $count,
                    'target' => $target,
                    'is_kader' => $isKaderSheet,
                ];
                if (!$isKaderSheet) {
                    $totalBnba += $count;
                }
            }

                $kpmLinks = $activeShareLinksByKpm->get($kpm->id) ?? collect();
                $firstLink = $kpmLinks->first();

                return [
                'id' => $kpm->id,
                'uid' => $kpm->uid,
                'nama_kelompok' => $kpm->nama_kelompok,
                'kategori' => $kpm->kategori,
                'kode_identitas' => $kpm->kode_identitas,
                'wilayah' => trim(collect([$kpm->desa_kelurahan, $kpm->kecamatan])->filter()->implode(', ')),
                'satuan_type' => $satuanType,
                'satuan_label' => $schema['satuan_label'],
                'total_penerima' => (int) $kpm->total_penerima,
                'total_bnba' => $totalBnba,
                'sheets' => $sheetsSummary,
                'active_share_links' => $kpmLinks->count(),
                'share_url' => $firstLink ? route('bnba.public-show', ['token' => $firstLink->token]) : null,
                'is_aktif' => (bool) $kpm->is_aktif,
                'invalid_count' => $invalidSummary['invalid_count'],
                'invalid_items' => $invalidSummary['invalid_items'],
                'sipgn_status' => $sipgnStatus,
            ];
        })->values();

        $recentLogs = KpmBnbaShareAccessLog::query()
            ->whereHas('shareLink', fn ($q) => $q->where('unit_sppg_id', $unitSppg->id))
            ->with(['shareLink.kelompok'])
            ->orderByDesc('accessed_at')
            ->orderByDesc('id')
            ->limit(50)
            ->get()
            ->map(fn (KpmBnbaShareAccessLog $log) => [
                'id' => $log->id,
                'kpm_uid' => $log->shareLink?->kelompok?->uid,
                'kpm_nama' => $log->shareLink?->kelompok?->nama_kelompok ?? 'KPM',
                'link_label' => $log->shareLink?->label ?? 'Link BNBA',
                'visitor_name' => $log->visitor_name ?: 'Tamu',
                'action' => $log->action,
                'detail' => $log->detail,
                'ip_address' => $log->ip_address,
                'device' => $log->user_agent,
                'accessed_at' => $log->accessed_at?->format('d-m-Y H:i:s'),
                'accessed_human' => $log->accessed_at?->diffForHumans(),
            ])
            ->values();

        if (empty($unitSppg->token_bnba_hub)) {
            $unitSppg->forceFill([
                'token_bnba_hub' => Str::random(24),
                'bnba_hub_active' => true,
            ])->save();
        }

        return Inertia::render('DataMaster/PenerimaManfaat/BnbaIndex', [
            'unitSppg' => [
                'id' => $unitSppg->id,
                'nama' => $unitSppg->nama_unit ?? $unitSppg->nama ?? 'Unit SPPG',
            ],
            'hubLink' => [
                'url' => route('bnba.public-hub', ['token' => $unitSppg->token_bnba_hub]),
                'is_active' => (bool) $unitSppg->bnba_hub_active,
            ],
            'kpmList' => $kpmList,
            'accessLogs' => $recentLogs,
            'historyDates' => $historyDates,
            'asOfDate' => $asOfDate,
            'filters' => $request->only(['search', 'satuan']),
        ]);
    }

    /**
     * Halaman spreadsheet BNBA untuk 1 KPM (authenticated).
     */
    public function show(Request $request, KelompokPenerimaManfaat $penerima_manfaat): Response
    {
        $user = $request->user();
        $unitSppg = $user->getCachedUnitSppg();

        if (!$unitSppg || (int) $penerima_manfaat->unit_sppg_id !== (int) $unitSppg->id) {
            abort(403, 'Akses ditolak.');
        }

        $asOfDate = $request->filled('tanggal')
            ? MasterHistoryService::normalizeDate($request->input('tanggal'))
            : null;

        $targetKpm = $penerima_manfaat;
        if ($asOfDate) {
            $histKpm = MasterHistoryService::kpmAsOf($unitSppg->id, $asOfDate)
                ->firstWhere('id', $penerima_manfaat->id);
            if ($histKpm) {
                $targetKpm = $histKpm;
            } else {
                $targetKpm->load('rincian');
            }
        } else {
            $targetKpm->load('rincian');
        }

        $satuanType = BnbaPenerimaManfaat::resolveSatuanType($targetKpm->kategori);
        $schema = BnbaPenerimaManfaat::getSchemaForKelompok($targetKpm);

        if ($asOfDate) {
            $rowsBySheet = $this->loadHistoricalRowsBySheet(
                $penerima_manfaat->id,
                array_keys($schema['sheets']),
                $asOfDate
            );
        } else {
            $rowsBySheet = $this->loadRowsBySheet($penerima_manfaat->id, array_keys($schema['sheets']));
        }

        $shareLinks = KpmBnbaShareLink::query()
            ->where('kelompok_penerima_manfaat_id', $penerima_manfaat->id)
            ->orderByDesc('id')
            ->get()
            ->map(fn (KpmBnbaShareLink $link) => $this->formatShareLink($link));

        $flatRowsForSipgn = [];
        foreach ($rowsBySheet as $sName => $sRows) {
            foreach ($sRows as $sr) {
                $d = $sr['data'] ?? [];
                $d['sub_kategori'] = $sName;
                $flatRowsForSipgn[] = $d;
            }
        }
        $sipgnStatus = $this->computeSipgnOptionStatuses($targetKpm, $satuanType, $flatRowsForSipgn);

        return Inertia::render('DataMaster/PenerimaManfaat/BnbaSheet', [
            'kelompok' => [
                'id' => $penerima_manfaat->id,
                'uid' => $penerima_manfaat->uid,
                'nama_kelompok' => $targetKpm->nama_kelompok,
                'kategori' => $targetKpm->kategori,
                'kode_identitas' => $targetKpm->kode_identitas,
                'satuan_type' => $satuanType,
                'satuan_label' => $schema['satuan_label'],
                'total_penerima' => (int) $targetKpm->total_penerima,
                'sipgn_status' => $sipgnStatus,
            ],
            'schema' => $schema,
            'rowsBySheet' => $rowsBySheet,
            'shareLinks' => $shareLinks,
            'asOfDate' => $asOfDate,
            'syncTimestamp' => now()->toIso8601String(),
        ]);
    }

    /**
     * Ambil data lengkap profil KPM + seluruh sheet BNBA untuk keperluan Export Excel / PDF.
     */
    public function exportData(Request $request, KelompokPenerimaManfaat $penerima_manfaat): JsonResponse
    {
        $user = $request->user();
        $unitSppg = $user->getCachedUnitSppg();

        if (!$unitSppg || (int) $penerima_manfaat->unit_sppg_id !== (int) $unitSppg->id) {
            abort(403, 'Akses ditolak.');
        }

        $asOfDate = $request->filled('tanggal')
            ? MasterHistoryService::normalizeDate($request->input('tanggal'))
            : null;

        $targetKpm = $penerima_manfaat;
        if ($asOfDate) {
            $histKpm = MasterHistoryService::kpmAsOf($unitSppg->id, $asOfDate)
                ->firstWhere('id', $penerima_manfaat->id);
            if ($histKpm) {
                $targetKpm = $histKpm;
            } else {
                $targetKpm->load('rincian');
            }
        } else {
            $targetKpm->load('rincian');
        }

        $satuanType = BnbaPenerimaManfaat::resolveSatuanType($targetKpm->kategori);
        $schema = BnbaPenerimaManfaat::getSchemaForKelompok($targetKpm);

        if ($asOfDate) {
            $rowsBySheet = $this->loadHistoricalRowsBySheet(
                $penerima_manfaat->id,
                array_keys($schema['sheets']),
                $asOfDate
            );
        } else {
            $rowsBySheet = $this->loadRowsBySheet($penerima_manfaat->id, array_keys($schema['sheets']));
        }

        return response()->json([
            'unitSppg' => [
                'id' => $unitSppg->id,
                'nama' => $unitSppg->nama_unit ?? $unitSppg->nama ?? 'Unit SPPG',
            ],
            'kelompok' => [
                'uid' => $penerima_manfaat->uid,
                'nama_kelompok' => $targetKpm->nama_kelompok,
                'kategori' => $targetKpm->kategori,
                'satuan_type' => $satuanType,
                'satuan_label' => $schema['satuan_label'],
                'jenis_kepemilikan' => $targetKpm->jenis_kepemilikan,
                'tipe_identitas' => $targetKpm->tipe_identitas,
                'kode_identitas' => $targetKpm->kode_identitas,
                'nama_kepala' => $targetKpm->nama_kepala,
                'telepon_kepala' => $targetKpm->telepon_kepala,
                'email_kepala' => $targetKpm->email_kepala,
                'provinsi' => $targetKpm->provinsi,
                'kabupaten' => $targetKpm->kabupaten,
                'kecamatan' => $targetKpm->kecamatan,
                'desa_kelurahan' => $targetKpm->desa_kelurahan,
                'alamat_lengkap' => $targetKpm->alamat_lengkap,
                'kode_pos' => $targetKpm->kode_pos,
                'latitude' => $targetKpm->latitude,
                'longitude' => $targetKpm->longitude,
                'nama_pic' => $targetKpm->nama_pic,
                'telepon_pic' => $targetKpm->telepon_pic,
                'email_pic' => $targetKpm->email_pic,
                'total_penerima' => (int) $targetKpm->total_penerima,
            ],
            'asOfDate' => $asOfDate,
            'schema' => $schema,
            'rowsBySheet' => $rowsBySheet,
        ]);
    }

    /**
     * Export BNBA langsung ke file template asli SIPGN (XML-level patch: cepat & 100% menjaga proteksi/dropdown/formula asli).
     */
    public function exportSipgn(Request $request, KelompokPenerimaManfaat $penerima_manfaat)
    {
        $user = $request->user();
        $unitSppg = $user->getCachedUnitSppg();

        if (!$unitSppg || (int) $penerima_manfaat->unit_sppg_id !== (int) $unitSppg->id) {
            abort(403, 'Akses ditolak.');
        }

        $templateKey = (string) $request->query('template', 'template-01');
        if (!in_array($templateKey, ['template-01', 'template-02', 'template-03'], true)) {
            abort(422, 'Template SIPGN tidak valid.');
        }

        $scope = (string) $request->query('scope', '');
        if (!in_array($scope, ['student', 'staff', 'posyandu_pm', ''], true)) {
            $scope = '';
        }

        $templatePath = TenantPathResolver::systemTemplatePath("sipgn-{$templateKey}.xlsx");
        if (!$templatePath) {
            abort(404, 'File template SIPGN tidak ditemukan.');
        }

        $asOfDate = $request->filled('tanggal')
            ? MasterHistoryService::normalizeDate($request->input('tanggal'))
            : null;

        $targetKpm = $penerima_manfaat;
        if ($asOfDate) {
            $histKpm = MasterHistoryService::kpmAsOf($unitSppg->id, $asOfDate)
                ->firstWhere('id', $penerima_manfaat->id);
            if ($histKpm) {
                $targetKpm = $histKpm;
            } else {
                $targetKpm->load('rincian');
            }
        } else {
            $targetKpm->load('rincian');
        }

        $satuanType = BnbaPenerimaManfaat::resolveSatuanType($targetKpm->kategori);
        $schema = BnbaPenerimaManfaat::getSchemaForKelompok($targetKpm);
        $sheetNames = array_keys($schema['sheets']);

        $rowsBySheet = $asOfDate
            ? $this->loadHistoricalRowsBySheet($penerima_manfaat->id, $sheetNames, $asOfDate)
            : $this->loadRowsBySheet($penerima_manfaat->id, $sheetNames);

        $categoryCode = $this->resolveSipgnCategoryCode((string) $targetKpm->kategori, $satuanType);

        // Tentukan filter sheet berdasarkan template + scope
        $effectiveScope = $scope !== ''
            ? $scope
            : ($templateKey === 'template-01' ? 'student' : ($templateKey === 'template-03' ? 'posyandu_pm' : 'staff'));

        $exportedRows = [];
        $issues = [];
        $nikValidCount = 0;

        foreach ($sheetNames as $sName) {
            $kind = BnbaPenerimaManfaat::detectSubKategoriKind($sName);
            $sLower = mb_strtolower($sName);
            if (str_contains($sLower, 'satpam') || str_contains($sLower, 'keamanan')) {
                $kind = 'satpam';
            } elseif (str_contains($sLower, 'lainnya') || (str_contains($sLower, 'pendukung') && $kind === 'peserta_didik')) {
                $kind = 'pendukung_lainnya';
            }

            if ($effectiveScope === 'student' && $kind !== 'peserta_didik') {
                continue;
            }
            if ($effectiveScope === 'staff' && !in_array($kind, ['guru', 'tenaga_kependidikan', 'satpam', 'pendukung_lainnya', 'kader'], true)) {
                continue;
            }
            if ($effectiveScope === 'posyandu_pm' && !in_array($kind, ['bumil', 'busui', 'balita'], true)) {
                continue;
            }

            $subLabel = $this->resolveSipgnSubCategoryLabel($sName, $kind, $categoryCode, $templateKey);

            foreach ($rowsBySheet[$sName] ?? [] as $rowIdx => $r) {
                $d = $r['data'] ?? [];
                $hasAny = false;
                foreach ($d as $v) {
                    if (trim((string) $v) !== '') {
                        $hasAny = true;
                        break;
                    }
                }
                if (!$hasAny) {
                    continue;
                }

                $namaVal = trim((string) ($d['nama'] ?? ''));
                $tglVal = trim((string) ($d['tanggal_lahir'] ?? ''));
                $dobSerial = $this->ddMmYyyyToExcelSerial($tglVal);
                $genderVal = strtoupper(trim((string) ($d['jenis_kelamin'] ?? '')));
                $nikVal = preg_replace('/\D+/', '', trim((string) ($d['nik'] ?? '')));
                $nisnVal = preg_replace('/\D+/', '', trim((string) ($d['nisn'] ?? '')));

                if (strlen($nikVal) === 16) {
                    $nikValidCount++;
                }

                $rowProblems = [];
                if ($namaVal === '') {
                    $rowProblems[] = 'Nama wajib diisi';
                }
                if ($dobSerial === null) {
                    $rowProblems[] = 'Tanggal lahir wajib format DD-MM-YYYY';
                }
                if (!in_array($genderVal, ['L', 'P'], true)) {
                    $rowProblems[] = 'Gender wajib L atau P';
                }
                if ($subLabel === '') {
                    $rowProblems[] = 'Sub-kategori tidak cocok dengan daftar SIPGN';
                }

                if ($templateKey === 'template-01') {
                    if ($nisnVal === '') {
                        $rowProblems[] = 'NISN / Student-ID kosong (wajib untuk Template 01)';
                    } elseif (!in_array(strlen($nisnVal), [10, 18], true)) {
                        $rowProblems[] = 'NISN harus 10 digit atau Student-ID 18 digit';
                    }
                } elseif ($templateKey === 'template-02') {
                    if (strlen($nikVal) !== 16) {
                        $rowProblems[] = 'NIK wajib 16 digit angka (wajib untuk Template 02)';
                    }
                }

                if (!empty($rowProblems)) {
                    $issues[] = [
                        'sheet' => $sName,
                        'row_no' => $rowIdx + 1,
                        'nama' => $namaVal !== '' ? $namaVal : '(Tanpa Nama)',
                        'problems' => $rowProblems,
                    ];
                }

                $exportedRows[] = [
                    'subLabel' => $subLabel,
                    'data' => $d,
                ];
            }
        }

        if ($request->boolean('check')) {
            if (count($exportedRows) === 0) {
                return response()->json([
                    'ok' => false,
                    'message' => 'Belum ada data BNBA pada kategori yang sesuai untuk template ini.',
                    'total_rows' => 0,
                    'issue_count' => 0,
                    'issues' => [],
                    'suggested_template' => null,
                    'suggested_scope' => null,
                    'suggested_label' => null,
                ]);
            }

            if (!empty($issues)) {
                $suggestedTemplate = null;
                $suggestedScope = null;
                $suggestedLabel = null;

                // Jika Template 01 gagal karena NISN kosong/tidak valid tetapi NIK valid tersedia, tawarkan Template 02 (berbasis NIK)
                if ($templateKey === 'template-01' && $nikValidCount === count($exportedRows)) {
                    $suggestedTemplate = 'template-02';
                    $suggestedScope = 'student';
                    $suggestedLabel = 'Gunakan Template 02 — Peserta Didik (Berbasis NIK)';
                }

                return response()->json([
                    'ok' => false,
                    'message' => count($issues) . ' dari ' . count($exportedRows) . ' baris belum memenuhi syarat wajib template ' . strtoupper($templateKey) . '.',
                    'total_rows' => count($exportedRows),
                    'issue_count' => count($issues),
                    'issues' => array_slice($issues, 0, 20),
                    'suggested_template' => $suggestedTemplate,
                    'suggested_scope' => $suggestedScope,
                    'suggested_label' => $suggestedLabel,
                ]);
            }

            return response()->json([
                'ok' => true,
                'total_rows' => count($exportedRows),
            ]);
        }

        // Salin template asli ke file sementara & patch hanya cell input di xl/worksheets/sheet1.xml
        $baseTmp = tempnam(sys_get_temp_dir(), 'sipgn_');
        $tmpFile = $baseTmp . '.xlsx';
        @unlink($baseTmp);
        copy($templatePath, $tmpFile);

        $zip = new \ZipArchive();
        if ($zip->open($tmpFile) !== true) {
            @unlink($tmpFile);
            abort(500, 'Gagal membuka template SIPGN.');
        }

        $xml = $zip->getFromName('xl/worksheets/sheet1.xml');
        if ($xml === false) {
            $zip->close();
            @unlink($tmpFile);
            abort(500, 'Struktur template SIPGN tidak valid.');
        }

        // Ambil default style id tiap kolom (1..8) dari <cols>
        $colStyles = [];
        if (preg_match_all('/<col\b[^>]*>/', $xml, $colMatches)) {
            foreach ($colMatches[0] as $colTag) {
                if (
                    preg_match('/min="(\d+)"/', $colTag, $mMin)
                    && preg_match('/max="(\d+)"/', $colTag, $mMax)
                    && preg_match('/style="(\d+)"/', $colTag, $mStyle)
                ) {
                    $min = (int) $mMin[1];
                    $max = (int) $mMax[1];
                    for ($c = $min; $c <= min($max, 11); $c++) {
                        $colStyles[$c] = $mStyle[1];
                    }
                }
            }
        }

        $targetCols = match ($templateKey) {
            'template-01' => ['A' => 1, 'B' => 2, 'C' => 3, 'D' => 4, 'E' => 5, 'F' => 6, 'G' => 7, 'H' => 8],
            'template-02' => ['A' => 1, 'B' => 2, 'C' => 3, 'E' => 5, 'F' => 6, 'G' => 7, 'H' => 8],
            default => ['A' => 1, 'B' => 2, 'C' => 3, 'G' => 7, 'H' => 8],
        };

        $searchCursor = 0;
        foreach ($exportedRows as $idx => $item) {
            $rNum = $idx + 3;
            $d = $item['data'];
            $namaUpper = mb_strtoupper(trim((string) ($d['nama'] ?? '')));
            $dobSerial = $this->ddMmYyyyToExcelSerial((string) ($d['tanggal_lahir'] ?? ''));
            $gender = strtoupper(trim((string) ($d['jenis_kelamin'] ?? '')));
            $gender = in_array($gender, ['L', 'P'], true) ? $gender : '';
            $nikVal = trim((string) ($d['nik'] ?? ''));
            $nisnVal = trim((string) ($d['nisn'] ?? ''));

            $typeVal = '';
            $identityCodeVal = '';
            if ($templateKey === 'template-01') {
                if ($nisnVal !== '') {
                    $typeVal = strlen($nisnVal) >= 15 ? 'student-id' : 'nisn';
                    $identityCodeVal = $nisnVal;
                }
            } elseif ($templateKey === 'template-02') {
                if ($nikVal !== '') {
                    $typeVal = 'nik';
                    $identityCodeVal = $nikVal;
                }
            }

            $cellValues = [
                'A' => ['type' => 'str', 'val' => $namaUpper],
                'B' => $dobSerial !== null
                    ? ['type' => 'num', 'val' => (string) $dobSerial]
                    : ['type' => 'str', 'val' => trim((string) ($d['tanggal_lahir'] ?? ''))],
                'C' => ['type' => 'str', 'val' => $gender],
                'D' => ['type' => 'str', 'val' => $nikVal],
                'E' => ['type' => 'str', 'val' => $typeVal],
                'F' => ['type' => 'str', 'val' => $identityCodeVal],
                'G' => ['type' => 'str', 'val' => $categoryCode],
                'H' => ['type' => 'str', 'val' => $item['subLabel']],
            ];

            $rowNeedle = '<row r="' . $rNum . '"';
            $rowStart = strpos($xml, $rowNeedle, $searchCursor);
            if ($rowStart === false) {
                $rowStart = strpos($xml, $rowNeedle);
            }

            if ($rowStart !== false) {
                $openEnd = strpos($xml, '>', $rowStart);
                if ($openEnd !== false) {
                    $isRowSelfClosing = $xml[$openEnd - 1] === '/';
                    $rowClosePos = $isRowSelfClosing ? false : strpos($xml, '</row>', $openEnd);
                    if ($isRowSelfClosing || $rowClosePos !== false) {
                        $rowOpen = $isRowSelfClosing
                            ? substr($xml, $rowStart, $openEnd - $rowStart - 1) . '>'
                            : substr($xml, $rowStart, $openEnd - $rowStart + 1);
                        $rowInner = $isRowSelfClosing
                            ? ''
                            : substr($xml, $openEnd + 1, $rowClosePos - $openEnd - 1);
                        $rowLen = $isRowSelfClosing
                            ? ($openEnd + 1) - $rowStart
                            : ($rowClosePos + 6) - $rowStart;

                        // Kumpulkan seluruh <c> yang sudah ada di baris ini berdasarkan nomor kolom agar urutan kolom selalu valid (A, B, C, D, ...)
                        $cellsByColNum = [];
                        if ($rowInner !== '' && preg_match_all('~<c\b[^/>]*\br="([A-Z]+)\d+"[^/>]*(?:\/>|>.*?</c>)~s', $rowInner, $cellMatches)) {
                            foreach ($cellMatches[0] as $cIdx => $cXml) {
                                $colLetters = $cellMatches[1][$cIdx];
                                $cNum = 0;
                                for ($k = 0; $k < strlen($colLetters); $k++) {
                                    $cNum = $cNum * 26 + (ord($colLetters[$k]) - 64);
                                }
                                $cellsByColNum[$cNum] = $cXml;
                            }
                        }

                        foreach ($targetCols as $colLetter => $colNum) {
                            $styleId = $colStyles[$colNum] ?? null;
                            $existingCellXml = $cellsByColNum[$colNum] ?? '';
                            if ($existingCellXml !== '' && preg_match('/\bs="(\d+)"/', $existingCellXml, $mS)) {
                                $styleId = $mS[1];
                            }

                            $sAttr = $styleId !== null ? ' s="' . $styleId . '"' : '';
                            $cv = $cellValues[$colLetter];
                            if ($cv['val'] === '') {
                                if ($styleId !== null) {
                                    $cellsByColNum[$colNum] = '<c r="' . $colLetter . $rNum . '"' . $sAttr . '/>';
                                } else {
                                    unset($cellsByColNum[$colNum]);
                                }
                            } elseif ($cv['type'] === 'num') {
                                $cellsByColNum[$colNum] = '<c r="' . $colLetter . $rNum . '"' . $sAttr . '><v>' . $cv['val'] . '</v></c>';
                            } else {
                                $escaped = htmlspecialchars($cv['val'], ENT_XML1 | ENT_QUOTES, 'UTF-8');
                                $cellsByColNum[$colNum] = '<c r="' . $colLetter . $rNum . '"' . $sAttr . ' t="inlineStr"><is><t>' . $escaped . '</t></is></c>';
                            }
                        }

                        ksort($cellsByColNum);
                        $newRowXml = $rowOpen . implode('', $cellsByColNum) . '</row>';
                        $xml = substr_replace($xml, $newRowXml, $rowStart, $rowLen);
                        $searchCursor = $rowStart + strlen($newRowXml);
                        continue;
                    }
                }
            }

            // Jika baris > 10000 (belum ada di template), sisipkan sebelum </sheetData>
            $builtCells = '';
            foreach ($targetCols as $colLetter => $colNum) {
                $styleId = $colStyles[$colNum] ?? null;
                $sAttr = $styleId !== null ? ' s="' . $styleId . '"' : '';
                $cv = $cellValues[$colLetter];
                if ($cv['val'] === '') {
                    continue;
                }
                if ($cv['type'] === 'num') {
                    $builtCells .= '<c r="' . $colLetter . $rNum . '"' . $sAttr . '><v>' . $cv['val'] . '</v></c>';
                } else {
                    $escaped = htmlspecialchars($cv['val'], ENT_XML1 | ENT_QUOTES, 'UTF-8');
                    $builtCells .= '<c r="' . $colLetter . $rNum . '"' . $sAttr . ' t="inlineStr"><is><t>' . $escaped . '</t></is></c>';
                }
            }
            $newRowXml = '<row r="' . $rNum . '" spans="1:26">' . $builtCells . '</row>';
            $xml = str_replace('</sheetData>', $newRowXml . '</sheetData>', $xml);
        }

        $zip->addFromString('xl/worksheets/sheet1.xml', $xml);
        $zip->close();

        $safeName = preg_replace('/[\\\\\\/\\:\\*\\?\\"\\<\\>\\|]+/', ' ', (string) $targetKpm->nama_kelompok);
        $safeName = trim(preg_replace('/\s+/', ' ', (string) $safeName)) ?: 'KPM';
        $filename = "Import BNBA {$safeName}.xlsx";

        return response()->download($tmpFile, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }

    private function ddMmYyyyToExcelSerial(string $raw): ?int
    {
        if (!preg_match('~^(\d{2})[-/](\d{2})[-/](\d{4})$~', trim($raw), $m)) {
            return null;
        }
        $day = (int) $m[1];
        $month = (int) $m[2];
        $year = (int) $m[3];
        if (!checkdate($month, $day, $year)) {
            return null;
        }
        $ts = gmmktime(0, 0, 0, $month, $day, $year);
        return (int) floor($ts / 86400) + 25569;
    }

    private function computeSipgnOptionStatuses(KelompokPenerimaManfaat $kpm, string $satuanType, iterable $rows): array
    {
        $categoryCode = $this->resolveSipgnCategoryCode((string) $kpm->kategori, $satuanType);
        $options = $satuanType === 'posyandu'
            ? [
                't3-pm' => ['template' => 'template-03', 'scope' => 'posyandu_pm'],
                't2-staff' => ['template' => 'template-02', 'scope' => 'staff'],
            ]
            : [
                't1-student' => ['template' => 'template-01', 'scope' => 'student'],
                't2-student' => ['template' => 'template-02', 'scope' => 'student'],
                't2-staff' => ['template' => 'template-02', 'scope' => 'staff'],
            ];

        $stats = [];
        foreach ($options as $id => $cfg) {
            $stats[$id] = ['total' => 0, 'issues' => 0, 'status' => 'empty'];
        }

        foreach ($rows as $row) {
            $arr = is_array($row) ? $row : $row->toArray();
            $sName = (string) ($arr['sub_kategori'] ?? '');
            if ($sName === '') {
                continue;
            }
            $hasAny = false;
            foreach (['nik', 'nisn', 'nip', 'nama', 'tanggal_lahir', 'jenis_kelamin'] as $fKey) {
                if (trim((string) ($arr[$fKey] ?? '')) !== '') {
                    $hasAny = true;
                    break;
                }
            }
            if (!$hasAny) {
                continue;
            }

            $kind = BnbaPenerimaManfaat::detectSubKategoriKind($sName);
            $sLower = mb_strtolower($sName);
            if (str_contains($sLower, 'satpam') || str_contains($sLower, 'keamanan')) {
                $kind = 'satpam';
            } elseif (str_contains($sLower, 'lainnya') || (str_contains($sLower, 'pendukung') && $kind === 'peserta_didik')) {
                $kind = 'pendukung_lainnya';
            }

            $namaVal = trim((string) ($arr['nama'] ?? ''));
            $dobSerial = $this->ddMmYyyyToExcelSerial((string) ($arr['tanggal_lahir'] ?? ''));
            $genderVal = strtoupper(trim((string) ($arr['jenis_kelamin'] ?? '')));
            $nikVal = preg_replace('/\D+/', '', trim((string) ($arr['nik'] ?? '')));
            $nisnVal = preg_replace('/\D+/', '', trim((string) ($arr['nisn'] ?? '')));
            $baseBad = ($namaVal === '' || $dobSerial === null || !in_array($genderVal, ['L', 'P'], true));

            foreach ($options as $id => $cfg) {
                $scope = $cfg['scope'];
                if ($scope === 'student' && $kind !== 'peserta_didik') {
                    continue;
                }
                if ($scope === 'staff' && !in_array($kind, ['guru', 'tenaga_kependidikan', 'satpam', 'pendukung_lainnya', 'kader'], true)) {
                    continue;
                }
                if ($scope === 'posyandu_pm' && !in_array($kind, ['bumil', 'busui', 'balita'], true)) {
                    continue;
                }

                $stats[$id]['total']++;
                $subLabel = $this->resolveSipgnSubCategoryLabel($sName, $kind, $categoryCode, $cfg['template']);
                $hasIssue = $baseBad || $subLabel === '';
                if (!$hasIssue) {
                    if ($cfg['template'] === 'template-01' && !in_array(strlen($nisnVal), [10, 18], true)) {
                        $hasIssue = true;
                    } elseif ($cfg['template'] === 'template-02' && strlen($nikVal) !== 16) {
                        $hasIssue = true;
                    }
                }
                if ($hasIssue) {
                    $stats[$id]['issues']++;
                }
            }
        }

        foreach ($stats as $id => $st) {
            if ($st['total'] === 0) {
                $stats[$id]['status'] = 'empty';
            } elseif ($st['issues'] > 0) {
                $stats[$id]['status'] = 'invalid';
            } else {
                $stats[$id]['status'] = 'ready';
            }
        }

        return $stats;
    }

    private function resolveSipgnCategoryCode(string $kategori, string $satuanType): string
    {
        $raw = strtoupper(trim($kategori));
        if ($satuanType === 'posyandu' || str_contains($raw, 'POSYANDU') || $raw === 'POS') {
            return 'POS';
        }
        $codes = ['PAUD', 'TK', 'RA', 'SD', 'MI', 'SMP', 'MTS', 'SMA', 'MA', 'SMK', 'MAK', 'SLB', 'PES', 'PKBM', 'SEM'];
        foreach ($codes as $code) {
            if ($raw === $code || str_contains($raw, $code)) {
                return $code;
            }
        }
        if (str_contains($raw, 'PESANTREN') || str_contains($raw, 'PONDOK')) {
            return 'PES';
        }
        if (str_contains($raw, 'SEMINARI')) {
            return 'SEM';
        }
        return 'SD';
    }

    private function resolveSipgnSubCategoryLabel(string $sheetName, string $kind, string $categoryCode, string $templateKey): string
    {
        if ($kind === 'peserta_didik') {
            if (preg_match('/\b(\d{1,2})\b/', $sheetName, $m)) {
                return "{$categoryCode} - Kelas " . (int) $m[1];
            }
            if ($categoryCode === 'PES') {
                return 'PES - Santri';
            }
            return "{$categoryCode} - Pelajar";
        }

        if (in_array($kind, ['bumil', 'busui', 'balita'], true)) {
            $posRole = match ($kind) {
                'bumil' => 'Ibu Hamil',
                'busui' => 'Ibu Menyusui',
                default => 'Balita',
            };
            return "POS - {$posRole}";
        }

        $role = match ($kind) {
            'guru' => 'Pendukung - Guru',
            'tenaga_kependidikan' => 'Pendukung - Tenaga Kependidikan',
            'satpam' => 'Pendukung - Satpam',
            default => 'Pendukung - Lainnya',
        };
        return "{$categoryCode} - {$role}";
    }

    /**
     * Bulk upsert baris BNBA (authenticated).
     */
    public function bulkUpsert(Request $request, KelompokPenerimaManfaat $penerima_manfaat): JsonResponse
    {
        $user = $request->user();
        $unitSppg = $user->getCachedUnitSppg();

        if (!$unitSppg || (int) $penerima_manfaat->unit_sppg_id !== (int) $unitSppg->id) {
            return response()->json(['message' => 'Akses ditolak.'], 403);
        }

        return $this->performBulkUpsert(
            $request,
            $penerima_manfaat,
            $user->name ?? 'Admin SPPG',
            null
        );
    }

    /**
     * Hapus baris BNBA (authenticated).
     */
    public function destroyRows(Request $request, KelompokPenerimaManfaat $penerima_manfaat): JsonResponse
    {
        $user = $request->user();
        $unitSppg = $user->getCachedUnitSppg();

        if (!$unitSppg || (int) $penerima_manfaat->unit_sppg_id !== (int) $unitSppg->id) {
            return response()->json(['message' => 'Akses ditolak.'], 403);
        }

        return $this->performDestroyRows($request, $penerima_manfaat, null);
    }

    /**
     * Delta polling perubahan terbaru (authenticated).
     */
    public function changes(Request $request, KelompokPenerimaManfaat $penerima_manfaat): JsonResponse
    {
        $user = $request->user();
        $unitSppg = $user->getCachedUnitSppg();

        if (!$unitSppg || (int) $penerima_manfaat->unit_sppg_id !== (int) $unitSppg->id) {
            return response()->json(['message' => 'Akses ditolak.'], 403);
        }

        return $this->performChanges(
            $request,
            $penerima_manfaat,
            null,
            false,
            $user->name ?? 'Admin SPPG'
        );
    }

    /**
     * Buat share link baru untuk KPM.
     */
    public function storeShareLink(Request $request, KelompokPenerimaManfaat $penerima_manfaat): JsonResponse
    {
        $user = $request->user();
        $unitSppg = $user->getCachedUnitSppg();

        if (!$unitSppg || (int) $penerima_manfaat->unit_sppg_id !== (int) $unitSppg->id) {
            return response()->json(['message' => 'Akses ditolak.'], 403);
        }

        $validated = $request->validate([
            'label' => ['nullable', 'string', 'max:120'],
            'permission' => ['required', 'in:view,edit_only,edit_delete,full'],
            'sub_kategori_scopes' => ['nullable', 'array'],
            'sub_kategori_scopes.*' => ['string', 'max:80'],
            'mask_nik' => ['boolean'],
            'require_pin' => ['boolean'],
            'expires_at' => ['nullable', 'date'],
        ]);

        $scopes = array_values(array_filter(array_map('trim', $validated['sub_kategori_scopes'] ?? [])));

        $link = KpmBnbaShareLink::create([
            'unit_sppg_id' => $unitSppg->id,
            'kelompok_penerima_manfaat_id' => $penerima_manfaat->id,
            'label' => $validated['label'] ?: 'PIC ' . $penerima_manfaat->nama_kelompok,
            'permission' => $validated['permission'],
            'sub_kategori_scope' => empty($scopes) ? null : json_encode($scopes),
            'mask_nik' => (bool) ($validated['mask_nik'] ?? false),
            'require_pin' => (bool) ($validated['require_pin'] ?? true),
            'is_active' => true,
            'expires_at' => !empty($validated['expires_at']) ? Carbon::parse($validated['expires_at'])->endOfDay() : null,
            'created_by' => $user->id,
        ]);

        return response()->json([
            'link' => $this->formatShareLink($link),
        ], 201);
    }

    /**
     * Perbarui pengaturan share link.
     */
    public function updateShareLink(
        Request $request,
        KelompokPenerimaManfaat $penerima_manfaat,
        KpmBnbaShareLink $shareLink
    ): JsonResponse {
        $user = $request->user();
        $unitSppg = $user->getCachedUnitSppg();

        if (
            !$unitSppg
            || (int) $penerima_manfaat->unit_sppg_id !== (int) $unitSppg->id
            || (int) $shareLink->kelompok_penerima_manfaat_id !== (int) $penerima_manfaat->id
        ) {
            return response()->json(['message' => 'Akses ditolak.'], 403);
        }

        $validated = $request->validate([
            'label' => ['sometimes', 'nullable', 'string', 'max:120'],
            'permission' => ['sometimes', 'in:view,edit_only,edit_delete,full'],
            'sub_kategori_scopes' => ['sometimes', 'nullable', 'array'],
            'sub_kategori_scopes.*' => ['string', 'max:80'],
            'mask_nik' => ['sometimes', 'boolean'],
            'require_pin' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
            'expires_at' => ['sometimes', 'nullable', 'date'],
        ]);

        if (array_key_exists('expires_at', $validated)) {
            $validated['expires_at'] = !empty($validated['expires_at'])
                ? Carbon::parse($validated['expires_at'])->endOfDay()
                : null;
        }
        if (array_key_exists('sub_kategori_scopes', $validated)) {
            $scopes = array_values(array_filter(array_map('trim', $validated['sub_kategori_scopes'] ?? [])));
            $validated['sub_kategori_scope'] = empty($scopes) ? null : json_encode($scopes);
            unset($validated['sub_kategori_scopes']);
        }

        $shareLink->update($validated);

        return response()->json([
            'link' => $this->formatShareLink($shareLink->fresh()),
        ]);
    }

    /**
     * Reset/Regenerate token share link.
     */
    public function regenerateShareLink(
        Request $request,
        KelompokPenerimaManfaat $penerima_manfaat,
        KpmBnbaShareLink $shareLink
    ): JsonResponse {
        $user = $request->user();
        $unitSppg = $user->getCachedUnitSppg();

        if (
            !$unitSppg
            || (int) $penerima_manfaat->unit_sppg_id !== (int) $unitSppg->id
            || (int) $shareLink->kelompok_penerima_manfaat_id !== (int) $penerima_manfaat->id
        ) {
            return response()->json(['message' => 'Akses ditolak.'], 403);
        }

        $shareLink->update([
            'token' => Str::random(24),
        ]);

        return response()->json([
            'link' => $this->formatShareLink($shareLink->fresh()),
        ]);
    }

    /**
     * Hapus share link.
     */
    public function destroyShareLink(
        Request $request,
        KelompokPenerimaManfaat $penerima_manfaat,
        KpmBnbaShareLink $shareLink
    ): JsonResponse {
        $user = $request->user();
        $unitSppg = $user->getCachedUnitSppg();

        if (
            !$unitSppg
            || (int) $penerima_manfaat->unit_sppg_id !== (int) $unitSppg->id
            || (int) $shareLink->kelompok_penerima_manfaat_id !== (int) $penerima_manfaat->id
        ) {
            return response()->json(['message' => 'Akses ditolak.'], 403);
        }

        $shareLink->delete();

        return response()->json(['deleted' => true]);
    }

    public function toggleHubLink(Request $request): JsonResponse
    {
        $user = $request->user();
        $unitSppg = $user->getCachedUnitSppg();
        if (!$unitSppg) {
            return response()->json(['message' => 'Unit SPPG tidak ditemukan.'], 403);
        }

        $unitSppg->forceFill([
            'token_bnba_hub' => $unitSppg->token_bnba_hub ?: Str::random(24),
            'bnba_hub_active' => !$unitSppg->bnba_hub_active,
        ])->save();

        return response()->json([
            'hubLink' => [
                'url' => route('bnba.public-hub', ['token' => $unitSppg->token_bnba_hub]),
                'is_active' => (bool) $unitSppg->bnba_hub_active,
            ],
        ]);
    }

    public function regenerateHubToken(Request $request): JsonResponse
    {
        $user = $request->user();
        $unitSppg = $user->getCachedUnitSppg();
        if (!$unitSppg) {
            return response()->json(['message' => 'Unit SPPG tidak ditemukan.'], 403);
        }

        $unitSppg->forceFill([
            'token_bnba_hub' => Str::random(24),
            'bnba_hub_active' => true,
        ])->save();

        return response()->json([
            'hubLink' => [
                'url' => route('bnba.public-hub', ['token' => $unitSppg->token_bnba_hub]),
                'is_active' => true,
            ],
        ]);
    }

    /**
     * Buat atau atur link akses publik BNBA secara massal untuk banyak KPM sekaligus.
     */
    public function bulkShareLinks(Request $request): JsonResponse
    {
        $user = $request->user();
        $unitSppg = $user->getCachedUnitSppg();
        if (!$unitSppg) {
            return response()->json(['message' => 'Unit SPPG tidak ditemukan.'], 403);
        }

        $validated = $request->validate([
            'action' => 'required|in:create_missing,create_all,update_existing,activate,deactivate,delete',
            'kpm_uids' => 'required|array|min:1',
            'kpm_uids.*' => 'string',
            'label_mode' => 'nullable|in:pic,custom',
            'label' => 'nullable|string|max:120',
            'permission' => 'nullable|in:view,edit_only,edit_delete,full',
            'mask_nik' => 'nullable|boolean',
            'require_pin' => 'nullable|boolean',
            'expires_at' => 'nullable|date',
        ]);

        $kpmList = KelompokPenerimaManfaat::query()
            ->where('unit_sppg_id', $unitSppg->id)
            ->whereIn('uid', $validated['kpm_uids'])
            ->get();

        if ($kpmList->isEmpty()) {
            return response()->json(['message' => 'Tidak ada KPM valid yang dipilih.'], 422);
        }

        $action = $validated['action'];
        $permission = $validated['permission'] ?? 'full';
        $maskNik = $permission === 'view' ? (bool) ($validated['mask_nik'] ?? false) : false;
        $requirePin = (bool) ($validated['require_pin'] ?? true);
        $expiresAt = !empty($validated['expires_at'])
            ? Carbon::parse($validated['expires_at'])->endOfDay()
            : null;
        $labelMode = $validated['label_mode'] ?? 'pic';
        $customLabel = trim((string) ($validated['label'] ?? ''));

        $affectedKpm = 0;
        $affectedLinks = 0;

        DB::transaction(function () use (
            $kpmList,
            $unitSppg,
            $user,
            $action,
            $permission,
            $maskNik,
            $requirePin,
            $expiresAt,
            $labelMode,
            $customLabel,
            &$affectedKpm,
            &$affectedLinks
        ) {
            foreach ($kpmList as $kpm) {
                $existingLinks = KpmBnbaShareLink::query()
                    ->where('kelompok_penerima_manfaat_id', $kpm->id)
                    ->get();

                if ($action === 'create_missing' && $existingLinks->isNotEmpty()) {
                    continue;
                }

                if ($action === 'create_missing' || $action === 'create_all') {
                    $label = $labelMode === 'custom' && $customLabel !== ''
                        ? $customLabel
                        : ('PIC ' . $kpm->nama_kelompok);

                    KpmBnbaShareLink::create([
                        'unit_sppg_id' => $unitSppg->id,
                        'kelompok_penerima_manfaat_id' => $kpm->id,
                        'token' => Str::random(24),
                        'label' => $label,
                        'permission' => $permission,
                        'sub_kategori_scopes' => [],
                        'mask_nik' => $maskNik,
                        'require_pin' => $requirePin,
                        'is_active' => true,
                        'expires_at' => $expiresAt,
                        'created_by' => $user->id,
                    ]);
                    $affectedKpm++;
                    $affectedLinks++;
                    continue;
                }

                if ($existingLinks->isEmpty()) {
                    continue;
                }

                $kpmTouched = false;
                foreach ($existingLinks as $link) {
                    Cache::forget("bnba_public_config_{$link->token}");
                    if ($action === 'delete') {
                        $link->delete();
                    } elseif ($action === 'activate') {
                        $link->update(['is_active' => true]);
                    } elseif ($action === 'deactivate') {
                        $link->update(['is_active' => false]);
                    } elseif ($action === 'update_existing') {
                        $updateData = [
                            'permission' => $permission,
                            'mask_nik' => $maskNik,
                            'require_pin' => $requirePin,
                            'expires_at' => $expiresAt,
                        ];
                        if ($labelMode === 'custom' && $customLabel !== '') {
                            $updateData['label'] = $customLabel;
                        } elseif ($labelMode === 'pic') {
                            $updateData['label'] = 'PIC ' . $kpm->nama_kelompok;
                        }
                        $link->update($updateData);
                    }
                    $affectedLinks++;
                    $kpmTouched = true;
                }
                if ($kpmTouched) {
                    $affectedKpm++;
                }
            }
        });

        $msgMap = [
            'create_missing' => "Berhasil membuat {$affectedLinks} link baru untuk {$affectedKpm} KPM.",
            'create_all' => "Berhasil membuat {$affectedLinks} link baru untuk {$affectedKpm} KPM.",
            'update_existing' => "Berhasil memperbarui {$affectedLinks} link pada {$affectedKpm} KPM.",
            'activate' => "Berhasil mengaktifkan {$affectedLinks} link pada {$affectedKpm} KPM.",
            'deactivate' => "Berhasil mematikan {$affectedLinks} link pada {$affectedKpm} KPM.",
            'delete' => "Berhasil menghapus {$affectedLinks} link pada {$affectedKpm} KPM.",
        ];

        return response()->json([
            'message' => $msgMap[$action] ?? 'Operasi massal selesai.',
            'affected_kpm' => $affectedKpm,
            'affected_links' => $affectedLinks,
        ]);
    }

    public function publicHub(Request $request, string $token)
    {
        $unitSppg = UnitSppg::query()
            ->where('token_bnba_hub', $token)
            ->first();

        if (!$unitSppg) {
            return Inertia::render('DataMaster/PenerimaManfaat/BnbaPublicHub', [
                'invalidReason' => 'Link Induk BNBA tidak ditemukan atau sudah tidak berlaku.',
            ]);
        }

        if (!$unitSppg->bnba_hub_active) {
            return Inertia::render('DataMaster/PenerimaManfaat/BnbaPublicHub', [
                'invalidReason' => 'Link Induk BNBA saat ini sedang dinonaktifkan oleh admin.',
            ]);
        }

        $activeLinks = KpmBnbaShareLink::query()
            ->withoutGlobalScopes()
            ->where('unit_sppg_id', $unitSppg->id)
            ->where('is_active', true)
            ->where(function ($q) {
                $q->whereNull('expires_at')
                    ->orWhere('expires_at', '>', now());
            })
            ->with('kelompok')
            ->orderByDesc('id')
            ->get()
            ->filter(fn (KpmBnbaShareLink $l) => $l->kelompok && $l->kelompok->is_aktif && $l->isValid());

        $grouped = $activeLinks->groupBy('kelompok_penerima_manfaat_id')->sortKeys();

        $kpmItems = $grouped->map(function ($linksForKpm) {
            $kpm = $linksForKpm->first()->kelompok;
            return [
                'uid' => $kpm->uid,
                'nama_kelompok' => $kpm->nama_kelompok,
                'kategori' => $kpm->kategori,
                'wilayah' => trim(collect([$kpm->desa_kelurahan, $kpm->kecamatan])->filter()->implode(', ')),
                'links' => $linksForKpm->map(function (KpmBnbaShareLink $l) {
                    $scopes = $l->getAllowedSheets();
                    return [
                        'uid' => $l->uid,
                        'label' => $l->label ?: ('PIC ' . $l->kelompok->nama_kelompok),
                        'url' => route('bnba.public-show', ['token' => $l->token]),
                        'permission' => $l->permission,
                        'scope_text' => $scopes ? implode(', ', $scopes) : 'Semua Sheet',
                        'expires_at' => $l->expires_at?->format('d-m-Y'),
                    ];
                })->values()->all(),
            ];
        })->values()->all();

        return Inertia::render('DataMaster/PenerimaManfaat/BnbaPublicHub', [
            'invalidReason' => null,
            'unitSppg' => [
                'nama' => $unitSppg->nama_unit ?? $unitSppg->nama ?? 'Unit SPPG',
            ],
            'kpmItems' => $kpmItems,
        ])->toResponse($request)->header('X-Robots-Tag', 'noindex, nofollow');
    }

    // =========================================================================
    // PUBLIC GUEST ACCESS VIA SHARE TOKEN (TANPA LOGIN)
    // =========================================================================

    public function publicShow(Request $request, string $token)
    {
        $link = KpmBnbaShareLink::query()
            ->withoutGlobalScopes()
            ->where('token', $token)
            ->with(['kelompok.unitSppg'])
            ->first();

        if (!$link || !$link->kelompok) {
            return Inertia::render('DataMaster/PenerimaManfaat/BnbaPublicSheet', [
                'invalidReason' => 'Link BNBA tidak ditemukan atau sudah dihapus.',
            ])->toResponse($request)->header('X-Robots-Tag', 'noindex, nofollow');
        }

        if (!$link->isValid()) {
            return Inertia::render('DataMaster/PenerimaManfaat/BnbaPublicSheet', [
                'invalidReason' => 'Link BNBA ini sudah dinonaktifkan atau melewati batas waktu akses.',
            ])->toResponse($request)->header('X-Robots-Tag', 'noindex, nofollow');
        }

        $kpm = $link->kelompok;
        $satuanType = BnbaPenerimaManfaat::resolveSatuanType($kpm->kategori);
        $pinLabel = $satuanType === 'posyandu' ? 'Kode TPK' : 'NPSN';

        if (!$this->isLinkPinUnlocked($request, $link)) {
            return Inertia::render('DataMaster/PenerimaManfaat/BnbaPublicSheet', [
                'invalidReason' => null,
                'pinRequired' => true,
                'pinLabel' => $pinLabel,
                'token' => $link->token,
                'shareConfig' => [
                    'label' => $link->label,
                    'expires_at' => $link->expires_at?->toIso8601String(),
                ],
                'kelompok' => [
                    'uid' => $kpm->uid,
                    'nama_kelompok' => $kpm->nama_kelompok,
                    'kategori' => $kpm->kategori,
                    'satuan_type' => $satuanType,
                    'satuan_label' => $satuanType === 'posyandu' ? 'Satuan Posyandu' : 'Satuan Pendidikan',
                    'unit_sppg_nama' => $kpm->unitSppg?->nama_unit ?? $kpm->unitSppg?->nama ?? 'Unit SPPG',
                ],
                'schema' => ['sheets' => []],
                'rowsBySheet' => [],
                'syncTimestamp' => now()->toIso8601String(),
            ])->toResponse($request)->header('X-Robots-Tag', 'noindex, nofollow');
        }

        $link->timestamps = false;
        $link->forceFill(['last_accessed_at' => now()])->save();

        $this->recordShareAccessLog(
            $link,
            $request,
            'open',
            null,
            'Membuka halaman spreadsheet'
        );

        $kpm->load('rincian');
        $schema = BnbaPenerimaManfaat::getSchemaForKelompok($kpm);

        $allowedSheets = $link->getAllowedSheets();
        if ($allowedSheets !== null) {
            $filteredSheets = [];
            foreach ($allowedSheets as $sheetName) {
                if (isset($schema['sheets'][$sheetName])) {
                    $filteredSheets[$sheetName] = $schema['sheets'][$sheetName];
                }
            }
            if (!empty($filteredSheets)) {
                $schema['sheets'] = $filteredSheets;
            }
        }

        $rowsBySheet = $this->loadRowsBySheet(
            $kpm->id,
            array_keys($schema['sheets']),
            (bool) $link->mask_nik
        );

        return Inertia::render('DataMaster/PenerimaManfaat/BnbaPublicSheet', [
            'invalidReason' => null,
            'pinRequired' => false,
            'pinLabel' => $pinLabel,
            'token' => $link->token,
            'shareConfig' => [
                'label' => $link->label,
                'permission' => $link->permission,
                'can_add' => $link->canAdd(),
                'can_edit' => $link->canEdit(),
                'can_delete' => $link->canDelete(),
                'sub_kategori_scope' => $allowedSheets ? implode(', ', $allowedSheets) : null,
                'sub_kategori_scopes' => $allowedSheets ?? [],
                'mask_nik' => (bool) $link->mask_nik,
                'expires_at' => $link->expires_at?->toIso8601String(),
            ],
            'kelompok' => [
                'uid' => $kpm->uid,
                'nama_kelompok' => $kpm->nama_kelompok,
                'kategori' => $kpm->kategori,
                'satuan_type' => $satuanType,
                'satuan_label' => $schema['satuan_label'],
                'unit_sppg_nama' => $kpm->unitSppg?->nama_unit ?? $kpm->unitSppg?->nama ?? 'Unit SPPG',
            ],
            'schema' => $schema,
            'rowsBySheet' => $rowsBySheet,
            'syncTimestamp' => now()->toIso8601String(),
        ])->toResponse($request)->header('X-Robots-Tag', 'noindex, nofollow');
    }

    public function publicVerifyPin(Request $request, string $token): JsonResponse
    {
        $link = KpmBnbaShareLink::query()
            ->withoutGlobalScopes()
            ->where('token', $token)
            ->with('kelompok')
            ->first();

        if (!$link || !$link->kelompok || !$link->isValid()) {
            return response()->json(['message' => 'Link tidak valid atau sudah nonaktif.'], 403);
        }

        $kpm = $link->kelompok;
        $satuanType = BnbaPenerimaManfaat::resolveSatuanType($kpm->kategori);
        $pinLabel = $satuanType === 'posyandu' ? 'Kode TPK' : 'NPSN';
        $expectedCode = trim((string) ($kpm->kode_identitas ?? ''));

        if (!$link->require_pin || $expectedCode === '') {
            return response()->json(['unlocked' => true]);
        }

        $inputPin = trim((string) $request->input('pin', ''));
        if ($inputPin === '' || !hash_equals(mb_strtolower($expectedCode), mb_strtolower($inputPin))) {
            return response()->json([
                'message' => "{$pinLabel} tidak sesuai. Periksa kembali kode {$pinLabel} KPM Anda.",
            ], 422);
        }

        $request->session()->put("bnba_unlocked_{$link->id}", hash('sha256', $expectedCode));

        return response()->json(['unlocked' => true]);
    }

    private function isLinkPinUnlocked(Request $request, KpmBnbaShareLink $link): bool
    {
        if (!($link->require_pin ?? true)) {
            return true;
        }
        $expectedCode = trim((string) ($link->kelompok?->kode_identitas ?? ''));
        if ($expectedCode === '') {
            return true;
        }
        return $request->session()->get("bnba_unlocked_{$link->id}") === hash('sha256', $expectedCode);
    }

    public function publicBulkUpsert(Request $request, string $token): JsonResponse
    {
        $link = KpmBnbaShareLink::query()
            ->withoutGlobalScopes()
            ->where('token', $token)
            ->with('kelompok')
            ->first();

        if (!$link || !$link->kelompok || !$link->isValid()) {
            return response()->json(['message' => 'Link tidak valid atau sudah nonaktif.'], 403);
        }

        if (!$this->isLinkPinUnlocked($request, $link)) {
            return response()->json(['message' => 'Verifikasi PIN diperlukan.'], 403);
        }

        if (!$link->canEdit()) {
            return response()->json(['message' => 'Link ini hanya memiliki izin lihat (read-only).'], 403);
        }

        $editorName = trim((string) $request->input('editor_name', ''));
        if ($editorName === '') {
            $editorName = 'Kontributor Tamu';
        }

        $res = $this->performBulkUpsert(
            $request,
            $link->kelompok,
            mb_substr($editorName, 0, 120),
            $link->getAllowedSheets(),
            $link->canAdd()
        );

        $inputRows = $request->input('rows', []);
        $sheetName = (string) $request->input('sub_kategori', '');
        $detailText = $this->buildEditLogDetail($sheetName, $inputRows);
        $this->recordShareAccessLog(
            $link,
            $request,
            'edit',
            $editorName,
            $detailText
        );

        return $res;
    }

    public function publicDestroyRows(Request $request, string $token): JsonResponse
    {
        $link = KpmBnbaShareLink::query()
            ->withoutGlobalScopes()
            ->where('token', $token)
            ->with('kelompok')
            ->first();

        if (!$link || !$link->kelompok || !$link->isValid()) {
            return response()->json(['message' => 'Link tidak valid atau sudah nonaktif.'], 403);
        }

        if (!$this->isLinkPinUnlocked($request, $link)) {
            return response()->json(['message' => 'Verifikasi PIN diperlukan.'], 403);
        }

        if (!$link->canDelete()) {
            return response()->json(['message' => 'Link ini tidak memiliki izin hapus baris.'], 403);
        }

        $uids = $request->input('uids', []);
        $deletedPreview = [];
        if (is_array($uids) && count($uids) > 0) {
            $deletedPreview = BnbaPenerimaManfaat::query()
                ->withoutGlobalScopes()
                ->whereNull('deleted_at')
                ->where('kelompok_penerima_manfaat_id', $link->kelompok->id)
                ->whereIn('uid', $uids)
                ->get(['sub_kategori', 'nama', 'nik'])
                ->map(fn ($r) => ($r->nama ?: ($r->nik ?: 'Tanpa nama')) . " ({$r->sub_kategori})")
                ->values()
                ->all();
        }

        $res = $this->performDestroyRows($request, $link->kelompok, $link->getAllowedSheets());

        $uidsCount = count($uids);
        $editorName = trim((string) $request->input('editor_name', '')) ?: 'Tamu';
        $previewStr = count($deletedPreview) > 0
            ? ': ' . implode(', ', array_slice($deletedPreview, 0, 3)) . (count($deletedPreview) > 3 ? ', ...' : '')
            : '';
        $this->recordShareAccessLog(
            $link,
            $request,
            'delete',
            $editorName,
            "Menghapus {$uidsCount} baris{$previewStr}"
        );

        return $res;
    }

    public function publicChanges(Request $request, string $token): JsonResponse
    {
        $link = KpmBnbaShareLink::query()
            ->withoutGlobalScopes()
            ->where('token', $token)
            ->with('kelompok')
            ->first();

        if (!$link || !$link->kelompok || !$link->isValid()) {
            return response()->json([
                'link_revoked' => true,
                'message' => 'Link tidak valid atau sudah nonaktif.',
            ], 403);
        }

        $viewerName = trim((string) $request->query('viewer_name', ''));
        if ($viewerName !== '' && $viewerName !== 'Tamu') {
            // Lengkapi nama pengunjung pada log 'open' terbaru dari IP yang sama jika masih kosong
            KpmBnbaShareAccessLog::query()
                ->where('share_link_id', $link->id)
                ->where('action', 'open')
                ->whereNull('visitor_name')
                ->where('ip_address', (string) ($request->ip() ?? ''))
                ->where('accessed_at', '>=', now()->subMinutes(5))
                ->update(['visitor_name' => mb_substr($viewerName, 0, 120)]);
        }

        $response = $this->performChanges(
            $request,
            $link->kelompok,
            $link->getAllowedSheets(),
            (bool) $link->mask_nik,
            $viewerName ?: 'Tamu'
        );

        $allowedSheets = $link->getAllowedSheets();
        $payload = $response->getData(true);
        $payload['share_config'] = [
            'permission' => $link->permission,
            'can_add' => $link->canAdd(),
            'can_edit' => $link->canEdit(),
            'can_delete' => $link->canDelete(),
            'mask_nik' => (bool) $link->mask_nik,
            'sub_kategori_scope' => $allowedSheets ? implode(', ', $allowedSheets) : null,
            'sub_kategori_scopes' => $allowedSheets ?? [],
            'expires_at' => $link->expires_at?->toIso8601String(),
        ];

        return response()->json($payload);
    }

    // =========================================================================
    // SHARED HELPERS
    // =========================================================================

    private function loadHistoricalRowsBySheet(int $kelompokId, array $sheetNames, string $asOfDate): array
    {
        $hist = BnbaPenerimaManfaatHistory::query()
            ->withoutGlobalScopes()
            ->where('kelompok_penerima_manfaat_id', $kelompokId)
            ->where('berlaku_mulai', '<=', $asOfDate)
            ->orderByDesc('berlaku_mulai')
            ->orderByDesc('id')
            ->first();

        $result = [];
        foreach ($sheetNames as $sheet) {
            $result[$sheet] = [];
        }

        if ($hist && is_array($hist->snapshot_rows)) {
            foreach ($hist->snapshot_rows as $r) {
                $sub = $r['sub_kategori'] ?? '';
                if (!isset($result[$sub])) {
                    $result[$sub] = [];
                }
                $result[$sub][] = [
                    'uid' => $r['uid'] ?? null,
                    'sub_kategori' => $sub,
                    'urutan' => (int) ($r['urutan'] ?? 0),
                    'version' => 1,
                    'data' => [
                        'nik' => $r['nik'] ?? '',
                        'nisn' => $r['nisn'] ?? '',
                        'nip' => $r['nip'] ?? '',
                        'nama' => $r['nama'] ?? '',
                        'kelas' => $r['kelas'] ?? '',
                        'jabatan' => $r['jabatan'] ?? '',
                        'tanggal_lahir' => $r['tanggal_lahir'] ?? '',
                        'jenis_kelamin' => $r['jenis_kelamin'] ?? '',
                        'agama' => $r['agama'] ?? '',
                        'alergi' => $r['alergi'] ?? '',
                        'status_penerima' => $r['status_penerima'] ?? '',
                        'nama_orang_tua' => $r['nama_orang_tua'] ?? '',
                        'hpht' => $r['hpht'] ?? '',
                        'nama_anak' => $r['nama_anak'] ?? '',
                        'nik_anak' => $r['nik_anak'] ?? '',
                        'tanggal_lahir_anak' => $r['tanggal_lahir_anak'] ?? '',
                        'nama_ibu' => $r['nama_ibu'] ?? '',
                        'nik_ibu' => $r['nik_ibu'] ?? '',
                    ],
                ];
            }
            return $result;
        }

        $endOfDay = Carbon::parse($asOfDate)->endOfDay();
        $rows = BnbaPenerimaManfaat::query()
            ->withTrashed()
            ->withoutGlobalScopes()
            ->where('kelompok_penerima_manfaat_id', $kelompokId)
            ->whereIn('sub_kategori', $sheetNames)
            ->where('created_at', '<=', $endOfDay)
            ->where(function ($q) use ($endOfDay) {
                $q->whereNull('deleted_at')
                    ->orWhere('deleted_at', '>', $endOfDay);
            })
            ->orderBy('urutan')
            ->orderBy('id')
            ->get()
            ->groupBy('sub_kategori');

        foreach ($sheetNames as $sheet) {
            $result[$sheet] = ($rows->get($sheet) ?? collect())
                ->map(fn (BnbaPenerimaManfaat $row) => $this->formatRow($row, false))
                ->values()
                ->all();
        }

        return $result;
    }

    private function loadRowsBySheet(int $kelompokId, array $sheetNames, bool $maskNik = false): array
    {
        $rows = BnbaPenerimaManfaat::query()
            ->withoutGlobalScopes()
            ->whereNull('deleted_at')
            ->where('kelompok_penerima_manfaat_id', $kelompokId)
            ->whereIn('sub_kategori', $sheetNames)
            ->orderBy('urutan')
            ->orderBy('id')
            ->get()
            ->groupBy('sub_kategori');

        $result = [];
        foreach ($sheetNames as $sheet) {
            $result[$sheet] = ($rows->get($sheet) ?? collect())
                ->map(fn (BnbaPenerimaManfaat $row) => $this->formatRow($row, $maskNik))
                ->values()
                ->all();
        }

        return $result;
    }

    private function performBulkUpsert(
        Request $request,
        KelompokPenerimaManfaat $kpm,
        string $actorName,
        ?array $allowedScopes,
        bool $canAdd = true
    ): JsonResponse {
        $kpm->loadMissing('rincian');
        $schema = BnbaPenerimaManfaat::getSchemaForKelompok($kpm);
        $validSheets = array_keys($schema['sheets']);

        $validated = $request->validate([
            'sub_kategori' => ['required', 'string', 'max:60'],
            'rows' => ['required', 'array', 'max:1000'],
            'rows.*.uid' => ['nullable', 'string', 'max:64'],
            'rows.*.client_key' => ['nullable', 'string', 'max:64'],
            'rows.*.urutan' => ['nullable', 'integer', 'min:0'],
            'rows.*.version' => ['nullable', 'integer', 'min:1'],
            'rows.*.data' => ['required', 'array'],
        ]);

        $subKategori = $validated['sub_kategori'];
        if (!in_array($subKategori, $validSheets, true)) {
            return response()->json(['message' => 'Sub-kategori tidak valid untuk KPM ini.'], 422);
        }

        if ($allowedScopes !== null && !in_array($subKategori, $allowedScopes, true)) {
            return response()->json(['message' => 'Akses link tidak diizinkan untuk sheet ' . $subKategori], 403);
        }

        $allowedCols = BnbaPenerimaManfaat::allowedDataColumns();
        $savedRows = [];
        $conflicts = [];

        DB::transaction(function () use ($validated, $kpm, $subKategori, $allowedCols, $actorName, $canAdd, &$savedRows, &$conflicts) {
            foreach ($validated['rows'] as $index => $item) {
                $payload = [];
                foreach ($allowedCols as $col) {
                    if (array_key_exists($col, $item['data'])) {
                        $val = $item['data'][$col];
                        $val = is_null($val) ? null : trim((string) $val);
                        if ($val !== null && $val !== '') {
                            if (in_array($col, ['nik', 'nik_anak', 'nik_ibu'], true)) {
                                if (str_contains($val, '*')) {
                                    continue;
                                }
                                $val = substr(preg_replace('/\D+/', '', $val), 0, 16);
                            } elseif (in_array($col, ['nisn', 'nip'], true)) {
                                $val = preg_replace('/\D+/', '', $val);
                            } elseif (in_array($col, ['nama', 'nama_orang_tua', 'nama_anak', 'nama_ibu'], true)) {
                                $val = trim(preg_replace('/[0-9]+/', '', $val));
                            } elseif ($col === 'jenis_kelamin') {
                                $val = $this->normalizeGender($val);
                                if (!in_array($val, ['L', 'P'], true)) {
                                    $val = null;
                                }
                            } elseif ($col === 'agama') {
                                $val = $this->normalizeAgama($val);
                            } elseif ($col === 'status_penerima') {
                                $low = mb_strtolower($val);
                                if ($low === 'aktif') {
                                    $val = 'Aktif';
                                } elseif (in_array($low, ['nonaktif', 'non aktif', 'non-aktif', 'tidak aktif'], true)) {
                                    $val = 'Nonaktif';
                                } else {
                                    $val = null;
                                }
                            }
                        }
                        $payload[$col] = ($val === '' || $val === null) ? null : $val;
                    }
                }

                // Khusus sub-kategori Kader: Status Penerima selalu Nonaktif dan tidak bisa diubah
                if (BnbaPenerimaManfaat::detectSubKategoriKind($subKategori) === 'kader') {
                    $payload['status_penerima'] = 'Nonaktif';
                }

                // Khusus sub-kategori Peserta Didik: Kelas selalu mengikuti nama sheet/sub-kategori
                if (BnbaPenerimaManfaat::detectSubKategoriKind($subKategori) === 'peserta_didik') {
                    $payload['kelas'] = $subKategori;
                }

                $urutan = isset($item['urutan']) ? (int) $item['urutan'] : $index;
                $uid = $item['uid'] ?? null;

                if ($uid && Str::isUuid($uid)) {
                    $existing = BnbaPenerimaManfaat::query()
                        ->withoutGlobalScopes()
                        ->whereNull('deleted_at')
                        ->where('kelompok_penerima_manfaat_id', $kpm->id)
                        ->where('sub_kategori', $subKategori)
                        ->where('uid', $uid)
                        ->lockForUpdate()
                        ->first();

                    if ($existing) {
                        $existing->fill($payload);
                        if (array_key_exists('urutan', $item) && $item['urutan'] !== null) {
                            $existing->urutan = $urutan;
                        }
                        $existing->updated_by_name = $actorName;
                        $existing->version = $existing->version + 1;
                        $existing->save();

                        $savedRows[] = array_merge(
                            $this->formatRow($existing, false),
                            ['client_key' => $item['client_key'] ?? null]
                        );
                        continue;
                    }
                }

                if (!$canAdd) {
                    continue;
                }

                $created = null;
                $clientKey = trim((string) ($item['client_key'] ?? ''));
                if ($clientKey !== '') {
                    $ckCacheKey = "bnba_ck_{$kpm->id}_{$subKategori}_{$clientKey}";
                    $existingUidByCk = Cache::get($ckCacheKey);
                    if ($existingUidByCk) {
                        $existingByCk = BnbaPenerimaManfaat::query()
                            ->withoutGlobalScopes()
                            ->whereNull('deleted_at')
                            ->where('kelompok_penerima_manfaat_id', $kpm->id)
                            ->where('sub_kategori', $subKategori)
                            ->where('uid', $existingUidByCk)
                            ->first();
                        if ($existingByCk) {
                            $existingByCk->fill($payload);
                            $existingByCk->urutan = $urutan;
                            $existingByCk->updated_by_name = $actorName;
                            $existingByCk->version = $existingByCk->version + 1;
                            $existingByCk->save();
                            $created = $existingByCk;
                        }
                    }
                }

                if (!$created) {
                    $created = BnbaPenerimaManfaat::create(array_merge($payload, [
                        'unit_sppg_id' => $kpm->unit_sppg_id,
                        'kelompok_penerima_manfaat_id' => $kpm->id,
                        'sub_kategori' => $subKategori,
                        'urutan' => $urutan,
                        'updated_by_name' => $actorName,
                        'version' => 1,
                    ]));
                    if ($clientKey !== '') {
                        Cache::put("bnba_ck_{$kpm->id}_{$subKategori}_{$clientKey}", $created->uid, now()->addSeconds(60));
                    }
                }

                $savedRows[] = array_merge(
                    $this->formatRow($created, false),
                    ['client_key' => $item['client_key'] ?? null]
                );
            }
        });

        HandleInertiaRequests::forgetUnitCache($kpm->unit_sppg_id, 'bnba_warn');
        HandleInertiaRequests::forgetUnitCache($kpm->unit_sppg_id, 'kpm_spk_warn');
        $alergiSummary = BnbaPenerimaManfaat::syncAlergiToKelompok($kpm);

        return response()->json([
            'saved' => $savedRows,
            'conflicts' => $conflicts,
            'alergi_summary' => $alergiSummary,
            'syncTimestamp' => now()->toIso8601String(),
        ]);
    }

    private function performDestroyRows(
        Request $request,
        KelompokPenerimaManfaat $kpm,
        ?array $allowedScopes
    ): JsonResponse {
        $validated = $request->validate([
            'uids' => ['required', 'array', 'min:1', 'max:500'],
            'uids.*' => ['required', 'string', 'max:64'],
        ]);

        $query = BnbaPenerimaManfaat::query()
            ->withoutGlobalScopes()
            ->whereNull('deleted_at')
            ->where('kelompok_penerima_manfaat_id', $kpm->id)
            ->whereIn('uid', $validated['uids']);

        if ($allowedScopes !== null) {
            $query->whereIn('sub_kategori', $allowedScopes);
        }

        $deletedCount = $query->delete();

        $alergiSummary = null;
        if ($deletedCount > 0) {
            HandleInertiaRequests::forgetUnitCache($kpm->unit_sppg_id, 'bnba_warn');
        HandleInertiaRequests::forgetUnitCache($kpm->unit_sppg_id, 'kpm_spk_warn');
            $alergiSummary = BnbaPenerimaManfaat::syncAlergiToKelompok($kpm);
        }

        return response()->json([
            'deleted_count' => $deletedCount,
            'deleted_uids' => $validated['uids'],
            'alergi_summary' => $alergiSummary,
            'syncTimestamp' => now()->toIso8601String(),
        ]);
    }

    private function performChanges(
        Request $request,
        KelompokPenerimaManfaat $kpm,
        ?array $allowedScopes,
        bool $maskNik,
        string $defaultViewerName = 'Pengguna'
    ): JsonResponse {
        $sinceRaw = $request->query('since');
        // Overlap 2 detik untuk mencegah baris terlewat akibat pembulatan detik / selisih jam server-DB
        $since = $sinceRaw ? Carbon::parse($sinceRaw)->subSeconds(2) : now()->subSeconds(12);

        // Update & ambil daftar pengguna yang sedang membuka / mengedit (pakai file cache agar 0 query ke DB)
        $viewerId = trim((string) $request->query('viewer_id', ''));
        $viewerName = trim((string) $request->query('viewer_name', '')) ?: $defaultViewerName;
        $activeSheet = trim((string) $request->query('active_sheet', ''));
        $activeRowUid = trim((string) $request->query('active_row_uid', ''));
        $activeColKey = trim((string) $request->query('active_col_key', ''));
        $activeCellLabel = trim((string) $request->query('active_cell_label', ''));

        $presenceStore = Cache::store('file');
        $presenceKey = "bnba_presence_kpm_{$kpm->id}";
        $presenceMap = $presenceStore->get($presenceKey, []);
        $nowTs = now()->timestamp;

        // Bersihkan sesi yang sudah lewat 20 detik
        $presenceMap = array_filter($presenceMap, fn ($item) => ($nowTs - ($item['last_seen'] ?? 0)) <= 20);

        if ($viewerId !== '') {
            $palette = ['#2563eb', '#059669', '#d97706', '#9333ea', '#e11d48', '#0891b2'];
            $colorIdx = abs(crc32($viewerId)) % count($palette);
            $presenceMap[$viewerId] = [
                'viewer_id' => $viewerId,
                'name' => mb_substr($viewerName, 0, 60),
                'sheet' => $activeSheet,
                'row_uid' => $activeRowUid,
                'col_key' => $activeColKey,
                'cell_label' => $activeCellLabel,
                'color' => $palette[$colorIdx],
                'last_seen' => $nowTs,
            ];
            $presenceStore->put($presenceKey, $presenceMap, now()->addSeconds(25));
        }

        // Mode full resync (saat klik Sync manual atau self-healing ketika jumlah baris berbeda)
        $isFullSync = $request->boolean('full');

        if ($isFullSync) {
            $allQuery = BnbaPenerimaManfaat::query()
                ->withoutGlobalScopes()
                ->whereNull('deleted_at')
                ->where('kelompok_penerima_manfaat_id', $kpm->id)
                ->orderBy('urutan')
                ->orderBy('id');

            if ($allowedScopes !== null) {
                $allQuery->whereIn('sub_kategori', $allowedScopes);
            }

            $allRows = $allQuery->get();
            $sheetCounts = $allRows->groupBy('sub_kategori')->map->count()->all();

            return response()->json([
                'full_sync' => true,
                'all_rows' => $allRows->map(fn (BnbaPenerimaManfaat $row) => $this->formatRow($row, $maskNik))->values(),
                'sheet_counts' => $sheetCounts,
                'active_users' => array_values($presenceMap),
                'syncTimestamp' => now()->toIso8601String(),
            ]);
        }

        // Gabung 1 query (withTrashed) agar hemat koneksi & query ke Supabase
        $changedQuery = BnbaPenerimaManfaat::withTrashed()
            ->withoutGlobalScopes()
            ->where('kelompok_penerima_manfaat_id', $kpm->id)
            ->where(function ($q) use ($since) {
                $q->where('updated_at', '>', $since)
                    ->orWhere('deleted_at', '>', $since);
            })
            ->orderBy('urutan')
            ->orderBy('id');

        if ($allowedScopes !== null) {
            $changedQuery->whereIn('sub_kategori', $allowedScopes);
        }

        $changed = $changedQuery->get();

        $upserted = $changed
            ->filter(fn (BnbaPenerimaManfaat $row) => $row->deleted_at === null)
            ->map(fn (BnbaPenerimaManfaat $row) => $this->formatRow($row, $maskNik))
            ->values();

        $deletedUids = $changed
            ->filter(fn (BnbaPenerimaManfaat $row) => $row->deleted_at !== null)
            ->pluck('uid')
            ->values();

        // Hitung jumlah baris aktif per sheet untuk self-healing jika ada selisih
        $countQuery = BnbaPenerimaManfaat::query()
            ->withoutGlobalScopes()
            ->whereNull('deleted_at')
            ->where('kelompok_penerima_manfaat_id', $kpm->id);
        if ($allowedScopes !== null) {
            $countQuery->whereIn('sub_kategori', $allowedScopes);
        }
        $sheetCounts = $countQuery
            ->select('sub_kategori', DB::raw('COUNT(*) as total'))
            ->groupBy('sub_kategori')
            ->pluck('total', 'sub_kategori')
            ->map(fn ($v) => (int) $v)
            ->all();

        return response()->json([
            'upserted' => $upserted,
            'deleted_uids' => $deletedUids,
            'sheet_counts' => $sheetCounts,
            'active_users' => array_values($presenceMap),
            'syncTimestamp' => now()->toIso8601String(),
        ]);
    }

    private function formatRow(BnbaPenerimaManfaat $row, bool $maskNik = false): array
    {
        $nik = $row->nik;
        $nikAnak = $row->nik_anak;
        $nikIbu = $row->nik_ibu;

        if ($maskNik) {
            $nik = $this->maskNikValue($nik);
            $nikAnak = $this->maskNikValue($nikAnak);
            $nikIbu = $this->maskNikValue($nikIbu);
        }

        return [
            'uid' => $row->uid,
            'sub_kategori' => $row->sub_kategori,
            'urutan' => (int) $row->urutan,
            'version' => (int) $row->version,
            'updated_by_name' => $row->updated_by_name,
            'updated_at' => $row->updated_at?->toIso8601String(),
            'data' => [
                'nik' => $nik ?? '',
                'nisn' => $row->nisn ?? '',
                'nip' => $row->nip ?? '',
                'nama' => $row->nama ?? '',
                'kelas' => $row->kelas ?? '',
                'jabatan' => $row->jabatan ?? '',
                'tanggal_lahir' => $row->tanggal_lahir ?? '',
                'jenis_kelamin' => $row->jenis_kelamin ?? '',
                'agama' => $row->agama ?? '',
                'alergi' => $row->alergi ?? '',
                'status_penerima' => $row->status_penerima ?? '',
                'nama_orang_tua' => $row->nama_orang_tua ?? '',
                'hpht' => $row->hpht ?? '',
                'nama_anak' => $row->nama_anak ?? '',
                'nik_anak' => $nikAnak ?? '',
                'tanggal_lahir_anak' => $row->tanggal_lahir_anak ?? '',
                'nama_ibu' => $row->nama_ibu ?? '',
                'nik_ibu' => $nikIbu ?? '',
            ],
        ];
    }

    private function formatShareLink(KpmBnbaShareLink $link): array
    {
        $allowedSheets = $link->getAllowedSheets();
        $logs = $link->relationLoaded('accessLogs')
            ? $link->accessLogs->map(fn (KpmBnbaShareAccessLog $log) => [
                'id' => $log->id,
                'visitor_name' => $log->visitor_name ?: 'Tamu',
                'action' => $log->action,
                'detail' => $log->detail,
                'ip_address' => $log->ip_address,
                'device' => $log->user_agent,
                'accessed_at' => $log->accessed_at?->format('d-m-Y H:i:s'),
                'accessed_human' => $log->accessed_at?->diffForHumans(),
            ])->values()->all()
            : [];

        return [
            'uid' => $link->uid,
            'label' => $link->label,
            'token' => $link->token,
            'url' => route('bnba.public-show', ['token' => $link->token]),
            'permission' => $link->permission,
            'sub_kategori_scope' => $allowedSheets ? implode(', ', $allowedSheets) : null,
            'sub_kategori_scopes' => $allowedSheets ?? [],
            'mask_nik' => (bool) $link->mask_nik,
            'require_pin' => (bool) ($link->require_pin ?? true),
            'is_active' => (bool) $link->is_active,
            'is_valid' => $link->isValid(),
            'expires_at' => $link->expires_at?->format('Y-m-d'),
            'last_accessed_at' => $link->last_accessed_at?->diffForHumans(),
            'access_logs_count' => (int) ($link->access_logs_count ?? count($logs)),
            'access_logs' => $logs,
        ];
    }

    private function recordShareAccessLog(
        KpmBnbaShareLink $link,
        Request $request,
        string $action,
        ?string $visitorName,
        ?string $detail
    ): void {
        try {
            $ip = (string) ($request->ip() ?? '');
            if ($action === 'open') {
                $throttleKey = 'bnba_open_log_' . $link->id . '_' . md5($ip);
                $fileCache = Cache::store('file');
                if ($fileCache->has($throttleKey)) {
                    return;
                }
                $fileCache->put($throttleKey, true, now()->addSeconds(60));
            }

            KpmBnbaShareAccessLog::create([
                'share_link_id' => $link->id,
                'visitor_name' => $visitorName ? mb_substr(trim($visitorName), 0, 120) : null,
                'action' => $action,
                'detail' => $detail ? mb_substr($detail, 0, 255) : null,
                'ip_address' => $ip ?: null,
                'user_agent' => $this->summarizeUserAgent((string) $request->userAgent()),
                'accessed_at' => now(),
            ]);
        } catch (\Throwable) {
            // Jangan gagalkan operasi utama jika log gagal ditulis
        }
    }

    private function summarizeUserAgent(string $ua): string
    {
        if ($ua === '') {
            return 'Tidak diketahui';
        }
        $browser = 'Browser';
        if (str_contains($ua, 'Edg')) {
            $browser = 'Edge';
        } elseif (str_contains($ua, 'Chrome')) {
            $browser = 'Chrome';
        } elseif (str_contains($ua, 'Firefox')) {
            $browser = 'Firefox';
        } elseif (str_contains($ua, 'Safari')) {
            $browser = 'Safari';
        }

        $os = 'Desktop';
        if (str_contains($ua, 'Android')) {
            $os = 'Android';
        } elseif (str_contains($ua, 'iPhone') || str_contains($ua, 'iPad')) {
            $os = 'iOS';
        } elseif (str_contains($ua, 'Windows')) {
            $os = 'Windows';
        } elseif (str_contains($ua, 'Mac OS')) {
            $os = 'macOS';
        } elseif (str_contains($ua, 'Linux')) {
            $os = 'Linux';
        }

        return "{$browser} • {$os}";
    }

    private function buildEditLogDetail(string $sheetName, array $rows): string
    {
        $count = count($rows);
        if ($count === 0) {
            return "Menyimpan perubahan di {$sheetName}";
        }
        if ($count > 2) {
            $names = collect($rows)
                ->map(fn ($r) => trim((string) ($r['data']['nama'] ?? '')))
                ->filter()
                ->take(3)
                ->implode(', ');
            $suffix = $names !== '' ? " ({$names}" . ($count > 3 ? ', ...' : '') . ')' : '';
            return "{$sheetName}: simpan/paste {$count} baris{$suffix}";
        }

        $parts = [];
        foreach ($rows as $r) {
            $data = is_array($r['data'] ?? null) ? $r['data'] : [];
            $cols = array_keys($data);
            $colPreview = collect($cols)
                ->take(3)
                ->map(function ($c) use ($data) {
                    $v = trim((string) ($data[$c] ?? ''));
                    if (in_array($c, ['nik', 'nik_anak', 'nik_ibu'], true) && strlen($v) > 8) {
                        $v = substr($v, 0, 4) . '****' . substr($v, -4);
                    }
                    return "{$c}='{$v}'";
                })
                ->implode(', ');
            $rowNo = isset($r['urutan']) ? '#' . ((int) $r['urutan'] + 1) : 'baru';
            $parts[] = "Baris {$rowNo} ({$colPreview}" . (count($cols) > 3 ? ', ...' : '') . ')';
        }

        return "{$sheetName}: " . implode(' | ', $parts);
    }

    private function maskNikValue(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return $value;
        }
        $len = strlen($value);
        if ($len <= 8) {
            return str_repeat('*', $len);
        }
        return substr($value, 0, 4) . str_repeat('*', $len - 8) . substr($value, -4);
    }

    private function normalizeGender(string $val): string
    {
        $lower = mb_strtolower(trim($val));
        if ($lower === 'l' || str_starts_with($lower, 'laki') || $lower === 'lk') {
            return 'L';
        }
        if ($lower === 'p' || str_starts_with($lower, 'perempuan') || $lower === 'pr') {
            return 'P';
        }
        return '';
    }

    private function normalizeAgama(string $val): ?string
    {
        $lower = mb_strtolower(trim($val));
        if ($lower === '') {
            return null;
        }
        foreach (BnbaPenerimaManfaat::agamaOptions() as $opt) {
            if (mb_strtolower($opt) === $lower) {
                return $opt;
            }
        }
        $synonyms = BnbaPenerimaManfaat::agamaSynonyms();
        if (isset($synonyms[$lower])) {
            return $synonyms[$lower];
        }
        if (str_contains($lower, 'protestan') || str_contains($lower, 'kristen')) {
            return $synonyms['kristen'] ?? 'Kristen Protestan';
        }
        if (str_contains($lower, 'katolik')) {
            return $synonyms['katolik'] ?? 'Katolik';
        }
        if (str_contains($lower, 'budha') || str_contains($lower, 'buddha')) {
            return $synonyms['budha'] ?? 'Buddha';
        }
        if (str_contains($lower, 'konghucu') || str_contains($lower, 'khonghucu')) {
            return $synonyms['konghucu'] ?? 'Khonghucu';
        }
        return null;
    }
}
