<?php

namespace Tests\Feature;

use App\Models\StudyClass;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class LearningTest extends TestCase
{
    use RefreshDatabase;

    private function loginAsRole(string $role): User
    {
        $user = User::factory()->create(['role' => $role, 'active' => true])->refresh();
        $this->actingAs($user)->withSession(['identity.version' => $user->session_version]);

        return $user;
    }

    private function createItem(string $kind, array $fields = []): int
    {
        $this->post('/api/v1/admin/learning/'.$kind, $fields + ['title' => 'Belajar', 'position' => 1, 'status' => 'published'], ['Accept' => 'application/json'])->assertNoContent();

        return DB::table('learning_items')->max('id');
    }

    public function test_grade_privacy_history_and_revision_window(): void
    {
        $this->freezeSecond();
        $teacher = $this->loginAsRole('admin');
        $id = $this->createItem('assignments', ['due_at' => now()->toISOString(), 'max_score' => 50, 'max_mb' => 1, 'extensions' => 'pdf', 'late' => 0, 'resubmit' => 0]);
        $student = $this->loginAsRole('student');
        $submit = "/api/v1/student/assignments/$id/submissions";
        $work = fn () => ['request_key' => (string) Str::uuid(), 'text' => 'Jawaban'];
        $this->postJson($submit, $work())->assertNoContent();
        $submission = DB::table('submissions')->value('id');
        $path = "/api/v1/admin/submissions/$submission/grade";
        $publish = fn ($grade) => $this->postJson("/api/v1/admin/grades/$grade/publish");
        $grades = fn () => $this->getJson('/api/v1/grades')->assertOk();
        $this->postJson($path)->assertForbidden();
        $this->actingAs($teacher);
        foreach ([-1, 51, null, 1.234] as $score) {
            $this->postJson($path, ['revision' => false, 'score' => $score])->assertUnprocessable();
        }
        $initial = $this->postJson($path, ['revision' => false, 'score' => 0])->assertCreated()->json('id');
        $this->actingAs($student);
        $grades()->assertJsonCount(0, 'items');
        $publish($initial)->assertForbidden();
        $this->actingAs($teacher);
        $publish($initial)->assertNoContent();
        $publish($initial)->assertNoContent();
        $this->assertDatabaseCount('grade_notifications', 1);
        $this->postJson($path, ['revision' => true])->assertUnprocessable();
        $change = ['revision' => true, 'feedback' => 'Ulangi', 'revision_due_at' => now()->addHour()->toISOString()];
        $old = $this->postJson($path, $change)->assertCreated()->json('id');
        $new = $this->postJson($path, $change)->assertCreated()->json('id');
        $publish($old)->assertConflict();
        $this->actingAs($student);
        $grades()->assertJsonCount(1, 'items')->assertJsonPath('items.0.score', 0)->assertDontSee('Ulangi');
        $this->actingAs($teacher);
        $publish($new)->assertNoContent();
        $this->loginAsRole('student');
        $grades()->assertJsonCount(0, 'items');
        $this->actingAs($student);
        $this->travel(3601)->seconds();
        $this->postJson($submit, $work())->assertUnprocessable();
        $this->travel(-1)->seconds();
        $this->postJson($submit, $work())->assertNoContent();
        $this->assertDatabaseHas('submissions', ['revision_grade_id' => $new, 'version' => 2, 'late' => true]);
        $this->postJson($submit, $work())->assertUnprocessable();
        $grades()->assertJsonCount(2, 'items')->assertJsonPath('items.0.feedback', 'Ulangi');
        $this->actingAs($teacher);
        $this->postJson($path, ['revision' => false, 'score' => 50])->assertConflict();
        $grades()->assertJsonCount(3, 'items')->assertJsonPath('items.0.grader', $teacher->name);
    }

    public function test_visibility_files_and_progress(): void
    {
        Storage::fake('local');
        $this->loginAsRole('admin');
        $class = StudyClass::create(['name' => 'A']);
        $chapter = $this->createItem('chapters', ['class_ids' => [$class->id]]);
        $id = $this->createItem('materials', ['required' => 1, 'chapter_id' => $chapter, 'file' => UploadedFile::fake()->createWithContent('a.pdf', "%PDF-1.4\n%%EOF")]);
        $file = '/api/v1/learning/files/'.DB::table('learning_files')->value('id');
        $student = $this->loginAsRole('student');
        $this->postJson('/api/v1/admin/learning/materials')->assertForbidden();
        $this->getJson($file)->assertNotFound();
        $student->classes()->attach($class);
        $this->getJson($file)->assertOk();
        $path = "/api/v1/student/materials/$id/progress";
        $this->putJson($path)->assertNoContent();
        $this->assertDatabaseHas('material_progress', ['completed_at' => null]);
        $this->putJson($path, ['complete' => true])->assertNoContent();
        $this->putJson($path)->assertNoContent();
        $this->assertDatabaseCount('material_progress', 1);
        $this->assertDatabaseHas('material_progress', ['completed_at' => null]);
        $this->getJson('/api/v1/learning?kind=materials')->assertJsonMissingPath('items.0.completed')->assertJsonMissingPath('items.0.required');
        DB::table('material_progress')->where('material_id', $id)->update(['completed_at' => now()]);
        $this->getJson('/api/v1/dashboard')->assertOk()->assertJsonPath('materials', 1)->assertJsonPath('lessons.0.id', $id)->assertJsonMissingPath('stats.completed')->assertJsonMissingPath('stats.required');
        foreach ([['status' => 'draft'], ['status' => 'hidden'], ['status' => 'published', 'publish_at' => now()->addDay()]] as $change) {
            DB::table('learning_items')->where('id', $chapter)->update($change);
            $this->getJson($file)->assertNotFound();
            $this->putJson($path)->assertNotFound();
        }
    }

    public function test_material_can_be_created_without_chapter_and_respects_class_access(): void
    {
        $teacher = $this->loginAsRole('admin');
        $class = StudyClass::create(['name' => 'A']);
        $id = $this->createItem('materials', ['class_ids' => [$class->id]]);
        $this->assertDatabaseHas('learning_items', ['id' => $id, 'chapter_id' => null]);
        $this->getJson('/api/v1/learning?kind=materials')->assertJsonPath('classes.0.id', $class->id);
        $student = $this->loginAsRole('student');
        $this->getJson('/api/v1/learning?kind=materials')->assertJsonCount(0, 'items');
        $student->classes()->attach($class);
        $this->getJson('/api/v1/learning?kind=materials')->assertJsonPath('items.0.id', $id);
        $this->putJson("/api/v1/student/materials/$id/progress", ['complete' => true])->assertNoContent();
        $this->actingAs($teacher);
        $this->assertDatabaseHas('material_progress', ['material_id' => $id, 'completed_at' => null]);
        $this->getJson('/api/v1/learning?kind=materials')->assertJsonMissingPath('items.0.completed')->assertJsonPath('items.0.opened', null);
    }

    public function test_deadline_retry_and_privacy(): void
    {
        Storage::fake('local');
        $this->freezeSecond();
        $this->loginAsRole('admin');
        $id = $this->createItem('assignments', ['due_at' => now()->toISOString(), 'max_score' => 100, 'max_mb' => 1, 'extensions' => 'pdf', 'late' => 0, 'resubmit' => 1]);
        $this->loginAsRole('student');
        $path = "/api/v1/student/assignments/$id/submissions";
        $work = ['request_key' => (string) Str::uuid(), 'text' => 'Rahasia'];
        $this->postJson($path, $work + ['file' => UploadedFile::fake()->createWithContent('a.pdf', '<html>')])->assertUnprocessable();
        $this->assertDatabaseCount('submissions', 0);
        $this->postJson($path, $work + ['file' => UploadedFile::fake()->createWithContent('a.pdf', "%PDF-1.4\n%%EOF")])->assertNoContent();
        $this->travel(1)->seconds();
        $this->postJson($path, $work)->assertNoContent();
        $this->assertDatabaseCount('submissions', 1);
        $work['request_key'] = (string) Str::uuid();
        $this->postJson($path, $work)->assertUnprocessable();
        DB::table('learning_items')->where('id', $id)->update(['late' => true]);
        $this->postJson($path, $work)->assertNoContent();
        $this->assertDatabaseHas('submissions', ['version' => 2, 'late' => true]);
        $this->loginAsRole('student');
        $this->getJson("/api/v1/assignments/$id/submissions")->assertJsonCount(0, 'items');
        $this->getJson('/api/v1/learning/files/'.DB::table('learning_files')->value('id'))->assertNotFound();
    }
}
