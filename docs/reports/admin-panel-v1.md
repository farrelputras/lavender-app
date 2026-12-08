# Admin panel v1 — CRUD delivery

**Engineering improvement, not a release.** No PRD, no release plan — `[by-Farrel]` (2026-12-08).
Design, dispatch briefs and returns: **`docs/reports/admin-panel-v1-log.md`**.
Supersedes v0's scope line (`admin-panel-v0.md` D-5) without rewriting it.

- **Goal:** complete **create/edit** for sewa, user, kendaraan, hutang and pembayaran in
  `apps/lavender-admin/`, with **zero Supabase schema change**.
- **Status:** ✅ **Delivered 2026-12-08.** Plan approved `[by-Farrel]`. 39/39 panel tests pass
  (baseline 21 + 18 new), Pint clean. **Live smoke test run 2026-12-08** — see below.
- **Not a release:** no version, no OTA, no Mom-facing acceptance. Local dev only.

## Live smoke test (2026-12-08, production project)

Ran the full write cycle through `SupabaseClient` — the same calls the panel actions make — on throwaway
rows, then deleted them. Login ok; four read views ok; nine write steps ok (insert user, insert vehicle,
`rpc_create_rental` → vehicle flipped `DISEWA`, insert payment, `rpc_update_payment`,
`rpc_delete_payment`, `rpc_update_rental`, PATCH vehicle, insert hutang → `AKTIF`); all four delete RPCs
ok. Row counts returned to baseline exactly (15 users · 30 vehicles · 1 hutang · 10 rentals · 10
rental-list · 0 due-today) and a direct `payments` query found no leftovers.

Not covered: the Filament screens themselves were never clicked — no browser smoke test. The RPCs and
table writes are proven; form rendering and modal behaviour are proven only by the Livewire tests.

## Decisions

| D-n | Call | By |
|---|---|---|
| D-18 | **D-4 amended.** A write goes through an RPC exactly when the DB owns a computation; otherwise it is a PostgREST table write under the existing `ops\|admin` RLS policies — the path the mobile connector already uses for `users`, manual `hutang` and payments | `[by-Farrel]` |
| D-19 | **No new RPC, no Supabase migration in this phase.** Reuse `rpc_create_rental`, `rpc_update_rental`, `rpc_update_payment`, `rpc_delete_payment`, the four delete RPCs. Missing RPCs are deferred to a future backend that owns Supabase for both apps | `[by-Farrel]` |
| D-20 | Payment create is offered only for an **ACTIVE rental** or an **AKTIF hutang** parent. A COMPLETED rental is not offered: a raw insert there changes `total_paid` without `recompute_rental_hutang`, so it needs `rpc_create_payment` | `[by-agent]` |
| D-21 | Hutang edit is **`notes` only**. `jumlah_awal` is payment-derived for rental-linked rows and `status` is owned by `trg_fn_recompute_hutang_status` (fires on payment writes, not on a `hutang` UPDATE) | `[by-agent]` |
| D-22 | Rental create reuses `rpc_create_rental`; the panel asks the human for `tarif` and never composes it from vehicle rates — §6 stays in SQL | `[by-Farrel]` |
| D-23 | Vehicle edit refuses `TERSEDIA` while an ACTIVE rental uses that vehicle. Nothing in the DB blocks setting a rented vehicle available, and `rpc_create_rental` performs no stock check — the guard lives in the panel | `[by-agent]` |
| D-24 | Hutang create from the panel is **manual only** (`rental_id = null`). Auto-debt comes from `rpc_close_rental` | `[by-agent]` |
| D-25 | A `Select` whose options are **live-fetched** is the enforcement point for "still ACTIVE / still TERSEDIA", not just a dropdown. Filament derives a `Rule::in` from the evaluated options at validation time, so a stale modal fails on submit; no hand-written re-check in the action | `[by-agent]` |
| D-26 | **`config/app.php` timezone is `Asia/Jakarta`**, not UTC. The panel is a WIB business tool: pickers, `now()`, table date columns and `Carbon::parse` then all agree, so no per-call-site timezone argument exists anywhere | `[by-agent]` |

## What each page does now

| Page | Create | Edit |
|---|---|---|
| Sewa | `rpc_create_rental` — user, TERSEDIA vehicle, datetimes, paket, typed tarif, add-on, discount, tujuan, bensin/km keluar | existing `rpc_update_rental` (`notes` only) — unchanged |
| User | insert `users` — profile fields, `verification_status` left to the DB default | update `users` — same fields |
| Kendaraan | insert `vehicles` — identity, 3 rates, status, tahun, gps, imei | update `vehicles`, with the D-23 guard |
| Hutang | insert `hutang` — user, jumlah_awal, notes | update `hutang` — `notes` only |
| Pembayaran | insert `payments` — parent per D-20, amount, method, paid_at, notes | existing `rpc_update_payment` / `rpc_delete_payment` — unchanged |

## Open items for Farrel

1. **The v0 list claimed the DB is the only writer.** It no longer is: three panel writes are table
   writes. Their §6 safety rests on D-18's split, not on an RPC. Worth a future backend that owns both
   platforms' writes (D-19).
2. **`rpc_create_payment` is the one genuinely missing RPC.** Until it exists, catching a payment on a
   COMPLETED rental from the panel is impossible; the mobile screen is the only path.
3. **v0 open items 4, 6 and 7 are still open** (`.env.example` placeholders, unused
   `SUPABASE_ADMIN_PASSWORD`, `connectTimeout(3)` flakes). Not touched here.

## Known gaps — proven absent, deliberately not closed

| Gap | Why it stays open |
|---|---|
| Full rental edit (dates, vehicle swap, paket, tarif, add-on, discount, jaminan) | needs a new admin RPC — D-19 |
| Hutang `jumlah_awal` edit | D-21; a direct edit desyncs `status` |
| Payment on a COMPLETED rental | D-20 |
| Rental close/return through the panel | the return calc lives in the mobile flow; duplicated logic is a §6 risk |
| Charges / jaminan line-item editors, photos, PDDikti fields, pagination, dashboard | outside the CRUD ask |
