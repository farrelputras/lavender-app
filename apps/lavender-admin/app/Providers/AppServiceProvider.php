<?php

namespace App\Providers;

use App\Auth\SupabaseUserProvider;
use App\Services\Supabase\SupabaseAuth;
use App\Services\Supabase\SupabaseClient;
use Illuminate\Auth\Events\Logout;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(SupabaseClient::class, fn (): SupabaseClient => new SupabaseClient(
            rtrim((string) config('services.supabase.url'), '/'),
            (string) config('services.supabase.anon_key'),
        ));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Auth::provider('supabase', fn (): SupabaseUserProvider => $this->app->make(SupabaseUserProvider::class));

        Event::listen(Logout::class, function (Logout $event): void {
            if ($event->guard === 'supabase') {
                $this->app->make(SupabaseAuth::class)->forget();
            }
        });
    }
}
