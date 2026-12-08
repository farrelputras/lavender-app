# Admin panel v1 — execution log

Plan: `docs/superpowers/plans/2026-12-08-admin-panel-crud.md` (approved 2026-12-08 `[by-Farrel]`).
Decision file: `docs/reports/admin-panel-v1.md`.

## Pre-execution state

- Baseline: `php artisan test --compact` → **21/21 passed**, 68 assertions.
- Branch: `master`, no worktree. Ruling: this app's whole history (scaffold, v0, docs) is committed
  straight to master; cost if wrong is a revert of one commit.
- Working tree carried a concurrent, unrelated restructure (`supabase/` moved from
  `apps/lavender-ops-mobile/` to the repo root). Commits in this work used explicit pathspecs so that
  staged restructure was never swept in.

## Scope resolved with Farrel

Farrel rejected building any new RPC (`rpc_create_payment` named as the example) because the schema's
migration history is mobile-owned and a future backend should own Supabase for both apps. Chosen
option A: reuse every existing RPC; use PostgREST table writes under the existing RLS policies where no
RPC exists. Design recorded as D-18…D-24.

## Task returns

**Task 1 — client + page helpers.** `SupabaseClient::insert()` / `::update()` (both through the
existing private `request()`), `SupabaseListPage::insertRow()` / `::updateRow()` behind a shared
`attempt()` that keeps the old `callRpc` notification behaviour. Tests: POST/PATCH URLs, headers,
bodies, and a 409 surfacing the server message.

**Task 2 — users, vehicles, hutang.** Create/header + edit/row actions with field lists fixed by the
design. Two rulings while implementing:
- Vehicle status edit needed a double-booking guard (D-23): marking a rented vehicle `TERSEDIA` would
  make it selectable again and `rpc_create_rental` has no stock check. Guard refuses and shows a danger
  notification; covered by a test asserting no PATCH is sent.
- Hutang edit restricted to `notes` (D-21) because `status` is trigger-owned.

**Task 3 — payments, rentals.** Payment parent select encodes `rental:<uuid>` / `hutang:<uuid>` and
offers only ACTIVE rentals + AKTIF hutang (D-20). Rental create sends `rpc_create_rental` with a
`Str::uuid()` id, `jaminan {items:[]}`, empty photo set, and the tarif the human typed (no §6
composition in PHP).

## Verification

- `php artisan test --compact` → **39/39 passed**, 147 assertions (21 baseline + 18 new).
- `vendor/bin/pint --dirty --format agent` → fixed 1 file (formatting only), suite re-run green after.
- No live smoke test — Farrel chose panel tests only `[by-Farrel]`. Every write path is asserted at the
  HTTP boundary with `Http::fake`; nothing was run against the live Supabase in this phase.

## Commit

`b675b67 feat(admin): create and edit for users, vehicles, hutang, payments and rentals` — 10 files,
+748/−5.

## Review round (cavecrew-reviewer on `b675b67^..07c632a`)

Seven findings, all applied. Two were real holes, not polish:

- **Stale-modal writes (D-25).** Both create modals filtered their parent options when the modal *opened*
  and posted whatever sat in state, so a rental closed in the mobile app between open and submit still
  got a payment. Fixed by relying on the `Rule::in` rule Filament derives from the evaluated options at
  validation time — proven by two new tests (`assertHasFormErrors(['vehicle_id'])`, `['parent']`), each
  asserting nothing was posted. A hand-written re-check in the action was written first and then removed:
  it was the same check twice.
- **Timezone (D-26).** The panel ran on Laravel's UTC default, so a WIB operator typing `08:00` wrote
  `08:00Z` **and** every date column rendered the same 7h shift. Fixed at the root: `config/app.php`
  `timezone` is `Asia/Jakarta`. One earlier attempt parsed the picker strings with an explicit
  `Asia/Jakarta` argument in a helper; the config change made it redundant and it was removed, leaving
  one place that decides the timezone instead of four. Tests assert `+07:00` on every write and that the
  payment edit form prefills a stored `10:00Z` as `17:00` WIB.
- **Table date columns.** With the config change, `FilamentTimezone::get()` resolves to `Asia/Jakarta`, so
  the five `dateTime()` columns display WIB without touching each column.
- **`searchable()` dropped on every `Select`.** Its options closure re-ran per keystroke, i.e. one to two
  full-view GETs per character (`v_rentals` carries every payment/charge JSON). The lists are tens of
  rows; typing a filter bought nothing.
- `attempt()` and `fetch()` now catch `ConnectionException` alongside `SupabaseException`, so a flaky link
  shows the danger notification instead of a 500.
- LAINNYA-without-description is now covered by a test (form blocks it, nothing posted).
- Test fixtures use real enum values (`MOBIL`) and all three rates, so a bad enum or a lost rate fails.

Re-verified after the rounds: `php artisan test --compact` → **39/39 passed**, 147 assertions;
`vendor/bin/pint --dirty` clean; `pnpm run docs:check` within budget.

Round 2 findings applied too:

- **Table columns were still UTC.** The write path was fixed but `dateTime()` columns render in
  `FilamentTimezone::get()`, i.e. `config('app.timezone')`. Both were corrected by one config line
  (`Asia/Jakarta`), which then made the timezone helper redundant — deleted rather than kept as a second
  source of truth. New test `test_payment_edit_form_prefills_the_stored_instant_as_wib_wall_time` proves
  the edit form round-trips (stored `10:00Z` → shown `17:00`).
- `RentalsList::vehicleIsAvailable()` was dead code left over from the removed hand-written guard —
  deleted (the log line above would otherwise have been false).
- `test_create_rental_is_refused_...` now also asserts no `rpc_create_rental` was sent, matching its
  payment twin.

## Live smoke test (authorised by Farrel, 2026-12-08)

Run against the production Supabase project on throwaway rows, cleaned up in a `finally`:
insert user → insert vehicle → `rpc_create_rental` (vehicle flipped `DISEWA`, confirmed via
`v_vehicle_summaries`) → insert payment (payment id read back from `v_rentals.payments`, since
`insert()` discards the response body) → `rpc_update_payment` (75000) → `rpc_delete_payment` →
`rpc_update_rental` (notes) → PATCH `vehicles` (notes) → insert `hutang` (`AKTIF`) → the four
`rpc_admin_delete_*`. Baseline before: 15 users / 30 vehicles / 1 hutang / 10 rentals / 10 rental-list /
0 due-today. After: identical, zero rows carrying a smoke id, and `payments` had no leftover row.

Gap this leaves: nothing clicked the Filament UI. What is proven live is the transport and the DB
contract, not form rendering or modal dialogs.
