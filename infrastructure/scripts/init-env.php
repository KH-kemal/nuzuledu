<?php

declare(strict_types=1);

$mode = $argv[1] ?? 'dev';
if (! in_array($mode, ['dev', 'test'], true)) {
    fwrite(STDERR, "Gunakan init-env.php [dev|test].\n");
    exit(1);
}

$root = dirname(__DIR__, 2);
$name = $mode === 'test' ? '.env.test' : '.env';
$path = $root.'/'.$name;
$template = parse_ini_file($root.'/.env.example', scanner_mode: INI_SCANNER_RAW);
if ($template === false) {
    exit(1);
}

$values = array_replace($template, [
    'APP_PORT' => $mode === 'test' ? '18080' : $template['APP_PORT'],
    'MAILPIT_PORT' => $mode === 'test' ? '18025' : $template['MAILPIT_PORT'],
    'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)),
    'POSTGRES_PASSWORD' => bin2hex(random_bytes(32)),
    'DB_PASSWORD' => bin2hex(random_bytes(32)),
    'REDIS_PASSWORD' => bin2hex(random_bytes(32)),
    'WORKER_TOKEN' => bin2hex(random_bytes(32)),
]);

umask(0077);
$file = @fopen($path, 'x');
if ($file === false) {
    fwrite(STDERR, "Tidak dapat membuat {$name}. File yang sudah ada dipertahankan.\n");
    exit(1);
}

$lines = [];
foreach ($values as $key => $value) {
    $lines[] = "{$key}={$value}";
}
$content = implode("\n", $lines)."\n";
$bytesWritten = fwrite($file, $content);
fclose($file);
if ($bytesWritten !== strlen($content)) {
    fwrite(STDERR, "Gagal menulis seluruh isi {$name}.\n");
    exit(1);
}

echo "{$name} siap.\n";
