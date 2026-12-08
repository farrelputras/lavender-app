<?php

namespace App\Filament\Pages;

use App\Services\Supabase\SupabaseClient;
use App\Services\Supabase\SupabaseException;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use UnitEnum;

/**
 * Read-only list page over a Supabase PostgREST view. Filament's `Table::records()`
 * is the supported custom-data path, so no Eloquent model exists for these views.
 */
abstract class SupabaseListPage extends Page implements HasTable
{
    use InteractsWithTable;

    protected string $view = 'filament.pages.supabase-list';

    protected static string|UnitEnum|null $navigationGroup = 'Data';

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function fetch(string $view): array
    {
        try {
            return app(SupabaseClient::class)->view($view);
        } catch (SupabaseException $exception) {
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

    /**
     * @param  array<string, mixed>  $args
     */
    protected function callRpc(string $name, array $args, string $success): void
    {
        try {
            app(SupabaseClient::class)->rpc($name, $args);
        } catch (SupabaseException $exception) {
            Notification::make()->danger()->title('Gagal')->body($exception->getMessage())->send();

            return;
        }

        Notification::make()->success()->title($success)->send();
    }
}
