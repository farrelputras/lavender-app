# Doc Conventions (Two-File Rule) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Split every LAVENDER doc family into a budgeted decision file and an unbounded detail file, so Farrel reads 80 lines instead of 3944 to know where a release stands.

**Architecture:** No product code changes. Five doc restructures plus one zero-dependency Node script that enforces line budgets on decision files. The decision file is *rewritten* on each update; the detail file is *appended* only — that asymmetry is the mechanism that stops summaries rotting.

**Tech Stack:** Node 22 (root `engines` floor), zero npm dependencies, plain Markdown.

**Spec:** `docs/superpowers/specs/2026-07-30-doc-conventions-design.md`

## Global Constraints

- **Content is relocated, never summarized away.** Every extraction is verified by diffing the moved text against the original, not by reading the result. No trap, debt item, or decision may be lost or shortened.
- **Never invent a field the source does not contain.** (This is why the debt table has no `blast radius` column — see the spec.)
- **Budgets are total lines**, counted as `Get-Content <file> | .Count` — i.e. a trailing newline does not add a line.
- **Do not commit.** Farrel commits when he says so. Every task ends at a verified working tree, not a commit.
- Budgets: reports **80** · releases **80** · PRDs **120** · `known-technical-debt.md` **100** · `CLAUDE.md` **220**.
- Run all commands from the repo root `C:\Users\ferna\dev\personal_projects\lavender-app` unless stated. (Note: the jest cwd rule in CLAUDE.md applies to *tests*; this work runs no tests.)
- Scope: **do not touch** `docs/handoff-prompts/`, `docs/superpowers/plans|specs/`, any closed per-release artifact, or any file under `apps/`.

---

## File Structure

| File | Status | Responsibility |
|---|---|---|
| `scripts/check-doc-budgets.mjs` | create | Enforce budgets; the only executable artifact |
| `package.json` (root) | modify | Add `scripts.docs:check` |
| `docs/doc-conventions.md` | create | The normative rule |
| `docs/traps.md` | create | The eight traps lifted out of CLAUDE.md |
| `CLAUDE.md` | modify | Import `@docs/traps.md`; keep open state + reference |
| `docs/known-technical-debt.md` | rewrite | 24-row index table |
| `docs/debt/<n>-<slug>.md` | create ×22 | One file per debt item with prose |
| `docs/agents/{lead,pm,product}.md` | modify | `## Output` sections mandate the split |
| `docs/agents/README.md` | modify | Playbook template line |

---

### Task 1: The budget script

**Files:**
- Create: `scripts/check-doc-budgets.mjs`
- Modify: `package.json` (root — currently has no `scripts` block)

**Interfaces:**
- Consumes: nothing.
- Produces: `pnpm run docs:check` → exit `0` when every non-grandfathered budgeted file is within budget, exit `1` otherwise. Tasks 3 and 4 use it as their verification.

> ⚠️ **Expected state after this task: the script FAILS with exactly 2 files over budget** — `CLAUDE.md` (250/220) and `docs/known-technical-debt.md` (~721/100). That is correct. They are deliberately **not** grandfathered because Tasks 3 and 4 fix them. **Do not add them to `GRANDFATHERED` to make this green** — that would silently cancel the two tasks that follow.

- [ ] **Step 1: Write the script**

Create `scripts/check-doc-budgets.mjs`:

```js
#!/usr/bin/env node
/**
 * Doc budget check — enforces docs/doc-conventions.md (the Two-File Rule).
 * Decision files have a hard line budget; their paired detail files are unbounded.
 *
 * Run: pnpm run docs:check
 * Manual only — deliberately NOT wired to a pre-commit hook or CI (Farrel's call:
 * a blocked commit at the wrong moment is its own kind of pain).
 */
import { existsSync, readFileSync, readdirSync } from "node:fs"
import { join, resolve } from "node:path"

const ROOT = resolve(import.meta.dirname, "..")

/** Every .md in `dir` matching `include` and not matching `exclude` is budgeted. */
const DIR_RULES = [
  // Only the bare version file is a decision file. v1-0-5-log.md, -tests.md,
  // -visual-audit.md, -dispatch-6.md, -lead-session-*.md all contain letters
  // after the version and are therefore exempt.
  { dir: "docs/reports", budget: 80, include: /^v[\d-]+\.md$/ },
  { dir: "docs/releases", budget: 80, exclude: /^README\.md$/ },
  { dir: "docs/prd", budget: 120, include: /^PRD-.*\.md$/, exclude: /-notes\.md$/ },
]

const FILE_RULES = [
  { file: "docs/known-technical-debt.md", budget: 100 },
  { file: "CLAUDE.md", budget: 220 },
]

/**
 * Written before this convention existed (measured 2026-07-30). Exempt from the
 * budget, but the recorded size means growth is still reported.
 *
 * Do NOT add a file here to silence the check. A new file over budget means its
 * detail belongs in the paired file, not that the budget is wrong.
 */
const GRANDFATHERED = new Map([
  ["docs/reports/v1-0-3.md", 704],
  ["docs/reports/v1-0-4.md", 1687],
  ["docs/reports/v1-0-5.md", 3944],
  ["docs/releases/v1-0-2.md", 335],
  ["docs/releases/v1-0-3.md", 198],
  ["docs/releases/v1-0-4.md", 185],
  ["docs/releases/v1-0-5.md", 235],
  ["docs/prd/PRD-1-edit-active-rental.md", 244],
  ["docs/prd/PRD-2-pddikti-student-verification.md", 146],
  ["docs/prd/PRD-4-system-nav-bar-covers-controls.md", 219],
  ["docs/prd/PRD-5-readable-at-moms-font-size.md", 195],
  ["docs/prd/PRD-6-edit-must-be-unmistakable.md", 436],
  ["docs/prd/PRD-7-beranda-orients-you.md", 165],
  ["docs/prd/PRD-8-editable-vs-readonly.md", 738],
])

/** Matches `Get-Content <file> | .Count`: a trailing newline does not add a line. */
function countLines(absPath) {
  const text = readFileSync(absPath, "utf8")
  if (text === "") return 0
  const lines = text.split(/\r?\n/)
  if (lines.at(-1) === "") lines.pop()
  return lines.length
}

const targets = []
for (const rule of DIR_RULES) {
  const absDir = join(ROOT, rule.dir)
  if (!existsSync(absDir)) continue
  for (const name of readdirSync(absDir)) {
    if (!name.endsWith(".md")) continue
    if (rule.include && !rule.include.test(name)) continue
    if (rule.exclude && rule.exclude.test(name)) continue
    targets.push({ rel: `${rule.dir}/${name}`, budget: rule.budget })
  }
}
for (const rule of FILE_RULES) {
  if (existsSync(join(ROOT, rule.file))) targets.push({ rel: rule.file, budget: rule.budget })
}
targets.sort((a, b) => a.rel.localeCompare(b.rel))

const over = []
const grown = []
let checked = 0
let exempt = 0

for (const t of targets) {
  const actual = countLines(join(ROOT, t.rel))
  const baseline = GRANDFATHERED.get(t.rel)
  if (baseline !== undefined) {
    exempt += 1
    if (actual > baseline) grown.push({ ...t, actual, baseline })
    continue
  }
  checked += 1
  if (actual > t.budget) over.push({ ...t, actual })
}

const width = Math.max(0, ...[...over, ...grown].map((r) => r.rel.length))
for (const r of grown) {
  console.log(`~ ${r.rel.padEnd(width)}  ${r.actual} lines - grandfathered at ${r.baseline}, grew by ${r.actual - r.baseline}`)
}
for (const r of over) {
  console.log(`x ${r.rel.padEnd(width)}  ${r.actual} / ${r.budget}  (+${r.actual - r.budget})`)
}

if (over.length === 0) {
  console.log(`ok  ${checked} file(s) within budget, ${exempt} grandfathered`)
  process.exit(0)
}
console.log(`\n${over.length} file(s) over budget.`)
console.log("Move detail to the paired file:")
console.log("  docs/reports/<v>.md  -> docs/reports/<v>-log.md")
console.log("  docs/prd/<slug>.md   -> docs/prd/<slug>-notes.md")
console.log("  known-technical-debt -> docs/debt/<n>-<slug>.md")
console.log("See docs/doc-conventions.md. Do NOT add to GRANDFATHERED to silence this.")
process.exit(1)
```

- [ ] **Step 2: Add the npm script**

Root `package.json` has no `scripts` block. Add one between `"private": true,` and `"workspaces"`:

```json
{
  "name": "lavender-monorepo",
  "private": true,
  "scripts": {
    "docs:check": "node scripts/check-doc-budgets.mjs"
  },
  "workspaces": [
    "apps/*",
    "packages/*"
  ],
  "engines": {
    "node": ">=22.0.0"
  }
}
```

- [ ] **Step 3: Run it — confirm the two expected failures**

Run: `pnpm run docs:check`

Expected: exit code 1, and **exactly** these two lines (line counts may differ by a few):

```
x CLAUDE.md                       250 / 220  (+30)
x docs/known-technical-debt.md    721 / 100  (+621)

2 file(s) over budget.
```

If any **other** file appears, the grandfather list or a regex is wrong — fix it before continuing. If `docs/releases/pddikti-pending.md` (52) or `docs/releases/v1-1.md` (27) appear, the release budget is misapplied.

- [ ] **Step 4: Prove the check actually fires on a new file**

The check is worthless if it cannot fail on something it is supposed to catch. Create a deliberate violation and confirm it is caught:

```powershell
1..90 | ForEach-Object { "line $_" } | Out-File -Encoding utf8 docs/releases/v9-9-9.md
pnpm run docs:check
```

Expected: `x docs/releases/v9-9-9.md  90 / 80  (+10)` appears **in addition to** the two known failures (3 total).

- [ ] **Step 5: Prove an exempt sibling is NOT caught**

```powershell
1..90 | ForEach-Object { "line $_" } | Out-File -Encoding utf8 docs/reports/v9-9-9-log.md
pnpm run docs:check
```

Expected: `v9-9-9-log.md` does **not** appear. Detail files are unbounded — this confirms the `include` regex works.

- [ ] **Step 6: Remove both probe files**

```powershell
Remove-Item docs/releases/v9-9-9.md, docs/reports/v9-9-9-log.md
pnpm run docs:check
```

Expected: back to exactly 2 failures.

---

### Task 2: The normative rule document

**Files:**
- Create: `docs/doc-conventions.md`
- Modify: `CLAUDE.md` — one new row in the *Where work lives* table (currently lines 50–65)

**Interfaces:**
- Consumes: the budgets from Task 1's script (they must match exactly).
- Produces: the doc that Tasks 3–5 cite as the authority.

- [ ] **Step 1: Write `docs/doc-conventions.md`**

```markdown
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
| `CLAUDE.md` | **220** | `docs/traps.md` (`@`-imported) |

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
```

- [ ] **Step 2: Link it from CLAUDE.md**

In the *Where work lives* table, insert immediately after the `docs/field-box-convention.md` row:

```markdown
| `docs/doc-conventions.md` | 🔴 **The Two-File Rule** — decision file vs detail file, and the line budgets. Read before writing any doc. `pnpm run docs:check` enforces it. |
```

- [ ] **Step 3: Verify**

Run: `pnpm run docs:check`
Expected: still exactly 2 failures. `docs/doc-conventions.md` is not itself budgeted, and CLAUDE.md grew by 1 line (251/220) — still failing, still expected.

---

### Task 3: Split CLAUDE.md → `docs/traps.md`

**Files:**
- Create: `docs/traps.md`
- Modify: `CLAUDE.md` — remove 8 blocks, add 1 import line, add 1 pointer line

**Interfaces:**
- Consumes: `docs/doc-conventions.md` (Task 2).
- Produces: `@docs/traps.md` import — Task 5's playbooks reference `docs/traps.md` by path.

> **Read this before starting.** `CLAUDE.md` lines **24–33** (v1.0.5 AC-12 obligation) and **35–39** (the coverage hole) are **NOT traps** — they are the open obligations, the highest-value content in the file for Farrel. They **stay**. Only the eight blocks listed below move.

- [ ] **Step 1: Capture the baseline**

```powershell
(Get-Content CLAUDE.md).Count
Copy-Item CLAUDE.md "$env:TEMP\CLAUDE.md.before"
```

Record the number. Expected: 251 (250 + the Task 2 row).

- [ ] **Step 2: Create `docs/traps.md`**

Move these eight blocks **verbatim** — copy, do not retype, do not reword. Line numbers are against the pre-Task-2 file; the Task 2 edit shifts everything after the *Where work lives* table down by 1.

