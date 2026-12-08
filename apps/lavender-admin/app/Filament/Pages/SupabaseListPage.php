<?php

namespace App\Filament\Pages;

use App\Services\Supabase\SupabaseClient;
use App\Services\Supabase\SupabaseException;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Carbon;
use UnitEnum;

/**
 * List page over a Supabase PostgREST view. Filament's `Table::records()` is the
 * supported custom-data path, so no Eloquent model exists for these views.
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

    /**
     * @param  array<string, mixed>  $args
     */
    protected function callRpc(string $name, array $args, string $success): void
    {
        $this->attempt(fn () => app(SupabaseClient::class)->rpc($name, $args), $success);
    }

    /**
     * @param  array<string, mixed>  $values
     */
    protected function insertRow(string $table, array $values, string $success): void
    {
        $this->attempt(fn () => app(SupabaseClient::class)->insert($table, $values), $success);
    }

    /**
     * @param  array<string, mixed>  $values
     */
    protected function updateRow(string $table, string $id, array $values, string $success): void
    {
        $this->attempt(fn () => app(SupabaseClient::class)->update($table, $id, $values), $success);
    }

    private function attempt(callable $write, string $success): void
    {
        try {
            $write();
        } catch (SupabaseException|ConnectionException $exception) {
            Notification::make()->danger()->title('Gagal')->body($exception->getMessage())->send();

            return;
        }

        Notification::make()->success()->title($success)->send();
    }

    /**
     * DateTimePicker state is the wall time an operator typed in WIB (UTC+7). Parsing it with
     * the app's UTC default would shift every timestamp seven hours.
     */
    protected function wallTimeToIso(string $value): string
    {
        return Carbon::parse($value, 'Asia/Jakarta')->toIso8601String();
    }
}
