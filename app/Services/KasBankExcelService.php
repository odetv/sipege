<?php

namespace App\Services;

use App\Models\KeuanganSaldoAwal;
use App\Models\RekeningBank;
use App\Models\UnitSppg;
use App\Support\MasterExcelHelper;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

class KasBankExcelService
{
    public const REKENING_COLUMNS = [
        ['key' => 'no', 'label' => 'No', 'width' => 6, 'int' => true],
        ['key' => 'jenis_bank', 'label' => 'Jenis Bank', 'width' => 18],
        ['key' => 'nama_bank_lainnya', 'label' => 'Nama Bank Lainnya', 'width' => 22],
        ['key' => 'nama_rekening', 'label' => 'Nama Pemilik / Rekening', 'width' => 28],
        ['key' => 'nomor_rekening', 'label' => 'Nomor Rekening', 'width' => 24, 'text' => true],
        ['key' => 'nomor_virtual_account', 'label' => 'Nomor Virtual Account (VA)', 'width' => 24, 'text' => true],
        ['key' => 'kantor_cabang', 'label' => 'Kantor Cabang', 'width' => 24],
        ['key' => 'is_utama', 'label' => 'Rekening Utama (Ya/Tidak)', 'width' => 20],
        ['key' => 'status_aktif', 'label' => 'Status (Aktif/Nonaktif)', 'width' => 18],
        ['key' => 'keterangan', 'label' => 'Keterangan', 'width' => 30],
    ];

    public const SALDO_AWAL_COLUMNS = [
        ['key' => 'tanggal', 'label' => 'Tanggal Saldo Awal (YYYY-MM-DD)', 'width' => 26, 'text' => true],
        ['key' => 'nominal', 'label' => 'Nominal Saldo Awal (Rp)', 'width' => 24, 'float' => true],
        ['key' => 'is_locked', 'label' => 'Status Kunci (Ya/Tidak)', 'width' => 20],
        ['key' => 'keterangan', 'label' => 'Keterangan', 'width' => 40],
    ];

    public const REKENING_HEADER_MAP = [
        'no' => 'no',
        'jenis_bank' => 'jenis_bank',
        'nama_bank_lainnya' => 'nama_bank_lainnya',
        'nama_pemilik_rekening' => 'nama_rekening',
        'nama_rekening' => 'nama_rekening',
        'nomor_rekening' => 'nomor_rekening',
        'no_rekening' => 'nomor_rekening',
        'nomor_virtual_account' => 'nomor_virtual_account',
        'virtual_account' => 'nomor_virtual_account',
        'kantor_cabang' => 'kantor_cabang',
        'rekening_utama' => 'is_utama',
        'is_utama' => 'is_utama',
        'status' => 'status_aktif',
        'status_aktif' => 'status_aktif',
        'keterangan' => 'keterangan',
    ];

    public const SALDO_AWAL_HEADER_MAP = [
        'tanggal_saldo_awal' => 'tanggal',
        'tanggal' => 'tanggal',
        'nominal_saldo_awal' => 'nominal',
        'nominal' => 'nominal',
        'status_kunci' => 'is_locked',
        'is_locked' => 'is_locked',
        'keterangan' => 'keterangan',
    ];

    public function buildTemplateSpreadsheet(?UnitSppg $unitSppg = null): Spreadsheet
    {
        return $this->buildWorkbook(collect(), null, $unitSppg, true);
    }

    public function buildExportSpreadsheet(Collection $rekeningList, ?KeuanganSaldoAwal $saldoAwal, ?UnitSppg $unitSppg = null): Spreadsheet
    {
        return $this->buildWorkbook($rekeningList, $saldoAwal, $unitSppg, false);
    }

