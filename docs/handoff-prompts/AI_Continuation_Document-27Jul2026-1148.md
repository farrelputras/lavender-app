# PROJECT CONTINUATION DOCUMENT
## Session 6 — 27 July 2026, 11:48 · **v1.0.5 Lead delivery session — one dispatch from the publish gate**

> **Read this first.** You are resuming as the **Lead role** (`/lead`) mid-release. **Eleven dispatches are
> complete, verified and committed. The working tree is CLEAN and the suite is FULLY GREEN.** Exactly one
> dispatch remains before the publish gate: **⑦**. It was dispatched in the last session and **stopped by
> Farrel before it wrote anything** — it must be re-dispatched from scratch. `docs/reports/v1-0-5.md` is the
> authoritative record and your working document.

---

### 1. PROJECT IDENTITY

- **Project Name:** LAVENDER (`lavender-app`) — mobile app at `apps/lavender-ops-mobile`
- **What This Project Is:** An internal vehicle-rental operations tool for Farrel's mom's business. Two
  users: **Mom** (role `ops`, primary operator, ~50, Android Poco M3/MIUI, `fontScale` ≈ 1.4) and **Farrel**
  (role `admin`, the developer). Not on the Play Store — APK sideloaded, updates ship OTA.
- **Primary Objective (v1.0.5):** Mom can tell **by looking** which fields she can change and which merely
  display information. Delivered by **PRD-8** — one shared "field box" visual convention, defined once and
  applied across the app.
- **Strategic Intent:** Every release since v1.0.3 closes the gap between "the app works" and "the app works
  *for Mom*". PRD-8 also **gates PRD-6** (a dedicated rental edit screen): the convention must ship before
  PRD-6 consumes it, or PRD-6 invents a one-screen visual language this PRD would have to unpick.
- **Hard Constraints:**
  - **OTA only.** No migration, no RPC, no RLS change, no Edge Function, no native dependency. `app.json`
    `version` stays **`1.0.0`** — bumping it targets OTA at a runtime Mom's installed APK does not report,
    and **she would silently stop receiving updates.** Displayed version comes from `app/config/release.ts`,
    now `"1.0.5"`.
  - **No math may move.** AC-9 exists to prove the rental calculations came through the migration identical.
  - **PRD-1's permission matrix is untouched** (BR-9 / AC-11).
  - **Lead never opens code.** Lead works from reports and specs only. Running `pnpm test` / `eslint` / `git`
    is fine; reading `app/**` is not. Dispatch a subagent to look at code. (See §6 for the `git diff -G`
    technique that lets you verify fences without reading source.)

---

### 2. WHAT EXISTS RIGHT NOW

**Built and working**

- v1.0.1 / v1.0.2 / v1.0.3 shipped. **v1.0.4 published OTA 2026-07-23**, merged to `master` 2026-07-25 —
  still **awaiting Mom's sign-off**; do not call it "shipped".
- **v1.0.5: ALL PRODUCT CODE IS COMPLETE AND COMMITTED.** Eleven dispatches done:
  ① discovery · ② suite · ②b gaps · ③ math review · ②c repair · ④ primitive · ④b strips · ⑤ migration ·
  ⑥ math review of ⑤'s commit · ⑧ test re-point · ⑨ device-findings bundle · ⑩ `returnedAt` display fix ·
  **⑪ + ⑪b the final-diff math review (PASS — the money gate is closed)**.
- **Measured by Lead on 2026-07-27 (never quoted from an agent):**
  **55 suites / 291 tests — 291 passing, 0 failing** · `npx tsc --noEmit` **exit 0** · lint **120** real
  non-`prettier` errors · AC-9 characterisation instrument **2 suites / 46 tests green**.

**Partially built**

- **v1.0.4's sign-off is outstanding.** PRD-4 AC-8 and PRD-5 AC-8 need Mom's own phone. Mechanisms are
  device-validated (inset 47.27px, `fontScale` ≈ 1.4). Per-screen visual rows in
  `docs/reports/v1-0-4-visual-audit.md` and **Mom's own words** are still owed.
- **The release report needs its final ship-time sweep** — the debt-register additions in "Owed at ship"
  below are **not yet written into `docs/known-technical-debt.md`.**

**Broken or blocked**

- **Nothing is broken.** The suite is green, types are clean, the tree is clean, lint is at its lowest of
  the release. **There is no red anything.** If you find red, it is new and it is yours.

**Not started**

