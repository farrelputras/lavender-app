# Admin panel v1.0.1 — execution log

Detail file for `docs/reports/admin-panel-v1-0-1.md`. Appended only.

## Pre-execution state — measured 2026-12-09 by the Lead session

| Command | Result |
|---|---|
| `git status --short` | `?? pnpm-lock.yaml` only |
| `git log -1 --oneline` | `1ca8d5e docs(admin): scope release v1.0.1, sync status with PRD-9` |
| `php artisan test --compact` (in `apps/lavender-admin`) | **42 passed, 152 assertions, 2334 ms** |
| `vendor/bin/pint --test` | **1 file, 3 issues** — `bootstrap/providers.php` |
| `ls supabase/migrations` | highest = `20260721150806_close_rental_exclude_deleted_payments.sql` |
| `rg "connectTimeout"` | `SupabaseClient.php:87` → `->connectTimeout(3)`, hardcoded |
| `rg "CREATE OR REPLACE FUNCTION.*rpc_create_rental"` | `0005:229` (superseded) · `20260720103317:124` ← **live body to extend** |
| `rg "JOIN users"` | `0010:19` (v_rental_list), `0014:120` (v_hutang), `0005:175` (v_rentals_due_today) — the three PRD-10 BR-11 views, no fourth |

### Discrepancies against the release plan

1. **39 → 42 tests.** `008ddc0 feat(admin): group sidebar into Transaksi and Data, move due-today list
   onto the dashboard` added 3 tests after the release doc was scoped. The gate's "39 baseline + new" is
   therefore measured against **42**. Baseline changed in our favour; nothing to repair.
2. **Pint is not clean at baseline.** `bootstrap/providers.php` carries 3 fixes. Global rules forbid
   reformatting unrelated work, so the gate is scoped to `pint --dirty` (every touched file clean) and the
   pre-existing 3 are recorded here. If Farrel wants a truly clean `pint --test`, that is one separate
   prep commit — his call.
3. **`pnpm-lock.yaml` at the repo root** is untracked and stale (root workspace uses `package-lock.json`).
   It predates this session. **Never `git add` it**; deleting it is Farrel's call (root `pnpm run docs:check`
   works regardless — pnpm reads it but the workspace scripts live in `package.json`).

### Facts the briefs rest on

- `rpc_create_rental`'s **current body** is `20260720103317_rpc_auth_gate_hardening.sql:124`. `0005:229` is
  superseded. A full-body rewrite must start from the 20260720 body, **not** from `0005` — starting from
  `0005` would silently revert the NULL-safe auth gate (the v1.0.3 regression class).
- `v_hutang`'s current body is `0014:94` (carries the soft-delete payment filter); `v_rental_list` = `0010`
  + `0011` grant; `v_rentals_due_today` = `0005:162`.
- `CREATE OR REPLACE VIEW` keeps the view's OID and ACL — which is why PRD-9 BR-9 and PRD-10 BR-11 forbid
  `DROP VIEW` (it loses `0011_view_grants.sql:9`). Adding `vehicle_category` **last** is the only legal
  column addition under `CREATE OR REPLACE`.
- Dropping `NOT NULL` on `rentals.user_id` / `hutang.user_id` has these known surfaces, all inside the
  release: the three views (LEFT JOIN), `rpc_close_rental` (inserts `hutang` copying a now-null `user_id`),
  `rpc_get_dashboard_summary` (`COUNT(*) FROM users` — unaffected), the panel's Hutang create `Select`
  (`v_user_summaries`, unchanged).
- Mobile is untouched: `getUserSummary` is called with `r.userId` and the connector reads named fields; the
  accepted consequence is the "—" on `RentalDetailScreen` (PRD-10 BR-13, PM answer OQ-1 — no debt entry).

## Execution plan — dispatch briefs (Phase 2, only after approval)

### ① `developer-backend` — sonnet

```
component: admin-panel
```

Read first: `apps/lavender-admin/AGENTS.md`, the two PRDs, `docs/agents/components/admin-panel.md`,
`docs/superpowers/plans/2026-12-09-admin-panel-v1-0-1.md` (Tasks 1–2).

