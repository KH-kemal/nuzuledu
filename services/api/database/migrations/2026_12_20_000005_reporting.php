<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->enum('theme', ['light', 'dark'])->default('light');
            $t->boolean('reduced_motion')->default(false);
        });
        Schema::table('learning_items', fn (Blueprint $t) => $t->decimal('weight', 8, 2)->default(1));
        Schema::create('site_settings', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('subject')->nullable();
            $t->string('teacher')->nullable();
            $t->string('logo')->nullable();
            $t->foreignId('actor_id')->constrained('users');
            $t->timestamp('created_at');
        });
        Schema::create('report_jobs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('owner_id')->constrained('users');
            $t->uuid('request_key');
            $t->unique(['owner_id', 'request_key']);
            $t->string('kind');
            $t->enum('format', ['csv', 'xlsx']);
            $t->enum('status', ['queued', 'processing', 'completed', 'failed', 'expired'])->index();
            $t->json('filters');
            $t->string('path')->nullable();
            $t->string('error')->nullable();
            $t->timestamp('expires_at')->nullable()->index();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('report_jobs');
        Schema::dropIfExists('site_settings');
        Schema::table('learning_items', fn (Blueprint $t) => $t->dropColumn('weight'));
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['theme', 'reduced_motion']));
    }
};
