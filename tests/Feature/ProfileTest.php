<?php

namespace Tests\Feature;

use App\Models\TenantFile;
use App\Models\UnitSppg;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_is_displayed_for_completed_user(): void
    {
        $user = $this->userFactory()->withUnit()->create();

        $response = $this
            ->actingAs($user)
            ->get('/dashboard');

        $response->assertOk();
    }

    public function test_user_profile_can_be_updated_without_changing_email_or_role(): void
    {
        $user = $this->userFactory()->withUnit()->create();
        $originalEmail = $user->email;

        $response = $this
            ->actingAs($user)
            ->put(route('dashboard.user.update'), [
                'nik' => '5108052607029999',
                'nip' => '199005152020011001',
                'nama' => 'Kepala Unit Uji',
                'gelar_depan' => 'Dr.',
                'gelar_belakang' => 'M.Kom.',
                'agama' => 'Islam',
                'jenis_kelamin' => 'L',
                'tempat_lahir' => 'Singaraja',
                'tanggal_lahir' => '1990-05-15',
                'jenjang_pendidikan' => 'S-II',
                'bidang_pendidikan' => 'Ilmu Komputer',
                'status_kawin' => 'Menikah',
                'provinsi_ktp' => 'Bali',
                'kabupaten_ktp' => 'Buleleng',
                'kecamatan_ktp' => 'Sukasada',
                'desa_kelurahan_ktp' => 'Tegallinggah',
                'kode_pos_ktp' => '81161',
                'alamat_lengkap_ktp' => 'Jl. Pengujian No. 1',
                'provinsi_domisili' => 'Bali',
                'kabupaten_domisili' => 'Buleleng',
                'kecamatan_domisili' => 'Sukasada',
                'desa_kelurahan_domisili' => 'Tegallinggah',
                'kode_pos_domisili' => '81161',
                'alamat_lengkap_domisili' => 'Jl. Pengujian No. 1',
                'latitude_domisili' => -8.1568,
                'longitude_domisili' => 115.0972,
                'telepon' => '6285123456780',
                'email' => 'hijack@evil.test',
                'role' => 'superadmin',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('dashboard', ['tab' => 'profile']));

        $user->refresh();

        $this->assertSame('Kepala Unit Uji', $user->nama);
        $this->assertSame($originalEmail, $user->email);
        $this->assertSame(User::ROLE_ADMINISTRATOR, $user->role);
        $this->assertNotNull($user->email_verified_at);
    }

    public function test_profile_displays_subscription_details_for_non_superadmin_and_hides_for_superadmin(): void
    {
        $admin = $this->userFactory()->withUnit()->create([
            'paket_langganan' => User::PAKET_PRO,
            'siklus_langganan' => User::SIKLUS_TAHUNAN,
            'nominal_langganan' => 3500000,
            'tgl_pembayaran' => now()->subDays(5),
            'tgl_berakhir_langganan' => now()->addDays(360),
        ]);
        $admin->forceFill([
            'role' => User::ROLE_ADMINISTRATOR,
            'status_pembayaran' => 'lunas',
            'email_verified_at' => now(),
        ])->save();

        $adminResponse = $this->actingAs($admin)->get(route('profile.index'));
        $adminResponse->assertOk();
        $adminProps = $adminResponse->viewData('page')['props'];

        $this->assertNotNull($adminProps['subscription']);
        $this->assertSame('pro', $adminProps['auth']['paket']);
        $this->assertSame('pro', $adminProps['subscription']['paket_kode']);
        $this->assertSame(15, $adminProps['subscription']['paket_feature_matrix']['included_count']);
        $this->assertSame('tahunan', $adminProps['subscription']['siklus_kode']);
        $this->assertTrue($adminProps['subscription']['is_subscription_active']);
        $this->assertFalse($adminProps['subscription']['is_expired']);
        $this->assertFalse($adminProps['subscription']['inherited_from_owner']);
        $this->assertTrue($adminProps['subscription']['can_manage_subscription']);
        $this->assertSame('/paket-langganan/perpanjang', $adminProps['subscription']['extend_url']);
        $this->assertSame(360, $adminProps['subscription']['sisa_hari']);

        $superAdmin = $this->userFactory()->superadmin()->create();
        $superResponse = $this->actingAs($superAdmin)->get(route('profile.index'));
        $superResponse->assertOk();
        $superProps = $superResponse->viewData('page')['props'];

        $this->assertNull($superProps['auth']['paket']);
        $this->assertNull($superProps['subscription']);
    }

    public function test_profile_subscription_inherits_unit_owner_when_staff_dates_are_null(): void
    {
        $owner = $this->userFactory()->withUnit()->create([
            'nama' => 'Pemilik SPPG Utama',
            'gelar_depan' => null,
            'gelar_belakang' => null,
            'paket_langganan' => User::PAKET_STANDART,
            'siklus_langganan' => User::SIKLUS_BULANAN,
            'nominal_langganan' => 200000,
            'tgl_pembayaran' => now()->subDays(2),
            'tgl_berakhir_langganan' => now()->addDays(28),
        ]);
        $owner->forceFill([
            'role' => User::ROLE_ADMINISTRATOR,
            'status_pembayaran' => 'lunas',
            'email_verified_at' => now(),
        ])->save();

        $staff = $this->userFactory()->create([
            'unit_sppg_id' => $owner->unit_sppg_id,
            'status_onboarding' => 'selesai',
            'paket_langganan' => User::PAKET_BASIC,
            'tgl_pembayaran' => null,
            'tgl_berakhir_langganan' => null,
        ]);
        $staff->forceFill([
            'role' => User::ROLE_MEMBER,
            'status_pembayaran' => 'lunas',
            'email_verified_at' => now(),
        ])->save();

        $response = $this->actingAs($staff)->get(route('profile.index'));
        $response->assertOk();
        $sub = $response->viewData('page')['props']['subscription'];

        $this->assertNotNull($sub);
        $this->assertTrue($sub['inherited_from_owner']);
        $this->assertSame('standart', $sub['paket_kode']);
        $this->assertSame('Pemilik SPPG Utama', $sub['owner_nama']);
        $this->assertFalse($sub['can_manage_subscription']);
        $this->assertTrue($sub['is_subscription_active']);
    }

    public function test_paket_langganan_shows_validity_previews_and_renewal_stacks_active_expiry(): void
    {
        $currentExpiry = now()->addDays(15)->startOfSecond();
        $user = $this->userFactory()->withUnit()->create([
            'paket_langganan' => User::PAKET_BASIC,
            'siklus_langganan' => User::SIKLUS_BULANAN,
            'nominal_langganan' => 100000,
            'tgl_pembayaran' => now()->subDays(15),
            'tgl_berakhir_langganan' => $currentExpiry,
        ]);
        $user->forceFill([
            'role' => User::ROLE_ADMINISTRATOR,
            'status_pembayaran' => 'lunas',
            'email_verified_at' => now(),
        ])->save();

        // Without perpanjang route, active user still redirects cleanly to dashboard
        $this->actingAs($user)
            ->get(route('paket-langganan.index'))
            ->assertRedirect(route('dashboard'));

        // Legacy ?perpanjang=1 query canonically redirects to clean /paket-langganan/perpanjang path
        $this->actingAs($user)
            ->get(route('paket-langganan.index', ['perpanjang' => 1]))
            ->assertRedirect(route('paket-langganan.perpanjang'));

        // Guest user cannot access renewal endpoint and redirects cleanly to /paket-langganan
        $guestUser = $this->userFactory()->create();
        $guestUser->forceFill(['role' => User::ROLE_GUEST, 'status_pembayaran' => 'belum_bayar'])->save();
        $this->actingAs($guestUser)
            ->get(route('paket-langganan.perpanjang'))
            ->assertRedirect(route('paket-langganan.index'));

        // Accessing /paket-langganan/perpanjang shows validity previews anchored to current expiry
        $renewalRes = $this->actingAs($user)->get(route('paket-langganan.perpanjang'));
        $renewalRes->assertOk();
        $props = $renewalRes->viewData('page')['props'];

        $this->assertTrue($props['user']['is_renewal']);
        $this->assertArrayHasKey(User::SIKLUS_TRIAL_3_HARI, $props['validity_previews']);
        $this->assertArrayHasKey(User::SIKLUS_BULANAN, $props['validity_previews']);
        $this->assertArrayHasKey(User::SIKLUS_TAHUNAN, $props['validity_previews']);
        $this->assertTrue($props['validity_previews'][User::SIKLUS_BULANAN]['is_akumulasi']);
        $this->assertSame(
            \App\Support\WitaDateFormatter::dateTime($currentExpiry->copy()->addMonth()),
            $props['invoice']['masa_berlaku']['estimasi_berakhir_waktu']
        );
        $this->assertSame(15, $props['package_features']['free']['included_count']);
        $this->assertCount(0, $props['package_features']['free']['excluded']);
        $this->assertSame(7, $props['package_features']['basic']['included_count']);
        $this->assertCount(8, $props['package_features']['basic']['excluded']);
        $this->assertSame(12, $props['package_features']['standart']['included_count']);
        $this->assertCount(3, $props['package_features']['standart']['excluded']);
        $this->assertSame(15, $props['package_features']['pro']['included_count']);
        $this->assertCount(0, $props['package_features']['pro']['excluded']);

        // When superadmin approves renewal while active, expiry extends from current future date
        $proof = TenantFile::create([
            'unit_sppg_id' => $user->unit_sppg_id,
            'uploaded_by' => $user->id,
            'category' => 'bukti_pembayaran_langganan',
            'original_name' => 'bukti.png',
            'extension' => 'png',
            'mime_type' => 'image/png',
            'size_bytes' => 1024,
            'disk' => 'tenant_private',
            'path' => 'tenant/bukti.png',
            'visibility' => 'private',
        ]);

        $user->forceFill([
            'bukti_pembayaran' => $proof->uuid,
            'status_pembayaran' => 'menunggu_pembayaran',
        ])->save();

        $superAdmin = $this->userFactory()->superadmin()->create();
        $this->actingAs($superAdmin)
            ->post(route('admin.pengguna.approve-subscription', $user->id))
            ->assertRedirect()
            ->assertSessionHas('success');

        $user->refresh();
        $this->assertSame('lunas', $user->status_pembayaran);
        $this->assertSame(
            $currentExpiry->copy()->addMonth()->format('Y-m-d H:i:s'),
            $user->tgl_berakhir_langganan->format('Y-m-d H:i:s')
        );
    }

    public function test_renewal_mode_preserves_active_plan_rejects_trial_and_handles_reject_approve_cleanly(): void
    {
        \Illuminate\Support\Facades\Storage::fake('tenant_private');
        $startAt = now()->subDays(10)->startOfSecond();
        $currentExpiry = now()->addDays(355)->startOfSecond();

        $owner = $this->userFactory()->withUnit()->create([
            'paket_langganan' => User::PAKET_PRO,
            'siklus_langganan' => User::SIKLUS_TAHUNAN,
            'nominal_langganan' => 3500000,
            'tgl_pembayaran' => $startAt,
            'tgl_berakhir_langganan' => $currentExpiry,
        ]);
        $owner->forceFill([
            'role' => User::ROLE_ADMINISTRATOR,
            'status_pembayaran' => 'lunas',
            'email_verified_at' => now(),
        ])->save();

        // 1. Selecting a different tier during renewal does NOT mutate live active plan, and trial is rejected
        $this->actingAs($owner)
            ->post(route('paket-langganan.update-paket'), [
                'paket_langganan' => User::PAKET_FREE,
                'siklus_langganan' => User::SIKLUS_TRIAL_3_HARI,
            ])
            ->assertSessionHas('error');

        $this->actingAs($owner)->post(route('paket-langganan.ajukan-free'))->assertSessionHas('error');

        $this->actingAs($owner)
            ->post(route('paket-langganan.update-paket'), [
                'paket_langganan' => User::PAKET_STANDART,
                'siklus_langganan' => User::SIKLUS_TAHUNAN,
            ])
            ->assertSessionHas('success');

        $owner->refresh();
        $this->assertSame(User::PAKET_PRO, $owner->paket_langganan);
        $this->assertSame(3500000.0, (float) $owner->nominal_langganan);

        // Preview reflects Standart Tahunan renewal anchored on current expiry while active plan remains Pro
        $previewRes = $this->actingAs($owner)->get(route('paket-langganan.perpanjang'));
        $previewRes->assertOk();
        $pProps = $previewRes->viewData('page')['props'];
        $this->assertSame(User::PAKET_STANDART, $pProps['user']['paket_langganan']);
        $this->assertSame(User::PAKET_PRO, $pProps['user']['active_paket_langganan']);
        $this->assertSame(2000000, (int) $pProps['invoice']['total']);
        $this->assertSame(
            \App\Support\WitaDateFormatter::dateTime($currentExpiry),
            $pProps['invoice']['masa_berlaku']['estimasi_mulai_waktu']
        );

        // 2. Upload renewal proof -> live active Pro remains intact while awaiting review
        $img = \Illuminate\Http\UploadedFile::fake()->image('bukti.png', 200, 200);
        $this->actingAs($owner)
            ->post(route('paket-langganan.konfirmasi'), [
                'bukti_transfer' => $img,
                'paket_langganan' => User::PAKET_STANDART,
                'siklus_langganan' => User::SIKLUS_TAHUNAN,
                'catatan' => 'Perpanjangan Standart Tahunan',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $owner->refresh();
        $this->assertSame('menunggu_pembayaran', $owner->status_pembayaran);
        $this->assertSame(User::PAKET_PRO, $owner->paket_langganan);
        $this->assertTrue($owner->isSubscriptionActive());

        // 3. Superadmin rejects renewal -> active Pro subscription stays 'lunas' and keeps original expiry
        $superAdmin = $this->userFactory()->superadmin()->create();
        $this->actingAs($superAdmin)
            ->post(route('admin.pengguna.reject-subscription', $owner->id), ['alasan_penolakan' => 'Bukti buram'])
            ->assertRedirect()
            ->assertSessionHas('success');

        $owner->refresh();
        $this->assertSame('lunas', $owner->status_pembayaran);
        $this->assertSame(User::PAKET_PRO, $owner->paket_langganan);
        $this->assertSame($currentExpiry->format('Y-m-d H:i:s'), $owner->tgl_berakhir_langganan->format('Y-m-d H:i:s'));

        // 4. Resubmit Pro Tahunan renewal & approve -> preserves start date and stacks +1 year onto currentExpiry
        $img2 = \Illuminate\Http\UploadedFile::fake()->image('bukti2.png', 200, 200);
        $this->actingAs($owner)
            ->post(route('paket-langganan.konfirmasi'), [
                'bukti_transfer' => $img2,
                'paket_langganan' => User::PAKET_PRO,
                'siklus_langganan' => User::SIKLUS_TAHUNAN,
            ])
            ->assertRedirect();

        $this->actingAs($superAdmin)
            ->post(route('admin.pengguna.approve-subscription', $owner->id))
            ->assertRedirect()
            ->assertSessionHas('success');

        $owner->refresh();
        $this->assertSame('lunas', $owner->status_pembayaran);
        $this->assertSame($startAt->format('Y-m-d H:i:s'), $owner->tgl_pembayaran->format('Y-m-d H:i:s'));
        $this->assertSame($currentExpiry->copy()->addYear()->format('Y-m-d H:i:s'), $owner->tgl_berakhir_langganan->format('Y-m-d H:i:s'));
    }

    public function test_child_users_follow_parent_root_subscription_status_and_deactivation(): void
    {
        $owner = $this->userFactory()->withUnit()->create([
            'nama' => 'Kepala Induk Unit',
            'gelar_depan' => null,
            'gelar_belakang' => null,
            'paket_langganan' => User::PAKET_PRO,
            'siklus_langganan' => User::SIKLUS_TAHUNAN,
            'nominal_langganan' => 3500000,
            'tgl_pembayaran' => now()->subDays(2),
            'tgl_berakhir_langganan' => now()->addYear(),
        ]);
        $owner->forceFill([
            'role' => User::ROLE_ADMINISTRATOR,
            'status_pembayaran' => 'lunas',
            'email_verified_at' => now(),
            'is_active' => true,
        ])->save();

        // Child deliberately seeded with mismatched/stale dates & package to verify dynamic inheritance
        $child = $this->userFactory()->member('Pengawas Keuangan')->create([
            'unit_sppg_id' => $owner->unit_sppg_id,
            'paket_langganan' => User::PAKET_BASIC,
            'siklus_langganan' => User::SIKLUS_BULANAN,
            'nominal_langganan' => 0,
            'tgl_pembayaran' => now()->subMonths(2),
            'tgl_berakhir_langganan' => now()->addDays(20),
        ]);
        $child->forceFill([
            'status_pembayaran' => 'lunas',
            'email_verified_at' => now(),
            'is_active' => true,
        ])->save();

        // Profile summary must show parent's live package (Pro Tahunan)
        $profileRes = $this->actingAs($child)->get(route('profile.index'));
        $profileRes->assertOk();
        $sub = $profileRes->viewData('page')['props']['subscription'];
        $this->assertTrue($sub['inherited_from_owner']);
        $this->assertSame('pro', $sub['paket_kode']);
        $this->assertSame('tahunan', $sub['siklus_kode']);
        $this->assertFalse($sub['can_manage_subscription']);

        // Child cannot mutate package independently
        $this->actingAs($child)
            ->post(route('paket-langganan.update-paket'), [
                'paket_langganan' => User::PAKET_BASIC,
                'siklus_langganan' => User::SIKLUS_BULANAN,
            ])
            ->assertSessionHas('error');

        // When parent has a pending renewal, child shows parent's status in Pengguna table but does NOT duplicate pendingUsers queue
        $owner->forceFill(['status_pembayaran' => 'menunggu_pembayaran'])->save();

        $superAdmin = $this->userFactory()->superadmin()->create();
        $penggunaRes = $this->actingAs($superAdmin)->get(route('admin.pengguna.index'));
        $penggunaRes->assertOk();
        $penggunaRes->assertInertia(fn ($page) => $page
            ->component('Admin/Pengguna/Index')
            ->loadDeferredProps(function ($reload) use ($owner, $child) {
                $reload->where('pendingUsers', function ($pending) use ($owner, $child) {
                    $pendingIds = collect($pending)->pluck('id')->all();
                    $this->assertContains($owner->id, $pendingIds);
                    $this->assertNotContains($child->id, $pendingIds);
                    return true;
                })->where('users.data', function ($rows) use ($child) {
                    $childRow = collect($rows)->firstWhere('id', $child->id);
                    $this->assertNotNull($childRow);
                    $this->assertTrue($childRow['is_child_account']);
                    $this->assertSame('pro', $childRow['paket_langganan']);
                    $this->assertSame('tahunan', $childRow['siklus_langganan']);
                    $this->assertSame('menunggu_pembayaran', $childRow['status_pembayaran']);
                    $this->assertSame(0.0, (float) $childRow['nominal_langganan']);
                    return true;
                })->etc();
            })
        );

        // When parent expires, child must also follow parent expiry even if child's own column had future date
        $owner->forceFill([
            'status_pembayaran' => 'lunas',
            'tgl_berakhir_langganan' => now()->subDay(),
        ])->save();

        $this->assertFalse($child->fresh()->isSubscriptionActive());
        $this->actingAs($child->fresh())
            ->get(route('dashboard'))
            ->assertRedirect(route('subscription.expired'));

        // Restore expiry, then deactivate parent -> child must also follow deactivation
        $owner->forceFill(['tgl_berakhir_langganan' => now()->addMonth()])->save();
        $this->actingAs($superAdmin)
            ->patch(route('admin.pengguna.toggle-status', $owner->id), [
                'is_active' => false,
                'alasan_nonaktif' => 'Tunggakan induk',
            ])
            ->assertSessionHas('success');

        $this->assertFalse($child->fresh()->isActiveAccount());
        $this->actingAs($child->fresh())
            ->get(route('dashboard'))
            ->assertRedirect(route('account.deactivated'));
    }

    public function test_approve_subscription_supports_role_selection_and_role_defaults(): void
    {
        $superAdmin = $this->userFactory()->superadmin()->create();

        // 1. Guest with no role defaults to member if role is omitted, or uses selected role (administrator)
        $guestA = $this->userFactory()->guest()->create([
            'paket_langganan' => User::PAKET_FREE,
            'siklus_langganan' => User::SIKLUS_TRIAL_3_HARI,
            'status_pembayaran' => 'menunggu_pembayaran',
        ]);
        $this->actingAs($superAdmin)
            ->post(route('admin.pengguna.approve-subscription', $guestA->id))
            ->assertSessionHas('success');
        $this->assertSame(User::ROLE_MEMBER, $guestA->fresh()->role);

        $guestB = $this->userFactory()->guest()->create([
            'paket_langganan' => User::PAKET_FREE,
            'siklus_langganan' => User::SIKLUS_TRIAL_3_HARI,
            'status_pembayaran' => 'menunggu_pembayaran',
        ]);
        $this->actingAs($superAdmin)
            ->post(route('admin.pengguna.approve-subscription', $guestB->id), [
                'role' => User::ROLE_ADMINISTRATOR,
            ])
            ->assertSessionHas('success');
        $this->assertSame(User::ROLE_ADMINISTRATOR, $guestB->fresh()->role);

        // 2. Reject superadmin role escalation via approveSubscription
        $guestC = $this->userFactory()->guest()->create([
            'paket_langganan' => User::PAKET_FREE,
            'siklus_langganan' => User::SIKLUS_TRIAL_3_HARI,
            'status_pembayaran' => 'menunggu_pembayaran',
        ]);
        $this->actingAs($superAdmin)
            ->post(route('admin.pengguna.approve-subscription', $guestC->id), [
                'role' => User::ROLE_SUPERADMIN,
            ])
            ->assertSessionHasErrors('role');
        $this->assertSame(User::ROLE_GUEST, $guestC->fresh()->role);
    }

    public function test_route_paths_match_reorganized_sidebar_structure(): void
    {
        $this->assertSame('/dashboard', route('dashboard', [], false));
        $this->assertSame('/data-master/petugas', route('petugas.index', [], false));
        $this->assertSame('/data-master/kategori-kpm', route('penerima-manfaat.kategori-kpm.index', [], false));
        $this->assertSame('/data-master/daftar-kpm', route('penerima-manfaat.daftar-kpm', [], false));
        $this->assertSame('/data-master/supplier', route('supplier.index', [], false));
        $this->assertSame('/data-master/periode', route('periode.index', [], false));
        $this->assertSame('/data-master/kas-bank', route('kas-bank.index', [], false));

        $this->assertSame('/penerimaan', route('penerimaan.index', [], false));
        $this->assertSame('/gizi/database-pangan', route('gizi.database-pangan', [], false));
        $this->assertSame('/gizi/analisa-pm', route('gizi.analisa-pm', [], false));
        $this->assertSame('/gizi/rancang-menu/otomatis', route('gizi.rancang-menu-otomatis', [], false));
        $this->assertSame('/gizi/rancang-menu/manual', route('gizi.rancang-menu-manual', [], false));
        $this->assertSame('/gizi/daftar-menu', route('gizi.daftar-menu', [], false));
        $this->assertSame('/gizi/kalender-menu', route('gizi.kalender-menu', [], false));
        $this->assertSame('/gizi/resep-makanan', route('gizi.resep-makanan', [], false));

        $this->assertSame('/keuangan/persetujuan', route('keuangan.persetujuan', [], false));
        $this->assertSame('/keuangan/penyesuaian', route('keuangan.penyesuaian', [], false));
        $this->assertSame('/keuangan/rab', route('keuangan.rab', [], false));
        $this->assertSame('/keuangan/pembelanjaan/bahan-baku', route('keuangan.pembelanjaan.bahan-baku', [], false));
        $this->assertSame('/keuangan/pembelanjaan/operasional', route('keuangan.pembelanjaan.operasional', [], false));
        $this->assertSame('/keuangan/pembelanjaan/insentif-fasilitas', route('keuangan.pembelanjaan.insentif-fasilitas', [], false));
        $this->assertSame('/keuangan/transaksi', route('keuangan.transaksi', [], false));
        $this->assertSame('/label-kemasan', route('label.index', [], false));
        $this->assertSame('/keamanan', route('keamanan.index', [], false));

        $this->assertSame('/laporan-umum/harian', route('laporan.laporan-harian', [], false));
        $this->assertSame('/laporan-umum/mingguan', route('laporan.laporan-mingguan', [], false));
        $this->assertSame('/laporan-petugas/rekap-kehadiran', route('petugas.rekap-kehadiran', [], false));
        $this->assertSame('/laporan-petugas/rekap-bonus', route('petugas.rekap-bonus', [], false));
        $this->assertSame('/laporan-petugas/pembayaran-gaji', route('petugas.pembayaran-gaji', [], false));
        $this->assertSame('/laporan-pm/rekap-distribusi', route('penerima-manfaat.rekap-distribusi', [], false));
        $this->assertSame('/laporan-pm/pembayaran-insentif', route('penerima-manfaat.pembayaran-insentif', [], false));
        $this->assertSame('/laporan-residu', route('residu.index', [], false));

        $this->assertSame('/aset-digital', route('aset-digital.index', [], false));
        $this->assertSame('/surat', route('persuratan.index', [], false));
        $this->assertSame('/petunjuk', route('petunjuk.index', [], false));
        $this->assertSame('/cadangkan-pulihkan', route('cadangkan-pulihkan.index', [], false));

        $this->assertSame('/admin/kelola-sppg', route('admin.sppg.index', [], false));
        $this->assertSame('/admin/kelola-pengguna', route('admin.pengguna.index', [], false));
        $this->assertSame('/admin/paket-langganan', route('admin.pengaturan.paket-langganan.index', [], false));
        $this->assertSame('/admin/hak-akses', route('admin.pengaturan.hak-akses.index', [], false));
        $this->assertSame('/admin/layanan', route('admin.pengaturan.layanan.index', [], false));
        $this->assertSame('/admin/cadangkan-pulihkan', route('admin.pengaturan.cadangkan-pulihkan.index', [], false));
    }

    public function test_wita_date_formatter_standardizes_indonesian_dates_and_wita_times(): void
    {
        $this->assertSame('Asia/Makassar', config('app.timezone'));
        $this->assertSame('id', config('app.locale'));

        // UTC 2026-12-23 02:19:00 -> WITA (UTC+8) 2026-12-23 10:19:00
        $utcTime = \Carbon\Carbon::parse('2026-12-23 02:19:00', 'UTC');
        $this->assertSame('23 Des 2026', \App\Support\WitaDateFormatter::date($utcTime));
        $this->assertSame('23 Desember 2026', \App\Support\WitaDateFormatter::fullDate($utcTime));
        $this->assertSame('Rabu, 23 Desember 2026', \App\Support\WitaDateFormatter::dayDate($utcTime));
        $this->assertSame('23 Des 2026, 10:19 WITA', \App\Support\WitaDateFormatter::dateTime($utcTime));
        $this->assertSame('10:19 WITA', \App\Support\WitaDateFormatter::time($utcTime));

        // Indonesian short month abbreviations for May, August, October, December
        $this->assertSame('15 Mei 2026', \App\Support\WitaDateFormatter::date('2026-05-15'));
        $this->assertSame('17 Agt 2026', \App\Support\WitaDateFormatter::date('2026-08-17'));
        $this->assertSame('01 Okt 2026', \App\Support\WitaDateFormatter::date('2026-10-01'));
        $this->assertNull(\App\Support\WitaDateFormatter::dateTime(null));
    }

    public function test_admin_pengguna_index_orders_and_indents_unit_hierarchy_highest_to_lowest(): void
    {
        $superAdmin = $this->userFactory()->superadmin()->create();
        $owner = $this->userFactory()->withUnit()->create([
            'nama' => 'Kepala Unit',
            'jabatan' => 'Kepala SPPG',
            'created_at' => now()->subDays(5),
        ]);
        $owner->forceFill([
            'role' => User::ROLE_ADMINISTRATOR,
            'status_onboarding' => 'selesai',
            'status_pembayaran' => 'lunas',
            'tgl_berakhir_langganan' => now()->addMonth(),
        ])->save();

        // Create lowest-tier user NEWER than owner to prove hierarchy sort wins over created_at
        $chef = $this->userFactory()->create([
            'nama' => 'Staf Chef',
            'unit_sppg_id' => $owner->unit_sppg_id,
            'jabatan' => 'Chef',
            'created_at' => now()->subMinutes(5),
        ]);
        $chef->forceFill(['role' => User::ROLE_MEMBER, 'status_onboarding' => 'selesai'])->save();

        $koordinator = $this->userFactory()->create([
            'nama' => 'Staf Koordinator',
            'unit_sppg_id' => $owner->unit_sppg_id,
            'jabatan' => 'Koordinator Lapangan',
            'created_at' => now()->subDays(2),
        ]);
        $koordinator->forceFill(['role' => User::ROLE_MEMBER, 'status_onboarding' => 'selesai'])->save();

        $pengawas = $this->userFactory()->create([
            'nama' => 'Staf Pengawas',
            'unit_sppg_id' => $owner->unit_sppg_id,
            'jabatan' => 'Pengawas Keuangan',
            'created_at' => now()->subDays(4),
        ]);
        $pengawas->forceFill(['role' => User::ROLE_MEMBER, 'status_onboarding' => 'selesai'])->save();

        $init = $this->actingAs($superAdmin)->get(route('admin.pengguna.index'));
        $init->assertOk();
        $version = $init->viewData('page')['version'] ?? '';

        $partial = $this->actingAs($superAdmin)->withHeaders([
            'X-Inertia' => 'true',
            'X-Inertia-Version' => (string) $version,
            'X-Inertia-Partial-Component' => 'Admin/Pengguna/Index',
            'X-Inertia-Partial-Data' => 'users',
        ])->get(route('admin.pengguna.index'));

        $partial->assertOk();
        $rows = collect($partial->json('props.users.data'))
            ->whereIn('id', [$owner->id, $pengawas->id, $koordinator->id, $chef->id])
            ->values();

        $this->assertCount(4, $rows);
        $this->assertSame(
            [$owner->id, $pengawas->id, $koordinator->id, $chef->id],
            $rows->pluck('id')->all()
        );
        $this->assertSame([0, 1, 2, 3], $rows->pluck('tree_level')->all());
    }

    public function test_staff_account_email_verification_stays_unverified_until_setup_completed_and_renewal_tracks_extended_date(): void
    {
        \Illuminate\Support\Facades\Notification::fake();

        $superAdmin = $this->userFactory()->superadmin()->create();
        $owner = $this->userFactory()->withUnit()->create([
            'nama' => 'Owner SPPG',
            'jabatan' => 'Kepala SPPG',
            'tgl_pembayaran' => now()->subDays(10),
            'tgl_berakhir_langganan' => now()->addDays(20),
        ]);
        $owner->forceFill([
            'role' => User::ROLE_ADMINISTRATOR,
            'status_onboarding' => 'selesai',
            'status_pembayaran' => 'lunas',
            'email_verified_at' => now(),
        ])->save();

        // 1. Create Petugas & invite as staff login account
        $petugas = \App\Models\Petugas::create([
            'unit_sppg_id' => $owner->unit_sppg_id,
            'nama' => 'Staf Keuangan Baru',
            'nik' => '5108010101950001',
            'jenis_kelamin' => 'P',
            'tempat_lahir' => 'Singaraja',
            'tanggal_lahir' => '1995-01-01',
            'alamat' => 'Jl. Merdeka',
            'no_telp' => '6281234567890',
            'email' => 'staf.baru@example.test',
            'jabatan' => 'Pengawas Keuangan',
            'jenis_bank' => 'BRI',
            'nomor_rekening' => '1234567890',
            'jam_kerja' => '08:00 - 16:00',
            'gaji_harian_bgn' => 100000,
            'bonus_harian_mitra' => 0,
            'iuran_bpjs_tk' => 0,
            'status' => 'Aktif',
            'keterangan' => '-',
        ]);

        $this->actingAs($owner)
            ->post(route('petugas.create-account', $petugas))
            ->assertRedirect()
            ->assertSessionHas('success');

        $staffUser = User::where('email', 'staf.baru@example.test')->firstOrFail();
        $this->assertTrue((bool) $staffUser->pending_password_setup);
        $this->assertNull($staffUser->email_verified_at);
        $this->assertFalse($staffUser->hasVerifiedEmail());

        // Check Kelola Pengguna reflects unverified status while pending_password_setup
        $init = $this->actingAs($superAdmin)->get(route('admin.pengguna.index'));
        $version = $init->viewData('page')['version'] ?? '';
        $partial = $this->actingAs($superAdmin)->withHeaders([
            'X-Inertia' => 'true',
            'X-Inertia-Version' => (string) $version,
            'X-Inertia-Partial-Component' => 'Admin/Pengguna/Index',
            'X-Inertia-Partial-Data' => 'users',
        ])->get(route('admin.pengguna.index'));

        $staffRow = collect($partial->json('props.users.data'))->firstWhere('id', $staffUser->id);
        $this->assertNotNull($staffRow);
        $this->assertFalse($staffRow['is_email_verified']);
        $this->assertTrue($staffRow['pending_password_setup']);

        // 2. Complete renewal approval on owner -> sets tgl_diperpanjang_at and exposes tgl_diperpanjang
        $proof = TenantFile::create([
            'unit_sppg_id' => $owner->unit_sppg_id,
            'uploaded_by' => $owner->id,
            'category' => 'bukti_pembayaran_langganan',
            'original_name' => 'bukti-perpanjang.png',
            'extension' => 'png',
            'mime_type' => 'image/png',
            'size_bytes' => 1024,
            'disk' => 'tenant_private',
            'path' => 'tenant/bukti-perpanjang.png',
            'visibility' => 'private',
            'metadata' => ['is_renewal' => true, 'paket' => User::PAKET_PRO, 'siklus' => User::SIKLUS_BULANAN],
        ]);
        $owner->forceFill([
            'bukti_pembayaran' => $proof->uuid,
            'status_pembayaran' => 'menunggu_pembayaran',
        ])->save();

        $this->actingAs($superAdmin)
            ->post(route('admin.pengguna.approve-subscription', $owner->id))
            ->assertRedirect()
            ->assertSessionHas('success');

        $owner->refresh();
        $staffUser->refresh();
        $this->assertNotNull($owner->tgl_diperpanjang_at);
        $this->assertNotNull($staffUser->tgl_diperpanjang_at);

        $partialAfter = $this->actingAs($superAdmin)->withHeaders([
            'X-Inertia' => 'true',
            'X-Inertia-Version' => (string) $version,
            'X-Inertia-Partial-Component' => 'Admin/Pengguna/Index',
            'X-Inertia-Partial-Data' => 'users',
        ])->get(route('admin.pengguna.index'));

        $ownerRow = collect($partialAfter->json('props.users.data'))->firstWhere('id', $owner->id);
        $this->assertSame(
            \App\Support\WitaDateFormatter::dateTime($owner->tgl_diperpanjang_at),
            $ownerRow['tgl_diperpanjang']
        );
    }

    public function test_dashboard_user_profile_allows_partial_update_and_preserves_format_validation(): void
    {
        $owner = $this->userFactory()->withUnit()->create([
            'role' => User::ROLE_ADMINISTRATOR,
            'jabatan' => \App\Models\Petugas::JABATAN_KEPALA_SPPG,
            'nik' => null,
            'nip' => null,
            'agama' => null,
            'jenis_kelamin' => null,
            'tempat_lahir' => null,
            'tanggal_lahir' => null,
            'jenjang_pendidikan' => null,
            'bidang_pendidikan' => null,
            'status_kawin' => null,
            'provinsi_ktp' => null,
            'kabupaten_ktp' => null,
            'kecamatan_ktp' => null,
            'desa_kelurahan_ktp' => null,
            'kode_pos_ktp' => null,
            'alamat_lengkap_ktp' => null,
            'provinsi_domisili' => null,
            'kabupaten_domisili' => null,
            'kecamatan_domisili' => null,
            'desa_kelurahan_domisili' => null,
            'kode_pos_domisili' => null,
            'alamat_lengkap_domisili' => null,
            'latitude_domisili' => null,
            'longitude_domisili' => null,
            'telepon' => null,
        ]);

        // Valid partial update (e.g., without filling KTP/Domisili/Map coordinates yet)
        $response = $this->actingAs($owner)
            ->put(route('dashboard.user.update'), [
                'nama' => 'Kepala Unit Parsial',
                'nik' => '5108052607020004',
                'nip' => '',
                'agama' => 'Hindu',
                'jenis_kelamin' => 'L',
                'tempat_lahir' => 'Mataram',
                'tanggal_lahir' => '2002-07-26',
                'telepon' => '6285739683673',
                'latitude_domisili' => '',
                'longitude_domisili' => '',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('dashboard', ['tab' => 'profile']))
            ->assertSessionHas('success');

        $owner->refresh();
        $this->assertSame('Kepala Unit Parsial', $owner->nama);
        $this->assertSame('5108052607020004', $owner->nik);
        $this->assertNull($owner->nip);
        $this->assertSame('6285739683673', $owner->telepon);
        $this->assertDatabaseHas('petugas', [
            'unit_sppg_id' => $owner->unit_sppg_id,
            'email' => $owner->email,
            'nik' => '5108052607020004',
            'no_telp' => '6285739683673',
        ]);

        // Invalid format when provided must still fail validation
        $invalid = $this->actingAs($owner)
            ->from(route('dashboard'))
            ->put(route('dashboard.user.update'), [
                'nama' => 'Kepala Unit Parsial',
                'nik' => '12345',
                'telepon' => '0812345',
                'kode_pos_ktp' => '123',
            ]);

        $invalid->assertSessionHasErrors(['nik', 'telepon', 'kode_pos_ktp']);
    }

    public function test_realtime_nik_availability_endpoint_respects_privacy_and_idor_controls(): void
    {
        $owner = $this->userFactory()->withUnit()->create([
            'nik' => '5108051122334455',
        ]);
        $otherUser = $this->userFactory()->member()->create([
            'nik' => '5108059988776655',
            'nama' => 'Pemilik Rahasia',
            'email' => 'rahasia@sipege.test',
        ]);
        $superAdmin = $this->userFactory()->superadmin()->create();

        // Guest blocked
        $this->postJson(route('profile.check-nik'), ['nik' => '5108059988776655'])
            ->assertStatus(401);

        // Non-16-digit validation fails
        $this->actingAs($owner)
            ->postJson(route('profile.check-nik'), ['nik' => '12345'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['nik']);

        // Own NIK is available
        $this->actingAs($owner)
            ->postJson(route('profile.check-nik'), ['nik' => '5108051122334455'])
            ->assertOk()
            ->assertJson(['available' => true]);

        // Unregistered NIK is available
        $this->actingAs($owner)
            ->postJson(route('profile.check-nik'), ['nik' => '5108050000000001'])
            ->assertOk()
            ->assertJson(['available' => true]);

        // Another user's NIK returns available: false even if non-superadmin spoofs ignore_user_id, and leaks no PII
        $duplicateRes = $this->actingAs($owner)
            ->postJson(route('profile.check-nik'), [
                'nik' => '5108059988776655',
                'ignore_user_id' => $otherUser->id,
            ]);
        $duplicateRes->assertOk()
            ->assertJson(['available' => false]);
        $this->assertStringNotContainsString('Pemilik Rahasia', $duplicateRes->getContent());
        $this->assertStringNotContainsString('rahasia@sipege.test', $duplicateRes->getContent());

        // Superadmin can pass ignore_user_id when editing a specific unit account
        $this->actingAs($superAdmin)
            ->postJson(route('profile.check-nik'), [
                'nik' => '5108059988776655',
                'ignore_user_id' => $otherUser->id,
            ])
            ->assertOk()
            ->assertJson(['available' => true]);
    }
}
