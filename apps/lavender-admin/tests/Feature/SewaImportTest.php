<?php

namespace Tests\Feature;

use App\Filament\Pages\RentalsList;
use App\Support\SewaImport;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\TestCase;

/**
 * PRD-11 — "Impor sewa". The preview must write nothing; one RPC per valid row
 * through the shared "Buat sewa" payload builder.
 */
class SewaImportTest extends TestCase
{
    private const VEHICLES = [
        ['id' => 'vehicle-1', 'name' => 'Avanza', 'plate' => 'BK 1 AA', 'category' => 'MOBIL', 'status' => 'TERSEDIA'],
        ['id' => 'vehicle-2', 'name' => 'Beat', 'plate' => 'BK 2 BB', 'category' => 'MOTOR', 'status' => 'TERSEDIA'],
        ['id' => 'vehicle-3', 'name' => 'Vario', 'plate' => 'BK 3 CC', 'category' => 'MOTOR', 'status' => 'DISEWA'],
        ['id' => 'vehicle-4', 'name' => 'Xenia', 'plate' => 'BK 4 DD', 'category' => 'MOBIL', 'status' => 'TERSEDIA'],
    ];

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->withSession(['supabase.access_token' => 'user-jwt']);
    }

    // ─── AC-1 / BR-1: the header action and the in-modal template link ─────────

    public function test_impor_sewa_sits_beside_buat_sewa_and_the_template_lives_inside_the_modal(): void
    {
        $this->fakePanel();

        $page = Livewire::test(RentalsList::class)
            ->assertSee('Buat sewa')
            ->assertSee('Impor sewa')
            ->assertDontSee('Unduh template'); // not a third header button

        $page->mountAction(TestAction::make('import_rental')->table());

        $modal = $this->modal($page);

        $this->assertStringContainsString('Unduh template', $modal);
        $this->assertStringContainsString('File CSV', $modal);
        $this->assertStringContainsString('Simpan 0 baris', $modal);
    }

    // ─── AC-2 / BR-3: the template ────────────────────────────────────────────

    public function test_the_template_is_one_utf8_header_row_of_the_22_br3_columns(): void
    {
        $response = SewaImport::template();

        $this->assertInstanceOf(StreamedResponse::class, $response);
        $this->assertStringContainsString('template-sewa.csv', (string) $response->headers->get('content-disposition'));

        ob_start();
        $response->sendContent();
        $content = (string) ob_get_clean();

        $this->assertFalse(str_starts_with($content, "\xEF\xBB\xBF"), 'the template must be plain UTF-8, no BOM');

        $lines = array_values(array_filter(
            explode("\n", $content),
            fn (string $line): bool => trim($line) !== '',
        ));

        // Exactly one line: a header row and no example data row.
        $this->assertCount(1, $lines);

        $this->assertSame([
            'penyewa_nama', 'kendaraan', 'mulai', 'jatuh_tempo', 'paket_hari', 'paket_jam',
            'tarif', 'bensin_kotak', 'km', 'add_on', 'add_on_amount', 'diskon', 'tujuan',
            'catatan', 'penyewa_nim', 'penyewa_kampus', 'penyewa_phone', 'penyewa_alamat',
            'teman_nama', 'teman_phone', 'jaminan', 'dp',
        ], str_getcsv(trim($lines[0]), escape: ''));
    }

    // ─── AC-3 / AC-8: preview renders, writes nothing ─────────────────────────

    public function test_a_three_row_file_previews_three_valid_rows_and_writes_nothing(): void
    {
        $this->fakePanel();

        $page = $this->openImport(self::csv([
            self::row(),
            self::row(['kendaraan' => 'BK 2 BB']),
            self::row(['kendaraan' => 'BK 4 DD']),
        ]));

        $this->assertStringContainsString('3 baris · 3 valid · 0 tidak valid', $this->modal($page));

        Http::assertNotSent(fn (Request $request): bool => in_array($request->method(), ['POST', 'PATCH', 'PUT', 'DELETE'], true));
    }

    // ─── AC-4: one verdict per row, each with its own reason ──────────────────

    public function test_each_invalid_row_names_its_own_reason_and_the_other_rows_stay_valid(): void
    {
        $this->fakePanel();

        $page = $this->openImport(self::csv([
            self::row(['kendaraan' => 'ZZ 9 ZZ']),
            self::row(['kendaraan' => 'BK 3 CC']),
            self::row(['jatuh_tempo' => '2026-11-30 08:00']),
            self::row(['tarif' => 'tiga ratus']),
            self::row(['penyewa_nama' => '']),
            self::row(['kendaraan' => 'BK 2 BB']),
        ]));

        $modal = $this->modal($page);

        $this->assertStringContainsString('kendaraan ZZ 9 ZZ tidak ditemukan', $modal);
        $this->assertStringContainsString('kendaraan BK 3 CC tidak TERSEDIA', $modal);
        $this->assertStringContainsString('jatuh_tempo harus setelah mulai', $modal);
        $this->assertStringContainsString('tarif bukan angka bulat', $modal);
        $this->assertStringContainsString('penyewa_nama wajib diisi', $modal);
        $this->assertStringContainsString('6 baris · 1 valid · 5 tidak valid', $modal);
    }

    // ─── AC-5 / BR-6: duplicate plate inside one file ─────────────────────────

    public function test_a_duplicate_plate_flags_the_second_row_and_names_the_first(): void
    {
        $this->fakePanel();

        $page = $this->openImport(self::csv([
            self::row(['kendaraan' => 'BK 2 BB']),
            self::row(['kendaraan' => 'BK 4 DD']),
            self::row(['penyewa_nama' => 'Citra', 'kendaraan' => 'BK 2 BB']),
        ]));

        $modal = $this->modal($page);

        $this->assertStringContainsString('kendaraan sudah dipakai baris 1', $modal);
        $this->assertStringContainsString('3 baris · 2 valid · 1 tidak valid', $modal);
    }

    // ─── AC-10: a blank required value is invalid, never defaulted ────────────

    public function test_a_blank_required_value_is_invalid_never_defaulted(): void
    {
        $this->fakePanel();

        $page = $this->openImport(self::csv([
            self::row(['penyewa_nama' => '']),
            self::row(['penyewa_phone' => '']),
            self::row(['kendaraan' => '']),
            self::row(['mulai' => '']),
            self::row(['jatuh_tempo' => '']),
            self::row(['tarif' => '']),
            self::row(['bensin_kotak' => '']),
        ]));

        $modal = $this->modal($page);

        $this->assertStringContainsString('penyewa_nama wajib diisi', $modal);
        $this->assertStringContainsString('penyewa_phone wajib diisi', $modal);
        $this->assertStringContainsString('kendaraan wajib diisi', $modal);
        $this->assertStringContainsString('mulai wajib diisi', $modal);
        $this->assertStringContainsString('jatuh_tempo wajib diisi', $modal);
        $this->assertStringContainsString('tarif wajib diisi', $modal);
        $this->assertStringContainsString('bensin_kotak wajib diisi', $modal);
        $this->assertStringContainsString('7 baris · 0 valid · 7 tidak valid', $modal);
    }

    // ─── AC-9 / BR-11: the 500-row ceiling ────────────────────────────────────

    public function test_501_rows_are_refused_with_a_message_before_any_rpc(): void
    {
        $this->fakePanel();

        $page = $this->openImport(self::csv(array_fill(0, 501, self::row())));

        $this->assertStringContainsString('Maksimal 500 baris', (string) $page->get('importError'));
        $this->assertSame([], $page->get('importRows'));

        Http::assertNotSent(fn (Request $request): bool => in_array($request->method(), ['POST', 'PATCH', 'PUT', 'DELETE'], true));
    }

    public function test_500_rows_are_accepted_whole(): void
    {
        $this->fakePanel();

        $page = $this->openImport(self::csv(array_fill(0, 500, self::row())));

        $this->assertNull($page->get('importError'));
        $this->assertCount(500, $page->get('importRows'));
    }

    // ─── AC-3 / AC-6 / AC-8: nothing before the button, then one RPC per row ──

    public function test_nothing_is_written_until_the_save_button_and_each_valid_row_sends_one_rpc(): void
    {
        $this->fakePanel();

        $page = $this->openImport(self::csv([
            self::row(),
            self::row(['kendaraan' => 'BK 2 BB']),
            self::row(['kendaraan' => 'BK 3 CC']), // invalid → never sent
        ]));

        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), '/rpc/rpc_create_rental'));

        $page->callMountedAction()
            ->assertNotified(Notification::make()
                ->title('Impor selesai')
                ->body('2 disimpan · 0 gagal')
                ->success());

        $this->assertCount(2, $this->createRentalCalls());

        // AC-8: the save loop writes through rpc_create_rental only — no table write,
        // so users/payments/hutang are untouched and vehicles change only via the RPC.
        Http::assertNotSent(function (Request $request): bool {
            return in_array($request->method(), ['POST', 'PATCH', 'PUT', 'DELETE'], true)
                && $request->url() !== 'https://supabase.test/rest/v1/rpc/rpc_create_rental';
        });
    }

    public function test_an_imported_payload_is_identical_to_the_buat_sewa_payload_for_the_same_fields(): void
    {
        $this->fakePanel();

        Livewire::test(RentalsList::class)
            ->callAction(TestAction::make('create_rental')->table(), self::createForm());

        $handEntered = $this->payloadOf($this->createRentalCalls()[0]);

        $this->openImport(self::csv([self::row()]))->callMountedAction();

        $imported = $this->payloadOf($this->createRentalCalls()[1]);

        unset($handEntered['id'], $imported['id']);

        $this->assertSame($handEntered, $imported);
    }

    // ─── AC-7 / BR-7: a mid-file RPC failure does not stop the file ───────────

    public function test_a_mid_file_rpc_failure_marks_that_row_failed_and_continues(): void
    {
        $this->fakePanel(rpc: fn () => Http::sequence()
            ->push(null, 204)
            ->push(['message' => 'kendaraan sudah disewa orang lain'], 400)
            ->push(null, 204));

        $page = $this->openImport(self::csv([
            self::row(),
            self::row(['kendaraan' => 'BK 2 BB']),
            self::row(['kendaraan' => 'BK 4 DD']),
        ]));

        $page->callMountedAction()
            ->assertNotified(Notification::make()
                ->title('Impor selesai')
                ->body('2 disimpan · 1 gagal — baris 2: kendaraan sudah disewa orang lain')
                ->warning());

        // Three attempts: the failed row did not abort the third.
        $this->assertCount(3, $this->createRentalCalls());
    }

    // ─── CSV reality: BOM, CRLF, quoted commas and quoted newlines ────────────

    public function test_an_excel_file_with_a_bom_crlf_and_quoted_commas_still_validates(): void
    {
        $this->fakePanel();

        $csv = "\xEF\xBB\xBF".self::csv([self::row([
            'penyewa_nama' => 'Budi, S.Pd',
            'catatan' => "baris satu\nbaris dua",
        ])], eol: "\r\n");

        $modal = $this->modal($this->openImport($csv));

        $this->assertStringContainsString('1 baris · 1 valid · 0 tidak valid', $modal);
        $this->assertStringContainsString('Budi, S.Pd', $modal);
    }

    public function test_a_file_whose_header_is_not_the_template_is_refused_before_previewing(): void
    {
        $this->fakePanel();

        $page = $this->openImport("penyewa,plat,mulai,jatuh_tempo\nBudi,BK 1 AA,2026-12-01 08:00,2026-12-02 08:00\n");

        $this->assertStringContainsString('Header CSV tidak sesuai template', (string) $page->get('importError'));
        $this->assertSame([], $page->get('importRows'));
    }

    // ─── helpers ──────────────────────────────────────────────────────────────

    /**
     * Mounts the import modal and performs a real Livewire upload of $csv.
     */
    private function openImport(string $csv): Testable
    {
        return Livewire::test(RentalsList::class)
            ->mountAction(TestAction::make('import_rental')->table())
            ->set('mountedActions.0.data.file', UploadedFile::fake()->createWithContent('sewa.csv', $csv));
    }

    /**
     * The modal is rendered as a Livewire partial in Filament 5, so it is not in
     * the page HTML that `assertSee()` inspects.
     */
    private function modal(Testable $page): string
    {
        return $page->getMountedActionModalHtml();
    }

    /**
     * @param  list<array<string, string>>  $rows
     */
    private static function csv(array $rows, string $eol = "\n"): string
    {
        $stream = fopen('php://temp', 'r+b');

        fputcsv($stream, SewaImport::COLUMNS, escape: '', eol: $eol);

        foreach ($rows as $row) {
            fputcsv(
                $stream,
                array_map(fn (string $column): string => $row[$column] ?? '', SewaImport::COLUMNS),
                escape: '',
                eol: $eol,
            );
        }

        rewind($stream);
        $csv = (string) stream_get_contents($stream);
        fclose($stream);

        return $csv;
    }

    /**
     * @param  array<string, string>  $overrides
     * @return array<string, string>
     */
    private static function row(array $overrides = []): array
    {
        return array_merge([
            'penyewa_nama' => 'Budi Santoso',
            'kendaraan' => 'BK 1 AA',
            'mulai' => '2026-12-01 08:00',
            'jatuh_tempo' => '2026-12-02 08:00',
            'paket_hari' => '1',
            'paket_jam' => '0',
            'tarif' => '350000',
            'bensin_kotak' => '4',
            'km' => '',
            'add_on' => '',
            'add_on_amount' => '',
            'diskon' => '',
            'tujuan' => 'Kampus',
            'catatan' => '',
            'penyewa_nim' => '',
            'penyewa_kampus' => '',
            'penyewa_phone' => '081234567890',
            'penyewa_alamat' => '',
            'teman_nama' => '',
            'teman_phone' => '',
            'jaminan' => '',
            'dp' => '',
        ], $overrides);
    }

    /**
     * The fields the "Buat sewa" form sends; the CSV row above carries the same
     * values, so the two payloads must match field for field.
     *
     * @return array<string, mixed>
     */
    private static function createForm(): array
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
            'vehicle_id' => 'vehicle-1',
            'start_at' => '2026-12-01 08:00:00',
            'due_at' => '2026-12-02 08:00:00',
            'paket_hari' => 1,
            'paket_jam' => '0',
            'bensin_kotak' => 4,
            'tujuan' => 'Kampus',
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

    private function fakePanel(?callable $rpc = null): void
    {
        Http::fake([
            'supabase.test/rest/v1/v_rentals?*' => Http::response([]),
            'supabase.test/rest/v1/v_rental_list?*' => Http::response([]),
            'supabase.test/rest/v1/v_vehicle_summaries?*' => Http::response(self::VEHICLES),
            'supabase.test/rest/v1/rpc/rpc_create_rental' => $rpc ? $rpc() : Http::response(null, 204),
            'supabase.test/rest/v1/rpc/*' => Http::response(null, 204),
        ]);
    }

    /**
     * @return array<int, array{0: Request, 1: mixed}>
     */
    private function createRentalCalls(): array
    {
        return array_values(Http::recorded(
            fn (Request $request): bool => $request->url() === 'https://supabase.test/rest/v1/rpc/rpc_create_rental',
        )->all());
    }

    /**
     * @param  array{0: Request, 1: mixed}  $call
     * @return array<string, mixed>
     */
    private function payloadOf(array $call): array
    {
        /** @var array<string, mixed> $payload */
        $payload = $call[0]->data()['payload'] ?? [];

        return $payload;
    }
}
