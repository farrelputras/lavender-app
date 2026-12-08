<?php

namespace App\Filament\Pages;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

final class HutangList extends SupabaseListPage
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static ?string $navigationLabel = 'Hutang';

    protected static ?string $title = 'Hutang';

    protected static ?int $navigationSort = 5;

    public function table(Table $table): Table
    {
        return $table
            ->records(fn (): array => $this->withKeys($this->fetch('v_hutang')))
            ->paginated(false)
            ->columns([
                TextColumn::make('user_name')->label('User'),
                TextColumn::make('status')->label('Status')->badge(),
                TextColumn::make('jumlah_awal')->label('Jumlah awal')->money('IDR'),
                TextColumn::make('sisa')
                    ->label('Sisa')
                    ->money('IDR')
                    ->state(fn (array $record): int => max(0, (int) $record['jumlah_awal'] - collect($record['payments'] ?? [])->sum('amount'))),
                TextColumn::make('created_at')->label('Dibuat')->dateTime('d M Y H:i'),
            ])
            ->actions([
                Action::make('delete_hutang')
                    ->label('Hapus')
                    ->icon(Heroicon::OutlinedTrash)
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading('Hapus hutang?')
                    ->modalDescription(fn (array $record): string => "Hutang Rp {$record['jumlah_awal']} milik {$record['user_name']} beserta pembayarannya akan dihapus permanen.")
                    ->action(fn (array $record) => $this->callRpc(
                        'rpc_admin_delete_hutang',
                        ['p_hutang_id' => $record['id']],
                        'Hutang dihapus.',
                    )),
            ]);
    }
}
