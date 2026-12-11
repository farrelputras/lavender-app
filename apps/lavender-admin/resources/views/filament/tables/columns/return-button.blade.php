@php
    $record = $getRecord();
@endphp

@if (($record['status'] ?? null) === 'ACTIVE')
    <x-filament::button
        tag="a"
        size="sm"
        icon="heroicon-o-arrow-uturn-left"
        :href="\App\Filament\Pages\RentalReturn::getUrl(['rental' => $record['id']])"
    >
        Proses pengembalian
    </x-filament::button>
@endif
