<?php

namespace App\Services;

use App\Models\Petugas;
use App\Models\PetugasHistory;
use App\Models\UnitSppg;
use App\Models\User;
use Illuminate\Support\Carbon;

class PetugasSyncService
{
    /**
     * Pastikan setiap Unit SPPG memiliki baris Petugas untuk Kepala SPPG
     * agar tampil konsisten di tabel Daftar Petugas baik untuk admin maupun member.
     */
    public static function syncKepalaSppgFromOwner(?UnitSppg $unit, ?User $owner = null, ?int $actorId = null): ?Petugas
    {
        if (!$unit || !$unit->id) {
            return null;
        }

        $existing = Petugas::where('unit_sppg_id', $unit->id)
            ->whereRaw("LOWER(REPLACE(COALESCE(jabatan, ''), '_', ' ')) LIKE ?", ['%kepala sppg%'])
            ->first();

        if ($existing) {
            return $existing;
        }

        // Jika memang pernah dihapus secara eksplisit (soft-deleted), jangan dibuat ulang otomatis.
        $wasDeleted = Petugas::onlyTrashed()
            ->where('unit_sppg_id', $unit->id)
            ->whereRaw("LOWER(REPLACE(COALESCE(jabatan, ''), '_', ' ')) LIKE ?", ['%kepala sppg%'])
            ->exists();

        if ($wasDeleted) {
            return null;
        }

        $owner = $owner
            ?: ($unit->user_id ? User::find($unit->user_id) : null)
            ?: User::where('unit_sppg_id', $unit->id)
                ->where('role', User::ROLE_ADMINISTRATOR)
                ->orderBy('id')
                ->first();

        if (!$owner) {
            return null;
        }

        $nama = trim((string) ($owner->nama_lengkap ?: $owner->nama ?: 'Kepala SPPG'));
        if ($nama === '') {
            $nama = 'Kepala SPPG';
        }

        $nik = self::resolveUniqueNik((string) ($owner->nik ?? ''), (int) $unit->id);
        $tanggalLahir = $owner->tanggal_lahir instanceof Carbon
            ? $owner->tanggal_lahir->toDateString()
            : (!empty($owner->tanggal_lahir) ? Carbon::parse($owner->tanggal_lahir)->toDateString() : '1990-01-01');

        $petugas = Petugas::create([
            'unit_sppg_id' => $unit->id,
            'urutan' => 1,
            'nama' => $nama,
            'nik' => $nik,
            'jenis_kelamin' => in_array(strtoupper((string) ($owner->jenis_kelamin ?? '')), ['L', 'P'], true)
                ? strtoupper((string) $owner->jenis_kelamin)
                : 'L',
            'tempat_lahir' => trim((string) ($owner->tempat_lahir ?: $unit->kabupaten ?: 'Indonesia')),
            'tanggal_lahir' => $tanggalLahir,
            'alamat' => trim((string) ($owner->alamat ?: $unit->alamat_lengkap ?: '-')),
            'no_telp' => trim((string) ($owner->telepon ?: '-')),
            'email' => trim((string) ($owner->email ?: '-')),
            'jabatan' => Petugas::JABATAN_KEPALA_SPPG,
            'jenis_bank' => 'BNI',
            'nomor_rekening' => null,
            'jam_kerja' => '07.00 - 16.00',
            'gaji_harian_bgn' => 0,
            'bonus_harian_mitra' => 0,
            'iuran_bpjs_tk' => 0,
            'status' => 'Aktif',
            'keterangan' => 'Sinkronisasi otomatis Kepala SPPG dari pemilik Unit SPPG',
        ]);

        PetugasHistory::create([
            'petugas_id' => $petugas->id,
            'unit_sppg_id' => $unit->id,
            'urutan' => $petugas->urutan,
            'nama' => $petugas->nama,
            'nik' => $petugas->nik,
            'jenis_kelamin' => $petugas->jenis_kelamin,
            'tempat_lahir' => $petugas->tempat_lahir,
            'tanggal_lahir' => $petugas->tanggal_lahir?->toDateString(),
            'alamat' => $petugas->alamat,
            'no_telp' => $petugas->no_telp,
            'email' => $petugas->email,
            'jabatan' => $petugas->jabatan,
            'jenis_bank' => $petugas->jenis_bank,
            'nomor_rekening' => $petugas->nomor_rekening,
            'jam_kerja' => $petugas->jam_kerja,
            'gaji_harian_bgn' => $petugas->gaji_harian_bgn,
            'bonus_harian_mitra' => $petugas->bonus_harian_mitra,
            'iuran_bpjs_tk' => $petugas->iuran_bpjs_tk,
            'status' => $petugas->status,
            'keterangan' => $petugas->keterangan,
            'snapshot_full' => $petugas->toArray(),
            'berlaku_mulai' => now()->toDateString(),
            'berlaku_sampai' => null,
            'is_koreksi' => false,
            'changed_by' => $actorId ?? $owner->id,
        ]);

        return $petugas;
    }

