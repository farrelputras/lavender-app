<?php

namespace App\Filament\Pages;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Str;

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
            ->headerActions([
                Action::make('create_rental')
                    ->label('Buat sewa')
                    ->icon(Heroicon::OutlinedPlus)
                    ->modalDescription('Tarif diketik manual — panel tidak menghitung komposisi tarif.')
                    ->schema([
                        Select::make('user_id')
                            ->label('Penyewa')
                            ->options(fn (): array => collect($this->fetch('v_user_summaries'))->pluck('name', 'id')->all())
                            ->required(),
                        Select::make('vehicle_id')
                            ->label('Kendaraan')
                            ->options(fn (): array => collect($this->fetch('v_vehicle_summaries'))
                                ->where('status', 'TERSEDIA')
                                ->mapWithKeys(fn (array $vehicle): array => [$vehicle['id'] => $vehicle['name'].' · '.$vehicle['plate']])
                                ->all())
                            ->required(),
                        DateTimePicker::make('start_at')->label('Mulai')->seconds(false)->format('Y-m-d H:i:s')->required(),
                        DateTimePicker::make('due_at')->label('Jatuh tempo')->seconds(false)->format('Y-m-d H:i:s')->required(),
                        TextInput::make('paket_hari')->label('Paket hari')->numeric()->default(1)->required()->minValue(0),
                        Select::make('paket_jam')->label('Paket jam')->options(['0' => '0', '6' => '6', '12' => '12'])->default('0')->required(),
                        TextInput::make('tarif')->label('Tarif (Rp)')->numeric()->required()->minValue(0),
                        TextInput::make('add_on_description')->label('Add-on'),
                        TextInput::make('add_on_amount')->label('Add-on (Rp)')->numeric()->default(0),
                        TextInput::make('discount')->label('Diskon (Rp)')->numeric()->default(0),
                        Textarea::make('notes')->label('Catatan')->rows(3),
                        TextInput::make('tujuan')->label('Tujuan'),
                        TextInput::make('bensin_kotak')->label('Bensin keluar (kotak)')->numeric()->default(4)->required()->minValue(0),
                        TextInput::make('km')->label('KM keluar')->numeric(),
                    ])
                    ->action(fn (array $data) => $this->callRpc('rpc_create_rental', ['payload' => [
                        'id' => (string) Str::uuid(),
                        'userId' => $data['user_id'],
                        'vehicleId' => $data['vehicle_id'],
                        'startAt' => $this->wallTimeToIso((string) $data['start_at']),
                        'dueAt' => $this->wallTimeToIso((string) $data['due_at']),
                        'paketHari' => (int) $data['paket_hari'],
                        'paketJam' => (int) $data['paket_jam'],
                        'tarif' => (int) $data['tarif'],
                        'addOn' => [
                            'description' => $data['add_on_description'] ?? '',
                            'amount' => (int) ($data['add_on_amount'] ?? 0),
                        ],
                        'jaminan' => ['items' => []],
                        'kondisiKeluar' => [
                            'bensinKotak' => (int) $data['bensin_kotak'],
                            'km' => filled($data['km'] ?? null) ? (int) $data['km'] : null,
                            'photos' => [],
                        ],
                        'discount' => (int) ($data['discount'] ?? 0),
                        'notes' => $data['notes'] ?? '',
                        'tujuan' => filled($data['tujuan'] ?? null) ? $data['tujuan'] : null,
                    ]], 'Sewa dibuat.')),
            ])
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

    private function vehicleIsAvailable(string $vehicleId): bool
    {
        return collect($this->fetch('v_vehicle_summaries'))->contains(
            fn (array $vehicle): bool => ($vehicle['id'] ?? null) === $vehicleId
                && ($vehicle['status'] ?? null) === 'TERSEDIA',
        );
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