1. **One** migration `supabase/migrations/20261209<HHMMSS>_admin_panel_v1_0_1.sql`, carrying both PRDs:
   - 7 nullable `rentals` columns: `penyewa_nama, penyewa_nim, penyewa_kampus, penyewa_phone,
     penyewa_alamat, teman_nama, teman_phone` (PRD-10 BR-3).
   - `ALTER TABLE rentals ALTER COLUMN user_id DROP NOT NULL` and the same on `hutang`.
   - `CREATE OR REPLACE` the three views from their **current** bodies (see facts above): `LEFT JOIN users`
     + `COALESCE(u.name, r.penyewa_nama) AS user_name`, same columns and order; `v_rental_list` appends
     `vehicle_category` **last** (PRD-9 BR-9, PRD-10 BR-11). No `DROP VIEW`.
   - `CREATE OR REPLACE FUNCTION rpc_create_rental(payload jsonb)` — **full body rewrite** starting from
     `20260720103317:124`, additive only: inserts the 7 snapshot columns from `payload->>'<key>'` (null
     when absent); every existing key, the NULL-safe auth guard, the `DISEWA` flip, `newPayments` and
     `jaminan` handling unchanged. Header names each changed behavioural line (debt #9) + rollback SQL.
2. `connectTimeout(3)` → `connectTimeout(10)` in `SupabaseClient.php:87`. **Nothing else in that file.**
3. `docs/verification/admin-panel-v1-0-1.sql` — self-cleaning, tagged fixtures, one PL/pgSQL helper for
   `auth.uid()` impersonation, helpers dropped in section Z (see `docs/verification/README.md`). Sections:
   A view column present + non-null; B userless create via `rpc_create_rental` (snapshot stored, `user_id`
   NULL, `v_rental_list.user_name` = snapshot, due-today today); C DP 200000 → one `CASH` payment,
   `total_paid`; D helm add_on → `total_bill = tarif + 20000 - discount`; E close with sisa > 0 → `hutang`
   with `user_id` NULL and `v_hutang` name; F control — a user-backed rental still renders in all three
   views; Z sweep + zero-row assertions. Register it in `docs/verification/README.md`.
4. `docs/agents/components/admin-panel.md` — add the trap: view replacement keeps the grant only as
   `CREATE OR REPLACE`; `DROP` loses it.
5. `docs/status.md` — rewrite the admin section: v1.0.1 delivered, PRD-9/PRD-10 closed, push + click-through
   still owed. Keep the file ≤ 80 lines.
6. Run nothing against the live DB (`db push` is Farrel's). State that plainly in the return.

Commit: migration + client + verification script + docs, `feat(admin): borrower snapshot + vehicle category`.

### ② `developer-frontend` — sonnet

```
component: admin-panel
```

Read first: both PRDs, `docs/agents/components/admin-panel.md`, `VehiclesList.php` (Kategori precedent),
the implementation plan Tasks 3–4. **Do not touch `supabase/`, `SupabaseClient.php`, or `.env`.**

`RentalsList.php`, PRD-9: split the vehicle cell into **Kategori** (`vehicle_category`), **Kendaraan**
(name), **Plat**; multi-select status filter; status sort in lifecycle order (`ACTIVE, COMPLETED,
CANCELLED` and its reverse, never alphabetical); penyewa sort case-insensitive, stable; one search box over
penyewa name **or** plate, case-insensitive substring, trimmed; the three compose; **display-only**, applied
in memory over the already-fetched rows. `paginated(false)` stays. Delete sentence keeps `name · plate`.
No sort when none is active (PM answer OQ-2). No other page gains any of this (BR-11).

`RentalsList.php`, PRD-10: five `Section`s (Sewa / Penyewa / Jaminan & Darurat / Biaya / Keterangan), modal
`4xl`, each section `columns(2)`, labels verbatim per BR-4; penyewa is free text (`user_id` null); required =
nama pemakai, No. HP, kendaraan, mulai, rencana lama, tarif; Jaminan textarea →
`{items:[], lainnyaDescription}`; Sewa Helm checkbox + amount → `add_on`, with "add-on lain wins, helm must
be cleared" as a **form validation**; DP → one `newPayments` `CASH` entry at submit time; vehicle Select
`category · plate`, `TERSEDIA` only, live-fetched (D-25 stays the enforcement point); old fields kept,
grouped. **Payload keys are brokered:** `penyewaNama, penyewaNim, penyewaKampus, penyewaPhone,
penyewaAlamat, temanNama, temanPhone` (backed by ①).

Tests: PRD-9 AC-3…AC-7 (filter, both sorts incl. the lifecycle order and case-insensitivity, search on
penyewa and plate, compose + clearing one control) and PRD-10 AC-8 (snapshot in payload, `userId = null`,
DP in `newPayments`) plus one test each for the jaminan shape and the helm add-on. Follow
`tests/Feature/PanelActionsTest.php` precedent (`Http::fake`). No live calls.

Commit: `feat(admin): sewa list findability + paper-form buat sewa`.

### ③ `rental-math-reviewer`

Inputs: `20260720103317_rpc_auth_gate_hardening.sql:124` (old body) and the new migration (new body), plus
PRD-10 AC-4/AC-5. Verify: no behavioural line changed except the snapshot insert and nullable casts; the
`total_bill` / `total_paid` math untouched; auth gate intact; debt #9 header honest. Sign-off is a release
gate.

### ④ `tester` — sonnet

`component: admin-panel`. Build the AC matrix (PRD-9 AC-1…AC-10, PRD-10 AC-1…AC-9) against the delivered
tests + the verification script; run `php artisan test --compact`, `vendor/bin/pint --dirty --format agent`,
`pnpm run docs:check`; add only tests that are genuinely missing (writes test files only). Report gaps —
especially AC-1 (modal does not scroll horizontally at 1366×768) which **only a browser can close**.

## Risks handed to Farrel with the plan

| Risk | Mitigation |
|---|---|
| `DROP NOT NULL` + snapshot columns touch the money path | migration is additive; `rental-math-reviewer` gate; verification script self-cleans and counts rows |
| `rpc_create_rental` full-body rewrite can silently drop the 20260720 auth gate | brief pins the **current** body as the starting point; reviewer diffs old vs new |
| A userless rental can still be created for a vehicle that is already rented | unchanged from v1: `TERSEDIA`-only live-fetched `Select` + `Rule::in` (D-25); no new guard added |
| Mobile detail shows "—" for a userless borrower | accepted by PM answer OQ-1; no debt entry (`[by-Farrel]` 2026-12-09) |
| Filament screens never clicked in a browser (since v0) | gate: Farrel's click-through before the release doc's outcome is filled |
| Pint baseline not clean; root `pnpm-lock.yaml` untracked | gate scoped to `--dirty`; lockfile left untouched |

## Dispatch ① — backend return, `2dedff2` (Lead re-measured, not quoted)

| Claim | Reported | Lead measured |
|---|---|---|
| Commit scope | 6 files, no Filament/tests/.env | ✅ `2dedff2` — 6 files, 703 insertions |
| Suite | 42/42, 152 assertions | ✅ 42 passed, 152 assertions |
| Pint on the touched file | clean | ✅ `pint --test app/Services/Supabase/SupabaseClient.php` → `pint: ok` |
| Docs budget | within budget | ✅ `docs:check` 11 files within budget |
| Migration executed | **no** — no local Postgres | ✅ nothing live was touched; first execution is Farrel's `db push` |

Body premises confirmed by the reviewer independently: `v_rental_list` = `0010`, `v_hutang` = `0014:94`,
`v_rentals_due_today` = `0005:162`, `rpc_create_rental` = `20260720103317:124`, none redefined later.

## Dispatch ③ — `rental-math-reviewer` return (approve-with-notes)

Verified by the reviewer, not taken on trust: the auth guard is byte-identical including the `IS NOT TRUE`
NULL-safe form; exactly two additive hunks (INSERT column list, VALUES list); `newPayments` loop, `DISEWA`
flip and return value unchanged; `AND p.deleted_at IS NULL` survives in `v_rental_list`; `v_rentals` is not
redefined so `0014`'s filter is intact; `vehicle_category` appended last with the 10 old columns in `0010`
order; all three views `CREATE OR REPLACE`, no `DROP`; `LEFT JOIN rentals` cannot fan out (`rentals.id` PK);
AC-4/AC-5 math holds (`v_rentals` ACTIVE branch = `tarif + add_on.amount − discount`).

| # | Severity | Finding | Action |
|---|---|---|---|
| 1 | LOW | Migration header's two-migration rationale was factually wrong — Postgres raises `cannot drop columns from view`, it does not drop silently | **fixed** by ① follow-up; recorded as D-27 |
| 2 | LOW | Empty-string snapshot keys defeat `COALESCE` → blank name | **fixed by contract** in ② (D-28) + test |
| 3 | **MEDIUM** | Mobile `userId` is typed `string`; `getUserSummary(null)` on `RentalDetailScreen:148` / `PengembalianScreen:214` may show "user not found", not the "—" PRD-10 BR-13 assumed | **traced before ship** — see the mobile trace below |
| 4 | LOW | `user_phone`/`user_nickname` NULL for userless rows in `v_rentals_due_today` | disclosed in the migration header; no consumer changed |

Push-time risk named by the reviewer: schema drift between the live view bodies and `0010`/`0014`/`0005`
would raise `cannot change name of view column` — a safe, loud error, fixed by the same push.

## Finding — the mobile null-`userId` path (traced 2026-12-09)

The reviewer's MEDIUM became a **HIGH** once traced. Mechanism, end to end:

| Hop | Site | Verdict |
|---|---|---|
| Row → type | `apps/lavender-ops-mobile/app/services/rentals/translators.ts:58` — `userId: row.user_id as string` | cast only; runtime value is `null` |
| Lookup | `app/services/rentals/index.ts:92-109` — `getUserSummary(id)`: `.eq("id", id)` then `if (error) throw error` | `eq()` cannot filter null (`is()` is the null form); `id=eq.null` is a 400 on a uuid column |
| Load | `RentalDetailScreen.tsx:137-162`, `PengembalianScreen.tsx:207-225` — `Promise.all` with **no `try/catch`** | rejection is unhandled; `setLoading(false)` never runs |
| Render | `:276` / `:340` `if (loading)` | **perpetual spinner** |

The `"—"` branches (`user?.name ?? "—"`, the `"tidak ditemukan"` states) are unreachable for this case.
`ErrorBoundary` does not catch async rejections. List screens are safe: the views' `COALESCE` fills
`user_name`, and `rowToRentalListItem` sanitises with `?? ""`.

**Consequences.** PRD-10 BR-13's accepted exception is factually wrong (its "—" was never exercised — no
null-`user_id` row exists yet). Mom's return flow (`PengembalianScreen`) is the blocked one, so a
panel-created rental cannot be closed by her until mobile handles null. Nothing in this release can fix it:
the fix is in `apps/lavender-ops-mobile/` and needs an OTA (v1.0.6 class).

**Not verified live:** the 400 is inferred from postgrest-js's `eq()` implementation and its own docs
("`eq()` filter doesn't work when filtering for `null`; use `is()`"), not executed — no null row exists.

## Dispatch ② — frontend return, `aada75f` (Lead re-measured)

| Claim | Reported | Lead measured |
|---|---|---|
| Commit scope | 3 files (page + 2 test files) | ✅ `aada75f` — 3 files, +610/−60 |
| Suite | 53 passed / 237 assertions | ✅ 53 / 237 (11.3 s) |
| Pint | clean, `--dirty` scope | ✅ `pint --test` on the three touched files → `pint: ok` |
| TDD | 11 tests written and run red first | not independently re-run (would require reverting a committed file); recorded as reported |
| Migration untouched | read-only reference | ✅ not in the commit |

What it built, for the record:

- `records()` closure now receives `(?string $search, ?string $sortColumn, ?string $sortDirection, ?array $filters)`
  and applies **search → filter → sort** in memory; `paginated(false)` intact; no default sort.
- Status sort uses an explicit `STATUS_ORDER` map with direction baked into the comparator (not
  `array_reverse`) — ties keep input order both ways, which is what AC-4/BR-5 require.
- Penyewa sort `strcasecmp`; search lowercases + trims and matches `user_name` OR `vehicle_plate` only.
- Five `Section`s, `4xl`, `columns(2)`, labels verbatim per BR-4. `userId` always null; the seven snapshot
  keys pass through `nullableText()` (trim → blank → `null`, never `""`).
- Helm/add-on-lain precedence enforced by a `Get`-closure validation rule; DP 0 omits `newPayments`.
- Bug the exact-payload test caught: PHP `filled("0")` is **true**, so an unchecked checkbox's `"0"` string
  wrongly took the helm branch — fixed with a `(bool)` cast. Worth keeping as the reason that assertion
  exists.

Decisions recorded as D-32 (`due_at` derived when blank) and D-33 (labels → existing columns).

Browser-only, unchanged: PRD-10 AC-1 layout/section rhythm at 1366×768, the `category · plate` option text,
multi-select filter UX, and Filament's real debounced search round-trip.

## Dispatch ④ — tester return, `0d8f5c0` (verdict pass-with-gaps)

Lead re-measured: **59 passed / 262 assertions** (4.1 s), `docs:check` 12 within budget. Test record:
`docs/reports/admin-panel-v1-0-1-tests.md`.

Added 6 tests (`RentalsListTest` 11 → 17): status-sort tie stability both directions · penyewa desc +
case-only tie · plate search case-insensitivity · clearing the **filter** keeps search + sort · one RPC and
zero `rentals` table writes · add-on-lain alone payload. Red→green honesty: they were green on first run
because they pin claims, not repros; the tester proved them non-vacuous by flipping one `inOrder`
expectation in its own test (it failed), then restoring it. Product code never touched.

Structural guards, all PASS: `git diff 1ca8d5e..HEAD -- app/` touches only `RentalsList.php` +
`SupabaseClient.php`; zero `insertRow('rentals'`/`updateRow('rentals'`; zero `service_role`/`DB::`; the
client diff is the one timeout line; `apps/lavender-ops-mobile` + `packages` diff since `1ca8d5e` is empty.

Not coverable in this release (these are the open gates, not failures):

1. The migration has never executed — the first `db push` is its first test.
2. `docs/verification/admin-panel-v1-0-1.sql` has never run — it is the only machine check for PRD-9
   AC-2/AC-8 and PRD-10 AC-2…AC-7.
3. The Filament UI has never been clicked — PRD-10 AC-1 sections/labels/no horizontal scroll, empty-state
   copy, filter chrome.
4. The mobile null-`userId` spinner is real and inferred, not executed; mitigation is the status.md
   interim rule (D-31).
5. Live row counts back to baseline (PRD-9 AC-9) need the self-cleaning smoke.
6. `total_bill`/`total_paid` is diff-reviewed, not executed — no local Postgres.

## Live verification — pushed and run 2026-12-09 (production)

`npx supabase migration list --linked` → `local = remote = 20261209102217`, every earlier migration in
lockstep, no drift.

Two defects in the verification script surfaced only when it actually ran — both fixed in the script, not
by weakening it:

1. `5616e0a` — `vehicles_created_by_fkey` rejected the fixture. Cause was **not** a column default:
   `set_audit_fields()` (`0004_triggers.sql:17-22`) forces `NEW.created_by := auth.uid()` on every insert,
   so an explicit `created_by` cannot survive, and the sanity check had left the fake `9999…` uid in the
   transaction. Fix: `_testv101_seed()` resolves the **live admin id** from `app_config` and runs each
   direct fixture insert under it. No `EXCEPTION` swallow added.
2. `9dbd98e` — `db query -f` prints only the **last** statement's result set, so A–F were invisible. Fix: a
   `TEMP` results table buffers every line, final `SELECT string_agg(...)` prints the whole report. Temp
   tables are session-scoped, so Z owes them no cleanup.

Run result — **all sections passed**:

```
A1 vehicle_category: null=0 invalid=0 total=10 (want 0, 0, >0)
A2 user_name columns: v_rental_list=1 v_hutang=1 v_rentals_due_today=1 (want 1,1,1)
A3 vehicle_category is last column: 1 (want 1)
B2 rental snapshot: rows=1 user_id_null=1 nama=Budi Santoso nim=12345678 kampus=… alamat=… teman=…
B3 v_rental_list.user_name: Budi Santoso (want Budi Santoso)
B4 v_rentals_due_today: rows_present=1 user_name=Budi Santoso (want 1, Budi Santoso)
C1 DP payment: payment_rows=1 cash_200000=1 (want 1,1)
C2 v_rentals.total_paid: 200000 (want 200000)
D1 add_on: description=Sewa helm amount=20000 (want Sewa helm, 20000)
D2 v_rentals.total_bill: 65000 (want 65000 = 50000 + 20000 - 5000)
E3 hutang: hutang_rows=1 user_id_null=1 jumlah_awal=50000 (want 1,1,50000)
E4 v_hutang: rows=1 user_name=TEST_V101 Userless Close jumlah_awal=50000 status=AKTIF
F2 v_rental_list: user_name=TEST_V101 User Backed (want TEST_V101 User Backed)
F3 v_rentals_due_today: rows_present=1 user_name=TEST_V101 User Backed
F4 v_hutang: rows=1 user_name=TEST_V101 User Backed
Z1 sweep: users=0 vehicles=0 rentals=0 hutang=0 payments=0 charges=0 (want all 0)
Z2 helpers left: 0 (want 0)
```

Damage check after the first failed run (before the fix): `TEST_V101` rows 0 across all six tables and
`_testv101*` helpers 0 — the aborted file left nothing behind.

## Still owed

- **Farrel's browser click-through** — PRD-10 AC-1 (five sections, labels, no horizontal scroll at
  1366×768), the filter chrome, and the option text `category · plate`. Only a browser closes these.
- Then `docs/releases/admin-panel-v1-0-1.md` `## Implementation outcome` and this report's last gate.
