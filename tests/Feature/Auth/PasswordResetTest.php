<?php

namespace Tests\Feature\Auth;

use App\Notifications\CustomResetPasswordNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_reset_password_link_screen_can_be_rendered(): void
    {
        $response = $this->get('/forgot-password');

        $response->assertStatus(200);
    }

    public function test_reset_password_link_can_be_requested(): void
    {
        Notification::fake();

        $user = $this->userFactory()->create();

        $this->post('/forgot-password', ['email' => $user->email]);

        Notification::assertSentTo($user, CustomResetPasswordNotification::class);
    }

    public function test_unregistered_email_cannot_request_reset_password_link(): void
    {
        Notification::fake();

        $response = $this->post('/forgot-password', [
            'email' => 'tidak-terdaftar@example.com',
        ]);

        $response->assertSessionHasErrors(['email']);
        Notification::assertNothingSent();
    }

    public function test_reset_password_screen_can_be_rendered(): void
    {
        Notification::fake();

        $user = $this->userFactory()->create();

        $this->post('/forgot-password', ['email' => $user->email]);

        Notification::assertSentTo($user, CustomResetPasswordNotification::class, function ($notification) {
            $response = $this->get('/reset-password/'.$notification->token);

            $response->assertStatus(200);

            return true;
        });
    }

    public function test_password_can_be_reset_with_valid_token(): void
    {
        Notification::fake();

        $user = $this->userFactory()->create();

        $this->post('/forgot-password', ['email' => $user->email]);

        Notification::assertSentTo($user, CustomResetPasswordNotification::class, function ($notification) use ($user) {
            $response = $this->post('/reset-password', [
                'token' => $notification->token,
                'email' => $user->email,
                'password' => 'SandiAman!2026',
                'password_confirmation' => 'SandiAman!2026',
            ]);

            $response
                ->assertSessionHasNoErrors()
                ->assertRedirect(route('login'));

            return true;
        });
    }

    public function test_used_reset_password_link_is_marked_invalid_when_reopened(): void
    {
        Notification::fake();

        $user = $this->userFactory()->create();

        $this->post('/forgot-password', ['email' => $user->email]);

        Notification::assertSentTo($user, CustomResetPasswordNotification::class, function ($notification) use ($user) {
            $url = '/reset-password/' . $notification->token . '?email=' . urlencode($user->email);

            $this->get($url)->assertInertia(fn ($page) => $page
                ->component('Auth/ResetPassword')
                ->where('isValid', true)
            );

            $this->post('/reset-password', [
                'token' => $notification->token,
                'email' => $user->email,
                'password' => 'SandiAman!2026',
                'password_confirmation' => 'SandiAman!2026',
            ])->assertRedirect(route('login'));

            $this->get($url)->assertInertia(fn ($page) => $page
                ->component('Auth/ResetPassword')
                ->where('isValid', false)
            );

            return true;
        });
    }

    public function test_expired_reset_password_link_is_marked_invalid(): void
    {
        Notification::fake();

        $user = $this->userFactory()->create();

        $this->post('/forgot-password', ['email' => $user->email]);

        Notification::assertSentTo($user, CustomResetPasswordNotification::class, function ($notification) use ($user) {
            $this->travel(65)->minutes();

            $url = '/reset-password/' . $notification->token . '?email=' . urlencode($user->email);
            $this->get($url)->assertInertia(fn ($page) => $page
                ->component('Auth/ResetPassword')
                ->where('isValid', false)
            );

            return true;
        });
    }
}
