<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('grades', function (Blueprint $table) {
            $table->id();
            $table->foreignId('submission_id')->constrained();
            $table->foreignId('grader_id')->constrained('users');
            $table->foreignId('publisher_id')->nullable()->constrained('users');
            $table->decimal('score', 8, 2)->nullable();
            $table->integer('max_score');
            $table->text('feedback')->nullable();
            $table->boolean('revision');
            $table->timestamp('revision_due_at')->nullable();
            $table->timestamp('created_at');
            $table->timestamp('published_at')->nullable();
            $table->index(['submission_id', 'published_at']);
        });
        Schema::table('submissions', function (Blueprint $table) {
            $table->foreignId('revision_grade_id')->nullable()->unique()->constrained('grades');
        });
        Schema::create('grade_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('grade_id')->unique()->constrained();
            $table->foreignId('recipient_id')->index()->constrained('users');
            $table->timestamp('created_at');
            $table->timestamp('read_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('grade_notifications');
        Schema::table('submissions', function (Blueprint $table) {
            $table->dropUnique(['revision_grade_id']);
            $table->dropConstrainedForeignId('revision_grade_id');
        });
        Schema::dropIfExists('grades');
    }
};
