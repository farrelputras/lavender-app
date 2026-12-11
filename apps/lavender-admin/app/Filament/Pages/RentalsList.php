<?php

namespace App\Filament\Pages;

use App\Services\Supabase\SupabaseClient;
use App\Services\Supabase\SupabaseException;
use App\Support\SewaImport;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn as PreviewColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Carbon;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnitEnum;

final class RentalsList extends SupabaseListPage
{
    private const STATUSES = [
        'ACTIVE' => 'ACTIVE',
        'COMPLETED' => 'COMPLETED',
        'CANCELLED' => 'CANCELLED',
    ];

    /** Lifecycle order — a status sort must never be alphabetical (PRD-9 BR-4). */
    private const STATUS_ORDER = ['ACTIVE' => 0, 'COMPLETED' => 1, 'CANCELLED' => 2];

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static ?string $navigationLabel = 'Sewa';

    protected static string|UnitEnum|null $navigationGroup = 'Transaksi';

    protected static ?string $title = 'Sewa';

    protected static ?int $navigationSort = 1;

    /**
     * Import preview, rebuilt from the uploaded file on every upload (PRD-11
     * BR-2). Holds display fields only — the save step re-parses the file and
     * re-validates against freshly fetched vehicles.
     *
     * @var list<array{line: int, name: string, plate: string, valid: bool, reason: string|null, data: array<string, mixed>}>
     */
    public array $importRows = [];

    public ?string $importError = null;

