<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\PaketLanggananService;
use App\Services\PetugasSyncService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
        $oldEmail = $user->email;
        $oldNik = $user->nik;

        $validated = self::validateProfilePayload($request, $user);

        unset($validated['email']);

        $user->fill($validated);
        $user->save();

        PetugasSyncService::syncExistingPetugasFromUser($user->fresh(), $oldEmail, $oldNik, $user->id);

        return redirect()->route('profile.index')->with(
            'success',
            $user->isSuperAdmin()
                ? 'Profil Superadmin berhasil diperbarui.'
                : 'Profil berhasil diperbarui dan disinkronkan ke Dashboard serta Daftar Petugas.'
        );
    }

    /**
     * Aturan validasi biodata lengkap pengguna (dipakai bersama oleh ProfileController dan DashboardController).
     */
    public static function validateProfilePayload(Request $request, User $user): array
    {
        return $request->validate([
            'nik' => ['required', 'digits:16', Rule::unique('users', 'nik')->ignore($user->id)],
            'nip' => ['nullable', 'numeric'],
            'nama' => ['required', 'string', 'max:255'],
            'gelar_depan' => ['nullable', 'string', 'max:50'],
            'gelar_belakang' => ['nullable', 'string', 'max:50'],
            'agama' => ['required', 'string', 'max:50'],
            'jenis_kelamin' => ['required', 'in:L,P'],
            'tempat_lahir' => ['required', 'string', 'max:100'],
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
        ], [
            'nik.required' => 'NIK wajib diisi.',
            'nik.digits' => 'NIK harus berjumlah tepat 16 digit angka.',
            'nik.unique' => 'NIK ini sudah terdaftar di sistem.',
            'nama.required' => 'Nama lengkap wajib diisi.',
            'agama.required' => 'Pilih salah satu agama.',
            'jenis_kelamin.required' => 'Pilih jenis kelamin.',
            'tempat_lahir.required' => 'Tempat lahir wajib diisi.',
            'tanggal_lahir.required' => 'Tanggal lahir wajib diisi.',
            'jenjang_pendidikan.required' => 'Pilih jenjang pendidikan.',
            'bidang_pendidikan.required' => 'Bidang pendidikan / jurusan wajib diisi.',
            'status_kawin.required' => 'Pilih status perkawinan.',
            'telepon.required' => 'Nomor telepon wajib diisi.',
            'telepon.regex' => 'Format nomor telepon tidak valid. Pastikan diawali format Indonesia (62...).',
            'kode_pos_ktp.digits' => 'Kode pos KTP harus berupa 5 digit angka.',
            'kode_pos_domisili.digits' => 'Kode pos Domisili harus berupa 5 digit angka.',
            'latitude_domisili.required' => 'Titik koordinat domisili wajib ditentukan.',
            'longitude_domisili.required' => 'Titik koordinat domisili wajib ditentukan.',
        ]);
    }
}
