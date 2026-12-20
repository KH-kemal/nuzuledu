<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('academic_entries', function (Blueprint $t) {
            $t->id();
            $t->enum('kind', ['schedules', 'announcements', 'attendance']);
            $t->string('title');
            $t->text('body')->nullable();
            $t->enum('status', ['draft', 'published', 'cancelled', 'scheduled', 'open', 'closed']);
            $t->foreignId('schedule_id')->nullable()->index()->constrained('academic_entries');
            foreach (['start_at', 'end_at', 'cutoff_at', 'publish_at', 'opened_at', 'closed_at'] as $key) {
                $t->timestamp($key)->nullable();
            }
            $t->index(['kind', 'status', 'start_at']);
            $t->index(['kind', 'status', 'publish_at']);
            $t->string('mode')->nullable();
            $t->string('location')->nullable();
            $t->text('link')->nullable();
            $t->string('priority')->nullable();
            $t->boolean('pinned')->default(false);
            $t->integer('version')->default(1);
            $t->string('path')->nullable();
            $t->string('filename')->nullable();
            $t->timestamps();
            $t->softDeletes();
        });
        Schema::create('academic_targets', function (Blueprint $t) {
            $t->foreignId('entry_id')->constrained('academic_entries');
            $t->foreignId('class_id')->index()->constrained('classes');
            $t->primary(['entry_id', 'class_id']);
        });
        Schema::create('attendance_records', function (Blueprint $t) {
            $t->id();
            $t->foreignId('session_id')->constrained('academic_entries');
            $t->foreignId('student_id')->index()->constrained('users');
            $t->unique(['session_id', 'student_id']);
            $t->enum('result', ['hadir', 'terlambat', 'izin', 'sakit', 'alfa'])->nullable();
            $t->timestamp('checked_at')->nullable();
            $t->enum('reason', ['izin', 'sakit'])->nullable();
            $t->enum('decision', ['pending', 'approved', 'rejected'])->nullable();
            $t->text('note')->nullable();
            $t->text('review_note')->nullable();
            $t->string('path')->nullable();
            $t->string('filename')->nullable();
        });
        Schema::create('academic_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('entry_id')->index()->constrained('academic_entries');
            $t->foreignId('actor_id')->nullable()->constrained('users');
            $t->foreignId('record_id')->nullable()->constrained('attendance_records');
            $t->string('action');
            $t->json('detail');
            $t->timestamp('created_at');
        });
        Schema::create('academic_notifications', function (Blueprint $t) {
            $t->id();
            $t->foreignId('entry_id')->constrained('academic_entries');
            $t->integer('version');
            $t->string('event');
            $t->timestamp('available_at')->index();
            $t->timestamp('cancelled_at')->nullable();
            $t->unique(['entry_id', 'version', 'event']);
        });
    }

    public function down(): void
    {
        foreach (['academic_notifications', 'academic_events', 'attendance_records', 'academic_targets', 'academic_entries'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
