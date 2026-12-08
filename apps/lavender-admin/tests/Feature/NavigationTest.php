<?php

namespace Tests\Feature;

use App\Filament\Widgets\DueTodayTable;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class NavigationTest extends TestCase
{
    public function test_sidebar_groups_transactions_then_data(): void
    {
        $this->assertSame(
            [
                'Transaksi' => ['Sewa', 'Pembayaran'],
                'Data' => ['User', 'Kendaraan', 'Hutang'],
            ],
            $this->sidebar(),
        );
    }

    public function test_dashboard_shows_the_due_today_table(): void
    {
        $this->assertContains(DueTodayTable::class, Filament::getPanel('admin')->getWidgets());
    }

    public function test_due_today_widget_renders_the_overdue_row(): void
    {
        $this->withSession(['supabase.access_token' => 'test-jwt']);
        Http::fake([
            'supabase.test/rest/v1/v_rentals_due_today?*' => Http::response([[
                'id' => 'rental-1',
                'user_name' => 'Budi',
                'vehicle_name' => 'Vario',
                'vehicle_plate' => 'B 1 XY',
                'due_at' => '2026-01-01T00:00:00+00:00',
            ]]),
        ]);

        Livewire::test(DueTodayTable::class)
            ->assertSee('Jatuh tempo hari ini')
            ->assertSee('Budi')
            ->assertSee('TERLAMBAT');
    }

    /**
     * @return array<string, array<int, string>>
     */
    private function sidebar(): array
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        return collect(Filament::getNavigation())
            ->filter(fn ($group): bool => filled($group->getLabel()))
            ->mapWithKeys(fn ($group): array => [
                (string) $group->getLabel() => collect($group->getItems())
                    ->map(fn ($item): string => (string) $item->getLabel())
                    ->all(),
            ])
            ->all();
    }
}