    private function buildWorkbook(Collection $rekeningList, ?KeuanganSaldoAwal $saldoAwal, ?UnitSppg $unitSppg, bool $isTemplate): Spreadsheet
    {
        $spreadsheet = new Spreadsheet();
        $spreadsheet->getProperties()
            ->setCreator('SIPEGE - Sistem Pengelolaan SPPG')
            ->setTitle($isTemplate ? 'Template Import Kas & Bank SPPG' : 'Export Data Kas & Bank SPPG');

        $rekSheet = $spreadsheet->getActiveSheet();
        $rekSheet->setTitle('Rekening Bank');
        MasterExcelHelper::setupHeader($rekSheet, self::REKENING_COLUMNS, '0F172A');

        $saldoSheet = $spreadsheet->createSheet();
        $saldoSheet->setTitle('Saldo Awal');
        MasterExcelHelper::setupHeader($saldoSheet, self::SALDO_AWAL_COLUMNS, '047857');

        $rekRow = 2;
        if (!$isTemplate) {
            foreach ($rekeningList as $idx => $rek) {
                MasterExcelHelper::writeRow($rekSheet, $rekRow, self::REKENING_COLUMNS, [
                    'no' => $idx + 1,
                    'jenis_bank' => (string) ($rek->jenis_bank ?? ''),
                    'nama_bank_lainnya' => (string) ($rek->nama_bank_lainnya ?? ''),
                    'nama_rekening' => (string) ($rek->nama_rekening ?? ''),
                    'nomor_rekening' => (string) ($rek->nomor_rekening ?? ''),
                    'nomor_virtual_account' => (string) ($rek->nomor_virtual_account ?? ''),
                    'kantor_cabang' => (string) ($rek->kantor_cabang ?? ''),
                    'is_utama' => $rek->is_utama ? 'Ya' : 'Tidak',
                    'status_aktif' => ($rek->status_aktif ?? true) ? 'Aktif' : 'Nonaktif',
                    'keterangan' => (string) ($rek->keterangan ?? ''),
                ]);
                $rekRow++;
            }

            if ($saldoAwal) {
                MasterExcelHelper::writeRow($saldoSheet, 2, self::SALDO_AWAL_COLUMNS, [
                    'tanggal' => $saldoAwal->tanggal?->toDateString() ?? now()->toDateString(),
                    'nominal' => (float) ($saldoAwal->nominal ?? 0),
                    'is_locked' => ($saldoAwal->is_locked ?? true) ? 'Ya' : 'Tidak',
                    'keterangan' => (string) ($saldoAwal->keterangan ?? ''),
                ]);
            }
        }

        $maxRekRow = $isTemplate ? 35 : max(20, $rekRow + 15);
        $maxSaldoRow = 10;

        MasterExcelHelper::styleDataRange($rekSheet, count(self::REKENING_COLUMNS), $maxRekRow);
        MasterExcelHelper::styleDataRange($saldoSheet, count(self::SALDO_AWAL_COLUMNS), $maxSaldoRow);

        for ($r = 2; $r <= $maxRekRow; $r++) {
            $rekSheet->setCellValue("A{$r}", "=IF(COUNTA(D{$r})=0,\"\",ROW()-1)");
        }

        MasterExcelHelper::buildHiddenReferenceSheet($spreadsheet, [
            ['header' => 'Jenis Bank', 'items' => MasterExcelHelper::VALID_BANKS_WITH_OTHER, 'width' => 22],
        ]);

        MasterExcelHelper::applyListValidation(
            $rekSheet,
            'B',
            2,
            $maxRekRow,
            MasterExcelHelper::sheetRangeFormula('_Referensi', 'A', 2, count(MasterExcelHelper::VALID_BANKS_WITH_OTHER) + 1),
            false,
            DataValidation::STYLE_STOP,
            'Jenis Bank Wajib dari Dropdown',
            'Pilih Jenis Bank dari dropdown (pilih "Lainnya" lalu isi Nama Bank Lainnya jika tidak ada di daftar).'
        );
        MasterExcelHelper::applyTextLengthValidation($rekSheet, 'D', 2, $maxRekRow, 2, 255, false, DataValidation::STYLE_STOP, 'Nama Rekening Wajib', 'Isi nama pemilik / rekening minimal 2 karakter.');
        MasterExcelHelper::applyTextLengthValidation($rekSheet, 'E', 2, $maxRekRow, 5, 50, true, DataValidation::STYLE_STOP, 'Nomor Rekening', 'Isi 5-50 digit/karakter nomor rekening.');
        MasterExcelHelper::applyTextLengthValidation($rekSheet, 'F', 2, $maxRekRow, 5, 50, true, DataValidation::STYLE_STOP, 'Nomor Virtual Account', 'Isi 5-50 digit/karakter nomor Virtual Account (VA).');
        MasterExcelHelper::applyListValidation($rekSheet, 'H', 2, $maxRekRow, '"' . implode(',', MasterExcelHelper::VALID_YA_TIDAK) . '"', false, DataValidation::STYLE_STOP, 'Rekening Utama', 'Pilih Ya atau Tidak dari dropdown.');
        MasterExcelHelper::applyListValidation($rekSheet, 'I', 2, $maxRekRow, '"' . implode(',', MasterExcelHelper::VALID_STATUS_AKTIF) . '"', false, DataValidation::STYLE_STOP, 'Status Rekening', 'Pilih Aktif atau Nonaktif dari dropdown.');
        MasterExcelHelper::protectSheetAndUnlockInput($rekSheet, count(self::REKENING_COLUMNS), 2, $maxRekRow, ['A']);

        MasterExcelHelper::applyWholeMinValidation($saldoSheet, 'B', 2, $maxSaldoRow, 0, true, DataValidation::STYLE_STOP, 'Nominal Saldo Awal', 'Isi nominal saldo awal angka >= 0.');
        MasterExcelHelper::applyListValidation($saldoSheet, 'C', 2, $maxSaldoRow, '"' . implode(',', MasterExcelHelper::VALID_YA_TIDAK) . '"', false, DataValidation::STYLE_STOP, 'Status Kunci Saldo Awal', 'Pilih Ya atau Tidak dari dropdown.');
        MasterExcelHelper::protectSheetAndUnlockInput($saldoSheet, count(self::SALDO_AWAL_COLUMNS), 2, $maxSaldoRow, []);

        $unitLabel = $unitSppg ? "{$unitSppg->nama} ({$unitSppg->id_sppg})" : 'Unit SPPG';
        MasterExcelHelper::buildGuideSheet($spreadsheet, "Panduan Import & Export Kas & Bank - {$unitLabel}", [
            ['Header & Dropdown Terkunci', 'Baris judul dan kolom No dikunci. Jenis Bank, Rekening Utama (Ya/Tidak), Status (Aktif/Nonaktif), dan Status Kunci Saldo Awal wajib dipilih dari dropdown.'],
            ['Sheet 1 (Rekening Bank)', 'Berisi daftar rekening operasional & Virtual Account (VA). Jenis Bank, Nama Pemilik/Rekening, serta Nomor Rekening/VA wajib diisi.'],
            ['Sheet 2 (Saldo Awal)', 'Opsional: isi baris Tanggal Saldo Awal (YYYY-MM-DD) & Nominal Saldo Awal (Rp) untuk menyimpan atau memperbarui saldo awal SPPG.'],
            ['Rekening Utama', 'Hanya 1 rekening yang dapat berstatus Rekening Utama ("Ya") per Unit SPPG. Jika ditandai "Ya", sistem otomatis menyesuaikan flag utama.'],
        ]);

        $spreadsheet->setActiveSheetIndex(0);

        return $spreadsheet;
    }

