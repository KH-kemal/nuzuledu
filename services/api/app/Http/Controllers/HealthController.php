<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class HealthController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $requestId = (string) Str::uuid();
        $headers = ['X-Request-ID' => $requestId, 'Cache-Control' => 'no-store'];
        $dependency = 'postgres';

        try {
            DB::selectOne('select 1');

            $dependency = 'redis';
            Redis::connection()->ping();

            $dependency = 'worker';
            $response = Http::connectTimeout(1)
                ->timeout(2)
                ->withoutRedirecting()
                ->withToken((string) config('services.worker.token'))
                ->withHeader('X-Request-ID', $requestId)
                ->get(rtrim(config('services.worker.url'), '/').'/internal/health');

            if ($response->status() !== 204 || $response->header('X-Request-ID') !== $requestId) {
                throw new RuntimeException('Unexpected response from the worker.');
            }
        } catch (Throwable $exception) {
            Log::warning('Dependency readiness check failed', [
                'dependency' => $dependency,
                'request_id' => $requestId,
                'exception_type' => $exception::class,
            ]);

            return response()->json([
                'status' => 'unavailable',
                'message' => 'Layanan sedang tidak tersedia.',
                'code' => 'DEPENDENCY_UNAVAILABLE',
                'request_id' => $requestId,
            ], 503, $headers);
        }

        return response()->json(['status' => 'ready', 'request_id' => $requestId], 200, $headers);
    }
}
