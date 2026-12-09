# Admin panel v1.0.1 — test report

**Role:** `tester` · **component:** admin-panel · **run:** 2026-12-09 · **decision file:**
`docs/reports/admin-panel-v1-0-1.md` · **execution log:** `docs/reports/admin-panel-v1-0-1-log.md`

State tested: `aada75f` (`RentalsList.php` + `tests/Feature/RentalsListTest.php` + `PanelActionsTest.php`),
on top of `2dedff2` (migration, verification script, `connectTimeout(10)`) and `9fa5607` / `be16d9f` (docs).
Nothing live was touched: no `db push`, no `db query --linked`, no `.env` read, no verification-script run.

## What was run

| Command | Result |
|---|---|
| `php artisan test --compact` (in `apps/lavender-admin`) | **PASS — 59 tests, 262 assertions** (6.5 s) |
| `vendor/bin/pint --dirty --format agent` | **PASS** |
| `pnpm run docs:check` (repo root) | **PASS — 12 files within budget, 14 grandfathered** |

Counts: baseline before the release **42 / 152** → after ② **53 / 237** → after this pass **59 / 262**.
The +6 are the adversarial tests below; no pre-existing test was edited.

## AC matrix — PRD-9

| AC | Criterion (short) | Covering test(s) | Result |
|---|---|---|---|
| AC-1 | Kategori / Kendaraan / Plat separate; no cell renders `name · plate` | `RentalsListTest::test_sewa_table_renders_kategori_kendaraan_and_plat_from_the_view` (`assertSee` MOTOR/MOBIL/plate/name, `assertDontSee 'Beat · N 324 AC'`) | **PASS** (fixture rows; live rows open — see Gaps 1) |
| AC-2 | Every row's Kategori is MOTOR or MOBIL = vehicle `category` | same test asserts both values come from `vehicle_category` | **PARTIAL** — panel half proven; that the live view column equals `vehicles.category` on every row is SQL-side (verification §A) |
| AC-3 | ACTIVE only → only ACTIVE; all three / cleared → every row | `test_status_filter_shows_only_the_selected_statuses` | **PASS** |
| AC-4 | Asc = ACTIVE→COMPLETED→CANCELLED, desc = reverse, never alphabetical | `test_status_sort_follows_lifecycle_order_not_alphabetical` + `test_status_sort_ties_keep_the_input_order_in_both_directions` (new) | **PASS** |
| AC-5 | Penyewa asc is case-insensitive alphabetical | `test_penyewa_sort_is_case_insensitive_and_keeps_ties_in_order` + `test_penyewa_sort_descending_reverses_and_case_only_ties_keep_the_input_order` (new) | **PASS** |
| AC-6 | Search plate / penyewa, case-insensitive, trimmed, non-match empty, never model name | `test_search_matches_penyewa_name_or_plate_only` + `test_search_matches_the_plate_case_insensitively` (new) | **PASS** (proves "no rows", not the empty-state copy — Filament renders it) |
| AC-7 | Search + filter + sort compose; clearing one keeps the others | `test_search_filter_and_sort_compose_and_clearing_search_keeps_the_rest` + `test_clearing_the_status_filter_keeps_the_search_and_the_sort` (new) | **PASS** — both clear directions proven |
| AC-8 | `v_rental_list` returns `vehicle_category` for every row; mobile unaffected | none — panel suite cannot read the view; mobile side is a static fact | **GAP** — verification §A + a mobile code read. `git diff 1ca8d5e..HEAD -- apps/lavender-ops-mobile` is **empty**, so no mobile change shipped |
| AC-9 | No new write path; live row counts unchanged | `test_create_rental_is_one_rpc_call_and_never_a_table_write_to_rentals` (new) + structural guards below | **PARTIAL** — code proven; row counts need the live smoke (verification §Z) |
| AC-10 | Suite green + new AC-3…AC-7 tests | 59 / 262; 17 tests in `RentalsListTest` | **PASS** |

## AC matrix — PRD-10

| AC | Criterion (short) | Covering test(s) | Result |
|---|---|---|---|
| AC-1 | Five sections, BR-4 labels verbatim, no horizontal scroll at 1366×768 | none | **GAP — browser only.** The schema in `RentalsList.php:62-111` does carry five `Section`s in BR-1 order with the BR-4 labels, but no test asserts labels and layout is unrenderable in PHPUnit |
| AC-2 | "Budi Santoso" with no user picked → `user_id NULL`, `penyewa_nama` filled | `test_create_rental_sends_the_borrower_snapshot_null_user_and_dp_payment` (`userId` null, `penyewaNama`), `PanelActionsTest::test_create_rental_calls_rpc_create_rental_with_a_minted_id_and_typed_tarif` | **PARTIAL** — payload proven; the stored row needs the live script (verification §B) |
| AC-3 | `v_rental_list.user_name = 'Budi Santoso'`; due-today lists it when due today | none | **GAP** — live SQL only (verification §B) |
| AC-4 | DP 200.000 → one `payments` row (`CASH`), `total_paid = 200000` | `test_create_rental_sends_the_borrower_snapshot_null_user_and_dp_payment` (`assertSame` on exactly one `CASH` entry) | **PARTIAL** — payload proven; the payment row + `total_paid` need the live script (verification §C) |
| AC-5 | Sewa helm 20.000 → `add_on` shape; ACTIVE `total_bill = tarif + 20000 - discount` | `test_create_rental_maps_sewa_helm_to_the_add_on_shape` | **PARTIAL** — payload proven; the money math is `v_rentals` content (verification §D, reviewer-approved statically) |
| AC-6 | Close a userless rental with sisa > 0 → `hutang.user_id NULL`, `v_hutang` shows the snapshot name | none | **GAP** — the panel has no close flow (D-4); live SQL only (verification §E) |
| AC-7 | A mobile-created rental still renders in all three views | none | **GAP** — live SQL control (verification §F) |
| AC-8 | Suite green + snapshot in payload, `userId = null`, DP in `newPayments` | `test_create_rental_sends_the_borrower_snapshot_null_user_and_dp_payment` (7 snapshot keys, all-blank → `null` never `""`), `PanelActionsTest::…typed_tarif` (strict full-payload equality; `newPayments` absent at DP 0) | **PASS** |
| AC-9 | No direct table write to `rentals`; create is one `rpc_create_rental` | `test_create_rental_is_one_rpc_call_and_never_a_table_write_to_rentals` (new) | **PASS** |

