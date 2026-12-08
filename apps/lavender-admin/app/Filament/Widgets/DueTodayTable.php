<?php

namespace App\Filament\Widgets;

use App\Filament\Concerns\QueriesSupabaseViews;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

final class DueTodayTable extends TableWidget
{
    use QueriesSupabaseViews;

    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        return $table
            ->heading('Jatuh tempo hari ini')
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
