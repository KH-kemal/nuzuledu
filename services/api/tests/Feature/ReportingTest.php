<?php

namespace Tests\Feature;

use App\Jobs\GenerateReport;
use App\Models\User;
use App\Services\ReportData;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class ReportingTest extends TestCase
{
    use RefreshDatabase;

    private User $teacher;

    private User $student;

    private function login(User $u): void
    {
        $this->actingAs($u)->withSession(['identity.version' => $u->session_version]);
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->teacher = User::factory()->create(['role' => 'admin', 'active' => true])->refresh();
        $this->student = User::factory()->create(['role' => 'student', 'active' => true])->refresh();
        $this->login($this->teacher);
        Queue::fake();
        Storage::fake('exports');
    }

    public function test_settings(): void
    {
        $this->postJson('/api/v1/admin/site', ['name' => 'Ruang Uji', 'subject' => 'Bahasa'])->assertNoContent();
        $this->getJson('/api/v1/site')->assertJsonPath('subject', 'Bahasa');
        $this->login($this->student);
        $this->postJson('/api/v1/admin/site', ['name' => 'Palsu'])->assertForbidden();
        $this->patchJson('/api/v1/me/preferences', ['theme' => 'dark', 'reduced_motion' => true])->assertNoContent();
        $this->getJson('/api/v1/me')->assertJsonPath('data.theme', 'dark')->assertJsonPath('data.reduced_motion', true);
        $this->assertSame('light', $this->teacher->refresh()->theme);
    }

    public function test_import_preview_and_duplicate(): void
    {
        Http::fake(fn ($request) => Http::response([['name', 'email', 'student_number', 'class'], ['Siswa Uji', 'baru@example.test', '001', ''], ['Tidak valid', 'invalid', '', '']], 200, ['X-Request-ID' => $request->header('X-Request-ID')[0]]));
        $call = fn ($apply) => $this->postJson('/api/v1/admin/students/import', ['apply' => $apply, 'file' => UploadedFile::fake()->createWithContent('siswa.csv', "name,email,student_number,class\nSiswa Uji,baru@example.test,001,\n")]);
        $call(false)->assertOk()->assertJsonPath('items.0.status', 'ready')->assertJsonPath('items.1.status', 'invalid');
        $this->assertDatabaseCount('users', 2);
        $call(true)->assertJsonPath('items.0.status', 'created');
        $call(true)->assertJsonPath('items.0.status', 'invalid');
        $this->assertDatabaseCount('users', 3);
        $this->login($this->student);
        $call(true)->assertForbidden();
    }

    public function test_report_filter_retry_and_owner(): void
    {
        $other = User::factory()->create(['role' => 'student', 'active' => true])->refresh();
        $path = '/api/v1/admin/reports';
        $payload = ['kind' => 'students', 'format' => 'csv', 'student_id' => $this->student->id, 'request_key' => (string) Str::uuid()];
        $this->postJson($path, $payload)->assertAccepted();
        $this->postJson($path, $payload)->assertAccepted();
        Queue::assertPushed(GenerateReport::class, 1);
        $this->assertDatabaseCount('report_jobs', 1);
        $id = DB::table('report_jobs')->value('id');
        $url = "$path/$id/download";
        $this->getJson($url)->assertNotFound();
        $service = new ReportData;
        $rows = $service->rows('students', ['student_id' => $this->student->id]);
        $this->assertCount(2, $rows);
        $this->assertSame($this->student->email, $rows[1][1]);
        Http::fake(fn ($request) => Http::response("Nama,Email\n", 200, ['X-Request-ID' => $request->header('X-Request-ID')[0]]));
        $job = new GenerateReport($id);
        DB::table('report_jobs')->update(['status' => 'processing']);
        $job->failed(null);
        $this->postJson("$path/$id/retry")->assertAccepted();
        $job->handle($service);
        $this->get($url)->assertDownload();
        $this->login($other);
        $this->getJson($url)->assertForbidden();
        $this->login(User::factory()->create(['role' => 'admin', 'active' => true])->refresh());
        $this->getJson($url)->assertNotFound();
        $this->login($this->teacher);
        $this->travel(25)->hours();
        $this->getJson($url)->assertNotFound();
        GenerateReport::expire();
        $this->assertDatabaseHas('report_jobs', ['status' => 'expired', 'path' => null]);
    }

    public function test_weight_and_report_sources(): void
    {
        $payload = ['title' => 'PR', 'position' => 1, 'status' => 'published', 'due_at' => now()->addDay()->toISOString(), 'max_score' => 50, 'max_mb' => 1, 'extensions' => 'pdf', 'late' => 0, 'resubmit' => 0];
        $this->postJson('/api/v1/admin/learning/assignments', $payload + ['weight' => 0])->assertUnprocessable();
        $this->postJson('/api/v1/admin/learning/assignments', $payload + ['weight' => 3])->assertNoContent();
        $this->assertDatabaseHas('learning_items', ['weight' => 3]);
        $source = new ReportData;
        $this->assertCount(2, $source->rows('assignments', []));
        $this->assertCount(1, $source->rows('assignments', ['to' => now()->subDay()->toDateString()]));
        foreach (['materials', 'grades', 'attendance'] as $kind) {
            $this->assertCount(1, $source->rows($kind, []));
        }
        $this->assertSame(['Nama', 'Nomor siswa', 'Materi tersedia', 'Terbit WIB'], $source->rows('materials', [])[0]);
    }
}
