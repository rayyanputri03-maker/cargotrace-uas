<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function normalizedRole(): string
    {
        $role = strtolower((string) ($this->role ?? 'customer'));
        return match ($role) {
            'administrator' => 'admin',
            'logistics_operator', 'logistics operator' => 'operator',
            default => $role,
        };
    }

    public function hasRole(string ...$roles): bool
    {
        $normalized = array_map(fn ($r) => strtolower($r), $roles);
        return in_array($this->normalizedRole(), $normalized, true);
    }

    public function isAdmin(): bool
    {
        return $this->normalizedRole() === 'admin';
    }

    public function isOperator(): bool
    {
        return $this->normalizedRole() === 'operator';
    }

    public function isCustomer(): bool
    {
        return $this->normalizedRole() === 'customer';
    }

    public function shipments(): HasMany
    {
        return $this->hasMany(Shipment::class);
    }

    public function cargoNotifications(): HasMany
    {
        return $this->hasMany(CargoNotification::class, 'user_id');
    }
}