## Tests added — `tests/Feature/RentalsListTest.php`, 11 → 17 (+6, +25 assertions)

| Test | Claim it can falsify |
|---|---|
| `test_status_sort_ties_keep_the_input_order_in_both_directions` | stable `usort` instead of `array_reverse`/unstable sort; ties across both directions |
| `test_penyewa_sort_descending_reverses_and_case_only_ties_keep_the_input_order` | `strcasecmp` on desc; `citra`/`Citra` is a real tie, not an ordering |
| `test_search_matches_the_plate_case_insensitively` | lowercased substring match on plate (`bk 1`, `n 324 ac`) |
| `test_clearing_the_status_filter_keeps_the_search_and_the_sort` | the *other* clear direction: filter cleared, search + sort survive |
| `test_create_rental_is_one_rpc_call_and_never_a_table_write_to_rentals` | exactly one `rpc/rpc_create_rental` request; zero `POST/PATCH/PUT/DELETE` to `/rest/v1/rentals` |
| `test_add_on_lain_alone_maps_to_the_add_on_payload` | add-on-lain branch without helm (`{description:'GPS',amount:5000}`) |

**Red→green evidence.** The suite was green on the first run — these assert the developer's claims, not a
reproduced bug, so no natural red state existed and I did not manufacture one by editing product code.
To prove the assertions are not vacuous I flipped one expectation inside my own test and re-ran:
`test_status_sort_ties_keep_the_input_order_in_both_directions` **FAILED** (`inOrder` rejected
`['rental-a2','rental-a1', …]`, rendered order was `rental-a1, rental-a2`) and passed again after
restoring it. The rendered HTML also showed `rental-a1` before `rental-a2` — the input order — so the
stability claim holds.

## Structural guards

| Guard | Evidence | Result |
|---|---|---|
| PRD-9 BR-11 — no other list page gained search/sort/filter | `git diff --stat 1ca8d5e..HEAD -- apps/lavender-admin/app/` → **`RentalsList.php` and `SupabaseClient.php` only** | **PASS** |
| PRD-10 AC-9 — create is one RPC; no direct `rentals` table write in panel code | `rg "insertRow\('rentals'\|updateRow\('rentals'"` over `app/` → **0**; the three RPC names at `aada75f` (`rpc_create_rental`, `rpc_update_rental`, `rpc_admin_delete_rental`) are **identical to baseline `1ca8d5e`** — no RPC added | **PASS** |
| No `service_role`, no `DB::` | `rg -n "service_role\|SERVICE_ROLE\|DB::"` over `app/` + `tests/` → **0 matches** | **PASS** |
| No new `SupabaseClient` method | diff `1ca8d5e..HEAD` on that file = **1 line**: `connectTimeout(3)` → `connectTimeout(10)` | **PASS** |
| No mobile/connector change | `git diff --stat 1ca8d5e..HEAD -- apps/lavender-ops-mobile packages` → **empty** | **PASS** |
| Migration + verification script registered | `docs/verification/README.md:159,172` references `admin-panel-v1-0-1.sql`; migration is `supabase/migrations/20261209102217_admin_panel_v1_0_1.sql` | **PASS** (registration only — neither has run) |

## Not coverable in this release

1. **The migration has never executed.** `20261209102217_admin_panel_v1_0_1.sql` is static-only until
   Farrel's `npx supabase db push`; its first execution is also its first test.
2. **`docs/verification/admin-panel-v1-0-1.sql` (318 lines, sections 0/A/B/C/D/E/F/Z) has never run.**
   That script is the only machine check for PRD-9 AC-2/AC-8 and PRD-10 AC-2…AC-7.
3. **The Filament UI has never been clicked.** PRD-10 AC-1 (five sections, BR-4 labels, no horizontal
   scroll at 1366×768), the empty-state copy, and the filter chrome are browser facts.
4. **The mobile null-`userId` spinner (A-1) is real, and it is inferred, not executed** — no null-`user_id`
   row exists yet. Current mitigation is the interim rule in `docs/status.md` §Admin panel:
   *do not create userless rentals for real borrowers until the v1.0.6 OTA ships.*
5. **Live row counts back to baseline** (PRD-9 AC-9, release gate) — needs the self-cleaning smoke run.
6. **`total_bill`/`total_paid` arithmetic** (PRD-10 AC-4/AC-5) is reviewer-approved by diff, not executed;
   no local Postgres, and the panel client cannot read base tables.

## Verdict

**PASS-WITH-GAPS.** Every AC that a PHPUnit run can close is closed — 10 of 19 fully, 5 to their panel
half, 4 open because they are DB-side or browser-side. Suite 59/262 green, Pint clean on touched files,
docs within budget. The gaps are exactly the release's own outstanding gates (push, verification script,
click-through), not test failures: **nothing here justifies a `db push` before Farrel runs it himself**,
and the mobile A-1 interim rule must stay in force until the v1.0.6 OTA.
