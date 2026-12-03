# Doc conventions — the Two-File Rule

**Date:** 2026-07-30 · **Status:** approved by Farrel · **Owner:** doc/workflow layer, no product code

## Problem

Every LAVENDER doc is written for the next *agent* session. Farrel has to read agent-facing prose to
make human decisions, and the volume makes that impractical.

Measured 2026-07-30 (total lines, `Get-Content | .Count`):

| Doc | Lines |
|---|---|
| `docs/reports/v1-0-5.md` | **3944** |
| `docs/prd/PRD-8-editable-vs-readonly.md` | **738** |
| `docs/reports/v1-0-4.md` | 1687 |
| `docs/known-technical-debt.md` | 24 items, ~60 lines each |
| `docs/releases/v1-0-5.md` | 235 (against a ~40-line skeleton) |
| `CLAUDE.md` | 250 |

**Root cause, not "bad writing":** `docs/reports/<v>.md` is an append-only event log (① ② ②b ③ ②c ④ …)
that also carries a summary header. Logs and summaries have opposite update rules — a log is never
rewritten, a summary is rewritten every time. Mixing them in one file guarantees the summary rots.
Proof: the header block at `docs/reports/v1-0-5.md:12` still reads "Phase 2 — running" for a release
that published on 2026-07-30.

Second cause: the budget already exists in prose and is ignored. `docs/agents/pm.md:63` says "A release
doc is **thin**" and `v1-0-5.md` came out 235 lines against its own ~40-line skeleton.

## Design

**One rule, five applications.** Each doc family splits into a **decision file** (hard line budget,
*rewritten* on every update) and a **detail file** (unbounded, *appended* only). The asymmetric update
rule is the mechanism — it is what stops the summary rotting.

### 1. Release reports

| File | Budget | Owns | Update rule |
|---|---|---|---|
| `docs/reports/<v>.md` | **80 lines** | status · what shipped · decisions table · open items for Farrel · gates · pointer to log | rewritten each pass |
| `docs/reports/<v>-log.md` | none | pre-execution state · dispatch briefs · per-dispatch returns · findings · corrections | append-only |

Decisions become **one table row** (`D-n · call · [by-whom] · link to log`), not a `###` section with 20
lines of reasoning. Reasoning lives in the log.

> **Budget rationale — why 80 and not the 60 first proposed.** v1.0.5 carried ~18 decision rows
> (D-0…D-9, E-1…E-3, C-4, C-5, F-7, F-8, RG-1). At 60 lines the table would have to be truncated, which
> reintroduces the exact failure being fixed. 80 accommodates the largest release observed and is still a
> **49x** reduction on `v1-0-5.md`.

### 2. PRDs

- `docs/prd/PRD-N-<slug>.md` — **120 lines**: problem (≤5 lines) · BR table · AC table · scope ·
  known exceptions · open questions.
- `docs/prd/PRD-N-<slug>-notes.md` — unbounded: evidence, inventories, contrast math, **amendments**,
  superseded text.

Amendments edit the BR/AC tables **in place** with an `(A-1)` marker; the narrative of *why* goes to
notes. PRD-8 currently spends its first 258 lines on two amendments before reaching the problem
statement — that ordering is what this forbids.

### 3. Release plans

No second file. The PM skeleton at `docs/agents/pm.md:84-99` is already correct; it is only unenforced.
Budget **80 lines**. Overflow is a signal the content belongs in the PRD or the implementation plan.

### 4. Debt register

- `docs/known-technical-debt.md` → a **table, 100 lines**: `# · title · status · owed by · detail`.
  **`status`** is one of `open` / `partially paid` / `✅ struck`; **`owed by`** is a release
  (`v1.0.6`, `v1.1`) or `—`.
- Items with substantive prose → `docs/debt/<n>-<slug>.md`. Closed/tombstoned items stay as rows only.

