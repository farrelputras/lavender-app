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

/**
 * Payments exist only inside v_rentals.payments / v_hutang.payments, so this page
 * builds its rows from those two views instead of having a view of its own.
 */
final class PaymentsList extends SupabaseListPage
{
    private const METHODS = ['CASH' => 'CASH', 'TRANSFER' => 'TRANSFER', 'QRIS' => 'QRIS', 'LAINNYA' => 'LAINNYA'];

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedReceiptPercent;

    protected static ?string $navigationLabel = 'Pembayaran';

    protected static ?string $title = 'Pembayaran';

    protected static ?int $navigationSort = 6;

    public function table(Table $table): Table
    {
        return $table
            ->records(fn (): array => $this->paymentRows())
            ->paginated(false)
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
                        'paidAt' => Carbon::parse((string) $record['paidAt'])->format('Y-m-d H:i:s'),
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
