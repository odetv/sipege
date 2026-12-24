<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsureModuleAccess;
use App\Models\TenantFile;
use App\Models\User;
use App\Services\PaketLanggananService;
use App\Services\TenantFileService;
use App\Support\WitaDateFormatter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PaketLanggananController extends Controller
{
    /**
     * Tampilkan halaman pilihan paket langganan aplikasi (untuk akun baru / masa aktif habis).
     */
    public function index(Request $request): Response|RedirectResponse
    {
        $user = $request->user();

        if ($user->isSuperAdmin()) {
            return EnsureModuleAccess::rejectSuperadminOperationalAccess($request, 'paket_langganan', 'view');
        }

        if ($user->isChildOfUnitOwner()) {
            if ($user->isSubscriptionActive()) {
                return $user->isProfileCompleted()
                    ? redirect()->route('dashboard')
                    : redirect()->route('onboarding.index');
            }

            return redirect()->route('subscription.expired');
        }

        $isActivePaid = !$user->isGuest() && $user->isPaymentVerified() && $user->isSubscriptionActive();

        // Redirect URL lama ?perpanjang=1 atau pengajuan aktif ke path khusus /paket-langganan/perpanjang yang bersih
        if ($isActivePaid && ($request->boolean('perpanjang') || $user->status_pembayaran === 'menunggu_pembayaran')) {
            return redirect()->route('paket-langganan.perpanjang');
        }

        if ($isActivePaid) {
            return $user->isProfileCompleted()
                ? redirect()->route('dashboard')
                : redirect()->route('onboarding.index');
        }

        return $this->renderSubscriptionPage($request, false);
    }

    /**
     * Halaman khusus perpanjangan paket langganan bagi pengguna berbayar yang masih aktif.
     */
    public function perpanjang(Request $request): Response|RedirectResponse
    {
        $user = $request->user();

        if ($user->isSuperAdmin()) {
            return EnsureModuleAccess::rejectSuperadminOperationalAccess($request, 'paket_langganan', 'view');
        }

        if ($user->isChildOfUnitOwner()) {
            if ($user->isSubscriptionActive()) {
                return $user->isProfileCompleted()
                    ? redirect()->route('dashboard')
                    : redirect()->route('onboarding.index');
            }

            return redirect()->route('subscription.expired');
        }

        $isActivePaid = !$user->isGuest() && $user->isPaymentVerified() && $user->isSubscriptionActive();
        if (!$isActivePaid) {
            return redirect()->route('paket-langganan.index');
        }

        return $this->renderSubscriptionPage($request, true);
    }

    private function renderSubscriptionPage(Request $request, bool $isRenewal): Response
    {
        $user = $request->user();

        $hasUsedTrial = $user->hasUsedTrial();
        $daftarPaket = PaketLanggananService::getDaftarPaket();
        $trialDays = PaketLanggananService::getTrialDays();
        $activePaketKode = $user->paket_langganan ?? User::PAKET_BASIC;
        $activeSiklusKode = $user->siklus_langganan ?? User::SIKLUS_BULANAN;
        $hasSubmittedBukti = $user->status_pembayaran === 'menunggu_pembayaran';
        $proofFile = ($hasSubmittedBukti && $user->bukti_pembayaran)
            ? TenantFile::where('uuid', $user->bukti_pembayaran)->first()
            : null;
        $proofMeta = is_array($proofFile?->metadata) ? $proofFile->metadata : [];

        if ($isRenewal) {
            $draft = $request->session()->get("renewal_selection_{$user->id}", []);
            $candidatePaket = $hasSubmittedBukti && in_array($proofMeta['paket'] ?? '', [User::PAKET_BASIC, User::PAKET_STANDART, User::PAKET_PRO], true)
                ? $proofMeta['paket']
                : ($draft['paket'] ?? ($activePaketKode === User::PAKET_FREE ? User::PAKET_BASIC : $activePaketKode));
            if (!in_array($candidatePaket, [User::PAKET_BASIC, User::PAKET_STANDART, User::PAKET_PRO], true) || empty($daftarPaket[$candidatePaket]['is_active'])) {
                $candidatePaket = collect([User::PAKET_BASIC, User::PAKET_STANDART, User::PAKET_PRO])
                    ->first(fn ($k) => !empty($daftarPaket[$k]['is_active'])) ?? User::PAKET_BASIC;
            }
            $paketAktif = $candidatePaket;

            $candidateSiklus = $hasSubmittedBukti && in_array($proofMeta['siklus'] ?? '', [User::SIKLUS_BULANAN, User::SIKLUS_TAHUNAN], true)
                ? $proofMeta['siklus']
                : ($draft['siklus'] ?? $activeSiklusKode);
            $siklusAktif = $candidateSiklus === User::SIKLUS_TAHUNAN ? User::SIKLUS_TAHUNAN : User::SIKLUS_BULANAN;
        } else {
            $paketAktif = $activePaketKode;
            if (($hasUsedTrial || empty($daftarPaket[User::PAKET_FREE]['is_active'])) && $paketAktif === User::PAKET_FREE && !$hasSubmittedBukti) {
                $paketAktif = User::PAKET_BASIC;
            }
            $siklusAktif = $activeSiklusKode;
        }

        $infoPaket = $daftarPaket[$paketAktif] ?? $daftarPaket[User::PAKET_BASIC];
        $activeInfoPaket = $daftarPaket[$activePaketKode] ?? $daftarPaket[User::PAKET_BASIC];
        $validityPreviews = PaketLanggananService::buildValidityPreviews($user);

        // Hitung nominal dan periode berdasarkan paket dan siklus
        if ($paketAktif === User::PAKET_FREE) {
            $siklusAktif = User::SIKLUS_TRIAL_3_HARI;
            $nominal = 0;
            $durasiText = "{$trialDays} Hari Operasional (Uji Coba Trial)";
        } elseif ($siklusAktif === User::SIKLUS_TAHUNAN) {
            $nominal = (float) $infoPaket['harga_tahunan'];
            $durasiText = $validityPreviews[User::SIKLUS_TAHUNAN]['durasi_label'] ?? '1 Tahun (12 Bulan Operasional)';
        } else {
            $siklusAktif = User::SIKLUS_BULANAN;
            $nominal = (float) $infoPaket['harga_bulanan'];
            $durasiText = $validityPreviews[User::SIKLUS_BULANAN]['durasi_label'] ?? '1 Bulan (30 Hari Operasional)';
        }

        $selectedValidity = $validityPreviews[$siklusAktif] ?? $validityPreviews[User::SIKLUS_BULANAN];
        $nomorInvoice = 'INV-SUB-' . date('Ym') . '-' . str_pad($user->id, 4, '0', STR_PAD_LEFT);

        $isExpired = !$user->isGuest() && $user->isPaymentVerified() && !$user->isSubscriptionActive();
        $sisaHari = $user->tgl_berakhir_langganan
            ? (int) now()->startOfDay()->diffInDays($user->tgl_berakhir_langganan->copy()->startOfDay(), false)
            : null;

        return Inertia::render('Auth/PaketLangganan', [
            'user' => [
                'id' => $user->id,
                'nama' => $user->nama,
                'email' => $user->email,
                'role' => $user->role,
                'status_pembayaran' => $user->status_pembayaran,
                'status_onboarding' => $user->status_onboarding,
                'paket_langganan' => $paketAktif,
                'siklus_langganan' => $siklusAktif,
                'nominal_langganan' => $nominal,
                'active_paket_langganan' => $activePaketKode,
                'active_paket_nama' => $activeInfoPaket['nama'] ?? ('Paket ' . ucfirst($activePaketKode)),
                'active_siklus_langganan' => $activeSiklusKode,
                'catatan_pembayaran' => $isRenewal && $user->status_pembayaran === 'lunas' ? null : $user->catatan_pembayaran,
                'pengajuan_langganan_at' => WitaDateFormatter::dateTime($user->pengajuan_langganan_at),
                'has_used_trial' => $hasUsedTrial,
                'has_submitted_bukti' => $hasSubmittedBukti,
                'bukti_pembayaran' => $hasSubmittedBukti ? $user->bukti_pembayaran : null,
                'bukti_pembayaran_url' => $hasSubmittedBukti && $user->bukti_pembayaran
                    ? route('paket-langganan.bukti-transfer', ['uuid' => $user->bukti_pembayaran])
                    : null,
                'tgl_pembayaran' => WitaDateFormatter::dateTime($user->tgl_pembayaran),
                'tgl_berakhir_langganan' => WitaDateFormatter::dateTime($user->tgl_berakhir_langganan),
                'sisa_hari' => $sisaHari,
                'is_expired' => $isExpired,
                'is_renewal' => $isRenewal,
                'created_at' => WitaDateFormatter::dateTime($user->created_at),
            ],
            'daftar_paket' => $daftarPaket,
            'package_features' => PaketLanggananService::getPackageFeatureMatrix(),
            'validity_previews' => $validityPreviews,
            'invoice' => [
                'nomor' => $nomorInvoice,
                'tanggal' => WitaDateFormatter::fullDate(WitaDateFormatter::now()),
                'jatuh_tempo' => WitaDateFormatter::fullDate(WitaDateFormatter::now()->addDays(3)),
                'item' => $paketAktif === User::PAKET_FREE
                    ? "Paket Free Trial {$trialDays} Hari (Bila Disetujui) - Sistem Pengelolaan SPPG (SIPEGE)"
                    : ($isRenewal
                        ? 'Perpanjangan Paket Langganan ' . $infoPaket['nama'] . ' (' . ucfirst($siklusAktif) . ') - SIPEGE'
                        : 'Paket Langganan ' . $infoPaket['nama'] . ' (' . ucfirst($siklusAktif) . ') - SIPEGE'),
                'periode' => $durasiText,
                'masa_berlaku' => $selectedValidity,
                'subtotal' => $nominal,
                'pajak' => 0,
                'total' => $nominal,
                'is_free' => $paketAktif === User::PAKET_FREE,
            ],
            'rekening' => PaketLanggananService::getRekening(),
        ]);
    }

    /**
     * Ubah pilihan paket langganan dan siklus penagihan (bulanan / tahunan).
     */
    public function updatePaket(Request $request): RedirectResponse
    {
        $user = $request->user();
        if ($user->isChildOfUnitOwner()) {
            return back()->with('error', 'Paket langganan akun Anda mengikuti akun induk pengelola unit SPPG.');
        }

        $alreadySubmitted = $user->status_pembayaran === 'menunggu_pembayaran';

        if ($alreadySubmitted) {
            return back()->with('error', 'Pengajuan paket Anda sedang menunggu verifikasi Administrator.');
        }

        $request->validate([
            'paket_langganan' => ['required', 'string', 'in:free,basic,standart,pro'],
            'siklus_langganan' => ['nullable', 'string', 'in:bulanan,tahunan,3_hari'],
        ]);

        $user = $request->user();
        $paket = $request->paket_langganan;
        $daftarPaket = PaketLanggananService::getDaftarPaket();
        $trialDays = PaketLanggananService::getTrialDays();

        if (empty($daftarPaket[$paket]['is_active'])) {
            return back()->with('error', 'Paket yang dipilih sedang dinonaktifkan oleh Administrator. Silakan pilih paket lainnya.');
        }

        if ($paket === User::PAKET_FREE && $user->hasUsedTrial()) {
            return back()->with('error', "Paket Free Trial {$trialDays} Hari hanya dapat diaktifkan satu kali per akun. Silakan pilih paket lainnya.");
        }

        $infoPaket = $daftarPaket[$paket];
        $isActivePaid = !$user->isGuest() && $user->isPaymentVerified() && $user->isSubscriptionActive();

        if ($isActivePaid && $paket === User::PAKET_FREE) {
            return back()->with('error', 'Perpanjangan paket aktif hanya mendukung paket berbayar (Basic, Standart, atau Pro).');
        }

        if ($paket === User::PAKET_FREE) {
            $siklus = User::SIKLUS_TRIAL_3_HARI;
            $nominal = 0;
        } else {
            $siklus = $request->siklus_langganan === User::SIKLUS_TAHUNAN ? User::SIKLUS_TAHUNAN : User::SIKLUS_BULANAN;
            $nominal = $siklus === User::SIKLUS_TAHUNAN ? $infoPaket['harga_tahunan'] : $infoPaket['harga_bulanan'];
        }

        $siklusLabel = match ($siklus) {
            User::SIKLUS_TRIAL_3_HARI => "{$trialDays} Hari",
            User::SIKLUS_TAHUNAN => 'Tahunan',
            default => 'Bulanan',
        };

        // Pada mode perpanjangan paket aktif, simpan rencana pilihan sementara di sesi
        // agar paket aktif pengguna saat ini tidak berubah sebelum pembayaran diverifikasi.
        if ($isActivePaid) {
            $request->session()->put("renewal_selection_{$user->id}", [
                'paket' => $paket,
                'siklus' => $siklus,
            ]);

            return back()->with('success', 'Rencana perpanjangan dipilih: ' . $infoPaket['nama'] . ' (' . $siklusLabel . '). Paket aktif Anda saat ini tetap berjalan normal.');
        }

        $user->update([
            'paket_langganan' => $paket,
            'siklus_langganan' => $siklus,
            'nominal_langganan' => $nominal,
        ]);

        PaketLanggananService::syncChildrenFromParent($user->fresh());

        return back()->with('success', 'Paket langganan diperbarui ke ' . $infoPaket['nama'] . ' (' . $siklusLabel . ').');
    }

    /**
     * Ajukan persetujuan paket Free Trial ke Administrator.
     */
    public function ajukanFree(Request $request): RedirectResponse
    {
        $user = $request->user();
        if ($user->isChildOfUnitOwner()) {
            return back()->with('error', 'Pengajuan Free Trial hanya dapat dilakukan oleh akun induk pengelola unit SPPG.');
        }

        if (!$user->isGuest() && $user->isPaymentVerified() && $user->isSubscriptionActive()) {
            return back()->with('error', 'Akun dengan paket aktif tidak dapat mengajukan Free Trial. Silakan pilih paket berbayar untuk memperpanjang masa aktif.');
        }

        if ($user->status_pembayaran === 'menunggu_pembayaran') {
            return back()->with('error', 'Pengajuan Anda sudah dikirim dan sedang menunggu persetujuan Administrator.');
        }

        $daftarPaket = PaketLanggananService::getDaftarPaket();
        $trialDays = PaketLanggananService::getTrialDays();

        if (empty($daftarPaket[User::PAKET_FREE]['is_active'])) {
            return back()->with('error', 'Paket Free Trial sedang tidak tersedia saat ini. Silakan pilih paket berbayar.');
        }

        if ($user->hasUsedTrial()) {
            return back()->with('error', "Akun ini sudah pernah mengaktifkan Paket Free Trial {$trialDays} Hari. Silakan pilih paket Basic, Standart, atau Pro.");
        }

        $user->update([
            'paket_langganan' => User::PAKET_FREE,
            'siklus_langganan' => User::SIKLUS_TRIAL_3_HARI,
            'nominal_langganan' => 0,
            'catatan_pembayaran' => "Pengajuan Paket Free {$trialDays} Hari berhasil dikirim. Menunggu persetujuan admin.",
            'pengajuan_langganan_at' => now(),
        ]);
        $user->forceFill([
            'status_pembayaran' => 'menunggu_pembayaran',
        ])->save();

        PaketLanggananService::syncChildrenFromParent($user->fresh());

        return back()->with('success', "Pengajuan Paket Free {$trialDays} Hari berhasil dikirim dan tercatat di Admin. Akses akan dibuka setelah disetujui.");
    }

    /**
     * Konfirmasi pengiriman 1 foto bukti pembayaran transfer oleh pengguna (wajib <= 100 KB).
     */
    public function konfirmasi(Request $request, TenantFileService $fileService): RedirectResponse
    {
        $user = $request->user();
        if ($user->isChildOfUnitOwner()) {
            return back()->with('error', 'Pembayaran paket langganan hanya dapat dilakukan oleh akun induk pengelola unit SPPG.');
        }

        $alreadySubmitted = $user->status_pembayaran === 'menunggu_pembayaran';

        if ($alreadySubmitted) {
            return back()->with('error', 'Bukti transfer Anda sudah pernah diunggah dan sedang menunggu verifikasi Administrator.');
        }

        $request->validate([
            'bukti_transfer' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:105'],
            'catatan' => ['nullable', 'string', 'max:500'],
            'paket_langganan' => ['nullable', 'string', 'in:basic,standart,pro'],
            'siklus_langganan' => ['nullable', 'string', 'in:bulanan,tahunan'],
        ], [
            'bukti_transfer.required' => 'Foto bukti transfer wajib diunggah (1 foto).',
            'bukti_transfer.image' => 'Bukti transfer harus berupa berkas gambar (JPG, PNG, atau WEBP).',
            'bukti_transfer.mimes' => 'Format foto bukti transfer harus JPG, PNG, atau WEBP.',
            'bukti_transfer.max' => 'Ukuran foto bukti transfer setelah kompresi maksimal 100 KB.',
            'catatan.max' => 'Catatan transfer maksimal 500 karakter.',
        ]);

        $unitId = $user->unit_sppg_id ?? $user->getCachedUnitSppg()?->id;
        $isRenewal = !$user->isGuest() && $user->isPaymentVerified() && $user->isSubscriptionActive();
        $daftarPaket = PaketLanggananService::getDaftarPaket();
        $draft = $request->session()->get("renewal_selection_{$user->id}", []);

        $targetPaket = $request->input('paket_langganan')
            ?: ($isRenewal ? ($draft['paket'] ?? ($user->paket_langganan === User::PAKET_FREE ? User::PAKET_BASIC : $user->paket_langganan)) : $user->paket_langganan);
        if (!$targetPaket || !isset($daftarPaket[$targetPaket])) {
            $targetPaket = User::PAKET_BASIC;
        }
        if ($isRenewal && $targetPaket === User::PAKET_FREE) {
            return back()->with('error', 'Perpanjangan paket aktif wajib memilih paket berbayar (Basic, Standart, atau Pro).');
        }
        if (empty($daftarPaket[$targetPaket]['is_active'])) {
            return back()->with('error', 'Paket yang dipilih sedang dinonaktifkan oleh Administrator.');
        }

        $targetSiklus = ($request->input('siklus_langganan') ?? ($isRenewal ? ($draft['siklus'] ?? $user->siklus_langganan) : $user->siklus_langganan)) === User::SIKLUS_TAHUNAN
            ? User::SIKLUS_TAHUNAN
            : User::SIKLUS_BULANAN;
        $infoTarget = $daftarPaket[$targetPaket];
        $targetNominal = (float) ($targetSiklus === User::SIKLUS_TAHUNAN ? ($infoTarget['harga_tahunan'] ?? 0) : ($infoTarget['harga_bulanan'] ?? 0));
        $period = PaketLanggananService::computeSubscriptionPeriod($user, $targetSiklus);

        if (!empty($user->bukti_pembayaran)) {
            $oldFile = TenantFile::where('uuid', $user->bukti_pembayaran)->first();
            if ($oldFile) {
                $fileService->deleteFile($oldFile);
            }
        }

        $stored = $fileService->storeUploadedFile(
            $request->file('bukti_transfer'),
            'bukti_pembayaran_langganan',
            [
                'unit_sppg_id' => $unitId,
                'uploaded_by' => $user->id,
                'visibility' => 'private',
                'date_partition' => true,
                'skip_quota' => $unitId === null,
                'optimize_image' => false,
                'fileable' => $user,
                'metadata' => [
                    'is_renewal' => $isRenewal,
                    'paket' => $targetPaket,
                    'paket_nama' => $infoTarget['nama'] ?? ('Paket ' . ucfirst($targetPaket)),
                    'siklus' => $targetSiklus,
                    'nominal' => $targetNominal,
                    'mulai_berlaku_at' => WitaDateFormatter::dateTime($period['anchor_at']),
                    'estimasi_berakhir_at' => WitaDateFormatter::dateTime($period['end_at']),
                ],
            ]
        );

        $catatan = trim((string) ($request->catatan ?? ''));
        $siklusLabel = $targetSiklus === User::SIKLUS_TAHUNAN ? 'Tahunan' : 'Bulanan';
        $defaultCatatan = $isRenewal
            ? "Pengajuan perpanjangan {$infoTarget['nama']} ({$siklusLabel}, s.d. " . WitaDateFormatter::dateTime($period['end_at']) . '). Menunggu konfirmasi verifikasi admin.'
            : 'Bukti transfer telah diunggah. Menunggu konfirmasi verifikasi admin.';

        $updatePayload = [
            'bukti_pembayaran' => $stored->uuid,
            'catatan_pembayaran' => $catatan !== '' ? $catatan : $defaultCatatan,
            'pengajuan_langganan_at' => now(),
        ];
        if (!$isRenewal) {
            $updatePayload['paket_langganan'] = $targetPaket;
            $updatePayload['siklus_langganan'] = $targetSiklus;
            $updatePayload['nominal_langganan'] = $targetNominal;
        }

        $user->update($updatePayload);
        $user->forceFill(['status_pembayaran' => 'menunggu_pembayaran'])->save();
        $request->session()->forget("renewal_selection_{$user->id}");

        PaketLanggananService::syncChildrenFromParent($user->fresh());

        return back()->with('success', $isRenewal
            ? "Bukti pembayaran perpanjangan {$infoTarget['nama']} berhasil dikirim. Paket aktif Anda tetap berjalan hingga diverifikasi Admin."
            : 'Foto bukti transfer berhasil dikirim dan tercatat di Admin. Akses akan diperbarui setelah diverifikasi.');
    }

    /**
     * Tampilkan preview foto bukti transfer berdasarkan UUID berkas.
     */
    public function streamBukti(Request $request, TenantFileService $fileService, string $uuid): StreamedResponse
    {
        $authUser = $request->user();
        if (!$authUser) {
            abort(403, 'Akses ditolak.');
        }

        $file = TenantFile::where('uuid', $uuid)
            ->where('category', 'bukti_pembayaran_langganan')
            ->firstOrFail();

        $owner = User::where('bukti_pembayaran', $uuid)->first();
        $isOwner = (int) $authUser->id === (int) ($file->uploaded_by ?? 0)
            || ($owner && (int) $authUser->id === (int) $owner->id)
            || $authUser->bukti_pembayaran === $uuid;

        $targetUnitId = $owner?->unit_sppg_id ?? $file->unit_sppg_id;
        $canAdminView = $authUser->isSuperAdmin()
            || ($authUser->isAdministrator() && $targetUnitId !== null && (int) ($authUser->unit_sppg_id ?? 0) === (int) $targetUnitId);

        if (!$isOwner && !$canAdminView) {
            abort(403, 'Anda tidak memiliki izin mengakses bukti transfer ini.');
        }

        return $fileService->streamResponse($file, false);
    }
}
