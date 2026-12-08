# Admin panel CRUD Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Complete create/edit for sewa, user, kendaraan, hutang and pembayaran in `apps/lavender-admin/` without any Supabase schema change.

**Architecture:** Reuse every existing RPC; write through PostgREST under the existing `ops|admin` RLS policies where the DB owns no computation (D-18). Filament stays custom `Page` + `Table` with action forms — no Eloquent model, no Resource.

**Tech Stack:** Laravel 13, Filament 5.12, PHPUnit 12, Livewire table tests with `Http::fake`.

**Spec:** this plan's design section, approved by Farrel 2026-12-08 (`docs/reports/admin-panel-v1.md` records the decisions).

## Global Constraints

- Panel is an HTTP client to Supabase only. No Postgres connection, no `service_role`, no `DB::`.
- DB owns a computation → RPC. Otherwise → PostgREST table write (D-18).
- No Supabase migration in this scope. No Eloquent `save()`. No Filament `Resource`.
- Payment insert only for an **ACTIVE rental** or an **AKTIF hutang** parent; a COMPLETED rental is refused in the UI.
- Hutang edit = `notes` only; `jumlah_awal`/`status` are payment-derived.
- Rental `tarif` is typed by the human. Never compute it from vehicle rates in PHP.

## Review Focus

- Creating a rental with a vehicle that is not `TERSEDIA` — options must not offer it, and a race must fail loudly via the DB/RPC, not silently double-book.
- A `LAINNYA` payment without `methodDescription` — the return/close screens read that field; form must require it.
- Creating a payment against a COMPLETED rental — must be unreachable, because hutang is not recomputed on a raw insert.
- Editing a hutang's `jumlah_awal` — must be unreachable (status desync, `trg_fn_recompute_hutang_status` only fires on payment writes).
- A Supabase 4xx (duplicate plate, RLS denial) — must surface as a danger notification and leave the table alive, never a 500.

---

### Task 1: Supabase write methods + page helpers

**Files:**
- Modify: `apps/lavender-admin/app/Services/Supabase/SupabaseClient.php`
- Modify: `apps/lavender-admin/app/Filament/Pages/SupabaseListPage.php`
- Test: `apps/lavender-admin/tests/Feature/SupabaseClientTest.php`
- Test: `apps/lavender-admin/tests/Feature/PanelActionsTest.php`

**Interfaces:**
- Produces: `SupabaseClient::insert(string $table, array $values): void`, `SupabaseClient::update(string $table, string $id, array $values): void`
- Produces: `SupabaseListPage::insertRow(string $table, array $values, string $success): void`, `SupabaseListPage::updateRow(string $table, string $id, array $values, string $success): void`

- [ ] **Step 1:** Write client tests: `insert` sends `POST https://supabase.test/rest/v1/users` with the snake_case body and `apikey` + `Authorization` headers; `update` sends `PATCH https://supabase.test/rest/v1/users?id=eq.user-1` with the patch body.
- [ ] **Step 2:** Run them — FAIL (methods missing).
- [ ] **Step 3:** Add the two methods to `SupabaseClient`, both routed through the existing private `request()`; `update` url-encodes the id. Add `insertRow`/`updateRow` to `SupabaseListPage` mirroring `callRpc`'s catch-and-notify body.
- [ ] **Step 4:** Run — PASS.
- [ ] **Step 5:** Commit.

### Task 2: Users, Vehicles, Hutang forms

**Files:**
- Modify: `apps/lavender-admin/app/Filament/Pages/UsersList.php`
- Modify: `apps/lavender-admin/app/Filament/Pages/VehiclesList.php`
- Modify: `apps/lavender-admin/app/Filament/Pages/HutangList.php`
- Test: `apps/lavender-admin/tests/Feature/PanelActionsTest.php`

**Interfaces:**
- Consumes: `insertRow` / `updateRow` from Task 1.
- Produces: table header actions `create_user`, `create_vehicle`, `create_hutang`; row actions `edit_user`, `edit_vehicle`, `edit_hutang`.

- [ ] **Step 1:** Add tests asserting the exact write: `users` POST body, `users?id=eq.user-1` PATCH body, `vehicles` POST/PATCH body with rates as ints, `hutang` POST body (`user_id`, `rental_id => null`, `jumlah_awal`, `notes`) and `hutang?id=eq.hutang-1` PATCH body of `['notes' => ...]` only.
- [ ] **Step 2:** Run — FAIL (actions missing).
- [ ] **Step 3:** Add the actions. Field lists exactly as the approved design: user `name, nickname, phone, is_mahasiswa, alamat, kontak_darurat, notes`; vehicle `name, plate, category (MOTOR|MOBIL), rate_6h, rate_12h, rate_24h, status (TERSEDIA|DISEWA|MAINTENANCE|TIDAK_AKTIF), tahun, gps, imei, notes`; hutang create `user_id (options from v_user_summaries), jumlah_awal, notes`, hutang edit `notes` only.
- [ ] **Step 4:** Run — PASS; `vendor/bin/pint --dirty --format agent`.
- [ ] **Step 5:** Commit.

### Task 3: Payments create, Rentals create

**Files:**
- Modify: `apps/lavender-admin/app/Filament/Pages/PaymentsList.php`
- Modify: `apps/lavender-admin/app/Filament/Pages/RentalsList.php`
- Test: `apps/lavender-admin/tests/Feature/PanelActionsTest.php`

**Interfaces:**
- Consumes: `insertRow` (Task 1), `callRpc` (existing).
- Produces: header action `create_payment`; header action `create_rental`.

- [ ] **Step 1:** Tests: payment for an ACTIVE rental posts `payments` with `rental_id`; payment for a hutang posts with `hutang_id` and no `rental_id`; rental create posts `rpc_create_rental` with a UUID `id`, camelCase payload and the typed `tarif`.
- [ ] **Step 2:** Run — FAIL.
- [ ] **Step 3:** Implement. Payment parent select encodes `rental:<id>` / `hutang:<id>` and offers only `v_rentals` rows with `status === 'ACTIVE'` plus `v_hutang` rows with `status === 'AKTIF'`; `methodDescription` is `requiredIf('method', 'LAINNYA')`. Rental create sends `jaminan => ['items' => []]`, `photos => []`, `km => null` when blank.
- [ ] **Step 4:** Run — PASS; `vendor/bin/pint --dirty --format agent`.
- [ ] **Step 5:** Commit.

### Task 4: Docs + full verification

**Files:**
- Create: `apps/lavender-admin/../..` no — `docs/reports/admin-panel-v1.md`, `docs/reports/admin-panel-v1-log.md`
- Modify: `docs/agents/components/admin-panel.md`, `docs/status.md`

- [ ] **Step 1:** Write the report pair: decision file (status, what this phase adds, D-18…D-21, open items, pointer to log) under 80 lines; log with the task returns.
- [ ] **Step 2:** Rewrite the admin-panel hard-rules row to D-18 and add the two traps (hutang status trigger-owned; no payment insert on COMPLETED rental).
- [ ] **Step 3:** Rewrite `docs/status.md`'s admin section — the panel is no longer "not started".
- [ ] **Step 4:** `php artisan test --compact`, `vendor/bin/pint --dirty --format agent`, `pnpm run docs:check` — all green.
- [ ] **Step 5:** Commit.
