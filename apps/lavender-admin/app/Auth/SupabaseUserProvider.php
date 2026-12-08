<?php

namespace App\Auth;

use App\Services\Supabase\SupabaseAuth;
use App\Services\Supabase\SupabaseException;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\UserProvider;

/**
 * Resolves the panel user from the session token pair, refreshing an expiring access
 * token on the way. Credential checks are done by GoTrue inside the login page, so the
 * two credential methods are intentionally inert.
 */
final class SupabaseUserProvider implements UserProvider
{
    public function __construct(private readonly SupabaseAuth $auth) {}

    public function retrieveById($identifier): ?Authenticatable
    {
        $user = $this->auth->currentUser();

        if (($user === null) || ($user->getAuthIdentifier() !== (string) $identifier)) {
            return null;
        }

        if ($this->auth->isExpiring()) {
            try {
                $this->auth->refresh();
            } catch (SupabaseException) {
                $this->auth->forget();

                return null;
            }
        }

        return $user;
    }

    public function retrieveByToken($identifier, #[\SensitiveParameter] $token): ?Authenticatable
    {
        return null;
    }

    public function updateRememberToken(Authenticatable $user, #[\SensitiveParameter] $token): void
    {
        //
    }

    public function retrieveByCredentials(#[\SensitiveParameter] array $credentials): ?Authenticatable
    {
        return null;
    }

    public function validateCredentials(Authenticatable $user, #[\SensitiveParameter] array $credentials): bool
    {
        return false;
    }

    public function rehashPasswordIfRequired(Authenticatable $user, #[\SensitiveParameter] array $credentials, bool $force = false): void
    {
        //
    }
}
