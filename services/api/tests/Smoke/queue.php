<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Queue\CallQueuedClosure;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;

require __DIR__.'/../../vendor/autoload.php';
$application = require __DIR__.'/../../bootstrap/app.php';
$application->make(Kernel::class)->bootstrap();

$key = 'foundation:queue:'.bin2hex(random_bytes(12));
Bus::dispatch(CallQueuedClosure::create(static function () use ($key): void {
    Cache::put($key, 'processed', 60);
})->onConnection('redis'));

$until = microtime(true) + 15;
do {
    if (Cache::get($key) === 'processed') {
        Cache::forget($key);
        echo "Laravel memproses antrean Redis.\n";
        exit(0);
    }
    usleep(250_000);
} while (microtime(true) < $until);

fwrite(STDERR, "Pekerja Laravel belum menyelesaikan job dalam 15 detik.\n");
exit(1);
