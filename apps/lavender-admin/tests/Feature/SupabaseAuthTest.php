<?php

namespace Tests\Feature;

use App\Filament\Pages\Auth\Login;
use Filament\Facades\Filament;
use Illuminate\Auth\SessionGuard;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class SupabaseAuthTest extends TestCase
{
    private const USER_ID = '11111111-1111-1111-1111-111111111111';

    private const EMAIL = 'admin@lavender.test';

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_login_with_valid_credentials_stores_tokens_in_the_session(): void
    {
        Http::fake([
            'supabase.test/auth/v1/token?grant_type=password' => Http::response($this->tokenPayload('jwt-1', 'refresh-1')),
        ]);

        Livewire::test(Login::class)
            ->fillForm(['email' => self::EMAIL, 'password' => 'secret'])
            ->call('authenticate')
            ->assertRedirect(Filament::getUrl());

        $this->assertSame('jwt-1', session('supabase.access_token'));
        $this->assertSame('refresh-1', session('supabase.refresh_token'));
        $this->assertSame(self::USER_ID, session('supabase.user_id'));
        $this->assertTrue(Filament::auth()->check());

        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://supabase.test/auth/v1/token?grant_type=password');
    }

    public function test_login_with_wrong_credentials_shows_the_supabase_message(): void
    {
        Http::fake([
            'supabase.test/auth/v1/token*' => Http::response(['message' => 'Invalid login credentials'], 400),
        ]);

        Livewire::test(Login::class)
            ->fillForm(['email' => self::EMAIL, 'password' => 'wrong'])
            ->call('authenticate')
            ->assertHasErrors('data.email');

        $this->assertNull(session('supabase.access_token'));
    }

    public function test_login_rejects_an_account_other_than_the_configured_admin(): void
    {
        Http::fake();

        Livewire::test(Login::class)
            ->fillForm(['email' => 'someone@else.test', 'password' => 'secret'])
            ->call('authenticate')
            ->assertHasErrors('data.email');

        Http::assertNothingSent();
    }

    public function test_expiring_token_is_refreshed_on_a_panel_page_load(): void
    {
        Http::fake([
            'supabase.test/auth/v1/token?grant_type=refresh_token' => Http::response($this->tokenPayload('jwt-2', 'refresh-2')),
        ]);

        $this->withSession($this->authenticatedSession('jwt-1', 'refresh-1', time() - 10))
            ->get('/admin')
            ->assertOk();

        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://supabase.test/auth/v1/token?grant_type=refresh_token'
            && $request->data() === ['refresh_token' => 'refresh-1']);

        $this->assertSame('jwt-2', session('supabase.access_token'));
        $this->assertSame('refresh-2', session('supabase.refresh_token'));
    }

    public function test_valid_token_is_not_refreshed(): void
    {
        Http::fake();

        $this->withSession($this->authenticatedSession('jwt-1', 'refresh-1', time() + 3600))
            ->get('/admin')
            ->assertOk();

        Http::assertNothingSent();
    }

    public function test_dead_refresh_token_ends_the_panel_session(): void
    {
        Http::fake([
            'supabase.test/auth/v1/token?grant_type=refresh_token' => Http::response(['message' => 'Invalid Refresh Token'], 400),
        ]);

        $this->withSession($this->authenticatedSession('jwt-1', 'refresh-1', time() - 10))
            ->get('/admin')
            ->assertRedirect(Filament::getLoginUrl());

        $this->assertNull(session('supabase.access_token'));
        $this->assertNull(session('supabase.refresh_token'));
    }

    public function test_guest_is_redirected_from_panel_pages_to_the_login_page(): void
    {
        $this->get('/admin')->assertRedirect(Filament::getLoginUrl());
    }

    /**
     * @return array<string, mixed>
     */
    private function tokenPayload(string $accessToken, string $refreshToken): array
    {
        return [
            'access_token' => $accessToken,
            'refresh_token' => $refreshToken,
            'expires_in' => 3600,
            'user' => ['id' => self::USER_ID, 'email' => self::EMAIL],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function authenticatedSession(string $accessToken, string $refreshToken, int $expiresAt): array
    {
        return [
            'supabase.access_token' => $accessToken,
            'supabase.refresh_token' => $refreshToken,
            'supabase.expires_at' => $expiresAt,
            'supabase.user_id' => self::USER_ID,
            'supabase.user_email' => self::EMAIL,
            'login_supabase_'.sha1(SessionGuard::class) => self::USER_ID,
        ];
    }
}
