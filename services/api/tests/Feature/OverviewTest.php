<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OverviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_access_reminders_and_fallback(): void
    {
        Http::fake(['*' => Http::response([], 503)]);
        $student = User::factory()->create(['role' => 'student', 'active' => true])->refresh();
        $other = User::factory()->create(['role' => 'student', 'active' => true])->refresh();
        $this->actingAs($student)->withSession(['identity.version' => $student->session_version]);
        $data = ['kind' => 'assignments', 'position' => 1, 'status' => 'published', 'title' => 'Praktik', 'due_at' => now()->addHour(), 'publish_at' => now()->subHour()];
        $id = DB::table('learning_items')->insertGetId($data);
        DB::table('learning_items')->insert(['status' => 'draft', 'title' => 'Rahasia'] + $data);
        DB::table('learning_items')->insert(['publish_at' => now()->addDay(), 'title' => 'Rahasia'] + $data);
        $this->getJson('/api/v1/dashboard')->assertOk()->assertJsonPath('tasks', 1)->assertJsonPath('stats.metrics', null)->assertDontSee('Rahasia');
        $this->getJson('/api/v1/monitoring?student_id='.$other->id)->assertJsonCount(1, 'items')->assertJsonPath('items.0.id', $student->id);
        $this->getJson('/api/v1/calendar?from='.now()->subDay()->toDateString().'&to='.now()->addDay()->toDateString())->assertJsonCount(1, 'items');
        $this->getJson('/api/v1/calendar?from=2026-01-01&to=2026-04-01')->assertUnprocessable();
        $url = '/api/v1/notifications';
        $this->getJson($url)->assertJsonPath('unread', 2)->assertDontSee('Rahasia');
        $this->postJson($url.'/read', ['key' => 'unknown'])->assertNotFound();
        foreach ([1, 2] as $i) {
            $this->postJson($url.'/read', ['all' => true])->assertNoContent();
        }
        $this->assertDatabaseCount('notice_reads', 2);
        $this->getJson($url)->assertJsonPath('unread', 0);
        $this->actingAs($other);
        $this->getJson($url)->assertJsonPath('unread', 2);
        $this->patchJson($url.'/preferences', ['muted' => ['reminders']])->assertNoContent();
        $this->getJson($url)->assertJsonPath('unread', 1);
        DB::table('learning_items')->where('id', $id)->update(['status' => 'hidden']);
        $this->getJson($url)->assertJsonCount(0, 'items');
    }
}
