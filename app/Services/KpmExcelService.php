<?php

namespace App\Services;

use App\Http\Controllers\KelompokPenerimaManfaatController;
use App\Models\KelompokPenerimaManfaat;
use App\Models\RincianPenerimaManfaat;
use App\Models\UnitSppg;
use App\Support\MasterExcelHelper;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

class KpmExcelService
{
    public const KPM_COLUMNS = [
        ['key' => 'no', 'label' => 'No', 'width' => 6, 'int' => true],
        ['key' => 'nama_kelompok', 'label' => 'Nama Kelompok / Satuan', 'width' => 30],
        ['key' => 'kategori', 'label' => 'Kategori', 'width' => 14],
        ['key' => 'jenis_kepemilikan', 'label' => 'Jenis Kepemilikan', 'width' => 16],
        ['key' => 'tipe_identitas', 'label' => 'Tipe Identitas', 'width' => 14],
        ['key' => 'kode_identitas', 'label' => 'Kode Identitas (NPSN/dll)', 'width' => 18, 'text' => true],
        ['key' => 'status_aktif', 'label' => 'Status (Aktif/Nonaktif)', 'width' => 16],
        ['key' => 'nama_kepala', 'label' => 'Nama Kepala', 'width' => 24],
        ['key' => 'email_kepala', 'label' => 'Email Kepala', 'width' => 26, 'text' => true],
        ['key' => 'telepon_kepala', 'label' => 'Telepon Kepala', 'width' => 18, 'text' => true],
        ['key' => 'nama_pic', 'label' => 'Nama PIC', 'width' => 24],
        ['key' => 'email_pic', 'label' => 'Email PIC', 'width' => 26, 'text' => true],
        ['key' => 'telepon_pic', 'label' => 'Telepon PIC', 'width' => 18, 'text' => true],
        ['key' => 'provinsi', 'label' => 'Provinsi', 'width' => 20],
        ['key' => 'kabupaten', 'label' => 'Kabupaten / Kota', 'width' => 20],
        ['key' => 'kecamatan', 'label' => 'Kecamatan', 'width' => 20],
        ['key' => 'desa_kelurahan', 'label' => 'Desa / Kelurahan', 'width' => 20],
        ['key' => 'kode_pos', 'label' => 'Kode Pos', 'width' => 12, 'text' => true],
        ['key' => 'alamat_lengkap', 'label' => 'Alamat Lengkap', 'width' => 38],
        ['key' => 'latitude', 'label' => 'Latitude', 'width' => 14, 'text' => true],
        ['key' => 'longitude', 'label' => 'Longitude', 'width' => 14, 'text' => true],
        ['key' => 'jumlah_kader', 'label' => 'Jumlah Kader', 'width' => 14, 'int' => true],
        ['key' => 'alergi_porsi_kecil', 'label' => 'Alergi Porsi Kecil', 'width' => 16, 'int' => true],
        ['key' => 'alergi_porsi_besar', 'label' => 'Alergi Porsi Besar', 'width' => 16, 'int' => true],
        ['key' => 'keterangan_alergi', 'label' => 'Keterangan Alergi (JSON/Teks)', 'width' => 34, 'text' => true],
        ['key' => 'total_laki_laki', 'label' => 'Total Laki-Laki', 'width' => 14, 'int' => true],
        ['key' => 'total_perempuan', 'label' => 'Total Perempuan', 'width' => 14, 'int' => true],
        ['key' => 'total_porsi_kecil', 'label' => 'Total Porsi Kecil', 'width' => 14, 'int' => true],
        ['key' => 'total_porsi_besar', 'label' => 'Total Porsi Besar', 'width' => 14, 'int' => true],
        ['key' => 'total_penerima', 'label' => 'Total Penerima', 'width' => 14, 'int' => true],
    ];

