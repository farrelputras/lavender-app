# Release ledger

Shipped-release facts that used to live in the root `CLAUDE.md`. Moved here 2026-07-30 so CLAUDE.md
carries **rules and open state**, not history. Nothing was dropped in the move.

Per-release detail lives in the spec (`docs/releases/v1-0-N.md`) and the execution record
(`docs/reports/v1-0-N.md`). **Open releases and their outstanding obligations stay in
`docs/status.md`** — this file is the closed record.

**A release may close AP/MO tickets with no PRD behind it.** List their IDs (`MO-3`, `AP-1`) in the
**Docs** column: for a tickets-only release that cell is the whole requirement record. Rule + shape:
`docs/doc-conventions.md` § Tickets.

| Rel | Date | State | Channel / runtime / update group | Tests | Docs |
|---|---|---|---|---|---|
| **v1.0.5** | 2026-07-30 | ⏳ published OTA, awaiting Mom (AC-12) | `preview` / `1.0.0` / `53800cd0-6c09-4c77-9e76-1f41977d3a3c` | 65 suites / 328 | `v1-0-5.md` · `reports/v1-0-5.md` (~4,000 lines) · `reports/v1-0-5-visual-audit.md`. **Not yet merged to `master`.** |
| **v1.0.4** | 2026-07-23 | ⏳ published OTA, awaiting Mom | `preview` / `1.0.0` / `ba4e2219` | 50 suites / 237 | `v1-0-4.md` · `reports/v1-0-4.md` · `reports/v1-0-4-visual-audit.md`. Merged to `master` 2026-07-25. |
| **v1.0.3** | 2026-07-21 | ✅ shipped | `preview` / `1.0.0` / `6adbb879` | 32 suites / 174 | `v1-0-3.md` · `reports/v1-0-3.md` · `reports/v1-0-3-tests.md` |
| **v1.0.2** | 2026-07-15 | ✅ shipped | `preview` / `1.0.0` / `0ce732a0` | 22 suites / 89 | `v1-0-2.md` (spec **and** outcome — no separate report) |
| **v1.0.1** | 2026-07-12 | ✅ shipped | `preview` / no APK, no `version` bump — **update group not recorded anywhere** | 19 suites / 80 | `docs/feedback-and-improvements.md` § v1.0.1 · design + plan: `docs/superpowers/{specs,plans}/2026-07-02-v1-0-1-*.md` |
| **v1.0.0** | — | ✅ shipped as the APK | **APK, sideloaded** | — | `docs/superpowers/specs/2026-05-26-v1-roadmap-design.md` · `docs/feedback-and-improvements.md` (Phase 7) |

No release after v1.0.0 shipped an APK or bumped `version` — all OTA. Why that matters is a standing
rule, kept in `docs/traps.md`.

## Admin panel releases (`apps/lavender-admin/` — local dev only)

Separate numbering from mobile; the prefix `admin-panel-` keeps the two `v1.0.1`s apart. No release here
ever ships OTA, an APK, a `version` bump or hosting — rollback is `git revert` plus reverse SQL.

| Rel | Date | State | Data change | Tests | Docs |
|---|---|---|---|---|---|
| **admin-panel v1.0.2** | 2026-12-11 | ✅ closed | none — no migration, no RPC | 87 / 393 (+9 live / 78) | `admin-panel-v1-0-2.md` · `reports/admin-panel-v1-0-2.md` (+ `-log`, `-tests`) · `verification/admin-panel-v1-0-2.sql` |
| **admin-panel v1.0.1** | 2026-12-09 | ✅ closed | migration `20261209102217` applied (local = remote) | 59 / 262 | `admin-panel-v1-0-1.md` · `reports/admin-panel-v1-0-1.md` (+ `-log`, `-tests`) · `verification/admin-panel-v1-0-1.sql` |
| **admin-panel v1** | 2026-12-08 | ✅ closed (untagged baseline) | none | 39 / 39 | `reports/admin-panel-v1.md` |
| **admin-panel v0** | 2026-12-08 | ✅ closed (untagged baseline) | none | 21 / 68 (+8 live) | `reports/admin-panel-v0.md` · `-tests.md` |

**admin-panel v1.0.2 — "import sewa, close sewa."** PRD-12 put the first action column and a return page on
the Sewa list: prefill from `v_rentals`, a display-only *pratinjau* `Sisa`, one `rpc_close_rental` call, no
money arithmetic in PHP. PRD-11 added a 22-column CSV import with a preview that writes nothing, one
`rpc_create_rental` per valid row through the create form's own payload builder, and a 500-row cap. Every
DB-only criterion is proven live: the verification script passed A–G + Z with counts restored, and the live
suite (9 tests / 78 assertions) closed the *Sisa ≤ 0 → zero hutang* half. Two decisions outlive the release:
the preview mirrors the RPC's `GREATEST(0, …)` clamp that PRD-12 BR-7's text omits, and imported rentals
are userless, so the v1.0.1 interim rule now covers imports too.

