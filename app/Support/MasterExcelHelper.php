<?php

namespace App\Support;

use Carbon\Carbon;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MasterExcelHelper
{
    public const MAX_IMPORT_ROWS = 2000;

    /**
     * Tulis header baris 1 dengan gaya seragam SIPEGE dan atur lebar kolom.
     *
     * @param  array<int, array{key: string, label: string, width: int, text?: bool}>  $columns
     */
    public static function setupHeader(Worksheet $sheet, array $columns, string $fillHex = '1E3A8A'): void
    {
        foreach ($columns as $idx => $col) {
            $colLetter = Coordinate::stringFromColumnIndex($idx + 1);
            $sheet->setCellValue("{$colLetter}1", $col['label']);
            $sheet->getColumnDimension($colLetter)->setWidth($col['width'] ?? 20);
        }

        $lastCol = Coordinate::stringFromColumnIndex(count($columns));
        $sheet->getRowDimension(1)->setRowHeight(28);
        $sheet->getStyle("A1:{$lastCol}1")->applyFromArray([
            'font' => [
                'bold' => true,
                'size' => 10,
                'color' => ['rgb' => 'FFFFFF'],
            ],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => $fillHex],
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
                'wrapText' => true,
            ],
            'borders' => [
                'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'CBD5E1']],
            ],
        ]);
        $sheet->freezePane('A2');
    }

    /**
     * Tulis satu baris data dengan sanitasi formula-injection dan tipe sel eksplisit.
     *
     * @param  array<int, array{key: string, label: string, width: int, text?: bool, int?: bool, float?: bool}>  $columns
     * @param  array<string, mixed>  $rowData
     */
    public static function writeRow(Worksheet $sheet, int $rowIndex, array $columns, array $rowData): void
    {
        foreach ($columns as $idx => $col) {
            $colLetter = Coordinate::stringFromColumnIndex($idx + 1);
            $coord = "{$colLetter}{$rowIndex}";
            $key = $col['key'];
            $val = $rowData[$key] ?? null;

            if (!empty($col['int'])) {
                $sheet->setCellValueExplicit($coord, (string) ((int) ($val ?? 0)), DataType::TYPE_NUMERIC);
                $sheet->getStyle($coord)->getNumberFormat()->setFormatCode('#,##0');
            } elseif (!empty($col['float'])) {
                $sheet->setCellValueExplicit($coord, (string) ((float) ($val ?? 0)), DataType::TYPE_NUMERIC);
                $sheet->getStyle($coord)->getNumberFormat()->setFormatCode('#,##0.00');
            } elseif (!empty($col['text'])) {
                $safe = SpreadsheetSanitizer::neutralizeFormula((string) ($val ?? ''));
                $sheet->setCellValueExplicit($coord, $safe, DataType::TYPE_STRING);
                $sheet->getStyle($coord)->getNumberFormat()->setFormatCode('@');
            } else {
                $safe = SpreadsheetSanitizer::neutralizeFormula($val === null ? '' : (string) $val);
                $sheet->setCellValueExplicit($coord, $safe, DataType::TYPE_STRING);
            }
        }
    }

    public static function styleDataRange(Worksheet $sheet, int $colCount, int $lastRow): void
    {
        if ($lastRow < 2) {
            return;
        }
        $lastCol = Coordinate::stringFromColumnIndex($colCount);
        $sheet->getStyle("A2:{$lastCol}{$lastRow}")->applyFromArray([
            'alignment' => [
                'vertical' => Alignment::VERTICAL_CENTER,
                'wrapText' => true,
            ],
            'borders' => [
                'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'E2E8F0']],
            ],
        ]);
        $sheet->getStyle("A2:A{$lastRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
    }

    /**
     * Tambah sheet panduan pengisian standar.
     *
     * @param  array<int, array{0: string, 1: string}>  $notes
     */
    public static function buildGuideSheet(Spreadsheet $spreadsheet, string $title, array $notes): void
    {
        $guide = $spreadsheet->createSheet();
        $guide->setTitle('Panduan Pengisian');
        $guide->getColumnDimension('A')->setWidth(28);
        $guide->getColumnDimension('B')->setWidth(78);

        $guide->setCellValue('A1', $title);
        $guide->mergeCells('A1:B1');
        $guide->getRowDimension(1)->setRowHeight(28);
        $guide->getStyle('A1:B1')->applyFromArray([
            'font' => ['bold' => true, 'size' => 11, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '0F766E']],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'horizontal' => Alignment::HORIZONTAL_LEFT],
        ]);

        $row = 3;
        foreach ($notes as $pair) {
            $guide->setCellValue("A{$row}", SpreadsheetSanitizer::neutralizeFormula((string) ($pair[0] ?? '')));
            $guide->setCellValue("B{$row}", SpreadsheetSanitizer::neutralizeFormula((string) ($pair[1] ?? '')));
            $guide->getStyle("A{$row}")->getFont()->setBold(true);
            $guide->getStyle("A{$row}:B{$row}")->applyFromArray([
                'alignment' => ['vertical' => Alignment::VERTICAL_TOP, 'wrapText' => true],
                'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'E2E8F0']]],
            ]);
            $row++;
        }
    }

    public static function templateFileName(string $entityLabel): string
    {
        $clean = trim(preg_replace('/\s+/', ' ', $entityLabel) ?? $entityLabel);

        return "Template Import {$clean} SIPEGE.xlsx";
    }

    public static function exportFileName(string $entityLabel, mixed $unitSppg = null, ?string $asOfDate = null): string
    {
        $cleanEntity = trim(preg_replace('/\s+/', ' ', $entityLabel) ?? $entityLabel);
        $rawSppg = is_object($unitSppg) ? (string) ($unitSppg->nama ?? '') : (string) ($unitSppg ?? '');
        $cleanSppg = trim(preg_replace('/\s+/', ' ', preg_replace('/[^A-Za-z0-9 _&.,()\-]/', '', $rawSppg) ?? '') ?? '');
        $sppgPart = $cleanSppg !== '' ? $cleanSppg : 'Unit SPPG';

        $dateStr = $asOfDate
            ? Carbon::parse($asOfDate)->format('d-m-Y')
            : Carbon::now('Asia/Makassar')->format('d-m-Y');

        return "Data {$cleanEntity} {$sppgPart} {$dateStr}.xlsx";
    }

    /**
     * Stream download spreadsheet .xlsx ke response browser.
     */
    public static function streamSpreadsheet(Spreadsheet $spreadsheet, string $fileName): StreamedResponse
    {
        $safeName = trim(preg_replace('/\s+/', ' ', preg_replace('/[^A-Za-z0-9 _&.,()\-]/', '', $fileName) ?? '') ?? '') ?: 'export.xlsx';

        return response()->streamDownload(function () use ($spreadsheet) {
            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
        }, $safeName, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'max-age=0',
        ]);
    }

    /**
     * Muat spreadsheet upload dengan readDataOnly untuk mencegah XXE/formula execution berbahaya.
     */
    public static function loadReadOnly(string $filePath): Spreadsheet
    {
        try {
            $reader = IOFactory::createReaderForFile($filePath);
            $reader->setReadDataOnly(true);
            return $reader->load($filePath);
        } catch (\Throwable $e) {
            throw new \InvalidArgumentException('File Excel tidak dapat dibaca atau rusak: ' . $e->getMessage());
        }
    }

    /**
     * Baca sheet menjadi array asosiatif berdasarkan map alias header -> field key.
     *
     * @param  array<string, string>  $headerAliasMap
     * @return array<int, array<string, mixed>>
     */
    public static function parseSheetRows(Worksheet $sheet, array $headerAliasMap): array
    {
        $rawRows = $sheet->toArray(null, true, false, false);
        if (empty($rawRows)) {
            return [];
        }

        $headerRow = array_shift($rawRows);
        $colToField = [];
        foreach ($headerRow as $colIdx => $label) {
            $norm = self::normalizeHeader((string) ($label ?? ''));
            if ($norm !== '' && isset($headerAliasMap[$norm])) {
                $colToField[$colIdx] = $headerAliasMap[$norm];
            }
        }

        if (empty($colToField)) {
            throw new \InvalidArgumentException(
                'Header kolom pada sheet "' . $sheet->getTitle() . '" tidak sesuai template resmi SIPEGE.'
            );
        }

        $computedKeys = [
            'no',
            'status_otomatis',
            'durasi_hari',
            'total',
            'total_alergi',
            'ringkasan_alergi',
            'alergi_porsi_kecil',
            'alergi_porsi_besar',
            'total_laki_laki',
            'total_perempuan',
            'total_porsi_kecil',
            'total_porsi_besar',
            'total_penerima',
            'umur_otomatis',
            'total_kompensasi_harian',
        ];

        $parsed = [];
        foreach ($rawRows as $offset => $rowValues) {
            if (count($parsed) >= self::MAX_IMPORT_ROWS) {
                break;
            }
            $assoc = ['_row_number' => $offset + 2];
            $hasContent = false;
            foreach ($colToField as $colIdx => $fieldKey) {
                $rawVal = $rowValues[$colIdx] ?? null;
                $strVal = is_string($rawVal) ? trim($rawVal) : ($rawVal === null ? '' : (string) $rawVal);
                if (!in_array($fieldKey, $computedKeys, true) && $strVal !== '') {
                    $hasContent = true;
                }
                $assoc[$fieldKey] = $rawVal;
            }
            if ($hasContent) {
                $parsed[] = $assoc;
            }
        }

        return $parsed;
    }

    public static function normalizeHeader(string $header): string
    {
        $clean = strtolower(trim($header));
        $clean = preg_replace('/\([^)]*\)/', '', $clean) ?? $clean;
        $clean = preg_replace('/[^a-z0-9]+/', '_', $clean) ?? $clean;

        return trim($clean, '_');
    }

    public static function parseDateValue(mixed $value, ?string $fallback = null): ?string
    {
        if ($value === null || $value === '') {
            return $fallback;
        }
        if (is_numeric($value) && (float) $value > 1000) {
            try {
                return Carbon::instance(ExcelDate::excelToDateTimeObject((float) $value))->toDateString();
            } catch (\Throwable) {
                return $fallback;
            }
        }
        $str = trim((string) $value);
        if ($str === '' || $str === '-') {
            return $fallback;
        }

        foreach (['Y-m-d', 'd-m-Y', 'd/m/Y', 'Y/m/d'] as $fmt) {
            try {
                return Carbon::createFromFormat($fmt, $str)->toDateString();
            } catch (\Throwable) {
            }
        }

        try {
            return Carbon::parse($str)->toDateString();
        } catch (\Throwable) {
            return $fallback;
        }
    }

    public static function parseIntValue(mixed $value, int $default = 0): int
    {
        if ($value === null || $value === '') {
            return $default;
        }
        if (is_int($value) || is_float($value)) {
            return max(0, (int) round((float) $value));
        }
        $clean = preg_replace('/[^\d\-]/', '', (string) $value) ?? '';

        return $clean === '' ? $default : (int) $clean;
    }

    public static function parseFloatValue(mixed $value, float $default = 0.0): float
    {
        if ($value === null || $value === '') {
            return $default;
        }
        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }
        $str = trim((string) $value);
        if (preg_match('/^-?\d{1,3}(\.\d{3})+(,\d+)?$/', $str)) {
            $str = str_replace(['.', ','], ['', '.'], $str);
        } elseif (str_contains($str, ',') && !str_contains($str, '.')) {
            $str = str_replace(',', '.', $str);
        } else {
            $str = str_replace(',', '', $str);
        }
        $clean = preg_replace('/[^\d.\-]/', '', $str) ?? '';

        return is_numeric($clean) ? (float) $clean : $default;
    }

    public static function parseBooleanLabel(mixed $value, bool $default = true): bool
    {
        if ($value === null || $value === '') {
            return $default;
        }
        if (is_bool($value)) {
            return $value;
        }
        $norm = strtolower(trim((string) $value));
        if (in_array($norm, ['0', 'false', 'tidak', 'no', 'n', 'nonaktif', 'tidak aktif', 'mati'], true)) {
            return false;
        }
        if (in_array($norm, ['1', 'true', 'ya', 'yes', 'y', 'aktif', 'active'], true)) {
            return true;
        }

        return $default;
    }

    public const MASTER_SHEET_PASSWORD = 'SIPEGE-MASTER-2026';

    public const VALID_STATUS_AKTIF = ['Aktif', 'Nonaktif'];

    public const VALID_YA_TIDAK = ['Ya', 'Tidak'];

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

    public const VALID_BANKS_WITH_OTHER = [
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
        'Lainnya',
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

    /**
     * Kunci baris header (baris 1) dan kolom kalkulasi/No, sementara area input tetap bebas diisi.
     *
     * @param  array<int, string>  $lockedDataColLetters
     */
    public static function protectSheetAndUnlockInput(
        Worksheet $sheet,
        int $colCount,
        int $startRow,
        int $endRow,
        array $lockedDataColLetters = ['A'],
        string $password = self::MASTER_SHEET_PASSWORD
    ): void {
        $lastCol = Coordinate::stringFromColumnIndex($colCount);
        $sheet->setAutoFilter("A1:{$lastCol}1");

        $sheet->getStyle("A1:{$lastCol}1")
            ->getProtection()
            ->setLocked(\PhpOffice\PhpSpreadsheet\Style\Protection::PROTECTION_PROTECTED);

        if ($endRow >= $startRow) {
            $sheet->getStyle("A{$startRow}:{$lastCol}{$endRow}")
                ->getProtection()
                ->setLocked(\PhpOffice\PhpSpreadsheet\Style\Protection::PROTECTION_UNPROTECTED);

            foreach ($lockedDataColLetters as $colLetter) {
                $colLetter = strtoupper(trim($colLetter));
                if ($colLetter === '') {
                    continue;
                }
                $range = "{$colLetter}{$startRow}:{$colLetter}{$endRow}";
                $sheet->getStyle($range)
                    ->getProtection()
                    ->setLocked(\PhpOffice\PhpSpreadsheet\Style\Protection::PROTECTION_PROTECTED);
                $sheet->getStyle($range)->applyFromArray([
                    'fill' => [
                        'fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,
                        'startColor' => ['rgb' => 'F8FAFC'],
                    ],
                    'font' => [
                        'color' => ['rgb' => '475569'],
                    ],
                ]);
            }
        }

        $protection = $sheet->getProtection();
        $protection->setSheet(true);
        $protection->setPassword($password);
        $protection->setSelectLockedCells(true);
        $protection->setSelectUnlockedCells(false);
        $protection->setFormatCells(false);
        $protection->setFormatColumns(false);
        $protection->setFormatRows(false);
        $protection->setInsertRows(true);
        $protection->setDeleteRows(true);
        $protection->setSort(false);
        $protection->setAutoFilter(false);
    }

    /**
     * Bangun sheet referensi tersembunyi & terkunci untuk menampung daftar dropdown panjang (> 255 karakter).
     *
     * @param  array<int, array{header: string, items: array<int, string>, width?: int}>  $columnsData
     */
    public static function buildHiddenReferenceSheet(
        Spreadsheet $spreadsheet,
        array $columnsData,
        string $sheetName = '_Referensi',
        string $password = self::MASTER_SHEET_PASSWORD
    ): Worksheet {
        $existing = $spreadsheet->getSheetByName($sheetName);
        if ($existing) {
            $spreadsheet->removeSheetByIndex($spreadsheet->getIndex($existing));
        }

        $sheet = $spreadsheet->createSheet();
        $sheet->setTitle($sheetName);

        foreach ($columnsData as $idx => $colCfg) {
            $colLetter = Coordinate::stringFromColumnIndex($idx + 1);
            $sheet->setCellValue("{$colLetter}1", (string) ($colCfg['header'] ?? 'Referensi'));
            foreach (($colCfg['items'] ?? []) as $itemIdx => $item) {
                $row = $itemIdx + 2;
                $sheet->setCellValueExplicit(
                    "{$colLetter}{$row}",
                    (string) $item,
                    \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING
                );
            }
            $sheet->getColumnDimension($colLetter)->setWidth((int) ($colCfg['width'] ?? 26));
        }

        $protection = $sheet->getProtection();
        $protection->setSheet(true);
        $protection->setPassword($password);
        $protection->setSelectLockedCells(true);
        $sheet->setSheetState(Worksheet::SHEETSTATE_HIDDEN);

        return $sheet;
    }

    public static function sheetRangeFormula(string $sheetName, string $colLetter, int $startRow, int $endRow): string
    {
        $needsQuote = preg_match('/[^A-Za-z0-9_]/', $sheetName) === 1;
        $safeSheet = $needsQuote ? "'" . str_replace("'", "''", $sheetName) . "'" : $sheetName;

        return "={$safeSheet}!\${$colLetter}\${$startRow}:\${$colLetter}\${$endRow}";
    }

    public static function applyListValidation(
        Worksheet $sheet,
        string $colLetter,
        int $startRow,
        int $endRow,
        string $formula,
        bool $allowBlank = false,
        string $errorStyle = \PhpOffice\PhpSpreadsheet\Cell\DataValidation::STYLE_STOP,
        string $title = 'Pilihan Wajib dari Daftar',
        string $message = 'Pilih salah satu opsi yang tersedia pada dropdown sel.'
    ): void {
        if ($endRow < $startRow) {
            return;
        }

        $template = new \PhpOffice\PhpSpreadsheet\Cell\DataValidation();
        $template->setType(\PhpOffice\PhpSpreadsheet\Cell\DataValidation::TYPE_LIST);
        $template->setErrorStyle($errorStyle);
        $template->setAllowBlank($allowBlank);
        $template->setShowInputMessage(true);
        $template->setShowErrorMessage(true);
        $template->setShowDropDown(true);
        $template->setPromptTitle($title);
        $template->setPrompt($message);
        $template->setErrorTitle($title);
        $template->setError($message);
        $template->setFormula1($formula);

        for ($r = $startRow; $r <= $endRow; $r++) {
            $sheet->getCell("{$colLetter}{$r}")->setDataValidation(clone $template);
        }
    }

    public static function applyTextLengthValidation(
        Worksheet $sheet,
        string $colLetter,
        int $startRow,
        int $endRow,
        int $min,
        int $max,
        bool $allowBlank = true,
        string $errorStyle = \PhpOffice\PhpSpreadsheet\Cell\DataValidation::STYLE_STOP,
        string $title = 'Panjang Karakter',
        string $message = 'Panjang teks tidak memenuhi batas yang ditentukan.'
    ): void {
        if ($endRow < $startRow) {
            return;
        }

        $template = new \PhpOffice\PhpSpreadsheet\Cell\DataValidation();
        $template->setType(\PhpOffice\PhpSpreadsheet\Cell\DataValidation::TYPE_TEXTLENGTH);
        $template->setOperator(\PhpOffice\PhpSpreadsheet\Cell\DataValidation::OPERATOR_BETWEEN);
        $template->setErrorStyle($errorStyle);
        $template->setAllowBlank($allowBlank);
        $template->setShowInputMessage(true);
        $template->setShowErrorMessage(true);
        $template->setPromptTitle($title);
        $template->setPrompt($message);
        $template->setErrorTitle($title);
        $template->setError($message);
        $template->setFormula1((string) $min);
        $template->setFormula2((string) $max);

        for ($r = $startRow; $r <= $endRow; $r++) {
            $sheet->getCell("{$colLetter}{$r}")->setDataValidation(clone $template);
        }
    }

    public static function applyWholeMinValidation(
        Worksheet $sheet,
        string $colLetter,
        int $startRow,
        int $endRow,
        int $min = 0,
        bool $allowBlank = true,
        string $errorStyle = \PhpOffice\PhpSpreadsheet\Cell\DataValidation::STYLE_STOP,
        string $title = 'Angka Bulat Wajib Valid',
        string $message = 'Isi menggunakan angka bulat.'
    ): void {
        if ($endRow < $startRow) {
            return;
        }

        $template = new \PhpOffice\PhpSpreadsheet\Cell\DataValidation();
        $template->setType(\PhpOffice\PhpSpreadsheet\Cell\DataValidation::TYPE_WHOLE);
        $template->setOperator(\PhpOffice\PhpSpreadsheet\Cell\DataValidation::OPERATOR_GREATERTHANOREQUAL);
        $template->setErrorStyle($errorStyle);
        $template->setAllowBlank($allowBlank);
        $template->setShowInputMessage(true);
        $template->setShowErrorMessage(true);
        $template->setPromptTitle($title);
        $template->setPrompt($message);
        $template->setErrorTitle($title);
        $template->setError($message);
        $template->setFormula1((string) $min);

        for ($r = $startRow; $r <= $endRow; $r++) {
            $sheet->getCell("{$colLetter}{$r}")->setDataValidation(clone $template);
        }
    }

    /**
     * Terapkan validasi format email langsung pada sel Excel (TYPE_CUSTOM dengan STYLE_STOP).
     */
    public static function applyEmailValidation(
        Worksheet $sheet,
        string $colLetter,
        int $startRow,
        int $endRow,
        bool $allowBlank = false,
        string $title = 'Format Email Wajib Valid',
        string $message = 'Isi alamat email aktif dengan format yang benar (contoh: nama@domain.com) tanpa spasi.'
    ): void {
        if ($endRow < $startRow) {
            return;
        }

        $colLetter = strtoupper(trim($colLetter));

        for ($r = $startRow; $r <= $endRow; $r++) {
            $cellRef = "{$colLetter}{$r}";
            $trimmed = "TRIM({$cellRef})";
            $atPos = "FIND(\"@\",{$trimmed})";
            $formula = "=AND(LEN({$trimmed})>=5,ISERROR(FIND(\" \",{$trimmed})),ISERROR(FIND(\"..\",{$trimmed})),{$atPos}>1,ISERROR(FIND(\"@\",{$trimmed},{$atPos}+1)),FIND(\".\",{$trimmed},{$atPos}+2)>{$atPos}+1,RIGHT({$trimmed},1)<>\".\")";

            $dv = new \PhpOffice\PhpSpreadsheet\Cell\DataValidation();
            $dv->setType(\PhpOffice\PhpSpreadsheet\Cell\DataValidation::TYPE_CUSTOM);
            $dv->setErrorStyle(\PhpOffice\PhpSpreadsheet\Cell\DataValidation::STYLE_STOP);
            $dv->setAllowBlank($allowBlank);
            $dv->setShowInputMessage(true);
            $dv->setShowErrorMessage(true);
            $dv->setPromptTitle($title);
            $dv->setPrompt($message);
            $dv->setErrorTitle($title);
            $dv->setError($message);
            $dv->setFormula1($formula);

            $sheet->getCell($cellRef)->setDataValidation($dv);
        }
    }

    /**
     * Validasi format email pada sisi server saat import Excel.
     */
    public static function validateEmailValue(
        mixed $value,
        string $fieldLabel,
        int $rowNum,
        bool $required = true
    ): string {
        $clean = strtolower(trim((string) ($value ?? '')));
        if ($clean === '') {
            if ($required) {
                throw new \InvalidArgumentException("Baris {$rowNum}: {$fieldLabel} wajib diisi dengan format email yang valid (contoh: nama@domain.com).");
            }

            return '';
        }

        if (strlen($clean) > 255 || filter_var($clean, FILTER_VALIDATE_EMAIL) === false) {
            throw new \InvalidArgumentException("Baris {$rowNum}: {$fieldLabel} \"{$clean}\" bukan format email yang valid (contoh: nama@domain.com).");
        }

        return $clean;
    }

    /**
     * Format ringkasan kumpulan error validasi agar mudah dibaca pengguna.
     *
     * @param  array<int, string>  $errors
     */
    public static function formatValidationErrors(array $errors, int $maxShow = 5): string
    {
        $preview = array_slice($errors, 0, $maxShow);
        $extra = count($errors) > $maxShow
            ? ' (+' . (count($errors) - $maxShow) . ' kesalahan lainnya)'
            : '';

        return 'Validasi Excel gagal: ' . implode(' | ', $preview) . $extra;
    }

    /**
     * Tangani endpoint import Excel Data Master secara terpadu:
     * mendukung mode dry-run (`validate_only=1`, JSON) dan commit import (Inertia Redirect).
     *
     * @param  callable(array<string, mixed>, bool): array<string, mixed>  $runner
     * @param  callable(array<string, mixed>): string  $successMessageFormatter
     */
    public static function handleExcelImportRequest(
        \Illuminate\Http\Request $request,
        callable $runner,
        callable $successMessageFormatter
    ): \Symfony\Component\HttpFoundation\Response {
        $validated = $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,xls', 'max:5120'],
            'mode' => ['nullable', 'string', 'in:upsert,create_only'],
            'berlaku_mulai' => ['nullable', 'date'],
            'alasan_perubahan' => ['nullable', 'string', 'max:255'],
            'validate_only' => ['nullable', 'boolean'],
        ], [
            'file.required' => 'Pilih file Excel (.xlsx atau .xls) terlebih dahulu.',
            'file.file' => 'File Excel yang diunggah tidak valid.',
            'file.mimes' => 'Format file harus .xlsx atau .xls.',
            'file.max' => 'Ukuran file Excel maksimal 5 MB.',
        ]);

        $validateOnly = $request->boolean('validate_only');

        try {
            $res = $runner($validated, $validateOnly);
        } catch (\InvalidArgumentException $e) {
            if ($validateOnly || $request->expectsJson()) {
                return response()->json([
                    'valid' => false,
                    'message' => $e->getMessage(),
                ], 422);
            }

            return back()->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            report($e);
            $fallbackMsg = 'Gagal memproses file Excel. Pastikan menggunakan template resmi SIPEGE.';
            if ($validateOnly || $request->expectsJson()) {
                return response()->json([
                    'valid' => false,
                    'message' => $fallbackMsg,
                ], 422);
            }

            return back()->with('error', $fallbackMsg);
        }

        if ($validateOnly) {
            return response()->json([
                'valid' => true,
                'summary' => $res,
            ]);
        }

        return back()->with('success', $successMessageFormatter($res));
    }
}
