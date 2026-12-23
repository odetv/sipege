<?php

namespace Tests\Support;

use App\Models\UnitSppg;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Helper khusus pengujian (pengganti UserFactory) agar test tidak bergantung pada database/factories.
 */
class UserTestBuilder
{
    protected static ?string $cachedPassword = null;

    /** @var array<string, mixed> */
    private array $attributes = [];

    private bool $createUnit = false;

    public function __construct()
    {
        static $counter = 1;
        $seq = $counter++;

        $this->attributes = [
            'nik' => str_pad((string) (5108050000000000 + $seq), 16, '0', STR_PAD_LEFT),
            'nip' => str_pad((string) (199001012025010000 + $seq), 18, '0', STR_PAD_LEFT),
            'nama' => fake()->name(),
            'gelar_depan' => 'Dr.',
            'gelar_belakang' => 'S.T., M.Kom.',
            'agama' => 'Islam',
            'jenis_kelamin' => 'L',
            'tempat_lahir' => 'Denpasar',
            'tanggal_lahir' => '1990-05-15',
            'jenjang_pendidikan' => 'S-I',
            'bidang_pendidikan' => 'Teknik Informatika',
            'status_kawin' => 'Menikah',
            'provinsi_ktp' => 'Bali',
            'kabupaten_ktp' => 'Buleleng',
            'kecamatan_ktp' => 'Sukasada',
            'desa_kelurahan_ktp' => 'Tegallinggah',
            'kode_pos_ktp' => '81161',
            'alamat_lengkap_ktp' => 'Banjar Dinas Tegallinggah, RT/RW 001/002',
            'provinsi_domisili' => 'Bali',
            'kabupaten_domisili' => 'Buleleng',
            'kecamatan_domisili' => 'Sukasada',
            'desa_kelurahan_domisili' => 'Tegallinggah',
            'kode_pos_domisili' => '81161',
            'alamat_lengkap_domisili' => 'Banjar Dinas Tegallinggah, RT/RW 001/002',
            'latitude_domisili' => -8.1568224,
            'longitude_domisili' => 115.0972345,
            'telepon' => '6285123456789',
            'email' => "user{$seq}_" . Str::lower(Str::random(6)) . '@example.test',
            'email_verified_at' => now(),
            'password' => static::$cachedPassword ??= Hash::make('password'),
            'photo' => null,
            'role' => User::ROLE_ADMINISTRATOR,
            'jabatan' => null,
            'unit_sppg_id' => null,
            'status_onboarding' => 'selesai',
            'paket_langganan' => User::PAKET_PRO,
            'status_pembayaran' => 'lunas',
            'tgl_pembayaran' => now()->subDay(),
            'tgl_berakhir_langganan' => now()->addMonth(),
            'is_active' => true,
            'remember_token' => Str::random(10),
        ];
    }

    public function superadmin(): self
    {
        $this->attributes = array_merge(
            $this->attributes,
            User::superadminClearedAttributes(),
            [
                'role' => User::ROLE_SUPERADMIN,
                'status_onboarding' => 'selesai',
                'is_active' => true,
                'email_verified_at' => now(),
            ]
        );

        return $this;
    }

    public function member(string $jabatan = 'Admin'): self
    {
        $this->attributes = array_merge($this->attributes, [
            'role' => User::ROLE_MEMBER,
            'jabatan' => $jabatan,
            'status_onboarding' => 'selesai',
            'status_pembayaran' => 'lunas',
            'paket_langganan' => User::PAKET_PRO,
            'tgl_pembayaran' => now()->subDay(),
            'tgl_berakhir_langganan' => now()->addMonth(),
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        return $this;
    }

    public function guest(): self
    {
        $this->attributes = array_merge($this->attributes, [
            'role' => User::ROLE_GUEST,
            'jabatan' => null,
            'unit_sppg_id' => null,
            'status_onboarding' => 'belum_mulai',
            'status_pembayaran' => 'belum_bayar',
            'tgl_pembayaran' => null,
            'tgl_berakhir_langganan' => null,
            'is_active' => true,
        ]);

        return $this;
    }

    public function unverified(): self
    {
        $this->attributes['email_verified_at'] = null;

        return $this;
    }

    public function withUnit(): self
    {
        $this->createUnit = true;

        return $this;
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    public function create(array $overrides = []): User
    {
        $user = (new User())->forceFill(array_merge($this->attributes, $overrides));
        $user->save();

        if ($this->createUnit) {
            if ($user->isSuperAdmin()) {
                if ($user->unit_sppg_id !== null) {
                    $user->forceFill(['unit_sppg_id' => null])->save();
                }
            } elseif (!$user->unit_sppg_id) {
                $unit = UnitSppg::create([
                    'user_id' => $user->id,
                    'id_sppg' => strtoupper(Str::random(8)),
                    'kode_sppg' => '51.08.05.' . random_int(1000, 9999),
                    'nama' => 'SPPG Unit ' . $user->id,
                    'status' => 'Operasional',
                    'provinsi' => 'Bali',
                    'kabupaten' => 'Buleleng',
                    'kecamatan' => 'Sukasada',
                    'desa_kelurahan' => 'Tegallinggah',
                    'latitude' => -8.15,
                    'longitude' => 115.09,
                    'kode_pos' => '81161',
                    'alamat_lengkap' => 'Jl. Pengujian SPPG',
                ]);
                $user->forceFill(array_filter([
                    'unit_sppg_id' => $unit->id,
                    'jabatan' => ($user->role === User::ROLE_ADMINISTRATOR && empty($user->jabatan)) ? 'Kepala SPPG' : $user->jabatan,
                ], fn ($v) => $v !== null))->save();
            }
        }

        return $user->fresh();
    }
}
