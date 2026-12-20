<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['subject_id', 'actor_id', 'action'])]
class AccountEvent extends Model
{
    public static function record(User $subject, ?User $actor, string $action): void
    {
        static::create([
            'subject_id' => $subject->id,
            'actor_id' => $actor?->id,
            'action' => $action,
        ]);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id')->withTrashed();
    }
}