    public static function resolveUniqueNik(string $rawNik, int $unitId, ?int $ignorePetugasId = null): string
    {
        $digits = preg_replace('/\D+/', '', $rawNik) ?? '';
        $nikQuery = Petugas::withTrashed()->where('nik', $digits);
        if ($ignorePetugasId) {
            $nikQuery->where('id', '!=', $ignorePetugasId);
        }

        if ($digits !== '' && strlen($digits) <= 20 && !$nikQuery->exists()) {
            return $digits;
        }

        $base = '99' . str_pad((string) $unitId, 10, '0', STR_PAD_LEFT);
        for ($i = 0; $i < 10; $i++) {
            $candidate = substr($base . str_pad((string) random_int(1000, 9999), 4, '0', STR_PAD_LEFT), 0, 16);
            if (!Petugas::withTrashed()->where('nik', $candidate)->exists()) {
                return $candidate;
            }
        }

        return substr('99' . $unitId . time(), 0, 20);
    }

    /**
     * Sinkronisasi atau pembaruan satu slot jabatan tunggal (Kepala SPPG / Pengawas Gizi / Pengawas Keuangan)
     * dari akun User yang ditugaskan ke Unit SPPG.
     */
    public static function assignOrSyncSlotFromUser(UnitSppg $unit, User $user, string $jabatan, ?int $actorId = null): Petugas
    {
        $normalizedTarget = Petugas::normalizeJabatan($jabatan);
        $nama = trim((string) ($user->nama_lengkap ?: $user->nama ?: $normalizedTarget));
        if ($nama === '') {
            $nama = $normalizedTarget;
        }

        $tanggalLahir = $user->tanggal_lahir instanceof Carbon
            ? $user->tanggal_lahir->toDateString()
            : (!empty($user->tanggal_lahir) ? Carbon::parse($user->tanggal_lahir)->toDateString() : '1990-01-01');

        // Cari baris aktif pada slot jabatan yang sama atau milik user tersebut di unit ini
        $existingSlot = Petugas::where('unit_sppg_id', $unit->id)
            ->get()
            ->first(fn (Petugas $p) => Petugas::normalizeJabatan($p->jabatan) === $normalizedTarget && $p->status === 'Aktif');

        $existingUserRow = Petugas::where('unit_sppg_id', $unit->id)
            ->where(function ($q) use ($user) {
                if (!empty($user->email)) {
                    $q->where('email', $user->email);
                }
                if (!empty($user->nik)) {
                    $q->orWhere('nik', $user->nik);
                }
            })
            ->first();

        if ($existingSlot && $existingUserRow && $existingSlot->id !== $existingUserRow->id) {
            $existingSlot->forceFill(['status' => 'Nonaktif'])->save();
        }

        $targetPetugas = $existingUserRow ?: $existingSlot;
        $nik = self::resolveUniqueNik((string) ($user->nik ?? ''), (int) $unit->id, $targetPetugas?->id);

        $alamatDomisili = self::formatDomisiliAddressForPetugas($user);
        $payload = [
            'unit_sppg_id' => $unit->id,
            'nama' => $nama,
            'nik' => $nik,
            'jenis_kelamin' => in_array(strtoupper((string) ($user->jenis_kelamin ?? '')), ['L', 'P'], true)
                ? strtoupper((string) $user->jenis_kelamin)
                : ($targetPetugas?->jenis_kelamin ?: 'L'),
            'tempat_lahir' => trim((string) ($user->tempat_lahir ?: $targetPetugas?->tempat_lahir ?: $unit->kabupaten ?: 'Indonesia')),
            'tanggal_lahir' => $tanggalLahir,
            'alamat' => trim((string) ($alamatDomisili !== '' ? $alamatDomisili : ($targetPetugas?->alamat ?: $unit->alamat_lengkap ?: '-'))),
            'no_telp' => trim((string) ($user->telepon ?: $targetPetugas?->no_telp ?: '-')),
            'email' => trim((string) ($user->email ?: $targetPetugas?->email ?: '-')),
            'jabatan' => $normalizedTarget,
            'jenis_bank' => $targetPetugas?->jenis_bank ?: 'BNI',
            'jam_kerja' => $targetPetugas?->jam_kerja ?: '07.00 - 16.00',
            'status' => 'Aktif',
        ];

        if ($targetPetugas) {
            $targetPetugas->forceFill($payload)->save();

            return $targetPetugas->fresh();
        }

        $nextUrutan = ((int) Petugas::where('unit_sppg_id', $unit->id)->max('urutan')) + 1;
        $petugas = Petugas::create(array_merge($payload, [
            'urutan' => $normalizedTarget === Petugas::JABATAN_KEPALA_SPPG ? 1 : max(2, $nextUrutan),
            'nomor_rekening' => null,
            'gaji_harian_bgn' => 0,
            'bonus_harian_mitra' => 0,
            'iuran_bpjs_tk' => 0,
            'keterangan' => "Penetapan {$normalizedTarget} oleh Superadmin Platform",
        ]));

        PetugasHistory::create([
            'petugas_id' => $petugas->id,
            'unit_sppg_id' => $unit->id,
            'urutan' => $petugas->urutan,
            'nama' => $petugas->nama,
            'nik' => $petugas->nik,
            'jenis_kelamin' => $petugas->jenis_kelamin,
            'tempat_lahir' => $petugas->tempat_lahir,
            'tanggal_lahir' => $petugas->tanggal_lahir?->toDateString(),
            'alamat' => $petugas->alamat,
            'no_telp' => $petugas->no_telp,
            'email' => $petugas->email,
            'jabatan' => $petugas->jabatan,
            'jenis_bank' => $petugas->jenis_bank,
            'nomor_rekening' => $petugas->nomor_rekening,
            'jam_kerja' => $petugas->jam_kerja,
            'gaji_harian_bgn' => $petugas->gaji_harian_bgn,
            'bonus_harian_mitra' => $petugas->bonus_harian_mitra,
            'iuran_bpjs_tk' => $petugas->iuran_bpjs_tk,
            'status' => $petugas->status,
            'keterangan' => $petugas->keterangan,
            'snapshot_full' => $petugas->toArray(),
            'berlaku_mulai' => now()->toDateString(),
            'berlaku_sampai' => null,
            'is_koreksi' => false,
            'changed_by' => $actorId ?? $user->id,
        ]);

        return $petugas;
    }

