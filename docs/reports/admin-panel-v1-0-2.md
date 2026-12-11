# Admin panel v1.0.2 — release report

- **Release plan:** `docs/releases/admin-panel-v1-0-2.md` · **Requirements:** `docs/prd/PRD-12-panel-return-process.md` (+`-notes.md`) · `docs/prd/PRD-11-sewa-bulk-import.md`
- **Implementation plan:** `docs/superpowers/plans/2026-12-11-admin-panel-v1-0-2.md` · **Test record:** `docs/reports/admin-panel-v1-0-2-tests.md` (pass-with-gaps; every gap is a live/browser gate, none a defect)
- **Baseline, dispatch briefs, per-dispatch findings, routing record:** `docs/reports/admin-panel-v1-0-2-log.md`
- **Lead session:** `9router/free-to-paid` — Fable/Opus never available; same deviation accepted for v0 (D-9) and v1.0.1.
- **Status:** ✅ **Complete 2026-12-11** — `87 / 393` tests, reviewer sign-off, scope-guard clean, **all live
  gates closed**: verification SQL A–G + Z passed on production with row counts restored, and the live suite
  (9 / 78) proved the no-hutang half. Local dev only — no hosting/OTA/APK.

## Post-execution state (measured by the Lead, not quoted)

| Fact | Value |
|---|---|
| Commits | `c57ac52` PRD-12 · `608b132` tujuan-null + `?rental=` path · `4aef34a` PRD-11 · `b5e1c78` BBM cap · `c82426a` tests |
| Panel suite | **87 passed / 393 assertions, 0 risky** (baseline 59 / 262) |
| Pint `--dirty` · `pnpm run docs:check` | clean · green (12 within budget, 14 grandfathered) |
| Scope guard | `git diff 00aad23..HEAD -- supabase/ app/Services/ apps/lavender-ops-mobile/` → **empty**. No migration, RPC, client method or mobile file |
| Working tree | only this release's four untracked doc files — **not committed** |

## Execution record

Four dispatches in planned order plus two developer follow-ups; the `developer-backend` dispatch was dropped — nothing here owns schema (D-35). ① delivered the return page, ③ reviewed it independently (approve-with-notes), ② delivered the import, ④ built the AC matrix and closed ③'s coverage gap.

**Problems and solutions.** (1) The brokered key `description` was wrong; the body reads `methodDescription` — the developer followed the body, not the table. (2) ②'s first attempt died on the provider's free-usage quota mid-work; the partial tree was measured (84 green, coherent) and **resumed**, not restarted. (3) ③'s MEDIUM (BBM uncapped on "Buat sewa" while the return page caps at 8) was escalated and fixed in one line. (4) ④ proved AC-6 structurally: one `createPayload()`, two call sites, so an imported rental cannot drift from a hand-typed one.

**Bottlenecks.** Model routing, self-inflicted: no Sonnet, then `opencode-go` without an API key, then the free tier's quota. Farrel un-pinned subagent models (D-44) and the last dispatch inherited the session. No agent produced rework.

## Decisions

| D-n | Call | By |
|---|---|---|
| D-35 | No `developer-backend` dispatch — no schema, RPC or client code in this release. | `[by-agent]` |
| D-36 | Import reuses the create form's payload builder (one `createPayload()`, two call sites); a second key list guarantees AC-6 drift. | `[by-agent]` |
| D-37 | One verification script (A–G + Z), owned by ① and extended by ②, not three files. | `[by-agent]` |
| D-38 | **Build as scoped**; userless rentals from the import accepted, mobile re-adjusted later. | `[by-Farrel]` |
| D-39 | No Sonnet → developers/tester on available models. Superseded by D-44. | `[by-Farrel]` |
| D-40 | Payment description key is `methodDescription`, not the plan's `description`; the deployed body is the authority. Plan corrected. | `[by-agent]` |
| D-41 | Preview clamps tagihan `max(0, …)` to mirror the body's `GREATEST(0, …)` and does not clamp Sisa — matching `:106`/`:125`. **PRD-12 BR-7's text omits the clamp**; behaviour correct, Product owes the wording. | `[by-agent]` |
| D-42 | **`maxValue(8)` on the "Buat sewa" BBM field** — 1-line deviation from PRD-11 BR-13; a 9-box rental could not otherwise be closed from the panel. | `[by-Farrel]` |
| D-43 | ② resumed from the dead attempt's partial tree after measuring it, instead of re-running the dispatch. | `[by-agent]` |
| D-44 | Subagent model routing **un-pinned** in `.opencode/agents/`; dispatches inherit the session model. | `[by-Farrel]` |
| D-45 | The new live no-hutang close test is **written, not executed** — no credentials, production forbidden. A gate, not coverage. | `[by-agent]` |

## Release gates

- [x] `php artisan test` green — **87 / 393**, no test lost from the 59 baseline
- [x] Pint `--dirty` clean on touched files; `pnpm run docs:check` green
- [x] `rental-math-reviewer` sign-off — **approve-with-notes**: zero computed money in the request, exact key parity, preview reproduces the body, hutang entirely in the RPC
- [x] **Preview writes nothing — live row counts** (PRD-11 AC-3/AC-8) — closed live 2026-12-11:
      preview of 3 valid rows and of a 500-row file left `rentals 10 · payments 7 · hutang 1 · charges 5 ·
      TERSEDIA 22` identical before and after
- [x] **Live smoke test** `docs/verification/admin-panel-v1-0-2.sql` (A–G + Z) — **passed on production
      2026-12-11**: every section green, AC-6 parity `total_bill` 390000 on both sides, sweep all zero,
      `TEST_V102` rows 0, helpers 0
- [x] **Browser click-through** — closed live 2026-12-11 (Lead, Chrome DevTools): first column holds
      the return button on ACTIVE rows only, `Buat sewa` + `Impor sewa` side by side, return page renders
      context + prefill + *pratinjau* Rp 30.000, a COMPLETED rental's URL redirects to the list, template
      downloads as 22 CRLF columns, 501 rejected with the message, 500 accepted and previewed
- [x] **New live test** `test_a_close_that_clears_the_bill_creates_no_hutang…` — **passed**: full live suite
      **9 tests / 78 assertions** in 46.9 s; production counts back to `10 / 7 / 1 / 5`, zero tagged rows
- [x] Docs same pass: `admin-panel.md:41` corrected (`rpc_close_rental` returns `jsonb`), `docs/status.md`, both PRD status lines, this release's outcome

## Open items for Farrel

1. **Run the four live gates**, then fill the release outcome and close it. Nothing else blocks.
2. **OQ-5 ceiling** (500 sequential RPCs, one HTTP request) untested end to end; failure mode is `max_execution_time`, not data loss.
3. **PRD-12 BR-7** wording (D-41) — Product one-liner, no code change. **PRD-12 OQ-1** (mobile prefill) stays his.
4. 🔴 **v1.0.1 interim rule stands**: imported rentals are userless, so Mom's mobile detail/return screens spin until the v1.0.6 OTA. Run-sheet rule, not a code guard (D-38).

## Approval

✅ Approved 2026-12-11 `[by-Farrel]` (plan, D-38, D-39). Implementation complete; only the live gates remain, and they need Farrel's machine.
