# PROJECT CONTINUATION DOCUMENT
## Session 7 — 30 July 2026, 11:30 · **v1.0.5 is PUBLISHED. The release is closed except for Mom.**

> **Read this first.** v1.0.5 shipped OTA on **2026-07-30**. **All fourteen dispatches are complete,
> verified and committed. The working tree is CLEAN and the suite is FULLY GREEN.** Exactly one thing is
> outstanding and **no amount of code can close it**: Mom must look at her own phone and say, unprompted,
> which fields she can change (**AC-12**). Everything else is done. `docs/reports/v1-0-5.md` (~4,000 lines)
> is the authoritative record.

---

### 1. PROJECT IDENTITY

- **Project Name:** LAVENDER (`lavender-app`) — mobile app at `apps/lavender-ops-mobile`
- **What This Project Is:** An internal vehicle-rental operations tool for Farrel's mom's business. Two
  users: **Mom** (role `ops`, primary operator, ~50, Android Poco M3/MIUI, `fontScale` ≈ 1.4) and **Farrel**
  (role `admin`, the developer). Not on the Play Store — APK sideloaded, updates ship OTA.
- **Primary Objective (v1.0.5, delivered):** Mom can tell **by looking** which fields she can change and
  which merely display information — one shared "field box" visual convention, defined once
  (`app/components/form/FieldBox.tsx`) and applied app-wide. Delivered by **PRD-8**.
- **Strategic Intent:** Every release since v1.0.3 closes the gap between "the app works" and "the app
  works *for Mom*". PRD-8 also **gates PRD-6** (a dedicated rental edit screen): the convention had to ship
  first, or PRD-6 would invent a one-screen visual language PRD-8 would then have to unpick.
- **Hard Constraints:**
  - **OTA only** for the v1.0.x line. No migration, no RPC, no RLS change, no Edge Function, no native
    dependency. `app.json` `version` stays **`1.0.0`** — bumping it targets OTA at a runtime Mom's installed
    APK does not report, and **she would silently stop receiving updates, with no error and no symptom.**
    The displayed version comes from `app/config/release.ts` (`RELEASE`, now `"1.0.5"`).
  - **The rental math must not move.** `docs/02` §6 is the authority; `app/utils/rentalMath.ts` had
    **zero diff across the whole of v1.0.5**.
  - **PRD-1's permission matrix is untouched** (`RentalDetailScreen.editLogic.ts`).
  - **Lead never opens code.** Lead works from reports and specs. Running `pnpm test` / `eslint` / `git` is
    fine; reading `app/**` is not. See §6.3 for the two techniques that make this workable.

---

### 2. WHAT EXISTS RIGHT NOW

**Built and working**

- v1.0.1 / v1.0.2 / v1.0.3 shipped ✅.
- **v1.0.4 published OTA 2026-07-23**, merged to `master` 2026-07-25 — **still awaiting Mom's sign-off**;
  do not call it "shipped".
- **v1.0.5 PUBLISHED OTA 2026-07-30** — channel `preview`, runtime `1.0.0`, update group
  **`53800cd0-6c09-4c77-9e76-1f41977d3a3c`**, no APK / no `version` bump. Verified via
  `eas update:list --branch preview`. **NOT yet merged to `master`.**
- **Measured by Lead on 2026-07-30 (never quoted from an agent):**
  **65 suites / 328 tests — 328 passing, 0 failing** · `npx tsc --noEmit` **exit 0** ·
  lint **121** real non-`prettier` errors · AC-9 characterisation instrument **2 suites / 46 tests green**.

**Partially built**

- **v1.0.5's AC-12 is open.** Mom's own phone is the only thing that can close it.
- **v1.0.4's AC-8 (PRD-4 and PRD-5) are open**, same reason. **One combined visit closes all of it —
  three separate verdicts, never merged into one.**
- **Debt #4 / #15 partially paid.** `PengembalianScreen` has its first-ever coverage;
  **`DetailSewaScreen` still has zero test files of any kind.**

**Broken or blocked**

- **Nothing is broken.** Suite green, types clean, tree clean, all fences verified. **If you find red, it
  is new and it is yours.**
- One accepted lint regression: **121 vs a 120 baseline** — a dangling `queryByText` binding at
  `RentalDetailScreen.test.tsx:441`. Accepted `[by-Farrel]`, ledgered under debt #6, owed by v1.0.6 as
  debt **#24**.

