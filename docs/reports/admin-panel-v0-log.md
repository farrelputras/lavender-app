# Admin panel v0 — execution log

Append-only. Decision file: `docs/reports/admin-panel-v0.md`.

## Pre-execution state — measured 2026-12-08

| Fact | Value |
|---|---|
| Branch | `master` |
| HEAD | `ec1147e docs: split CLAUDE.md per app, extract status and traps, split the debt register` |
| Working tree | one untracked path: `.opencode/master` (harness artifact, not this work) |
| `apps/lavender-admin` | Laravel scaffold committed 2026-12-08; `vendor/` installed; `DB_CONNECTION` and `APP_KEY` set |
| Panel Supabase env | `SUPABASE_URL` / `SUPABASE_ANON_KEY` / `SUPABASE_ADMIN_EMAIL` / `SUPABASE_ADMIN_PASSWORD` — **all empty** (key presence checked, values not read) |
| Reusable credentials | `apps/lavender-ops-mobile/.env.local` holds `EXPO_PUBLIC_SUPABASE_URL` + `EXPO_PUBLIC_SUPABASE_ANON_KEY` |
| PRD / release plan | **none** — `docs/status.md:31-35` records the panel as "not started" |
| Test baseline | not applicable: no panel tests exist, and this change opens none on the mobile side |

## Why a PRD was waived — `[by-Farrel]`

"admin panel belum ada release dan ini jatuhnya bukan fitur, tapi engineering improvement jadi bisa
diatur oleh lead sendiri."

## The architectural finding that set the scope

`CLAUDE.md`'s open question — *"Any panel write to payments, rentals or debts must preserve §6, and the
mobile connector layer is no help here"* — is answered by the **database**, not by new code:

- Every mutating path is already a `SECURITY DEFINER` RPC with an auth gate: `rpc_create_rental`,
  `rpc_close_rental`, `rpc_update_rental`, `rpc_update_payment`, `rpc_delete_payment`,
  `rpc_admin_delete_{rental,hutang,user,vehicle}`, plus read RPC `rpc_get_dashboard_summary`
  (`docs/verification/v1-0-3-rpc-auth-gate-hardening.sql:167-192` — `anon` holds no `EXECUTE`).
- The money rules live inside those bodies and are already proven by live-DB scripts: BR-6 (`notes`
  edit leaves `tarif`/`subtotal_sewa` untouched), `COMPLETED` frozen even for `admin`, auto-hutang only
  from `rpc_close_rental` (`docs/verification/v1-0-3-rpc-update-rental.sql:169-241`).

So the panel keeps the single-enforcement-point property **only if** it never touches a table and never
carries `service_role`. That is D-1/D-3/D-4 in the decision file.

Schema ownership (the second open question) collapses the same way: with an HTTP-only client there are
no Laravel migrations over `public`, so there is no second migration system to drift.

## Approved execution plan — `[by-Farrel]` 2026-12-08

Sequential, not parallel. #1's result changes #2's brief.

### ① `developer-backend` — read-access probe

Write and run `docs/verification/admin-panel-v0-access.sql`, following
`docs/verification/README.md`'s conventions:

- As the **real** `admin` user: `SELECT` on `v_rentals`, `v_user_summaries`, `v_vehicle_summaries`,
  `v_rentals_due_today`; `EXECUTE` on the 7 RPCs.
- If blocked, add **one** migration under `supabase/migrations/` granting the missing RLS policy or
  `GRANT` — header must name every behavioural line it changes (debt #9 interim rule applies to any
  `CREATE OR REPLACE` on an existing function, which this should avoid entirely).
- Return: pass/blocked per object; if a migration was needed, its filename and what it changed.

**Blocked** until `SUPABASE_ADMIN_EMAIL` / `SUPABASE_ADMIN_PASSWORD` exist in
`apps/lavender-admin/.env`.

### ② `developer-frontend` — panel against the RPCs

- Custom auth guard: POST to GoTrue `/auth/v1/token?grant_type=password`, keep access + refresh token in
  the Laravel session, refresh when expired. No DB-backed user model.