    public function table(Table $table): Table
    {
        return $table
            ->records(fn (?string $search, ?string $sortColumn, ?string $sortDirection, ?array $filters): array => $this->withKeys(
                $this->rentalRows($search, $sortColumn, $sortDirection, $filters),
            ))
            ->paginated(false)
            ->filters([
                SelectFilter::make('status')->label('Status')->multiple()->options(self::STATUSES),
            ])
            ->headerActions([
                Action::make('create_rental')
                    ->label('Buat sewa')
                    ->icon(Heroicon::OutlinedPlus)
                    ->modalWidth(Width::FourExtraLarge)
                    ->modalDescription('Tarif diketik manual — panel tidak menghitung komposisi tarif.')
                    ->schema([
                        Section::make('Sewa')->columns(2)->schema([
                            Select::make('vehicle_id')
                                ->label('Jenis / No. Polisi')
                                ->options(fn (): array => collect($this->fetch('v_vehicle_summaries'))
                                    ->where('status', 'TERSEDIA')
                                    ->mapWithKeys(fn (array $vehicle): array => [$vehicle['id'] => $vehicle['category'].' · '.$vehicle['plate']])
                                    ->all())
                                ->required(),
                            DateTimePicker::make('start_at')->label('Hari / Tanggal + Jam')->seconds(false)->format('Y-m-d H:i:s')->required(),
                            TextInput::make('paket_hari')->label('Renc lama sewa')->numeric()->default(1)->required()->minValue(0),
                            Select::make('paket_jam')->label('Jam sewa')->options(['0' => '0', '6' => '6', '12' => '12'])->default('0')->required(),
                            TextInput::make('bensin_kotak')->label('BBM')->numeric()->default(4)->minValue(0)->maxValue(8),
                            TextInput::make('tujuan')->label('Tujuan'),
                        ]),
                        Section::make('Penyewa')->columns(2)->schema([
                            TextInput::make('penyewa_nama')->label('Nama Pemakai')->required(),
                            TextInput::make('penyewa_phone')->label('No. HP. Pemakai')->required(),
                            TextInput::make('penyewa_nim')->label('NIM / NRP'),
                            TextInput::make('penyewa_kampus')->label('Kampus'),
                            Textarea::make('penyewa_alamat')->label('Alamat saat ini')->rows(2)->columnSpanFull(),
                        ]),
                        Section::make('Jaminan & Darurat')->columns(2)->schema([
                            Textarea::make('jaminan_lainnya')->label('Jaminan')->rows(2)->columnSpanFull(),
                            TextInput::make('teman_nama')->label('Teman Dekat'),
                            TextInput::make('teman_phone')->label('HP. Teman Dekat'),
                        ]),
                        Section::make('Biaya')->columns(2)->schema([
                            TextInput::make('tarif')->label('Tarif (Rp)')->numeric()->required()->minValue(0),
                            TextInput::make('add_on_description')->label('Add-on lain'),
                            TextInput::make('add_on_amount')->label('Add-on lain (Rp)')->numeric()->default(0)->minValue(0),
                            Checkbox::make('sewa_helm')
                                ->label('Sewa Helm')
                                ->rule(fn (Get $get): Closure => static function (string $attribute, mixed $value, Closure $fail) use ($get): void {
                                    $hasOtherAddOn = trim((string) ($get('add_on_description') ?? '')) !== ''
                                        || (int) ($get('add_on_amount') ?? 0) > 0;

                                    if ($value && $hasOtherAddOn) {
                                        $fail('Add-on lain sudah diisi. Kosongkan Sewa Helm.');
                                    }
                                }),
                            TextInput::make('helm_amount')->label('Sewa Helm (Rp)')->numeric()->minValue(0)
                                ->required(fn (Get $get): bool => (bool) $get('sewa_helm')),
                            TextInput::make('discount')->label('Diskon (Rp)')->numeric()->default(0)->minValue(0),
                            TextInput::make('dp')->label('Uang muka (DP)')->numeric()->default(0)->minValue(0),
                        ]),
                        Section::make('Keterangan')->columns(2)->schema([
                            DateTimePicker::make('due_at')->label('Jatuh tempo')->seconds(false)->format('Y-m-d H:i:s'),
                            TextInput::make('km')->label('KM keluar')->numeric(),
                            Textarea::make('notes')->label('Keperluan')->rows(3)->columnSpanFull(),
                        ]),
                    ])
                    ->action(fn (array $data) => $this->callRpc('rpc_create_rental', [
                        'payload' => $this->createPayload($data),
                    ], 'Sewa dibuat.')),
                Action::make('import_rental')
                    ->label('Impor sewa')
                    ->icon(Heroicon::OutlinedArrowUpTray)
                    ->modalWidth(Width::SevenExtraLarge)
                    ->modalDescription(fn (Action $action): Htmlable => new HtmlString(
                        'Satu baris per sewa, maksimal '.SewaImport::MAX_ROWS.' baris. Baris invalid tidak akan disimpan. '
                        .($action->getModalAction('download_template')?->toHtml() ?? ''),
                    ))
                    ->registerModalActions([
                        Action::make('download_template')
                            ->label('Unduh template')
                            ->icon(Heroicon::OutlinedArrowDownTray)
                            ->link()
                            ->action(fn (): StreamedResponse => SewaImport::template()),
                    ])
                    ->schema([
                        FileUpload::make('file')
                            ->label('File CSV')
                            ->acceptedFileTypes([
                                'text/csv', 'text/x-csv', 'application/csv', 'application/x-csv',
                                'text/comma-separated-values', 'text/x-comma-separated-values',
                                'text/plain', 'application/vnd.ms-excel',
                            ])
                            ->storeFiles(false)
                            ->required()
                            ->live()
                            ->afterStateUpdated(function (?TemporaryUploadedFile $state): void {
                                $this->previewImport($state);
                            }),
                        Text::make(fn (): ?string => $this->importError)
                            ->color('danger')
                            ->visible(fn (): bool => $this->importError !== null),
                        Text::make(fn (): ?string => $this->importSummary())
                            ->visible(fn (): bool => $this->importRows !== []),
                        RepeatableEntry::make('import_preview')
                            ->hiddenLabel()
                            ->state(fn (): array => $this->importRows)
                            ->table([
                                PreviewColumn::make('Baris'),
                                PreviewColumn::make('Penyewa'),
                                PreviewColumn::make('Kendaraan'),
                                PreviewColumn::make('Status'),
                                PreviewColumn::make('Alasan'),
                            ])
                            ->schema([
                                TextEntry::make('line'),
                                TextEntry::make('name'),
                                TextEntry::make('plate'),
                                TextEntry::make('valid')
                                    ->badge()
                                    ->formatStateUsing(fn (bool $state): string => $state ? 'Valid' : 'Tidak valid')
                                    ->color(fn (bool $state): string => $state ? 'success' : 'danger'),
                                TextEntry::make('reason'),
                            ])
                            ->visible(fn (): bool => $this->importRows !== []),
                    ])
                    ->modalSubmitAction(fn (Action $action): Action => $action
                        ->label('Simpan '.$this->validRowCount().' baris')
                        ->disabled($this->validRowCount() === 0))
                    ->action(function (array $data): void {
                        $file = $data['file'] ?? null;

                        $this->saveImport($file instanceof TemporaryUploadedFile ? $file : null);
                    }),
            ])
            ->columns([
                TextColumn::make('return_action')->label('')->view('filament.tables.columns.return-button'),
                TextColumn::make('user_name')->label('Penyewa')->searchable()->sortable(),
                TextColumn::make('vehicle_category')->label('Kategori'),
                TextColumn::make('vehicle_name')->label('Kendaraan'),
                TextColumn::make('vehicle_plate')->label('Plat')->searchable(),
                TextColumn::make('status')->label('Status')->badge()->sortable(),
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
                    ->button()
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
                    ->button()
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
     * The preview step: rebuilds every row's verdict from the uploaded file and
     * writes nothing (PRD-11 AC-3/AC-8). The validator only reads `vehicles`.
     */
    public function previewImport(?TemporaryUploadedFile $file): void
    {
        $this->importRows = [];
        $this->importError = null;

        if (! $file instanceof TemporaryUploadedFile) {
            return;
        }

        $preview = $this->parseCsv($file);

        $this->importError = $preview['error'];

        // Preview carries display fields only; the save step re-reads `data` from
        // the file, so keeping it here would double the Livewire payload per request.
        $this->importRows = array_map(
            fn (array $row): array => array_diff_key($row, ['data' => true]),
            $preview['rows'],
        );
    }

    /**
     * Re-parses and re-validates before writing, so a vehicle taken since the
     * preview is reported instead of saved. One `rpc_create_rental` per row that
     * the preview approved, sequentially, through the same `createPayload()` the
     * "Buat sewa" form uses (AC-6). A failed row never stops the next (BR-7).
     */
    public function saveImport(?TemporaryUploadedFile $file): void
    {
        if (! $file instanceof TemporaryUploadedFile) {
            return;
        }

        $preview = $this->parseCsv($file);

        if ($preview['error'] !== null) {
            Notification::make()->title('Impor gagal')->body($preview['error'])->danger()->send();

            return;
        }

        $fresh = collect($preview['rows'])->keyBy('line');

        $saved = 0;
        $failures = [];

        foreach ($this->importRows as $row) {
            if (! $row['valid']) {
                continue; // Invalid rows were never approved and are never sent.
            }

            $current = $fresh->get($row['line']);

            if (! is_array($current) || ! $current['valid']) {
                $failures[] = 'baris '.$row['line'].': '.($current['reason'] ?? 'data berubah saat menyimpan');

                continue;
            }

            try {
                app(SupabaseClient::class)->rpc('rpc_create_rental', [
                    'payload' => $this->createPayload($current['data']),
                ]);

                $saved++;
            } catch (SupabaseException|ConnectionException $exception) {
                $failures[] = 'baris '.$row['line'].': '.$exception->getMessage();
            }
        }

        $this->importRows = [];
        $this->importError = null;

        $body = $saved.' disimpan · '.count($failures).' gagal';

        if ($failures !== []) {
            $body .= ' — '.implode('; ', array_slice($failures, 0, 10));

            if (count($failures) > 10) {
                $body .= '; … +'.(count($failures) - 10).' gagal lainnya';
            }
        }

        $notification = Notification::make()->title('Impor selesai')->body($body);

        ($failures === [] ? $notification->success() : $notification->warning())->send();
    }

    /**
     * @return array{error: string|null, rows: list<array<string, mixed>>}
     */
    private function parseCsv(TemporaryUploadedFile $file): array
    {
        $stream = $file->readStream();

        if (! is_resource($stream)) {
            return ['error' => 'File tidak bisa dibaca.', 'rows' => []];
        }

        try {
            return (new SewaImport($this->fetch('v_vehicle_summaries')))->parse($stream);
        } finally {
            fclose($stream);
        }
    }

    private function importSummary(): ?string
    {
        if ($this->importRows === []) {
            return null;
        }

        $total = count($this->importRows);
        $valid = $this->validRowCount();

        return $total.' baris · '.$valid.' valid · '.($total - $valid).' tidak valid';
    }

    private function validRowCount(): int
    {
        return count(array_filter($this->importRows, fn (array $row): bool => $row['valid']));
    }

    /**
     * v_rentals carries payment/charge JSON for the payment page, v_rental_list carries
     * the human names and the vehicle category. Merge the display labels once per table
     * load, then apply the display-only search, status filter and sort (PRD-9 BR-3…BR-9).
     *
     * @return array<int, array<string, mixed>>
     */
    private function rentalRows(
        ?string $search,
        ?string $sortColumn,
        ?string $sortDirection,
        ?array $filters,
    ): array {
        $labels = collect($this->fetch('v_rental_list'))->keyBy('id');

        $rows = array_map(function (array $rental) use ($labels): array {
            $label = $labels->get($rental['id'], []);

            return $rental + [
                'user_name' => $label['user_name'] ?? '—',
                'vehicle_name' => $label['vehicle_name'] ?? '—',
                'vehicle_plate' => $label['vehicle_plate'] ?? '',
                'vehicle_category' => $label['vehicle_category'] ?? null,
                'vehicle_label' => trim(($label['vehicle_name'] ?? '—').' · '.($label['vehicle_plate'] ?? '')),
            ];
        }, $this->fetch('v_rentals'));

        $needle = mb_strtolower(trim((string) $search));

        if ($needle !== '') {
            $rows = array_values(array_filter(
                $rows,
                fn (array $row): bool => str_contains(mb_strtolower((string) $row['user_name']), $needle)
                    || str_contains(mb_strtolower((string) $row['vehicle_plate']), $needle),
            ));
        }

        $statuses = $filters['status']['values'] ?? [];

        if (filled($statuses)) {
            $rows = array_values(array_filter(
                $rows,
                fn (array $row): bool => in_array($row['status'] ?? null, $statuses, true),
            ));
        }

        return $this->sortRentalRows($rows, $sortColumn, $sortDirection);
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<int, array<string, mixed>>
     */
    private function sortRentalRows(array $rows, ?string $sortColumn, ?string $sortDirection): array
    {
        $multiplier = $sortDirection === 'desc' ? -1 : 1;

        if ($sortColumn === 'status') {
            usort(
                $rows,
                fn (array $a, array $b): int => ((self::STATUS_ORDER[$a['status'] ?? ''] ?? 9) <=> (self::STATUS_ORDER[$b['status'] ?? ''] ?? 9)) * $multiplier,
            );
        } elseif ($sortColumn === 'user_name') {
            usort(
                $rows,
                fn (array $a, array $b): int => strcasecmp((string) $a['user_name'], (string) $b['user_name']) * $multiplier,
            );
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function createPayload(array $data): array
    {
        $start = Carbon::parse((string) $data['start_at']);

        $due = filled($data['due_at'] ?? null)
            ? Carbon::parse((string) $data['due_at'])
            : $start->copy()->addDays((int) ($data['paket_hari'] ?? 0))->addHours((int) ($data['paket_jam'] ?? 0));

        $payload = [
            'id' => (string) Str::uuid(),
            'userId' => null,
            'vehicleId' => $data['vehicle_id'],
            'startAt' => $start->toIso8601String(),
            'dueAt' => $due->toIso8601String(),
            'paketHari' => (int) ($data['paket_hari'] ?? 0),
            'paketJam' => (int) ($data['paket_jam'] ?? 0),
            'tarif' => (int) $data['tarif'],
            'addOn' => $this->addOnPayload($data),
            'jaminan' => [
                'items' => [],
                'lainnyaDescription' => $this->nullableText($data['jaminan_lainnya'] ?? null),
            ],
            'kondisiKeluar' => [
                'bensinKotak' => (int) ($data['bensin_kotak'] ?? 0),
                'km' => filled($data['km'] ?? null) ? (int) $data['km'] : null,
                'photos' => [],
            ],
            'discount' => (int) ($data['discount'] ?? 0),
            'notes' => (string) ($data['notes'] ?? ''),
            'tujuan' => $this->nullableText($data['tujuan'] ?? null),
            'penyewaNama' => $this->nullableText($data['penyewa_nama'] ?? null),
            'penyewaNim' => $this->nullableText($data['penyewa_nim'] ?? null),
            'penyewaKampus' => $this->nullableText($data['penyewa_kampus'] ?? null),
            'penyewaPhone' => $this->nullableText($data['penyewa_phone'] ?? null),
            'penyewaAlamat' => $this->nullableText($data['penyewa_alamat'] ?? null),
            'temanNama' => $this->nullableText($data['teman_nama'] ?? null),
            'temanPhone' => $this->nullableText($data['teman_phone'] ?? null),
        ];

        $dp = (int) ($data['dp'] ?? 0);

        if ($dp > 0) {
            $payload['newPayments'] = [[
                'amount' => $dp,
                'method' => 'CASH',
                'paidAt' => Carbon::now()->toIso8601String(),
            ]];
        }

        return $payload;
    }

    /**
     * "Add-on lain" wins over Sewa Helm; the form rule stops both being filled at once.
     *
     * @param  array<string, mixed>  $data
     * @return array{description: string, amount: int}
     */
    private function addOnPayload(array $data): array
    {
        $description = trim((string) ($data['add_on_description'] ?? ''));
        $amount = (int) ($data['add_on_amount'] ?? 0);

        if ($description !== '' || $amount > 0) {
            return ['description' => $description, 'amount' => $amount];
        }

        if ((bool) ($data['sewa_helm'] ?? false)) {
            return ['description' => 'Sewa helm', 'amount' => (int) ($data['helm_amount'] ?? 0)];
        }

        return ['description' => '', 'amount' => 0];
    }

    /**
     * Blank (or whitespace-only) text becomes null, never "" — the RPC reads plain
     * `payload->>'key'`, so "" would survive as an empty string.
     */
    private function nullableText(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
