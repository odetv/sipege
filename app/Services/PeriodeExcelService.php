<?php

namespace App\Services;

use App\Models\Periode;
use App\Models\UnitSppg;
use App\Support\MasterExcelHelper;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

class PeriodeExcelService
{
    public const COLUMNS = [
        ['key' => 'no', 'label' => 'No', 'width' => 6, 'int' => true],
        ['key' => 'nomor_periode', 'label' => 'Nomor Periode', 'width' => 16, 'int' => true],
        ['key' => 'tanggal_mulai', 'label' => 'Tanggal Mulai (YYYY-MM-DD)', 'width' => 24, 'text' => true],
        ['key' => 'tanggal_selesai', 'label' => 'Tanggal Selesai (YYYY-MM-DD)', 'width' => 24, 'text' => true],
        ['key' => 'is_penyesuaian', 'label' => 'Periode Penyesuaian (Ya/Tidak)', 'width' => 24],
        ['key' => 'tampilkan_di_list', 'label' => 'Tampilkan Di List (Ya/Tidak)', 'width' => 24],
        ['key' => 'status_otomatis', 'label' => 'Status Otomatis', 'width' => 18],
        ['key' => 'durasi_hari', 'label' => 'Durasi (Hari)', 'width' => 14, 'int' => true],
        ['key' => 'keterangan', 'label' => 'Keterangan', 'width' => 36],
    ];

    public const HEADER_MAP = [
        'no' => 'no',
        'nomor_periode' => 'nomor_periode',
        'periode' => 'nomor_periode',
        'tanggal_mulai' => 'tanggal_mulai',
        'tgl_mulai' => 'tanggal_mulai',
        'tanggal_selesai' => 'tanggal_selesai',
        'tgl_selesai' => 'tanggal_selesai',
        'periode_penyesuaian' => 'is_penyesuaian',
        'is_penyesuaian' => 'is_penyesuaian',
        'tampilkan_di_list' => 'tampilkan_di_list',
        'status_otomatis' => 'status_otomatis',
        'durasi' => 'durasi_hari',
        'keterangan' => 'keterangan',
    ];

    public function buildTemplateSpreadsheet(?UnitSppg $unitSppg = null): Spreadsheet
    {
        return $this->buildWorkbook(collect(), $unitSppg, true);
    }

    public function buildExportSpreadsheet(Collection $periodes, ?UnitSppg $unitSppg = null): Spreadsheet
    {
        return $this->buildWorkbook($periodes, $unitSppg, false);
    }

    private function buildWorkbook(Collection $periodes, ?UnitSppg $unitSppg, bool $isTemplate): Spreadsheet
    {
        $spreadsheet = new Spreadsheet();
        $spreadsheet->getProperties()
            ->setCreator('SIPEGE - Sistem Pengelolaan SPPG')
            ->setTitle($isTemplate ? 'Template Import Periode Operasional' : 'Export Data Periode Operasional');

        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Daftar Periode');
        MasterExcelHelper::setupHeader($sheet, self::COLUMNS, '1E3A8A');

        $rowIndex = 2;
        if (!$isTemplate) {
            foreach ($periodes as $idx => $p) {
                $durasi = ($p->tanggal_mulai && $p->tanggal_selesai)
                    ? ($p->tanggal_mulai->diffInDays($p->tanggal_selesai) + 1)
                    : 0;

                MasterExcelHelper::writeRow($sheet, $rowIndex, self::COLUMNS, [
                    'no' => $idx + 1,
                    'nomor_periode' => (int) $p->nomor_periode,
                    'tanggal_mulai' => $p->tanggal_mulai?->toDateString() ?? '',
                    'tanggal_selesai' => $p->tanggal_selesai?->toDateString() ?? '',
                    'is_penyesuaian' => $p->is_penyesuaian ? 'Ya' : 'Tidak',
                    'tampilkan_di_list' => ($p->tampilkan_di_list ?? true) ? 'Ya' : 'Tidak',
                    'status_otomatis' => ucfirst(str_replace('_', ' ', (string) $p->status)),
                    'durasi_hari' => $durasi,
                    'keterangan' => (string) ($p->keterangan ?? ''),
                ]);
                $rowIndex++;
            }
        }

        $maxStyledRow = $isTemplate ? 60 : max(30, $rowIndex + 25);
        MasterExcelHelper::styleDataRange($sheet, count(self::COLUMNS), $maxStyledRow);

        for ($r = 2; $r <= $maxStyledRow; $r++) {
            $sheet->setCellValue("A{$r}", "=IF(COUNTA(B{$r})=0,\"\",ROW()-1)");
            $sheet->setCellValue(
                "G{$r}",
                "=IF(OR(C{$r}=\"\",D{$r}=\"\"),\"\",IFERROR(IF(TODAY()<IF(ISNUMBER(C{$r}),C{$r},DATEVALUE(C{$r})),\"Akan Datang\",IF(TODAY()>IF(ISNUMBER(D{$r}),D{$r},DATEVALUE(D{$r})),\"Selesai\",\"Aktif\")),\"\"))"
            );
            $sheet->setCellValue(
                "H{$r}",
                "=IF(OR(C{$r}=\"\",D{$r}=\"\"),\"\",IFERROR(IF(ISNUMBER(D{$r}),D{$r},DATEVALUE(D{$r}))-IF(ISNUMBER(C{$r}),C{$r},DATEVALUE(C{$r}))+1,\"\"))"
            );
        }

        MasterExcelHelper::applyWholeMinValidation($sheet, 'B', 2, $maxStyledRow, 1, false, DataValidation::STYLE_STOP, 'Nomor Periode Wajib', 'Isi Nomor Periode dengan angka bulat >= 1.');
        MasterExcelHelper::applyListValidation($sheet, 'E', 2, $maxStyledRow, '"' . implode(',', MasterExcelHelper::VALID_YA_TIDAK) . '"', false, DataValidation::STYLE_STOP, 'Periode Penyesuaian', 'Pilih Ya atau Tidak dari dropdown.');
        MasterExcelHelper::applyListValidation($sheet, 'F', 2, $maxStyledRow, '"' . implode(',', MasterExcelHelper::VALID_YA_TIDAK) . '"', false, DataValidation::STYLE_STOP, 'Tampilkan Di List', 'Pilih Ya atau Tidak dari dropdown.');
        MasterExcelHelper::protectSheetAndUnlockInput($sheet, count(self::COLUMNS), 2, $maxStyledRow, ['A', 'G', 'H']);

        $unitLabel = $unitSppg ? "{$unitSppg->nama} ({$unitSppg->id_sppg})" : 'Unit SPPG';
        MasterExcelHelper::buildGuideSheet($spreadsheet, "Panduan Import & Export Data Periode - {$unitLabel}", [
            ['Header & Dropdown Terkunci', 'Baris judul (baris 1), kolom No, Status Otomatis, dan Durasi (Hari) dikunci. Periode Penyesuaian dan Tampilkan Di List wajib dipilih dari dropdown (Ya/Tidak).'],
            ['Kolom Wajib', 'Nomor Periode (angka bulat >= 1), Tanggal Mulai (YYYY-MM-DD), dan Tanggal Selesai (YYYY-MM-DD).'],
            ['Periode Penyesuaian', 'Pilih "Ya" jika periode termasuk penyesuaian lampau, atau "Tidak" untuk periode berjalan normal.'],
            ['Tampilkan Di List', 'Pilih "Ya" agar periode muncul pada filter dropdown modul keuangan/gizi, atau "Tidak" untuk menyembunyikan.'],
            ['Status & Durasi Otomatis', 'Kolom No, Status Otomatis (Aktif/Selesai/Akan Datang), dan Durasi (Hari) langsung terhitung otomatis di Excel begitu Tanggal Mulai & Tanggal Selesai diisi.'],
        ]);

        $spreadsheet->setActiveSheetIndex(0);

        return $spreadsheet;
    }

