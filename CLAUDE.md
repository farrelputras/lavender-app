# LAVENDER

Internal vehicle-rental operations tool for Farrel's mom's business.
Users: Mom (primary) + Farrel (admin). Not on the Play Store — APK sideloaded.

## Global Rules — apply to every task, in every session

Held **verbatim** in `docs/global-rules.md` and imported below, so the wording is never paraphrased by
an edit to this file. Everything further down this document *refines* those rules; nothing overrides them.

@docs/global-rules.md

## Current Status: v1.0.5 + v1.0.4 published ⏳ — both awaiting Mom's sign-off · v1.0.3 shipped ✅

**v1.0.5 published OTA 2026-07-30** (channel `preview`, runtime `1.0.0`, update group
`53800cd0-6c09-4c77-9e76-1f41977d3a3c`, no APK / no `version` bump; **not yet merged to `master`**) —
**"you can tell which fields you can change"**: **PRD-8** defines **one** field-box visual convention
(`app/components/form/FieldBox.tsx`) and applies it app-wide, so a boxed value is one Mom can change and
an unboxed one is display-only. Rode along: the v1.0.4 `fontScale` diagnostic footer **removed**, and
`RentalDetailScreen` fixed to show the **actual** return time (`returnedAt`) rather than the planned
`dueAt`. **65 suites / 328 tests**, `tsc` 0, lint 121. Spec: `docs/releases/v1-0-5.md` · execution record:
`docs/reports/v1-0-5.md` (~4,000 lines) · **read `docs/field-box-convention.md` before styling any field.**

> ⏳ **Published, NOT shipped. AC-12 is open** — Mom must look at `PengembalianScreen` and a form screen
> and say, unprompted, which fields she can change. Her checklist is
> `docs/reports/v1-0-5-visual-audit.md`, and **row A1 is the one that matters**: *"Ask Mom to change the
> return time without showing her how."* That row is the purest test of PRD-8's premise in the app —
> after finding F-11 removed its inline Edit control, **the box is the only signal on it**, with no caret,
> placeholder or keyboard. If she hesitates or hunts for a button, that is a **FAIL**.
> **One combined visit closes v1.0.4's outstanding rows too — three separate verdicts, never merged.**

> 🔴 **The one thing v1.0.5 could not automate, so don't assume a green suite covers it.** **AC-6 is
> provably blind to a *near-miss* field-box duplicate** — proven by mutation, not guessed. The only real
> rogue box this codebase ever had differed on *every* token value and was caught by Farrel on a device.
> A token-agnostic detector was built and rejected: it false-positives on legitimate Controls, because
> **nothing machine-readable distinguishes a Field from a Control.** See debt **#19**.

**v1.0.4 published OTA 2026-07-23** (channel `preview`, runtime `1.0.0`, update group `ba4e2219`, no APK /
no `version` bump; merged to `master` 2026-07-25) — **"the app fits Mom's phone"**: **PRD-4** reserves the
Android system-nav inset app-wide, **PRD-5** clamps text scale at **1.5×** and reflows what clipped.
50 suites / 237 tests. Spec: `docs/releases/v1-0-4.md` · execution record: `docs/reports/v1-0-4.md`.

> ⏳ **Not ✅ shipped yet, deliberately.** Both PRDs' AC-8 need Mom's own phone. The *mechanisms* are
> device-validated — real inset **47.27px**, her `fontScale` **≈1.4** (below the 1.5 cap, so the clamp
> never fights her), 3-button nav respected — but the **per-screen visual rows and Mom's own confirmation
> are still owed**: `docs/reports/v1-0-4-visual-audit.md`. Don't claim "shipped" until those land.

**Two things v1.0.4 left behind — both moved in v1.0.5, neither the way you'd guess:**

1. ✅ **The `fontScale` diagnostic footer is GONE**, removed by v1.0.5 as D-1b always intended. It did its
   job: it turned `MAX_FONT_SCALE = 1.5` from a guess into a measurement.
2. ⚠️ **Half-closed, and the open half is the dangerous one.** `PengembalianScreen` now has its first-ever
   coverage — a **46-test characterisation instrument** that was a *precondition* of v1.0.5's migration,
   not a ride-along. 🔴 **`DetailSewaScreen` still has ZERO test files of any kind.** *Simpan Rental* and
   tariff composition live there, so **PRD-4 AC-1's automated coverage is still exactly zero.** Debt
   **#15** and **#4** are **partially paid and must never be struck.**

