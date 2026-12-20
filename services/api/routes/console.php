<?php

use App\Attendance;
use App\Http\Requests\IdentityInput;
use App\Jobs\GenerateReport;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Validator;

Schedule::call([GenerateReport::class, 'expire'])->name('report-expiry')->hourly()->withoutOverlapping(10);
Schedule::call([Attendance::class, 'sync'])->name('attendance-sync')->everyMinute()->withoutOverlapping(5);

Artisan::command('identity:create-admin {email} {--name=}', function () {
    if (! $this->input->isInteractive()) {
        $this->error('Jalankan perintah secara interaktif untuk memasukkan password.');

        return 1;
    }

    if (User::withTrashed()->where('role', User::ADMIN)->exists()) {
        $this->error('Akun guru/admin sudah dibuat. Gunakan pemulihan password bila diperlukan.');

        return 1;
    }

    $email = mb_strtolower(trim($this->argument('email')));
    $name = trim((string) ($this->option('name') ?: $this->ask('Nama guru')));
    $identityValidator = Validator::make(['email' => $email, 'name' => $name], [
        'name' => ['required', 'string', 'max:120'],
        'email' => ['required', 'email', 'max:254'],
    ]);
    if ($identityValidator->fails()) {
        foreach ($identityValidator->errors()->all() as $message) {
            $this->error($message);
        }

        return 1;
    }
    $identity = $identityValidator->validated();

    if (User::withTrashed()->whereRaw('LOWER(email) = ?', [$email])->exists()) {
        $this->error('Email sudah terdaftar.');

        return 1;
    }

    $this->info('Gunakan password minimal 12 karakter dan maksimal 72 byte. Konfirmasi harus sama.');
    $passwordValidator = Validator::make([
        'password' => $this->secret('Password', false),
        'password_confirmation' => $this->secret('Ulangi password', false),
    ], ['password' => IdentityInput::password()]);

    if ($passwordValidator->fails()) {
        foreach ($passwordValidator->errors()->all() as $message) {
            $this->error($message);
        }

        return 1;
    }

    $password = $passwordValidator->validated()['password'];

    $admin = new User($identity + ['password' => $password]);
    $admin->role = User::ADMIN;
    $admin->save();
    $this->info('Akun admin dibuat.');

    return 0;
})->purpose('Membuat akun guru/admin secara interaktif');
