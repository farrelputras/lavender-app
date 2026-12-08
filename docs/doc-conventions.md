# Doc conventions — the Two-File Rule

🔴 **Normative.** Read before writing or restructuring any doc in `docs/`.
Design + rationale: `docs/superpowers/specs/2026-07-30-doc-conventions-design.md`.

## The rule

Every doc family splits into two files:

- A **decision file** — hard line budget, **rewritten** on every update. What Farrel reads to decide.
- A **detail file** — unbounded, **appended** only. What the next agent session reads for context.

The asymmetric update rule is the whole mechanism. A log is never rewritten; a summary is rewritten
every time. Put both in one file and the summary rots — proven by `docs/reports/v1-0-5.md:12`, whose
header still read "Phase 2 — running" after the release had published.

## The families

| Decision file | Budget | Detail file |
|---|---|---|
| `docs/reports/<v>.md` | **80** | `docs/reports/<v>-log.md` |
| `docs/prd/PRD-N-<slug>.md` | **120** | `docs/prd/PRD-N-<slug>-notes.md` |
| `docs/releases/<v>.md` | **80** | — (overflow belongs in the PRD or the plan) |
| `docs/known-technical-debt.md` | **100** | `docs/debt/<n>-<slug>.md` |
| `docs/status.md` | **80** | — (open items are rewritten, never appended; closed ones go to the ledger) |
| `CLAUDE.md` | **220** | `docs/traps.md` (referenced, **not** `@`-imported — an import would keep the whole file in every session) |

Exempt from every budget: `-log.md`, `-notes.md`, `-tests.md`, `-visual-audit.md`, `-dispatch-*.md`,
`-lead-session-*.md`, `docs/releases/README.md`, and everything under `docs/superpowers/`.

## Enforcement

```powershell
pnpm run docs:check     # from the repo root
```

Manual only — not a commit hook, not CI. 14 files written before this convention are grandfathered by
name in `scripts/check-doc-budgets.mjs`. **Adding a file to that list to silence the check is a breach,
not a fix**; the correct move is always to relocate detail to the paired file.

## What goes where

**Release report — decision file owns:** status · what shipped · the decisions table
(`D-n · call · [by-whom] · link`) · open items for Farrel · release gates · pointer to the log.
**The log owns:** pre-execution state · dispatch briefs · per-dispatch returns · findings · corrections.
A decision is **one table row**; its reasoning is a section in the log.

**PRD — decision file owns:** problem (≤5 lines) · BR table · AC table · scope · known exceptions ·
open questions. **Notes own:** evidence, inventories, measurements, amendments, superseded text.
An amendment edits the BR/AC table **in place** with an `(A-1)` marker; the narrative of *why* goes to
notes. PRD-8 spending its first 258 lines on two amendments before the problem statement is the shape
this forbids.

## The one rule that outranks the budgets

🔴 **Content is relocated, never summarized away.** Verify a move by diffing the moved text, not by
reading the result. Debt #1's length is earned — it carries a decision (`.throwOnError()` root fix vs.
sweep) and a test-mocking trap that already hid a real bug through two green reviews. A budget is a
reason to *move* text, never a reason to delete it.