> 🔴 **`DetailSewaScreen` is now the most tempting trap in the codebase.** With `FieldBox` shipped and
> `PengembalianScreen` already migrated, it looks like a twenty-minute win. It is 48KB of tariff
> composition behind the debt-#4 fence with no tests. **Opening two rental-math screens in one release is
> how a fenced migration stops being fenced.** Same for `PengembalianScreen`'s local `FuelGauge` — the two
> copies have **already diverged on `max`**, so "migrating" one is a *behavioural* change on a money path
> wearing a refactor's clothes.

> ⚠️ **When a requirement rests on a screenshot, open the screenshot.** PRD-4's third problem-statement
> bullet (Beranda "0 pelanggan" clipped by the tab bar) was **not a defect** — a ScrollView fold at scroll
> offset ≈ 0. Four agents and Lead reasoned about it for a whole release from *prose descriptions of an
> image nobody had opened*. Withdrawn in PRD-4 **Amendment A-1**; AC-3 narrows but still stands.

**v1.0.3 shipped 2026-07-21** (channel `preview`, runtime `1.0.0`, update group `6adbb879`, no APK /
no `version` bump) — **PRD-1: edit an active rental**, plus a debt #5 ride-along (30s fetch timeout).
Scope grew **twice** mid-execution, both with Farrel's explicit approval:

1. **Auth-gate hardening across 10 `SECURITY DEFINER` RPCs** — `auth.uid() IN (…)` returns **NULL**,
   not `false`, when unauthenticated, so `IF NOT …` never fired. Also: `GRANT` was decorative
   project-wide, because Postgres grants `EXECUTE` to `PUBLIC` by default and **no `REVOKE` existed
   anywhere in the project**.
2. **A money regression fix** — `rpc_close_rental` was summing payments *without* excluding
   soft-deleted ones. `0014` added that filter deliberately; `0015` dropped it while replacing the
   whole body to add one `tujuan` line. Live from `0015` until 2026-07-21, but a post-fix audit found
   **zero realized damage** (no completed rentals existed yet).

3 migrations applied, 3 verification scripts run against production, live smoke test on Mom's account,
32 suites / 174 tests. Spec: `docs/releases/v1-0-3.md` · full execution record: `docs/reports/v1-0-3.md`.

> ⚠️ **`CREATE OR REPLACE` has no partial edit.** Changing one line of a Postgres function restates the
> **entire** body, and nothing in the tooling diffs it against what is deployed. That is exactly how the
> `deleted_at` bug shipped. Debt **#9** carries the interim rule: any migration replacing a function
> must list **every** behavioural line it changes in its header, and be reviewed by diffing old body
> against new — never by reading the new body alone.

**v1.0.1 shipped OTA 2026-07-12** (channel `preview`, no APK / no `version` bump) — completed-rental
"Kembali ke Beranda" bar, no payment/tarif pre-fill, pinch-to-zoom `PhotoViewer`, and admin-only
hard-delete (migrations `0016` + `0017`). See `docs/feedback-and-improvements.md` § v1.0.1.

**v1.0.2 shipped OTA 2026-07-15** (channel `preview`, runtime `1.0.0`, update group `0ce732a0`, no
APK / no `version` bump) — theme *polish + honesty*: extracted `showToast` to a shared util, fixed the
Hutang chevron overlapping its status pill, adopted the shared `SearchField` in User/PilihUser, wired
"Daftarkan User Baru" into the rental flow, removed two dead Edit buttons + the dead notification bell,
and added the Beranda version footer. Verified green (compile clean, 22 suites / 89 tests). Spec +
outcome: `docs/releases/v1-0-2.md`.

> ⚠️ **Do not bump `version` in `app.json` for an OTA-only release** (as v1.0.2 and v1.0.1 were).
> `runtimeVersion` policy is `appVersion`, so bumping it would target OTA at a runtime mom's installed
> APK does not report (still `1.0.0`) — she would silently stop receiving updates. The displayed
> version comes from a JS constant instead (`app/config/release.ts`).

### Agent System (built + merged to master 2026-07-16)

