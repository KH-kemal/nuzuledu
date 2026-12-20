<?php

namespace Tests\Unit;

use Tests\TestCase;

class ExampleTest extends TestCase
{
    public function test_suite_uses_isolated_database_and_drivers(): void
    {
        $this->assertTrue(app()->environment('testing'));
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertSame('array', config('cache.default'));
        $this->assertSame('array', config('session.driver'));
        $this->assertSame('array', config('mail.default'));
        $this->assertSame('sync', config('queue.default'));
    }

    public function test_private_disks_have_distinct_roots_and_no_public_link(): void
    {
        $this->assertSame(storage_path('app/private'), config('filesystems.disks.local.root'));
        $this->assertSame(storage_path('app/exports'), config('filesystems.disks.exports.root'));
        $this->assertFalse(config('filesystems.disks.local.serve'));
        $this->assertSame([], config('filesystems.links'));
    }
}
