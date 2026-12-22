<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\TenantFile;
use App\Models\User;
use App\Services\PaketLanggananService;
use App\Services\TenantFileService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PaketLanggananController extends Controller
{
    /**
     * Tampilkan halaman pilihan paket langganan aplikasi.
     * Jika paket langganan sudah aktif / terverifikasi valid, pengguna diarahkan ke onboarding.
     */
    public function index(Request $request): Response|RedirectResponse
    {
        $user = $request->user();

        // Jika status langganan masih aktif, bukan guest, dan pembayaran sudah valid, arahkan ke onboarding / dashboard
        if (!$user->isGuest() && $user->isPaymentVerified() && $user->isSubscriptionActive()) {
            if ($user->isProfileCompleted()) {
                return redirect()->route('dashboard');
            }
            return redirect()->route('onboarding.index');
        }

        $hasUsedTrial = $user->hasUsedTrial();
        $daftarPaket = PaketLanggananService::getDaftarPaket();
        $trialDays = PaketLanggananService::getTrialDays();
        $paketAktif = $user->paket_langganan ?? User::PAKET_BASIC;
        if (($hasUsedTrial || empty($daftarPaket[User::PAKET_FREE]['is_active'])) && $paketAktif === User::PAKET_FREE && $user->status_pembayaran !== 'menunggu_pembayaran') {
            $paketAktif = User::PAKET_BASIC;
        }
        $siklusAktif = $user->siklus_langganan ?? User::SIKLUS_BULANAN;
        $infoPaket = $daftarPaket[$paketAktif] ?? $daftarPaket[User::PAKET_BASIC];

        // Hitung nominal dan periode berdasarkan paket dan siklus
        if ($paketAktif === User::PAKET_FREE) {
            $siklusAktif = User::SIKLUS_TRIAL_3_HARI;
            $nominal = 0;
            $durasiText = "{$trialDays} Hari Operasional (Uji Coba Trial)";
        } elseif ($siklusAktif === User::SIKLUS_TAHUNAN) {
            $nominal = (float) $infoPaket['harga_tahunan'];
            $durasiText = '1 Tahun (12 Bulan Operasional)';
        } else {
            $siklusAktif = User::SIKLUS_BULANAN;
            $nominal = (float) $infoPaket['harga_bulanan'];
            $durasiText = '1 Bulan (30 Hari Operasional)';
        }

        $nomorInvoice = 'INV-SUB-' . date('Ym') . '-' . str_pad($user->id, 4, '0', STR_PAD_LEFT);

        $isExpired = !$user->isGuest() && $user->isPaymentVerified() && !$user->isSubscriptionActive();
        $hasSubmittedBukti = !empty($user->bukti_pembayaran)
            && ($user->status_pembayaran === 'menunggu_pembayaran' || !$isExpired);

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
                'catatan_pembayaran' => $user->catatan_pembayaran,
                'pengajuan_langganan_at' => $user->pengajuan_langganan_at ? $user->pengajuan_langganan_at->format('d M Y, H:i') : null,
                'has_used_trial' => $hasUsedTrial,
                'has_submitted_bukti' => $hasSubmittedBukti,
                'bukti_pembayaran' => $user->bukti_pembayaran,
                'bukti_pembayaran_url' => $user->bukti_pembayaran
                    ? route('paket-langganan.bukti-transfer', ['uuid' => $user->bukti_pembayaran])
                    : null,
                'tgl_pembayaran' => $user->tgl_pembayaran ? $user->tgl_pembayaran->format('Y-m-d H:i:s') : null,
                'tgl_berakhir_langganan' => $user->tgl_berakhir_langganan ? $user->tgl_berakhir_langganan->format('d M Y, H:i') : null,
                'is_expired' => $isExpired,
                'created_at' => $user->created_at ? $user->created_at->format('d M Y, H:i') : null,
            ],
            'daftar_paket' => $daftarPaket,
            'invoice' => [
                'nomor' => $nomorInvoice,
                'tanggal' => date('d F Y'),
                'jatuh_tempo' => date('d F Y', strtotime('+3 days')),
                'item' => $paketAktif === User::PAKET_FREE
                    ? "Paket Free Trial {$trialDays} Hari (Bila Disetujui) - Sistem Pengelolaan SPPG (SIPEGE)"
                    : 'Paket Langganan ' . $infoPaket['nama'] . ' (' . ucfirst($siklusAktif) . ') - SIPEGE',
                'periode' => $durasiText,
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
        $isExpired = !$user->isGuest() && $user->isPaymentVerified() && !$user->isSubscriptionActive();
        $alreadySubmitted = $user->status_pembayaran === 'menunggu_pembayaran'
            || (!empty($user->bukti_pembayaran) && !$isExpired);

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

        if ($paket === User::PAKET_FREE) {
            $siklus = User::SIKLUS_TRIAL_3_HARI;
            $nominal = 0;
        } else {
            $siklus = $request->siklus_langganan === User::SIKLUS_TAHUNAN ? User::SIKLUS_TAHUNAN : User::SIKLUS_BULANAN;
            $nominal = $siklus === User::SIKLUS_TAHUNAN ? $infoPaket['harga_tahunan'] : $infoPaket['harga_bulanan'];
        }

        $user->update([
            'paket_langganan' => $paket,
            'siklus_langganan' => $siklus,
            'nominal_langganan' => $nominal,
        ]);

        $siklusLabel = match ($siklus) {
            User::SIKLUS_TRIAL_3_HARI => "{$trialDays} Hari",
            User::SIKLUS_TAHUNAN => 'Tahunan',
            default => 'Bulanan',
        };

        return back()->with('success', 'Paket langganan diperbarui ke ' . $infoPaket['nama'] . ' (' . $siklusLabel . ').');
    }

    /**
     * Ajukan persetujuan paket Free Trial ke Administrator.
     */
    public function ajukanFree(Request $request): RedirectResponse
    {
        $user = $request->user();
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

        return back()->with('success', "Pengajuan Paket Free {$trialDays} Hari berhasil dikirim dan tercatat di Admin. Akses akan dibuka setelah disetujui.");
    }

    /**
     * Konfirmasi pengiriman 1 foto bukti pembayaran transfer oleh pengguna (wajib <= 100 KB).
     */
    public function konfirmasi(Request $request, TenantFileService $fileService): RedirectResponse
    {
        $user = $request->user();
        $isExpired = !$user->isGuest() && $user->isPaymentVerified() && !$user->isSubscriptionActive();
        $alreadySubmitted = !empty($user->bukti_pembayaran)
            && ($user->status_pembayaran === 'menunggu_pembayaran' || !$isExpired);

        if ($alreadySubmitted) {
            return back()->with('error', 'Bukti transfer Anda sudah pernah diunggah dan sedang menunggu verifikasi Administrator.');
        }

        $request->validate([
            'bukti_transfer' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:105'],
            'catatan' => ['nullable', 'string', 'max:500'],
        ], [
            'bukti_transfer.required' => 'Foto bukti transfer wajib diunggah (1 foto).',
            'bukti_transfer.image' => 'Bukti transfer harus berupa berkas gambar (JPG, PNG, atau WEBP).',
            'bukti_transfer.mimes' => 'Format foto bukti transfer harus JPG, PNG, atau WEBP.',
            'bukti_transfer.max' => 'Ukuran foto bukti transfer setelah kompresi maksimal 100 KB.',
            'catatan.max' => 'Catatan transfer maksimal 500 karakter.',
        ]);

        $unitId = $user->unit_sppg_id ?? $user->getCachedUnitSppg()?->id;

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
                'metadata' => ['paket' => $user->paket_langganan, 'siklus' => $user->siklus_langganan],
            ]
        );

        $catatan = trim((string) ($request->catatan ?? ''));
        $user->update([
            'bukti_pembayaran' => $stored->uuid,
            'catatan_pembayaran' => $catatan !== '' ? $catatan : 'Bukti transfer telah diunggah. Menunggu konfirmasi verifikasi admin.',
            'pengajuan_langganan_at' => now(),
        ]);

        $user->forceFill(['status_pembayaran' => 'menunggu_pembayaran'])->save();

        return back()->with('success', 'Foto bukti transfer berhasil dikirim dan tercatat di Admin. Akses akan diperbarui setelah diverifikasi.');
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
