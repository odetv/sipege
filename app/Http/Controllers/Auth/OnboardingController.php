<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsureModuleAccess;
use App\Models\User;
use App\Models\UnitSppg;
use App\Support\WitaDateFormatter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class OnboardingController extends Controller
{
    /**
     * Tampilkan halaman onboarding kelengkapan data profil Kepala SPPG & Unit SPPG.
     * Hanya dapat diakses jika pembayaran sewa aplikasi sudah terverifikasi valid.
     */
    public function index(Request $request): Response|RedirectResponse
    {
        $user = $request->user();

        // Superadmin platform tidak pernah memiliki/mengelola Unit SPPG pribadi
        if ($user->isSuperAdmin()) {
            return EnsureModuleAccess::rejectSuperadminOperationalAccess($request, 'onboarding', 'view');
        }

        if ($user->isGuest()) {
            return redirect()->route('paket-langganan.index')->with('warning', 'Akun Guest tidak memiliki akses ke tahap onboarding. Silakan aktifkan paket langganan terlebih dahulu.');
        }

        // 1. Cek apakah status pembayaran paket langganan sudah valid (Role Member)
        if (!$user->isPaymentVerified()) {
            return redirect()->route('paket-langganan.index')->with('warning', 'Silakan selesaikan pemilihan paket langganan terlebih dahulu.');
        }

        // 2. Jika profil sudah lengkap, arahkan langsung ke dashboard
        if ($user->isProfileCompleted()) {
            return redirect()->route('dashboard');
        }

        return Inertia::render('Auth/Onboarding', [
            'user' => [
                'id' => $user->id,
                'nama' => $user->nama,
                'email' => $user->email,
                'role' => $user->role,
                'status_pembayaran' => $user->status_pembayaran,
                'status_onboarding' => $user->status_onboarding,
                'onboarding_draft' => $user->onboarding_draft,
                'onboarding_step' => $user->onboarding_step,
                'onboarding_progress' => (int) ($user->onboarding_progress ?? 0),
                'onboarding_draft_saved_at' => $user->onboarding_draft_saved_at
                    ? WitaDateFormatter::dateTime($user->onboarding_draft_saved_at)
                    : null,
            ],
        ]);
    }

    /**
     * Simpan sementara (draft) isian onboarding pengguna sebelum dikirim permanen.
     */
    public function saveDraft(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($user->isSuperAdmin()) {
            return redirect()->route('dashboard')
                ->with('error', 'Akun Superadmin Platform tidak dapat memiliki Unit SPPG.');
        }

        if (!$user->hasVerifiedEmail()) {
            return redirect()->route('verification.notice')
                ->with('warning', 'Silakan verifikasi alamat email Anda terlebih dahulu.');
        }

        if ($user->isGuest() || !$user->isPaymentVerified()) {
            return redirect()->route('paket-langganan.index')
                ->with('warning', 'Silakan selesaikan pemilihan paket langganan terlebih dahulu.');
        }

        if (!$user->isSubscriptionActive()) {
            return redirect()->route('subscription.expired')
                ->with('warning', 'Masa aktif langganan Anda telah berakhir.');
        }

        if ($user->isProfileCompleted() || !empty($user->unit_sppg_id) || $user->ownedUnitSppg()->exists()) {
            return redirect()->route('dashboard')
                ->with('info', 'Onboarding unit SPPG sudah diselesaikan sebelumnya.');
        }

        if ($request->filled('id_sppg')) {
            $request->merge([
                'id_sppg' => strtoupper(trim((string) $request->input('id_sppg'))),
            ]);
        }

        $validated = $request->validate([
            'current_step' => ['nullable', 'integer', 'min:1', 'max:3'],
            'nik' => ['nullable', 'numeric', 'digits:16', 'unique:users,nik,' . $user->id],
            'nip' => ['nullable', 'regex:/^[0-9]+$/', 'max:30'],
            'nama' => ['nullable', 'string', 'max:255'],
            'gelar_depan' => ['nullable', 'string', 'max:50'],
            'gelar_belakang' => ['nullable', 'string', 'max:50'],
            'agama' => ['nullable', 'string', 'max:50'],
            'jenis_kelamin' => ['nullable', 'in:L,P'],
            'tempat_lahir' => ['nullable', 'regex:/^[a-zA-Z\s\.\,\-]+$/u', 'max:100'],
            'tanggal_lahir' => ['nullable', 'date'],
            'jenjang_pendidikan' => ['nullable', 'string', 'max:50'],
            'bidang_pendidikan' => ['nullable', 'string', 'max:100'],
            'status_kawin' => ['nullable', 'in:Belum Menikah,Menikah,Janda,Duda'],
            'provinsi_ktp' => ['nullable', 'string', 'max:100'],
            'kabupaten_ktp' => ['nullable', 'string', 'max:100'],
            'kecamatan_ktp' => ['nullable', 'string', 'max:100'],
            'desa_kelurahan_ktp' => ['nullable', 'string', 'max:100'],
            'kode_pos_ktp' => ['nullable', 'numeric', 'digits:5'],
            'alamat_lengkap_ktp' => ['nullable', 'string'],
            'provinsi_domisili' => ['nullable', 'string', 'max:100'],
            'kabupaten_domisili' => ['nullable', 'string', 'max:100'],
            'kecamatan_domisili' => ['nullable', 'string', 'max:100'],
            'desa_kelurahan_domisili' => ['nullable', 'string', 'max:100'],
            'kode_pos_domisili' => ['nullable', 'numeric', 'digits:5'],
            'alamat_lengkap_domisili' => ['nullable', 'string'],
            'latitude_domisili' => ['nullable', 'numeric'],
            'longitude_domisili' => ['nullable', 'numeric'],
            'telepon' => ['nullable', 'string', 'regex:/^62[0-9]{8,15}$/'],
            'id_sppg' => ['nullable', 'string', 'size:8', 'alpha_num', 'unique:unit_sppg,id_sppg'],
            'kode_sppg' => ['nullable', 'string', 'max:100'],
            'unit_nama' => ['nullable', 'string', 'max:255'],
            'unit_email' => ['nullable', 'email', 'max:255'],
            'jenis_legalitas' => ['nullable', 'in:Yayasan,Perseorangan'],
            'status' => ['nullable', 'in:Belum Operasional,Operasional,Suspend Ringan,Suspend Sedang,Suspend Berat,Suspend Permanen'],
            'tanggal_operasional' => ['nullable', 'date'],
            'unit_provinsi' => ['nullable', 'string', 'max:100'],
            'unit_kabupaten' => ['nullable', 'string', 'max:100'],
            'unit_kecamatan' => ['nullable', 'string', 'max:100'],
            'unit_desa_kelurahan' => ['nullable', 'string', 'max:100'],
            'unit_latitude' => ['nullable', 'numeric'],
            'unit_longitude' => ['nullable', 'numeric'],
            'kode_pos' => ['nullable', 'numeric'],
            'alamat_lengkap' => ['nullable', 'string'],
        ], [
            'nik.digits' => 'NIK harus berjumlah tepat 16 digit angka.',
            'nik.unique' => 'NIK ini sudah terdaftar di sistem.',
            'telepon.regex' => 'Format nomor telepon tidak valid. Pastikan diawali dengan format Indonesia (62...).',
            'id_sppg.size' => 'ID SPPG harus tepat 8 digit karakter alfanumerik.',
            'id_sppg.unique' => 'ID SPPG ini sudah digunakan.',
            'unit_email.email' => 'Format email resmi unit SPPG tidak valid.',
            'tempat_lahir.regex' => 'Tempat lahir hanya boleh berupa huruf.',
        ]);

        $step = (int) ($validated['current_step'] ?? 1);
        unset($validated['current_step']);

        $requiredKeys = [
            'nik', 'nama', 'agama', 'jenis_kelamin', 'tempat_lahir', 'tanggal_lahir',
            'jenjang_pendidikan', 'bidang_pendidikan', 'status_kawin',
            'provinsi_ktp', 'kabupaten_ktp', 'kecamatan_ktp', 'desa_kelurahan_ktp', 'kode_pos_ktp', 'alamat_lengkap_ktp',
            'provinsi_domisili', 'kabupaten_domisili', 'kecamatan_domisili', 'desa_kelurahan_domisili', 'kode_pos_domisili', 'alamat_lengkap_domisili',
            'latitude_domisili', 'longitude_domisili', 'telepon',
            'id_sppg', 'kode_sppg', 'unit_nama', 'unit_email', 'jenis_legalitas', 'status',
            'unit_provinsi', 'unit_kabupaten', 'unit_kecamatan', 'unit_desa_kelurahan',
            'unit_latitude', 'unit_longitude', 'kode_pos', 'alamat_lengkap',
        ];

        $filledCount = 0;
        foreach ($requiredKeys as $key) {
            $val = $validated[$key] ?? null;
            if ($val !== null && trim((string) $val) !== '') {
                $filledCount++;
            }
        }
        $progress = (int) min(99, max(0, round(($filledCount / count($requiredKeys)) * 100)));

        $user->forceFill([
            'onboarding_draft' => $validated,
            'onboarding_step' => $step,
            'onboarding_progress' => $progress,
            'onboarding_draft_saved_at' => now(),
            'status_onboarding' => 'sedang_mengisi',
        ])->save();

        return back()->with('success', 'Draft data onboarding berhasil disimpan sementara.');
    }

    /**
     * Periksa ketersediaan ID SPPG (8 karakter alfanumerik) secara realtime.
     */
    public function checkIdSppgAvailability(Request $request): JsonResponse
    {
        $user = $request->user();
        $idSppg = strtoupper(trim((string) $request->input('id_sppg', '')));

        if (!preg_match('/^[A-Z0-9]{8}$/', $idSppg)) {
            return response()->json([
                'available' => false,
                'message' => 'ID SPPG harus tepat 8 karakter huruf dan angka.',
            ], 422);
        }

        $exists = UnitSppg::query()
            ->whereRaw('UPPER(id_sppg) = ?', [$idSppg])
            ->when($user?->unit_sppg_id, fn ($q) => $q->where('id', '!=', $user->unit_sppg_id))
            ->exists();

        if ($exists) {
            return response()->json([
                'available' => false,
                'message' => 'ID SPPG ini sudah terdaftar pada unit lain. Gunakan ID SPPG yang berbeda.',
            ]);
        }

        return response()->json([
            'available' => true,
            'message' => 'ID SPPG tersedia dan dapat digunakan.',
        ]);
    }

    /**
     * Simpan kelengkapan data profil Kepala SPPG dan Data Unit Operasional SPPG.
     */
    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();

        // Superadmin platform tidak diperbolehkan membuat/memiliki Unit SPPG
        if ($user->isSuperAdmin()) {
            return redirect()->route('dashboard')
                ->with('error', 'Akun Superadmin Platform tidak dapat memiliki Unit SPPG.');
        }

        if (!$user->hasVerifiedEmail()) {
            return redirect()->route('verification.notice')
                ->with('warning', 'Silakan verifikasi alamat email Anda terlebih dahulu.');
        }

        if ($user->isGuest()) {
            return redirect()->route('paket-langganan.index')->with('warning', 'Akun Guest tidak memiliki akses untuk menyimpan data onboarding.');
        }

        if (!$user->isPaymentVerified()) {
            return redirect()->route('paket-langganan.index')->with('warning', 'Status pembayaran paket langganan belum terverifikasi.');
        }

        if (!$user->isSubscriptionActive()) {
            return redirect()->route('subscription.expired')
                ->with('warning', 'Masa aktif langganan Anda telah berakhir.');
        }

        if ($user->isProfileCompleted() || !empty($user->unit_sppg_id) || $user->ownedUnitSppg()->exists()) {
            return redirect()->route('dashboard')
                ->with('info', 'Onboarding unit SPPG sudah diselesaikan sebelumnya.');
        }

        if ($request->filled('id_sppg')) {
            $request->merge([
                'id_sppg' => strtoupper(trim((string) $request->input('id_sppg'))),
            ]);
        }

        $request->validate([
            // Data Profil Pengguna (Kepala SPPG)
            'nik' => ['required', 'numeric', 'digits:16', 'unique:users,nik,' . $user->id],
            'nip' => ['nullable', 'regex:/^[0-9]+$/', 'max:30'],
            'nama' => ['required', 'string', 'max:255'],
            'gelar_depan' => ['nullable', 'string', 'max:50'],
            'gelar_belakang' => ['nullable', 'string', 'max:50'],
            'agama' => ['required', 'string', 'max:50'],
            'jenis_kelamin' => ['required', 'in:L,P'],
            'tempat_lahir' => ['required', 'regex:/^[a-zA-Z\s\.\,\-]+$/u', 'max:100'],
            'tanggal_lahir' => ['required', 'date'],
            'jenjang_pendidikan' => ['required', 'string', 'max:50'],
            'bidang_pendidikan' => ['required', 'string', 'max:100'],
            'status_kawin' => ['required', 'in:Belum Menikah,Menikah,Janda,Duda'],
            'provinsi_ktp' => ['required', 'string', 'max:100'],
            'kabupaten_ktp' => ['required', 'string', 'max:100'],
            'kecamatan_ktp' => ['required', 'string', 'max:100'],
            'desa_kelurahan_ktp' => ['required', 'string', 'max:100'],
            'kode_pos_ktp' => ['required', 'numeric', 'digits:5'],
            'alamat_lengkap_ktp' => ['required', 'string'],
            'provinsi_domisili' => ['required', 'string', 'max:100'],
            'kabupaten_domisili' => ['required', 'string', 'max:100'],
            'kecamatan_domisili' => ['required', 'string', 'max:100'],
            'desa_kelurahan_domisili' => ['required', 'string', 'max:100'],
            'kode_pos_domisili' => ['required', 'numeric', 'digits:5'],
            'alamat_lengkap_domisili' => ['required', 'string'],
            'latitude_domisili' => ['required', 'numeric'],
            'longitude_domisili' => ['required', 'numeric'],
            'telepon' => ['required', 'string', 'regex:/^62[0-9]{8,15}$/'],

            // Data Unit SPPG
            'id_sppg' => ['required', 'string', 'size:8', 'alpha_num', 'unique:unit_sppg,id_sppg'],
            'kode_sppg' => ['required', 'string', 'max:100'],
            'unit_nama' => ['required', 'string', 'max:255'],
            'unit_email' => ['required', 'email', 'max:255'],
            'jenis_legalitas' => ['required', 'in:Yayasan,Perseorangan'],
            'status' => ['required', 'in:Belum Operasional,Operasional,Suspend Ringan,Suspend Sedang,Suspend Berat,Suspend Permanen'],
            'tanggal_operasional' => ['nullable', 'date'],
            'unit_provinsi' => ['required', 'string', 'max:100'],
            'unit_kabupaten' => ['required', 'string', 'max:100'],
            'unit_kecamatan' => ['required', 'string', 'max:100'],
            'unit_desa_kelurahan' => ['required', 'string', 'max:100'],
            'unit_latitude' => ['required', 'numeric'],
            'unit_longitude' => ['required', 'numeric'],
            'kode_pos' => ['required', 'numeric'],
            'alamat_lengkap' => ['required', 'string'],
        ], [
            'nik.digits' => 'NIK harus berjumlah tepat 16 digit angka.',
            'nik.unique' => 'NIK ini sudah terdaftar di sistem.',
            'telepon.regex' => 'Format nomor telepon tidak valid. Pastikan diawali dengan format Indonesia (62...).',
            'id_sppg.size' => 'ID SPPG harus tepat 8 digit karakter alfanumerik.',
            'id_sppg.unique' => 'ID SPPG ini sudah digunakan.',
            'unit_email.required' => 'Email resmi unit SPPG wajib diisi.',
            'unit_email.email' => 'Format email resmi unit SPPG tidak valid.',
            'jenis_legalitas.required' => 'Kerjasama legalitas wajib dipilih.',
            'jenis_legalitas.in' => 'Kerjasama legalitas harus Yayasan atau Perseorangan.',
            'tempat_lahir.regex' => 'Tempat lahir hanya boleh berupa huruf.',
        ]);

        DB::transaction(function () use ($request, $user) {
            $user->update([
                'nik' => $request->nik,
                'nip' => $request->nip,
                'nama' => $request->nama,
                'gelar_depan' => $request->gelar_depan,
                'gelar_belakang' => $request->gelar_belakang,
                'agama' => $request->agama,
                'jenis_kelamin' => $request->jenis_kelamin,
                'tempat_lahir' => $request->tempat_lahir,
                'tanggal_lahir' => $request->tanggal_lahir,
                'jenjang_pendidikan' => $request->jenjang_pendidikan,
                'bidang_pendidikan' => $request->bidang_pendidikan,
                'status_kawin' => $request->status_kawin,
                'provinsi_ktp' => $request->provinsi_ktp,
                'kabupaten_ktp' => $request->kabupaten_ktp,
                'kecamatan_ktp' => $request->kecamatan_ktp,
                'desa_kelurahan_ktp' => $request->desa_kelurahan_ktp,
                'kode_pos_ktp' => $request->kode_pos_ktp ?? $request->kode_pos,
                'alamat_lengkap_ktp' => $request->alamat_lengkap_ktp,
                'provinsi_domisili' => $request->provinsi_domisili,
                'kabupaten_domisili' => $request->kabupaten_domisili,
                'kecamatan_domisili' => $request->kecamatan_domisili,
                'desa_kelurahan_domisili' => $request->desa_kelurahan_domisili,
                'kode_pos_domisili' => $request->kode_pos_domisili ?? $request->kode_pos,
                'alamat_lengkap_domisili' => $request->alamat_lengkap_domisili,
                'latitude_domisili' => $request->latitude_domisili,
                'longitude_domisili' => $request->longitude_domisili,
                'telepon' => $request->telepon,
                'status_onboarding' => 'selesai',
                'onboarding_draft' => null,
                'onboarding_step' => 3,
                'onboarding_progress' => 100,
                'onboarding_draft_saved_at' => null,
            ]);

            $unit = UnitSppg::updateOrCreate(
                ['user_id' => $user->id],
                [
                    'id_sppg' => strtoupper($request->id_sppg),
                    'kode_sppg' => $request->kode_sppg,
                    'nama' => $request->unit_nama,
                    'email' => trim((string) $request->unit_email),
                    'jenis_legalitas' => $request->jenis_legalitas,
                    'mitra_jenis_instansi' => $request->jenis_legalitas,
                    'status' => $request->status,
                    'tanggal_operasional' => $request->tanggal_operasional,
                    'provinsi' => $request->unit_provinsi,
                    'kabupaten' => $request->unit_kabupaten,
                    'kecamatan' => $request->unit_kecamatan,
                    'desa_kelurahan' => $request->unit_desa_kelurahan,
                    'latitude' => $request->unit_latitude,
                    'longitude' => $request->unit_longitude,
                    'kode_pos' => $request->kode_pos,
                    'alamat_lengkap' => $request->alamat_lengkap,
                    'photo' => null,
                ]
            );

            // Tautkan unit_sppg_id ke user pemilik dan upgrade role menjadi administrator (Tenant Admin)
            $user->forceFill([
                'unit_sppg_id' => $unit->id,
                'role' => $user->isSuperAdmin() ? User::ROLE_SUPERADMIN : User::ROLE_ADMINISTRATOR,
                'jabatan' => $user->isSuperAdmin() ? null : \App\Models\Petugas::JABATAN_KEPALA_SPPG,
            ])->save();

            // Pastikan data Petugas Kepala SPPG otomatis terbuat agar langsung terlihat di Daftar Petugas
            if (!$user->isSuperAdmin()) {
                \App\Services\PetugasSyncService::syncKepalaSppgFromOwner($unit, $user, $user->id);
            }

            // Seed Kategori KPM standar BGN untuk unit SPPG baru jika belum ada
            if (\App\Models\KategoriKpm::where('unit_sppg_id', $unit->id)->count() === 0) {
                \App\Models\KategoriKpm::seedDefaults($unit->id);
            }

            // Inisialisasi Setting Kop Dokumen default untuk unit SPPG baru
            \App\Models\SettingKopDokumen::getActiveConfig($unit->id);
        });

        return back()
            ->with('success', 'Selamat! Data telah berhasil di inisialisasi dan siap untuk digunakan.')
            ->with('initialization_success', true);
    }
}

