<?php

namespace App\Filament\Pages;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

final class UsersList extends SupabaseListPage
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static ?string $navigationLabel = 'User';

    protected static ?string $title = 'User';

    protected static ?int $navigationSort = 2;

    public function table(Table $table): Table
    {
        return $table
            ->records(fn (): array => $this->withKeys($this->fetch('v_user_summaries')))
            ->paginated(false)
            ->columns([
                TextColumn::make('name')->label('Nama'),
                TextColumn::make('nickname')->label('Panggilan'),
                TextColumn::make('phone')->label('Telepon'),
                TextColumn::make('verification_status')->label('Verifikasi')->badge(),
                TextColumn::make('universitas')->label('Universitas'),
                TextColumn::make('active_rentals_count')->label('Sewa aktif'),
                TextColumn::make('debt_amount')->label('Hutang')->money('IDR'),
            ])
            ->actions([
                Action::make('delete_user')
                    ->label('Hapus')
                    ->icon(Heroicon::OutlinedTrash)
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading('Hapus user?')
                    ->modalDescription(fn (array $record): string => "User {$record['name']} ({$record['phone']}) akan dihapus permanen. Ditolak jika user masih punya sewa atau hutang aktif.")
                    ->action(fn (array $record) => $this->callRpc(
                        'rpc_admin_delete_user',
                        ['p_user_id' => $record['id']],
                        'User dihapus.',
                    )),
            ]);
    }
}
