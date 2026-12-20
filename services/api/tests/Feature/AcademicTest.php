<?php

namespace Tests\Feature;

use App\Attendance;
use App\Models\StudyClass;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AcademicTest extends TestCase
{
    use RefreshDatabase;

    private User $teacher;

    private User $student;

    private User $other;

    private function login(User $u): void
    {
        $this->actingAs($u)->withSession(['identity.version' => $u->session_version]);
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeSecond();
        Storage::fake('local');
        $this->teacher = User::factory()->create(['role' => 'admin', 'active' => true])->refresh();
        $this->student = User::factory()->create(['role' => 'student', 'active' => true])->refresh();
        $this->other = User::factory()->create(['role' => 'student', 'active' => true])->refresh();
        $this->login($this->teacher);
    }

    private function createEntry(string $kind, array $data = []): int
    {
        $this->postJson('/api/v1/admin/academic/'.$kind, $data + ['title' => 'Kegiatan', 'start_at' => now()->toISOString(), 'end_at' => now()->addHour()->toISOString()])->assertNoContent();

        return DB::table('academic_entries')->max('id');
    }

    private function pdf()
    {
        return UploadedFile::fake()->createWithContent('bukti.pdf', "%PDF-1.4\n%%EOF");
    }

    public function test_snapshot_clock_and_automatic_close(): void
    {
        $class = StudyClass::create(['name' => 'A']);
        $this->student->classes()->attach($class);
        $id = $this->createEntry('attendance', ['class_ids' => [$class->id], 'start_at' => now()->addMinute()->toISOString(), 'cutoff_at' => now()->addMinutes(2)->toISOString()]);
        $check = "/api/v1/student/attendance/$id/check-in";
        $this->login($this->student);
        $this->postJson($check)->assertNotFound();
        $this->travel(60)->seconds();
        Attendance::sync();
        $this->other->classes()->attach($class);
        $this->login($this->other);
        $this->postJson($check)->assertNotFound();
        $this->login($this->student);
        $this->travel(61)->seconds();
        $this->postJson($check)->assertNoContent();
        $this->postJson($check)->assertNoContent();
        $this->assertDatabaseCount('attendance_records', 1);
        $this->assertDatabaseHas('attendance_records', ['result' => 'terlambat']);
        $this->travel(3479)->seconds();
        $this->postJson($check)->assertConflict();
        $this->getJson('/api/v1/academic/attendance')->assertJsonPath('summary.terlambat', 1);
        $this->postJson("/api/v1/admin/attendance/$id/close")->assertForbidden();
    }

    public function test_proof_approval_and_correction(): void
    {
        $id = $this->createEntry('attendance');
        $this->login($this->student);
        $this->postJson("/api/v1/student/attendance/$id/requests", ['reason' => 'sakit', 'note' => 'Demam', 'file' => $this->pdf()])->assertNoContent();
        $row = DB::table('attendance_records')->where('student_id', $this->student->id)->first();
        $this->assertNull($row->result);
        $this->postJson("/api/v1/student/attendance/$id/check-in")->assertConflict();
        $proof = "/api/v1/attendance/records/$row->id/proof";
        $review = "/api/v1/admin/attendance/records/$row->id";
        $this->getJson($proof)->assertOk();
        $this->login($this->other);
        $this->getJson($proof)->assertNotFound();
        $this->getJson("/api/v1/attendance/$id/records")->assertJsonCount(1, 'items')->assertDontSee('Demam');
        $this->patchJson($review, ['action' => 'approve'])->assertForbidden();
        $this->login($this->teacher);
        $this->getJson($proof)->assertOk();
        $this->postJson("/api/v1/admin/attendance/$id/close")->assertNoContent();
        $this->assertSame(2, DB::table('attendance_records')->where('result', 'alfa')->count());
        $this->patchJson($review, ['action' => 'approve'])->assertNoContent();
        $this->patchJson($review, ['action' => 'reject'])->assertConflict();
        $this->assertDatabaseHas('attendance_records', ['id' => $row->id, 'result' => 'sakit']);
        $this->patchJson($review, ['action' => 'correct', 'result' => 'hadir'])->assertUnprocessable();
        $this->patchJson($review, ['action' => 'correct', 'result' => 'hadir', 'note' => 'Verifikasi guru'])->assertNoContent();
        $this->assertDatabaseHas('academic_events', ['actor_id' => $this->teacher->id, 'action' => 'correct', 'record_id' => $row->id]);
        $this->login($this->student);
        $this->getJson('/api/v1/academic/attendance')->assertJsonPath('summary.hadir', 1);
    }

    public function test_reminder_and_rejected_request(): void
    {
        $this->createEntry('schedules', ['mode' => 'online', 'status' => 'published', 'start_at' => now()->addMinutes(45)->toISOString()]);
        $this->getJson('/api/v1/academic/schedules')->assertJsonPath('items.0.reminder', false);
        $this->travel(15)->minutes();
        $this->getJson('/api/v1/academic/schedules')->assertJsonPath('items.0.reminder', true);
        $id = $this->createEntry('attendance');
        $this->login($this->student);
        $this->postJson("/api/v1/student/attendance/$id/requests", ['reason' => 'izin', 'note' => 'Izin keluarga'])->assertNoContent();
        $record = DB::table('attendance_records')->where('student_id', $this->student->id)->value('id');
        $this->login($this->teacher);
        $this->patchJson("/api/v1/admin/attendance/records/$record", ['action' => 'reject'])->assertNoContent();
        $this->login($this->student);
        $this->postJson("/api/v1/student/attendance/$id/check-in")->assertNoContent();
        $this->assertDatabaseHas('attendance_records', ['id' => $record, 'result' => 'hadir', 'decision' => 'rejected']);
    }

    public function test_cancel_schedule_and_reminder(): void
    {
        $input = ['mode' => 'offline', 'status' => 'published', 'title' => 'Belajar', 'start_at' => now()->addHour()->toISOString(), 'end_at' => now()->addHours(2)->toISOString()];
        $this->postJson('/api/v1/admin/academic/schedules', ['end_at' => now()->toISOString()] + $input)->assertUnprocessable();
        $id = $this->createEntry('schedules', $input);
        $s = $this->createEntry('attendance', ['schedule_id' => $id, 'start_at' => now()->addMinute()->toISOString()]);
        $this->postJson("/api/v1/admin/attendance/$s/open")->assertNoContent();
        $this->postJson('/api/v1/admin/academic/schedules', ['id' => $id, 'version' => 1, 'status' => 'cancelled'] + $input)->assertNoContent();
        $this->assertDatabaseHas('academic_entries', ['id' => $s, 'status' => 'cancelled']);
        $this->assertDatabaseHas('academic_notifications', ['entry_id' => $id, 'event' => 'cancelled']);
        $this->assertDatabaseMissing('academic_notifications', ['entry_id' => $id, 'event' => 'reminder', 'cancelled_at' => null]);
        $this->login($this->student);
        $this->getJson('/api/v1/academic/schedules')->assertJsonCount(0, 'items');
        $this->getJson('/api/v1/academic/attendance')->assertJsonCount(0, 'items');
        $this->postJson("/api/v1/student/attendance/$s/check-in")->assertConflict();
    }

    public function test_publication_and_attachment(): void
    {
        $class = StudyClass::create(['name' => 'B']);
        $this->student->classes()->attach($class);
        $base = ['status' => 'published', 'priority' => 'normal', 'pinned' => false];
        $id = $this->createEntry('announcements', ['class_ids' => [$class->id], 'pinned' => true, 'publish_at' => now()->addMinute()->toISOString(), 'file' => $this->pdf()] + $base);
        $this->createEntry('announcements', ['status' => 'draft'] + $base);
        $this->createEntry('announcements', $base);
        $this->login($this->student);
        $url = "/api/v1/academic/$id/attachment";
        $this->getJson($url)->assertNotFound();
        $this->travel(2)->minutes();
        $this->getJson($url)->assertOk();
        $this->getJson('/api/v1/academic/announcements')->assertJsonCount(2, 'items')->assertJsonPath('items.0.id', $id);
        $this->deleteJson("/api/v1/admin/academic/$id")->assertForbidden();
        $this->login($this->other);
        $this->getJson($url)->assertNotFound();
        $this->login($this->teacher);
        $this->deleteJson("/api/v1/admin/academic/$id")->assertNoContent();
        $this->getJson($url)->assertNotFound();
    }
}
