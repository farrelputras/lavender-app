<?php

namespace App\Support;

use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * PRD-11 "Impor sewa": parses the CSV template and validates one verdict per row
 * against the "Buat sewa" form rules (BR-5). Pure — it reads no table and writes
 * nothing; the caller supplies the `v_vehicle_summaries` rows. Native PHP CSV
 * functions only (BR-10).
 *
 * A row's `data` is shaped exactly like the "Buat sewa" form state, so the page
 * can feed it to the same `createPayload()` builder the manual form uses (AC-6).
 */
final class SewaImport
{
    /**
     * BR-3 (A-1): the 14 original columns, then the 8 PRD-10 snapshot columns.
     * Order is part of the contract — the parser rejects any other header.
     *
     * @var list<string>
     */
    public const COLUMNS = [
        'penyewa_nama', 'kendaraan', 'mulai', 'jatuh_tempo', 'paket_hari', 'paket_jam',
        'tarif', 'bensin_kotak', 'km', 'add_on', 'add_on_amount', 'diskon', 'tujuan',
        'catatan', 'penyewa_nim', 'penyewa_kampus', 'penyewa_phone', 'penyewa_alamat',
        'teman_nama', 'teman_phone', 'jaminan', 'dp',
    ];

    /** BR-11: accepted ceiling of one file; a longer file is refused, never truncated. */
    public const MAX_ROWS = 500;

    /** Never defaulted (AC-10) — a blank one makes the whole row invalid. */
    private const REQUIRED = [
        'penyewa_nama', 'penyewa_phone', 'kendaraan', 'mulai', 'jatuh_tempo', 'tarif', 'bensin_kotak',
    ];

    /**
     * @param  array<int, array<string, mixed>>  $vehicles  `v_vehicle_summaries` rows
     */
    public function __construct(private readonly array $vehicles) {}

