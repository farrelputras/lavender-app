# Admin panel v1.0.1 — release report

- **Release plan:** `docs/releases/admin-panel-v1-0-1.md`
- **Requirements:** `docs/prd/PRD-9-sewa-table-findability.md` · `docs/prd/PRD-10-buat-sewa-form.md`
- **Implementation plan:** `docs/superpowers/plans/2026-12-09-admin-panel-v1-0-1.md`
- **Measured baseline, full dispatch briefs, risks:** `docs/reports/admin-panel-v1-0-1-log.md`
- **Lead session:** `9router/free-to-paid` — deviation from `docs/agents/lead.md`'s Fable/Opus rule; same
  deviation Farrel accepted for admin-panel v0 (D-9). **Approval still required.**
- **Status:** ▶ **Phase 2 — shipped to the DB, one gate left.** Migration `20261209102217_admin_panel_v1_0_1.sql`
  pushed and applied 2026-12-09 (local = remote), verification script passed every section A–F on
  production. **Farrel owes one browser click-through**; then the release plan's outcome section closes.
- **Test record:** `docs/reports/admin-panel-v1-0-1-tests.md` — verdict **pass-with-gaps** (the gaps are
  the gates below, not failures).
- **Not a release:** local dev only — no OTA, APK, `version`, channel or hosting.

## Pre-execution state (measured 2026-12-09, by running the commands)

| Fact | Value |
|---|---|
| Branch / HEAD | `master` · `1ca8d5e docs(admin): scope release v1.0.1, sync status with PRD-9` |
| Working tree | **not clean** — one untracked `pnpm-lock.yaml` at the repo root (4.6 KB, Dec 8). Stale: the root workspace uses `package-lock.json`. Not ours; not committed |
| Panel suite | **42 passed / 152 assertions** (2.3 s) — release doc says 39; `008ddc0` added 3 tests |
| Pint baseline | **not clean** — `bootstrap/providers.php`, 3 fixes (`fully_qualified_strict_types`, `line_ending`, `single_line_after_imports`). Pre-existing, untouched by this release |
| Latest migration | `20260721150806_close_rental_exclude_deleted_payments.sql` → new file is `20261209…` |
| Current bodies | `rpc_create_rental` = `20260720103317_rpc_auth_gate_hardening.sql:124` · `v_rental_list` = `0010` (+`0011` grant) · `v_hutang` = `0014:94` · `v_rentals_due_today` = `0005:162` |
| `connectTimeout` | literal `3` at `apps/lavender-admin/app/Services/Supabase/SupabaseClient.php:87` — **not** config |
| Views joining `users` | exactly the three PRD-10 BR-11 names; `v_rentals` does not join `users` → BR-11's set is complete |

## Execution plan (awaiting approval)

| # | Subagent (model) | Brief |
|---|---|---|
| ① | `developer-backend` (sonnet) | `component: admin-panel` — one migration (7 columns, 2 `DROP NOT NULL`, 3 views, `rpc_create_rental` additive), self-cleaning verification SQL, `connectTimeout(10)` |
| ② | `developer-frontend` (sonnet) | `component: admin-panel` — `RentalsList`: 3 vehicle columns + search/filter/sort (PRD-9), five-Section paper form + payload (PRD-10), Livewire tests |
| ③ | `rental-math-reviewer` | `rpc_create_rental` old body vs new, for PRD-10 AC-4/AC-5 and debt #9 |
| ④ | `tester` (sonnet) | AC coverage matrix vs both PRDs, full suite, `docs:check` |

**Sequencing:** ① → ③ (parallel with ②) → ② → ④ → Lead verification → Farrel's `db push` + verification
script + browser click-through. **Brokered contract: no new `SupabaseClient` method** (PRD-9 BR-8). The only
cross-developer agreement is the payload keys — `penyewaNama, penyewaNim, penyewaKampus, penyewaPhone,
penyewaAlamat, temanNama, temanPhone`, plus `vehicle_category` last in `v_rental_list` — fixed in the
implementation plan so both developers code to one shape. Owning: backend owns `supabase/` +
`SupabaseClient.php`; frontend owns `app/Filament/` + its tests.

## Release gates (adjusted for the measured baseline)

- [x] `php artisan test` green — **59 passed / 262 assertions** (42 baseline + 11 frontend + 6 tester).
- [x] Pint clean **on every file this release touches** (`--dirty`). The 3 pre-existing
      `bootstrap/providers.php` issues are recorded, not fixed — outside scope.
