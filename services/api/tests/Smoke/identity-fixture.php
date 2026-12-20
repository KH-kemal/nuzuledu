<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Contracts\Console\Kernel;

if (getenv('APP_ENV') !== 'testing') {
    fwrite(STDERR, "Fixture requires APP_ENV=testing\n");
    exit(1);
}

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$input = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
$admin = new User([
    'name' => 'Guru Uji NuzulEdu',
    'email' => $input['email'],
    'password' => $input['password'],
]);
$admin->role = User::ADMIN;
$admin->save();
