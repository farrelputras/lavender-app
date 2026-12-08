<?php

namespace App\Filament\Concerns;

use App\Services\Supabase\SupabaseClient;
use App\Services\Supabase\SupabaseException;
use Filament\Notifications\Notification;
use Illuminate\Http\Client\ConnectionException;

/**
 * Loads a Supabase PostgREST view as Filament table records. Shared by the list
 * pages and the dashboard widgets, which cannot share a common base class.
 */
trait QueriesSupabaseViews
{
    /**
     * @return array<int, array<string, mixed>>
     */
    protected function fetch(string $view): array
    {
        try {
            return app(SupabaseClient::class)->view($view);
        } catch (SupabaseException|ConnectionException $exception) {
            Notification::make()->danger()->title('Gagal memuat data')->body($exception->getMessage())->send();

            return [];
        }
    }

    /**
     * Filament identifies array records by a `__key` entry.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<int, array<string, mixed>>
     */
    protected function withKeys(array $rows): array
    {
        return array_map(
            fn (array $row, int $index): array => ['__key' => (string) ($row['id'] ?? $index)] + $row,
            $rows,
            array_keys($rows),
        );
    }
}
