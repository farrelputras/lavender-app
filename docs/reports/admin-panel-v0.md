# Admin panel v0 — delivery report

**Engineering improvement, not a release.** No PRD, no release plan — `[by-Farrel]` (2026-12-08).
Detail, dispatch briefs and returns: **`docs/reports/admin-panel-v0-log.md`**.

- **Goal:** `apps/lavender-admin/` (Laravel 13 + Filament 5, scaffold only) reads and mutates the
  **live Supabase data** without breaking the §6 money invariants.
- **Lead sessions:** **`9router/free-to-paid`** — deviation from `docs/agents/lead.md`'s Fable/Opus
  requirement, accepted by Farrel `[by-Farrel]`.
- **Status:** ✅ **Phase 2 complete — 2026-12-08.** Plan approved `[by-Farrel]`. **G-1, G-2, G-3 all PASS.**
  The panel logs in against GoTrue, reads six views, and mutates only through the seven existing RPCs —
  proven on the live DB, not under mocks. Remaining gaps are named, not hidden: see **Open items**.
  Test record: `docs/reports/admin-panel-v0-tests.md`.
- **Not a release:** no PRD, no version, no OTA, no Mom-facing acceptance. Local dev only.

## Decisions

| D-n | Call | By |
|---|---|---|
| D-1 | Panel is an **HTTP client** to Supabase (GoTrue login → JWT → PostgREST `rpc()`), never a Postgres client | `[by-agent]` |
| D-2 | Laravel's `database/migrations` never touches `public`; sqlite stays Laravel's own store (session/cache/queue) | `[by-agent]` |
| D-3 | `service_role` key is forbidden anywhere in the panel — it bypasses RLS **and** the RPC auth gates | `[by-agent]` |
| D-4 | Every write goes through an existing RPC. §6 is never reimplemented in PHP | `[by-agent]` |
| D-5 | Scope v0 = read 4 views + `rpc_get_dashboard_summary`; write 7 existing RPCs. **No** create/update vehicle or user (no RPC exists) | `[by-agent]` |
| D-6 | No PRD, no release — engineering improvement | `[by-Farrel]` |
| D-7 | Local development only (no hosting/deploy) | `[by-Farrel]` |
| D-8 | Reuse the existing Supabase account for panel login | `[by-Farrel]` |
| D-9 | Model routing deviation accepted (`9router/free-to-paid`) | `[by-Farrel]` |
| D-10 | Filament: read-only list pages + `requiresConfirmation` actions. No Eloquent `save()` against Supabase | `[by-agent]` |
| D-11 | Read access to the four views comes from **view-owner privileges** (not `security_invoker`), not from a policy — recorded so nobody later assumes base-table RLS is protecting them | `[by-agent]` |
| D-12 | The `anon` view exposure is **deferred**, not dismissed — filed as debt #25; the panel proceeds | `[by-Farrel]` |
| D-13 | Developers take a required `component: admin-panel` / `component: mobile-ops` brief line, resolved through `docs/agents/components/`. Document discipline, not harness enforcement | `[by-Farrel]` |
| D-14 | Custom Filament `Page` + `Table::records()`, not a `Resource` — a Resource needs an Eloquent model, which would reintroduce the DB-backed table D-2 forbids | `[by-agent]` |
| D-15 | Two extra read dependencies beyond the brief's four views: `v_hutang` and `v_rental_list` (rows have no stable identity without them). `v_hutang` was not named in the brief | `[by-agent]` |
| D-16 | Token refresh lives in the user provider's `retrieveById()`, not middleware — middleware runs outside `Authenticate`, so it fired for guests too | `[by-agent]` |
| D-17 | No pagination and no dashboard page in v0. Lists are 10/15/30/1 rows live; `rpc_get_dashboard_summary` proven callable but unused | `[by-agent]` |

## Gates

| Gate | Condition | State |
|---|---|---|
| G-1 | Real `admin` JWT can `SELECT` the 4 views and `EXECUTE` the 7 RPCs | ✅ **PASS** 2026-12-08 — `docs/verification/admin-panel-v0-access.sql` |
| G-2 | Zero direct table writes, zero `service_role` in panel code | ✅ **PASS** — 0 `DB::`/`->insert`/`->update`/`->delete` in `app/`; 0 `service_role`; all four `/rest/v1`+`/auth/v1` hits inside `SupabaseClient.php`; 0 direct `.env` reads |
| G-3 | §6 intact through the panel: BR-6 (`notes` edit leaves `tarif`), `COMPLETED` money frozen, auto-hutang still only from `rpc_close_rental` | ✅ **PASS** — `tarif`/`subtotal_sewa`/`total_bill` byte-identical across a `notes` edit on an ACTIVE **and** a COMPLETED fixture; auto-hutang appears only in `rpc_close_rental` |

## Open items for Farrel

1. ~~Add Supabase keys to `apps/lavender-admin/.env`~~ — done 2026-12-08 `[by-Farrel]`.
2. ~~Confirm the login account's role~~ — confirmed `admin` `[by-Farrel]`.
3. ~~Decide on the `anon` read exposure~~ — **deferred** `[by-Farrel]` 2026-12-08; filed as debt **#25**
   (`docs/debt/25-anon-reads-views.md`) with the one-line `REVOKE` fix, the rollback, and the single open
   question (does the app read these views before login?). Not fixed in this work; not dismissed.
4. **`.env.example` needs three placeholders and nobody can write it but you.** Both the developer and
   Lead are denied `edit` on `**/.env*` by the global permission rule. Add `SUPABASE_URL`,
   `SUPABASE_ANON_KEY`, `SUPABASE_ADMIN_EMAIL` (empty or placeholder values) to
   `apps/lavender-admin/.env.example`, or a fresh clone cannot boot the panel login at all.
5. ~~Decide whether `apps/lavender-admin/storage/framework/probe*.php` leftovers matter~~ — deleted by the
   developer; `git status` shows only intended files.
6. **`SUPABASE_ADMIN_PASSWORD` in `.env` is read by no code.** The login form prefills the *email* from
   config and takes the password from the human. Either delete the key or give it a purpose — an unused
   credential lying in an env file is a liability with no upside.
7. **`connectTimeout(3)` flaked twice** (`cURL 28` at ~3.5 s) from this network. It is a local tool, not a
   user-facing app — raise it rather than accept intermittent red.

## Known gaps — proven absent, deliberately not closed

| Gap | Why it stays open |
|---|---|
| Soft vs hard delete is indistinguishable through the views | Panel reads views only (D-1); proving `deleted_at` needs a verification SQL script |
| `rpc_update_payment` / `rpc_delete_payment` on a **COMPLETED** rental | Not exercised live; the DB-side admin-only branch is proven by ①, the panel path is not |
| A live `ops` session through the panel | No `ops` credential exists in the panel env, and inventing one was forbidden |
| `rpc_admin_delete_user` / `_vehicle` through the panel UI | ① proved both callable on swept fixtures; creating a user/vehicle fixture needs a write path that does not exist |
| `v_rentals_due_today` lists a real TERLAMBAT row | The view is empty live; the page is proven to render, not to list |
