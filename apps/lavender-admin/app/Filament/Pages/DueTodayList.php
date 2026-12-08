<?php

namespace App\Filament\Pages;

use BackedEnum;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

final class DueTodayList extends SupabaseListPage
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static ?string $navigationLabel = 'Jatuh tempo hari ini';

    protected static ?string $title = 'Jatuh tempo hari ini';

    protected static ?int $navigationSort = 4;

    public function table(Table $table): Table
    {
        return $table
            ->records(fn (): array => $this->withKeys($this->fetch('v_rentals_due_today')))
            ->paginated(false)
            ->columns([
                TextColumn::make('user_name')->label('Penyewa'),
                TextColumn::make('vehicle_name')->label('Kendaraan'),
                TextColumn::make('vehicle_plate')->label('Plat'),
                TextColumn::make('due_at')->label('Jatuh tempo')->dateTime('d M Y H:i'),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->state(fn (array $record): string => strtotime((string) $record['due_at']) < time() ? 'TERLAMBAT' : 'BELUM_KEMBALI')
                    ->color(fn (string $state): string => $state === 'TERLAMBAT' ? 'danger' : 'warning'),
            ]);
    }
}