> **Column correction — `blast radius` is dropped.** It was in the first draft because PM triages
> ride-alongs on it (`docs/agents/pm.md:30-34`). But the source file does not carry it: only a handful of
> items state blast radius in prose (#1 "too wide for a polish release"), and the other ~20 would have to
> be **invented** by whoever does the migration. Fabricating a triage field is a worse failure than not
> having one. `owed by` replaces it — that value *is* present in the source (#7 → v1.1, #22 → v1.0.6,
> #24 → v1.0.6). PM may add blast radius later, item by item, as a judgment call with Farrel.
- Items with substantive prose → `docs/debt/<n>-<slug>.md`. Closed/tombstoned items stay as rows only.

24 items today. As rows: ~24 lines + header. Debt #1 alone is currently ~60 lines.

### 5. CLAUDE.md

Trap blocks (the 🔴 / ⚠️ blockquotes) move to `docs/traps.md`, imported with `@docs/traps.md` — the
same mechanism `@docs/global-rules.md` already uses. Budget **220 lines**.

The eight trap blocks to extract, by current line number:
`41–46` (DetailSewaScreen) · `67–70` (open the screenshot) · `115–120` (Controls vs Fields tokens) ·
`122–128` (the audit is blind to a near-miss) · `172–175` (jest cwd) · `184–187` (never bump `version`) ·
`201–205` (`CREATE OR REPLACE`) · `219–222` (`SECURITY DEFINER` is not enough).

> **Budget rationale — the number moved twice, and the second move is the honest one.** First proposed
> 130, then 200. Counting the blocks above exactly: **~40 lines**, not the ~60 I estimated and nowhere
> near 120. 250 − 40 + 2 pointer lines ≈ **212**, so even 200 is unreachable without moving operational
> reference (Commands, DB migrations, Windows notes) — rejected below. Budget is **220**.
>
> **Lines 24–33 and 35–39 stay in CLAUDE.md.** They are the *open v1.0.5/v1.0.4 obligations*, not traps
> — they are the single highest-value thing in the file for Farrel. An earlier draft listed them as
> extractable; that was wrong.
>
> **State this plainly: CLAUDE.md gains the least of the five, and 250 → ~212 is not a win.** The value
> is that the eight traps become one readable set in `docs/traps.md` instead of eight interruptions in a
> reference doc. The budget only prevents regrowth. The real win in this whole design is
> `docs/reports/` at 3944 → 80.

> ⚠️ **Honest caveat: this saves *reading*, not tokens.** `@`-imports are loaded into every session's
> context regardless of which file they live in. Splitting CLAUDE.md makes it navigable for Farrel; it
> does **not** reduce context size. Do not claim otherwise.

**Not extracted:** Commands, Database Migrations, Windows Notes, Stack, Key Paths stay in CLAUDE.md.
They are operational reference, they are already table/code-block shaped, and moving them buys nothing
(see caveat above).

### 6. Enforcement

- **`docs/doc-conventions.md`** — the normative rule. Mirrors `docs/field-box-convention.md`, a pattern
  this repo already trusts. Linked from CLAUDE.md's *Where work lives* table.
- **`docs/agents/{lead,pm,product}.md`** — `## Output` sections rewritten to mandate the split + budget.
  `lead.md:40-46` ("Required release-report contents") is rewritten to route each item to decision file
  or log.
- **`scripts/check-doc-budgets.mjs`** + root `pnpm run docs:check`. Manual run only — **not** wired to a
  pre-commit hook or CI, by Farrel's call.

## The budget script

Node 22+ (already the root `engines` floor), zero dependencies. Root `package.json` has no `scripts`
block today; one is added.

**Counts total lines.** Exits `1` if any budgeted file is over, printing `path · actual / budget · (+over)`.

**What is budgeted:**

| Location | Budgeted | Exempt |
|---|---|---|
| `docs/reports/` | `v<x>-<y>-<z>.md` only | `-log.md`, `-tests.md`, `-visual-audit.md`, `-dispatch-*.md`, `-lead-session-*.md` |
| `docs/releases/` | everything | `README.md` |
| `docs/prd/` | `PRD-*.md` | `*-notes.md` |
| repo | `docs/known-technical-debt.md`, `CLAUDE.md` | — |

**Grandfathering — load-bearing.** Farrel's scope call is *future output only*. Without an explicit
exemption list the script is red on first run and everyone learns to ignore it. The 14 files
over budget on 2026-07-30 are listed in the script by name with their line count at time of
grandfathering:

`docs/reports/`: `v1-0-3.md` (704) · `v1-0-4.md` (1687) · `v1-0-5.md` (3944)
`docs/releases/`: `v1-0-2.md` (335) · `v1-0-3.md` (198) · `v1-0-4.md` (185) · `v1-0-5.md` (235)
`docs/prd/`: `PRD-1` (244) · `PRD-2` (146) · `PRD-4` (219) · `PRD-5` (195) · `PRD-6` (436) · `PRD-7` (165) · `PRD-8` (738)

`docs/known-technical-debt.md` and `CLAUDE.md` are **not** grandfathered — they are restructured in this
work, so they must pass.

`docs/prd/PRD-3` (88) is already under budget and needs no entry.

## Scope

**In:** the six items above. **Out:** handoff prompts (`docs/handoff-prompts/`, 341–486 lines each —
excluded by Farrel); rewriting any closed per-release artifact; `docs/superpowers/plans/` and `specs/`;
any product code.

**Per-release artifacts adopt the split from v1.0.6 forward.** `docs/reports/v1-0-5.md` stays at 3944
lines. Farrel confirmed. Standing docs (`CLAUDE.md`, `docs/known-technical-debt.md`) are restructured
now, because "future output" is meaningless for a file that is never regenerated — Farrel confirmed this
reading on 2026-07-30.

## Verification

| Step | Verification |
|---|---|
| `docs/doc-conventions.md` written | reads as normative; linked from CLAUDE.md |
| Playbooks updated | `lead.md`/`pm.md`/`product.md` `## Output` state the split + the number |
| Debt register split | `check-doc-budgets` passes it; every `docs/debt/<n>-*.md` reachable from a row; no item's content lost (24 rows in, 24 rows out) |
| CLAUDE.md split | `@docs/traps.md` resolves; every trap present in exactly one file; budget passes |
| Script | passes on a clean tree (grandfathering correct); fails on a deliberate over-budget file; the failure names the file and the overage |

**Non-negotiable:** no trap text, debt item, or decision may be lost in a move. Content is *relocated*,
never summarized away — every extraction is verified by diffing the moved text, not by reading the
result.

## Rejected

- **Decision box on top of the existing file** — the stale header at `v1-0-5.md:12` is the evidence it
  fails. One file cannot hold two opposite update rules.
- **Hard budgets with no second file** ("just write less") — the D-numbered decisions and trap rationales
  are load-bearing; deleting them loses real information.
- **Retrofitting closed history** — no payoff; nobody reads v1.0.3's report.
- **Pre-commit / CI hook for the budget script** — a blocked commit at the wrong moment is its own pain.
- **A token-count budget instead of lines** — line count is exact and reproducible; token count varies by
  tokenizer and gives no actionable "move this section" signal.
