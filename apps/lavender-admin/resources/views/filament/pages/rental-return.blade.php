<x-filament-panels::page>
    <form wire:submit="submit" class="space-y-6">
        {{ $this->form }}

        <x-filament::section heading="Pratinjau">
            <p class="text-sm text-gray-500 dark:text-gray-400">
                Sisa (pratinjau) — dihitung dari rumus rpc_close_rental dan tidak dikirim ke server.
            </p>
            <p class="mt-2 text-2xl font-bold">
                Sisa (pratinjau): Rp {{ number_format($this->sisaPreview, 0, ',', '.') }}
            </p>
        </x-filament::section>

        <div class="flex justify-end gap-3">
            <x-filament::button tag="a" color="gray" :href="\App\Filament\Pages\RentalsList::getUrl()">
                Batal
            </x-filament::button>

            <x-filament::button type="submit" icon="heroicon-o-check" wire:loading.attr="disabled" wire:target="submit">
                Simpan pengembalian
            </x-filament::button>
        </div>
    </form>
</x-filament-panels::page>
