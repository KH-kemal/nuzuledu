<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        RateLimiter::for('identity-login', fn (Request $request) => [
            Limit::perMinute(25)->by('ip:'.$request->ip()),
            Limit::perMinute(5)->by('account:'.self::accountLimit($request)),
        ]);
        RateLimiter::for('identity-reset', fn (Request $request) => [
            Limit::perMinute(20)->by('ip:'.$request->ip()),
            Limit::perMinute(5)->by('account:'.self::accountLimit($request)),
        ]);

        Gate::define('manage-students', fn (User $user) => $user->isAdmin());
    }

    private static function accountLimit(Request $request): string
    {
        $email = $request->input('email');

        return hash('sha256', (is_string($email) ? mb_strtolower(mb_substr(trim($email), 0, 254)) : '').'|'.$request->ip());
    }
}
