<?php

namespace App\Http\Controllers;

use App\Http\Requests\IdentityInput;
use App\Http\Resources\ProfileResource;
use App\Models\AccountEvent;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class ProfileController extends Controller
{
    public function show(Request $request): ProfileResource
    {
        return new ProfileResource($request->user());
    }

    public function update(Request $request): ProfileResource
    {
        IdentityInput::only($request, ['name', 'bio']);
        $input = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'bio' => ['sometimes', 'nullable', 'string', 'max:500'],
        ]);

        $user = DB::transaction(function () use ($request, $input) {
            $user = $this->lockOwner($request);
            $user->fill($input);
            if ($user->isDirty()) {
                $user->save();
                AccountEvent::record($user, $user, 'profile_updated');
            }

            return $user;
        });

        return new ProfileResource($user);
    }

    public function avatar(Request $request): StreamedResponse
    {
        $path = $request->user()->avatar_path;
        $disk = Storage::disk('local');
        abort_if($path === null || ! $disk->exists($path), 404);
        $mime = $disk->mimeType($path);
        abort_unless(in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true), 404);

        return $disk->response($path, null, [
            'Cache-Control' => 'private, no-store',
            'Content-Type' => $mime,
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function uploadAvatar(Request $request): ProfileResource
    {
        $input = $request->validate([
            'avatar' => ['required', 'image', 'mimetypes:image/jpeg,image/png,image/webp', 'max:2048', 'dimensions:max_width=4096,max_height=4096'],
        ]);
        $path = $input['avatar']->store('avatars', 'local');
        abort_if($path === false, 503);

        try {
            [$user, $previous] = DB::transaction(function () use ($request, $path) {
                $user = $this->lockOwner($request);
                $previous = $user->avatar_path;
                $user->avatar_path = $path;
                $user->save();
                AccountEvent::record($user, $user, 'avatar_updated');

                return [$user, $previous];
            });
        } catch (Throwable $error) {
            $this->removeFile($path);
            throw $error;
        }
        $this->removeFile($previous);

        return new ProfileResource($user);
    }

    public function deleteAvatar(Request $request): Response
    {
        $path = DB::transaction(function () use ($request) {
            $user = $this->lockOwner($request);
            $path = $user->avatar_path;
            if ($path !== null) {
                $user->avatar_path = null;
                $user->save();
                AccountEvent::record($user, $user, 'avatar_removed');
            }

            return $path;
        });
        $this->removeFile($path);

        return response()->noContent();
    }

    private function lockOwner(Request $request): User
    {
        $user = User::lockForUpdate()->findOrFail($request->user()->id);
        abort_unless($user->active && $user->session_version === $request->session()->get('identity.version'), 401);

        return $user;
    }

    private function removeFile(?string $path): void
    {
        if ($path === null) {
            return;
        }
        try {
            if (! Storage::disk('local')->delete($path)) {
                Log::warning('Private avatar cleanup failed');
            }
        } catch (Throwable $error) {
            Log::warning('Private avatar cleanup failed', ['type' => $error::class]);
        }
    }
}