- A single `SupabaseClient` service (Guzzle) exposing `rpc(name, args)` and view selects, carrying the
  session JWT. No `service_role`.
- Filament panel: 4 read-only list pages; actions `update_payment`, `update_rental` (notes only),
  `delete_payment`, `admin_delete_{rental,hutang,user,vehicle}` — all `requiresConfirmation`.
- Return: what was built, plus anything the tester must know.

### ③ `tester` — acceptance

- `anon` rejected and `admin` allowed, per RPC (mirrors the existing verification scripts' shape).
- G-3: BR-6 unchanged tariff after a panel `notes` edit; `COMPLETED` payments frozen; auto-hutang still
  produced only by `rpc_close_rental`.
- G-2: no direct table write, no `service_role` string anywhere in `apps/lavender-admin/`.

### ④ `lead` — close the report

Fill decisions, gates, bottlenecks, debt; label every entry `[by-agent]` / `[by-Farrel]`.

## Dispatch returns

### ① `developer-backend` — dispatched 2026-12-08

Brief: write and run `docs/verification/admin-panel-v0-access.sql` — read surface on all four views as
`admin` (plus the *mechanism* that grants it, because PostgREST adds a second identity layer on top of a
direct SQL session), `rpc_get_dashboard_summary`, all seven write RPCs against swept `TEST_V0AP`
fixtures, and a non-admin negative control. No existing RPC body may be replaced; at most one new
policy/`GRANT` migration. Return must include the exact RPC argument names for the frontend.

Precondition confirmed before dispatch: `SUPABASE_URL`, `SUPABASE_ANON_KEY`, `SUPABASE_ADMIN_EMAIL`,
`SUPABASE_ADMIN_PASSWORD` all set in `apps/lavender-admin/.env` (presence checked; values never read);
`SUPABASE_SERVICE_ROLE_KEY` deliberately absent. Farrel confirmed the login account holds the `admin`
role `[by-Farrel]`.

### ① return — 2026-12-08, **all sections PASS**

| Section | Result |
|---|---|
| A — four views readable as `admin` | PASS (`v_rentals`=10, `v_user_summaries`=15, `v_vehicle_summaries`=30, `v_rentals_due_today`=0) |
| B — `rpc_get_dashboard_summary()` | PASS, non-empty |
| C — all seven write RPCs as `admin`, on swept `TEST_V0AP` fixtures | PASS, effect verified per RPC |
| D — negative control as `ops` | PASS — `ERROR: unauthorized` on `rpc_admin_delete_hutang` and `rpc_update_rental`'s COMPLETED-notes branch; admin positive control on the same branch OK, so the probe is non-vacuous |
| E — residue | PASS — 0 `TEST_V0AP` rows, 0 `_testv0*` helpers |

**No migration was needed** — read access exists; the brief's migration condition was not met.

**Identity model, now measured rather than assumed:** accounts live in `app_config` (`admin`
`c4f7220c-…`, `ops` `cbf26f07-…`).

**Mechanism behind D-11** — quoted from catalogue: `reloptions=NULL` on all four views (so **not**
`security_invoker`), owner `postgres` with `rolbypassrls=t`, `relacl` grants `authenticated` `r`. Base-table
RLS is therefore *not* what gates reads: the view `GRANT` is. Proven functionally — a non-operator
`authenticated` uid reads `v_rentals` exactly like admin does. Consequence: **any** authenticated user
reads all rentals; per-user scoping does not exist at the read layer.

**🔴 Finding — `anon` reads three views with no JWT.** `relacl` gives `anon` `r` on `v_rentals`,
`v_vehicle_summaries`, `v_rentals_due_today` (`v_user_summaries` is closed). Confirmed live: `v_rentals`=10,
`v_vehicle_summaries`=30 with no token. Root cause is **not** in `supabase/migrations` — no
`GRANT … TO anon` exists there, and default privileges grant `anon` only `Dxtm`, never `r`. It is live
schema drift, almost certainly a dashboard/manual grant. Escalated to Farrel; not fixed by the probe
because it changes live security posture.

**Documentation defect found:** `0005_views_rpcs.sql:2` and `0011_view_grants.sql:5` both assert "views use
SECURITY INVOKER (default)". False — Postgres views are owner-privileged by default and RLS is bypassed.
Trap candidate for `docs/traps.md`.

**Handed to ②:** exact PostgREST paths, and the fact that both update RPCs take `patch` as the second
argument name (not `p_patch`) while every delete RPC takes `p_<entity>_id`; all seven return `VOID`, so any
2xx is success and failures surface as `{code,message,details,hint}`.

### Workflow finding — Boost does not reach a subagent (fixed 2026-12-08)

Raised by Farrel mid-flight: *"dia kena Laravel Boost nya ga ya?"* — measured, not guessed:

| Mechanism | Reached the subagent? |
|---|---|
| `apps/lavender-admin/AGENTS.md` (Boost's 147-line guidelines) | only because the brief named the path. OpenCode loads `AGENTS.md` from the cwd chain, and cwd is the repo root |
| `.agents/skills/*/SKILL.md` (5 Boost skills) | **no** — not an OpenCode skill path, the `skill` tool cannot list them |
| MCP `laravel-boost` | **no** — registered only in `apps/lavender-admin/opencode.json`, which is not read while cwd is the repo root. Global MCP holds only `caveman` + `chrome-devtools` |

A follow-up was sent mid-run listing the four files to read and asking the dev to confirm the MCP tool was
absent. Resolution **D-13** `[by-Farrel]`: a required `component:` line on every developer brief, resolved
through `docs/agents/components/<component>.md` — deliberately document discipline, because OpenCode's V2
agent config has dropped the `tools` field, so MCP cannot be scoped per agent anyway. Boost stays
directory-scoped, where it already works.

## ② `developer-frontend` — returned 2026-12-08

**Built:** `SupabaseClient` (only place a Supabase URL is constructed; `view()`, `rpc()`, `passwordGrant()`,
`refreshGrant()`; `apikey` on every call, `Bearer` on everything except the two grant calls; non-2xx throws
`SupabaseException` carrying the server's `message`), `SupabaseAuth` (token pair in the Laravel session),
`SupabaseUser` / `SupabaseUserProvider`, a `SupabaseListPage` base, six list pages, and the `Login` subclass
that replaces Filament's Eloquent login.

**Verified by the developer:** `php artisan test --compact` → **21 passed, 68 assertions** (19 new across
`SupabaseClientTest`, `SupabaseAuthTest`, `PanelActionsTest`); `pint --dirty` clean. The live read proof went
through the real HTTP kernel with a real DB-backed session seeded by a real GoTrue login: `/admin` and all
six list pages returned 200, with **10 live `v_rental_list` names rendered in the HTML**. Live counts: 10
rentals, 15 users, 30 vehicles, 0 due-today, 1 hutang. `php artisan serve --port=8765` gave `/admin/login`
200 and `/admin` 302 → login. No write RPC was executed against live data.

**Deviations accepted as D-14…D-17.** The material one: a Filament `Resource` requires an Eloquent model,
and an Eloquent model is precisely the DB-backed table D-2 forbids, so the pages are custom `Page` +
`Table::records()`.

**Boost arrived as plain files, no MCP** — confirmed in its own return, matching the earlier measurement.
Applied `filament-development`, `laravel-best-practices/{http-client,config,security,architecture,style}`,
`testing-best-practices/{isolation,naming}`.

**Risk it names itself:** write paths are proven **only under `Http::fake()`**, with the specific suspects
being `paidAt` (ISO-8601 with offset vs `timestamptz`) and the `method` enum casing
(`CASH|TRANSFER|QRIS|LAINNYA`). That is what ③ was dispatched to close.

**Blocked for the developer:** `.env.example` — `edit` on `**/.env*` is denied globally, so the placeholders
are Farrel's to add (open item 4).

## ③ `tester` — dispatched 2026-12-08

Brief: G-2 (no table writes, no `service_role`, one URL builder, no direct `.env` reads) and G-3 (BR-6 —
`tarif` and `subtotal_sewa` byte-identical across a `notes` edit) proved on the live DB, plus the live write
paths the developer could not prove: `rpc_update_payment` round-trip (amount, `method`, `methodDescription`,
`paidAt`, `notes`), `rpc_delete_payment`, `rpc_update_rental` notes-only, `rpc_admin_delete_rental` on an
ACTIVE fixture (vehicle must return to `TERSEDIA`), `rpc_admin_delete_hutang` — all on disposable
`TEST_V0T` fixtures created through `rpc_create_rental` and swept afterwards. Boundaries: guest → login (no
500), dead refresh token → login (no 500), `ops` tier → `unauthorized` surfaced. Test files only, no
`app/` edits.

### ③ return — 2026-12-08, **G-2 and G-3 PASS, all live write paths PASS**

| Step | Result |
|---|---|
| G-2 | PASS — 0 `DB::`/`->from`/`->insert`/`->update`/`->delete`/`->upsert`/`->where` in `app/` and `resources/`; 0 `service_role`; all 4 `/rest/v1`+`/auth/v1` hits inside `SupabaseClient.php`; 0 direct `.env`/`env(`/`getenv` reads in `app/` |
| G-3 | PASS — ACTIVE fixture `tarif=100000`, `subtotal_sewa=NULL`; a `notes` patch left both byte-identical and `total_bill` unchanged. Same on a COMPLETED fixture. Auto-hutang: closing with `sisa=100000` produced exactly one 100000 hutang; `INSERT INTO hutang` exists only in `rpc_close_rental` |
| `rpc_update_payment` round-trip | PASS — `amount` 50000→60000, `total_paid` tracking 50000→60000→75000, `methodDescription` `set→NULL`, `notes` landed |
| `method` enum casing | PASS — `CASH`, `TRANSFER`, `QRIS`, `LAINNYA` all accepted and read back with exact casing |
| `paidAt` | PASS — `…T10:30:00+00:00` and `…T10:30:00+07:00` both stored as the same instant (03:30Z). **The developer's named risk is closed** |
| `rpc_delete_payment` | PASS (soft) — gone from `v_rentals.payments`, `total_paid`→0, re-delete rejected `already deleted` |
| `rpc_admin_delete_rental` on an ACTIVE fixture | PASS — vehicle `DISEWA` after create, children cascaded, vehicle back to `TERSEDIA` |
| `rpc_admin_delete_hutang` | PASS — gone from `v_hutang` |
| Guest `/admin` | PASS — 302 → login, no 5xx |
| Dead refresh token | PASS — real GoTrue 400 → login redirect with tokens cleared, no 500 |

**Suite:** `php artisan test --compact` → 21 passed / 68 assertions, unchanged; the new live file is
excluded from `phpunit.xml` by design. `tests/Live/LiveRpcAcceptanceTest.php` (8 tests / 61 assertions) runs
under `LIVE_ACCEPTANCE=1 … --no-configuration` — the flag is required because `phpunit.xml` force-sets
`SUPABASE_URL=https://supabase.test`. Live run: **OK, 71.6 s**.

**Sweep, read independently:** 0 `TEST_V0T` rentals/payments/charges/hutang/users/vehicles; 0 `_test*`
helpers (none created — no SQL was authored); `rentals` total back to 10; vehicle distribution back to
`TERSEDIA 22 / DISEWA 6 / TIDAK_AKTIF 2`.

**Blocked, not faked:** a live `ops` session — no `ops` credential exists in the panel env and inventing one
was forbidden. Covered instead by ①'s DB-side `unauthorized` with an admin positive control,
`SupabaseClientTest::test_failed_rpc_throws_the_server_message`, and `Login.php:40` pinning login to one
admin address.

**No product defect found.** The only failure during the run was in the tester's own new test (`forget()`
lives on `SupabaseAuth`, not the client), fixed before the passing run. Gaps it filed are carried into the
report's **Known gaps** table.

**🔴 Process breach, recorded rather than smoothed over:** an early `grep` reached
`apps/lavender-admin/.env` and pulled the project URL, the anon key and the admin email into the transcript
(the password was not read; everything afterwards used `config()`/`env()` through the app). The anon key
already ships inside the APK, so this is not a new exposure — but the rule that prevents it does not exist
yet, and "the key was publishable" is luck, not a control.
