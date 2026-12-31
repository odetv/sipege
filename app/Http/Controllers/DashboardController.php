<?php

namespace App\Http\Controllers;

use App\Models\KelompokPenerimaManfaat;
use App\Models\Periode;
use App\Models\Petugas;
use App\Models\TenantFile;
use App\Models\UnitSppg;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\TenantFileService;
use App\Support\WitaDateFormatter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public static function forgetUnitDashboardCache(?int $unitId): void
    {
        if (!$unitId) {
            return;
        }
        $todayStr = now()->toDateString();
        Cache::forget("dashboard_payload_v1_{$unitId}_{$todayStr}");
    }

    /**
     * Show the application dashboard.
     */
    public function index(Request $request): Response|RedirectResponse
    {
        $user = $request->user();

        // Jika data profil / Unit SPPG belum diinisialisasi, arahkan ke onboarding untuk melengkapi data
        if (!$user->isProfileCompleted()) {
            return redirect()->route('onboarding.index');
        }

        $unitSppg = $user->getCachedUnitSppg();

        $memoPayload = null;
        $resolveDashboardPayload = function () use (&$memoPayload, $unitSppg): array {
            if ($memoPayload !== null) {
                return $memoPayload;
            }

            if ($unitSppg && !app()->runningUnitTests()) {
                $todayStr = now()->toDateString();
                return $memoPayload = Cache::remember(
                    "dashboard_payload_v1_{$unitSppg->id}_{$todayStr}",
                    120,
                    fn () => $this->computeUnitDashboardPayload($unitSppg, $todayStr)
                );
            }

            return $memoPayload = $this->computeUnitDashboardPayload($unitSppg, now()->toDateString());
        };

        $platformStats = null;
        if ($user->isSuperAdmin()) {
            $platformStats = function () {
                $recentUnits = UnitSppg::with('user:id,nama,email,paket_langganan,status_pembayaran,kabupaten_domisili,provinsi_domisili,alamat_lengkap_domisili,latitude_domisili,longitude_domisili')
                    ->withCount(['users', 'petugas', 'kelompokPenerimaManfaat as kpm_count'])
                    ->orderByDesc('created_at')
                    ->limit(30)
                    ->get([
                        'id',
                        'uuid',
                        'id_sppg',
                        'kode_sppg',
                        'nama',
                        'email',
                        'nama_yayasan',
                        'status',
                        'kabupaten',
                        'provinsi',
                        'alamat_lengkap',
                        'latitude',
                        'longitude',
                        'user_id',
                        'created_at',
                    ]);

                $mapUnits = UnitSppg::with('user:id,nama,email,kabupaten_domisili,provinsi_domisili,alamat_lengkap_domisili,latitude_domisili,longitude_domisili')
                    ->withCount(['petugas', 'kelompokPenerimaManfaat as kpm_count'])
                    ->orderBy('nama')
                    ->limit(500)
                    ->get([
                        'id',
                        'uuid',
                        'id_sppg',
                        'kode_sppg',
                        'nama',
                        'photo',
                        'status',
                        'kabupaten',
                        'provinsi',
                        'alamat_lengkap',
                        'latitude',
                        'longitude',
                        'user_id',
                    ])
                    ->map(fn (UnitSppg $u) => [
                        'id' => $u->id,
                        'uuid' => $u->uuid,
                        'id_sppg' => $u->id_sppg,
                        'kode_sppg' => $u->kode_sppg,
                        'nama' => $u->nama,
                        'photo_url' => $u->photo ?: null,
                        'status' => $u->status,
                        'kabupaten' => $u->kabupaten,
                        'provinsi' => $u->provinsi,
                        'alamat_lengkap' => $u->alamat_lengkap,
                        'latitude' => $u->latitude !== null ? (float) $u->latitude : null,
                        'longitude' => $u->longitude !== null ? (float) $u->longitude : null,
                        'petugas_count' => (int) ($u->petugas_count ?? 0),
                        'kpm_count' => (int) ($u->kpm_count ?? 0),
                        'user' => $u->user ? [
                            'id' => $u->user->id,
                            'nama' => $u->user->nama,
                            'email' => $u->user->email,
                            'kabupaten_domisili' => $u->user->kabupaten_domisili,
                            'provinsi_domisili' => $u->user->provinsi_domisili,
                            'alamat_lengkap_domisili' => $u->user->alamat_lengkap_domisili,
                            'latitude_domisili' => $u->user->latitude_domisili !== null ? (float) $u->user->latitude_domisili : null,
                            'longitude_domisili' => $u->user->longitude_domisili !== null ? (float) $u->user->longitude_domisili : null,
                        ] : null,
                    ])
                    ->values()
                    ->all();

                $unitIds = $recentUnits->pluck('id')->all();
                $woCountsByUnit = empty($unitIds)
                    ? collect()
                    : WorkOrder::whereIn('unit_sppg_id', $unitIds)
                        ->selectRaw('unit_sppg_id, COUNT(*) as total')
                        ->groupBy('unit_sppg_id')
                        ->pluck('total', 'unit_sppg_id');

                $recentUnits->transform(function (UnitSppg $u) use ($woCountsByUnit) {
                    $u->setAttribute('work_orders_count', (int) ($woCountsByUnit[$u->id] ?? 0));
                    return $u;
                });

                $pendingUsers = User::where('role', '!=', User::ROLE_SUPERADMIN)
                    ->where('status_pembayaran', 'menunggu_pembayaran')
                    ->orderByDesc('pengajuan_langganan_at')
                    ->orderByDesc('updated_at')
                    ->limit(6)
                    ->get([
                        'id',
                        'nama',
                        'email',
                        'paket_langganan',
                        'siklus_langganan',
                        'nominal_langganan',
                        'pengajuan_langganan_at',
                        'updated_at',
                    ])
                    ->map(fn (User $u) => [
                        'id' => $u->id,
                        'nama' => $u->nama,
                        'email' => $u->email,
                        'paket_langganan' => $u->paket_langganan,
                        'siklus_langganan' => $u->siklus_langganan,
                        'nominal_langganan' => (float) ($u->nominal_langganan ?? 0),
                        'submitted_at' => WitaDateFormatter::dateTime($u->pengajuan_langganan_at ?? $u->updated_at),
                    ])
                    ->values()
                    ->all();

                $nonSuperUsers = User::where('role', '!=', User::ROLE_SUPERADMIN);
                $presenceSnapshot = $this->buildUserPresenceSnapshot();

                return [
                    'total_units' => UnitSppg::count(),
                    'operasional_units' => UnitSppg::where('status', 'Operasional')->count(),
                    'belum_operasional_units' => UnitSppg::where('status', 'Belum Operasional')->count(),
                    'suspend_units' => UnitSppg::where(function ($q) {
                        $q->where('status', 'like', 'Suspend%')->orWhere('status', 'Nonaktif');
                    })->count(),
                    'total_users' => (clone $nonSuperUsers)->count(),
                    'pending_subscriptions' => (clone $nonSuperUsers)->where('status_pembayaran', 'menunggu_pembayaran')->count(),
                    'paket_counts' => [
                        'pro' => (clone $nonSuperUsers)->where('paket_langganan', User::PAKET_PRO)->count(),
                        'standart' => (clone $nonSuperUsers)->where('paket_langganan', User::PAKET_STANDART)->count(),
                        'basic' => (clone $nonSuperUsers)->where('paket_langganan', User::PAKET_BASIC)->count(),
                        'free' => (clone $nonSuperUsers)->where('paket_langganan', User::PAKET_FREE)->count(),
                    ],
                    'total_petugas' => Petugas::count(),
                    'total_kpm' => KelompokPenerimaManfaat::count(),
                    'total_work_orders' => WorkOrder::count(),
                    'storage_human' => TenantFile::formatBytes((int) TenantFile::sum('size_bytes')),
                    'pending_users' => $pendingUsers,
                    'recent_units' => $recentUnits,
                    'map_units' => $mapUnits,
                    'online_users' => $presenceSnapshot['online_users'],
                    'recent_online_users' => $presenceSnapshot['recent_online_users'],
                ];
            };
        }

        $totalPenyaluranMbg = 0;
        if (!$user->isSuperAdmin() && $unitSppg) {
            $todayStr = now()->toDateString();
            $unitPeriodes = Periode::where('unit_sppg_id', $unitSppg->id)
                ->orderBy('nomor_periode')
                ->get(['id', 'nomor_periode', 'is_penyesuaian', 'mulai_hari_ke', 'penyaluran_sebelumnya']);
            $periodeAwal = $unitPeriodes->first();
            $penyesuaianAwal = $unitPeriodes->firstWhere('is_penyesuaian', true) ?? $periodeAwal;
            $penyaluranSebelumnya = $penyesuaianAwal
                ? ((int) ($penyesuaianAwal->penyaluran_sebelumnya ?? 0) > 0
                    ? (int) $penyesuaianAwal->penyaluran_sebelumnya
                    : max(0, ((int) ($penyesuaianAwal->mulai_hari_ke ?? 1)) - 1))
                : 0;
            $penyaluranDiAplikasi = (int) WorkOrder::where('unit_sppg_id', $unitSppg->id)
                ->whereDate('tanggal_distribusi', '<=', $todayStr)
                ->where(function ($q) {
                    $q->whereRaw('(COALESCE(total_pm, 0) > 0 OR (COALESCE(total_pk, 0) + COALESCE(total_pb, 0)) > 0)')
                        ->orWhereHas('kelompoks', fn ($kq) => $kq->where('is_menerima', true));
                })
                ->where(function ($q) {
                    $q->whereNull('status')->orWhereNotIn('status', ['Dibatalkan', 'Ditolak']);
                })
                ->distinct('tanggal_distribusi')
                ->count('tanggal_distribusi');
            $totalPenyaluranMbg = $penyaluranSebelumnya + $penyaluranDiAplikasi;
        }

        return Inertia::render('Dashboard/Index', [
            'user' => $user,
            'unitSppg' => $unitSppg,
            'totalPenyaluranMbg' => $totalPenyaluranMbg,
            'kelompokList' => Inertia::defer(fn () => $resolveDashboardPayload()['kelompokList']),
            'workOrders' => Inertia::defer(fn () => $resolveDashboardPayload()['workOrders']),
            'pengawasGizi' => Inertia::defer(fn () => $resolveDashboardPayload()['pengawasGizi']),
            'pengawasKeuangan' => Inertia::defer(fn () => $resolveDashboardPayload()['pengawasKeuangan']),
            'keuanganSummary' => Inertia::defer(fn () => $resolveDashboardPayload()['keuanganSummary']),
            'platformStats' => $platformStats,
            'systemMaintenance' => $user->isSuperAdmin() ? \App\Support\SystemMaintenance::getManualStatus() : null,
            'needs_onboarding' => !$user->isProfileCompleted(),
        ]);
    }

    /**
     * Hitung payload ringkasan Dashboard unit (KPM, Work Order, Pengawas, Keuangan Harian).
     *
     * @return array<string, mixed>
     */
    private function computeUnitDashboardPayload(?UnitSppg $unitSppg, string $todayStr): array
    {

            $kelompokList = [];
            $workOrders = [];
            if ($unitSppg) {
                $kelompokList = \App\Models\KelompokPenerimaManfaat::getCachedListForUnit($unitSppg->id);

                $totalUnitPk = $kelompokList->sum('total_porsi_kecil');
                $totalUnitPb = $kelompokList->sum('total_porsi_besar');

                $workOrders = \App\Models\WorkOrder::where('unit_sppg_id', $unitSppg->id)
                    ->with(['purchaseOrder'])
                    ->withCount('items')
                    ->orderBy('tanggal_distribusi', 'desc')
                    ->take(15)
                    ->get()
                    ->map(function ($wo) use ($totalUnitPk, $totalUnitPb) {
                        $pk = $wo->total_pk ?: $totalUnitPk;
                        $pb = $wo->total_pb ?: $totalUnitPb;
                        $tot = (int)$pk + (int)$pb;

                        $hasAkg = false;
                        if (!empty($wo->akg_pk) && is_array($wo->akg_pk)) {
                            $numericValues = array_filter($wo->akg_pk, fn($v) => is_numeric($v) && (float)$v > 0);
                            $hasAkg = count($numericValues) > 0;
                        }

                        $subMenus = $wo->sub_menus ?: array_values(array_filter([
                            $wo->sub_menu_1,
                            $wo->sub_menu_2,
                            $wo->sub_menu_3,
                            $wo->sub_menu_4,
                            $wo->sub_menu_5,
                        ]));

                        return [
                            'id' => $wo->nomor_wo,
                            'db_id' => $wo->id,
                            'uuid' => $wo->uuid,
                            'nama' => $wo->nama_menu,
                            'metode_wo' => $wo->metode_wo ?: 'sistem',
                            'has_akg' => $hasAkg,
                            'sub_menus' => $subMenus,
                            'tanggal' => $wo->tanggal_distribusi ? (is_string($wo->tanggal_distribusi) ? substr($wo->tanggal_distribusi, 0, 10) : $wo->tanggal_distribusi->format('Y-m-d')) : null,
                            'status' => $wo->status,
                            'current_step' => (int)($wo->current_step ?: 1),
                            'total_porsi' => $tot,
                            'porsi_pk' => (int)$pk,
                            'porsi_pb' => (int)$pb,
                            'items_count' => (int)($wo->items_count ?? 0),
                            'created_at' => $wo->created_at ? $wo->created_at->format('Y-m-d H:i:s') : null,
                            'diajukan_pada' => $wo->diajukan_pada ? (is_string($wo->diajukan_pada) ? $wo->diajukan_pada : $wo->diajukan_pada->format('Y-m-d H:i:s')) : null,
                            'disetujui_pada' => $wo->disetujui_pada ? (is_string($wo->disetujui_pada) ? $wo->disetujui_pada : $wo->disetujui_pada->format('Y-m-d H:i:s')) : null,
                            'ditolak_pada' => $wo->ditolak_pada ? (is_string($wo->ditolak_pada) ? $wo->ditolak_pada : $wo->ditolak_pada->format('Y-m-d H:i:s')) : null,
                            'catatan_keuangan' => $wo->catatan_keuangan,
                            'po' => $wo->purchaseOrder ? [
                                'id' => $wo->purchaseOrder->nomor_po,
                                'status_po' => $wo->purchaseOrder->status_po,
                                'total_nominal' => $wo->purchaseOrder->total_nominal_aktual ?: $wo->purchaseOrder->total_nominal_master,
                            ] : null,
                        ];
                    });
            }

            $pengawasGizi = null;
            $pengawasKeuangan = null;
            if ($unitSppg) {
                $pengawasRows = \App\Models\Petugas::where('unit_sppg_id', $unitSppg->id)
                    ->where(function ($q) {
                        $q->where('jabatan', 'like', '%Pengawas Gizi%')
                          ->orWhere('jabatan', 'like', '%pengawas_gizi%')
                          ->orWhere('jabatan', 'like', '%PLOG%')
                          ->orWhere('jabatan', 'like', '%Pengawas Keuangan%')
                          ->orWhere('jabatan', 'like', '%pengawas_keuangan%')
                          ->orWhere('jabatan', 'like', '%PLOK%');
                    })
                    ->orderByRaw("CASE WHEN status = 'Aktif' THEN 0 ELSE 1 END")
                    ->get();

                $pengawasGizi = $pengawasRows->first(function ($p) {
                    $j = str_replace('_', ' ', strtolower((string) $p->jabatan));
                    return str_contains($j, 'pengawas gizi') || str_contains($j, 'plog');
                });
                $pengawasKeuangan = $pengawasRows->first(function ($p) {
                    $j = str_replace('_', ' ', strtolower((string) $p->jabatan));
                    return str_contains($j, 'pengawas keuangan') || str_contains($j, 'plok');
                });
            }

            // Ringkasan Keuangan: Saldo Akhir, Uang Masuk Hari Ini, Uang Keluar Hari Ini, dan Transaksi Tertunda
            $keuanganSummary = [
                'saldo_akhir' => 0,
                'saldo_awal' => 0,
                'has_saldo_awal' => false,
                'uang_masuk_hari_ini' => 0,
                'uang_keluar_hari_ini' => 0,
                'net_hari_ini' => 0,
                'tanggal_hari_ini' => $todayStr,
                'jumlah_tertunda' => 0,
                'nominal_tertunda' => 0,
            ];

            if ($unitSppg) {
                $saldoAwalRow = \App\Models\KeuanganSaldoAwal::where('unit_sppg_id', $unitSppg->id)->first();
                $saldoAwalNominal = $saldoAwalRow ? (float)$saldoAwalRow->nominal : 0;

                // 1. Agregasi Penyesuaian Keuangan dalam 1 query tunggal
                $penyesuaianAgg = \App\Models\KeuanganPenyesuaian::where('unit_sppg_id', $unitSppg->id)
                    ->selectRaw("
                        COALESCE(SUM(CASE WHEN arah = 'masuk' AND NOT (jenis = 'Petty Cash' AND COALESCE(metode_bayar, '') != '' AND LOWER(COALESCE(metode_bayar, '')) NOT LIKE '%kecil%' AND LOWER(COALESCE(metode_bayar, '')) NOT LIKE '%petty%') THEN jumlah ELSE 0 END), 0) as total_masuk,
                        COALESCE(SUM(CASE WHEN arah = 'keluar' AND NOT (jenis = 'Petty Cash' AND COALESCE(metode_bayar, '') != '' AND LOWER(COALESCE(metode_bayar, '')) NOT LIKE '%kecil%' AND LOWER(COALESCE(metode_bayar, '')) NOT LIKE '%petty%') THEN jumlah ELSE 0 END), 0) as total_keluar,
                        COALESCE(SUM(CASE
                            WHEN (jenis = 'Petty Cash' AND COALESCE(metode_bayar, '') != '' AND LOWER(COALESCE(metode_bayar, '')) NOT LIKE '%kecil%' AND LOWER(COALESCE(metode_bayar, '')) NOT LIKE '%petty%' AND arah = 'keluar') THEN jumlah
                            WHEN NOT (jenis = 'Petty Cash' AND COALESCE(metode_bayar, '') != '' AND LOWER(COALESCE(metode_bayar, '')) NOT LIKE '%kecil%' AND LOWER(COALESCE(metode_bayar, '')) NOT LIKE '%petty%') AND arah = 'masuk' AND (jenis = 'Petty Cash' OR LOWER(COALESCE(metode_bayar, '')) LIKE '%kecil%' OR LOWER(COALESCE(metode_bayar, '')) LIKE '%petty%') THEN jumlah
                            ELSE 0 END), 0) as petty_cash_masuk,
                        COALESCE(SUM(CASE
                            WHEN (jenis = 'Petty Cash' AND COALESCE(metode_bayar, '') != '' AND LOWER(COALESCE(metode_bayar, '')) NOT LIKE '%kecil%' AND LOWER(COALESCE(metode_bayar, '')) NOT LIKE '%petty%' AND arah = 'masuk') THEN jumlah
                            WHEN NOT (jenis = 'Petty Cash' AND COALESCE(metode_bayar, '') != '' AND LOWER(COALESCE(metode_bayar, '')) NOT LIKE '%kecil%' AND LOWER(COALESCE(metode_bayar, '')) NOT LIKE '%petty%') AND arah = 'keluar' AND (jenis = 'Petty Cash' OR LOWER(COALESCE(metode_bayar, '')) LIKE '%kecil%' OR LOWER(COALESCE(metode_bayar, '')) LIKE '%petty%') THEN jumlah
                            ELSE 0 END), 0) as petty_cash_keluar,
                        COALESCE(SUM(CASE WHEN arah = 'masuk' AND tanggal::date = ? AND NOT (jenis = 'Petty Cash' AND COALESCE(metode_bayar, '') != '' AND LOWER(COALESCE(metode_bayar, '')) NOT LIKE '%kecil%' AND LOWER(COALESCE(metode_bayar, '')) NOT LIKE '%petty%') THEN jumlah ELSE 0 END), 0) as masuk_hari_ini,
                        COALESCE(SUM(CASE WHEN arah = 'keluar' AND tanggal::date = ? AND NOT (jenis = 'Petty Cash' AND COALESCE(metode_bayar, '') != '' AND LOWER(COALESCE(metode_bayar, '')) NOT LIKE '%kecil%' AND LOWER(COALESCE(metode_bayar, '')) NOT LIKE '%petty%') THEN jumlah ELSE 0 END), 0) as keluar_hari_ini
                    ", [$todayStr, $todayStr])
                    ->first();

                // 2. Agregasi Transaksi Keuangan (Berhasil/Disetujui + Tertunda/Ditunda) dalam 1 query tunggal
                $trxAgg = \App\Models\TransaksiKeuangan::where('unit_sppg_id', $unitSppg->id)
                    ->whereIn('status', ['Disetujui', 'Berhasil', 'Ditunda', 'Tertunda'])
                    ->selectRaw("
                        COALESCE(SUM(CASE WHEN status IN ('Disetujui', 'Berhasil') AND (arus = 'Masuk' OR (arus IS NULL AND kategori = 'Dana Bantuan Pemerintah')) THEN nominal ELSE 0 END), 0) as total_masuk,
                        COALESCE(SUM(CASE WHEN status IN ('Disetujui', 'Berhasil') AND (arus = 'Keluar' OR (arus IS NULL AND kategori != 'Dana Bantuan Pemerintah')) THEN nominal ELSE 0 END), 0) as total_keluar,
                        COALESCE(SUM(CASE WHEN status IN ('Disetujui', 'Berhasil') AND (LOWER(COALESCE(metode_bayar, '')) LIKE '%kecil%' OR LOWER(COALESCE(metode_bayar, '')) LIKE '%petty%') AND (arus = 'Masuk' OR (arus IS NULL AND kategori = 'Dana Bantuan Pemerintah')) THEN nominal ELSE 0 END), 0) as petty_cash_masuk,
                        COALESCE(SUM(CASE WHEN status IN ('Disetujui', 'Berhasil') AND (LOWER(COALESCE(metode_bayar, '')) LIKE '%kecil%' OR LOWER(COALESCE(metode_bayar, '')) LIKE '%petty%') AND (arus = 'Keluar' OR (arus IS NULL AND kategori != 'Dana Bantuan Pemerintah')) THEN nominal ELSE 0 END), 0) as petty_cash_keluar,
                        COALESCE(SUM(CASE WHEN status IN ('Disetujui', 'Berhasil') AND tanggal::date = ? AND (arus = 'Masuk' OR (arus IS NULL AND kategori = 'Dana Bantuan Pemerintah')) THEN nominal ELSE 0 END), 0) as masuk_hari_ini,
                        COALESCE(SUM(CASE WHEN status IN ('Disetujui', 'Berhasil') AND tanggal::date = ? AND (arus = 'Keluar' OR (arus IS NULL AND kategori != 'Dana Bantuan Pemerintah')) THEN nominal ELSE 0 END), 0) as keluar_hari_ini,
                        COALESCE(SUM(CASE WHEN status IN ('Ditunda', 'Tertunda') THEN 1 ELSE 0 END), 0) as jumlah_tertunda,
                        COALESCE(SUM(CASE WHEN status IN ('Ditunda', 'Tertunda') THEN nominal ELSE 0 END), 0) as nominal_tertunda
                    ", [$todayStr, $todayStr])
                    ->first();

                $masukHariIni = (float) ($penyesuaianAgg->masuk_hari_ini ?? 0) + (float) ($trxAgg->masuk_hari_ini ?? 0);
                $keluarHariIni = (float) ($penyesuaianAgg->keluar_hari_ini ?? 0) + (float) ($trxAgg->keluar_hari_ini ?? 0);
                $totalMasuk = (float) ($penyesuaianAgg->total_masuk ?? 0) + (float) ($trxAgg->total_masuk ?? 0);
                $totalKeluar = (float) ($penyesuaianAgg->total_keluar ?? 0) + (float) ($trxAgg->total_keluar ?? 0);

                $saldoAkhir = $saldoAwalNominal + $totalMasuk - $totalKeluar;
                $pettyCashSaldo = ((float) ($penyesuaianAgg->petty_cash_masuk ?? 0) - (float) ($penyesuaianAgg->petty_cash_keluar ?? 0))
                    + ((float) ($trxAgg->petty_cash_masuk ?? 0) - (float) ($trxAgg->petty_cash_keluar ?? 0));
                $kasBankSaldo = $saldoAkhir - $pettyCashSaldo;
                $pendingBase = \App\Models\TransaksiKeuangan::where('unit_sppg_id', $unitSppg->id)
                    ->whereIn('status', ['Ditunda', 'Tertunda']);
                $jumlahTertunda = \App\Support\SchemaCache::hasColumn('transaksi_keuangans', 'batch_uuid')
                    ? (int) ((clone $pendingBase)->where(function ($q) {
                            $q->whereNull('batch_uuid')->orWhere('batch_uuid', '');
                        })->count()
                        + (clone $pendingBase)->whereNotNull('batch_uuid')->where('batch_uuid', '!=', '')->distinct()->count('batch_uuid'))
                    : (int) ($trxAgg->jumlah_tertunda ?? 0);
                $nominalTertunda = (float) ($trxAgg->nominal_tertunda ?? 0);

                $keuanganSummary = [
                    'saldo_akhir' => (float)$saldoAkhir,
                    'saldo_awal' => (float)$saldoAwalNominal,
                    'kas_bank_saldo' => (float)$kasBankSaldo,
                    'petty_cash_saldo' => (float)$pettyCashSaldo,
                    'has_saldo_awal' => (bool)$saldoAwalRow,
                    'uang_masuk_hari_ini' => (float)$masukHariIni,
                    'uang_keluar_hari_ini' => (float)$keluarHariIni,
                    'net_hari_ini' => (float)($masukHariIni - $keluarHariIni),
                    'tanggal_hari_ini' => $todayStr,
                    'jumlah_tertunda' => $jumlahTertunda,
                    'nominal_tertunda' => $nominalTertunda,
                ];
            }

            return [
                'kelompokList' => is_object($kelompokList) && method_exists($kelompokList, 'toArray')
                    ? $kelompokList->toArray()
                    : (array) $kelompokList,
                'workOrders' => is_object($workOrders) && method_exists($workOrders, 'toArray')
                    ? $workOrders->toArray()
                    : (array) $workOrders,
                'pengawasGizi' => $pengawasGizi?->toArray(),
                'pengawasKeuangan' => $pengawasKeuangan?->toArray(),
                'keuanganSummary' => $keuanganSummary,
            ];
    }

    /**
     * Update user profile information (Kepala SPPG).
     * Note: Email cannot be modified by user.
     */
    public function updateUserProfile(Request $request): RedirectResponse
    {
        $user = $request->user();
        $oldEmail = $user->email;
        $oldNik = $user->nik;

        $validated = ProfileController::validateProfilePayload($request, $user);

        // Exclude email from mass assignment to ensure it cannot be modified
        unset($validated['email']);
        foreach ($validated as $key => $val) {
            if ($val === '') {
                $validated[$key] = null;
            }
        }

        $user->fill($validated);
        $user->save();

        \App\Services\PetugasSyncService::syncExistingPetugasFromUser($user->fresh(), $oldEmail, $oldNik, $user->id);
        Cache::forget("unit_sppg_user_{$user->id}");
        \App\Http\Middleware\HandleInertiaRequests::forgetUserJabatanCache((int) $user->id);

        return redirect()->route('dashboard', ['tab' => 'profile'])->with('success', 'Data Profil Pengguna berhasil diperbarui.');
    }

    /**
     * Update unit SPPG information.
     */
    public function updateUnitSppg(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_if($user?->isSuperAdmin(), 403, 'Akun Superadmin Platform tidak memiliki Unit SPPG pribadi. Gunakan menu Kelola Unit SPPG.');
        $unitSppg = $user?->getCachedUnitSppg();

        if (!$unitSppg) {
            return redirect()->route('dashboard')->with('error', 'Data Unit SPPG tidak ditemukan.');
        }

        if (!\App\Services\HakAksesService::can($user, 'dashboard', 'update_unit') && (int) $unitSppg->user_id !== (int) $user?->id) {
            abort(403, 'Hanya Kepala SPPG, Admin unit, atau pengelola berizin yang berwenang mengubah profil Unit SPPG.');
        }

        $validated = $request->validate([
            'id_sppg' => ['required', 'string', 'size:8', 'alpha_num', Rule::unique('unit_sppg', 'id_sppg')->ignore($unitSppg->id)],
            'kode_sppg' => ['required', 'string', 'max:100'],
            'nama' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'jenis_legalitas' => ['required', 'in:Yayasan,Perseorangan'],
            'status' => ['required', 'in:Belum Operasional,Operasional,Suspend Ringan,Suspend Sedang,Suspend Berat,Suspend Permanen'],
            'tanggal_operasional' => ['nullable', 'date'],
            'provinsi' => ['required', 'string', 'max:100'],
            'kabupaten' => ['required', 'string', 'max:100'],
            'kecamatan' => ['required', 'string', 'max:100'],
            'desa_kelurahan' => ['required', 'string', 'max:100'],
            'latitude' => ['required', 'numeric'],
            'longitude' => ['required', 'numeric'],
            'kode_pos' => ['required', 'numeric', 'digits:5'],
            'alamat_lengkap' => ['required', 'string'],
        ], [
            'id_sppg.required' => 'ID SPPG wajib diisi.',
            'id_sppg.size' => 'ID SPPG harus tepat 8 digit karakter alfanumerik.',
            'id_sppg.unique' => 'ID SPPG ini sudah digunakan oleh unit lain.',
            'kode_sppg.required' => 'Kode unit SPPG wajib diisi.',
            'nama.required' => 'Nama unit SPPG wajib diisi.',
            'email.email' => 'Format email SPPG tidak valid.',
            'status.required' => 'Status operasional wajib dipilih.',
            'kode_pos.digits' => 'Kode pos Unit SPPG harus berupa 5 digit angka.',
            'latitude.required' => 'Titik koordinat unit SPPG wajib ditentukan.',
            'longitude.required' => 'Titik koordinat unit SPPG wajib ditentukan.',
            'alamat_lengkap.required' => 'Alamat lengkap unit SPPG wajib diisi.',
        ]);

        // Ensure id_sppg is stored in uppercase
        $validated['id_sppg'] = strtoupper($validated['id_sppg']);
        $validated['email'] = !empty($validated['email']) ? trim((string) $validated['email']) : null;

        $unitSppg->fill($validated);
        $unitSppg->save();

        \App\Models\SettingKopDokumen::syncFromUnit($unitSppg);

        \Illuminate\Support\Facades\Cache::forget("unit_sppg_user_{$user->id}");
        foreach ($unitSppg->users()->pluck('id') as $uid) {
            \Illuminate\Support\Facades\Cache::forget("unit_sppg_user_{$uid}");
        }
        \App\Http\Middleware\HandleInertiaRequests::forgetUnitCache((int) $unitSppg->id);

        return redirect()->route('dashboard')->with('success', 'Data Unit SPPG berhasil diperbarui.');
    }

    /**
     * Unggah dan perbarui Foto Unit SPPG (hasil crop 4:3) ke penyimpanan aktif (Cloudflare R2 / Lokal).
     */
    public function uploadUnitPhoto(Request $request, TenantFileService $fileService): JsonResponse
    {
        $user = $request->user();
        abort_if($user?->isSuperAdmin(), 403, 'Akun Superadmin Platform tidak memiliki Unit SPPG pribadi.');
        $unitSppg = $user?->getCachedUnitSppg();

        if (!$unitSppg) {
            return response()->json([
                'success' => false,
                'message' => 'Data Unit SPPG tidak ditemukan.',
            ], 404);
        }

        if (!\App\Services\HakAksesService::can($user, 'dashboard', 'update_unit') && (int) $unitSppg->user_id !== (int) $user?->id) {
            abort(403, 'Hanya pengelola atau Administrator SPPG yang berwenang mengubah foto Unit SPPG.');
        }

        $request->validate([
            'photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ], [
            'photo.required' => 'Berkas foto Unit SPPG wajib dipilih.',
            'photo.image' => 'Berkas harus berupa gambar yang valid.',
            'photo.mimes' => 'Format foto harus JPG, JPEG, PNG, atau WebP.',
            'photo.max' => 'Ukuran foto hasil crop maksimal 2 MB.',
        ]);

        try {
            $oldPhotos = $unitSppg->filesByCategory('unit_sppg_photo')->get();
            foreach ($oldPhotos as $old) {
                $fileService->deleteFile($old);
            }

            $uploaded = $request->file('photo');
            $ext = strtolower($uploaded->getClientOriginalExtension() ?: 'jpg');
            $slugUnit = $unitSppg->id_sppg ?: ('unit_' . $unitSppg->id);
            $customFilename = "foto_unit_sppg_{$slugUnit}_" . time() . ".{$ext}";

            $record = $fileService->storeUploadedFile(
                $uploaded,
                'unit_sppg_photo',
                [
                    'unit_sppg_id' => $unitSppg->id,
                    'uploaded_by' => $user->id,
                    'visibility' => 'private',
                    'fileable' => $unitSppg,
                    'optimize_image' => false,
                    'date_partition' => false,
                    'custom_filename' => $customFilename,
                ]
            );

            $unitSppg->update([
                'photo' => $record->stream_url,
            ]);

            $this->clearUnitSppgCaches($unitSppg, $user->id);

            return response()->json([
                'success' => true,
                'photo_url' => $record->stream_url,
                'message' => 'Foto Unit SPPG (rasio 4:3) berhasil diperbarui.',
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Hapus Foto Unit SPPG dari penyimpanan.
     */
    public function deleteUnitPhoto(Request $request, TenantFileService $fileService): JsonResponse
    {
        $user = $request->user();
        abort_if($user?->isSuperAdmin(), 403, 'Akun Superadmin Platform tidak memiliki Unit SPPG pribadi.');
        $unitSppg = $user?->getCachedUnitSppg();

        if (!$unitSppg) {
            return response()->json([
                'success' => false,
                'message' => 'Data Unit SPPG tidak ditemukan.',
            ], 404);
        }

        if (!\App\Services\HakAksesService::can($user, 'dashboard', 'update_unit') && (int) $unitSppg->user_id !== (int) $user?->id) {
            abort(403, 'Hanya pengelola atau Administrator SPPG yang berwenang menghapus foto Unit SPPG.');
        }

        $oldPhotos = $unitSppg->filesByCategory('unit_sppg_photo')->get();
        foreach ($oldPhotos as $old) {
            $fileService->deleteFile($old);
        }

        $unitSppg->update(['photo' => null]);
        $this->clearUnitSppgCaches($unitSppg, $user->id);

        return response()->json([
            'success' => true,
            'message' => 'Foto Unit SPPG berhasil dihapus.',
        ]);
    }

    private function clearUnitSppgCaches(UnitSppg $unitSppg, int $currentUserId): void
    {
        Cache::forget("unit_sppg_user_{$currentUserId}");
        foreach ($unitSppg->users()->pluck('id') as $uid) {
            Cache::forget("unit_sppg_user_{$uid}");
        }
        \App\Http\Middleware\HandleInertiaRequests::forgetUnitCache((int) $unitSppg->id);
    }

    private function normalizePhone62(?string $raw): string
    {
        $digits = preg_replace('/\D+/', '', (string) $raw);
        if ($digits === '') {
            return '';
        }
        if (str_starts_with($digits, '08')) {
            return '62' . substr($digits, 1);
        }
        if (str_starts_with($digits, '8')) {
            return '62' . $digits;
        }
        if (str_starts_with($digits, '0')) {
            return '62' . ltrim($digits, '0');
        }
        return $digits;
    }

    /**
     * Update Identitas Yayasan pada Unit SPPG.
     */
    public function updateYayasan(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_if($user?->isSuperAdmin(), 403, 'Akun Superadmin Platform tidak memiliki Unit SPPG pribadi.');
        $unitSppg = $user?->getCachedUnitSppg();

        if (!$unitSppg) {
            return redirect()->route('dashboard', ['tab' => 'yayasan'])->with('error', 'Data Unit SPPG tidak ditemukan.');
        }

        if (!\App\Services\HakAksesService::can($user, 'dashboard', 'update_unit') && (int) $unitSppg->user_id !== (int) $user?->id) {
            abort(403, 'Hanya Kepala SPPG, Admin unit, atau pengelola berizin yang berwenang mengubah Identitas Yayasan.');
        }

        $request->merge([
            'yayasan_no_telp' => $this->normalizePhone62($request->input('yayasan_no_telp')),
        ]);

        $validated = $request->validate([
            'yayasan_id' => ['required', 'string', 'max:50'],
            'yayasan_nama' => ['required', 'string', 'max:255'],
            'yayasan_nama_ketua' => ['required', 'string', 'max:255'],
            'yayasan_npwp' => ['required', 'string', 'max:50'],
            'yayasan_nib' => ['required', 'string', 'max:50'],
            'yayasan_provinsi' => ['required', 'string', 'max:100'],
            'yayasan_kabupaten' => ['required', 'string', 'max:100'],
            'yayasan_kecamatan' => ['required', 'string', 'max:100'],
            'yayasan_desa_kelurahan' => ['required', 'string', 'max:100'],
            'yayasan_alamat_lengkap' => ['required', 'string'],
            'yayasan_kode_pos' => ['required', 'numeric', 'digits:5'],
            'yayasan_no_telp' => ['required', 'regex:/^628[0-9]{7,13}$/'],
            'yayasan_email' => ['required', 'email', 'max:255'],
        ], [
            'yayasan_id.required' => 'ID Yayasan wajib diisi.',
            'yayasan_nama.required' => 'Nama Mitra/Yayasan wajib diisi.',
            'yayasan_nama_ketua.required' => 'Nama Ketua Yayasan wajib diisi.',
            'yayasan_npwp.required' => 'NPWP Yayasan wajib diisi.',
            'yayasan_nib.required' => 'NIB Yayasan wajib diisi.',
            'yayasan_provinsi.required' => 'Provinsi Yayasan wajib dipilih.',
            'yayasan_kabupaten.required' => 'Kabupaten Yayasan wajib dipilih.',
            'yayasan_kecamatan.required' => 'Kecamatan Yayasan wajib dipilih.',
            'yayasan_desa_kelurahan.required' => 'Kelurahan/Desa Yayasan wajib dipilih.',
            'yayasan_alamat_lengkap.required' => 'Alamat lengkap Yayasan wajib diisi.',
            'yayasan_kode_pos.required' => 'Kode pos Yayasan wajib diisi.',
            'yayasan_kode_pos.digits' => 'Kode pos Yayasan harus berupa 5 digit angka.',
            'yayasan_no_telp.required' => 'No. HP/Telepon Yayasan wajib diisi.',
            'yayasan_no_telp.regex' => 'No. HP/Telepon Yayasan harus diawali +628 / 628 (contoh: +6281234567890).',
            'yayasan_email.required' => 'Email Yayasan wajib diisi.',
            'yayasan_email.email' => 'Format email Yayasan tidak valid.',
        ]);

        foreach ($validated as $k => $v) {
            $validated[$k] = trim((string) $v);
        }

        $unitSppg->fill($validated);
        if (empty($unitSppg->nama_yayasan)) {
            $unitSppg->nama_yayasan = $validated['yayasan_nama'];
        }
        $unitSppg->save();

        \App\Models\SettingKopDokumen::syncFromUnit($unitSppg);
        $this->clearUnitSppgCaches($unitSppg, (int) $user->id);

        return redirect()->route('dashboard', ['tab' => 'yayasan'])->with('success', 'Identitas Yayasan berhasil diperbarui.');
    }

    /**
     * Update Identitas Mitra SPPG pada Unit SPPG.
     */
    public function updateMitra(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_if($user?->isSuperAdmin(), 403, 'Akun Superadmin Platform tidak memiliki Unit SPPG pribadi.');
        $unitSppg = $user?->getCachedUnitSppg();

        if (!$unitSppg) {
            return redirect()->route('dashboard', ['tab' => 'mitra'])->with('error', 'Data Unit SPPG tidak ditemukan.');
        }

        if (!\App\Services\HakAksesService::can($user, 'dashboard', 'update_unit') && (int) $unitSppg->user_id !== (int) $user?->id) {
            abort(403, 'Hanya Kepala SPPG, Admin unit, atau pengelola berizin yang berwenang mengubah Identitas Mitra.');
        }

        if (!$unitSppg->isPerseorangan() && count($unitSppg->missingYayasanFields()) > 0) {
            return redirect()
                ->route('dashboard', ['tab' => 'yayasan'])
                ->with('error', 'Silakan lengkapi Identitas Yayasan terlebih dahulu sebelum mengisi Identitas Mitra.');
        }

        $request->merge([
            'mitra_no_telp' => $this->normalizePhone62($request->input('mitra_no_telp')),
        ]);

        $validated = $request->validate([
            'mitra_jenis_instansi' => ['required', 'in:Yayasan,Perseorangan'],
            'mitra_nama_instansi' => ['required', 'string', 'max:255'],
            'mitra_nama_pimpinan' => ['required', 'string', 'max:255'],
            'mitra_nik' => ['required', 'digits:16'],
            'mitra_no_telp' => ['required', 'regex:/^628[0-9]{7,13}$/'],
            'mitra_email' => ['required', 'email', 'max:255'],
        ], [
            'mitra_jenis_instansi.required' => 'Jenis Mitra/Instansi wajib dipilih.',
            'mitra_jenis_instansi.in' => 'Jenis Mitra/Instansi harus Yayasan atau Perseorangan.',
            'mitra_nama_instansi.required' => 'Nama Mitra/Instansi wajib diisi.',
            'mitra_nama_pimpinan.required' => 'Nama Pimpinan Mitra wajib diisi.',
            'mitra_nik.required' => 'NIK Pimpinan Mitra wajib diisi.',
            'mitra_nik.digits' => 'NIK Pimpinan Mitra harus tepat 16 digit angka.',
            'mitra_no_telp.required' => 'No. HP/Telepon Mitra wajib diisi.',
            'mitra_no_telp.regex' => 'No. HP/Telepon Mitra harus diawali +628 / 628 (contoh: +6281234567890).',
            'mitra_email.required' => 'Email Mitra wajib diisi.',
            'mitra_email.email' => 'Format email Mitra tidak valid.',
        ]);

        if ($validated['mitra_jenis_instansi'] === 'Yayasan') {
            if (empty(trim((string) $unitSppg->yayasan_nama))) {
                return back()->withErrors([
                    'mitra_nama_instansi' => 'Nama Yayasan pada tab Identitas Yayasan belum diisi.',
                ]);
            }
            $validated['mitra_nama_instansi'] = trim((string) $unitSppg->yayasan_nama);
        }

        foreach ($validated as $k => $v) {
            $validated[$k] = trim((string) $v);
        }

        $unitSppg->fill($validated);
        $unitSppg->save();

        $this->clearUnitSppgCaches($unitSppg, (int) $user->id);

        return redirect()->route('dashboard', ['tab' => 'mitra'])->with('success', 'Identitas Mitra SPPG berhasil diperbarui.');
    }

    /**
     * Atur status operasional SIPEGE (Aktif / Perbaikan) oleh Superadmin.
     */
    public function updateSystemStatus(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user?->isSuperAdmin(), 403);

        $validated = $request->validate([
            'mode' => ['required', Rule::in(['active', 'maintenance'])],
            'message' => ['nullable', 'string', 'max:500'],
        ]);

        if ($validated['mode'] === 'maintenance') {
            $msg = trim((string) ($validated['message'] ?? ''));
            \App\Support\SystemMaintenance::enable($msg, $user->nama);
            return back()->with('success', 'SIPEGE dialihkan ke mode Perbaikan. Pengguna selain Superadmin akan diarahkan ke halaman pemeliharaan.');
        }

        \App\Support\SystemMaintenance::disable();
        return back()->with('success', 'SIPEGE kembali Aktif untuk seluruh pengguna.');
    }

    /**
     * Bangun daftar pengguna yang sedang online (5 menit terakhir) dan terakhir online.
     *
     * @return array{online_users: array<int, array<string, mixed>>, recent_online_users: array<int, array<string, mixed>>}
     */
    private function buildUserPresenceSnapshot(): array
    {
        $hasLastSeenCol = \App\Support\SchemaCache::hasColumn('users', 'last_seen_at');
        $userCols = ['id', 'nama', 'email', 'role', 'unit_sppg_id', 'is_active'];
        if ($hasLastSeenCol) {
            $userCols[] = 'last_seen_at';
        }

        $onlineThreshold = now()->subMinutes(5);
        $allPresenceUsers = User::with('unitSppg:id,nama,id_sppg')
            ->get($userCols)
            ->map(function (User $u) use ($hasLastSeenCol, $onlineThreshold) {
                $dbSeen = $hasLastSeenCol && $u->last_seen_at ? \Illuminate\Support\Carbon::parse($u->last_seen_at) : null;
                $cacheTs = Cache::get("user_last_seen_at_{$u->id}");
                $cacheSeen = is_numeric($cacheTs) ? \Illuminate\Support\Carbon::createFromTimestamp((int) $cacheTs) : null;

                $effectiveSeen = $dbSeen && $cacheSeen
                    ? ($cacheSeen->greaterThan($dbSeen) ? $cacheSeen : $dbSeen)
                    : ($cacheSeen ?? $dbSeen);

                $isOnline = $effectiveSeen !== null && $effectiveSeen->greaterThanOrEqualTo($onlineThreshold);

                return [
                    'id' => $u->id,
                    'nama' => $u->nama,
                    'email' => $u->email,
                    'role' => $u->role,
                    'unit_nama' => $u->unitSppg?->nama,
                    'is_online' => $isOnline,
                    'last_seen_ts' => $effectiveSeen?->timestamp ?? 0,
                    'last_seen_at' => $effectiveSeen ? WitaDateFormatter::dateTime($effectiveSeen) : null,
                    'last_seen_human' => $effectiveSeen ? $effectiveSeen->copy()->locale('id')->diffForHumans() : null,
                ];
            });

        $cutoff24hTs = now()->subHours(24)->timestamp;

        return [
            'online_users' => $allPresenceUsers
                ->filter(fn (array $item) => $item['is_online'])
                ->sortByDesc('last_seen_ts')
                ->values()
                ->all(),
            'recent_online_users' => $allPresenceUsers
                ->filter(fn (array $item) => !$item['is_online'] && $item['last_seen_ts'] >= $cutoff24hTs)
                ->sortByDesc('last_seen_ts')
                ->values()
                ->all(),
        ];
    }
}
