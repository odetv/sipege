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
        ['key' => 'jenis_bank', 'label' => 'Jenis Bank', 'width' => 14],
        ['key' => 'nomor_rekening', 'label' => 'Nomor Rekening', 'width' => 22, 'text' => true],
        ['key' => 'jam_kerja', 'label' => 'Jam Kerja', 'width' => 16, 'text' => true],
        ['key' => 'gaji_harian_bgn', 'label' => 'Gaji Harian BGN (Rp)', 'width' => 18, 'int' => true],
        ['key' => 'bonus_harian_mitra', 'label' => 'Bonus Harian Mitra (Rp)', 'width' => 18, 'int' => true],
        ['key' => 'iuran_bpjs_tk', 'label' => 'Iuran BPJS TK (Rp)', 'width' => 16, 'int' => true],
        ['key' => 'status', 'label' => 'Status (Aktif/Nonaktif)', 'width' => 16],
        ['key' => 'keterangan', 'label' => 'Keterangan', 'width' => 30],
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
                    'keterangan' => (string) ($p->keterangan ?? ''),
                ]);
                $rowIndex++;
            }
        }

        $maxStyledRow = $isTemplate ? 100 : max(2, $rowIndex - 1);
        MasterExcelHelper::styleDataRange($sheet, count(self::COLUMNS), $maxStyledRow);

        if ($isTemplate) {
            $this->applyDropdown($sheet, 'E', 2, $maxStyledRow, '"L,P"');
            $this->applyDropdown($sheet, 'R', 2, $maxStyledRow, '"Aktif,Nonaktif"');
        }

        $unitLabel = $unitSppg ? "{$unitSppg->nama} ({$unitSppg->id_sppg})" : 'Unit SPPG';
        MasterExcelHelper::buildGuideSheet($spreadsheet, "Panduan Import & Export Daftar Petugas - {$unitLabel}", [
            ['Kunci Sinkronisasi', 'NIK digunakan sebagai kunci utama saat mode Perbarui (Upsert). Jika NIK sudah terdaftar di unit ini, datanya diperbarui; jika belum, data baru ditambahkan.'],
            ['Kolom Wajib', 'Nama Lengkap, NIK (maksimal 20 karakter), Jenis Kelamin (L/P), Jabatan, dan Status (Aktif/Nonaktif).'],
            ['Format Tanggal Lahir', 'Gunakan format YYYY-MM-DD (contoh: 1995-08-17).'],
            ['Multi Jabatan', 'Untuk lebih dari 1 jabatan, pisahkan dengan tanda koma (contoh: Koordinator, Chef).'],
            ['Nominal Rupiah', 'Isi angka tanpa titik/huruf Rp pada Gaji Harian BGN, Bonus Harian Mitra, dan Iuran BPJS TK.'],
        ]);

        $spreadsheet->setActiveSheetIndex(0);

        return $spreadsheet;
    }

    private function applyDropdown(Worksheet $sheet, string $col, int $startRow, int $endRow, string $formula): void
    {
        for ($r = $startRow; $r <= $endRow; $r++) {
            $val = $sheet->getCell("{$col}{$r}")->getDataValidation();
            $val->setType(DataValidation::TYPE_LIST);
            $val->setErrorStyle(DataValidation::STYLE_INFORMATION);
            $val->setAllowBlank(true);
            $val->setShowDropDown(true);
            $val->setFormula1($formula);
        }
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
        $sheet = $spreadsheet->getSheetByName('Daftar Petugas') ?: $spreadsheet->getSheet(0);
        $rows = MasterExcelHelper::parseSheetRows($sheet, self::HEADER_MAP);

        if (empty($rows)) {
            throw new \InvalidArgumentException('Tidak ada baris data petugas yang dapat diimpor dari file Excel.');
        }

        $dateStr = MasterHistoryService::normalizeDate($effectiveDate);
        $reason = trim((string) $alasan) ?: 'Import data petugas dari Excel';

        $created = 0;
        $updated = 0;
        $skipped = 0;

        DB::transaction(function () use ($rows, $unitSppgId, $actorId, $dateStr, $mode, $reason, &$created, &$updated, &$skipped) {
            $nextUrutan = (int) (Petugas::where('unit_sppg_id', $unitSppgId)->max('urutan') ?? 0) + 1;

            foreach ($rows as $row) {
                $nama = trim((string) ($row['nama'] ?? ''));
                $nik = preg_replace('/\s+/', '', trim((string) ($row['nik'] ?? ''))) ?? '';
                $rowNum = (int) ($row['_row_number'] ?? 0);

                if ($nama === '' || $nik === '') {
                    throw new \InvalidArgumentException("Baris {$rowNum}: Nama Lengkap dan NIK wajib diisi.");
                }
                if (mb_strlen($nik) > 20) {
                    throw new \InvalidArgumentException("Baris {$rowNum}: NIK maksimal 20 karakter.");
                }

                // Tolak jika NIK sudah dipakai Unit SPPG lain untuk mencegah kebocoran lintas tenant
                $crossTenant = Petugas::withTrashed()
                    ->where('nik', $nik)
                    ->where('unit_sppg_id', '!=', $unitSppgId)
                    ->exists();
                if ($crossTenant) {
                    throw new \InvalidArgumentException("Baris {$rowNum}: NIK {$nik} sudah terdaftar pada Unit SPPG lain.");
                }

                $jkRaw = strtoupper(trim((string) ($row['jenis_kelamin'] ?? 'L')));
                $jk = str_starts_with($jkRaw, 'P') ? 'P' : 'L';
                $statusRaw = strtolower(trim((string) ($row['status'] ?? 'Aktif')));
                $status = $statusRaw === 'nonaktif' ? 'Nonaktif' : 'Aktif';

                $payload = [
                    'unit_sppg_id' => $unitSppgId,
                    'urutan' => ($u = MasterExcelHelper::parseIntValue($row['urutan'] ?? null, 0)) > 0 ? $u : $nextUrutan++,
                    'nama' => $nama,
                    'nik' => $nik,
                    'jenis_kelamin' => $jk,
                    'tempat_lahir' => trim((string) ($row['tempat_lahir'] ?? '')) ?: '-',
                    'tanggal_lahir' => MasterExcelHelper::parseDateValue($row['tanggal_lahir'] ?? null, '1990-01-01'),
                    'alamat' => trim((string) ($row['alamat'] ?? '')) ?: '-',
                    'no_telp' => trim((string) ($row['no_telp'] ?? '')) ?: '-',
                    'email' => trim((string) ($row['email'] ?? '')) ?: '-',
                    'jabatan' => Petugas::normalizeJabatan((string) ($row['jabatan'] ?? '')) ?: Petugas::JABATAN_PERSIAPAN,
                    'jenis_bank' => trim((string) ($row['jenis_bank'] ?? '')) ?: 'BNI',
                    'nomor_rekening' => trim((string) ($row['nomor_rekening'] ?? '')) ?: null,
                    'jam_kerja' => trim((string) ($row['jam_kerja'] ?? '')) ?: '07.00 - 16.00',
                    'gaji_harian_bgn' => MasterExcelHelper::parseIntValue($row['gaji_harian_bgn'] ?? 0),
                    'bonus_harian_mitra' => MasterExcelHelper::parseIntValue($row['bonus_harian_mitra'] ?? 0),
                    'iuran_bpjs_tk' => MasterExcelHelper::parseIntValue($row['iuran_bpjs_tk'] ?? 0),
                    'status' => $status,
                    'keterangan' => ($ket = trim((string) ($row['keterangan'] ?? ''))) !== '' ? $ket : null,
                ];

                $existing = Petugas::withTrashed()
                    ->where('unit_sppg_id', $unitSppgId)
                    ->where('nik', $nik)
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
                    MasterHistoryService::recordPetugasVersion($existing->fresh(), $dateStr, 'versioned', $reason, $actorId);
                    $updated++;
                } else {
                    $petugas = Petugas::create($payload);
                    MasterHistoryService::recordPetugasVersion($petugas->fresh(), $dateStr, 'versioned', $reason, $actorId);
                    $created++;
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
