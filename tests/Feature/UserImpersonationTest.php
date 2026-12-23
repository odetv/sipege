<?php

namespace Tests\Feature;

use App\Models\UnitSppg;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class UserImpersonationTest extends TestCase
{
    use RefreshDatabase;

    private function createUserWithUnit(string $role = User::ROLE_MEMBER, array $userOverrides = []): array
    {
        $user = $this->userFactory()->create(array_merge([
            'status_onboarding' => 'selesai',
            'paket_langganan' => User::PAKET_PRO,
            'tgl_pembayaran' => now()->subDay(),
            'tgl_berakhir_langganan' => now()->addMonth(),
        ], $userOverrides));

        $user->forceFill([
            'role' => $role,
            'is_active' => $userOverrides['is_active'] ?? true,
            'email_verified_at' => array_key_exists('email_verified_at', $userOverrides)
                ? $userOverrides['email_verified_at']
                : now(),
            'status_pembayaran' => $userOverrides['status_pembayaran'] ?? 'lunas',
        ])->save();

        if ($role === User::ROLE_SUPERADMIN) {
            return [$user->fresh(), null];
        }

        $unit = UnitSppg::create([
            'user_id' => $user->id,
            'id_sppg' => strtoupper(Str::random(8)),
            'kode_sppg' => '51.08.05.' . random_int(1000, 9999),
            'nama' => 'SPPG Impersonasi ' . $user->id,
            'status' => 'Operasional',
            'provinsi' => 'Bali',
            'kabupaten' => 'Buleleng',
            'kecamatan' => 'Sukasada',
            'desa_kelurahan' => 'Tegallinggah',
            'latitude' => -8.15,
            'longitude' => 115.09,
            'kode_pos' => '81161',
            'alamat_lengkap' => 'Jl. Pengujian No. ' . $user->id,
        ]);

        $user->forceFill(['unit_sppg_id' => $unit->id])->save();

        return [$user->fresh(), $unit];
    }

    public function test_superadmin_can_impersonate_member_and_return_to_superadmin(): void
    {
        [$superAdmin] = $this->createUserWithUnit(User::ROLE_SUPERADMIN);
        [$member, $unit] = $this->createUserWithUnit(User::ROLE_MEMBER, [
            'jabatan' => 'Pengawas Gizi',
        ]);

        $response = $this->actingAs($superAdmin)
            ->post(route('admin.pengguna.impersonate', $member->id));

        $response->assertRedirect(route('dashboard', absolute: false));
        $this->assertAuthenticatedAs($member);
        $this->assertEquals($superAdmin->id, session('impersonator_id'));

        $dashboardResponse = $this->get(route('dashboard'));
        $dashboardResponse->assertStatus(200);
        $dashboardResponse->assertInertia(fn ($page) => $page
            ->where('auth.user.id', $member->id)
            ->where('auth.isSuperAdmin', false)
            ->where('unitSppg.id', $unit->id)
            ->where('impersonation.active', true)
            ->where('impersonation.impersonator_id', $superAdmin->id)
            ->where('impersonation.target_email', $member->email)
        );

        // Nested impersonation saat sedang meninjau akun harus ditolak
        [$otherMember] = $this->createUserWithUnit(User::ROLE_MEMBER);
        $this->post(route('admin.pengguna.impersonate', $otherMember->id))
            ->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($member);

        // Keluar dari mode tinjau akun kembali ke Superadmin
        $leaveResponse = $this->post(route('impersonate.leave'));
        $leaveResponse->assertRedirect(route('admin.pengguna.index', [], false));
        $this->assertAuthenticatedAs($superAdmin);
        $this->assertNull(session('impersonator_id'));
    }

    public function test_superadmin_can_impersonate_inactive_or_guest_user_and_leave_cleanly(): void
    {
        [$superAdmin] = $this->createUserWithUnit(User::ROLE_SUPERADMIN);
        [$inactiveMember] = $this->createUserWithUnit(User::ROLE_MEMBER, [
            'is_active' => false,
            'alasan_nonaktif' => 'Dihentikan sementara',
        ]);

        $this->actingAs($superAdmin)
            ->post(route('admin.pengguna.impersonate', $inactiveMember->id))
            ->assertRedirect(route('dashboard', absolute: false));

        $this->assertAuthenticatedAs($inactiveMember);

        // Mengakses dashboard saat akun target nonaktif diarahkan ke halaman akun dinonaktifkan
        $this->get(route('dashboard'))
            ->assertRedirect(route('account.deactivated'));

        // Pastikan tombol Kembali ke Superadmin tetap dapat keluar meski target nonaktif
        $this->post(route('impersonate.leave'))
            ->assertRedirect(route('admin.pengguna.index', [], false));
        $this->assertAuthenticatedAs($superAdmin);
    }

    public function test_non_superadmin_cannot_impersonate_anyone(): void
    {
        [$tenantAdmin] = $this->createUserWithUnit(User::ROLE_ADMINISTRATOR);
        [$member] = $this->createUserWithUnit(User::ROLE_MEMBER);
        [$guest] = $this->createUserWithUnit(User::ROLE_GUEST);

        $this->actingAs($tenantAdmin)
            ->postJson(route('admin.pengguna.impersonate', $member->id))
            ->assertStatus(403);

        $this->actingAs($member)
            ->postJson(route('admin.pengguna.impersonate', $tenantAdmin->id))
            ->assertStatus(403);

        $this->actingAs($guest)
            ->postJson(route('admin.pengguna.impersonate', $member->id))
            ->assertStatus(403);
    }

    public function test_superadmin_cannot_impersonate_self_or_other_superadmin(): void
    {
        [$superAdmin1] = $this->createUserWithUnit(User::ROLE_SUPERADMIN);
        [$superAdmin2] = $this->createUserWithUnit(User::ROLE_SUPERADMIN);

        $this->actingAs($superAdmin1)
            ->from(route('admin.pengguna.index'))
            ->post(route('admin.pengguna.impersonate', $superAdmin1->id))
            ->assertRedirect(route('admin.pengguna.index'))
            ->assertSessionHas('error');
        $this->assertAuthenticatedAs($superAdmin1);

        $this->actingAs($superAdmin1)
            ->from(route('admin.pengguna.index'))
            ->post(route('admin.pengguna.impersonate', $superAdmin2->id))
            ->assertRedirect(route('admin.pengguna.index'))
            ->assertSessionHas('error');
        $this->assertAuthenticatedAs($superAdmin1);
    }

    public function test_tampered_impersonator_session_cannot_escalate_privileges(): void
    {
        [$regularUser] = $this->createUserWithUnit(User::ROLE_MEMBER);
        [$otherMember] = $this->createUserWithUnit(User::ROLE_MEMBER);

        // Jika session impersonator_id disetel ke user non-superadmin, Inertia harus membersihkannya & leave harus logout
        $response = $this->actingAs($regularUser)
            ->withSession(['impersonator_id' => $otherMember->id])
            ->get(route('dashboard'));

        $response->assertStatus(200);
        $response->assertInertia(fn ($page) => $page->where('impersonation', null));

        $leave = $this->actingAs($regularUser)
            ->withSession(['impersonator_id' => $otherMember->id])
            ->post(route('impersonate.leave'));

        $leave->assertRedirect(route('login', absolute: false));
        $this->assertGuest();
    }
}
