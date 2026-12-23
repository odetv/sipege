<?php

namespace App\Services;

use App\Models\KategoriKpm;
use App\Models\UnitSppg;
use App\Support\MasterExcelHelper;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

class KategoriKpmExcelService
{
    public const VALID_JENIS_PORSI = ['Porsi Kecil', 'Porsi Besar', 'Khusus'];

    public const COLUMNS = [
        ['key' => 'no', 'label' => 'No', 'width' => 6, 'int' => true],
        ['key' => 'urutan', 'label' => 'Urutan', 'width' => 10, 'int' => true],
        ['key' => 'nama', 'label' => 'Nama Kategori KPM', 'width' => 32],
        ['key' => 'pagu_per_porsi', 'label' => 'Pagu per Porsi (Rp)', 'width' => 20, 'int' => true],
        ['key' => 'jenis_porsi', 'label' => 'Tipe Porsi', 'width' => 18],
        ['key' => 'keterangan', 'label' => 'Deskripsi / Sasaran', 'width' => 46],
        ['key' => 'status', 'label' => 'Status', 'width' => 14],
    ];

    public const HEADER_MAP = [
        'no' => 'no',
        'urutan' => 'urutan',
        'nama_kategori_kpm' => 'nama',
        'nama_kategori' => 'nama',
        'nama' => 'nama',
        'pagu_per_porsi' => 'pagu_per_porsi',
        'pagu_per_porsi_rp' => 'pagu_per_porsi',
        'pagu' => 'pagu_per_porsi',
        'tipe_porsi' => 'jenis_porsi',
        'jenis_porsi' => 'jenis_porsi',
        'deskripsi_sasaran' => 'keterangan',
        'deskripsi' => 'keterangan',
        'keterangan' => 'keterangan',
        'status' => 'status',
    ];

    public function buildTemplateSpreadsheet(?UnitSppg $unitSppg = null): Spreadsheet
    {
        return $this->buildWorkbook(collect(), $unitSppg, true);
    }

    public function buildExportSpreadsheet(Collection $kategoriList, ?UnitSppg $unitSppg = null): Spreadsheet
    {
        return $this->buildWorkbook($kategoriList, $unitSppg, false);
    }

