# Admin panel v1.0.2 — Import sewa, close sewa

- **Status:** ✅ **Closed 2026-12-11** — `87 / 393` tests, reviewer signed off, every live gate passed on
  production (verification SQL A–G + Z, 9/78 live tests, browser click-through).
  Record: `docs/reports/admin-panel-v1-0-2.md`.
- **Delivers:** **PRD-11** (`docs/prd/PRD-11-sewa-bulk-import.md`) + **PRD-12**
  (`docs/prd/PRD-12-panel-return-process.md`, detail: `…-notes.md`) — authoritative requirements +
  acceptance. Not restated here.
- **Baseline = v1.0.1 closed:** panel suite green at v1.0.1's final **59 / 262** and migration
  `20261209102217` applied to Supabase.
- **Also rides along:** PRD-12 OQ-3 — the stale line `docs/agents/components/admin-panel.md:41` ("all seven
  write RPCs return VOID"), corrected in this pass: six return `VOID`, `rpc_close_rental` returns `jsonb`.
- **Ships as:** panel code only — no migration, no RPC, no new `SupabaseClient` method, no OTA/APK/
  hosting. Rollback = `git revert`; rentals already created/closed by it are **not** rolled back.
- **Implementation plan (the HOW):** `docs/superpowers/plans/2026-12-11-admin-panel-v1-0-2.md`.

## Scope — in / cut

All of PRD-11 and PRD-12 shipped. Nothing cut. Settled during scoping:

- 🔴 **PRD-11 OQ-1 answered: template is widened** `[by-Farrel]` 2026-12-09 — the 8 snapshot columns ride
  along, 22 columns total. Product applied `(A-1)` to BR-3/BR-5/AC-2/AC-10 before the plan was written.
- **PRD-11 OQ-2 answered by sequencing:** PRD-10 shipped in v1.0.1, so `penyewa` passes through as
  `penyewa_nama`, no `users` lookup. Only `kendaraan` resolves.
- **PRD-11 OQ-5: the blocking request is accepted.** 500 sequential RPCs in one HTTP request; no queue, no
  lower cap. Recorded as a ceiling — the failure mode is PHP `max_execution_time`, and it stays untested.
- **PRD-12 OQ-2 answered by sequencing:** PRD-9 shipped in v1.0.1 on the same table; PRD-12 adds the first
  action column only.
- **Two PRDs, one file, one owner:** both edit `RentalsList.php`; sequential dispatches, no conflict.
- **One approved deviation:** `maxValue(8)` added to the "Buat sewa" BBM field (D-42) — PRD-11 BR-13 froze
  that form, but a 9-box rental could not otherwise be closed from the panel.

## Out of scope (pointers only)

| Item | Where |
|---|---|
| XLSX/Excel, multi-sheet, undo, batch ids, Filament `ImportAction` | PRD-11 §Out of scope |
| Return photos, bensin suggestion, editing a running rental, payment on COMPLETED | PRD-12 §Out of scope |
| `anon` can read three views | `known-technical-debt.md` #25 — deferred by Farrel, do not touch |
| PRD-9/PRD-10 leftovers, mobile OTA, mobile "—" on `RentalDetailScreen` | `admin-panel-v1-0-1.md` |
| Hosting the panel | `docs/status.md` — no release |

## Release gates (verify & rollback)

- [x] **`php artisan test` green** — **87 passed / 393 assertions**, no test lost from 59 / 262.
- [x] **Pint `--dirty` clean** on touched files; `pnpm run docs:check` green.
- [x] **`rental-math-reviewer` sign-off** — approve-with-notes: typed numbers only, no `total_bill`/`Sisa`/
      hutang arithmetic in PHP, preview reproduces the body's `GREATEST(0, …)`.
- [x] **Preview writes nothing** (PRD-11 AC-3/AC-8) — proven live 2026-12-11: row counts identical across a
      3-row and a 500-row preview.
- [x] **Self-cleaning live smoke test** (A–G + Z) — **passed on production 2026-12-11**, counts restored,
      zero fixtures, zero helpers.
- [x] **New live test** `…creates_no_hutang…` — **passed**: live suite 9 tests / 78 assertions.
- [x] **Browser click-through** — done live 2026-12-11 (Lead, Chrome DevTools): ACTIVE-only first column,
      return page + prefill + preview, COMPLETED URL refused, template = 22 CRLF columns, 501 rejected,
      500 previewed, zero console errors.
- [x] **Docs in the same pass** — `admin-panel.md:41`; `docs/status.md`; both PRD status lines; this file.

## Open decisions

| # | Question | Owner |
|---|---|---|
| ① | ✅ Product amended PRD-11 BR-3/BR-5/AC-2/AC-10 to the widened 22-column template `(A-1)`. | closed |
| ② | ✅ Both PRDs restated to the 59-test baseline and point at this release. | closed |
| ③ | ✅ `docs/status.md` records PRD-9/PRD-10 as delivered v1.0.1; PRD-11/PRD-12 now read delivered here. | closed |

## Implementation outcome

**2026-12-11.** Five commits (`c57ac52`, `608b132`, `4aef34a`, `b5e1c78`, `c82426a`); suite **87 / 393**,
0 risky. **Every AC of both PRDs is closed** — the panel surface by tests, the DB half by
`verification/admin-panel-v1-0-2.sql` A–G + Z on production (AC-6 parity `total_bill` 390000 on both the
imported and the hand-entered rental), the no-hutang half by the live suite (9 / 78), and the visual half by
the browser click-through.

**Deviations:** payment key `methodDescription` (the plan's `description` was wrong — D-40); preview clamps
`max(0, …)` as the body does (D-41, PRD-12 BR-7 owes the wording); `maxValue(8)` on the create form
(D-42, `[by-Farrel]`). **No import was truncated at 500 rows** — the cap rejects 501+ before any RPC.

**Still open:** PRD-12 BR-7 wording (Product) · PRD-12 OQ-1 (Farrel) · the 500-RPC ceiling, untested end
to end · the v1.0.1 interim rule now covers imported (userless) rentals until the v1.0.6 OTA ships.
