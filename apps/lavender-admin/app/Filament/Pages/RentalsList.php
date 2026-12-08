<?php

namespace App\Filament\Pages;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

final class RentalsList extends SupabaseListPage
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static ?string $navigationLabel = 'Sewa';

    protected static ?string $title = 'Sewa';

    protected static ?int $navigationSort = 1;

    public function table(Table $table): Table
    {
        return $table
            ->records(fn (): array => $this->withKeys($this->rentalRows()))
            ->paginated(false)
            ->columns([
                TextColumn::make('user_name')->label('Penyewa'),
                TextColumn::make('vehicle_label')->label('Kendaraan'),
                TextColumn::make('status')->label('Status')->badge(),
                TextColumn::make('start_at')->label('Mulai')->dateTime('d M Y H:i'),
                TextColumn::make('due_at')->label('Jatuh tempo')->dateTime('d M Y H:i'),
                TextColumn::make('total_bill')->label('Tagihan')->money('IDR'),
                TextColumn::make('total_paid')->label('Dibayar')->money('IDR'),
                TextColumn::make('notes')->label('Catatan')->limit(40),
            ])
            ->actions([
                Action::make('update_rental')
                    ->label('Ubah catatan')
                    ->icon(Heroicon::OutlinedPencilSquare)
                    ->schema([
                        Textarea::make('notes')->label('Catatan')->rows(4),
                    ])
                    ->fillForm(fn (array $record): array => ['notes' => $record['notes'] ?? ''])
                    ->action(fn (array $record, array $data) => $this->callRpc(
                        'rpc_update_rental',
                        [
                            'p_rental_id' => $record['id'],
                            'patch' => ['notes' => $data['notes'] ?? ''],
                        ],
                        'Catatan sewa diperbarui.',
                    )),
                Action::make('delete_rental')
                    ->label('Hapus')
                    ->icon(Heroicon::OutlinedTrash)
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading('Hapus sewa?')
                    ->modalDescription(fn (array $record): string => "Sewa {$record['user_name']} ({$record['vehicle_label']}) beserta pembayaran, biaya, dan hutang terkait akan dihapus permanen. Jika sewa masih AKTIF, kendaraan dilepas kembali (TERSEDIA).")
                    ->action(fn (array $record) => $this->callRpc(
                        'rpc_admin_delete_rental',
                        ['p_rental_id' => $record['id']],
                        'Sewa dihapus.',
                    )),
            ]);
    }

    /**
     * v_rentals carries payment/charge JSON for the payment page, v_rental_list carries
     * the human names. Merge the display labels once per table load.
     *
     * @return array<int, array<string, mixed>>
     */
    private function rentalRows(): array
    {
        $labels = collect($this->fetch('v_rental_list'))->keyBy('id');

        return array_map(function (array $rental) use ($labels): array {
            $label = $labels->get($rental['id'], []);

            return $rental + [
                'user_name' => $label['user_name'] ?? '—',
                'vehicle_label' => trim(($label['vehicle_name'] ?? '—').' · '.($label['vehicle_plate'] ?? '')),
            ];
        }, $this->fetch('v_rentals'));
    }
}
