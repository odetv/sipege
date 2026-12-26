<?php

namespace App\Models;

use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use App\Notifications\CustomVerifyEmailNotification;
use App\Notifications\CustomResetPasswordNotification;
use App\Support\SchemaCache;
use Illuminate\Support\Facades\Cache;

class User extends Authenticatable implements MustVerifyEmail
{
    use Notifiable;

    /** @var array<string, UnitSppg|null> */
    private static array $unitContextMemory = [];

    public const ROLE_GUEST = 'guest';
    public const ROLE_MEMBER = 'member';
    public const ROLE_ADMINISTRATOR = 'administrator';
    public const ROLE_SUPERADMIN = 'superadmin';

    public const ROLES = [
        self::ROLE_GUEST,
        self::ROLE_MEMBER,
        self::ROLE_ADMINISTRATOR,
        self::ROLE_SUPERADMIN,
    ];

    public const PAKET_FREE = 'free';
    public const PAKET_BASIC = 'basic';
    public const PAKET_STANDART = 'standart';
    public const PAKET_PRO = 'pro';

    /**
     * Kolom biodata operasional SPPG, penugasan unit, dan langganan yang selalu
     * bernilai null untuk role superadmin (identitas hanya nama, email, password).
     *
     * @var list<string>
     */
    public const SUPERADMIN_NON_IDENTITY_FIELDS = [
        'nik',
        'nip',
        'gelar_depan',
        'gelar_belakang',
        'agama',
        'jenis_kelamin',
        'tempat_lahir',
        'tanggal_lahir',
        'jenjang_pendidikan',
        'bidang_pendidikan',
        'status_kawin',
        'provinsi_ktp',
        'kabupaten_ktp',
        'kecamatan_ktp',
        'desa_kelurahan_ktp',
        'kode_pos_ktp',
        'alamat_lengkap_ktp',
        'provinsi_domisili',
        'kabupaten_domisili',
        'kecamatan_domisili',
        'desa_kelurahan_domisili',
        'kode_pos_domisili',
        'alamat_lengkap_domisili',
        'latitude_domisili',
        'longitude_domisili',
        'telepon',
        'jabatan',
        'unit_sppg_id',
        'paket_langganan',
        'siklus_langganan',
        'nominal_langganan',
        'status_pembayaran',
        'tgl_pembayaran',
        'tgl_berakhir_langganan',
        'tgl_diperpanjang_at',
        'bukti_pembayaran',
        'catatan_pembayaran',
        'pengajuan_langganan_at',
        'trial_activated_at',
    ];

    /**
     * @return array<string, null>
     */
    public static function superadminClearedAttributes(): array
    {
        return array_fill_keys(self::SUPERADMIN_NON_IDENTITY_FIELDS, null);
    }

    public const SIKLUS_TRIAL_3_HARI = '3_hari';
    public const SIKLUS_BULANAN = 'bulanan';
    public const SIKLUS_TAHUNAN = 'tahunan';

    public const DAFTAR_PAKET = [
        self::PAKET_FREE => [
            'kode' => 'free',
            'nama' => 'Paket Free',
            'badge' => 'Trial 3 Hari',
            'is_free' => true,
            'keterangan' => 'Akses uji coba gratis 3 hari operasional (Bila disetujui admin).',
            'harga_bulanan' => 0,
            'harga_tahunan' => 0,
            'durasi_label' => 'Free 3 Hari (Bila Disetujui)',
        ],
        self::PAKET_BASIC => [
            'kode' => 'basic',
            'nama' => 'Paket Basic',
            'badge' => '100rb / bln',
            'is_free' => false,
            'keterangan' => 'Akses Standar Operasional SPPG, Perencanaan Menu & Distribusi.',
            'harga_bulanan' => 100000,
            'harga_tahunan' => 1000000, // Hemat Rp 200.000
            'durasi_label' => '100rb / bulan',
        ],
        self::PAKET_STANDART => [
            'kode' => 'standart',
            'nama' => 'Paket Standart',
            'badge' => '200rb / bln',
            'is_free' => false,
            'keterangan' => 'Akses Lengkap SPPG, Manajemen Petugas & Kelompok Penerima Manfaat.',
            'harga_bulanan' => 200000,
            'harga_tahunan' => 2000000, // Hemat Rp 400.000
            'durasi_label' => '200rb / bulan',
        ],
        self::PAKET_PRO => [
            'kode' => 'pro',
            'nama' => 'Paket Pro',
            'badge' => '350rb / bln',
            'is_free' => false,
            'keterangan' => 'Akses Prioritas Unlimited, Analisis AI Residu Makanan, dan Export Dokumen Lengkap.',
            'harga_bulanan' => 350000,
            'harga_tahunan' => 3500000, // Hemat Rp 700.000
            'durasi_label' => '350rb / bulan',
        ],
    ];

