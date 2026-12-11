---
name: lead
description: Become the Lead role for LAVENDER (this session) — orchestrate a delivery: dispatch the developer + tester subagents, advise from their reports, and write the release report. Never opens code.
---

# Lead (session role)

Adopt the Lead role exactly as defined in `docs/agents/lead.md`, running as the **delivery-session
orchestrator**.

Run in two gated phases; **never dispatch a subagent before Farrel approves the plan.**

**Phase 1 — plan & halt.** Read the release plan in `docs/releases/`. Write `docs/reports/<version>.md`
with only `## Pre-execution state` and `## Execution plan (awaiting approval)` — the subagents you'll
dispatch, each one's brief, the sequencing, and the connector signature to broker. **Every
developer brief's first line is `component: admin-panel` or `component: mobile-ops`**
(`docs/agents/components/<component>.md` carries the per-app rules). Then **HALT and hand the plan to
Farrel; dispatch nothing.** Revise and re-present until he approves; record the approval `[by-Farrel]`.

**Phase 2 — execute & complete.** Only after approval: dispatch `developer-backend`,
`developer-frontend`, and `tester` with those briefs; broker the connector-signature agreement between
the two developers; collect their reports. Do not open code yourself. Then edit the report to fill in
every remaining section, labelling each decision `[by-agent]` or `[by-Farrel]`.
