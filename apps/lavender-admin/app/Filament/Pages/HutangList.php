<?php

namespace App\Filament\Pages;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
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
            ->headerActions([
                Action::make('create_hutang')
                    ->label('Buat hutang')
                    ->icon(Heroicon::OutlinedPlus)
                    ->schema([
                        Select::make('user_id')
                            ->label('User')
                            ->options(fn (): array => collect($this->fetch('v_user_summaries'))->pluck('name', 'id')->all())
                            ->searchable()
                            ->required(),
                        TextInput::make('jumlah_awal')->label('Jumlah awal (Rp)')->numeric()->required()->minValue(1),
                        Textarea::make('notes')->label('Catatan')->rows(3),
                    ])
                    ->action(fn (array $data) => $this->insertRow('hutang', [
                        'user_id' => $data['user_id'],
                        'rental_id' => null,
                        'jumlah_awal' => (int) $data['jumlah_awal'],
                        'notes' => filled($data['notes'] ?? null) ? $data['notes'] : null,
                    ], 'Hutang dibuat.')),
            ])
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
                Action::make('edit_hutang')
                    ->label('Ubah catatan')
                    ->icon(Heroicon::OutlinedPencilSquare)
                    ->modalDescription('Jumlah awal dan status dihitung dari pembayaran — ubah lewat halaman Pembayaran.')
                    ->schema([
                        Textarea::make('notes')->label('Catatan')->rows(3),
                    ])
                    ->fillForm(fn (array $record): array => ['notes' => $record['notes'] ?? ''])
                    ->action(fn (array $record, array $data) => $this->updateRow(
                        'hutang',
                        $record['id'],
                        ['notes' => $data['notes'] ?? ''],
                        'Hutang diperbarui.',
                    )),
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