- [x] `npx supabase migration list --linked` — `local = remote = 20261209102217`; no drift, no unapplied
      file. `v_rental_list` read under an `admin` identity with `vehicle_category` non-null on all 10 rows
      (script A1–A3).
- [x] `rental-math-reviewer` sign-off on `rpc_create_rental` — **approve-with-notes**, no push-time math risk.
- [x] Self-cleaning live smoke test (`docs/verification/admin-panel-v1-0-1.sql`) — **every section A–F
      passed on production**, row counts back to baseline, 0 helpers left. Values in the log.
- [ ] First browser click-through of the Filament screens — modal sections, filter chrome, three columns.
- [x] Docs: `docs/status.md`, the component trap, PRD-10 `(A-1)` + notes, PRD-9/PRD-10 status lines.
      The release plan's outcome section is owed **after** the push.

## Checked claims — Lead re-ran, not quoted

| Commit | Reported | Lead measured |
|---|---|---|
| `2dedff2` backend | 6 files, 42/42 | ✅ 6 files, 42/42, pint ok on the changed file |
| `9fa5607` header fix | one file, +2/−1 | ✅ in the log |
| `be16d9f` A-1 docs | 3 files, docs:check pass | ✅ 12 files within budget |
| `aada75f` frontend | 3 files, 53/237 | ✅ 53/237, pint ok |
| `0d8f5c0` tester | 59/262, verdict pass-with-gaps | ✅ 59/262 (4.1 s), docs:check ok |

Docs written **concurrently by Farrel** (`3de2ab1`, `96d68b5`) are his; this report does not claim them.

## Decisions

| D-n | Call | By |
|---|---|---|
| D-27 | **One migration carries both PRDs**; the release doc's rationale was wrong (`CREATE OR REPLACE VIEW` with a missing column **errors**, it does not silently drop it). The one-file rule stands on ordering, not silence. Header corrected. | `[by-agent]` |
| D-28 | **Optional snapshot fields never travel as `""`.** `->>` turns only an absent key/JSON null into SQL NULL, so a blank string would defeat `COALESCE` and render a blank borrower name. Form omits or nulls blanks; whitespace counts as blank; one test pins it. | `[by-agent]` |
| D-29 | `v_hutang` needs `LEFT JOIN rentals` (it had no `r` alias) to reach `penyewa_nama`; PK join, no fan-out, soft-delete filter untouched. | `[by-agent]` |
| D-30 | Reviewer: **approve-with-notes** — guard byte-identical, two additive hunks, `deleted_at IS NULL` preserved, `total_bill`/`total_paid` unchanged. | `[by-agent]` |
| D-31 | **Ship v1.0.1 as scoped; the null-`userId` fix is v1.0.6 content.** Interim rule: no userless rentals for real borrowers until that OTA ships. PRD-10 BR-13 amended `(A-1)`; full trace in the log. | `[by-Farrel]` |
| D-32 | **`due_at` is derived when left blank** (`start_at + paket`), because the column is `NOT NULL` while PRD-10 BR-14 treats the field as optional. Mirrors mobile's `addDuration`; no money math involved. | `[by-agent]` |
| D-33 | *Keperluan* writes to the existing `notes`; *Renc lama sewa* / *Jam sewa* / *BBM* map to `paket_hari` / `paket_jam` / `bensin_kotak` — labels only, no new columns (PRD-10 OQ-2 unresolved). | `[by-agent]` |
| D-34 | Tester verdict **pass-with-gaps**: 10 ACs closed, 5 partially (panel half proven, DB/browser half is a gate), 4 DB/browser-only. The gaps are this release's own outstanding gates, not failures. | `[by-agent]` |

## Risks for Farrel's call

- 🔴 **HIGH — mobile has no null-`userId` path (decided, D-31).** Traced: `translators.ts:58` casts
  `user_id` to `string`; `getUserSummary(null)` builds `id=eq.null`, PostgREST 400s, the connector throws,
  `load()` has no `catch`, so `setLoading(false)` never runs. **A userless rental leaves
  `RentalDetailScreen` and `PengembalianScreen` on a perpetual spinner** — not the "—" PRD-10 BR-13
  claimed; lists are safe. Fixed as v1.0.6 content; PRD-10 amended `(A-1)`; interim rule recorded.
- Migration is static-checked only — the first `db push` is its first execution.

## Approval

- [x] `[by-Farrel]` execution plan approved **2026-12-09** — all four dispatches, `9router/free-to-paid`
      Lead deviation re-confirmed (same as D-9), Pint gate scoped to `--dirty` (the 3 pre-existing
      `bootstrap/providers.php` issues stay untouched).
