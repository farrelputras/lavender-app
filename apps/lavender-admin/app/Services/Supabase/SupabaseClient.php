<?php

namespace App\Services\Supabase;

use Illuminate\Support\Facades\Http;

/**
 * The only place in the panel that builds a Supabase URL. Reads use PostgREST views,
 * writes use RPCs or — where the DB owns no computation — plain table calls (D-18).
 */
final class SupabaseClient
{
    public function __construct(
        private readonly string $url,
        private readonly string $anonKey,
    ) {}

    /**
     * @return array<int, array<string, mixed>>
     */
    public function view(string $view): array
    {
        /** @var array<int, array<string, mixed>> $rows */
        $rows = $this->request('get', "/rest/v1/{$view}?select=*");

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $args
     */
    public function rpc(string $name, array $args = []): void
    {
        $this->request('post', "/rest/v1/rpc/{$name}", $args);
    }

    /**
     * RLS-gated insert into an operational table (D-18: no DB-side computation involved).
     *
     * @param  array<string, mixed>  $values
     */
    public function insert(string $table, array $values): void
    {
        $this->request('post', "/rest/v1/{$table}", $values);
    }

    /**
     * RLS-gated update of one row by id (D-18).
     *
     * @param  array<string, mixed>  $values
     */
    public function update(string $table, string $id, array $values): void
    {
        $this->request('patch', "/rest/v1/{$table}?id=eq.".rawurlencode($id), $values);
    }

    /**
     * @return array<string, mixed>
     */
    public function passwordGrant(string $email, string $password): array
    {
        return $this->request('post', '/auth/v1/token?grant_type=password', [
            'email' => $email,
            'password' => $password,
        ], authenticated: false);
    }

    /**
     * @return array<string, mixed>
     */
    public function refreshGrant(string $refreshToken): array
    {
        return $this->request('post', '/auth/v1/token?grant_type=refresh_token', [
            'refresh_token' => $refreshToken,
        ], authenticated: false);
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array<mixed>
     */
    private function request(string $method, string $path, array $body = [], bool $authenticated = true): array
    {
        $request = Http::baseUrl($this->url)
            ->acceptJson()
            ->withHeaders(['apikey' => $this->anonKey])
            ->connectTimeout(10)
            ->timeout(10);

        if ($authenticated) {
            $token = session('supabase.access_token');

            if (blank($token)) {
                throw new SupabaseException('Not signed in to Supabase.');
            }

            $request = $request->withToken((string) $token);
        }

        $response = $method === 'get'
            ? $request->get($path)
            : $request->{$method}($path, $body);

        if ($response->failed()) {
            throw new SupabaseException(
                $response->json('message') ?? "Supabase request failed ({$response->status()}).",
                $response->status(),
            );
        }

        /** @var array<string, mixed>|null $json */
        $json = $response->json();

        return $json ?? [];
    }
}
