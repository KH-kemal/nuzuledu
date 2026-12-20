<?php

namespace App\Models;

use App\Notifications\AccountResetLink;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password', 'bio', 'student_number'])]
#[Hidden(['password', 'remember_token', 'session_version', 'avatar_path'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, SoftDeletes;

    public const string ADMIN = 'admin';

    public const string STUDENT = 'student';

    public function isAdmin(): bool
    {
        return $this->role === self::ADMIN;
    }

    public static function forEmail(string $email): ?self
    {
        return static::whereRaw('LOWER(email) = ?', [mb_strtolower(trim($email))])->first();
    }

    public function classes(): BelongsToMany
    {
        return $this->belongsToMany(StudyClass::class, 'class_students', 'student_id', 'class_id')->orderBy('classes.name');
    }

    public function accountEvents(): HasMany
    {
        return $this->hasMany(AccountEvent::class, 'subject_id');
    }

    public function sendPasswordResetNotification(#[\SensitiveParameter] $token): void
    {
        $this->notify((new AccountResetLink($token))->afterCommit());
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'active' => 'boolean',
            'session_version' => 'integer',
        ];
    }
}
