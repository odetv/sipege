<?php

namespace Tests\Feature;

use App\Models\MutasiKeamanan;
use App\Models\PengaturanApi;
use App\Models\PengaturanLayanan;
use App\Models\Petugas;
use App\Models\TenantFile;
use App\Models\UnitSppg;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Tests\TestCase;

class SecurityAuthAndAdminHardeningTest extends TestCase
{
    use RefreshDatabase;

    private function createUserWithUnit(string $role = User::ROLE_ADMINISTRATOR, array $userOverrides = []): array
    {
        $user = User::factory()->create(array_merge([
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

        $unit = UnitSppg::create([
            'user_id' => $user->id,
            'id_sppg' => strtoupper(Str::random(8)),
            'kode_sppg' => '51.08.05.' . random_int(1000, 9999),
            'nama' => 'SPPG Security ' . $user->id,
            'status' => 'Operasional',
            'provinsi' => 'Bali',
            'kabupaten' => 'Buleleng',
            'kecamatan' => 'Sukasada',
            'desa_kelurahan' => 'Tegallinggah',
            'latitude' => -8.15,
            'longitude' => 115.09,
            'kode_pos' => '81161',
            'alamat_lengkap' => 'Jl. Keamanan No. ' . $user->id,
        ]);

        $user->forceFill(['unit_sppg_id' => $unit->id])->save();

        return [$user->fresh(), $unit];
    }

    public function test_paket_langganan_settings_are_restricted_to_superadmin_only(): void
    {
        [$tenantAdmin] = $this->createUserWithUnit(User::ROLE_ADMINISTRATOR);
        [$superAdmin] = $this->createUserWithUnit(User::ROLE_SUPERADMIN);

        $this->actingAs($tenantAdmin)
            ->get(route('admin.pengaturan.paket-langganan.index'))
            ->assertRedirect(route('dashboard'));

        $this->actingAs($tenantAdmin)
            ->getJson(route('admin.pengaturan.paket-langganan.index'))
            ->assertStatus(403);

        $this->actingAs($tenantAdmin)
            ->putJson(route('admin.pengaturan.paket-langganan.update'), ['packages' => []])
            ->assertStatus(403);

        $this->actingAs($tenantAdmin)
            ->postJson(route('admin.pengaturan.paket-langganan.reset'))
            ->assertStatus(403);

        $this->actingAs($tenantAdmin)
            ->getJson(route('admin.pengaturan.paket-langganan.export'))
            ->assertStatus(403);

        $this->actingAs($superAdmin)
            ->get(route('admin.pengaturan.paket-langganan.index'))
            ->assertStatus(200);
    }

    public function test_tenant_admin_cannot_approve_billing_escalate_roles_or_modify_other_tenants(): void
    {
        [$adminA, $unitA] = $this->createUserWithUnit(User::ROLE_ADMINISTRATOR);
        [$adminB, $unitB] = $this->createUserWithUnit(User::ROLE_ADMINISTRATOR);

        $staffA = User::factory()->create(['unit_sppg_id' => $unitA->id]);
        $staffA->forceFill([
            'role' => User::ROLE_MEMBER,
            'is_active' => true,
            'status_pembayaran' => 'menunggu_pembayaran',
            'email_verified_at' => null,
        ])->save();

        $staffB = User::factory()->create(['unit_sppg_id' => $unitB->id]);
        $staffB->forceFill([
            'role' => User::ROLE_MEMBER,
            'is_active' => true,
            'status_pembayaran' => 'lunas',
        ])->save();

        // Tenant admin cannot approve/reject subscriptions or manually verify emails
        $this->actingAs($adminA)
            ->post(route('admin.pengguna.approve-subscription', $staffA->id))
            ->assertStatus(403);

        $this->actingAs($adminA)
            ->post(route('admin.pengguna.reject-subscription', $staffA->id))
            ->assertStatus(403);

        $this->actingAs($adminA)
            ->post(route('admin.pengguna.verify-email', $staffA->id))
            ->assertStatus(403);

        // Tenant admin cannot escalate role to administrator/superadmin or change billing fields
        $originalEnd = $staffA->tgl_berakhir_langganan?->toDateString();
        $this->actingAs($adminA)
            ->putJson(route('admin.pengguna.update-role', $staffA->id), [
                'role' => 'administrator',
                'status_pembayaran' => 'lunas',
                'paket_langganan' => 'pro',
                'tgl_berakhir_langganan' => now()->addYears(5)->toDateString(),
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('role');

        $this->assertSame(User::ROLE_MEMBER, $staffA->fresh()->role);
        $this->assertSame('menunggu_pembayaran', $staffA->fresh()->status_pembayaran);
        $this->assertSame($originalEnd, $staffA->fresh()->tgl_berakhir_langganan?->toDateString());

        // Tenant admin cannot modify user in Tenant B or another administrator
        $this->actingAs($adminA)
            ->put(route('admin.pengguna.update-role', $staffB->id), ['role' => 'staf_gizi'])
            ->assertStatus(403);

        $this->actingAs($adminA)
            ->patch(route('admin.pengguna.toggle-status', $adminB->id))
            ->assertStatus(403);

        $this->actingAs($adminA)
            ->delete(route('admin.pengguna.destroy', $staffB->id))
            ->assertStatus(403);

        // Tenant admin CAN update allowed staff role in same unit without altering billing
        $this->actingAs($adminA)
            ->put(route('admin.pengguna.update-role', $staffA->id), ['role' => 'staf_gizi'])
            ->assertRedirect();

        $this->assertSame(User::ROLE_STAF_GIZI, $staffA->fresh()->role);
        $this->assertSame('menunggu_pembayaran', $staffA->fresh()->status_pembayaran);
    }

    public function test_superadmin_subscription_approval_requires_proof_for_paid_plan_and_prevents_double_trial(): void
    {
        [$superAdmin] = $this->createUserWithUnit(User::ROLE_SUPERADMIN);

        $guestPaidNoProof = User::factory()->create([
            'paket_langganan' => User::PAKET_BASIC,
            'siklus_langganan' => User::SIKLUS_BULANAN,
            'bukti_pembayaran' => null,
        ]);
        $guestPaidNoProof->forceFill([
            'role' => User::ROLE_GUEST,
            'status_pembayaran' => 'menunggu_pembayaran',
            'is_active' => true,
        ])->save();

        // Missing bukti_pembayaran on paid plan must be rejected
        $this->actingAs($superAdmin)
            ->post(route('admin.pengguna.approve-subscription', $guestPaidNoProof->id))
            ->assertSessionHas('error');
        $this->assertSame('menunggu_pembayaran', $guestPaidNoProof->fresh()->status_pembayaran);

        // Valid proof allows approval
        $proofFile = TenantFile::create([
            'unit_sppg_id' => null,
            'uploaded_by' => $guestPaidNoProof->id,
            'disk' => 'tenant_private',
            'path' => 'bukti/test.png',
            'original_name' => 'bukti.png',
            'extension' => 'png',
            'mime_type' => 'image/png',
            'size_bytes' => 1024,
            'category' => 'bukti_pembayaran_langganan',
            'visibility' => 'private',
        ]);
        $guestPaidNoProof->update(['bukti_pembayaran' => $proofFile->uuid]);

        $this->actingAs($superAdmin)
            ->post(route('admin.pengguna.approve-subscription', $guestPaidNoProof->id))
            ->assertSessionHas('success');

        $guestPaidNoProof->refresh();
        $this->assertSame('lunas', $guestPaidNoProof->status_pembayaran);
        $this->assertSame(User::ROLE_MEMBER, $guestPaidNoProof->role);

        // Trial already used cannot be re-approved on free package
        $repeatTrialUser = User::factory()->create([
            'paket_langganan' => User::PAKET_FREE,
            'has_used_trial' => true,
        ]);
        $repeatTrialUser->forceFill([
            'role' => User::ROLE_GUEST,
            'status_pembayaran' => 'menunggu_pembayaran',
            'is_active' => true,
        ])->save();

        $this->actingAs($superAdmin)
            ->post(route('admin.pengguna.approve-subscription', $repeatTrialUser->id))
            ->assertSessionHas('error');
        $this->assertSame('menunggu_pembayaran', $repeatTrialUser->fresh()->status_pembayaran);
    }

    public function test_administrator_without_unit_cannot_access_operational_routes_and_cannot_reonboard(): void
    {
        $orphanAdmin = User::factory()->create([
            'unit_sppg_id' => null,
            'status_onboarding' => 'selesai',
            'paket_langganan' => User::PAKET_PRO,
            'tgl_berakhir_langganan' => now()->addMonth(),
        ]);
        $orphanAdmin->forceFill([
            'role' => User::ROLE_ADMINISTRATOR,
            'status_pembayaran' => 'lunas',
            'email_verified_at' => now(),
            'is_active' => true,
        ])->save();

        $this->actingAs($orphanAdmin)
            ->get(route('dashboard'))
            ->assertRedirect(route('onboarding.index'));

        // User who already completed onboarding and owns a unit cannot re-submit onboarding
        [$completedAdmin, $unit] = $this->createUserWithUnit(User::ROLE_ADMINISTRATOR);
        $this->actingAs($completedAdmin)
            ->get(route('onboarding.index'))
            ->assertRedirect(route('dashboard'));

        $this->actingAs($completedAdmin)
            ->post(route('onboarding.store'), [
                'nama' => 'Rogue Unit',
            ])
            ->assertRedirect(route('dashboard'));

        $this->assertSame($unit->id, $completedAdmin->fresh()->unit_sppg_id);
        $this->assertSame(1, UnitSppg::where('user_id', $completedAdmin->id)->count());
    }

    public function test_staff_invitation_assigns_scoped_role_and_enforces_token_expiration(): void
    {
        Notification::fake();

        [$admin, $unit] = $this->createUserWithUnit(User::ROLE_ADMINISTRATOR);

        $petugasGizi = Petugas::create([
            'unit_sppg_id' => $unit->id,
            'nik' => fake()->numerify('################'),
            'nama' => 'Ahli Gizi Uji',
            'jenis_kelamin' => 'L',
            'tempat_lahir' => 'Denpasar',
            'tanggal_lahir' => '1995-01-01',
            'alamat' => 'Jl. Pengujian',
            'no_telp' => '6285111222333',
            'email' => 'gizi.uji@sipege.test',
            'jabatan' => Petugas::JABATAN_PENGAWAS_GIZI,
            'jam_kerja' => '08:00 - 16:00',
            'status' => 'Aktif',
        ]);

        $this->actingAs($admin)
            ->post(route('petugas.create-account', $petugasGizi))
            ->assertRedirect();

        $invitedUser = User::where('email', 'gizi.uji@sipege.test')->firstOrFail();
        $this->assertSame(User::ROLE_STAF_GIZI, $invitedUser->role);
        $this->assertTrue($invitedUser->pending_password_setup);
        $this->assertNotNull($invitedUser->password_setup_token);
        $this->assertNotNull($invitedUser->password_setup_expires_at);

        // Expired setup token must fail
        $plainToken = Str::random(64);
        $invitedUser->forceFill([
            'password_setup_token' => hash('sha256', $plainToken),
            'password_setup_expires_at' => now()->subMinute(),
            'pending_password_setup' => true,
        ])->save();

        $signedExpired = URL::temporarySignedRoute('staff.password.setup', now()->addHour(), [
            'user' => $invitedUser->id,
            'token' => $plainToken,
        ]);

        $this->get($signedExpired)
            ->assertStatus(200)
            ->assertInertia(fn ($page) => $page
                ->where('isValid', false)
                ->where('account', null)
            );

        $this->post($signedExpired, [
            'token' => $plainToken,
            'password' => 'SangatAman!123',
            'password_confirmation' => 'SangatAman!123',
        ])->assertSessionHasErrors('token');

        // Valid unexpired token succeeds and clears setup state
        $invitedUser->forceFill([
            'password_setup_expires_at' => now()->addHours(24),
        ])->save();

        $this->post($signedExpired, [
            'token' => $plainToken,
            'password' => 'SangatAman!123',
            'password_confirmation' => 'SangatAman!123',
        ])->assertRedirect(route('dashboard'));

        $invitedUser->refresh();
        $this->assertFalse((bool) $invitedUser->pending_password_setup);
        $this->assertNull($invitedUser->password_setup_token);
        $this->assertNull($invitedUser->password_setup_expires_at);
        $this->assertTrue(Hash::check('SangatAman!123', $invitedUser->password));
    }

    public function test_pending_subscription_user_cannot_switch_package_or_claim_free_while_awaiting_approval(): void
    {
        $user = User::factory()->create([
            'paket_langganan' => User::PAKET_PRO,
            'siklus_langganan' => User::SIKLUS_BULANAN,
        ]);
        $user->forceFill([
            'role' => User::ROLE_GUEST,
            'status_pembayaran' => 'menunggu_pembayaran',
            'is_active' => true,
        ])->save();

        $this->actingAs($user)
            ->post(route('paket-langganan.update-paket'), [
                'paket_langganan' => User::PAKET_BASIC,
                'siklus_langganan' => User::SIKLUS_BULANAN,
            ])
            ->assertSessionHas('error');

        $this->actingAs($user)
            ->post(route('paket-langganan.ajukan-free'))
            ->assertSessionHas('error');

        $this->assertSame(User::PAKET_PRO, $user->fresh()->paket_langganan);
        $this->assertSame('menunggu_pembayaran', $user->fresh()->status_pembayaran);
    }

    public function test_security_headers_are_attached_and_sensitive_model_fields_are_hidden(): void
    {
        $response = $this->get('/login');
        $response->assertStatus(200)
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');

        $csp = (string) $response->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("frame-ancestors 'self'", $csp);

        [, $unit] = $this->createUserWithUnit();
        $unit->forceFill([
            'token_keamanan' => 'secret_sec_token',
            'token_monitoring' => 'secret_mon_token',
            'token_penerimaan' => 'secret_pen_token',
        ])->save();

        $unitArr = $unit->fresh()->toArray();
        $this->assertArrayNotHasKey('token_keamanan', $unitArr);
        $this->assertArrayNotHasKey('token_monitoring', $unitArr);
        $this->assertArrayNotHasKey('token_penerimaan', $unitArr);

        $apiCfg = PengaturanApi::create([
            'unit_sppg_id' => $unit->id,
            'provider' => 'gemini',
            'api_key' => 'AIzaSecretUnitKey',
            'model' => 'auto',
            'is_active' => true,
        ]);
        $this->assertArrayNotHasKey('api_key', $apiCfg->toArray());

        $layanan = PengaturanLayanan::create([
            'kategori' => 'mail',
            'driver' => 'smtp',
            'konfigurasi' => ['password' => 'topsecret'],
            'is_active' => true,
        ]);
        $this->assertArrayNotHasKey('konfigurasi', $layanan->toArray());

        $mutasi = new MutasiKeamanan([
            'unit_sppg_id' => $unit->id,
            'snapshot_petugas' => ['nik' => '1234567890123456'],
        ]);
        $this->assertArrayNotHasKey('snapshot_petugas', $mutasi->toArray());
    }
}
