# Verification Scripts

SQL scripts that verify **live database behavior** — the things unit tests structurally cannot
reach. Postgres `SECURITY DEFINER` RPCs, RLS gates, and cascade/block semantics only prove
themselves against a real Supabase instance with a real `auth.uid()`.

Keep every script that was actually run here, alongside its recorded result. They double as the
regression suite if a migration ever gets rebuilt from scratch.

## How to run

From the repo root (the Supabase CLI is a devDependency of the root workspace — always `npx`):

```powershell
npx supabase db query --remote -f docs/verification/<script>.sql
```

CLI v3.5 renamed `--linked` to `--remote` (it resolves the linked project the same way — verified
2026-12-11: "Target: project lavender-app-supabase … production"). Add `--read-only` for a plain read.

Or paste section-by-section into the Supabase SQL editor. Every script here is written so each
test returns a **plain text result row** (not a `RAISE NOTICE`), because NOTICE output isn't
guaranteed to surface in every SQL client.

## ⚠️ Two rules any new script here must follow

1. **Never rely on session-level Postgres state.** `SET` / `set_config(..., false)` does **not**
   survive across separate statement round-trips against this project — Supabase's pooled
   connection (PgBouncer, transaction-mode) does not guarantee the same physical backend serves
   consecutive statements. This was observed directly: a standalone `set_config` followed by a
   separate `SELECT auth.uid()` returned `NULL`.

   **Instead:** do impersonation and the call-under-test **atomically inside one PL/pgSQL function
   call** — see `_test34_call()` in `task-3.4-admin-hard-delete.sql` for the pattern.

2. **Drop your test helper functions when done.** `CREATE FUNCTION` grants `EXECUTE` to `PUBLIC`
   by default. A helper that spoofs `auth.uid()` and runs arbitrary SQL is a *complete bypass* of
   the admin authorization gate if it's left sitting in the `public` schema. Every script must end
   with its `DROP FUNCTION` statements, and you must confirm they ran.

## Scripts

### `task-3.4-admin-hard-delete.sql`

Verifies migration `0016_admin_hard_delete.sql` — the four admin-only hard-delete RPCs
(`rpc_admin_delete_rental` / `_hutang` / `_user` / `_vehicle`).

Uses disposable fixtures tagged `TEST_TASK34`, self-cleans, and ends with a zero-row sweep.

**Run against production Supabase (`tuufzjxoprjsrrkagncz`) on 2026-07-12 — all sections passed.**

| Section | What it proves | Expected | Result |
|---|---|---|---|
| A | Auth gate rejects a non-admin `auth.uid()` | `ERROR: unauthorized` | ✅ |
| B | COMPLETED rental cascades: rental + charges + payments + linked hutang + that hutang's payments all gone | all counts `0` | ✅ |
| C | ACTIVE rental cascade also releases the vehicle | `status = TERSEDIA` | ✅ |
| D | User delete **blocks** while a hutang references it, then succeeds once clear | `ERROR: Tidak bisa dihapus…` then OK | ✅ |
| E | Vehicle delete **blocks** while a rental references it, then succeeds once clear | `ERROR: Tidak bisa dihapus…` then OK | ✅ |
| F–G | Fixtures fully swept; helper functions dropped | zero rows, zero helpers | ✅ |

Post-run hygiene confirmed independently: `0` leftover `_test34_*` functions, `4`
`rpc_admin_delete_*` functions present, `0` `TEST_TASK34` rows across all six tables.

### `v1-0-3-rpc-update-rental.sql`

Verifies migration `20260720073455_rpc_update_rental.sql` — PRD-1's new RPC and the full permission
matrix behind "edit an active rental". This is the script that closes **AC-4** and the server half of
**AC-6**.

Uses disposable fixtures, self-cleans, drops its helpers in Section Z.

**Run against production Supabase (`tuufzjxoprjsrrkagncz`) on 2026-07-21, immediately after
`npx supabase db push` — all sections passed.**

