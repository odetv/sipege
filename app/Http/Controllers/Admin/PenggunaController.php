<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\PengaturanLayanan;
use App\Models\TenantFile;
use App\Models\User;
use App\Models\UnitSppg;
use App\Notifications\StaffAccountSetupNotification;
use App\Services\MailConfigService;
use App\Services\PaketLanggananService;
use App\Services\TenantFileService;
use App\Support\WitaDateFormatter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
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
        abort_unless($currentUser?->isSuperAdmin(), 403, 'Hanya Superadmin Platform yang dapat mengakses manajemen Pengguna.');
        $query = User::with(['unitSppg.user']);

        // Pencarian (Nama, Email, NIK, Telepon, ID SPPG, Nama Unit)
        if ($search = $request->input('search')) {
            $like = '%' . \App\Support\SqlHelper::escapeLike((string) $search) . '%';
            $query->where(function ($q) use ($like) {
                $q->where('nama', 'like', $like)
                  ->orWhere('email', 'like', $like)
                  ->orWhere('nik', 'like', $like)
                  ->orWhere('telepon', 'like', $like)
                  ->orWhereHas('unitSppg', function ($uq) use ($like) {
                      $uq->where('id_sppg', 'like', $like)
                         ->orWhere('nama', 'like', $like)
                         ->orWhere('kode_sppg', 'like', $like);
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
                $query->whereNotNull('email_verified_at')
                    ->where(function ($vq) {
                        $vq->where('pending_password_setup', false)
                            ->orWhereNull('pending_password_setup');
                    });
            } elseif ($emailVerified === 'unverified') {
                $query->where(function ($vq) {
                    $vq->whereNull('email_verified_at')
                        ->orWhere('pending_password_setup', true);
                });
            }
        }

        // Filter Status Aktif / Dinonaktifkan
        if ($statusAktif = $request->input('status_aktif')) {
            if ($statusAktif === 'active') {
                $query->where('is_active', true);
            } elseif ($statusAktif === 'inactive') {
                $query->where('is_active', false);
            }
        } else {
            // Pisahkan akun yang dinonaktifkan ke tabel khusus di bawah tabel utama
            $query->where(function ($q) {
                $q->where('role', User::ROLE_SUPERADMIN)
                  ->orWhere('is_active', true);
            });
        }

        // Pisahkan akun yang perlu ditinjau (menunggu_pembayaran) dan pendaftar belum bayar ke tabel khusus kecuali difilter eksplisit
        if ($statusBayar !== 'menunggu_pembayaran') {
            $query->where(function ($q) {
                $q->whereNull('status_pembayaran')
                  ->orWhere('status_pembayaran', '!=', 'menunggu_pembayaran');
            });
        }

        if ($statusBayar !== 'belum_bayar') {
            $query->where(function ($q) {
                $q->where('role', User::ROLE_SUPERADMIN)
                  ->orWhere(function ($sub) {
                      $sub->where(function ($s2) {
                          $s2->whereNull('status_pembayaran')
                             ->orWhere('status_pembayaran', '!=', 'belum_bayar');
                      })->where(function ($s3) {
                          $s3->where('role', '!=', User::ROLE_GUEST)
                             ->orWhereNotNull('status_pembayaran');
                      });
                  });
            });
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

            $unitTable = (new UnitSppg())->getTable();

            if (!$hasExplicitSort) {
                $query->orderByRaw(
                    "CASE WHEN users.unit_sppg_id IS NOT NULL THEN COALESCE((SELECT MAX(u2.created_at) FROM users u2 WHERE u2.unit_sppg_id = users.unit_sppg_id), users.created_at) ELSE users.created_at END DESC"
                )
                    ->orderByRaw('COALESCE(users.unit_sppg_id, users.id * -1) DESC')
                    ->orderByRaw(
                        "CASE WHEN users.unit_sppg_id IS NOT NULL AND EXISTS (SELECT 1 FROM {$unitTable} us WHERE us.id = users.unit_sppg_id AND us.user_id = users.id) THEN 0 ELSE 1 END ASC"
                    )
                    ->orderByRaw(
                        "CASE users.role WHEN 'superadmin' THEN 0 WHEN 'administrator' THEN 1 WHEN 'member' THEN 2 ELSE 3 END ASC"
                    )
                    ->orderByRaw(
                        "CASE users.jabatan
                            WHEN 'Kepala SPPG' THEN 1
                            WHEN 'Pengawas Keuangan' THEN 2
                            WHEN 'Pengawas Gizi' THEN 3
                            WHEN 'Admin' THEN 4
                            WHEN 'Koordinator' THEN 5
                            WHEN 'Koordinator Lapangan' THEN 6
                            WHEN 'Chef' THEN 7
                            WHEN 'Persiapan' THEN 8
                            WHEN 'Pengolahan' THEN 9
                            WHEN 'Pemorsian' THEN 10
                            WHEN 'Pengemudi' THEN 11
                            WHEN 'Cuci Ompreng' THEN 12
                            WHEN 'Kebersihan' THEN 13
                            WHEN 'Keamanan' THEN 14
                            ELSE 99
                        END ASC"
                    )
                    ->orderBy('users.nama', 'asc')
                    ->orderBy('users.id', 'asc');
            } elseif (in_array($sortBy, $allowedSorts)) {
                $query->orderBy($sortBy, $sortDir === 'asc' ? 'asc' : 'desc');
            } else {
                $query->orderBy('created_at', 'desc');
            }

            $pendingUsers = User::with(['unitSppg.user'])
                ->where('role', '!=', User::ROLE_SUPERADMIN)
                ->where('status_pembayaran', 'menunggu_pembayaran')
                ->whereDoesntHave('unitSppg', function ($uq) use ($unitTable) {
                    $uq->whereNotNull('user_id')
                        ->whereColumn("{$unitTable}.user_id", '!=', 'users.id');
                })
                ->orderByRaw('pengajuan_langganan_at IS NULL ASC')
                ->orderByDesc('pengajuan_langganan_at')
                ->orderByDesc('updated_at')
                ->get()
                ->map(fn (User $u) => $this->formatUserRow($u))
                ->values()
                ->all();

            $unpaidUsers = User::with(['unitSppg.user'])
                ->where('role', '!=', User::ROLE_SUPERADMIN)
                ->where('is_active', true)
                ->where(function ($uq) {
                    $uq->where('status_pembayaran', 'belum_bayar')
                        ->orWhere(function ($gq) {
                            $gq->where('role', User::ROLE_GUEST)
                                ->whereNull('status_pembayaran');
                        });
                })
                ->whereDoesntHave('unitSppg', function ($uq) use ($unitTable) {
                    $uq->whereNotNull('user_id')
                        ->whereColumn("{$unitTable}.user_id", '!=', 'users.id');
                })
                ->orderByDesc('created_at')
                ->get()
                ->map(fn (User $u) => $this->formatUserRow($u))
                ->values()
                ->all();

            $deactivatedUsers = User::with(['unitSppg.user'])
                ->where('role', '!=', User::ROLE_SUPERADMIN)
                ->where('is_active', false)
                ->orderByDesc('updated_at')
                ->get()
                ->map(fn (User $u) => $this->formatUserRow($u))
                ->values()
                ->all();

            $users = $query->paginate(15)->withQueryString()->through(
                fn (User $u) => $this->formatUserRow($u)
            );
            $users->setCollection($this->applyHierarchyTreeDepths($users->getCollection()));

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
                'total_verified_emails' => (clone $statsBase)
                    ->whereNotNull('email_verified_at')
                    ->where(function ($vq) {
                        $vq->where('pending_password_setup', false)->orWhereNull('pending_password_setup');
                    })
                    ->count(),
                'total_unverified_emails' => (clone $statsBase)
                    ->where(function ($vq) {
                        $vq->whereNull('email_verified_at')->orWhere('pending_password_setup', true);
                    })
                    ->count(),
                'total_onboarded' => (clone $statsBase)->where('status_onboarding', 'selesai')->count(),
                'total_pending_onboarding' => (clone $statsBase)->where('status_onboarding', '!=', 'selesai')->count(),
                'total_pengajuan_langganan' => (clone $statsBase)->where('status_pembayaran', 'menunggu_pembayaran')->count(),
                'paket_free' => (clone $statsBase)->where('paket_langganan', User::PAKET_FREE)->count(),
                'paket_basic' => (clone $statsBase)->where('paket_langganan', User::PAKET_BASIC)->count(),
                'paket_standart' => (clone $statsBase)->where('paket_langganan', User::PAKET_STANDART)->count(),
                'paket_pro' => (clone $statsBase)->where('paket_langganan', User::PAKET_PRO)->count(),
            ];

            return $memo = [
                'pendingUsers' => $pendingUsers,
                'unpaidUsers' => $unpaidUsers,
                'deactivatedUsers' => $deactivatedUsers,
                'users' => $users,
                'stats' => $stats,
            ];
        };

        return Inertia::render('Admin/Pengguna/Index', [
            'pendingUsers' => Inertia::defer(fn () => $resolve()['pendingUsers']),
            'unpaidUsers' => Inertia::defer(fn () => $resolve()['unpaidUsers']),
            'deactivatedUsers' => Inertia::defer(fn () => $resolve()['deactivatedUsers']),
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

    private function formatUserRow(User $u): array
    {
        $isSuperAdminRow = $u->isSuperAdmin();
        $parentAccount = $isSuperAdminRow ? null : $u->resolveParentAccount();
        $isChildAccount = $parentAccount !== null;
        $effectiveOwner = $parentAccount ?? $u;
        $parentActive = $parentAccount ? (bool) ($parentAccount->is_active ?? true) : true;
        $pendingMeta = [];
        if (!$isSuperAdminRow && $effectiveOwner->status_pembayaran === 'menunggu_pembayaran' && !empty($effectiveOwner->bukti_pembayaran)) {
            $proofFile = TenantFile::where('uuid', $effectiveOwner->bukti_pembayaran)->first(['metadata']);
            if (is_array($proofFile?->metadata)) {
                $pendingMeta = $proofFile->metadata;
            }
        }

        $pendingSetup = (bool) ($u->pending_password_setup ?? false);
        $setupExpiresAt = $u->password_setup_expires_at;
        $isSetupExpired = $pendingSetup && $setupExpiresAt && $setupExpiresAt->isPast();

        $onboardingStep = $u->onboarding_step ? (int) $u->onboarding_step : null;
        $onboardingProgress = $u->status_onboarding === 'selesai'
            ? 100
            : (int) ($u->onboarding_progress ?? 0);
        $onboardingDraftSavedAt = $u->onboarding_draft_saved_at
            ? WitaDateFormatter::dateTime($u->onboarding_draft_saved_at)
            : null;

        $stepNames = [
            1 => 'Tahap 1: Data Pengguna',
            2 => 'Tahap 2: Data SPPG',
            3 => 'Tahap 3: Konfirmasi',
        ];

        if ($isSuperAdminRow || $u->status_onboarding === 'selesai') {
            $activityLabel = 'Onboarding Selesai (100%)';
        } elseif ($pendingSetup) {
            $activityLabel = $isSetupExpired
                ? 'Tautan Buat Sandi Kedaluwarsa'
                : 'Menunggu Buat Kata Sandi';
        } elseif (!$u->hasVerifiedEmail()) {
            $activityLabel = 'Menunggu Verifikasi Email';
        } elseif ($u->role === User::ROLE_GUEST || $u->status_pembayaran === 'belum_bayar') {
            $activityLabel = 'Belum Memilih / Membayar Paket';
        } elseif ($u->status_pembayaran === 'menunggu_pembayaran') {
            $activityLabel = 'Menunggu Persetujuan Pembayaran';
        } elseif ($u->status_onboarding === 'sedang_mengisi' || $onboardingStep) {
            $stepText = $stepNames[$onboardingStep ?? 1] ?? 'Tahap 1: Data Pengguna';
            $activityLabel = "Sedang Mengisi ({$stepText} • {$onboardingProgress}%)";
        } else {
            $activityLabel = 'Belum Mulai Mengisi Onboarding';
        }

        return [
            'id' => $u->id,
            'nama' => $u->nama,
            'nama_lengkap' => $isSuperAdminRow ? $u->nama : $u->nama_lengkap,
            'gelar_depan' => $isSuperAdminRow ? null : $u->gelar_depan,
            'gelar_belakang' => $isSuperAdminRow ? null : $u->gelar_belakang,
            'email' => $u->email,
            'email_verified_at' => WitaDateFormatter::dateTime($u->email_verified_at),
            'is_email_verified' => $u->hasVerifiedEmail() && ! $pendingSetup,
            'pending_password_setup' => $pendingSetup,
            'is_setup_expired' => $isSetupExpired,
            'password_setup_expires_at' => $setupExpiresAt ? WitaDateFormatter::dateTime($setupExpiresAt) : null,
            'onboarding_step' => $onboardingStep,
            'onboarding_progress' => $onboardingProgress,
            'onboarding_draft_saved_at' => $onboardingDraftSavedAt,
            'onboarding_activity_label' => $activityLabel,
            'role' => $u->role,
            'jabatan' => $isSuperAdminRow ? null : $u->jabatan,
            'own_is_active' => (bool) ($u->is_active ?? true),
            'is_active' => $isSuperAdminRow ? true : $u->isActiveAccount(),
            'is_child_account' => $isChildAccount,
            'hierarchy_tier' => $this->resolveHierarchyTier($u, $isChildAccount),
            'tree_level' => $isChildAccount ? 1 : 0,
            'parent_user' => $isChildAccount ? [
                'id' => $parentAccount->id,
                'nama' => $parentAccount->nama_lengkap ?: $parentAccount->nama,
                'email' => $parentAccount->email,
                'role' => $parentAccount->role,
                'jabatan' => $parentAccount->jabatan,
                'is_active' => $parentActive,
                'status_pembayaran' => $parentAccount->status_pembayaran,
                'paket_langganan' => $parentAccount->paket_langganan ?? 'basic',
                'siklus_langganan' => $parentAccount->siklus_langganan ?? 'bulanan',
                'is_subscription_active' => $parentAccount->isSubscriptionActive(),
            ] : null,
            'alasan_nonaktif' => !$parentActive && empty($u->alasan_nonaktif)
                ? "Akun pengelola induk ({$parentAccount->nama}) dinonaktifkan."
                : $u->alasan_nonaktif,
            'dinonaktifkan_pada' => WitaDateFormatter::dateTime($u->dinonaktifkan_pada),
            'status_pembayaran' => $isSuperAdminRow ? null : $effectiveOwner->status_pembayaran,
            'paket_langganan' => $isSuperAdminRow ? null : (!empty($pendingMeta['paket']) ? $pendingMeta['paket'] : ($effectiveOwner->paket_langganan ?? 'basic')),
            'siklus_langganan' => $isSuperAdminRow ? null : (!empty($pendingMeta['siklus']) ? $pendingMeta['siklus'] : ($effectiveOwner->siklus_langganan ?? 'bulanan')),
            'nominal_langganan' => $isSuperAdminRow ? null : ($isChildAccount ? 0.0 : (isset($pendingMeta['nominal']) ? (float) $pendingMeta['nominal'] : (float) $effectiveOwner->nominal_langganan)),
            'pengajuan_detail' => (!$isSuperAdminRow && !empty($pendingMeta)) ? [
                'is_renewal' => !empty($pendingMeta['is_renewal']),
                'active_paket' => $effectiveOwner->paket_langganan ?? 'basic',
                'target_paket' => $pendingMeta['paket'] ?? ($effectiveOwner->paket_langganan ?? 'basic'),
                'target_paket_nama' => $pendingMeta['paket_nama'] ?? null,
                'target_siklus' => $pendingMeta['siklus'] ?? ($effectiveOwner->siklus_langganan ?? 'bulanan'),
                'target_nominal' => isset($pendingMeta['nominal']) ? (float) $pendingMeta['nominal'] : (float) $effectiveOwner->nominal_langganan,
                'mulai_berlaku_at' => $pendingMeta['mulai_berlaku_at'] ?? null,
                'estimasi_berakhir_at' => $pendingMeta['estimasi_berakhir_at'] ?? null,
            ] : null,
            'parent_nominal_langganan' => $isChildAccount ? (float) $effectiveOwner->nominal_langganan : null,
            'tgl_pembayaran' => $isSuperAdminRow ? null : WitaDateFormatter::dateTime($effectiveOwner->tgl_pembayaran),
            'tgl_pembayaran_date' => $isSuperAdminRow ? null : ($effectiveOwner->tgl_pembayaran ? $effectiveOwner->tgl_pembayaran->format('Y-m-d') : null),
            'tgl_berakhir_langganan' => $isSuperAdminRow ? null : WitaDateFormatter::dateTime($effectiveOwner->tgl_berakhir_langganan),
            'tgl_berakhir_langganan_date' => $isSuperAdminRow ? null : ($effectiveOwner->tgl_berakhir_langganan ? $effectiveOwner->tgl_berakhir_langganan->format('Y-m-d') : null),
            'tgl_diperpanjang' => $isSuperAdminRow ? null : WitaDateFormatter::dateTime($effectiveOwner->tgl_diperpanjang_at),
            'is_subscription_active' => $u->isSubscriptionActive(),
            'sisa_hari_langganan' => $isSuperAdminRow
                ? null
                : ($effectiveOwner->tgl_berakhir_langganan
                    ? (int) now()->startOfDay()->diffInDays($effectiveOwner->tgl_berakhir_langganan->copy()->startOfDay(), false)
                    : null),
            'catatan_pembayaran' => $u->catatan_pembayaran,
            'pengajuan_langganan_at' => WitaDateFormatter::dateTime($effectiveOwner->pengajuan_langganan_at),
            'has_used_trial' => $effectiveOwner->hasUsedTrial(),
            'trial_activated_at' => WitaDateFormatter::dateTime($effectiveOwner->trial_activated_at),
            'bukti_pembayaran' => $isChildAccount ? $effectiveOwner->bukti_pembayaran : $u->bukti_pembayaran,
            'bukti_pembayaran_url' => ($isChildAccount ? $effectiveOwner->bukti_pembayaran : $u->bukti_pembayaran)
                ? route('paket-langganan.bukti-transfer', ['uuid' => ($isChildAccount ? $effectiveOwner->bukti_pembayaran : $u->bukti_pembayaran)])
                : null,
            'status_onboarding' => $u->status_onboarding,
            'is_onboarding_completed' => $u->isProfileCompleted(),
            'nik' => $isSuperAdminRow ? null : $u->nik,
            'nip' => $isSuperAdminRow ? null : $u->nip,
            'agama' => $isSuperAdminRow ? null : $u->agama,
            'jenis_kelamin' => $isSuperAdminRow ? null : $u->jenis_kelamin,
            'tempat_lahir' => $isSuperAdminRow ? null : $u->tempat_lahir,
            'tanggal_lahir' => $isSuperAdminRow ? null : WitaDateFormatter::date($u->tanggal_lahir),
            'jenjang_pendidikan' => $isSuperAdminRow ? null : $u->jenjang_pendidikan,
            'bidang_pendidikan' => $isSuperAdminRow ? null : $u->bidang_pendidikan,
            'status_kawin' => $isSuperAdminRow ? null : $u->status_kawin,
            'telepon' => $isSuperAdminRow ? null : $u->telepon,
            'alamat_lengkap_ktp' => $isSuperAdminRow ? null : $u->alamat_lengkap_ktp,
            'alamat_lengkap_domisili' => $isSuperAdminRow ? null : $u->alamat_lengkap_domisili,
            'provinsi_domisili' => $isSuperAdminRow ? null : $u->provinsi_domisili,
            'kabupaten_domisili' => $isSuperAdminRow ? null : $u->kabupaten_domisili,
            'latitude_domisili' => $isSuperAdminRow ? null : $u->latitude_domisili,
            'longitude_domisili' => $isSuperAdminRow ? null : $u->longitude_domisili,
            'created_at' => WitaDateFormatter::dateTime($u->created_at),
            'unit_sppg' => $u->unitSppg ? [
                'id' => $u->unitSppg->id,
                'id_sppg' => $u->unitSppg->id_sppg,
                'kode_sppg' => $u->unitSppg->kode_sppg,
                'nama' => $u->unitSppg->nama,
                'status' => $u->unitSppg->status,
                'tanggal_operasional' => WitaDateFormatter::date($u->unitSppg->tanggal_operasional),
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
    }

    /**
     * Tentukan tingkat hierarki jabatan dalam 1 grup unit (0 = node tertinggi/pengelola unit).
     */
    private function resolveHierarchyTier(User $u, bool $isChildAccount): int
    {
        if (!$isChildAccount) {
            return 0;
        }

        if ($u->role === User::ROLE_ADMINISTRATOR || in_array($u->jabatan, [
            'Kepala SPPG',
            'Pengawas Keuangan',
            'Pengawas Gizi',
            'Admin',
        ], true)) {
            return 1;
        }

        if (in_array($u->jabatan, [
            'Koordinator',
            'Koordinator Lapangan',
        ], true)) {
            return 2;
        }

        return 3;
    }

    /**
     * Rapatkan level indentasi per grup unit SPPG sehingga berurutan mulus dari node tertinggi ke terendah.
     */
    private function applyHierarchyTreeDepths(\Illuminate\Support\Collection $rows): \Illuminate\Support\Collection
    {
        $tiersByGroup = [];
        foreach ($rows as $row) {
            if (!($row['is_child_account'] ?? false)) {
                continue;
            }
            $groupKey = (string) ($row['unit_sppg']['id'] ?? ($row['parent_user']['id'] ?? 'standalone'));
            $tier = (int) ($row['hierarchy_tier'] ?? 1);
            $tiersByGroup[$groupKey][$tier] = true;
        }

        $rankMaps = [];
        foreach ($tiersByGroup as $groupKey => $tiers) {
            $sorted = array_keys($tiers);
            sort($sorted);
            foreach ($sorted as $idx => $tier) {
                $rankMaps[$groupKey][$tier] = $idx + 1;
            }
        }

        return $rows->map(function (array $row) use ($rankMaps) {
            if (!($row['is_child_account'] ?? false)) {
                $row['tree_level'] = 0;
                return $row;
            }

            $groupKey = (string) ($row['unit_sppg']['id'] ?? ($row['parent_user']['id'] ?? 'standalone'));
            $tier = (int) ($row['hierarchy_tier'] ?? 1);
            $row['tree_level'] = $rankMaps[$groupKey][$tier] ?? 1;

            return $row;
        });
    }

    /**
     * Ubah role dan status akun pengguna secara manual oleh Administrator / Superadmin.
     */
    public function updateRole(Request $request, User $user): RedirectResponse
    {
        $currentUser = $request->user();
        abort_unless($currentUser?->isSuperAdmin(), 403, 'Hanya Superadmin Platform yang dapat mengubah role atau langganan pengguna.');

        // Mencegah administrator mengedit akun dirinya sendiri di panel pengguna
        if ($currentUser->id === $user->id) {
            return back()->with('error', 'Anda tidak dapat mengedit akun Anda sendiri melalui panel ini.');
        }

        $allowedRoles = User::ROLES;

        $validated = $request->validate([
            'role' => ['required', 'string', Rule::in($allowedRoles)],
            'jabatan' => ['nullable', 'string', 'max:150'],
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

        $parentAccount = $user->resolveParentAccount();
        if ($parentAccount && ($validated['role'] ?? $user->role) !== User::ROLE_SUPERADMIN) {
            unset(
                $validated['paket_langganan'],
                $validated['status_pembayaran'],
                $validated['tgl_pembayaran'],
                $validated['tgl_berakhir_langganan']
            );

            $privFields = [];
            if (array_key_exists('jabatan', $validated)) {
                $rawJabatan = trim((string) ($validated['jabatan'] ?? ''));
                $privFields['jabatan'] = $rawJabatan !== '' ? (\App\Models\Petugas::normalizeJabatan($rawJabatan) ?: $rawJabatan) : null;
                unset($validated['jabatan']);
            }
            if (isset($validated['role'])) {
                $privFields['role'] = $validated['role'];
                unset($validated['role']);
            }

            $user->update($validated);
            if (!empty($privFields)) {
                $user->forceFill($privFields)->save();
            }

            PaketLanggananService::syncChildrenFromParent($parentAccount);

            return back()->with('success', "Role & jabatan pengguna {$user->nama} ({$user->email}) diperbarui (status langganan tetap mengikuti induk).");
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

            if (!empty($validated['tgl_berakhir_langganan']) && $user->tgl_pembayaran !== null && $user->tgl_berakhir_langganan !== null) {
                $newEnd = $validated['tgl_berakhir_langganan'] instanceof \Carbon\Carbon
                    ? $validated['tgl_berakhir_langganan']
                    : \Carbon\Carbon::parse($validated['tgl_berakhir_langganan']);
                if ($newEnd->gt($user->tgl_berakhir_langganan)) {
                    $validated['tgl_diperpanjang_at'] = now();
                }
            }
        }

        $privFields = [];
        if (array_key_exists('jabatan', $validated)) {
            $rawJabatan = trim((string) ($validated['jabatan'] ?? ''));
            $privFields['jabatan'] = $rawJabatan !== '' ? (\App\Models\Petugas::normalizeJabatan($rawJabatan) ?: $rawJabatan) : null;
            unset($validated['jabatan']);
        }
        if (isset($validated['role'])) {
            $privFields['role'] = $validated['role'];
            if ($validated['role'] === User::ROLE_SUPERADMIN) {
                $privFields['unit_sppg_id'] = null;
                $privFields['jabatan'] = null;
                $privFields['paket_langganan'] = null;
                $privFields['siklus_langganan'] = null;
                $privFields['nominal_langganan'] = null;
                $privFields['status_pembayaran'] = null;
                $privFields['tgl_pembayaran'] = null;
                $privFields['tgl_berakhir_langganan'] = null;
                $privFields['tgl_diperpanjang_at'] = null;
                $validated['paket_langganan'] = null;
                $validated['siklus_langganan'] = null;
                $validated['nominal_langganan'] = null;
                $validated['tgl_pembayaran'] = null;
                $validated['tgl_berakhir_langganan'] = null;
                $validated['tgl_diperpanjang_at'] = null;
            }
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

        $freshTarget = $user->fresh();
        if (!$freshTarget->isSuperAdmin()) {
            if ($parentAccount = $freshTarget->resolveParentAccount()) {
                PaketLanggananService::syncChildrenFromParent($parentAccount);
            } else {
                PaketLanggananService::syncChildrenFromParent($freshTarget);
            }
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

        if ($user->isChildOfUnitOwner()) {
            return back()->with('error', 'Akun ini berada di bawah induk unit SPPG. Verifikasi langganan hanya dilakukan pada akun induk.');
        }

        $validated = $request->validate([
            'role' => ['nullable', 'string', Rule::in([User::ROLE_MEMBER, User::ROLE_ADMINISTRATOR])],
        ]);

        $requestedRole = $validated['role'] ?? null;

        $result = DB::transaction(function () use ($user, $requestedRole) {
            $lockedUser = User::whereKey($user->id)->lockForUpdate()->firstOrFail();

            if ($lockedUser->status_pembayaran !== 'menunggu_pembayaran') {
                return ['ok' => false, 'message' => 'Pengajuan langganan ini sudah diproses atau tidak berstatus menunggu pembayaran.'];
            }

            $proofFile = !empty($lockedUser->bukti_pembayaran)
                ? TenantFile::where('uuid', $lockedUser->bukti_pembayaran)->first(['metadata'])
                : null;
            $meta = is_array($proofFile?->metadata) ? $proofFile->metadata : [];
            $isRenewalSubmission = !empty($meta['is_renewal']);

            $paket = ($isRenewalSubmission && in_array($meta['paket'] ?? '', [User::PAKET_BASIC, User::PAKET_STANDART, User::PAKET_PRO], true))
                ? $meta['paket']
                : ($lockedUser->paket_langganan ?? User::PAKET_BASIC);
            $isFree = $paket === User::PAKET_FREE;

            if ($isFree && $lockedUser->hasUsedTrial()) {
                return ['ok' => false, 'message' => 'Akun ini sudah pernah mengaktifkan Free Trial 3 Hari sebelumnya. Minta pengguna memilih paket berbayar atau ubah paket di Edit Role & Status.'];
            }

            if (!$isFree && empty($lockedUser->bukti_pembayaran)) {
                return ['ok' => false, 'message' => 'Pengajuan paket berbayar wajib memiliki bukti transfer sebelum disetujui.'];
            }

            $siklus = $isFree
                ? User::SIKLUS_TRIAL_3_HARI
                : (($isRenewalSubmission && in_array($meta['siklus'] ?? '', [User::SIKLUS_BULANAN, User::SIKLUS_TAHUNAN], true)
                    ? $meta['siklus']
                    : $lockedUser->siklus_langganan) === User::SIKLUS_TAHUNAN ? User::SIKLUS_TAHUNAN : User::SIKLUS_BULANAN);

            $daftarPaket = PaketLanggananService::getDaftarPaket();
            $trialDays = PaketLanggananService::getTrialDays();
            $infoPaket = $daftarPaket[$paket] ?? $daftarPaket[User::PAKET_BASIC];
            $nominal = $isFree ? 0 : ($siklus === User::SIKLUS_TAHUNAN ? $infoPaket['harga_tahunan'] : $infoPaket['harga_bulanan']);

            $period = PaketLanggananService::computeSubscriptionPeriod($lockedUser, $siklus);
            $startAt = ($period['is_akumulasi'] && $lockedUser->tgl_pembayaran !== null)
                ? $lockedUser->tgl_pembayaran->copy()
                : $period['start_at'];
            $endAt = $period['end_at'];

            $existingValidRole = in_array($lockedUser->role, [User::ROLE_MEMBER, User::ROLE_ADMINISTRATOR], true)
                ? $lockedUser->role
                : null;
            $nextRole = $requestedRole ?: ($existingValidRole ?? User::ROLE_MEMBER);

            $updateData = [
                'paket_langganan' => $paket,
                'siklus_langganan' => $siklus,
                'nominal_langganan' => $nominal,
                'tgl_pembayaran' => $startAt,
                'tgl_berakhir_langganan' => $endAt,
                'pengajuan_langganan_at' => null,
                'catatan_pembayaran' => $isFree
                    ? "Pengajuan Paket Free Trial {$trialDays} Hari telah disetujui Administrator."
                    : ($period['is_akumulasi']
                        ? "Perpanjangan {$infoPaket['nama']} disetujui & ditambahkan hingga " . WitaDateFormatter::dateTime($endAt) . '.'
                        : "Pembayaran {$infoPaket['nama']} telah diverifikasi & disetujui Administrator."),
            ];

            if ($period['is_akumulasi']) {
                $updateData['tgl_diperpanjang_at'] = now();
            }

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

        PaketLanggananService::syncChildrenFromParent($result['user']->fresh());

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

        if ($user->isChildOfUnitOwner()) {
            return back()->with('error', 'Akun ini berada di bawah induk unit SPPG. Penolakan langganan dilakukan pada akun induk.');
        }

        $validated = $request->validate([
            'alasan_penolakan' => ['nullable', 'string', 'max:500'],
        ], [
            'alasan_penolakan.max' => 'Alasan penolakan maksimal 500 karakter.',
        ]);

        $meta = [];
        if (!empty($user->bukti_pembayaran)) {
            $oldFile = TenantFile::where('uuid', $user->bukti_pembayaran)->first();
            if ($oldFile) {
                $meta = is_array($oldFile->metadata) ? $oldFile->metadata : [];
                $fileService->deleteFile($oldFile);
            }
        }

        $daftarPaket = PaketLanggananService::getDaftarPaket();
        $paketSaatIni = $user->paket_langganan ?? User::PAKET_BASIC;
        $targetPaket = !empty($meta['paket']) ? $meta['paket'] : $paketSaatIni;
        $infoTarget = $daftarPaket[$targetPaket] ?? $daftarPaket[User::PAKET_BASIC];
        $reason = trim((string) ($validated['alasan_penolakan'] ?? ''));

        $keepActivePlan = !$user->isGuest() && $user->isPaymentVerified() && $user->isSubscriptionActive() && $user->tgl_pembayaran !== null;

        $catatanPenolakan = $keepActivePlan
            ? ($reason !== ''
                ? "Pengajuan perpanjangan {$infoTarget['nama']} ditolak: {$reason}. Paket aktif Anda saat ini tetap berlaku."
                : "Pengajuan perpanjangan {$infoTarget['nama']} ditolak oleh Administrator. Paket aktif Anda saat ini tetap berlaku.")
            : ($reason !== ''
                ? "Pengajuan {$infoTarget['nama']} ditolak: {$reason}"
                : "Pengajuan {$infoTarget['nama']} ditolak oleh Administrator. Silakan pilih paket atau unggah ulang bukti transfer yang valid.");

        $updateData = [
            'bukti_pembayaran' => null,
            'pengajuan_langganan_at' => null,
            'catatan_pembayaran' => $catatanPenolakan,
        ];

        // Jika paket yang ditolak adalah Free Trial pada akun baru/expired, kembalikan ke default Basic agar bisa memilih paket berbayar
        if (!$keepActivePlan && $paketSaatIni === User::PAKET_FREE) {
            $infoBasic = $daftarPaket[User::PAKET_BASIC];
            $updateData['paket_langganan'] = User::PAKET_BASIC;
            $updateData['siklus_langganan'] = User::SIKLUS_BULANAN;
            $updateData['nominal_langganan'] = $infoBasic['harga_bulanan'];
        }

        $user->update($updateData);
        $user->forceFill([
            'status_pembayaran' => $keepActivePlan ? 'lunas' : 'belum_bayar',
        ])->save();

        PaketLanggananService::syncChildrenFromParent($user->fresh());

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
     * Terbitkan ulang tautan Buat Kata Sandi bagi akun staf yang masih menunggu atau kedaluwarsa.
     */
    public function resendAccountSetup(Request $request, User $user): RedirectResponse
    {
        $currentUser = $request->user();
        abort_unless($currentUser?->isSuperAdmin(), 403, 'Hanya Superadmin Platform yang berwenang menerbitkan ulang tautan verifikasi akun.');

        if (! $user->pending_password_setup) {
            return back()->with('info', "Akun {$user->email} sudah menyelesaikan pengaturan kata sandi.");
        }

        $validated = $request->validate([
            'expiry_hours' => ['nullable', 'integer', 'min:1', 'max:720'],
        ]);
        $hours = max(1, min(720, (int) ($validated['expiry_hours'] ?? 72)));
        $expiresAt = now()->addHours($hours);
        $plainToken = Str::random(64);

        $user->forceFill([
            'password_setup_token' => hash('sha256', $plainToken),
            'pending_password_setup' => true,
            'password_setup_expires_at' => $expiresAt,
        ])->save();

        $setupUrl = URL::temporarySignedRoute(
            'staff.password.setup',
            $expiresAt,
            [
                'user' => $user->id,
                'token' => $plainToken,
            ]
        );

        $unitNama = $user->unitSppg?->nama ?: 'Unit SPPG';
        $jabatanLabel = $user->jabatan ?: 'Staf Unit SPPG';

        try {
            $user->notify(new StaffAccountSetupNotification($setupUrl, $unitNama, $jabatanLabel, $hours));
        } catch (\Throwable $e) {
            Log::warning('Gagal mengirim ulang tautan buat kata sandi dari Kelola Pengguna', [
                'user_id' => $user->id,
                'email' => $user->email,
                'error' => $e->getMessage(),
            ]);

            return back()->with('error', "Gagal mengirim ulang email aktivasi ke {$user->email}: {$e->getMessage()}");
        }

        $mailSetting = PengaturanLayanan::getKategori('mail');
        MailConfigService::recordSentEmail($mailSetting?->driver === 'smtp' ? 'smtp' : 'log');

        return back()->with('success', "Tautan verifikasi baru (berlaku {$hours} jam) berhasil dikirim ke {$user->email}.");
    }

    /**
     * Aktifkan atau nonaktifkan akun pengguna oleh Administrator / Superadmin.
     */
    public function toggleStatus(Request $request, User $user): RedirectResponse
    {
        $currentUser = $request->user();
        abort_unless($currentUser?->isSuperAdmin(), 403, 'Hanya Superadmin Platform yang dapat mengubah status akun pengguna.');

        if ($currentUser->id === $user->id) {
            return back()->with('error', 'Anda tidak dapat menonaktifkan akun Anda sendiri.');
        }

        if ($user->isSuperAdmin()) {
            return back()->with('error', 'Akun Superadmin tidak dapat dinonaktifkan.');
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
        abort_unless($currentUser?->isSuperAdmin(), 403, 'Hanya Superadmin Platform yang dapat menghapus akun pengguna.');

        if ($currentUser->id === $user->id) {
            return back()->with('error', 'Anda tidak dapat menghapus akun Anda sendiri.');
        }

        if ($user->isSuperAdmin()) {
            return back()->with('error', 'Akun Superadmin tidak dapat dihapus.');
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

    /**
     * Masuk sebagai pengguna lain (Impersonation) khusus Superadmin Platform
     * untuk meninjau keseluruhan isi dan tampilan akun pengguna tersebut.
     */
    public function impersonate(Request $request, User $user): RedirectResponse
    {
        $currentUser = $request->user();
        abort_unless(
            $currentUser?->isSuperAdmin(),
            403,
            'Hanya Superadmin Platform yang dapat masuk ke tampilan akun pengguna lain.'
        );

        if ($request->session()->has('impersonator_id')) {
            return back()->with('error', 'Keluar terlebih dahulu dari mode tinjau akun yang sedang aktif sebelum berpindah akun.');
        }

        if ($currentUser->id === $user->id) {
            return back()->with('error', 'Anda sudah login menggunakan akun Anda sendiri.');
        }

        if ($user->isSuperAdmin()) {
            return back()->with('error', 'Akun Superadmin tidak dapat dibuka melalui mode tinjau akun.');
        }

        HandleInertiaRequests::forgetUserJabatanCache($user->id);
        HandleInertiaRequests::forgetUnitCache($user->unit_sppg_id);

        Auth::guard('web')->login($user);
        $request->session()->put([
            'impersonator_id' => $currentUser->id,
            'impersonator_return_url' => route('admin.pengguna.index', [], false),
            'impersonator_started_at' => now()->toIso8601String(),
        ]);
        $request->session()->regenerate();

        Log::info('Superadmin memulai mode tinjau akun pengguna.', [
            'impersonator_id' => $currentUser->id,
            'target_user_id' => $user->id,
            'ip' => $request->ip(),
        ]);

        $displayName = $user->nama_lengkap ?: $user->nama;

        return redirect(route('dashboard', [], false))
            ->with('info', "Anda sedang melihat tampilan akun {$displayName} ({$user->email}).");
    }

    /**
     * Keluar dari mode tinjau akun pengguna dan kembali ke akun Superadmin asli.
     */
    public function leaveImpersonation(Request $request): RedirectResponse
    {
        $impersonatorId = $request->session()->get('impersonator_id');
        $returnUrl = $request->session()->get('impersonator_return_url', route('admin.pengguna.index', [], false));
        $currentUser = $request->user();

        $request->session()->forget([
            'impersonator_id',
            'impersonator_return_url',
            'impersonator_started_at',
        ]);

        if (!$impersonatorId) {
            return redirect(route('dashboard', [], false));
        }

        $impersonator = User::find($impersonatorId);
        if (!$impersonator || !$impersonator->isSuperAdmin() || !$impersonator->isActiveAccount()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect(route('login', [], false))
                ->with('error', 'Sesi Superadmin tidak lagi valid. Silakan login kembali.');
        }

        Auth::guard('web')->login($impersonator);
        $request->session()->regenerate();

        Log::info('Superadmin mengakhiri mode tinjau akun pengguna.', [
            'impersonator_id' => $impersonator->id,
            'target_user_id' => $currentUser?->id,
            'ip' => $request->ip(),
        ]);

        // Validasi returnUrl agar selalu berupa path internal yang aman
        $safeTarget = is_string($returnUrl) && str_starts_with($returnUrl, '/') && !str_starts_with($returnUrl, '//')
            ? $returnUrl
            : route('admin.pengguna.index', [], false);

        return redirect($safeTarget)
            ->with('success', "Berhasil kembali ke akun Superadmin ({$impersonator->nama}).");
    }
}

