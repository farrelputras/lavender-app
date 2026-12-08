<?php

namespace App\Services\Supabase;

use App\Auth\SupabaseUser;

/**
 * Owns the Supabase token pair in the Laravel session: there is no user table (D-2).
 * Every panel request carries the logged-in user's JWT (D-3).
 */
final class SupabaseAuth
{
    public function __construct(private readonly SupabaseClient $client) {}

    public function login(string $email, string $password): SupabaseUser
    {
        $data = $this->client->passwordGrant($email, $password);
        $this->storeTokens($data);

        $user = $data['user'] ?? [];
        $id = $user['id'] ?? null;

        if (blank($id)) {
            throw new SupabaseException('Supabase login returned no user id.');
        }

        session([
            'supabase.user_id' => $id,
            'supabase.user_email' => $user['email'] ?? $email,
        ]);

        return new SupabaseUser((string) $id, (string) ($user['email'] ?? $email));
    }

    public function currentUser(): ?SupabaseUser
    {
        $id = session('supabase.user_id');
        $email = session('supabase.user_email');

        if (blank($id) || blank($email)) {
            return null;
        }

        return new SupabaseUser((string) $id, (string) $email);
    }

    public function isExpiring(): bool
    {
        return (int) session('supabase.expires_at', 0) - 60 <= time();
    }

    public function refresh(): void
    {
        $refreshToken = session('supabase.refresh_token');

        if (blank($refreshToken)) {
            throw new SupabaseException('Session has no Supabase refresh token.');
        }

        $this->storeTokens($this->client->refreshGrant((string) $refreshToken));
    }

    public function forget(): void
    {
        session()->forget([
            'supabase.access_token',
            'supabase.refresh_token',
            'supabase.expires_at',
            'supabase.user_id',
            'supabase.user_email',
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function storeTokens(array $data): void
    {
        $accessToken = $data['access_token'] ?? throw new SupabaseException('Supabase returned no access token.');

        session([
            'supabase.access_token' => $accessToken,
            'supabase.refresh_token' => $data['refresh_token'] ?? session('supabase.refresh_token'),
            'supabase.expires_at' => time() + (int) ($data['expires_in'] ?? 3600),
        ]);
    }
}
