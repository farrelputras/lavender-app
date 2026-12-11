<?php

namespace Tests\Live;

use App\Services\Supabase\SupabaseAuth;
use App\Services\Supabase\SupabaseClient;
use App\Services\Supabase\SupabaseException;
use Filament\Facades\Filament;
use Illuminate\Auth\SessionGuard;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Gate G-2/G-3 acceptance against the LIVE Supabase project, driven through the panel's
 * own client (GoTrue login → PostgREST rpc()). Every fixture is tagged TEST_V0T and swept.
 *
 * Never part of the default suite: run explicitly, with the real env (no forced test keys):
 *   LIVE_ACCEPTANCE=1 vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php tests/Live/LiveRpcAcceptanceTest.php
 */
final class LiveRpcAcceptanceTest extends TestCase
{
    private const TAG = 'TEST_V0T';

    private SupabaseClient $client;

    private bool $sweepable = false;

    protected function setUp(): void
    {
        parent::setUp();

        if (getenv('LIVE_ACCEPTANCE') !== '1') {
            $this->markTestSkipped('Live acceptance writes to the production project; set LIVE_ACCEPTANCE=1 to run it.');
        }

        $email = (string) config('services.supabase.admin_email');
        $password = (string) env('SUPABASE_ADMIN_PASSWORD');

        if ($email === '' || $password === '' || str_contains((string) config('services.supabase.url'), 'supabase.test')) {
            $this->markTestSkipped('Live Supabase credentials or URL are not configured.');
        }

        Filament::setCurrentPanel(Filament::getPanel('admin'));

        app(SupabaseAuth::class)->login($email, $password);

        $this->client = app(SupabaseClient::class);
        $this->sweepable = true;
    }

    protected function tearDown(): void
    {
        if ($this->sweepable) {
            $this->sweepFixtures();
        }

        parent::tearDown();
    }

    public function test_rpc_update_payment_round_trip_accepts_iso_paid_at_and_every_method_casing(): void
    {
        [$rentalId] = $this->createRentalFixture(withPayment: true);

        $rental = $this->rental($rentalId);
        $this->assertNotNull($rental, 'Fixture rental is not readable through v_rentals.');
        $this->assertSame(50000, (int) $rental['total_paid']);

        $paymentId = (string) $rental['payments'][0]['id'];

        foreach (['CASH', 'TRANSFER', 'QRIS', 'LAINNYA'] as $method) {
            $this->client->rpc('rpc_update_payment', [
                'p_payment_id' => $paymentId,
                'patch' => [
                    'amount' => 60000,
                    'method' => $method,
                    'methodDescription' => self::TAG.' metode',
                    'paidAt' => Carbon::parse('2026-12-08 10:30:00')->toIso8601String(),
                    'notes' => self::TAG.' pembayaran',
                ],
            ]);

            $payment = $this->payment($rentalId, $paymentId);

            $this->assertNotNull($payment, "rpc_update_payment did not keep the row for {$method}.");
            $this->assertSame($method, $payment['method'], "payment_method enum rejected/mapped casing {$method}.");
        }

        // A real non-UTC offset, not just the panel's +00:00 form.
        $this->client->rpc('rpc_update_payment', [
            'p_payment_id' => $paymentId,
            'patch' => [
                'amount' => 75000,
                'method' => 'TRANSFER',
                'methodDescription' => null,
                'paidAt' => '2026-12-08T10:30:00+07:00',
                'notes' => self::TAG.' offset',
            ],
        ]);

        $payment = $this->payment($rentalId, $paymentId);
        $this->assertNotNull($payment);

        $this->assertSame(75000, (int) $payment['amount']);
        $this->assertSame('TRANSFER', $payment['method']);
        $this->assertNull($payment['methodDescription']);
        $this->assertSame(self::TAG.' offset', $payment['notes']);
        $this->assertSame(
            Carbon::parse('2026-12-08 03:30:00', 'UTC')->getTimestamp(),
            Carbon::parse((string) $payment['paidAt'])->getTimestamp(),
            'paid_at did not land as the same instant as the +07:00 offset sent.',
        );

        $this->assertSame(75000, (int) $this->rental($rentalId)['total_paid']);
    }

