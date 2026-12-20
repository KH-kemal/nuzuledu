<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CreateAdminCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_short_password_is_rejected_with_a_validation_message(): void
    {
        app()->setLocale('id');

        $this->artisan('identity:create-admin', ['email' => 'guru@example.test', '--name' => 'Guru'])
            ->expectsQuestion('Password', 'short')
            ->expectsQuestion('Ulangi password', 'short')
            ->expectsOutput('Password minimal 12 karakter.')
            ->assertExitCode(1);

        $this->assertDatabaseCount('users', 0);
    }

    public function test_matching_valid_password_creates_the_admin(): void
    {
        $password = 'fixture-admin-password';

        $this->artisan('identity:create-admin', ['email' => 'guru@example.test', '--name' => 'Guru'])
            ->expectsQuestion('Password', $password)
            ->expectsQuestion('Ulangi password', $password)
            ->expectsOutput('Akun admin dibuat.')
            ->assertSuccessful();

        $admin = User::where('role', User::ADMIN)->sole();
        $this->assertTrue(Hash::check($password, $admin->password));
    }
}
