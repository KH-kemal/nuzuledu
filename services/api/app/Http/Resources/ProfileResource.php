<?php

namespace App\Http\Resources;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProfileResource extends JsonResource
{
    public function withResponse(Request $request, JsonResponse $response): void
    {
        $response->headers->set('Cache-Control', 'private, no-store');
    }

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'role' => $this->role,
            'theme' => $this->theme ?? 'light',
            'reduced_motion' => (bool) $this->reduced_motion,
            'bio' => $this->bio,
            'avatar_url' => $this->avatar_path === null ? null : '/api/v1/me/avatar?v='.substr(hash('sha256', $this->avatar_path), 0, 16),
            'student_number' => $this->student_number,
            'classes' => ClassResource::collection($this->resource->loadMissing('classes')->classes),
        ];
    }
}
