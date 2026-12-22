<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\TenantFile;
use App\Models\User;
use App\Models\UnitSppg;
use App\Services\PaketLanggananService;
use App\Services\TenantFileService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class PenggunaController extends Controller
{
    /**
     * Tampilkan halaman monitoring & manajemen data pengguna untuk Administrator.
     */
    public function index(Request $request): Response
    {
        $currentUser = $request->user();
        $query = User::with('unitSppg');

        // Scoping Multi-tenant: Tenant Admin hanya melihat pengguna di Unit SPPG-nya sendiri
        if (!$currentUser->isSuperAdmin()) {
            $unitId = $currentUser->unit_sppg_id ?? $currentUser->getCachedUnitSppg()?->id;
            if ($unitId) {
                $query->where('unit_sppg_id', $unitId);
            } else {
                $query->where('id', $currentUser->id);
            }
        }

        // Pencarian (Nama, Email, NIK, Telepon, ID SPPG, Nama Unit)
        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('nama', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%")
                  ->orWhere('nik', 'like', "%{$search}%")
                  ->orWhere('telepon', 'like', "%{$search}%")
                  ->orWhereHas('unitSppg', function ($uq) use ($search) {
                      $uq->where('id_sppg', 'like', "%{$search}%")
                         ->orWhere('nama', 'like', "%{$search}%")
                         ->orWhere('kode_sppg', 'like', "%{$search}%");
                  });
            });
        }

        // Filter Role
        if ($role = $request->input('role')) {
            $query->where('role', $role);
        }

        // Filter Paket Langganan
        if ($paket = $request->input('paket')) {
            $query->where('paket_langganan', $paket);
        }

        // Filter Status Pembayaran
        if ($statusBayar = $request->input('status_pembayaran')) {
            $query->where('status_pembayaran', $statusBayar);
        }

        // Filter Status Onboarding
        if ($statusOnboarding = $request->input('status_onboarding')) {
            $query->where('status_onboarding', $statusOnboarding);
        }

        // Filter Verifikasi Email
        if ($emailVerified = $request->input('email_verified')) {
            if ($emailVerified === 'verified') {
                $query->whereNotNull('email_verified_at');
            } elseif ($emailVerified === 'unverified') {
                $query->whereNull('email_verified_at');
            }
        }

        // Filter Status Aktif / Dinonaktifkan
        if ($statusAktif = $request->input('status_aktif')) {
            if ($statusAktif === 'active') {
                $query->where('is_active', true);
            } elseif ($statusAktif === 'inactive') {
                $query->where('is_active', false);
            }
        }

        $hasExplicitSort = $request->filled('sort_by');
        $sortBy = $request->input('sort_by', 'created_at');
        $sortDir = $request->input('sort_dir', 'desc');
        $allowedSorts = ['id', 'nama', 'email', 'role', 'paket_langganan', 'created_at'];

        $memo = null;
        $resolve = function () use (&$memo, $query, $currentUser, $hasExplicitSort, $sortBy, $sortDir, $allowedSorts): array {
            if ($memo !== null) {
                return $memo;
            }

            if (!$hasExplicitSort) {
                $query->orderByRaw("CASE WHEN status_pembayaran = 'menunggu_pembayaran' THEN 0 ELSE 1 END ASC")
                    ->orderByRaw("pengajuan_langganan_at IS NULL ASC")
                    ->orderBy('pengajuan_langganan_at', 'desc')
                    ->orderBy('created_at', 'desc');
            } elseif (in_array($sortBy, $allowedSorts)) {
                $query->orderBy($sortBy, $sortDir === 'asc' ? 'asc' : 'desc');
            } else {
                $query->orderBy('created_at', 'desc');
            }

            $users = $query->paginate(15)->withQueryString()->through(function ($u) {
                return [
                    'id' => $u->id,
                    'nama' => $u->nama,
                    'nama_lengkap' => $u->nama_lengkap,
                    'gelar_depan' => $u->gelar_depan,
                    'gelar_belakang' => $u->gelar_belakang,
                    'email' => $u->email,
                    'email_verified_at' => $u->email_verified_at ? $u->email_verified_at->format('d M Y, H:i') : null,
                    'is_email_verified' => $u->hasVerifiedEmail(),
                    'role' => $u->role,
                    'jabatan' => $u->jabatan,
                    'is_active' => (bool) ($u->is_active ?? true),
                    'alasan_nonaktif' => $u->alasan_nonaktif,
                    'dinonaktifkan_pada' => $u->dinonaktifkan_pada ? $u->dinonaktifkan_pada->format('d M Y, H:i') : null,
                    'status_pembayaran' => $u->status_pembayaran,
                    'paket_langganan' => $u->paket_langganan ?? 'basic',
                    'siklus_langganan' => $u->siklus_langganan ?? 'bulanan',
                    'nominal_langganan' => (float) $u->nominal_langganan,
                    'tgl_pembayaran' => $u->tgl_pembayaran ? $u->tgl_pembayaran->format('d M Y, H:i') : null,
                    'tgl_pembayaran_date' => $u->tgl_pembayaran ? $u->tgl_pembayaran->format('Y-m-d') : null,
                    'tgl_berakhir_langganan' => $u->tgl_berakhir_langganan ? $u->tgl_berakhir_langganan->format('d M Y, H:i') : null,
                    'tgl_berakhir_langganan_date' => $u->tgl_berakhir_langganan ? $u->tgl_berakhir_langganan->format('Y-m-d') : null,
                    'is_subscription_active' => $u->isSubscriptionActive(),
                    'sisa_hari_langganan' => $u->tgl_berakhir_langganan
                        ? (int) now()->startOfDay()->diffInDays($u->tgl_berakhir_langganan->copy()->startOfDay(), false)
                        : null,
                    'catatan_pembayaran' => $u->catatan_pembayaran,
                    'pengajuan_langganan_at' => $u->pengajuan_langganan_at ? $u->pengajuan_langganan_at->format('d M Y, H:i') : null,
                    'has_used_trial' => $u->hasUsedTrial(),
                    'trial_activated_at' => $u->trial_activated_at ? $u->trial_activated_at->format('d M Y, H:i') : null,
                    'bukti_pembayaran' => $u->bukti_pembayaran,
                    'bukti_pembayaran_url' => $u->bukti_pembayaran
                        ? route('paket-langganan.bukti-transfer', ['uuid' => $u->bukti_pembayaran])
                        : null,
                    'status_onboarding' => $u->status_onboarding,
                    'is_onboarding_completed' => $u->isProfileCompleted(),
                    'nik' => $u->nik,
                    'nip' => $u->nip,
                    'agama' => $u->agama,
                    'jenis_kelamin' => $u->jenis_kelamin,
                    'tempat_lahir' => $u->tempat_lahir,
                    'tanggal_lahir' => $u->tanggal_lahir ? $u->tanggal_lahir->format('d M Y') : null,
                    'jenjang_pendidikan' => $u->jenjang_pendidikan,
                    'bidang_pendidikan' => $u->bidang_pendidikan,
                    'status_kawin' => $u->status_kawin,
                    'telepon' => $u->telepon,
                    'alamat_lengkap_ktp' => $u->alamat_lengkap_ktp,
                    'alamat_lengkap_domisili' => $u->alamat_lengkap_domisili,
                    'provinsi_domisili' => $u->provinsi_domisili,
                    'kabupaten_domisili' => $u->kabupaten_domisili,
                    'latitude_domisili' => $u->latitude_domisili,
                    'longitude_domisili' => $u->longitude_domisili,
                    'created_at' => $u->created_at ? $u->created_at->format('d M Y, H:i') : null,
                    'unit_sppg' => $u->unitSppg ? [
                        'id' => $u->unitSppg->id,
                        'id_sppg' => $u->unitSppg->id_sppg,
                        'kode_sppg' => $u->unitSppg->kode_sppg,
                        'nama' => $u->unitSppg->nama,
                        'status' => $u->unitSppg->status,
                        'tanggal_operasional' => $u->unitSppg->tanggal_operasional ? $u->unitSppg->tanggal_operasional->format('d M Y') : null,
                        'provinsi' => $u->unitSppg->provinsi,
                        'kabupaten' => $u->unitSppg->kabupaten,
                        'kecamatan' => $u->unitSppg->kecamatan,
                        'desa_kelurahan' => $u->unitSppg->desa_kelurahan,
                        'kode_pos' => $u->unitSppg->kode_pos,
                        'alamat_lengkap' => $u->unitSppg->alamat_lengkap,
                        'latitude' => $u->unitSppg->latitude,
                        'longitude' => $u->unitSppg->longitude,
                    ] : null,
                ];
            });

            $statsBase = User::query();
            if (!$currentUser->isSuperAdmin()) {
                $unitId = $currentUser->unit_sppg_id ?? $currentUser->getCachedUnitSppg()?->id;
                if ($unitId) {
                    $statsBase->where('unit_sppg_id', $unitId);
                } else {
                    $statsBase->where('id', $currentUser->id);
                }
            }

            $stats = [
                'total_users' => (clone $statsBase)->count(),
                'total_active_users' => (clone $statsBase)->where('is_active', true)->count(),
                'total_inactive_users' => (clone $statsBase)->where('is_active', false)->count(),
                'total_administrators' => (clone $statsBase)->whereIn('role', [User::ROLE_ADMINISTRATOR, User::ROLE_SUPERADMIN])->count(),
                'total_members' => (clone $statsBase)->where('role', User::ROLE_MEMBER)->count(),
                'total_guests' => (clone $statsBase)->where('role', User::ROLE_GUEST)->count(),
                'total_verified_emails' => (clone $statsBase)->whereNotNull('email_verified_at')->count(),
                'total_unverified_emails' => (clone $statsBase)->whereNull('email_verified_at')->count(),
                'total_onboarded' => (clone $statsBase)->where('status_onboarding', 'selesai')->count(),
                'total_pending_onboarding' => (clone $statsBase)->where('status_onboarding', '!=', 'selesai')->count(),
                'total_pengajuan_langganan' => (clone $statsBase)->where('status_pembayaran', 'menunggu_pembayaran')->count(),
                'paket_free' => (clone $statsBase)->where('paket_langganan', User::PAKET_FREE)->count(),
                'paket_basic' => (clone $statsBase)->where('paket_langganan', User::PAKET_BASIC)->count(),
                'paket_standart' => (clone $statsBase)->where('paket_langganan', User::PAKET_STANDART)->count(),
                'paket_pro' => (clone $statsBase)->where('paket_langganan', User::PAKET_PRO)->count(),
            ];

            return $memo = ['users' => $users, 'stats' => $stats];
        };

        return Inertia::render('Admin/Pengguna/Index', [
            'users' => Inertia::defer(fn () => $resolve()['users']),
            'stats' => Inertia::defer(fn () => $resolve()['stats']),
            'filters' => [
                'search' => $request->input('search', ''),
                'role' => $request->input('role', ''),
                'paket' => $request->input('paket', ''),
                'status_pembayaran' => $request->input('status_pembayaran', ''),
                'status_onboarding' => $request->input('status_onboarding', ''),
                'email_verified' => $request->input('email_verified', ''),
                'status_aktif' => $request->input('status_aktif', ''),
                'sort_by' => $sortBy,
                'sort_dir' => $sortDir,
            ],
            'daftar_paket' => PaketLanggananService::getDaftarPaket(),
        ]);
    }

    /**
     * Ubah role dan status akun pengguna secara manual oleh Administrator / Superadmin.
     */
    public function updateRole(Request $request, User $user): RedirectResponse
    {
        $currentUser = $request->user();

        // Mencegah administrator mengedit akun dirinya sendiri di panel pengguna
        if ($currentUser->id === $user->id) {
            return back()->with('error', 'Anda tidak dapat mengedit akun Anda sendiri melalui panel ini.');
        }

        if (($user->isSuperAdmin() || $user->isAdministrator()) && !$currentUser->isSuperAdmin()) {
            abort(403, 'Hanya Superadmin Platform yang berwenang mengubah akun Administrator atau Superadmin.');
        }

        // Isolasi tenant: Cegah edit user dari tenant lain
        if (!$currentUser->isSuperAdmin()) {
            $myUnitId = $currentUser->unit_sppg_id ?? $currentUser->getCachedUnitSppg()?->id;
            $targetUnitId = $user->unit_sppg_id ?? $user->getCachedUnitSppg()?->id;
            if (!$myUnitId || $myUnitId !== $targetUnitId) {
                abort(403, 'Anda tidak memiliki izin mengelola pengguna dari SPPG lain.');
            }

            $tenantAllowedRoles = ['staf_gizi', 'staf_keuangan', 'petugas_keamanan', 'member', 'guest'];
            $tenantValidated = $request->validate([
                'role' => ['required', 'string', Rule::in($tenantAllowedRoles)],
            ]);

            $user->forceFill(['role' => $tenantValidated['role']])->save();

            return back()->with('success', "Role pengguna {$user->nama} ({$user->email}) berhasil diperbarui.");
        }

        $allowedRoles = ['superadmin', 'administrator', 'staf_gizi', 'staf_keuangan', 'petugas_keamanan', 'member', 'guest'];

        $validated = $request->validate([
            'role' => ['required', 'string', Rule::in($allowedRoles)],
            'paket_langganan' => ['nullable', 'string', 'in:free,basic,standart,pro'],
            'status_pembayaran' => ['nullable', 'string', 'in:lunas,belum_bayar,menunggu_pembayaran'],
            'status_onboarding' => ['nullable', 'string', 'in:selesai,menunggu_data,belum_mulai'],
            'tgl_pembayaran' => ['nullable', 'date'],
            'tgl_berakhir_langganan' => ['nullable', 'date'],
        ]);

        if (!empty($validated['tgl_pembayaran'])) {
            $inputMulai = \Carbon\Carbon::parse($validated['tgl_pembayaran']);
            if ($user->tgl_pembayaran && $user->tgl_pembayaran->format('Y-m-d') === $inputMulai->format('Y-m-d')) {
                $validated['tgl_pembayaran'] = $user->tgl_pembayaran;
            } else {
                $validated['tgl_pembayaran'] = $inputMulai->startOfDay();
            }
        } elseif (array_key_exists('tgl_pembayaran', $validated) && $validated['tgl_pembayaran'] === null) {
            $validated['tgl_pembayaran'] = null;
        }

        if (!empty($validated['tgl_berakhir_langganan'])) {
            $inputAkhir = \Carbon\Carbon::parse($validated['tgl_berakhir_langganan']);
            if ($user->tgl_berakhir_langganan && $user->tgl_berakhir_langganan->format('Y-m-d') === $inputAkhir->format('Y-m-d')) {
                $validated['tgl_berakhir_langganan'] = $user->tgl_berakhir_langganan;
            } else {
                $validated['tgl_berakhir_langganan'] = $inputAkhir->endOfDay();
            }
        } elseif (array_key_exists('tgl_berakhir_langganan', $validated) && $validated['tgl_berakhir_langganan'] === null) {
            $validated['tgl_berakhir_langganan'] = null;
        }

        $targetPaket = $validated['paket_langganan'] ?? $user->paket_langganan ?? User::PAKET_BASIC;
        $targetStatus = $validated['status_pembayaran'] ?? $user->status_pembayaran;
        $alreadyInActiveTrial = $user->paket_langganan === User::PAKET_FREE
            && $user->status_pembayaran === 'lunas'
            && $user->isSubscriptionActive();

        if ($targetPaket === User::PAKET_FREE && $targetStatus === 'lunas' && $user->hasUsedTrial() && !$alreadyInActiveTrial) {
            return back()->with('error', 'Akun ini sudah pernah mengaktifkan Free Trial 3 Hari sebelumnya dan tidak dapat mengaktifkan trial lebih dari satu kali.');
        }

        $daftarPaket = PaketLanggananService::getDaftarPaket();
        $trialDays = PaketLanggananService::getTrialDays();

        if ($targetPaket === User::PAKET_FREE) {
            $validated['siklus_langganan'] = User::SIKLUS_TRIAL_3_HARI;
            $validated['nominal_langganan'] = 0;
        } elseif (!empty($validated['paket_langganan']) && isset($daftarPaket[$targetPaket])) {
            $effectiveSiklus = $user->siklus_langganan === User::SIKLUS_TAHUNAN ? User::SIKLUS_TAHUNAN : User::SIKLUS_BULANAN;
            $validated['siklus_langganan'] = $effectiveSiklus;
            $infoPaket = $daftarPaket[$targetPaket];
            $validated['nominal_langganan'] = $effectiveSiklus === User::SIKLUS_TAHUNAN
                ? $infoPaket['harga_tahunan']
                : $infoPaket['harga_bulanan'];
        }

        if (($validated['status_pembayaran'] ?? '') === 'lunas') {
            $effectiveStart = $validated['tgl_pembayaran'] ?? $user->tgl_pembayaran ?? now();
            if (empty($validated['tgl_pembayaran']) && (!$user->tgl_pembayaran || $targetPaket === User::PAKET_FREE)) {
                $validated['tgl_pembayaran'] = $effectiveStart;
            }
            $effectiveSiklusForEnd = $validated['siklus_langganan'] ?? $user->siklus_langganan;
            if (empty($validated['tgl_berakhir_langganan'])) {
                $baseStart = $effectiveStart instanceof \Carbon\Carbon ? $effectiveStart->copy() : \Carbon\Carbon::parse($effectiveStart);
                $validated['tgl_berakhir_langganan'] = match ($effectiveSiklusForEnd) {
                    User::SIKLUS_TRIAL_3_HARI => $baseStart->addDays($trialDays),
                    User::SIKLUS_TAHUNAN => $baseStart->addYear(),
                    default => $baseStart->addMonth(),
                };
            }
            $validated['pengajuan_langganan_at'] = null;
        }

        $privFields = [];
        if (isset($validated['role'])) {
            $privFields['role'] = $validated['role'];
            unset($validated['role']);
        }
        if (isset($validated['status_pembayaran'])) {
            $privFields['status_pembayaran'] = $validated['status_pembayaran'];
            unset($validated['status_pembayaran']);
        }
        if ($targetStatus === 'lunas' && $targetPaket === User::PAKET_FREE && !$user->hasUsedTrial()) {
            $validated['has_used_trial'] = true;
            $validated['trial_activated_at'] = now();
        }

        $user->update($validated);
        if (!empty($privFields)) {
            $user->forceFill($privFields)->save();
        }

        return back()->with('success', "Status dan role pengguna {$user->nama} ({$user->email}) berhasil diperbarui.");
    }

    /**
     * Setujui pengajuan langganan / bukti transfer manual pengguna dari Admin Panel.
     */
    public function approveSubscription(Request $request, User $user): RedirectResponse
    {
        $currentUser = $request->user();

        if (!$currentUser->isSuperAdmin()) {
            abort(403, 'Hanya Superadmin Platform yang berwenang menyetujui pembayaran atau pengajuan paket langganan.');
        }

        if ($currentUser->id === $user->id) {
            return back()->with('error', 'Anda tidak dapat menyetujui akun Anda sendiri melalui panel ini.');
        }

        $result = DB::transaction(function () use ($user) {
            $lockedUser = User::whereKey($user->id)->lockForUpdate()->firstOrFail();

            if ($lockedUser->status_pembayaran !== 'menunggu_pembayaran') {
                return ['ok' => false, 'message' => 'Pengajuan langganan ini sudah diproses atau tidak berstatus menunggu pembayaran.'];
            }

            $paket = $lockedUser->paket_langganan ?? User::PAKET_BASIC;
            $isFree = $paket === User::PAKET_FREE;

            if ($isFree && $lockedUser->hasUsedTrial()) {
                return ['ok' => false, 'message' => 'Akun ini sudah pernah mengaktifkan Free Trial 3 Hari sebelumnya. Minta pengguna memilih paket berbayar atau ubah paket di Edit Role & Status.'];
            }

            if (!$isFree && empty($lockedUser->bukti_pembayaran)) {
                return ['ok' => false, 'message' => 'Pengajuan paket berbayar wajib memiliki bukti transfer sebelum disetujui.'];
            }

            $siklus = $isFree
                ? User::SIKLUS_TRIAL_3_HARI
                : ($lockedUser->siklus_langganan === User::SIKLUS_TAHUNAN ? User::SIKLUS_TAHUNAN : User::SIKLUS_BULANAN);

            $daftarPaket = PaketLanggananService::getDaftarPaket();
            $trialDays = PaketLanggananService::getTrialDays();
            $infoPaket = $daftarPaket[$paket] ?? $daftarPaket[User::PAKET_BASIC];
            $nominal = $isFree ? 0 : ($siklus === User::SIKLUS_TAHUNAN ? $infoPaket['harga_tahunan'] : $infoPaket['harga_bulanan']);

            $startAt = now();
            $endAt = match ($siklus) {
                User::SIKLUS_TRIAL_3_HARI => $startAt->copy()->addDays($trialDays),
                User::SIKLUS_TAHUNAN => $startAt->copy()->addYear(),
                default => $startAt->copy()->addMonth(),
            };

            $nextRole = $lockedUser->isGuest() ? User::ROLE_MEMBER : $lockedUser->role;

            $updateData = [
                'paket_langganan' => $paket,
                'siklus_langganan' => $siklus,
                'nominal_langganan' => $nominal,
                'tgl_pembayaran' => $startAt,
                'tgl_berakhir_langganan' => $endAt,
                'pengajuan_langganan_at' => null,
                'catatan_pembayaran' => $isFree
                    ? "Pengajuan Paket Free Trial {$trialDays} Hari telah disetujui Administrator."
                    : "Pembayaran {$infoPaket['nama']} telah diverifikasi & disetujui Administrator.",
            ];

            if ($isFree) {
                $updateData['has_used_trial'] = true;
                $updateData['trial_activated_at'] = $startAt;
            }

            $lockedUser->update($updateData);
            $lockedUser->forceFill([
                'role' => $nextRole,
                'status_pembayaran' => 'lunas',
            ])->save();

            return ['ok' => true, 'paket_nama' => $infoPaket['nama'], 'user' => $lockedUser];
        });

        if (!$result['ok']) {
            return back()->with('error', $result['message']);
        }

        return back()->with('success', "Pengajuan {$result['paket_nama']} untuk {$result['user']->nama} ({$result['user']->email}) berhasil disetujui.");
    }

    /**
     * Tolak pengajuan langganan / bukti transfer manual pengguna dari Admin Panel.
     */
    public function rejectSubscription(Request $request, User $user, TenantFileService $fileService): RedirectResponse
    {
        $currentUser = $request->user();

        if (!$currentUser->isSuperAdmin()) {
            abort(403, 'Hanya Superadmin Platform yang berwenang menolak pengajuan langganan.');
        }

        if ($currentUser->id === $user->id) {
            return back()->with('error', 'Anda tidak dapat memproses akun Anda sendiri melalui panel ini.');
        }

        $validated = $request->validate([
            'alasan_penolakan' => ['nullable', 'string', 'max:500'],
        ], [
            'alasan_penolakan.max' => 'Alasan penolakan maksimal 500 karakter.',
        ]);

        if (!empty($user->bukti_pembayaran)) {
            $oldFile = TenantFile::where('uuid', $user->bukti_pembayaran)->first();
            if ($oldFile) {
                $fileService->deleteFile($oldFile);
            }
        }

        $daftarPaket = PaketLanggananService::getDaftarPaket();
        $paketSaatIni = $user->paket_langganan ?? User::PAKET_BASIC;
        $infoPaket = $daftarPaket[$paketSaatIni] ?? $daftarPaket[User::PAKET_BASIC];
        $reason = trim((string) ($validated['alasan_penolakan'] ?? ''));

        $catatanPenolakan = $reason !== ''
            ? "Pengajuan {$infoPaket['nama']} ditolak: {$reason}"
            : "Pengajuan {$infoPaket['nama']} ditolak oleh Administrator. Silakan pilih paket atau unggah ulang bukti transfer yang valid.";

        $updateData = [
            'bukti_pembayaran' => null,
            'pengajuan_langganan_at' => null,
            'catatan_pembayaran' => $catatanPenolakan,
        ];

        // Jika paket yang ditolak adalah Free Trial, kembalikan ke default Basic agar bisa memilih paket berbayar
        if ($paketSaatIni === User::PAKET_FREE) {
            $infoBasic = $daftarPaket[User::PAKET_BASIC];
            $updateData['paket_langganan'] = User::PAKET_BASIC;
            $updateData['siklus_langganan'] = User::SIKLUS_BULANAN;
            $updateData['nominal_langganan'] = $infoBasic['harga_bulanan'];
        }

        $user->update($updateData);
        $user->forceFill([
            'status_pembayaran' => 'belum_bayar',
        ])->save();

        return back()->with('success', "Pengajuan langganan {$user->nama} ({$user->email}) telah ditolak.");
    }

    /**
     * Verifikasi email pengguna secara manual oleh Administrator.
     */
    public function verifyEmailManual(Request $request, User $user): RedirectResponse
    {
        $currentUser = $request->user();

        if (!$currentUser->isSuperAdmin()) {
            abort(403, 'Hanya Superadmin Platform yang berwenang memverifikasi email pengguna secara manual.');
        }

        if ($user->hasVerifiedEmail()) {
            return back()->with('info', 'Email pengguna ini sudah terverifikasi sebelumnya.');
        }

        $user->markEmailAsVerified();

        return back()->with('success', "Email pengguna {$user->email} berhasil ditandai sebagai terverifikasi.");
    }

    /**
     * Aktifkan atau nonaktifkan akun pengguna oleh Administrator / Superadmin.
     */
    public function toggleStatus(Request $request, User $user): RedirectResponse
    {
        $currentUser = $request->user();

        if ($currentUser->id === $user->id) {
            return back()->with('error', 'Anda tidak dapat menonaktifkan akun Anda sendiri.');
        }

        if ($user->isSuperAdmin()) {
            return back()->with('error', 'Akun Superadmin tidak dapat dinonaktifkan.');
        }

        if ($user->isAdministrator() && !$currentUser->isSuperAdmin()) {
            abort(403, 'Hanya Superadmin Platform yang berwenang mengubah status akun Administrator.');
        }

        // Isolasi tenant
        if (!$currentUser->isSuperAdmin()) {
            $myUnitId = $currentUser->unit_sppg_id ?? $currentUser->getCachedUnitSppg()?->id;
            $targetUnitId = $user->unit_sppg_id ?? $user->getCachedUnitSppg()?->id;
            if (!$myUnitId || $myUnitId !== $targetUnitId) {
                abort(403, 'Anda tidak memiliki izin mengubah status akun pengguna SPPG lain.');
            }
        }

        $validated = $request->validate([
            'is_active' => ['required', 'boolean'],
            'alasan_nonaktif' => ['nullable', 'string', 'max:500'],
        ], [
            'alasan_nonaktif.max' => 'Alasan penonaktifan maksimal 500 karakter.',
        ]);

        $nextActive = (bool) $validated['is_active'];

        if ($nextActive) {
            $user->forceFill([
                'is_active' => true,
                'alasan_nonaktif' => null,
                'dinonaktifkan_pada' => null,
            ])->save();

            return back()->with('success', "Akun pengguna {$user->nama} ({$user->email}) berhasil diaktifkan kembali.");
        }

        $alasan = trim((string) ($validated['alasan_nonaktif'] ?? ''));
        $user->forceFill([
            'is_active' => false,
            'alasan_nonaktif' => $alasan !== '' ? $alasan : 'Akun dinonaktifkan sementara oleh Administrator.',
            'dinonaktifkan_pada' => now(),
        ])->save();

        return back()->with('success', "Akun pengguna {$user->nama} ({$user->email}) berhasil dinonaktifkan.");
    }

    /**
     * Hapus akun pengguna oleh Administrator (dengan proteksi akun sendiri & isolasi tenant).
     */
    public function destroy(Request $request, User $user): RedirectResponse
    {
        $currentUser = $request->user();

        if ($currentUser->id === $user->id) {
            return back()->with('error', 'Anda tidak dapat menghapus akun Anda sendiri.');
        }

        if (($user->isSuperAdmin() || $user->isAdministrator()) && !$currentUser->isSuperAdmin()) {
            abort(403, 'Hanya Superadmin Platform yang berwenang menghapus akun Administrator atau Superadmin.');
        }

        // Isolasi tenant
        if (!$currentUser->isSuperAdmin()) {
            $myUnitId = $currentUser->unit_sppg_id ?? $currentUser->getCachedUnitSppg()?->id;
            $targetUnitId = $user->unit_sppg_id ?? $user->getCachedUnitSppg()?->id;
            if (!$myUnitId || $myUnitId !== $targetUnitId) {
                abort(403, 'Anda tidak memiliki izin menghapus pengguna dari SPPG lain.');
            }
        }

        $nama = $user->nama;
        $email = $user->email;

        // Hanya hapus unit SPPG jika user adalah pemilik tunggal dan tidak ada pengguna lain dalam unit tersebut
        if ($user->unit_sppg_id) {
            $otherUsersCount = User::where('unit_sppg_id', $user->unit_sppg_id)
                ->where('id', '!=', $user->id)
                ->count();
            if ($otherUsersCount === 0 && $currentUser->isSuperAdmin()) {
                UnitSppg::where('id', $user->unit_sppg_id)->delete();
            }
        }

        $user->delete();

        return back()->with('success', "Akun pengguna {$nama} ({$email}) berhasil dihapus dari sistem.");
    }
}

