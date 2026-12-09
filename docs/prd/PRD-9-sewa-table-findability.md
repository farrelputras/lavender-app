# PRD-9 — The Sewa list shows jenis, model and plat — and you can find one row

- **PRD:** 9 — refer to this as **PRD-9**. First PRD for `apps/lavender-admin/`.
- **Status:** ⏳ DELIVERED in admin-panel v1.0.1 (2026-12-09) — pending `npx supabase db push` and the
  live verification script; see `docs/status.md` §Admin panel.
- **Author:** Product · 2026-12-09 (request from Farrel; panel v1 delivered 2026-12-08).
- **Priority:** medium-low. Nothing is wrong on screen; the cost is reading every row to answer
  "which rentals are still ACTIVE" or "whose rental is N 324 AC".
- **Related:** admin-panel hard rules (`docs/agents/components/admin-panel.md`) · D-18 (table write vs
  RPC) is untouched · `docs/reports/admin-panel-v1.md` (v1 CRUD this extends).

## Problem statement

The Sewa table packs the vehicle into one string — `name · plate` — and offers no search, filter or
sort. Farrel cannot narrow the list to ACTIVE rentals, order it by penyewa, or jump to a plate. Plates
are how Mom's calls identify a vehicle, so the identifier he needs is the one that is not a column.

## Affected users

- **Farrel** — sole panel user; runs this list while on the phone about a specific rental.
- **Mom** — indirect: a plate Farrel cannot find is a call he cannot answer quickly. She never opens
  the panel.

## Current behavior (verified 2026-12-09)

| Where | Today |
|---|---|
| `apps/lavender-admin/app/Filament/Pages/RentalsList.php:91` | one `Kendaraan` column, `vehicle_label` |
| `:145` | `vehicle_label = vehicle_name · vehicle_plate` |
| `:92-97` | `Status`, dates, money, notes — no `->sortable()`, no `->searchable()`, no filters |
| `:33` | `->records(array)` + `->paginated(false)`: every row is fetched, then rendered |
| `supabase/migrations/0010_rental_list_view.sql` | `v_rental_list` has `vehicle_name`, `vehicle_plate`, **no** `vehicle_category` |

Filament does not search, sort or filter array records on its own — `records()` receives `search`,
`sort` and `filters` and the page must apply them (`vendor/filament/tables/src/Concerns/HasRecords.php:144-155`).
All four behaviours below are therefore new code, not column flags.

## Behavioural requirements

| ID | Requirement |
|---|---|
| **BR-1** | The Sewa table renders **three** vehicle columns: **Kategori**, **Kendaraan**, **Plat**. No column renders a concatenation of name and plate. `vehicle_label` may survive only as sentence text (BR-10). |
| **BR-2** | **Kategori** shows `vehicles.category` verbatim — `MOTOR` or `MOBIL` — same label and rendering as the Kendaraan page (`VehiclesList.php:56`). No translation, no icon. |
| **BR-3** | **Status filter** is a multi-select over the three rental statuses (`ACTIVE`, `COMPLETED`, `CANCELLED`). Nothing selected = every row. Filtering is display-only. |
| **BR-4** | **Status sort** is lifecycle order, not alphabetical: ascending = `ACTIVE` → `COMPLETED` → `CANCELLED`; descending = its reverse. Ascending must never yield `ACTIVE, CANCELLED, COMPLETED`. |
| **BR-5** | **Penyewa sort** is case-insensitive alphabetical on the displayed name. Ties keep their existing relative order. |
| **BR-6** | **Search** is one box over **penyewa name OR plat**: case-insensitive, substring, whitespace-trimmed. Blank = all rows. It does **not** match model name, dates, money or notes. |
| **BR-7** | Search, filter and sort **compose**: a row shows iff it matches the search **and** its status is selected (or none is), then the surviving rows are ordered by the active sort. Changing one control never clears another. |
| **BR-8** | **Display-only.** No write, no RPC, no RLS change, no Supabase write path is added. Sorting and filtering never mutate a row or the database. |
| **BR-9** | **Kategori comes from the view.** `vehicle_category` is added to `v_rental_list` by a repo-root migration; the panel does not join views in PHP to get it. Appended at the **end** of the select list, via `CREATE OR REPLACE VIEW` (not `DROP` — dropping loses the grant in `0011_view_grants.sql`). |
| **BR-10** | The delete confirmation sentence may keep the combined `name · plate` form — one string inside prose is not a column. |
| **BR-11** | No other list page (Kendaraan, Penyewa, Hutang, Pembayaran, due-today widget) gains search, sort or filter here. |
| **BR-12** | Ceiling, recorded not built: filtering happens in memory over the rows already fetched. When `v_rental_list` exceeds ~500 rows, move search/filter/sort to PostgREST query params (`order`, `or=`) instead of fetching everything. |

