# LAVENDER

Internal vehicle-rental operations tool for Farrel's mom's business. One Supabase project, two apps.

| App | Who | What |
|---|---|---|
| `apps/lavender-ops-mobile/` | Mom (primary) | The shipping ops app — Expo SDK 55, React Native 0.83, Ignite, Supabase. Not on the Play Store; APK sideloaded. |
| `apps/lavender-admin/` | Farrel | Laravel 13 + Filament 5 panel to **manage Supabase data**. Does **not** replace Supabase. Scaffold only — not wired yet, no PRD. |
| `packages/shared/` | — | Shared workspace package. |

## Where you are working → what you must read

| Working on | Read first |
|---|---|
| Mobile app, any file under `apps/lavender-ops-mobile/` | **`apps/lavender-ops-mobile/CLAUDE.md`** — stack, paths, commands, OTA, Supabase migrations, connector contract, field-box convention, rental math |
| Admin panel, any file under `apps/lavender-admin/` | **`apps/lavender-admin/AGENTS.md`** — Laravel Boost guidelines, generated and owned by Boost (`CLAUDE.md` there holds the same text) |
| What is still open across both apps | `docs/status.md` |
| An area with a known way to get it wrong | `docs/traps.md` — one entry per mistake already made |
| Writing or restructuring any doc | `docs/doc-conventions.md` — the Two-File Rule; `pnpm run docs:check` enforces it |

## Global Rules — apply to every task, in every session

Held **verbatim** in `docs/global-rules.md` and imported below, so the wording is never paraphrased by
an edit to this file. Everything further down this document *refines* those rules; nothing overrides them.

@docs/global-rules.md

## Two apps, two data paths — the open question

The mobile app reaches Supabase only through its connector layer, and the money rules in `docs/02` §6
(tariff composition, `Sisa`, auto-debt) are stated as invariants that must not be wrong.

The admin panel will hold a connection to the **same** Supabase Postgres. That breaks the single
guarantee the connector layer provides: nothing outside it writes rental rows. So:

- **Any panel write to payments, rentals or debts must preserve §6.** It is not yet designed how, and
  the mobile connector layer is no help here — it is not in this app's path.
- **Schema ownership is decided: the repo-root `supabase/` is the only owner of the Supabase schema.**
  Migrations are created and pushed from the repo root (`npx supabase`, a root devDependency) and
  nowhere else. `apps/lavender-admin/database/migrations/` stays on Laravel's own sqlite DB for
  Filament's tables — never point it at Supabase Postgres.

Treat the money rule as a constraint on the admin build, not as a settled decision.

## Where work lives

| Doc | Contains |
|---|---|
| `docs/global-rules.md` | 🔴 The Global Rules, **verbatim** — imported at the top of this file. Never reword. |
| `docs/status.md` | **What is open now** — published-not-shipped releases, owed acceptance checks, coverage holes. |
| `docs/traps.md` | Every trap this project has already fallen into. Referenced here, not imported. |
| `docs/doc-conventions.md` | 🔴 **The Two-File Rule** — decision file vs detail file, and the line budgets. Read before writing any doc. |
| `docs/field-box-convention.md` | 🔴 **The normative rule for which fields look editable** — mobile only. Read before styling any field or control. |
| `docs/02-demo-development.md` | Source of the connector-contract rules (§3) and the rental math (§6) |
| `docs/releases/README.md` | **Release ledger** — closed history, update groups, test counts |
| `docs/releases/` | Per-release specs — **`v1-0-5.md` is the open one** |
| `docs/reports/` | Execution + test records per release, and the Mom-facing visual audits |
| `docs/prd/` | PRD-1 ✅ shipped (amended A-1) · PRD-2 PDDIKTI · PRD-3 v1.1 backend · PRD-4 ⏳ delivered v1.0.4 (**amended A-1**) · PRD-5 ⏳ delivered v1.0.4 · PRD-6 **gated behind PRD-8, not started** · PRD-7 Beranda · PRD-8 ⏳ delivered v1.0.5 (**amended A-1, A-2**) · PRD-9 ✅ shipped admin v1.0.1 · PRD-10 ✅ shipped admin v1.0.1 (**amended A-1**) · PRD-11 sewa bulk import (scheduled v1.0.2) · PRD-12 panel return process (scheduled v1.0.2) |
| `docs/tickets/` | 🔴 `AP-N` (admin panel) / `MO-N` (mobile ops) — the **small** requirement tickets. Rule + tripwire: `docs/doc-conventions.md` § Tickets |
| `docs/known-technical-debt.md` | Standing debt register — a 24-row index (status · owed by); each item's prose is `docs/debt/<n>-<slug>.md` |
| `docs/verification/` | SQL scripts that verify live DB behavior (RLS, `SECURITY DEFINER` RPCs) — read its README before writing a new one |
| `docs/agents/` | Agent playbooks — read its `README.md` before running a role |
| `docs/handoff-prompts/` | `/handoff-prompt` output (AI Continuation Documents) — **not** the repo root |
| `docs/feedback-and-improvements.md` | Closed history — v1.0 Phase 7 + v1.0.1 only |
| `docs/releases/v1-1.md` | Undesigned — replacing Supabase with a bespoke backend |
| `docs/superpowers/specs/2026-05-26-v1-roadmap-design.md` | Full v1.0.0 roadmap and phase ordering (complete) |

## Agent System (merged to master 2026-07-16)

Role-based delivery agents + workflow. **Canonical playbooks: `docs/agents/` — read its `README.md`.**
`/product`, `/pm`, `/lead` are session **skills** (run in your session; set the model to match);
`product`/`pm`/`lead`/`developer-backend`/`developer-frontend`/`tester` are **subagents** (models pinned
in `.claude/agents/`). Files are the handoff contract between role-sessions: `docs/prd/` (the big PRDs)
+ `docs/tickets/` (the small AP/MO ones) → `docs/releases/` (release plans) → `docs/reports/` (release +
test reports). 🔴 **A PRD is the big; medium/small single-app work is a ticket** — tripwire in
`docs/doc-conventions.md` § Tickets, and **"tickets" includes PRDs**. `/lead` runs **gated**: it
writes its pre-execution state + dispatch plan into the release report and **halts for Farrel's approval
before dispatching any subagent**, then fills in the post-execution sections after.
Design, plan + end-to-end verification record: `docs/superpowers/{specs,plans}/2026-07-16-agent-system*.md`.

> New `.claude/agents` files register only on **session restart** (skills register live). `.claude/`
> is gitignored except `agents/` + `skills/`. Effort is **not** a frontmatter key — set session effort
> for skills; subagents run at their model default.

## Commands

```powershell
pnpm run docs:check         # from the repo root — doc budgets (docs/doc-conventions.md)
npx supabase migration list --linked # from the repo root — schema + migrations live in supabase/ here
```

Per-app commands live in the app's own instruction file: mobile → `apps/lavender-ops-mobile/CLAUDE.md`.

## Windows Notes

- **Developer Mode** must be enabled for npm workspace symlinks
  (Settings → For Developers → Developer Mode)
- **Long paths**: if 260-char errors appear, run as Admin:
  `reg add "HKLM\SYSTEM\CurrentControlSet\Control\FileSystem" /v LongPathsEnabled /t REG_DWORD /d 1 /f`
- **`.env` files**: save as UTF-8, not UTF-16 LE (use VS Code, not Notepad)
- **Watchman**: not on Windows — Metro uses fs polling (slightly slower; no config needed)
