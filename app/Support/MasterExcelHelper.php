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

    /**
     * Stream download spreadsheet .xlsx ke response browser.
     */
    public static function streamSpreadsheet(Spreadsheet $spreadsheet, string $fileName): StreamedResponse
    {
        $safeName = preg_replace('/[^A-Za-z0-9_.\-]/', '_', $fileName) ?: 'export.xlsx';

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
                if ($fieldKey !== 'no' && $strVal !== '') {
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
}