    public const RINCIAN_COLUMNS = [
        ['key' => 'no', 'label' => 'No', 'width' => 6, 'int' => true],
        ['key' => 'nama_kelompok', 'label' => 'Nama Kelompok / Satuan', 'width' => 30],
        ['key' => 'sub_kategori', 'label' => 'Sub Kategori', 'width' => 24],
        ['key' => 'jenis_porsi', 'label' => 'Jenis Porsi (Porsi Kecil/Porsi Besar)', 'width' => 22],
        ['key' => 'waktu_batas_makan', 'label' => 'Waktu Batas Makan (HH:MM)', 'width' => 18, 'text' => true],
        ['key' => 'jumlah_laki_laki', 'label' => 'Jumlah Laki-Laki', 'width' => 16, 'int' => true],
        ['key' => 'jumlah_perempuan', 'label' => 'Jumlah Perempuan', 'width' => 16, 'int' => true],
        ['key' => 'total', 'label' => 'Total', 'width' => 14, 'int' => true],
    ];

    public const KPM_HEADER_MAP = [
        'no' => 'no',
        'nama_kelompok_satuan' => 'nama_kelompok',
        'nama_kelompok' => 'nama_kelompok',
        'kategori' => 'kategori',
        'jenis_kepemilikan' => 'jenis_kepemilikan',
        'tipe_identitas' => 'tipe_identitas',
        'kode_identitas' => 'kode_identitas',
        'status' => 'status_aktif',
        'status_aktif' => 'status_aktif',
        'nama_kepala' => 'nama_kepala',
        'email_kepala' => 'email_kepala',
        'telepon_kepala' => 'telepon_kepala',
        'nama_pic' => 'nama_pic',
        'email_pic' => 'email_pic',
        'telepon_pic' => 'telepon_pic',
        'provinsi' => 'provinsi',
        'kabupaten_kota' => 'kabupaten',
        'kabupaten' => 'kabupaten',
        'kecamatan' => 'kecamatan',
        'desa_kelurahan' => 'desa_kelurahan',
        'kode_pos' => 'kode_pos',
        'alamat_lengkap' => 'alamat_lengkap',
        'latitude' => 'latitude',
        'longitude' => 'longitude',
        'jumlah_kader' => 'jumlah_kader',
        'alergi_porsi_kecil' => 'alergi_porsi_kecil',
        'alergi_porsi_besar' => 'alergi_porsi_besar',
        'keterangan_alergi' => 'keterangan_alergi',
        'total_laki_laki' => 'total_laki_laki',
        'total_perempuan' => 'total_perempuan',
        'total_porsi_kecil' => 'total_porsi_kecil',
        'total_porsi_besar' => 'total_porsi_besar',
        'total_penerima' => 'total_penerima',
    ];

    public const RINCIAN_HEADER_MAP = [
        'no' => 'no',
        'nama_kelompok_satuan' => 'nama_kelompok',
        'nama_kelompok' => 'nama_kelompok',
        'sub_kategori' => 'sub_kategori',
        'jenis_porsi' => 'jenis_porsi',
        'waktu_batas_makan' => 'waktu_batas_makan',
        'jumlah_laki_laki' => 'jumlah_laki_laki',
        'jumlah_perempuan' => 'jumlah_perempuan',
        'total' => 'total',
    ];

    public function buildTemplateSpreadsheet(?UnitSppg $unitSppg = null): Spreadsheet
    {
        return $this->buildWorkbook(collect(), $unitSppg, true);
    }

    public function buildExportSpreadsheet(Collection $kpmList, ?UnitSppg $unitSppg = null): Spreadsheet
    {
        return $this->buildWorkbook($kpmList, $unitSppg, false);
    }

