<?php

namespace Tests\Feature;

use App\Filament\Pages\RentalsList;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class RentalsListTest extends TestCase
{
    private const VEHICLE_ID = 'vehicle-1';

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->withSession(['supabase.access_token' => 'user-jwt']);
    }

    // ─── PRD-9: the Sewa list ──────────────────────────────────────────────────

    public function test_sewa_table_renders_kategori_kendaraan_and_plat_from_the_view(): void
    {
        $this->fakePanel([
            self::row('rental-motor', 'Budi', 'N 324 AC', 'ACTIVE', category: 'MOTOR', vehicleName: 'Beat'),
            self::row('rental-mobil', 'Citra', 'BK 1 AA', 'ACTIVE', category: 'MOBIL', vehicleName: 'Avanza'),
        ]);

        Livewire::test(RentalsList::class)
            ->assertSee('Kategori')
            ->assertSee('MOTOR')
            ->assertSee('MOBIL')
            ->assertSee('N 324 AC')
            ->assertSee('Beat')
            ->assertDontSee('Beat · N 324 AC');
    }

    public function test_status_filter_shows_only_the_selected_statuses(): void
    {
        $this->fakePanel([
            self::row('rental-active', 'Budi', 'BK 1 AA', 'ACTIVE'),
            self::row('rental-completed', 'Citra', 'BK 2 BB', 'COMPLETED'),
            self::row('rental-cancelled', 'Dedi', 'BK 3 CC', 'CANCELLED'),
        ]);

        Livewire::test(RentalsList::class)
            ->filterTable('status', 'ACTIVE')
            ->assertCanSeeTableRecords(['rental-active'])
            ->assertCanNotSeeTableRecords(['rental-completed', 'rental-cancelled'])
            ->filterTable('status', ['ACTIVE', 'COMPLETED', 'CANCELLED'])
            ->assertCanSeeTableRecords(['rental-active', 'rental-completed', 'rental-cancelled'])
            ->filterTable('status', [])
            ->assertCanSeeTableRecords(['rental-active', 'rental-completed', 'rental-cancelled']);
    }

    public function test_status_sort_follows_lifecycle_order_not_alphabetical(): void
    {
        $this->fakePanel([
            self::row('rental-cancelled', 'A', 'P 3', 'CANCELLED'),
            self::row('rental-active', 'B', 'P 1', 'ACTIVE'),
            self::row('rental-completed', 'C', 'P 2', 'COMPLETED'),
        ]);

        Livewire::test(RentalsList::class)
            ->sortTable('status', 'asc')
            ->assertCanSeeTableRecords(['rental-active', 'rental-completed', 'rental-cancelled'], inOrder: true)
            ->sortTable('status', 'desc')
            ->assertCanSeeTableRecords(['rental-cancelled', 'rental-completed', 'rental-active'], inOrder: true);
    }

    public function test_penyewa_sort_is_case_insensitive_and_keeps_ties_in_order(): void
    {
        $this->fakePanel([
            self::row('rental-b1', 'Budi', 'P b1', 'ACTIVE'),
            self::row('rental-a', 'agus', 'P a', 'ACTIVE'),
            self::row('rental-b2', 'Budi', 'P b2', 'ACTIVE'),
            self::row('rental-c', 'Citra', 'P c', 'ACTIVE'),
        ]);

        Livewire::test(RentalsList::class)
            ->sortTable('user_name', 'asc')
            ->assertCanSeeTableRecords(['rental-a', 'rental-b1', 'rental-b2', 'rental-c'], inOrder: true);
    }

    public function test_search_matches_penyewa_name_or_plate_only(): void
    {
        $this->fakePanel([
            self::row('rental-1', 'Budi Santoso', 'N 324 AC', 'ACTIVE'),
            self::row('rental-2', 'Citra', 'B 1 XY', 'ACTIVE'),
            self::row('rental-3', 'Dewi', 'D 777 ZZ', 'ACTIVE', vehicleName: 'Beat'),
        ]);

        $page = Livewire::test(RentalsList::class);

        $page->searchTable('324')
            ->assertCanSeeTableRecords(['rental-1'])
            ->assertCanNotSeeTableRecords(['rental-2', 'rental-3']);

        $page->searchTable('BUDI')
            ->assertCanSeeTableRecords(['rental-1'])
            ->assertCanNotSeeTableRecords(['rental-2', 'rental-3']);

        $page->searchTable('  324  ')
            ->assertCanSeeTableRecords(['rental-1'])
            ->assertCanNotSeeTableRecords(['rental-2', 'rental-3']);

        // A model name that appears in neither penyewa nor plat must never match.
        $page->searchTable('beat')
            ->assertCanNotSeeTableRecords(['rental-1', 'rental-2', 'rental-3']);

        // A non-match renders the empty state, not a stale list.
        $page->searchTable('zzzz')
            ->assertCanNotSeeTableRecords(['rental-1', 'rental-2', 'rental-3']);
    }

    public function test_search_filter_and_sort_compose_and_clearing_search_keeps_the_rest(): void
    {
        $this->fakePanel([
            self::row('rental-budi', 'Budi', 'B 1 XY', 'ACTIVE'),
            self::row('rental-bella', 'Bella', 'D 999 ZZ', 'CANCELLED'),
            self::row('rental-agus', 'agus', 'N 324 AC', 'ACTIVE'),
            self::row('rental-citra', 'Citra', 'N 111 AA', 'COMPLETED'),
        ]);

        $page = Livewire::test(RentalsList::class)
            ->filterTable('status', 'ACTIVE')
            ->sortTable('user_name', 'asc')
            ->searchTable('324');

        $page->assertCanSeeTableRecords(['rental-agus'])
            ->assertCanNotSeeTableRecords(['rental-budi', 'rental-bella', 'rental-citra']);

        // Clearing the search keeps the status filter and the penyewa sort.
        $page->searchTable(null);

        $page->assertCanSeeTableRecords(['rental-agus', 'rental-budi'], inOrder: true)
            ->assertCanNotSeeTableRecords(['rental-bella', 'rental-citra']);
    }

    // ─── PRD-10: Buat sewa ─────────────────────────────────────────────────────

    public function test_create_rental_sends_the_borrower_snapshot_null_user_and_dp_payment(): void
    {
        $this->travelTo(Carbon::parse('2026-12-01 10:00:00'));
        $this->fakePanel([self::row('rental-1', 'Budi', 'BK 1 AA', 'ACTIVE')]);

        Livewire::test(RentalsList::class)
            ->callAction(TestAction::make('create_rental')->table(), self::createForm([
                'penyewa_nim' => '   ', // whitespace-only optional → null, never ""
                'dp' => 200000,
            ]));

        $payload = $this->sentPayload();

        $this->assertNull($payload['userId']);
        $this->assertSame('Budi Santoso', $payload['penyewaNama']);
        $this->assertSame('081234567890', $payload['penyewaPhone']);
        $this->assertNull($payload['penyewaNim']);
        $this->assertNull($payload['penyewaKampus']);
        $this->assertNull($payload['penyewaAlamat']);
        $this->assertNull($payload['temanNama']);
        $this->assertNull($payload['temanPhone']);

        // Proves a blank snapshot field is null, never an empty string.
        $this->assertFalse(in_array('', [
            $payload['penyewaNim'],
            $payload['penyewaKampus'],
            $payload['penyewaAlamat'],
            $payload['temanNama'],
            $payload['temanPhone'],
        ], true));

        $this->assertSame(
            [['amount' => 200000, 'method' => 'CASH', 'paidAt' => '2026-12-01T10:00:00+07:00']],
            $payload['newPayments'],
        );
    }

    public function test_create_rental_maps_jaminan_text_to_the_lainnya_description(): void
    {
        $this->fakePanel([self::row('rental-1', 'Budi', 'BK 1 AA', 'ACTIVE')]);

        Livewire::test(RentalsList::class)
            ->callAction(TestAction::make('create_rental')->table(), self::createForm([
                'jaminan_lainnya' => 'BPKB motor',
            ]));

        $this->assertSame(
            ['items' => [], 'lainnyaDescription' => 'BPKB motor'],
            $this->sentPayload()['jaminan'],
        );
    }

    public function test_create_rental_maps_sewa_helm_to_the_add_on_shape(): void
    {
        $this->fakePanel([self::row('rental-1', 'Budi', 'BK 1 AA', 'ACTIVE')]);

        Livewire::test(RentalsList::class)
            ->callAction(TestAction::make('create_rental')->table(), self::createForm([
                'sewa_helm' => true,
                'helm_amount' => 20000,
            ]));

        $this->assertSame(
            ['description' => 'Sewa helm', 'amount' => 20000],
            $this->sentPayload()['addOn'],
        );
    }

    public function test_create_rental_rejects_sewa_helm_while_an_extra_add_on_is_filled(): void
    {
        $this->fakePanel([self::row('rental-1', 'Budi', 'BK 1 AA', 'ACTIVE')]);

        Livewire::test(RentalsList::class)
            ->callAction(TestAction::make('create_rental')->table(), self::createForm([
                'sewa_helm' => true,
                'helm_amount' => 20000,
                'add_on_description' => 'GPS',
                'add_on_amount' => 5000,
            ]))
            ->assertHasFormErrors(['sewa_helm']);

        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), '/rpc/rpc_create_rental'));
    }

    public function test_create_rental_requires_the_borrower_name_and_phone(): void
    {
        $this->fakePanel([self::row('rental-1', 'Budi', 'BK 1 AA', 'ACTIVE')]);

        Livewire::test(RentalsList::class)
            ->callAction(TestAction::make('create_rental')->table(), self::createForm([
                'penyewa_nama' => '',
                'penyewa_phone' => '',
            ]))
            ->assertHasFormErrors(['penyewa_nama', 'penyewa_phone']);
    }

    public function test_create_rental_rejects_more_than_eight_bbm_boxes(): void
    {
        $this->fakePanel([self::row('rental-1', 'Budi', 'BK 1 AA', 'ACTIVE')]);

        Livewire::test(RentalsList::class)
            ->callAction(TestAction::make('create_rental')->table(), self::createForm([
                'bensin_kotak' => 9,
            ]))
            ->assertHasFormErrors(['bensin_kotak']);

        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), '/rpc/rpc_create_rental'));
    }

    // ─── Adversarial: the developer's own claims, tested at the boundaries ─────

    public function test_status_sort_ties_keep_the_input_order_in_both_directions(): void
    {
        $this->fakePanel([
            self::row('rental-c', 'A', 'P 1', 'CANCELLED'),
            self::row('rental-a1', 'B', 'P 2', 'ACTIVE'),
            self::row('rental-m', 'C', 'P 3', 'COMPLETED'),
            self::row('rental-a2', 'D', 'P 4', 'ACTIVE'),
        ]);

        Livewire::test(RentalsList::class)
            ->sortTable('status', 'asc')
            ->assertCanSeeTableRecords(['rental-a1', 'rental-a2', 'rental-m', 'rental-c'], inOrder: true)
            ->sortTable('status', 'desc')
            ->assertCanSeeTableRecords(['rental-c', 'rental-m', 'rental-a1', 'rental-a2'], inOrder: true);
    }

    public function test_penyewa_sort_descending_reverses_and_case_only_ties_keep_the_input_order(): void
    {
        $this->fakePanel([
            self::row('rental-budi', 'Budi', 'P 1', 'ACTIVE'),
            self::row('rental-citra1', 'citra', 'P 2', 'ACTIVE'),
            self::row('rental-citra2', 'Citra', 'P 3', 'ACTIVE'),
            self::row('rental-agus', 'agus', 'P 4', 'ACTIVE'),
        ]);

        Livewire::test(RentalsList::class)
            ->sortTable('user_name', 'asc')
            ->assertCanSeeTableRecords(['rental-agus', 'rental-budi', 'rental-citra1', 'rental-citra2'], inOrder: true)
            ->sortTable('user_name', 'desc')
            ->assertCanSeeTableRecords(['rental-citra1', 'rental-citra2', 'rental-budi', 'rental-agus'], inOrder: true);
    }

    public function test_search_matches_the_plate_case_insensitively(): void
    {
        $this->fakePanel([
            self::row('rental-1', 'Budi', 'BK 1 AA', 'ACTIVE'),
            self::row('rental-2', 'Citra', 'N 324 AC', 'ACTIVE'),
        ]);

        Livewire::test(RentalsList::class)
            ->searchTable('bk 1')
            ->assertCanSeeTableRecords(['rental-1'])
            ->assertCanNotSeeTableRecords(['rental-2'])
            ->searchTable('n 324 ac')
            ->assertCanSeeTableRecords(['rental-2'])
            ->assertCanNotSeeTableRecords(['rental-1']);
    }

    public function test_clearing_the_status_filter_keeps_the_search_and_the_sort(): void
    {
        $this->fakePanel([
            self::row('rental-budi', 'Budi', 'P 1', 'ACTIVE'),
            self::row('rental-agus', 'agus', 'P 2', 'ACTIVE'),
            self::row('rental-citra', 'Citra', 'P 3', 'CANCELLED'),
        ]);

        $page = Livewire::test(RentalsList::class)
            ->filterTable('status', 'ACTIVE')
            ->sortTable('user_name', 'asc')
            ->searchTable('a');

        $page->assertCanSeeTableRecords(['rental-agus'])
            ->assertCanNotSeeTableRecords(['rental-budi', 'rental-citra']);

        // Clearing the filter must leave the search ('a' still excludes Budi) and the sort intact.
        $page->filterTable('status', []);

        $page->assertCanSeeTableRecords(['rental-agus', 'rental-citra'], inOrder: true)
            ->assertCanNotSeeTableRecords(['rental-budi']);
    }

    public function test_create_rental_is_one_rpc_call_and_never_a_table_write_to_rentals(): void
    {
        $this->fakePanel([self::row('rental-1', 'Budi', 'BK 1 AA', 'ACTIVE')]);

        Livewire::test(RentalsList::class)
            ->callAction(TestAction::make('create_rental')->table(), self::createForm(['dp' => 100000]));

        $creates = Http::recorded(fn (Request $request): bool => $request->url() === 'https://supabase.test/rest/v1/rpc/rpc_create_rental');

        $this->assertCount(1, $creates);

        Http::assertNotSent(function (Request $request): bool {
            return in_array($request->method(), ['POST', 'PATCH', 'PUT', 'DELETE'], true)
                && preg_match('#/rest/v1/rentals(\?|$)#', $request->url()) === 1;
        });
    }

    public function test_add_on_lain_alone_maps_to_the_add_on_payload(): void
    {
        $this->fakePanel([self::row('rental-1', 'Budi', 'BK 1 AA', 'ACTIVE')]);

        Livewire::test(RentalsList::class)
            ->callAction(TestAction::make('create_rental')->table(), self::createForm([
                'add_on_description' => 'GPS',
                'add_on_amount' => 5000,
            ]));

        $this->assertSame(
            ['description' => 'GPS', 'amount' => 5000],
            $this->sentPayload()['addOn'],
        );
    }

    // ─── helpers ──────────────────────────────────────────────────────────────

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private static function createForm(array $overrides = []): array
    {
        return array_merge([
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
        ], $overrides);
    }

    /**
     * @return array<string, string>
     */
    private static function row(
        string $id,
        string $user,
        string $plate,
        string $status,
        string $category = 'MOBIL',
        string $vehicleName = 'Avanza',
    ): array {
        return [
            'id' => $id,
            'user_name' => $user,
            'vehicle_plate' => $plate,
            'status' => $status,
            'vehicle_category' => $category,
            'vehicle_name' => $vehicleName,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function sentPayload(): array
    {
        $payload = [];

        Http::assertSent(function (Request $request) use (&$payload): bool {
            if ($request->url() !== 'https://supabase.test/rest/v1/rpc/rpc_create_rental') {
                return false;
            }

            $payload = $request->data()['payload'] ?? [];

            return true;
        });

        return $payload;
    }

    /**
     * @param  array<int, array<string, string>>  $rows
     * @param  array<string, mixed>  $vehicleOverrides
     */
    private function fakePanel(array $rows, array $vehicleOverrides = []): void
    {
        Http::fake([
            'supabase.test/rest/v1/v_rentals_due_today?*' => Http::response([]),
            'supabase.test/rest/v1/v_rentals?*' => Http::response(array_map(fn (array $row): array => [
                'id' => $row['id'],
                'vehicle_id' => null,
                'status' => $row['status'],
                'start_at' => '2026-12-01T00:00:00+00:00',
                'due_at' => '2026-12-02T00:00:00+00:00',
                'total_bill' => 100000,
                'total_paid' => 0,
                'notes' => '',
                'payments' => [],
            ], $rows)),
            'supabase.test/rest/v1/v_rental_list?*' => Http::response(array_map(fn (array $row): array => [
                'id' => $row['id'],
                'user_name' => $row['user_name'],
                'vehicle_name' => $row['vehicle_name'],
                'vehicle_plate' => $row['vehicle_plate'],
                'vehicle_category' => $row['vehicle_category'],
            ], $rows)),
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
            'supabase.test/rest/v1/rpc/*' => Http::response(null, 204),
        ]);
    }
}
