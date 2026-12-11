# Admin panel v1.0.2 — test report (PRD-11 + PRD-12)

Tester dispatch ④ of 4. Measured 2026-12-11 against `master` at `b5e1c78` (+ the tester commit
recorded below). Writes test files and one playbook line only; no product code touched.

## Verdict

**pass-with-gaps.** Every automated AC layer is green (87 tests / 393 assertions, 0 risky) and the
reviewer's F2 gap now has a live test that can fail. The gaps are the standing live/browser gates, not
defects: the verification SQL has still never been executed and the live suite was not run here.

## Counts, before → after

| Measure | Before (Lead's baseline) | After | Delta |
|---|---|---|---|
| `php artisan test` | 84 passed / 378 assertions | **87 passed / 393 assertions**, 0 risky | +3 tests, +15 assertions |
| `pint --dirty --test` | clean | **clean** | — |
| `pnpm run docs:check` (repo root) | green, 12 within budget / 14 grandfathered | **green, unchanged** | — |
| `tests/Live/LiveRpcAcceptanceTest.php` under `--no-configuration` | 8 tests, all skipped | **9 tests, all skipped** (gate verified, zero network) | +1 |

No test was lost or rewritten to match the code. Added tests are listed by AC below.

## F2 outcome — closed by a live test, not run yet

Added `LiveRpcAcceptanceTest::test_a_close_that_clears_the_bill_creates_no_hutang_and_matches_the_preview`:

- fixture rental (tarif 100000, no payment), closed with subtotal 100000, one 25000 fee, discount 0,
  one 125000 payment → Sisa 0;
- asserts `hutangForRental($id) === []` (AC-4's `Sisa ≤ 0 → zero hutang` half);
- asserts DB `total_bill === 125000`, `total_paid === 125000`, `total_bill − total_paid === 0` (AC-7's
  `DB == preview` half), where 125000 is the number the panel's preview shows on those inputs — pinned
  at the feature layer by `RentalReturnTest::test_the_preview_agrees_with_the_live_close_case_inputs`;
- also asserts AC-5 (`returned_at` = the sent instant, `kondisi_kembali` = the typed object, vehicle back
  `TERSEDIA`) and AC-6 (one charge 25000, one payment 125000) on the same close;
- self-cleaning through the file's existing sweep: the close payload rewrites `notes` to a `TEST_V0T`
  tag, and `tearDown` deletes every tagged rental via `rpc_admin_delete_rental` (cascading its
  charges/payments/hutang).

**Not executed in this session.** There is no live credential path and the rules forbid running against
the production project. The test is gated exactly like the rest of the file: it lives outside every
`phpunit.xml` testsuite and `setUp` calls `markTestSkipped` unless `LIVE_ACCEPTANCE=1` with real
credentials. Verified: the file reports 9 skipped, 0 assertions, no HTTP when run without the flag.
Not faked with a mock — the assertions only exist against the real DB.

## AC-6 premise (PRD-11) — verified statically, holds

One builder, not two: `RentalsList::createPayload()` (`apps/lavender-admin/app/Filament/Pages/RentalsList.php:455`).
Its only call sites are the "Buat sewa" action (`:139`) and the import save loop (`:317`, inside
`saveImport()`). `SewaImport` produces form-state keys (`vehicle_id`, `start_at`, `tarif`, …), never
`rpc_create_rental` payload keys, so there is no second copy of the key strings to drift. The payload
identity is pinned by `SewaImportTest::test_an_imported_payload_is_identical_to_the_buat_sewa_payload_for_the_same_fields`.
**No HIGH finding.**

## PRD-12 — AC matrix

Legend: **pass** = closed by an automated test here; **live gate** = the DB half exists only in the
live test or `docs/verification/admin-panel-v1-0-2.sql`, neither executed in this session; **browser
gate** = needs a real browser.

| AC | Covering test / verification | Result |
|---|---|---|
| AC-1 first column, ACTIVE only | `RentalReturnTest::test_the_sewa_table_renders_the_return_button_only_for_active_rows` (also asserts `array_key_first(getColumns()) === 'return_action'`), `…renders_no_return_button_when_no_row_is_active` (CANCELLED) | **pass**; visual position in a browser = browser gate |
| AC-2 opens that rental's page from `v_rentals`, no other rental | `RentalReturnTest::test_a_full_page_get_resolves_the_rental_from_the_query_string` (real GET through `?rental=`), `…the_page_renders_only_the_rental_named_in_the_url` (sibling absent), `…opening_the_page_reads_only_and_prefills…` | **pass**; render = browser gate |
| AC-3 prefill (now, bensin keluar, `tarif + add_on`, discount, KM empty, fees empty) | `RentalReturnTest::test_opening_the_page_reads_only_and_prefills_from_tarif_plus_add_on` | **pass** |
| AC-4 exactly one hutang when Sisa > 0; zero when Sisa ≤ 0 | `Sisa > 0`: live `LiveRpcAcceptanceTest::closeFixtureIntoSisaHutang` via `…test_rpc_admin_delete_hutang_removes_the_row` (exactly 1, `jumlah_awal` 100000) + SQL A7 (`:198-201`). `Sisa ≤ 0`: new live test + SQL B2 (`:257-260`), C3 (`:326-329`), F5 (`:477-493`) | **live gate** — feature layer cannot see the DB (RPC mocked); the new test closes the zero-hutang half once run |
| AC-5 `COMPLETED`, `returned_at`, `kondisi_kembali`, vehicle `TERSEDIA` | new live test (all four) + SQL A2 (`:156-162`), A3 (`:164-169`), A8 (`:203-206`) | **live gate** |
| AC-6 fees → `charges`, subtotal/discount → `total_bill`, new payments → `payments` | new live test (one charge 25000, one payment 125000, `total_bill` 125000) + SQL A4 (`:171-176`), A5 (`:178-188`), A6 (`:190-194`), E5 (`:437-443`) | **live gate** |
| AC-7 DB `total_bill`/Sisa == preview, 0 rupiah | `RentalReturnTest::test_the_sisa_preview_matches_the_rpc_formula_and_is_never_sent` (formula, never sent), `…the_preview_agrees_with_the_live_close_case_inputs` (125000 → 0); DB side = new live test | feature layer **pass**; DB half **live gate** |
| AC-8 no double submit; failure shows the Postgres message, page stays open with values | `RentalReturnTest::test_a_failed_close_shows_the_postgres_message_and_keeps_the_values` (+ pin that the submit button renders `wire:loading.attr="disabled"`), `…a_rental_that_stops_being_active_is_refused_at_submit` | **pass** for the failure half; the actual double click is a browser gate |
| AC-9 COMPLETED/CANCELLED offer nothing; direct URL refused | `RentalReturnTest::test_a_non_active_rental_is_refused_when_its_url_is_opened`, `…a_rental_that_stops_being_active_is_refused_at_submit`, `…a_full_page_get_refuses_a_non_active_rental_from_the_query_string` + SQL D1/D2 (`:336-359`) | **pass** |
| AC-10 old actions are labelled buttons; delete confirmation/effect unchanged | `RentalReturnTest::test_update_notes_and_delete_render_as_labelled_buttons_with_the_delete_confirmation` (labels, `isButton()`, `isConfirmationRequired()`), `PanelActionsTest::test_delete_rental_requires_confirmation_then_sends_the_rental_id` | **pass** |
| AC-11 no migration / RPC / `SupabaseClient` method; baseline green + tests for AC-1/4/7/9 | `git diff --name-only 00aad23..HEAD` → no `supabase/`, no `SupabaseClient.php`; suite 84 → 87 with new AC-1/2/7/10 coverage | **pass** |

## PRD-11 — AC matrix

| AC | Covering test / verification | Result |
|---|---|---|
| AC-1 `Impor sewa` beside `Buat sewa`; upload + template link inside the modal | `SewaImportTest::test_impor_sewa_sits_beside_buat_sewa_and_the_template_lives_inside_the_modal` | **pass** |
| AC-2 `template-sewa.csv`, one header row, 22 columns, opens in Excel | `SewaImportTest::test_the_template_is_one_utf8_header_row_of_the_22_br3_columns` (file name, no BOM, one line, exact 22-column order) | **pass** for the file; "22 columns in Excel" = browser gate |
| AC-3 3-row file → 3 valid rows; DB counts identical before/after preview | `SewaImportTest::test_a_three_row_file_previews_three_valid_rows_and_writes_nothing` (no write HTTP at all); SQL G1 (`:505-513`) records the counts | feature layer **pass**; DB counts **live gate** |
| AC-4 each invalid row carries its own reason, others stay valid | `SewaImportTest::test_each_invalid_row_names_its_own_reason_and_the_other_rows_stay_valid` (unknown plate, not TERSEDIA, due ≤ start, non-numeric tarif, blank name). `penyewa` lookup branch is not applicable — PRD-10 shipped, BR-4 is free text | **pass** |
| AC-5 duplicate plate → second invalid, reason names the first row | `SewaImportTest::test_a_duplicate_plate_flags_the_second_row_and_names_the_first` | **pass** |
| AC-6 only valid rows saved via `rpc_create_rental`; vehicles DISEWA; counts reported; `total_bill` parity with "Buat sewa" from the DB | `SewaImportTest::test_nothing_is_written_until_the_save_button_and_each_valid_row_sends_one_rpc`, `…a_mid_file_rpc_failure…`, `…an_imported_payload_is_identical_to_the_buat_sewa_payload_for_the_same_fields`; builder check above; DB parity and DISEWA = SQL G4 (`:616-625`), G5 (`:627-632`) | payload layer **pass**; DB parity/vehicle state **live gate** |
| AC-7 one RPC failure does not abort the file; summary names the row | `SewaImportTest::test_a_mid_file_rpc_failure_marks_that_row_failed_and_continues` | **pass** (HTTP level; a real stale-vehicle failure is a live gate) |
| AC-8 preview/validation write nothing; import leaves users/payments/hutang alone, vehicles change only via the RPC | `…three_row_file_previews…writes_nothing`, `…501_rows_are_refused…before_any_rpc`, `…nothing_is_written_until_the_save_button…` (+ added post-save assertion: the only write is `rpc_create_rental`) | **pass** for the panel's write surface; the DB-side claim = SQL G1/G6 (`:634-641`) **live gate** |
| AC-9 501 rejected before any RPC; 500 accepted | `SewaImportTest::test_501_rows_are_refused_with_a_message_before_any_rpc`, `test_500_rows_are_accepted_whole` | **pass** |
| AC-10 blank required value is invalid, never defaulted | `SewaImportTest::test_a_blank_required_value_is_invalid_never_defaulted` (all seven required columns) | **pass** |
| AC-11 baseline green + tests for preview validation, one RPC per valid row, zero writes before confirm | suite 84 → 87, 0 risky | **pass** |

## Gaps — gates, not defects

1. **`docs/verification/admin-panel-v1-0-2.sql` has never been executed** (sections A–G + Z). Every
   DB-only AC row above leans on it. Farrel runs it against the linked project.
2. **The live suite was not run here.** The new live test (F2 + AC-5 + AC-6 DB halves) is written,
   gated and its gate verified, but its assertions have not executed. Run:
   `LIVE_ACCEPTANCE=1 vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php tests/Live/LiveRpcAcceptanceTest.php`
3. **Browser gates:** first-column position; `?rental=` reached by clicking the column button; the
   preview repaint; a genuinely double-clicked Simpan; the 22-column template opened in Excel; the
   100-row preview render (② measured 0.15 s, not browser-verified); a real mid-file RPC failure
   against a vehicle taken since preview.
4. **OQ-5 ceiling** (500 sequential RPCs in one request) remains untested end to end; the failure mode
   is `max_execution_time`, not data loss (BR-7 is non-atomic by design).

## Files changed by this dispatch

- `apps/lavender-admin/tests/Live/LiveRpcAcceptanceTest.php` — the F2 live close test.
- `apps/lavender-admin/tests/Feature/RentalReturnTest.php` — AC-1 column-order assertion, AC-2 sibling
  test, AC-7 live-input preview test, AC-8 disabled pin, AC-10 buttons test.
- `apps/lavender-admin/tests/Feature/SewaImportTest.php` — AC-8 no-write-except-RPC assertion.
- `docs/agents/components/admin-panel.md:41` — one corrected sentence: six write RPCs return `VOID`,
  `rpc_close_rental` returns `jsonb` `{rentalId, hutangId}` which the panel discards.