    /**
     * Sinkronisasi perubahan profil akun User (non-Superadmin) ke baris Petugas di Unit SPPG-nya
     * serta bersihkan cache Dashboard & Inertia agar pembaruan langsung terlihat di Daftar Petugas & Dashboard.
     */
    public static function syncExistingPetugasFromUser(
        User $user,
        ?string $oldEmail = null,
        ?string $oldNik = null,
        ?int $actorId = null
    ): void {
        if ($user->isSuperAdmin()) {
            return;
        }

        $unit = $user->getCachedUnitSppg();
        if (!$unit || !$unit->id) {
            return;
        }

        $nama = trim((string) ($user->nama_lengkap ?: $user->nama ?: 'Petugas SPPG'));
        if ($nama === '') {
            $nama = 'Petugas SPPG';
        }

        $tanggalLahir = $user->tanggal_lahir instanceof Carbon
            ? $user->tanggal_lahir->toDateString()
            : (!empty($user->tanggal_lahir) ? Carbon::parse($user->tanggal_lahir)->toDateString() : null);

        $alamatDomisili = self::formatDomisiliAddressForPetugas($user);
        $isUnitOwnerOrKepala = (int) $unit->user_id === (int) $user->id
            || Petugas::normalizeJabatan($user->jabatan) === Petugas::JABATAN_KEPALA_SPPG;

        $emailsToMatch = array_values(array_unique(array_filter([
            strtolower(trim((string) $oldEmail)),
            strtolower(trim((string) $user->email)),
        ])));
        $niksToMatch = array_values(array_unique(array_filter([
            trim((string) $oldNik),
            trim((string) $user->nik),
        ])));

        $unitPetugas = Petugas::where('unit_sppg_id', $unit->id)->get();

        $matchedRows = $unitPetugas->filter(function (Petugas $p) use ($emailsToMatch, $niksToMatch, $isUnitOwnerOrKepala) {
            $pEmail = strtolower(trim((string) $p->email));
            $pNik = trim((string) $p->nik);

            if (!empty($emailsToMatch) && $pEmail !== '' && in_array($pEmail, $emailsToMatch, true)) {
                return true;
            }
            if (!empty($niksToMatch) && $pNik !== '' && in_array($pNik, $niksToMatch, true)) {
                return true;
            }
            if ($isUnitOwnerOrKepala && Petugas::normalizeJabatan($p->jabatan) === Petugas::JABATAN_KEPALA_SPPG) {
                return true;
            }

            return false;
        });

        foreach ($matchedRows as $petugas) {
            $updates = [
                'nama' => $nama,
                'email' => trim((string) ($user->email ?: $petugas->email ?: '-')),
            ];

            if (!empty($user->nik)) {
                $updates['nik'] = self::resolveUniqueNik((string) $user->nik, (int) $unit->id, $petugas->id);
            }
            if (in_array(strtoupper((string) ($user->jenis_kelamin ?? '')), ['L', 'P'], true)) {
                $updates['jenis_kelamin'] = strtoupper((string) $user->jenis_kelamin);
            }
            if (!empty($user->tempat_lahir)) {
                $updates['tempat_lahir'] = trim((string) $user->tempat_lahir);
            }
            if ($tanggalLahir !== null) {
                $updates['tanggal_lahir'] = $tanggalLahir;
            }
            if ($alamatDomisili !== '') {
                $updates['alamat'] = $alamatDomisili;
            }
            if (!empty($user->telepon)) {
                $updates['no_telp'] = trim((string) $user->telepon);
            }

            $petugas->forceFill($updates)->save();
        }

        if ($matchedRows->isEmpty()) {
            $normalizedJabatan = Petugas::normalizeJabatan($user->jabatan);
            if ($isUnitOwnerOrKepala) {
                self::syncKepalaSppgFromOwner($unit, $user, $actorId ?? $user->id);
            } elseif (in_array($normalizedJabatan, [Petugas::JABATAN_PENGAWAS_GIZI, Petugas::JABATAN_PENGAWAS_KEUANGAN], true)) {
                self::assignOrSyncSlotFromUser($unit, $user, $normalizedJabatan, $actorId ?? $user->id);
            }
        }

        \Illuminate\Support\Facades\Cache::forget("unit_sppg_user_{$user->id}");
        \App\Http\Middleware\HandleInertiaRequests::forgetUserJabatanCache((int) $user->id);
        \App\Http\Middleware\HandleInertiaRequests::forgetUnitCache((int) $unit->id);
    }

    private static function formatDomisiliAddressForPetugas(User $user): string
    {
        $wilayah = array_filter([
            $user->desa_kelurahan_domisili ? 'Desa/Kelurahan ' . trim((string) $user->desa_kelurahan_domisili) : null,
            $user->kecamatan_domisili ? 'Kecamatan ' . trim((string) $user->kecamatan_domisili) : null,
            $user->kabupaten_domisili ? 'Kabupaten/Kota ' . trim((string) $user->kabupaten_domisili) : null,
            $user->provinsi_domisili
                ? 'Provinsi ' . trim((string) $user->provinsi_domisili) . ($user->kode_pos_domisili ? ' (' . trim((string) $user->kode_pos_domisili) . ')' : '')
                : ($user->kode_pos_domisili ? '(' . trim((string) $user->kode_pos_domisili) . ')' : null),
        ]);

        $parts = array_filter([
            !empty($user->alamat_lengkap_domisili) ? trim((string) $user->alamat_lengkap_domisili) : null,
            !empty($wilayah) ? implode(', ', $wilayah) : null,
        ]);

        return implode(', ', $parts);
    }
}
