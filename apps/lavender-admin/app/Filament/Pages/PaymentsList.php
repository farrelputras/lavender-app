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
use Illuminate\Support\Carbon;
use UnitEnum;

/**
 * Payments exist only inside v_rentals.payments / v_hutang.payments, so this page
 * builds its rows from those two views instead of having a view of its own.
 */
final class PaymentsList extends SupabaseListPage
{
    private const METHODS = ['CASH' => 'CASH', 'TRANSFER' => 'TRANSFER', 'QRIS' => 'QRIS', 'LAINNYA' => 'LAINNYA'];

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedReceiptPercent;

    protected static ?string $navigationLabel = 'Pembayaran';

    protected static string|UnitEnum|null $navigationGroup = 'Transaksi';

    protected static ?string $title = 'Pembayaran';

    protected static ?int $navigationSort = 2;

    public function table(Table $table): Table
    {
        return $table
            ->records(fn (): array => $this->paymentRows())
            ->paginated(false)
            ->headerActions([
                Action::make('create_payment')
                    ->label('Catat pembayaran')
                    ->icon(Heroicon::OutlinedPlus)
                    ->modalDescription('Hanya sewa AKTIF dan hutang AKTIF yang bisa dibayar dari panel.')
                    ->schema([
                        Select::make('parent')
                            ->label('Untuk')
                            ->options(fn (): array => $this->parentOptions())
                            ->required(),
                        TextInput::make('amount')->label('Jumlah (Rp)')->numeric()->required()->minValue(1),
                        Select::make('method')->label('Metode')->options(self::METHODS)->required(),
                        TextInput::make('methodDescription')->label('Keterangan metode')->requiredIf('method', 'LAINNYA'),
                        DateTimePicker::make('paidAt')->label('Dibayar pada')->seconds(true)->format('Y-m-d H:i:s')->default(now()->format('Y-m-d H:i:s'))->required(),
                        Textarea::make('notes')->label('Catatan')->rows(3),
                    ])
                    ->action(fn (array $data) => $this->insertRow('payments', $this->paymentPayload($data), 'Pembayaran dicatat.')),
            ])
            ->columns([
                TextColumn::make('context')->label('Untuk'),
                TextColumn::make('amount')->label('Jumlah')->money('IDR'),
                TextColumn::make('method')->label('Metode')->badge(),
                TextColumn::make('methodDescription')->label('Keterangan metode'),
                TextColumn::make('paidAt')->label('Dibayar pada')->dateTime('d M Y H:i'),
                TextColumn::make('notes')->label('Catatan')->limit(40),
            ])
            ->actions([
                Action::make('update_payment')
                    ->label('Ubah')
                    ->icon(Heroicon::OutlinedPencilSquare)
                    ->schema([
                        TextInput::make('amount')->label('Jumlah (Rp)')->numeric()->required()->minValue(0),
                        Select::make('method')->label('Metode')->options(self::METHODS)->required(),
                        TextInput::make('methodDescription')->label('Keterangan metode'),
                        DateTimePicker::make('paidAt')->label('Dibayar pada')->seconds(true)->format('Y-m-d H:i:s')->required(),
                        Textarea::make('notes')->label('Catatan')->rows(3),
                    ])
                    ->fillForm(fn (array $record): array => [
                        'amount' => $record['amount'],
                        'method' => $record['method'],
                        'methodDescription' => $record['methodDescription'],
                        'paidAt' => Carbon::parse((string) $record['paidAt'])->setTimezone(config('app.timezone'))->format('Y-m-d H:i:s'),
                        'notes' => $record['notes'],
                    ])
                    ->action(fn (array $record, array $data) => $this->callRpc(
                        'rpc_update_payment',
                        [
                            'p_payment_id' => $record['id'],
                            'patch' => [
                                'amount' => (int) $data['amount'],
                                'method' => $data['method'],
                                'methodDescription' => filled($data['methodDescription'] ?? null) ? $data['methodDescription'] : null,
                                'paidAt' => Carbon::parse((string) $data['paidAt'])->toIso8601String(),
                                'notes' => $data['notes'] ?? null,
                            ],
                        ],
                        'Pembayaran diperbarui.',
                    )),
                Action::make('delete_payment')
                    ->label('Hapus')
                    ->icon(Heroicon::OutlinedTrash)
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading('Hapus pembayaran?')
                    ->modalDescription(fn (array $record): string => "Pembayaran Rp {$record['amount']} ({$record['method']}) akan dihapus permanen.")
                    ->action(fn (array $record) => $this->callRpc(
                        'rpc_delete_payment',
                        ['p_payment_id' => $record['id']],
                        'Pembayaran dihapus.',
                    )),
            ]);
    }

    /**
     * Only ACTIVE rentals and AKTIF hutang: a payment insert on a COMPLETED rental would
     * change total_paid without recomputing the linked hutang (needs rpc_create_payment).
     *
     * @return array<string, string>
     */
    private function parentOptions(): array
    {
        $options = [];

        foreach ($this->fetch('v_rentals') as $rental) {
            if (($rental['status'] ?? null) === 'ACTIVE') {
                $options['rental:'.$rental['id']] = 'Sewa '.substr((string) $rental['id'], 0, 8);
            }
        }

        foreach ($this->fetch('v_hutang') as $hutang) {
            if (($hutang['status'] ?? null) === 'AKTIF') {
                $options['hutang:'.$hutang['id']] = 'Hutang '.($hutang['user_name'] ?? '');
            }
        }

        return $options;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function paymentPayload(array $data): array
    {
        [$parent, $id] = explode(':', (string) $data['parent'], 2);

        return [
            ($parent === 'rental' ? 'rental_id' : 'hutang_id') => $id,
            'amount' => (int) $data['amount'],
            'method' => $data['method'],
            'method_description' => filled($data['methodDescription'] ?? null) ? $data['methodDescription'] : null,
            'paid_at' => Carbon::parse((string) $data['paidAt'])->toIso8601String(),
            'notes' => filled($data['notes'] ?? null) ? $data['notes'] : null,
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function paymentRows(): array
    {
        $rows = [];

        foreach ($this->fetch('v_rentals') as $rental) {
            foreach ($rental['payments'] ?? [] as $payment) {
                $rows[] = [
                    '__key' => (string) $payment['id'],
                    'id' => $payment['id'],
                    'amount' => $payment['amount'],
                    'method' => $payment['method'],
                    'methodDescription' => $payment['methodDescription'] ?? null,
                    'paidAt' => $payment['paidAt'],
                    'notes' => $payment['notes'] ?? null,
                    'context' => 'Sewa '.substr((string) $rental['id'], 0, 8),
                ];
            }
        }

        foreach ($this->fetch('v_hutang') as $hutang) {
            foreach ($hutang['payments'] ?? [] as $payment) {
                $rows[] = [
                    '__key' => (string) $payment['id'],
                    'id' => $payment['id'],
                    'amount' => $payment['amount'],
                    'method' => $payment['method'],
                    'methodDescription' => $payment['method_description'] ?? null,
                    'paidAt' => $payment['paid_at'],
                    'notes' => $payment['notes'] ?? null,
                    'context' => 'Hutang '.($hutang['user_name'] ?? ''),
                ];
            }
        }

        return $rows;
    }
}
