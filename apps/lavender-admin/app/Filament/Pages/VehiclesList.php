<?php

namespace App\Filament\Pages;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

final class VehiclesList extends SupabaseListPage
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTruck;

    protected static ?string $navigationLabel = 'Kendaraan';

    protected static ?string $title = 'Kendaraan';

    protected static ?int $navigationSort = 3;

    public function table(Table $table): Table
    {
        return $table
            ->records(fn (): array => $this->withKeys($this->fetch('v_vehicle_summaries')))
            ->paginated(false)
            ->columns([
                TextColumn::make('name')->label('Nama'),
                TextColumn::make('plate')->label('Plat'),
                TextColumn::make('category')->label('Kategori'),
                TextColumn::make('status')->label('Status')->badge(),
                TextColumn::make('rate_24h')->label('Tarif 24 jam')->money('IDR'),
                TextColumn::make('tahun')->label('Tahun'),
            ])
            ->actions([
                Action::make('delete_vehicle')
                    ->label('Hapus')
                    ->icon(Heroicon::OutlinedTrash)
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading('Hapus kendaraan?')
                    ->modalDescription(fn (array $record): string => "Kendaraan {$record['name']} ({$record['plate']}) akan dihapus permanen. Ditolak jika kendaraan masih dipakai sewa aktif.")
                    ->action(fn (array $record) => $this->callRpc(
                        'rpc_admin_delete_vehicle',
                        ['p_vehicle_id' => $record['id']],
                        'Kendaraan dihapus.',
                    )),
            ]);
    }
}
