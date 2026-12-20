<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notice_reads', function (Blueprint $t) {
            $t->foreignId('user_id')->constrained();
            $t->string('event_key', 120);
            $t->timestamp('read_at');
            $t->primary(['user_id', 'event_key']);
        });
        Schema::table('users', fn (Blueprint $t) => $t->json('muted_notices')->nullable());
    }

    public function down(): void
    {
        Schema::dropIfExists('notice_reads');
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('muted_notices'));
    }
};
