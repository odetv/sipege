<?php

namespace App\Services;

use App\Models\KeuanganSaldoAwal;
use App\Models\RekeningBank;
use App\Models\UnitSppg;
use App\Support\MasterExcelHelper;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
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

        MasterExcelHelper::styleDataRange($rekSheet, count(self::REKENING_COLUMNS), $isTemplate ? 30 : max(2, $rekRow - 1));
        MasterExcelHelper::styleDataRange($saldoSheet, count(self::SALDO_AWAL_COLUMNS), 2);

        $unitLabel = $unitSppg ? "{$unitSppg->nama} ({$unitSppg->id_sppg})" : 'Unit SPPG';
        MasterExcelHelper::buildGuideSheet($spreadsheet, "Panduan Import & Export Kas & Bank - {$unitLabel}", [
            ['Sheet 1 (Rekening Bank)', 'Berisi daftar rekening operasional & Virtual Account (VA). Jenis Bank, Nama Pemilik/Rekening, dan Nomor Rekening wajib diisi.'],
            ['Sheet 2 (Saldo Awal)', 'Opsional: isi 1 baris Tanggal Saldo Awal (YYYY-MM-DD) & Nominal Saldo Awal (Rp) untuk menyimpan atau memperbarui saldo awal SPPG.'],
            ['Rekening Utama', 'Hanya 1 rekening yang dapat berstatus Rekening Utama ("Ya") per Unit SPPG. Jika ditandai "Ya", sistem otomatis menyesuaikan flag utama.'],
        ]);

        $spreadsheet->setActiveSheetIndex(0);

        return $spreadsheet;
    }

    /**
     * @return array{rekening_created: int, rekening_updated: int, saldo_updated: bool}
     */
    public function importFromPath(string $filePath, int $unitSppgId, int $userId, string $mode = 'upsert'): array
    {
        $spreadsheet = MasterExcelHelper::loadReadOnly($filePath);

        $rekSheet = $spreadsheet->getSheetByName('Rekening Bank') ?: $spreadsheet->getSheet(0);
        $rekRows = [];
        try {
            $rekRows = MasterExcelHelper::parseSheetRows($rekSheet, self::REKENING_HEADER_MAP);
        } catch (\InvalidArgumentException $e) {
            // Izinkan file hanya berisi Saldo Awal jika Sheet Saldo Awal ada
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

        $rekCreated = 0;
        $rekUpdated = 0;
        $saldoUpdated = false;

        DB::transaction(function () use ($rekRows, $saldoRows, $unitSppgId, $userId, $mode, &$rekCreated, &$rekUpdated, &$saldoUpdated) {
            foreach ($rekRows as $row) {
                $rowNum = (int) ($row['_row_number'] ?? 0);
                $jenisBank = trim((string) ($row['jenis_bank'] ?? ''));
                $namaRek = trim((string) ($row['nama_rekening'] ?? ''));
                $noRek = trim((string) ($row['nomor_rekening'] ?? ''));

                if ($jenisBank === '' || $namaRek === '' || $noRek === '') {
                    throw new \InvalidArgumentException("Sheet Rekening Bank baris {$rowNum}: Jenis Bank, Nama Pemilik/Rekening, dan Nomor Rekening wajib diisi.");
                }

                $isUtama = MasterExcelHelper::parseBooleanLabel($row['is_utama'] ?? 'Tidak', false);
                if ($isUtama) {
                    RekeningBank::where('unit_sppg_id', $unitSppgId)->update(['is_utama' => false]);
                }

                $payload = [
                    'unit_sppg_id' => $unitSppgId,
                    'user_id' => $userId,
                    'jenis_bank' => $jenisBank,
                    'nama_bank_lainnya' => ($bl = trim((string) ($row['nama_bank_lainnya'] ?? ''))) !== '' ? $bl : null,
                    'nama_rekening' => $namaRek,
                    'nomor_rekening' => $noRek,
                    'nomor_virtual_account' => ($va = trim((string) ($row['nomor_virtual_account'] ?? ''))) !== '' ? $va : null,
                    'kantor_cabang' => ($kc = trim((string) ($row['kantor_cabang'] ?? ''))) !== '' ? $kc : null,
                    'is_utama' => $isUtama,
                    'status_aktif' => MasterExcelHelper::parseBooleanLabel($row['status_aktif'] ?? 'Aktif', true),
                    'keterangan' => ($ket = trim((string) ($row['keterangan'] ?? ''))) !== '' ? $ket : null,
                ];

                $existing = RekeningBank::where('unit_sppg_id', $unitSppgId)
                    ->where('nomor_rekening', $noRek)
                    ->first();

                if ($existing) {
                    if ($mode === 'create_only') {
                        continue;
                    }
                    $existing->update($payload);
                    $rekUpdated++;
                } else {
                    if (RekeningBank::where('unit_sppg_id', $unitSppgId)->count() === 0) {
                        $payload['is_utama'] = true;
                    }
                    RekeningBank::create($payload);
                    $rekCreated++;
                }
            }

            if (!empty($saldoRows)) {
                $firstSaldo = $saldoRows[0];
                $tgl = MasterExcelHelper::parseDateValue($firstSaldo['tanggal'] ?? null, now()->toDateString());
                $nominal = max(0.0, MasterExcelHelper::parseFloatValue($firstSaldo['nominal'] ?? 0));
                $isLocked = MasterExcelHelper::parseBooleanLabel($firstSaldo['is_locked'] ?? 'Ya', true);
                $ket = ($k = trim((string) ($firstSaldo['keterangan'] ?? ''))) !== '' ? $k : null;

                KeuanganSaldoAwal::updateOrCreate(
                    ['unit_sppg_id' => $unitSppgId],
                    [
                        'user_id' => $userId,
                        'tanggal' => $tgl,
                        'nominal' => $nominal,
                        'is_locked' => $isLocked,
                        'keterangan' => $ket,
                    ]
                );
                $saldoUpdated = true;
            }
        });

        return [
            'rekening_created' => $rekCreated,
            'rekening_updated' => $rekUpdated,
            'saldo_updated' => $saldoUpdated,
        ];
    }
}