- **⑦** — the durability layer, acceptance criteria and the visual checklist. **The only remaining dispatch.**
- The publish gate, the OTA, AC-12, AC-13.
- The `CLAUDE.md` pointer to `docs/field-box-convention.md`.
- Every debt-register addition owed at ship (§4).
- v1.0.4's overlapping visual rows (approved 2026-07-25 `[by-Farrel]`, then downgraded from a pre-publish
  blocker to *"let it be, and keep flagged"* — **still not walked**).

---

### 3. ARCHITECTURE & TECHNICAL MAP

- **Stack:** Expo SDK 55 (dev-client), React Native 0.83, **Ignite** on **React Navigation — NOT Expo
  Router**. TypeScript strict. Supabase v2. EAS Build + Expo Updates.
  `@testing-library/react-native@^13.2.0`, Jest via `jest-expo`.
- **Key paths:**

  | Path | What |
  |---|---|
  | `app/components/form/FieldBox.tsx` | **The convention's one definition site (BR-6/AC-6).** `<View style={[styles.box, style]}>{children}</View>` — no `cloneElement`, no prop injection, so it *structurally cannot* alter what it wraps. Supplies `minHeight: 52`, `colors.surface`, `colors.outline`, radius 12 |
  | `app/components/PembayaranSheet.tsx` | Shared payment sheet, consumed by **four** screens. Its 3 `TextInput`s boxed by ④; **its rogue `dateRow` retired by ⑨** |
  | `app/screens/PengembalianScreen.tsx` | 50KB rental-math screen. Migrated by ⑤, finished by ⑨. The release's dangerous file |
  | `app/screens/RentalDetailScreen.tsx` | Stripped by ④b, fixed by ⑩. **Certified display-only by ⑪b** |
  | `app/screens/DetailSewaScreen.tsx` | 48KB, **fenced** (debt #4, guard 6). Zero tests. Never opened this release |
  | `app/components/AppText.tsx` | v1.0.4 passthrough exporting `Text` **and `TextInput`** with the font-scale clamp. **All screens import from here, never `react-native`** |
  | `app/utils/rentalMath.ts` | The extracted math. **ZERO diff across the entire release** |
  | `app/screens/PengembalianScreen.characterization.test.tsx` | **The AC-9 instrument** (2 suites / 46 tests with `rentalMath.test.ts`) |
  | `app/screens/RentalDetailScreen.editLogic.ts` | **AC-11's real path.** NOT `app/utils/editLogic.ts` — that never existed (C-5) |
  | `docs/field-box-convention.md` | BR-11's rule doc (D-9). **Not yet pointed at from `CLAUDE.md`** |
  | `docs/reports/v1-0-5.md` | **The authoritative release record and your working document** (~3,700 lines) |

- **How the delivery chain works (not the app):** `docs/prd/` (requirements, Product owns) →
  `docs/releases/` (scoped plan, PM owns) → `docs/reports/` (**the Lead release report**). Subagents do the
  work; Lead brokers contracts, collects reports, **re-runs every number**, and labels each decision
  `[by-agent]` or `[by-Farrel]`.
- **Naming/standards:** UI types camelCase; connectors always `async`; connector signatures locked; screens
  never hold raw data. Release docs `v1-0-5.md` (hyphens); git branches/tags `v1.0.5`.
- **External dependencies:** Supabase project `tuufzjxoprjsrrkagncz` (**not touched this release**), EAS.

---

### 4. RECENT WORK — WHAT JUST HAPPENED (HIGH PRIORITY)

#### Git state, exactly — measured 2026-07-27 11:48

| | |
|---|---|
| Branch | **`v1.0.5-which-fields-you-can-change`** |
| HEAD | **`48fc8a4`** `docs(v1.0.5): S5 — the report merge pass, dispatches 8, 9 and the final math review` |
| **Working tree** | ✅ **CLEAN — nothing modified, nothing untracked** |
| **AC-9's "before" state** | **`49fae63`** — quote this SHA, not `303ed6d` |
| **Final product state** | **`24a3df4`** — the SHA ⑪ reviewed to |

```
48fc8a4  docs(v1.0.5): S5 — the report merge pass, dispatches 8, 9 and the final math review
24a3df4  feat(v1.0.5): the device-findings bundle — Catatan boxed, dateRow retired, buttons aligned — ⑨
ad34bbb  fix(v1.0.5): the Kembali row drops its inline Edit control — D-2's second clause superseded — ⑧
f0a965e  fix(v1.0.5): RentalDetailScreen shows the actual Kembali/returnedAt, not the planned dueAt — ⑩
32cfd1a  docs(v1.0.5): dispatch 5 recorded
99a179b  feat(v1.0.5): the PengembalianScreen D-5 migration — ⑤
49fae63  test(v1.0.5): repair the characterisation suite after the math review   <-- AC-9 "before"
```

#### What this session (S5) did

Resumed from `AI_Continuation_Document-27Jul2026-0906.md` on **Opus 5 xhigh** (sanctioned fallback; Fable
high is the primary). Farrel **lifted both holds**, **closed the device-findings list**, and **approved the
S5 dispatch plan** `[by-Farrel]`.

| Activity | Outcome |
|---|---|
| Re-measured all baselines | Reproduced S4's and the 21:17 session's figures exactly — **three sessions, same numbers** |
| **Report merge pass** | All six obligations discharged (below) |
| **⑧** `tester` | Re-pointed the D-2 pinned interaction + 2 stale comments. Green |
| **Commit `ad34bbb`** | Farrel's edit + ⑧ as ONE commit — the branch never carried a red commit |
| **⑨** `developer-frontend` | All five device findings. Green. **Commit `24a3df4`** |
| **⑪ + ⑪b** `rental-math-reviewer` | **PASS on the money fence.** The gate is closed |
| **Commit `48fc8a4`** | The merged report + the two absorbed sidecars |
| ⑦ dispatched | **Stopped by Farrel during its reading phase. It wrote nothing.** Re-dispatch from scratch |

#### The merge pass — all six obligations DONE, do not redo them

1. ✅ Stale *"⑥ still on hold"* lines corrected; ⑥'s scope stated precisely (**⑤'s committed migration only**).
2. ✅ `v1-0-5-dispatch-6.md` absorbed into the main report **in full**. (The sidecar file still exists and is
   now committed; it is redundant. Delete at ship if you like — the report is authoritative.)
