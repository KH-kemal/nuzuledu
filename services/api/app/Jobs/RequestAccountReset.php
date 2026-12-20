<?php

namespace App\Jobs;

use App\Models\User;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Throwable;

class RequestAccountReset implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public function __construct(private string $email, private ?int $studentId = null) {}

    public static function enqueue(string $email, ?int $studentId = null): bool
    {
        try {
            static::dispatch($email, $studentId);

            return true;
        } catch (Throwable $error) {
            Log::warning('Account reset could not be queued', ['student_id' => $studentId, 'type' => $error::class]);

            return false;
        }
    }

    public function handle(): void
    {
        DB::transaction(function () {
            $query = User::query()
                ->whereRaw('LOWER(email) = ?', [mb_strtolower($this->email)])
                ->where('active', true);
            if ($this->studentId !== null) {
                $query->whereKey($this->studentId)->where('role', User::STUDENT);
            }
            $account = $query->lockForUpdate()->first();

            if ($account !== null) {
                Password::sendResetLink(['email' => $account->email, 'active' => true]);
            }
        });
    }
}