    /**
     * Kirim notifikasi verifikasi email dengan template kustom SIPEGE.
     */
    public function sendEmailVerificationNotification(): void
    {
        $this->notify(new CustomVerifyEmailNotification());
    }

    /**
     * Kirim notifikasi reset password dengan template kustom SIPEGE.
     */
    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new CustomResetPasswordNotification($token));
    }

    /**
     * Daftar kolom yang boleh diisi melalui mass assignment.
     * Kolom hak akses (role, status_pembayaran, email_verified_at, remember_token)
     * sengaja dikecualikan dan hanya diubah lewat forceFill() pada jalur terotorisasi.
     *
     * @var list<string>
     */
    protected $fillable = [
        'nik',
        'nip',
        'nama',
        'gelar_depan',
        'gelar_belakang',
        'agama',
        'jenis_kelamin',
        'tempat_lahir',
        'tanggal_lahir',
        'jenjang_pendidikan',
        'bidang_pendidikan',
        'status_kawin',
        'provinsi_ktp',
        'kabupaten_ktp',
        'kecamatan_ktp',
        'desa_kelurahan_ktp',
        'kode_pos_ktp',
        'alamat_lengkap_ktp',
        'provinsi_domisili',
        'kabupaten_domisili',
        'kecamatan_domisili',
        'desa_kelurahan_domisili',
        'kode_pos_domisili',
        'alamat_lengkap_domisili',
        'latitude_domisili',
        'longitude_domisili',
        'telepon',
        'email',
        'password',
        'photo',
        'jabatan',
        'unit_sppg_id',
        'status_onboarding',
        'onboarding_draft',
        'onboarding_step',
        'onboarding_progress',
        'onboarding_draft_saved_at',
        'tgl_pembayaran',
        'tgl_berakhir_langganan',
        'tgl_diperpanjang_at',
        'bukti_pembayaran',
        'catatan_pembayaran',
        'paket_sewa',
        'nominal_sewa',
        'paket_langganan',
        'nominal_langganan',
        'siklus_langganan',
        'has_used_trial',
        'trial_activated_at',
        'pengajuan_langganan_at',
    ];

    /**
     * The accessors to append to the model's array form.
     *
     * @var list<string>
     */
    protected $appends = [
        'nama_lengkap',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'password_setup_token',
        'two_factor_secret',
        'two_factor_recovery_codes',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'onboarding_draft' => 'array',
            'onboarding_draft_saved_at' => 'datetime',
            'tgl_pembayaran' => 'datetime',
            'tgl_berakhir_langganan' => 'datetime',
            'tgl_diperpanjang_at' => 'datetime',
            'trial_activated_at' => 'datetime',
            'pengajuan_langganan_at' => 'datetime',
            'dinonaktifkan_pada' => 'datetime',
            'has_used_trial' => 'boolean',
            'is_active' => 'boolean',
            'pending_password_setup' => 'boolean',
            'nominal_langganan' => 'decimal:2',
            'tanggal_lahir' => 'date',
            'latitude_domisili' => 'float',
            'longitude_domisili' => 'float',
            'password' => 'hashed',
            'two_factor_secret' => 'encrypted',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }

    public function hasTwoFactorEnabled(): bool
    {
        return !empty($this->two_factor_secret) && $this->two_factor_confirmed_at !== null;
    }

    protected static function booted(): void
    {
        static::saving(function (self $user) {
            if ($user->role === self::ROLE_SUPERADMIN) {
                $user->unit_sppg_id = null;
                $user->jabatan = null;
                $user->paket_langganan = null;
                $user->siklus_langganan = null;
                $user->nominal_langganan = null;
                $user->status_pembayaran = null;
                $user->tgl_pembayaran = null;
                $user->tgl_berakhir_langganan = null;
                $user->has_used_trial = false;
                $user->trial_activated_at = null;
                $user->pengajuan_langganan_at = null;
                $user->bukti_pembayaran = null;
                $user->catatan_pembayaran = null;
            }
        });
    }

    /**
     * Kembalikan akun root/induk pemilik unit SPPG apabila pengguna ini merupakan
     * akun anggota/staf di bawah suatu Unit SPPG.
     */
    public function resolveParentAccount(): ?self
    {
        if ($this->isSuperAdmin()) {
            return null;
        }

        $unit = $this->getCachedUnitSppg();
        if (!$unit || !$unit->user_id || (int) $unit->user_id === (int) $this->id) {
            return null;
        }

        $unit->loadMissing('user');
        $owner = $unit->user;
        if (!$owner || $owner->isSuperAdmin()) {
            return null;
        }

        return $owner;
    }

    /**
     * Kembalikan akun penentu status langganan efektif (induk unit bila akun cabang,
     * atau diri sendiri bila akun induk/mandiri).
     */
    public function resolveSubscriptionOwner(): self
    {
        return $this->resolveParentAccount() ?? $this;
    }

    /**
     * Cek apakah pengguna ini berada di bawah parent root/induk Unit SPPG lain.
     */
    public function isChildOfUnitOwner(): bool
    {
        return $this->resolveParentAccount() !== null;
    }

    /**
     * Cek apakah akun pengguna sedang aktif (belum dinonaktifkan oleh administrator
     * baik pada dirinya sendiri maupun pada akun induknya).
     */
    public function isActiveAccount(): bool
    {
        if (!(bool) ($this->is_active ?? true)) {
            return false;
        }

        $parent = $this->resolveParentAccount();
        if ($parent && !(bool) ($parent->is_active ?? true)) {
            return false;
        }

        if ($this->isChildOfUnitOwner() && $this->unit_sppg_id && $this->email) {
            $emailLower = strtolower(trim((string) $this->email));
            $petugasRows = Petugas::withTrashed()
                ->where('unit_sppg_id', $this->unit_sppg_id)
                ->whereRaw('LOWER(email) = ?', [$emailLower])
                ->get(['id', 'status', 'deleted_at']);

            if ($petugasRows->isNotEmpty()) {
                $hasActivePetugas = $petugasRows->contains(
                    fn ($p) => $p->deleted_at === null && ($p->status ?? 'Aktif') === 'Aktif'
                );
                if (!$hasActivePetugas) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * Cek apakah akun ini sudah pernah mengaktifkan Free Trial 3 Hari (hanya 1x per akun).
     */
    public function hasUsedTrial(): bool
    {
        $owner = $this->resolveSubscriptionOwner();
        if ((int) $owner->id !== (int) $this->id) {
            return $owner->hasUsedTrial();
        }

        if ((bool) ($this->has_used_trial ?? false)) {
            return true;
        }

        return ($this->paket_langganan === self::PAKET_FREE || $this->siklus_langganan === self::SIKLUS_TRIAL_3_HARI)
            && $this->tgl_pembayaran !== null;
    }

    /**
     * Cek apakah pengguna merupakan Superadmin SaaS utama.
     */
    public function isSuperAdmin(): bool
    {
        return $this->role === self::ROLE_SUPERADMIN;
    }

    /**
     * Cek apakah pengguna merupakan administrator sistem / SPPG.
     */
    public function isAdministrator(): bool
    {
        return $this->role === self::ROLE_ADMINISTRATOR || $this->role === self::ROLE_SUPERADMIN;
    }

    /**
     * Cek apakah pengguna merupakan admin tenant SPPG.
     */
    public function isTenantAdmin(): bool
    {
        return $this->role === self::ROLE_ADMINISTRATOR || $this->isSuperAdmin();
    }

    /**
     * Cek apakah langganan aktif / belum expired.
     * Akun di bawah induk Unit SPPG selalu mengikuti status langganan induknya.
     */
    public function isSubscriptionActive(): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }

        if ($parent = $this->resolveParentAccount()) {
            return $parent->isSubscriptionActive();
        }

        if ($this->tgl_berakhir_langganan) {
            return now()->lte($this->tgl_berakhir_langganan);
        }

        if (!$this->tgl_pembayaran) {
            return false;
        }

        $graceDays = 3;
        if ($this->siklus_langganan === self::SIKLUS_TRIAL_3_HARI) {
            return now()->lte($this->tgl_pembayaran->copy()->addDays(3));
        }

        if ($this->siklus_langganan === self::SIKLUS_BULANAN) {
            return now()->lte($this->tgl_pembayaran->copy()->addMonth()->addDays($graceDays));
        }

        if ($this->siklus_langganan === self::SIKLUS_TAHUNAN) {
            return now()->lte($this->tgl_pembayaran->copy()->addYear()->addDays(7));
        }

        return true;
    }

    /**
     * Cek apakah pengguna memiliki role member (sudah valid pembayaran).
     */
    public function isMember(): bool
    {
        return $this->role === self::ROLE_MEMBER;
    }

    /**
     * Cek apakah pengguna masih berstatus guest (belum valid pembayaran).
     */
    public function isGuest(): bool
    {
        return $this->role === self::ROLE_GUEST;
    }

    /**
     * Cek apakah status pembayaran paket langganan pengguna sudah valid / lunas.
     * Akun di bawah induk Unit SPPG mengikuti status pembayaran induknya.
     */
    public function isPaymentVerified(): bool
    {
        if ($parent = $this->resolveParentAccount()) {
            return $parent->isPaymentVerified();
        }

        return $this->isAdministrator() || $this->role === self::ROLE_MEMBER || $this->status_pembayaran === 'lunas';
    }

    /**
     * Cek apakah profil pengguna & data unit SPPG sudah dilengkapi (onboarding selesai).
     */
    public function isProfileCompleted(): bool
    {
        return $this->isAdministrator() || $this->status_onboarding === 'selesai';
    }

    /**
     * Accessor format nama lengkap dengan gelar depan dan pemisah koma pada gelar belakang.
     * Contoh: "Dr. Gede Bagler, S.Kom."
     */
    public function getNamaLengkapAttribute(): string
    {
        $nama = trim($this->nama ?? '');
        if (!empty($this->gelar_depan)) {
            $nama = trim($this->gelar_depan) . ' ' . $nama;
        }
        if (!empty($this->gelar_belakang)) {
            $cleanGelar = ltrim(trim($this->gelar_belakang), ', ');
            $nama = $nama . ', ' . $cleanGelar;
        }
        return $nama;
    }

    /**
     * Get the unit SPPG associated with the user (sebagai staf atau anggota).
     */
    public function unitSppg(): BelongsTo
    {
        return $this->belongsTo(UnitSppg::class, 'unit_sppg_id');
    }

    /**
     * Unit SPPG yang dimiliki / dibuat oleh pengguna ini.
     */
    public function ownedUnitSppg(): HasOne
    {
        return $this->hasOne(UnitSppg::class, 'user_id');
    }

    public static function flushUnitContextMemory(): void
    {
        self::$unitContextMemory = [];
    }

    public static function forgetUnitContextCache(?int $unitId): void
    {
        if (!$unitId) {
            return;
        }
        $sig = SchemaCache::connectionSignature();
        unset(self::$unitContextMemory["{$sig}:{$unitId}"]);
        Cache::forget("unit_sppg_ctx_v2_{$sig}_{$unitId}");
    }

    /**
     * Get cached unit SPPG to avoid multiple remote DB round trips within & across requests.
     * Akun Superadmin Platform tidak pernah memiliki atau terikat pada Unit SPPG tertentu.
     */
    public function getCachedUnitSppg(): ?UnitSppg
    {
        if ($this->isSuperAdmin()) {
            return null;
        }

        if ($this->relationLoaded('unitSppg') && $this->getRelation('unitSppg')) {
            $loaded = $this->getRelation('unitSppg');
            $loaded->loadMissing('settingKopDokumen');
            return $loaded;
        }

        $unit = null;
        $sig = SchemaCache::connectionSignature();

        if ($this->unit_sppg_id) {
            $unitId = (int) $this->unit_sppg_id;
            $memKey = "{$sig}:{$unitId}";

            if (array_key_exists($memKey, self::$unitContextMemory)) {
                $unit = self::$unitContextMemory[$memKey];
            } else {
                $payload = Cache::remember("unit_sppg_ctx_v2_{$sig}_{$unitId}", 300, function () use ($unitId) {
                    $found = UnitSppg::with(['settingKopDokumen', 'user'])->find($unitId);
                    if (!$found) {
                        return null;
                    }

                    return [
                        'unit' => $found->getAttributes(),
                        'kop' => $found->settingKopDokumen?->getAttributes(),
                        'user' => $found->user?->getAttributes(),
                    ];
                });

                if (is_array($payload) && !empty($payload['unit'])) {
                    $unit = new UnitSppg();
                    $unit->setRawAttributes($payload['unit'], true);
                    $unit->exists = true;

                    if (!empty($payload['kop']) && is_array($payload['kop'])) {
                        $kop = new SettingKopDokumen();
                        $kop->setRawAttributes($payload['kop'], true);
                        $kop->exists = true;
                        $unit->setRelation('settingKopDokumen', $kop);
                    } else {
                        $unit->setRelation('settingKopDokumen', null);
                    }

                    if (!empty($payload['user']) && is_array($payload['user'])) {
                        $owner = new self();
                        $owner->setRawAttributes($payload['user'], true);
                        $owner->exists = true;
                        $unit->setRelation('user', $owner);
                    } else {
                        $unit->setRelation('user', null);
                    }

                    self::$unitContextMemory[$memKey] = $unit;
                }
            }
        }

        if (!$unit) {
            $unit = $this->ownedUnitSppg()->with(['settingKopDokumen', 'user'])->first();
            if ($unit) {
                self::$unitContextMemory["{$sig}:{$unit->id}"] = $unit;
            }
        }

        if ($unit) {
            $this->setRelation('unitSppg', $unit);
        }

        return $unit;
    }
}
