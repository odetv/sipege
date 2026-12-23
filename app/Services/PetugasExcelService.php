<?php

namespace App\Services;

use App\Models\Petugas;
use App\Models\UnitSppg;
use App\Support\MasterExcelHelper;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class PetugasExcelService
{
    public const VALID_JAM_KERJA = [
        '05.00 - 14.00',
        '06.00 - 15.00',
        '07.00 - 16.00',
        '08.00 - 17.00',
        '08.00 - 16.00',
        'Fleksibel / Shift',
    ];

    public const COLUMNS = [
        ['key' => 'no', 'label' => 'No', 'width' => 6, 'int' => true],
        ['key' => 'urutan', 'label' => 'Urutan', 'width' => 9, 'int' => true],
        ['key' => 'nama', 'label' => 'Nama Lengkap', 'width' => 28],
        ['key' => 'nik', 'label' => 'NIK', 'width' => 20, 'text' => true],
        ['key' => 'jenis_kelamin', 'label' => 'Jenis Kelamin (L/P)', 'width' => 16],
        ['key' => 'tempat_lahir', 'label' => 'Tempat Lahir', 'width' => 18],
        ['key' => 'tanggal_lahir', 'label' => 'Tanggal Lahir (YYYY-MM-DD)', 'width' => 20, 'text' => true],
        ['key' => 'alamat', 'label' => 'Alamat Lengkap', 'width' => 38],
        ['key' => 'no_telp', 'label' => 'No. Telepon / WA', 'width' => 18, 'text' => true],
        ['key' => 'email', 'label' => 'Email', 'width' => 28, 'text' => true],
        ['key' => 'jabatan', 'label' => 'Jabatan', 'width' => 26],
        ['key' => 'jenis_bank', 'label' => 'Jenis Bank', 'width' => 16],
        ['key' => 'nomor_rekening', 'label' => 'Nomor Rekening', 'width' => 22, 'text' => true],
        ['key' => 'jam_kerja', 'label' => 'Jam Kerja', 'width' => 18, 'text' => true],
        ['key' => 'gaji_harian_bgn', 'label' => 'Gaji Harian BGN (Rp)', 'width' => 18, 'int' => true],
        ['key' => 'bonus_harian_mitra', 'label' => 'Bonus Harian Mitra (Rp)', 'width' => 18, 'int' => true],
        ['key' => 'iuran_bpjs_tk', 'label' => 'Iuran BPJS TK (Rp)', 'width' => 16, 'int' => true],
        ['key' => 'status', 'label' => 'Status (Aktif/Nonaktif)', 'width' => 18],
        ['key' => 'tanggal_mulai_aktif', 'label' => 'Tanggal Mulai Aktif (YYYY-MM-DD)', 'width' => 22, 'text' => true],
        ['key' => 'tanggal_nonaktif', 'label' => 'Tanggal Nonaktif (YYYY-MM-DD)', 'width' => 22, 'text' => true],
        ['key' => 'keterangan', 'label' => 'Keterangan', 'width' => 30],
        ['key' => 'umur_otomatis', 'label' => 'Umur (Thn, Otomatis)', 'width' => 18, 'int' => true],
        ['key' => 'total_kompensasi_harian', 'label' => 'Total Harian (Rp, Otomatis)', 'width' => 22, 'int' => true],
    ];

    public const HEADER_MAP = [
        'no' => 'no',
        'urutan' => 'urutan',
        'nama_lengkap' => 'nama',
        'nama' => 'nama',
        'nik' => 'nik',
        'jenis_kelamin' => 'jenis_kelamin',
        'jk' => 'jenis_kelamin',
        'tempat_lahir' => 'tempat_lahir',
        'tanggal_lahir' => 'tanggal_lahir',
        'tgl_lahir' => 'tanggal_lahir',
        'alamat_lengkap' => 'alamat',
        'alamat' => 'alamat',
        'no_telepon_wa' => 'no_telp',
        'no_telp' => 'no_telp',
        'telepon' => 'no_telp',
        'email' => 'email',
        'jabatan' => 'jabatan',
        'jenis_bank' => 'jenis_bank',
        'bank' => 'jenis_bank',
        'nomor_rekening' => 'nomor_rekening',
        'no_rekening' => 'nomor_rekening',
        'jam_kerja' => 'jam_kerja',
        'gaji_harian_bgn' => 'gaji_harian_bgn',
        'bonus_harian_mitra' => 'bonus_harian_mitra',
        'iuran_bpjs_tk' => 'iuran_bpjs_tk',
        'status' => 'status',
        'tanggal_mulai_aktif' => 'tanggal_mulai_aktif',
        'tgl_mulai_aktif' => 'tanggal_mulai_aktif',
        'tanggal_nonaktif' => 'tanggal_nonaktif',
        'tgl_nonaktif' => 'tanggal_nonaktif',
        'keterangan' => 'keterangan',
    ];

    public function buildTemplateSpreadsheet(?UnitSppg $unitSppg = null): Spreadsheet
    {
        return $this->buildWorkbook(collect(), $unitSppg, true);
    }

    public function buildExportSpreadsheet(Collection $petugasList, ?UnitSppg $unitSppg = null): Spreadsheet
    {
        return $this->buildWorkbook($petugasList, $unitSppg, false);
    }

    private function buildWorkbook(Collection $petugasList, ?UnitSppg $unitSppg, bool $isTemplate): Spreadsheet
    {
        $spreadsheet = new Spreadsheet();
        $spreadsheet->getProperties()
            ->setCreator('SIPEGE - Sistem Pengelolaan SPPG')
            ->setTitle($isTemplate ? 'Template Import Petugas SPPG' : 'Export Data Petugas SPPG');

        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Daftar Petugas');
        MasterExcelHelper::setupHeader($sheet, self::COLUMNS, '0F766E');

        $rowIndex = 2;
        if (!$isTemplate) {
            foreach ($petugasList as $idx => $p) {
                MasterExcelHelper::writeRow($sheet, $rowIndex, self::COLUMNS, [
                    'no' => $idx + 1,
                    'urutan' => (int) ($p->urutan ?? ($idx + 1)),
                    'nama' => (string) ($p->nama ?? ''),
                    'nik' => (string) ($p->nik ?? ''),
                    'jenis_kelamin' => (string) ($p->jenis_kelamin ?? 'L'),
                    'tempat_lahir' => (string) ($p->tempat_lahir ?? ''),
                    'tanggal_lahir' => $p->tanggal_lahir ? $p->tanggal_lahir->format('Y-m-d') : '1990-01-01',
                    'alamat' => (string) ($p->alamat ?? ''),
                    'no_telp' => (string) ($p->no_telp ?? ''),
                    'email' => (string) ($p->email ?? ''),
                    'jabatan' => (string) ($p->jabatan ?? ''),
                    'jenis_bank' => (string) ($p->jenis_bank ?? 'BNI'),
                    'nomor_rekening' => (string) ($p->nomor_rekening ?? ''),
                    'jam_kerja' => (string) ($p->jam_kerja ?? '07.00 - 16.00'),
                    'gaji_harian_bgn' => (int) ($p->gaji_harian_bgn ?? 0),
                    'bonus_harian_mitra' => (int) ($p->bonus_harian_mitra ?? 0),
                    'iuran_bpjs_tk' => (int) ($p->iuran_bpjs_tk ?? 0),
                    'status' => (string) ($p->status ?? 'Aktif'),
                    'tanggal_mulai_aktif' => $p->tanggal_mulai_aktif ? $p->tanggal_mulai_aktif->format('Y-m-d') : '',
                    'tanggal_nonaktif' => $p->tanggal_nonaktif ? $p->tanggal_nonaktif->format('Y-m-d') : '',
                    'keterangan' => (string) ($p->keterangan ?? ''),
                ]);
                $rowIndex++;
            }
        }

        $maxStyledRow = $isTemplate ? 120 : max(40, $rowIndex + 30);
        MasterExcelHelper::styleDataRange($sheet, count(self::COLUMNS), $maxStyledRow);

        for ($r = 2; $r <= $maxStyledRow; $r++) {
            $sheet->setCellValue("A{$r}", "=IF(COUNTA(C{$r})=0,\"\",ROW()-1)");
            $sheet->setCellValue(
                "V{$r}",
                "=IF(G{$r}=\"\",\"\",IFERROR(INT((TODAY()-IF(ISNUMBER(G{$r}),G{$r},DATEVALUE(G{$r})))/365.25),\"\"))"
            );
            $sheet->setCellValue("W{$r}", "=IF(COUNTA(C{$r})=0,\"\",N(O{$r})+N(P{$r}))");
        }

        $jabatanItems = array_values(Petugas::JABATAN_LIST);
        MasterExcelHelper::buildHiddenReferenceSheet($spreadsheet, [
            ['header' => 'Jabatan Resmi', 'items' => $jabatanItems, 'width' => 26],
            ['header' => 'Jenis Bank', 'items' => MasterExcelHelper::VALID_BANKS_WITH_OTHER, 'width' => 20],
            ['header' => 'Jam Kerja', 'items' => self::VALID_JAM_KERJA, 'width' => 22],
        ]);

        MasterExcelHelper::applyWholeMinValidation($sheet, 'B', 2, $maxStyledRow, 1, true, DataValidation::STYLE_STOP, 'Urutan', 'Urutan harus angka bulat >= 1.');
        MasterExcelHelper::applyTextLengthValidation($sheet, 'C', 2, $maxStyledRow, 3, 255, false, DataValidation::STYLE_STOP, 'Nama Lengkap Wajib', 'Nama Lengkap wajib diisi minimal 3 karakter.');
        MasterExcelHelper::applyTextLengthValidation($sheet, 'D', 2, $maxStyledRow, 6, 20, false, DataValidation::STYLE_STOP, 'NIK Wajib Diisi', 'NIK wajib 16 digit (maksimal 20 karakter).');
        MasterExcelHelper::applyListValidation($sheet, 'E', 2, $maxStyledRow, '"L,P"', false, DataValidation::STYLE_STOP, 'Jenis Kelamin', 'Pilih L (Laki-laki) atau P (Perempuan) dari dropdown.');
        MasterExcelHelper::applyEmailValidation($sheet, 'J', 2, $maxStyledRow, false, 'Format Email Petugas Wajib Valid', 'Isi email aktif petugas dengan format benar (contoh: petugas@domain.com).');
        MasterExcelHelper::applyListValidation(
            $sheet,
            'K',
            2,
            $maxStyledRow,
            MasterExcelHelper::sheetRangeFormula('_Referensi', 'A', 2, count($jabatanItems) + 1),
            false,
            DataValidation::STYLE_WARNING,
            'Jabatan Petugas',
            'Pilih jabatan resmi dari dropdown (atau pisahkan dengan koma jika merangkap jabatan).'
        );
        MasterExcelHelper::applyListValidation(
            $sheet,
            'L',
            2,
            $maxStyledRow,
            MasterExcelHelper::sheetRangeFormula('_Referensi', 'B', 2, count(MasterExcelHelper::VALID_BANKS_WITH_OTHER) + 1),
            true,
            DataValidation::STYLE_WARNING,
            'Jenis Bank',
            'Pilih nama bank dari dropdown sel.'
        );
        MasterExcelHelper::applyListValidation(
            $sheet,
            'N',
            2,
            $maxStyledRow,
            MasterExcelHelper::sheetRangeFormula('_Referensi', 'C', 2, count(self::VALID_JAM_KERJA) + 1),
            true,
            DataValidation::STYLE_WARNING,
            'Jam Kerja',
            'Pilih jam kerja operasional dari daftar atau sesuaikan format rentang jam.'
        );
        MasterExcelHelper::applyWholeMinValidation($sheet, 'O', 2, $maxStyledRow, 0, true, DataValidation::STYLE_STOP, 'Gaji Harian BGN', 'Isi angka bulat >= 0.');
        MasterExcelHelper::applyWholeMinValidation($sheet, 'P', 2, $maxStyledRow, 0, true, DataValidation::STYLE_STOP, 'Bonus Harian Mitra', 'Isi angka bulat >= 0.');
        MasterExcelHelper::applyWholeMinValidation($sheet, 'Q', 2, $maxStyledRow, 0, true, DataValidation::STYLE_STOP, 'Iuran BPJS TK', 'Isi angka bulat >= 0.');
        MasterExcelHelper::applyListValidation(
            $sheet,
            'R',
            2,
            $maxStyledRow,
            '"' . implode(',', MasterExcelHelper::VALID_STATUS_AKTIF) . '"',
            false,
            DataValidation::STYLE_STOP,
            'Status Petugas',
            'Pilih Aktif atau Nonaktif dari dropdown.'
        );

        MasterExcelHelper::protectSheetAndUnlockInput($sheet, count(self::COLUMNS), 2, $maxStyledRow, ['A', 'V', 'W']);

        $unitLabel = $unitSppg ? "{$unitSppg->nama} ({$unitSppg->id_sppg})" : 'Unit SPPG';
        MasterExcelHelper::buildGuideSheet($spreadsheet, "Panduan Import & Export Daftar Petugas - {$unitLabel}", [
            ['Header & Dropdown Terkunci', 'Baris judul (baris 1), kolom No, Umur (Otomatis), dan Total Harian (Otomatis) dikunci. Kolom perhitungan otomatis langsung berubah saat Anda mengisi Tanggal Lahir atau Gaji/Bonus di Excel.'],
            ['Kunci Sinkronisasi', 'NIK digunakan sebagai kunci utama saat mode Perbarui (Upsert). Jika NIK sudah terdaftar di unit ini, datanya diperbarui; jika belum, data baru ditambahkan.'],
            ['Kolom Wajib', 'Nama Lengkap, NIK (16 digit, maks 20 karakter), Email (berformat email valid), Jenis Kelamin (L/P), Jabatan, dan Status (Aktif/Nonaktif).'],
            ['Format Tanggal', 'Tanggal Lahir, Tanggal Mulai Aktif, dan Tanggal Nonaktif menggunakan format YYYY-MM-DD (contoh: 1995-08-17).'],
            ['Multi Jabatan', 'Untuk lebih dari 1 jabatan, pisahkan dengan tanda koma (contoh: Koordinator, Chef); sistem menormalisasi tiap jabatan secara otomatis.'],
            ['Nominal Rupiah', 'Isi angka bulat tanpa titik/huruf Rp pada Gaji Harian BGN, Bonus Harian Mitra, dan Iuran BPJS TK.'],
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
        ?string $alasan = null,
        bool $dryRun = false
    ): array {
        $spreadsheet = MasterExcelHelper::loadReadOnly($filePath);
        $sheet = $spreadsheet->getSheetByName('Daftar Petugas') ?: $spreadsheet->getSheet(0);
        $rows = MasterExcelHelper::parseSheetRows($sheet, self::HEADER_MAP);

        if (empty($rows)) {
            throw new \InvalidArgumentException('Tidak ada baris data petugas yang dapat diimpor dari file Excel.');
        }

        $dateStr = MasterHistoryService::normalizeDate($effectiveDate);
        $reason = trim((string) $alasan) ?: 'Import data petugas dari Excel';

        $unitExistingByNik = Petugas::withTrashed()
            ->where('unit_sppg_id', $unitSppgId)
            ->get()
            ->keyBy('nik');

        $niksInFile = array_values(array_filter(array_unique(array_map(
            fn ($r) => preg_replace('/\s+/', '', trim((string) ($r['nik'] ?? ''))) ?? '',
            $rows
        ))));
        $crossTenantNiks = !empty($niksInFile)
            ? Petugas::withTrashed()
                ->whereIn('nik', $niksInFile)
                ->where('unit_sppg_id', '!=', $unitSppgId)
                ->pluck('nik')
                ->flip()
                ->all()
            : [];

        $nextUrutan = (int) (Petugas::where('unit_sppg_id', $unitSppgId)->max('urutan') ?? 0) + 1;
        $errors = [];
        $prepared = [];
        $seenNik = [];
        $created = 0;
        $updated = 0;
        $skipped = 0;

        foreach ($rows as $row) {
            $nama = trim((string) ($row['nama'] ?? ''));
            $nik = preg_replace('/\s+/', '', trim((string) ($row['nik'] ?? ''))) ?? '';
            $rowNum = (int) ($row['_row_number'] ?? 0);

            if ($nama === '' || $nik === '') {
                $errors[] = "Baris {$rowNum}: Nama Lengkap dan NIK wajib diisi.";
                continue;
            }
            if (mb_strlen($nik) > 20) {
                $errors[] = "Baris {$rowNum}: NIK maksimal 20 karakter.";
                continue;
            }
            if (isset($crossTenantNiks[$nik])) {
                $errors[] = "Baris {$rowNum}: NIK {$nik} sudah terdaftar pada Unit SPPG lain.";
                continue;
            }

            try {
                $emailValid = MasterExcelHelper::validateEmailValue($row['email'] ?? '', 'Email', $rowNum, true);
            } catch (\InvalidArgumentException $e) {
                $errors[] = $e->getMessage();
                continue;
            }

            $jkRaw = strtoupper(trim((string) ($row['jenis_kelamin'] ?? 'L')));
            $jk = str_starts_with($jkRaw, 'P') ? 'P' : 'L';
            $statusRaw = strtolower(trim((string) ($row['status'] ?? 'Aktif')));
            $status = $statusRaw === 'nonaktif' ? 'Nonaktif' : 'Aktif';

            $jabParts = array_values(array_unique(array_filter(array_map(
                fn ($part) => Petugas::normalizeJabatan(trim($part)),
                preg_split('/[,;|]+/', (string) ($row['jabatan'] ?? '')) ?: []
            ))));
            $jabatanFinal = !empty($jabParts) ? implode(', ', $jabParts) : Petugas::JABATAN_PERSIAPAN;

            $tglMulaiAktif = MasterExcelHelper::parseDateValue($row['tanggal_mulai_aktif'] ?? null, $dateStr);
            $tglNonaktifRaw = MasterExcelHelper::parseDateValue($row['tanggal_nonaktif'] ?? null);
            $tglNonaktif = $status === 'Nonaktif' ? ($tglNonaktifRaw ?: $dateStr) : null;

            $existing = $unitExistingByNik->get($nik);
            $isExistingActive = ($existing !== null && !$existing->trashed()) || isset($seenNik[$nik]);
            $isRestoreOrUpdate = ($existing !== null) || isset($seenNik[$nik]);

            if ($isExistingActive && $mode === 'create_only') {
                $skipped++;
                continue;
            }

            if ($isRestoreOrUpdate) {
                $updated++;
            } else {
                $seenNik[$nik] = true;
                $created++;
            }

            $prepared[] = [
                'unit_sppg_id' => $unitSppgId,
                'urutan' => ($u = MasterExcelHelper::parseIntValue($row['urutan'] ?? null, 0)) > 0 ? $u : $nextUrutan++,
                'nama' => $nama,
                'nik' => $nik,
                'jenis_kelamin' => $jk,
                'tempat_lahir' => trim((string) ($row['tempat_lahir'] ?? '')) ?: '-',
                'tanggal_lahir' => MasterExcelHelper::parseDateValue($row['tanggal_lahir'] ?? null, '1990-01-01'),
                'alamat' => trim((string) ($row['alamat'] ?? '')) ?: '-',
                'no_telp' => trim((string) ($row['no_telp'] ?? '')) ?: '-',
                'email' => $emailValid,
                'jabatan' => $jabatanFinal,
                'jenis_bank' => trim((string) ($row['jenis_bank'] ?? '')) ?: 'BNI',
                'nomor_rekening' => trim((string) ($row['nomor_rekening'] ?? '')) ?: null,
                'jam_kerja' => trim((string) ($row['jam_kerja'] ?? '')) ?: '07.00 - 16.00',
                'gaji_harian_bgn' => MasterExcelHelper::parseIntValue($row['gaji_harian_bgn'] ?? 0),
                'bonus_harian_mitra' => MasterExcelHelper::parseIntValue($row['bonus_harian_mitra'] ?? 0),
                'iuran_bpjs_tk' => MasterExcelHelper::parseIntValue($row['iuran_bpjs_tk'] ?? 0),
                'status' => $status,
                'tanggal_mulai_aktif' => $tglMulaiAktif,
                'tanggal_nonaktif' => $tglNonaktif,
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

        DB::transaction(function () use ($prepared, $unitSppgId, $actorId, $dateStr, $reason) {
            foreach ($prepared as $payload) {
                $existing = Petugas::withTrashed()
                    ->where('unit_sppg_id', $unitSppgId)
                    ->where('nik', $payload['nik'])
                    ->first();

                if ($existing) {
                    if ($existing->trashed()) {
                        $existing->restore();
                    }
                    $existing->update($payload);
                    MasterHistoryService::recordPetugasVersion($existing->fresh(), $dateStr, 'versioned', $reason, $actorId);
                } else {
                    $petugas = Petugas::create($payload);
                    MasterHistoryService::recordPetugasVersion($petugas->fresh(), $dateStr, 'versioned', $reason, $actorId);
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
