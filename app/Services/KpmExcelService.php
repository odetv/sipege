<?php

namespace App\Services;

use App\Http\Controllers\KelompokPenerimaManfaatController;
use App\Models\KelompokPenerimaManfaat;
use App\Models\RincianPenerimaManfaat;
use App\Models\UnitSppg;
use App\Support\MasterExcelHelper;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

class KpmExcelService
{
    public const VALID_KATEGORI = [
        'TK',
        'RA',
        'PAUD',
        'SD',
        'MI',
        'SMP',
        'MTs',
        'SMA',
        'SMK',
        'MA',
        'MAK',
        'Posyandu',
        'SD/MI',
        'SMP/MTs',
        'SMA/MA',
        'TK/RA',
    ];

    public const VALID_KEPEMILIKAN = ['Negeri', 'Swasta'];

    public const VALID_TIPE_IDENTITAS = ['NPSN', 'NSPP', 'NSM', 'NSNP', 'TPK', 'Lainnya'];

    public const VALID_SUB_KATEGORI = [
        'Pelajar',
        'Kelas 1',
        'Kelas 2',
        'Kelas 3',
        'Kelas 4',
        'Kelas 5',
        'Kelas 6',
        'Kelas 7',
        'Kelas 8',
        'Kelas 9',
        'Kelas 10',
        'Kelas 11',
        'Kelas 12',
        'Kelas 1 - 3',
        'Kelas 4 - 6',
        'Kelas 7 - 9',
        'Kelas 10 - 12',
        'Ibu Hamil',
        'Ibu Menyusui',
        'Balita',
        'Penerima Utama',
        'Pendukung (Guru)',
        'Pendukung (Tenaga Kependidikan)',
        'Pendukung (Satpam)',
        'Pendukung (Lainnya)',
    ];

    public const SUB_KATEGORI_PORSI_MAP = [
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
        'Kelas 1 - 3' => 'Porsi Kecil',
        'Kelas 4 - 6' => 'Porsi Besar',
        'Kelas 7 - 9' => 'Porsi Besar',
        'Kelas 10 - 12' => 'Porsi Besar',
        'Ibu Hamil' => 'Porsi Besar',
        'Ibu Menyusui' => 'Porsi Besar',
        'Balita' => 'Porsi Kecil',
        'Penerima Utama' => 'Porsi Besar',
        'Pendukung (Guru)' => 'Porsi Besar',
        'Pendukung (Tenaga Kependidikan)' => 'Porsi Besar',
        'Pendukung (Satpam)' => 'Porsi Besar',
        'Pendukung (Lainnya)' => 'Porsi Besar',
    ];

    public const VALID_JENIS_PORSI = ['Porsi Kecil', 'Porsi Besar'];

    public const VALID_BATAS_MAKAN = [
        '08:00',
        '08:30',
        '09:00',
        '09:30',
        '10:00',
        '10:30',
        '11:00',
        '11:30',
        '12:00',
        '12:30',
        '13:00',
        '13:30',
        '14:00',
    ];