| Section | What it proves |
|---|---|
| B–D | `kondisiKeluar`: succeeds for ops on ACTIVE; RAISEs on COMPLETED **even for admin**; RAISEs on CANCELLED. Exit fuel is the baseline for the return fuel adjustment, so it is editable only before that calculation runs |
| E–H | `notes`: ops or admin on ACTIVE; **admin only** on COMPLETED (ops RAISEs); no one on CANCELLED |
| I | **D-1** last-photo rule — ops RAISEs when emptying a non-empty photo set, admin succeeds |
| J | The edge case D-1a exists for: ops editing a rental that **already** has zero photos must still succeed, because the RPC rewrites `kondisi_keluar` wholesale and so sends `photos: []` legitimately |
| K | A caller with NULL identity is rejected by the in-function guard — the NULL-logic bypass |
| K2 | `EXECUTE` is exactly `{authenticated}`, not `PUBLIC`/`anon` |
| L | `bensinKotak` missing or JSON `null` is **rejected**, not silently defaulted to 4 kotak by `translators.ts`'s `?? 4` |
| Z | Fixtures removed, helpers dropped |

### `v1-0-3-rpc-auth-gate-hardening.sql`

Verifies migration `20260720103317_rpc_auth_gate_hardening.sql` — the NULL-safe guard
conversion + `REVOKE`/`GRANT` pass applied to the nine pre-existing `SECURITY DEFINER` RPCs
(`rpc_get_dashboard_summary`, `rpc_create_rental`, `rpc_close_rental`, `rpc_update_payment`,
`rpc_delete_payment`, `rpc_admin_delete_rental`/`_hutang`/`_user`/`_vehicle`), plus the
`REVOKE`-only closure of `recompute_rental_hutang`.

Uses disposable fixtures tagged `TEST_V103H`, self-cleans, ends with a zero-row sweep.

**Run against production Supabase (`tuufzjxoprjsrrkagncz`) on 2026-07-21, immediately after
`npx supabase db push` — all sections passed.**

Independently re-confirmed the same day by a separate read-only query against `pg_proc` /
`has_function_privilege` (not by re-running this script): `anon` holds `EXECUTE` on none of the
eleven functions, `authenticated` retains it on all ten client-facing ones,
`recompute_rental_hutang` is closed to both, and no `_test*` helper was left in `public`.

| Section | What it proves |
|---|---|
| B | Privilege gate: `anon`=false, `authenticated`=true for all nine client RPCs; both false for `recompute_rental_hutang` |
| C | NULL-auth gate: an unauthenticated call raises the exact `unauthorized` message on every guard branch (13 call sites across the nine functions), with no mutation |
| D | Positive-path smoke: every legitimate ops/admin call still succeeds — the direct proof against a backwards `IS NOT TRUE` polarity flip |

### `v1-0-3-close-rental-deleted-payments.sql`

Verifies migration `20260721150806_close_rental_exclude_deleted_payments.sql` — the restoration of
`AND deleted_at IS NULL` to `rpc_close_rental`'s `v_total_paid` sum, which `0015` dropped when it
replaced the whole function body to add one `tujuan` line.

Runs as **ops, not admin** — the bug is reachable by Mom alone (`PengembalianScreen` calls
`deletePayment` itself at `:1022`; `RentalDetailScreen:719` allows it on an ACTIVE rental).

Uses disposable fixtures tagged `TEST_V103D`, self-cleans, ends with a zero-row sweep.

**Run against production Supabase (`tuufzjxoprjsrrkagncz`) on 2026-07-21, immediately after
`npx supabase db push` — all sections passed.** Section C passing is the direct proof that the
regression is closed: a soft-deleted payment covering the rest of the bill now produces the full
hutang instead of none.

Re-confirmed independently the same day: the deployed body of `rpc_close_rental` read out of
`pg_proc` contains both `AND deleted_at IS NULL` and the NULL-safe `IS NOT TRUE` guard, and zero
`TEST_V103D` fixture rows remain.

| Section | What it proves |
|---|---|
| B | `v_rentals` (what the app shows) reports `total_paid = 40000`, excluding the retracted payment |
| C | **Headline.** A soft-deleted payment covering the rest of the bill no longer suppresses the hutang: closing yields `jumlah_awal = 60000`, matching what the screen promised. Under the bug, `IF v_sisa > 0` skips the INSERT and **no hutang exists at all** |
| D | Inverse control: a genuinely fully-paid rental still creates **no** hutang — proof the filter was not inverted |
| E | Fixtures swept, `_test103d_*` helpers dropped (they spoof `auth.uid()`; leaving one is a full authorization bypass) |