**Not started**

- **v1.0.6.** Nothing scoped. See §4 for the recommended contents.
- Merging `v1.0.5-which-fields-you-can-change` to `master`.
- PRD-6, PRD-7, PRD-9 (PRD-9 does not exist as a file yet — it is a *proposed* number).

---

### 3. ARCHITECTURE & TECHNICAL MAP

- **Stack:** Expo SDK 55 (dev-client), React Native 0.83, **Ignite** on **React Navigation — NOT Expo
  Router**. TypeScript strict. Supabase v2. EAS Build + Expo Updates.
  `@testing-library/react-native@^13.2.0`, Jest via `jest-expo`.
- **Key paths:**

  | Path | What |
  |---|---|
  | `app/components/form/FieldBox.tsx` | **The convention's one definition site.** `<View style={[styles.box, style]}>{children}</View>` — no `cloneElement`, no prop injection, so it *structurally cannot* alter what it wraps. Supplies `colors.surface`, `colors.outline`, radius **12**, `minHeight` **52** |
  | `docs/field-box-convention.md` | **The normative rule.** Now pointed at from `CLAUDE.md`. Read before styling any field or control |
  | `app/components/AppText.tsx` | v1.0.4 passthrough exporting `Text` **and `TextInput`** with the font-scale clamp. **All screens import from here, never `react-native`.** Contributes **zero** `<TextInput` grep matches by construction (aliased import) — *do not "fix" the regex* |
  | `app/screens/PengembalianScreen.tsx` | 50KB rental-math screen (fuel adjustment, auto-debt). Migrated in v1.0.5. The release's dangerous file |
  | `app/screens/PengembalianScreen.characterization.test.tsx` | **The AC-9 instrument** (2 suites / 46 tests with `rentalMath.test.ts`). **A developer may never edit this** |
  | `app/screens/DetailSewaScreen.tsx` | 48KB tariff composition, **fenced** (debt #4). **Zero tests.** Never opened in v1.0.5 |
  | `app/utils/rentalMath.ts` | The extracted math. **ZERO diff across all of v1.0.5** |
  | `app/screens/RentalDetailScreen.editLogic.ts` | PRD-1's permission matrix. **NOT `app/utils/editLogic.ts`** — that path never existed (finding C-5) |
  | `test/findBorderedAncestor.ts` | ⑦'s `borderColor`-keyed ancestor walk. **Exists because height-keyed walks match the wrong node** (F-15) |
  | `docs/reports/v1-0-5.md` | **The authoritative release record** (~4,000 lines) |
  | `docs/reports/v1-0-5-visual-audit.md` | **Mom's device checklist. Row A1 is the release's real test** |
  | `docs/reports/v1-0-5-tests.md` | ⑦'s full test report |

- **Delivery chain (not the app):** `docs/prd/` (Product owns) → `docs/releases/` (PM owns) →
  `docs/reports/` (**the Lead release report**). Subagents do the work; Lead brokers contracts, collects
  reports, **re-runs every number**, and labels each decision `[by-agent]` or `[by-Farrel]`.
  Roles: `/product`, `/pm`, `/lead` are session **skills**; `product`/`pm`/`lead`/`developer-backend`/
  `developer-frontend`/`tester` are **subagents** with models pinned in `.claude/agents/`.
- **Connector contract (`docs/02` §3):** UI never touches raw data · connector signatures locked · all
  connectors `async` · UI types camelCase, never Postgres row shapes.
- **Naming:** release docs `v1-0-5.md` (hyphens); git branches/tags `v1.0.5`.
- **External:** Supabase project `tuufzjxoprjsrrkagncz` (**not touched in v1.0.5**), EAS.

---

### 4. RECENT WORK — WHAT JUST HAPPENED (HIGH PRIORITY)

#### Git state, exactly — measured 2026-07-30 11:30

| | |
|---|---|
| Branch | **`v1.0.5-which-fields-you-can-change`** (not merged to `master`) |
| HEAD | **`54d6d22`** `feat(v1.0.5): the Kembali label agreement, and the release close-out` |
| **Working tree** | ✅ **CLEAN** |
| AC-9's "before" state | **`49fae63`** — quote this SHA |

```
54d6d22  feat(v1.0.5): the Kembali label agreement, and the release close-out
241c9a2  test(v1.0.5): dispatch 7 — the durability layer, the acceptance pass, and the ship-time sweep
48fc8a4  docs(v1.0.5): S5 — the report merge pass, dispatches 8, 9 and the final math review
24a3df4  feat(v1.0.5): the device-findings bundle — dispatch 9
ad34bbb  fix(v1.0.5): the Kembali row drops its inline Edit control
f0a965e  fix(v1.0.5): RentalDetailScreen shows the actual Kembali/returnedAt — dispatch 10
99a179b  feat(v1.0.5): the PengembalianScreen D-5 migration — dispatch 5
49fae63  test(v1.0.5): repair the characterisation suite   <-- AC-9 "before"
```

#### What this session (S6) did

Resumed as Lead on **Opus 5 xhigh** (sanctioned fallback; Fable high is primary). Re-measured every
baseline first — **four sessions, identical numbers**.

| Activity | Outcome |
|---|---|
| **⑦** `tester` (the last planned dispatch) | 10 new suites + 1 helper. **No release-failing finding.** All four durability tests mutation-verified |
| Ship-time sweep | **7 new debt items (#17–#24)**, #14 **struck**, #6's ledger closed and reopened, #4/#15 marked partially paid, **#16's stale claim corrected** |
| AC-13 | **CLOSED `[by-Farrel]`** — his own-device cross-screen round trip |
| **⑫** `developer-frontend` | *Dikembalikan* → *Kembali* on `RentalDetailScreen`. **Stopped mid-flight by Farrel** |
| **PUBLISH** | **Farrel published it himself** — update group `53800cd0-…` |
| Close-out | `CLAUDE.md`, release plan, report, debt register all updated; committed `54d6d22` |

#### 🔴 Decisions made this session — DO NOT UNDO THESE

**`[by-Farrel]`:**

1. **AC-13's device round trip was a BLOCKING pre-publish gate**, and he walked it and verified it. It is
   the **only verification in the release that crosses a screen boundary** (F-13).
2. **The *Dikembalikan* → *Kembali* label change**, requested knowing it collapses a state discriminator
   (see below).
3. ***"no, leave it. I'll accept the risk"*** on hardening the tests around that label change.
4. ***"its published already so its a debt for next version"*** — the lint +1 is v1.0.6's, not a hotfix.

**`[by-agent]`, each with its reason:**

- **AC-6's PASS is honest despite a proven blind spot.** AC-6 is worded as *"the field-box style set
  (border colour + fill + radius + `minHeight`) is declared in **exactly one** file"* — an **exact-token**
  audit, which is what it says and what it does. Marking it FAIL would invent a criterion nobody wrote.
  The near-miss gap is recorded as debt **#19a** instead.
- **The near-miss must NOT be "fixed" by a cleverer test.** ⑦ built the obvious token-agnostic structural
  detector (bordered + filled + rounded + fixed-height) and it **immediately false-positived on
  legitimate Controls** (`stepperBtn`, `methodChip`). **Root cause: nothing machine-readable
  distinguishes a Field from a Control.** Closing it is product-code work.
- **Debt #14 struck as FALSE.** ⑦ was told to *try* writing `.md` and it wrote both reports first try.
  The register asserted the opposite for a full release **while the role's own tool list said otherwise.**
- **⑫ was dispatched with a hard STOP gate rather than a plain instruction**, because count-only grep
  showed `RentalDetailScreen.tsx` already contained `"Kembali"` twice.

#### 🔍 ⑫'s finding — why the label change was bigger than it looked

`RentalDetailScreen.tsx:309` held `showActualReturn ? "Dikembalikan" : "Kembali"`.

| Rental state | Label **before** | Date rendered |
|---|---|---|
| ACTIVE, or COMPLETED with no `returnedAt` | **"Kembali"** | planned `dueAt` |
| COMPLETED with a real `returnedAt` | **"Dikembalikan"** | actual `returnedAt` |

The label was **naming the row AND telling the reader which time they were looking at.** It is now a
constant `"Kembali"`, matching what `PengembalianScreen` already calls the same value — one value, one
name. **"Rename a label" and "collapse two mutually-exclusive labels into one" are different decisions
with the same one-line diff.**

> **AC-13's guard survives, and this is settled.** Before being stopped, ⑫ ran the mutation — re-pointing
> the row from `returnedAt` back to `dueAt`, i.e. reintroducing dispatch ⑩'s exact defect — and reported
> **"the mutation is caught by existing date assertions."** The label was belt; the date assertion is
> braces. ⚠️ **This is ⑫'s testimony, not Lead's measurement** (Lead cannot edit code). Debt #24 asks
> whoever takes it to re-run the mutation once and convert the release's one remaining agent-reported
> claim into a measured one.

#### The publish inverted the normal order — know this before reading commit timestamps

`ota:publish` bundles the **working tree**, and ⑫'s change was uncommitted at publish time. So the live
bundle **includes** *Kembali*, and commit `54d6d22` **records what was already shipped** rather than
preceding it. **If the session had ended between publish and commit, the live bundle would have contained
a change with no commit anywhere describing it.**

#### Open threads / not yet implemented

- **AC-12 and v1.0.4's AC-8 — one combined visit with Mom, three separate verdicts.** Her checklist is
  `docs/reports/v1-0-5-visual-audit.md`; v1.0.4's is `docs/reports/v1-0-4-visual-audit.md`.
- **Merge `v1.0.5-which-fields-you-can-change` → `master`.** Not done. v1.0.4 was merged *after* publish
  too, so this is the established order.
- **v1.0.6, Lead's recommendation:** bundle **A-4a** (Durasi shows actual elapsed, via a
  `formatActualDuration` **extracted to a shared util** — Farrel's constraint) with **debt #16**,
  **debt #24**, and **PRD-9**. Extracting the helper properly wants the debt-#4 fence legitimately open.
- **🔴 A v1.0.6 gate that must not be inherited silently:** Farrel chose a *substitutive* return row
  knowing in-app lateness becomes unreconstructable. **In v1.0.5 it is not** — Durasi still shows the
  booked package and `dueAt` was computed from it, so the planned return stays derivable from Mulai +
  Durasi **for one release only.** It becomes genuinely unrecoverable the moment A-4a flips Durasi.
  **v1.0.6 must re-confirm that trade explicitly.**
- **Debt #6's ceiling number is still owed by Farrel.** The ratchet is *"lowest measured baseline + 10"*;
  with the baseline at **120** the ceiling is **130** (down from 132).

---

### 5. WHAT COULD GO WRONG

**Known issues / live debt inside the blast radius**

- **Debt #16 — `returnedAt` defaults to `new Date()` at screen-open.** Renders a plausible wrong time, has
  already produced one wrong persisted record, and has **no in-app correction path**. **Do not touch its
  value.** F-11 removed the only explicit affordance on that row, so **the box is now its only signal.**
- **Debt #12 — two `docs/02` §6 ↔ code divergences**, both in `PengembalianScreen`: `applyFuelSuggestion()`
  appends an extra-fee line instead of adjusting Subtotal, and the suggestion row renders amber
  unconditionally. **Zero money impact. Which side is wrong is an open Product question. Do not "fix"
  either** — two independent `rental-math-reviewer` passes confirmed them preserved.
- **Debt #21 — the `Terapkan` double-charge is a REAL money defect and it is still live.**
  `applyFuelSuggestion` appends unconditionally and the suggestion row never dismisses, so **two taps
  append two `Bensin` lines and charge twice.** Pre-existing, deliberately not fixed in v1.0.5, routed to
  Product. Line numbers in the register predate the D-5 migration — **re-locate, don't trust the offsets.**
- **Debt #19 — the durability audits have three blind spots**: AC-6 vs a near-miss (a), AC-7 vs
  date-picker Fields (b, by construction — *no automated criterion can catch a third picker*), and
  height-keyed ancestor walks (c, F-15).

**Edge cases that have already cost this project time**

- 🔴 **`npx jest 2>&1 | …` in PowerShell dies with EMPTY output and exit 1.** Jest writes progress and its
  summary to **stderr**; redirecting a native exe's stderr wraps each line in a `NativeCommandError` and
  kills the pipeline. **It reads exactly like catastrophic failure and is nothing of the kind.** Measure
  with `npx jest --json --outputFile=<path>` and parse the JSON.
- A jest run with failures exits non-zero. Normal, not a tool error.
- 🔴 **Run jest from `apps/lavender-ops-mobile`, NEVER the monorepo root.** A root run resolves a different
  config, sweeps in a stale `.worktrees/` tree, and reports failures in files nobody touched.
- 🔴 **`git diff` is blind to untracked files** (debt #13). An untracked path has **no index entry**, so
  there is no "before" side to diff against — it is not reported as changed because the diff machinery
  does not know it exists. **Always pair `--stat` with `git status --short`.** This recurred twice in
  v1.0.5, once against the very session documenting it.
- 🔴 **Never `pnpm run lint`** (auto-fixes) and **never `eslint --fix` / `prettier --write`** repo-wide
  (debt #6a — renormalizes every file including both rental-math screens). Measure read-only:
  `npx eslint . -f json -o <path>`, count `severity === 2` with `ruleId` not starting with `prettier`.
- **`Platform.select()` cannot be influenced by reassigning `Platform.OS`** (debt #11). And per **F-7**,
  jest resolves `datetimepicker` to its **iOS** implementation regardless of the mock — **Mom is on
  Android**. **Never mock the whole `react-native` package by spreading `jest.requireActual`** —
  `DevMenu` throws.
- **Supabase errors are plain objects, not `Error` instances.** Never mock a failure as `new Error(...)`.
- **PowerShell here-strings mangle multi-line `git commit -m`**, and `Set-Content -Encoding utf8` writes a
  **BOM** into the commit subject. **Write the message with the `Write` tool, then `git commit -F`.**
  PowerShell `>` also writes a BOM — use the **Bash tool** to stage text artifacts.
- **`react-native/sort-styles` compares case-SENSITIVELY and returns on the first violation per pass**
  (F-9), so its count is a floor, not a total.

**Assumptions that could be wrong**

- ⚠️ **That `FieldBox` looks right on Mom's device at `fontScale` 1.4.** Only she settles it. **This is
  AC-12 and it is the whole remaining release.**
- ⚠️ **⑫'s mutation result is agent testimony, not a Lead measurement.** See debt #24.
- ❓ **That the *Kembali* box reads as "you can change this" to Mom.** This is PRD-8's central premise and
  **visual-audit row A1 is the only test of it.** Nothing automated can substitute.
- ⚠️ Debt #4 / #11 / #12 / #13 / #15 / #16 statuses are read from the register; #12 was re-confirmed in
  code by two reviewers.

---

### 6. HOW TO THINK ABOUT THIS PROJECT

**1 · Files are the handoff contract, and gates are load-bearing.**
`docs/prd/` → `docs/releases/` → `docs/reports/`. Roles hand work to each other through documents, not
conversation, so any session can be resumed by a stranger. Lead runs **gated**: it writes its plan and
**halts for Farrel's approval before dispatching anything**, because subagents run once and cannot be
recalled mid-flight. **v1.0.5's gates paid for themselves repeatedly:** ① dissolved the feasibility risk,
③ found a test that could not fail, ⑥ found a false claim hiding a live defect, ⑪ caught a Lead statement
that was too broad, ⑦ proved AC-6 blind by mutation, ⑫'s stop-gate turned a one-word request into a
decision Farrel actually got to make, and **Farrel's own device found five things no automated criterion
could see.**

**2 · The most common mistake: reasoning about an artefact nobody opened.**
**Eight documented claims failed during v1.0.5, every one caught by going to the source and none by a
reviewer reading a document** — C-1 through C-5, ⑤'s false `height:` count, Lead's "byte-unmodified"
claim, and #16's stale `inlineEditBtn` sentence. Add the historical PRD-4 A-1 case: four agents and a Lead
reasoned for a whole release about a "clipped label" from prose descriptions of a screenshot nobody had
opened; it was a ScrollView fold, not a defect.
**The habit that catches all of them: go to the source, and prove it by running something.**

> **Three corollaries this release earned.** (a) **The conclusion can be right while the reasoning is
> wrong.** (b) **A reviewer who cannot run and an implementer who does not verify produce a confident
> wrong answer between them** — which is why ⑪ (static) and ⑦ (executes) were sequenced, not merged.
> (c) **True statements quietly stop being true.** Neither #16's stale claim nor the report's "⑦ awaiting
> return" line was ever an error; both simply expired in a file nobody had reason to re-read.

**3 · Two Lead techniques worth keeping.**
Lead may not read code, which normally leaves only bad options — trust the self-report, or break the rule.

- **`git diff -G<pattern> --name-only`** lists *which files have a hunk containing a pattern*: a filename
  list, no source. **But a `-G` no-match is also what a mis-scoped path gives you — a good cheap screen
  and a bad proof.**
- **`git grep -c <string> -- <paths>`** gives counts and filenames, no content. **This is what turned ⑫
  from a one-word rename into a change with a documented precondition**, and it found it *before* an agent
  was pointed at the file — the only moment finding it is free.
- **Diffstat-as-cleanup-detector:** after an agent mutates and reverts product code, compare the file's
  diffstat against its pre-mutation measurement. **A left-in mutation changes the number.** This proved
  ⑩'s defect had not returned after ⑫ was *killed* mid-flight — without trusting a report the agent never
  got to finish.
- To supply code *to* a reviewer without reading it: `git diff <base> <head> -- <path> > scratchpad/x.diff`
  and `git show <head>:<path> > scratchpad/File.tsx`, **generated via the Bash tool** so no BOM is written.

**4 · What looks refactorable but must NOT be touched:**
- 🔴 **`DetailSewaScreen`** (48KB, tariff composition). Now that `FieldBox` exists it looks like a
  twenty-minute win. It is behind the debt #4 fence with **zero** tests, and **opening two rental-math
  screens in one release is how a fenced migration stops being fenced.**
- 🔴 **`PengembalianScreen`'s local `FuelGauge` / `Stepper` / `SectionLabel` / bottom bar.** The two
  `FuelGauge` copies have **already diverged on `max`** — migrating one is a *behavioural* change on a
  money path wearing a refactor's clothes.
- 🔴 **The Controls' `outlineVariant` + radius 10.** Unifying Control and Field tokens looks tidy and would
  **actively break the release**: a bordered, filled control wearing the field-box border colour and radius
  **reads as a field box**, and PRD-8's whole proposition is *boxed = a value Mom can change*. Only
  `CLAUDE.md`, `docs/field-box-convention.md` and the release report say the two must differ, so a future
  agent "tidying" them would be doing something reasonable-looking and destructive.
- **`durationToPaket` for an actual elapsed duration** (debt #22). `formatPaket(...durationToPaket(...))`
  composes two existing exports with zero new arithmetic. **It looks free. It is wrong** —
  `durationToPaket` **snaps up to a saleable billing tier**, overstating reality by up to 5 hours *in the
  vocabulary of a charge*, on the one row whose purpose is truthfulness.
- **Debt #12's two divergences** and **`returnedAt`'s default.**
- **The repo-wide CRLF/lint state** (debt #6a) and **`app/services/api/`** (dead Ignite scaffolding, kept
  deliberately as v1.1's HTTP-client skeleton, debt #7).

---

### 7. DO NOT TOUCH LIST

- **Do NOT re-run any v1.0.5 dispatch.** ①–⑫ are closed, verified, committed, published.
- **Do NOT reopen the money gate.** Two `rental-math-reviewer` passes closed it; `rentalMath.ts` has zero
  diff across the release.
- **Do NOT open code as Lead.** Reports and specs only. Dispatch a subagent to touch `app/**`.
- **Do NOT let any developer edit a characterisation test.** If one fails after a developer's change, that
  is the **developer's defect**. **Stop and report.**
- **Do NOT claim v1.0.4 or v1.0.5 "shipped"** before Mom's own confirmation on her own phone. They are
  **published**.
- **Do NOT round a PENDING criterion up to PASS.**
- **Do NOT grow AC-7's allow-list past `LoginScreen` + `DetailSewaScreen`.** A third entry is a scope
  breach, not a test detail. Controls (BR-4) and the dead-code exclusion (`TextField.tsx`) are **separate
  lists**.
- **Do NOT "fix" the `<TextInput` grep to catch `AppText.tsx`.** It contributes zero matches *by
  construction* (aliased import). That is documented, deliberate behaviour.
- **Do NOT add `pendingPayments` edit/delete to `PengembalianScreen`.** It changes the `closeRental`
  payload and belongs to PRD-6.
- **Do NOT bump `app.json` `version`.** It stays `1.0.0`.
- **Do NOT add a native dependency**, open a migration/RPC/RLS/Edge Function, or touch `app/services/`.
- **Do NOT substitute a larger model for a developer-tier subagent.** If `sonnet` is unavailable, **stop
  and hand to Farrel.**
- **The release report is a SINGLE-WRITER artifact** (debt #23a). Treat an unexplained "file modified on
  disk" warning as a **stop-and-check**, not a race to append. Never run two Lead sessions on one report.
- Preserve naming conventions; ask before introducing any framework, library, or dependency.

---

### 8. CONFIDENCE & FRESHNESS

| Section | Confidence |
|---|---|
| §1 Identity, constraints | ✅ HIGH — re-read from CLAUDE.md, PRD-8, release plan across S1–S6 |
| §2 **65/328 all passing, lint 121, `tsc` 0, instrument 46/46** | ✅ HIGH — every number measured by Lead running the command on 2026-07-30, after each dispatch |
| §2 **v1.0.5 published, update group `53800cd0-…`, runtime `1.0.0`** | ✅ HIGH — Lead ran `eas update:list --branch preview` and read it directly |
| §4 Git log, HEAD `54d6d22`, clean tree | ✅ HIGH — `git status --short` / `git log` at 11:30 |
| §4 **No mutation residue in product code** | ✅ HIGH — `RentalDetailScreen.tsx` diffstat byte-identical to its pre-mutation measurement, and all five fences re-diffed |
| §4 ⑦'s mutation results (4 red, 1 green) | ⚠️ MEDIUM — **agent testimony.** Lead verified the *cleanup*, not the results; re-running them requires editing product code, which Lead may not do |
| §4 **⑫'s "mutation caught by existing date assertions"** | ⚠️ MEDIUM — agent testimony from a **partial, killed** run. **Debt #24 asks for this to be re-measured** |
| §4 **AC-6 blind to a near-miss** | ✅ HIGH — proven by mutation, reported against the reporter's own interest |
| §4 Farrel's four rulings | ✅ HIGH — given this session |
| §4 F-15's mechanism | ⚠️ MEDIUM — reported by ⑨, worked around by ⑦; **not independently reproduced by Lead** |
| §5 Debt #4 / #11 / #12 / #13 / #15 / #16 / #21 | ⚠️ MEDIUM — read from the register; #12 re-confirmed in code by two reviewers. **#21's line numbers predate the D-5 migration** |
| **v1.0.5 AC-12 · v1.0.4 PRD-4/PRD-5 AC-8** | ❓ **Structurally PENDING — only Mom's own phone can close them.** This is the entire remaining release |

---

## APPENDIX A — The immediate sequence for the resuming session

1. **Confirm state:** branch `v1.0.5-which-fields-you-can-change` at `54d6d22`, working tree clean,
   v1.0.5 published (update group `53800cd0-…`).
2. **Re-measure before anything** — `npx jest --json --outputFile=…` from `apps/lavender-ops-mobile`
   (expect **65 / 328, all passing**), the eslint JSON one-liner (**121**), `npx tsc --noEmit` (**0**).
   **Never `pnpm run lint`.**
3. **The release is DONE except for Mom.** There is no dispatch to run and nothing to build. The next
   real action is **the combined device visit** — v1.0.5 AC-12 **and** v1.0.4's outstanding PRD-4/PRD-5
   AC-8 rows, in one session, recorded as **three separate verdicts**. Row **A1** of
   `docs/reports/v1-0-5-visual-audit.md` is the one that matters: *"Ask Mom to change the return time
   without showing her how."* Hand her the phone, say only *"Can you change this?"*, **do not point.**
   Hesitation is a **FAIL**.
4. **After her verdicts:** record them in the report and both release plans (a named person, a date, and
   **her words**), then flip v1.0.4 and v1.0.5 to ✅ **shipped** — and only then.
5. **Then merge** `v1.0.5-which-fields-you-can-change` → `master` (v1.0.4 was merged after publish too).
6. **Then scope v1.0.6** — recommended: **A-4a** (actual elapsed Durasi, helper extracted to a shared
   util) + **debt #16** + **debt #24** + **PRD-9**, with the substitutive-trade gate re-confirmed
   explicitly rather than inherited.

> **If Mom's A1 verdict is a FAIL, that is not a bug report — it is PRD-8's central premise failing, on
> the row debt #16 lives on.** Escalate to Product; do not patch the row.