    public function test_rpc_delete_payment_soft_deletes_and_stops_counting_toward_total_paid(): void
    {
        [$rentalId] = $this->createRentalFixture(withPayment: true);

        $rental = $this->rental($rentalId);
        $paymentId = (string) $rental['payments'][0]['id'];
        $this->assertSame(50000, (int) $rental['total_paid']);

        $this->client->rpc('rpc_delete_payment', ['p_payment_id' => $paymentId]);

        $after = $this->rental($rentalId);
        $this->assertSame([], $after['payments'], 'v_rentals still lists the deleted payment.');
        $this->assertSame(0, (int) $after['total_paid'], 'Deleted payment still counts toward total_paid.');

        // The row is retained, not hard-deleted: the RPC's own idempotency guard says so.
        $exception = null;

        try {
            $this->client->rpc('rpc_delete_payment', ['p_payment_id' => $paymentId]);
        } catch (SupabaseException $caught) {
            $exception = $caught;
        }

        $this->assertNotNull($exception, 'Re-deleting a soft-deleted payment was not rejected.');
        $this->assertStringContainsString('already deleted', $exception->getMessage());
    }

    public function test_rpc_update_rental_notes_only_is_byte_identical_for_tarif_and_subtotal_sewa(): void
    {
        [$rentalId] = $this->createRentalFixture(withPayment: false);

        $before = $this->rental($rentalId);
        $this->assertSame(100000, $before['tarif']);
        $this->assertNull($before['subtotal_sewa']);

        $this->client->rpc('rpc_update_rental', [
            'p_rental_id' => $rentalId,
            'patch' => ['notes' => self::TAG.' catatan diedit'],
        ]);

        $after = $this->rental($rentalId);

        $this->assertSame(json_encode($before['tarif']), json_encode($after['tarif']), 'BR-6: tarif moved on a notes-only edit.');
        $this->assertSame(json_encode($before['subtotal_sewa']), json_encode($after['subtotal_sewa']), 'BR-6: subtotal_sewa moved on a notes-only edit.');
        $this->assertSame(json_encode($before['total_bill']), json_encode($after['total_bill']), 'BR-6: total_bill moved on a notes-only edit.');
        $this->assertSame(self::TAG.' catatan diedit', $after['notes']);
    }

    public function test_rpc_admin_delete_rental_removes_an_active_fixture_and_releases_the_vehicle(): void
    {
        [$rentalId, $vehicleId] = $this->createRentalFixture(withPayment: true);

        $this->assertSame('DISEWA', $this->vehicleStatus($vehicleId), 'rpc_create_rental did not hold the vehicle.');

        $this->client->rpc('rpc_admin_delete_rental', ['p_rental_id' => $rentalId]);

        $this->assertNull($this->rental($rentalId), 'Rental survives rpc_admin_delete_rental.');
        $this->assertSame('TERSEDIA', $this->vehicleStatus($vehicleId), 'Vehicle was not released back to TERSEDIA.');
    }

    public function test_rpc_admin_delete_hutang_removes_the_row(): void
    {
        [$rentalId] = $this->createRentalFixture(withPayment: false);
        $hutangId = $this->closeFixtureIntoSisaHutang($rentalId);

        $this->assertNotSame([], $this->hutangForRental($rentalId));

        $this->client->rpc('rpc_admin_delete_hutang', ['p_hutang_id' => $hutangId]);

        $this->assertSame([], $this->hutangForRental($rentalId), 'Hutang survives rpc_admin_delete_hutang.');
    }

    public function test_completed_fixture_keeps_settled_money_when_only_notes_change(): void
    {
        [$rentalId] = $this->createRentalFixture(withPayment: false);
        $this->closeFixtureIntoSisaHutang($rentalId);

        $before = $this->rental($rentalId);
        $this->assertSame('COMPLETED', $before['status']);
        $this->assertSame(100000, $before['subtotal_sewa']);

        $this->client->rpc('rpc_update_rental', [
            'p_rental_id' => $rentalId,
            'patch' => ['notes' => self::TAG.' catatan completed'],
        ]);

        $after = $this->rental($rentalId);

        $this->assertSame(json_encode($before['tarif']), json_encode($after['tarif']), 'COMPLETED money moved: tarif.');
        $this->assertSame(json_encode($before['subtotal_sewa']), json_encode($after['subtotal_sewa']), 'COMPLETED money moved: subtotal_sewa.');
        $this->assertSame(json_encode($before['total_bill']), json_encode($after['total_bill']), 'COMPLETED money moved: total_bill.');
        $this->assertSame(self::TAG.' catatan completed', $after['notes']);
    }