3. ✅ The 21:17 session's decision log absorbed, **with its colliding findings renumbered**.
4. ✅ ⑩ recorded.
5. ✅ The tail's stale A-4a scoping carries a superseded-notice.
6. ✅ ⑤'s false *"only two `height:` declarations"* sentence struck and corrected.

#### 🔢 Finding numbers — CANONICAL. Do not re-derive.

| # | Finding |
|---|---|
| **F-10** | AC-7 is blind to date/time-picker Fields **by construction** |
| **F-11** | Farrel's edit removed the *Kembali* inline Edit control (**ruled intentional**, D-2 clause 2 superseded) |
| **F-12** | `PembayaranSheet`'s `dateRow` was a rogue second field-box style (**closed by ⑨**) |
| **F-13** | **No test in this project crosses a screen boundary** (was the 21:17 session's "F-10") |
| **F-14** | The **`durationToPaket` reuse trap** (was the 21:17 session's "F-11") |
| **F-15** | 🆕 **Height-based ancestor-walk helpers silently match the WRONG ancestor** — see below |

#### 🆕 F-15 · The ancestor-walk trap — ⑦ MUST be told this before it writes assertions

⑨ discovered that the project's existing height/`minHeight`-based ancestor-walk test helper **matches the
wrong ancestor** when the field's own inner style also declares `height`/`minHeight`. Concretely:
`notesInput` declares `minHeight: 96`, which sits *below* `FieldBox`'s `minHeight: 52` in the tree, so the
walk stops early and never reaches the box.

> **It fails by finding *something* rather than by finding nothing — the dangerous kind.** The test passes
> and proves nothing. ⑨ worked around it with a `borderColor`-based predicate. **Any AC-6/AC-7 ancestor
> assertion keyed on height is suspect, and the walk itself must be mutation-tested.**

#### Decisions made this session — do not undo these

**`[by-Farrel]`:**

1. **The device-findings list is CLOSED.** *"so far"* is formally retracted. A sixth finding is **v1.0.6
   scope**, not a re-bundle of ⑨.
2. **The S5 plan is approved** — ⑧ → commit → ⑨ → 2nd math review → ⑦ → publish gate → OTA.

**`[by-agent]`, and each has a reason:**

- **E-4 · ⑧ absorbed ⑥'s D-4 stale comment** (and a second one ⑧ found itself). Reasoning: **⑧ is the one
  sanctioned opening of the AC-9 instrument in this release, by the one role permitted to edit it.** Left
  uncorrected, the next person to touch those comments would have no legitimate reason to be in the file.
  Constraint applied: **comment text only, zero assertion/helper/locator/import change.**
- **⑨'s `dateRow` `paddingHorizontal` removal was accepted** — beyond the literal brief, but correct:
  keeping it would have stacked on `FieldBox`'s own and **doubled the inset**. ⑨ flagged the reasoning
  rather than burying it.
- **⑨'s `addLineBtn` `paddingVertical: spacing.sm` (8) is accepted but NOT closed silently.** It is a
  defensible-but-arbitrary number **on the exact axis v1.0.4 spent a release fixing.** → **⑦ carries it as a
  named device-checklist row.**
- **⑪ corrected Lead's own over-broad claim** that the AC-9 instrument is "byte-unmodified". Precise truth:
  **⑨ left it untouched; ⑧ made the one sanctioned change.** The report is corrected. **This is the
  release's seventh factual correction and the first aimed at a Lead statement rather than an agent's.**

#### 🔒 The money gate — CLOSED. Do not reopen it.

**⑪ reviewed `49fae63 → 24a3df4`** (the whole release), which is the pass ⑥ explicitly did **not** discharge.

- **Method:** cumulative old→new offset reconstruction across all hunks, **validated at both termini** —
  the final hunk's endpoint matches the committed artifact's exact line count, so an error anywhere in the
  chain would have desynchronised. Better than ⑥'s otherwise-identical method, which had no endpoint check.
- **`PengembalianScreen` old 90–403 → new 87–400 appears in NO hunk** — state, all computed values,
  `applyFuelSuggestion`, `handleSave` **and the close payload**.
- **All six fence items confirmed** with `file:line`. `closeRental` called **exactly once app-wide**. **No
  client-side debt mutation exists anywhere.** Guard 1 held.
- **⑪b closed `RentalDetailScreen` as display-only.** ⑩'s fix has **no arithmetic** — a predicate and two
  ternary *selections*. Critically, **it did not leak into lateness**: the *Terlambat* caption still measures
  against `rental.dueAt`, which is correct because §6:131 makes lateness the only signal Mom charges from.
- **⑪'s standing limitation, stated by it:** no Bash tool, so **it never executed anything**. Its argument is
  static. **That is exactly the gap ⑦'s execution closes** — which is why the two are sequenced, not merged.

#### ⑦ — THE ONLY REMAINING DISPATCH. Full brief below; it wrote nothing before being stopped.

Dispatch as **`tester`, model `sonnet`, fresh**. Derive "correct" from `docs/prd/PRD-8-editable-vs-readonly.md`
as amended by `docs/releases/v1-0-5.md`. **If the code contradicts a criterion, report a FAILURE — do not
adjust the test.**

**Part 1 — the durability layer (AC-6/7/8), modelled on `AppText.clampAudit.acceptance.test.ts`.**
🔴 **Mutation-verify each and report the results** — introduce a second box style, an unboxed `TextInput`, a
failing contrast pair, and confirm each test goes red. *A durability test nobody tried to break is decoration.*

- **AC-6** must be proven against a **NEAR-MISS duplicate**, not an exact one. F-12's `dateRow` differed on
  **every** value (`surfaceContainerLowest`, `outlineVariant`, radius 8, `height: 56`). **Assume AC-6 is
  blind to that and prove otherwise.**
- **AC-7 is TWO layers**: layer 1 enumerates every `<TextInput` tag app-wide and asserts the file set equals
  a fixed manifest; layer 2 mounts each in-scope screen and asserts every rendered `TextInput` has a
  `FieldBox` **ancestor**. **Both mutation-verified independently.**
- **The manifest is FIXED at 33 production tags — ① measured it, do not re-derive:**
  Boxed — `PengembalianScreen` (8) · `UserFormScreen` (6) · `PembayaranSheet` (3) · `RentalDetailScreen` (2)
  · `HutangFormScreen` (1) · `RupiahInput` (1). Control exemption (BR-4) — `SearchField` (1); `Stepper` has
  none. **Allow-list — EXACTLY TWO**: `DetailSewaScreen` (8) + `LoginScreen` (2). Excluded by name —
  `TextField.tsx` (1, dead scaffolding, zero consumers, but it *does* render a `TextInput`).
  `AppText.tsx` contributes **zero** (aliased import — invisible to a source grep **by construction**;
  **do not "fix" the regex**).
  🔴 **A third allow-list entry is a release-failing finding, not a test detail.**
- **AC-8** computes contrast **from tokens**, never hard-coded hex.
- 🔴 **Tell ⑦ about F-15 before it writes a single assertion.**

**Part 2 — acceptance.** AC-1/2/3/4a/4c/5 per screen, **enumerate don't sample**. Prove fences by diff: zero
change under `app/services/` + `supabase/`; `app.json` `version` still `1.0.0`; `RELEASE` is `"1.0.5"`; the
`fontScale` diagnostic footer is **gone**; `RentalDetailScreen.editLogic.ts` untouched (AC-11).
🔴 **`git status --short` before trusting any `git diff`** — it is blind to untracked files (debt #13).

**Part 3 — numbers.** Full suite delta against v1.0.4's **50 suites / 237 tests**, accounting for the removed
footer tests. Lint delta against **122** (currently **120**).

**Part 4 — the visual checklist → `docs/reports/v1-0-5-visual-audit.md`.** Each row names a *specific*
control, at default scale **and** `fontScale` 1.5. Rows that must appear:

1. 🔴 **The *Kembali* row — a TASK, not a look. Verbatim: *"Ask Mom to change the return time without showing
   her how."*** The box is now **the only signal on that row that the value can be corrected** — every other
   boxed field has a caret, placeholder or keyboard; this one holds a formatted date inside a border. **The
   purest test of PRD-8's premise in the app**, and it is the row **debt #16** lives on.
2. **Both picker Fields** (*Kembali*, and `PembayaranSheet`'s *Tanggal*) — F-10 means **no automated
   criterion can catch a third.**
3. **`PembayaranSheet` rows for ALL FOUR consumer screens**, including `HutangDetailScreen` and
   `DetailSewaScreen` which are **out of scope yet change appearance**. Check *Tanggal* **grows rather than
   clips** at 1.5 (it was `height: 56`, now a `minHeight` box).
4. **The three "add" buttons**, and **flag `addLineBtn`'s `paddingVertical: spacing.sm`** specifically.
5. **The extra-fee row** — two ≥52pt boxes **plus a trash icon on one line** (AC-10, horizontal room at 1.5).
6. **Boxed *Catatan*** (`multiline`) — a long note must grow, not crowd the border.
7. **Where a row overlaps an outstanding v1.0.4 row, say which one** so one walk closes both.

> Debt #14 claims the `tester` role cannot write `.md`. Its tool list says otherwise. **Tell it to try and
> report which is true.** It must not exist only inside a returned message.

**Part 5 — coverage gaps.** 🔴 **PENDING is never PASS.** AC-12 is structurally pending until Mom has the OTA
on her own phone. **AC-13** goes on *Farrel's* device pass, not Mom's. Also report **F-13** as a coverage gap.

#### Open threads

- **Farrel's own-device round trip** — edit the return time on Android → *Selesaikan Pengembalian* → the
  detail screen shows it. **The only check in the release that crosses a screen boundary** (F-13).
  Recommended as a blocking pre-publish gate; **not yet confirmed by him.**
- **v1.0.6 contents, Lead's recommendation:** bundle **A-4a** (Durasi shows actual elapsed, via a
  `formatActualDuration` **extracted to a shared util** — Farrel's constraint) with **debt #16** and
  **PRD-9**. Extracting the helper properly wants the debt-#4 fence legitimately open.
- **One accepted cost that does not bite until v1.0.6:** Farrel chose *substitutive* for the return row
  knowing lateness becomes unreconstructable. **In v1.0.5 it does not** — Durasi still shows the booked
  package and `dueAt` was computed from it, so the planned return stays derivable for one release. **It
  becomes genuinely unrecoverable the moment A-4a flips Durasi. Record as an explicit v1.0.6 gate.**

#### Owed at ship (none of this is done)

Debt-register additions: **F-7** (jest resolves `datetimepicker` to its **iOS** implementation regardless of
the `Platform` mock — Mom is on Android), **F-8** (a one-off flake on the AC-9 instrument, never reproduced,
not closed), **F-9** (`sort-styles` compares case-**sensitively** and under-reports), **F-10**, **F-11**,
**F-12**, **F-13** (→ debt **#18**), **F-14**, **F-15**, the `pendingPayments` edit/delete gap, the
`Terapkan` double-charge, ③'s three other observations, **C-5**'s wrong `editLogic` path, **#17** (the
read-side `returnedAt` omission, **opened and immediately struck** as fixed-in-v1.0.5, cross-referenced to
#16 both ways), ⑥'s D-4 + ⑪'s stale-line-reference comments in the instrument, ⑨'s four "noticed but not
acted on" items (three pre-existing `no-unused-styles`; `PembayaranSheet`'s other inline styles and
`rgba(0,0,0,0.4)` literal; `HutangDetailScreen`'s unused `handleAddPayment`), **the single-writer rule for
the release report** (two Lead sessions raced on it and only luck prevented a clobber), and debt **#6**'s
ledger row recorded as **repaid** (`no-restricted-imports` 37 → 0). Plus **AC-13** on
`docs/releases/v1-0-5.md`, the `CLAUDE.md` pointer to `docs/field-box-convention.md`, and debt **#4 / #15**
recorded as **partially** paid — **never struck**.

---

### 5. WHAT COULD GO WRONG

**Known issues / live debt inside the blast radius**

- **Debt #16 — `returnedAt` defaults to `new Date()` at screen-open** (`PengembalianScreen.tsx:172`),
  renders a plausible wrong time, has already produced one wrong persisted record, and has **no in-app
  correction path**. **Guard 1: do not touch its value.** F-11 removed the only explicit affordance on that
  row, which raises the stakes on Mom's AC-12 answer.
- **Debt #12 — two `docs/02` §6 ↔ code divergences**, both in `PengembalianScreen`: `applyFuelSuggestion()`
  appends an extra-fee line instead of adjusting Subtotal, and the suggestion row renders amber
  unconditionally. **Zero money impact. Which side is wrong is an open Product question.** ⑥ **and** ⑪ both
  confirmed them preserved. **Do not "fix" either.**
- **Debt #4 / #15 are only PARTIALLY paid.** `DetailSewaScreen` stays entirely uncovered and unmigrated, as
  do Pengembalian's local `SectionLabel` / `FuelGauge` / `Stepper` / bottom bar. **Neither may be struck.**

**Edge cases**

- **`npx jest 2>&1 | …` in PowerShell 5.1 dies with EMPTY output and exit 1.** Jest writes progress and its
  summary to **stderr**; redirecting a native exe's stderr wraps each line in a `NativeCommandError` and
  kills the pipeline. **It reads exactly like catastrophic failure and is nothing of the kind.** Measure with
  `npx jest --json --outputFile=<path>` and parse `numTotalTestSuites` / `numPassedTests` / `numFailedTests`.
- **A jest run with failures exits non-zero** — that is normal, not a tool error.
- **`git diff` is blind to untracked files** (debt #13). Use `git status --short` before trusting any diff.
- **`Platform.select()` cannot be influenced by reassigning `Platform.OS`** (debt #11). Per F-7 the platform
  mock does **not** change jest's platform-suffixed *file resolution*. **Never mock the whole `react-native`
  package by spreading `jest.requireActual`** — `DevMenu` throws.
- **Run jest from `apps/lavender-ops-mobile`, never the monorepo root.** A root run resolves a different
  config, sweeps in a stale `.worktrees/` tree, and reports failures in files nobody touched.
- **Supabase errors are plain objects, not `Error` instances.** Never mock a failure as `new Error(...)`.
- **PowerShell here-strings mangle multi-line `git commit -m`**, and `Set-Content -Encoding utf8` writes a
  **BOM** that lands in the commit subject. **Write the message with the `Write` tool, then `git commit -F`.**
  Likewise **PowerShell `>` redirection writes a BOM** — use the **Bash tool** to stage reviewer artifacts.
- **Never `pnpm run lint`** (auto-fixes) and **never `eslint --fix` / `prettier --write`** repo-wide
  (debt #6a — renormalizes every file including both rental-math screens).

**Assumptions that could be wrong**

- ⚠️ That AC-7's layer-2 render audit can mount **all** in-scope screens as cheaply as `PengembalianScreen`.
  Only that one was ever spiked.
- ❓ **That AC-6's mutation test would catch a near-miss duplicate. Probably NOT. ⑦ must verify, not assume.**
- ⚠️ That `FieldBox` looks right on Mom's device at `fontScale` 1.4 — only a device settles it.
- ⚠️ **⑪'s PASS is static.** It never executed anything and says so. A runtime-only regression would be
  outside what it can see — though its untouched-range proof means one would have to originate outside the
  three reviewed files.

---

### 6. HOW TO THINK ABOUT THIS PROJECT

**1 · Files are the handoff contract, and gates are load-bearing.**
`docs/prd/` → `docs/releases/` → `docs/reports/`. Roles hand work to each other through documents, not
conversation, so any session can be resumed by a stranger. Lead runs **gated**: it writes its plan and
**halts for Farrel's approval before dispatching anything**, because subagents run once and cannot be
recalled mid-flight. **This release's gates have paid for themselves repeatedly:** ① dissolved the
feasibility risk, ③ found a test that could not fail, ⑥ found a false claim hiding a live defect, ⑪ caught a
Lead statement that was too broad and refused to certify a file it had not been given, and **Farrel's own
device found five things no automated criterion could see.**

**2 · The most common mistake: reasoning about an artefact nobody opened.**
**Seven documented claims have failed this release, every one caught by an agent reading a file and none by
a reviewer reading a document** — C-1 through C-5, ⑤'s false `height:` count (which concealed a live PRD-5
exposure), and Lead's own "byte-unmodified" claim. Add the historical PRD-4 A-1 case: four agents and a Lead
reasoned for a whole release about a "clipped label" from prose descriptions of a screenshot nobody
had opened; it was a ScrollView fold, not a defect.
**The habit that catches all of them: go to the source, and prove it by running something.**

> **Two corollaries this release earned.** First, **the conclusion can be right while the reasoning is
> wrong** — finding 2's "pre-existing" verdict was correct, but the original argument for it did not support
> it. Second, **a reviewer who cannot run and an implementer who does not verify produce a confident wrong
> answer between them.** That is precisely why ⑪ (static, no Bash) and ⑦ (executes) are sequenced separately.

**3 · A Lead technique worth keeping: `git diff -G<pattern> --name-only`.**
Lead may not read code, which normally leaves only two bad options — trust the agent's self-report, or break
the rule. `-G` lists **which files have a diff hunk containing a pattern**: a filename list, no source. It
proved guards 1 and 4 held after ⑨. **But note ⑪'s correction:** a `-G` no-match is also what you get from a
mis-scoped path or a pattern that misses the real change. **It is a good cheap screen and a bad proof.** The
matching technique for supplying code *to* a reviewer without reading it yourself:
`git diff <base> <head> -- <path> > scratchpad/x.diff` and `git show <head>:<path> > scratchpad/File.tsx`,
**generated via the Bash tool** so no BOM is written.

**4 · What looks refactorable but must NOT be touched:**
- **`DetailSewaScreen`** (48KB, tariff composition). Now that `FieldBox` exists it looks like a twenty-minute
  win. It is behind the debt #4 fence, has **zero** tests, and opening two rental-math screens in one release
  is how a fenced migration stops being fenced. **Guard 6.**
- **Pengembalian's local `FuelGauge` / `Stepper` / `SectionLabel` / bottom bar.** The two `FuelGauge` copies
  have **already diverged on `max`** — migrating one is a *behavioural* change on a money path wearing a
  refactor's clothes. **Guard 2.**
- **Debt #12's two divergences (guard 3)** and **`returnedAt`'s default (guard 1).**
- 🔴 **The buttons' `outlineVariant` + radius 10.** Unifying Control and Field tokens looks tidy and would
  **actively break the release**: a bordered, filled control wearing the field-box border colour and radius
  **reads as a field box**, and BR-1's whole proposition is *boxed = a value Mom can change*. **BR-3 retired
  `outlineVariant` from *field* borders only** — on a Control it is the signal that this is not a Field.
  **Nothing outside this report and `docs/field-box-convention.md` says the two must differ**, so a future
  agent "tidying" them would be doing something reasonable-looking and destructive.
- **The repo-wide CRLF/lint state** (debt #6a) and **`app/services/api/`** (dead Ignite scaffolding, kept
  deliberately as v1.1's HTTP-client skeleton, debt #7).

---

### 7. DO NOT TOUCH LIST

- **Do NOT re-run any completed dispatch.** ①–⑥ and ⑧–⑪ are closed, verified, committed.
- **Do NOT reopen the money gate.** ⑪'s PASS stands.
- **Do NOT open code as Lead.** Reports and specs only. Dispatch a subagent to touch `app/**`.
- **Do NOT let any developer edit a characterisation test.** If one fails after a developer's change, that is
  the **developer's defect**. **Stop and report.**
- **Do NOT add `pendingPayments` edit/delete to `PengembalianScreen`.** Settled as pre-existing; it changes
  the `closeRental` payload and belongs to PRD-6.
- **Do NOT fix the `Terapkan` double-charge or ③'s three other observations** in this release.
- **Do NOT implement the Durasi/`formatActualDuration` change** — A-4a defers it to v1.0.6.
- **Do NOT grow AC-7's allow-list past `LoginScreen` + `DetailSewaScreen`.** A third entry is a scope breach.
  Controls (BR-4) and the dead-code exclusion (`TextField.tsx`) are **separate lists** (D-7).
- **Do NOT bump `app.json` `version`.** It stays `1.0.0`.
- **Do NOT add a native dependency**, open a migration/RPC/RLS/Edge Function, or touch `app/services/`.
- **Do NOT substitute a larger model for a developer-tier subagent.** If `sonnet` is unavailable, **stop and
  hand to Farrel**.
- **Do NOT claim v1.0.4 or v1.0.5 "shipped"** before Mom's own confirmation on her own phone.
- **Do NOT round a PENDING criterion up to PASS.**
- **The release report is a SINGLE-WRITER artifact.** Treat an unexplained "file modified on disk" warning as
  a **stop-and-check**, not a race to append.
- Preserve naming conventions; ask before introducing any framework, library, or dependency.

---

### 8. CONFIDENCE & FRESHNESS

| Section | Confidence |
|---|---|
| §1 Project identity, constraints | ✅ HIGH — re-read from CLAUDE.md, PRD-8, release plan across S1–S5 |
| §2 **55/291 all passing, lint 120, `tsc` 0, instrument 46/46** | ✅ HIGH — every number measured by Lead running the command on 2026-07-27, after each dispatch |
| §4 Git log, HEAD `48fc8a4`, **clean working tree** | ✅ HIGH — `git status --short` / `git log` at 11:48 |
| §4 ⑧'s and ⑨'s content and scope | ✅ HIGH — Lead re-ran every number and verified guards 1/4 by `git diff -G`, plus `git status` on the fenced paths |
| §4 **The money gate (⑪ + ⑪b)** | ✅ HIGH **for the static argument** — offset reconstruction self-validated at both termini, `file:line` throughout. ⚠️ **It never executed anything, by its own statement** |
| §4 F-15's mechanism | ⚠️ MEDIUM — reported by ⑨ with a stated workaround; **not independently reproduced by Lead** |
| §4 The ⑦ brief | ✅ HIGH — written this session; ⑦ was stopped before acting on it, so it is unconsumed |
| §4 Farrel's rulings (list closed, plan approved) | ✅ HIGH — given this session |
| §4 Decisions inherited from the 21:17 session (A-3a…PRD-9) | ⚠️ MEDIUM — absorbed from its handoff file, **not independently re-verified**, except ⑩'s commit stat and the suite/lint numbers |
| §5 Debt #4 / #11 / #12 / #13 / #15 / #16 | ⚠️ MEDIUM — read from the register; #12 re-confirmed in code by both ⑥ and ⑪ |
| §5 **AC-6 catching a near-miss duplicate** | ❓ **LOW — reasoned, not tested. ⑦ must verify by mutation.** |
| v1.0.4's AC-8 / v1.0.5's AC-12 / AC-13 | ❓ **Structurally PENDING** — only Mom's own phone (and Farrel's round trip) can close them |

---

## APPENDIX A — The immediate sequence for the resuming Lead

1. **Confirm state:** branch `v1.0.5-which-fields-you-can-change` at `48fc8a4`, **working tree clean**.
2. **Re-measure before anything** — `npx jest --json --outputFile=…` from `apps/lavender-ops-mobile` (expect
   **55 / 291, all passing**), the eslint JSON one-liner (**120**), `npx tsc --noEmit` (**0**).
   **Never `pnpm run lint`.**
3. **Dispatch ⑦ `tester` (`sonnet`, fresh)** using the full brief in §4. **It is the only remaining
   dispatch.** Carry F-15, the near-miss AC-6 instruction, the *Kembali* task row verbatim, and the
   PENDING-is-never-PASS rule.
4. **Re-run everything yourself when it returns. Never quote an agent's numbers.**
5. **Final report sweep** — write the "Owed at ship" debt-register additions into
   `docs/known-technical-debt.md`, add **AC-13** to `docs/releases/v1-0-5.md`, and add the `CLAUDE.md`
   pointer to `docs/field-box-convention.md`.
6. **Publish gate → Farrel's approval → OTA** (`pnpm ota:publish --message "..."` from
   `apps/lavender-ops-mobile`, channel `preview`, **no `version` bump**).
7. **Then Mom's combined visit** (AC-12 + v1.0.4's outstanding AC-8 rows, recorded as **separate verdicts**),
   plus **Farrel's own-device cross-screen round trip for AC-13**.