    /**
     * @return array{rekening_created: int, rekening_updated: int, saldo_updated: bool, created: int, updated: int, skipped: int, total: int}
     */
    public function importFromPath(string $filePath, int $unitSppgId, int $userId, string $mode = 'upsert', bool $dryRun = false): array
    {
        $spreadsheet = MasterExcelHelper::loadReadOnly($filePath);

        $rekSheet = $spreadsheet->getSheetByName('Rekening Bank') ?: $spreadsheet->getSheet(0);
        $rekRows = [];
        try {
            $rekRows = MasterExcelHelper::parseSheetRows($rekSheet, self::REKENING_HEADER_MAP);
        } catch (\InvalidArgumentException $e) {
            if (!$spreadsheet->getSheetByName('Saldo Awal')) {
                throw $e;
            }
        }

        $saldoRows = [];
        if ($saldoSheet = $spreadsheet->getSheetByName('Saldo Awal')) {
            try {
                $saldoRows = MasterExcelHelper::parseSheetRows($saldoSheet, self::SALDO_AWAL_HEADER_MAP);
            } catch (\InvalidArgumentException) {
                $saldoRows = [];
            }
        }

        if (empty($rekRows) && empty($saldoRows)) {
            throw new \InvalidArgumentException('Tidak ada data Rekening Bank atau Saldo Awal yang ditemukan untuk diimpor.');
        }

        $existingByNoRek = RekeningBank::where('unit_sppg_id', $unitSppgId)
            ->pluck('id', 'nomor_rekening')
            ->all();

        $errors = [];
        $preparedRek = [];
        $rekCreated = 0;
        $rekUpdated = 0;
        $skipped = 0;
        $seenNoRek = [];
        $currentCount = count($existingByNoRek);

        foreach ($rekRows as $row) {
            $rowNum = (int) ($row['_row_number'] ?? 0);
            $jenisBankRaw = trim((string) ($row['jenis_bank'] ?? ''));
            $namaRek = trim((string) ($row['nama_rekening'] ?? ''));
            $va = trim((string) ($row['nomor_virtual_account'] ?? ''));
            $noRek = trim((string) ($row['nomor_rekening'] ?? '')) ?: $va;

            if ($jenisBankRaw === '' || $namaRek === '' || $noRek === '') {
                $errors[] = "Sheet Rekening Bank baris {$rowNum}: Jenis Bank, Nama Pemilik/Rekening, dan Nomor Rekening/VA wajib diisi.";
                continue;
            }

            $matchedBank = $jenisBankRaw;
            foreach (MasterExcelHelper::VALID_BANKS_WITH_OTHER as $opt) {
                if (strcasecmp($jenisBankRaw, $opt) === 0) {
                    $matchedBank = $opt;
                    break;
                }
            }
            if ($matchedBank === 'Lainnya' && trim((string) ($row['nama_bank_lainnya'] ?? '')) === '') {
                $errors[] = "Sheet Rekening Bank baris {$rowNum}: Nama Bank Lainnya wajib diisi saat Jenis Bank dipilih 'Lainnya'.";
                continue;
            }

            $isExisting = isset($existingByNoRek[$noRek]) || isset($seenNoRek[$noRek]);
            if ($isExisting && $mode === 'create_only') {
                $skipped++;
                continue;
            }

            if ($isExisting) {
                $rekUpdated++;
            } else {
                $seenNoRek[$noRek] = true;
                $rekCreated++;
            }

            $isUtama = MasterExcelHelper::parseBooleanLabel($row['is_utama'] ?? 'Tidak', false);
            $preparedRek[] = [
                'unit_sppg_id' => $unitSppgId,
                'user_id' => $userId,
                'jenis_bank' => $matchedBank,
                'nama_bank_lainnya' => ($bl = trim((string) ($row['nama_bank_lainnya'] ?? ''))) !== '' ? $bl : null,
                'nama_rekening' => $namaRek,
                'nomor_rekening' => $noRek,
                'nomor_virtual_account' => $va !== '' ? $va : null,
                'kantor_cabang' => ($kc = trim((string) ($row['kantor_cabang'] ?? ''))) !== '' ? $kc : null,
                'is_utama' => $isUtama,
                'status_aktif' => MasterExcelHelper::parseBooleanLabel($row['status_aktif'] ?? 'Aktif', true),
                'keterangan' => ($ket = trim((string) ($row['keterangan'] ?? ''))) !== '' ? $ket : null,
            ];
        }

        $preparedSaldo = null;
        if (!empty($saldoRows)) {
            $firstSaldo = $saldoRows[0];
            $tglParsed = MasterExcelHelper::parseDateValue($firstSaldo['tanggal'] ?? null);
            $nominal = MasterExcelHelper::parseFloatValue($firstSaldo['nominal'] ?? 0);
            if (($firstSaldo['tanggal'] ?? '') !== '' && !$tglParsed) {
                $errors[] = 'Sheet Saldo Awal baris 2: Format Tanggal Saldo Awal tidak valid (gunakan YYYY-MM-DD).';
            } elseif ($nominal < 0) {
                $errors[] = 'Sheet Saldo Awal baris 2: Nominal Saldo Awal tidak boleh negatif.';
            } else {
                $preparedSaldo = [
                    'user_id' => $userId,
                    'tanggal' => $tglParsed ?: now()->toDateString(),
                    'nominal' => $nominal,
                    'is_locked' => MasterExcelHelper::parseBooleanLabel($firstSaldo['is_locked'] ?? 'Ya', true),
                    'keterangan' => ($k = trim((string) ($firstSaldo['keterangan'] ?? ''))) !== '' ? $k : null,
                ];
            }
        }

        if (!empty($errors)) {
            throw new \InvalidArgumentException(MasterExcelHelper::formatValidationErrors($errors));
        }

        $saldoUpdated = $preparedSaldo !== null;

        if ($dryRun) {
            return [
                'rekening_created' => $rekCreated,
                'rekening_updated' => $rekUpdated,
                'saldo_updated' => $saldoUpdated,
                'created' => $rekCreated,
                'updated' => $rekUpdated + ($saldoUpdated ? 1 : 0),
                'skipped' => $skipped,
                'total' => count($rekRows) + ($saldoUpdated ? 1 : 0),
            ];
        }

        DB::transaction(function () use ($preparedRek, $preparedSaldo, $unitSppgId, $currentCount) {
            $count = $currentCount;
            foreach ($preparedRek as $payload) {
                if ($payload['is_utama']) {
                    RekeningBank::where('unit_sppg_id', $unitSppgId)->update(['is_utama' => false]);
                }

                $existing = RekeningBank::where('unit_sppg_id', $unitSppgId)
                    ->where('nomor_rekening', $payload['nomor_rekening'])
                    ->first();

                if ($existing) {
                    $existing->update($payload);
                } else {
                    if ($count === 0) {
                        $payload['is_utama'] = true;
                    }
                    RekeningBank::create($payload);
                    $count++;
                }
            }

            if ($preparedSaldo !== null) {
                KeuanganSaldoAwal::updateOrCreate(
                    ['unit_sppg_id' => $unitSppgId],
                    $preparedSaldo
                );
            }
        });

        return [
            'rekening_created' => $rekCreated,
            'rekening_updated' => $rekUpdated,
            'saldo_updated' => $saldoUpdated,
            'created' => $rekCreated,
            'updated' => $rekUpdated + ($saldoUpdated ? 1 : 0),
            'skipped' => $skipped,
            'total' => count($rekRows) + ($saldoUpdated ? 1 : 0),
        ];
    }
}
