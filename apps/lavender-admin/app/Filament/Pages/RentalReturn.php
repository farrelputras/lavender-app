<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\QueriesSupabaseViews;
use App\Services\Supabase\SupabaseClient;
use App\Services\Supabase\SupabaseException;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Locked;

/**
 * Closes an ACTIVE rental through `rpc_close_rental`. The DB owns every money
 * computation (§6, PRD-12 BR-6): this page sends only the numbers an operator typed.
 *
 * @property-read Schema $form
 */
final class RentalReturn extends Page
{
    use QueriesSupabaseViews;

    private const METHODS = [
        'CASH' => 'CASH',
        'TRANSFER' => 'TRANSFER',
        'QRIS' => 'QRIS',
        'LAINNYA' => 'LAINNYA',
    ];

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $title = 'Proses pengembalian';

    protected string $view = 'filament.pages.rental-return';

    #[Locked]
    public string $rentalId = '';

    /** @var array<string, mixed> */
    #[Locked]
    public array $rentalData = [];

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    /**
     * The browser passes the rental as `?rental=<id>`; tests pass it as a mount
     * parameter. A non-ACTIVE rental never renders the form (PRD-12 BR-10/AC-9).
     */
    public function mount(?string $rental = null): void
    {
        $this->rentalId = trim((string) ($rental ?? request()->query('rental', '')));

        $row = $this->rentalRow($this->rentalId);

        if (($row['status'] ?? null) !== 'ACTIVE') {
            $this->refuse('Sewa tidak ditemukan atau bukan ACTIVE.');

            return;
        }

        $this->rentalData = $row;

        $this->form->fill($this->prefill($row));
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Konteks sewa')
                    ->columns(2)
                    ->schema([
                        Text::make(fn (): string => 'Penyewa: '.($this->rentalData['user_name'] ?? '—')),
                        Text::make(fn (): string => 'Kendaraan: '.$this->vehicleLabel()),
                        Text::make(fn (): string => 'Mulai: '.$this->displayTime('start_at')),
                        Text::make(fn (): string => 'Jatuh tempo: '.$this->displayTime('due_at')),
                        Text::make(fn (): string => 'Bensin keluar: '.(int) ($this->rentalData['kondisi_keluar']['bensinKotak'] ?? 0).' kotak'),
                    ]),
                Section::make('Pengembalian')
                    ->columns(2)
                    ->schema([
                        DateTimePicker::make('returnedAt')
                            ->label('Waktu kembali')
                            ->seconds(false)
                            ->format('Y-m-d H:i:s')
                            ->required(),
                        TextInput::make('bensinKembali')
                            ->label('Bensin kembali (0–8)')
                            ->integer()
                            ->minValue(0)
                            ->maxValue(8)
                            ->required(),
                        TextInput::make('kmKembali')->label('KM kembali')->integer()->minValue(0),
                        TextInput::make('subtotalSewa')
                            ->label('Subtotal sewa (Rp)')
                            ->integer()
                            ->minValue(0)
                            ->required()
                            ->live(onBlur: true),
                        TextInput::make('discount')
                            ->label('Diskon (Rp)')
                            ->integer()
                            ->minValue(0)
                            ->default(0)
                            ->live(onBlur: true),
                    ]),
                Section::make('Biaya tambahan')
                    ->schema([
                        Repeater::make('extraFees')
                            ->label('Biaya tambahan')
                            ->addActionLabel('Tambah biaya')
                            ->schema([
                                TextInput::make('description')->label('Deskripsi')->required()->maxLength(255),
                                TextInput::make('amount')->label('Jumlah (Rp)')->integer()->required()->live(onBlur: true),
                            ])
                            ->columns(2)
                            ->default([])
                            ->live(),
                    ]),
                Section::make('Pembayaran baru')
                    ->schema([
                        Repeater::make('newPayments')
                            ->label('Pembayaran baru')
                            ->addActionLabel('Tambah pembayaran')
                            ->schema([
                                TextInput::make('amount')
                                    ->label('Jumlah (Rp)')
                                    ->integer()
                                    ->minValue(0)
                                    ->required()
                                    ->live(onBlur: true),
                                Select::make('method')
                                    ->label('Metode')
                                    ->options(self::METHODS)
                                    ->required()
                                    ->live(),
                                TextInput::make('methodDescription')
                                    ->label('Keterangan metode')
                                    ->required(fn (Get $get): bool => $get('method') === 'LAINNYA')
                                    ->visible(fn (Get $get): bool => $get('method') === 'LAINNYA'),
                                DateTimePicker::make('paidAt')
                                    ->label('Tanggal bayar')
                                    ->seconds(false)
                                    ->format('Y-m-d H:i:s')
                                    ->default(fn (): string => now()->format('Y-m-d H:i:s'))
                                    ->required(),
                                Textarea::make('notes')->label('Catatan')->rows(1)->columnSpanFull(),
                            ])
                            ->columns(2)
                            ->default([])
                            ->live(),
                    ]),
                Section::make('Keterangan')
                    ->columns(2)
                    ->schema([
                        TextInput::make('tujuan')->label('Tujuan'),
                        Textarea::make('notes')->label('Catatan')->rows(3)->columnSpanFull(),
                    ]),
            ])
            ->statePath('data');
    }

    /**
     * Display only (PRD-12 BR-7). Mirrors the deployed RPC:
     * `GREATEST(0, subtotal + Σcharges − discount) − (total_paid + ΣnewPayments)`,
     * with existing charges kept outside the seeded subtotal so they count once.
     */
    public function getSisaPreviewProperty(): int
    {
        $data = $this->data ?? [];

        $subtotal = (int) ($data['subtotalSewa'] ?? 0);
        $discount = (int) ($data['discount'] ?? 0);
        $newFees = collect($data['extraFees'] ?? [])->sum(fn (array $fee): int => (int) ($fee['amount'] ?? 0));
        $existingCharges = collect($this->rentalData['charges'] ?? [])->sum(fn (array $charge): int => (int) ($charge['amount'] ?? 0));
        $alreadyPaid = (int) ($this->rentalData['total_paid'] ?? 0);
        $newPayments = collect($data['newPayments'] ?? [])->sum(fn (array $payment): int => (int) ($payment['amount'] ?? 0));

        return max(0, $subtotal + $newFees + $existingCharges - $discount) - ($alreadyPaid + $newPayments);
    }

    public function submit(): void
    {
        $data = $this->form->getState();

        // Second layer of BR-10: the row may have changed since the page opened.
        $fresh = $this->rentalRow($this->rentalId);

        if (($fresh['status'] ?? null) !== 'ACTIVE') {
            $this->refuse('Sewa sudah tidak ACTIVE.');

            return;
        }

        try {
            app(SupabaseClient::class)->rpc('rpc_close_rental', [
                'p_rental_id' => $this->rentalId,
                'payload' => $this->closePayload($data),
            ]);
        } catch (SupabaseException|ConnectionException $exception) {
            Notification::make()->danger()->title('Gagal')->body($exception->getMessage())->send();

            return;
        }

        Notification::make()->success()->title('Pengembalian disimpan.')->send();

        $this->redirect(RentalsList::getUrl(), navigate: true);
    }

    /**
     * Keys and item keys mirror the deployed `rpc_close_rental` body
     * (20260721150806_close_rental_exclude_deleted_payments.sql:79-120), not a total.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function closePayload(array $data): array
    {
        return [
            'returnedAt' => Carbon::parse((string) $data['returnedAt'])->toIso8601String(),
            'kondisiKembali' => [
                'bensinKotak' => (int) $data['bensinKembali'],
                'km' => filled($data['kmKembali'] ?? null) ? (int) $data['kmKembali'] : null,
                'photos' => [],
            ],
            'subtotalSewa' => (int) $data['subtotalSewa'],
            'extraFees' => array_values(array_map(
                fn (array $fee): array => [
                    'description' => (string) $fee['description'],
                    'amount' => (int) $fee['amount'],
                ],
                $data['extraFees'] ?? [],
            )),
            'discount' => (int) ($data['discount'] ?? 0),
            // Null, not "": the body's COALESCE keeps an existing tujuan (20260721150806_…sql:89).
            'tujuan' => filled($data['tujuan'] ?? null) ? trim((string) $data['tujuan']) : null,
            'notes' => trim((string) ($data['notes'] ?? '')),
            'newPayments' => array_values(array_map(
                fn (array $payment): array => [
                    'amount' => (int) $payment['amount'],
                    'method' => (string) $payment['method'],
                    'methodDescription' => ($payment['method'] ?? null) === 'LAINNYA'
                        ? trim((string) ($payment['methodDescription'] ?? ''))
                        : null,
                    'paidAt' => Carbon::parse((string) $payment['paidAt'])->toIso8601String(),
                    'notes' => filled($payment['notes'] ?? null) ? trim((string) $payment['notes']) : null,
                ],
                $data['newPayments'] ?? [],
            )),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function prefill(array $rental): array
    {
        return [
            'returnedAt' => now()->format('Y-m-d H:i:s'),
            'bensinKembali' => (int) ($rental['kondisi_keluar']['bensinKotak'] ?? 0),
            'kmKembali' => null,
            // "Harga akhir" seed: the RPC recomputes total_bill from subtotal + charges − discount.
            'subtotalSewa' => (int) ($rental['tarif'] ?? 0) + (int) ($rental['add_on']['amount'] ?? 0),
            'discount' => (int) ($rental['discount'] ?? 0),
            'extraFees' => [],
            'newPayments' => [],
            'tujuan' => (string) ($rental['tujuan'] ?? ''),
            'notes' => (string) ($rental['notes'] ?? ''),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function rentalRow(string $id): ?array
    {
        if ($id === '') {
            return null;
        }

        $rental = collect($this->fetch('v_rentals'))->firstWhere('id', $id);

        if (! is_array($rental)) {
            return null;
        }

        $label = collect($this->fetch('v_rental_list'))->firstWhere('id', $id);

        return $rental + [
            'user_name' => $label['user_name'] ?? '—',
            'vehicle_name' => $label['vehicle_name'] ?? '—',
            'vehicle_plate' => $label['vehicle_plate'] ?? '',
        ];
    }

    private function vehicleLabel(): string
    {
        return trim(($this->rentalData['vehicle_name'] ?? '—').' · '.($this->rentalData['vehicle_plate'] ?? ''));
    }

    private function displayTime(string $key): string
    {
        $value = $this->rentalData[$key] ?? null;

        if (blank($value)) {
            return '—';
        }

        return Carbon::parse((string) $value)->timezone(config('app.timezone'))->format('d M Y H:i');
    }

    private function refuse(string $message): void
    {
        Notification::make()->danger()->title('Gagal')->body($message)->send();

        $this->redirect(RentalsList::getUrl(), navigate: true);
    }
}
