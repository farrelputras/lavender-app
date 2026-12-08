# Traps

Every entry here is a mistake this project has **already made** or come within one review of making.
They live here rather than inline in `CLAUDE.md` so they read as one set — not because they are less
important.

Read the one that covers the area you are about to touch. Referenced from `CLAUDE.md`, not `@`-imported:
a trap is only useful once you know which area you are in.

---

## DetailSewaScreen looks like a twenty-minute win

> 🔴 **`DetailSewaScreen` is now the most tempting trap in the codebase.** With `FieldBox` shipped and
> `PengembalianScreen` already migrated, it looks like a twenty-minute win. It is 48KB of tariff
> composition behind the debt-#4 fence with no tests. **Opening two rental-math screens in one release is
> how a fenced migration stops being fenced.** Same for `PengembalianScreen`'s local `FuelGauge` — the two
> copies have **already diverged on `max`**, so "migrating" one is a *behavioural* change on a money path
> wearing a refactor's clothes.

## When a requirement rests on a screenshot, open the screenshot

> ⚠️ **When a requirement rests on a screenshot, open the screenshot.** PRD-4's third problem-statement
> bullet (Beranda "0 pelanggan" clipped by the tab bar) was **not a defect** — a ScrollView fold at scroll
> offset ≈ 0. Four agents and Lead reasoned about it for a whole release from *prose descriptions of an
> image nobody had opened*. Withdrawn in PRD-4 **Amendment A-1**; AC-3 narrows but still stands.

## Unifying the Control and Field token sets would break the release

> 🔴 **The trap that would quietly destroy this convention.** Controls (buttons, chips, steppers)
> deliberately use **`outlineVariant` + radius 10**; Fields use **`outline` + radius 12 + `minHeight` 52`**.
> Unifying those two token sets looks exactly like tidying up an inconsistency — and it would **actively
> break the release**, because a bordered, filled control wearing the field-box border colour and radius
> **reads as a field box**, and the entire proposition is *boxed = a value you can change*. The
> difference is load-bearing, not an oversight.

## The field-box audit cannot save you — proven, not guessed

> 🔴 **The automated audit cannot save you here — and that is proven, not guessed.** AC-6 checks that the
> field-box **token set** is declared once. It is an **exact-match** audit and is **provably blind to a
> near-miss** (shown by mutation): the one real rogue box this codebase ever had differed on *every* token
> value, and was caught by a human on a device. A token-agnostic structural detector was built and
> **rejected** — it false-positives on legitimate Controls, because **nothing machine-readable
> distinguishes a Field from a Control**. Debt **#19 / #19a**. **On this convention, the reviewer is the
> control, not the test** — don't assume a green suite covers it.

## Run tests from apps/lavender-ops-mobile, never the repo root

> 🔴 **Run tests from `apps/lavender-ops-mobile`, never the repo root.** Root jest also discovers
> `.worktrees/`: measured 2026-07-30, `npx jest --listTests` from the root returns **85** test files —
> the **65** real suites *plus 20 stale ones* from `.worktrees/feat-v1-0-1-phase-3/`. It exits 0, so a
> "green" root run proves nothing and inflates the suite count by a third.

## Do not bump version in app.json for an OTA-only release

> ⚠️ **Do not bump `version` in `app.json` for an OTA-only release** (every release after v1.0.0 was
> one). `runtimeVersion` policy is `appVersion`, so bumping it would target OTA at a runtime mom's
> installed APK does not report (still `1.0.0`) — she would silently stop receiving updates. The
> displayed version comes from a JS constant instead (`app/config/release.ts`).

## CREATE OR REPLACE has no partial edit

> ⚠️ **`CREATE OR REPLACE` has no partial edit.** Changing one line of a Postgres function restates the
> **entire** body, and nothing in the tooling diffs it against what is deployed. That is exactly how the
> v1.0.3 `deleted_at` money bug shipped. Debt **#9** carries the interim rule: any migration replacing a
> function must list **every** behavioural line it changes in its header, and be reviewed by diffing old
> body against new — never by reading the new body alone.

## SECURITY DEFINER only bypasses RLS inside the function

> **`SECURITY DEFINER` only bypasses RLS for what runs *inside* the function.** Any client-side
> step in the same workflow — a storage call, a follow-up table write — is still an RLS subject and
> needs its own policy. This was missed once: photo cleanup after a hard-delete ran client-side,
> `storage.objects` had no DELETE policy, and the removal failed silently (fixed in `0017`).
