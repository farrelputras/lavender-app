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
| `docs/tickets/<AP\|MO>-N-<slug>.md` | **40** | — (growth means promotion to a PRD, see *Tickets* below) |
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

## Tickets — AP and MO (medium/small work, one app)

**"Ticket" is the umbrella word for a requirement artifact, and a PRD is a ticket too.** When Farrel
says *tickets*, he means everything in `docs/prd/` **and** `docs/tickets/`. So the AP/MO ticket below is
the *small* ticket, never the whole category — never read "no PRD" into a request to work on tickets.

🔴 **A PRD is the big: a story, a feature, end to end. From 2026-12-13 forward** — the PRDs written
before this rule are **not** renamed, split or reclassified, however small they look.

A requirement that fits one app, one commit, and changes no shared contract is a **ticket**:
`AP-N` (Admin Panel, `apps/lavender-admin/`) or `MO-N` (Mobile Ops, `apps/lavender-ops-mobile/`) —
UI tweaks, bug fixes, display changes. Separate counters, next free number from the folder.

**Tripwire — any one true and it is a PRD, not a ticket:**

1. It touches both apps.
2. It changes a connector contract, an RPC, or a migration that both apps consume.
3. It touches the money rules in `docs/02-demo-development.md` §6 (tariff, `Sisa`, auto-debt) or the
   rental/payment write path.
4. It changes what a screen is *for*, which control is editable, or adds user-facing behavior.
5. It will not fit one commit, or it needs a release plan of its own (PM bounces it back).

**"Mom must confirm it on her phone" is not tripwire.** A ticket may leave that acceptance open and
still ride a release; the release stays ⏳ until she does, exactly as it does today.

**Promotion is one-way: ticket → PRD.** A ticket that widens past the tripwire mid-work **stops**, gets
`Status: promoted → PRD-N`, and that PRD carries a `Related:` line back. A ticket never grows past 40
lines — past it, the detail belongs in a PRD; that *is* the promotion signal. A PRD never becomes a
ticket.

**Shape** — 12 lines. Content is Product's (`/product` writes it, like a PRD); the `Status` line is
PM's (it scopes from the open pool and flips it on schedule and on ship). Lead writes neither — its
release report lists the ticket IDs it closed.

```md
# MO-3 — Beranda chip spacing
- **ID:** MO-3 · **Component:** mobile-ops · **Status:** open | scheduled <rel> | shipped <rel> | promoted → PRD-N
- **Problem:** what is wrong — one or two sentences, Mom's own words if it came from her
- **Expected:** the observable change
- **Acceptance:** one testable line
- **Touches:** files / screens / migration (`none` if pure UI)
- **Out of scope:** what a reader would otherwise assume is included
```

## The one rule that outranks the budgets

🔴 **Content is relocated, never summarized away.** Verify a move by diffing the moved text, not by
reading the result. Debt #1's length is earned — it carries a decision (`.throwOnError()` root fix vs.
sweep) and a test-mocking trap that already hid a real bug through two green reviews. A budget is a
reason to *move* text, never a reason to delete it.
