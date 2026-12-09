# PRD-10 — Buat sewa memakai formulir kertas, penyewa free text

- **PRD:** 10 — refer to this as **PRD-10**. Second PRD for `apps/lavender-admin/`.
- **Status:** ⏳ DELIVERED in admin-panel v1.0.1 (2026-12-09), approved `[by-Farrel]` 2026-12-09 —
  pending `npx supabase db push` and the live verification script; see `docs/status.md` §Admin panel.
- **Author:** Product · 2026-12-09 (request from Farrel; panel v1 delivered 2026-12-08).
- **Priority:** medium. The form forces a registered user and stacks 13 flat fields; Farrel cannot create a rental for a borrower who is not in `users`.
- **Related:** `docs/prd/PRD-9-sewa-table-findability.md` (the Sewa list, separate) ·
  `docs/agents/components/admin-panel.md` (hard rules) · `docs/reports/admin-panel-v1.md` D-18/D-22.

## Problem statement

The "Buat sewa" form can only pick a borrower from `users`. The real flow uses the paper form: the borrower often is not registered, and their identity (NIM, kampus, alamat, teman dekat) is written down at signing. The form also ignores the paper's order, so the operator has to guess which field is which.

## Affected users

- **Farrel** — sole panel user; creates rentals for new borrowers.
- **Mom** — never opens the panel but inherits the result: a rental with no `user_id` must still appear
  in her Sewa list, Beranda and Hutang list.
- **Penyewa** — sees nothing; their data is a per-agreement snapshot.

## Current behavior (verified 2026-12-09)

| Where | Today |
|---|---|
| `apps/lavender-admin/app/Filament/Pages/RentalsList.php:41-44` | penyewa = `Select` over `v_user_summaries`, required |
| `:40-64` | 13 flat fields in one modal, no sections |
| `:65-87` | payload has only the old fields; `jaminan` sent as `{items:[]}` |
| `supabase/migrations/0003_tables.sql:63` | `rentals.user_id UUID NOT NULL` |
| `supabase/migrations/0003_tables.sql:131` | `hutang.user_id UUID NOT NULL` |
| `0010_rental_list_view.sql:19`, `0009_hutang_views.sql:32`, `0005_views_rpcs.sql:175` | `JOIN users` — a row without a user **disappears** from the view |
| `0005_views_rpcs.sql:245-267` | `rpc_create_rental` writes no borrower snapshot |
| `0005_views_rpcs.sql:269-280` | `newPayments[]` is already supported → DP can be a payment |

## Decisions taken (Farrel, 2026-12-09)

- **D-1 — borrower is a snapshot on `rentals`; `user_id` is nullable.** No auto-created `users` row.
- **D-2 — DP is recorded as a payment** through `newPayments` (`CASH`, `paidAt = now()`).
- **D-3 — Sewa Helm = checkbox + amount**, stored in the existing `add_on`
  (`{description:"Sewa helm", amount}`).
- **D-4 — the KEMBALI section is out of this PRD.** The panel has no return flow; it stays in mobile.

## Behavioural requirements

| ID | Requirement |
|---|---|
| **BR-1** | The "Buat sewa" modal is split into five `Section`s: **Sewa**, **Penyewa**, **Jaminan & Darurat**, **Biaya**, **Keterangan**. Modal `4xl`, each section `columns(2)`; fields follow the paper order. |
| **BR-2** | **Penyewa is free text**, not a dropdown. `Nama pemakai` is required; the rental is saved with `user_id = null` and `penyewa_nama` filled. No user search or picker. |
| **BR-3** | The borrower snapshot lives in new `rentals` columns: `penyewa_nama`, `penyewa_nim`, `penyewa_kampus`, `penyewa_phone`, `penyewa_alamat`, `teman_nama`, `teman_phone`. All nullable except where BR-6 makes them required. |
| **BR-4** | Labels follow the paper: *Hari / Tanggal + Jam* (mulai), *Jenis / No. Polisi* (kendaraan), *BBM*, *Tujuan*, *Keperluan*, *Nama Pemakai*, *NIM / NRP*, *Kampus*, *No. HP. Pemakai*, *Alamat saat ini*, *Jaminan*, *Teman Dekat*, *HP. Teman Dekat*, *Renc lama sewa*, *Sewa Helm*, *Uang muka (DP)*. |
| **BR-5** | *Jenis / No. Polisi* renders `category · plate` (e.g. `MOTOR · N 324 AC`) from `v_vehicle_summaries`, `TERSEDIA` only; options stay live-fetched (D-25). |
| **BR-6** | Required: nama pemakai, No. HP pemakai, kendaraan, mulai, rencana lama sewa, tarif. Everything else optional — the form must not block because the paper has a blank. |
| **BR-7** | *Jaminan* is a free textarea, written as `jaminan = {items:[], lainnyaDescription:<text>}` so `RentalDetailScreen:483` renders it with no mobile change. |
| **BR-8** | *Sewa Helm* is a checkbox + rupiah amount. When checked, `add_on = {description:"Sewa helm", amount:<amount>}`. The *Add-on lain* field stays; if both are filled, "add-on lain" wins and helm must be cleared — a form validation, not a DB rule. |
| **BR-9** | *Uang muka (DP)* ≥ 0 is sent as one `newPayments` entry (`method CASH`, `paidAt` = submit time). There is no DP column. |
| **BR-10** | `rpc_create_rental` is extended **additively**: new snapshot keys are read with `COALESCE`/nullable casts; no old key changes meaning. `rentals.user_id` and `hutang.user_id` `DROP NOT NULL`. No new RPC. |
| **BR-11** | The three views change to `LEFT JOIN users` + `COALESCE(u.name, r.penyewa_nama)` as `user_name`: `v_rental_list`, `v_hutang`, `v_rentals_due_today`. `CREATE OR REPLACE VIEW`, same columns and order; the grant in `0011_view_grants.sql` survives. |
| **BR-12** | All schema changes go to repo-root `supabase/migrations/` as one new additive migration. No migration file from `apps/lavender-admin/`. |
| **BR-13** | No mobile change, no OTA. Accepted consequence: `RentalDetailScreen` calls `getUserSummary(null)` → borrower shows as "—" on that screen until a later OTA (see §Known exceptions). |
| **BR-14** | No old field is removed: tarif, add-on, discount, KM keluar, due date and notes stay, grouped into Biaya/Keterangan. |