    private function buildWorkbook(Collection $kpmList, ?UnitSppg $unitSppg, bool $isTemplate): Spreadsheet
    {
        $spreadsheet = new Spreadsheet();
        $spreadsheet->getProperties()
            ->setCreator('SIPEGE - Sistem Pengelolaan SPPG')
            ->setTitle($isTemplate ? 'Template Import Daftar KPM' : 'Export Data KPM Lengkap');

        $kpmSheet = $spreadsheet->getActiveSheet();
        $kpmSheet->setTitle('Daftar KPM');
        MasterExcelHelper::setupHeader($kpmSheet, self::KPM_COLUMNS, '1D4ED8');

        $rincianSheet = $spreadsheet->createSheet();
        $rincianSheet->setTitle('Rincian Sub Kategori');
        MasterExcelHelper::setupHeader($rincianSheet, self::RINCIAN_COLUMNS, '0F766E');

        $kpmRow = 2;
        $rincianRow = 2;
        $rincianNo = 1;

        if (!$isTemplate) {
            foreach ($kpmList as $idx => $kpm) {
                $alergiText = is_array($kpm->keterangan_alergi) && !empty($kpm->keterangan_alergi)
                    ? json_encode($kpm->keterangan_alergi, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                    : (is_string($kpm->keterangan_alergi) ? $kpm->keterangan_alergi : '');

                MasterExcelHelper::writeRow($kpmSheet, $kpmRow, self::KPM_COLUMNS, [
                    'no' => $idx + 1,
                    'nama_kelompok' => (string) ($kpm->nama_kelompok ?? ''),
                    'kategori' => (string) ($kpm->kategori ?? ''),
                    'jenis_kepemilikan' => (string) ($kpm->jenis_kepemilikan ?? ''),
                    'tipe_identitas' => (string) ($kpm->tipe_identitas ?? ''),
                    'kode_identitas' => (string) ($kpm->kode_identitas ?? ''),
                    'status_aktif' => ($kpm->is_aktif ?? true) ? 'Aktif' : 'Nonaktif',
                    'nama_kepala' => (string) ($kpm->nama_kepala ?? ''),
                    'email_kepala' => (string) ($kpm->email_kepala ?? ''),
                    'telepon_kepala' => (string) ($kpm->telepon_kepala ?? ''),
                    'nama_pic' => (string) ($kpm->nama_pic ?? ''),
                    'email_pic' => (string) ($kpm->email_pic ?? ''),
                    'telepon_pic' => (string) ($kpm->telepon_pic ?? ''),
                    'provinsi' => (string) ($kpm->provinsi ?? ''),
                    'kabupaten' => (string) ($kpm->kabupaten ?? ''),
                    'kecamatan' => (string) ($kpm->kecamatan ?? ''),
                    'desa_kelurahan' => (string) ($kpm->desa_kelurahan ?? ''),
                    'kode_pos' => (string) ($kpm->kode_pos ?? ''),
                    'alamat_lengkap' => (string) ($kpm->alamat_lengkap ?? ''),
                    'latitude' => (string) ($kpm->latitude ?? '0'),
                    'longitude' => (string) ($kpm->longitude ?? '0'),
                    'jumlah_kader' => (int) ($kpm->jumlah_kader ?? 0),
                    'alergi_porsi_kecil' => (int) ($kpm->alergi_porsi_kecil ?? 0),
                    'alergi_porsi_besar' => (int) ($kpm->alergi_porsi_besar ?? 0),
                    'keterangan_alergi' => $alergiText,
                    'total_laki_laki' => (int) ($kpm->total_laki_laki ?? 0),
                    'total_perempuan' => (int) ($kpm->total_perempuan ?? 0),
                    'total_porsi_kecil' => (int) ($kpm->total_porsi_kecil ?? 0),
                    'total_porsi_besar' => (int) ($kpm->total_porsi_besar ?? 0),
                    'total_penerima' => (int) ($kpm->total_penerima ?? 0),
                ]);
                $kpmRow++;

                foreach (($kpm->rincian ?? []) as $r) {
                    MasterExcelHelper::writeRow($rincianSheet, $rincianRow, self::RINCIAN_COLUMNS, [
                        'no' => $rincianNo++,
                        'nama_kelompok' => (string) ($kpm->nama_kelompok ?? ''),
                        'sub_kategori' => (string) ($r->sub_kategori ?? ''),
                        'jenis_porsi' => (string) ($r->jenis_porsi ?? 'Porsi Kecil'),
                        'waktu_batas_makan' => (string) ($r->waktu_batas_makan ?? '11:00'),
                        'jumlah_laki_laki' => (int) ($r->jumlah_laki_laki ?? 0),
                        'jumlah_perempuan' => (int) ($r->jumlah_perempuan ?? 0),
                        'total' => (int) ($r->total ?? ((int) ($r->jumlah_laki_laki ?? 0) + (int) ($r->jumlah_perempuan ?? 0))),
                    ]);
                    $rincianRow++;
                }
            }
        }

        MasterExcelHelper::styleDataRange($kpmSheet, count(self::KPM_COLUMNS), $isTemplate ? 100 : max(2, $kpmRow - 1));
        MasterExcelHelper::styleDataRange($rincianSheet, count(self::RINCIAN_COLUMNS), $isTemplate ? 200 : max(2, $rincianRow - 1));

        $unitLabel = $unitSppg ? "{$unitSppg->nama} ({$unitSppg->id_sppg})" : 'Unit SPPG';
        MasterExcelHelper::buildGuideSheet($spreadsheet, "Panduan Import & Export Daftar KPM - {$unitLabel}", [
            ['Sheet 1 (Daftar KPM)', 'Berisi profil lengkap KPM: identitas, kontak Kepala & PIC, wilayah, koordinat GPS, alergi, dan rekap jumlah penerima manfaat.'],
            ['Sheet 2 (Rincian Sub Kategori)', 'Berisi rincian sub kategori & porsi setiap kelompok, ditautkan berdasarkan kolom "Nama Kelompok / Satuan".'],
            ['Sinkronisasi Otomatis', 'Saat mengimpor, apabila baris Rincian Sub Kategori tersedia untuk suatu kelompok, sistem otomatis menghitung ulang total laki-laki, perempuan, porsi kecil, porsi besar, dan total penerima.'],
            ['Kunci Upsert', 'Pencocokan data yang sudah ada pada mode Perbarui (Upsert) menggunakan Nama Kelompok / Satuan pada Unit SPPG aktif.'],
        ]);

        $spreadsheet->setActiveSheetIndex(0);

        return $spreadsheet;
    }

    /**
     * @return array{created: int, updated: int, skipped: int, total: int}
     */
    public function importFromPath(
        string $filePath,
        int $unitSppgId,
        int $actorId,
        ?string $effectiveDate = null,
        string $mode = 'upsert',
        ?string $alasan = null
    ): array {
        $spreadsheet = MasterExcelHelper::loadReadOnly($filePath);
        $kpmSheet = $spreadsheet->getSheetByName('Daftar KPM') ?: $spreadsheet->getSheet(0);
        $kpmRows = MasterExcelHelper::parseSheetRows($kpmSheet, self::KPM_HEADER_MAP);

        if (empty($kpmRows)) {
            throw new \InvalidArgumentException('Tidak ada baris data KPM yang dapat diimpor dari file Excel.');
        }

        $rincianByGroup = [];
        $rincianSheet = $spreadsheet->getSheetByName('Rincian Sub Kategori');
        if ($rincianSheet) {
            $rincianRows = MasterExcelHelper::parseSheetRows($rincianSheet, self::RINCIAN_HEADER_MAP);
            foreach ($rincianRows as $rRow) {
                $groupKey = strtolower(trim((string) ($rRow['nama_kelompok'] ?? '')));
                if ($groupKey !== '') {
                    $rincianByGroup[$groupKey][] = $rRow;
                }
            }
        }

        $dateStr = MasterHistoryService::normalizeDate($effectiveDate);
        $reason = trim((string) $alasan) ?: 'Import data KPM dari Excel';

        $created = 0;
        $updated = 0;
        $skipped = 0;

        DB::transaction(function () use ($kpmRows, $rincianByGroup, $unitSppgId, $actorId, $dateStr, $mode, $reason, &$created, &$updated, &$skipped) {
            foreach ($kpmRows as $row) {
                $namaKelompok = trim((string) ($row['nama_kelompok'] ?? ''));
                $kategori = trim((string) ($row['kategori'] ?? ''));
                $rowNum = (int) ($row['_row_number'] ?? 0);

                if ($namaKelompok === '' || $kategori === '') {
                    throw new \InvalidArgumentException("Baris {$rowNum}: Nama Kelompok / Satuan dan Kategori wajib diisi.");
                }

                $groupKey = strtolower($namaKelompok);
                $rincianItems = $rincianByGroup[$groupKey] ?? [];

                // Jika tidak ada rincian eksplisit, buat 1 rincian default dari total kolom Sheet 1
                if (empty($rincianItems)) {
                    $laki = MasterExcelHelper::parseIntValue($row['total_laki_laki'] ?? 0);
                    $perempuan = MasterExcelHelper::parseIntValue($row['total_perempuan'] ?? 0);
                    $rincianItems = [[
                        'sub_kategori' => $kategori === 'Posyandu' ? 'Balita' : 'Pelajar',
                        'jenis_porsi' => null,
                        'waktu_batas_makan' => '11:00',
                        'jumlah_laki_laki' => $laki,
                        'jumlah_perempuan' => $perempuan,
                    ]];
                }

                $totalL = 0;
                $totalP = 0;
                $totalKecil = 0;
                $totalBesar = 0;
                $preparedRincian = [];

                foreach ($rincianItems as $rItem) {
                    $subKat = trim((string) ($rItem['sub_kategori'] ?? '')) ?: ($kategori === 'Posyandu' ? 'Balita' : 'Pelajar');
                    $l = MasterExcelHelper::parseIntValue($rItem['jumlah_laki_laki'] ?? 0);
                    $p = MasterExcelHelper::parseIntValue($rItem['jumlah_perempuan'] ?? 0);
                    $tot = $l + $p;
                    $jenisPorsi = trim((string) ($rItem['jenis_porsi'] ?? ''));
                    if (!in_array($jenisPorsi, ['Porsi Kecil', 'Porsi Besar'], true)) {
                        $jenisPorsi = KelompokPenerimaManfaatController::determineJenisPorsi($subKat, $kategori);
                    }

                    $totalL += $l;
                    $totalP += $p;
                    if ($jenisPorsi === 'Porsi Kecil') {
                        $totalKecil += $tot;
                    } else {
                        $totalBesar += $tot;
                    }

                    $preparedRincian[] = [
                        'sub_kategori' => $subKat,
                        'jenis_porsi' => $jenisPorsi,
                        'waktu_batas_makan' => trim((string) ($rItem['waktu_batas_makan'] ?? '')) ?: '11:00',
                        'jumlah_laki_laki' => $l,
                        'jumlah_perempuan' => $p,
                        'total' => $tot,
                    ];
                }

                $rawAlergi = trim((string) ($row['keterangan_alergi'] ?? ''));
                $decodedAlergi = [];
                if ($rawAlergi !== '') {
                    $jsonTry = json_decode($rawAlergi, true);
                    $decodedAlergi = is_array($jsonTry) ? $jsonTry : [['keterangan' => $rawAlergi]];
                }

                $payload = [
                    'unit_sppg_id' => $unitSppgId,
                    'nama_kelompok' => $namaKelompok,
                    'is_aktif' => MasterExcelHelper::parseBooleanLabel($row['status_aktif'] ?? 'Aktif', true),
                    'kategori' => $kategori,
                    'jenis_kepemilikan' => trim((string) ($row['jenis_kepemilikan'] ?? '')) ?: 'Negeri',
                    'tipe_identitas' => trim((string) ($row['tipe_identitas'] ?? '')) ?: 'NPSN',
                    'kode_identitas' => trim((string) ($row['kode_identitas'] ?? '')) ?: '-',
                    'nama_kepala' => trim((string) ($row['nama_kepala'] ?? '')) ?: '-',
                    'email_kepala' => trim((string) ($row['email_kepala'] ?? '')) ?: 'kpm@example.com',
                    'telepon_kepala' => trim((string) ($row['telepon_kepala'] ?? '')) ?: '628000000000',
                    'nama_pic' => trim((string) ($row['nama_pic'] ?? '')) ?: '-',
                    'email_pic' => trim((string) ($row['email_pic'] ?? '')) ?: 'pic@example.com',
                    'telepon_pic' => trim((string) ($row['telepon_pic'] ?? '')) ?: '628000000000',
                    'provinsi' => trim((string) ($row['provinsi'] ?? '')) ?: '-',
                    'kabupaten' => trim((string) ($row['kabupaten'] ?? '')) ?: '-',
                    'kecamatan' => trim((string) ($row['kecamatan'] ?? '')) ?: '-',
                    'desa_kelurahan' => trim((string) ($row['desa_kelurahan'] ?? '')) ?: '-',
                    'kode_pos' => trim((string) ($row['kode_pos'] ?? '')) ?: '00000',
                    'alamat_lengkap' => trim((string) ($row['alamat_lengkap'] ?? '')) ?: '-',
                    'latitude' => MasterExcelHelper::parseFloatValue($row['latitude'] ?? 0, 0.0),
                    'longitude' => MasterExcelHelper::parseFloatValue($row['longitude'] ?? 0, 0.0),
                    'jumlah_kader' => $kategori === 'Posyandu' ? MasterExcelHelper::parseIntValue($row['jumlah_kader'] ?? 0) : 0,
                    'total_laki_laki' => $totalL,
                    'total_perempuan' => $totalP,
                    'total_porsi_kecil' => $totalKecil,
                    'total_porsi_besar' => $totalBesar,
                    'total_penerima' => $totalL + $totalP,
                    'alergi_porsi_kecil' => MasterExcelHelper::parseIntValue($row['alergi_porsi_kecil'] ?? 0),
                    'alergi_porsi_besar' => MasterExcelHelper::parseIntValue($row['alergi_porsi_besar'] ?? 0),
                    'keterangan_alergi' => $decodedAlergi,
                ];

                $existing = KelompokPenerimaManfaat::withTrashed()
                    ->where('unit_sppg_id', $unitSppgId)
                    ->whereRaw('LOWER(nama_kelompok) = ?', [$groupKey])
                    ->first();

                if ($existing) {
                    if ($mode === 'create_only' && !$existing->trashed()) {
                        $skipped++;
                        continue;
                    }
                    if ($existing->trashed()) {
                        $existing->restore();
                    }
                    $existing->update($payload);
                    $existing->rincian()->delete();
                    foreach ($preparedRincian as $rData) {
                        RincianPenerimaManfaat::create(array_merge($rData, [
                            'kelompok_penerima_manfaat_id' => $existing->id,
                        ]));
                    }
                    MasterHistoryService::recordKpmVersion($existing->fresh(['rincian']), $dateStr, 'versioned', $reason, $actorId);
                    $updated++;
                } else {
                    $kelompok = KelompokPenerimaManfaat::create($payload);
                    foreach ($preparedRincian as $rData) {
                        RincianPenerimaManfaat::create(array_merge($rData, [
                            'kelompok_penerima_manfaat_id' => $kelompok->id,
                        ]));
                    }
                    MasterHistoryService::recordKpmVersion($kelompok->fresh(['rincian']), $dateStr, 'versioned', $reason, $actorId);
                    $created++;
                }
            }

            KelompokPenerimaManfaat::clearUnitCache($unitSppgId);
        });

        return [
            'created' => $created,
            'updated' => $updated,
            'skipped' => $skipped,
            'total' => count($kpmRows),
        ];
    }
}
