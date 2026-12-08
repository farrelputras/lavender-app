# Lint is red on `master` — CRLF config noise + ~157 real pre-existing errors


- **Status:** open — **not fixed in v1.0.2.** The config fix would rewrite every file's line endings,
  including the two protected rental-math screens (#4).
- **First quantified:** v1.0.2 execution, 2026-07-15

`pnpm run lint` prints ~25,000+ errors on a clean `master` checkout. That is two unrelated problems
stacked on top of each other:

### a) ~25,000 phantom `Delete ␍` errors (CRLF checkout vs LF lint config)

`git config core.autocrlf` is `true`, so files check out with **CRLF** line endings on Windows.
There is **no `.gitattributes`** anywhere in the repo, and `.prettierrc` sets no `endOfLine`, so
Prettier uses its default of `"lf"`. Result: `prettier/prettier` reports `Delete ␍` on **every line
of every file**. These are not defects — they are a line-ending mismatch between checkout and lint
config. (Verified this session: no `.gitattributes`; `.prettierrc` = `printWidth`/`semi`/`singleQuote`/
`trailingComma`/`quoteProps` only, no `endOfLine`.)

- **Do NOT "fix" this by running `eslint --fix` / `prettier --write` across the repo.** That would
  rewrite the line endings of every file, including `DetailSewaScreen.tsx` and `PengembalianScreen.tsx`
  (the tariff and fuel/hutang math — #4), producing a massive, unreviewable diff over the most
  dangerous code in the app.
- **The correct fix, when done deliberately:** add a `.gitattributes` pinning `* text=auto eol=lf`
  (or set `endOfLine` in `.prettierrc`), renormalize in a single dedicated commit that touches nothing
  else, and review it as a whitespace-only change. Its own task, not a ride-along.

### b) ~157 real (non-`prettier`) pre-existing errors

Underneath the phantom noise, `master` carries genuine lint errors — `react-native/no-inline-styles`,
`no-restricted-imports` (raw `Text`/`TextInput` instead of the wrapped components),
`react-native/no-color-literals`, `react-native/sort-styles`. All pre-existing; none introduced by
v1.0.2.

### The gate this forces (v1.0.2 decision, 2026-07-15 · revised 2026-07-21 after v1.0.3)

Because "lint green" is unreachable without (a)'s deliberate renormalization, the release gate is
**"real (non-`prettier`) lint errors must not increase vs `master`"**, with `compile` and `test`
staying fully green. Counts from the v1.0.2 execution session (not re-counted since): `master` ~164
real → branch ~157 real — extracting `showToast` removed several `split-platform-components` errors,
and **zero new real errors were introduced**.

**Revision (2026-07-21).** v1.0.3 breached this gate, knowingly. The breach exposed that the gate was
not enforceable as written, so it is restated as a **budget with a ledger**:

1. **An increase is permitted only if it is not silent.** It requires (a) a named reason, (b) Farrel's
   explicit acceptance, (c) a row in the breach ledger below, and (d) a visible ⚠️ line in the release
   doc's gates section rather than an unqualified ✅. v1.0.3 satisfied all four.
2. **The baseline must be a measured number, not `~157`.** The next release that runs this gate MUST
   re-count on `master` and record the exact figure and the command used. A "must not increase" gate
   measured against an un-recounted approximation cannot be passed or failed rigorously — which is
   precisely why breaching it was cheap.
3. **The budget needs a ceiling** (⚠️ *number still owed by Farrel*). When cumulative accepted
   increases cross it, the deliberate `.gitattributes` renormalization + real-error cleanup gets
   scheduled as its own task. Without a ceiling the budget is a slow leak with a paper trail.

> **Why this matters more than the +1 suggests.** v1.0.3 held the line on two expensive scope
> questions and let the cheap one through without a ledger. Cheap breaches are the ones that
> accumulate, precisely because each one individually is obviously not worth arguing about.

### Breach ledger

| Release | File | Rule | Δ real | Accepted by | Reason | Repaid? |
|---|---|---|---|---|---|---|
| v1.0.3 | `app/screens/RentalDetailScreen.tsx` | `no-restricted-imports` (raw `TextInput`) | **+1** | Farrel | Consistent with how both rental-math screens already do it; wrapping it would have introduced a component change into a release already carrying two unplanned server migrations. | ✅ **REPAID in v1.0.5** — see below |
| v1.0.5 | `app/screens/RentalDetailScreen.test.tsx:441` | `@typescript-eslint/no-unused-vars` (`queryByText` assigned, never used) | **+1** | **Farrel, 2026-07-30** — *"its published already so its a debt for next version"* | Residue of a dispatch stopped mid-flight: it correctly removed a **vacuous** assertion and was killed before removing the now-dangling binding. **Test files are not in the OTA bundle**, so this was never in the shipped artifact and fixing it could not change what Mom receives. | ❌ **Open — owed by v1.0.6.** See **#24** |

Cumulative accepted increase since the gate was defined: **+1** (v1.0.3 repaid, v1.0.5 open). Measured
baseline **120**; current **121**.

> **This breach followed the gate's own procedure, which is the point of having one.** Named reason ✅ ·
> Farrel's explicit acceptance ✅ · ledger row ✅ · ⚠️ visible in `docs/reports/v1-0-5.md` ✅. Compare
> v1.0.3's breach, which happened *without* a ledger and is precisely why the gate was restated as a
> budget. **A +1 that costs four lines of paperwork is a +1 that stays visible.**

### ✅ Item 2's demand is discharged — the baseline is a measured number (v1.0.5, 2026-07-29)

The register demanded that the next release running this gate **re-count and record the exact figure and
the command used**, because "must not increase" measured against `~157` cannot be passed or failed
rigorously. Done:

| | |
|---|---|
| **Measured baseline** | **120** real (non-`prettier`) errors |
| **Command** | `npx eslint . -f json -o <path>` from `apps/lavender-ops-mobile`, counting messages with `severity === 2` whose `ruleId` does not start with `prettier` |
| **Composition** | 87 `react-native/no-inline-styles` · 15 `no-color-literals` · 11 `sort-styles` · 3 `no-unused-styles` · 3 `@typescript-eslint/no-unused-vars` · 1 `import/no-unresolved` |
| **Confidence** | measured **four times** across four separate Lead sessions, identical rule-for-rule each time |
| **`no-restricted-imports`** | **37 → 0.** The rule that produced the only breach-ledger row now reports **zero** app-wide |

> 🔴 **Never measure this with `pnpm run lint` — it auto-fixes.** And never run `eslint --fix` or
> `prettier --write` repo-wide (see (a) above): it renormalizes every file including both rental-math
> screens.

**The ceiling this implies:** D-6's approved ratchet is *"lowest measured baseline + 10"*, so with the
baseline at **120** the ceiling is **130** — it moved down from 132 and must not be silently re-read as
the old number. **The ⚠️ ceiling number Farrel still owes in item 3 above is now the only unresolved
part of this gate.**
