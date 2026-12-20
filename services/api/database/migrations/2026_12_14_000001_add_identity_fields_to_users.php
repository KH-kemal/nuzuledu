<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->enum('role', ['admin', 'student'])->default('student');
            $table->boolean('active')->default(true);
            $table->unsignedInteger('session_version')->default(0);
            $table->string('student_number', 40)->nullable()->unique();
            $table->string('bio', 500)->nullable();
            $table->string('avatar_path')->nullable();
            $table->softDeletes();
            $table->index(['role', 'deleted_at', 'active', 'id']);
        });
        DB::statement('CREATE UNIQUE INDEX users_normalized_email_unique ON users (LOWER(email))');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX users_normalized_email_unique');
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['role', 'deleted_at', 'active', 'id']);
            $table->dropUnique(['student_number']);
            $table->dropColumn(['role', 'active', 'session_version', 'student_number', 'bio', 'avatar_path']);
            $table->dropSoftDeletes();
        });
    }
};
