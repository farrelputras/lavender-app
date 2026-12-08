<?php

namespace App\Filament\Pages;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

final class VehiclesList extends SupabaseListPage
{
    private const CATEGORIES = ['MOTOR' => 'MOTOR', 'MOBIL' => 'MOBIL'];

    private const STATUSES = [
        'TERSEDIA' => 'TERSEDIA',
        'DISEWA' => 'DISEWA',
        'MAINTENANCE' => 'MAINTENANCE',
        'TIDAK_AKTIF' => 'TIDAK_AKTIF',
    ];

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTruck;

    protected static ?string $navigationLabel = 'Kendaraan';

    protected static ?string $title = 'Kendaraan';

    protected static ?int $navigationSort = 3;

    public function table(Table $table): Table
    {
        return $table
            ->records(fn (): array => $this->withKeys($this->fetch('v_vehicle_summaries')))
            ->paginated(false)
            ->headerActions([
                Action::make('create_vehicle')
                    ->label('Buat kendaraan')
                    ->icon(Heroicon::OutlinedPlus)
                    ->schema($this->vehicleFields())
                    ->action(fn (array $data) => $this->insertRow('vehicles', $this->vehiclePayload($data), 'Kendaraan dibuat.')),
            ])
            ->columns([
                TextColumn::make('name')->label('Nama'),
                TextColumn::make('plate')->label('Plat'),
                TextColumn::make('category')->label('Kategori'),
                TextColumn::make('status')->label('Status')->badge(),
                TextColumn::make('rate_24h')->label('Tarif 24 jam')->money('IDR'),
                TextColumn::make('tahun')->label('Tahun'),
            ])
            ->actions([
                Action::make('edit_vehicle')
                    ->label('Ubah')
                    ->icon(Heroicon::OutlinedPencilSquare)
                    ->schema($this->vehicleFields())
                    ->fillForm(fn (array $record): array => [
                        'name' => $record['name'] ?? '',
                        'plate' => $record['plate'] ?? '',
                        'category' => $record['category'] ?? 'MOBIL',
                        'rate_6h' => $record['rate_6h'] ?? 0,
                        'rate_12h' => $record['rate_12h'] ?? 0,
                        'rate_24h' => $record['rate_24h'] ?? 0,
                        'status' => $record['status'] ?? 'TERSEDIA',
                        'tahun' => $record['tahun'] ?? null,
                        'gps' => $record['gps'] ?? '',
                        'imei' => $record['imei'] ?? '',
                        'notes' => $record['notes'] ?? '',
                    ])
                    ->action(function (array $record, array $data): void {
                        // Marking a rented vehicle TERSEDIA would let it be booked twice.
                        if ($data['status'] === 'TERSEDIA' && $this->isRented($record['id'])) {
                            Notification::make()->danger()->title('Gagal')
                                ->body('Kendaraan masih dipakai sewa AKTIF. Selesaikan sewanya dulu.')
                                ->send();

                            return;
                        }

                        $this->updateRow('vehicles', $record['id'], $this->vehiclePayload($data), 'Kendaraan diperbarui.');
                    }),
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

    /**
     * @return array<int, mixed>
     */
    private function vehicleFields(): array
    {
        return [
            TextInput::make('name')->label('Nama')->required(),
            TextInput::make('plate')->label('Plat')->required(),
            Select::make('category')->label('Kategori')->options(self::CATEGORIES)->required(),
            TextInput::make('rate_6h')->label('Tarif 6 jam (Rp)')->numeric()->required()->minValue(0),
            TextInput::make('rate_12h')->label('Tarif 12 jam (Rp)')->numeric()->required()->minValue(0),
            TextInput::make('rate_24h')->label('Tarif 24 jam (Rp)')->numeric()->required()->minValue(0),
            Select::make('status')->label('Status')->options(self::STATUSES)->default('TERSEDIA')->required(),
            TextInput::make('tahun')->label('Tahun')->numeric(),
            TextInput::make('gps')->label('Nomor GPS'),
            TextInput::make('imei')->label('IMEI'),
            Textarea::make('notes')->label('Catatan')->rows(3),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function vehiclePayload(array $data): array
    {
        return [
            'name' => $data['name'],
            'plate' => $data['plate'],
            'category' => $data['category'],
            'rate_6h' => (int) $data['rate_6h'],
            'rate_12h' => (int) $data['rate_12h'],
            'rate_24h' => (int) $data['rate_24h'],
            'status' => $data['status'],
            'tahun' => filled($data['tahun'] ?? null) ? (int) $data['tahun'] : null,
            'gps' => filled($data['gps'] ?? null) ? $data['gps'] : null,
            'imei' => filled($data['imei'] ?? null) ? $data['imei'] : null,
            'notes' => filled($data['notes'] ?? null) ? $data['notes'] : null,
        ];
    }

    private function isRented(string $vehicleId): bool
    {
        return collect($this->fetch('v_rentals'))->contains(
            fn (array $rental): bool => ($rental['vehicle_id'] ?? null) === $vehicleId
                && ($rental['status'] ?? null) === 'ACTIVE',
        );
    }
}
