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
  // Tickets (docs/doc-conventions.md § Tickets). No detail file: past 40 lines the
  // requirement is a PRD, so growth is a promotion, not an overflow to relocate.
  { dir: "docs/tickets", budget: 40, include: /^(AP|MO)-\d+.*\.md$/ },
]

/**
 * Detail files are unbounded in every family (docs/doc-conventions.md). A decision
 * file never carries one of these suffixes, so this exemption is safe to apply globally.
 */
const DETAIL_SUFFIX = /-(log|notes|tests|visual-audit|dispatch|lead-session)[-\w]*\.md$/

const FILE_RULES = [
  { file: "docs/known-technical-debt.md", budget: 100 },
  { file: "docs/status.md", budget: 80 },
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
    if (DETAIL_SUFFIX.test(name)) continue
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
console.log("  docs/tickets/<ID>.md -> a PRD (docs/doc-conventions.md § Tickets)")
console.log("  known-technical-debt -> docs/debt/<n>-<slug>.md")
console.log("See docs/doc-conventions.md. Do NOT add to GRANDFATHERED to silence this.")
process.exit(1)