Role-based delivery agents + workflow. Canonical playbooks: `docs/agents/` (see its `README.md`).
Roles: `/product`, `/pm`, `/lead` (session **skills** — run in your session, set the model to match)
and `product`/`pm`/`lead`/`developer-backend`/`developer-frontend`/`tester` (**subagents**, models
pinned in `.claude/agents/`). Files are the handoff contract between role-sessions:
`docs/prd/` (PRDs) → `docs/releases/` (release plans) → `docs/reports/` (release + test reports).
`/lead` runs gated: it writes its pre-execution state + dispatch plan into the release report and
**halts for Farrel's approval before dispatching any subagent**, then fills in the post-execution
sections after.
Design + plan: `docs/superpowers/{specs,plans}/2026-07-16-agent-system*.md`.
**Verified end-to-end + merged to master 2026-07-16:** the full delivery chain was run once on a
throwaway item (`/lead` brokering a connector signature → `developer-backend` + `developer-frontend`
→ `tester`, full suite green), then torn down; the branch merged clean (fast-forward, zero app-code
change). Only the single `product` consult had been proven before that.

> New `.claude/agents` files register only on **session restart** (skills register live). `.claude/`
> is gitignored except `agents/` + `skills/`. Effort is **not** a frontmatter key — set session effort
> for skills; subagents run at their model default.

### Where work lives (docs split 2026-07-12)

| Doc | Contains |
|---|---|
| `docs/feedback-and-improvements.md` | **Closed history** — v1.0 Phase 7 + v1.0.1 only |
| `docs/releases/v1-0-2.md` | ✅ Shipped OTA 2026-07-15 (polish + honesty). |
| `docs/releases/v1-0-3.md` | ✅ Shipped 2026-07-21 — edit active rental + auth hardening + money fix. |
| `docs/releases/v1-0-4.md` | ⏳ Published OTA 2026-07-23 — system-nav inset + text-scale clamp. **Awaiting Mom's sign-off** (`docs/reports/v1-0-4-visual-audit.md`). |
| `docs/prd/` | PRD-1 ✅ shipped (amended A-1) · PRD-2 PDDIKTI · PRD-3 v1.1 backend · PRD-4 ⏳ delivered v1.0.4 (**amended A-1**) · PRD-5 ⏳ delivered v1.0.4 · PRD-6 **gated behind PRD-8, not started** · PRD-7 Beranda · PRD-8 ⏳ delivered v1.0.5 (**amended A-1, A-2**) |
| `docs/releases/v1-0-5.md` | ⏳ Published OTA 2026-07-30 — PRD-8, the field-box convention. **Awaiting Mom's sign-off** (`docs/reports/v1-0-5-visual-audit.md`). Not yet merged to `master`. |
| `docs/field-box-convention.md` | 🔴 **The normative rule for which fields look editable.** Read before styling any field or control — see below. |
| `docs/releases/v1-1.md` | Undesigned — replacing Supabase with a bespoke backend |
| `docs/known-technical-debt.md` | Standing debt register, triaged per release |

> **Handoff docs:** `/handoff-prompt` output (AI Continuation Documents) goes in `docs/handoff-prompts/`,
> not the repo root.

### v1.0.0 Roadmap (complete)

`docs/superpowers/specs/2026-05-26-v1-roadmap-design.md`

| Phase | Work | Status |
|---|---|---|
| 0 | Shared form-component library | ✅ Done |
| 1 | Native-dep bake + EAS smoke build | ✅ Done |
| 2 | Branding (icon, splash) | ✅ Done |
| 3 | Backend design (schema, RLS, auth) | ✅ Done |
| 4 | Supabase build + connector swap | ✅ Done |
| 5a–5e | Auth, User CRUD, Hutang, Penyewaan tabs | ✅ Done |
| 6 | Photo upload | ✅ Done |
| 7 | Feedback polish + QA + APK ship | ✅ Done — Stage A (UUID, OTA, APK) ✅ · Stage B (Stitch redesign, core screens 09–15) ✅ · Stage B2 (rental-flow redesign + copy items 4/5/6/8) ✅ · Stage C (edit/delete pembayaran + Tujuan field) ✅ |

**Goal:** Single APK to mom that is the real day-to-day app. Everything post-APK via OTA.

## Connector-Contract Rules (`docs/02` §3)

These are the most important rules in the project. They make the in-memory → Supabase
swap a connector-layer-only change.

1. **UI never touches raw data.** No data arrays in screen components. All reads/writes
   go through connector functions (`getRentals()`, `createRental()`, etc.).
2. **Connector signatures are locked.** Function name, parameters, and return type
   form the contract. Implementations may change; signatures must not.