### `admin-panel-v0-access.sql`

The G-1 probe for `docs/reports/admin-panel-v0.md` (D-1…D-10): the Filament panel will be an HTTP
client to this same Supabase project (GoTrue login → PostgREST `rpc()` as the admin JWT, never a
direct table writer, never `service_role`). Proves a real `admin` identity can read the four views,
call `rpc_get_dashboard_summary()`, and call every write RPC; and that `ops` is still rejected where
the RPC gates on admin.

Unlike the other scripts, impersonation here also does `SET ROLE authenticated` (and `anon`) **inside**
the helper. `db query` runs as `postgres`, which has `BYPASSRLS`, so a view read as owner would pass
trivially — the role switch is what makes A/B non-vacuous.

**Run against production Supabase (`tuufzjxoprjsrrkagncz`) on 2026-12-08 — all sections passed.**
Independent residue sweep (separate query): 0 `TEST_V0AP` rows across all six tables, 0 `_testv0*`
functions or relations in `public`.

| Section | What it proves |
|---|---|
| A | `admin` reads all four views. **Mechanism:** each view has `reloptions = NULL` (NOT `security_invoker`) and owner `postgres` with `BYPASSRLS`, so **base-table RLS is not applied** — access is gated only by the view `GRANT`. `authenticated` has SELECT on all four |
| A (finding) | `anon` has SELECT on `v_rentals`, `v_vehicle_summaries`, `v_rentals_due_today` (`relacl`) and **reads them with no JWT** (10 rentals, 30 vehicles). Only `v_user_summaries` is closed to `anon`. A non-operator `authenticated` uid also reads all rows. Reported to Lead as a live exposure; not fixed here (changing live grants/gates needs authorization) |
| B | `admin` calls `rpc_get_dashboard_summary()` and gets a non-empty object |
| C | `admin` calls all seven write RPCs successfully: `rpc_update_rental`, `rpc_update_payment`, `rpc_delete_payment`, `rpc_admin_delete_rental` (also releases the vehicle), `_hutang`, `_user`, `_vehicle` |
| D | Non-vacuous gate: `admin` notes-edit on a COMPLETED rental succeeds, `ops` on the same rental RAISEs `unauthorized` (edit does not apply); `ops` `rpc_admin_delete_hutang` RAISEs `unauthorized` and the row survives |
| E | Fixtures swept to zero, `_testv0_*` helpers dropped and confirmed absent |

### `admin-panel-v1-0-1.sql`

Verifies migration `20261209102217_admin_panel_v1_0_1.sql` — admin panel v1.0.1 (PRD-9 + PRD-10):
`v_rental_list.vehicle_category` appended last, `LEFT JOIN users` + snapshot `user_name` in all
three views, a userless `rpc_create_rental`, DP + helm money math, and a userless auto-hutang from
`rpc_close_rental`.

Uses disposable fixtures tagged `TEST_V101`, self-cleans, ends with a zero-row sweep and a helper
residue check. Two helpers: `_testv101_call` does the `auth.uid()` impersonation and the RPC call in a
single round trip (README rule 1); `_testv101_seed` runs fixture INSERTs under the real admin identity,
because the audit trigger stamps `created_by` and that column FKs to `auth.users`. Both are dropped in
Section Z (rule 2).

**NOT YET RUN** — written 2026-12-09 with the migration. Run it after Farrel's
`npx supabase db push`:
`npx supabase db query --linked -f docs/verification/admin-panel-v1-0-1.sql`.

| Section | What it proves |
|---|---|
| A | `vehicle_category` is the last column of `v_rental_list` and non-null on every row; all three views still expose `user_name` |
| B | An `admin` identity creates a rental with no `userId`: `user_id IS NULL`, the 7 snapshot columns stored, `v_rental_list.user_name` = snapshot name, present in `v_rentals_due_today` |
| C | DP 200000 via `newPayments` → exactly one `CASH` payment row, `v_rentals.total_paid = 200000` |
| D | Helm `add_on` 20000 → ACTIVE `total_bill = 50000 + 20000 - 5000` |
| E | `rpc_close_rental` with sisa > 0 on a userless rental → `hutang.user_id IS NULL`, `v_hutang.user_name` = snapshot name |
| F | Control: a rental with a real `user_id` still renders its real name in all three views |
| Z | Fixtures swept to zero, `_testv101_call` dropped and confirmed absent |

