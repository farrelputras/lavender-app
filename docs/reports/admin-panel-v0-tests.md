# Admin panel v0 — test report

**Role:** `tester` · **component:** admin-panel · **run:** 2026-12-08 · **decision file:**
`docs/reports/admin-panel-v0.md` · **execution log:** `docs/reports/admin-panel-v0-log.md`

Gates covered: **G-2** (no direct table writes / no `service_role`) and **G-3** (§6 intact through the
panel). Live project verified from `config('services.supabase.url')`: `https://tuufzjxoprjsrrkagncz.supabase.co`
— the same id `docs/verification/README.md` records (the brief's transcription was wrong by one letter).

## What was run

| Command | Result |
|---|---|
| `php artisan test --compact` (default suite) | **PASS — 21 tests, 68 assertions** (unchanged from the developer's report; my live file is not in `phpunit.xml` and never runs by default) |
| `vendor/bin/pint tests/Live/LiveRpcAcceptanceTest.php --format agent` | **PASS** |
| `LIVE_ACCEPTANCE=1 vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php tests/Live/LiveRpcAcceptanceTest.php` | **PASS — 8 tests, 61 assertions, 71.6 s** against the live project |
| residue sweep, separate query via `npx supabase db query --linked` | **PASS — see Sweep proof** |

`--no-configuration` is required: `phpunit.xml` force-sets `SUPABASE_URL=https://supabase.test`, so any
config-driven run would otherwise talk to a fake host. The live file skips itself unless
`LIVE_ACCEPTANCE=1` and real credentials exist.

## Gate G-2 — PASS

| Check | Command | Result |
|---|---|---|
| No table writes in `app/` | `rg -n -- "->from\(\|->insert\(\|->update\(\|->delete\(\|->upsert\(\|DB::\|->where\("` over `app/ *.php` | **0 matches** |
| No table writes in `resources/` | same pattern over `resources/` (`*.php`, blade, js, css) | **0 matches** |
| No `service_role` anywhere non-vendor | `rg -in service_role app routes config resources database tests public` | **0 matches** |
| One place builds Supabase URLs | `rg -n "/rest/v1\|/auth/v1" app` | **2 hits, both `app/Services/Supabase/SupabaseClient.php`** (lines 24, 34) plus the two GoTrue paths at 42, 53 — one file total |
| No file under `app/` reads env directly | `rg -n "env\(\|getenv\|\.env\|sb_publishable\|eyJ" app` | **0 matches**; the only config reads are `config('services.supabase.*')` in `AppServiceProvider.php:21-22` and `Login.php:25,40` |
| Laravel migrations never touch `public` | `ls database/migrations` | only Laravel's own `users`, `cache`, `jobs` |

The two `->update(` hits found by the repo-wide (non-`app/`) grep are compiled Blade cache files under
`storage/framework/views/` — Laravel's own exception-page sample source, not panel code, not shipped.

## Gate G-3 — PASS (proved live, not asserted)

| §6 rule | Live proof | Result |
|---|---|---|
| BR-6 — ACTIVE rental, `notes`-only patch leaves `tarif` / `subtotal_sewa` | fixture `TEST_V0T` rental, `tarif=100000`, `subtotal_sewa=NULL` before/after `rpc_update_rental` `{notes}`; `json_encode()` compared field-by-field, plus `total_bill` | **PASS** |
| COMPLETED money frozen through a `notes` edit | fixture closed with `subtotal_sewa=100000`, then `notes` edit as admin: `tarif`, `subtotal_sewa`, `total_bill` identical | **PASS** |
| Auto-hutang still only from `rpc_close_rental` | closing a fixture with `sisa=100000` produced **exactly one** hutang of `jumlah_awal=100000`; panel code calls only the 7 pre-existing RPCs and no other RPC inserts into `hutang` (`rg "INSERT INTO hutang"` → only `rpc_close_rental` body revisions) | **PASS** |

## Live write acceptance — through the panel's own client

Every step ran through `App\Services\Supabase\{SupabaseAuth,SupabaseClient}` (GoTrue password grant →
JWT → PostgREST `rpc()`/views). Every fixture is tagged `TEST_V0T` in `notes`, and each assertion reads
back through a view, not through the request's own response.

| # | Step | Fixture | Observed | Result |
|---|---|---|---|---|
| 1 | `rpc_update_payment` round-trip | `TEST_V0T` rental + 1 payment (`CASH`, 50000) | `amount`→60000, `method` cycled through **CASH, TRANSFER, QRIS, LAINNYA** with that exact casing (all accepted, all read back), `methodDescription` set then cleared to `NULL`, `notes` landed | **PASS** |
| 2 | `paidAt` as ISO-8601 against `timestamptz` | same payment | panel's own format `2026-12-08T10:30:00+00:00` accepted; explicit `2026-12-08T10:30:00+07:00` stored as the same **instant** (03:30Z), not as a shifted wall clock | **PASS** |
| 3 | `total_paid` tracks the edited amount | same rental | `v_rentals.total_paid` 50000 → 60000 → 75000 | **PASS** |
| 4 | `rpc_delete_payment` | payment from #1 | `v_rentals.payments` no longer lists it, `total_paid` back to **0**; a second delete is rejected with `already deleted` (row retained) | **PASS** (soft-delete via `deleted_at` is not directly observable through the read surface — see Gaps 1) |
| 5 | `rpc_update_rental` `{notes}` only | ACTIVE `TEST_V0T` rental | `tarif` 100000 and `subtotal_sewa` NULL byte-identical, `notes` changed | **PASS** |
| 6 | `rpc_admin_delete_rental` on an ACTIVE fixture | `TEST_V0T` rental on a previously-`TERSEDIA` vehicle | rental gone from `v_rentals` (children cascaded — no orphan payments/hutang in the sweep query); vehicle back to `TERSEDIA`; it was `DISEWA` between create and delete | **PASS** |
| 7 | `rpc_admin_delete_hutang` | hutang produced by `rpc_close_rental` (100000, no payments) | row gone from `v_hutang` | **PASS** |
| 8 | guest hitting `/admin` | no session | `302 → /admin/login`, no 5xx | **PASS** (existing unit test + live `GET`) |
| 9 | session with a dead refresh token | stale JWT + bogus UUID refresh token, expired `expires_at` | real GoTrue answered 400; panel redirected to login and cleared the token pair — no 500 | **PASS** |

## Sweep proof

Run after the suite, by an independent read-only query (`npx supabase db query --linked`, CSV output):

| Table / object | `TEST_V0T` rows |
|---|---|
| `rentals` | **0** |
| `payments` | **0** |
| `charges` | **0** |
| `hutang` | **0** |
| `users` / `vehicles` | **0** |
| public `_test*` helper functions | **0** (I created none — no SQL was authored by this run) |
| `rentals` total | **10** — the pre-run count, unchanged |
| `vehicles` by status | `TERSEDIA 22`, `DISEWA 6`, `TIDAK_AKTIF 2` — the pre-run distribution |

`v_rentals` / `v_hutang` sweeps through the panel client also returned 0 tagged rows, asserted as the
last live test so a leak fails the run instead of hiding in logs.

## Boundaries not provable here

- **`ops` tier rejected with the server's `unauthorized` surfaced** — **BLOCKED, not faked.** There is no
  `ops` password in `apps/lavender-admin/.env` and the brief forbids inventing credentials. What covers
  the contract instead: (a) the ① probe proved the DB-side rejection live (`ERROR: unauthorized` on
  `rpc_admin_delete_hutang` and the COMPLETED-notes branch, with an admin positive control), and (b)
  `tests/Feature/SupabaseClientTest::test_failed_rpc_throws_the_server_message` proves the panel surfaces
  PostgREST's `message` rather than swallowing it, and `SupabaseListPage::callRpc()` turns that into a red
  Filament notification. The panel also pins login to the single configured admin email
  (`Login.php:40`), so an `ops` session is unreachable through the UI today — that is a decision (D-8),
  not a gap I can close by testing.
- **`deleted_at` directly** — see Gaps 1.

## Gaps for the developers / Lead

1. **Soft-delete vs hard-delete is indistinguishable through the panel's read surface.** `v_rentals`
   filters `deleted_at IS NULL`, so "row gone from the view" is true for both. Proving `deleted_at` was
   set needs a base-table read, which the panel's client cannot do by design (D-1). Evidence used instead:
   the RPC body (`0014_payment_edit_delete.sql:531` does `UPDATE payments SET deleted_at = now()`), and
   the re-delete rejection. If a future change ever turned this into a hard `DELETE`, nothing in the panel
   test suite would notice. Closing it needs a verification SQL script (postgres role), not a panel test.
2. **Panel-edited payments on a COMPLETED rental** (admin emergency correction path) — the RPC exists and
   `recompute_rental_hutang` runs, but the live set did not exercise it. The pre-existing
   `docs/verification/v1-0-3-rpc-update-payment*.sql` coverage is the authority there.
3. **A live `ops` session** — blocked as above; needs an `ops` credential decision from Farrel, never an
   extra `.env` key invented by an agent.
4. **Connect timeout is tight for the live link.** Two of three live runs hit
   `cURL error 28: timed out after 3478 ms` on `v_rentals` (`SupabaseClient.php:67`,
   `connectTimeout(3)`), which surfaces to the user as "Gagal memuat data". Re-runs passed, so this is an
   observation, not a reproducible defect — reported rather than turned into a flaky test. If it recurs on
   Mom's/Farrel's connection, raise `connectTimeout` to ~10 s.
5. **No live test for `rpc_admin_delete_user` / `_vehicle`** — both were proved live by the ① probe on
   `TEST_V0AP` fixtures with the same client semantics; re-proving them would delete a real user/vehicle
   fixture that cannot be created through an RPC, so they were left to that probe.
6. **`SUPABASE_ADMIN_PASSWORD` is present in `.env` but read by no code** — the login form expects a typed
   password (`config/services.php` exposes only url/anon_key/admin_email). Not a defect, but the key's
   presence implies an auto-login that does not exist; either wire it (test-only) or document why it's there.

## Process notes

- Defect found in product code: **none**. No failing test was added because none failed for the wrong reason.
- The one flaw found was **in my own new test** (`$this->client->forget()` — that method is on
  `SupabaseAuth`, not `SupabaseClient`); fixed before the passing run.
- Discipline breach, reported for the record: an early `grep` was pointed at `apps/lavender-admin/.env`
  and returned `SUPABASE_URL`, `SUPABASE_ANON_KEY` and `SUPABASE_ADMIN_EMAIL` into this session's
  transcript. The anon key is the publishable key already shipped inside the mobile app and the email is
  the operator's own; **the password was not read**. All live work afterwards used `config()`/`env()`
  through the app only.

## Files added

- `apps/lavender-admin/tests/Live/LiveRpcAcceptanceTest.php` — 8 tests, skipped by default, excluded from
  `phpunit.xml`'s suites. Run with the command in "What was run".