    /**
     * PRD-12 AC-4's `Sisa <= 0` half and AC-7's `DB == preview`: the panel's preview
     * numbers (pinned on the same inputs by
     * RentalReturnTest::test_the_preview_agrees_with_the_live_close_case_inputs)
     * must be what the deployed RPC stores.
     */
    public function test_a_close_that_clears_the_bill_creates_no_hutang_and_matches_the_preview(): void
    {
        [$rentalId, $vehicleId] = $this->createRentalFixture(withPayment: false);

        $returnedAt = Carbon::now()->startOfSecond();

        // Inputs: subtotal 100000 (the AC-3 seed: tarif 100000 + add_on 0), one 25000
        // fee, discount 0, one 125000 payment. Preview on these inputs: tagihan
        // 100000 + 25000 - 0 = 125000, Sisa 125000 - 125000 = 0.
        $this->client->rpc('rpc_close_rental', [
            'p_rental_id' => $rentalId,
            'payload' => [
                'returnedAt' => $returnedAt->toIso8601String(),
                'kondisiKembali' => ['bensinKotak' => 4, 'km' => 12000, 'photos' => []],
                'subtotalSewa' => 100000,
                'extraFees' => [['description' => self::TAG.' denda', 'amount' => 25000]],
                'discount' => 0,
                'tujuan' => null,
                'notes' => self::TAG.' lunas',
                'newPayments' => [[
                    'amount' => 125000,
                    'method' => 'CASH',
                    'methodDescription' => null,
                    'paidAt' => Carbon::now()->toIso8601String(),
                    'notes' => self::TAG.' pelunasan',
                ]],
            ],
        ]);

        $closed = $this->rental($rentalId);

        $this->assertNotNull($closed, 'The fixture rental disappeared after the close.');
        $this->assertSame('COMPLETED', $closed['status']);

        // AC-5: the typed return time and kondisi_kembali landed, and the car is free.
        $this->assertSame(
            $returnedAt->getTimestamp(),
            Carbon::parse((string) $closed['returned_at'])->getTimestamp(),
            'AC-5: returned_at is not the time the panel sent.',
        );
        $this->assertSame(4, (int) $closed['kondisi_kembali']['bensinKotak']);
        $this->assertSame(12000, (int) $closed['kondisi_kembali']['km']);
        $this->assertSame([], $closed['kondisi_kembali']['photos']);
        $this->assertSame('TERSEDIA', $this->vehicleStatus($vehicleId), 'AC-5: the vehicle was not released.');

        // AC-7: the DB stored exactly the tagihan and Sisa the panel's preview showed.
        $this->assertSame(125000, (int) $closed['total_bill'], 'AC-7: DB tagihan differs from the preview tagihan (125000).');
        $this->assertSame(125000, (int) $closed['total_paid']);
        $this->assertSame(0, (int) $closed['total_bill'] - (int) $closed['total_paid'], 'AC-7: DB Sisa differs from the preview Sisa (0).');

        // AC-4: Sisa <= 0 creates zero hutang.
        $this->assertSame([], $this->hutangForRental($rentalId), 'AC-4: a cleared bill left a hutang behind.');

        // AC-6: the fee landed as one charge and the clearing payment as one row.
        $this->assertCount(1, $closed['charges'] ?? [], 'AC-6: the extra fee did not land as exactly one charge.');
        $this->assertSame(25000, (int) $closed['charges'][0]['amount']);

        $this->assertCount(1, $closed['payments'] ?? [], 'AC-6: the clearing payment did not land.');
        $this->assertSame(125000, (int) $closed['payments'][0]['amount']);
    }

    public function test_guest_and_dead_refresh_token_are_redirected_instead_of_erroring(): void
    {
        $this->get('/admin')->assertRedirect(Filament::getLoginUrl());

        app(SupabaseAuth::class)->forget();

        $this->withSession([
            'supabase.access_token' => 'stale-jwt',
            'supabase.refresh_token' => 'dead-refresh-'.Str::uuid(),
            'supabase.expires_at' => time() - 10,
            'supabase.user_id' => '00000000-0000-0000-0000-000000000000',
            'supabase.user_email' => (string) config('services.supabase.admin_email'),
            'login_supabase_'.sha1(SessionGuard::class) => '00000000-0000-0000-0000-000000000000',
        ])->get('/admin')->assertRedirect(Filament::getLoginUrl());

        // Restore the admin session so tearDown's sweep can still run.
        app(SupabaseAuth::class)->login(
            (string) config('services.supabase.admin_email'),
            (string) env('SUPABASE_ADMIN_PASSWORD'),
        );
    }

    public function test_no_test_v0t_rows_remain(): void
    {
        $taggedRentals = array_values(array_filter(
            $this->client->view('v_rentals'),
            fn (array $row): bool => str_starts_with((string) ($row['notes'] ?? ''), self::TAG),
        ));

        $this->assertSame([], $taggedRentals, 'TEST_V0T rentals were left behind.');

        $taggedHutang = array_values(array_filter(
            $this->client->view('v_hutang'),
            fn (array $row): bool => str_contains((string) ($row['notes'] ?? ''), self::TAG)
                || str_starts_with((string) ($row['user_name'] ?? ''), self::TAG),
        ));

        $this->assertSame([], $taggedHutang, 'TEST_V0T hutang rows were left behind.');
    }

