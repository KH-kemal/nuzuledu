<?php

namespace Tests\Feature;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class HealthTest extends TestCase
{
    public function test_reports_readiness_and_propagates_the_request_id(): void
    {
        config(['services.worker.url' => 'http://worker:8080', 'services.worker.token' => 'test-worker-token']);
        DB::shouldReceive('selectOne')->with('select 1')->once()->andReturn((object) ['?column?' => 1]);
        Redis::shouldReceive('connection->ping')->once()->andReturn('PONG');
        Http::preventStrayRequests();
        Http::fake([
            'http://worker:8080/internal/health' => function (Request $request) {
                $this->assertTrue($request->hasHeader('Authorization', 'Bearer test-worker-token'));

                return Http::response('', 204, ['X-Request-ID' => $request->header('X-Request-ID')[0]]);
            },
        ]);

        $response = $this->getJson('/api/v1/health', ['X-Request-ID' => 'provided-by-client']);
        $requestId = $response->json('request_id');
        $this->assertTrue(Str::isUuid($requestId));
        $response->assertOk()->assertExactJson(['status' => 'ready', 'request_id' => $requestId])
            ->assertHeader('X-Request-ID', $requestId);
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
    }

    public static function failures(): array
    {
        return [['postgres'], ['redis'], ['worker']];
    }

    #[DataProvider('failures')]
    public function test_dependency_failure_returns_a_generic_error(string $dependency): void
    {
        config(['services.worker.url' => 'http://worker:8080']);
        $database = DB::shouldReceive('selectOne')->once();
        if ($dependency === 'postgres') {
            $database->andThrow(new RuntimeException('private connection detail'));
        } else {
            $database->andReturn((object) ['?column?' => 1]);
            $redis = Redis::shouldReceive('connection->ping')->once();
            if ($dependency === 'redis') {
                $redis->andThrow(new RuntimeException('private connection detail'));
            } else {
                $redis->andReturn('PONG');
            }
        }
        Http::preventStrayRequests();
        Http::fake(['http://worker:8080/internal/health' => Http::response('private worker detail', 503)]);
        Log::spy();

        $response = $this->getJson('/api/v1/health');
        $requestId = $response->json('request_id');
        $this->assertTrue(Str::isUuid($requestId));
        $response->assertStatus(503)->assertExactJson([
            'status' => 'unavailable',
            'code' => 'DEPENDENCY_UNAVAILABLE',
            'message' => 'Layanan sedang tidak tersedia.',
            'request_id' => $requestId,
        ])->assertHeader('X-Request-ID', $requestId);
        Log::shouldHaveReceived('warning')->once()->withArgs(fn ($message, $context) => $context === [
            'dependency' => $dependency,
            'request_id' => $requestId,
            'exception_type' => RuntimeException::class,
        ]);
    }
}
