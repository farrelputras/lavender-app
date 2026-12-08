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

- `php artisan test --compact` → **35/35 passed**, 121 assertions (21 baseline + 14 new).
- `vendor/bin/pint --dirty --format agent` → fixed 1 file (formatting only), suite re-run green after.
- No live smoke test — Farrel chose panel tests only `[by-Farrel]`. Every write path is asserted at the
  HTTP boundary with `Http::fake`; nothing was run against the live Supabase in this phase.

## Commit

`b675b67 feat(admin): create and edit for users, vehicles, hutang, payments and rentals` — 10 files,
+748/−5.
