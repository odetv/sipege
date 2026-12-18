<?php

namespace App\Http\Controllers;

use App\Models\MutasiKeamanan;
use App\Models\MutasiKeamananDetail;
use App\Models\MutasiKeamananIzin;
use App\Models\MutasiKeamananSerahTerima;
use App\Models\Periode;
use App\Models\Petugas;
use App\Models\SettingKopDokumen;
use App\Models\TenantFile;
use App\Models\UnitSppg;
use App\Services\LogoResolverService;
use App\Services\MasterHistoryService;
use App\Services\TenantFileService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class KeamananController extends Controller
{
    /**
     * Tampilkan Halaman Utama Mutasi & Laporan Keamanan
     */
    public function index(Request $request): Response
    {
        $user = $request->user();
        $unitSppg = $user?->getCachedUnitSppg();
        $unitSppg?->loadMissing('settingKopDokumen');
        $unitId = $unitSppg?->id;
        $kopConfig = $unitId ? SettingKopDokumen::getActiveConfig($unitId) : null;

        // Tanggal yang sedang aktif dilihat / diinput (default hari ini)
        $tanggal = $request->input('tanggal', Carbon::today()->toDateString());
        $shift = $request->input('shift', '24 Jam');

        $hariPertama = $tanggal;
        $hariKedua = Carbon::parse($hariPertama)->addDay()->toDateString();
        $labelRentangOperasional = Carbon::parse($hariPertama)->locale('id')->isoFormat('D MMMM Y') . ' (06.00 WITA) s/d ' . Carbon::parse($hariKedua)->locale('id')->isoFormat('D MMMM Y') . ' (06.00 WITA)';

        // Pastikan token keamanan SPPG tersedia untuk link form mandiri dan monitoring
        if ($unitSppg) {
            $updates = [];
            if (empty($unitSppg->token_keamanan)) {
                $updates['token_keamanan'] = Str::random(24);
            }
            if (empty($unitSppg->token_monitoring)) {
                $updates['token_monitoring'] = Str::random(24);
            }
            if (!empty($updates)) {
                $unitSppg->update($updates);
                $unitSppg->refresh();
            }
        }

        $formPublicUrl = $unitSppg?->token_keamanan
            ? route('keamanan.public-form', ['token' => $unitSppg->token_keamanan])
            : null;

        $monitoringPublicUrl = $unitSppg?->token_monitoring
            ? route('keamanan.public-monitoring', ['token' => $unitSppg->token_monitoring])
            : ($unitSppg?->token_keamanan ? route('keamanan.public-monitoring', ['token' => $unitSppg->token_keamanan]) : null);

        $memo = null;
        $resolve = function () use (&$memo, $request, $user, $unitSppg, $unitId, $tanggal, $shift, $hariPertama, $hariKedua): array {
            if ($memo !== null) {
                return $memo;
            }

            ['petugasKeamanan' => $petugasKeamanan, 'pejabatSppg' => $pejabatSppg] = $this->resolvePetugasAndPejabat($unitId, $unitSppg, $user);

            // Ambil data Mutasi Keamanan pada siklus 24 jam (Hari Pertama 06.00 s/d Hari Kedua 06.00)
            $mutasiPertama = MutasiKeamanan::with(['details.petugas', 'petugas', 'izins.petugas', 'serahTerimas.petugas'])
                ->where('unit_sppg_id', $unitId)
                ->where('tanggal', $hariPertama)
                ->where('shift', $shift)
                ->first();

            $mutasiKedua = MutasiKeamanan::with(['details.petugas', 'petugas', 'izins.petugas', 'serahTerimas.petugas'])
                ->where('unit_sppg_id', $unitId)
                ->where('tanggal', $hariKedua)
                ->where('shift', $shift)
                ->first();

            $dayData = $this->assembleOperationalDay($mutasiPertama, $mutasiKedua, $hariPertama, $hariKedua);
            $operationalDetails = $dayData['details'];
            $izinsOperasional = $dayData['izins'];
            $serahTerimasOperasional = $dayData['serahTerimas'];

            $mutasiAktif = $mutasiPertama ?: $mutasiKedua;
            if ($mutasiAktif) {
                $mutasiAktif->setRelation('details', $operationalDetails);
                $mutasiAktif->setRelation('izins', $izinsOperasional);
                $mutasiAktif->setRelation('serahTerimas', $serahTerimasOperasional);
            }

            $riwayatQuery = MutasiKeamanan::with(['petugas', 'details', 'izins'])
                ->where('unit_sppg_id', $unitId);

            if ($request->filled('start_date') && $request->filled('end_date')) {
                $riwayatQuery->whereBetween('tanggal', [$request->start_date, $request->end_date]);
            }

            $riwayatList = $riwayatQuery->orderBy('tanggal', 'desc')->paginate(10)->withQueryString();

            $startOfMonth = Carbon::parse($tanggal)->startOfMonth()->toDateString();
            $endOfMonth = Carbon::parse($tanggal)->endOfMonth()->toDateString();

            $bulanMutasi = MutasiKeamanan::with(['details', 'izins'])
                ->where('unit_sppg_id', $unitId)
                ->whereBetween('tanggal', [$startOfMonth, $endOfMonth])
                ->get();

            $totalHariLapor = $bulanMutasi->count();
            $totalCekJam = $bulanMutasi->sum(fn($m) => $m->details->count());
            $totalAman = $bulanMutasi->sum(fn($m) => $m->details->where('kondisi', 'Aman')->count());
            $totalInsiden = $bulanMutasi->sum(fn($m) => $m->details->where('kondisi', '!=', 'Aman')->count());
            $totalIzinKeluar = $bulanMutasi->sum(fn($m) => $m->izins->count());

            return $memo = [
                'mutasiAktif' => $mutasiAktif,
                'petugasKeamanan' => $petugasKeamanan,
                'serahTerimasHariIni' => $mutasiAktif?->serahTerimas ?? [],
                'riwayatList' => $riwayatList,
                'stats' => [
                    'total_hari_lapor' => $totalHariLapor,
                    'total_cek_jam' => $totalCekJam,
                    'total_aman' => $totalAman,
                    'total_insiden' => $totalInsiden,
                    'total_izin_keluar' => $totalIzinKeluar,
                    'bulan_nama' => Carbon::parse($tanggal)->translatedFormat('F Y'),
                ],
                'pejabatSppg' => $pejabatSppg,
            ];
        };

        $periodeList = $unitId
            ? Periode::getUntukDropdown($unitId)
                ->sortByDesc('nomor_periode')
                ->values()
                ->map(fn ($p) => [
                    'id' => $p->id,
                    'nomor_periode' => $p->nomor_periode,
                    'tanggal_mulai' => $p->tanggal_mulai?->format('Y-m-d'),
                    'tanggal_selesai' => $p->tanggal_selesai?->format('Y-m-d'),
                    'label' => $this->formatPeriodeLabelIndo($p),
                    'status' => $p->status,
                ])
            : collect();

        return Inertia::render('Keamanan/Index', [
            'unitSppg' => $unitSppg,
            'kopConfig' => $kopConfig,
            'periodeList' => $periodeList,
            'bgnLogoUrl' => $unitId ? $this->resolveBgnLogoUrl($unitId) : asset('images/logo/BGN_LOGO_MAIN.png'),
            'selectedTanggal' => $tanggal,
            'hariPertama' => $hariPertama,
            'hariKedua' => $hariKedua,
            'labelRentangOperasional' => $labelRentangOperasional,
            'selectedShift' => $shift,
            'mutasiAktif' => Inertia::defer(fn () => $resolve()['mutasiAktif']),
            'petugasKeamanan' => Inertia::defer(fn () => $resolve()['petugasKeamanan']),
            'serahTerimasHariIni' => Inertia::defer(fn () => $resolve()['serahTerimasHariIni']),
            'formPublicUrl' => $formPublicUrl,
            'monitoringPublicUrl' => $monitoringPublicUrl,
            'tokenKeamanan' => $unitSppg?->token_keamanan,
            'tokenMonitoring' => $unitSppg?->token_monitoring,
            'riwayatList' => Inertia::defer(fn () => $resolve()['riwayatList']),
            'filters' => $request->only(['tanggal', 'shift', 'start_date', 'end_date']),
            'stats' => Inertia::defer(fn () => $resolve()['stats']),
            'pejabatSppg' => Inertia::defer(fn () => $resolve()['pejabatSppg']),
        ]);
    }

    /**
     * Endpoint JSON untuk menyiapkan data laporan PDF Keamanan (Hari Ini / Tanggal / Per Periode / Rentang Tanggal).
     */
    public function exportData(Request $request): JsonResponse
    {
        $user = $request->user();
        $unitSppg = $user?->getCachedUnitSppg();
        $unitId = $unitSppg?->id;

        if (!$unitId) {
            return response()->json(['message' => 'Unit SPPG tidak ditemukan.'], 422);
        }

        $shift = $request->input('shift', '24 Jam');
        $mode = $request->input('mode', 'hari_ini');
        $todayStr = Carbon::now('Asia/Makassar')->toDateString();

        $periodeInfo = null;
        if ($mode === 'periode') {
            $periodeId = $request->input('periode_id');
            $periode = $periodeId
                ? Periode::where('unit_sppg_id', $unitId)->find($periodeId)
                : Periode::getUntukDropdown($unitId)->sortByDesc('nomor_periode')->first();

            if (!$periode) {
                return response()->json(['message' => 'Periode operasional tidak ditemukan.'], 404);
            }

            $startDate = $periode->tanggal_mulai->toDateString();
            $endDate = $periode->tanggal_selesai->toDateString();
            $periodeInfo = [
                'id' => $periode->id,
                'nomor_periode' => $periode->nomor_periode,
                'label' => $this->formatPeriodeLabelIndo($periode),
                'tanggal_mulai' => $startDate,
                'tanggal_selesai' => $endDate,
            ];
        } elseif ($mode === 'rentang') {
            $startDate = $request->input('start_date', $todayStr);
            $endDate = $request->input('end_date', $startDate);
            if ($endDate < $startDate) {
                [$startDate, $endDate] = [$endDate, $startDate];
            }
        } elseif ($mode === 'tanggal') {
            $tgl = $request->input('tanggal', $todayStr);
            $startDate = $tgl;
            $endDate = $tgl;
        } else {
            $startDate = $todayStr;
            $endDate = $todayStr;
        }

        $startCarbon = Carbon::parse($startDate);
        $endCarbon = Carbon::parse($endDate);
        if ($startCarbon->diffInDays($endCarbon) > 62) {
            return response()->json(['message' => 'Rentang tanggal maksimal 62 hari agar PDF dapat dimuat dengan optimal.'], 422);
        }

        $dayAfterEnd = $endCarbon->copy()->addDay()->toDateString();

        $mutasiByDate = MutasiKeamanan::with(['details.petugas', 'petugas', 'izins.petugas', 'serahTerimas.petugas'])
            ->where('unit_sppg_id', $unitId)
            ->where('shift', $shift)
            ->whereBetween('tanggal', [$startDate, $dayAfterEnd])
            ->get()
            ->keyBy(fn ($m) => Carbon::parse($m->tanggal)->toDateString());

        $days = [];
        $cursor = $startCarbon->copy();
        while ($cursor->lte($endCarbon)) {
            $d1 = $cursor->toDateString();
            $d2 = $cursor->copy()->addDay()->toDateString();
            $mutasiPertama = $mutasiByDate->get($d1);
            $mutasiKedua = $mutasiByDate->get($d2);
            $assembled = $this->assembleOperationalDay($mutasiPertama, $mutasiKedua, $d1, $d2);

            $days[] = [
                'tanggal' => $d1,
                'hari_kedua' => $d2,
                'details' => $assembled['details']->values()->all(),
                'izins' => $assembled['izins']->values()->all(),
                'serah_terimas' => $assembled['serahTerimas']->values()->all(),
            ];

            $cursor->addDay();
        }

        ['petugasKeamanan' => $petugasKeamanan, 'pejabatSppg' => $pejabatSppg] = $this->resolvePetugasAndPejabat($unitId, $unitSppg, $user);

        return response()->json([
            'mode' => $mode,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'periode' => $periodeInfo,
            'days' => $days,
            'petugasKeamanan' => $petugasKeamanan,
            'pejabatSppg' => $pejabatSppg,
        ]);
    }

    private function formatPeriodeLabelIndo(Periode $periode): string
    {
        $mulai = $periode->tanggal_mulai?->copy()->locale('id')->isoFormat('D MMMM Y') ?? '-';
        $selesai = $periode->tanggal_selesai?->copy()->locale('id')->isoFormat('D MMMM Y') ?? '-';

        return "Periode {$periode->nomor_periode} ({$mulai} s/d {$selesai})";
    }

    private function resolvePetugasAndPejabat(?int $unitId, ?UnitSppg $unitSppg, $user): array
    {
        $petugasKeamanan = Petugas::where('unit_sppg_id', $unitId)
            ->where(function ($q) {
                $q->whereRaw('LOWER(jabatan) LIKE ?', ['%keamanan%'])
                  ->orWhereRaw('LOWER(jabatan) LIKE ?', ['%security%'])
                  ->orWhereRaw('LOWER(jabatan) LIKE ?', ['%satpam%']);
            })
            ->where('status', 'Aktif')
            ->orderBy('urutan', 'asc')
            ->orderBy('nama', 'asc')
            ->get(['id', 'nama', 'jabatan', 'no_telp']);

        if ($petugasKeamanan->isEmpty()) {
            $petugasKeamanan = Petugas::where('unit_sppg_id', $unitId)
                ->where('status', 'Aktif')
                ->orderBy('urutan', 'asc')
                ->orderBy('nama', 'asc')
                ->take(2)
                ->get(['id', 'nama', 'jabatan', 'no_telp']);
        }

        $kepalaSppg = Petugas::where('unit_sppg_id', $unitId)
            ->where('status', 'Aktif')
            ->where('jabatan', 'like', '%Kepala%')
            ->orderBy('urutan', 'asc')
            ->value('nama')
            ?? Petugas::where('unit_sppg_id', $unitId)
                ->where('jabatan', 'like', '%Kepala%')
                ->value('nama')
            ?? $unitSppg?->nama_kepala
            ?? $user?->nama_lengkap
            ?? $user?->nama
            ?? 'Kepala SPPG';

        $korlap = Petugas::where('unit_sppg_id', $unitId)
            ->where(function ($q) {
                $q->where('jabatan', 'like', '%Koordinator Lapangan%')
                  ->orWhere('jabatan', 'like', '%Korlap%');
            })
            ->value('nama') ?? 'Koordinator Lapangan';

        return [
            'petugasKeamanan' => $petugasKeamanan,
            'pejabatSppg' => [
                'kepala_sppg' => $kepalaSppg,
                'korlap' => $korlap,
            ],
        ];
    }

    private function assembleOperationalDay(?MutasiKeamanan $mutasiPertama, ?MutasiKeamanan $mutasiKedua, string $hariPertama, string $hariKedua): array
    {
        $operationalDetails = collect();

        if ($mutasiPertama) {
            foreach ($mutasiPertama->details as $d) {
                $jam = trim($d->jam ?? '');
                $hour = null;
                if (preg_match('/^(\d{1,2})[\.:]/', $jam, $m)) {
                    $hour = (int) $m[1];
                }
                if ($hour !== null && $hour >= 6 && $hour <= 23) {
                    $d->mutasi_tanggal = $hariPertama;
                    $d->is_next_day = false;
                    $d->foto_url = $this->buildFotoUrl($d->foto_uuid);
                    $operationalDetails->push($d);
                }
            }
        }

        $hasDay2Early = false;
        if ($mutasiKedua) {
            foreach ($mutasiKedua->details as $d) {
                $jam = trim($d->jam ?? '');
                $hour = null;
                if (preg_match('/^(\d{1,2})[\.:]/', $jam, $m)) {
                    $hour = (int) $m[1];
                }
                if ($hour !== null && $hour >= 0 && $hour < 6) {
                    $d->mutasi_tanggal = $hariKedua;
                    $d->is_next_day = true;
                    $d->foto_url = $this->buildFotoUrl($d->foto_uuid);
                    $operationalDetails->push($d);
                    $hasDay2Early = true;
                }
            }
        }

        if (!$hasDay2Early && $mutasiPertama) {
            foreach ($mutasiPertama->details as $d) {
                $jam = trim($d->jam ?? '');
                $hour = null;
                if (preg_match('/^(\d{1,2})[\.:]/', $jam, $m)) {
                    $hour = (int) $m[1];
                }
                if ($hour !== null && $hour >= 0 && $hour < 6) {
                    $d->mutasi_tanggal = $hariPertama;
                    $d->is_next_day = true;
                    $d->foto_url = $this->buildFotoUrl($d->foto_uuid);
                    $operationalDetails->push($d);
                }
            }
        }

        $izinsOperasional = collect();
        if ($mutasiPertama) {
            $izinsOperasional = $izinsOperasional->concat($mutasiPertama->izins);
        }
        if ($mutasiKedua) {
            $izinsOperasional = $izinsOperasional->concat($mutasiKedua->izins);
        }

        $serahTerimasOperasional = collect();
        if ($mutasiPertama) {
            $serahTerimasOperasional = $serahTerimasOperasional->concat($mutasiPertama->serahTerimas);
        }
        if ($mutasiKedua) {
            $serahTerimasOperasional = $serahTerimasOperasional->concat($mutasiKedua->serahTerimas);
        }

        foreach ($izinsOperasional as $iz) {
            $iz->foto_keluar_url = $this->buildFotoUrl($iz->foto_keluar_uuid);
            $iz->foto_diluar_url = $this->buildFotoUrl($iz->foto_diluar_uuid ?: $iz->foto_keluar_uuid);
            $iz->foto_kembali_url = $this->buildFotoUrl($iz->foto_kembali_uuid);

            $tglKeluar = $iz->tanggal_keluar ? Carbon::parse($iz->tanggal_keluar)->toDateString() : ($iz->tanggal_izin ? Carbon::parse($iz->tanggal_izin)->toDateString() : null);
            $wktKeluar = $iz->waktu_keluar ?: $iz->waktu_izin;
            $hKeluar = $this->parseHourFromWaktuStr($wktKeluar);

            if ($hKeluar !== null && ($tglKeluar === $hariPertama || $tglKeluar === $hariKedua)) {
                $isNextDayKeluar = ($tglKeluar === $hariKedua);
                $h1 = str_pad($hKeluar, 2, '0', STR_PAD_LEFT);
                $h2 = str_pad(($hKeluar + 1) % 24, 2, '0', STR_PAD_LEFT);
                $jamStrKeluar = "{$h1}.00 - {$h2}.00 WITA";

                $izDet = new MutasiKeamananDetail([
                    'mutasi_keamanan_id' => $iz->mutasi_keamanan_id,
                    'jam' => $jamStrKeluar,
                    'waktu_cek' => $wktKeluar,
                    'petugas_id' => $iz->petugas_id,
                    'petugas_nama' => $iz->petugas_nama,
                    'kondisi' => 'Aman',
                    'uraian_kejadian' => "Izin Keluar ke {$iz->lokasi_tujuan}" . ($iz->keperluan ? ": \"{$iz->keperluan}\"" : ''),
                    'lokasi_nama' => $iz->lokasi_tujuan ?: 'Dinas Luar Pos',
                    'latitude' => $iz->lat_tujuan ?: $iz->lat_awal,
                    'longitude' => $iz->lng_tujuan ?: $iz->lng_awal,
                    'foto_uuid' => $iz->foto_keluar_uuid,
                ]);
                $izDet->id = 'iz-k-' . $iz->id;
                $izDet->tipe_laporan = 'izin_keluar';
                $izDet->kategori_label = 'Izin Keluar / Dinas Luar';
                $izDet->keperluan = $iz->keperluan;
                $izDet->status_izin = $iz->status;
                $izDet->is_next_day = $isNextDayKeluar;
                $izDet->mutasi_tanggal = $tglKeluar;
                $izDet->foto_url = $this->buildFotoUrl($iz->foto_keluar_uuid);
                $operationalDetails->push($izDet);
            }

            if ($iz->waktu_kembali) {
                $tglKembali = $iz->tanggal_kembali ? Carbon::parse($iz->tanggal_kembali)->toDateString() : $tglKeluar;
                $hKembali = $this->parseHourFromWaktuStr($iz->waktu_kembali);
                if ($hKembali !== null && ($tglKembali === $hariPertama || $tglKembali === $hariKedua)) {
                    $isNextDayKembali = ($tglKembali === $hariKedua);
                    $h1 = str_pad($hKembali, 2, '0', STR_PAD_LEFT);
                    $h2 = str_pad(($hKembali + 1) % 24, 2, '0', STR_PAD_LEFT);
                    $jamStrKembali = "{$h1}.00 - {$h2}.00 WITA";

                    $izKembaliDet = new MutasiKeamananDetail([
                        'mutasi_keamanan_id' => $iz->mutasi_keamanan_id,
                        'jam' => $jamStrKembali,
                        'waktu_cek' => $iz->waktu_kembali,
                        'petugas_id' => $iz->petugas_id,
                        'petugas_nama' => $iz->petugas_nama,
                        'kondisi' => 'Aman',
                        'uraian_kejadian' => "Petugas telah kembali jaga di " . ($iz->lokasi_kembali ?: 'Pos Penjagaan SPPG') . ($iz->durasi_keluar_menit ? " (Durasi: {$iz->durasi_keluar_menit} menit)" : ''),
                        'lokasi_nama' => $iz->lokasi_kembali ?: 'Pos Penjagaan SPPG',
                        'latitude' => $iz->lat_kembali ?: $iz->lat_awal,
                        'longitude' => $iz->lng_kembali ?: $iz->lng_awal,
                        'foto_uuid' => $iz->foto_kembali_uuid,
                    ]);
                    $izKembaliDet->id = 'iz-m-' . $iz->id;
                    $izKembaliDet->tipe_laporan = 'kembali_jaga';
                    $izKembaliDet->kategori_label = 'Kembali Jaga';
                    $izKembaliDet->durasi_keluar_text = $iz->durasi_keluar_menit ? "{$iz->durasi_keluar_menit} Menit" : null;
                    $izKembaliDet->status_izin = 'Sudah Kembali';
                    $izKembaliDet->is_next_day = $isNextDayKembali;
                    $izKembaliDet->mutasi_tanggal = $tglKembali;
                    $izKembaliDet->foto_url = $this->buildFotoUrl($iz->foto_kembali_uuid);
                    $operationalDetails->push($izKembaliDet);
                }
            }
        }

        foreach ($serahTerimasOperasional as $st) {
            $st->foto_url = $this->buildFotoUrl($st->foto_uuid);
            $stDate = $st->tanggal ? Carbon::parse($st->tanggal)->toDateString() : null;
            $stHour = $this->parseHourFromWaktuStr($st->waktu);
            if ($stHour !== null && ($stDate === $hariPertama || $stDate === $hariKedua)) {
                $isNextDaySt = ($stDate === $hariKedua);
                $h1 = str_pad($stHour, 2, '0', STR_PAD_LEFT);
                $h2 = str_pad(($stHour + 1) % 24, 2, '0', STR_PAD_LEFT);
                $jamStrSt = "{$h1}.00 - {$h2}.00 WITA";

                $stDet = new MutasiKeamananDetail([
                    'mutasi_keamanan_id' => $st->mutasi_keamanan_id,
                    'jam' => $jamStrSt,
                    'waktu_cek' => $st->waktu,
                    'petugas_id' => $st->petugas_id,
                    'petugas_nama' => $st->petugas_nama,
                    'kondisi' => 'Aman',
                    'uraian_kejadian' => "Laporan {$st->jenis} di " . ($st->lokasi_nama ?: 'Pos SPPG') . ($st->catatan ? " (Catatan: {$st->catatan})" : ''),
                    'lokasi_nama' => $st->lokasi_nama ?: 'Pos Penjagaan SPPG',
                    'latitude' => $st->latitude,
                    'longitude' => $st->longitude,
                    'foto_uuid' => $st->foto_uuid,
                ]);
                $stDet->id = 'st-' . $st->id;
                $stDet->tipe_laporan = 'serah_terima';
                $stDet->kategori_label = 'Serah Terima: ' . $st->jenis;
                $stDet->is_next_day = $isNextDaySt;
                $stDet->mutasi_tanggal = $stDate;
                $stDet->foto_url = $this->buildFotoUrl($st->foto_uuid);
                $operationalDetails->push($stDet);
            }
        }

        return [
            'details' => $operationalDetails,
            'izins' => $izinsOperasional,
            'serahTerimas' => $serahTerimasOperasional,
        ];
    }

    /**
     * Simpan / Perbarui Laporan Mutasi Keamanan Harian beserta Seluruh 24 Baris Log Jam
     */
    public function storeOrUpdate(Request $request): RedirectResponse
    {
        $user = $request->user();
        $unitSppg = $user?->getCachedUnitSppg();
        $unitSppg?->loadMissing('settingKopDokumen');
        $unitId = $unitSppg?->id;
        $kopConfig = $unitId ? SettingKopDokumen::getActiveConfig($unitId) : null;

        $validated = $request->validate([
            'tanggal' => ['required', 'date'],
            'shift' => ['required', 'string', 'max:50'],
            'petugas_id' => ['nullable', 'exists:petugas,id'],
            'petugas_nama' => ['nullable', 'string', 'max:255'],
            'status_keseluruhan' => ['nullable', 'string', 'max:30'],
            'catatan_serah_terima' => ['nullable', 'string'],
            'details' => ['nullable', 'array'],
            'details.*.id' => ['nullable'],
            'details.*.jam' => ['required', 'string', 'max:50'],
            'details.*.is_next_day' => ['nullable', 'boolean'],
            'details.*.mutasi_tanggal' => ['nullable', 'date'],
            'details.*.waktu_cek' => ['nullable'],
            'details.*.petugas_id' => ['nullable'],
            'details.*.petugas_nama' => ['nullable', 'string', 'max:255'],
            'details.*.kondisi' => ['nullable', 'string'],
            'details.*.uraian_kejadian' => ['nullable', 'string'],
            'details.*.data_pengecekan' => ['nullable'],
            'details.*.latitude' => ['nullable', 'numeric'],
            'details.*.longitude' => ['nullable', 'numeric'],
            'details.*.lokasi_nama' => ['nullable', 'string', 'max:255'],
            'details.*.is_reported' => ['nullable', 'boolean'],
        ]);

        $hariPertama = $validated['tanggal'];
        $hariKedua = Carbon::parse($hariPertama)->addDay()->toDateString();

        // Cari nama petugas jika petugas_id dipilih
        $petugasNama = $validated['petugas_nama'] ?? null;
        if (!empty($validated['petugas_id'])) {
            $p = Petugas::when($unitId && !$user?->isSuperAdmin(), fn($q) => $q->where('unit_sppg_id', $unitId))
                ->find($validated['petugas_id']);
            if ($p) {
                $petugasNama = $p->nama;
            }
        }

        // Tentukan status keseluruhan berdasarkan details yang terlapor
        $reportedDetails = collect($validated['details'] ?? [])->filter(fn($d) => !empty($d['is_reported']) || !empty($d['waktu_cek']) || !empty($d['data_pengecekan']));
        $hasInsiden = $reportedDetails->contains('kondisi', 'Tidak Aman');
        $statusKeseluruhan = $hasInsiden ? 'Tidak Aman' : ($validated['status_keseluruhan'] ?? 'Aman');

        // Simpan / Update Induk Mutasi Hari Pertama
        $mutasi1Snap = !empty($validated['petugas_id']) && $unitId
            ? MasterHistoryService::petugasSnapshotOnDate($unitId, (int) $validated['petugas_id'], $hariPertama)
            : null;
        $mutasi1 = MutasiKeamanan::updateOrCreate(
            [
                'unit_sppg_id' => $unitId,
                'tanggal' => $hariPertama,
                'shift' => $validated['shift'],
            ],
            [
                'petugas_id' => $validated['petugas_id'] ?? null,
                'petugas_nama' => $petugasNama,
                'snapshot_petugas' => $mutasi1Snap,
                'status_keseluruhan' => $statusKeseluruhan,
                'catatan_serah_terima' => $validated['catatan_serah_terima'] ?? null,
                'created_by' => $user?->id,
            ]
        );

        $details = $validated['details'] ?? [];
        $hasNextDayReport = collect($details)->contains(fn($d) => !empty($d['is_next_day']) && (!empty($d['is_reported']) || !empty($d['id'])));

        $mutasi2 = null;
        if ($hasNextDayReport) {
            $mutasi2 = MutasiKeamanan::firstOrCreate(
                [
                    'unit_sppg_id' => $unitId,
                    'tanggal' => $hariKedua,
                    'shift' => $validated['shift'],
                ],
                [
                    'petugas_id' => $validated['petugas_id'] ?? null,
                    'petugas_nama' => $petugasNama,
                    'status_keseluruhan' => 'Aman',
                    'created_by' => $user?->id,
                ]
            );
        }

        foreach ($details as $d) {
            $isReported = !empty($d['is_reported']) || !empty($d['waktu_cek']) || !empty($d['data_pengecekan']) || !empty($d['latitude']);
            if (!$isReported && empty($d['id'])) {
                continue; // Jangan simpan baris kosong yang belum dilaporkan
            }

            // Abaikan baris sintesis izin atau serah terima (hanya simpan data checklist pos asli)
            if (!empty($d['id']) && (!is_numeric($d['id']) || str_starts_with((string)$d['id'], 'iz-') || str_starts_with((string)$d['id'], 'st-'))) {
                continue;
            }
            if (!empty($d['tipe_laporan']) && $d['tipe_laporan'] !== 'pengecekan') {
                continue;
            }

            $detPetugasNama = $d['petugas_nama'] ?? $petugasNama;
            if (!empty($d['petugas_id'])) {
                $dp = Petugas::when($unitId && !$user?->isSuperAdmin(), fn($q) => $q->where('unit_sppg_id', $unitId))
                    ->find($d['petugas_id']);
                if ($dp) $detPetugasNama = $dp->nama;
            }

            $detPetId = $d['petugas_id'] ?? $mutasi1->petugas_id;
            $detDateStr = (!empty($d['is_next_day']) && $mutasi2) ? $hariKedua : $hariPertama;
            $detSnap = ($detPetId && $unitId)
                ? MasterHistoryService::petugasSnapshotOnDate($unitId, (int) $detPetId, $detDateStr)
                : null;
            if ($detSnap && empty($d['petugas_id'])) {
                $detPetugasNama = $detSnap['nama'] ?? $detPetugasNama;
            }

            $detailData = [
                'waktu_cek' => !empty($d['waktu_cek']) ? $d['waktu_cek'] : Carbon::now()->format('H:i:s'),
                'petugas_id' => $detPetId,
                'petugas_nama' => $detPetugasNama,
                'snapshot_petugas' => $detSnap,
                'kondisi' => $d['kondisi'] ?: 'Aman',
                'uraian_kejadian' => $d['uraian_kejadian'] ?? 'Situasi aman terkendali, area steril dan terpantau normal.',
                'data_pengecekan' => $d['data_pengecekan'] ?? null,
                'latitude' => $d['latitude'] ?? null,
                'longitude' => $d['longitude'] ?? null,
                'lokasi_nama' => $d['lokasi_nama'] ?? 'Pos Keamanan',
            ];

            if (!empty($d['id'])) {
                MutasiKeamananDetail::where('id', $d['id'])
                    ->when($unitId && !$user?->isSuperAdmin(), fn($q) => $q->whereHas('mutasi', fn($mq) => $mq->where('unit_sppg_id', $unitId)))
                    ->update($detailData);
            } else {
                $targetMutasiId = (!empty($d['is_next_day']) && $mutasi2) ? $mutasi2->id : $mutasi1->id;
                MutasiKeamananDetail::create(array_merge($detailData, [
                    'mutasi_keamanan_id' => $targetMutasiId,
                    'jam' => $d['jam'],
                ]));
            }
        }

        return redirect()->route('keamanan.index', [
            'tanggal' => $validated['tanggal'],
            'shift' => $validated['shift'],
        ])->with('success', "Laporan Mutasi Keamanan siklus 24 jam ({$hariPertama} s/d {$hariKedua}) berhasil disimpan.");
    }

    protected function buildFotoUrl(?string $uuid, ?string $publicToken = null): ?string
    {
        if (!$uuid) {
            return null;
        }
        if ($publicToken) {
            return route('keamanan.public-foto', ['token' => $publicToken, 'uuid' => $uuid]);
        }
        return route('files.stream', ['uuid' => $uuid]);
    }

    protected function storeKeamananPhoto(
        UploadedFile $file,
        int $unitId,
        ?int $uploadedBy,
        $fileable,
        string $keterangan,
        ?string $oldUuid,
        TenantFileService $fileService
    ): TenantFile {
        if ((int) ($file->getSize() ?: 0) > 102400) {
            throw new \RuntimeException('Ukuran dokumentasi foto maksimal 100 KB.');
        }

        $record = $fileService->storeUploadedFile(
            $file,
            'keamanan',
            [
                'unit_sppg_id' => $unitId,
                'uploaded_by' => $uploadedBy,
                'visibility' => 'private',
                'date_partition' => true,
                'optimize_image' => false,
                'skip_quota' => false,
                'fileable' => $fileable,
                'metadata' => [
                    'source' => 'keamanan',
                    'keterangan' => $keterangan,
                ],
            ]
        );

        if ($oldUuid && $oldUuid !== $record->uuid) {
            $this->deleteKeamananPhotoByUuid($oldUuid, $unitId, $fileService);
        }

        return $record;
    }

    protected function deleteKeamananPhotoByUuid(?string $uuid, int $unitId, TenantFileService $fileService): void
    {
        if (!$uuid) {
            return;
        }
        $tf = TenantFile::query()
            ->where('uuid', $uuid)
            ->where('unit_sppg_id', $unitId)
            ->first();
        if ($tf) {
            $fileService->deleteFile($tf);
        }
    }

    protected function resolveBgnLogoUrl(int $unitId, ?string $publicToken = null): string
    {
        try {
            $slots = LogoResolverService::resolveAllForUnit($unitId);
            $slot = $slots[LogoResolverService::SLOT_KOP_KIRI] ?? null;
            if (is_array($slot) && !empty($slot['is_filled'])) {
                if (!empty($slot['uuid']) && $publicToken) {
                    return route('keamanan.public-logo', ['token' => $publicToken, 'uuid' => $slot['uuid']]);
                }
                if (!empty($slot['url'])) {
                    return (string) $slot['url'];
                }
            }
        } catch (\Throwable $e) {
            // fallback ke emblem BGN publik global
        }

        return asset('images/logo/BGN_LOGO_MAIN.png');
    }

    /**
     * Stream logo kop SPPG secara aman melalui token form keamanan publik.
     */
    public function publicStreamLogo(string $token, string $uuid, TenantFileService $fileService): StreamedResponse
    {
        $unitSppg = UnitSppg::where('token_keamanan', $token)
            ->orWhere('token_monitoring', $token)
            ->firstOrFail();

        $file = TenantFile::query()
            ->where('uuid', $uuid)
            ->where(function ($q) use ($unitSppg) {
                $q->where('unit_sppg_id', $unitSppg->id)
                  ->orWhere('visibility', 'public');
            })
            ->firstOrFail();

        return $fileService->streamResponse($file, false);
    }

    /**
     * Stream foto dokumentasi Keamanan melalui token monitoring/formulir publik yang sah.
     */
    public function publicStreamFoto(string $token, string $uuid, TenantFileService $fileService): StreamedResponse
    {
        $unitSppg = UnitSppg::where('token_monitoring', $token)
            ->orWhere('token_keamanan', $token)
            ->firstOrFail();

        $file = TenantFile::query()
            ->where('uuid', $uuid)
            ->where('unit_sppg_id', $unitSppg->id)
            ->where('category', 'keamanan')
            ->firstOrFail();

        return $fileService->streamResponse($file, false);
    }

    /**
     * Tambah / Simpan 1 Baris Pengecekan Jam Cepat (Quick Hourly Check)
     */
    public function quickCheck(Request $request, TenantFileService $fileService): RedirectResponse
    {
        $user = $request->user();
        $unitSppg = $user?->getCachedUnitSppg();
        $unitSppg?->loadMissing('settingKopDokumen');
        $unitId = $unitSppg?->id;
        $kopConfig = $unitId ? SettingKopDokumen::getActiveConfig($unitId) : null;

        $baseValidated = $request->validate([
            'tanggal' => ['required', 'date'],
            'shift' => ['required', 'string'],
            'jam' => ['required', 'string', 'max:50'],
            'is_next_day' => ['nullable', 'boolean'],
            'petugas_id' => ['nullable'],
            'kondisi' => ['required', 'string', 'in:Aman,Tidak Aman'],
            'uraian_kejadian' => ['required', 'string'],
            'latitude' => ['nullable', 'numeric'],
            'longitude' => ['nullable', 'numeric'],
            'lokasi_nama' => ['nullable', 'string', 'max:255'],
        ]);

        $targetDateCheck = !empty($baseValidated['is_next_day'])
            ? Carbon::parse($baseValidated['tanggal'])->addDay()->toDateString()
            : $baseValidated['tanggal'];

        $existingMutasi = MutasiKeamanan::where('unit_sppg_id', $unitId)
            ->where('tanggal', $targetDateCheck)
            ->where('shift', $baseValidated['shift'])
            ->first();
        $existingDetail = $existingMutasi
            ? MutasiKeamananDetail::where('mutasi_keamanan_id', $existingMutasi->id)
                ->where('jam', $baseValidated['jam'])
                ->first()
            : null;
        $hasExistingPhoto = !empty($existingDetail?->foto_uuid);

        $request->validate([
            'foto' => [$hasExistingPhoto ? 'nullable' : 'required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:100'],
        ], [
            'foto.required' => 'Dokumentasi foto langsung dari kamera wajib diambil.',
            'foto.image' => 'Dokumentasi wajib berupa berkas gambar yang valid.',
            'foto.max' => 'Ukuran dokumentasi foto maksimal 100 KB.',
        ]);

        $validated = $baseValidated;

        $petugas = !empty($validated['petugas_id'])
            ? Petugas::when($unitId && !$user?->isSuperAdmin(), fn($q) => $q->where('unit_sppg_id', $unitId))->find($validated['petugas_id'])
            : null;
        $petugasNama = $petugas?->nama ?? 'Petugas Keamanan';

        $targetDate = $validated['tanggal'];
        if (!empty($validated['is_next_day'])) {
            $targetDate = Carbon::parse($validated['tanggal'])->addDay()->toDateString();
        }

        $quickSnap = ($petugas && $unitId)
            ? (MasterHistoryService::petugasSnapshotOnDate($unitId, $petugas->id, $targetDate) ?? MasterHistoryService::buildPetugasSnapshot($petugas))
            : ($petugas ? MasterHistoryService::buildPetugasSnapshot($petugas) : null);

        $mutasi = MutasiKeamanan::firstOrCreate(
            [
                'unit_sppg_id' => $unitId,
                'tanggal' => $targetDate,
                'shift' => $validated['shift'],
            ],
            [
                'petugas_id' => $validated['petugas_id'] ?? null,
                'petugas_nama' => $petugasNama,
                'snapshot_petugas' => $quickSnap,
                'status_keseluruhan' => $validated['kondisi'],
                'created_by' => $user?->id,
            ]
        );

        // Update or create detail untuk rentang jam tersebut
        $detail = MutasiKeamananDetail::updateOrCreate(
            [
                'mutasi_keamanan_id' => $mutasi->id,
                'jam' => $validated['jam'],
            ],
            [
                'waktu_cek' => Carbon::now()->format('H:i:s'),
                'petugas_id' => $validated['petugas_id'] ?? $mutasi->petugas_id,
                'petugas_nama' => $petugasNama,
                'snapshot_petugas' => $quickSnap,
                'kondisi' => $validated['kondisi'],
                'uraian_kejadian' => $validated['uraian_kejadian'],
                'latitude' => $validated['latitude'] ?? null,
                'longitude' => $validated['longitude'] ?? null,
                'lokasi_nama' => $validated['lokasi_nama'] ?? 'Pos Keamanan',
            ]
        );

        if ($request->hasFile('foto') && $unitId) {
            $photoRecord = $this->storeKeamananPhoto(
                $request->file('foto'),
                $unitId,
                $user?->id,
                $detail,
                "Foto langsung Patroli Keamanan ({$validated['jam']}) oleh {$petugasNama}",
                $detail->foto_uuid,
                $fileService
            );
            $detail->update(['foto_uuid' => $photoRecord->uuid]);
        }

        return back()->with('success', "Pengecekan {$validated['jam']} berhasil dicatat.");
    }

    /**
     * Reverse geocode koordinat GPS menjadi alamat lengkap Indonesia (untuk Timemark foto keamanan).
     */
    protected function resolveAddressFromGps(float $lat, float $lng): string
    {
        $rLat = number_format($lat, 4, '.', '');
        $rLng = number_format($lng, 4, '.', '');
        $cacheKey = "keamanan_rev_geo_{$rLat}_{$rLng}";

        return (string) Cache::remember($cacheKey, now()->addMinutes(15), function () use ($lat, $lng) {
            try {
                $res = Http::withHeaders([
                    'User-Agent' => 'SIPEGE-Keamanan/1.0 (https://sipege.id)',
                    'Accept' => 'application/json',
                ])->timeout(5)->get('https://nominatim.openstreetmap.org/reverse', [
                    'format' => 'jsonv2',
                    'lat' => $lat,
                    'lon' => $lng,
                    'zoom' => 18,
                    'addressdetails' => 1,
                    'accept-language' => 'id',
                ]);

                if ($res->successful()) {
                    $json = $res->json();
                    $addr = is_array($json['address'] ?? null) ? $json['address'] : [];
                    $road = trim((string) ($addr['road'] ?? $addr['pedestrian'] ?? $addr['footway'] ?? ''));
                    $houseNo = trim((string) ($addr['house_number'] ?? ''));
                    $street = trim($road . ($houseNo ? " No. {$houseNo}" : ''));
                    $village = trim((string) ($addr['village'] ?? $addr['suburb'] ?? $addr['hamlet'] ?? $addr['neighbourhood'] ?? ''));
                    $district = trim((string) ($addr['city_district'] ?? $addr['municipality'] ?? ''));
                    $city = trim((string) ($addr['city'] ?? $addr['county'] ?? $addr['regency'] ?? ''));
                    $state = trim((string) ($addr['state'] ?? ''));
                    $postcode = trim((string) ($addr['postcode'] ?? ''));

                    $parts = array_values(array_unique(array_filter([
                        $street,
                        $village,
                        $district,
                        $city,
                        $state,
                        $postcode,
                    ])));

                    if (count($parts) >= 2) {
                        return implode(', ', $parts);
                    }
                    if (!empty($json['display_name'])) {
                        return (string) $json['display_name'];
                    }
                }
            } catch (\Throwable $e) {
                // Fallback di bawah
            }

            try {
                $res2 = Http::timeout(4)->get('https://api.bigdatacloud.net/data/reverse-geocode-client', [
                    'latitude' => $lat,
                    'longitude' => $lng,
                    'localityLanguage' => 'id',
                ]);
                if ($res2->successful()) {
                    $j2 = $res2->json();
                    $parts2 = array_values(array_unique(array_filter([
                        trim((string) ($j2['locality'] ?? '')),
                        trim((string) ($j2['city'] ?? '')),
                        trim((string) ($j2['principalSubdivision'] ?? '')),
                        trim((string) ($j2['countryName'] ?? '')),
                    ])));
                    if (!empty($parts2)) {
                        return implode(', ', $parts2);
                    }
                }
            } catch (\Throwable $e) {
                // Abaikan jika offline
            }

            return '';
        });
    }

    public function reverseGeocodeAuth(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
        ]);

        $address = $this->resolveAddressFromGps((float) $validated['lat'], (float) $validated['lng']);
        return response()->json([
            'success' => $address !== '',
            'address' => $address,
        ]);
    }

    public function reverseGeocodePublic(Request $request, string $token): JsonResponse
    {
        $unitSppg = UnitSppg::where('token_keamanan', $token)
            ->orWhere('token_monitoring', $token)
            ->firstOrFail();

        $validated = $request->validate([
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
        ]);

        $address = $this->resolveAddressFromGps((float) $validated['lat'], (float) $validated['lng']);
        return response()->json([
            'success' => $address !== '',
            'address' => $address ?: ($unitSppg->alamat_lengkap ?? ''),
        ]);
    }

    /**
     * Helper Parse Waktu dan Tanggal Menjadi Objek Carbon
     */
    protected function parseTimeCarbon(?string $tanggal, ?string $waktuStr): ?Carbon
    {
        if (!$tanggal || !$waktuStr) return null;
        $timeOnly = trim(preg_replace('/[^0-9:\.]/', '', $waktuStr));
        $timeOnly = str_replace('.', ':', $timeOnly);
        $parts = explode(':', $timeOnly);
        $h = str_pad($parts[0] ?? '0', 2, '0', STR_PAD_LEFT);
        $m = str_pad($parts[1] ?? '0', 2, '0', STR_PAD_LEFT);
        $s = str_pad($parts[2] ?? '0', 2, '0', STR_PAD_LEFT);
        try {
            return Carbon::parse("{$tanggal} {$h}:{$m}:{$s}");
        } catch (\Throwable $e) {
            return null;
        }
    }

    protected function parseHourFromWaktuStr(?string $waktuStr): ?int
    {
        if (!$waktuStr) return null;
        $clean = trim(str_ireplace('WITA', '', $waktuStr));
        if (preg_match('/^(\d{1,2})[\.:](\d{2})/', $clean, $m)) {
            return (int) $m[1];
        }
        return null;
    }

    /**
     * Simpan Catatan Izin Keluar Penjagaan (Termasuk Fase Izin, Keluar & Tujuan)
     */
    public function storeIzin(Request $request, TenantFileService $fileService): RedirectResponse
    {
        $user = $request->user();
        $unitSppg = $user?->getCachedUnitSppg();
        $unitSppg?->loadMissing('settingKopDokumen');
        $unitId = $unitSppg?->id;
        $kopConfig = $unitId ? SettingKopDokumen::getActiveConfig($unitId) : null;

        $validated = $request->validate([
            'tanggal' => ['required', 'date'],
            'shift' => ['nullable', 'string'],
            'petugas_id' => ['required', 'exists:petugas,id'],
            'keperluan' => ['required', 'string'],
            'tanggal_izin' => ['nullable', 'date'],
            'waktu_izin' => ['nullable', 'string', 'max:20'],
            'lokasi_izin' => ['nullable', 'string', 'max:255'],
            'lat_izin' => ['nullable', 'numeric'],
            'lng_izin' => ['nullable', 'numeric'],
            'tanggal_keluar' => ['required', 'date'],
            'waktu_keluar' => ['required', 'string', 'max:20'],
            'lokasi_awal' => ['nullable', 'string', 'max:255'],
            'lat_awal' => ['nullable', 'numeric'],
            'lng_awal' => ['nullable', 'numeric'],
            'lokasi_tujuan' => ['required', 'string', 'max:255'],
            'lat_tujuan' => ['nullable', 'numeric'],
            'lng_tujuan' => ['nullable', 'numeric'],
            'waktu_sampai_tujuan' => ['nullable', 'string', 'max:20'],
            'foto' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:100'],
        ], [
            'foto.required' => 'Dokumentasi foto langsung dari kamera wajib diambil.',
            'foto.image' => 'Dokumentasi wajib berupa berkas gambar yang valid.',
            'foto.max' => 'Ukuran dokumentasi foto maksimal 100 KB.',
        ]);

        $petugas = Petugas::when($unitId && !$user?->isSuperAdmin(), fn($q) => $q->where('unit_sppg_id', $unitId))
            ->findOrFail($validated['petugas_id']);

        // Pastikan induk mutasi keamanan ada
        $mutasi = MutasiKeamanan::firstOrCreate(
            [
                'unit_sppg_id' => $unitId,
                'tanggal' => $validated['tanggal'],
                'shift' => $validated['shift'] ?? '24 Jam',
            ],
            [
                'petugas_id' => $petugas->id,
                'petugas_nama' => $petugas->nama,
                'status_keseluruhan' => 'Aman',
                'created_by' => $user?->id,
            ]
        );

        $tglIzin = $validated['tanggal_izin'] ?? $validated['tanggal_keluar'];
        $wktIzin = $validated['waktu_izin'] ?? $validated['waktu_keluar'];
        $lokIzin = $validated['lokasi_izin'] ?? ($validated['lokasi_awal'] ?? 'Pos Penjagaan SPPG');
        $latIzin = $validated['lat_izin'] ?? ($validated['lat_awal'] ?? null);
        $lngIzin = $validated['lng_izin'] ?? ($validated['lng_awal'] ?? null);

        $izinSnap = $unitId
            ? (MasterHistoryService::petugasSnapshotOnDate($unitId, $petugas->id, $tglIzin) ?? MasterHistoryService::buildPetugasSnapshot($petugas))
            : MasterHistoryService::buildPetugasSnapshot($petugas);

        $izin = MutasiKeamananIzin::create([
            'mutasi_keamanan_id' => $mutasi->id,
            'petugas_id' => $petugas->id,
            'petugas_nama' => $petugas->nama,
            'snapshot_petugas' => $izinSnap,
            'keperluan' => $validated['keperluan'],
            'tanggal_izin' => $tglIzin,
            'waktu_izin' => $wktIzin,
            'lokasi_izin' => $lokIzin,
            'lat_izin' => $latIzin,
            'lng_izin' => $lngIzin,
            'tanggal_keluar' => $validated['tanggal_keluar'],
            'waktu_keluar' => $validated['waktu_keluar'],
            'lokasi_awal' => $validated['lokasi_awal'] ?? 'Pos Penjagaan SPPG',
            'lat_awal' => $validated['lat_awal'] ?? null,
            'lng_awal' => $validated['lng_awal'] ?? null,
            'lokasi_tujuan' => $validated['lokasi_tujuan'],
            'lat_tujuan' => $validated['lat_tujuan'] ?? null,
            'lng_tujuan' => $validated['lng_tujuan'] ?? null,
            'waktu_sampai_tujuan' => $validated['waktu_sampai_tujuan'] ?? null,
            'status' => 'Sedang Keluar',
        ]);

        if ($request->hasFile('foto') && $unitId) {
            $photoRecord = $this->storeKeamananPhoto(
                $request->file('foto'),
                $unitId,
                $user?->id,
                $izin,
                "Foto langsung Izin Keluar ({$validated['lokasi_tujuan']}) oleh {$petugas->nama}",
                null,
                $fileService
            );
            $izin->update(['foto_keluar_uuid' => $photoRecord->uuid]);
        }

        return back()->with('success', "Izin keluar penjagaan atas nama {$petugas->nama} berhasil dicatat.");
    }

    /**
     * Konfirmasi Kembali ke Penjagaan & Pelaporan Izin (Hitung Durasi Otomatis)
     */
    public function updateIzinKembali(Request $request, $id, TenantFileService $fileService): RedirectResponse
    {
        $user = $request->user();
        $unitId = $user?->getCachedUnitSppg()?->id;
        $izin = MutasiKeamananIzin::when(!$user?->isSuperAdmin(), fn($q) => $q->whereHas('mutasiKeamanan', fn($mq) => $mq->where('unit_sppg_id', $unitId ?: -1)))
            ->findOrFail($id);

        $validated = $request->validate([
            'tanggal_kembali' => ['required', 'date'],
            'waktu_kembali' => ['required', 'string', 'max:20'],
            'lokasi_kembali' => ['nullable', 'string', 'max:255'],
            'lat_kembali' => ['nullable', 'numeric'],
            'lng_kembali' => ['nullable', 'numeric'],
            'laporan_kegiatan' => ['required', 'string'],
            'foto' => [$izin->foto_kembali_uuid ? 'nullable' : 'required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:100'],
        ], [
            'foto.required' => 'Dokumentasi foto langsung dari kamera saat kembali wajib diambil.',
            'foto.image' => 'Dokumentasi wajib berupa berkas gambar yang valid.',
            'foto.max' => 'Ukuran dokumentasi foto maksimal 100 KB.',
        ]);

        // Hitung durasi waktu (Izin -> Keluar -> Kembali)
        $tglIzin = $izin->tanggal_izin?->toDateString() ?? $izin->tanggal_keluar?->toDateString();
        $wktIzin = $izin->waktu_izin ?? $izin->waktu_keluar;
        $cIzin = $this->parseTimeCarbon($tglIzin, $wktIzin);

        $tglKeluar = $izin->tanggal_keluar?->toDateString();
        $wktKeluar = $izin->waktu_keluar;
        $cKeluar = $this->parseTimeCarbon($tglKeluar, $wktKeluar);

        $cKembali = $this->parseTimeCarbon($validated['tanggal_kembali'], $validated['waktu_kembali']);

        $durasiKeluar = ($cKeluar && $cKembali) ? abs($cKembali->diffInMinutes($cKeluar)) : null;
        $durasiTotal = ($cIzin && $cKembali) ? abs($cKembali->diffInMinutes($cIzin)) : $durasiKeluar;

        $izin->update([
            'tanggal_kembali' => $validated['tanggal_kembali'],
            'waktu_kembali' => $validated['waktu_kembali'],
            'lokasi_kembali' => $validated['lokasi_kembali'] ?? 'Pos Penjagaan SPPG',
            'lat_kembali' => $validated['lat_kembali'] ?? null,
            'lng_kembali' => $validated['lng_kembali'] ?? null,
            'durasi_keluar_menit' => $durasiKeluar,
            'durasi_total_menit' => $durasiTotal,
            'status' => 'Sudah Kembali',
            'laporan_kegiatan' => $validated['laporan_kegiatan'],
        ]);

        $resolvedUnitId = $unitId ?: (int) ($izin->mutasiKeamanan?->unit_sppg_id ?? 0);
        if ($request->hasFile('foto') && $resolvedUnitId > 0) {
            $photoRecord = $this->storeKeamananPhoto(
                $request->file('foto'),
                $resolvedUnitId,
                $user?->id,
                $izin,
                "Foto langsung Kembali Jaga oleh {$izin->petugas_nama}",
                $izin->foto_kembali_uuid,
                $fileService
            );
            $izin->update(['foto_kembali_uuid' => $photoRecord->uuid]);
        }

        return back()->with('success', "Petugas {$izin->petugas_nama} telah dikonfirmasi kembali ke penjagaan.");
    }

    /**
     * Update Data Izin Keluar Penjagaan
     */
    public function updateIzin(Request $request, $id, TenantFileService $fileService): RedirectResponse
    {
        $user = $request->user();
        $unitId = $user?->getCachedUnitSppg()?->id;
        $izin = MutasiKeamananIzin::when(!$user?->isSuperAdmin(), fn($q) => $q->whereHas('mutasiKeamanan', fn($mq) => $mq->where('unit_sppg_id', $unitId ?: -1)))
            ->findOrFail($id);

        $validated = $request->validate([
            'petugas_id' => ['required', 'exists:petugas,id'],
            'keperluan' => ['required', 'string'],
            'lokasi_tujuan' => ['required', 'string', 'max:255'],
            'waktu_keluar' => ['required', 'string', 'max:20'],
            'lokasi_awal' => ['nullable', 'string', 'max:255'],
            'lat_awal' => ['nullable', 'numeric'],
            'lng_awal' => ['nullable', 'numeric'],
            'lat_tujuan' => ['nullable', 'numeric'],
            'lng_tujuan' => ['nullable', 'numeric'],
            'status' => ['required', 'in:Sedang Keluar,Sudah Kembali'],
            'waktu_kembali' => ['nullable', 'string', 'max:20'],
            'lokasi_kembali' => ['nullable', 'string', 'max:255'],
            'lat_kembali' => ['nullable', 'numeric'],
            'lng_kembali' => ['nullable', 'numeric'],
            'laporan_kegiatan' => ['nullable', 'string'],
            'foto_keluar' => [$izin->foto_keluar_uuid ? 'nullable' : 'required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:100'],
            'foto_kembali' => [
                ($request->input('status') === 'Sudah Kembali' && empty($izin->foto_kembali_uuid)) ? 'required' : 'nullable',
                'file',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:100',
            ],
        ], [
            'foto_keluar.required' => 'Dokumentasi foto langsung saat keluar wajib diambil.',
            'foto_keluar.max' => 'Ukuran foto keluar maksimal 100 KB.',
            'foto_kembali.required' => 'Dokumentasi foto langsung saat kembali wajib diambil.',
            'foto_kembali.max' => 'Ukuran foto kembali maksimal 100 KB.',
        ]);

        $petugas = Petugas::when($unitId && !$user?->isSuperAdmin(), fn($q) => $q->where('unit_sppg_id', $unitId))
            ->findOrFail($validated['petugas_id']);

        $durasiKeluar = $izin->durasi_keluar_menit;
        if ($validated['status'] === 'Sudah Kembali' && !empty($validated['waktu_kembali'])) {
            $tglKeluar = $izin->tanggal_keluar?->toDateString() ?? date('Y-m-d');
            $cKeluar = $this->parseTimeCarbon($tglKeluar, $validated['waktu_keluar']);
            $tglKembali = $izin->tanggal_kembali?->toDateString() ?? $tglKeluar;
            $cKembali = $this->parseTimeCarbon($tglKembali, $validated['waktu_kembali']);
            if ($cKeluar && $cKembali) {
                $durasiKeluar = abs($cKembali->diffInMinutes($cKeluar));
            }
        }

        $izin->update([
            'petugas_id' => $petugas->id,
            'petugas_nama' => $petugas->nama,
            'keperluan' => $validated['keperluan'],
            'lokasi_tujuan' => $validated['lokasi_tujuan'],
            'waktu_keluar' => $validated['waktu_keluar'],
            'lokasi_awal' => $validated['lokasi_awal'] ?? 'Pos Penjagaan SPPG',
            'lat_awal' => $validated['lat_awal'] ?? null,
            'lng_awal' => $validated['lng_awal'] ?? null,
            'lat_tujuan' => $validated['lat_tujuan'] ?? null,
            'lng_tujuan' => $validated['lng_tujuan'] ?? null,
            'status' => $validated['status'],
            'waktu_kembali' => $validated['waktu_kembali'] ?? null,
            'lokasi_kembali' => $validated['lokasi_kembali'] ?? null,
            'lat_kembali' => $validated['lat_kembali'] ?? null,
            'lng_kembali' => $validated['lng_kembali'] ?? null,
            'laporan_kegiatan' => $validated['laporan_kegiatan'] ?? null,
            'durasi_keluar_menit' => $durasiKeluar,
        ]);

        $resolvedUnitId = $unitId ?: (int) ($izin->mutasiKeamanan?->unit_sppg_id ?? 0);
        if ($resolvedUnitId > 0) {
            if ($request->hasFile('foto_keluar')) {
                $rec = $this->storeKeamananPhoto(
                    $request->file('foto_keluar'),
                    $resolvedUnitId,
                    $user?->id,
                    $izin,
                    "Foto langsung Izin Keluar ({$validated['lokasi_tujuan']}) oleh {$petugas->nama}",
                    $izin->foto_keluar_uuid,
                    $fileService
                );
                $izin->update(['foto_keluar_uuid' => $rec->uuid]);
            }
            if ($request->hasFile('foto_kembali')) {
                $recK = $this->storeKeamananPhoto(
                    $request->file('foto_kembali'),
                    $resolvedUnitId,
                    $user?->id,
                    $izin,
                    "Foto langsung Kembali Jaga oleh {$petugas->nama}",
                    $izin->foto_kembali_uuid,
                    $fileService
                );
                $izin->update(['foto_kembali_uuid' => $recK->uuid]);
            }
        }

        return back()->with('success', "Data izin keluar {$petugas->nama} berhasil diperbarui.");
    }

    /**
     * Hapus Data Izin Keluar
     */
    public function destroyIzin(Request $request, $id, TenantFileService $fileService): RedirectResponse
    {
        $user = $request->user();
        $unitId = $user?->getCachedUnitSppg()?->id;
        $izin = MutasiKeamananIzin::when(!$user?->isSuperAdmin(), fn($q) => $q->whereHas('mutasiKeamanan', fn($mq) => $mq->where('unit_sppg_id', $unitId ?: -1)))
            ->findOrFail($id);
        $resolvedUnitId = $unitId ?: (int) ($izin->mutasiKeamanan?->unit_sppg_id ?? 0);
        if ($resolvedUnitId > 0) {
            $this->deleteKeamananPhotoByUuid($izin->foto_keluar_uuid, $resolvedUnitId, $fileService);
            $this->deleteKeamananPhotoByUuid($izin->foto_diluar_uuid, $resolvedUnitId, $fileService);
            $this->deleteKeamananPhotoByUuid($izin->foto_kembali_uuid, $resolvedUnitId, $fileService);
        }
        $nama = $izin->petugas_nama;
        $izin->delete();

        return back()->with('success', "Catatan izin keluar {$nama} berhasil dihapus.");
    }

    /**
     * Update Data Serah Terima Jaga Keamanan
     */
    public function updateSerahTerima(Request $request, $id, TenantFileService $fileService): RedirectResponse
    {
        $user = $request->user();
        $unitId = $user?->getCachedUnitSppg()?->id;
        $serahTerima = MutasiKeamananSerahTerima::when(!$user?->isSuperAdmin(), fn($q) => $q->whereHas('mutasi', fn($mq) => $mq->where('unit_sppg_id', $unitId ?: -1)))
            ->findOrFail($id);

        $validated = $request->validate([
            'petugas_id' => ['required', 'exists:petugas,id'],
            'jenis' => ['required', 'in:Masuk Jaga,Lepas Jaga'],
            'waktu' => ['required', 'string', 'max:20'],
            'catatan' => ['nullable', 'string'],
            'lokasi_nama' => ['nullable', 'string', 'max:255'],
            'latitude' => ['nullable', 'numeric'],
            'longitude' => ['nullable', 'numeric'],
            'foto' => [$serahTerima->foto_uuid ? 'nullable' : 'required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:100'],
        ], [
            'foto.required' => 'Dokumentasi foto langsung dari kamera wajib diambil.',
            'foto.max' => 'Ukuran dokumentasi foto maksimal 100 KB.',
        ]);

        $petugas = Petugas::when($unitId && !$user?->isSuperAdmin(), fn($q) => $q->where('unit_sppg_id', $unitId))
            ->findOrFail($validated['petugas_id']);

        $serahTerima->update([
            'petugas_id' => $petugas->id,
            'petugas_nama' => $petugas->nama,
            'jenis' => $validated['jenis'],
            'waktu' => $validated['waktu'],
            'catatan' => $validated['catatan'] ?? null,
            'lokasi_nama' => $validated['lokasi_nama'] ?? 'Pos Penjagaan SPPG',
            'latitude' => $validated['latitude'] ?? null,
            'longitude' => $validated['longitude'] ?? null,
        ]);

        $resolvedUnitId = $unitId ?: (int) ($serahTerima->mutasi?->unit_sppg_id ?? 0);
        if ($request->hasFile('foto') && $resolvedUnitId > 0) {
            $rec = $this->storeKeamananPhoto(
                $request->file('foto'),
                $resolvedUnitId,
                $user?->id,
                $serahTerima,
                "Foto langsung Serah Terima ({$validated['jenis']}) oleh {$petugas->nama}",
                $serahTerima->foto_uuid,
                $fileService
            );
            $serahTerima->update(['foto_uuid' => $rec->uuid]);
        }

        return back()->with('success', "Laporan serah terima {$petugas->nama} berhasil diperbarui.");
    }

    /**
     * Hapus Data Serah Terima Jaga Keamanan
     */
    public function destroySerahTerima(Request $request, $id, TenantFileService $fileService): RedirectResponse
    {
        $user = $request->user();
        $unitId = $user?->getCachedUnitSppg()?->id;
        $serahTerima = MutasiKeamananSerahTerima::when(!$user?->isSuperAdmin(), fn($q) => $q->whereHas('mutasi', fn($mq) => $mq->where('unit_sppg_id', $unitId ?: -1)))
            ->findOrFail($id);
        $resolvedUnitId = $unitId ?: (int) ($serahTerima->mutasi?->unit_sppg_id ?? 0);
        if ($resolvedUnitId > 0) {
            $this->deleteKeamananPhotoByUuid($serahTerima->foto_uuid, $resolvedUnitId, $fileService);
        }
        $nama = $serahTerima->petugas_nama ?: 'Petugas';
        $serahTerima->delete();

        return back()->with('success', "Laporan serah terima {$nama} berhasil dihapus.");
    }

    /**
     * Hapus 1 Log Detail Jam
     */
    public function destroyDetail(Request $request, $id, TenantFileService $fileService): RedirectResponse
    {
        $user = $request->user();
        $unitId = $user?->getCachedUnitSppg()?->id;
        $detail = MutasiKeamananDetail::when(!$user?->isSuperAdmin(), fn($q) => $q->whereHas('mutasi', fn($mq) => $mq->where('unit_sppg_id', $unitId ?: -1)))
            ->findOrFail($id);
        $resolvedUnitId = $unitId ?: (int) ($detail->mutasi?->unit_sppg_id ?? 0);
        if ($resolvedUnitId > 0) {
            $this->deleteKeamananPhotoByUuid($detail->foto_uuid, $resolvedUnitId, $fileService);
        }
        $jam = $detail->jam;
        $detail->delete();

        return back()->with('success', "Log pengecekan {$jam} berhasil direset.");
    }

    /**
     * Hapus Seluruh Mutasi Tanggal Tersebut
     */
    public function destroy(Request $request, $id, TenantFileService $fileService): RedirectResponse
    {
        $user = $request->user();
        $unitId = $user?->getCachedUnitSppg()?->id;
        $mutasi = MutasiKeamanan::with(['details', 'izins', 'serahTerimas'])
            ->when(!$user?->isSuperAdmin(), fn($q) => $q->where('unit_sppg_id', $unitId ?: -1))
            ->findOrFail($id);
        $resolvedUnitId = (int) ($mutasi->unit_sppg_id ?: $unitId ?: 0);
        if ($resolvedUnitId > 0) {
            foreach ($mutasi->details as $d) {
                $this->deleteKeamananPhotoByUuid($d->foto_uuid, $resolvedUnitId, $fileService);
            }
            foreach ($mutasi->izins as $iz) {
                $this->deleteKeamananPhotoByUuid($iz->foto_keluar_uuid, $resolvedUnitId, $fileService);
                $this->deleteKeamananPhotoByUuid($iz->foto_diluar_uuid, $resolvedUnitId, $fileService);
                $this->deleteKeamananPhotoByUuid($iz->foto_kembali_uuid, $resolvedUnitId, $fileService);
            }
            foreach ($mutasi->serahTerimas as $st) {
                $this->deleteKeamananPhotoByUuid($st->foto_uuid, $resolvedUnitId, $fileService);
            }
        }
        $tgl = $mutasi->tanggal->format('d/m/Y');
        $mutasi->delete();

        return redirect()->route('keamanan.index')->with('success', "Laporan mutasi keamanan tanggal {$tgl} berhasil dihapus.");
    }

    /**
     * Generate Ulang Token Link Publik Keamanan
     */
    public function regenerateToken(Request $request): RedirectResponse
    {
        $user = $request->user();
        $unitSppg = $user?->getCachedUnitSppg();

        if ($unitSppg) {
            $oldTokens = $unitSppg->old_tokens_keamanan ?? [];
            if (!empty($unitSppg->token_keamanan)) {
                $oldTokens[] = $unitSppg->token_keamanan;
            }

            $unitSppg->update([
                'token_keamanan' => Str::random(24),
                'old_tokens_keamanan' => array_values(array_unique($oldTokens)),
            ]);
        }

        return back()->with('success', "Link formulir input tim keamanan berhasil diperbarui! Link lama otomatis dinonaktifkan.");
    }

    /**
     * Generate Ulang Token Link Monitoring Keamanan Realtime
     */
    public function regenerateMonitoringToken(Request $request): RedirectResponse
    {
        $user = $request->user();
        $unitSppg = $user?->getCachedUnitSppg();

        if ($unitSppg) {
            $oldTokens = $unitSppg->old_tokens_monitoring ?? [];
            if (!empty($unitSppg->token_monitoring)) {
                $oldTokens[] = $unitSppg->token_monitoring;
            }

            $unitSppg->update([
                'token_monitoring' => Str::random(24),
                'old_tokens_monitoring' => array_values(array_unique($oldTokens)),
            ]);
        }

        return back()->with('success', "Link monitoring keamanan realtime berhasil diperbarui! Link lama otomatis dinonaktifkan.");
    }

    /**
     * Tampilan Formulir Mandiri Tim Keamanan (Akses Cepat Smartphone / Google Form Style)
     */
    public function publicForm(string $token): Response
    {
        $unitSppg = UnitSppg::where('token_keamanan', $token)->first();

        // Jika token tidak ditemukan di token aktif, periksa apakah token lama atau tidak valid
        if (!$unitSppg) {
            $unitOld = UnitSppg::whereJsonContains('old_tokens_keamanan', $token)->first();
            if ($unitOld) {
                return Inertia::render('Keamanan/LinkBerubah', [
                    'unitSppg' => $unitOld->only(['id', 'nama', 'kode_sppg', 'alamat_lengkap']),
                    'isOldToken' => true,
                ]);
            }
            abort(404, 'Tautan formulir keamanan tidak ditemukan atau telah kedaluwarsa.');
        }

        $unitId = $unitSppg->id;
        $nowWita = Carbon::now('Asia/Makassar');
        $tanggal = $nowWita->toDateString();

        // 2 Petugas Keamanan Resmi
        $petugasKeamanan = Petugas::where('unit_sppg_id', $unitId)
            ->where(function ($q) {
                $q->whereRaw('LOWER(jabatan) LIKE ?', ['%keamanan%'])
                  ->orWhereRaw('LOWER(jabatan) LIKE ?', ['%security%'])
                  ->orWhereRaw('LOWER(jabatan) LIKE ?', ['%satpam%']);
            })
            ->where('status', 'Aktif')
            ->orderBy('urutan', 'asc')
            ->orderBy('nama', 'asc')
            ->get(['id', 'nama', 'jabatan', 'no_telp']);

        if ($petugasKeamanan->isEmpty()) {
            $petugasKeamanan = Petugas::where('unit_sppg_id', $unitId)
                ->where('status', 'Aktif')
                ->orderBy('urutan', 'asc')
                ->orderBy('nama', 'asc')
                ->take(2)
                ->get(['id', 'nama', 'jabatan', 'no_telp']);
        }

        // Seluruh Petugas SPPG Aktif (untuk kendala/catatan personil SPPG)
        $petugasSppgAktif = Petugas::where('unit_sppg_id', $unitId)
            ->where('status', 'Aktif')
            ->orderBy('urutan', 'asc')
            ->orderBy('nama', 'asc')
            ->get(['id', 'nama', 'jabatan', 'no_telp']);

        // Cari rentang jam otomatis saat ini (WITA / UTC+8)
        $currentHour = $nowWita->hour;
        $h1 = str_pad($currentHour, 2, '0', STR_PAD_LEFT);
        $h2 = str_pad(($currentHour + 1) % 24, 2, '0', STR_PAD_LEFT);
        $defaultIntervalJam = "{$h1}.00 - {$h2}.00 WITA";

        // Mutasi aktif hari ini
        $mutasiAktif = MutasiKeamanan::with(['details', 'izins', 'serahTerimas'])
            ->where('unit_sppg_id', $unitId)
            ->where('tanggal', $tanggal)
            ->first();

        if ($mutasiAktif) {
            foreach ($mutasiAktif->details as $d) {
                $d->foto_url = $this->buildFotoUrl($d->foto_uuid, $token);
            }
            foreach ($mutasiAktif->izins as $iz) {
                $iz->foto_keluar_url = $this->buildFotoUrl($iz->foto_keluar_uuid, $token);
                $iz->foto_diluar_url = $this->buildFotoUrl($iz->foto_diluar_uuid ?: $iz->foto_keluar_uuid, $token);
                $iz->foto_kembali_url = $this->buildFotoUrl($iz->foto_kembali_uuid, $token);
            }
            foreach ($mutasiAktif->serahTerimas as $st) {
                $st->foto_url = $this->buildFotoUrl($st->foto_uuid, $token);
            }
        }

        return Inertia::render('Keamanan/PublicForm', [
            'unitSppg' => $unitSppg->only(['id', 'nama', 'kode_sppg', 'alamat_lengkap', 'latitude', 'longitude']),
            'bgnLogoUrl' => $this->resolveBgnLogoUrl($unitId, $token),
            'token' => $token,
            'todayDate' => $tanggal,
            'defaultIntervalJam' => $defaultIntervalJam,
            'serverTimeWita' => $nowWita->format('H:i:s'),
            'petugasKeamanan' => $petugasKeamanan,
            'petugasSppgAktif' => $petugasSppgAktif,
            'mutasiAktif' => $mutasiAktif,
        ]);
    }

    /**
     * Simpan Laporan Pengecekan Jam dari Link Mandiri Tim Keamanan
     * Jam & waktu otomatis realtime WITA dan otomatis dicocokkan ke baris jam yang berkesesuaian
     */
    public function publicStoreJam(Request $request, string $token, TenantFileService $fileService): RedirectResponse
    {
        $unitSppg = UnitSppg::where('token_keamanan', $token)->first();
        if (!$unitSppg) {
            return redirect()->route('keamanan.public-form', ['token' => $token]);
        }
        $unitId = $unitSppg->id;

        // Validasi: Petugas, Koordinat GPS, Foto Langsung Maks 100 KB, dan Data Pengecekan
        $validated = $request->validate([
            'petugas_id' => ['required', 'exists:petugas,id'],
            'lokasi_nama' => ['required', 'string', 'max:255'],
            'latitude' => ['required', 'numeric'],
            'longitude' => ['required', 'numeric'],
            'data_pengecekan' => ['required', 'array'],
            'data_pengecekan.catatan_tambahan' => ['required', 'string'],
            'foto' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:100'],
        ], [
            'petugas_id.required' => 'Nama petugas yang bertugas jaga wajib dipilih.',
            'lokasi_nama.required' => 'Tempat Posisi Pengecekan Terakhir wajib diisi.',
            'latitude.required' => 'Titik koordinat lokasi GPS wajib direkam dengan mengklik tombol "Ambil Lokasi".',
            'longitude.required' => 'Titik koordinat lokasi GPS wajib direkam dengan mengklik tombol "Ambil Lokasi".',
            'data_pengecekan.required' => 'Kondisi lingkungan SPPG wajib diisi.',
            'data_pengecekan.catatan_tambahan.required' => 'Catatan Tambahan wajib diisi.',
            'foto.required' => 'Dokumentasi foto langsung dari kamera wajib diambil.',
            'foto.image' => 'Dokumentasi wajib berupa gambar yang valid.',
            'foto.max' => 'Ukuran dokumentasi foto maksimal 100 KB.',
        ]);

        $petugas = Petugas::where('unit_sppg_id', $unitId)->findOrFail($validated['petugas_id']);

        $dataPengecekan = $request->input('data_pengecekan', []);
        $cuaca = $dataPengecekan['cuaca'] ?? 'Cerah';
        $pengecekanUmum = $dataPengecekan['pengecekan_umum'] ?? [];
        $lingkunganKerja = $dataPengecekan['lingkungan_kerja'] ?? [];
        $catatanTambahan = trim($dataPengecekan['catatan_tambahan'] ?? '');

        // Evaluasi apakah terdapat item Tidak Aman / Kendala
        $insidenList = [];
        $rutinList = [];

        foreach ($pengecekanUmum as $item) {
            $key = $item['key'] ?? '';
            $label = $item['label'] ?? '';
            $status = $item['status'] ?? '';
            $uraian = trim($item['uraian'] ?? '');

            // Kedatangan Supplier dan Kunjungan Tamu adalah aktivitas rutin (BUKAN kendala, tetap aman)
            $isRoutineActivity = ($key === 'kunjungan_tamu' || $key === 'kedatangan_supplier' ||
                stripos($label, 'tamu') !== false || stripos($label, 'supplier') !== false);

            if ($status === 'Tidak Aman') {
                $insidenList[] = "{$label} (Tidak Aman" . ($uraian ? ": {$uraian}" : "") . ")";
            } elseif ($status === 'Ada') {
                if ($isRoutineActivity) {
                    $rutinList[] = "{$label}: " . ($uraian ?: 'Ada');
                } else {
                    $insidenList[] = "{$label} (Ada" . ($uraian ? ": {$uraian}" : "") . ")";
                }
            }
        }

        foreach ($lingkunganKerja as $item) {
            $label = $item['label'] ?? '';
            $status = $item['status'] ?? '';
            $uraian = trim($item['uraian'] ?? '');
            if ($status === 'Tidak Aman') {
                $insidenList[] = "{$label} (Tidak Aman" . ($uraian ? ": {$uraian}" : "") . ")";
            }
        }

        // Kedatangan Supplier & Kunjungan Tamu tidak memicu Tidak Aman (Kondisi tetap Aman jika tidak ada insiden)
        $kondisi = count($insidenList) > 0 ? 'Tidak Aman' : 'Aman';

        // Susun ringkasan uraian untuk display tabel / cetak
        $uraianParts = [];
        $uraianParts[] = "Cuaca: {$cuaca}";
        if (!empty($insidenList)) {
            $uraianParts[] = "Perhatian: " . implode(', ', $insidenList);
        } else {
            $uraianParts[] = "Kondisi Lingkungan SPPG: Seluruh item aman & kondusif";
        }
        if (!empty($rutinList)) {
            $uraianParts[] = "Aktivitas: " . implode(' | ', $rutinList);
        }
        if (!empty($catatanTambahan)) {
            $uraianParts[] = "Catatan: {$catatanTambahan}";
        }
        $ringkasanUraian = implode(' | ', $uraianParts);

        // Waktu otomatis realtime WITA (Asia/Makassar)
        $now = Carbon::now('Asia/Makassar');
        $tanggal = $now->toDateString();
        $currentHour = $now->hour;
        $h1 = str_pad($currentHour, 2, '0', STR_PAD_LEFT);
        $h2 = str_pad(($currentHour + 1) % 24, 2, '0', STR_PAD_LEFT);
        $matchingJam = "{$h1}.00 - {$h2}.00 WITA";
        $waktuCek = $now->format('H:i:s');

        $pubSnap = MasterHistoryService::petugasSnapshotOnDate($unitId, $petugas->id, $tanggal)
            ?? MasterHistoryService::buildPetugasSnapshot($petugas);

        // Pastikan Induk Mutasi Hari ini ada
        $mutasi = MutasiKeamanan::firstOrCreate(
            [
                'unit_sppg_id' => $unitId,
                'tanggal' => $tanggal,
                'shift' => '24 Jam',
            ],
            [
                'petugas_id' => $petugas->id,
                'petugas_nama' => $petugas->nama,
                'snapshot_petugas' => $pubSnap,
                'status_keseluruhan' => $kondisi,
            ]
        );

        // Jika kondisi 'Tidak Aman', update status induk
        if ($kondisi === 'Tidak Aman') {
            $mutasi->update(['status_keseluruhan' => 'Tidak Aman']);
        }

        // Simpan setiap laporan pengecekan sebagai baris baru (bisa > 1 laporan dalam rentang jam yang sama)
        $detail = MutasiKeamananDetail::create([
            'mutasi_keamanan_id' => $mutasi->id,
            'jam' => $matchingJam,
            'waktu_cek' => $waktuCek,
            'petugas_id' => $petugas->id,
            'petugas_nama' => $petugas->nama,
            'snapshot_petugas' => $pubSnap,
            'kondisi' => $kondisi,
            'uraian_kejadian' => $ringkasanUraian,
            'data_pengecekan' => $dataPengecekan,
            'latitude' => $validated['latitude'],
            'longitude' => $validated['longitude'],
            'lokasi_nama' => $validated['lokasi_nama'],
        ]);

        if ($request->hasFile('foto')) {
            $photoRecord = $this->storeKeamananPhoto(
                $request->file('foto'),
                $unitId,
                $unitSppg->user_id,
                $detail,
                "Foto langsung Patroli Keamanan ({$matchingJam}) oleh {$petugas->nama}",
                null,
                $fileService
            );
            $detail->update(['foto_uuid' => $photoRecord->uuid]);
        }

        return back()->with('success', "Laporan jam {$matchingJam} (Pukul {$waktuCek} WITA) oleh {$petugas->nama} berhasil otomatis tersimpan ke Buku Mutasi!");
    }

    /**
     * Simpan Laporan Keluar Jaga dari Link Mandiri Smartphone (Waktu Otomatis Realtime WITA)
     */
    public function publicStoreIzin(Request $request, string $token, TenantFileService $fileService): RedirectResponse
    {
        $unitSppg = UnitSppg::where('token_keamanan', $token)->first();
        if (!$unitSppg) {
            return redirect()->route('keamanan.public-form', ['token' => $token]);
        }
        $unitId = $unitSppg->id;

        $validated = $request->validate([
            'petugas_id' => ['required', 'exists:petugas,id'],
            'lokasi_tujuan' => ['required', 'string', 'max:255'],
            'keperluan' => ['required', 'string', 'min:3'],
            'latitude' => ['nullable', 'numeric'],
            'longitude' => ['nullable', 'numeric'],
            'lat_awal' => ['nullable', 'numeric'],
            'lng_awal' => ['nullable', 'numeric'],
            'lat_tujuan' => ['nullable', 'numeric'],
            'lng_tujuan' => ['nullable', 'numeric'],
            'lat_kembali' => ['nullable', 'numeric'],
            'lng_kembali' => ['nullable', 'numeric'],
            'foto' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:100'],
        ], [
            'petugas_id.required' => 'Nama Petugas Jaga wajib dipilih.',
            'lokasi_tujuan.required' => 'Tempat Tujuan Ijin wajib diisi.',
            'keperluan.required' => 'Keperluan Ijin Keluar wajib diisi.',
            'foto.required' => 'Dokumentasi foto langsung dari kamera wajib diambil.',
            'foto.image' => 'Dokumentasi wajib berupa gambar yang valid.',
            'foto.max' => 'Ukuran dokumentasi foto maksimal 100 KB.',
        ]);

        $lat = $validated['latitude'] ?? $validated['lat_awal'] ?? $validated['lat_tujuan'] ?? null;
        $lng = $validated['longitude'] ?? $validated['lng_awal'] ?? $validated['lng_tujuan'] ?? null;

        if ($lat === null || $lng === null) {
            return back()->withErrors(['latitude' => 'Titik Lokasi Pengecekan Terakhir (koordinat GPS) wajib diambil.']);
        }

        $petugas = Petugas::where('unit_sppg_id', $unitId)->findOrFail($validated['petugas_id']);
        $now = Carbon::now('Asia/Makassar');
        $tanggal = $now->toDateString();
        $waktu = $now->format('H.i') . ' WITA';

        $mutasi = MutasiKeamanan::firstOrCreate(
            [
                'unit_sppg_id' => $unitId,
                'tanggal' => $tanggal,
                'shift' => '24 Jam',
            ],
            [
                'petugas_id' => $petugas->id,
                'petugas_nama' => $petugas->nama,
                'status_keseluruhan' => 'Aman',
            ]
        );

        $hasKembali = !empty($validated['lat_kembali']) && !empty($validated['lng_kembali']);
        $status = $hasKembali ? 'Sudah Kembali' : 'Sedang Keluar';

        $pubIzinSnap = MasterHistoryService::petugasSnapshotOnDate($unitId, $petugas->id, $tanggal)
            ?? MasterHistoryService::buildPetugasSnapshot($petugas);

        $izinCreated = MutasiKeamananIzin::create([
            'mutasi_keamanan_id' => $mutasi->id,
            'petugas_id' => $petugas->id,
            'petugas_nama' => $petugas->nama,
            'snapshot_petugas' => $pubIzinSnap,
            'keperluan' => $validated['keperluan'],
            'tanggal_izin' => $tanggal,
            'waktu_izin' => $waktu,
            'lokasi_izin' => 'Pos Penjagaan SPPG',
            'lat_izin' => $lat,
            'lng_izin' => $lng,
            'tanggal_keluar' => $tanggal,
            'waktu_keluar' => $waktu,
            'lokasi_awal' => 'Pos Penjagaan SPPG',
            'lat_awal' => $lat,
            'lng_awal' => $lng,
            'lokasi_tujuan' => $validated['lokasi_tujuan'],
            'lat_tujuan' => $lat,
            'lng_tujuan' => $lng,
            'tanggal_kembali' => $hasKembali ? $tanggal : null,
            'waktu_kembali' => $hasKembali ? $waktu : null,
            'lokasi_kembali' => 'Pos Penjagaan SPPG',
            'lat_kembali' => $validated['lat_kembali'] ?? null,
            'lng_kembali' => $validated['lng_kembali'] ?? null,
            'status' => $status,
            'laporan_kegiatan' => $hasKembali ? 'Telah kembali ke pos penjagaan.' : "Petugas izin keluar menuju {$validated['lokasi_tujuan']} untuk keperluan: {$validated['keperluan']}.",
        ]);

        if ($request->hasFile('foto')) {
            $photoRecord = $this->storeKeamananPhoto(
                $request->file('foto'),
                $unitId,
                $unitSppg->user_id,
                $izinCreated,
                "Foto langsung Keluar Jaga ({$validated['lokasi_tujuan']}) oleh {$petugas->nama}",
                null,
                $fileService
            );
            $izinCreated->update(['foto_keluar_uuid' => $photoRecord->uuid]);
        }

        return back()->with('success', "Laporan Keluar Jaga atas nama {$petugas->nama} pada pukul {$waktu} berhasil dicatat!");
    }

    /**
     * Simpan Laporan Sedang Diluar dari Link Mandiri Smartphone (Tab Sedang Diluar)
     */
    public function publicStoreSedangDiluar(Request $request, string $token, TenantFileService $fileService): RedirectResponse
    {
        $unitSppg = UnitSppg::where('token_keamanan', $token)->first();
        if (!$unitSppg) {
            abort(404, 'Token formulir keamanan tidak valid.');
        }
        $unitId = $unitSppg->id;

        $validated = $request->validate([
            'petugas_id' => ['required', 'exists:petugas,id'],
            'lokasi_nama' => ['nullable', 'string', 'max:255'],
            'latitude' => ['required', 'numeric'],
            'longitude' => ['required', 'numeric'],
            'foto' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:100'],
        ], [
            'petugas_id.required' => 'Nama Petugas Keamanan wajib dipilih.',
            'latitude.required' => 'Titik Lokasi Pengecekan Terakhir (koordinat GPS) wajib diambil.',
            'longitude.required' => 'Titik Lokasi Pengecekan Terakhir (koordinat GPS) wajib diambil.',
            'foto.required' => 'Dokumentasi foto langsung dari kamera wajib diambil.',
            'foto.image' => 'Dokumentasi wajib berupa gambar yang valid.',
            'foto.max' => 'Ukuran dokumentasi foto maksimal 100 KB.',
        ]);

        $petugas = Petugas::where('unit_sppg_id', $unitId)->findOrFail($validated['petugas_id']);
        $petugasNama = $petugas->nama;
        $lokasiNama = !empty($validated['lokasi_nama']) ? trim($validated['lokasi_nama']) : 'Sedang di Luar Pos SPPG';

        $now = Carbon::now('Asia/Makassar');
        $today = $now->toDateString();
        $waktuStr = $now->format('H.i') . ' WITA';

        // 1. Dapatkan / buat Mutasi Keamanan aktif hari ini
        $mutasi = MutasiKeamanan::firstOrCreate(
            [
                'unit_sppg_id' => $unitId,
                'tanggal' => $today,
                'shift' => '24 Jam',
            ],
            [
                'petugas_id' => $petugas->id,
                'petugas_nama' => $petugasNama,
                'status_keseluruhan' => 'Aman',
            ]
        );

        // 2. Cek apakah ada catatan izin keluar petugas ini yang masih 'Sedang Keluar'
        $izinKeluar = MutasiKeamananIzin::where('mutasi_keamanan_id', $mutasi->id)
            ->where('petugas_id', $petugas->id)
            ->where('status', 'Sedang Keluar')
            ->latest()
            ->first();

        if ($izinKeluar) {
            $catatanBaru = ($izinKeluar->laporan_kegiatan ? $izinKeluar->laporan_kegiatan . "\n" : '') .
                "[{$waktuStr}] Checkpoint Sedang Diluar di: {$lokasiNama}.";

            $izinKeluar->update([
                'lokasi_tujuan' => $lokasiNama,
                'lat_tujuan' => $validated['latitude'],
                'lng_tujuan' => $validated['longitude'],
                'laporan_kegiatan' => $catatanBaru,
            ]);
            $targetIzinDiluar = $izinKeluar;
        } else {
            $targetIzinDiluar = MutasiKeamananIzin::create([
                'mutasi_keamanan_id' => $mutasi->id,
                'petugas_id' => $petugas->id,
                'petugas_nama' => $petugasNama,
                'snapshot_petugas' => MasterHistoryService::petugasSnapshotOnDate($unitId, $petugas->id, $today) ?? MasterHistoryService::buildPetugasSnapshot($petugas),
                'keperluan' => 'Patroli / bertugas di lingkungan luar SPPG',
                'tanggal_izin' => $today,
                'waktu_izin' => $waktuStr,
                'lokasi_izin' => 'Pos Penjagaan SPPG',
                'lat_izin' => $validated['latitude'],
                'lng_izin' => $validated['longitude'],
                'tanggal_keluar' => $today,
                'waktu_keluar' => $waktuStr,
                'lokasi_awal' => 'Pos Penjagaan SPPG',
                'lat_awal' => $validated['latitude'],
                'lng_awal' => $validated['longitude'],
                'lokasi_tujuan' => $lokasiNama,
                'lat_tujuan' => $validated['latitude'],
                'lng_tujuan' => $validated['longitude'],
                'status' => 'Sedang Keluar',
                'laporan_kegiatan' => "[{$waktuStr}] Laporan posisi petugas sedang di luar: {$lokasiNama}.",
            ]);
        }

        if ($request->hasFile('foto')) {
            $photoRecord = $this->storeKeamananPhoto(
                $request->file('foto'),
                $unitId,
                $unitSppg->user_id,
                $targetIzinDiluar,
                "Foto langsung Sedang di Luar Pos ({$lokasiNama}) oleh {$petugasNama}",
                $targetIzinDiluar->foto_diluar_uuid,
                $fileService
            );
            $targetIzinDiluar->update(['foto_diluar_uuid' => $photoRecord->uuid]);
        }

        return redirect()->route('keamanan.public-form', ['token' => $token])
            ->with('success', "Laporan Sedang Diluar atas nama {$petugasNama} berhasil dicatat!");
    }

    /**
     * Konfirmasi Kembali ke Penjagaan dari Link Mandiri Smartphone (Waktu Otomatis Realtime WITA)
     */
    public function publicKembaliIzin(Request $request, string $token, $id, TenantFileService $fileService): RedirectResponse
    {
        $unitSppg = UnitSppg::where('token_keamanan', $token)->first();
        if (!$unitSppg) {
            return redirect()->route('keamanan.public-form', ['token' => $token]);
        }

        $izin = MutasiKeamananIzin::where('id', $id)
            ->whereHas('mutasiKeamanan', fn($q) => $q->where('unit_sppg_id', $unitSppg->id))
            ->firstOrFail();

        $validated = $request->validate([
            'lokasi_kembali' => ['required', 'string', 'max:255'],
            'lat_kembali' => ['required', 'numeric'],
            'lng_kembali' => ['required', 'numeric'],
            'laporan_kegiatan' => ['required', 'string', 'min:3'],
            'foto' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:100'],
        ], [
            'lokasi_kembali.required' => 'Lokasi kembali wajib diisi.',
            'lat_kembali.required' => 'Titik koordinat kembali wajib diambil (Ambil Lokasi).',
            'lng_kembali.required' => 'Titik koordinat kembali wajib diambil (Ambil Lokasi).',
            'laporan_kegiatan.required' => 'Laporan hasil kegiatan/izin keluar wajib diisi.',
            'foto.required' => 'Dokumentasi foto langsung dari kamera saat kembali wajib diambil.',
            'foto.image' => 'Dokumentasi wajib berupa gambar yang valid.',
            'foto.max' => 'Ukuran dokumentasi foto maksimal 100 KB.',
        ]);

        $now = Carbon::now('Asia/Makassar');
        $tglKembali = $now->toDateString();
        $wktKembali = $now->format('H.i') . ' WITA';

        $tglIzin = $izin->tanggal_izin?->toDateString() ?? $izin->tanggal_keluar?->toDateString();
        $wktIzin = $izin->waktu_izin ?? $izin->waktu_keluar;
        $cIzin = $this->parseTimeCarbon($tglIzin, $wktIzin);

        $tglKeluar = $izin->tanggal_keluar?->toDateString();
        $wktKeluar = $izin->waktu_keluar;
        $cKeluar = $this->parseTimeCarbon($tglKeluar, $wktKeluar);

        $cKembali = $this->parseTimeCarbon($tglKembali, $wktKembali);

        $durasiKeluar = ($cKeluar && $cKembali) ? abs($cKembali->diffInMinutes($cKeluar)) : null;
        $durasiTotal = ($cIzin && $cKembali) ? abs($cKembali->diffInMinutes($cIzin)) : $durasiKeluar;

        $izin->update([
            'tanggal_kembali' => $tglKembali,
            'waktu_kembali' => $wktKembali,
            'lokasi_kembali' => $validated['lokasi_kembali'],
            'lat_kembali' => $validated['lat_kembali'],
            'lng_kembali' => $validated['lng_kembali'],
            'durasi_keluar_menit' => $durasiKeluar,
            'durasi_total_menit' => $durasiTotal,
            'status' => 'Sudah Kembali',
            'laporan_kegiatan' => $validated['laporan_kegiatan'],
        ]);

        if ($request->hasFile('foto')) {
            $photoRecord = $this->storeKeamananPhoto(
                $request->file('foto'),
                $unitSppg->id,
                $unitSppg->user_id,
                $izin,
                "Foto langsung Kembali Jaga oleh {$izin->petugas_nama}",
                $izin->foto_kembali_uuid,
                $fileService
            );
            $izin->update(['foto_kembali_uuid' => $photoRecord->uuid]);
        }

        return back()->with('success', "Petugas {$izin->petugas_nama} telah dikonfirmasi kembali ke pos penjagaan pada pukul {$wktKembali}!");
    }

    /**
     * Simpan Laporan Kembali Jaga dari Link Mandiri Smartphone (Tab Kembali Jaga)
     */
    public function publicStoreKembaliJaga(Request $request, string $token, TenantFileService $fileService): RedirectResponse
    {
        $unitSppg = UnitSppg::where('token_keamanan', $token)->first();
        if (!$unitSppg) {
            abort(404, 'Token formulir keamanan tidak valid.');
        }
        $unitId = $unitSppg->id;

        $validated = $request->validate([
            'petugas_id' => ['required', 'exists:petugas,id'],
            'lokasi_nama' => ['required', 'string', 'max:255'],
            'latitude' => ['required', 'numeric'],
            'longitude' => ['required', 'numeric'],
            'foto' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:100'],
        ], [
            'petugas_id.required' => 'Nama Petugas Jaga wajib dipilih.',
            'lokasi_nama.required' => 'Tempat Posisi Pengecekan Terakhir wajib diisi.',
            'latitude.required' => 'Titik Lokasi Pengecekan Terakhir (koordinat GPS) wajib diambil.',
            'longitude.required' => 'Titik Lokasi Pengecekan Terakhir (koordinat GPS) wajib diambil.',
            'foto.required' => 'Dokumentasi foto langsung dari kamera saat kembali jaga wajib diambil.',
            'foto.image' => 'Dokumentasi wajib berupa gambar yang valid.',
            'foto.max' => 'Ukuran dokumentasi foto maksimal 100 KB.',
        ]);

        $petugas = Petugas::where('unit_sppg_id', $unitId)->findOrFail($validated['petugas_id']);
        $petugasNama = $petugas->nama;

        $now = Carbon::now('Asia/Makassar');
        $today = $now->toDateString();
        $waktuStr = $now->format('H.i') . ' WITA';

        // 1. Dapatkan / buat Mutasi Keamanan aktif hari ini
        $mutasi = MutasiKeamanan::firstOrCreate(
            [
                'unit_sppg_id' => $unitId,
                'tanggal' => $today,
                'shift' => '24 Jam',
            ],
            [
                'petugas_id' => $petugas->id,
                'petugas_nama' => $petugasNama,
                'status_keseluruhan' => 'Aman',
            ]
        );

        // 2. Cek apakah ada catatan izin keluar petugas ini yang masih 'Sedang Keluar'
        $izinKeluar = MutasiKeamananIzin::where('mutasi_keamanan_id', $mutasi->id)
            ->where('petugas_id', $petugas->id)
            ->where('status', 'Sedang Keluar')
            ->latest()
            ->first();

        if ($izinKeluar) {
            $tglKeluar = $izinKeluar->tanggal_keluar ?: $izinKeluar->tanggal_izin ?: $today;
            $wktKeluar = $izinKeluar->waktu_keluar ?: $izinKeluar->waktu_izin;
            $durasiKeluar = null;
            if ($wktKeluar) {
                try {
                    $cleanTime = preg_replace('/[^0-9:]/', '', str_replace('.', ':', $wktKeluar));
                    $dtKeluar = Carbon::createFromFormat('Y-m-d H:i', $tglKeluar . ' ' . $cleanTime, 'Asia/Makassar');
                    $durasiKeluar = (int) $dtKeluar->diffInMinutes($now);
                } catch (\Throwable $e) {}
            }

            $izinKeluar->update([
                'tanggal_kembali' => $today,
                'waktu_kembali' => $waktuStr,
                'lokasi_kembali' => $validated['lokasi_nama'],
                'lat_kembali' => $validated['latitude'],
                'lng_kembali' => $validated['longitude'],
                'durasi_keluar_menit' => $durasiKeluar,
                'durasi_total_menit' => $durasiKeluar,
                'status' => 'Sudah Kembali',
                'laporan_kegiatan' => $izinKeluar->laporan_kegiatan ?: "Petugas telah kembali jaga di {$validated['lokasi_nama']}.",
            ]);
            $targetIzinKembali = $izinKeluar;
        } else {
            // Jika belum ada catatan keluar sebelumnya, buat catatan kembali jaga / kembali ke pos
            $targetIzinKembali = MutasiKeamananIzin::create([
                'mutasi_keamanan_id' => $mutasi->id,
                'petugas_id' => $petugas->id,
                'petugas_nama' => $petugasNama,
                'snapshot_petugas' => MasterHistoryService::petugasSnapshotOnDate($unitId, $petugas->id, $today) ?? MasterHistoryService::buildPetugasSnapshot($petugas),
                'keperluan' => 'Kembali ke Pos Penjagaan SPPG setelah berpatroli / bertugas di lingkungan',
                'tanggal_izin' => $today,
                'waktu_izin' => $waktuStr,
                'lokasi_izin' => $validated['lokasi_nama'],
                'lat_izin' => $validated['latitude'],
                'lng_izin' => $validated['longitude'],
                'tanggal_keluar' => $today,
                'waktu_keluar' => $waktuStr,
                'lokasi_awal' => $validated['lokasi_nama'],
                'lat_awal' => $validated['latitude'],
                'lng_awal' => $validated['longitude'],
                'lokasi_tujuan' => $validated['lokasi_nama'],
                'lat_tujuan' => $validated['latitude'],
                'lng_tujuan' => $validated['longitude'],
                'tanggal_kembali' => $today,
                'waktu_kembali' => $waktuStr,
                'lokasi_kembali' => $validated['lokasi_nama'],
                'lat_kembali' => $validated['latitude'],
                'lng_kembali' => $validated['longitude'],
                'status' => 'Sudah Kembali',
                'laporan_kegiatan' => "Petugas telah kembali jaga di {$validated['lokasi_nama']}.",
            ]);
        }

        if ($request->hasFile('foto')) {
            $photoRecord = $this->storeKeamananPhoto(
                $request->file('foto'),
                $unitId,
                $unitSppg->user_id,
                $targetIzinKembali,
                "Foto langsung Kembali Jaga ({$validated['lokasi_nama']}) oleh {$petugasNama}",
                $targetIzinKembali->foto_kembali_uuid,
                $fileService
            );
            $targetIzinKembali->update(['foto_kembali_uuid' => $photoRecord->uuid]);
        }

        return back()->with('success', "Laporan Kembali Jaga atas nama {$petugasNama} pada pukul {$waktuStr} berhasil dicatat!");
    }

    /**
     * Simpan Laporan Serah Terima (Masuk Jaga / Lepas Jaga) dari Link Mandiri Smartphone
     */
    public function publicStoreSerahTerima(Request $request, string $token, TenantFileService $fileService): RedirectResponse
    {
        $unitSppg = UnitSppg::where('token_keamanan', $token)->first();
        if (!$unitSppg) {
            abort(404, 'Token formulir keamanan tidak valid.');
        }
        $unitId = $unitSppg->id;

        $validated = $request->validate([
            'petugas_id' => ['required', 'exists:petugas,id'],
            'jenis' => ['required', 'in:Masuk Jaga,Lepas Jaga'],
            'catatan' => ['required', 'string', 'max:1000'],
            'lokasi_nama' => ['required', 'string', 'max:255'],
            'latitude' => ['required', 'numeric'],
            'longitude' => ['required', 'numeric'],
            'foto' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:100'],
        ], [
            'petugas_id.required' => 'Nama Petugas Keamanan wajib dipilih.',
            'jenis.required' => 'Status Serah Terima (Masuk Jaga atau Lepas Jaga) wajib dipilih.',
            'catatan.required' => 'Catatan Serah Terima wajib diisi.',
            'lokasi_nama.required' => 'Tempat Posisi Serah Terima wajib diisi.',
            'latitude.required' => 'Titik Lokasi Serah Terima (koordinat GPS) wajib diambil.',
            'longitude.required' => 'Titik Lokasi Serah Terima (koordinat GPS) wajib diambil.',
            'foto.required' => 'Dokumentasi foto langsung dari kamera saat serah terima wajib diambil.',
            'foto.image' => 'Dokumentasi wajib berupa gambar yang valid.',
            'foto.max' => 'Ukuran dokumentasi foto maksimal 100 KB.',
        ]);

        $petugas = Petugas::where('unit_sppg_id', $unitId)->findOrFail($validated['petugas_id']);

        $now = Carbon::now('Asia/Makassar');
        $tanggal = $now->toDateString();
        $waktu = $now->format('H.i') . ' WITA';

        $serahSnap = MasterHistoryService::petugasSnapshotOnDate($unitId, $petugas->id, $tanggal)
            ?? MasterHistoryService::buildPetugasSnapshot($petugas);

        $mutasi = MutasiKeamanan::firstOrCreate(
            [
                'unit_sppg_id' => $unitId,
                'tanggal' => $tanggal,
                'shift' => '24 Jam',
            ],
            [
                'petugas_id' => $petugas->id,
                'petugas_nama' => $petugas->nama,
                'snapshot_petugas' => $serahSnap,
                'status_keseluruhan' => 'Aman',
            ]
        );

        $serahTerima = MutasiKeamananSerahTerima::create([
            'mutasi_keamanan_id' => $mutasi->id,
            'petugas_id' => $petugas->id,
            'petugas_nama' => $petugas->nama,
            'snapshot_petugas' => $serahSnap,
            'jenis' => $validated['jenis'],
            'tanggal' => $tanggal,
            'waktu' => $waktu,
            'catatan' => $validated['catatan'] ?? null,
            'latitude' => $validated['latitude'] ?? null,
            'longitude' => $validated['longitude'] ?? null,
            'lokasi_nama' => $validated['lokasi_nama'] ?? 'Pos Penjagaan SPPG',
        ]);

        if ($request->hasFile('foto')) {
            $photoRecord = $this->storeKeamananPhoto(
                $request->file('foto'),
                $unitId,
                $unitSppg->user_id,
                $serahTerima,
                "Foto langsung Serah Terima ({$validated['jenis']}) oleh {$petugas->nama}",
                null,
                $fileService
            );
            $serahTerima->update(['foto_uuid' => $photoRecord->uuid]);
        }

        return back()->with('success', "Laporan Serah Terima ({$validated['jenis']}) untuk {$petugas->nama} pada pukul {$waktu} berhasil disimpan!");
    }

    /**
     * Halaman Khusus Monitoring Keamanan Realtime (Tampilan Data Terkini Masing-Masing Petugas)
     */
    public function publicMonitoring(Request $request, string $token): Response
    {
        $unitSppg = UnitSppg::where('token_monitoring', $token)
            ->orWhere('token_keamanan', $token)
            ->first();

        if (!$unitSppg) {
            $unitSppgOld = UnitSppg::whereJsonContains('old_tokens_monitoring', $token)
                ->orWhereJsonContains('old_tokens_keamanan', $token)
                ->orWhere('old_tokens_monitoring', 'like', "%\"{$token}\"%")
                ->orWhere('old_tokens_keamanan', 'like', "%\"{$token}\"%")
                ->first();

            if ($unitSppgOld) {
                return Inertia::render('Keamanan/LinkBerubah', [
                    'unitSppg' => $unitSppgOld->only(['id', 'nama', 'kode_sppg', 'alamat_lengkap']),
                    'title' => 'Tautan Layar Monitoring Telah Berubah',
                    'message' => 'Tautan live monitoring keamanan yang Anda buka telah diperbarui oleh administrator SPPG.',
                    'isOldToken' => true,
                ]);
            }
            abort(404, 'Link monitoring keamanan tidak valid.');
        }

        $unitId = $unitSppg->id;
        Carbon::setLocale('id');
        $nowWita = Carbon::now('Asia/Makassar');

        // Siklus Operasional Keamanan 24 Jam:
        // Dimulai pukul 06.00 - 07.00 di Hari Pertama s/d 05.00 - 06.00 di Hari Berikutnya (2 waktu tanggal pelaporan)
        if ($request->has('tanggal')) {
            $tglAwal = Carbon::parse($request->input('tanggal'), 'Asia/Makassar')->startOfDay();
        } else {
            // Jika waktu saat ini antara 00.00 - 05.59 WITA, maka masih bagian dari siklus shift yang dimulai kemarin jam 06.00
            if ($nowWita->hour < 6) {
                $tglAwal = $nowWita->copy()->subDay()->startOfDay();
            } else {
                $tglAwal = $nowWita->copy()->startOfDay();
            }
        }

        $hariPertama = $tglAwal->toDateString();
        $hariKedua = $tglAwal->copy()->addDay()->toDateString();
        $today = $hariPertama;

        $currentHour = $nowWita->hour;
        $curH1 = str_pad($currentHour, 2, '0', STR_PAD_LEFT);
        $curH2 = str_pad(($currentHour + 1) % 24, 2, '0', STR_PAD_LEFT);
        $currentActiveSession = "{$curH1}.00 - {$curH2}.00 WITA";

        $memoMonitoring = null;
        $resolveMonitoring = function () use (&$memoMonitoring, $unitId, $nowWita, $hariPertama, $hariKedua, $today, $token, $currentHour): array {
            if ($memoMonitoring !== null) {
                return $memoMonitoring;
            }

        // 2 Petugas Keamanan Resmi SPPG
        $petugasKeamanan = Petugas::where('unit_sppg_id', $unitId)
            ->where(function ($q) {
                $q->whereRaw('LOWER(jabatan) LIKE ?', ['%keamanan%'])
                  ->orWhereRaw('LOWER(jabatan) LIKE ?', ['%security%'])
                  ->orWhereRaw('LOWER(jabatan) LIKE ?', ['%satpam%']);
            })
            ->where('status', 'Aktif')
            ->orderBy('urutan', 'asc')
            ->orderBy('nama', 'asc')
            ->get(['id', 'nama', 'jabatan', 'no_telp']);

        if ($petugasKeamanan->isEmpty()) {
            $petugasKeamanan = Petugas::where('unit_sppg_id', $unitId)
                ->where('status', 'Aktif')
                ->orderBy('urutan', 'asc')
                ->orderBy('nama', 'asc')
                ->take(2)
                ->get(['id', 'nama', 'jabatan', 'no_telp']);
        }

        // Ambil data Mutasi pada rentang 2 tanggal operasional (Hari Pertama & Hari Berikutnya)
        $mutasiList = MutasiKeamanan::with(['details.petugas', 'details.mutasi', 'izins.petugas', 'serahTerimas.petugas'])
            ->where('unit_sppg_id', $unitId)
            ->whereIn('tanggal', [$hariPertama, $hariKedua])
            ->get();

        $allDetails = $mutasiList->flatMap->details;
        $allIzins = $mutasiList->flatMap->izins;
        $allSerahTerimas = $mutasiList->flatMap->serahTerimas;

        // Format data monitoring masing-masing petugas keamanan
        $petugasMonitoringList = $petugasKeamanan->map(function ($pet) use ($allDetails, $allIzins, $allSerahTerimas, $unitId, $nowWita, $today, $hariKedua, $token) {
            // 1. Cari laporan terakhir yang diisi petugas ini dalam siklus shift
            $latestDetailHariIni = $allDetails
                ->filter(fn($d) => $d->petugas_id == $pet->id && (!empty($d->waktu_cek) || !empty($d->data_pengecekan) || !empty($d->latitude)))
                ->sortByDesc('created_at')
                ->first();

            $latestDetail = $latestDetailHariIni;
            if (!$latestDetail) {
                // Fallback ke detail mutasi terbaru dari petugas ini jika belum mengisi pada siklus shift ini
                $latestDetail = MutasiKeamananDetail::whereHas('mutasi', fn($q) => $q->where('unit_sppg_id', $unitId))
                    ->where('petugas_id', $pet->id)
                    ->whereNotNull('waktu_cek')
                    ->latest('id')
                    ->first();
            }

            // 2. Status Izin / Keberadaan Terkini
            $latestIzin = $allIzins
                ->filter(fn($i) => $i->petugas_id == $pet->id)
                ->sortByDesc('id')
                ->first();

            $isSedangKeluar = $latestIzin && $latestIzin->status === 'Sedang Keluar';

            // 3. Status Serah Terima Terkini (Masuk Jaga / Lepas Jaga)
            $latestSerahTerima = $allSerahTerimas
                ->filter(fn($st) => $st->petugas_id == $pet->id)
                ->sortByDesc('id')
                ->first();

            // Hitung durasi jika sedang keluar
            $durasiBerjalanMenit = null;
            $durasiBerjalanText = null;
            if ($isSedangKeluar && $latestIzin->waktu_keluar) {
                try {
                    $parts = explode(':', str_replace('.', ':', $latestIzin->waktu_keluar));
                    if (count($parts) >= 2) {
                        $mKeluar = intval($parts[0]) * 60 + intval($parts[1]);
                        $mNow = $nowWita->hour * 60 + $nowWita->minute;
                        $diff = $mNow - $mKeluar;
                        if ($diff < 0) $diff += 1440;
                        $durasiBerjalanMenit = $diff;
                        $jam = floor($diff / 60);
                        $sisa = $diff % 60;
                        $durasiBerjalanText = $jam > 0 ? "{$jam} Jam {$sisa} Menit" : "{$sisa} Menit";
                    }
                } catch (\Exception $e) {}
            }

            // Total laporan yang diinput petugas ini pada siklus shift
            $totalLaporanHariIni = $allDetails
                ->filter(fn($d) => $d->petugas_id == $pet->id && (!empty($d->waktu_cek) || !empty($d->data_pengecekan)))
                ->count();

            // Tentukan status & posisi tempat terkini
            $statusKode = 'belum_ada_laporan';
            $statusLabel = 'Belum Ada Laporan';
            $posisiTerkini = null;

            if ($isSedangKeluar) {
                $statusKode = 'sedang_keluar';
                $posisiTerkini = $latestIzin->lokasi_tujuan ?: 'Dinas Luar';
                $statusLabel = 'Dinas Luar';
            } elseif ($latestSerahTerima && $latestSerahTerima->jenis === 'Lepas Jaga' && (!$latestDetailHariIni || $latestDetailHariIni->created_at < $latestSerahTerima->created_at)) {
                $statusKode = 'lepas_jaga';
                $posisiTerkini = $latestSerahTerima->lokasi_nama ?: 'Pos Penjagaan';
                $statusLabel = 'Lepas Jaga';
            } elseif ($latestDetailHariIni && !empty($latestDetailHariIni->lokasi_nama)) {
                $statusKode = 'aktif_jaga';
                $posisiTerkini = $latestDetailHariIni->lokasi_nama;
                $statusLabel = $posisiTerkini;
            } elseif ($latestSerahTerima && $latestSerahTerima->jenis === 'Masuk Jaga' && !empty($latestSerahTerima->lokasi_nama)) {
                $statusKode = 'aktif_jaga';
                $posisiTerkini = $latestSerahTerima->lokasi_nama;
                $statusLabel = $posisiTerkini;
            } elseif ($totalLaporanHariIni > 0) {
                $statusKode = 'aktif_jaga';
                $posisiTerkini = $latestDetailHariIni?->lokasi_nama ?: 'Pos Penjagaan';
                $statusLabel = $posisiTerkini;
            } else {
                $statusKode = 'belum_ada_laporan';
                $statusLabel = 'Belum Ada Laporan';
                $posisiTerkini = null;
            }

            $detailTanggal = $latestDetail?->mutasi?->tanggal ? Carbon::parse($latestDetail->mutasi->tanggal)->toDateString() : ($latestDetail?->created_at ? Carbon::parse($latestDetail->created_at)->toDateString() : $today);

            // Periksa kondisi apakah aman (supplier/tamu bukan kendala)
            $isLatestAman = ($latestDetail?->kondisi === 'Aman');
            if (!$isLatestAman && $latestDetail && !empty($latestDetail->data_pengecekan)) {
                $dp = $latestDetail->data_pengecekan;
                $hasUnsafe = collect($dp['lingkungan_kerja'] ?? [])->contains(fn($l) => ($l['status'] ?? '') === 'Tidak Aman');
                $hasKendala = collect($dp['pengecekan_umum'] ?? [])->contains(function ($u) {
                    $key = $u['key'] ?? '';
                    $label = $u['label'] ?? '';
                    $status = $u['status'] ?? '';
                    $isRoutine = ($key === 'kunjungan_tamu' || $key === 'kedatangan_supplier' || stripos($label, 'tamu') !== false || stripos($label, 'supplier') !== false);
                    return !$isRoutine && ($status === 'Tidak Aman' || $status === 'Ada');
                });
                if (!$hasUnsafe && !$hasKendala) {
                    $isLatestAman = true;
                }
            }

            $laporanTerakhirData = $latestDetail ? [
                'id' => $latestDetail->id,
                'jam' => $latestDetail->jam,
                'waktu_cek' => $latestDetail->waktu_cek,
                'kondisi' => $isLatestAman ? 'Aman' : 'Tidak Aman',
                'uraian_kejadian' => $latestDetail->uraian_kejadian,
                'data_pengecekan' => $latestDetail->data_pengecekan,
                'latitude' => $latestDetail->latitude ? (float) $latestDetail->latitude : null,
                'longitude' => $latestDetail->longitude ? (float) $latestDetail->longitude : null,
                'lokasi_nama' => $latestDetail->lokasi_nama ?: 'Pos Penjagaan SPPG',
                'is_today' => ($detailTanggal === $today || $detailTanggal === $hariKedua),
                'tanggal' => $detailTanggal,
                'hari_tanggal' => Carbon::parse($detailTanggal)->locale('id')->isoFormat('dddd, D MMMM Y'),
                'relative_time' => $latestDetail->created_at?->locale('id')->diffForHumans(),
                'foto_url' => $this->buildFotoUrl($latestDetail->foto_uuid, $token),
            ] : null;

            if ($isSedangKeluar && $latestIzin && ($latestIzin->lat_tujuan || $latestIzin->lat_awal)) {
                $latKeluar = (float) ($latestIzin->lat_tujuan ?: $latestIzin->lat_awal);
                $lngKeluar = (float) ($latestIzin->lng_tujuan ?: $latestIzin->lng_awal);
                $waktuKeluarClean = trim(str_ireplace('WITA', '', $latestIzin->waktu_keluar ?: ''));
                $laporanTerakhirData = [
                    'id' => $latestIzin->id,
                    'jam' => $latestIzin->waktu_keluar,
                    'waktu_cek' => $waktuKeluarClean ?: $latestIzin->waktu_keluar,
                    'kondisi' => 'Aman',
                    'uraian_kejadian' => $latestIzin->keperluan,
                    'data_pengecekan' => null,
                    'latitude' => $latKeluar,
                    'longitude' => $lngKeluar,
                    'lokasi_nama' => $latestIzin->lokasi_tujuan ?: 'Sedang di Luar Pos',
                    'is_today' => true,
                    'tanggal' => $today,
                    'hari_tanggal' => Carbon::parse($today)->locale('id')->isoFormat('dddd, D MMMM Y'),
                    'relative_time' => $latestIzin->created_at?->locale('id')->diffForHumans(),
                    'foto_url' => $this->buildFotoUrl($latestIzin->foto_diluar_uuid ?: $latestIzin->foto_keluar_uuid, $token),
                ];
            }

            return [
                'id' => $pet->id,
                'nama' => $pet->nama,
                'jabatan' => $pet->jabatan ?: 'Petugas Keamanan SPPG',
                'no_hp' => $pet->no_telp,
                'total_laporan_hari_ini' => $totalLaporanHariIni,
                'status_kode' => $statusKode,
                'status_label' => $statusLabel,
                'posisi_terkini' => $posisiTerkini,
                'status_keberadaan' => $statusLabel,
                'izin_aktif' => $latestIzin ? [
                    'id' => $latestIzin->id,
                    'status' => $latestIzin->status,
                    'lokasi_tujuan' => $latestIzin->lokasi_tujuan,
                    'keperluan' => $latestIzin->keperluan,
                    'waktu_keluar' => $latestIzin->waktu_keluar,
                    'waktu_kembali' => $latestIzin->waktu_kembali,
                    'lat_awal' => $latestIzin->lat_awal ? (float) $latestIzin->lat_awal : null,
                    'lng_awal' => $latestIzin->lng_awal ? (float) $latestIzin->lng_awal : null,
                    'lat_tujuan' => $latestIzin->lat_tujuan ? (float) $latestIzin->lat_tujuan : null,
                    'lng_tujuan' => $latestIzin->lng_tujuan ? (float) $latestIzin->lng_tujuan : null,
                    'lat_kembali' => $latestIzin->lat_kembali ? (float) $latestIzin->lat_kembali : null,
                    'lng_kembali' => $latestIzin->lng_kembali ? (float) $latestIzin->lng_kembali : null,
                    'durasi_berjalan_menit' => $durasiBerjalanMenit,
                    'durasi_berjalan_text' => $durasiBerjalanText,
                    'foto_keluar_url' => $this->buildFotoUrl($latestIzin->foto_keluar_uuid, $token),
                    'foto_diluar_url' => $this->buildFotoUrl($latestIzin->foto_diluar_uuid, $token),
                    'foto_kembali_url' => $this->buildFotoUrl($latestIzin->foto_kembali_uuid, $token),
                ] : null,
                'serah_terima_terkini' => $latestSerahTerima ? [
                    'id' => $latestSerahTerima->id,
                    'jenis' => $latestSerahTerima->jenis,
                    'waktu' => $latestSerahTerima->waktu,
                    'tanggal' => $latestSerahTerima->tanggal,
                    'catatan' => $latestSerahTerima->catatan,
                    'lokasi_nama' => $latestSerahTerima->lokasi_nama ?: 'Pos Penjagaan SPPG',
                    'latitude' => $latestSerahTerima->latitude ? (float) $latestSerahTerima->latitude : null,
                    'longitude' => $latestSerahTerima->longitude ? (float) $latestSerahTerima->longitude : null,
                    'relative_time' => $latestSerahTerima->created_at?->locale('id')->diffForHumans(),
                    'foto_url' => $this->buildFotoUrl($latestSerahTerima->foto_uuid, $token),
                ] : null,
                'laporan_terakhir' => $laporanTerakhirData,
            ];
        });

        // Susun 24 Interval Patroli:
        // Dimulai dari 06.00 - 07.00 di Hari Pertama s/d 05.00 - 06.00 di Hari Berikutnya (2 waktu tanggal pelaporan)
        $hoursSequence = [];
        // Hari Pertama: 06.00 s/d 23.00
        for ($h = 6; $h <= 23; $h++) {
            $hoursSequence[] = [
                'hour' => $h,
                'tanggal' => $hariPertama,
                'is_next_day' => false,
            ];
        }
        // Hari Berikutnya: 00.00 s/d 05.00
        for ($h = 0; $h <= 5; $h++) {
            $hoursSequence[] = [
                'hour' => $h,
                'tanggal' => $hariKedua,
                'is_next_day' => true,
            ];
        }

        $currentHour = $nowWita->hour;
        $currentDateWita = $nowWita->toDateString();
        $curH1 = str_pad($currentHour, 2, '0', STR_PAD_LEFT);
        $curH2 = str_pad(($currentHour + 1) % 24, 2, '0', STR_PAD_LEFT);
        $currentActiveSession = "{$curH1}.00 - {$curH2}.00 WITA";

        $sesiList = [];
        $activeSessionReportCount = 0;

        foreach ($hoursSequence as $seq) {
            $i = $seq['hour'];
            $sessionDate = $seq['tanggal'];
            $h1 = str_pad($i, 2, '0', STR_PAD_LEFT);
            $h2 = str_pad(($i + 1) % 24, 2, '0', STR_PAD_LEFT);
            $jamStr = "{$h1}.00 - {$h2}.00 WITA";
            $legacyStr = "{$h1}:00";

            $reportsCollector = collect();

            // 1. Data Pengecekan Lingkungan (Form Checklist)
            $detailReports = $allDetails
                ->filter(function ($d) use ($jamStr, $legacyStr, $sessionDate) {
                    $matchesJam = ($d->jam === $jamStr || $d->jam === $legacyStr);
                    if (!$matchesJam) return false;

                    $hasData = (!empty($d->waktu_cek) || !empty($d->data_pengecekan));
                    if (!$hasData) return false;

                    $repDate = $d->mutasi?->tanggal
                        ? Carbon::parse($d->mutasi->tanggal)->toDateString()
                        : ($d->created_at ? Carbon::parse($d->created_at)->toDateString() : null);

                    return ($repDate === $sessionDate || $repDate === null);
                })
                ->map(function ($d) use ($sessionDate, $token) {
                    $repTanggal = $d->mutasi?->tanggal
                        ? Carbon::parse($d->mutasi->tanggal)->toDateString()
                        : ($d->created_at ? Carbon::parse($d->created_at)->toDateString() : $sessionDate);

                    // Evaluasi kondisi: Supplier dan Tamu BUKAN kendala (tetap aman)
                    $isKondisiAman = ($d->kondisi === 'Aman');
                    if (!$isKondisiAman && !empty($d->data_pengecekan)) {
                        $dp = $d->data_pengecekan;
                        $hasUnsafe = collect($dp['lingkungan_kerja'] ?? [])->contains(fn($l) => ($l['status'] ?? '') === 'Tidak Aman');
                        $hasKendala = collect($dp['pengecekan_umum'] ?? [])->contains(function ($u) {
                            $key = $u['key'] ?? '';
                            $label = $u['label'] ?? '';
                            $status = $u['status'] ?? '';
                            $isRoutine = ($key === 'kunjungan_tamu' || $key === 'kedatangan_supplier' || stripos($label, 'tamu') !== false || stripos($label, 'supplier') !== false);
                            return !$isRoutine && ($status === 'Tidak Aman' || $status === 'Ada');
                        });
                        if (!$hasUnsafe && !$hasKendala) {
                            $isKondisiAman = true;
                        }
                    }

                    return [
                        'id' => $d->id,
                        'tipe_laporan' => 'pengecekan',
                        'kategori_label' => 'Pengecekan Lingkungan',
                        'jam' => $d->jam,
                        'waktu_cek' => $d->waktu_cek,
                        'tanggal' => $repTanggal,
                        'hari_tanggal' => Carbon::parse($repTanggal)->locale('id')->isoFormat('dddd, D MMMM Y'),
                        'petugas_id' => $d->petugas_id,
                        'petugas_nama' => $d->petugas_nama ?: ($d->petugas?->nama ?? 'Petugas Keamanan'),
                        'kondisi' => $isKondisiAman ? 'Aman' : 'Tidak Aman',
                        'uraian_kejadian' => $d->uraian_kejadian,
                        'data_pengecekan' => $d->data_pengecekan,
                        'lokasi_nama' => $d->lokasi_nama ?: 'Pos Penjagaan SPPG',
                        'latitude' => $d->latitude ? (float) $d->latitude : null,
                        'longitude' => $d->longitude ? (float) $d->longitude : null,
                        'relative_time' => $d->created_at?->locale('id')->diffForHumans(),
                        'foto_url' => $this->buildFotoUrl($d->foto_uuid, $token),
                    ];
                });

            $reportsCollector = $reportsCollector->concat($detailReports);

            // 2. Laporan Izin Keluar, Sedang di Luar, dan Kembali Jaga
            foreach ($allIzins as $iz) {
                $tglKeluar = $iz->tanggal_keluar ? Carbon::parse($iz->tanggal_keluar)->toDateString() : ($iz->tanggal_izin ? Carbon::parse($iz->tanggal_izin)->toDateString() : ($iz->created_at ? Carbon::parse($iz->created_at)->toDateString() : null));
                $wktKeluar = $iz->waktu_keluar ?: $iz->waktu_izin;
                $hKeluar = $this->parseHourFromWaktuStr($wktKeluar);

                $tglKembali = $iz->tanggal_kembali ? Carbon::parse($iz->tanggal_kembali)->toDateString() : $tglKeluar;
                $wktKembali = $iz->waktu_kembali;
                $hKembali = $this->parseHourFromWaktuStr($wktKembali);

                // A. Laporan Izin Keluar (pada jam keberangkatan)
                if ($tglKeluar === $sessionDate && $hKeluar === $i) {
                    $reportsCollector->push([
                        'id' => 'izin-keluar-' . $iz->id,
                        'tipe_laporan' => 'izin_keluar',
                        'kategori_label' => 'Izin Keluar / Dinas Luar',
                        'jam' => $jamStr,
                        'waktu_cek' => $wktKeluar,
                        'tanggal' => $sessionDate,
                        'hari_tanggal' => Carbon::parse($sessionDate)->locale('id')->isoFormat('dddd, D MMMM Y'),
                        'petugas_id' => $iz->petugas_id,
                        'petugas_nama' => $iz->petugas_nama ?: ($iz->petugas?->nama ?? 'Petugas Keamanan'),
                        'kondisi' => 'Aman',
                        'keperluan' => $iz->keperluan,
                        'lokasi_nama' => $iz->lokasi_tujuan ?: 'Dinas Luar Pos',
                        'latitude' => $iz->lat_tujuan ? (float) $iz->lat_tujuan : ($iz->lat_awal ? (float) $iz->lat_awal : null),
                        'longitude' => $iz->lng_tujuan ? (float) $iz->lng_tujuan : ($iz->lng_awal ? (float) $iz->lng_awal : null),
                        'status_izin' => $iz->status,
                        'durasi_keluar_text' => $iz->durasi_keluar_menit ? "{$iz->durasi_keluar_menit} Menit" : null,
                        'uraian_kejadian' => "Izin Keluar ke {$iz->lokasi_tujuan}" . ($iz->keperluan ? ": \"{$iz->keperluan}\"" : ''),
                        'laporan_kegiatan' => $iz->laporan_kegiatan,
                        'data_pengecekan' => null,
                        'relative_time' => $iz->created_at?->locale('id')->diffForHumans(),
                        'foto_url' => $this->buildFotoUrl($iz->foto_keluar_uuid, $token),
                    ]);
                }

                // B. Checkpoint Sedang Diluar (jika ada catatan [HH.MM WITA] di laporan_kegiatan)
                if ($iz->laporan_kegiatan && $tglKeluar === $sessionDate) {
                    if (preg_match_all('/\[(\d{1,2})[\.:](\d{2})\s*(?:WITA)?\]\s*(.+)/i', $iz->laporan_kegiatan, $cpMatches, PREG_SET_ORDER)) {
                        foreach ($cpMatches as $cp) {
                            $cpHour = (int) $cp[1];
                            $cpTime = $cp[1] . '.' . $cp[2] . ' WITA';
                            $cpText = trim($cp[3]);
                            if ($cpHour === $i && $cpHour !== $hKeluar && $cpHour !== $hKembali) {
                                $reportsCollector->push([
                                    'id' => 'izin-checkpoint-' . $iz->id . '-' . $cpHour,
                                    'tipe_laporan' => 'sedang_diluar',
                                    'kategori_label' => 'Sedang di Luar Pos',
                                    'jam' => $jamStr,
                                    'waktu_cek' => $cpTime,
                                    'tanggal' => $sessionDate,
                                    'hari_tanggal' => Carbon::parse($sessionDate)->locale('id')->isoFormat('dddd, D MMMM Y'),
                                    'petugas_id' => $iz->petugas_id,
                                    'petugas_nama' => $iz->petugas_nama ?: ($iz->petugas?->nama ?? 'Petugas Keamanan'),
                                    'kondisi' => 'Aman',
                                    'keperluan' => $iz->keperluan,
                                    'lokasi_nama' => $iz->lokasi_tujuan ?: 'Sedang di Luar Pos',
                                    'latitude' => $iz->lat_tujuan ? (float) $iz->lat_tujuan : null,
                                    'longitude' => $iz->lng_tujuan ? (float) $iz->lng_tujuan : null,
                                    'status_izin' => $iz->status,
                                    'durasi_keluar_text' => null,
                                    'uraian_kejadian' => $cpText,
                                    'laporan_kegiatan' => $iz->laporan_kegiatan,
                                    'data_pengecekan' => null,
                                    'relative_time' => $iz->updated_at?->locale('id')->diffForHumans(),
                                    'foto_url' => $this->buildFotoUrl($iz->foto_diluar_uuid ?: $iz->foto_keluar_uuid, $token),
                                ]);
                            }
                        }
                    }
                }

                // C. Sedang Keluar di Jam Antara Keluar dan Kembali (bila belum ada laporan lain di jam tersebut)
                if ($tglKeluar === $sessionDate && $hKeluar !== null && $i > $hKeluar) {
                    $isStillOutInThisHour = false;
                    if ($iz->status === 'Sedang Keluar') {
                        if ($sessionDate === $currentDateWita) {
                            $isStillOutInThisHour = ($i <= $currentHour);
                        } else {
                            $isStillOutInThisHour = true;
                        }
                    } elseif ($wktKembali && $tglKembali === $sessionDate && $hKembali !== null) {
                        $isStillOutInThisHour = ($i < $hKembali);
                    }

                    if ($isStillOutInThisHour) {
                        $alreadyHasReport = $reportsCollector->contains(fn($r) => $r['petugas_id'] == $iz->petugas_id);
                        if (!$alreadyHasReport) {
                            $reportsCollector->push([
                                'id' => 'izin-active-out-' . $iz->id . '-' . $i,
                                'tipe_laporan' => 'sedang_diluar',
                                'kategori_label' => 'Sedang di Luar Pos',
                                'jam' => $jamStr,
                                'waktu_cek' => str_pad($i, 2, '0', STR_PAD_LEFT) . '.00 WITA',
                                'tanggal' => $sessionDate,
                                'hari_tanggal' => Carbon::parse($sessionDate)->locale('id')->isoFormat('dddd, D MMMM Y'),
                                'petugas_id' => $iz->petugas_id,
                                'petugas_nama' => $iz->petugas_nama ?: ($iz->petugas?->nama ?? 'Petugas Keamanan'),
                                'kondisi' => 'Aman',
                                'keperluan' => $iz->keperluan,
                                'lokasi_nama' => $iz->lokasi_tujuan ?: 'Sedang di Luar Pos SPPG',
                                'latitude' => $iz->lat_tujuan ? (float) $iz->lat_tujuan : ($iz->lat_awal ? (float) $iz->lat_awal : null),
                                'longitude' => $iz->lng_tujuan ? (float) $iz->lng_tujuan : ($iz->lng_awal ? (float) $iz->lng_awal : null),
                                'status_izin' => 'Sedang Keluar',
                                'durasi_keluar_text' => null,
                                'uraian_kejadian' => "Petugas sedang bertugas di luar pos menuju: {$iz->lokasi_tujuan}" . ($iz->keperluan ? " (Keperluan: {$iz->keperluan})" : ''),
                                'laporan_kegiatan' => $iz->laporan_kegiatan,
                                'data_pengecekan' => null,
                                'relative_time' => $iz->updated_at?->locale('id')->diffForHumans(),
                                'foto_url' => $this->buildFotoUrl($iz->foto_diluar_uuid ?: $iz->foto_keluar_uuid, $token),
                            ]);
                        }
                    }
                }

                // D. Laporan Kembali Jaga (pada jam kepulangan)
                if ($wktKembali && $tglKembali === $sessionDate && $hKembali === $i) {
                    $reportsCollector->push([
                        'id' => 'izin-kembali-' . $iz->id,
                        'tipe_laporan' => 'kembali_jaga',
                        'kategori_label' => 'Kembali Jaga',
                        'jam' => $jamStr,
                        'waktu_cek' => $wktKembali,
                        'tanggal' => $sessionDate,
                        'hari_tanggal' => Carbon::parse($sessionDate)->locale('id')->isoFormat('dddd, D MMMM Y'),
                        'petugas_id' => $iz->petugas_id,
                        'petugas_nama' => $iz->petugas_nama ?: ($iz->petugas?->nama ?? 'Petugas Keamanan'),
                        'kondisi' => 'Aman',
                        'keperluan' => $iz->keperluan,
                        'lokasi_nama' => $iz->lokasi_kembali ?: 'Pos Penjagaan SPPG',
                        'latitude' => $iz->lat_kembali ? (float) $iz->lat_kembali : ($iz->lat_awal ? (float) $iz->lat_awal : null),
                        'longitude' => $iz->lng_kembali ? (float) $iz->lng_kembali : ($iz->lng_awal ? (float) $iz->lng_awal : null),
                        'status_izin' => 'Sudah Kembali',
                        'durasi_keluar_text' => $iz->durasi_keluar_menit ? "{$iz->durasi_keluar_menit} Menit" : null,
                        'uraian_kejadian' => "Petugas telah kembali jaga di " . ($iz->lokasi_kembali ?: 'Pos Penjagaan SPPG') . ($iz->durasi_keluar_menit ? " (Durasi: {$iz->durasi_keluar_menit} menit)" : '') . ($iz->laporan_kegiatan ? ". Laporan: {$iz->laporan_kegiatan}" : ''),
                        'laporan_kegiatan' => $iz->laporan_kegiatan,
                        'data_pengecekan' => null,
                        'relative_time' => $iz->updated_at?->locale('id')->diffForHumans(),
                        'foto_url' => $this->buildFotoUrl($iz->foto_kembali_uuid, $token),
                    ]);
                }
            }

            // 3. Laporan Serah Terima (Masuk Jaga / Lepas Jaga)
            foreach ($allSerahTerimas as $st) {
                $stDate = $st->tanggal ? Carbon::parse($st->tanggal)->toDateString() : null;
                $stHour = $this->parseHourFromWaktuStr($st->waktu);
                if ($stDate === $sessionDate && $stHour === $i) {
                    $reportsCollector->push([
                        'id' => 'serah-terima-' . $st->id,
                        'tipe_laporan' => 'serah_terima',
                        'kategori_label' => 'Serah Terima: ' . $st->jenis,
                        'jam' => $jamStr,
                        'waktu_cek' => $st->waktu,
                        'tanggal' => $sessionDate,
                        'hari_tanggal' => Carbon::parse($sessionDate)->locale('id')->isoFormat('dddd, D MMMM Y'),
                        'petugas_id' => $st->petugas_id,
                        'petugas_nama' => $st->petugas_nama ?: ($st->petugas?->nama ?? 'Petugas Keamanan'),
                        'kondisi' => 'Aman',
                        'lokasi_nama' => $st->lokasi_nama ?: 'Pos Penjagaan SPPG',
                        'latitude' => $st->latitude ? (float) $st->latitude : null,
                        'longitude' => $st->longitude ? (float) $st->longitude : null,
                        'uraian_kejadian' => "Laporan {$st->jenis} di " . ($st->lokasi_nama ?: 'Pos SPPG') . ($st->catatan ? " (Catatan: {$st->catatan})" : ''),
                        'catatan' => $st->catatan,
                        'data_pengecekan' => null,
                        'relative_time' => $st->created_at?->locale('id')->diffForHumans(),
                        'foto_url' => $this->buildFotoUrl($st->foto_uuid, $token),
                    ]);
                }
            }

            $reportsInInterval = $reportsCollector->sortBy('waktu_cek')->values()->all();

            $slotStart = Carbon::parse($sessionDate . ' 00:00:00', 'Asia/Makassar')->addHours($i);
            $slotEnd = $slotStart->copy()->addHour();
            $isCurrentActive = ($nowWita->gte($slotStart) && $nowWita->lt($slotEnd));
            $isSlotPast = $nowWita->gte($slotEnd);
            if ($isCurrentActive) {
                $activeSessionReportCount = count($reportsInInterval);
            }

            $hasInsiden = collect($reportsInInterval)->contains(fn($r) => $r['kondisi'] === 'Tidak Aman');
            $statusSesi = count($reportsInInterval) > 0 ? ($hasInsiden ? 'Tidak Aman' : 'Aman') : 'Belum Ada Laporan';
            $petugasNames = collect($reportsInInterval)->pluck('petugas_nama')->unique()->values()->all();

            $sesiList[] = [
                'jam' => $jamStr,
                'tanggal' => $sessionDate,
                'hari_tanggal' => Carbon::parse($sessionDate)->locale('id')->isoFormat('dddd, D MMMM Y'),
                'is_next_day' => $seq['is_next_day'],
                'hour_index' => $i,
                'is_active' => $isCurrentActive,
                'is_past' => $isSlotPast,
                'report_count' => count($reportsInInterval),
                'status' => $statusSesi,
                'petugas_names' => $petugasNames,
                'reports' => $reportsInInterval,
            ];
        }

        // Hitung Jam Kerja & Kuota Per Petugas Keamanan (24 Jam / Jumlah Petugas)
        $jumlahPetugasKeamanan = max(1, $petugasMonitoringList->count());
        $targetJamPerPetugas = (24 % $jumlahPetugasKeamanan === 0)
            ? intdiv(24, $jumlahPetugasKeamanan)
            : round(24 / $jumlahPetugasKeamanan, 1);

        $sesiCollection = collect($sesiList);
        $petugasMonitoringList = $petugasMonitoringList->map(function ($pet) use ($sesiCollection, $jumlahPetugasKeamanan, $targetJamPerPetugas) {
            $petId = (int) ($pet['id'] ?? 0);

            $jamSudah = 0;
            $sisaSesiTersedia = 0;

            foreach ($sesiCollection as $sesi) {
                $petWorkedInSlot = collect($sesi['reports'] ?? [])->contains(function ($r) use ($petId) {
                    if ((int) ($r['petugas_id'] ?? 0) !== $petId) {
                        return false;
                    }
                    // Serah Terima Lepas Jaga pada menit pergantian shift tidak menambah jam kerja ekstra
                    if (($r['tipe_laporan'] ?? '') === 'serah_terima') {
                        return stripos((string) ($r['kategori_label'] ?? ''), 'Masuk Jaga') !== false;
                    }
                    return true;
                });

                if ($petWorkedInSlot) {
                    $jamSudah++;
                } elseif (empty($sesi['is_past'])) {
                    $sisaSesiTersedia++;
                }
            }

            $jamBelum = max(0, round($targetJamPerPetugas - $jamSudah, 1));
            $jamTerlewat = max(0, round($jamBelum - $sisaSesiTersedia, 1));
            $persenKerja = $targetJamPerPetugas > 0
                ? min(100, (int) round(($jamSudah / $targetJamPerPetugas) * 100))
                : 0;

            $pet['kerja_summary'] = [
                'jumlah_petugas' => $jumlahPetugasKeamanan,
                'target_jam' => $targetJamPerPetugas,
                'jam_sudah' => $jamSudah,
                'jam_belum' => $jamBelum,
                'jam_terlewat' => $jamTerlewat,
                'sisa_sesi_siklus' => $sisaSesiTersedia,
                'persen' => $persenKerja,
            ];

            return $pet;
        })->values();

        // Summary Keseluruhan Siklus Shift 24 Jam
        $allReports = $sesiCollection->flatMap(fn($s) => $s['reports']);
        $totalTerlapor = $allReports->count();
        $totalIntervalTerisi = $sesiCollection->filter(fn($s) => $s['report_count'] > 0)->count();
        $totalIntervalTerlewat = $sesiCollection->filter(fn($s) => $s['report_count'] === 0 && !empty($s['is_past']))->count();
        $totalIntervalSisaBelum = $sesiCollection->filter(fn($s) => $s['report_count'] === 0 && empty($s['is_past']))->count();
        $totalBelumTerpenuhi = max(0, 24 - $totalIntervalTerisi);
        $totalInsiden = $allReports->filter(fn($r) => $r['kondisi'] === 'Tidak Aman')->count();
        $countSedangKeluar = $allIzins->filter(fn($i) => $i->status === 'Sedang Keluar')->count();

            return $memoMonitoring = [
                'sesiList' => $sesiList,
                'petugasMonitoringList' => $petugasMonitoringList,
                'summary' => [
                    'total_terlapor' => $totalTerlapor,
                    'total_interval_terisi' => $totalIntervalTerisi,
                    'total_interval_terlewat' => $totalIntervalTerlewat,
                    'total_interval_sisa_belum' => $totalIntervalSisaBelum,
                    'total_belum_terpenuhi' => $totalBelumTerpenuhi,
                    'jumlah_petugas_keamanan' => $jumlahPetugasKeamanan,
                    'target_jam_per_petugas' => $targetJamPerPetugas,
                    'total_insiden' => $totalInsiden,
                    'count_sedang_keluar' => $countSedangKeluar,
                    'status_keseluruhan' => $totalInsiden > 0 ? 'Tidak Aman' : 'Aman',
                    'current_active_session' => "{$curH1}.00 - {$curH2}.00 WITA",
                    'active_session_report_count' => $activeSessionReportCount,
                ],
            ];
        };

        return Inertia::render('Keamanan/PublicMonitoring', [
            'unitSppg' => $unitSppg->only(['id', 'nama', 'kode_sppg', 'alamat_lengkap', 'latitude', 'longitude']),
            'token' => $token,
            'todayDate' => $today,
            'hariPertama' => $hariPertama,
            'hariKedua' => $hariKedua,
            'labelRentangOperasional' => Carbon::parse($hariPertama)->locale('id')->isoFormat('dddd, D MMMM Y') . ' s/d ' . Carbon::parse($hariKedua)->locale('id')->isoFormat('dddd, D MMMM Y'),
            'serverTimeWita' => $nowWita->format('H:i:s'),
            'currentActiveSession' => $currentActiveSession,
            'sesiList' => Inertia::defer(fn () => $resolveMonitoring()['sesiList']),
            'petugasMonitoringList' => Inertia::defer(fn () => $resolveMonitoring()['petugasMonitoringList']),
            'summary' => Inertia::defer(fn () => $resolveMonitoring()['summary']),
        ]);
    }
}
