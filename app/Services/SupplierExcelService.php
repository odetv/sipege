<?php

namespace App\Services;

use App\Models\Supplier;
use App\Models\UnitSppg;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Style\Protection;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class SupplierExcelService
{
    public const VALID_JENIS_SUPPLIER = [
        'KDMP',
        'Koperasi',
        'Bumdes',
        'Bumdesma',
        'UMKM',
        'UD',
        'CV',
        'PT',
        'Lainnya',
    ];

    public const VALID_JENIS_USAHA = [
        'Badan Usaha',
        'Perorangan',
    ];

    public const VALID_BANKS = [
        'BNI',
        'BRI',
        'BCA',
        'Mandiri',
        'BSI',
        'BTN',
        'BPD',
        'BPD Bali',
        'CIMB Niaga',
        'Danamon',
        'Permata',
    ];

    public const VALID_PROVINCES = [
        'Aceh',
        'Sumatera Utara',
        'Sumatera Barat',
        'Riau',
        'Kepulauan Riau',
        'Jambi',
        'Sumatera Selatan',
        'Kepulauan Bangka Belitung',
        'Bengkulu',
        'Lampung',
        'DKI Jakarta',
        'Banten',
        'Jawa Barat',
        'Jawa Tengah',
        'DI Yogyakarta',
        'Jawa Timur',
        'Bali',
        'Nusa Tenggara Barat',
        'Nusa Tenggara Timur',
        'Kalimantan Barat',
        'Kalimantan Tengah',
        'Kalimantan Selatan',
        'Kalimantan Timur',
        'Kalimantan Utara',
        'Sulawesi Utara',
        'Gorontalo',
        'Sulawesi Tengah',
        'Sulawesi Barat',
        'Sulawesi Selatan',
        'Sulawesi Tenggara',
        'Maluku',
        'Maluku Utara',
        'Papua',
        'Papua Barat',
        'Papua Barat Daya',
        'Papua Tengah',
        'Papua Pegunungan',
        'Papua Selatan',
    ];

    private const SHEET_PASSWORD = 'SIPEGE-SUPPLIER-2026';

    /**
     * Header pakem sesuai struktur database/data/data-supplier.xlsx (Sheet Detail).
     *
     * @var array<int, array{key: string, label: string, width: int, text?: bool}>
     */
    public const DETAIL_COLUMNS = [
        ['key' => 'no', 'label' => 'No', 'width' => 6],
        ['key' => 'jenis_supplier', 'label' => 'Jenis Supplier (KDMP/Koperasi/Bumdes/Bumdesma/UMKM/UD/CV/PT/Lainnya)', 'width' => 24],
        ['key' => 'jenis_usaha', 'label' => 'Jenis Usaha', 'width' => 16],
        ['key' => 'nib', 'label' => 'NIB', 'width' => 22, 'text' => true],
        ['key' => 'nama_sesuai_nib', 'label' => 'Nama sesuai NIB', 'width' => 28],
        ['key' => 'npwp', 'label' => 'NPWP', 'width' => 22, 'text' => true],
        ['key' => 'nama_usaha', 'label' => 'Nama Dagang Toko/Usaha Supplier', 'width' => 30],
        ['key' => 'nama_pemilik', 'label' => 'Nama Pemilik Usaha', 'width' => 26],
        ['key' => 'nik_pemilik', 'label' => 'NIK Pemilik Usaha', 'width' => 20, 'text' => true],
        ['key' => 'no_telp', 'label' => 'No. Telp', 'width' => 18, 'text' => true],
        ['key' => 'komoditas', 'label' => 'Komoditas Bahan Yang Disediakan Supplier', 'width' => 34],
        ['key' => 'provinsi', 'label' => 'Provinsi', 'width' => 22],
        ['key' => 'kabupaten', 'label' => 'Kabupaten', 'width' => 18],
        ['key' => 'kecamatan', 'label' => 'Kecamatan', 'width' => 18],
        ['key' => 'kelurahan', 'label' => 'Kelurahan', 'width' => 18],
        ['key' => 'alamat_lengkap', 'label' => 'Alamat Lengkap', 'width' => 42],
        ['key' => 'kode_pos', 'label' => 'Kode Pos', 'width' => 12, 'text' => true],
        ['key' => 'nama_bank', 'label' => 'Bank Jenis Rekening', 'width' => 18],
        ['key' => 'nomor_rekening', 'label' => 'Nomor Rekening', 'width' => 22, 'text' => true],
        ['key' => 'nama_pemilik_rekening', 'label' => 'Nama Pemilik Rekening', 'width' => 26],
    ];

    /**
     * Bangun workbook Template Excel Pakem sesuai struktur data-supplier.xlsx (kosong tanpa contoh)
     * dengan header terkunci, dropdown terkunci, dan validasi ketat di setiap sel.
     */
    public function buildTemplateSpreadsheet(?UnitSppg $unitSppg = null): Spreadsheet
    {
        $spreadsheet = new Spreadsheet();
        $spreadsheet->getProperties()
            ->setCreator('SIPEGE - Sistem Pengelolaan SPPG')
            ->setTitle('Template Import Data Supplier SPPG');

        $detailSheet = $spreadsheet->getActiveSheet();
        $detailSheet->setTitle('Detail');

        $headers = array_column(self::DETAIL_COLUMNS, 'label');
        $this->writeHeaderRow($detailSheet, $headers, '1E3A8A');

        $maxInputRow = 300;
        $lastCol = Coordinate::stringFromColumnIndex(count(self::DETAIL_COLUMNS));
        $detailSheet->getStyle("A2:{$lastCol}{$maxInputRow}")->applyFromArray([
            'alignment' => [
                'vertical' => Alignment::VERTICAL_CENTER,
                'wrapText' => true,
            ],
            'borders' => [
                'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'E2E8F0']],
            ],
        ]);
        $detailSheet->getStyle("A2:A{$maxInputRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        // Sheet Referensi (tersembunyi & terkunci) untuk dropdown Provinsi agar tidak melebihi batas 255 karakter Excel
        $refSheet = $spreadsheet->createSheet();
        $refSheet->setTitle('Referensi');
        $this->buildReferenceSheet($refSheet);

        // Sheet Panduan Pengisian (terkunci)
        $guideSheet = $spreadsheet->createSheet();
        $guideSheet->setTitle('Panduan Pengisian');
        $this->buildGuideSheet($guideSheet, $unitSppg);

        // Terapkan format kolom, validasi ketat setiap sel (STYLE_STOP), dan kunci header A1:T1
        $this->applyDetailSheetPolish($detailSheet, self::DETAIL_COLUMNS, 2, $maxInputRow, true);
        $this->lockHeaderAndUnlockInputArea($detailSheet, count(self::DETAIL_COLUMNS), 2, $maxInputRow);

        $spreadsheet->setActiveSheetIndex(0);

        return $spreadsheet;
    }

    /**
     * Bangun workbook Export Data Supplier SPPG dengan pakem Detail + Ringkasan.
     */
    public function buildExportSpreadsheet(Collection $suppliers, ?UnitSppg $unitSppg = null): Spreadsheet
    {
        $spreadsheet = new Spreadsheet();
        $spreadsheet->getProperties()
            ->setCreator('SIPEGE - Sistem Pengelolaan SPPG')
            ->setTitle('Data Supplier ' . ($unitSppg?->nama ?? 'SPPG'));

        $columns = array_merge(self::DETAIL_COLUMNS, [
            ['key' => 'status_aktif', 'label' => 'Status Aktif', 'width' => 14],
        ]);

        $detailSheet = $spreadsheet->getActiveSheet();
        $detailSheet->setTitle('Detail');
        $this->writeHeaderRow($detailSheet, array_column($columns, 'label'), '0F766E');

        $rows = [];
        $idx = 1;
        foreach ($suppliers as $sup) {
            $komList = is_array($sup->komoditas)
                ? array_values(array_filter(array_map(fn ($v) => trim((string) $v), $sup->komoditas)))
                : [];
            $komText = implode('; ', $komList);

            $phone = preg_replace('/\D/', '', (string) ($sup->no_telp ?? ''));
            if (str_starts_with($phone, '62')) {
                $phone = '0' . substr($phone, 2);
            }

            $rows[] = [
                'no' => $idx++,
                'jenis_supplier' => (string) ($sup->jenis_supplier ?: 'UMKM'),
                'jenis_usaha' => (string) ($sup->jenis_usaha ?: ''),
                'nib' => (string) ($sup->nib ?? ''),
                'nama_sesuai_nib' => (string) ($sup->nama_sesuai_nib ?? ''),
                'npwp' => (string) ($sup->npwp ?? ''),
                'nama_usaha' => (string) ($sup->nama_usaha ?? ''),
                'nama_pemilik' => (string) ($sup->nama_pemilik ?? ''),
                'nik_pemilik' => (string) ($sup->nik_pemilik ?? ''),
                'no_telp' => $phone,
                'komoditas' => $komText,
                'provinsi' => (string) ($sup->provinsi ?? ''),
                'kabupaten' => (string) ($sup->kabupaten ?? ''),
                'kecamatan' => (string) ($sup->kecamatan ?? ''),
                'kelurahan' => (string) ($sup->kelurahan ?? ''),
                'alamat_lengkap' => (string) ($sup->alamat_lengkap ?? ''),
                'kode_pos' => (string) ($sup->kode_pos ?? ''),
                'nama_bank' => (string) ($sup->nama_bank ?? ''),
                'nomor_rekening' => (string) ($sup->nomor_rekening ?? ''),
                'nama_pemilik_rekening' => (string) ($sup->nama_pemilik_rekening ?? ''),
                'status_aktif' => ($sup->is_aktif === false || $sup->is_aktif === 0) ? 'Nonaktif' : 'Aktif',
            ];
        }

        if (!empty($rows)) {
            $this->writeDetailRows($detailSheet, $columns, $rows, 2);
        }

        $refSheet = $spreadsheet->createSheet();
        $refSheet->setTitle('Referensi');
        $this->buildReferenceSheet($refSheet);

        $maxRow = max(100, count($rows) + 50);
        $this->applyDetailSheetPolish($detailSheet, $columns, 2, $maxRow, true);
        $this->lockHeaderAndUnlockInputArea($detailSheet, count($columns), 2, $maxRow);

        // Sheet Ringkasan (selaras dengan sheet Ringkasan pada data-supplier.xlsx)
        $summarySheet = $spreadsheet->createSheet();
        $summarySheet->setTitle('Ringkasan');
        $sppgTitle = strtoupper(trim((string) ($unitSppg?->nama ?: 'SPPG')));
        $summarySheet->setCellValue('A1', "SUPPLIER {$sppgTitle}");
        $summarySheet->mergeCells('A1:D1');
        $summarySheet->getStyle('A1')->applyFromArray([
            'font' => ['bold' => true, 'size' => 13, 'color' => ['rgb' => '0F172A']],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $summarySheet->getRowDimension(1)->setRowHeight(26);

        $sumHeaders = ['SUPPLIER', 'ITEM', 'NAMA', 'STATUS'];
        foreach ($sumHeaders as $i => $hLabel) {
            $colLetter = Coordinate::stringFromColumnIndex($i + 1);
            $summarySheet->setCellValue("{$colLetter}3", $hLabel);
        }
        $summarySheet->getStyle('A3:D3')->applyFromArray([
            'font' => ['bold' => true, 'size' => 11, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '0F766E']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'CBD5E1']]],
        ]);
        $summarySheet->getRowDimension(3)->setRowHeight(24);

        $rNum = 4;
        foreach ($rows as $row) {
            $summarySheet->setCellValueExplicit("A{$rNum}", $row['jenis_supplier'], DataType::TYPE_STRING);
            $summarySheet->setCellValueExplicit("B{$rNum}", $row['komoditas'], DataType::TYPE_STRING);
            $summarySheet->setCellValueExplicit("C{$rNum}", $row['nama_usaha'], DataType::TYPE_STRING);
            $summarySheet->setCellValueExplicit("D{$rNum}", $row['status_aktif'], DataType::TYPE_STRING);
            $summarySheet->getStyle("A{$rNum}:D{$rNum}")->applyFromArray([
                'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'E2E8F0']]],
                'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
            ]);
            $rNum++;
        }

        $summarySheet->getColumnDimension('A')->setWidth(16);
        $summarySheet->getColumnDimension('B')->setWidth(38);
        $summarySheet->getColumnDimension('C')->setWidth(34);
        $summarySheet->getColumnDimension('D')->setWidth(14);

        $spreadsheet->setActiveSheetIndex(0);

        return $spreadsheet;
    }

    /**
     * Parse dan validasi ketat file Excel (.xlsx / .xls) lalu import ke SPPG tertentu.
     *
     * @return array{created: int, updated: int, skipped: int, total_processed: int, details: array<int, string>}
     */
    public function importFromPath(
        string $filePath,
        int $unitId,
        ?int $userId = null,
        ?string $effectiveDate = null,
        string $mode = 'upsert',
        ?string $alasan = null,
        bool $dryRun = false
    ): array {
        $reader = IOFactory::createReaderForFile($filePath);
        if (method_exists($reader, 'setReadDataOnly')) {
            $reader->setReadDataOnly(true);
        }
        $spreadsheet = $reader->load($filePath);
        $sheet = $spreadsheet->getSheetByName('Detail')
            ?? $spreadsheet->getSheetByName('Sheet1')
            ?? $spreadsheet->getSheet(0);

        $highestRow = min(2000, (int) $sheet->getHighestDataRow());
        $highestColIdx = min(40, Coordinate::columnIndexFromString($sheet->getHighestDataColumn() ?: 'A'));

        if ($highestRow < 2) {
            throw new \InvalidArgumentException('File Excel kosong atau tidak memiliki baris data di bawah baris judul.');
        }

        $colMap = $this->detectHeaderColumns($sheet, $highestColIdx);
        if (!isset($colMap['nama_usaha'])) {
            throw new \InvalidArgumentException('Kolom wajib "Nama Dagang Toko/Usaha Supplier" tidak ditemukan pada baris pertama sheet.');
        }

        // Tahap 1: Parse & validasi semua baris sebelum menulis ke database
        $parsedRows = [];
        $validationErrors = [];
        $skipped = 0;

        for ($r = 2; $r <= $highestRow; $r++) {
            $rowValues = [];
            foreach ($colMap as $key => $cIdx) {
                $rowValues[$key] = $this->readRawCellDisplay($sheet, $cIdx, $r);
            }

            // Lewati baris yang seluruh kolomnya benar-benar kosong
            $nonEmpty = array_filter($rowValues, fn ($v) => $v !== '');
            if (empty($nonEmpty)) {
                $skipped++;
                continue;
            }

            $namaUsaha = $this->cleanText($rowValues['nama_usaha'] ?? '');
            $rowTag = $namaUsaha !== '' ? "Baris {$r} ({$namaUsaha})" : "Baris {$r}";

            if ($namaUsaha === '' || mb_strlen($namaUsaha) < 2) {
                $validationErrors[] = "{$rowTag}: Nama Dagang Toko/Usaha Supplier wajib diisi minimal 2 karakter.";
                continue;
            }

            $rawJenis = $this->cleanText($rowValues['jenis_supplier'] ?? '');
            $jenisSupplier = $this->matchExactValidOption($rawJenis, self::VALID_JENIS_SUPPLIER);
            if ($rawJenis === '') {
                $validationErrors[] = "{$rowTag}: Jenis Supplier wajib dipilih sesuai daftar dropdown (" . implode(', ', self::VALID_JENIS_SUPPLIER) . ").";
            } elseif ($jenisSupplier === null) {
                $validationErrors[] = "{$rowTag}: Jenis Supplier \"{$rawJenis}\" tidak valid. Gunakan pilihan dropdown: " . implode(', ', self::VALID_JENIS_SUPPLIER) . ".";
            }

            $rawJenisUsaha = $this->cleanText($rowValues['jenis_usaha'] ?? '');
            $jenisUsaha = $this->matchExactValidOption($rawJenisUsaha, self::VALID_JENIS_USAHA);
            if ($rawJenisUsaha === '') {
                $validationErrors[] = "{$rowTag}: Jenis Usaha wajib dipilih sesuai daftar dropdown (" . implode(', ', self::VALID_JENIS_USAHA) . ").";
            } elseif ($jenisUsaha === null) {
                $validationErrors[] = "{$rowTag}: Jenis Usaha \"{$rawJenisUsaha}\" tidak valid. Gunakan pilihan dropdown: " . implode(', ', self::VALID_JENIS_USAHA) . ".";
            }

            $nib = $this->validateDigitsOrEmpty($rowValues['nib'] ?? '', 10, 30, "{$rowTag}: NIB", $validationErrors);
            $namaSesuaiNib = $this->cleanText($rowValues['nama_sesuai_nib'] ?? '');
            $npwp = $this->validateDigitsOrEmpty($rowValues['npwp'] ?? '', 14, 20, "{$rowTag}: NPWP", $validationErrors);
            $namaPemilik = $this->cleanText($rowValues['nama_pemilik'] ?? '');
            $nikPemilik = $this->validateDigitsOrEmpty($rowValues['nik_pemilik'] ?? '', 16, 16, "{$rowTag}: NIK Pemilik Usaha", $validationErrors);
            if ($this->cleanText($rowValues['nik_pemilik'] ?? '') === '') {
                $validationErrors[] = "{$rowTag}: NIK Pemilik Usaha wajib diisi tepat 16 digit angka.";
            }
            $noTelp = $this->validatePhoneOrEmpty($rowValues['no_telp'] ?? '', $rowTag, $validationErrors);
            $komoditas = $this->parseKomoditas($rowValues['komoditas'] ?? '');

            $rawProvinsi = $this->cleanText($rowValues['provinsi'] ?? '');
            $provinsi = '';
            if ($rawProvinsi !== '') {
                $provMatch = $this->matchProvince($rawProvinsi);
                if ($provMatch === null) {
                    $validationErrors[] = "{$rowTag}: Provinsi \"{$rawProvinsi}\" tidak sesuai daftar Provinsi resmi Indonesia.";
                } else {
                    $provinsi = $provMatch;
                }
            }

            $kabupaten = $this->cleanText($rowValues['kabupaten'] ?? '');
            $kecamatan = $this->cleanText($rowValues['kecamatan'] ?? '');
            $kelurahan = $this->cleanText($rowValues['kelurahan'] ?? '');
            $alamatLengkap = $this->cleanText($rowValues['alamat_lengkap'] ?? '');
            $kodePos = $this->validateDigitsOrEmpty($rowValues['kode_pos'] ?? '', 5, 5, "{$rowTag}: Kode Pos", $validationErrors);

            $rawBank = $this->cleanText($rowValues['nama_bank'] ?? '');
            $namaBank = '';
            if ($rawBank !== '') {
                $bankMatch = $this->matchExactValidOption($rawBank, self::VALID_BANKS);
                if ($bankMatch === null) {
                    $validationErrors[] = "{$rowTag}: Bank Jenis Rekening \"{$rawBank}\" harus sesuai pilihan dropdown (" . implode(', ', self::VALID_BANKS) . ").";
                } else {
                    $namaBank = $bankMatch;
                }
            }

            $nomorRekening = $this->validateDigitsOrEmpty($rowValues['nomor_rekening'] ?? '', 6, 30, "{$rowTag}: Nomor Rekening", $validationErrors);
            $namaPemilikRekening = $this->cleanText($rowValues['nama_pemilik_rekening'] ?? '');

            $rawStatus = $this->cleanText($rowValues['is_aktif'] ?? '');
            $isAktif = null;
            if ($rawStatus !== '') {
                $isAktif = $this->parseStatusAktif($rawStatus);
                if ($isAktif === null) {
                    $validationErrors[] = "{$rowTag}: Status Aktif \"{$rawStatus}\" harus diisi \"Aktif\" atau \"Nonaktif\".";
                }
            }

            $parsedRows[] = [
                'jenis_supplier' => $jenisSupplier ?? 'UMKM',
                'jenis_usaha' => $jenisUsaha ?? 'Badan Usaha',
                'nama_usaha' => $namaUsaha,
                'nama_pemilik' => $namaPemilik,
                'nik_pemilik' => $nikPemilik,
                'no_telp' => $noTelp,
                'nib' => $nib,
                'nama_sesuai_nib' => $namaSesuaiNib,
                'npwp' => $npwp,
                'nama_bank' => $namaBank,
                'nomor_rekening' => $nomorRekening,
                'nama_pemilik_rekening' => $namaPemilikRekening,
                'komoditas' => $komoditas,
                'provinsi' => $provinsi,
                'kabupaten' => $kabupaten,
                'kecamatan' => $kecamatan,
                'kelurahan' => $kelurahan,
                'alamat_lengkap' => $alamatLengkap,
                'kode_pos' => $kodePos,
                'is_aktif' => $isAktif,
            ];
        }

        if (!empty($validationErrors)) {
            $preview = array_slice($validationErrors, 0, 5);
            $extra = count($validationErrors) > 5 ? ' (+' . (count($validationErrors) - 5) . ' kesalahan lainnya)' : '';
            throw new \InvalidArgumentException('Data Excel belum valid sehingga import dibatalkan: ' . implode(' | ', $preview) . $extra);
        }

        if ($dryRun) {
            $existingList = Supplier::where('unit_sppg_id', $unitId)->get();
            $simCreated = 0;
            $simUpdated = 0;
            $simSkipped = $skipped;
            $seenNames = [];

            foreach ($parsedRows as $row) {
                $normName = strtolower(trim(preg_replace('/\s+/', ' ', $row['nama_usaha'])));
                $existing = $this->findMatchingSupplier($existingList, $row['nama_usaha'], $row['nib']);
                $isMatch = $existing !== null || isset($seenNames[$normName]);

                if ($isMatch && $mode === 'create_only') {
                    $simSkipped++;
                    continue;
                }
                if ($isMatch) {
                    $simUpdated++;
                } else {
                    $seenNames[$normName] = true;
                    $simCreated++;
                }
            }

            return [
                'created' => $simCreated,
                'updated' => $simUpdated,
                'skipped' => $simSkipped,
                'total' => count($parsedRows),
                'total_processed' => $simCreated + $simUpdated,
                'details' => [],
            ];
        }

        $effective = MasterHistoryService::normalizeDate($effectiveDate);
        $alasanText = trim((string) $alasan) ?: 'Import / pembaruan data supplier via Excel';

        $created = 0;
        $updated = 0;
        $details = [];

        DB::transaction(function () use (
            $parsedRows,
            $unitId,
            $userId,
            $effective,
            $mode,
            $alasanText,
            &$created,
            &$updated,
            &$skipped,
            &$details
        ) {
            $existingList = Supplier::where('unit_sppg_id', $unitId)->get();

            foreach ($parsedRows as $row) {
                $existing = $this->findMatchingSupplier($existingList, $row['nama_usaha'], $row['nib']);

                if ($existing && $mode === 'create_only') {
                    $skipped++;
                    continue;
                }

                if ($existing) {
                    $payload = [
                        'jenis_supplier' => $row['jenis_supplier'] ?: $existing->jenis_supplier,
                        'nama_usaha' => $row['nama_usaha'],
                        'nama_pemilik' => $row['nama_pemilik'] !== '' ? $row['nama_pemilik'] : $existing->nama_pemilik,
                        'no_telp' => $row['no_telp'] !== '' ? $row['no_telp'] : $existing->no_telp,
                        'nib' => $row['nib'] !== '' ? $row['nib'] : $existing->nib,
                        'nama_sesuai_nib' => $row['nama_sesuai_nib'] !== '' ? $row['nama_sesuai_nib'] : $existing->nama_sesuai_nib,
                        'npwp' => $row['npwp'] !== '' ? $row['npwp'] : $existing->npwp,
                        'nama_bank' => $row['nama_bank'] !== '' ? $row['nama_bank'] : $existing->nama_bank,
                        'nomor_rekening' => $row['nomor_rekening'] !== '' ? $row['nomor_rekening'] : $existing->nomor_rekening,
                        'nama_pemilik_rekening' => $row['nama_pemilik_rekening'] !== '' ? $row['nama_pemilik_rekening'] : $existing->nama_pemilik_rekening,
                        'komoditas' => !empty($row['komoditas']) ? $row['komoditas'] : ($existing->komoditas ?? []),
                        'provinsi' => $row['provinsi'] !== '' ? $row['provinsi'] : $existing->provinsi,
                        'kabupaten' => $row['kabupaten'] !== '' ? $row['kabupaten'] : $existing->kabupaten,
                        'kecamatan' => $row['kecamatan'] !== '' ? $row['kecamatan'] : $existing->kecamatan,
                        'kelurahan' => $row['kelurahan'] !== '' ? $row['kelurahan'] : $existing->kelurahan,
                        'alamat_lengkap' => $row['alamat_lengkap'] !== '' ? $row['alamat_lengkap'] : $existing->alamat_lengkap,
                        'kode_pos' => $row['kode_pos'] !== '' ? $row['kode_pos'] : $existing->kode_pos,
                        'is_aktif' => $row['is_aktif'] ?? (bool) ($existing->is_aktif ?? true),
                    ];

                    $existing->update($payload);
                    MasterHistoryService::recordSupplierVersion(
                        $existing->fresh(),
                        $effective,
                        'versioned',
                        $alasanText,
                        $userId
                    );
                    $updated++;
                    $details[] = "Diperbarui: {$row['nama_usaha']}";
                } else {
                    $supplier = Supplier::create([
                        'unit_sppg_id' => $unitId,
                        'is_aktif' => $row['is_aktif'] ?? true,
                        'jenis_supplier' => $row['jenis_supplier'],
                        'nama_usaha' => $row['nama_usaha'],
                        'nama_pemilik' => $row['nama_pemilik'] !== '' ? $row['nama_pemilik'] : null,
                        'no_telp' => $row['no_telp'] !== '' ? $row['no_telp'] : null,
                        'nib' => $row['nib'] !== '' ? $row['nib'] : null,
                        'nama_sesuai_nib' => $row['nama_sesuai_nib'] !== '' ? $row['nama_sesuai_nib'] : null,
                        'npwp' => $row['npwp'] !== '' ? $row['npwp'] : null,
                        'nama_bank' => $row['nama_bank'] !== '' ? $row['nama_bank'] : null,
                        'nomor_rekening' => $row['nomor_rekening'] !== '' ? $row['nomor_rekening'] : null,
                        'nama_pemilik_rekening' => $row['nama_pemilik_rekening'] !== '' ? $row['nama_pemilik_rekening'] : null,
                        'komoditas' => $row['komoditas'],
                        'provinsi' => $row['provinsi'] !== '' ? $row['provinsi'] : null,
                        'kabupaten' => $row['kabupaten'] !== '' ? $row['kabupaten'] : null,
                        'kecamatan' => $row['kecamatan'] !== '' ? $row['kecamatan'] : null,
                        'kelurahan' => $row['kelurahan'] !== '' ? $row['kelurahan'] : null,
                        'alamat_lengkap' => $row['alamat_lengkap'] !== '' ? $row['alamat_lengkap'] : null,
                        'kode_pos' => $row['kode_pos'] !== '' ? $row['kode_pos'] : null,
                    ]);

                    MasterHistoryService::recordSupplierVersion(
                        $supplier->fresh(),
                        $effective,
                        'versioned',
                        $alasanText,
                        $userId
                    );
                    $existingList->push($supplier);
                    $created++;
                    $details[] = "Ditambahkan: {$row['nama_usaha']}";
                }
            }
        });

        return [
            'created' => $created,
            'updated' => $updated,
            'skipped' => $skipped,
            'total_processed' => $created + $updated,
            'details' => $details,
        ];
    }

    private function writeHeaderRow(Worksheet $sheet, array $headers, string $hexColor): void
    {
        foreach ($headers as $i => $title) {
            $colLetter = Coordinate::stringFromColumnIndex($i + 1);
            $sheet->setCellValue("{$colLetter}1", $title);
        }
        $lastCol = Coordinate::stringFromColumnIndex(count($headers));
        $sheet->getStyle("A1:{$lastCol}1")->applyFromArray([
            'font' => ['bold' => true, 'size' => 10.5, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $hexColor]],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
                'wrapText' => true,
            ],
            'borders' => [
                'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'CBD5E1']],
            ],
        ]);
        $sheet->getStyle("A1:{$lastCol}1")->getProtection()->setLocked(Protection::PROTECTION_PROTECTED);
        $sheet->getRowDimension(1)->setRowHeight(34);
        $sheet->freezePane('A2');
    }

    private function writeDetailRows(Worksheet $sheet, array $columns, array $rows, int $startRow): void
    {
        $rNum = $startRow;
        foreach ($rows as $row) {
            foreach ($columns as $idx => $col) {
                $colLetter = Coordinate::stringFromColumnIndex($idx + 1);
                $key = $col['key'];
                $val = $row[$key] ?? '';

                if ($key === 'no') {
                    $sheet->setCellValue("{$colLetter}{$rNum}", (int) $val);
                } elseif (!empty($col['text'])) {
                    $sheet->setCellValueExplicit("{$colLetter}{$rNum}", (string) $val, DataType::TYPE_STRING);
                    $sheet->getStyle("{$colLetter}{$rNum}")->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);
                } else {
                    $sheet->setCellValueExplicit("{$colLetter}{$rNum}", (string) $val, DataType::TYPE_STRING);
                }
            }

            $lastCol = Coordinate::stringFromColumnIndex(count($columns));
            $sheet->getStyle("A{$rNum}:{$lastCol}{$rNum}")->applyFromArray([
                'alignment' => [
                    'vertical' => Alignment::VERTICAL_CENTER,
                    'wrapText' => true,
                ],
                'borders' => [
                    'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'E2E8F0']],
                ],
            ]);
            $sheet->getStyle("A{$rNum}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $rNum++;
        }
    }

    private function applyDetailSheetPolish(Worksheet $sheet, array $columns, int $startRow, int $endRow, bool $applyValidations): void
    {
        foreach ($columns as $idx => $col) {
            $colLetter = Coordinate::stringFromColumnIndex($idx + 1);
            $sheet->getColumnDimension($colLetter)->setWidth($col['width'] ?? 20);
            if (!empty($col['text'])) {
                $sheet->getStyle("{$colLetter}{$startRow}:{$colLetter}{$endRow}")
                    ->getNumberFormat()
                    ->setFormatCode(NumberFormat::FORMAT_TEXT);
            }
        }

        if ($applyValidations) {
            $lastProvRow = 1 + count(self::VALID_PROVINCES);
            $colKeys = array_column($columns, 'key');
            $hasStatusCol = in_array('status_aktif', $colKeys, true);

            for ($r = $startRow; $r <= $endRow; $r++) {
                // A: No (bilangan bulat >= 1)
                $this->setValidation($sheet, "A{$r}", $this->makeWholeMinValidation(
                    1,
                    'Nomor Urut Tidak Valid',
                    'Kolom No wajib diisi angka bulat minimal 1.'
                ));

                // B: Jenis Supplier (Dropdown wajib sesuai daftar)
                $this->setValidation($sheet, "B{$r}", $this->makeListValidation(
                    '"' . implode(',', self::VALID_JENIS_SUPPLIER) . '"',
                    false,
                    'Jenis Supplier Wajib Dipilih',
                    'Pilih Jenis Supplier langsung dari daftar dropdown (KDMP, Koperasi, Bumdes, Bumdesma, UMKM, UD, CV, PT, atau Lainnya).'
                ));

                // C: Jenis Usaha (Dropdown wajib sesuai daftar)
                $this->setValidation($sheet, "C{$r}", $this->makeListValidation(
                    '"' . implode(',', self::VALID_JENIS_USAHA) . '"',
                    false,
                    'Jenis Usaha Wajib Dipilih',
                    'Pilih Badan Usaha atau Perorangan dari daftar dropdown.'
                ));

                // D: NIB (10-30 digit angka saja)
                $this->setValidation($sheet, "D{$r}", $this->makeCustomValidation(
                    "=AND(ISNUMBER(--D{$r}),LEN(D{$r})>=10,LEN(D{$r})<=30,ISERROR(FIND(\".\",D{$r})),ISERROR(FIND(\",\",D{$r})),ISERROR(FIND(\"-\",D{$r})),ISERROR(FIND(\" \",D{$r})),ISERROR(FIND(\"+\",D{$r})))",
                    false,
                    'Format NIB Tidak Valid',
                    'NIB wajib berisi 10–30 digit angka saja tanpa huruf, spasi, titik, atau tanda strip.'
                ));

                // E: Nama sesuai NIB
                $this->setValidation($sheet, "E{$r}", $this->makeTextLengthValidation(
                    2,
                    255,
                    false,
                    'Nama sesuai NIB Wajib Diisi',
                    'Isi Nama sesuai NIB minimal 2 karakter.'
                ));

                // F: NPWP (14-20 digit angka saja)
                $this->setValidation($sheet, "F{$r}", $this->makeCustomValidation(
                    "=AND(ISNUMBER(--F{$r}),LEN(F{$r})>=14,LEN(F{$r})<=20,ISERROR(FIND(\".\",F{$r})),ISERROR(FIND(\",\",F{$r})),ISERROR(FIND(\"-\",F{$r})),ISERROR(FIND(\" \",F{$r})),ISERROR(FIND(\"+\",F{$r})))",
                    false,
                    'Format NPWP Tidak Valid',
                    'NPWP wajib berisi 14–20 digit angka saja tanpa titik, strip, spasi, atau huruf.'
                ));

                // G: Nama Dagang Toko/Usaha Supplier
                $this->setValidation($sheet, "G{$r}", $this->makeTextLengthValidation(
                    2,
                    255,
                    false,
                    'Nama Usaha Wajib Diisi',
                    'Nama Dagang Toko/Usaha Supplier wajib diisi minimal 2 karakter.'
                ));

                // H: Nama Pemilik Usaha
                $this->setValidation($sheet, "H{$r}", $this->makeTextLengthValidation(
                    2,
                    255,
                    false,
                    'Nama Pemilik Usaha Wajib Diisi',
                    'Nama Pemilik Usaha wajib diisi minimal 2 karakter.'
                ));

                // I: NIK Pemilik Usaha (wajib tepat 16 digit angka)
                $this->setValidation($sheet, "I{$r}", $this->makeCustomValidation(
                    "=AND(ISNUMBER(--I{$r}),LEN(I{$r})=16,ISERROR(FIND(\".\",I{$r})),ISERROR(FIND(\",\",I{$r})),ISERROR(FIND(\"-\",I{$r})),ISERROR(FIND(\" \",I{$r})))",
                    false,
                    'Format NIK Tidak Valid',
                    'NIK Pemilik Usaha wajib diisi tepat 16 digit angka tanpa huruf atau tanda baca.'
                ));

                // J: No. Telp (9-15 digit angka)
                $this->setValidation($sheet, "J{$r}", $this->makeCustomValidation(
                    "=AND(ISNUMBER(--J{$r}),LEN(J{$r})>=9,LEN(J{$r})<=15,ISERROR(FIND(\".\",J{$r})),ISERROR(FIND(\",\",J{$r})),ISERROR(FIND(\"-\",J{$r})),ISERROR(FIND(\" \",J{$r})),ISERROR(FIND(\"+\",J{$r})))",
                    false,
                    'Format No. Telp Tidak Valid',
                    'No. Telp wajib berisi 9–15 digit angka saja (contoh: 081234567890).'
                ));

                // K: Komoditas
                $this->setValidation($sheet, "K{$r}", $this->makeTextLengthValidation(
                    2,
                    255,
                    false,
                    'Komoditas Wajib Diisi',
                    'Isi komoditas bahan yang disediakan (pisahkan dengan ";" jika lebih dari satu).'
                ));

                // L: Provinsi (Dropdown dari sheet Referensi)
                $this->setValidation($sheet, "L{$r}", $this->makeListValidation(
                    "=Referensi!\$A\$2:\$A\${$lastProvRow}",
                    false,
                    'Provinsi Wajib Sesuai Daftar',
                    'Pilih nama Provinsi resmi Indonesia langsung dari daftar dropdown.'
                ));

                // M, N, O, P: Kabupaten, Kecamatan, Kelurahan, Alamat Lengkap
                $this->setValidation($sheet, "M{$r}", $this->makeTextLengthValidation(
                    2,
                    100,
                    false,
                    'Kabupaten Wajib Diisi',
                    'Isi nama Kabupaten / Kota minimal 2 karakter.'
                ));
                $this->setValidation($sheet, "N{$r}", $this->makeTextLengthValidation(
                    2,
                    100,
                    false,
                    'Kecamatan Wajib Diisi',
                    'Isi nama Kecamatan minimal 2 karakter.'
                ));
                $this->setValidation($sheet, "O{$r}", $this->makeTextLengthValidation(
                    2,
                    100,
                    false,
                    'Kelurahan / Desa Wajib Diisi',
                    'Isi nama Kelurahan / Desa minimal 2 karakter.'
                ));
                $this->setValidation($sheet, "P{$r}", $this->makeTextLengthValidation(
                    5,
                    500,
                    false,
                    'Alamat Lengkap Wajib Diisi',
                    'Isi Alamat Lengkap minimal 5 karakter.'
                ));

                // Q: Kode Pos (5 digit angka bila diisi)
                $this->setValidation($sheet, "Q{$r}", $this->makeCustomValidation(
                    "=AND(ISNUMBER(--Q{$r}),LEN(Q{$r})=5,ISERROR(FIND(\".\",Q{$r})),ISERROR(FIND(\",\",Q{$r})),ISERROR(FIND(\"-\",Q{$r})),ISERROR(FIND(\" \",Q{$r})))",
                    true,
                    'Kode Pos Tidak Valid',
                    'Kode Pos harus tepat 5 digit angka (contoh: 81161).'
                ));

                // R: Bank Jenis Rekening (Dropdown wajib sesuai daftar)
                $this->setValidation($sheet, "R{$r}", $this->makeListValidation(
                    '"' . implode(',', self::VALID_BANKS) . '"',
                    false,
                    'Nama Bank Wajib Sesuai Dropdown',
                    'Pilih Bank Jenis Rekening dari daftar dropdown (' . implode(', ', self::VALID_BANKS) . ').'
                ));

                // S: Nomor Rekening (6-30 digit angka saja)
                $this->setValidation($sheet, "S{$r}", $this->makeCustomValidation(
                    "=AND(ISNUMBER(--S{$r}),LEN(S{$r})>=6,LEN(S{$r})<=30,ISERROR(FIND(\".\",S{$r})),ISERROR(FIND(\",\",S{$r})),ISERROR(FIND(\"-\",S{$r})),ISERROR(FIND(\" \",S{$r})))",
                    false,
                    'Format Nomor Rekening Tidak Valid',
                    'Nomor Rekening wajib berisi 6–30 digit angka saja tanpa spasi atau tanda strip.'
                ));

                // T: Nama Pemilik Rekening
                $this->setValidation($sheet, "T{$r}", $this->makeTextLengthValidation(
                    2,
                    255,
                    false,
                    'Nama Pemilik Rekening Wajib Diisi',
                    'Nama Pemilik Rekening wajib diisi minimal 2 karakter.'
                ));

                if ($hasStatusCol) {
                    $this->setValidation($sheet, "U{$r}", $this->makeListValidation(
                        '"Aktif,Nonaktif"',
                        false,
                        'Status Aktif Tidak Valid',
                        'Pilih Aktif atau Nonaktif dari daftar dropdown.'
                    ));
                }
            }
        }

        $lastCol = Coordinate::stringFromColumnIndex(count($columns));
        $sheet->setAutoFilter("A1:{$lastCol}1");
    }

    private function lockHeaderAndUnlockInputArea(Worksheet $sheet, int $colCount, int $startRow, int $endRow): void
    {
        $lastCol = Coordinate::stringFromColumnIndex($colCount);
        $sheet->getStyle("A1:{$lastCol}1")->getProtection()->setLocked(Protection::PROTECTION_PROTECTED);
        $sheet->getStyle("A{$startRow}:{$lastCol}{$endRow}")->getProtection()->setLocked(Protection::PROTECTION_UNPROTECTED);

        $protection = $sheet->getProtection();
        $protection->setSheet(true);
        $protection->setPassword(self::SHEET_PASSWORD);
        $protection->setSelectLockedCells(true);   // Baris header tidak bisa dipilih maupun diubah
        $protection->setSelectUnlockedCells(false); // Baris data A2:T300 tetap bebas dipilih dan diisi
        $protection->setFormatCells(false);
        $protection->setFormatColumns(false);
        $protection->setFormatRows(false);
        $protection->setInsertRows(true);
        $protection->setDeleteRows(true);
        $protection->setInsertColumns(true);
        $protection->setDeleteColumns(true);
        $protection->setSort(false);
        $protection->setAutoFilter(false);
    }

    private function buildReferenceSheet(Worksheet $sheet): void
    {
        $sheet->setCellValue('A1', 'Daftar Provinsi Resmi');
        $sheet->setCellValue('B1', 'Daftar Jenis Supplier');
        $sheet->setCellValue('C1', 'Daftar Bank');
        $sheet->setCellValue('D1', 'Daftar Jenis Usaha');

        foreach (self::VALID_PROVINCES as $i => $prov) {
            $row = $i + 2;
            $sheet->setCellValueExplicit("A{$row}", $prov, DataType::TYPE_STRING);
        }
        foreach (self::VALID_JENIS_SUPPLIER as $i => $jenis) {
            $row = $i + 2;
            $sheet->setCellValueExplicit("B{$row}", $jenis, DataType::TYPE_STRING);
        }
        foreach (self::VALID_BANKS as $i => $bank) {
            $row = $i + 2;
            $sheet->setCellValueExplicit("C{$row}", $bank, DataType::TYPE_STRING);
        }
        foreach (self::VALID_JENIS_USAHA as $i => $ju) {
            $row = $i + 2;
            $sheet->setCellValueExplicit("D{$row}", $ju, DataType::TYPE_STRING);
        }

        $sheet->getColumnDimension('A')->setWidth(28);
        $sheet->getColumnDimension('B')->setWidth(20);
        $sheet->getColumnDimension('C')->setWidth(20);
        $sheet->getColumnDimension('D')->setWidth(18);

        $protection = $sheet->getProtection();
        $protection->setSheet(true);
        $protection->setPassword(self::SHEET_PASSWORD);
        $protection->setSelectLockedCells(true);
        $sheet->setSheetState(Worksheet::SHEETSTATE_HIDDEN);
    }

    private function buildGuideSheet(Worksheet $sheet, ?UnitSppg $unitSppg): void
    {
        $sppgName = $unitSppg?->nama ?? 'SPPG';
        $sheet->setCellValue('A1', "PANDUAN PENGISIAN TEMPLATE SUPPLIER — {$sppgName}");
        $sheet->mergeCells('A1:C1');
        $sheet->getStyle('A1')->applyFromArray([
            'font' => ['bold' => true, 'size' => 13, 'color' => ['rgb' => '1E3A8A']],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(26);

        $headers = ['Kolom / Bagian', 'Sifat', 'Keterangan & Aturan Pakem'];
        foreach ($headers as $i => $h) {
            $col = Coordinate::stringFromColumnIndex($i + 1);
            $sheet->setCellValue("{$col}3", $h);
        }
        $sheet->getStyle('A3:C3')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1E3A8A']],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'CBD5E1']]],
        ]);
        $sheet->getRowDimension(3)->setRowHeight(24);

        $guides = [
            ['Baris Header (Baris 1)', 'Terkunci', 'Judul kolom pada baris 1 sheet "Detail" dikunci agar pakem tidak berubah saat pengisian.'],
            ['Jenis Supplier, Jenis Usaha, Provinsi, Bank', 'Dropdown Wajib', 'Wajib memilih langsung dari dropdown yang tersedia pada sel. Input di luar daftar akan ditolak oleh Excel maupun sistem.'],
            ['NIB & NPWP', 'Wajib Angka', 'NIB (10–30 digit angka) dan NPWP (14–20 digit angka) harus diisi angka saja tanpa titik, spasi, atau tanda strip.'],
            ['No. Telp & Nomor Rekening', 'Wajib Angka', 'No. Telp (9–15 digit, misal 0812xxxx) dan Nomor Rekening (6–30 digit) hanya menerima angka tanpa spasi/tanda baca.'],
            ['NIK Pemilik Usaha', 'Wajib Angka', 'Wajib diisi tepat 16 digit angka tanpa huruf, spasi, atau tanda baca.'],
            ['Kode Pos', 'Opsional Angka', 'Jika diisi, Kode Pos harus tepat 5 digit angka.'],
            ['Komoditas Bahan', 'Wajib', 'Jika supplier menyediakan lebih dari 1 komoditas, pisahkan dengan tanda titik koma (;) misalnya: Beras; Telur Ayam.'],
            ['Mode Pembaruan Data', 'Info', 'Saat import, supplier dengan Nama Dagang atau NIB yang sama dapat diperbarui tanpa menghapus file PDF NIB/NPWP yang sudah terunggah.'],
        ];

        $r = 4;
        foreach ($guides as $g) {
            $sheet->setCellValue("A{$r}", $g[0]);
            $sheet->setCellValue("B{$r}", $g[1]);
            $sheet->setCellValue("C{$r}", $g[2]);
            $sheet->getStyle("A{$r}:C{$r}")->applyFromArray([
                'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
                'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'E2E8F0']]],
            ]);
            $sheet->getRowDimension($r)->setRowHeight(28);
            $r++;
        }

        $sheet->getColumnDimension('A')->setWidth(36);
        $sheet->getColumnDimension('B')->setWidth(18);
        $sheet->getColumnDimension('C')->setWidth(76);

        $protection = $sheet->getProtection();
        $protection->setSheet(true);
        $protection->setPassword(self::SHEET_PASSWORD);
        $protection->setSelectLockedCells(true);
    }

    private function setValidation(Worksheet $sheet, string $coord, DataValidation $validation): void
    {
        $sheet->getCell($coord)->setDataValidation($validation);
    }

    private function makeListValidation(string $formula, bool $allowBlank, string $errTitle, string $errMsg): DataValidation
    {
        $dv = new DataValidation();
        $dv->setType(DataValidation::TYPE_LIST);
        $dv->setErrorStyle(DataValidation::STYLE_STOP);
        $dv->setAllowBlank($allowBlank);
        $dv->setShowInputMessage(true);
        $dv->setShowErrorMessage(true);
        $dv->setShowDropDown(true);
        $dv->setPromptTitle($errTitle);
        $dv->setPrompt($errMsg);
        $dv->setErrorTitle($errTitle);
        $dv->setError($errMsg);
        $dv->setFormula1($formula);

        return $dv;
    }

    private function makeCustomValidation(string $formula, bool $allowBlank, string $errTitle, string $errMsg): DataValidation
    {
        $dv = new DataValidation();
        $dv->setType(DataValidation::TYPE_CUSTOM);
        $dv->setErrorStyle(DataValidation::STYLE_STOP);
        $dv->setAllowBlank($allowBlank);
        $dv->setShowInputMessage(true);
        $dv->setShowErrorMessage(true);
        $dv->setPromptTitle($errTitle);
        $dv->setPrompt($errMsg);
        $dv->setErrorTitle($errTitle);
        $dv->setError($errMsg);
        $dv->setFormula1($formula);

        return $dv;
    }

    private function makeTextLengthValidation(int $min, int $max, bool $allowBlank, string $errTitle, string $errMsg): DataValidation
    {
        $dv = new DataValidation();
        $dv->setType(DataValidation::TYPE_TEXTLENGTH);
        $dv->setOperator(DataValidation::OPERATOR_BETWEEN);
        $dv->setErrorStyle(DataValidation::STYLE_STOP);
        $dv->setAllowBlank($allowBlank);
        $dv->setShowInputMessage(true);
        $dv->setShowErrorMessage(true);
        $dv->setPromptTitle($errTitle);
        $dv->setPrompt($errMsg);
        $dv->setErrorTitle($errTitle);
        $dv->setError($errMsg);
        $dv->setFormula1((string) $min);
        $dv->setFormula2((string) $max);

        return $dv;
    }

    private function makeWholeMinValidation(int $min, string $errTitle, string $errMsg): DataValidation
    {
        $dv = new DataValidation();
        $dv->setType(DataValidation::TYPE_WHOLE);
        $dv->setOperator(DataValidation::OPERATOR_GREATERTHANOREQUAL);
        $dv->setErrorStyle(DataValidation::STYLE_STOP);
        $dv->setAllowBlank(false);
        $dv->setShowInputMessage(true);
        $dv->setShowErrorMessage(true);
        $dv->setErrorTitle($errTitle);
        $dv->setError($errMsg);
        $dv->setFormula1((string) $min);

        return $dv;
    }

    /**
     * Deteksi indeks kolom berdasarkan header baris 1 (kompatibel dengan pakem data-supplier.xlsx & supplier.xlsx).
     *
     * @return array<string, int>
     */
    private function detectHeaderColumns(Worksheet $sheet, int $highestColIdx): array
    {
        $map = [];
        for ($c = 1; $c <= $highestColIdx; $c++) {
            $colLetter = Coordinate::stringFromColumnIndex($c);
            $rawHeader = trim((string) $sheet->getCell("{$colLetter}1")->getFormattedValue());
            if ($rawHeader === '') {
                continue;
            }
            $norm = trim(preg_replace('/\s+/', ' ', strtolower(preg_replace('/[^a-z0-9]+/i', ' ', $rawHeader))));

            if (str_contains($norm, 'jenis supplier')) {
                $map['jenis_supplier'] ??= $c;
            } elseif (str_contains($norm, 'jenis usaha')) {
                $map['jenis_usaha'] ??= $c;
            } elseif (str_contains($norm, 'nama sesuai nib')) {
                $map['nama_sesuai_nib'] ??= $c;
            } elseif ($norm === 'nib') {
                $map['nib'] ??= $c;
            } elseif ($norm === 'npwp') {
                $map['npwp'] ??= $c;
            } elseif (str_contains($norm, 'nama dagang') || str_contains($norm, 'nama usaha') || $norm === 'nama supplier') {
                $map['nama_usaha'] ??= $c;
            } elseif (str_contains($norm, 'pemilik rekening')) {
                $map['nama_pemilik_rekening'] ??= $c;
            } elseif (str_contains($norm, 'nik pemilik')) {
                $map['nik_pemilik'] ??= $c;
            } elseif (str_contains($norm, 'nama pemilik')) {
                $map['nama_pemilik'] ??= $c;
            } elseif (str_contains($norm, 'telp') || str_contains($norm, 'telepon') || str_contains($norm, 'whatsapp') || str_contains($norm, 'no hp')) {
                $map['no_telp'] ??= $c;
            } elseif (str_contains($norm, 'komoditas')) {
                $map['komoditas'] ??= $c;
            } elseif ($norm === 'provinsi') {
                $map['provinsi'] ??= $c;
            } elseif (str_contains($norm, 'kabupaten') || str_contains($norm, 'kota')) {
                $map['kabupaten'] ??= $c;
            } elseif ($norm === 'kecamatan') {
                $map['kecamatan'] ??= $c;
            } elseif (str_contains($norm, 'kelurahan') || $norm === 'desa') {
                $map['kelurahan'] ??= $c;
            } elseif (str_contains($norm, 'alamat')) {
                $map['alamat_lengkap'] ??= $c;
            } elseif (str_contains($norm, 'kode pos')) {
                $map['kode_pos'] ??= $c;
            } elseif (str_contains($norm, 'bank')) {
                $map['nama_bank'] ??= $c;
            } elseif (str_contains($norm, 'rekening')) {
                $map['nomor_rekening'] ??= $c;
            } elseif (str_contains($norm, 'status')) {
                $map['is_aktif'] ??= $c;
            }
        }

        return $map;
    }

    private function readRawCellDisplay(Worksheet $sheet, int $colIdx, int $rowIdx): string
    {
        $colLetter = Coordinate::stringFromColumnIndex($colIdx);
        $cell = $sheet->getCell("{$colLetter}{$rowIdx}");
        $raw = $cell->getValue();
        if ($raw === null) {
            return '';
        }
        if (is_int($raw)) {
            return (string) $raw;
        }
        if (is_float($raw)) {
            return abs($raw - floor($raw)) < 0.000001
                ? sprintf('%.0f', $raw)
                : trim((string) $cell->getFormattedValue());
        }

        return trim((string) $raw);
    }

    private function cleanText(string $raw): string
    {
        $cleaned = trim(preg_replace('/\s+/', ' ', $raw));
        return $cleaned === '-' ? '' : $cleaned;
    }

    private function validateDigitsOrEmpty(string $raw, int $minLen, int $maxLen, string $label, array &$errors): string
    {
        $clean = $this->cleanText($raw);
        if ($clean === '') {
            return '';
        }
        if (preg_match('/^[0-9]+(?:\.[0-9]+)?e\+[0-9]+$/i', $clean)) {
            $clean = sprintf('%.0f', (float) $clean);
        }
        if (!preg_match('/^\d+$/', $clean)) {
            $errors[] = "{$label} harus berupa angka saja tanpa huruf, spasi, atau tanda baca (ditemukan: \"{$clean}\").";
            return '';
        }
        $len = strlen($clean);
        if ($len < $minLen || $len > $maxLen) {
            $rangeMsg = ($minLen === $maxLen) ? "{$minLen} digit" : "{$minLen}–{$maxLen} digit";
            $errors[] = "{$label} harus terdiri dari {$rangeMsg} angka (saat ini {$len} digit).";
            return '';
        }

        return $clean;
    }

    private function validatePhoneOrEmpty(string $raw, string $rowTag, array &$errors): string
    {
        $clean = $this->cleanText($raw);
        if ($clean === '') {
            return '';
        }
        if (!preg_match('/^\d+$/', $clean)) {
            $errors[] = "{$rowTag}: No. Telp harus berisi angka saja (contoh: 081234567890).";
            return '';
        }
        $len = strlen($clean);
        if ($len < 9 || $len > 15) {
            $errors[] = "{$rowTag}: No. Telp harus terdiri dari 9–15 digit angka.";
            return '';
        }
        if (str_starts_with($clean, '0')) {
            return '62' . substr($clean, 1);
        }
        if (str_starts_with($clean, '62')) {
            return $clean;
        }
        if (str_starts_with($clean, '8')) {
            return '62' . $clean;
        }

        return $clean;
    }

    /**
     * @param array<int, string> $options
     */
    private function matchExactValidOption(string $raw, array $options): ?string
    {
        $clean = $this->cleanText($raw);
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
        $clean = $this->cleanText($raw);
        if ($clean === '') {
            return null;
        }
        foreach (self::VALID_PROVINCES as $prov) {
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
        $lower = strtolower($clean);

        return $aliases[$lower] ?? null;
    }

    /**
     * @return array<int, string>
     */
    private function parseKomoditas(string $raw): array
    {
        $trimmed = trim($raw);
        if ($trimmed === '') {
            return [];
        }
        if (preg_match('/[;\r\n|]/', $trimmed)) {
            $parts = preg_split('/[;\r\n|]+/', $trimmed);
            return array_values(array_unique(array_filter(array_map('trim', $parts))));
        }

        return [$trimmed];
    }

    private function parseStatusAktif(string $raw): ?bool
    {
        $lower = strtolower(trim($raw));
        if ($lower === '') {
            return null;
        }
        if (in_array($lower, ['nonaktif', 'tidak aktif', 'inactive', '0', 'false', 'arsip'], true)) {
            return false;
        }
        if (in_array($lower, ['aktif', 'active', '1', 'true', 'ya'], true)) {
            return true;
        }

        return null;
    }

    private function findMatchingSupplier(Collection $existingList, string $namaUsaha, string $nib): ?Supplier
    {
        $normName = strtolower(trim(preg_replace('/\s+/', ' ', $namaUsaha)));
        foreach ($existingList as $item) {
            $itemName = strtolower(trim(preg_replace('/\s+/', ' ', (string) $item->nama_usaha)));
            if ($itemName === $normName) {
                return $item;
            }
        }
        if ($nib !== '') {
            foreach ($existingList as $item) {
                if (trim((string) $item->nib) === $nib) {
                    return $item;
                }
            }
        }

        return null;
    }
}
