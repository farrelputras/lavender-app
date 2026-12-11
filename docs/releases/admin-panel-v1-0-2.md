# Admin panel v1.0.2 — Import sewa, close sewa

- **Status:** scoped 2026-12-09 `[by-Farrel]` — **unblocked**: v1.0.1 closed 2026-12-09. Next up; not started.
- **Delivers:** **PRD-11** (`docs/prd/PRD-11-sewa-bulk-import.md`) + **PRD-12**
  (`docs/prd/PRD-12-panel-return-process.md`, detail: `…-notes.md`) — authoritative requirements +
  acceptance. Not restated here.
- **Baseline = v1.0.1 closed:** panel suite green at v1.0.1's final **59 / 262** (the "42" was that
  release's *start*) and migration `20261209102217` applied to Supabase. Re-measure before dispatch; both
  PRDs still say "39".
- **Also rides along:** PRD-12 OQ-3 — stale line `docs/agents/components/admin-panel.md:41` ("all seven
  write RPCs return VOID"; `rpc_close_rental` returns `jsonb`). Docs-only, corrected in the same pass.
  **No debt-register item earns a seat:** #25 is deferred by Farrel, #2/#13 are mobile-side.
- **Ships as:** panel code only — no migration, no RPC, no new `SupabaseClient` method, no OTA/APK/
  hosting. Rollback = `git revert`; rentals already created/closed by it are **not** rolled back.
- **Sequencing:** v1.0.1 ships first — PRD-11's widened template writes the snapshot columns v1.0.1
  adds, and PRD-12's first action column builds on PRD-9's table. Inside v1.0.2: **PRD-12 first**
  (priority tinggi: panel cannot close a sewa today), PRD-11 second. One delivery, one click-through.
- **Implementation plan (the HOW):** owed — `docs/superpowers/plans/2026-12-…-admin-panel-v1-0-2.md`.

## Scope — in / cut

**All of PRD-11 and PRD-12 ships.** Nothing is cut; two PRD texts are stale and Product owes the fix
(Open decisions ①–②).

- 🔴 **PRD-11 OQ-1 answered: template is widened** (Farrel, 2026-12-09) — 14 columns plus PRD-10's
  required `penyewa_hp` and the snapshot fields (NIM, kampus, alamat, teman nama/HP, jaminan, DP). A
  14-column import would create a rental the form itself refuses. **BR-3 / BR-5 / AC-2 / AC-10 do not
  yet list these columns** — Product amends before the Lead plan is written.
- **PRD-11 OQ-2 answered by sequencing:** PRD-10 ships in v1.0.1, so BR-4's *after PRD-10* branch
  applies — `penyewa` passes through as `penyewa_nama`, no `users` lookup. Only `kendaraan` resolves.
- **PRD-11 OQ-5: accept the blocking request.** 500 sequential RPCs in one HTTP request; no queue, no
  lower cap. Recorded as a ceiling in the plan, not hidden.
- **PRD-12 OQ-2 answered by sequencing:** PRD-9 ships in v1.0.1 on the same table — no merge needed,
  PRD-12 adds only the first action column.
- **PRD-12 OQ-1 is not a scope call.** Panel keeps `tarif + add_on` / `discount` prefill; whether the
  mobile prefill is a bug stays Farrel's open question.
- **Two PRDs, one file.** Both edit `RentalsList.php` (verdict: same release, not a conflict — PRD-12
  column and PRD-11 header action touch different regions; sequential dispatches, one owner).
- **Ride-along blast radius:** the playbook line is prose only.

## Out of scope (pointers only)

| Item | Where |
|---|---|
| XLSX/Excel, multi-sheet, undo, batch ids, Filament `ImportAction` | PRD-11 §Out of scope |
| Return photos, bensin suggestion, editing a running rental, payment on COMPLETED | PRD-12 §Out of scope |
| `anon` can read three views | `known-technical-debt.md` #25 — deferred by Farrel, do not touch |
| PRD-9/PRD-10 leftovers, mobile OTA, mobile "—" on `RentalDetailScreen` | `admin-panel-v1-0-1.md` |
| Hosting the panel | `docs/status.md` — no release |

## Release gates (verify & rollback)

- [ ] **`php artisan test` green in `apps/lavender-admin/`** — v1.0.1 baseline + PRD-11 AC-3…AC-10 and
      PRD-12 AC-1/AC-4/AC-7/AC-9. AC-11's "39 test" is stale; the gate is *no test lost*.
- [ ] **Pint `--dirty` clean** on touched files; `pnpm run docs:check` green.
- [ ] **`rental-math-reviewer` sign-off** on the close page's payload: panel sends typed numbers only —
      no `total_bill`, `Sisa` or hutang arithmetic in PHP (PRD-12 BR-6).
- [ ] **Preview writes nothing** (PRD-11 AC-3/AC-8): row counts before/after preview identical,
      asserted live, not only faked in tests.
- [ ] **Self-cleaning live smoke test**, row counts back to baseline: import 3 rows → close one through
      the panel → confirm `COMPLETED`, one `payments` row, one `hutang` iff Sisa > 0, vehicle `TERSEDIA`
      → delete rentals and hutang. Second run with a 100-row file answers PRD-11 OQ-3 (preview table
      renders, file does not hang the page).
- [ ] **Browser click-through** — the import preview and the return page are new screens; a green suite
      is not proof they render.
- [ ] **Docs in the same pass:** `docs/versions`-free — `docs/status.md` admin section; the
      `admin-panel.md:41` correction; PRD-11/PRD-12 status lines → point here; this file's outcome.

## Open decisions

| # | Question | Owner |
|---|---|---|
| ① | PRD-11 BR-3/BR-5/AC-2/AC-10 still list 14 columns; widened template is decided. Amend to the 8 new columns before the plan. | Product |
| ② | Both PRDs say "39 test" and "not scheduled, no release assigned". Restate to the v1.0.1 baseline and point at this release. | Product |
| ③ | ✅ **Resolved 2026-12-09** — `docs/status.md` now records PRD-9/PRD-10 as delivered v1.0.1. Still stale there: PRD-11/PRD-12 read "designed, not scheduled" — this file supersedes that line. | Product |

## Implementation outcome

Filled at ship time — date, test count, ARs completed, deviations, click-through, whether any import was
truncated at 500 rows.