3. **All connectors are `async` (return `Promise`).** Even the in-memory ones. If
   in-memory connectors were synchronous, every UI caller would need `await` added
   during migration — that's rewriting the UI, which the architecture exists to avoid.
4. **UI owns camelCase types.** Define UI types in camelCase; never let Postgres
   row shapes (snake_case) appear in screen code. The connector translates row ↔ UI type.

### ⚠️ Supabase errors are NOT `Error` instances

The client does not use `.throwOnError()`, so `supabase.rpc()` / `.from()` return `error` as a
**plain object** (`{message, details, hint, code}`). A connector that does `if (error) throw error`
throws that plain object — and any caller doing `e instanceof Error ? e.message : "…"` gets
**`false` every time** and silently discards the real Postgres message.

- When a connector's error message must reach the UI, throw a real Error:
  `if (error) throw new Error(error.message)`. The four `hardDelete*` connectors do this; the
  ~24 other `throw error` sites in `services/rentals/index.ts` still don't (logged as debt).
- **Never mock a Supabase failure as `new Error(...)` in tests.** Supabase never produces that
  shape, so the test proves your belief about the library rather than its behavior — this exact
  mock hid a real bug through two green reviews. Mock the plain-object shape.

## The Field-Box Convention (`docs/field-box-convention.md`)

Shipped by PRD-8 / v1.0.5. **One visual rule, defined once:** a value Mom can change sits in a **field
box**; a value that only displays information does not. Read `docs/field-box-convention.md` before
styling any field or control.

- **The one definition site is `app/components/form/FieldBox.tsx`.** Never declare a second field-box
  style anywhere. It supplies `colors.surface`, `colors.outline`, radius **12**, `minHeight` **52**, and
  it is `<View style={[styles.box, style]}>{children}</View>` — no `cloneElement`, no prop injection, so
  it structurally cannot alter what it wraps.
