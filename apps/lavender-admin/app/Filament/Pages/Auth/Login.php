<?php

namespace App\Filament\Pages\Auth;

use App\Services\Supabase\SupabaseAuth;
use App\Services\Supabase\SupabaseException;
use DanHarrin\LivewireRateLimiting\Exceptions\TooManyRequestsException;
use Filament\Auth\Http\Responses\Contracts\LoginResponse;
use Filament\Auth\Pages\Login as BaseLogin;
use Filament\Facades\Filament;
use Filament\Schemas\Components\Component;
use Illuminate\Validation\ValidationException;

/**
 * Replaces Filament's Eloquent login: credentials are checked by GoTrue, and the
 * resulting access/refresh tokens are stored in the Laravel session (D-1, D-2).
 */
final class Login extends BaseLogin
{
    protected static bool $isDiscovered = false;

    protected function getEmailFormComponent(): Component
    {
        return parent::getEmailFormComponent()
            ->default(config('services.supabase.admin_email'));
    }

    public function authenticate(): ?LoginResponse
    {
        try {
            $this->rateLimit(5);
        } catch (TooManyRequestsException $exception) {
            $this->getRateLimitedNotification($exception)?->send();

            return null;
        }

        $data = $this->form->getState();

        if (strcasecmp((string) config('services.supabase.admin_email'), (string) $data['email']) !== 0) {
            $this->throwFailureValidationException();
        }

        try {
            $user = app(SupabaseAuth::class)->login((string) $data['email'], (string) $data['password']);
        } catch (SupabaseException $exception) {
            throw ValidationException::withMessages([
                'data.email' => $exception->getMessage(),
            ]);
        }

        Filament::auth()->login($user);

        session()->regenerate();

        return app(LoginResponse::class);
    }
}