## Acceptance criteria

| ID | Criterion |
|---|---|
| **AC-1** | The Sewa table shows separate **Kategori**, **Kendaraan** and **Plat** columns; no cell renders `name · plate`. |
| **AC-2** | Every row's Kategori is `MOTOR` or `MOBIL`, matching the vehicle's `category`. |
| **AC-3** | With `ACTIVE` only selected, only ACTIVE rentals render; selecting all three (or clearing) restores every row. |
| **AC-4** | Given rows in all three statuses, ascending status sort renders `ACTIVE, COMPLETED, CANCELLED`; descending renders the reverse. |
| **AC-5** | With mixed-case names, penyewa ascending is alphabetical ignoring case (e.g. `agus`, `Budi`, `Citra` — not `Budi, Citra, agus`). |
| **AC-6** | Search `324` returns exactly the rows whose plate contains `324`; search `budi` returns rows whose penyewa name contains it, case-insensitively; a non-match renders the empty state. Search never matches a model name that appears in neither penyewa nor plat. |
| **AC-7** | Search + status filter + penyewa sort applied together return the intersection, in that order; clearing the search does not clear the filter or the sort. |
| **AC-8** | `v_rental_list` returns `vehicle_category` for every row, and the mobile connector is unaffected (it reads named fields — `app/services/rentals/index.ts:295`), so no mobile change and no mobile release are needed. |
| **AC-9** | No new write path: the page adds no `insert` / `update` / `rpc` call, and the live smoke test's row counts are unchanged. |
| **AC-10** | The panel suite (39 tests) stays green, plus new tests covering AC-3 … AC-7 on `RentalsList` (existing precedent: `tests/Feature/PanelActionsTest.php`). |

## Scope

**In scope**

1. One repo-root migration appending `vehicle_category` to `v_rental_list` (BR-9); Farrel runs the push.
2. `RentalsList.php`: split the vehicle column into three; add the status filter, the two sorts, and the
   search predicate (BR-1 … BR-7).
3. Tests for AC-3 … AC-7; the view change verified by AC-8.

**Out of scope (non-goals)**

- Search/sort/filter on any other page (BR-11), and pagination — `paginated(false)` stays.
- Server-side querying or a new `SupabaseClient` method (BR-12 records when it matters).
- Renaming `vehicles.name` to a `model` column, or splitting brand from model. `name` already holds
  "Honda Beat"; the panel calls it **Kendaraan**.
- Changing the mobile app, its connectors, or any rental write path.
- Renumbering, restyling or grouping the existing columns.

## Known exceptions — record these, or they read as drift

- **Delete dialog keeps `name · plate` in one sentence** (BR-10). A prose string is not a column and
  splitting it would make the sentence harder to read.
- **The Kendaraan page's Tarif/Tahun columns stay unsortable.** Consistency is not a goal of this PRD;
  BR-11 is.

## Open questions

- **OQ-1 (Product, deferred).** Should search also match the model name, so typing `beat` finds the
  vehicle without knowing its plate? Not requested; adding it later is one term in the same predicate.
- **OQ-2 (PM).** When no sort is active, rows keep PostgREST's order (`v_rental_list` has no
  `ORDER BY`). A default of "Mulai, newest first" would be friendlier but is a behaviour change nobody
  asked for.
- **OQ-3 (Lead).** `pg_trgm`/index work is not needed at today's row count; confirm before anyone adds
  an index for BR-12.

## What this costs

| Item | Size |
|---|---|
| Schema | 1 additive view column + a push to the live project (Farrel runs it) |
| Panel | 1 page file (`RentalsList.php`), ~40 lines |
| Tests | 1 test file, ~5 cases |
| Release | none — local dev only, no hosting |
