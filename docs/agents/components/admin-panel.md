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
| Panel is an **HTTP client** to Supabase: GoTrue login → JWT → PostgREST `rpc()`. Never a Postgres connection | one enforcement point stays in the DB |
| Every write goes through an **existing RPC**. Never `INSERT`/`UPDATE`/`DELETE` a Supabase table | §6 money rules live inside the RPC bodies |
| `SUPABASE_SERVICE_ROLE_KEY` is forbidden anywhere | it bypasses RLS **and** the RPC auth gates |
| Laravel's `database/migrations` never touches `public`. sqlite stays Laravel's own store | two migration systems over one DB is drift |
| Filament: read-only list pages + `requiresConfirmation()` actions. No Eloquent `save()` against Supabase | a resource edit page is a direct table write wearing a UI |
| Local dev only (no hosting/deploy) | Farrel's scope call |

Source of every rule above: `docs/reports/admin-panel-v0.md` (D-1…D-12).

## PostgREST facts already verified against the live DB

Headers on every request: `apikey: <anon key>` **and** `Authorization: Bearer <access token>`.
Non-2xx body is `{code,message,details,hint}` — surface `message`; the RPCs raise `unauthorized` for the
`ops` tier.

- `rpc_update_rental` and `rpc_update_payment` take the second argument named literally **`patch`**, not
  `p_patch`.
- Delete RPCs take `p_<entity>_id` (`p_rental_id`, `p_hutang_id`, `p_user_id`, `p_vehicle_id`).
- All seven write RPCs return `VOID` — any 2xx is success.
- `rpc_get_dashboard_summary` takes `{}`.
- Full path/body list: `docs/reports/admin-panel-v0-log.md` §① return.

## Traps specific to this component

- The four views are **owner-privileged, not `security_invoker`** — base-table RLS does not gate reads.
  `0005_views_rpcs.sql:2` and `0011_view_grants.sql:5` claim otherwise and are wrong.
- `anon` can currently read three of those views (no JWT). That is debt **#25**, deferred by Farrel —
  **do not "fix" it** as part of panel work.
- `.env` holds real credentials. Never print them, never copy them into a file, never commit them.
- Changing any existing RPC body is a full-body rewrite — debt **#9** interim rule: name every changed
  behavioural line in the header and review by diffing old body against new.
