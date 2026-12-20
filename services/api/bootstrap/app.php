<?php

use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        apiPrefix: 'api/v1',
        then: fn () => Route::middleware('web')->prefix('api/v1')->group(base_path('routes/identity.php')),
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->redirectGuestsTo(fn (Request $request) => $request->is('api/v1/*') ? null : '/login');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => $request->is('api/v1/*') || $request->expectsJson());
        $exceptions->render(function (Throwable $error, Request $request) {
            if (! $request->is('api/v1/*')) {
                return null;
            }

            $status = match (true) {
                $error instanceof ValidationException => $error->status,
                $error instanceof AuthenticationException => 401,
                $error instanceof HttpExceptionInterface => $error->getStatusCode(),
                default => 500,
            };
            [$code, $message] = match ($status) {
                401 => ['UNAUTHENTICATED', $error instanceof HttpExceptionInterface && $error->getMessage() !== ''
                    ? $error->getMessage() : 'Silakan masuk kembali.'],
                403 => ['FORBIDDEN', 'Anda tidak memiliki akses.'],
                404 => ['NOT_FOUND', 'Data tidak ditemukan.'],
                405 => ['METHOD_NOT_ALLOWED', 'Metode permintaan tidak tersedia.'],
                409 => ['CONFLICT', $error->getMessage()],
                413 => ['REQUEST_TOO_LARGE', 'Ukuran permintaan terlalu besar.'],
                419 => ['SESSION_EXPIRED', 'Sesi sudah berakhir. Coba lagi.'],
                422 => ['VALIDATION_FAILED', 'Periksa kembali isian Anda.'],
                429 => ['TOO_MANY_REQUESTS', 'Terlalu banyak permintaan. Coba lagi nanti.'],
                503 => ['DEPENDENCY_UNAVAILABLE', 'Layanan sedang tidak tersedia.'],
                default => ['SERVER_ERROR', 'Permintaan belum dapat diproses.'],
            };
            $requestId = (string) Str::uuid();
            $body = ['message' => $message, 'code' => $code, 'request_id' => $requestId];
            if ($error instanceof ValidationException) {
                $body['errors'] = $error->errors();
            }
            $headers = $error instanceof HttpExceptionInterface ? $error->getHeaders() : [];

            return response()->json($body, $status, $headers + [
                'X-Request-ID' => $requestId,
                'Cache-Control' => 'no-store',
            ]);
        });
    })->create();
