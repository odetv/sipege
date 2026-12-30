<?php

namespace App\Http\Controllers;

use App\Models\KelompokPenerimaManfaat;
use App\Models\KeuanganSaldoAwal;
use App\Models\Periode;
use App\Models\Petugas;
use App\Models\RekeningBank;
use App\Models\SettingKopDokumen;
use App\Models\TransaksiKeuangan;
use App\Models\UnitSppg;
use App\Models\WorkOrder;
use App\Services\HakAksesService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class LaporanPenggunaanDanaController extends Controller
{
    private const PESERTA_DIDIK_ROWS = [
        ['key' => 'paud_tk', 'label' => 'PAUD/TK/RA/TKLB'],
        ['key' => 'sd_1_3', 'label' => 'SD/MI/ SD SLB Kelas 1-3'],
        ['key' => 'sd_4_6', 'label' => 'SD/MI/ SD SLB Kelas 4-6'],
        ['key' => 'smp_mts', 'label' => 'SMP/MTs/ SMP SLB/Pesantren Kelas 1-3'],
        ['key' => 'sma_ma', 'label' => 'SMA/MA/SMK/SMA SLB/Pesantren Kelas 4-6'],
        ['key' => 'ats_lt_9', 'label' => 'ATS Usia < 9 tahun'],
        ['key' => 'ats_9_18', 'label' => 'ATS Usia 9 -18 Tahun'],
        ['key' => 'pendidik', 'label' => 'Pendidik'],
        ['key' => 'tendik', 'label' => 'Tenaga Kependidikan'],
    ];

    private const NON_PESERTA_DIDIK_ROWS = [
        ['key' => 'ibu_hamil', 'label' => 'Ibu Hamil'],
        ['key' => 'ibu_menyusui', 'label' => 'Ibu Menyusui'],
        ['key' => 'balita', 'label' => 'Balita'],
    ];

    private const OPERASIONAL_ROWS = [
        'Insentif Relawan',
        'Insentif Harian Penanggung Jawab Satuan Pendidikan',
        'Insentif Kader',
        'BPJS Ketenagakerjaan',
        'Listrik',
        'Air Kemasan Galon',
        'Air PDAM',
        'Air Minum',
        'Gas',
        'BBM',
        'Pulsa',
        'Internet',
        'ATK',
        'Alat Kebersihan',
        'APD',
        'Lain-lain',
    ];

    public function index(Request $request): Response
    {
        $user = $request->user();
        if ($user && !HakAksesService::can($user, 'laporan_penggunaan_dana', 'view')) {
            abort(403, 'Anda tidak memiliki izin mengakses halaman Laporan Keuangan.');
        }

        $payload = $this->buildReportPayload($request);
        $payload['initialTab'] = 'harian';
        $payload['singleSection'] = false;

        return Inertia::render('Laporan/Keuangan/PenggunaanDana', $payload);
    }

    public function harian(Request $request): Response
    {
        $user = $request->user();
        if ($user && !HakAksesService::can($user, 'laporan_penggunaan_dana', 'menu_harian')) {
            abort(403, 'Anda tidak memiliki izin mengakses halaman Laporan Harian Keuangan.');
        }

        $payload = $this->buildReportPayload($request);
        $payload['initialTab'] = 'harian';
        $payload['singleSection'] = true;
        $payload['pageTitle'] = 'Laporan Harian Keuangan (IX.a)';

        return Inertia::render('Laporan/Keuangan/PenggunaanDana', $payload);
    }

    public function duaMingguan(Request $request): Response
    {
        $user = $request->user();
        if ($user && !HakAksesService::can($user, 'laporan_penggunaan_dana', 'menu_2_mingguan')) {
            abort(403, 'Anda tidak memiliki izin mengakses halaman Laporan 2 Mingguan Keuangan.');
        }

        $payload = $this->buildReportPayload($request);
        $payload['initialTab'] = 'mingguan';
        $payload['singleSection'] = true;
        $payload['pageTitle'] = 'Laporan 2 Mingguan Keuangan (IX.b)';

        return Inertia::render('Laporan/Keuangan/PenggunaanDana', $payload);
    }

    public function bulanan(Request $request): Response
    {
        $user = $request->user();
        if ($user && !HakAksesService::can($user, 'laporan_penggunaan_dana', 'menu_bulanan')) {
            abort(403, 'Anda tidak memiliki izin mengakses halaman Laporan Bulanan Keuangan.');
        }

        $payload = $this->buildReportPayload($request);
        $payload['initialTab'] = 'bulanan';
        $payload['singleSection'] = true;
        $payload['pageTitle'] = 'Laporan Bulanan Keuangan (IX.c)';

        return Inertia::render('Laporan/Keuangan/PenggunaanDana', $payload);
    }

    public function rekapitulasiPorsi(Request $request): Response
    {
        $user = $request->user();
        if (
            $user
            && !HakAksesService::can($user, 'laporan_gizi', 'menu_rekap_porsi')
            && !HakAksesService::can($user, 'laporan_penggunaan_dana', 'view')
        ) {
            abort(403, 'Anda tidak memiliki izin mengakses halaman Rekapitulasi Perhitungan Porsi SPPG.');
        }

        $payload = $this->buildReportPayload($request);
        $payload['initialTab'] = 'rekap_porsi';
        $payload['singleSection'] = true;
        $payload['pageTitle'] = 'Rekapitulasi Perhitungan Porsi SPPG (X.a)';

        return Inertia::render('Laporan/Keuangan/PenggunaanDana', $payload);
    }

    public function data(Request $request): JsonResponse
    {
        $user = $request->user();
        if (
            $user
            && !HakAksesService::can($user, 'laporan_penggunaan_dana', 'view')
            && !HakAksesService::can($user, 'laporan_gizi', 'menu_rekap_porsi')
        ) {
            abort(403, 'Anda tidak memiliki izin mengakses data Laporan Keuangan.');
        }

        return response()->json($this->buildReportPayload($request));
    }

    private function buildReportPayload(Request $request): array
    {
        $user = $request->user();
        $unitSppg = UnitSppg::find($user?->unit_sppg_id);
        $unitId = $unitSppg?->id;

        $periodes = $unitId
            ? Periode::where('unit_sppg_id', $unitId)->orderByDesc('nomor_periode')->get()
            : collect();

        $latestWo = $unitId
            ? WorkOrder::where('unit_sppg_id', $unitId)->orderByDesc('tanggal_distribusi')->first()
            : null;

        $defaultTanggal = $latestWo?->tanggal_distribusi
            ? Carbon::parse($latestWo->tanggal_distribusi)->format('Y-m-d')
            : now('Asia/Makassar')->format('Y-m-d');

        $tanggal = $this->sanitizeDate($request->query('tanggal'), $defaultTanggal);

        $defaultPeriode = $periodes->first(function ($p) use ($defaultTanggal) {
            return $p->tanggal_mulai && $p->tanggal_selesai
                && $defaultTanggal >= substr((string) $p->tanggal_mulai, 0, 10)
                && $defaultTanggal <= substr((string) $p->tanggal_selesai, 0, 10);
        }) ?? $periodes->first();

        $selectedPeriodeId = $request->query('periode_id') ?: ($defaultPeriode?->id ? (string) $defaultPeriode->id : '');
        $selectedPeriode = $periodes->firstWhere('id', (int) $selectedPeriodeId) ?? $defaultPeriode;

        $mingguanStart = $this->sanitizeDate(
            $request->query('start_date'),
            $selectedPeriode?->tanggal_mulai
                ? Carbon::parse($selectedPeriode->tanggal_mulai)->format('Y-m-d')
                : Carbon::parse($tanggal)->subDays(13)->format('Y-m-d')
        );
        $mingguanEnd = $this->sanitizeDate(
            $request->query('end_date'),
            $selectedPeriode?->tanggal_selesai
                ? Carbon::parse($selectedPeriode->tanggal_selesai)->format('Y-m-d')
                : $tanggal
        );
        if ($mingguanEnd < $mingguanStart) {
            $mingguanEnd = $mingguanStart;
        }

        $bulan = $this->sanitizeMonth(
            $request->query('bulan'),
            Carbon::parse($tanggal)->format('Y-m')
        );

        $unitMeta = $this->resolveUnitMeta($unitSppg, $unitId);

        return [
            'unitMeta' => $unitMeta,
            'kopConfig' => $unitId ? SettingKopDokumen::getActiveConfig($unitId) : null,
            'filters' => [
                'tanggal' => $tanggal,
                'periode_id' => $selectedPeriode?->id ? (string) $selectedPeriode->id : '',
                'start_date' => $mingguanStart,
                'end_date' => $mingguanEnd,
                'bulan' => $bulan,
            ],
            'periodes' => $periodes->map(fn ($p) => [
                'id' => $p->id,
                'nomor_periode' => $p->nomor_periode,
                'tanggal_mulai' => $p->tanggal_mulai ? Carbon::parse($p->tanggal_mulai)->format('Y-m-d') : null,
                'tanggal_selesai' => $p->tanggal_selesai ? Carbon::parse($p->tanggal_selesai)->format('Y-m-d') : null,
            ])->values(),
            'harian' => $this->buildHarianData($unitId, $unitMeta, $tanggal),
            'mingguan' => $this->buildMingguanData($unitId, $unitMeta, $mingguanStart, $mingguanEnd, $selectedPeriode),
            'bulanan' => $this->buildBulananData($unitId, $unitMeta, $bulan),
            'rekapPorsi' => $this->buildRekapPorsiData($unitId, $mingguanStart, $mingguanEnd),
        ];
    }

    private function resolveUnitMeta(?UnitSppg $unitSppg, ?int $unitId): array
    {
        $rekeningUtama = null;
        $kepalaSppg = '';
        $pengawasKeuangan = '';

        if ($unitId) {
            $rekeningUtama = RekeningBank::where('unit_sppg_id', $unitId)
                ->where('status_aktif', true)
                ->orderByDesc('is_utama')
                ->first();

            $petugasList = Petugas::where('unit_sppg_id', $unitId)
                ->where('status', 'Aktif')
                ->get(['nama', 'jabatan']);

            foreach ($petugasList as $pt) {
                $jab = mb_strtolower((string) $pt->jabatan);
                if (!$kepalaSppg && str_contains($jab, 'kepala sppg')) {
                    $kepalaSppg = (string) $pt->nama;
                }
                if (!$pengawasKeuangan && (str_contains($jab, 'pengawas keuangan') || str_contains($jab, 'akuntan') || str_contains($jab, 'keuangan'))) {
                    $pengawasKeuangan = (string) $pt->nama;
                }
            }
        }

        if (!$kepalaSppg && $unitSppg?->user) {
            $kepalaSppg = (string) ($unitSppg->user->nama ?? '');
        }

        $bankName = $rekeningUtama
            ? ($rekeningUtama->jenis_bank === 'Lainnya' ? ($rekeningUtama->nama_bank_lainnya ?: 'Bank') : $rekeningUtama->jenis_bank)
            : '';
        $rekNo = $rekeningUtama?->nomor_virtual_account ?: ($rekeningUtama?->nomor_rekening ?: '');
        $rekeningLabel = trim(($bankName ? $bankName . ' - ' : '') . $rekNo);

        return [
            'nama_sppg' => (string) ($unitSppg?->nama ?? ''),
            'id_sppg' => (string) ($unitSppg?->id_sppg ?? ''),
            'kode_sppg' => (string) ($unitSppg?->kode_sppg ?? ''),
            'kecamatan' => (string) ($unitSppg?->kecamatan ?? ''),
            'kabupaten' => (string) ($unitSppg?->kabupaten ?? ''),
            'provinsi' => (string) ($unitSppg?->provinsi ?? ''),
            'nama_yayasan' => (string) ($unitSppg?->nama_yayasan ?? ''),
            'no_rekening_va' => $rekeningLabel,
            'kepala_sppg' => $kepalaSppg,
            'pengawas_keuangan' => $pengawasKeuangan,
        ];
    }

    private function buildHarianData(?int $unitId, array $unitMeta, string $tanggal): array
    {
        $pesertaRows = [];
        foreach (self::PESERTA_DIDIK_ROWS as $def) {
            $pesertaRows[$def['key']] = [
                'key' => $def['key'],
                'kelompok' => $def['label'],
                'nama_sekolah' => '',
                'sekolah_list' => [],
                'jml_laki' => 0,
                'jml_perempuan' => 0,
                'jumlah' => 0,
            ];
        }

        $nonPesertaRows = [];
        foreach (self::NON_PESERTA_DIDIK_ROWS as $def) {
            $nonPesertaRows[$def['key']] = [
                'key' => $def['key'],
                'kelompok' => $def['label'],
                'nama_posyandu' => '',
                'posyandu_list' => [],
                'jml_laki' => 0,
                'jml_perempuan' => 0,
                'jumlah' => 0,
            ];
        }

        $bahanBakuItems = [];
        $operasionalMap = [];
        foreach (self::OPERASIONAL_ROWS as $opLabel) {
            $operasionalMap[$opLabel] = [
                'kebutuhan' => $opLabel,
                'biaya_per_hari' => 0,
                'keterangan' => '',
            ];
        }

        if ($unitId) {
            $wo = WorkOrder::with(['kelompoks.kelompok.rincian', 'items'])
                ->where('unit_sppg_id', $unitId)
                ->whereDate('tanggal_distribusi', $tanggal)
                ->first();

            if ($wo && $wo->kelompoks->isNotEmpty()) {
                foreach ($wo->kelompoks as $wk) {
                    if (!$wk->is_menerima) {
                        continue;
                    }
                    $kelompok = $wk->kelompok;
                    $namaKelompok = $kelompok?->nama_kelompok ?: ($wk->snapshot_kelompok['nama_kelompok'] ?? '');
                    $jenisGroup = mb_strtolower((string) ($kelompok?->jenis_kelompok ?? ($wk->snapshot_kelompok['jenis_kelompok'] ?? '')));
                    $rincians = is_array($wk->rincian) && count($wk->rincian) > 0
                        ? $wk->rincian
                        : ($kelompok?->rincian?->toArray() ?? []);

                    if (count($rincians) > 0) {
                        foreach ($rincians as $r) {
                            $kat = (string) ($r['kategori'] ?? $kelompok?->kategori_penerima ?? '');
                            $l = (int) ($r['jumlah_laki_laki'] ?? 0);
                            $p = (int) ($r['jumlah_perempuan'] ?? 0);
                            $tot = (int) ($r['total'] ?? ($l + $p));
                            $this->accumulateSasaranRow($pesertaRows, $nonPesertaRows, $kat, $jenisGroup, $namaKelompok, $l, $p, $tot);
                        }
                    } else {
                        $kat = (string) ($kelompok?->kategori_penerima ?? '');
                        $tot = (int) ($wk->total_penerima ?? ($wk->porsi_kecil + $wk->porsi_besar));
                        $this->accumulateSasaranRow($pesertaRows, $nonPesertaRows, $kat, $jenisGroup, $namaKelompok, 0, 0, $tot);
                    }
                }
            } else {
                $kelompoks = KelompokPenerimaManfaat::with('rincian')
                    ->where('unit_sppg_id', $unitId)
                    ->where('is_aktif', true)
                    ->get();

                foreach ($kelompoks as $kl) {
                    $namaKelompok = (string) $kl->nama_kelompok;
                    $jenisGroup = mb_strtolower((string) $kl->jenis_kelompok);
                    if ($kl->rincian->isNotEmpty()) {
                        foreach ($kl->rincian as $r) {
                            $kat = (string) ($r->kategori ?? $kl->kategori_penerima ?? '');
                            $l = (int) $r->jumlah_laki_laki;
                            $p = (int) $r->jumlah_perempuan;
                            $tot = (int) ($r->total ?: ($l + $p));
                            $this->accumulateSasaranRow($pesertaRows, $nonPesertaRows, $kat, $jenisGroup, $namaKelompok, $l, $p, $tot);
                        }
                    } else {
                        $this->accumulateSasaranRow(
                            $pesertaRows,
                            $nonPesertaRows,
                            (string) ($kl->kategori_penerima ?? ''),
                            $jenisGroup,
                            $namaKelompok,
                            (int) $kl->jumlah_laki_laki,
                            (int) $kl->jumlah_perempuan,
                            (int) $kl->total_penerima
                        );
                    }
                }
            }

            $trxList = TransaksiKeuangan::where('unit_sppg_id', $unitId)
                ->whereDate('tanggal', $tanggal)
                ->where('arus', 'keluar')
                ->where(function ($q) {
                    $q->whereNull('status')->orWhere('status', '!=', 'Ditolak');
                })
                ->orderBy('id')
                ->get();

            foreach ($trxList as $trx) {
                $kat = mb_strtolower((string) $trx->kategori);
                $nom = (float) $trx->nominal;
                if (str_contains($kat, 'bahan')) {
                    $vol = (float) ($trx->volume ?: 1);
                    $harga = $vol > 0 ? round($nom / $vol, 2) : $nom;
                    $bahanBakuItems[] = [
                        'nama_bahan' => (string) $trx->nama_transaksi,
                        'jumlah' => $vol,
                        'satuan' => (string) ($trx->satuan ?: 'kg'),
                        'harga_satuan' => $harga,
                        'total' => $nom,
                    ];
                } else {
                    $bucket = $this->mapOperasionalBucket((string) $trx->nama_transaksi, (string) $trx->keterangan);
                    $operasionalMap[$bucket]['biaya_per_hari'] += $nom;
                    if ($trx->nama_transaksi) {
                        $prevKet = $operasionalMap[$bucket]['keterangan'];
                        $operasionalMap[$bucket]['keterangan'] = $prevKet
                            ? ($prevKet . '; ' . $trx->nama_transaksi)
                            : (string) $trx->nama_transaksi;
                    }
                }
            }

            if (count($bahanBakuItems) === 0 && $wo && $wo->items->isNotEmpty()) {
                foreach ($wo->items as $item) {
                    $qty = (float) ($item->total_gross_kg ?: 0);
                    $harga = (float) ($item->harga_master ?: 0);
                    $total = (float) ($item->subtotal_master ?: ($qty * $harga));
                    if ($qty <= 0 && $total <= 0) {
                        continue;
                    }
                    $bahanBakuItems[] = [
                        'nama_bahan' => (string) $item->nama_bahan,
                        'jumlah' => $qty,
                        'satuan' => 'kg',
                        'harga_satuan' => $harga,
                        'total' => $total,
                    ];
                }
            }
        }

        if (count($bahanBakuItems) === 0) {
            $bahanBakuItems = [
                ['nama_bahan' => '', 'jumlah' => 0, 'satuan' => '', 'harga_satuan' => 0, 'total' => 0],
            ];
        }

        $pesertaFinal = array_map(function ($row) {
            $row['nama_sekolah'] = implode(', ', array_slice(array_unique($row['sekolah_list']), 0, 12));
            unset($row['sekolah_list']);
            return $row;
        }, array_values($pesertaRows));

        $nonPesertaFinal = array_map(function ($row) {
            $row['nama_posyandu'] = implode(', ', array_slice(array_unique($row['posyandu_list']), 0, 12));
            unset($row['posyandu_list']);
            return $row;
        }, array_values($nonPesertaRows));

        return [
            'nomor' => '',
            'tanggal' => $tanggal,
            'peserta_didik' => $pesertaFinal,
            'non_peserta_didik' => $nonPesertaFinal,
            'bahan_baku' => $bahanBakuItems,
            'biaya_operasional' => array_values($operasionalMap),
            'tempat_tanggal' => $this->formatTempatTanggal($unitMeta['kabupaten'], $tanggal),
        ];
    }

    private function buildMingguanData(?int $unitId, array $unitMeta, string $startDate, string $endDate, ?Periode $periode): array
    {
        $summary = $this->computeFinanceRangeSummary($unitId, $startDate, $endDate);
        $nomorPeriode = $periode?->nomor_periode ? str_pad((string) $periode->nomor_periode, 2, '0', STR_PAD_LEFT) : '01';
        $monthRoman = $this->toRoman((int) Carbon::parse($endDate)->format('n'));
        $year = Carbon::parse($endDate)->format('Y');

        return [
            'nomor' => "{$nomorPeriode}/LPA/{$monthRoman}/{$year}",
            'periode_start' => $startDate,
            'periode_end' => $endDate,
            'nama_penandatangan' => $unitMeta['kepala_sppg'],
            'jabatan_penandatangan' => $unitMeta['kepala_sppg'] ? 'Kepala SPPG' : '',
            'pihak_penerima' => $unitMeta['nama_yayasan'],
            'dana_pemasukan' => $summary['dana_pemasukan'],
            'bahan_baku' => $summary['bahan_baku'],
            'operasional' => $summary['operasional'],
            'total_realisasi' => $summary['total_realisasi'],
            'sisa_anggaran' => $summary['sisa_anggaran'],
            'ket_bahan_baku' => $summary['ket_bahan_baku'],
            'ket_operasional' => $summary['ket_operasional'],
            'no_rekening_va' => $unitMeta['no_rekening_va'],
            'tempat_tanggal' => $this->formatTempatTanggal($unitMeta['kabupaten'], $endDate),
        ];
    }

    private function buildBulananData(?int $unitId, array $unitMeta, string $bulan): array
    {
        $startDate = Carbon::parse($bulan . '-01')->startOfMonth()->format('Y-m-d');
        $endDate = Carbon::parse($bulan . '-01')->endOfMonth()->format('Y-m-d');
        $summary = $this->computeFinanceRangeSummary($unitId, $startDate, $endDate);

        $monthRoman = $this->toRoman((int) Carbon::parse($startDate)->format('n'));
        $year = Carbon::parse($startDate)->format('Y');

        // B. Anggaran Ledger
        $anggaranRows = [];
        $runningSaldo = (float) $summary['saldo_awal_pembuka'];
        $anggaranRows[] = [
            'no' => 1,
            'tanggal' => $startDate,
            'perihal' => 'Penerimaan Saldo Awal',
            'dana_masuk' => $runningSaldo,
            'dana_keluar' => 0,
            'saldo' => $runningSaldo,
            'keterangan' => 'Saldo awal / dana pembuka bulan ' . $this->formatBulanTahunIndo($startDate),
        ];

        if ($unitId) {
            $trxBulan = TransaksiKeuangan::where('unit_sppg_id', $unitId)
                ->whereBetween('tanggal', [$startDate, $endDate])
                ->where(function ($q) {
                    $q->whereNull('status')->orWhere('status', '!=', 'Ditolak');
                })
                ->orderBy('tanggal')
                ->orderBy('id')
                ->get();

            $rowNo = 2;
            foreach ($trxBulan as $trx) {
                $isMasuk = $trx->arus === 'masuk';
                $masuk = $isMasuk ? (float) $trx->nominal : 0;
                $keluar = $isMasuk ? 0 : (float) $trx->nominal;
                $runningSaldo += $masuk - $keluar;
                $kat = (string) $trx->kategori;
                $perihal = $isMasuk
                    ? ($trx->nama_transaksi ?: 'Penerimaan Dana')
                    : (str_contains(mb_strtolower($kat), 'bahan')
                        ? 'Bahan Baku Pangan: ' . $trx->nama_transaksi
                        : 'Biaya Operasional: ' . $trx->nama_transaksi);

                $anggaranRows[] = [
                    'no' => $rowNo++,
                    'tanggal' => $trx->tanggal ? Carbon::parse($trx->tanggal)->format('Y-m-d') : $startDate,
                    'perihal' => $perihal,
                    'dana_masuk' => $masuk,
                    'dana_keluar' => $keluar,
                    'saldo' => $runningSaldo,
                    'keterangan' => (string) ($trx->keterangan ?: $trx->vendor ?: ''),
                ];
            }
        }

        // C. Penerima Manfaat Bulanan (per tanggal distribusi di bulan tersebut)
        $pmRows = [];
        if ($unitId) {
            $wos = WorkOrder::with(['kelompoks.kelompok.rincian'])
                ->where('unit_sppg_id', $unitId)
                ->whereBetween('tanggal_distribusi', [$startDate, $endDate])
                ->orderBy('tanggal_distribusi')
                ->get();

            $no = 1;
            foreach ($wos as $wo) {
                $counts = $this->emptyCategoryCounts();
                foreach ($wo->kelompoks as $wk) {
                    if (!$wk->is_menerima) {
                        continue;
                    }
                    $kelompok = $wk->kelompok;
                    $rincians = is_array($wk->rincian) && count($wk->rincian) > 0
                        ? $wk->rincian
                        : ($kelompok?->rincian?->toArray() ?? []);

                    if (count($rincians) > 0) {
                        foreach ($rincians as $r) {
                            $kat = (string) ($r['kategori'] ?? $kelompok?->kategori_penerima ?? '');
                            $tot = (int) ($r['total'] ?? ((int) ($r['jumlah_laki_laki'] ?? 0) + (int) ($r['jumlah_perempuan'] ?? 0)));
                            $key = $this->matchCategoryKey($kat, mb_strtolower((string) ($kelompok?->jenis_kelompok ?? '')));
                            if ($key && isset($counts[$key])) {
                                $counts[$key] += $tot;
                            }
                        }
                    } else {
                        $kat = (string) ($kelompok?->kategori_penerima ?? '');
                        $tot = (int) ($wk->total_penerima ?? ($wk->porsi_kecil + $wk->porsi_besar));
                        $key = $this->matchCategoryKey($kat, mb_strtolower((string) ($kelompok?->jenis_kelompok ?? '')));
                        if ($key && isset($counts[$key])) {
                            $counts[$key] += $tot;
                        }
                    }
                }

                $tglObj = Carbon::parse($wo->tanggal_distribusi)->locale('id');
                $pmRows[] = array_merge([
                    'no' => $no++,
                    'hari' => $tglObj->translatedFormat('l'),
                    'tanggal' => $tglObj->format('d-m-Y'),
                    'ket' => (string) ($wo->nama_menu ?: ''),
                    'total' => array_sum($counts),
                ], $counts);
            }
        }

        if (count($pmRows) === 0) {
            $pmRows[] = array_merge([
                'no' => 1,
                'hari' => '',
                'tanggal' => '',
                'ket' => '',
                'total' => 0,
            ], $this->emptyCategoryCounts());
        }

        return [
            'nomor' => "01/LPA/{$monthRoman}/{$year}",
            'nomor_anggaran' => "01/LPA-AGG/{$monthRoman}/{$year}",
            'bulan' => $bulan,
            'bulan_label' => $this->formatBulanTahunIndo($startDate),
            'nama_penandatangan' => $unitMeta['kepala_sppg'],
            'jabatan_penandatangan' => $unitMeta['kepala_sppg'] ? 'Kepala SPPG' : '',
            'pihak_penerima' => $unitMeta['nama_yayasan'],
            'dana_pemasukan' => $summary['dana_pemasukan'],
            'bahan_baku' => $summary['bahan_baku'],
            'operasional' => $summary['operasional'],
            'total_realisasi' => $summary['total_realisasi'],
            'sisa_anggaran' => $summary['sisa_anggaran'],
            'ket_bahan_baku' => $summary['ket_bahan_baku'],
            'ket_operasional' => $summary['ket_operasional'],
            'no_rekening_va' => $unitMeta['no_rekening_va'],
            'tempat_tanggal' => $this->formatTempatTanggal($unitMeta['kabupaten'], $endDate),
            'anggaran_rows' => $anggaranRows,
            'pm_rows' => $pmRows,
        ];
    }

    private function buildRekapPorsiData(?int $unitId, string $startDate, string $endDate): array
    {
        $days = [];
        $cur = Carbon::parse($startDate);
        $end = Carbon::parse($endDate);
        $maxDays = 31;
        while ($cur->lte($end) && count($days) < $maxDays) {
            $days[] = [
                'date' => $cur->format('Y-m-d'),
                'label' => $cur->locale('id')->translatedFormat('d F Y'),
            ];
            $cur->addDay();
        }

        $dailyStats = [];
        foreach ($days as $d) {
            $dailyStats[$d['date']] = [
                'pk_porsi' => 0,
                'pk_biaya' => 0,
                'pb_porsi' => 0,
                'pb_biaya' => 0,
                'op_porsi' => 0,
                'op_biaya' => 0,
                'fas_porsi' => 0,
                'fas_biaya' => 0,
            ];
        }

        if ($unitId && count($days) > 0) {
            $wos = WorkOrder::where('unit_sppg_id', $unitId)
                ->whereBetween('tanggal_distribusi', [$startDate, $endDate])
                ->get();

            foreach ($wos as $wo) {
                $dStr = Carbon::parse($wo->tanggal_distribusi)->format('Y-m-d');
                if (!isset($dailyStats[$dStr])) {
                    continue;
                }
                $pk = (int) $wo->total_pk;
                $pb = (int) $wo->total_pb;
                $dailyStats[$dStr]['pk_porsi'] += $pk;
                $dailyStats[$dStr]['pk_biaya'] += $pk * 8000;
                $dailyStats[$dStr]['pb_porsi'] += $pb;
                $dailyStats[$dStr]['pb_biaya'] += $pb * 10000;
                $dailyStats[$dStr]['op_porsi'] += ($pk + $pb);
                $dailyStats[$dStr]['fas_porsi'] += ($pk + $pb);
            }

            $trxList = TransaksiKeuangan::where('unit_sppg_id', $unitId)
                ->whereBetween('tanggal', [$startDate, $endDate])
                ->where('arus', 'keluar')
                ->where(function ($q) {
                    $q->whereNull('status')->orWhere('status', '!=', 'Ditolak');
                })
                ->get();

            foreach ($trxList as $trx) {
                $dStr = Carbon::parse($trx->tanggal)->format('Y-m-d');
                if (!isset($dailyStats[$dStr])) {
                    continue;
                }
                $kat = mb_strtolower((string) $trx->kategori);
                $nom = (float) $trx->nominal;
                if (str_contains($kat, 'fasilitas')) {
                    $dailyStats[$dStr]['fas_biaya'] += $nom;
                } elseif (!str_contains($kat, 'bahan')) {
                    $dailyStats[$dStr]['op_biaya'] += $nom;
                }
            }
        }

        $rowDefs = [
            ['no' => 1, 'kebutuhan' => 'Porsi Kecil (Rp 8.000)', 'anggaran' => 8000, 'porsi_key' => 'pk_porsi', 'biaya_key' => 'pk_biaya'],
            ['no' => 2, 'kebutuhan' => 'Porsi Besar (Rp 10.000)', 'anggaran' => 10000, 'porsi_key' => 'pb_porsi', 'biaya_key' => 'pb_biaya'],
            ['no' => 3, 'kebutuhan' => 'Biaya Operasional', 'anggaran' => 3000, 'porsi_key' => 'op_porsi', 'biaya_key' => 'op_biaya'],
            ['no' => 4, 'kebutuhan' => 'Insentif / Sewa Fasilitas', 'anggaran' => 2000, 'porsi_key' => 'fas_porsi', 'biaya_key' => 'fas_biaya'],
        ];

        $rows = [];
        foreach ($rowDefs as $def) {
            $perDate = [];
            $totalBiaya = 0;
            foreach ($days as $d) {
                $porsi = $dailyStats[$d['date']][$def['porsi_key']] ?? 0;
                $biaya = $dailyStats[$d['date']][$def['biaya_key']] ?? 0;
                $perDate[$d['date']] = [
                    'porsi' => $porsi,
                    'biaya' => $biaya,
                ];
                $totalBiaya += $biaya;
            }
            $rows[] = [
                'no' => $def['no'],
                'kebutuhan' => $def['kebutuhan'],
                'anggaran' => $def['anggaran'],
                'per_date' => $perDate,
                'total' => $totalBiaya,
            ];
        }

        return [
            'start_date' => $startDate,
            'end_date' => $endDate,
            'days' => $days,
            'rows' => $rows,
        ];
    }

    private function computeFinanceRangeSummary(?int $unitId, string $startDate, string $endDate): array
    {
        $saldoAwalPembuka = 0.0;
        $danaMasukRange = 0.0;
        $bahanBaku = 0.0;
        $operasional = 0.0;
        $bbCount = 0;
        $opCount = 0;

        if ($unitId) {
            $saldoAwalRecord = KeuanganSaldoAwal::where('unit_sppg_id', $unitId)->orderBy('tanggal')->first();
            $saldoAwalPembuka = (float) ($saldoAwalRecord?->nominal ?? 0);

            $priorNet = (float) TransaksiKeuangan::where('unit_sppg_id', $unitId)
                ->whereDate('tanggal', '<', $startDate)
                ->where(function ($q) {
                    $q->whereNull('status')->orWhere('status', '!=', 'Ditolak');
                })
                ->selectRaw("COALESCE(SUM(CASE WHEN arus = 'masuk' THEN nominal ELSE -nominal END), 0) as net")
                ->value('net');

            $saldoAwalPembuka += $priorNet;

            $trxRange = TransaksiKeuangan::where('unit_sppg_id', $unitId)
                ->whereBetween('tanggal', [$startDate, $endDate])
                ->where(function ($q) {
                    $q->whereNull('status')->orWhere('status', '!=', 'Ditolak');
                })
                ->get(['arus', 'kategori', 'nominal']);

            foreach ($trxRange as $trx) {
                $nom = (float) $trx->nominal;
                if ($trx->arus === 'masuk') {
                    $danaMasukRange += $nom;
                } else {
                    $kat = mb_strtolower((string) $trx->kategori);
                    if (str_contains($kat, 'bahan')) {
                        $bahanBaku += $nom;
                        $bbCount++;
                    } else {
                        $operasional += $nom;
                        $opCount++;
                    }
                }
            }
        }

        $danaPemasukan = $saldoAwalPembuka + $danaMasukRange;
        $totalRealisasi = $bahanBaku + $operasional;
        $sisaAnggaran = $danaPemasukan - $totalRealisasi;

        return [
            'saldo_awal_pembuka' => $saldoAwalPembuka,
            'dana_pemasukan' => $danaPemasukan,
            'bahan_baku' => $bahanBaku,
            'operasional' => $operasional,
            'total_realisasi' => $totalRealisasi,
            'sisa_anggaran' => $sisaAnggaran,
            'ket_bahan_baku' => $bbCount > 0 ? "Tercatat {$bbCount} transaksi pembelian bahan baku pangan." : 'Pembelanjaan bahan baku pangan',
            'ket_operasional' => $opCount > 0 ? "Tercatat {$opCount} transaksi biaya operasional & insentif." : 'Biaya operasional SPPG',
        ];
    }

    private function accumulateSasaranRow(
        array &$pesertaRows,
        array &$nonPesertaRows,
        string $kategori,
        string $jenisGroup,
        string $namaKelompok,
        int $laki,
        int $perempuan,
        int $total
    ): void {
        $key = $this->matchCategoryKey($kategori, $jenisGroup);
        if (!$key) {
            return;
        }

        $resolvedTotal = $total > 0 ? $total : ($laki + $perempuan);
        if (isset($pesertaRows[$key])) {
            $pesertaRows[$key]['jml_laki'] += $laki;
            $pesertaRows[$key]['jml_perempuan'] += $perempuan;
            $pesertaRows[$key]['jumlah'] += $resolvedTotal;
            if ($namaKelompok) {
                $pesertaRows[$key]['sekolah_list'][] = $namaKelompok;
            }
        } elseif (isset($nonPesertaRows[$key])) {
            $nonPesertaRows[$key]['jml_laki'] += $laki;
            $nonPesertaRows[$key]['jml_perempuan'] += $perempuan;
            $nonPesertaRows[$key]['jumlah'] += $resolvedTotal;
            if ($namaKelompok) {
                $nonPesertaRows[$key]['posyandu_list'][] = $namaKelompok;
            }
        }
    }

    private function matchCategoryKey(string $kategori, string $jenisGroup = ''): ?string
    {
        $k = mb_strtolower(trim($kategori));

        if (str_contains($k, 'hamil')) {
            return 'ibu_hamil';
        }
        if (str_contains($k, 'menyusui') || str_contains($k, 'busui')) {
            return 'ibu_menyusui';
        }
        if (str_contains($k, 'balita')) {
            return 'balita';
        }
        if (str_contains($k, 'paud') || str_contains($k, 'tk') || str_contains($k, 'ra')) {
            return 'paud_tk';
        }
        if (str_contains($k, '1-3') || str_contains($k, '1–3') || str_contains($k, 'kelas 1') || str_contains($k, 'bawah')) {
            if (str_contains($k, 'smp') || str_contains($k, 'mts') || str_contains($k, 'pesantren')) {
                return 'smp_mts';
            }
            return 'sd_1_3';
        }
        if (str_contains($k, '4-6') || str_contains($k, '4–6') || str_contains($k, 'kelas 4') || str_contains($k, 'atas')) {
            if (str_contains($k, 'sma') || str_contains($k, 'smk') || str_contains($k, 'ma') || str_contains($k, 'slb')) {
                return 'sma_ma';
            }
            return 'sd_4_6';
        }
        if (str_contains($k, 'sd')) {
            return 'sd_1_3';
        }
        if (str_contains($k, 'smp') || str_contains($k, 'mts') || str_contains($k, 'santri')) {
            return 'smp_mts';
        }
        if (str_contains($k, 'sma') || str_contains($k, 'smk') || str_contains($k, 'slb')) {
            return 'sma_ma';
        }
        if (str_contains($k, 'ats') && (str_contains($k, '< 9') || str_contains($k, '<9') || str_contains($k, 'di bawah 9'))) {
            return 'ats_lt_9';
        }
        if (str_contains($k, 'ats')) {
            return 'ats_9_18';
        }
        if (str_contains($k, 'kependidikan') || str_contains($k, 'tendik')) {
            return 'tendik';
        }
        if (str_contains($k, 'guru') || str_contains($k, 'pendidik')) {
            return 'pendidik';
        }

        if (str_contains($jenisGroup, 'posyandu')) {
            return 'balita';
        }

        return null;
    }

    private function mapOperasionalBucket(string $nama, string $ket): string
    {
        $text = mb_strtolower($nama . ' ' . $ket);
        $rules = [
            'Insentif Relawan' => ['relawan', 'gaji petugas', 'honor petugas', 'upah'],
            'Insentif Harian Penanggung Jawab Satuan Pendidikan' => ['penanggung jawab', 'satuan pendidikan', 'pic sekolah', 'insentif pm'],
            'Insentif Kader' => ['kader', 'posyandu'],
            'BPJS Ketenagakerjaan' => ['bpjs'],
            'Listrik' => ['listrik', 'pln', 'token'],
            'Air Kemasan Galon' => ['galon'],
            'Air PDAM' => ['pdam'],
            'Air Minum' => ['air minum', 'air mineral'],
            'Gas' => ['gas', 'lpg', 'elpiji'],
            'BBM' => ['bbm', 'bensin', 'solar', 'pertalite', 'pertamax', 'transport'],
            'Pulsa' => ['pulsa'],
            'Internet' => ['internet', 'wifi', 'indihome', 'kuota'],
            'ATK' => ['atk', 'alat tulis', 'kertas', 'tinta'],
            'Alat Kebersihan' => ['kebersihan', 'sabun', 'pel', 'sapu', 'detergen'],
            'APD' => ['apd', 'sarung tangan', 'masker', 'celemek', 'hairnet'],
        ];

        foreach ($rules as $bucket => $keywords) {
            foreach ($keywords as $kw) {
                if (str_contains($text, $kw)) {
                    return $bucket;
                }
            }
        }

        return 'Lain-lain';
    }

    private function emptyCategoryCounts(): array
    {
        $res = [];
        foreach (self::PESERTA_DIDIK_ROWS as $r) {
            $res[$r['key']] = 0;
        }
        foreach (self::NON_PESERTA_DIDIK_ROWS as $r) {
            $res[$r['key']] = 0;
        }
        return $res;
    }

    private function sanitizeDate(?string $val, string $fallback): string
    {
        if ($val && preg_match('/^\d{4}-\d{2}-\d{2}$/', $val)) {
            return $val;
        }
        return $fallback;
    }

    private function sanitizeMonth(?string $val, string $fallback): string
    {
        if ($val && preg_match('/^\d{4}-\d{2}$/', $val)) {
            return $val;
        }
        return $fallback;
    }

    private function formatTempatTanggal(string $kabupaten, string $dateStr): string
    {
        $kab = trim(preg_replace('/^(Kabupaten|Kab\.?|Kota)\s+/i', '', $kabupaten) ?: $kabupaten);
        $tgl = Carbon::parse($dateStr)->locale('id')->translatedFormat('d F Y');
        return ($kab ? $kab . ', ' : '') . $tgl;
    }

    private function formatBulanTahunIndo(string $dateStr): string
    {
        return Carbon::parse($dateStr)->locale('id')->translatedFormat('F Y');
    }

    private function toRoman(int $month): string
    {
        $map = [1 => 'I', 2 => 'II', 3 => 'III', 4 => 'IV', 5 => 'V', 6 => 'VI', 7 => 'VII', 8 => 'VIII', 9 => 'IX', 10 => 'X', 11 => 'XI', 12 => 'XII'];
        return $map[$month] ?? 'I';
    }
}
