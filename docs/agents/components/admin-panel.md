# Component — Admin panel (`apps/lavender-admin/`)

Read this **instead of** `mobile-ops.md` when the brief's first line is `component: admin-panel`.

## Read order

1. `apps/lavender-admin/AGENTS.md` — Laravel Boost's generated guidelines (147 lines).
2. `apps/lavender-admin/.agents/skills/filament-development/SKILL.md`
3. `apps/lavender-admin/.agents/skills/laravel-best-practices/SKILL.md`
4. `apps/lavender-admin/.agents/skills/testing-best-practices/SKILL.md`
5. `docs/agents/components/admin-panel.md` (this file).

Boost's **MCP tools are not available** to a subagent unless the session's working directory is
`apps/lavender-admin` (its `opencode.json` is not read from the repo root). Its **skills are not OpenCode
skills** — `.agents/skills/` is not a skill path. Read them as files, exactly as listed.

## Hard rules — not negotiable, decided 2026-12-08

| Rule | Why |
|---|---|
| Panel is an **HTTP client** to Supabase: GoTrue login → JWT → PostgREST. Never a Postgres connection | one enforcement point stays in the DB |
| **DB owns a computation → RPC. Otherwise → PostgREST table write under the existing `ops\|admin` RLS policies** (D-18, amended from v0's "always RPC") | §6 money rules stay inside the RPC bodies; a write the DB does not compute has no RPC to reuse |
| Never write `rentals`, or a payment on a COMPLETED rental, by table call | those need `rpc_create_rental` / `rpc_update_payment` / `recompute_rental_hutang`; a raw insert skips them |
| `SUPABASE_SERVICE_ROLE_KEY` is forbidden anywhere | it bypasses RLS **and** the RPC auth gates |
| Laravel's `database/migrations` never touches `public`. sqlite stays Laravel's own store | two migration systems over one DB is drift |
| No Supabase migration is created from this app — the repo-root `supabase/` owns the schema | decided 2026-12-08; a future backend owns both platforms' writes |
| Filament: custom `Page` + `Table::records()` with action forms. No Eloquent `save()` against Supabase | a resource edit page is a direct table write wearing a UI |
| Local dev only (no hosting/deploy) | Farrel's scope call |

Source of every rule above: `docs/reports/admin-panel-v0.md` (D-1…D-12) and `admin-panel-v1.md` (D-18…D-24).

## PostgREST facts already verified against the live DB

Headers on every request: `apikey: <anon key>` **and** `Authorization: Bearer <access token>`.
Non-2xx body is `{code,message,details,hint}` — surface `message`; the RPCs raise `unauthorized` for the
`ops` tier.

- `rpc_update_rental` and `rpc_update_payment` take the second argument named literally **`patch`**, not
  `p_patch`.
- Delete RPCs take `p_<entity>_id` (`p_rental_id`, `p_hutang_id`, `p_user_id`, `p_vehicle_id`).
- Six of the seven write RPCs return `VOID`; `rpc_close_rental` returns `jsonb`
  `{rentalId, hutangId}`, which the panel's `rpc()` discards — for all seven, any 2xx is success.
- `rpc_get_dashboard_summary` takes `{}`.
- Full path/body list: `docs/reports/admin-panel-v0-log.md` §① return.

## Traps specific to this component

- The four views are **owner-privileged, not `security_invoker`** — base-table RLS does not gate reads.
  `0005_views_rpcs.sql:2` and `0011_view_grants.sql:5` claim otherwise and are wrong.
- `anon` can currently read three of those views (no JWT). That is debt **#25**, deferred by Farrel —
  **do not "fix" it** as part of panel work.
- `hutang.status` is trigger-owned (`trg_fn_recompute_hutang_status` fires on payment writes only). A
  direct `hutang` UPDATE of `jumlah_awal` leaves AKTIF/LUNAS stale — the panel edits `notes` only.
- A payment INSERT on a COMPLETED rental skips `recompute_rental_hutang` (only
  `rpc_update_payment` / `rpc_delete_payment` call it). The panel offers ACTIVE rentals and AKTIF hutang
  as parents only; do not widen that without `rpc_create_payment`.
- Nothing in the DB links `vehicles.status` to an ACTIVE rental, and `rpc_create_rental` has no stock
  check. Two panel guards, both re-evaluated at submit time: vehicle edit refuses `TERSEDIA` while an
  ACTIVE rental uses the car (D-23), and both create-rental / create-payment `Select`s carry live-fetched
  options so Filament's `Rule::in` rejects a stale pick (D-25). Never widen those options without
  keeping the same freshness.
- `DateTimePicker` stores the wall time an operator typed with no offset, and table columns render in
  `FilamentTimezone::get()`. Both read `config('app.timezone')`, which is `Asia/Jakarta` (D-26) — changing
  it to UTC re-introduces a silent 7h shift in every timestamp the panel writes *and* displays.
- `.env` holds real credentials. Never print them, never copy them into a file, never commit them.
- Changing any existing RPC body is a full-body rewrite — debt **#9** interim rule: name every changed
  behavioural line in the header and review by diffing old body against new.
- Replacing a view keeps its **grant** only via `CREATE OR REPLACE VIEW` (same OID, same ACL, so the
  `GRANT SELECT` from `0011_view_grants.sql:9` survives). `DROP VIEW` + `CREATE VIEW` silently loses it
  for an `authenticated` reader — and `CREATE OR REPLACE` can only **append** columns, never drop or
  reorder them.
