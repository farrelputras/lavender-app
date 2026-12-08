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

## Admin panel — v1 CRUD delivered, local dev only

`apps/lavender-admin/` (Laravel 13 + Filament 5) manages the **live Supabase data** as an HTTP client:
GoTrue login → JWT → PostgREST. **PRD-9** (`docs/prd/PRD-9-sewa-table-findability.md`) designed, not
scheduled. No release, no hosting.

- **v0** (2026-12-08): login, six read views, seven write RPCs — `docs/reports/admin-panel-v0.md`.
- **v1** (2026-12-08): create/edit for sewa, user, kendaraan, hutang, pembayaran. **No Supabase
  migration**; DB-owned computations still go through RPCs, everything else is an RLS table write
  (D-18) — `docs/reports/admin-panel-v1.md`.
- **Still open:** full rental edit, hutang `jumlah_awal` edit, and a payment on a COMPLETED rental —
  each needs an RPC that does not exist yet (a future backend owns Supabase writes for both apps).
  39/39 panel tests pass, plus a **self-cleaning live smoke test** on 2026-12-08 (all nine write paths
  and the four delete RPCs against the production project; row counts returned to baseline). The Filament
  screens themselves have not been clicked in a browser.
