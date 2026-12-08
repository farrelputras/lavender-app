<?php

namespace App\Filament\Pages;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

final class UsersList extends SupabaseListPage
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static ?string $navigationLabel = 'User';

    protected static ?string $title = 'User';

    protected static ?int $navigationSort = 1;

    public function table(Table $table): Table
    {
        return $table
            ->records(fn (): array => $this->withKeys($this->fetch('v_user_summaries')))
            ->paginated(false)
            ->headerActions([
                Action::make('create_user')
                    ->label('Buat user')
                    ->icon(Heroicon::OutlinedPlus)
                    ->schema($this->profileFields())
                    ->action(fn (array $data) => $this->insertRow('users', $this->profilePayload($data), 'User dibuat.')),
            ])
            ->columns([
                TextColumn::make('name')->label('Nama'),
                TextColumn::make('nickname')->label('Panggilan'),
                TextColumn::make('phone')->label('Telepon'),
                TextColumn::make('verification_status')->label('Verifikasi')->badge(),
                TextColumn::make('universitas')->label('Universitas'),
                TextColumn::make('active_rentals_count')->label('Sewa aktif'),
                TextColumn::make('debt_amount')->label('Hutang')->money('IDR'),
            ])
            ->actions([
                Action::make('edit_user')
                    ->label('Ubah')
                    ->icon(Heroicon::OutlinedPencilSquare)
                    ->schema($this->profileFields())
                    ->fillForm(fn (array $record): array => [
                        'name' => $record['name'] ?? '',
                        'nickname' => $record['nickname'] ?? '',
                        'phone' => $record['phone'] ?? '',
                        'is_mahasiswa' => (bool) ($record['is_mahasiswa'] ?? true),
                        'alamat' => $record['alamat'] ?? '',
                        'kontak_darurat' => $record['kontak_darurat'] ?? '',
                        'notes' => $record['notes'] ?? '',
                    ])
                    ->action(fn (array $record, array $data) => $this->updateRow(
                        'users',
                        $record['id'],
                        $this->profilePayload($data),
                        'User diperbarui.',
                    )),
                Action::make('delete_user')
                    ->label('Hapus')
                    ->icon(Heroicon::OutlinedTrash)
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading('Hapus user?')
                    ->modalDescription(fn (array $record): string => "User {$record['name']} ({$record['phone']}) akan dihapus permanen. Ditolak jika user masih punya sewa atau hutang aktif.")
                    ->action(fn (array $record) => $this->callRpc(
                        'rpc_admin_delete_user',
                        ['p_user_id' => $record['id']],
                        'User dihapus.',
                    )),
            ]);
    }

    /**
     * @return array<int, mixed>
     */
    private function profileFields(): array
    {
        return [
            TextInput::make('name')->label('Nama')->required(),
            TextInput::make('nickname')->label('Panggilan'),
            TextInput::make('phone')->label('Telepon')->required(),
            Toggle::make('is_mahasiswa')->label('Mahasiswa')->default(true),
            TextInput::make('alamat')->label('Alamat'),
            TextInput::make('kontak_darurat')->label('Kontak darurat'),
            Textarea::make('notes')->label('Catatan')->rows(3),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function profilePayload(array $data): array
    {
        return [
            'name' => $data['name'],
            'nickname' => filled($data['nickname'] ?? null) ? $data['nickname'] : null,
            'phone' => $data['phone'],
            'is_mahasiswa' => (bool) ($data['is_mahasiswa'] ?? false),
            'alamat' => filled($data['alamat'] ?? null) ? $data['alamat'] : null,
            'kontak_darurat' => filled($data['kontak_darurat'] ?? null) ? $data['kontak_darurat'] : null,
            'notes' => filled($data['notes'] ?? null) ? $data['notes'] : null,
        ];
    }
}
