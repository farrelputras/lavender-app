# Admin panel v1.0.1 — Find a sewa, write the paper form

- **Status:** ✅ **delivered 2026-12-09** — migration applied, tests 59/262, live verification passed;
  **one browser click-through still owed** (PRD-10 AC-1). Report: `docs/reports/admin-panel-v1-0-1.md`.
- **Delivers:** **PRD-9** (`docs/prd/PRD-9-sewa-table-findability.md`) + **PRD-10**
  (`docs/prd/PRD-10-buat-sewa-form.md`) — authoritative requirements + acceptance. Not restated here.
- **Baseline = v1.0.0, untagged:** `admin-panel-v0.md` + `admin-panel-v1.md` (39/39 tests, no schema
  change). `v1.0.1` here is panel-only — mobile `v1.0.1` shipped 2026-07-12; panel docs keep the prefix.
- **Also rides along:** `admin-panel-v0.md` open item 7 — **`connectTimeout(3)`** (flaked twice, ~3.5 s
  cURL 28 → "Gagal memuat data"). Committed by Farrel 2026-12-09: PRD-10's vehicle `Select` is
  live-fetched, so a timeout reads to the operator as "no vehicles". Raise to ~10 s
  (`admin-panel-v0-tests.md`) — config only.
- **Ships as:** **one repo-root migration** + panel code. Local dev only — no OTA/APK/`version`/channel/
  hosting. Farrel runs `db push`; rollback = `git revert` + reverse SQL.
- **Sequencing:** one slice; PRD-9 first inside it. **Migration first, panel second** — the DB change is
  additive and mobile-safe, and the panel cannot be exercised on live rows until the columns exist. Do not
  fold PDDIKTI, mobile `v1.0.6`, `v1-1.md`, or panel PRD-11/PRD-12 — `docs/prd/`.
- **Implementation plan (the HOW):** `docs/superpowers/plans/2026-12-09-admin-panel-v1-0-1.md`.

## Scope — in / cut

**All of PRD-9 and PRD-10 ships except PRD-10's KEMBALI section** (its own D-4). Nothing else is cut.

- **Migration is in scope** — supersedes the v1.0.1 skeleton's "decide later" rule. Both PRDs need schema.
- 🔴 **One migration, and it carries both changes.** PRD-9 appends `vehicle_category` to `v_rental_list`;
  PRD-10 rewrites that same view (`LEFT JOIN users` + `COALESCE`). Two files would mean the second must
  include the column *and* run after the first — an ordering slip is a push-time error, not a silent loss.
  `CREATE OR REPLACE` only: `DROP VIEW` loses the grant from `0011_view_grants.sql:9`.
- **Two display additions stay display-only.** PRD-9 BR-8/BR-12: filtering happens in memory; no new
  `SupabaseClient` method, no server-side query, no pagination.
- **No new RPC.** PRD-10 BR-10 extends `rpc_create_rental` **additively**; that is a full-body rewrite
  under debt #9's interim rule.
- **Ride-along blast radius:** `connectTimeout(3)` changes client config for **every** panel call. Confine
  it to the timeout value — no header, auth, retry or body change; prove a read *and* one write path
  still succeed.
- **PM answers to PRD open questions:**
  - **PRD-9 OQ-2 — no default sort.** No sort active = PostgREST order, unchanged. A newest-first default
    is a behaviour nobody asked for; PRD-9 AC-4/AC-5 cover the explicit sorts.
  - **PRD-10 OQ-1 — accept "—" on the mobile detail screen** until a later mobile release exposes the
    snapshot. Not folded into `v1.0.6`: Mom signed the paper. **No debt entry** (Farrel, 2026-12-09);
    revisit only if it bites.
  - PRD-9 OQ-1/OQ-3 and PRD-10 OQ-2/OQ-3 are Product's / Lead's, not scope questions.

## Out of scope (pointers only)

| Item | Where |
|---|---|
| KEMBALI section / close-rental in the panel | PRD-10 D-4 — the return calc stays in mobile |
| Full rental edit · `hutang.jumlah_awal` · payment on a COMPLETED rental | `admin-panel-v1.md` D-19/D-20/D-21 — each needs a new RPC |
| Borrower name on `RentalDetailScreen` (the "—") | Accepted, no debt entry — see Scope |
| Search/sort/filter on Kendaraan, Penyewa, Hutang, Pembayaran, due-today | PRD-9 BR-11 |
| `anon` can read three views | `known-technical-debt.md` #25 — deferred by Farrel, do not touch |

## Release gates (verify & rollback)

- [ ] **`php artisan test` green in `apps/lavender-admin/`** — 39 baseline + new tests for PRD-9 AC-3…AC-7
      and PRD-10 AC-2…AC-9. Assert the rendered three columns fall out of the new view column.
- [ ] **Pint clean.**
- [ ] **`npx supabase migration list --linked`** shows the one migration listed and applied after Farrel's
      push; `v_rental_list` still readable by an `admin` JWT (the grant survived), and `vehicle_category`
      present for every row.
- [ ] **`rental-math-reviewer` sign-off on `rpc_create_rental`** — header names every changed behavioural
      line (debt #9); review old body against new. PRD-10 AC-4/AC-5 are the numbers at risk.
- [ ] **Self-cleaning live smoke test**, row counts back to baseline: create a userless rental with a DP,
      confirm both views show the snapshot name, helm `add_on` present, one `CASH` payment row; delete.
- [ ] **First browser click-through of the Filament screens** — owed since v0, and both PRDs change what the
      operator sees (modal sections, filter chrome). A green suite is not proof the form renders.
- [ ] **Docs in the same pass:** `docs/status.md`; `docs/agents/components/admin-panel.md` if a trap
      appears (view replacement is one). **The mobile "—" gets no debt entry yet** — Farrel's call
      2026-12-09: it waits until it actually bites. Recorded here so it does not read as drift.

## Open decisions

| # | Question | Owner |
|---|---|---|
| ① | ✅ **Resolved 2026-12-09** — PRD-9/PRD-10 and `CLAUDE.md` now say delivered admin v1.0.1 | Product |

## Implementation outcome

Shipped 2026-12-09 — `20261209102217_admin_panel_v1_0_1.sql` applied (local = remote), tests **59/262**, live verification A–F passed, no scope cut; click-through owed.
