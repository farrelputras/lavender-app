<?php

namespace Tests\Feature;

use App\Filament\Pages\HutangList;
use App\Filament\Pages\PaymentsList;
use App\Filament\Pages\RentalsList;
use App\Filament\Pages\UsersList;
use App\Filament\Pages\VehiclesList;
use Filament\Actions\Action;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class PanelActionsTest extends TestCase
{
    private const RENTAL_ID = 'rental-1';

    private const PAYMENT_ID = 'payment-1';

    private const USER_ID = 'user-1';

    private const VEHICLE_ID = 'vehicle-1';

    private const HUTANG_ID = 'hutang-1';

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->withSession(['supabase.access_token' => 'user-jwt']);
    }

    public function test_update_rental_sends_the_notes_patch_as_rpc_arguments(): void
    {
        $this->fakeViews();

        Livewire::test(RentalsList::class)
            ->callAction(TestAction::make('update_rental')->table(self::RENTAL_ID), ['notes' => 'catatan baru']);

        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://supabase.test/rest/v1/rpc/rpc_update_rental'
            && $request->data() === [
                'p_rental_id' => self::RENTAL_ID,
                'patch' => ['notes' => 'catatan baru'],
            ]);
    }

    public function test_update_payment_sends_the_camel_case_patch_as_rpc_arguments(): void
    {
        $this->fakeViews();

        Livewire::test(PaymentsList::class)
            ->callAction(TestAction::make('update_payment')->table(self::PAYMENT_ID), [
                'amount' => 50000,
                'method' => 'CASH',
                'methodDescription' => null,
                'paidAt' => '2026-12-01 10:00:00',
                'notes' => 'dp',
            ]);

        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://supabase.test/rest/v1/rpc/rpc_update_payment'
            && $request->data() === [
                'p_payment_id' => self::PAYMENT_ID,
                'patch' => [
                    'amount' => 50000,
                    'method' => 'CASH',
                    'methodDescription' => null,
                    'paidAt' => '2026-12-01T10:00:00+00:00',
                    'notes' => 'dp',
                ],
            ]);
    }

    public function test_delete_payment_requires_confirmation_then_sends_the_payment_id(): void
    {
        $this->assertConfirmedDelete(PaymentsList::class, 'delete_payment', self::PAYMENT_ID, 'rpc_delete_payment', [
            'p_payment_id' => self::PAYMENT_ID,
        ]);
    }

    public function test_delete_rental_requires_confirmation_then_sends_the_rental_id(): void
    {
        $this->assertConfirmedDelete(RentalsList::class, 'delete_rental', self::RENTAL_ID, 'rpc_admin_delete_rental', [
            'p_rental_id' => self::RENTAL_ID,
        ]);
    }

    public function test_delete_user_requires_confirmation_then_sends_the_user_id(): void
    {
        $this->assertConfirmedDelete(UsersList::class, 'delete_user', self::USER_ID, 'rpc_admin_delete_user', [
            'p_user_id' => self::USER_ID,
        ]);
    }

    public function test_delete_vehicle_requires_confirmation_then_sends_the_vehicle_id(): void
    {
        $this->assertConfirmedDelete(VehiclesList::class, 'delete_vehicle', self::VEHICLE_ID, 'rpc_admin_delete_vehicle', [
            'p_vehicle_id' => self::VEHICLE_ID,
        ]);
    }

    public function test_delete_hutang_requires_confirmation_then_sends_the_hutang_id(): void
    {
        $this->assertConfirmedDelete(HutangList::class, 'delete_hutang', self::HUTANG_ID, 'rpc_admin_delete_hutang', [
            'p_hutang_id' => self::HUTANG_ID,
        ]);
    }

    /**
     * @param  class-string  $page
     * @param  array<string, mixed>  $args
     */
    private function assertConfirmedDelete(string $page, string $action, string $record, string $rpc, array $args): void
    {
        $this->fakeViews();

        $component = Livewire::test($page);

        $component->assertActionExists(
            TestAction::make($action)->table($record),
            fn (Action $action): bool => $action->isConfirmationRequired(),
        );

        $component->mountAction(TestAction::make($action)->table($record));

        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), '/rpc/'));

        $component->callMountedAction();

        Http::assertSent(fn (Request $request): bool => $request->url() === "https://supabase.test/rest/v1/rpc/{$rpc}"
            && $request->data() === $args);
    }

    private function fakeViews(): void
    {
        Http::fake([
            'supabase.test/rest/v1/v_rentals_due_today?*' => Http::response([]),
            'supabase.test/rest/v1/v_rentals?*' => Http::response([[
                'id' => self::RENTAL_ID,
                'status' => 'ACTIVE',
                'start_at' => '2026-12-01T00:00:00+00:00',
                'due_at' => '2026-12-09T00:00:00+00:00',
                'total_bill' => 100000,
                'total_paid' => 50000,
                'notes' => 'catatan lama',
                'payments' => [[
                    'id' => self::PAYMENT_ID,
                    'amount' => 50000,
                    'method' => 'CASH',
                    'methodDescription' => null,
                    'paidAt' => '2026-12-01T10:00:00+00:00',
                    'notes' => null,
                ]],
            ]]),
            'supabase.test/rest/v1/v_rental_list?*' => Http::response([[
                'id' => self::RENTAL_ID,
                'user_name' => 'Budi',
                'vehicle_name' => 'Avanza',
                'vehicle_plate' => 'BK 1 AA',
            ]]),
            'supabase.test/rest/v1/v_user_summaries?*' => Http::response([[
                'id' => self::USER_ID,
                'name' => 'Budi',
                'phone' => '0812',
                'verification_status' => 'BELUM_DIVERIFIKASI',
                'active_rentals_count' => 0,
                'debt_amount' => 0,
            ]]),
            'supabase.test/rest/v1/v_vehicle_summaries?*' => Http::response([[
                'id' => self::VEHICLE_ID,
                'name' => 'Avanza',
                'plate' => 'BK 1 AA',
                'category' => 'MPV',
                'status' => 'TERSEDIA',
                'rate_24h' => 350000,
            ]]),
            'supabase.test/rest/v1/v_hutang?*' => Http::response([[
                'id' => self::HUTANG_ID,
                'user_name' => 'Budi',
                'rental_id' => self::RENTAL_ID,
                'jumlah_awal' => 80000,
                'status' => 'AKTIF',
                'created_at' => '2026-12-01T00:00:00+00:00',
                'payments' => [],
            ]]),
            'supabase.test/rest/v1/rpc/*' => Http::response(null, 204),
        ]);
    }
}