**admin-panel v1.0.1 — "find a sewa, write the paper form."** PRD-9 gave the Sewa list Kategori/Kendaraan/
Plat columns plus search, status filter and two sorts, display-only (no new `SupabaseClient` method). PRD-10
made "Buat sewa" follow the paper form: free-text penyewa snapshot with nullable `user_id`, helm add-on, DP
via `newPayments`. Ride-along: `connectTimeout(3)` → `10` (a timeout was reading as "no vehicles").
Open consequence, ruled `[by-Farrel]`: a panel-created userless rental spins forever on two mobile screens —
mobile `v1.0.6` content, interim rule in `docs/status.md`.

## What each release did

**v1.0.5 — "you can tell which fields you can change."** PRD-8: one field-box visual convention
(`app/components/form/FieldBox.tsx`) applied app-wide, so a boxed value is one Mom can change and an
unboxed one is display-only. Ride-alongs: the v1.0.4 `fontScale` diagnostic footer removed, and
`RentalDetailScreen` fixed to show the actual return time (`returnedAt`) rather than the planned `dueAt`.
`tsc` 0, lint 121. The normative rule it shipped is `docs/field-box-convention.md`.

**v1.0.4 — "the app fits Mom's phone."** PRD-4 reserves the Android system-nav inset app-wide; PRD-5
clamps text scale at 1.5× and reflows what clipped. Mechanisms device-validated: real inset **47.27px**,
Mom's `fontScale` **≈1.4** (below the cap, so the clamp never fights her), 3-button nav respected.

**v1.0.3 — PRD-1: edit an active rental**, plus a debt #5 ride-along (30s fetch timeout). 3 migrations
applied, 3 verification scripts run against production, live smoke test on Mom's account. Scope grew
**twice** mid-execution, both with Farrel's explicit approval:

1. **Auth-gate hardening across 10 `SECURITY DEFINER` RPCs** — `auth.uid() IN (…)` returns **NULL**,
   not `false`, when unauthenticated, so `IF NOT …` never fired. Also: `GRANT` was decorative
   project-wide, because Postgres grants `EXECUTE` to `PUBLIC` by default and **no `REVOKE` existed
   anywhere in the project**.
2. **A money regression fix** — `rpc_close_rental` was summing payments *without* excluding
   soft-deleted ones. `0014` added that filter deliberately; `0015` dropped it while replacing the
   whole body to add one `tujuan` line. Live from `0015` until 2026-07-21, but a post-fix audit found
   **zero realized damage** (no completed rentals existed yet). The rule this bought is in
   `docs/traps.md` (`CREATE OR REPLACE` has no partial edit).

**v1.0.2 — theme polish + honesty.** Extracted `showToast` to a shared util, fixed the Hutang chevron
overlapping its status pill, adopted the shared `SearchField` in User/PilihUser, wired "Daftarkan User
Baru" into the rental flow, removed two dead Edit buttons + the dead notification bell, added the Beranda
version footer. Verified green, compile clean.

**v1.0.1** — completed-rental "Kembali ke Beranda" bar, no payment/tarif pre-fill, pinch-to-zoom
`PhotoViewer`, admin-only hard-delete (migrations `0016` + `0017`).

## v1.0.0 roadmap (complete)

Full ordering: `docs/superpowers/specs/2026-05-26-v1-roadmap-design.md`.
**Goal:** a single APK to Mom that is the real day-to-day app. Everything post-APK via OTA.

| Phase | Work | Status |
|---|---|---|
| 0 | Shared form-component library | ✅ Done |
| 1 | Native-dep bake + EAS smoke build | ✅ Done |
| 2 | Branding (icon, splash) | ✅ Done |
| 3 | Backend design (schema, RLS, auth) | ✅ Done |
| 4 | Supabase build + connector swap | ✅ Done |
| 5a–5e | Auth, User CRUD, Hutang, Penyewaan tabs | ✅ Done |
| 6 | Photo upload | ✅ Done |
| 7 | Feedback polish + QA + APK ship | ✅ Done — Stage A (UUID, OTA, APK) ✅ · Stage B (Stitch redesign, core screens 09–15) ✅ · Stage B2 (rental-flow redesign + copy items 4/5/6/8) ✅ · Stage C (edit/delete pembayaran + Tujuan field) ✅ |
