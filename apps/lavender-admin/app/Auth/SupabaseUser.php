<?php

namespace App\Auth;

use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasAvatar;
use Filament\Models\Contracts\HasName;
use Filament\Panel;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Session-backed user for the Filament panel. There is no Laravel user table (D-2);
 * this object is rebuilt from the session on every request.
 */
final class SupabaseUser implements Authenticatable, FilamentUser, HasAvatar, HasName
{
    public function __construct(
        public readonly string $id,
        public readonly string $email,
    ) {}

    public function getKey(): string
    {
        return $this->id;
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $panel->getId() === 'admin';
    }

    public function getFilamentAvatarUrl(): ?string
    {
        return null;
    }

    public function receivesBroadcastNotificationsOn(): string
    {
        return 'supabase.'.$this->id;
    }

    public function getFilamentName(): string
    {
        return $this->email;
    }

    public function getAuthIdentifierName(): string
    {
        return 'id';
    }

    public function getAuthIdentifier(): string
    {
        return $this->id;
    }

    public function getAuthPasswordName(): string
    {
        return 'password';
    }

    public function getAuthPassword(): string
    {
        return '';
    }

    public function getRememberToken(): ?string
    {
        return null;
    }

    public function setRememberToken($value): void
    {
        // "remember me" has no storage backing; the Supabase refresh token does the job.
    }

    public function getRememberTokenName(): string
    {
        return '';
    }
}
