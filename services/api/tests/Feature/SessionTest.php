<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class SessionTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_returns_the_role_and_logout_invalidates_the_session(): void
    {
        $admin = User::factory()->create(['role' => User::ADMIN, 'password' => 'fixture-login-password']);

        $this->getJson('/api/v1/me')->assertUnauthorized()->assertJsonPath('code', 'UNAUTHENTICATED');
        $this->postJson('/api/v1/login', [
            'email' => strtoupper($admin->email),
            'password' => 'fixture-login-password',
        ])->assertOk()->assertJsonPath('data.role', 'admin')->assertJsonMissingPath('data.password');
        $this->assertAuthenticatedAs($admin);
        $this->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.id', $admin->id);
        $this->postJson('/api/v1/logout')->assertNoContent();
        $this->assertGuest();
        $this->getJson('/api/v1/me')->assertUnauthorized();
        $this->get('/api/v1/me', ['Accept' => 'text/html'])->assertUnauthorized()
            ->assertJsonPath('code', 'UNAUTHENTICATED');
    }

    public function test_inactive_accounts_cannot_log_in_and_old_sessions_are_revoked(): void
    {
        $user = User::factory()->create(['active' => false, 'password' => 'fixture-login-password']);
        $this->postJson('/api/v1/login', [
            'email' => $user->email,
            'password' => 'fixture-login-password',
        ])->assertUnauthorized();
        $this->actingAs($user)->withSession(['identity.version' => 0])
            ->getJson('/api/v1/me')->assertUnauthorized();

        $user->forceFill(['active' => true, 'session_version' => 2])->save();
        Auth::forgetGuards();
        $this->actingAs($user)->withSession(['identity.version' => 0])
            ->getJson('/api/v1/me')->assertUnauthorized();
    }
}
