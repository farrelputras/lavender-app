<?php

namespace Tests\Feature;

use App\Services\Supabase\SupabaseClient;
use App\Services\Supabase\SupabaseException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SupabaseClientTest extends TestCase
{
    public function test_rpc_sends_anon_key_bearer_token_and_exact_arguments(): void
    {
        Http::fake(['supabase.test/*' => Http::response(null, 204)]);
        $this->withSession(['supabase.access_token' => 'user-jwt']);

        app(SupabaseClient::class)->rpc('rpc_update_payment', [
            'p_payment_id' => 'pay-1',
            'patch' => [
                'amount' => 5000,
                'method' => 'CASH',
                'methodDescription' => null,
                'paidAt' => '2026-12-08T10:00:00+00:00',
                'notes' => 'angsur',
            ],
        ]);

        Http::assertSent(function (Request $request): bool {
            return $request->url() === 'https://supabase.test/rest/v1/rpc/rpc_update_payment'
                && $request->method() === 'POST'
                && $request->header('apikey') === ['test-anon-key']
                && $request->header('Authorization') === ['Bearer user-jwt']
                && $request->data() === [
                    'p_payment_id' => 'pay-1',
                    'patch' => [
                        'amount' => 5000,
                        'method' => 'CASH',
                        'methodDescription' => null,
                        'paidAt' => '2026-12-08T10:00:00+00:00',
                        'notes' => 'angsur',
                    ],
                ];
        });
    }

    public function test_view_read_sends_anon_key_bearer_token_and_returns_rows(): void
    {
        Http::fake(['supabase.test/*' => Http::response([['id' => 'rental-1', 'notes' => 'x']])]);
        $this->withSession(['supabase.access_token' => 'user-jwt']);

        $rows = app(SupabaseClient::class)->view('v_rentals');

        $this->assertSame([['id' => 'rental-1', 'notes' => 'x']], $rows);

        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://supabase.test/rest/v1/v_rentals?select=*'
            && $request->method() === 'GET'
            && $request->header('Authorization') === ['Bearer user-jwt']);
    }

    public function test_insert_sends_a_post_to_the_table_with_the_given_values(): void
    {
        Http::fake(['supabase.test/*' => Http::response([['id' => 'user-1']], 201)]);
        $this->withSession(['supabase.access_token' => 'user-jwt']);

        app(SupabaseClient::class)->insert('users', ['name' => 'Budi', 'phone' => '0812']);

        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://supabase.test/rest/v1/users'
            && $request->method() === 'POST'
            && $request->header('apikey') === ['test-anon-key']
            && $request->header('Authorization') === ['Bearer user-jwt']
            && $request->data() === ['name' => 'Budi', 'phone' => '0812']);
    }

    public function test_update_sends_a_patch_filtered_by_id(): void
    {
        Http::fake(['supabase.test/*' => Http::response(null, 204)]);
        $this->withSession(['supabase.access_token' => 'user-jwt']);

        app(SupabaseClient::class)->update('users', 'user-1', ['nickname' => 'Bud']);

        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://supabase.test/rest/v1/users?id=eq.user-1'
            && $request->method() === 'PATCH'
            && $request->header('Authorization') === ['Bearer user-jwt']
            && $request->data() === ['nickname' => 'Bud']);
    }

    public function test_failed_insert_throws_the_server_message(): void
    {
        Http::fake([
            'supabase.test/*' => Http::response(['code' => '23505', 'message' => 'duplicate key value violates unique constraint'], 409),
        ]);
        $this->withSession(['supabase.access_token' => 'user-jwt']);

        $this->expectException(SupabaseException::class);
        $this->expectExceptionMessage('duplicate key value violates unique constraint');

        app(SupabaseClient::class)->insert('vehicles', ['plate' => 'BK 1 AA']);
    }

    public function test_failed_rpc_throws_the_server_message(): void
    {
        Http::fake([
            'supabase.test/*' => Http::response(['code' => '42501', 'message' => 'unauthorized'], 403),
        ]);
        $this->withSession(['supabase.access_token' => 'ops-jwt']);

        $this->expectException(SupabaseException::class);
        $this->expectExceptionMessage('unauthorized');

        app(SupabaseClient::class)->rpc('rpc_admin_delete_user', ['p_user_id' => 'user-1']);
    }

    public function test_rpc_without_a_session_token_never_reaches_the_network(): void
    {
        Http::fake();

        $this->expectException(SupabaseException::class);

        try {
            app(SupabaseClient::class)->rpc('rpc_get_dashboard_summary');
        } finally {
            Http::assertNothingSent();
        }
    }

    public function test_password_grant_is_the_only_call_without_a_bearer_token(): void
    {
        Http::fake(['supabase.test/*' => Http::response(['access_token' => 'jwt-1'])]);

        app(SupabaseClient::class)->passwordGrant('admin@lavender.test', 'secret');

        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://supabase.test/auth/v1/token?grant_type=password'
            && $request->header('apikey') === ['test-anon-key']
            && $request->header('Authorization') === []
            && $request->data() === ['email' => 'admin@lavender.test', 'password' => 'secret']);
    }
}
