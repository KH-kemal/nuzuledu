<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('learning_items', function (Blueprint $t) {
            $t->id();
            $t->enum('kind', ['chapters', 'materials', 'assignments']);
            $t->string('title');
            $t->text('body')->nullable();
            $t->text('link')->nullable();
            $t->integer('position');
            $t->enum('status', ['draft', 'hidden', 'published']);
            $t->timestamp('publish_at')->nullable();
            $t->index(['kind', 'status', 'publish_at']);
            foreach (['chapter_id', 'material_id'] as $key) {
                $t->foreignId($key)->nullable()->index()->constrained('learning_items');
            }
            foreach (['required', 'late', 'resubmit'] as $key) {
                $t->boolean($key)->default(false);
            }
            $t->timestamp('due_at')->nullable()->index();
            $t->integer('max_score')->nullable();
            $t->integer('max_mb')->nullable();
            $t->string('extensions')->nullable();
            $t->timestamps();
            $t->softDeletes();
        });
        Schema::create('learning_targets', function (Blueprint $t) {
            $t->foreignId('item_id')->constrained('learning_items');
            $t->foreignId('class_id')->index()->constrained('classes');
            $t->primary(['item_id', 'class_id']);
        });
        Schema::create('material_progress', function (Blueprint $t) {
            $t->foreignId('material_id')->constrained('learning_items');
            $t->foreignId('student_id')->index()->constrained('users');
            $t->timestamp('completed_at')->nullable();
            $t->timestamp('last_opened_at', 6);
            $t->primary(['material_id', 'student_id']);
        });
        Schema::create('submissions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('assignment_id')->constrained('learning_items');
            $t->foreignId('student_id')->index()->constrained('users');
            $t->integer('version');
            $t->uuid('request_key');
            $t->text('text')->nullable();
            $t->text('link')->nullable();
            $t->timestamp('submitted_at');
            $t->timestamp('original_due_at');
            $t->boolean('late');
            foreach (['version', 'request_key'] as $key) {
                $t->unique(['assignment_id', 'student_id', $key]);
            }
        });
        Schema::create('learning_files', function (Blueprint $t) {
            $t->id();
            $t->foreignId('item_id')->index()->constrained('learning_items');
            $t->foreignId('submission_id')->nullable()->unique()->constrained();
            $t->string('path')->unique();
            $t->string('name');
            $t->string('mime');
            $t->integer('bytes');
            $t->foreignId('owner_id')->constrained('users');
            $t->softDeletes();
        });
    }

    public function down(): void
    {
        foreach (['learning_files', 'submissions', 'material_progress', 'learning_targets', 'learning_items'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
