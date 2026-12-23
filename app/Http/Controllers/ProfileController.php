<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\PaketLanggananService;
use App\Services\PetugasSyncService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    /**
     * Halaman Profil Saya untuk seluruh role (Superadmin, Administrator, Member, Guest).
     */
    public function index(Request $request): Response
    {
        $user = $request->user();
        $unitSppg = $user?->getCachedUnitSppg();

        return Inertia::render('Profile/Index', [
            'user' => $user,
            'unitSppg' => $unitSppg,
            'twoFactorEnabled' => $user->hasTwoFactorEnabled(),
            'subscription' => PaketLanggananService::buildUserSubscriptionSummary($user),
        ]);
    }

    /**
     * Simpan perubahan profil lengkap pengguna.
     * Untuk non-superadmin, otomatis menyinkronkan perubahan ke Daftar Petugas & Dashboard unit.
     */
    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($user->isSuperAdmin()) {
            $oldEmail = strtolower(trim((string) $user->email));
            $requestedEmail = strtolower(trim((string) $request->input('email', $oldEmail)));
            $isEmailChanged = $requestedEmail !== $oldEmail;

            $rules = [
                'nama' => ['required', 'string', 'max:255'],
                'email' => [
                    'required',
                    'string',
                    'email',
                    'max:255',
                    function (string $attribute, mixed $value, \Closure $fail) use ($user): void {
                        $normalized = strtolower(trim((string) $value));
                        if (User::whereRaw('LOWER(email) = ?', [$normalized])->where('id', '!=', $user->id)->exists()) {
                            $fail('Alamat email ini sudah digunakan oleh akun lain.');
                        }
                    },
                ],
            ];
            if ($isEmailChanged) {
                $rules['current_password'] = ['required', 'current_password'];
            }

            $validated = $request->validate($rules, [
                'nama.required' => 'Nama lengkap wajib diisi.',
                'email.required' => 'Alamat email wajib diisi.',
                'email.email' => 'Format alamat email tidak valid.',
                'current_password.required' => 'Masukkan kata sandi saat ini untuk mengonfirmasi perubahan email.',
                'current_password.current_password' => 'Kata sandi saat ini tidak sesuai.',
            ]);

            $newEmail = strtolower(trim((string) $validated['email']));
            $user->forceFill(array_merge(User::superadminClearedAttributes(), [
                'nama' => trim((string) $validated['nama']),
                'email' => $newEmail,
                'email_verified_at' => $user->email_verified_at ?? now(),
            ]))->save();

            if ($isEmailChanged) {
                Log::info('Superadmin memperbarui alamat email akun.', [
                    'user_id' => $user->id,
                    'old_email' => $oldEmail,
                    'new_email' => $newEmail,
                    'ip' => $request->ip(),
                ]);
            }

            \Illuminate\Support\Facades\Cache::forget("unit_sppg_user_{$user->id}");
            \App\Http\Middleware\HandleInertiaRequests::forgetUserJabatanCache((int) $user->id);

            return redirect()->route('profile.index')->with(
                'success',
                $isEmailChanged
                    ? 'Nama dan email Superadmin berhasil diperbarui.'
                    : 'Profil Superadmin berhasil diperbarui.'
            );
        }

        $oldEmail = $user->email;
        $oldNik = $user->nik;

        $validated = self::validateProfilePayload($request, $user);

        unset($validated['email']);
        foreach ($validated as $key => $val) {
            if ($val === '') {
                $validated[$key] = null;
            }
        }

        $user->fill($validated);
        $user->save();

        PetugasSyncService::syncExistingPetugasFromUser($user->fresh(), $oldEmail, $oldNik, $user->id);
        \Illuminate\Support\Facades\Cache::forget("unit_sppg_user_{$user->id}");
        \App\Http\Middleware\HandleInertiaRequests::forgetUserJabatanCache((int) $user->id);

        return redirect()->route('profile.index')->with(
            'success',
            'Profil berhasil diperbarui dan disinkronkan ke Dashboard serta Daftar Petugas.'
        );
    }

    /**
     * Cek ketersediaan NIK secara realtime pada input formulir profil/onboarding.
     * Tidak mengekspos data pribadi pemilik NIK lain dan mengunci ignore_user_id ke akun sendiri kecuali Superadmin.
     */
    public function checkNikAvailability(Request $request): \Illuminate\Http\JsonResponse
    {
        $validated = $request->validate([
            'nik' => ['required', 'digits:16'],
            'ignore_user_id' => ['nullable', 'integer'],
        ], [
            'nik.required' => 'NIK wajib diisi.',
            'nik.digits' => 'NIK harus berjumlah tepat 16 digit angka.',
        ]);

        $authUser = $request->user();
        $ignoreUserId = $authUser->id;
        if ($authUser->isSuperAdmin() && !empty($validated['ignore_user_id'])) {
            $ignoreUserId = (int) $validated['ignore_user_id'];
        }

        $exists = User::where('nik', $validated['nik'])
            ->where('id', '!=', $ignoreUserId)
            ->exists();

        return response()->json([
            'available' => !$exists,
            'message' => $exists
                ? 'NIK ini sudah terdaftar pada akun lain.'
                : 'NIK tersedia dan dapat digunakan.',
        ]);
    }

    /**
     * Aturan validasi biodata pengguna (dipakai bersama oleh ProfileController dan DashboardController).
     * Mengizinkan pembaruan progresif/parsial sambil tetap memvalidasi format setiap kolom yang diisi.
     */
    public static function validateProfilePayload(Request $request, User $user): array
    {
        return $request->validate([
            'nik' => ['nullable', 'digits:16', Rule::unique('users', 'nik')->ignore($user->id)],
            'nip' => ['nullable', 'numeric'],
            'nama' => ['required', 'string', 'max:255'],
            'gelar_depan' => ['nullable', 'string', 'max:50'],
            'gelar_belakang' => ['nullable', 'string', 'max:50'],
            'agama' => ['nullable', 'string', 'max:50'],
            'jenis_kelamin' => ['nullable', 'in:L,P'],
            'tempat_lahir' => ['nullable', 'string', 'max:100'],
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
            'latitude_domisili' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude_domisili' => ['nullable', 'numeric', 'between:-180,180'],
            'telepon' => ['nullable', 'string', 'regex:/^62[0-9]{8,15}$/'],
        ], [
            'nik.digits' => 'NIK harus berjumlah tepat 16 digit angka.',
            'nik.unique' => 'NIK ini sudah terdaftar di sistem.',
            'nip.numeric' => 'NIP hanya boleh berisi angka.',
            'nama.required' => 'Nama lengkap wajib diisi.',
            'jenis_kelamin.in' => 'Pilih jenis kelamin L atau P.',
            'tanggal_lahir.date' => 'Format tanggal lahir tidak valid.',
            'status_kawin.in' => 'Pilihan status perkawinan tidak valid.',
            'telepon.regex' => 'Format nomor telepon tidak valid. Pastikan diawali format Indonesia (62...) dengan 8-15 digit setelah +62.',
            'kode_pos_ktp.digits' => 'Kode pos KTP harus berupa 5 digit angka.',
            'kode_pos_domisili.digits' => 'Kode pos Domisili harus berupa 5 digit angka.',
            'latitude_domisili.between' => 'Koordinat latitude tidak valid.',
            'longitude_domisili.between' => 'Koordinat longitude tidak valid.',
        ]);
    }
}
