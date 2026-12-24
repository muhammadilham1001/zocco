<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_page_has_an_accessible_password_visibility_toggle(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertSee('id="login-password"', false)
            ->assertSee('id="toggle-password"', false)
            ->assertSee('aria-label="Tampilkan password"', false)
            ->assertSee('data-password-icon="eye-off"', false);
    }

    public function test_active_user_can_log_in_with_the_correct_password(): void
    {
        $user = User::factory()->create([
            'role' => User::ROLE_USER,
            'is_active' => true,
            'password' => 'correct-test-password',
        ]);

        $this->post(route('login.post'), [
            'email' => $user->email,
            'password' => 'correct-test-password',
        ])->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user);
    }
}