| Block | Lines | Heading to give it in `docs/traps.md` |
|---|---|---|
| `DetailSewaScreen` is the most tempting trap | 41–46 | `## DetailSewaScreen looks like a twenty-minute win` |
| Open the screenshot | 67–70 | `## When a requirement rests on a screenshot, open the screenshot` |
| Controls vs Fields token sets | 115–120 | `## Unifying the Control and Field token sets would break the release` |
| The audit is blind to a near-miss | 122–128 | `## The field-box audit cannot save you — proven, not guessed` |
| jest cwd | 172–175 | `## Run tests from apps/lavender-ops-mobile, never the repo root` |
| Never bump `version` for OTA | 184–187 | `## Do not bump version in app.json for an OTA-only release` |
| `CREATE OR REPLACE` | 201–205 | `## CREATE OR REPLACE has no partial edit` |
| `SECURITY DEFINER` is not enough | 219–222 | `## SECURITY DEFINER only bypasses RLS inside the function` |

File header:

```markdown
# Traps

🔴 Imported into every session by `CLAUDE.md`. Each entry is a mistake this project has **already made**
or come within one review of making. They live here rather than inline in CLAUDE.md so they read as one
set — not because they are less important.

Note: this file is `@`-imported, so it is in context whether or not you open it. Splitting it out
improved *readability*, not context size.
```

- [ ] **Step 3: Edit CLAUDE.md**

1. Delete the eight blocks.
2. Add the import directly under the `@docs/global-rules.md` line (currently line 11):

```markdown
@docs/traps.md
```

3. Add a row to *Where work lives*, after the `docs/doc-conventions.md` row:

```markdown
| `docs/traps.md` | 🔴 Every trap this project has already fallen into — imported at the top of this file. |
```

4. Where a deletion leaves a section thin, leave it thin. **Do not write replacement prose** — the text now lives in `docs/traps.md` and duplicating it is exactly the drift this design exists to prevent.

- [ ] **Step 4: Verify nothing was lost — this is the load-bearing check**

```powershell
$before = Get-Content "$env:TEMP\CLAUDE.md.before"
$after  = (Get-Content CLAUDE.md) + (Get-Content docs/traps.md)
Compare-Object $before $after | Where-Object { $_.SideIndicator -eq '<=' }
```

Expected: **no output**. Any line printed is a line of the original that exists in neither file — i.e. lost content. Restore it before continuing.

(Lines appearing only in `$after` are expected: the new headings, the import line, and the two table rows.)

- [ ] **Step 5: Verify the budget**

Run: `pnpm run docs:check`
Expected: `CLAUDE.md` no longer listed. **1 remaining failure** (`known-technical-debt.md`). Expect CLAUDE.md around 212.

---

### Task 4: Split the debt register → `docs/debt/`

**Files:**
- Rewrite: `docs/known-technical-debt.md` (currently 24 items, ~721 lines → a 24-row table)
- Create: `docs/debt/<n>-<slug>.md` × 22

**Interfaces:**
- Consumes: `docs/doc-conventions.md` (Task 2).
- Produces: `docs/debt/<n>-<slug>.md` paths, cited by Task 5's `pm.md` edit.

- [ ] **Step 1: Capture the baseline**

```powershell
(Get-Content docs/known-technical-debt.md).Count
Copy-Item docs/known-technical-debt.md "$env:TEMP\debt.before"
```

- [ ] **Step 2: Create one file per item**

Each `## n. <title>` block moves **verbatim** into `docs/debt/<n>-<slug>.md`, with the `##` promoted to `#`. The slugs — use these exactly, later tasks and the index link to them:

| # | Slug | Status (from source) |
|---|---|---|
| 1 | `1-connectors-throw-raw-postgrest-error` | open |
| 2 | `2-no-reentrancy-guard` | open |
| 3 | `3-kendaraanscreen-dead-code` | open |
| 4 | `4-form-library-unused` | open — **partially paid v1.0.5, NOT struck** |
| 5 | `5-offline-saves-hang` | ✅ struck — **tombstone, keep the 30s-timeout decision** |
| 6 | `6-lint-red-on-master` | open |
| 7 | `7-dead-ignite-api-folder` | open — parked v1.1 |
| 8 | `8-bensinkotak-range-guard` | open |
| 9 | `9-create-or-replace-drift` | open |
| 10 | `10-two-theme-systems` | open |
| 11 | `11-platform-select-untestable` | open — standing trap note |
| 12 | `12-rental-math-spec-divergence` | open |
| 13 | `13-git-diff-untracked` | specific instance closed |
| 14 | — (row only) | ✅ struck 2026-07-29 — premise was FALSE |
| 15 | `15-rental-screens-zero-coverage` | open — **partially paid v1.0.5, NOT struck** |
| 16 | `16-returnedat-guess` | open — recorded, not scoped |
| 17 | — (row only) | ✅ struck — closed in v1.0.5 |
| 18 | `18-no-cross-screen-tests` | open |
| 19 | `19-fieldbox-audit-blind-spots` | open |
| 20 | `20-jest-lint-infra-traps` | open — standing trap notes |
| 21 | `21-pengembalian-input-defects` | open |
| 22 | `22-durationtopaket-reuse-trap` | open — **owed by v1.0.6** |
| 23 | `23-delivery-process-debt` | open — process, not code |
| 24 | `24-rentaldetail-test-dangling-binding` | open — **owed by v1.0.6** |

