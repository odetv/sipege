<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PasswordUpdateTest extends TestCase
{
    use RefreshDatabase;

    public function test_password_can_be_updated(): void
    {
        $user = $this->userFactory()->withUnit()->create();

        $response = $this
            ->actingAs($user)
            ->from('/dashboard')
            ->put('/password', [
                'current_password' => 'password',
                'password' => 'SandiAman!2026',
                'password_confirmation' => 'SandiAman!2026',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/dashboard');

        $this->assertTrue(Hash::check('SandiAman!2026', $user->refresh()->password));
    }

    public function test_correct_password_must_be_provided_to_update_password(): void
    {
        $user = $this->userFactory()->withUnit()->create();

        $response = $this
            ->actingAs($user)
            ->from('/dashboard')
            ->put('/password', [
                'current_password' => 'wrong-password',
                'password' => 'SandiAman!2026',
                'password_confirmation' => 'SandiAman!2026',
            ]);

        $response
            ->assertSessionHasErrors('current_password')
            ->assertRedirect('/dashboard');
    }
}
