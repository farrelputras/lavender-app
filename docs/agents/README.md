# LAVENDER Agent System

Role-based agents + workflow for LAVENDER. Design: `docs/superpowers/specs/2026-07-16-agent-system-design.md`.

## How it works

- **Behavior** lives in the playbook per role: `docs/agents/<role>.md`.
- **Component** lives beside it: `docs/agents/components/<component>.md` (`admin-panel`, `mobile-ops`).
  Every Lead brief starts with `component: <name>`; the developer follows that file over its own
  playbook where they differ, and stops to ask when the line is missing. Two components only — a third
  file is warranted only when a third app actually exists.
- **Mechanism** lives in thin wrappers:
  - `.claude/skills/<role>/SKILL.md` — interactive roles (product, pm, lead), run in your session.
  - `.claude/agents/<role>.md` — every dispatched (subagent) form; pins the model.
- The main session is the only orchestrator. Subagents run once and return one message; they cannot
  talk to you mid-run, message each other, or spawn subagents.
- **Files are the contract between role-sessions:**
  `docs/prd/<slug>.md` (big) or `docs/tickets/<AP|MO>-N-<slug>.md` (small) → `docs/releases/<version>.md`
  → `docs/reports/<version>.md`. **"Tickets" is the umbrella — a PRD is a ticket too.**
- **The lead halts for approval before executing.** `/lead` writes the pre-execution state + dispatch
  plan into `docs/reports/<version>.md`, hands it to Farrel, and dispatches no subagent until he
  approves; the post-execution sections are filled in afterward.

## Usage

- Open a session per role and invoke `/product`, `/pm`, or `/lead`.
- To consult a role from another session, dispatch its subagent
  (`product`, `pm`, `lead`, `developer-backend`, `developer-frontend`, `tester`).

## Effort

Effort: not settable in frontmatter on this version — stated as body guidance only. Farrel sets session effort for the skill roles (`/product`, `/pm`, `/lead`); subagent forms run at their model's default effort.

## Master routing table

| Role | Forms | Subagent tools |
|---|---|---|
| product | /product + product | Read, Grep, Glob |
| pm | /pm + pm | Read, Grep, Glob |
| lead | /lead + lead | Read |
| developer-backend | developer-backend | Read, Grep, Glob, Edit, Write, Bash |
| developer-frontend | developer-frontend | Read, Grep, Glob, Edit, Write, Bash |
| tester | tester | Read, Grep, Glob, Edit, Write, Bash |

## Playbook template

Every `docs/agents/<role>.md` uses these sections:
`# <Role> — Playbook` · **Type** · **Never** · `## Identity` · `## Responsibilities`
· `## Inputs` · `## Output` · `## Decision boundaries` · `## Tools` · `## Handoff`.
