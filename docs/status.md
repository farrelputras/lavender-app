# Status — what is open right now

Only what is still **open** lives here. Dates, channels, update groups and test counts for every
release: `docs/releases/README.md` (the ledger). Closed history: `docs/feedback-and-improvements.md`.

## Current Status: v1.0.5 + v1.0.4 published ⏳ — both awaiting Mom's sign-off · v1.0.3 shipped ✅

- **v1.0.5** — PRD-8, the field-box convention. Published OTA 2026-07-30, **not yet merged to `master`**.
- **v1.0.4** — system-nav inset + text-scale clamp. Published OTA 2026-07-23, merged 2026-07-25.

Both are ⏳ **published, not shipped**: their remaining acceptance criteria can only be closed on Mom's
own phone. Don't write "shipped" until they are.

> ⏳ **v1.0.5 AC-12 is open** — Mom must look at `PengembalianScreen` and a form screen and say,
> unprompted, which fields she can change. Her checklist is `docs/reports/v1-0-5-visual-audit.md`, and
> **row A1 is the one that matters**: *"Ask Mom to change the return time without showing her how."*
> That row is the purest test of PRD-8's premise in the app — after finding F-11 removed its inline Edit
> control, **the box is the only signal on it**, with no caret, placeholder or keyboard. If she hesitates
> or hunts for a button, that is a **FAIL**.
> v1.0.4's AC-8 rows are owed the same way (`docs/reports/v1-0-4-visual-audit.md`): the *mechanisms* are
> device-validated (real inset **47.27px**, her `fontScale` **≈1.4**, below the 1.5 cap, so the clamp
> never fights her; 3-button nav respected) — the **per-screen visual rows and Mom's own confirmation
> are not**. **One combined visit closes both — three separate verdicts, never merged.**

**The coverage hole v1.0.4 left is half-closed, and the open half is the dangerous one.**
`PengembalianScreen` now has its first-ever coverage — a **46-test characterisation instrument** that was
a *precondition* of v1.0.5's migration, not a ride-along. 🔴 **`DetailSewaScreen` still has ZERO test
files of any kind.** *Simpan Rental* and tariff composition live there, so **PRD-4 AC-1's automated
coverage is still exactly zero.** Debt **#15** and **#4** are **partially paid and must never be struck.**

## Admin panel — v1.0.1 delivered, migration applied

`apps/lavender-admin/` (Laravel 13 + Filament 5) manages the **live Supabase data** as an HTTP client:
GoTrue login → JWT → PostgREST. **Local dev only — no hosting.**

- **v0** (2026-12-08): login, six read views, seven write RPCs — `docs/reports/admin-panel-v0.md`.
- **v1** (2026-12-08): create/edit for sewa, user, kendaraan, hutang, pembayaran —
  `docs/reports/admin-panel-v1.md`.
- **v1.0.1** (2026-12-09): **PRD-9** — the Sewa list gains Kategori/Kendaraan/Plat columns, search, a
  status filter and two sorts, all display-only. **PRD-10** — "Buat sewa" follows the paper form:
  free-text penyewa snapshot, nullable `user_id`, helm add-on, DP via `newPayments`. One repo-root
  migration carries both PRDs — `docs/releases/admin-panel-v1-0-1.md`.
- 🔴 **Open mobile item (PRD-10 A-1):** a panel-created rental (null `user_id`) leaves
  `RentalDetailScreen` and `PengembalianScreen` on a **perpetual spinner** — `getUserSummary(null)` throws
  and `load()` has no `catch`. The fix is **v1.0.6 content**. **Interim rule `[by-Farrel]`: do not create
  userless rentals for real borrowers until that OTA ships** (`docs/prd/PRD-10-buat-sewa-form-notes.md`).
- **v1.0.2** (2026-12-11): **PRD-12** close a sewa from the panel + **PRD-11** sewa bulk import (22-column
  CSV, preview before write) — code complete, **87 / 393 tests**, `docs/releases/admin-panel-v1-0-2.md`.
  ⏳ **Open: two live gates, both write fixtures** — `docs/verification/admin-panel-v1-0-2.sql`
  (A–G + Z, never executed) and the `LIVE_ACCEPTANCE=1` no-hutang close test. **Already proven live
  2026-12-11:** the browser click-through (return page, import preview, ACTIVE-only column, 501/500) and
  the preview-writes-nothing row counts (10/7/1/5 unchanged).
- 🔴 **The v1.0.1 interim rule (below) now covers imports too** — every imported rental is userless, so it
  spins on Mom's phone until the v1.0.6 OTA. Do not import real borrowers' rentals before that OTA.
- **Verified 2026-12-09:** `20261209102217_admin_panel_v1_0_1.sql` applied (local = remote); the live
  script passed every section A–F on production (snapshot name in all three views, DP → one CASH row,
  `total_bill` 65 000, userless close → userless hutang, row counts back to baseline, zero helpers left);
  and the **first browser click-through** of the Filament screens is confirmed (owed since v0).
- **Still open (each needs an RPC that does not exist yet):** full rental edit, hutang `jumlah_awal`
  edit, payment on a COMPLETED rental.
