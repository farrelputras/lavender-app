# Component — Mobile ops (`apps/lavender-ops-mobile/`)

Read this **instead of** `admin-panel.md` when the brief's first line is `component: mobile-ops`.

## Read order

1. `apps/lavender-ops-mobile/CLAUDE.md` — stack, paths, commands, OTA, migrations, connector contract,
   field-box convention, rental math. Non-optional.
2. `docs/02-demo-development.md` §3 (connector contract) and §6 (rental math — "must not be wrong").
3. `docs/field-box-convention.md` before styling any field or control.
4. `docs/traps.md` — one entry per mistake this project already made.

## Rules that differ from admin-panel

- **Do not read Boost.** `apps/lavender-admin/.agents/` and `boost.json` are irrelevant here; loading
  them invites Laravel conventions into a React Native app.
- Supabase access is only through the **connector layer**. No screen calls `supabase` directly, and no
  screen holds a raw Postgres row shape — UI types stay camelCase (docs/02 §3).
- Connector signatures are locked. Changing one must be re-brokered by Lead; for a brand-new connector
  the backend materializes the type first (`docs/agents/lead.md`, new-contract bootstrap).
- Migrations live in `supabase/migrations/` at the **repo root**, always via `npx supabase` from the root — never
  hand-pasted into the web editor. Any `CREATE OR REPLACE` of an existing function follows debt **#9**:
  the header names every behavioural line changed, and review diffs the old body against the new.
- Tests run from `apps/lavender-ops-mobile`, never the repo root.
- Live-DB behaviour (RLS, `SECURITY DEFINER`, cascade/block) is proved by the scripts in
  `docs/verification/`, run with `npx supabase db query --linked`. Unit tests structurally cannot reach it.

## Do not touch

`apps/lavender-admin/` — different app, different component. If a mobile task seems to need a panel
change, stop and tell Lead.
