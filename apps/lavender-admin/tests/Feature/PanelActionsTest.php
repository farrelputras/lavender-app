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
use Illuminate\Support\Str;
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
                    'paidAt' => '2026-12-01T10:00:00+07:00',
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

    public function test_create_user_posts_the_profile_fields_to_the_users_table(): void
    {
        $this->fakeViews();

        Livewire::test(UsersList::class)
            ->callAction(TestAction::make('create_user')->table(), self::userForm());

        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://supabase.test/rest/v1/users'
            && $request->method() === 'POST'
            && $request->data() === self::userForm());
    }

    public function test_edit_user_patches_the_profile_fields_of_one_row(): void
    {
        $this->fakeViews();

        Livewire::test(UsersList::class)
            ->callAction(TestAction::make('edit_user')->table(self::USER_ID), self::userForm());

        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://supabase.test/rest/v1/users?id=eq.'.self::USER_ID
            && $request->method() === 'PATCH'
            && $request->data() === self::userForm());
    }

    public function test_create_vehicle_posts_rates_and_identity(): void
    {
        $this->fakeViews();

        Livewire::test(VehiclesList::class)
            ->callAction(TestAction::make('create_vehicle')->table(), self::vehicleForm());

        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://supabase.test/rest/v1/vehicles'
            && $request->method() === 'POST'
            && $request->data() === self::vehicleForm());
    }

    public function test_edit_vehicle_patches_rates_and_identity_of_one_row(): void
    {
        $this->fakeViews();

        Livewire::test(VehiclesList::class)
            ->callAction(TestAction::make('edit_vehicle')->table(self::VEHICLE_ID), self::vehicleForm());

        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://supabase.test/rest/v1/vehicles?id=eq.'.self::VEHICLE_ID
            && $request->method() === 'PATCH'
            && $request->data() === self::vehicleForm());
    }

    public function test_edit_vehicle_to_tersedia_is_refused_while_an_active_rental_uses_it(): void
    {
        $this->fakeViews(rentalOverrides: ['vehicle_id' => self::VEHICLE_ID]);

        Livewire::test(VehiclesList::class)
            ->callAction(TestAction::make('edit_vehicle')->table(self::VEHICLE_ID), self::vehicleForm())
            ->assertNotified('Gagal');

        Http::assertNotSent(fn (Request $request): bool => $request->method() === 'PATCH');
    }

    public function test_a_refused_write_shows_a_danger_notification(): void
    {
        Http::fake([
            'supabase.test/rest/v1/v_user_summaries?*' => Http::response([]),
            'supabase.test/rest/v1/users' => Http::response(['message' => 'duplicate key value violates unique constraint'], 409),
        ]);

        Livewire::test(UsersList::class)
            ->callAction(TestAction::make('create_user')->table(), self::userForm())
            ->assertNotified('Gagal');
    }

    public function test_payment_edit_form_prefills_the_stored_instant_as_wib_wall_time(): void
    {
        $this->fakeViews();

        Livewire::test(PaymentsList::class)
            ->mountTableAction('update_payment', self::PAYMENT_ID)
            ->assertSchemaStateSet(['paidAt' => '2026-12-01 17:00:00']);
    }

    public function test_create_payment_for_an_active_rental_posts_a_rental_payment(): void
    {
        $this->fakeViews();

        Livewire::test(PaymentsList::class)
            ->callAction(TestAction::make('create_payment')->table(), self::paymentForm('rental:'.self::RENTAL_ID));

        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://supabase.test/rest/v1/payments'
            && $request->method() === 'POST'
            && $request->data() === self::paymentForm('rental:'.self::RENTAL_ID, forPayload: true));
    }

    public function test_create_payment_for_a_hutang_posts_a_hutang_payment(): void
    {
        $this->fakeViews();

        Livewire::test(PaymentsList::class)
            ->callAction(TestAction::make('create_payment')->table(), self::paymentForm('hutang:'.self::HUTANG_ID));

        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://supabase.test/rest/v1/payments'
            && $request->method() === 'POST'
            && $request->data() === self::paymentForm('hutang:'.self::HUTANG_ID, forPayload: true));
    }

    public function test_create_rental_calls_rpc_create_rental_with_a_minted_id_and_typed_tarif(): void
    {
        $this->fakeViews();

        Livewire::test(RentalsList::class)
            ->callAction(TestAction::make('create_rental')->table(), self::rentalForm());

        Http::assertSent(function (Request $request): bool {
            if ($request->url() !== 'https://supabase.test/rest/v1/rpc/rpc_create_rental') {
                return false;
            }

            $payload = $request->data()['payload'] ?? [];

            return Str::isUuid($payload['id'] ?? '')
                && collect($payload)->except('id')->all() === [
                    'userId' => null,
                    'vehicleId' => self::VEHICLE_ID,
                    'startAt' => '2026-12-01T08:00:00+07:00',
                    'dueAt' => '2026-12-02T08:00:00+07:00',
                    'paketHari' => 1,
                    'paketJam' => 0,
                    'tarif' => 350000,
                    'addOn' => ['description' => '', 'amount' => 0],
                    'jaminan' => ['items' => [], 'lainnyaDescription' => null],
                    'kondisiKeluar' => ['bensinKotak' => 4, 'km' => null, 'photos' => []],
                    'discount' => 0,
                    'notes' => '',
                    'tujuan' => null,
                    'penyewaNama' => 'Budi Santoso',
                    'penyewaNim' => null,
                    'penyewaKampus' => null,
                    'penyewaPhone' => '081234567890',
                    'penyewaAlamat' => null,
                    'temanNama' => null,
                    'temanPhone' => null,
                ];
        });
    }

    public function test_create_rental_is_refused_when_the_vehicle_is_no_longer_available(): void
    {
        $this->fakeViews(vehicleOverrides: ['status' => 'DISEWA']);

        Livewire::test(RentalsList::class)
            ->callAction(TestAction::make('create_rental')->table(), self::rentalForm())
            ->assertHasFormErrors(['vehicle_id']);

        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), '/rpc/rpc_create_rental'));
    }

    public function test_create_payment_is_refused_when_the_rental_is_no_longer_active(): void
    {
        $this->fakeViews(rentalOverrides: ['status' => 'COMPLETED']);

        Livewire::test(PaymentsList::class)
            ->callAction(TestAction::make('create_payment')->table(), self::paymentForm('rental:'.self::RENTAL_ID))
            ->assertHasFormErrors(['parent']);

        Http::assertNotSent(fn (Request $request): bool => $request->url() === 'https://supabase.test/rest/v1/payments');
    }

    public function test_create_payment_requires_a_method_description_for_lainnya(): void
    {
        $this->fakeViews();

        $form = self::paymentForm('rental:'.self::RENTAL_ID);
        $form['method'] = 'LAINNYA';

        Livewire::test(PaymentsList::class)
            ->callAction(TestAction::make('create_payment')->table(), $form)
            ->assertHasFormErrors(['methodDescription']);

        Http::assertNotSent(fn (Request $request): bool => $request->url() === 'https://supabase.test/rest/v1/payments');
    }

    public function test_create_hutang_posts_a_manual_hutang_without_a_rental(): void
    {
        $this->fakeViews();

        Livewire::test(HutangList::class)
            ->callAction(TestAction::make('create_hutang')->table(), [
                'user_id' => self::USER_ID,
                'jumlah_awal' => 50000,
                'notes' => 'pinjam',
            ]);

        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://supabase.test/rest/v1/hutang'
            && $request->method() === 'POST'
            && $request->data() === [
                'user_id' => self::USER_ID,
                'rental_id' => null,
                'jumlah_awal' => 50000,
                'notes' => 'pinjam',
            ]);
    }

    public function test_edit_hutang_patches_only_notes(): void
    {
        $this->fakeViews();

        Livewire::test(HutangList::class)
            ->callAction(TestAction::make('edit_hutang')->table(self::HUTANG_ID), ['notes' => 'janji bayar']);

        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://supabase.test/rest/v1/hutang?id=eq.'.self::HUTANG_ID
            && $request->method() === 'PATCH'
            && $request->data() === ['notes' => 'janji bayar']);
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

    /**
     * @return array<string, mixed>
     */
    private static function userForm(): array
    {
        return [
            'name' => 'Siti',
            'nickname' => 'Siti',
            'phone' => '08123456789',
            'is_mahasiswa' => true,
            'alamat' => 'Jl. Melati 1',
            'kontak_darurat' => '0811000',
            'notes' => 'teman Budi',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function vehicleForm(): array
    {
        return [
            'name' => 'Avanza',
            'plate' => 'BK 1 AA',
            'category' => 'MOBIL',
            'rate_6h' => 150000,
            'rate_12h' => 220000,
            'rate_24h' => 350000,
            'status' => 'TERSEDIA',
            'tahun' => 2020,
            'gps' => '0812000',
            'imei' => '356789',
            'notes' => 'servis rutin',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function paymentForm(string $parent, bool $forPayload = false): array
    {
        if ($forPayload) {
            return [
                str_starts_with($parent, 'rental:') ? 'rental_id' : 'hutang_id' => Str::after($parent, ':'),
                'amount' => 25000,
                'method' => 'CASH',
                'method_description' => null,
                'paid_at' => '2026-12-01T10:00:00+07:00',
                'notes' => 'cicil',
            ];
        }

        return [
            'parent' => $parent,
            'amount' => 25000,
            'method' => 'CASH',
            'methodDescription' => null,
            'paidAt' => '2026-12-01 10:00:00',
            'notes' => 'cicil',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function rentalForm(): array
    {
        return [
            'penyewa_nama' => 'Budi Santoso',
            'penyewa_phone' => '081234567890',
            'penyewa_nim' => '',
            'penyewa_kampus' => '',
            'penyewa_alamat' => '',
            'teman_nama' => '',
            'teman_phone' => '',
            'jaminan_lainnya' => '',
            'vehicle_id' => self::VEHICLE_ID,
            'start_at' => '2026-12-01 08:00:00',
            'due_at' => '2026-12-02 08:00:00',
            'paket_hari' => 1,
            'paket_jam' => '0',
            'bensin_kotak' => 4,
            'tujuan' => '',
            'tarif' => 350000,
            'add_on_description' => '',
            'add_on_amount' => 0,
            'sewa_helm' => false,
            'helm_amount' => null,
            'dp' => 0,
            'discount' => 0,
            'km' => null,
            'notes' => '',
        ];
    }

    /**
     * @param  array<string, mixed>  $rentalOverrides
     * @param  array<string, mixed>  $vehicleOverrides
     */
    private function fakeViews(array $rentalOverrides = [], array $vehicleOverrides = []): void
    {
        Http::fake([
            'supabase.test/rest/v1/v_rentals_due_today?*' => Http::response([]),
            'supabase.test/rest/v1/v_rentals?*' => Http::response([array_merge([
                'id' => self::RENTAL_ID,
                'vehicle_id' => null,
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
            ], $rentalOverrides)]),
            'supabase.test/rest/v1/v_rental_list?*' => Http::response([[
                'id' => self::RENTAL_ID,
                'user_name' => 'Budi',
                'vehicle_name' => 'Avanza',
                'vehicle_plate' => 'BK 1 AA',
                'vehicle_category' => 'MOBIL',
            ]]),
            'supabase.test/rest/v1/v_user_summaries?*' => Http::response([[
                'id' => self::USER_ID,
                'name' => 'Budi',
                'phone' => '0812',
                'verification_status' => 'BELUM_DIVERIFIKASI',
                'active_rentals_count' => 0,
                'debt_amount' => 0,
            ]]),
            'supabase.test/rest/v1/v_vehicle_summaries?*' => Http::response([array_merge([
                'id' => self::VEHICLE_ID,
                'name' => 'Avanza',
                'plate' => 'BK 1 AA',
                'category' => 'MOBIL',
                'status' => 'TERSEDIA',
                'rate_6h' => 150000,
                'rate_12h' => 220000,
                'rate_24h' => 350000,
            ], $vehicleOverrides)]),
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
            'supabase.test/rest/v1/users' => Http::response([], 201),
            'supabase.test/rest/v1/users?id=eq.*' => Http::response(null, 204),
            'supabase.test/rest/v1/vehicles' => Http::response([], 201),
            'supabase.test/rest/v1/vehicles?id=eq.*' => Http::response(null, 204),
            'supabase.test/rest/v1/hutang' => Http::response([], 201),
            'supabase.test/rest/v1/hutang?id=eq.*' => Http::response(null, 204),
            'supabase.test/rest/v1/payments' => Http::response([], 201),
        ]);
    }
}
