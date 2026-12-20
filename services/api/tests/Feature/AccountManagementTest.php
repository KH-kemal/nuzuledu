<?php

namespace Tests\Feature;

use App\Jobs\RequestAccountReset;
use App\Models\AccountEvent;
use App\Models\User;
use App\Notifications\AccountResetLink;
use Illuminate\Database\Eloquent\Factories\Sequence;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AccountManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_manages_students_and_classes_and_keeps_the_account_history(): void
    {
        Queue::fake();
        $admin = User::factory()->create(['role' => User::ADMIN]);
        $this->signIn($admin);
        $classId = $this->postJson('/api/v1/admin/classes', ['name' => 'Kelas Pagi'])->assertCreated()->json('data.id');
        $this->postJson('/api/v1/admin/classes', ['name' => 'kelas pagi'])->assertUnprocessable()
            ->assertJsonValidationErrors('name');

        $input = ['name' => 'Rina Utami', 'email' => 'Rina@example.test', 'student_number' => 'S-1', 'class_ids' => [$classId]];
        $studentId = $this->postJson('/api/v1/admin/students', $input)->assertCreated()
            ->assertJsonPath('data.email', 'rina@example.test')->assertJsonPath('data.classes.0.id', $classId)
            ->assertJsonPath('invitation_queued', true)->json('data.id');
        Queue::assertPushed(RequestAccountReset::class);
        $this->postJson('/api/v1/admin/students', array_replace($input, ['email' => 'RINA@example.test', 'student_number' => 'S-2']))
            ->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->postJson('/api/v1/admin/students', array_replace($input, ['email' => 'new@example.test']))
            ->assertUnprocessable()->assertJsonValidationErrors('student_number');
        User::factory()->count(16)->sequence(fn (Sequence $sequence) => [
            'name' => 'Siswa '.chr(65 + $sequence->index),
            'email' => 'siswa-'.chr(97 + $sequence->index).'@example.test',
        ])->create();
        $this->getJson('/api/v1/admin/students')->assertOk()->assertJsonCount(15, 'data')->assertJsonPath('meta.last_page', 2);
        $this->getJson('/api/v1/admin/students?q=Rina&class_id='.$classId)->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/admin/students?q=0')->assertOk()->assertJsonCount(0, 'data');
        $this->deleteJson('/api/v1/admin/classes/'.$classId)->assertConflict();
        $this->postJson('/api/v1/admin/students/'.$studentId.'/password-reset')->assertAccepted();
        Queue::assertPushed(RequestAccountReset::class, 2);
        $this->patchJson('/api/v1/admin/students/'.$studentId, ['active' => false])
            ->assertOk()->assertJsonPath('data.history.0.action', 'deactivated');
        $this->postJson('/api/v1/admin/students/'.$studentId.'/password-reset')->assertConflict();
        $this->getJson('/api/v1/admin/students?active=0')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/admin/students/'.$admin->id)->assertNotFound();
        $this->deleteJson('/api/v1/admin/students/'.$studentId)->assertNoContent();
        $this->assertSoftDeleted('users', ['id' => $studentId]);
        $this->assertDatabaseHas('account_events', ['subject_id' => $studentId, 'actor_id' => $admin->id, 'action' => 'archived']);
        $this->getJson('/api/v1/admin/students/'.$studentId)->assertNotFound();
        $this->deleteJson('/api/v1/admin/classes/'.$classId)->assertNoContent();
        $this->assertDatabaseHas('class_students', ['class_id' => $classId, 'student_id' => $studentId]);
    }

    public function test_student_can_only_manage_own_profile_and_avatar(): void
    {
        Storage::fake('local');
        $first = User::factory()->create();
        $other = User::factory()->create();
        $this->signIn($first);
        $this->getJson('/api/v1/admin/students/'.$other->id)->assertForbidden();
        $this->postJson('/api/v1/admin/classes', ['name' => 'Kelas'])->assertForbidden();
        $this->patchJson('/api/v1/me', ['role' => 'admin', 'active' => false, 'email' => $other->email])->assertUnprocessable();
        $this->patchJson('/api/v1/me', ['name' => 'Nama baru', 'bio' => 'Profil sendiri'])
            ->assertOk()->assertJsonPath('data.name', 'Nama baru')->assertJsonPath('data.role', 'student');
        $this->getJson('/api/v1/me/avatar')->assertNotFound();
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+ip1sAAAAASUVORK5CYII=');
        $this->post('/api/v1/me/avatar', ['avatar' => UploadedFile::fake()->createWithContent('profile.png', $png)], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonStructure(['data' => ['avatar_url']]);
        $path = $first->fresh()->avatar_path;
        Storage::disk('local')->assertExists($path);
        $this->signIn($first);
        $this->get('/api/v1/me/avatar')->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->post('/api/v1/me/avatar', ['avatar' => UploadedFile::fake()->createWithContent('file.svg', '<svg/>')], ['Accept' => 'application/json'])
            ->assertUnprocessable();
        $this->signIn($other);
        $this->getJson('/api/v1/me/avatar')->assertNotFound();
        $this->signIn($first->fresh());
        $this->deleteJson('/api/v1/me/avatar')->assertNoContent();
        Storage::disk('local')->assertMissing($path);
    }

    public function test_password_change_checks_the_old_password_and_revokes_old_sessions(): void
    {
        $user = User::factory()->create(['password' => 'fixture-password-original']);
        $this->signIn($user);
        $passwords = ['password' => 'fixture-password-modified', 'password_confirmation' => 'fixture-password-modified'];
        $this->patchJson('/api/v1/me/password', $passwords + ['current_password' => 'incorrect'])
            ->assertUnprocessable()->assertJsonValidationErrors('current_password');
        $this->patchJson('/api/v1/me/password', $passwords + ['current_password' => 'fixture-password-original'])->assertNoContent();
        $this->assertSame(1, $user->fresh()->session_version);
        $this->actingAs($user->fresh())->withSession(['identity.version' => 0])->getJson('/api/v1/me')->assertUnauthorized();
    }

    public function test_reset_link_requests_are_generic_and_tokens_are_expiring_and_single_use(): void
    {
        Queue::fake();
        Notification::fake();
        $user = User::factory()->create();
        foreach ([$user->email, 'unknown@example.test'] as $email) {
            $this->postJson('/api/v1/forgot-password', ['email' => $email])->assertNoContent(202);
        }
        Queue::assertPushed(RequestAccountReset::class, 2);
        (new RequestAccountReset($user->email))->handle();
        Notification::assertSentTo($user, AccountResetLink::class);

        $payload = [
            'email' => $user->email,
            'token' => Password::createToken($user),
            'password' => 'fixture-password-recovered',
            'password_confirmation' => 'fixture-password-recovered',
        ];
        $this->travel(31)->minutes();
        $this->postJson('/api/v1/reset-password', $payload)->assertUnprocessable()->assertJsonValidationErrors('token');
        $this->travelBack();
        $payload['token'] = Password::createToken($user);
        $this->postJson('/api/v1/reset-password', $payload)->assertNoContent();
        $this->postJson('/api/v1/reset-password', $payload)->assertUnprocessable();
        $this->assertSame(1, $user->fresh()->session_version);
        $this->assertSame(1, AccountEvent::where('action', 'password_reset')->count());
    }

    private function signIn(User $user): void
    {
        $this->actingAs($user->fresh())->withSession(['identity.version' => $user->fresh()->session_version]);
    }
}