## Acceptance criteria

| ID | Criterion |
|---|---|
| **AC-1** | The modal shows the five sections of BR-1; every field label matches BR-4 exactly; the modal does not scroll horizontally on a 1366×768 screen. |
| **AC-2** | Typing "Budi Santoso" without picking a user saves a rental with `user_id IS NULL` and `penyewa_nama = 'Budi Santoso'`. |
| **AC-3** | `SELECT * FROM v_rental_list WHERE id = <rental>` returns `user_name = 'Budi Santoso'`; the same rental appears in `v_rentals_due_today` when `due_at` is today. |
| **AC-4** | DP 200.000 → one `payments` row (`amount=200000`, `method='CASH'`), and `v_rentals.total_paid = 200000`. |
| **AC-5** | Sewa helm 20.000 → `add_on = {"description":"Sewa helm","amount":20000}`, and ACTIVE `total_bill = tarif + 20000 - discount`. |
| **AC-6** | Closing a userless rental through `rpc_close_rental` with sisa > 0 stores a `hutang` row (`user_id NULL`), and `v_hutang` shows the snapshot name. |
| **AC-7** | A rental created by mobile (with `user_id`) still renders normally in all three views; no name regression. |
| **AC-8** | The panel suite (39 tests) stays green, plus a new Livewire test: create payload carries the snapshot, `userId = null`, and the DP in `newPayments`. |
| **AC-9** | No direct table write to `rentals`; create stays one `rpc_create_rental` call. |

## Scope

**In scope**

1. One repo-root migration: 7 snapshot columns, `DROP NOT NULL` on `rentals.user_id` + `hutang.user_id`, three `CREATE OR REPLACE VIEW`s, `CREATE OR REPLACE FUNCTION rpc_create_rental` (additive).
2. `RentalsList.php`: borrower Select → text, five Sections, new fields, new payload.
3. Panel tests for AC-2 … AC-9.

**Out of scope (non-goals)**

- The KEMBALI section / any close-rental flow in the panel (D-4).
- Linking a borrower to a registered `user`, dedupe, or borrower search (a later PRD).
- Removing old fields, replacing `users`, or migrating old data.
- Mobile/connector changes, an OTA, a new RPC, or hosting the panel.
- Tariff composition from vehicle rates (§6 stays in SQL; D-22).

## Known exceptions — record these, or they read as drift

- **`RentalDetailScreen`/`PengembalianScreen` spin forever for a borrower with no user** (BR-13, **A-1**).
  `getUserSummary(null)` throws and `load()` has no `catch`, so `loading` never clears — the "—" branch is
  unreachable. Lists are safe (views `COALESCE`). Mobile-only fix, v1.0.6 class: `docs/prd/PRD-10-buat-sewa-form-notes.md`.
- **`jaminan.items` is empty, the text sits in `lainnyaDescription`.** Mobile renders that description
  (`RentalDetailScreen:483-487`), so no information is lost even though the shape differs from a
  mobile-created rental.
- **Jaminan is no longer forced to "at least one item"** as in `DetailSewaScreen:298`. The paper allows
  free text; the mobile rule does not apply to the panel.

## Open questions

- **OQ-1 (PM).** May the "—" on the mobile detail screen (BR-13) live until the next OTA, or does it
  need one small mobile change in a future release?
- **OQ-2 (Product).** *Keperluan* is stored in the existing `notes`. If Farrel wants it separate from
  operational notes, that is a new `keperluan` column — cheap, but not requested yet.
- **OQ-3 (Lead).** DP is not capped against `total_bill`; overpayment follows mobile behaviour. Confirm
  no new guard is wanted.

## What this costs

| Item | Size |
|---|---|
| Schema | 1 additive migration + live push (Farrel runs it); 2 constraints relaxed; 3 views; 1 RPC body |
| Panel | 1 file (`RentalsList.php`), ~80 lines |
| Tests | 1 test file, ~6 cases |
| Mobile | 0 files, 0 OTA |
