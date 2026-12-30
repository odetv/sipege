<?php

namespace App\Http\Controllers;

use App\Models\KelompokPenerimaManfaat;
use App\Models\Petugas;
use App\Models\Proposal;
use App\Models\RabAnggaran;
use App\Models\RekeningBank;
use App\Models\SettingKopDokumen;
use App\Services\MasterHistoryService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ProposalController extends Controller
{
    /**
     * Halaman utama Proposal Unit SPPG (Dokumen Proposal Dinamis A4 + RAB Bulanan & Tahunan).
     */
    public function index(Request $request): Response
    {
        $user = $request->user();
        $unitSppg = $user->getCachedUnitSppg();
        $selectedYear = (int) $request->input('tahun', now()->year);
        $activeTab = in_array($request->input('tab'), ['dokumen', 'rab'], true)
            ? (string) $request->input('tab')
            : 'dokumen';

        if (!$unitSppg) {
            return Inertia::render('DataMaster/Proposal/Index', [
                'selectedYear' => $selectedYear,
                'activeTab' => $activeTab,
                'proposal' => null,
                'unitSppg' => null,
                'isPerseorangan' => false,
                'kopDokumen' => null,
                'rekeningUtama' => null,
                'pejabatSppg' => ['kepala_sppg' => '', 'pengawas_keuangan' => '', 'pengawas_gizi' => ''],
                'strukturDefault' => [],
                'penerimaManfaatSummary' => [],
                'identitasProposal' => [],
                'rabList' => [],
                'autoOperasional' => [],
                'kelompokList' => [],
                'stats' => [
                    'total_penerima' => 0,
                    'total_porsi_kecil' => 0,
                    'total_porsi_besar' => 0,
                    'cost_pk' => 8000,
                    'cost_pb' => 10000,
                    'pagu_harian' => 0,
                    'pagu_bulanan' => 0,
                    'hari_efektif' => 22,
                ],
            ]);
        }

        $proposal = Proposal::where('unit_sppg_id', $unitSppg->id)
            ->where('tahun', $selectedYear)
            ->first();

        $kopDokumen = SettingKopDokumen::where('unit_sppg_id', $unitSppg->id)->first();
        $rekeningUtama = RekeningBank::where('unit_sppg_id', $unitSppg->id)
            ->orderByDesc('is_utama')
            ->first();

        // Target tanggal historis berdasarkan tahun yang dipilih
        $targetDate = $selectedYear < now()->year
            ? Carbon::create($selectedYear, 12, 31)->format('Y-m-d')
            : now()->format('Y-m-d');

        $kelompokList = KelompokPenerimaManfaat::getCachedListForUnit($unitSppg->id, false);
        $aktifKelompok = MasterHistoryService::kpmAsOf($unitSppg->id, $targetDate, true);
        if ($aktifKelompok->isEmpty()) {
            $aktifKelompok = $kelompokList->where('is_aktif', true);
        }

        $totalPenerima = (int) $aktifKelompok->sum('total_penerima');
        $totalPorsiKecil = (int) $aktifKelompok->sum('total_porsi_kecil');
        $totalPorsiBesar = (int) $aktifKelompok->sum('total_porsi_besar');

        $rabList = RabAnggaran::where('unit_sppg_id', $unitSppg->id)
            ->where('tahun', $selectedYear)
            ->orderBy('bulan', 'asc')
            ->get();

        $masterSnap = KeuanganController::buildMasterSnapshotForDate($unitSppg->id, $targetDate);

        $petugasAktif = MasterHistoryService::petugasAsOf($unitSppg->id, $targetDate, true);
        if ($petugasAktif->isEmpty()) {
            $petugasAktif = Petugas::where('unit_sppg_id', $unitSppg->id)
                ->where('status', 'Aktif')
                ->orderBy('urutan', 'asc')
                ->orderBy('id', 'asc')
                ->get();
        }

        $isPerseorangan = $unitSppg->isPerseorangan();
        $strukturDefault = $this->buildStrukturOrganisasiDefault($unitSppg, $petugasAktif);
        $penerimaManfaatSummary = $this->buildPenerimaManfaatBreakdown($aktifKelompok);
        $identitasProposal = $this->buildIdentitasProposal($unitSppg, $rekeningUtama, $kopDokumen, $masterSnap['pejabat'], $selectedYear);

        $paguHarian = ($totalPorsiKecil * 8000) + ($totalPorsiBesar * 10000);
        $hariEfektifBulan = 22;

        return Inertia::render('DataMaster/Proposal/Index', [
            'selectedYear' => $selectedYear,
            'activeTab' => $activeTab,
            'proposal' => $proposal,
            'unitSppg' => $unitSppg,
            'isPerseorangan' => $isPerseorangan,
            'kopDokumen' => $kopDokumen,
            'rekeningUtama' => $rekeningUtama,
            'pejabatSppg' => $masterSnap['pejabat'],
            'strukturDefault' => $strukturDefault,
            'penerimaManfaatSummary' => $penerimaManfaatSummary,
            'identitasProposal' => $identitasProposal,
            'rabList' => $rabList,
            'autoOperasional' => $masterSnap['auto_operasional'],
            'kelompokList' => $kelompokList,
            'stats' => [
                'total_penerima' => $totalPenerima,
                'total_porsi_kecil' => $totalPorsiKecil,
                'total_porsi_besar' => $totalPorsiBesar,
                'cost_pk' => 8000,
                'cost_pb' => 10000,
                'pagu_harian' => $paguHarian,
                'pagu_bulanan' => $paguHarian * $hariEfektifBulan,
                'hari_efektif' => $hariEfektifBulan,
            ],
        ]);
    }

    /**
     * Simpan / tetapkan dokumen Proposal SPPG untuk tahun terpilih dari data dinamis.
     */
    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $unitSppg = $user->getCachedUnitSppg();

        if (!$unitSppg) {
            return back()->withErrors(['message' => 'Unit SPPG tidak ditemukan.']);
        }

        $validated = $request->validate([
            'tahun' => ['required', 'integer', 'min:2024', 'max:2035'],
            'rab_tahunan_mode' => ['nullable', 'in:rata2,terakhir'],
        ]);

        $tahun = (int) $validated['tahun'];
        $mode = $validated['rab_tahunan_mode'] ?? 'rata2';
        $targetDate = $tahun < now()->year
            ? Carbon::create($tahun, 12, 31)->format('Y-m-d')
            : now()->format('Y-m-d');

        $kopDokumen = SettingKopDokumen::where('unit_sppg_id', $unitSppg->id)->first();
        $rekeningUtama = RekeningBank::where('unit_sppg_id', $unitSppg->id)
            ->orderByDesc('is_utama')
            ->first();
        $masterSnap = KeuanganController::buildMasterSnapshotForDate($unitSppg->id, $targetDate);
        $petugasAktif = MasterHistoryService::petugasAsOf($unitSppg->id, $targetDate, true);
        if ($petugasAktif->isEmpty()) {
            $petugasAktif = Petugas::where('unit_sppg_id', $unitSppg->id)
                ->where('status', 'Aktif')
                ->orderBy('urutan', 'asc')
                ->orderBy('id', 'asc')
                ->get();
        }

        $identitas = $this->buildIdentitasProposal($unitSppg, $rekeningUtama, $kopDokumen, $masterSnap['pejabat'], $tahun);
        $struktur = $this->buildStrukturOrganisasiDefault($unitSppg, $petugasAktif);

        Proposal::updateOrCreate(
            [
                'unit_sppg_id' => $unitSppg->id,
                'tahun' => $tahun,
            ],
            [
                'rab_tahunan_mode' => $mode,
                'pihak_penerima' => $identitas['pihak_penerima'],
                'struktur_organisasi' => $struktur,
                'nama_yayasan' => $identitas['nama_yayasan'],
                'nomor_rekening_yayasan' => $identitas['nomor_rekening_yayasan'],
                'npwp' => $identitas['npwp'],
                'contact_person' => $identitas['contact_person'],
                'perwakilan_yayasan' => $identitas['perwakilan_yayasan'],
                'kepala_sppg_nama' => $identitas['kepala_sppg_nama'],
                'ketua_yayasan' => $identitas['ketua_yayasan'],
                'tempat_ttd' => $identitas['tempat_ttd'],
                'tanggal_ttd' => $identitas['tanggal_ttd'],
                'is_completed' => true,
            ]
        );

        return back()->with('success', "Proposal Tahun {$tahun} berhasil disimpan.");
    }

    /**
     * Batalkan simpan dokumen Proposal SPPG untuk tahun terpilih.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $user = $request->user();
        $unitSppg = $user->getCachedUnitSppg();

        if (!$unitSppg) {
            return back()->withErrors(['message' => 'Unit SPPG tidak ditemukan.']);
        }

        $tahun = (int) $request->input('tahun', now()->year);

        Proposal::where('unit_sppg_id', $unitSppg->id)
            ->where('tahun', $tahun)
            ->delete();

        return back()->with('success', "Simpan Proposal Tahun {$tahun} berhasil dibatalkan.");
    }

    /**
     * Simpan opsi metode hitung RAB Tahunan (rata2 atau terakhir).
     */
    public function updateTahunanMode(Request $request): RedirectResponse
    {
        $user = $request->user();
        $unitSppg = $user->getCachedUnitSppg();

        if (!$unitSppg) {
            return back()->withErrors(['message' => 'Unit SPPG tidak ditemukan.']);
        }

        $validated = $request->validate([
            'tahun' => ['required', 'integer', 'min:2024', 'max:2035'],
            'rab_tahunan_mode' => ['required', 'in:rata2,terakhir'],
        ]);

        $tahun = (int) $validated['tahun'];
        $mode = $validated['rab_tahunan_mode'];

        $proposal = Proposal::where('unit_sppg_id', $unitSppg->id)
            ->where('tahun', $tahun)
            ->first();

        if ($proposal) {
            $proposal->update(['rab_tahunan_mode' => $mode]);
        } else {
            Proposal::create([
                'unit_sppg_id' => $unitSppg->id,
                'tahun' => $tahun,
                'rab_tahunan_mode' => $mode,
                'is_completed' => false,
            ]);
        }

        return back();
    }

    /**
     * Susun identitas dinamis Proposal berdasarkan legalitas (Yayasan vs Perseorangan).
     */
    private function buildIdentitasProposal($unitSppg, $rekeningUtama, $kopDokumen, array $pejabat, int $tahun): array
    {
        $isPerseorangan = $unitSppg->isPerseorangan();

        $mitraInstansi = trim((string) ($unitSppg->mitra_nama_instansi ?? ''));
        $mitraPimpinan = trim((string) ($unitSppg->mitra_nama_pimpinan ?? ''));
        $mitraTelp = trim((string) ($unitSppg->mitra_no_telp ?? ''));

        $yayasanNama = trim((string) ($unitSppg->yayasan_nama ?? ''));
        $yayasanKetua = trim((string) ($unitSppg->yayasan_nama_ketua ?? ''));
        $yayasanNpwp = trim((string) ($unitSppg->yayasan_npwp ?? ''));
        $yayasanTelp = trim((string) ($unitSppg->yayasan_no_telp ?? ''));

        $rekeningStr = '';
        if ($rekeningUtama && !empty($rekeningUtama->nomor_rekening)) {
            $bank = !empty($rekeningUtama->nama_bank) ? "{$rekeningUtama->nama_bank} - " : '';
            $rekeningStr = "{$bank}{$rekeningUtama->nomor_rekening}";
        }

        if ($isPerseorangan) {
            $pihakPenerima = $mitraInstansi ?: ($mitraPimpinan ?: (string) $unitSppg->nama);
            $namaPihak = $mitraInstansi ?: $mitraPimpinan;
            $perwakilan = $mitraPimpinan ?: $mitraInstansi;
            $ketua = $mitraPimpinan ?: $mitraInstansi;
            $contact = $mitraTelp ?: (string) ($kopDokumen?->whatsapp ?: ($kopDokumen?->telepon ?: ''));
        } else {
            $pihakPenerima = $yayasanNama ?: ($mitraInstansi ?: (string) $unitSppg->nama);
            $namaPihak = $yayasanNama ?: $mitraInstansi;
            // Untuk Yayasan: Perwakilan Yayasan adalah Mitra-nya
            $perwakilan = $mitraPimpinan ?: ($mitraInstansi ?: $yayasanKetua);
            $ketua = $yayasanKetua ?: $mitraPimpinan;
            $contact = $yayasanTelp ?: ($mitraTelp ?: (string) ($kopDokumen?->whatsapp ?: ($kopDokumen?->telepon ?: '')));
        }

        return [
            'is_perseorangan' => $isPerseorangan,
            'pihak_penerima' => $pihakPenerima,
            'nama_yayasan' => $namaPihak,
            'nomor_rekening_yayasan' => $rekeningStr,
            'npwp' => $yayasanNpwp,
            'contact_person' => $contact,
            'perwakilan_yayasan' => $perwakilan,
            'kepala_sppg_nama' => (string) ($pejabat['kepala_sppg'] ?? ''),
            'ketua_yayasan' => $ketua,
            'tempat_ttd' => (string) ($unitSppg->kabupaten ?? ''),
            'tanggal_ttd' => Carbon::create($tahun, now()->month, now()->day)->format('Y-m-d'),
        ];
    }

    /**
     * Petakan 13 peran Struktur Organisasi Lampiran II secara dinamis dari Petugas & Unit SPPG.
     *
     * @return array<int, array{key: string, label: string, nama: string}>
     */
    private function buildStrukturOrganisasiDefault($unitSppg, $petugasAktif): array
    {
        $findByJabatan = function (array $targets) use ($petugasAktif): string {
            foreach ($petugasAktif as $p) {
                $norm = Petugas::normalizeJabatan($p->jabatan);
                if (in_array($norm, $targets, true)) {
                    return (string) ($p->nama ?? $p->nama_lengkap ?? '');
                }
            }
            return '';
        };

        $jurutamaMasak = $findByJabatan([Petugas::JABATAN_CHEF]);

        $findByRawKeyword = function (array $keywords) use ($petugasAktif): string {
            foreach ($petugasAktif as $p) {
                $raw = strtolower(trim((string) ($p->jabatan ?? '')));
                foreach ($keywords as $kw) {
                    if ($raw !== '' && str_contains($raw, $kw)) {
                        return (string) ($p->nama ?? $p->nama_lengkap ?? '');
                    }
                }
            }
            return '';
        };

        $ketuaPenanggungJawab = $unitSppg->isPerseorangan()
            ? (trim((string) ($unitSppg->mitra_nama_pimpinan ?? '')) ?: trim((string) ($unitSppg->mitra_nama_instansi ?? '')))
            : (trim((string) ($unitSppg->yayasan_nama_ketua ?? '')) ?: trim((string) ($unitSppg->mitra_nama_pimpinan ?? '')));

        return [
            ['key' => 'penanggung_jawab', 'label' => 'Penanggung Jawab (Ketua pihak penerima Bantuan Pemerintah)', 'nama' => $ketuaPenanggungJawab],
            ['key' => 'kepala_sppg', 'label' => 'Kepala SPPG', 'nama' => $findByJabatan([Petugas::JABATAN_KEPALA_SPPG])],
            ['key' => 'pengawas_gizi', 'label' => 'Pengawas Gizi', 'nama' => $findByJabatan([Petugas::JABATAN_PENGAWAS_GIZI])],
            ['key' => 'pengawas_keuangan', 'label' => 'Pengawas Keuangan', 'nama' => $findByJabatan([Petugas::JABATAN_PENGAWAS_KEUANGAN])],
            ['key' => 'jurutama_masak', 'label' => $jurutamaMasak !== '' ? 'Jurutama Masak' : 'Jurutama Masak (bila ada)', 'nama' => $jurutamaMasak],
            ['key' => 'asisten_lapangan', 'label' => 'Asisten Lapangan', 'nama' => $findByJabatan([Petugas::JABATAN_KOORDINATOR_LAPANGAN, Petugas::JABATAN_KOORDINATOR])],
            ['key' => 'koordinator_persiapan', 'label' => 'Koordinator Tim Persiapan', 'nama' => $findByJabatan([Petugas::JABATAN_PERSIAPAN])],
            ['key' => 'koordinator_pengolahan', 'label' => 'Koordinator Tim Pengolahan', 'nama' => $findByJabatan([Petugas::JABATAN_PENGOLAHAN])],
            ['key' => 'koordinator_pemorsian', 'label' => 'Koordinator Tim Pemorsian', 'nama' => $findByJabatan([Petugas::JABATAN_PEMORSIAN])],
            ['key' => 'koordinator_pengemasan', 'label' => 'Koordinator Tim Pengemasan', 'nama' => $findByRawKeyword(['pengemasan', 'kemas', 'packing'])],
            ['key' => 'koordinator_penyaluran', 'label' => 'Koordinator Tim Penyaluran', 'nama' => $findByJabatan([Petugas::JABATAN_PENGEMUDI])],
            ['key' => 'koordinator_kebersihan', 'label' => 'Koordinator Tim Kebersihan', 'nama' => $findByJabatan([Petugas::JABATAN_KEBERSIHAN])],
            ['key' => 'koordinator_pencuci_alat', 'label' => 'Koordinator Tim Pencuci Alat Makan', 'nama' => $findByJabatan([Petugas::JABATAN_CUCI_OMPRENG])],
        ];
    }

    /**
     * Hitung breakdown 10 baris Penerima Manfaat sesuai Tabel 2.2.
     *
     * @return array<int, array{no: int, group: string, label: string, jumlah: int}>
     */
    private function buildPenerimaManfaatBreakdown($aktifKelompok): array
    {
        $counts = [
            'paud_tk' => 0,
            'sd_1_3' => 0,
            'sd_4_6' => 0,
            'smp' => 0,
            'sma' => 0,
            'pendidik' => 0,
            'tendik' => 0,
            'balita' => 0,
            'ibu_hamil' => 0,
            'ibu_menyusui' => 0,
        ];

        foreach ($aktifKelompok as $kpm) {
            $kat = strtoupper(trim((string) ($kpm->kategori ?? '')));
            $rincianList = $kpm->rincian ?? collect();

            if ($rincianList->isEmpty()) {
                $total = (int) ($kpm->total_penerima ?? 0);
                if (str_contains($kat, 'TK') || str_contains($kat, 'RA') || str_contains($kat, 'PAUD')) {
                    $counts['paud_tk'] += $total;
                } elseif (str_contains($kat, 'SD') || str_contains($kat, 'MI')) {
                    $counts['sd_1_3'] += (int) ($kpm->total_porsi_kecil ?? 0);
                    $counts['sd_4_6'] += (int) ($kpm->total_porsi_besar ?? 0);
                } elseif (str_contains($kat, 'SMP') || str_contains($kat, 'MTS')) {
                    $counts['smp'] += $total;
                } elseif (str_contains($kat, 'SMA') || str_contains($kat, 'SMK') || str_contains($kat, 'MA')) {
                    $counts['sma'] += $total;
                } elseif (str_contains($kat, 'POSYANDU')) {
                    $counts['balita'] += $total;
                }
                continue;
            }

            foreach ($rincianList as $r) {
                $sub = strtolower(trim((string) ($r->sub_kategori ?? '')));
                $jml = (int) ($r->total ?? $r->jumlah ?? 0);
                if ($jml <= 0) {
                    continue;
                }

                if (
                    str_contains($sub, 'tenaga kependidikan')
                    || str_contains($sub, 'tendik')
                    || str_contains($sub, 'satpam')
                    || (str_contains($sub, 'pendukung') && !str_contains($sub, 'guru'))
                ) {
                    $counts['tendik'] += $jml;
                } elseif (str_contains($sub, 'guru') || str_contains($sub, 'pendidik')) {
                    $counts['pendidik'] += $jml;
                } elseif (str_contains($sub, 'balita')) {
                    $counts['balita'] += $jml;
                } elseif (str_contains($sub, 'hamil')) {
                    $counts['ibu_hamil'] += $jml;
                } elseif (str_contains($sub, 'menyusui')) {
                    $counts['ibu_menyusui'] += $jml;
                } elseif (str_contains($kat, 'TK') || str_contains($kat, 'RA') || str_contains($kat, 'PAUD')) {
                    $counts['paud_tk'] += $jml;
                } elseif (str_contains($kat, 'SD') || str_contains($kat, 'MI')) {
                    if (str_contains($sub, '1') || str_contains($sub, '2') || str_contains($sub, '3')) {
                        $counts['sd_1_3'] += $jml;
                    } else {
                        $counts['sd_4_6'] += $jml;
                    }
                } elseif (str_contains($kat, 'SMP') || str_contains($kat, 'MTS')) {
                    $counts['smp'] += $jml;
                } elseif (str_contains($kat, 'SMA') || str_contains($kat, 'SMK') || str_contains($kat, 'MA')) {
                    $counts['sma'] += $jml;
                } elseif (str_contains($kat, 'POSYANDU')) {
                    $counts['balita'] += $jml;
                } else {
                    $counts['sd_4_6'] += $jml;
                }
            }
        }

        return [
            ['no' => 1, 'group' => 'Kelompok Peserta Didik', 'label' => 'PAUD/TK/RA/TK LB', 'jumlah' => $counts['paud_tk']],
            ['no' => 2, 'group' => 'Kelompok Peserta Didik', 'label' => 'SD/MI/SD SLB kelas 1-3', 'jumlah' => $counts['sd_1_3']],
            ['no' => 3, 'group' => 'Kelompok Peserta Didik', 'label' => 'SD/MI/SD SLB kelas 4-6', 'jumlah' => $counts['sd_4_6']],
            ['no' => 4, 'group' => 'Kelompok Peserta Didik', 'label' => 'SMP/MTS/SMP LB/Pesantren kelas 1-3', 'jumlah' => $counts['smp']],
            ['no' => 5, 'group' => 'Kelompok Peserta Didik', 'label' => 'SMA/MA/SMK/SMA LB/Pesantren kelas 4-6', 'jumlah' => $counts['sma']],
            ['no' => 6, 'group' => 'Kelompok Peserta Didik', 'label' => 'Pendidik', 'jumlah' => $counts['pendidik']],
            ['no' => 7, 'group' => 'Kelompok Peserta Didik', 'label' => 'Tenaga Kependidikan', 'jumlah' => $counts['tendik']],
            ['no' => 8, 'group' => 'Kelompok Non Peserta Didik', 'label' => 'Balita (6-59 bulan)', 'jumlah' => $counts['balita']],
            ['no' => 9, 'group' => 'Kelompok Non Peserta Didik', 'label' => 'Ibu Hamil', 'jumlah' => $counts['ibu_hamil']],
            ['no' => 10, 'group' => 'Kelompok Non Peserta Didik', 'label' => 'Ibu Menyusui', 'jumlah' => $counts['ibu_menyusui']],
        ];
    }
}