    /**
     * @return array{created: int, updated: int, skipped: int, total: int}
     */
    public function importFromPath(string $filePath, int $unitSppgId, string $mode = 'upsert', bool $dryRun = false): array
    {
        $spreadsheet = MasterExcelHelper::loadReadOnly($filePath);
        $sheet = $spreadsheet->getSheetByName('Daftar Periode') ?: $spreadsheet->getSheet(0);
        $rows = MasterExcelHelper::parseSheetRows($sheet, self::HEADER_MAP);

        if (empty($rows)) {
            throw new \InvalidArgumentException('Tidak ada baris data periode yang dapat diimpor dari file Excel.');
        }

        $existingNumbers = Periode::where('unit_sppg_id', $unitSppgId)
            ->pluck('id', 'nomor_periode')
            ->all();

        $errors = [];
        $prepared = [];
        $created = 0;
        $updated = 0;
        $skipped = 0;
        $seenNumbers = [];

        foreach ($rows as $row) {
            $rowNum = (int) ($row['_row_number'] ?? 0);
            $nomor = MasterExcelHelper::parseIntValue($row['nomor_periode'] ?? null, 0);
            $mulai = MasterExcelHelper::parseDateValue($row['tanggal_mulai'] ?? null);
            $selesai = MasterExcelHelper::parseDateValue($row['tanggal_selesai'] ?? null);

            if ($nomor < 1 || !$mulai || !$selesai) {
                $errors[] = "Baris {$rowNum}: Nomor Periode (>= 1), Tanggal Mulai, dan Tanggal Selesai wajib diisi dengan format valid (YYYY-MM-DD).";
                continue;
            }

            if (Carbon::parse($selesai)->lt(Carbon::parse($mulai))) {
                $errors[] = "Baris {$rowNum}: Tanggal Selesai ({$selesai}) tidak boleh lebih awal dari Tanggal Mulai ({$mulai}).";
                continue;
            }

            $isExisting = isset($existingNumbers[$nomor]) || isset($seenNumbers[$nomor]);
            if ($isExisting) {
                if ($mode === 'create_only') {
                    $skipped++;
                    continue;
                }
                $updated++;
            } else {
                $seenNumbers[$nomor] = true;
                $created++;
            }

            $prepared[] = [
                'unit_sppg_id' => $unitSppgId,
                'nomor_periode' => $nomor,
                'tanggal_mulai' => $mulai,
                'tanggal_selesai' => $selesai,
                'is_penyesuaian' => MasterExcelHelper::parseBooleanLabel($row['is_penyesuaian'] ?? 'Tidak', false),
                'tampilkan_di_list' => MasterExcelHelper::parseBooleanLabel($row['tampilkan_di_list'] ?? 'Ya', true),
                'keterangan' => ($ket = trim((string) ($row['keterangan'] ?? ''))) !== '' ? $ket : null,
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
                'total' => count($rows),
            ];
        }

        DB::transaction(function () use ($prepared, $unitSppgId) {
            foreach ($prepared as $payload) {
                $existing = Periode::where('unit_sppg_id', $unitSppgId)
                    ->where('nomor_periode', $payload['nomor_periode'])
                    ->first();

                if ($existing) {
                    $existing->update($payload);
                } else {
                    Periode::create($payload);
                }
            }
        });

        return [
            'created' => $created,
            'updated' => $updated,
            'skipped' => $skipped,
            'total' => count($rows),
        ];
    }
}
