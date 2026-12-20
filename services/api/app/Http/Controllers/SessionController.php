<?php

namespace App\Http\Controllers;

use App\Http\Requests\IdentityInput;
use App\Http\Resources\ProfileResource;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

class SessionController extends Controller
{
    public function store(Request $request): ProfileResource
    {
        $credentials = $request->validate([
            'email' => ['required', 'email', 'max:254'],
            'password' => IdentityInput::credential(),
        ]);
        $account = User::forEmail($credentials['email']);
        $credentials['email'] = $account?->email ?? mb_strtolower($credentials['email']);
        $credentials['active'] = true;

        abort_unless(Auth::guard('web')->attempt($credentials), 401, 'Email atau password tidak valid.');

        $request->session()->regenerate();
        $user = $request->user();
        $request->session()->put('identity.version', $user->session_version);

        return new ProfileResource($user);
    }

    public function destroy(Request $request): Response
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->noContent();
    }
}
