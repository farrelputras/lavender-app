# PRD-9 — notes

## Evidence, verified against code 2026-12-09

- `v_rental_list` (`supabase/migrations/0010_rental_list_view.sql:6-21`) selects `vehicle_name`,
  `vehicle_plate`; no `category`.
- `v_vehicle_summaries` (`0005_views_rpcs.sql:135-157`) does expose `category`.
- `VehiclesList.php:56` labels that same field **Kategori** — hence the label choice.
- `rentals.status` is `rental_status` = `ACTIVE | COMPLETED | CANCELLED` (`0001_enums.sql:16`).
- Mobile reads the view by named fields (`app/services/rentals/index.ts:689`, `.select("*")`, then an
  explicit mapping at `:295`), so an appended column cannot break it.
- Filament v5.12.4, `Concerns/HasRecords.php:144-155`: array data sources receive `search`, `sort` and
  `filters` and must apply them themselves. No `->searchable()` flag will do the work.
- `0011_view_grants.sql:9` grants SELECT on `v_rental_list`; `0010` had to `DROP VIEW`, which is why
  the grant is a separate migration. A `CREATE OR REPLACE VIEW` keeps it; a `DROP` would silently
  revoke it and break the panel for every authenticated request.

## Why the view and not a panel-side join

The panel already merges two views per load (`RentalsList.php:136-148`: `v_rentals` + `v_rental_list`).
A third merge for one display field would make the panel re-implement a join the database already knows
how to do, and would leave the list view permanently unable to describe its own rows. Decision taken
with Farrel 2026-12-09.

## Rejected alternatives

- **Server-side search/sort/filter via PostgREST params** — more code in `SupabaseClient`, and
  pagination is off, so the panel fetches everything anyway. Recorded as BR-12's ceiling instead.
- **Per-column search inputs** — more chrome for two fields; one global box covers the stated need.
- **Alphabetical status sort** — `ACTIVE, CANCELLED, COMPLETED` puts the status Farrel filters *for*
  and the status he filters *out* next to each other. Lifecycle order chosen.

## Decisions taken (Farrel, 2026-12-09)

| ID | Call |
|---|---|
| D-1 | Kategori ships as a column on `v_rental_list` (repo-root migration), not a panel-side join. |
| D-2 | Column label **Kategori**, matching the Kendaraan page. |
| D-3 | Status sort is lifecycle order, not alphabetical. |
| D-4 | One global search box over penyewa name OR plat. |

## A-1 (2026-12-09) — wrap-up after v1.0.1 shipped

Bookkeeping pass by Product, no requirement changed. Status moved from "delivered, pending push" to
**shipped**: the migration `20261209102217` is applied local = remote, the live script passed sections A–F
and the browser click-through was confirmed (`docs/reports/admin-panel-v1-0-1.md`).

Open questions closed with the answers they actually got:

| OQ | Answer | Source |
|---|---|---|
| OQ-1 | Declined — no model-name search | Farrel, 2026-12-09 (this pass) |
| OQ-2 | No default sort | `docs/releases/admin-panel-v1-0-1.md` §Scope |
| OQ-3 | No index shipped | outcome — nothing indexed; BR-12 ceiling stands |

`pg_trgm` was never debated again because the list stayed at 10 rows; BR-12 still names the ~500-row
point where in-memory filtering stops being free.