- Every data-entry `<TextInput>` belongs in one. The allow-list is **exactly two** files —
  `DetailSewaScreen` (fenced, debt #4) and `LoginScreen`. **A third entry is a scope breach, not a test
  detail.** Controls like `SearchField` are a separate exemption (they filter, they don't record).

> 🔴 **The trap that would quietly destroy this convention.** Controls (buttons, chips, steppers)
> deliberately use **`outlineVariant` + radius 10**; Fields use **`outline` + radius 12 + `minHeight` 52`**.
> Unifying those two token sets looks exactly like tidying up an inconsistency — and it would **actively
> break the release**, because a bordered, filled control wearing the field-box border colour and radius
> **reads as a field box**, and the entire proposition is *boxed = a value you can change*. The
> difference is load-bearing, not an oversight.

> ⚠️ **The automated audit cannot save you here.** AC-6 checks that the field-box **token set** is
> declared once — it is an **exact-match** audit and is *provably blind* to a near-miss (debt **#19a**:
> the one real rogue box in this codebase differed on every single value and was caught by a human on a
> device). A structural detector was tried and rejected because nothing machine-readable distinguishes a
> Field from a Control. **On this convention, the reviewer is the control, not the test.**

## Rental Math

The calculation logic in `docs/02` §6 **must be correct**. Consult it before touching
any code related to:
- Tariff composition (6h / 12h / 24h periods, multi-day combinations)
- Fuel adjustment (more fuel returned → suggest reducing subtotal; less → suggest adding)
- Payment: `Sisa = Total Tagihan − Σ payments`
- Auto-debt creation: when `Sisa > 0` at return, automatically create a Hutang record

## Stack

- Expo SDK 55 (dev-client), React Native 0.83, **Ignite** (React Navigation — NOT Expo Router)
- TypeScript strict mode enabled
- Supabase (`@supabase/supabase-js` v2)
- EAS Build (APK), Expo Updates (OTA)

## Key Paths

| Path | What |
|------|------|
| `apps/lavender-ops-mobile/app/screens/` | All screen components |
| `apps/lavender-ops-mobile/app/components/form/` | Shared form primitives (**FieldBox**, SectionLabel, FieldCard, FuelGauge, Stepper, RupiahInput, PhotoRow, BottomActionBar) |
| `apps/lavender-ops-mobile/app/navigators/` | MainNavigator (bottom tabs) + stack navigators |
| `apps/lavender-ops-mobile/app/theme/` | Ignite theme — import via `useAppTheme()` hook; type screen styles with `ThemedStyle<ViewStyle>` |
| `apps/lavender-ops-mobile/app/services/rentals/` | Connector layer (async functions, types, seed data) |
| `docs/02-demo-development.md` | Connector-contract rules, rental math |
| `docs/releases/` | Per-release specs — `v1-0-2.md` is the open one |
| `docs/known-technical-debt.md` | Standing debt register (cross-release) |
| `docs/feedback-and-improvements.md` | Closed history: v1.0 Phase 7 + v1.0.1 outcomes |
| `docs/verification/` | SQL scripts that verify live DB behavior (RLS, `SECURITY DEFINER` RPCs) — read its README before writing a new one |
| `docs/superpowers/specs/2026-05-26-v1-roadmap-design.md` | Full v1.0.0 roadmap and phase ordering |

## Commands

```powershell
cd apps/lavender-ops-mobile
pnpm run compile            # TypeScript check (npx tsc --noEmit also works)
pnpm run lint               # ESLint auto-fix
pnpm test                   # Jest unit tests
pnpm run start              # Expo dev server (requires dev-client APK on device)
pnpm run build:dev          # EAS cloud build — dev APK
pnpm run build:preview      # EAS cloud build — preview APK (for mom testing)
pnpm ota:publish --message "..."   # Publish an OTA JS update to mom (preview channel)
eas update:list --branch preview   # See published OTA updates
```

> **OTA model:** mom runs the `preview` APK (channel `preview`). Ship JS/asset changes with
> `pnpm ota:publish` — applied on her next app launch. The `runtimeVersion` policy is
> `appVersion` (fingerprint computed differently Windows↔EAS, so it would have stranded OTA
> delivery), meaning OTA updates target the app `version`; when native deps change, bump
> `version` in app.json and ship a new APK. `expo-updates` is disabled in `dev` builds, so
> verify OTA behavior on a `preview` build, not via Metro.

## Database Migrations

The project is linked to Supabase project `tuufzjxoprjsrrkagncz`. The CLI is a devDependency —
there is no global install, so **always `npx supabase`**, run from `apps/lavender-ops-mobile`.

```powershell
npx supabase migration list                 # Which migrations are applied? ALWAYS check first.
npx supabase migration new <name>           # Create a new migration file
npx supabase db push                        # Apply pending migrations to remote
npx supabase db query --linked -f x.sql     # Run a query (Management API — no DB password)
```

- **Never hand-paste migration SQL into the web SQL editor.** That applies the schema without
  recording it in `supabase_migrations.schema_migrations`, so `migration list` and the console's
  Migrations page both go blind. Migrations 0001–0016 were applied that way and had to be
  back-filled with `migration repair`; migration 0016 was found never to have run at all.
- Versions are `0001`-style, not the Supabase-default 14-digit timestamp. The CLI accepts these
  fine (it sorts version strings lexicographically), but the console cannot parse them as dates,
  so its "Inserted at" column reads *Unknown* for them. Cosmetic only. New files from
  `migration new` will be timestamped and still sort after `0016`.
- `migration repair --status applied <v>` writes a history row **without executing the SQL**.
  Only ever use it for a migration you have confirmed is already in the database — otherwise
  `db push` skips it forever and the schema silently drifts.
- `seed.sql` lives at `supabase/seed.sql` (not in `migrations/`) and runs only on local `db reset`.
- **`SECURITY DEFINER` only bypasses RLS for what runs *inside* the function.** Any client-side
  step in the same workflow — a storage call, a follow-up table write — is still an RLS subject and
  needs its own policy. This was missed once: photo cleanup after a hard-delete ran client-side,
  `storage.objects` had no DELETE policy, and the removal failed silently (fixed in `0017`).
- Verifying live DB behavior (RLS, RPC gates, cascades)? See `docs/verification/` — and note that
  session-level `set_config(..., false)` does **not** survive across statements against this project
  (pooled connections), so `auth.uid()` impersonation must happen atomically inside one function call.

## Windows Notes

- **Developer Mode** must be enabled for npm workspace symlinks
  (Settings → For Developers → Developer Mode)
- **Long paths**: if 260-char errors appear, run as Admin:
  `reg add "HKLM\SYSTEM\CurrentControlSet\Control\FileSystem" /v LongPathsEnabled /t REG_DWORD /d 1 /f`
- **`.env` files**: save as UTF-8, not UTF-16 LE (use VS Code, not Notepad)
- **Watchman**: not on Windows — Metro uses fs polling (slightly slower; no config needed)