    /**
     * The BR-3 template: one header row, no example data row, UTF-8 without BOM.
     */
    public static function template(): StreamedResponse
    {
        return response()->streamDownload(function (): void {
            $output = fopen('php://output', 'wb');

            fputcsv($output, self::COLUMNS, escape: '', eol: "\r\n");

            fclose($output);
        }, 'template-sewa.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * A file-level `error` means the whole file was refused and `rows` is empty.
     * Otherwise every data row carries its own verdict; one bad row never fails
     * the file.
     *
     * @param  resource  $stream
     * @return array{error: string|null, rows: list<array{line: int, name: string, plate: string, valid: bool, reason: string|null, data: array<string, mixed>}>}
     */
    public function parse($stream): array
    {
        $header = fgetcsv($stream, null, ',', '"', '');

        if ($header === false) {
            return $this->refuse('File CSV kosong.');
        }

        $header = array_map(self::cell(...), $header);
        $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', $header[0]);

        if ($header !== self::COLUMNS) {
            return $this->refuse('Header CSV tidak sesuai template. Unduh template di atas dan isi baris di bawah header.');
        }

        $rows = [];
        $claimed = [];
        $line = 0;

        while (($cells = fgetcsv($stream, null, ',', '"', '')) !== false) {
            $cells = array_map(self::cell(...), $cells);

            if (implode('', $cells) === '') {
                continue; // Excel ends the file with a newline, which fgetcsv reads as [null].
            }

            $line++;

            if ($line > self::MAX_ROWS) {
                return $this->refuse('File berisi lebih dari '.self::MAX_ROWS.' baris data. Maksimal '.self::MAX_ROWS.' baris per impor — pecah filenya.');
            }

            $rows[] = $this->validate($line, $cells, $claimed);
        }

        if ($rows === []) {
            return $this->refuse('Tidak ada baris data. Isi baris di bawah header.');
        }

        return ['error' => null, 'rows' => $rows];
    }

    /**
     * @param  list<string>  $cells
     * @param  array<string, int>  $claimed  plate key → the line that will create that rental
     * @return array{line: int, name: string, plate: string, valid: bool, reason: string|null, data: array<string, mixed>}
     */
    private function validate(int $line, array $cells, array &$claimed): array
    {
        while (count($cells) > count(self::COLUMNS) && end($cells) === '') {
            array_pop($cells);
        }

        if (count($cells) > count(self::COLUMNS)) {
            return $this->invalid($line, [], 'jumlah kolom melebihi '.count(self::COLUMNS));
        }

        $cells = array_pad($cells, count(self::COLUMNS), '');

        /** @var array<string, string> $row */
        $row = array_combine(self::COLUMNS, $cells);

        foreach (self::REQUIRED as $column) {
            if ($row[$column] === '') {
                return $this->invalid($line, $row, "{$column} wajib diisi");
            }
        }

        try {
            $start = Carbon::parse($row['mulai']);
        } catch (InvalidFormatException) {
            return $this->invalid($line, $row, 'mulai bukan tanggal yang valid');
        }

        try {
            $due = Carbon::parse($row['jatuh_tempo']);
        } catch (InvalidFormatException) {
            return $this->invalid($line, $row, 'jatuh_tempo bukan tanggal yang valid');
        }

        if ($due->lessThanOrEqualTo($start)) {
            return $this->invalid($line, $row, 'jatuh_tempo harus setelah mulai');
        }

        $numbers = [];

        foreach ([
            'paket_hari' => 0,
            'tarif' => 0,
            'bensin_kotak' => 0,
            'add_on_amount' => 0,
            'diskon' => 0,
            'dp' => 0,
            'km' => null,
        ] as $column => $blank) {
            $value = $this->integer($row[$column], $blank);

            if ($value === false) {
                return $this->invalid($line, $row, "{$column} bukan angka bulat");
            }

            // km mirrors "Buat sewa", which puts no lower bound on the odometer.
            if ($column !== 'km' && $value !== null && $value < 0) {
                return $this->invalid($line, $row, "{$column} tidak boleh negatif");
            }

            $numbers[$column] = $value;
        }

        $paketJam = $this->integer($row['paket_jam'], 0);

        if (! in_array($paketJam, [0, 6, 12], true)) {
            return $this->invalid($line, $row, 'paket_jam harus 0, 6, atau 12');
        }

        $vehicle = $this->vehicle($row['kendaraan']);

        if ($vehicle === null) {
            return $this->invalid($line, $row, "kendaraan {$row['kendaraan']} tidak ditemukan");
        }

        if (($vehicle['status'] ?? null) !== 'TERSEDIA') {
            return $this->invalid($line, $row, "kendaraan {$row['kendaraan']} tidak TERSEDIA");
        }

        // BR-6: a plate can only be rented once per file. Checked last, so the
        // line named in the reason is one this file will really rent.
        $plate = mb_strtolower($row['kendaraan']);

        if (isset($claimed[$plate])) {
            return $this->invalid($line, $row, 'kendaraan sudah dipakai baris '.$claimed[$plate]);
        }

        $claimed[$plate] = $line;

        return [
            'line' => $line,
            'name' => $row['penyewa_nama'],
            'plate' => $row['kendaraan'],
            'valid' => true,
            'reason' => null,
            'data' => [
                'vehicle_id' => $vehicle['id'],
                'start_at' => $row['mulai'],
                'due_at' => $row['jatuh_tempo'],
                'paket_hari' => $numbers['paket_hari'],
                'paket_jam' => $paketJam,
                'tarif' => $numbers['tarif'],
                'bensin_kotak' => $numbers['bensin_kotak'],
                'km' => $numbers['km'],
                'add_on_description' => $row['add_on'],
                'add_on_amount' => $numbers['add_on_amount'],
                'discount' => $numbers['diskon'],
                'dp' => $numbers['dp'],
                'tujuan' => $row['tujuan'],
                'notes' => $row['catatan'],
                'penyewa_nama' => $row['penyewa_nama'],
                'penyewa_nim' => $row['penyewa_nim'],
                'penyewa_kampus' => $row['penyewa_kampus'],
                'penyewa_phone' => $row['penyewa_phone'],
                'penyewa_alamat' => $row['penyewa_alamat'],
                'teman_nama' => $row['teman_nama'],
                'teman_phone' => $row['teman_phone'],
                'jaminan_lainnya' => $row['jaminan'],
            ],
        ];
    }

    /**
     * `""` → $blank; an integer literal → int; anything else → false.
     */
    private function integer(string $raw, ?int $blank = 0): int|false|null
    {
        if ($raw === '') {
            return $blank;
        }

        return preg_match('/^-?\d+$/', $raw) === 1 ? (int) $raw : false;
    }

    /**
     * Trimmed, case-insensitive match on `vehicles.plate` (BR-4). The panel never
     * asks for a UUID, so this is the only bridge to `vehicleId`.
     *
     * @return array<string, mixed>|null
     */
    private function vehicle(string $plate): ?array
    {
        $needle = mb_strtolower($plate);

        foreach ($this->vehicles as $vehicle) {
            if (mb_strtolower(trim((string) ($vehicle['plate'] ?? ''))) === $needle) {
                return $vehicle;
            }
        }

        return null;
    }

    /**
     * @param  array<string, string>  $row
     * @return array{line: int, name: string, plate: string, valid: bool, reason: string|null, data: array<string, mixed>}
     */
    private function invalid(int $line, array $row, string $reason): array
    {
        return [
            'line' => $line,
            'name' => $row['penyewa_nama'] ?? '',
            'plate' => $row['kendaraan'] ?? '',
            'valid' => false,
            'reason' => $reason,
            'data' => [],
        ];
    }

    /**
     * @return array{error: string, rows: array{}}
     */
    private function refuse(string $error): array
    {
        return ['error' => $error, 'rows' => []];
    }

    private static function cell(mixed $value): string
    {
        return trim((string) $value);
    }
}
