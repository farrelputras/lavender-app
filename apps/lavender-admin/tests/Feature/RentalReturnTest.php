<?php

namespace Tests\Feature;

use App\Auth\SupabaseUser;
use App\Filament\Pages\RentalReturn;
use App\Filament\Pages\RentalsList;
use Filament\Actions\Action;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class RentalReturnTest extends TestCase
{
    private const RENTAL_ID = 'rental-1';

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->withSession(['supabase.access_token' => 'user-jwt']);
    }

    // ─── AC-1: the first action column ─────────────────────────────────────────

    public function test_the_sewa_table_renders_the_return_button_only_for_active_rows(): void
    {
        $this->fakePanel([
            self::rental(['id' => 'rental-active', 'status' => 'ACTIVE']),
            self::rental(['id' => 'rental-completed', 'status' => 'COMPLETED']),
        ]);

        $page = Livewire::test(RentalsList::class)
            ->assertSee('Proses pengembalian')
            ->assertSeeHtml('rental-return?rental=rental-active')
            ->assertDontSeeHtml('rental-return?rental=rental-completed');

        // BR-1: it is the FIRST column, not merely present somewhere.
        $this->assertSame(
            'return_action',
            array_key_first($page->instance()->getTable()->getColumns()),
        );
    }

    public function test_the_sewa_table_renders_no_return_button_when_no_row_is_active(): void
    {
        $this->fakePanel([
            self::rental(['id' => 'rental-completed', 'status' => 'COMPLETED']),
            self::rental(['id' => 'rental-cancelled', 'status' => 'CANCELLED']),
        ]);

        Livewire::test(RentalsList::class)
            ->assertDontSee('Proses pengembalian')
            ->assertDontSeeHtml('rental-return?rental=');
    }

    // ─── AC-3 inputs: prefill and zero writes on open ──────────────────────────

    public function test_opening_the_page_reads_only_and_prefills_from_tarif_plus_add_on(): void
    {
        $this->travelTo(Carbon::parse('2026-12-11 09:00:00'));

        $this->fakePanel([
            self::rental([
                'tarif' => 350000,
                'add_on' => ['description' => 'Helm', 'amount' => 20000],
                'discount' => 15000,
                // Deliberately not tarif + add_on: seeding from this would discount twice.
                'total_bill' => 355000,
                'kondisi_keluar' => ['bensinKotak' => 3, 'km' => 12000, 'photos' => []],
            ]),
        ]);

        Livewire::test(RentalReturn::class, ['rental' => self::RENTAL_ID])
            ->assertSchemaStateSet([
                'returnedAt' => '2026-12-11 09:00:00',
                'bensinKembali' => 3,
                'kmKembali' => null,
                'subtotalSewa' => 370000,
                'discount' => 15000,
                'extraFees' => [],
                'newPayments' => [],
            ]);

        Http::assertNotSent(fn (Request $request): bool => in_array($request->method(), ['POST', 'PATCH', 'PUT', 'DELETE'], true));
    }

    // ─── AC-4: one close RPC with the typed shape, nothing computed ────────────

    public function test_submitting_sends_one_close_rpc_with_only_typed_numbers(): void
    {
        $this->travelTo(Carbon::parse('2026-12-11 09:00:00'));
        $this->fakePanel();

        Livewire::test(RentalReturn::class, ['rental' => self::RENTAL_ID])
            ->fillForm([
                'returnedAt' => '2026-12-11 14:30:00',
                'bensinKembali' => 3,
                'kmKembali' => 12345,
                'subtotalSewa' => 360000,
                'discount' => 20000,
                'extraFees' => [['description' => 'Denda telat', 'amount' => 50000]],
                'newPayments' => [[
                    'amount' => 100000,
                    'method' => 'TRANSFER',
                    'methodDescription' => null,
                    'paidAt' => '2026-12-11 00:00:00',
                    'notes' => 'cicil',
                ]],
                'tujuan' => 'Kampus',
                'notes' => 'catatan',
            ])
            ->call('submit')
            ->assertHasNoFormErrors()
            ->assertNotified('Pengembalian disimpan.')
            ->assertRedirect(RentalsList::getUrl());

        $closeCalls = Http::recorded(fn (Request $request): bool => $request->url() === 'https://supabase.test/rest/v1/rpc/rpc_close_rental');

        $this->assertCount(1, $closeCalls);

        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://supabase.test/rest/v1/rpc/rpc_close_rental'
            && $request->data() === [
                'p_rental_id' => self::RENTAL_ID,
                'payload' => [
                    'returnedAt' => '2026-12-11T14:30:00+07:00',
                    'kondisiKembali' => [
                        'bensinKotak' => 3,
                        'km' => 12345,
                        'photos' => [],
                    ],
                    'subtotalSewa' => 360000,
                    'extraFees' => [['description' => 'Denda telat', 'amount' => 50000]],
                    'discount' => 20000,
                    'tujuan' => 'Kampus',
                    'notes' => 'catatan',
                    'newPayments' => [[
                        'amount' => 100000,
                        'method' => 'TRANSFER',
                        'methodDescription' => null,
                        'paidAt' => '2026-12-11T00:00:00+07:00',
                        'notes' => 'cicil',
                    ]],
                ],
            ]);

        // No table write — the close path is the RPC and nothing else.
        Http::assertNotSent(function (Request $request): bool {
            return in_array($request->method(), ['POST', 'PATCH', 'PUT', 'DELETE'], true)
                && $request->url() !== 'https://supabase.test/rest/v1/rpc/rpc_close_rental';
        });
    }

    // ─── AC-7: the preview copies the RPC formula and is never sent ────────────

    public function test_the_sisa_preview_matches_the_rpc_formula_and_is_never_sent(): void
    {
        $this->fakePanel([
            self::rental([
                'charges' => [['id' => 'charge-1', 'rentalId' => self::RENTAL_ID, 'description' => 'Denda', 'amount' => 25000]],
                'total_paid' => 50000,
            ]),
        ]);

        $component = Livewire::test(RentalReturn::class, ['rental' => self::RENTAL_ID])
            ->fillForm([
                'subtotalSewa' => 360000,
                'discount' => 20000,
                'extraFees' => [['description' => 'Bensin', 'amount' => 10000]],
                'newPayments' => [[
                    'amount' => 100000,
                    'method' => 'CASH',
                    'methodDescription' => null,
                    'paidAt' => '2026-12-11 00:00:00',
                    'notes' => null,
                ]],
            ]);

        // (360000 + 10000 + 25000 - 20000) - (50000 + 100000) = 225000
        $component->assertSee('225.000');

        $component->call('submit');

        $payload = null;

        Http::assertSent(function (Request $request) use (&$payload): bool {
            if ($request->url() !== 'https://supabase.test/rest/v1/rpc/rpc_close_rental') {
                return false;
            }

            $payload = $request->data()['payload'] ?? null;

            return true;
        });

        $this->assertIsArray($payload);
        $this->assertSame(
            ['returnedAt', 'kondisiKembali', 'subtotalSewa', 'extraFees', 'discount', 'tujuan', 'notes', 'newPayments'],
            array_keys($payload),
        );
    }

    /**
     * The preview numbers the live close test asserts against the DB
     * (LiveRpcAcceptanceTest::test_a_close_that_clears_the_bill_creates_no_hutang_and_matches_the_preview)
     * must be these: tagihan 100000 + 25000 − 0 = 125000, Sisa 125000 − 125000 = 0.
     */
    public function test_the_preview_agrees_with_the_live_close_case_inputs(): void
    {
        $this->fakePanel([self::rental(['tarif' => 100000])]);

        Livewire::test(RentalReturn::class, ['rental' => self::RENTAL_ID])
            ->fillForm([
                'subtotalSewa' => 100000,
                'discount' => 0,
                'extraFees' => [['description' => 'Denda telat', 'amount' => 25000]],
            ])
            ->assertSee('125.000');

        Livewire::test(RentalReturn::class, ['rental' => self::RENTAL_ID])
            ->fillForm([
                'subtotalSewa' => 100000,
                'discount' => 0,
                'extraFees' => [['description' => 'Denda telat', 'amount' => 25000]],
                'newPayments' => [[
                    'amount' => 125000,
                    'method' => 'CASH',
                    'methodDescription' => null,
                    'paidAt' => '2026-12-11 00:00:00',
                    'notes' => null,
                ]],
            ])
            ->assertSee('Rp 0');
    }

    // ─── AC-2: the page shows one rental, the one in the URL ───────────────────

    public function test_the_page_renders_only_the_rental_named_in_the_url(): void
    {
        Http::fake([
            'supabase.test/rest/v1/v_rentals?*' => Http::response([
                self::rental(['id' => 'rental-other']),
                self::rental(),
            ]),
            'supabase.test/rest/v1/v_rental_list?*' => Http::response([
                ['id' => 'rental-other', 'user_name' => 'Citra', 'vehicle_name' => 'Xenia', 'vehicle_plate' => 'BK 2 BB'],
                ['id' => self::RENTAL_ID, 'user_name' => 'Budi', 'vehicle_name' => 'Avanza', 'vehicle_plate' => 'BK 1 AA'],
            ]),
            'supabase.test/rest/v1/rpc/*' => Http::response(null, 204),
        ]);

        Livewire::test(RentalReturn::class, ['rental' => self::RENTAL_ID])
            ->assertSee('Penyewa: Budi')
            ->assertDontSee('Citra');
    }

    // ─── AC-9 / BR-10: non-ACTIVE rentals are refused twice ────────────────────
    public function test_a_non_active_rental_is_refused_when_its_url_is_opened(): void
    {
        foreach (['COMPLETED', 'CANCELLED'] as $status) {
            $this->fakePanel([self::rental(['status' => $status])]);

            Livewire::test(RentalReturn::class, ['rental' => self::RENTAL_ID])
                ->assertRedirect(RentalsList::getUrl());

            Http::assertNotSent(fn (Request $request): bool => in_array($request->method(), ['POST', 'PATCH', 'PUT', 'DELETE'], true));
        }
    }

    public function test_a_rental_that_stops_being_active_is_refused_at_submit(): void
    {
        Http::fake([
            'supabase.test/rest/v1/v_rentals?*' => Http::sequence()
                ->push([self::rental()])
                ->push([self::rental(['status' => 'COMPLETED'])]),
            'supabase.test/rest/v1/v_rental_list?*' => Http::response([self::label()]),
            'supabase.test/rest/v1/rpc/*' => Http::response(null, 204),
        ]);

        Livewire::test(RentalReturn::class, ['rental' => self::RENTAL_ID])
            ->call('submit')
            ->assertNotified('Gagal')
            ->assertRedirect(RentalsList::getUrl());

        Http::assertNotSent(fn (Request $request): bool => $request->url() === 'https://supabase.test/rest/v1/rpc/rpc_close_rental');
    }

    // ─── AC-10 / BR-11: the two old row actions stay labelled buttons ──────────

    public function test_update_notes_and_delete_render_as_labelled_buttons_with_the_delete_confirmation(): void
    {
        $this->fakePanel();

        $page = Livewire::test(RentalsList::class)
            ->assertSee('Ubah catatan')
            ->assertSee('Hapus');

        $page->assertActionExists(
            TestAction::make('update_rental')->table(self::RENTAL_ID),
            fn (Action $action): bool => $action->isButton(),
        )->assertActionExists(
            TestAction::make('delete_rental')->table(self::RENTAL_ID),
            fn (Action $action): bool => $action->isButton() && $action->isConfirmationRequired(),
        );
    }

    // ─── BR-8: failure keeps the page open with the typed values ───────────────

    public function test_a_failed_close_shows_the_postgres_message_and_keeps_the_values(): void
    {
        Http::fake([
            'supabase.test/rest/v1/v_rentals?*' => Http::response([self::rental()]),
            'supabase.test/rest/v1/v_rental_list?*' => Http::response([self::label()]),
            'supabase.test/rest/v1/rpc/rpc_close_rental' => Http::response(['message' => 'Rental not found or not ACTIVE'], 400),
        ]);

        Livewire::test(RentalReturn::class, ['rental' => self::RENTAL_ID])
            ->fillForm(['subtotalSewa' => 360000])
            ->call('submit')
            ->assertNoRedirect()
            ->assertSchemaStateSet(['subtotalSewa' => 360000])
            // AC-8's anti-double-submit mechanism is a browser attribute; the actual
            // double click is a browser gate, this pins that the attribute is rendered.
            ->assertSeeHtml('wire:loading.attr="disabled"')
            ->assertNotified(
                Notification::make()->danger()->title('Gagal')->body('Rental not found or not ACTIVE'),
            );
    }

    // ─── BR-4: a blank tujuan stays SQL NULL, never "" ─────────────────────────

    public function test_a_blank_tujuan_is_sent_as_json_null_not_an_empty_string(): void
    {
        $this->fakePanel(); // fixture tujuan is ''

        Livewire::test(RentalReturn::class, ['rental' => self::RENTAL_ID])
            ->call('submit');

        $payload = null;

        Http::assertSent(function (Request $request) use (&$payload): bool {
            if ($request->url() !== 'https://supabase.test/rest/v1/rpc/rpc_close_rental') {
                return false;
            }

            $payload = $request->data()['payload'] ?? null;

            return true;
        });

        $this->assertIsArray($payload);
        $this->assertArrayHasKey('tujuan', $payload);
        $this->assertNull($payload['tujuan']);
    }

    // ─── The button's real path: ?rental= on a full HTTP GET ───────────────────

    public function test_a_full_page_get_resolves_the_rental_from_the_query_string(): void
    {
        $this->fakePanel();

        $this->actingAs(new SupabaseUser('admin-1', 'admin@example.test'), 'supabase')
            ->get(RentalReturn::getUrl(['rental' => self::RENTAL_ID]))
            ->assertOk()
            ->assertSee('Penyewa: Budi');
    }

    public function test_a_full_page_get_refuses_a_non_active_rental_from_the_query_string(): void
    {
        $this->fakePanel([self::rental(['status' => 'COMPLETED'])]);

        $this->actingAs(new SupabaseUser('admin-1', 'admin@example.test'), 'supabase')
            ->get(RentalReturn::getUrl(['rental' => self::RENTAL_ID]))
            ->assertRedirect(RentalsList::getUrl());
    }

    // ─── helpers ──────────────────────────────────────────────────────────────

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private static function rental(array $overrides = []): array
    {
        return array_merge([
            'id' => self::RENTAL_ID,
            'status' => 'ACTIVE',
            'start_at' => '2026-12-01T00:00:00+00:00',
            'due_at' => '2026-12-02T00:00:00+00:00',
            'tarif' => 350000,
            'add_on' => ['description' => '', 'amount' => 0],
            'discount' => 0,
            'kondisi_keluar' => ['bensinKotak' => 4, 'km' => null, 'photos' => []],
            'tujuan' => '',
            'notes' => '',
            'total_bill' => 350000,
            'total_paid' => 0,
            'payments' => [],
            'charges' => [],
        ], $overrides);
    }

    /**
     * @return array<string, string>
     */
    private static function label(): array
    {
        return [
            'id' => self::RENTAL_ID,
            'user_name' => 'Budi',
            'vehicle_name' => 'Avanza',
            'vehicle_plate' => 'BK 1 AA',
            'vehicle_category' => 'MOBIL',
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $rentals
     */
    private function fakePanel(array $rentals = []): void
    {
        $rentals = $rentals === [] ? [self::rental()] : $rentals;

        $labels = array_map(fn (array $rental): array => ['id' => $rental['id']] + self::label(), $rentals);

        Http::fake([
            'supabase.test/rest/v1/v_rentals?*' => Http::response($rentals),
            'supabase.test/rest/v1/v_rental_list?*' => Http::response($labels),
            'supabase.test/rest/v1/rpc/*' => Http::response(null, 204),
        ]);
    }
}
