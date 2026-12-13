<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Passport\Contracts\OAuthenticatable;
use Laravel\Passport\HasApiTokens;

#[Fillable(['name', 'email', 'password', 'role'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements OAuthenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    public const ROLE_ADMIN = 'admin';
    public const ROLE_MANAGER = 'manager';
    public const ROLE_CA = 'ca';

    public function normalizedRole(): string
    {
        $role = strtolower((string) ($this->role ?: self::ROLE_ADMIN));
        if ($role === 'staff') {
            return self::ROLE_MANAGER;
        }
        return in_array($role, [self::ROLE_ADMIN, self::ROLE_MANAGER, self::ROLE_CA], true)
            ? $role
            : self::ROLE_ADMIN;
    }

    public function isAdmin(): bool
    {
        return $this->normalizedRole() === self::ROLE_ADMIN;
    }

    public function isManager(): bool
    {
        return $this->normalizedRole() === self::ROLE_MANAGER;
    }

    public function isCa(): bool
    {
        return $this->normalizedRole() === self::ROLE_CA;
    }

    /**
     * Admin and CA can view financial reports and CA exports. Manager cannot.
     */
    public function canViewReports(): bool
    {
        return $this->isAdmin() || $this->isCa();
    }

    /**
     * Admin and CA can view revenue/expense total sums. Manager cannot.
     */
    public function canViewTotals(): bool
    {
        return $this->isAdmin() || $this->isCa();
    }

    /**
     * Admin and CA can view Owner Drawings (for equity audit). Manager cannot.
     */
    public function canViewDrawings(): bool
    {
        return $this->isAdmin() || $this->isCa();
    }

    /**
     * Admin and Manager can create/edit invoices, expenses, advances, clients, and rooms. CA is read-only.
     */
    public function canWriteOperations(): bool
    {
        return $this->isAdmin() || $this->isManager();
    }

    public function roleLabel(): string
    {
        return match ($this->normalizedRole()) {
            self::ROLE_ADMIN => 'Admin',
            self::ROLE_MANAGER => 'Manager',
            self::ROLE_CA => 'CA / Auditor',
            default => 'Admin',
        };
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
        ];
    }
}