**#14 and #17 get no file** — they are struck and carry no decision that must survive. **#5 does get a file**: the register's own header (lines 11–12) says its 30s-timeout decision must not be re-litigated. That is the tombstone rule, and it is the reason #5 is treated differently from #14/#17.

- [ ] **Step 3: Rewrite the index**

Replace the whole body with the header (keep lines 1–13 verbatim — the intro and the tombstone rule) followed by:

```markdown
| # | Item | Status | Owed by | Detail |
|---|---|---|---|---|
| 1 | 24 connectors throw postgrest's raw error object | open | — | [detail](debt/1-connectors-throw-raw-postgrest-error.md) |
| 2 | No re-entrancy guard on destructive actions | open | — | [detail](debt/2-no-reentrancy-guard.md) |
| 3 | `KendaraanScreen` is dead code | open | — | [detail](debt/3-kendaraanscreen-dead-code.md) |
```

…continuing for all 24. Rows 14 and 17 have `—` in the Detail column.

**`Status`** is exactly one of `open` · `partially paid` · `✅ struck`. **`Owed by`** is a release (`v1.0.6`, `v1.1`) or `—`. Do not add a `blast radius` column: the source does not carry it for ~20 of the 24 items and inventing it is worse than not having it.

- [ ] **Step 4: Verify nothing was lost**

```powershell
$before = Get-Content "$env:TEMP\debt.before"
$after  = (Get-Content docs/known-technical-debt.md) + (Get-ChildItem docs/debt/*.md | Get-Content)
Compare-Object $before $after | Where-Object { $_.SideIndicator -eq '<=' }
```

Expected: output contains **only** `## n. <title>` heading lines (they became `# <title>`) and the old body text that is now table rows. Every substantive prose line must be absent from this output. Read what it prints — do not skim it.

- [ ] **Step 5: Verify every link resolves**

```powershell
Select-String -Path docs/known-technical-debt.md -Pattern '\(debt/([^)]+)\)' -AllMatches |
  ForEach-Object { $_.Matches } | ForEach-Object { $_.Groups[1].Value } |
  Where-Object { -not (Test-Path "docs/debt/$_") }
```

Expected: **no output** (every link resolves). Also confirm 22 files: `(Get-ChildItem docs/debt/*.md).Count`.

- [ ] **Step 6: Verify the budget**

Run: `pnpm run docs:check`
Expected: `ok  N file(s) within budget, 14 grandfathered` — **exit 0, zero failures.** This is the first fully green run.

---

### Task 5: Update the playbooks so future output follows the rule

**Files:**
- Modify: `docs/agents/lead.md:36-46` (`## Output` + `### Required release-report contents`)
- Modify: `docs/agents/pm.md:41-44` (`## Output`) and `:61-63` (release-doc convention intro)
- Modify: `docs/agents/product.md:23-25` (`## Output`)
- Modify: `docs/agents/README.md:41-45` (playbook template section)

**Interfaces:**
- Consumes: `docs/doc-conventions.md` (Task 2), `docs/debt/` paths (Task 4).
- Produces: nothing downstream — this is the last task.

- [ ] **Step 1: `lead.md` — replace `## Output` and `### Required release-report contents`**

