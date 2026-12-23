<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\TotpService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TwoFactorAuthTest extends TestCase
{
    use RefreshDatabase;

    private function generateTotpCode(string $secret): string
    {
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $binary = '';
        foreach (str_split(strtoupper($secret)) as $char) {
            $pos = strpos($alphabet, $char);
            $binary .= str_pad(decbin($pos), 5, '0', STR_PAD_LEFT);
        }
        $key = '';
        foreach (str_split($binary, 8) as $byte) {
            if (strlen($byte) === 8) {
                $key .= chr(bindec($byte));
            }
        }
        $counter = (int) floor(time() / 30);
        $timeBytes = pack('N2', ($counter & 0xffffffff00000000) >> 32, $counter & 0xffffffff);
        $hash = hash_hmac('sha1', $timeBytes, $key, true);
        $offset = ord($hash[19]) & 0x0f;
        $value = ((ord($hash[$offset]) & 0x7f) << 24)
            | ((ord($hash[$offset + 1]) & 0xff) << 16)
            | ((ord($hash[$offset + 2]) & 0xff) << 8)
            | (ord($hash[$offset + 3]) & 0xff);

        return str_pad((string) ($value % 1000000), 6, '0', STR_PAD_LEFT);
    }

    public function test_user_can_enable_verify_and_use_recovery_code_for_two_factor_auth(): void
    {
        $user = $this->userFactory()->superadmin()->create();

        $prepare = $this->actingAs($user)->postJson(route('profile.two-factor.prepare'), [
            'current_password' => 'password',
        ]);
        $prepare->assertStatus(200)->assertJsonStructure(['secret', 'otpauth_uri']);

        $secret = $prepare->json('secret');
        $otp = $this->generateTotpCode($secret);

        $enable = $this->actingAs($user)->postJson(route('profile.two-factor.enable'), [
            'current_password' => 'password',
            'code' => $otp,
        ]);
        $enable->assertStatus(200)->assertJson(['enabled' => true]);
        $recoveryCodes = $enable->json('recovery_codes');
        $this->assertCount(8, $recoveryCodes);
        $this->assertTrue($user->fresh()->hasTwoFactorEnabled());

        // Logout & test login intercepts with 2FA challenge
        $this->post(route('logout'));
        $this->assertGuest();

        $loginResp = $this->post(route('login'), [
            'email' => $user->email,
            'password' => 'password',
        ]);
        $loginResp->assertRedirect(route('two-factor.login', [], false));
        $this->assertGuest();

        // Wrong OTP fails
        $this->post(route('two-factor.login.store'), ['code' => '000000'])
            ->assertSessionHasErrors('code');
        $this->assertGuest();

        // Recovery code succeeds once, then cannot be reused
        $firstRecovery = $recoveryCodes[0];
        $this->post(route('two-factor.login.store'), ['recovery_code' => $firstRecovery])
            ->assertRedirect(route('dashboard', [], false));
        $this->assertAuthenticatedAs($user);

        $this->post(route('logout'));
        $this->post(route('login'), ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('two-factor.login', [], false));

        $this->post(route('two-factor.login.store'), ['recovery_code' => $firstRecovery])
            ->assertSessionHasErrors('recovery_code');

        // Valid TOTP code logs in
        $this->post(route('two-factor.login.store'), ['code' => $this->generateTotpCode($secret)])
            ->assertRedirect(route('dashboard', [], false));
        $this->assertAuthenticatedAs($user);
    }

    public function test_two_factor_prepare_returns_indonesian_validation_message_on_wrong_password(): void
    {
        $user = $this->userFactory()->withUnit()->create();
        $user->forceFill([
            'role' => User::ROLE_MEMBER,
            'status_onboarding' => 'selesai',
            'status_pembayaran' => 'lunas',
            'tgl_berakhir_langganan' => now()->addMonth(),
        ])->save();

        $res = $this->actingAs($user)->postJson(route('profile.two-factor.prepare'), [
            'current_password' => 'salah-sekali',
        ]);

        $res->assertStatus(422)
            ->assertJsonValidationErrors(['current_password']);

        $errorMsg = $res->json('errors.current_password.0');
        $this->assertNotSame('validation.current_password', $errorMsg);
        $this->assertSame('Kata sandi saat ini tidak sesuai dengan akun Anda.', $errorMsg);
        $this->assertSame('Kata sandi saat ini tidak sesuai.', __('validation.current_password'));
    }
}
