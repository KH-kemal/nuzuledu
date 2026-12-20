<?php

namespace App\Http\Controllers;

use App\Http\Requests\IdentityInput;
use App\Jobs\RequestAccountReset;
use App\Models\AccountEvent;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AccountPasswordController extends Controller
{
    public function requestLink(Request $request): Response
    {
        $input = $request->validate(['email' => ['required', 'email', 'max:254']]);
        abort_unless(RequestAccountReset::enqueue(mb_strtolower($input['email'])), 503);

        return response()->noContent(202);
    }

    public function reset(Request $request): Response
    {
        $input = $request->validate([
            'email' => ['required', 'email', 'max:254'],
            'token' => ['required', 'string', 'max:255'],
            'password' => IdentityInput::password(),
        ]);

        $status = DB::transaction(function () use ($input) {
            $account = User::whereRaw('LOWER(email) = ?', [mb_strtolower($input['email'])])
                ->where('active', true)->lockForUpdate()->first();

            if ($account === null) {
                return Password::INVALID_TOKEN;
            }

            return Password::reset([
                'email' => $account->email,
                'active' => true,
                'token' => $input['token'],
                'password' => $input['password'],
                'password_confirmation' => $input['password'],
            ], function (User $user, #[\SensitiveParameter] string $password) {
                $this->replacePassword($user, $password);
                AccountEvent::record($user, $user, 'password_reset');
                event(new PasswordReset($user));
            });
        });

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['token' => 'Tautan reset sudah tidak berlaku. Minta tautan baru.']);
        }

        return response()->noContent();
    }

    public function change(Request $request): Response
    {
        $input = $request->validate([
            'current_password' => IdentityInput::credential(),
            'password' => IdentityInput::password(),
        ]);
        $version = DB::transaction(function () use ($request, $input) {
            $user = User::lockForUpdate()->findOrFail($request->user()->id);
            abort_unless($user->active && $user->session_version === $request->session()->get('identity.version'), 401);

            if (! Hash::check($input['current_password'], $user->password)) {
                throw ValidationException::withMessages(['current_password' => 'Password saat ini tidak sesuai.']);
            }

            $this->replacePassword($user, $input['password']);
            Password::deleteToken($user);
            AccountEvent::record($user, $user, 'password_changed');

            return $user->session_version;
        });

        $request->session()->regenerate(true);
        $request->session()->put('identity.version', $version);

        return response()->noContent();
    }

    private function replacePassword(User $user, #[\SensitiveParameter] string $password): void
    {
        $user->password = $password;
        $user->session_version++;
        $user->setRememberToken(Str::random(60));
        $user->save();
    }
}