    private function buildWorkbook(Collection $kategoriList, ?UnitSppg $unitSppg, bool $isTemplate): Spreadsheet
    {
        $spreadsheet = new Spreadsheet();
        $spreadsheet->getProperties()
            ->setCreator('SIPEGE - Sistem Pengelolaan SPPG')
            ->setTitle($isTemplate ? 'Template Import Kategori KPM' : 'Export Data Kategori KPM');

        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Kategori KPM');
        MasterExcelHelper::setupHeader($sheet, self::COLUMNS, '1D4ED8');

        $rowIndex = 2;
        if (!$isTemplate) {
            foreach ($kategoriList as $idx => $item) {
                MasterExcelHelper::writeRow($sheet, $rowIndex, self::COLUMNS, [
                    'no' => $idx + 1,
                    'urutan' => (int) ($item->urutan ?? ($idx + 1)),
                    'nama' => (string) ($item->nama ?? ''),
                    'pagu_per_porsi' => (int) ($item->pagu_per_porsi ?? 0),
                    'jenis_porsi' => $this->normalizeJenisPorsi((string) ($item->jenis_porsi ?? 'Porsi Besar')),
                    'keterangan' => (string) ($item->keterangan ?? ''),
                    'status' => strtolower((string) ($item->status ?? 'Aktif')) === 'nonaktif' ? 'Nonaktif' : 'Aktif',
                ]);
                $rowIndex++;
            }
        }

        $maxStyledRow = $isTemplate ? 60 : max(2, $rowIndex + 25);
        MasterExcelHelper::styleDataRange($sheet, count(self::COLUMNS), $maxStyledRow);

        for ($r = 2; $r <= $maxStyledRow; $r++) {
            $sheet->setCellValue("A{$r}", "=IF(COUNTA(C{$r})=0,\"\",ROW()-1)");
        }

        MasterExcelHelper::applyWholeMinValidation(
            $sheet,
            'B',
            2,
            $maxStyledRow,
            1,
            true,
            DataValidation::STYLE_STOP,
            'Urutan Tidak Valid',
            'Urutan tampil harus angka bulat minimal 1 (boleh dikosongkan untuk urutan otomatis).'
        );
        MasterExcelHelper::applyTextLengthValidation(
            $sheet,
            'C',
            2,
            $maxStyledRow,
            2,
            150,
            false,
            DataValidation::STYLE_STOP,
            'Nama Kategori KPM Wajib Diisi',
            'Nama Kategori KPM wajib diisi antara 2 sampai 150 karakter.'
        );
        MasterExcelHelper::applyWholeMinValidation(
            $sheet,
            'D',
            2,
            $maxStyledRow,
            0,
            false,
            DataValidation::STYLE_STOP,
            'Pagu per Porsi Wajib Angka',
            'Pagu per Porsi harus berupa angka bulat >= 0 (tanpa titik/huruf Rp).'
        );
        MasterExcelHelper::applyListValidation(
            $sheet,
            'E',
            2,
            $maxStyledRow,
            '"' . implode(',', self::VALID_JENIS_PORSI) . '"',
            false,
            DataValidation::STYLE_STOP,
            'Tipe Porsi Tidak Valid',
            'Pilih Tipe Porsi dari dropdown: Porsi Kecil, Porsi Besar, atau Khusus.'
        );
        MasterExcelHelper::applyListValidation(
            $sheet,
            'G',
            2,
            $maxStyledRow,
            '"' . implode(',', MasterExcelHelper::VALID_STATUS_AKTIF) . '"',
            false,
            DataValidation::STYLE_STOP,
            'Status Kategori Tidak Valid',
            'Pilih Status dari dropdown: Aktif atau Nonaktif.'
        );

        MasterExcelHelper::protectSheetAndUnlockInput($sheet, count(self::COLUMNS), 2, $maxStyledRow, ['A']);

        $unitLabel = $unitSppg ? "{$unitSppg->nama} ({$unitSppg->id_sppg})" : 'Unit SPPG';
        MasterExcelHelper::buildGuideSheet($spreadsheet, "Panduan Import & Export Kategori KPM - {$unitLabel}", [
            ['Header & Kolom Terkunci', 'Baris judul (baris 1) dan kolom No (kolom A) dikunci agar struktur berkas selalu seragam saat diimpor kembali.'],
            ['Kunci Sinkronisasi', 'Nama Kategori KPM digunakan sebagai kunci utama pencocokan pada mode Perbarui (Upsert).'],
            ['Tipe Porsi & Status (Dropdown Terkunci)', 'Wajib memilih dari dropdown sel: Tipe Porsi (Porsi Kecil / Porsi Besar / Khusus) dan Status (Aktif / Nonaktif).'],
            ['Pagu per Porsi (Rp)', 'Isi angka bulat saja tanpa titik atau "Rp", misalnya 8000 untuk Porsi Kecil atau 10000 untuk Porsi Besar.'],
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
        $sheet = $spreadsheet->getSheetByName('Kategori KPM') ?: $spreadsheet->getSheet(0);
        $rows = MasterExcelHelper::parseSheetRows($sheet, self::HEADER_MAP);

        if (empty($rows)) {
            throw new \InvalidArgumentException('Tidak ada baris data Kategori KPM yang dapat diimpor dari file Excel.');
        }

        $existingByLowerName = KategoriKpm::where('unit_sppg_id', $unitSppgId)
            ->get()
            ->keyBy(fn ($k) => strtolower(trim((string) $k->nama)));

        $nextUrutan = (int) (KategoriKpm::where('unit_sppg_id', $unitSppgId)->max('urutan') ?? 0) + 1;
        $errors = [];
        $prepared = [];
        $created = 0;
        $updated = 0;
        $skipped = 0;
        $seenInFile = [];

        foreach ($rows as $row) {
            $rowNum = (int) ($row['_row_number'] ?? 0);
            $nama = trim((string) ($row['nama'] ?? ''));
            if ($nama === '') {
                $errors[] = "Baris {$rowNum}: Nama Kategori KPM wajib diisi.";
                continue;
            }
            if (mb_strlen($nama) > 150) {
                $errors[] = "Baris {$rowNum}: Nama Kategori KPM maksimal 150 karakter.";
                continue;
            }

            $paguRaw = $row['pagu_per_porsi'] ?? null;
            if ($paguRaw === null || $paguRaw === '') {
                $errors[] = "Baris {$rowNum}: Pagu per Porsi wajib diisi dengan angka bulat.";
                continue;
            }
            $pagu = max(0, MasterExcelHelper::parseIntValue($paguRaw, 0));

            $jenisPorsiRaw = trim((string) ($row['jenis_porsi'] ?? ''));
            $jenisPorsi = $this->normalizeJenisPorsi($jenisPorsiRaw);
            if ($jenisPorsiRaw !== '' && !in_array($jenisPorsi, self::VALID_JENIS_PORSI, true)) {
                $errors[] = "Baris {$rowNum}: Tipe Porsi \"{$jenisPorsiRaw}\" tidak valid (pilih Porsi Kecil, Porsi Besar, atau Khusus).";
                continue;
            }

            $statusRaw = strtolower(trim((string) ($row['status'] ?? 'Aktif')));
            if (!in_array($statusRaw, ['', 'aktif', 'nonaktif', 'active', 'inactive'], true)) {
                $errors[] = "Baris {$rowNum}: Status \"{$row['status']}\" harus Aktif atau Nonaktif.";
                continue;
            }
            $status = in_array($statusRaw, ['nonaktif', 'inactive'], true) ? 'Nonaktif' : 'Aktif';
            $urutanVal = MasterExcelHelper::parseIntValue($row['urutan'] ?? null, 0);

            $key = strtolower($nama);
            $existing = $existingByLowerName->get($key);
            $isUpdate = ($existing !== null) || isset($seenInFile[$key]);

            if ($isUpdate) {
                if ($mode === 'create_only') {
                    $skipped++;
                    continue;
                }
                $updated++;
            } else {
                $seenInFile[$key] = true;
                $created++;
            }

            $prepared[] = [
                'unit_sppg_id' => $unitSppgId,
                'nama' => $nama,
                'pagu_per_porsi' => $pagu,
                'jenis_porsi' => $jenisPorsi,
                'keterangan' => ($ket = trim((string) ($row['keterangan'] ?? ''))) !== '' ? $ket : null,
                'status' => $status,
                'urutan' => $urutanVal > 0 ? $urutanVal : ($existing?->urutan ?? $nextUrutan++),
                '_key' => $key,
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
            foreach ($prepared as $item) {
                $key = $item['_key'];
                unset($item['_key']);

                $existing = KategoriKpm::where('unit_sppg_id', $unitSppgId)
                    ->whereRaw('LOWER(nama) = ?', [$key])
                    ->first();

                if ($existing) {
                    $existing->update($item);
                } else {
                    KategoriKpm::create($item);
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

    private function normalizeJenisPorsi(string $raw): string
    {
        $clean = trim($raw);
        if ($clean === '') {
            return 'Porsi Besar';
        }
        $lower = strtolower($clean);
        if (str_contains($lower, 'kecil')) {
            return 'Porsi Kecil';
        }
        if (str_contains($lower, 'khusus')) {
            return 'Khusus';
        }
        if (str_contains($lower, 'besar')) {
            return 'Porsi Besar';
        }

        return $clean;
    }
}
