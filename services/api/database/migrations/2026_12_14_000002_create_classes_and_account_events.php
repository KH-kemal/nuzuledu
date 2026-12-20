<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('classes', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);
            $table->timestamps();
            $table->softDeletes();
        });
        DB::statement('CREATE UNIQUE INDEX classes_active_name_unique ON classes (LOWER(name)) WHERE deleted_at IS NULL');

        Schema::create('class_students', function (Blueprint $table) {
            $table->foreignId('class_id')->constrained('classes')->restrictOnDelete();
            $table->foreignId('student_id')->constrained('users')->restrictOnDelete();
            $table->primary(['class_id', 'student_id']);
            $table->index('student_id');
        });

        Schema::create('account_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subject_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 48);
            $table->timestamps();
            $table->index(['subject_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('account_events');
        Schema::dropIfExists('class_students');
        Schema::dropIfExists('classes');
    }
};
