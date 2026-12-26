<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\KelompokPenerimaManfaat;
use App\Models\Periode;
use App\Models\Petugas;
use App\Models\SettingKopDokumen;
use App\Models\Supplier;
use App\Models\TenantFile;
use App\Models\UnitSppg;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\PaketLanggananService;
use App\Services\PetugasSyncService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class SppgController extends Controller
{
    public const STATUS_OPTIONS = [
        'Operasional',
        'Belum Operasional',
        'Suspend Ringan',
        'Suspend Sedang',
        'Suspend Berat',
        'Suspend Permanen',
        'Nonaktif',
    ];

    public function index(Request $request): Response
    {
        abort_unless($request->user()?->isSuperAdmin(), 403, 'Hanya Superadmin yang dapat mengelola seluruh Unit SPPG.');

        $search = trim((string) $request->query('search', ''));
        $statusFilter = trim((string) $request->query('status', ''));
        $likeOp = DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';

        $query = UnitSppg::query()
            ->with([
                'user:id,nama,email,role,paket_langganan,status_pembayaran,tgl_berakhir_langganan,is_active',
                'settingKopDokumen:id,unit_sppg_id,email,nama_instansi_2',
            ])
            ->withCount(['users', 'petugas', 'kelompokPenerimaManfaat as kpm_count', 'periodes']);

        if ($search !== '') {
            $like = '%' . \App\Support\SqlHelper::escapeLike($search) . '%';
            $query->where(function ($q) use ($like, $likeOp) {
                $q->where('nama', $likeOp, $like)
                    ->orWhere('id_sppg', $likeOp, $like)
                    ->orWhere('kode_sppg', $likeOp, $like)
                    ->orWhere('email', $likeOp, $like)
                    ->orWhere('nama_yayasan', $likeOp, $like)
                    ->orWhere('kabupaten', $likeOp, $like)
                    ->orWhere('provinsi', $likeOp, $like)
                    ->orWhere('kecamatan', $likeOp, $like)
                    ->orWhere('desa_kelurahan', $likeOp, $like)
                    ->orWhereHas('user', function ($uq) use ($like, $likeOp) {
                        $uq->where('nama', $likeOp, $like)->orWhere('email', $likeOp, $like);
                    });
            });
        }

        if ($statusFilter !== '' && $statusFilter !== 'all') {
            if ($statusFilter === 'Suspend') {
                $query->where('status', $likeOp, 'Suspend%');
            } else {
                $query->where('status', $statusFilter);
            }
        }

        $units = $query->orderByDesc('created_at')->paginate(15)->withQueryString();

        $unitIds = $units->getCollection()->pluck('id')->all();

        $supplierCounts = Supplier::whereIn('unit_sppg_id', $unitIds)
            ->selectRaw('unit_sppg_id, COUNT(*) as total')
            ->groupBy('unit_sppg_id')
            ->pluck('total', 'unit_sppg_id');

        $woCounts = WorkOrder::whereIn('unit_sppg_id', $unitIds)
            ->selectRaw('unit_sppg_id, COUNT(*) as total')
            ->groupBy('unit_sppg_id')
            ->pluck('total', 'unit_sppg_id');

        $storageSums = TenantFile::whereIn('unit_sppg_id', $unitIds)
            ->selectRaw('unit_sppg_id, COALESCE(SUM(size_bytes), 0) as total_bytes')
            ->groupBy('unit_sppg_id')
            ->pluck('total_bytes', 'unit_sppg_id');

        $units->getCollection()->transform(function (UnitSppg $u) use ($supplierCounts, $woCounts, $storageSums) {
            $bytes = (int) ($storageSums[$u->id] ?? 0);
            $u->setAttribute('suppliers_count', (int) ($supplierCounts[$u->id] ?? 0));
            $u->setAttribute('work_orders_count', (int) ($woCounts[$u->id] ?? 0));
            $u->setAttribute('storage_bytes', $bytes);
            $u->setAttribute('storage_human', TenantFile::formatBytes($bytes));

            return $u;
        });

        $totalStorageBytes = (int) TenantFile::sum('size_bytes');

        $stats = [
            'total_units' => UnitSppg::count(),
            'operasional' => UnitSppg::where('status', 'Operasional')->count(),
            'belum_operasional' => UnitSppg::where('status', 'Belum Operasional')->count(),
            'suspend' => UnitSppg::where('status', 'like', 'Suspend%')->orWhere('status', 'Nonaktif')->count(),
            'total_users' => User::where('role', '!=', User::ROLE_SUPERADMIN)->count(),
            'total_petugas' => Petugas::count(),
            'total_kpm' => KelompokPenerimaManfaat::count(),
            'total_work_orders' => WorkOrder::count(),
            'total_storage_human' => TenantFile::formatBytes($totalStorageBytes),
        ];

        return Inertia::render('Admin/Sppg/Index', [
            'units' => $units,
            'stats' => $stats,
            'statusOptions' => self::STATUS_OPTIONS,
            'filters' => [
                'search' => $search,
                'status' => $statusFilter ?: 'all',
            ],
        ]);
    }

    public function show(Request $request, UnitSppg $unitSppg): Response
    {
        abort_unless($request->user()?->isSuperAdmin(), 403, 'Hanya Superadmin yang dapat mengelola Unit SPPG.');

        $unitSppg->load([
            'user',
            'settingKopDokumen',
        ]);

        $kepalaUser = $unitSppg->user;
        if (!$kepalaUser) {
            $kepalaUser = User::where('unit_sppg_id', $unitSppg->id)
                ->where('role', User::ROLE_ADMINISTRATOR)
                ->orderBy('id')
                ->first();
        }

        $pengawasRows = Petugas::where('unit_sppg_id', $unitSppg->id)
            ->orderByRaw("CASE WHEN status = 'Aktif' THEN 0 ELSE 1 END")
            ->orderBy('id')
            ->get();

        $pengawasGizi = $pengawasRows->first(
            fn (Petugas $p) => Petugas::normalizeJabatan($p->jabatan) === Petugas::JABATAN_PENGAWAS_GIZI
        );
        $pengawasKeuangan = $pengawasRows->first(
            fn (Petugas $p) => Petugas::normalizeJabatan($p->jabatan) === Petugas::JABATAN_PENGAWAS_KEUANGAN
        );

        $kelompokList = KelompokPenerimaManfaat::getCachedListForUnit($unitSppg->id);
        $eligibleUsers = $this->getEligibleUsersForUnit($unitSppg);

        return Inertia::render('Admin/Sppg/Show', [
            'unitSppg' => $unitSppg,
            'kepalaUser' => $kepalaUser,
            'pengawasGizi' => $pengawasGizi,
            'pengawasKeuangan' => $pengawasKeuangan,
            'kelompokList' => $kelompokList,
            'eligibleUsers' => $eligibleUsers,
            'statusOptions' => self::STATUS_OPTIONS,
        ]);
    }

    public function update(Request $request, UnitSppg $unitSppg): RedirectResponse
    {
        abort_unless($request->user()?->isSuperAdmin(), 403, 'Hanya Superadmin yang dapat mengubah Unit SPPG.');

        $validated = $request->validate([
            'id_sppg' => ['nullable', 'string', 'size:8', 'alpha_num', Rule::unique('unit_sppg', 'id_sppg')->ignore($unitSppg->id)],
            'nama' => ['required', 'string', 'max:255'],
            'kode_sppg' => ['nullable', 'string', 'max:100'],
            'email' => ['nullable', 'email', 'max:255'],
            'nama_yayasan' => ['nullable', 'string', 'max:255'],
            'status' => ['required', 'string', Rule::in(self::STATUS_OPTIONS)],
            'tanggal_operasional' => ['nullable', 'date'],
            'provinsi' => ['nullable', 'string', 'max:100'],
            'kabupaten' => ['nullable', 'string', 'max:100'],
            'kecamatan' => ['nullable', 'string', 'max:100'],
            'desa_kelurahan' => ['nullable', 'string', 'max:100'],
            'kode_pos' => ['nullable', 'string', 'max:20'],
            'alamat_lengkap' => ['nullable', 'string', 'max:1000'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'user_id' => ['nullable', 'integer', Rule::exists('users', 'id')],
        ], [
            'id_sppg.size' => 'ID SPPG harus tepat 8 digit karakter alfanumerik.',
            'id_sppg.unique' => 'ID SPPG ini sudah digunakan oleh unit lain.',
        ]);

        if (!empty($validated['id_sppg'])) {
            $validated['id_sppg'] = strtoupper(trim((string) $validated['id_sppg']));
        } else {
            unset($validated['id_sppg']);
        }
        if (array_key_exists('email', $validated)) {
            $validated['email'] = !empty($validated['email']) ? trim((string) $validated['email']) : null;
        }
        if (array_key_exists('nama_yayasan', $validated)) {
            $validated['nama_yayasan'] = !empty($validated['nama_yayasan']) ? trim((string) $validated['nama_yayasan']) : null;
        }

        if (!empty($validated['user_id'])) {
            $newOwner = User::findOrFail((int) $validated['user_id']);
            if ($error = $this->assertUserEligibleForUnit($newOwner, $unitSppg)) {
                return back()->with('error', $error);
            }
        }

        DB::transaction(function () use ($unitSppg, $validated, $request) {
            $previousUserId = $unitSppg->user_id;
            $newUserId = !empty($validated['user_id']) ? (int) $validated['user_id'] : $unitSppg->user_id;
            unset($validated['user_id']);

            $unitSppg->update(array_merge($validated, [
                'user_id' => $newUserId,
            ]));

            $freshUnit = $unitSppg->fresh();
            SettingKopDokumen::syncFromUnit($freshUnit);

            if ($newUserId) {
                $owner = User::find($newUserId);
                if ($owner && !$owner->isSuperAdmin()) {
                    $owner->forceFill([
                        'unit_sppg_id' => $freshUnit->id,
                        'status_onboarding' => 'selesai',
                        'role' => $owner->role === User::ROLE_GUEST ? User::ROLE_ADMINISTRATOR : $owner->role,
                    ])->save();
                    PetugasSyncService::syncKepalaSppgFromOwner($freshUnit, $owner, $request->user()?->id);
                    PaketLanggananService::syncChildrenFromParent($owner->fresh(), $freshUnit);
                }
            }

            $this->forgetUnitAndUsersCache($freshUnit, array_filter([$previousUserId, $newUserId]));
        });

        return back()->with('success', "Unit SPPG \"{$unitSppg->nama}\" berhasil diperbarui.");
    }

    private function normalizePhone62(?string $raw): string
    {
        $digits = preg_replace('/\D+/', '', (string) $raw);
        if ($digits === '') {
            return '';
        }
        if (str_starts_with($digits, '08')) {
            return '62' . substr($digits, 1);
        }
        if (str_starts_with($digits, '8')) {
            return '62' . $digits;
        }
        if (str_starts_with($digits, '62')) {
            return $digits;
        }
        return '62' . ltrim($digits, '0');
    }

    public function updateYayasan(Request $request, UnitSppg $unitSppg): RedirectResponse
    {
        abort_unless($request->user()?->isSuperAdmin(), 403, 'Hanya Superadmin yang dapat mengubah Identitas Yayasan Unit SPPG.');

        $request->merge([
            'yayasan_no_telp' => $this->normalizePhone62($request->input('yayasan_no_telp')),
        ]);

        $validated = $request->validate([
            'yayasan_id' => ['required', 'string', 'max:50'],
            'yayasan_nama' => ['required', 'string', 'max:255'],
            'yayasan_nama_ketua' => ['required', 'string', 'max:255'],
            'yayasan_npwp' => ['required', 'string', 'max:50'],
            'yayasan_nib' => ['required', 'string', 'max:50'],
            'yayasan_provinsi' => ['required', 'string', 'max:100'],
            'yayasan_kabupaten' => ['required', 'string', 'max:100'],
            'yayasan_kecamatan' => ['required', 'string', 'max:100'],
            'yayasan_desa_kelurahan' => ['required', 'string', 'max:100'],
            'yayasan_alamat_lengkap' => ['required', 'string'],
            'yayasan_kode_pos' => ['required', 'numeric', 'digits:5'],
            'yayasan_no_telp' => ['required', 'regex:/^628[0-9]{7,13}$/'],
            'yayasan_email' => ['required', 'email', 'max:255'],
        ], [
            'yayasan_id.required' => 'ID Yayasan wajib diisi.',
            'yayasan_nama.required' => 'Nama Mitra/Yayasan wajib diisi.',
            'yayasan_nama_ketua.required' => 'Nama Ketua Yayasan wajib diisi.',
            'yayasan_npwp.required' => 'NPWP Yayasan wajib diisi.',
            'yayasan_nib.required' => 'NIB Yayasan wajib diisi.',
            'yayasan_provinsi.required' => 'Provinsi Yayasan wajib dipilih.',
            'yayasan_kabupaten.required' => 'Kabupaten Yayasan wajib dipilih.',
            'yayasan_kecamatan.required' => 'Kecamatan Yayasan wajib dipilih.',
            'yayasan_desa_kelurahan.required' => 'Kelurahan/Desa Yayasan wajib dipilih.',
            'yayasan_alamat_lengkap.required' => 'Alamat lengkap Yayasan wajib diisi.',
            'yayasan_kode_pos.required' => 'Kode pos Yayasan wajib diisi.',
            'yayasan_kode_pos.digits' => 'Kode pos Yayasan harus berupa 5 digit angka.',
            'yayasan_no_telp.required' => 'No. HP/Telepon Yayasan wajib diisi.',
            'yayasan_no_telp.regex' => 'No. HP/Telepon Yayasan harus diawali +628 / 628 (contoh: +6281234567890).',
            'yayasan_email.required' => 'Email Yayasan wajib diisi.',
            'yayasan_email.email' => 'Format email Yayasan tidak valid.',
        ]);

        foreach ($validated as $k => $v) {
            $validated[$k] = trim((string) $v);
        }

        $unitSppg->fill($validated);
        if (empty($unitSppg->nama_yayasan)) {
            $unitSppg->nama_yayasan = $validated['yayasan_nama'];
        }
        $unitSppg->save();

        $freshUnit = $unitSppg->fresh();
        SettingKopDokumen::syncFromUnit($freshUnit);
        $this->forgetUnitAndUsersCache($freshUnit);

        return back()->with('success', 'Identitas Yayasan berhasil diperbarui.');
    }

    public function updateMitra(Request $request, UnitSppg $unitSppg): RedirectResponse
    {
        abort_unless($request->user()?->isSuperAdmin(), 403, 'Hanya Superadmin yang dapat mengubah Identitas Mitra Unit SPPG.');

        if (!$unitSppg->isPerseorangan() && count($unitSppg->missingYayasanFields()) > 0) {
            return back()->with('error', 'Silakan lengkapi Identitas Yayasan terlebih dahulu sebelum mengisi Identitas Mitra.');
        }

        $request->merge([
            'mitra_no_telp' => $this->normalizePhone62($request->input('mitra_no_telp')),
        ]);

        $validated = $request->validate([
            'mitra_jenis_instansi' => ['required', 'in:Yayasan,Perseorangan'],
            'mitra_nama_instansi' => ['required', 'string', 'max:255'],
            'mitra_nama_pimpinan' => ['required', 'string', 'max:255'],
            'mitra_nik' => ['required', 'digits:16'],
            'mitra_no_telp' => ['required', 'regex:/^628[0-9]{7,13}$/'],
            'mitra_email' => ['required', 'email', 'max:255'],
        ], [
            'mitra_jenis_instansi.required' => 'Jenis Mitra/Instansi wajib dipilih.',
            'mitra_jenis_instansi.in' => 'Jenis Mitra/Instansi harus Yayasan atau Perseorangan.',
            'mitra_nama_instansi.required' => 'Nama Mitra/Instansi wajib diisi.',
            'mitra_nama_pimpinan.required' => 'Nama Pimpinan Mitra wajib diisi.',
            'mitra_nik.required' => 'NIK Pimpinan Mitra wajib diisi.',
            'mitra_nik.digits' => 'NIK Pimpinan Mitra harus tepat 16 digit angka.',
            'mitra_no_telp.required' => 'No. HP/Telepon Mitra wajib diisi.',
            'mitra_no_telp.regex' => 'No. HP/Telepon Mitra harus diawali +628 / 628 (contoh: +6281234567890).',
            'mitra_email.required' => 'Email Mitra wajib diisi.',
            'mitra_email.email' => 'Format email Mitra tidak valid.',
        ]);

        if ($validated['mitra_jenis_instansi'] === 'Yayasan') {
            if (empty(trim((string) $unitSppg->yayasan_nama))) {
                return back()->withErrors([
                    'mitra_nama_instansi' => 'Nama Yayasan pada tab Identitas Yayasan belum diisi.',
                ]);
            }
            $validated['mitra_nama_instansi'] = trim((string) $unitSppg->yayasan_nama);
        }

        foreach ($validated as $k => $v) {
            $validated[$k] = trim((string) $v);
        }

        $unitSppg->fill($validated);
        $unitSppg->save();

        $this->forgetUnitAndUsersCache($unitSppg->fresh());

        return back()->with('success', 'Identitas Mitra SPPG berhasil diperbarui.');
    }

    public function updateKepalaSppg(Request $request, UnitSppg $unitSppg): RedirectResponse
    {
        abort_unless($request->user()?->isSuperAdmin(), 403, 'Hanya Superadmin yang dapat mengubah Kepala SPPG.');

        $actionType = (string) $request->input('action_type', 'update_profile');

        if ($actionType === 'assign_user') {
            $validated = $request->validate([
                'user_id' => ['required', 'integer', Rule::exists('users', 'id')],
            ], [
                'user_id.required' => 'Pilih pengguna yang akan dijadikan Kepala SPPG.',
            ]);

            $candidate = User::findOrFail((int) $validated['user_id']);
            if ($error = $this->assertUserEligibleForUnit($candidate, $unitSppg)) {
                return back()->with('error', $error);
            }

            DB::transaction(function () use ($unitSppg, $candidate, $request) {
                $previousOwnerId = $unitSppg->user_id;

                if ($previousOwnerId && (int) $previousOwnerId !== (int) $candidate->id) {
                    $previousOwner = User::find($previousOwnerId);
                    if ($previousOwner && !$previousOwner->isSuperAdmin()) {
                        $updates = [];
                        if (Petugas::normalizeJabatan($previousOwner->jabatan) === Petugas::JABATAN_KEPALA_SPPG) {
                            $updates['jabatan'] = null;
                        }
                        if ($previousOwner->role === User::ROLE_ADMINISTRATOR) {
                            $updates['role'] = User::ROLE_MEMBER;
                        }
                        $hasOtherRoleInUnit = Petugas::where('unit_sppg_id', $unitSppg->id)
                            ->where('status', 'Aktif')
                            ->get()
                            ->contains(function (Petugas $p) use ($previousOwner) {
                                if (Petugas::normalizeJabatan($p->jabatan) === Petugas::JABATAN_KEPALA_SPPG) {
                                    return false;
                                }
                                return (!empty($previousOwner->email) && strcasecmp((string) $p->email, (string) $previousOwner->email) === 0)
                                    || (!empty($previousOwner->nik) && $p->nik === $previousOwner->nik);
                            });

                        if (!$hasOtherRoleInUnit && (int) $previousOwner->unit_sppg_id === (int) $unitSppg->id) {
                            $updates['unit_sppg_id'] = null;
                        }
                        if (!empty($updates)) {
                            $previousOwner->forceFill($updates)->save();
                        }
                    }
                }

                $unitSppg->forceFill(['user_id' => $candidate->id])->save();

                $candidate->forceFill([
                    'unit_sppg_id' => $unitSppg->id,
                    'status_onboarding' => 'selesai',
                    'is_active' => true,
                    'role' => User::ROLE_ADMINISTRATOR,
                    'jabatan' => Petugas::JABATAN_KEPALA_SPPG,
                ])->save();

                PetugasSyncService::assignOrSyncSlotFromUser(
                    $unitSppg->fresh(),
                    $candidate->fresh(),
                    Petugas::JABATAN_KEPALA_SPPG,
                    $request->user()?->id
                );

                PaketLanggananService::syncChildrenFromParent($candidate->fresh(), $unitSppg->fresh());

                $this->forgetUnitAndUsersCache($unitSppg, array_filter([$previousOwnerId, $candidate->id]));
            });

            return back()->with('success', "Kepala SPPG unit \"{$unitSppg->nama}\" berhasil ditetapkan ke \"{$candidate->nama}\".");
        }

        $targetUser = $unitSppg->user ?: User::where('unit_sppg_id', $unitSppg->id)
            ->where('role', User::ROLE_ADMINISTRATOR)
            ->orderBy('id')
            ->first();

        if (!$targetUser) {
            return back()->with('error', 'Unit SPPG ini belum memiliki akun Kepala SPPG. Pilih pengguna terlebih dahulu.');
        }

        $validated = $request->validate([
            'nik' => ['nullable', 'digits:16', Rule::unique('users', 'nik')->ignore($targetUser->id)],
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
            'nik.digits' => 'NIK harus tepat 16 digit angka.',
            'nik.unique' => 'NIK ini sudah digunakan oleh pengguna lain.',
            'nip.numeric' => 'NIP harus berupa angka.',
            'nama.required' => 'Nama lengkap wajib diisi.',
            'kode_pos_ktp.digits' => 'Kode pos KTP harus berupa 5 digit angka.',
            'kode_pos_domisili.digits' => 'Kode pos domisili harus berupa 5 digit angka.',
            'telepon.regex' => 'Nomor telepon harus diawali 62 dan terdiri dari 10–17 digit angka.',
        ]);

        unset($validated['email']);
        foreach ($validated as $key => $val) {
            if ($val === '') {
                $validated[$key] = null;
            }
        }

        DB::transaction(function () use ($targetUser, $validated, $unitSppg, $request) {
            $targetUser->fill($validated);
            $targetUser->save();

            PetugasSyncService::assignOrSyncSlotFromUser(
                $unitSppg,
                $targetUser->fresh(),
                Petugas::JABATAN_KEPALA_SPPG,
                $request->user()?->id
            );

            $this->forgetUnitAndUsersCache($unitSppg, [$targetUser->id]);
        });

        return back()->with('success', "Profil Kepala SPPG unit \"{$unitSppg->nama}\" berhasil diperbarui.");
    }

    public function updatePengawas(Request $request, UnitSppg $unitSppg, string $type): RedirectResponse
    {
        abort_unless($request->user()?->isSuperAdmin(), 403, 'Hanya Superadmin yang dapat mengubah data Pengawas.');

        $targetJabatan = $type === 'gizi'
            ? Petugas::JABATAN_PENGAWAS_GIZI
            : Petugas::JABATAN_PENGAWAS_KEUANGAN;

        $actionType = (string) $request->input('action_type', 'assign_user');

        if ($actionType === 'assign_user') {
            $validated = $request->validate([
                'user_id' => ['required', 'integer', Rule::exists('users', 'id')],
            ], [
                'user_id.required' => "Pilih pengguna yang akan dijadikan {$targetJabatan}.",
            ]);

            $candidate = User::findOrFail((int) $validated['user_id']);
            if ($error = $this->assertUserEligibleForUnit($candidate, $unitSppg)) {
                return back()->with('error', $error);
            }

            DB::transaction(function () use ($unitSppg, $candidate, $targetJabatan, $request) {
                $previousUsers = User::where('unit_sppg_id', $unitSppg->id)
                    ->where('id', '!=', $candidate->id)
                    ->get()
                    ->filter(fn (User $u) => Petugas::normalizeJabatan($u->jabatan) === $targetJabatan);

                $newRole = (int) $unitSppg->user_id === (int) $candidate->id
                    ? User::ROLE_ADMINISTRATOR
                    : ($candidate->role === User::ROLE_GUEST ? User::ROLE_MEMBER : $candidate->role);

                $candidate->forceFill([
                    'unit_sppg_id' => $unitSppg->id,
                    'status_onboarding' => 'selesai',
                    'is_active' => true,
                    'role' => $newRole,
                    'jabatan' => $targetJabatan,
                ])->save();

                PetugasSyncService::assignOrSyncSlotFromUser(
                    $unitSppg,
                    $candidate->fresh(),
                    $targetJabatan,
                    $request->user()?->id
                );

                $affectedUserIds = [$candidate->id];
                foreach ($previousUsers as $prevUser) {
                    $affectedUserIds[] = $prevUser->id;
                    $updates = ['jabatan' => null];
                    $stillActiveInUnit = (int) $unitSppg->user_id === (int) $prevUser->id
                        || Petugas::where('unit_sppg_id', $unitSppg->id)
                            ->where('status', 'Aktif')
                            ->get()
                            ->contains(function (Petugas $p) use ($prevUser, $targetJabatan) {
                                if (Petugas::normalizeJabatan($p->jabatan) === $targetJabatan) {
                                    return false;
                                }
                                return (!empty($prevUser->email) && strcasecmp((string) $p->email, (string) $prevUser->email) === 0)
                                    || (!empty($prevUser->nik) && $p->nik === $prevUser->nik);
                            });

                    if (!$stillActiveInUnit) {
                        $updates['unit_sppg_id'] = null;
                        if ($prevUser->role === User::ROLE_ADMINISTRATOR) {
                            $updates['role'] = User::ROLE_MEMBER;
                        }
                    }
                    $prevUser->forceFill($updates)->save();
                }

                $this->forgetUnitAndUsersCache($unitSppg, $affectedUserIds);
            });

            return back()->with('success', "{$targetJabatan} untuk unit \"{$unitSppg->nama}\" berhasil ditetapkan ke \"{$candidate->nama}\".");
        }

        $petugas = Petugas::where('unit_sppg_id', $unitSppg->id)
            ->orderByRaw("CASE WHEN status = 'Aktif' THEN 0 ELSE 1 END")
            ->orderBy('id')
            ->get()
            ->first(fn (Petugas $p) => Petugas::normalizeJabatan($p->jabatan) === $targetJabatan);

        if (!$petugas) {
            return back()->with('error', "Data {$targetJabatan} untuk unit ini belum ada. Pilih pengguna terlebih dahulu.");
        }

        $validated = $request->validate([
            'nama' => ['required', 'string', 'max:255'],
            'nik' => ['nullable', 'digits:16', Rule::unique('petugas', 'nik')->ignore($petugas->id)],
            'email' => ['nullable', 'email', 'max:255'],
            'no_telp' => ['nullable', 'string', 'max:30'],
            'jenis_kelamin' => ['required', 'in:L,P'],
            'tempat_lahir' => ['nullable', 'string', 'max:100'],
            'tanggal_lahir' => ['nullable', 'date'],
            'alamat' => ['nullable', 'string', 'max:1000'],
            'jam_kerja' => ['nullable', 'string', 'max:100'],
            'jenis_bank' => ['nullable', 'string', 'max:50'],
            'nomor_rekening' => ['nullable', 'string', 'max:50'],
            'gaji_harian_bgn' => ['nullable', 'integer', 'min:0'],
            'bonus_harian_mitra' => ['nullable', 'integer', 'min:0'],
            'iuran_bpjs_tk' => ['nullable', 'integer', 'min:0'],
            'status' => ['required', 'in:Aktif,Cuti,Resign,Nonaktif'],
        ]);

        DB::transaction(function () use ($petugas, $validated, $unitSppg) {
            $oldEmail = $petugas->email;
            $petugas->forceFill([
                'nama' => trim((string) $validated['nama']),
                'nik' => !empty($validated['nik']) ? trim((string) $validated['nik']) : $petugas->nik,
                'email' => array_key_exists('email', $validated) && $validated['email'] !== null ? trim((string) $validated['email']) : $petugas->email,
                'no_telp' => array_key_exists('no_telp', $validated) && $validated['no_telp'] !== null ? trim((string) $validated['no_telp']) : $petugas->no_telp,
                'jenis_kelamin' => $validated['jenis_kelamin'],
                'tempat_lahir' => !empty($validated['tempat_lahir']) ? trim((string) $validated['tempat_lahir']) : $petugas->tempat_lahir,
                'tanggal_lahir' => !empty($validated['tanggal_lahir']) ? $validated['tanggal_lahir'] : $petugas->tanggal_lahir,
                'alamat' => array_key_exists('alamat', $validated) && $validated['alamat'] !== null ? trim((string) $validated['alamat']) : $petugas->alamat,
                'jam_kerja' => !empty($validated['jam_kerja']) ? trim((string) $validated['jam_kerja']) : $petugas->jam_kerja,
                'jenis_bank' => !empty($validated['jenis_bank']) ? trim((string) $validated['jenis_bank']) : $petugas->jenis_bank,
                'nomor_rekening' => array_key_exists('nomor_rekening', $validated) ? ($validated['nomor_rekening'] ?: null) : $petugas->nomor_rekening,
                'gaji_harian_bgn' => (int) ($validated['gaji_harian_bgn'] ?? 0),
                'bonus_harian_mitra' => (int) ($validated['bonus_harian_mitra'] ?? 0),
                'iuran_bpjs_tk' => (int) ($validated['iuran_bpjs_tk'] ?? 0),
                'status' => $validated['status'],
            ])->save();

            if (!empty($oldEmail)) {
                $linkedUser = User::where('unit_sppg_id', $unitSppg->id)
                    ->whereRaw('LOWER(email) = ?', [strtolower($oldEmail)])
                    ->first();
                if ($linkedUser) {
                    $linkedUser->forceFill(['nama' => $petugas->nama])->save();
                    Cache::forget("unit_sppg_user_{$linkedUser->id}");
                }
            }

            $this->forgetUnitAndUsersCache($unitSppg);
        });

        return back()->with('success', "Data {$targetJabatan} unit \"{$unitSppg->nama}\" berhasil diperbarui.");
    }

    private function assertUserEligibleForUnit(User $candidate, UnitSppg $unitSppg): ?string
    {
        if ($candidate->isSuperAdmin()) {
            return 'Akun Superadmin tidak boleh ditautkan ke Unit SPPG.';
        }

        if ($candidate->unit_sppg_id !== null && (int) $candidate->unit_sppg_id !== (int) $unitSppg->id) {
            return "Pengguna \"{$candidate->nama}\" sedang tertaut di Unit SPPG lain.";
        }

        $ownsOtherUnit = UnitSppg::where('user_id', $candidate->id)
            ->where('id', '!=', $unitSppg->id)
            ->exists();

        if ($ownsOtherUnit) {
            return "Pengguna \"{$candidate->nama}\" tercatat sebagai pemilik di Unit SPPG lain.";
        }

        return null;
    }

    private function getEligibleUsersForUnit(UnitSppg $unitSppg): Collection
    {
        $otherOwnedUserIds = UnitSppg::where('id', '!=', $unitSppg->id)
            ->whereNotNull('user_id')
            ->pluck('user_id')
            ->all();

        return User::where('role', '!=', User::ROLE_SUPERADMIN)
            ->where(function ($q) use ($unitSppg) {
                $q->whereNull('unit_sppg_id')
                    ->orWhere('unit_sppg_id', $unitSppg->id);
            })
            ->when(!empty($otherOwnedUserIds), fn ($q) => $q->whereNotIn('id', $otherOwnedUserIds))
            ->orderBy('nama')
            ->get(['id', 'nama', 'gelar_depan', 'gelar_belakang', 'email', 'role', 'jabatan', 'unit_sppg_id']);
    }

    private function forgetUnitAndUsersCache(UnitSppg $unitSppg, array $extraUserIds = []): void
    {
        $userIds = array_unique(array_merge(
            $unitSppg->users()->pluck('id')->all(),
            $extraUserIds
        ));

        foreach ($userIds as $uid) {
            if ($uid) {
                Cache::forget("unit_sppg_user_{$uid}");
                \App\Http\Middleware\HandleInertiaRequests::forgetUserJabatanCache((int) $uid);
            }
        }
        \App\Http\Middleware\HandleInertiaRequests::forgetUnitCache((int) $unitSppg->id);
    }

    public function syncKepalaSppg(Request $request, UnitSppg $unitSppg): RedirectResponse
    {
        abort_unless($request->user()?->isSuperAdmin(), 403);

        $created = PetugasSyncService::syncKepalaSppgFromOwner($unitSppg, null, $request->user()?->id);
        if (!$created) {
            return back()->with('info', "Data Kepala SPPG untuk unit \"{$unitSppg->nama}\" tidak dapat disinkronkan (pemilik belum tersedia atau sudah dihapus).");
        }

        return back()->with('success', "Data Petugas Kepala SPPG unit \"{$unitSppg->nama}\" siap & tersinkronisasi.");
    }

    public function regenerateTokens(Request $request, UnitSppg $unitSppg): RedirectResponse
    {
        abort_unless($request->user()?->isSuperAdmin(), 403);

        $unitSppg->forceFill([
            'token_keamanan' => Str::random(32),
            'token_monitoring' => Str::random(32),
            'token_penerimaan' => Str::random(32),
        ])->save();

        return back()->with('success', "Seluruh token akses mandiri unit \"{$unitSppg->nama}\" telah dirotasi ulang.");
    }

    public function destroy(Request $request, UnitSppg $unitSppg): RedirectResponse
    {
        abort_unless($request->user()?->isSuperAdmin(), 403, 'Hanya Superadmin yang dapat menghapus Unit SPPG.');

        $validated = $request->validate([
            'confirm_id_sppg' => ['required', 'string'],
        ]);

        if (strtoupper(trim($validated['confirm_id_sppg'])) !== strtoupper((string) $unitSppg->id_sppg)) {
            return back()->with('error', 'Konfirmasi ID SPPG tidak cocok. Penghapusan dibatalkan.');
        }

        $unitNama = $unitSppg->nama;

        DB::transaction(function () use ($unitSppg) {
            User::where('unit_sppg_id', $unitSppg->id)->update([
                'unit_sppg_id' => null,
            ]);
            Periode::where('unit_sppg_id', $unitSppg->id)->delete();
            $unitSppg->delete();
        });

        return back()->with('success', "Unit SPPG \"{$unitNama}\" berhasil dihapus dari platform.");
    }
}
