<?php

namespace App\Http\Resources;

use App\Models\AccountEvent;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StudentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'student_number' => $this->student_number,
            'bio' => $this->bio,
            'active' => $this->active,
            'classes' => ClassResource::collection($this->whenLoaded('classes')),
            'history' => $this->whenLoaded('accountEvents', fn () => $this->accountEvents->map(
                fn (AccountEvent $event) => [
                    'action' => $event->action,
                    'at' => $event->created_at->toISOString(),
                    'actor_name' => $event->actor?->name,
                ],
            )),
        ];
    }
}