    /**
     * @return array{0: string, 1: string} rental id, vehicle id
     */
    private function createRentalFixture(bool $withPayment): array
    {
        $vehicleId = $this->firstAvailableVehicle();

        $vehicle = $this->vehicleStatus($vehicleId);
        $this->assertSame('TERSEDIA', $vehicle, 'Fixture vehicle was not TERSEDIA before the fixture was created.');

        $rentalId = (string) Str::uuid();
        $paidAt = Carbon::now()->toIso8601String();

        $this->client->rpc('rpc_create_rental', [
            'payload' => [
                'id' => $rentalId,
                'userId' => $this->firstUserId(),
                'vehicleId' => $vehicleId,
                'startAt' => $paidAt,
                'dueAt' => Carbon::now()->addDay()->toIso8601String(),
                'paketHari' => 1,
                'paketJam' => 0,
                'tarif' => 100000,
                'addOn' => ['description' => '', 'amount' => 0],
                'jaminan' => ['items' => []],
                'kondisiKeluar' => ['bensinKotak' => 4, 'km' => null, 'photos' => []],
                'discount' => 0,
                'notes' => self::TAG.' disposable',
                'tujuan' => null,
                'newPayments' => $withPayment ? [[
                    'amount' => 50000,
                    'method' => 'CASH',
                    'methodDescription' => null,
                    'paidAt' => $paidAt,
                    'notes' => self::TAG.' pembayaran awal',
                ]] : [],
            ],
        ]);

        $this->assertNotNull($this->rental($rentalId), 'rpc_create_rental did not produce a readable fixture.');

        return [$rentalId, $vehicleId];
    }

    /**
     * Closes the fixture with a 100000 subtotal and no payments, so sisa = 100000 → one hutang.
     */
    private function closeFixtureIntoSisaHutang(string $rentalId): string
    {
        $this->client->rpc('rpc_close_rental', [
            'p_rental_id' => $rentalId,
            'payload' => [
                'returnedAt' => Carbon::now()->toIso8601String(),
                'kondisiKembali' => ['bensinKotak' => 4, 'km' => null, 'photos' => []],
                'subtotalSewa' => 100000,
                'extraFees' => [],
                'discount' => 0,
                'tujuan' => null,
                'notes' => self::TAG.' closed',
                'newPayments' => [],
            ],
        ]);

        $hutang = $this->hutangForRental($rentalId);
        $this->assertCount(1, $hutang, 'rpc_close_rental did not produce exactly one hutang.');
        $this->assertSame(100000, (int) $hutang[0]['jumlah_awal']);

        return (string) $hutang[0]['id'];
    }

    private function firstAvailableVehicle(): string
    {
        foreach ($this->client->view('v_vehicle_summaries') as $vehicle) {
            if (($vehicle['status'] ?? null) === 'TERSEDIA') {
                return (string) $vehicle['id'];
            }
        }

        $this->fail('No TERSEDIA vehicle exists — a fixture rental would disturb a vehicle in use.');
    }

    private function firstUserId(): string
    {
        foreach ($this->client->view('v_user_summaries') as $user) {
            if (($user['deleted_at'] ?? null) === null) {
                return (string) $user['id'];
            }
        }

        $this->fail('No user exists — a fixture rental needs a user reference.');
    }

    /**
     * @return array<string, mixed>|null
     */
    private function rental(string $rentalId): ?array
    {
        foreach ($this->client->view('v_rentals') as $rental) {
            if ((string) $rental['id'] === $rentalId) {
                return $rental;
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function payment(string $rentalId, string $paymentId): ?array
    {
        $rental = $this->rental($rentalId);

        foreach ($rental['payments'] ?? [] as $payment) {
            if ((string) $payment['id'] === $paymentId) {
                return $payment;
            }
        }

        return null;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function hutangForRental(string $rentalId): array
    {
        return array_values(array_filter(
            $this->client->view('v_hutang'),
            fn (array $row): bool => (string) ($row['rental_id'] ?? '') === $rentalId,
        ));
    }

    private function vehicleStatus(string $vehicleId): ?string
    {
        foreach ($this->client->view('v_vehicle_summaries') as $vehicle) {
            if ((string) $vehicle['id'] === $vehicleId) {
                return (string) ($vehicle['status'] ?? '');
            }
        }

        return null;
    }

    private function sweepFixtures(): void
    {
        try {
            foreach ($this->client->view('v_rentals') as $rental) {
                if (str_starts_with((string) ($rental['notes'] ?? ''), self::TAG)) {
                    $this->client->rpc('rpc_admin_delete_rental', ['p_rental_id' => $rental['id']]);
                }
            }
        } catch (SupabaseException $exception) {
            fwrite(STDERR, "\nSWEEP FAILED: {$exception->getMessage()}\n");
        }
    }
}
