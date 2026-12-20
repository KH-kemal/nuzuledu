<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

final class Worker
{
    public static function call(string $endpoint, array $data, int $timeout = 4): string
    {
        $id = (string) Str::uuid();
        $response = Http::connectTimeout(1)->timeout($timeout)->withoutRedirecting()
            ->withToken((string) config('services.worker.token'))->withHeader('X-Request-ID', $id)
            ->post(rtrim(config('services.worker.url'), '/').'/internal/'.$endpoint, $data);
        if (! $response->ok() || $response->header('X-Request-ID') !== $id) {
            throw new \RuntimeException('Layanan internal belum tersedia.');
        }

        return $response->body();
    }
}