### `admin-panel-v1-0-2.sql`

Verifies the **close path** the admin panel v1.0.2 drives (PRD-12) against the already-deployed
`rpc_close_rental` — v1.0.2 ships no migration (Tech Debt #9: no `CREATE OR REPLACE`). It proves what
the new return page assumes: the typed return time and `kondisi_kembali` land verbatim, `total_bill`
is recomputed and floored by `GREATEST(0, …)`, exactly one `hutang` iff Sisa > 0, a second close on a
COMPLETED rental is refused without mutating, and a pre-existing charge + DP are counted exactly once.

Uses disposable fixtures tagged `TEST_V102`, self-cleans, ends with a zero-row sweep and a helper
residue check. `_testv102_call` / `_testv102_seed` follow the same two rules as v1.0.1's helpers and
are dropped in Section Z.

**Run against production Supabase (`tuufzjxoprjsrrkagncz`) on 2026-12-11 — every section passed**, rows
restored, zero fixtures and zero helpers left. Run with:
`npx supabase db query --remote -f docs/verification/admin-panel-v1-0-2.sql`.
The PRD-11 import section (G) was appended before Section Z by its own dispatch.

| Result | Evidence |
|---|---|
| A | one userless `hutang` 80000, `total_bill` 130000, `returned_at` verbatim, `kondisi_kembali` exact, vehicle `TERSEDIA` |
| B | fully-paid close → **hutang rows 0**, and a `LAINNYA` payment stored `method_description = "Tunai kantor"` — the body reads `methodDescription` |
| C | `GREATEST(0, …)` holds: subtotal 10000 − discount 50000 → `total_bill 0`, no hutang |
| D | the re-close RAISEs `Rental … not found or not ACTIVE`; status/charges/payments/hutang/notes unchanged |
| E | pre-existing charge + DP counted exactly once (2 charges, `total_bill` 130000, `total_paid` 70000, hutang 60000) |
| F | hutang iff Sisa > 0 across all four fixtures: `2` hutang, `0` sisa>0 without hutang, `0` sisa=0 with hutang |
| G | preview wrote nothing (counts 4/4/3/2 unchanged); 3 imported rows + 1 hand-entered; **AC-6 parity `match=1` at `total_bill` 390000**; 4 vehicles `DISEWA`; post-import counts +4 rentals / +2 payments |
| Z | sweep all zero, `TEST_V102` tagged rows 0, helpers 0 |

| Section | What it proves |
|---|---|
| A | Close with Sisa > 0: `COMPLETED`, `returned_at` = the typed time, `kondisi_kembali` = the typed object, one charge + one payment, `total_bill = 120000 + 25000 − 15000`, one userless `hutang` (80000), vehicle back `TERSEDIA` |
| B | Fully paid close → zero `hutang`; a `LAINNYA` payment proves the body reads `methodDescription`, not `description` |
| C | `GREATEST(0, …)`: subtotal 10000 − discount 50000 stores 0, not −40000, and creates no `hutang` |
| D | A second close RAISEs `Rental … not found or not ACTIVE` and mutates nothing (BR-10, server half) |
| E | Pre-existing charge 20000 + DP 30000 counted exactly once at close (`total_bill` 130000, paid 70000, `hutang` 60000); while ACTIVE, `v_rentals.total_bill` ignored the charge — why the page must not seed from it |
| F | Hutang iff Sisa > 0 across all four fixtures; the `v_rentals` read path shows what the preview promised |
| G | **Import section (PRD-11).** G1 counts before the save loop (the preview leaves them untouched — the live half of AC-3); G2 hand-enters the "Buat sewa" reference; G3 three import rows → three `rpc_create_rental` calls; G4 imported row 1 `total_bill` = the hand-entered reference (AC-6); G5 the RPC's vehicle side effect; G6 post-import counts, then the imported rows are deleted |
| Z | Fixtures swept to zero, `_testv102_*` helpers dropped and confirmed absent |
