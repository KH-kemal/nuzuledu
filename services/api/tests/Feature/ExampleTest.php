<?php

namespace Tests\Feature;

use Tests\TestCase;

class ExampleTest extends TestCase
{
    public function test_laravel_boots_without_external_dependencies(): void
    {
        $response = $this->get('/up');

        $response->assertStatus(200);
    }
}
