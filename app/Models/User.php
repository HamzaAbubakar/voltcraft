<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password', 'is_admin', 'accessible_pages'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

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
            'is_admin' => 'boolean',
            'is_developer' => 'boolean',
            'accessible_pages' => 'array',
        ];
    }

    public function isDeveloper(): bool
    {
        return (bool) $this->is_developer;
    }

    public function canAccessPage(string $page): bool
    {
        return $page === 'dashboard'
            || $this->is_admin
            || in_array($page, $this->accessible_pages ?? [], true);
    }

    public function notificationDevices()
    {
        return $this->hasMany(NotificationDevice::class);
    }
}