    public const COMMON_ALLERGENS = [
        'Telur',
        'Udang',
        'Ikan Laut',
        'Ikan Tongkol',
        'Cumi',
        'Kepiting',
        'Ayam',
        'Daging Sapi',
        'Susu Sapi',
        'Kacang Tanah',
        'Kedelai / Tahu / Tempe',
        'Jamur',
        'Sosis',
        'Gluten / Tepung Terigu',
        'Pedas / Cabai',
    ];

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
        ['key' => 'nama_bank', 'label' => 'Nama Bank', 'width' => 16],
        ['key' => 'nomor_rekening', 'label' => 'Nomor Rekening', 'width' => 22, 'text' => true],
        ['key' => 'nama_pemilik_rekening', 'label' => 'Nama Pemilik Rekening', 'width' => 26],
        ['key' => 'jumlah_kader', 'label' => 'Jumlah Kader', 'width' => 14, 'int' => true],
        ['key' => 'alergi_porsi_kecil', 'label' => 'Alergi Porsi Kecil', 'width' => 16, 'int' => true],
        ['key' => 'alergi_porsi_besar', 'label' => 'Alergi Porsi Besar', 'width' => 16, 'int' => true],
        ['key' => 'ringkasan_alergi', 'label' => 'Ringkasan Alergi (Otomatis)', 'width' => 38, 'text' => true],
        ['key' => 'total_laki_laki', 'label' => 'Total Laki-Laki', 'width' => 14, 'int' => true],
        ['key' => 'total_perempuan', 'label' => 'Total Perempuan', 'width' => 14, 'int' => true],
        ['key' => 'total_porsi_kecil', 'label' => 'Total Porsi Kecil', 'width' => 14, 'int' => true],
        ['key' => 'total_porsi_besar', 'label' => 'Total Porsi Besar', 'width' => 14, 'int' => true],
        ['key' => 'total_penerima', 'label' => 'Total Penerima', 'width' => 14, 'int' => true],
    ];

    public const RINCIAN_COLUMNS = [
        ['key' => 'no', 'label' => 'No', 'width' => 6, 'int' => true],
        ['key' => 'nama_kelompok', 'label' => 'Nama Kelompok / Satuan', 'width' => 30],
        ['key' => 'sub_kategori', 'label' => 'Sub Kategori', 'width' => 26],
        ['key' => 'jenis_porsi', 'label' => 'Jenis Porsi (Porsi Kecil/Porsi Besar)', 'width' => 24],
        ['key' => 'waktu_batas_makan', 'label' => 'Waktu Batas Makan (HH:MM)', 'width' => 20, 'text' => true],
        ['key' => 'jumlah_laki_laki', 'label' => 'Jumlah Laki-Laki', 'width' => 16, 'int' => true],
        ['key' => 'jumlah_perempuan', 'label' => 'Jumlah Perempuan', 'width' => 16, 'int' => true],
        ['key' => 'total', 'label' => 'Total', 'width' => 14, 'int' => true],
    ];

    public const ALERGI_COLUMNS = [
        ['key' => 'no', 'label' => 'No', 'width' => 6, 'int' => true],
        ['key' => 'nama_kelompok', 'label' => 'Nama Kelompok / Satuan', 'width' => 32],
        ['key' => 'jenis_alergi', 'label' => 'Jenis Alergi / Pantangan', 'width' => 30],
        ['key' => 'porsi_kecil', 'label' => 'Alergi Porsi Kecil', 'width' => 18, 'int' => true],
        ['key' => 'porsi_besar', 'label' => 'Alergi Porsi Besar', 'width' => 18, 'int' => true],
        ['key' => 'total_alergi', 'label' => 'Total Porsi Alergi', 'width' => 18, 'int' => true],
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
        'nama_bank' => 'nama_bank',
        'bank' => 'nama_bank',
        'nomor_rekening' => 'nomor_rekening',
        'no_rekening' => 'nomor_rekening',
        'nama_pemilik_rekening' => 'nama_pemilik_rekening',
        'pemilik_rekening' => 'nama_pemilik_rekening',
        'jumlah_kader' => 'jumlah_kader',
        'alergi_porsi_kecil' => 'alergi_porsi_kecil',
        'alergi_porsi_besar' => 'alergi_porsi_besar',
        'ringkasan_alergi' => 'ringkasan_alergi',
        'ringkasan_alergi_otomatis' => 'ringkasan_alergi',
        'keterangan_alergi' => 'ringkasan_alergi',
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

    public const ALERGI_HEADER_MAP = [
        'no' => 'no',
        'nama_kelompok_satuan' => 'nama_kelompok',
        'nama_kelompok' => 'nama_kelompok',
        'jenis_alergi' => 'jenis_alergi',
        'jenis_alergi_pantangan' => 'jenis_alergi',
        'porsi_kecil' => 'porsi_kecil',
        'alergi_porsi_kecil' => 'porsi_kecil',
        'porsi_besar' => 'porsi_besar',
        'alergi_porsi_besar' => 'porsi_besar',
        'total_alergi' => 'total_alergi',
        'total_porsi_alergi' => 'total_alergi',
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

        $alergiSheet = $spreadsheet->createSheet();
        $alergiSheet->setTitle('Rincian Alergi');
        MasterExcelHelper::setupHeader($alergiSheet, self::ALERGI_COLUMNS, 'B45309');

        $kpmRow = 2;
        $rincianRow = 2;
        $alergiRow = 2;
        $exportedKpmLegacyAlergiRows = [];
        $exportedKpmLegacyPorsiRows = [];

        if (!$isTemplate) {
            foreach ($kpmList as $idx => $kpm) {
                $alergiItems = self::normalizeStructuredAlergi($kpm->keterangan_alergi);
                $rincianCollection = $kpm->rincian ?? collect();

                if (empty($alergiItems) && ((int) ($kpm->alergi_porsi_kecil ?? 0) > 0 || (int) ($kpm->alergi_porsi_besar ?? 0) > 0)) {
                    $exportedKpmLegacyAlergiRows[$kpmRow] = [
                        'pk' => (int) ($kpm->alergi_porsi_kecil ?? 0),
                        'pb' => (int) ($kpm->alergi_porsi_besar ?? 0),
                    ];
                }
                if ($rincianCollection->isEmpty() && (int) ($kpm->total_penerima ?? 0) > 0) {
                    $exportedKpmLegacyPorsiRows[$kpmRow] = [
                        'l' => (int) ($kpm->total_laki_laki ?? 0),
                        'p' => (int) ($kpm->total_perempuan ?? 0),
                        'pk' => (int) ($kpm->total_porsi_kecil ?? 0),
                        'pb' => (int) ($kpm->total_porsi_besar ?? 0),
                        'tot' => (int) ($kpm->total_penerima ?? 0),
                    ];
                }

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
                    'nama_bank' => (string) ($kpm->nama_bank ?? ''),
                    'nomor_rekening' => (string) ($kpm->nomor_rekening ?? ''),
                    'nama_pemilik_rekening' => (string) ($kpm->nama_pemilik_rekening ?? ''),
                    'jumlah_kader' => (int) ($kpm->jumlah_kader ?? 0),
                    'alergi_porsi_kecil' => (int) ($kpm->alergi_porsi_kecil ?? 0),
                    'alergi_porsi_besar' => (int) ($kpm->alergi_porsi_besar ?? 0),
                    'ringkasan_alergi' => '',
                    'total_laki_laki' => (int) ($kpm->total_laki_laki ?? 0),
                    'total_perempuan' => (int) ($kpm->total_perempuan ?? 0),
                    'total_porsi_kecil' => (int) ($kpm->total_porsi_kecil ?? 0),
                    'total_porsi_besar' => (int) ($kpm->total_porsi_besar ?? 0),
                    'total_penerima' => (int) ($kpm->total_penerima ?? 0),
                ]);
                $kpmRow++;

                foreach ($rincianCollection as $r) {
                    $l = (int) ($r->jumlah_laki_laki ?? 0);
                    $p = (int) ($r->jumlah_perempuan ?? 0);
                    MasterExcelHelper::writeRow($rincianSheet, $rincianRow, self::RINCIAN_COLUMNS, [
                        'no' => $rincianRow - 1,
                        'nama_kelompok' => (string) ($kpm->nama_kelompok ?? ''),
                        'sub_kategori' => (string) ($r->sub_kategori ?? ''),
                        'jenis_porsi' => (string) ($r->jenis_porsi ?? 'Porsi Kecil'),
                        'waktu_batas_makan' => (string) ($r->waktu_batas_makan ?? '11:00'),
                        'jumlah_laki_laki' => $l,
                        'jumlah_perempuan' => $p,
                        'total' => (int) ($r->total ?? ($l + $p)),
                    ]);
                    $rincianRow++;
                }

                foreach ($alergiItems as $a) {
                    $pk = (int) ($a['porsi_kecil'] ?? 0);
                    $pb = (int) ($a['porsi_besar'] ?? 0);
                    MasterExcelHelper::writeRow($alergiSheet, $alergiRow, self::ALERGI_COLUMNS, [
                        'no' => $alergiRow - 1,
                        'nama_kelompok' => (string) ($kpm->nama_kelompok ?? ''),
                        'jenis_alergi' => (string) ($a['jenis_alergi'] ?? ''),
                        'porsi_kecil' => $pk,
                        'porsi_besar' => $pb,
                        'total_alergi' => $pk + $pb,
                    ]);
                    $alergiRow++;
                }
            }
        }

        $maxKpmRow = $isTemplate ? 120 : max(50, $kpmRow + 30);
        $maxRincianRow = $isTemplate ? 300 : max(100, $rincianRow + 60);
        $maxAlergiRow = $isTemplate ? 200 : max(80, $alergiRow + 50);

        MasterExcelHelper::styleDataRange($kpmSheet, count(self::KPM_COLUMNS), $maxKpmRow);
        MasterExcelHelper::styleDataRange($rincianSheet, count(self::RINCIAN_COLUMNS), $maxRincianRow);
        MasterExcelHelper::styleDataRange($alergiSheet, count(self::ALERGI_COLUMNS), $maxAlergiRow);

        $subPorsiDefaults = array_map(
            fn ($sub) => self::SUB_KATEGORI_PORSI_MAP[$sub] ?? 'Porsi Besar',
            self::VALID_SUB_KATEGORI
        );
        $subEndRow = count(self::VALID_SUB_KATEGORI) + 1;

        // Formula perhitungan otomatis LIVE di Excel untuk seluruh baris (terlihat langsung saat pengisian!)
        for ($r = 2; $r <= $maxKpmRow; $r++) {
            $kpmSheet->setCellValue("A{$r}", "=IF(COUNTA(B{$r})=0,\"\",ROW()-1)");

            if (!isset($exportedKpmLegacyAlergiRows[$r])) {
                $kpmSheet->setCellValue(
                    "Z{$r}",
                    "=IF(COUNTA(B{$r})=0,\"\",SUMIF('Rincian Alergi'!\$B\$2:\$B\${$maxAlergiRow},B{$r},'Rincian Alergi'!\$D\$2:\$D\${$maxAlergiRow}))"
                );
                $kpmSheet->setCellValue(
                    "AA{$r}",
                    "=IF(COUNTA(B{$r})=0,\"\",SUMIF('Rincian Alergi'!\$B\$2:\$B\${$maxAlergiRow},B{$r},'Rincian Alergi'!\$E\$2:\$E\${$maxAlergiRow}))"
                );
            }
            $kpmSheet->setCellValue(
                "AB{$r}",
                "=IF(COUNTA(B{$r})=0,\"\",IF(COUNTIF('Rincian Alergi'!\$B\$2:\$B\${$maxAlergiRow},B{$r})=0,\"Belum ada rincian alergi\",COUNTIF('Rincian Alergi'!\$B\$2:\$B\${$maxAlergiRow},B{$r})&\" jenis alergi (PK: \"&SUMIF('Rincian Alergi'!\$B\$2:\$B\${$maxAlergiRow},B{$r},'Rincian Alergi'!\$D\$2:\$D\${$maxAlergiRow})&\", PB: \"&SUMIF('Rincian Alergi'!\$B\$2:\$B\${$maxAlergiRow},B{$r},'Rincian Alergi'!\$E\$2:\$E\${$maxAlergiRow})&\")\"))"
            );

            if (!isset($exportedKpmLegacyPorsiRows[$r])) {
                $kpmSheet->setCellValue(
                    "AC{$r}",
                    "=IF(COUNTA(B{$r})=0,\"\",SUMIF('Rincian Sub Kategori'!\$B\$2:\$B\${$maxRincianRow},B{$r},'Rincian Sub Kategori'!\$F\$2:\$F\${$maxRincianRow}))"
                );
                $kpmSheet->setCellValue(
                    "AD{$r}",
                    "=IF(COUNTA(B{$r})=0,\"\",SUMIF('Rincian Sub Kategori'!\$B\$2:\$B\${$maxRincianRow},B{$r},'Rincian Sub Kategori'!\$G\$2:\$G\${$maxRincianRow}))"
                );
                $kpmSheet->setCellValue(
                    "AE{$r}",
                    "=IF(COUNTA(B{$r})=0,\"\",SUMIFS('Rincian Sub Kategori'!\$H\$2:\$H\${$maxRincianRow},'Rincian Sub Kategori'!\$B\$2:\$B\${$maxRincianRow},B{$r},'Rincian Sub Kategori'!\$D\$2:\$D\${$maxRincianRow},\"Porsi Kecil\"))"
                );
                $kpmSheet->setCellValue(
                    "AF{$r}",
                    "=IF(COUNTA(B{$r})=0,\"\",SUMIFS('Rincian Sub Kategori'!\$H\$2:\$H\${$maxRincianRow},'Rincian Sub Kategori'!\$B\$2:\$B\${$maxRincianRow},B{$r},'Rincian Sub Kategori'!\$D\$2:\$D\${$maxRincianRow},\"Porsi Besar\"))"
                );
                $kpmSheet->setCellValue("AG{$r}", "=IF(COUNTA(B{$r})=0,\"\",N(AC{$r})+N(AD{$r}))");
            }
        }

        for ($r = 2; $r <= $maxRincianRow; $r++) {
            $rincianSheet->setCellValue("A{$r}", "=IF(COUNTA(B{$r})=0,\"\",ROW()-1)");
            $currentJenisPorsi = trim((string) $rincianSheet->getCell("D{$r}")->getValue());
            $currentSubKat = trim((string) $rincianSheet->getCell("C{$r}")->getValue());
            $mappedPorsi = $currentSubKat !== '' ? (self::SUB_KATEGORI_PORSI_MAP[$currentSubKat] ?? null) : null;
            if ($r >= $rincianRow || ($mappedPorsi !== null && $mappedPorsi === $currentJenisPorsi)) {
                $rincianSheet->setCellValue(
                    "D{$r}",
                    "=IF(COUNTA(C{$r})=0,\"\",IFERROR(VLOOKUP(C{$r},_Referensi!\$D\$2:\$E\${$subEndRow},2,FALSE),\"Porsi Besar\"))"
                );
            }
            $rincianSheet->setCellValue("H{$r}", "=IF(COUNTA(B{$r})=0,\"\",N(F{$r})+N(G{$r}))");
        }

        for ($r = 2; $r <= $maxAlergiRow; $r++) {
            $alergiSheet->setCellValue("A{$r}", "=IF(COUNTA(B{$r})=0,\"\",ROW()-1)");
            $alergiSheet->setCellValue("F{$r}", "=IF(COUNTA(B{$r})=0,\"\",N(D{$r})+N(E{$r}))");
        }

        // Hidden _Referensi Sheet untuk seluruh dropdown panjang + lookup Jenis Porsi otomatis
        MasterExcelHelper::buildHiddenReferenceSheet($spreadsheet, [
            ['header' => 'Kategori KPM', 'items' => self::VALID_KATEGORI, 'width' => 16],
            ['header' => 'Provinsi Resmi', 'items' => MasterExcelHelper::VALID_PROVINCES, 'width' => 28],
            ['header' => 'Bank Resmi', 'items' => MasterExcelHelper::VALID_BANKS_WITH_OTHER, 'width' => 20],
            ['header' => 'Sub Kategori KPM', 'items' => self::VALID_SUB_KATEGORI, 'width' => 30],
            ['header' => 'Jenis Porsi Default', 'items' => $subPorsiDefaults, 'width' => 16],
            ['header' => 'Waktu Batas Makan', 'items' => self::VALID_BATAS_MAKAN, 'width' => 18],
            ['header' => 'Jenis Alergi Umum', 'items' => self::COMMON_ALLERGENS, 'width' => 28],
        ]);

        // Validasi & Dropdown Terkunci Sheet 1 (Daftar KPM)
        MasterExcelHelper::applyTextLengthValidation($kpmSheet, 'B', 2, $maxKpmRow, 2, 255, false, DataValidation::STYLE_STOP, 'Nama Kelompok Wajib Diisi', 'Isi nama sekolah/posyandu/satuan minimal 2 karakter.');
        MasterExcelHelper::applyListValidation(
            $kpmSheet,
            'C',
            2,
            $maxKpmRow,
            MasterExcelHelper::sheetRangeFormula('_Referensi', 'A', 2, count(self::VALID_KATEGORI) + 1),
            false,
            DataValidation::STYLE_STOP,
            'Kategori Wajib dari Dropdown',
            'Pilih Kategori jenjang/lembaga dari daftar dropdown sel.'
        );
        MasterExcelHelper::applyListValidation($kpmSheet, 'D', 2, $maxKpmRow, '"' . implode(',', self::VALID_KEPEMILIKAN) . '"', false, DataValidation::STYLE_STOP, 'Jenis Kepemilikan', 'Pilih Negeri atau Swasta dari dropdown.');
        MasterExcelHelper::applyListValidation($kpmSheet, 'E', 2, $maxKpmRow, '"' . implode(',', self::VALID_TIPE_IDENTITAS) . '"', false, DataValidation::STYLE_STOP, 'Tipe Identitas', 'Pilih NPSN, NSPP, NSM, NSNP, TPK, atau Lainnya.');
        MasterExcelHelper::applyListValidation($kpmSheet, 'G', 2, $maxKpmRow, '"' . implode(',', MasterExcelHelper::VALID_STATUS_AKTIF) . '"', false, DataValidation::STYLE_STOP, 'Status Aktif', 'Pilih Aktif atau Nonaktif dari dropdown.');
        MasterExcelHelper::applyEmailValidation($kpmSheet, 'I', 2, $maxKpmRow, false, 'Format Email Kepala Wajib Valid', 'Isi Email Kepala Satuan dengan format email yang benar (contoh: kepala@sekolah.sch.id).');
        MasterExcelHelper::applyTextLengthValidation($kpmSheet, 'J', 2, $maxKpmRow, 9, 17, true, DataValidation::STYLE_WARNING, 'Format Telepon Kepala', 'Gunakan awalan 62 atau 08 (9-17 digit angka).');
        MasterExcelHelper::applyEmailValidation($kpmSheet, 'L', 2, $maxKpmRow, false, 'Format Email PIC Wajib Valid', 'Isi Email PIC dengan format email yang benar (contoh: pic@sekolah.sch.id).');
        MasterExcelHelper::applyTextLengthValidation($kpmSheet, 'M', 2, $maxKpmRow, 9, 17, true, DataValidation::STYLE_WARNING, 'Format Telepon PIC', 'Gunakan awalan 62 atau 08 (9-17 digit angka).');
        MasterExcelHelper::applyListValidation(
            $kpmSheet,
            'N',
            2,
            $maxKpmRow,
            MasterExcelHelper::sheetRangeFormula('_Referensi', 'B', 2, count(MasterExcelHelper::VALID_PROVINCES) + 1),
            false,
            DataValidation::STYLE_STOP,
            'Provinsi Wajib dari Dropdown',
            'Pilih nama Provinsi resmi Indonesia dari dropdown.'
        );
        MasterExcelHelper::applyTextLengthValidation($kpmSheet, 'R', 2, $maxKpmRow, 5, 5, true, DataValidation::STYLE_STOP, 'Kode Pos 5 Digit', 'Kode Pos harus tepat 5 digit angka.');
        MasterExcelHelper::applyListValidation(
            $kpmSheet,
            'V',
            2,
            $maxKpmRow,
            MasterExcelHelper::sheetRangeFormula('_Referensi', 'C', 2, count(MasterExcelHelper::VALID_BANKS_WITH_OTHER) + 1),
            true,
            DataValidation::STYLE_STOP,
            'Nama Bank Rekening',
            'Pilih nama Bank dari dropdown (kosongkan jika belum ada rekening).'
        );
        foreach (['Y', 'Z', 'AA', 'AC', 'AD', 'AE', 'AF', 'AG'] as $intCol) {
            MasterExcelHelper::applyWholeMinValidation($kpmSheet, $intCol, 2, $maxKpmRow, 0, true, DataValidation::STYLE_STOP, 'Angka Bulat Non-Negatif', 'Isi angka bulat >= 0.');
        }
        MasterExcelHelper::protectSheetAndUnlockInput($kpmSheet, count(self::KPM_COLUMNS), 2, $maxKpmRow, ['A', 'Z', 'AA', 'AB', 'AC', 'AD', 'AE', 'AF', 'AG']);

        // Validasi & Dropdown Terkunci Sheet 2 (Rincian Sub Kategori)
        MasterExcelHelper::applyListValidation(
            $rincianSheet,
            'B',
            2,
            $maxRincianRow,
            MasterExcelHelper::sheetRangeFormula('Daftar KPM', 'B', 2, $maxKpmRow),
            false,
            DataValidation::STYLE_WARNING,
            'Nama Kelompok / Satuan',
            'Pilih nama kelompok sesuai baris pada Sheet 1 (Daftar KPM).'
        );
        MasterExcelHelper::applyListValidation(
            $rincianSheet,
            'C',
            2,
            $maxRincianRow,
            MasterExcelHelper::sheetRangeFormula('_Referensi', 'D', 2, count(self::VALID_SUB_KATEGORI) + 1),
            false,
            DataValidation::STYLE_STOP,
            'Sub Kategori Wajib dari Dropdown',
            'Pilih Sub Kategori (misal Kelas 1..6, Pelajar, Balita, Pendukung) dari dropdown.'
        );
        MasterExcelHelper::applyListValidation(
            $rincianSheet,
            'D',
            2,
            $maxRincianRow,
            '"' . implode(',', self::VALID_JENIS_PORSI) . '"',
            false,
            DataValidation::STYLE_STOP,
            'Jenis Porsi Wajib Valid',
            'Pilih Porsi Kecil atau Porsi Besar dari dropdown (terisi otomatis saat Sub Kategori dipilih).'
        );
        MasterExcelHelper::applyListValidation(
            $rincianSheet,
            'E',
            2,
            $maxRincianRow,
            MasterExcelHelper::sheetRangeFormula('_Referensi', 'F', 2, count(self::VALID_BATAS_MAKAN) + 1),
            true,
            DataValidation::STYLE_WARNING,
            'Waktu Batas Makan (HH:MM)',
            'Pilih waktu batas makan dari daftar atau ketik format HH:MM (contoh 11:00).'
        );
        MasterExcelHelper::applyWholeMinValidation($rincianSheet, 'F', 2, $maxRincianRow, 0, false, DataValidation::STYLE_STOP, 'Jumlah Laki-Laki', 'Isi angka bulat >= 0.');
        MasterExcelHelper::applyWholeMinValidation($rincianSheet, 'G', 2, $maxRincianRow, 0, false, DataValidation::STYLE_STOP, 'Jumlah Perempuan', 'Isi angka bulat >= 0.');
        MasterExcelHelper::protectSheetAndUnlockInput($rincianSheet, count(self::RINCIAN_COLUMNS), 2, $maxRincianRow, ['A', 'H']);

        // Validasi & Dropdown Terkunci Sheet 3 (Rincian Alergi — Bebas Teks Mentah JSON!)
        MasterExcelHelper::applyListValidation(
            $alergiSheet,
            'B',
            2,
            $maxAlergiRow,
            MasterExcelHelper::sheetRangeFormula('Daftar KPM', 'B', 2, $maxKpmRow),
            false,
            DataValidation::STYLE_WARNING,
            'Nama Kelompok / Satuan',
            'Pilih nama kelompok sesuai baris pada Sheet 1 (Daftar KPM).'
        );
        MasterExcelHelper::applyListValidation(
            $alergiSheet,
            'C',
            2,
            $maxAlergiRow,
            MasterExcelHelper::sheetRangeFormula('_Referensi', 'G', 2, count(self::COMMON_ALLERGENS) + 1),
            false,
            DataValidation::STYLE_WARNING,
            'Jenis Alergi / Pantangan',
            'Pilih jenis alergi umum dari dropdown atau ketik bahan pemicu alergi spesifik.'
        );
        MasterExcelHelper::applyWholeMinValidation($alergiSheet, 'D', 2, $maxAlergiRow, 0, false, DataValidation::STYLE_STOP, 'Alergi Porsi Kecil', 'Isi jumlah penerima alergi Porsi Kecil (angka >= 0).');
        MasterExcelHelper::applyWholeMinValidation($alergiSheet, 'E', 2, $maxAlergiRow, 0, false, DataValidation::STYLE_STOP, 'Alergi Porsi Besar', 'Isi jumlah penerima alergi Porsi Besar (angka >= 0).');
        MasterExcelHelper::protectSheetAndUnlockInput($alergiSheet, count(self::ALERGI_COLUMNS), 2, $maxAlergiRow, ['A', 'F']);

        $unitLabel = $unitSppg ? "{$unitSppg->nama} ({$unitSppg->id_sppg})" : 'Unit SPPG';
        MasterExcelHelper::buildGuideSheet($spreadsheet, "Panduan Import & Export Daftar KPM - {$unitLabel}", [
            ['Perhitungan Otomatis di Excel', 'Kolom No, Alergi Porsi Kecil/Besar, Ringkasan Alergi, Total L/P, Total Porsi Kecil/Besar, Total Penerima (Sheet 1), serta Jenis Porsi & Total per baris (Sheet 2 & 3) terhitung otomatis saat pengisian.'],
            ['Header & Dropdown Terkunci', 'Judul kolom baris 1 dan seluruh kolom hasil perhitungan otomatis dikunci. Kategori, Kepemilikan, Tipe Identitas, Status, Provinsi, Bank, Sub Kategori, dan Jenis Porsi wajib dipilih dari dropdown.'],
            ['Sheet 1 (Daftar KPM)', 'Berisi profil lengkap kelompok: identitas satuan, kontak Kepala & PIC, wilayah, GPS, rekening bank, jumlah kader, dan rekap jumlah otomatis.'],
            ['Sheet 2 (Rincian Sub Kategori)', 'Isi Laki-laki & Perempuan per Sub Kategori/Kelas & batas waktu makan. Jenis Porsi langsung terisi otomatis saat Sub Kategori dipilih, dan langsung menjumlahkan Total ke Sheet 1.'],
            ['Sheet 3 (Rincian Alergi - Tanpa JSON)', 'Isi rincian jenis alergi per satuan secara terstruktur (1 baris per jenis alergi beserta jumlah Porsi Kecil & Porsi Besar). Jumlah & ringkasan langsung terhitung di Sheet 1 tanpa teks mentah/JSON.'],
            ['Sinkronisasi & Kunci Upsert', 'Pencocokan data saat Perbarui (Upsert) menggunakan "Nama Kelompok / Satuan" dalam Unit SPPG aktif.'],
        ]);

        $spreadsheet->setActiveSheetIndex(0);

        return $spreadsheet;
    }

    /**
     * @return array{created: int, updated: int, skipped: int, total: int, rincian_count: int, alergi_count: int}
     */
    public function importFromPath(
        string $filePath,
        int $unitSppgId,
        int $actorId,
        ?string $effectiveDate = null,
        string $mode = 'upsert',
        ?string $alasan = null,
        bool $dryRun = false
    ): array {
        $spreadsheet = MasterExcelHelper::loadReadOnly($filePath);
        $kpmSheet = $spreadsheet->getSheetByName('Daftar KPM') ?: $spreadsheet->getSheet(0);
        $kpmRows = MasterExcelHelper::parseSheetRows($kpmSheet, self::KPM_HEADER_MAP);

        if (empty($kpmRows)) {
            throw new \InvalidArgumentException('Tidak ada baris data KPM yang dapat diimpor dari file Excel.');
        }

        $rincianByGroup = [];
        $rincianTotalRows = 0;
        if ($rincianSheet = $spreadsheet->getSheetByName('Rincian Sub Kategori')) {
            try {
                $rincianRows = MasterExcelHelper::parseSheetRows($rincianSheet, self::RINCIAN_HEADER_MAP);
                foreach ($rincianRows as $rRow) {
                    $groupKey = strtolower(trim((string) ($rRow['nama_kelompok'] ?? '')));
                    if ($groupKey !== '') {
                        $rincianByGroup[$groupKey][] = $rRow;
                        $rincianTotalRows++;
                    }
                }
            } catch (\InvalidArgumentException) {
                $rincianByGroup = [];
            }
        }

        $alergiByGroup = [];
        $alergiTotalRows = 0;
        if ($alergiSheet = $spreadsheet->getSheetByName('Rincian Alergi')) {
            try {
                $alergiRows = MasterExcelHelper::parseSheetRows($alergiSheet, self::ALERGI_HEADER_MAP);
                foreach ($alergiRows as $aRow) {
                    $groupKey = strtolower(trim((string) ($aRow['nama_kelompok'] ?? '')));
                    $jenis = trim((string) ($aRow['jenis_alergi'] ?? ''));
                    if ($groupKey !== '' && $jenis !== '') {
                        $alergiByGroup[$groupKey][] = [
                            'jenis_alergi' => $jenis,
                            'porsi_kecil' => MasterExcelHelper::parseIntValue($aRow['porsi_kecil'] ?? 0),
                            'porsi_besar' => MasterExcelHelper::parseIntValue($aRow['porsi_besar'] ?? 0),
                        ];
                        $alergiTotalRows++;
                    }
                }
            } catch (\InvalidArgumentException) {
                $alergiByGroup = [];
            }
        }

        $dateStr = MasterHistoryService::normalizeDate($effectiveDate);
        $reason = trim((string) $alasan) ?: 'Import data KPM dari Excel';

        $existingByKey = KelompokPenerimaManfaat::withTrashed()
            ->where('unit_sppg_id', $unitSppgId)
            ->get()
            ->keyBy(fn ($k) => strtolower(trim((string) $k->nama_kelompok)));

        $errors = [];
        $prepared = [];
        $seenGroups = [];
        $created = 0;
        $updated = 0;
        $skipped = 0;

        foreach ($kpmRows as $row) {
            $namaKelompok = trim((string) ($row['nama_kelompok'] ?? ''));
            $kategoriRaw = trim((string) ($row['kategori'] ?? ''));
            $rowNum = (int) ($row['_row_number'] ?? 0);

            if ($namaKelompok === '' || $kategoriRaw === '') {
                $errors[] = "Baris {$rowNum}: Nama Kelompok / Satuan dan Kategori wajib diisi.";
                continue;
            }

            $kategori = $this->matchExactOption($kategoriRaw, self::VALID_KATEGORI);
            if ($kategori === null) {
                $errors[] = "Baris {$rowNum}: Kategori \"{$kategoriRaw}\" tidak valid. Pilih dari dropdown Kategori.";
                continue;
            }

            $kepemilikanRaw = trim((string) ($row['jenis_kepemilikan'] ?? ''));
            $kepemilikan = $kepemilikanRaw !== '' ? $this->matchExactOption($kepemilikanRaw, self::VALID_KEPEMILIKAN) : 'Negeri';
            if ($kepemilikan === null) {
                $errors[] = "Baris {$rowNum}: Jenis Kepemilikan \"{$kepemilikanRaw}\" tidak valid. Pilih Negeri atau Swasta.";
                continue;
            }

            $tipeIdRaw = trim((string) ($row['tipe_identitas'] ?? ''));
            $tipeId = $tipeIdRaw !== '' ? $this->matchExactOption($tipeIdRaw, self::VALID_TIPE_IDENTITAS) : 'NPSN';
            if ($tipeId === null) {
                $errors[] = "Baris {$rowNum}: Tipe Identitas \"{$tipeIdRaw}\" tidak valid.";
                continue;
            }

            $provinsiRaw = trim((string) ($row['provinsi'] ?? ''));
            $provinsi = ($provinsiRaw === '' || $provinsiRaw === '-') ? '-' : $this->matchProvince($provinsiRaw);
            if ($provinsi === null) {
                $errors[] = "Baris {$rowNum}: Provinsi \"{$provinsiRaw}\" tidak ditemukan dalam daftar Provinsi resmi.";
                continue;
            }

            $rowErrors = false;
            try {
                $emailKepalaValid = MasterExcelHelper::validateEmailValue($row['email_kepala'] ?? '', 'Email Kepala', $rowNum, true);
            } catch (\InvalidArgumentException $e) {
                $errors[] = $e->getMessage();
                $rowErrors = true;
                $emailKepalaValid = '';
            }
            try {
                $emailPicValid = MasterExcelHelper::validateEmailValue($row['email_pic'] ?? '', 'Email PIC', $rowNum, true);
            } catch (\InvalidArgumentException $e) {
                $errors[] = $e->getMessage();
                $rowErrors = true;
                $emailPicValid = '';
            }
            if ($rowErrors) {
                continue;
            }

            $groupKey = strtolower($namaKelompok);
            $rincianItems = $rincianByGroup[$groupKey] ?? [];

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
                $jenisPorsi = $this->matchExactOption((string) ($rItem['jenis_porsi'] ?? ''), self::VALID_JENIS_PORSI)
                    ?? KelompokPenerimaManfaatController::determineJenisPorsi($subKat, $kategori);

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
                    'waktu_batas_makan' => $this->normalizeTimeText((string) ($rItem['waktu_batas_makan'] ?? '11:00')),
                    'jumlah_laki_laki' => $l,
                    'jumlah_perempuan' => $p,
                    'total' => $tot,
                ];
            }

            $alergiRowsGroup = $alergiByGroup[$groupKey] ?? [];
            $structuredAlergi = !empty($alergiRowsGroup)
                ? $this->mergeAlergiItems($alergiRowsGroup)
                : self::parseHumanOrLegacyAlergiText((string) ($row['ringkasan_alergi'] ?? ''));

            $sumAlergiPK = array_sum(array_map(fn ($item) => (int) ($item['porsi_kecil'] ?? 0), $structuredAlergi));
            $sumAlergiPB = array_sum(array_map(fn ($item) => (int) ($item['porsi_besar'] ?? 0), $structuredAlergi));

            $finalAlergiPK = $sumAlergiPK > 0 ? $sumAlergiPK : MasterExcelHelper::parseIntValue($row['alergi_porsi_kecil'] ?? 0);
            $finalAlergiPB = $sumAlergiPB > 0 ? $sumAlergiPB : MasterExcelHelper::parseIntValue($row['alergi_porsi_besar'] ?? 0);

            $bankRaw = trim((string) ($row['nama_bank'] ?? ''));
            $namaBank = $bankRaw !== '' ? ($this->matchExactOption($bankRaw, MasterExcelHelper::VALID_BANKS_WITH_OTHER) ?? $bankRaw) : null;

            $existing = $existingByKey->get($groupKey);
            $isExistingActive = ($existing !== null && !$existing->trashed()) || isset($seenGroups[$groupKey]);
            $isRestoreOrUpdate = ($existing !== null) || isset($seenGroups[$groupKey]);

            if ($isExistingActive && $mode === 'create_only') {
                $skipped++;
                continue;
            }
            if ($isRestoreOrUpdate) {
                $updated++;
            } else {
                $seenGroups[$groupKey] = true;
                $created++;
            }

            $prepared[] = [
                'group_key' => $groupKey,
                'payload' => [
                    'unit_sppg_id' => $unitSppgId,
                    'nama_kelompok' => $namaKelompok,
                    'is_aktif' => MasterExcelHelper::parseBooleanLabel($row['status_aktif'] ?? 'Aktif', true),
                    'kategori' => $kategori,
                    'jenis_kepemilikan' => $kepemilikan,
                    'tipe_identitas' => $tipeId,
                    'kode_identitas' => trim((string) ($row['kode_identitas'] ?? '')) ?: '-',
                    'nama_kepala' => trim((string) ($row['nama_kepala'] ?? '')) ?: '-',
                    'email_kepala' => $emailKepalaValid,
                    'telepon_kepala' => $this->normalizePhone((string) ($row['telepon_kepala'] ?? ''), '628000000000'),
                    'nama_pic' => trim((string) ($row['nama_pic'] ?? '')) ?: '-',
                    'email_pic' => $emailPicValid,
                    'telepon_pic' => $this->normalizePhone((string) ($row['telepon_pic'] ?? ''), '628000000000'),
                    'provinsi' => $provinsi,
                    'kabupaten' => trim((string) ($row['kabupaten'] ?? '')) ?: '-',
                    'kecamatan' => trim((string) ($row['kecamatan'] ?? '')) ?: '-',
                    'desa_kelurahan' => trim((string) ($row['desa_kelurahan'] ?? '')) ?: '-',
                    'kode_pos' => trim((string) ($row['kode_pos'] ?? '')) ?: '00000',
                    'alamat_lengkap' => trim((string) ($row['alamat_lengkap'] ?? '')) ?: '-',
                    'latitude' => MasterExcelHelper::parseFloatValue($row['latitude'] ?? 0, 0.0),
                    'longitude' => MasterExcelHelper::parseFloatValue($row['longitude'] ?? 0, 0.0),
                    'nama_bank' => $namaBank,
                    'nomor_rekening' => ($norek = trim((string) ($row['nomor_rekening'] ?? ''))) !== '' ? $norek : null,
                    'nama_pemilik_rekening' => ($pemrek = trim((string) ($row['nama_pemilik_rekening'] ?? ''))) !== '' ? $pemrek : null,
                    'jumlah_kader' => $kategori === 'Posyandu' ? MasterExcelHelper::parseIntValue($row['jumlah_kader'] ?? 0) : 0,
                    'total_laki_laki' => $totalL,
                    'total_perempuan' => $totalP,
                    'total_porsi_kecil' => $totalKecil,
                    'total_porsi_besar' => $totalBesar,
                    'total_penerima' => $totalL + $totalP,
                    'alergi_porsi_kecil' => $finalAlergiPK,
                    'alergi_porsi_besar' => $finalAlergiPB,
                    'keterangan_alergi' => $structuredAlergi,
                ],
                'rincian' => $preparedRincian,
            ];
        }

        if (!empty($errors)) {
            throw new \InvalidArgumentException(MasterExcelHelper::formatValidationErrors($errors));
        }

        if ($dryRun) {
            return [
                'created' => $created,
                'updated' => $updated,
                'skipped' => $skipped,
                'total' => count($kpmRows),
                'rincian_count' => $rincianTotalRows,
                'alergi_count' => $alergiTotalRows,
            ];
        }

        DB::transaction(function () use ($prepared, $unitSppgId, $actorId, $dateStr, $reason) {
            foreach ($prepared as $item) {
                $groupKey = $item['group_key'];
                $payload = $item['payload'];
                $preparedRincian = $item['rincian'];

                $existing = KelompokPenerimaManfaat::withTrashed()
                    ->where('unit_sppg_id', $unitSppgId)
                    ->whereRaw('LOWER(nama_kelompok) = ?', [$groupKey])
                    ->first();

                if ($existing) {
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
                } else {
                    $kelompok = KelompokPenerimaManfaat::create($payload);
                    foreach ($preparedRincian as $rData) {
                        RincianPenerimaManfaat::create(array_merge($rData, [
                            'kelompok_penerima_manfaat_id' => $kelompok->id,
                        ]));
                    }
                    MasterHistoryService::recordKpmVersion($kelompok->fresh(['rincian']), $dateStr, 'versioned', $reason, $actorId);
                }
            }

            KelompokPenerimaManfaat::clearUnitCache($unitSppgId);
        });

        return [
            'created' => $created,
            'updated' => $updated,
            'skipped' => $skipped,
            'total' => count($kpmRows),
            'rincian_count' => $rincianTotalRows,
            'alergi_count' => $alergiTotalRows,
        ];
    }

    /**
     * Normalisasi data `keterangan_alergi` ke format array terstruktur seragam tanpa JSON mentah.
     *
     * @return array<int, array{jenis_alergi: string, porsi_kecil: int, porsi_besar: int}>
     */
    public static function normalizeStructuredAlergi(mixed $raw): array
    {
        if (is_string($raw)) {
            return self::parseHumanOrLegacyAlergiText($raw);
        }
        if (!is_array($raw)) {
            return [];
        }

        $items = [];
        foreach ($raw as $entry) {
            if (is_array($entry)) {
                $jenis = trim((string) ($entry['jenis_alergi'] ?? $entry['keterangan'] ?? ''));
                if ($jenis === '') {
                    continue;
                }
                $items[] = [
                    'jenis_alergi' => $jenis,
                    'porsi_kecil' => max(0, (int) ($entry['porsi_kecil'] ?? 0)),
                    'porsi_besar' => max(0, (int) ($entry['porsi_besar'] ?? 0)),
                ];
            } elseif (is_string($entry) && trim($entry) !== '') {
                $items[] = [
                    'jenis_alergi' => trim($entry),
                    'porsi_kecil' => 0,
                    'porsi_besar' => 0,
                ];
            }
        }

        return $items;
    }

    /**
     * Render ringkasan alergi yang ramah dibaca manusia untuk Sheet 1 (bukan JSON).
     *
     * @param  array<int, array{jenis_alergi: string, porsi_kecil: int, porsi_besar: int}>  $items
     */
    public static function formatAlergiHumanSummary(array $items): string
    {
        if (empty($items)) {
            return '';
        }

        $parts = [];
        foreach ($items as $item) {
            $jenis = trim((string) ($item['jenis_alergi'] ?? ''));
            if ($jenis === '') {
                continue;
            }
            $pk = (int) ($item['porsi_kecil'] ?? 0);
            $pb = (int) ($item['porsi_besar'] ?? 0);
            $parts[] = ($pk > 0 || $pb > 0)
                ? "{$jenis} (PK: {$pk}, PB: {$pb})"
                : $jenis;
        }

        return implode('; ', $parts);
    }

    /**
     * Parse teks ringkasan ramah manusia ("Telur (PK: 1, PB: 2); Udang"), teks biasa, atau format lama.
     *
     * @return array<int, array{jenis_alergi: string, porsi_kecil: int, porsi_besar: int}>
     */
    public static function parseHumanOrLegacyAlergiText(string $raw): array
    {
        $trimmed = trim($raw);
        if ($trimmed === '' || $trimmed === '-') {
            return [];
        }

        if (str_starts_with($trimmed, '[') || str_starts_with($trimmed, '{')) {
            $decoded = json_decode($trimmed, true);
            if (is_array($decoded)) {
                return self::normalizeStructuredAlergi(isset($decoded[0]) ? $decoded : [$decoded]);
            }
        }

        $segments = preg_split('/[;\r\n]+/', $trimmed) ?: [];
        $parsed = [];
        foreach ($segments as $seg) {
            $seg = trim($seg);
            if ($seg === '') {
                continue;
            }
            if (preg_match('/^(.+?)\s*\(\s*PK\s*:\s*(\d+)\s*,\s*PB\s*:\s*(\d+)\s*\)$/i', $seg, $m)) {
                $parsed[] = [
                    'jenis_alergi' => trim($m[1]),
                    'porsi_kecil' => max(0, (int) $m[2]),
                    'porsi_besar' => max(0, (int) $m[3]),
                ];
            } else {
                $parsed[] = [
                    'jenis_alergi' => $seg,
                    'porsi_kecil' => 0,
                    'porsi_besar' => 0,
                ];
            }
        }

        return $parsed;
    }

    /**
     * @param  array<int, array{jenis_alergi: string, porsi_kecil: int, porsi_besar: int}>  $items
     * @return array<int, array{jenis_alergi: string, porsi_kecil: int, porsi_besar: int}>
     */
    private function mergeAlergiItems(array $items): array
    {
        $merged = [];
        foreach ($items as $item) {
            $jenis = trim((string) ($item['jenis_alergi'] ?? ''));
            if ($jenis === '') {
                continue;
            }
            $key = strtolower($jenis);
            if (!isset($merged[$key])) {
                $merged[$key] = [
                    'jenis_alergi' => $jenis,
                    'porsi_kecil' => 0,
                    'porsi_besar' => 0,
                ];
            }
            $merged[$key]['porsi_kecil'] += max(0, (int) ($item['porsi_kecil'] ?? 0));
            $merged[$key]['porsi_besar'] += max(0, (int) ($item['porsi_besar'] ?? 0));
        }

        return array_values($merged);
    }

    private function matchExactOption(string $raw, array $options): ?string
    {
        $clean = trim(preg_replace('/\s+/', ' ', $raw) ?? '');
        if ($clean === '') {
            return null;
        }
        foreach ($options as $opt) {
            if (strcasecmp($clean, $opt) === 0) {
                return $opt;
            }
        }

        return null;
    }

    private function matchProvince(string $raw): ?string
    {
        $clean = trim(preg_replace('/\s+/', ' ', $raw) ?? '');
        if ($clean === '') {
            return null;
        }
        foreach (MasterExcelHelper::VALID_PROVINCES as $prov) {
            if (strcasecmp($clean, $prov) === 0) {
                return $prov;
            }
        }
        $aliases = [
            'd.i. yogyakarta' => 'DI Yogyakarta',
            'daerah istimewa yogyakarta' => 'DI Yogyakarta',
            'yogyakarta' => 'DI Yogyakarta',
            'dki jakarta' => 'DKI Jakarta',
            'jakarta' => 'DKI Jakarta',
            'kep. riau' => 'Kepulauan Riau',
            'kep. bangka belitung' => 'Kepulauan Bangka Belitung',
            'bangka belitung' => 'Kepulauan Bangka Belitung',
            'nanggroe aceh darussalam' => 'Aceh',
        ];

        return $aliases[strtolower($clean)] ?? null;
    }

    private function normalizePhone(string $raw, string $fallback): string
    {
        $digits = preg_replace('/\D/', '', trim($raw)) ?? '';
        if ($digits === '') {
            return $fallback;
        }
        if (str_starts_with($digits, '0')) {
            return '62' . substr($digits, 1);
        }
        if (!str_starts_with($digits, '62')) {
            return '62' . $digits;
        }

        return $digits;
    }

    private function normalizeTimeText(string $raw): string
    {
        $clean = trim($raw);
        if (preg_match('/^(\d{1,2})[:.](\d{2})/', $clean, $m)) {
            $h = str_pad((string) min(23, (int) $m[1]), 2, '0', STR_PAD_LEFT);
            $i = str_pad((string) min(59, (int) $m[2]), 2, '0', STR_PAD_LEFT);

            return "{$h}:{$i}";
        }

        return '11:00';
    }
}
