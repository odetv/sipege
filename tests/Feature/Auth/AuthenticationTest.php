<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_screen_can_be_rendered(): void
    {
        $response = $this->get('/login');

        $response->assertStatus(200);
    }

    public function test_users_can_authenticate_using_the_login_screen(): void
    {
        $user = $this->userFactory()->create();

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));
    }

    public function test_users_can_authenticate_with_remember_me(): void
    {
        $user = $this->userFactory()->create([
            'remember_token' => null,
        ]);

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
            'remember' => true,
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));

        $user->refresh();
        $this->assertNotNull($user->remember_token);
        $response->assertCookie(\Illuminate\Support\Facades\Auth::guard('web')->getRecallerName());
    }

    public function test_users_can_not_authenticate_with_invalid_password(): void
    {
        $user = $this->userFactory()->create();

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
        ]);

        $this->assertGuest();
    }

    public function test_users_can_logout(): void
    {
        $user = $this->userFactory()->create();

        $response = $this->actingAs($user)->post('/logout');

        $this->assertGuest();
        $response->assertRedirect('/');
    }

    public function test_cloudflared_https_proxy_preserves_https_scheme_on_ziggy_and_login_redirects(): void
    {
        $user = $this->userFactory()->withUnit()->create();

        $proxyServer = [
            'HTTP_HOST' => 'demo-sipege.trycloudflare.com',
            'HTTP_X_FORWARDED_HOST' => 'demo-sipege.trycloudflare.com',
            'HTTP_X_FORWARDED_PROTO' => 'https',
            'HTTP_CF_VISITOR' => '{"scheme":"https"}',
            'REMOTE_ADDR' => '127.0.0.1',
        ];

        $welcome = $this->withServerVariables($proxyServer)->get('/');
        $welcome->assertStatus(200);
        $welcome->assertSee('https://demo-sipege.trycloudflare.com', false);
        $welcome->assertDontSee('http://demo-sipege.trycloudflare.com', false);

        $loginResponse = $this->withServerVariables($proxyServer)->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->assertAuthenticated();
        $loginResponse->assertRedirect('https://demo-sipege.trycloudflare.com/dashboard');
    }
}