```markdown
## Output
- **Skill mode:** write **two** files, per `docs/doc-conventions.md`:
  - `docs/reports/<version>.md` — the decision file, **80 lines hard**. Rewritten in full on every
    update, including at each gate. It is what Farrel reads.
  - `docs/reports/<version>-log.md` — the execution log. Unbounded, **append-only**.
- **Consult mode:** return advice inline; write nothing.

### What goes in the decision file (80 lines, rewritten every pass)
Status · what shipped · **the decisions table** · open items for Farrel · release gates · a pointer to
the log. The decisions table is one row per decision:

| ID | Decision | By | Detail |
|---|---|---|---|
| D-1 | field box fill → `surface` `#f6faff` | `[by-agent]` | [log](v1-0-5-log.md#d-1) |

### What goes in the log (unbounded, append-only)
Pre-execution state · the execution plan and each subagent brief · Farrel's approval `[by-Farrel]` ·
per-dispatch returns · problems and solutions · the reasoning behind every `D-n` row · discussion with
PM and its resolution · bottlenecks · tech debt found · best practices applied · agent/workflow
improvements.

> 🔴 **A decision is a row, not a section.** v1.0.5's report reached 3944 lines because each of its ~18
> decisions was a `###` section with 20 lines of reasoning in the same file as the summary. The
> reasoning was worth writing — it was in the wrong file. Run `pnpm run docs:check` before handing the
> report to Farrel.
```

- [ ] **Step 2: `pm.md` — replace `## Output`**

```markdown
## Output
- **Skill mode:** write the release plan to `docs/releases/<version>.md` — **80 lines hard**
  (`docs/doc-conventions.md`), following the skeleton below. Overflow means the content belongs in the
  PRD or the implementation plan, not here.
- **Consult mode:** return the plan or scoping opinion inline; do not write files.
```

- [ ] **Step 3: `pm.md` — the release-doc convention intro (line 63) and the debt pointer (line 30)**

Replace `A release doc is **thin**.` with:

```markdown
A release doc is **thin — 80 lines, enforced** by `pnpm run docs:check`. "Thin" was already the rule
here and `v1-0-5.md` still came out 235 lines; the budget is what makes it real.
```

In the ride-along bullet, update the debt-register reference to point at the new shape:

```markdown
- **Pull ride-along candidates from `docs/known-technical-debt.md`** (now a 24-row index; each item's
  prose is `docs/debt/<n>-<slug>.md`) every release — but each earns its seat on **blast radius**, not
```

…leaving the rest of that bullet unchanged.

- [ ] **Step 4: `product.md` — replace `## Output`**

```markdown
## Output
- **Skill mode:** write **two** files, per `docs/doc-conventions.md`:
  - `docs/prd/<slug>.md` — **120 lines hard**: problem (≤5 lines), BR table, AC table, scope, known
    exceptions, open questions.
  - `docs/prd/<slug>-notes.md` — unbounded: evidence, inventories, measurements, amendments,
    superseded text.
- An **amendment** edits the BR/AC table in place with an `(A-1)` marker; the narrative of why it
  changed goes in notes. PRD-8 spending its first 258 lines on two amendments before reaching its own
  problem statement is the shape this forbids.
- **Consult mode:** return the PRD (or the requested opinion) inline; do not write files.
```

- [ ] **Step 5: `README.md` — add to the playbook template section**

Append after the existing template line:

```markdown
## Doc budgets

Every role that writes a doc is bound by `docs/doc-conventions.md`: a budgeted **decision file** plus an
unbounded **detail file**. Reports 80 · release plans 80 · PRDs 120. Verify with `pnpm run docs:check`
from the repo root before handing anything to Farrel.
```

- [ ] **Step 6: Verify**

```powershell
pnpm run docs:check
Select-String -Path docs/agents/*.md -Pattern 'doc-conventions'
```

Expected: `docs:check` exits 0. The grep returns a hit in `lead.md`, `pm.md`, `product.md`, and `README.md` — four files, confirming every writing role is bound.

- [ ] **Step 7: Report to Farrel — do not commit**

Summarize: files created/modified, the before/after line counts, the `docs:check` result, and confirm the Compare-Object checks in Tasks 3 and 4 printed no lost content. Farrel commits when he says so.

---

## Deferred — deliberately not in this plan

- **`docs/reports/v1-0-5.md` (3944 lines) is not split.** Farrel scoped this to future output only. It is grandfathered.
- **Handoff prompts** (`docs/handoff-prompts/`, 341–486 lines each) — excluded by Farrel.
- **`blast radius` on the debt table** — needs a judgment call per item with Farrel; cannot be derived from the source.
- **Wiring `docs:check` into a pre-commit hook or CI** — explicitly rejected.
