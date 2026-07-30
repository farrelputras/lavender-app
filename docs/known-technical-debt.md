# Known Technical Debt

Living register of debt that outlives any single release. Split out of
`docs/feedback-and-improvements.md` on 2026-07-12, because debt is not a historical record — it is a
standing list that each release triages against.

**Each release doc should pull candidates from here, and add to it whatever it knowingly leaves
behind.** Nothing here is scheduled; if an item gets picked up, move it into that release's doc and
strike it from this file when it ships.

> **Struck items are kept as tombstones** only when a decision inside them must not be re-litigated
> (see #5's 30s timeout). Otherwise a shipped item is removed outright.

---

## 1. 24 connectors still throw postgrest's raw error object

- **Status:** open — **excluded from v1.0.2** (blast radius too wide for a polish release) and
  **explicitly declined again in v1.0.3** (Farrel, scope discipline: it looked newly urgent precisely
  *because* that release was standing in the error path — scope creep wearing a disguise).
  **Priority raised in v1.0.3**: it now has a reachable user-visible symptom, which it did not have
  before. The *count* did not grow; the *inconsistency* sharpened.
- **First found:** v1.0.1, item 6
- **Counted exactly 2026-07-21** (not "~"): **24** `throw error` sites in
  `app/services/rentals/index.ts`, versus **5** that surface the real message —
  `updateRental` (`:389`) and the four `hardDelete*` (`:564`, `:570`, `:576`, `:582`).

The Supabase client is not configured with `.throwOnError()`, so `supabase.rpc()` and `.from()`
return `error` as a **plain object** (`{message, details, hint, code}`), not an `Error`.

A connector doing `if (error) throw error` therefore throws that plain object — and any caller doing
`e instanceof Error ? e.message : "…"` gets **`false` every time** and silently discards the real
Postgres message.

v1.0.1 fixed this in the four `hardDelete*` connectors only. **Every other `if (error) throw error`
site in `app/services/rentals/index.ts` still has the bug** (~24 of them). Nothing is visibly broken
today, because those paths rarely error and their callers mostly don't branch on the message — but
the moment one does, the operator sees a generic string instead of the reason.

**Two ways to fix:**

| | |
|---|---|
| Sweep | Change every site to `throw new Error(error.message)`. Mechanical, safe, tedious. |
| Root fix | Enable `.throwOnError()` on the client in `app/services/supabase/client.ts` so postgrest wraps errors in a real `PostgrestError` itself, and drop the manual throws. Cleaner — but it changes error behaviour in **every connector at once** and needs its own review. |

> ⚠️ **Never mock a Supabase failure as `new Error(...)` in tests.** Supabase never produces that
> shape, so the test proves your belief about the library rather than its behaviour. This exact mock
> hid the original bug through two green reviews. Mock the plain-object shape.
> (A *`fetch`* rejection genuinely **is** an `Error` — know which layer you are mocking.)

### What changed in v1.0.3

1. **The inconsistency sharpened.** v1.0.3's new `updateRental` connector throws
   `new Error(error.message)` by its own constraint. With the four `hardDelete*` connectors that makes
   **5** connectors that surface the real reason against **24** that discard it. The same class of
   failure now produces a real message on the edit-rental path and a generic one everywhere else —
   non-uniformly wrong is harder to reason about than uniformly wrong.
2. **#5 gave it a live symptom.** v1.0.3's new fetch timeout raises a real `Error` with a clear
   Indonesian message. On the 24 raw-throw paths that message is discarded; and on
   `PengembalianScreen` the toast is a hardcoded `"Gagal menyimpan pengembalian"` regardless
   (`PengembalianScreen.tsx:330`). Mom's most frequent handover save therefore fails honestly but
   **anonymously** — she is told it failed, never that her connection is the reason, which is the one
   thing she could act on.

   > **Lead to confirm the exact hop** before planning a fix: whether a `fetch` rejection is *thrown*
   > by `supabase-js` or returned as an `error` object determines whether the fix belongs at the
   > connector, the screen, or both. Do not plan from this paragraph alone.

**New constraint on the root fix:** enabling `.throwOnError()` now interacts with `fetchWithTimeout`
in the same file. The two must be reviewed together, not sequentially.

**Scoping note:** this is a client-wide error-behaviour change touching every connector. It does
**not** belong as a ride-along in a release whose review surface is elsewhere — it was correctly kept
out of both v1.0.2 and v1.0.3. It wants a small release of its own, or a seat in a release already
opening the client.

---

## 2. No re-entrancy guard / in-flight state on destructive actions

- **Status:** open — low priority (admin-only surface)
- **First found:** v1.0.1, item 6

The hard-delete confirmations fire an async call with no spinner and no disabled state. The native
`Alert` dismisses on tap, so a double-fire is not realistically reachable — but on a slow connection
the screen sits idle with live buttons and no feedback, and in airplane mode nothing happens at all
(React Native's `fetch` never times out).

Only Farrel (admin) can reach these, which is why it has not been prioritised.

---

## 3. `KendaraanScreen` is dead code — there is no vehicle management

- **Status:** open — **excluded from v1.0.2** (not a UI bug; not user-visible)
- **First found:** v1.0.2 UI audit, 2026-07-12

`app/screens/KendaraanScreen.tsx` is a 25-line stub. It is:

- **commented out of `MainNavigator`** (so mom never sees it), yet
- **still typed in `navigationTypes.ts`** (`Kendaraan: undefined`), and
- **the only screen still on the pre-Stitch token system** (`typography.heading`, `colors.text`) —
  everything else migrated during Phase 7 Stage B.

The consequence is real, not cosmetic: **`hardDeleteVehicle` shipped in v1.0.1 as an RPC + connector
with no UI at all**, because there is no vehicle detail screen to hang it on. It is a one-screen
wire-up whenever that screen exists.

**Decide, don't drift:** either build vehicle management (and wire `hardDeleteVehicle` into it), or
delete the stub and its route type. Leaving it half-present is the current cost.

---

## 4. The Phase-0 shared form library is barely used by the two rental screens

- **Status:** open — **PARTIALLY PAID by v1.0.5, and deliberately NOT struck** (delivered 2026-07-27).
  PRD-8 **D-5** migrated `PengembalianScreen` onto the shared **input-bearing** primitives only, behind
  BR-12's characterisation tests and **two** `rental-math-reviewer` passes — i.e. **this item's own
  conditions were met rather than waived**, which is the precedent worth keeping. **Everything else here
  stays open**: `DetailSewaScreen` entirely (PRD-8 **D-6**), and on `PengembalianScreen` the local
  `SectionLabel`, `FuelGauge`, `Stepper` and bottom action bar. 🔴 **Do not read v1.0.5 as closing this
  item, and do not strike it.**

  > **The `FuelGauge` trap is now *more* tempting, not less.** With `FieldBox` shipped and the screen
  > already migrated once, moving the local `FuelGauge` looks like a twenty-minute follow-on. The two
  > copies have **already diverged on `max`** (`DetailSewa` clamps to 8, `Pengembalian` takes no `max`
  > at all) — so migrating one is a **behavioural change on a money path wearing a refactor's clothes.**
- **First found:** v1.0.2 UI audit, 2026-07-12
- **Severity:** this is the **root cause** of the recurring "minor UI inconsistency" feedback.

`app/components/form/` is the Phase-0 shared library. It exists, and it works —
`FieldCard.tsx`, `FuelGauge.tsx`, `SectionLabel.tsx`, `Stepper.tsx`, `RupiahInput.tsx`, each with a
passing test. The roadmap marks Phase 0 ✅ Done.

But **`DetailSewaScreen` and `PengembalianScreen` — the two biggest files in the app (48KB, 50KB) —
import exactly one thing from it:**

```
DetailSewaScreen.tsx:20    import { PhotoRow } from "@/components/form/PhotoRow"
PengembalianScreen.tsx:19  import { PhotoRow } from "@/components/form/PhotoRow"
```

Everything else they redefine locally:

| Helper | Local copies | Shared version exists? |
|---|---|---|
| `SectionLabel` | 3 (DetailSewa, Pengembalian, RentalDetail) | ✅ + test |
| `FuelGauge` | 3 (DetailSewa, Pengembalian, and `BensinGauge` in RentalDetail) | ✅ + test |
| `FieldCard` | 2 (DetailSewa, Pengembalian) | ✅ + test |
| `Stepper` | 2 (DetailSewa, Pengembalian) | ✅ + test |
| `parseRupiahInput` | 2 (DetailSewa, Pengembalian) | ✅ (`RupiahInput`) + test |
| `paymentMethodLabel` | 3 (DetailSewa, RentalDetail, and `methodLabel` in HutangDetail) | — |
| `groupByFirstLetter` | 2 (PilihUser, UserScreen) | — |

The design system was built, tested, and then those screens were written **past** it. Consequences:

- **It explains the 48–50KB file sizes.** Those files are large because they contain a private copy
  of the design system.
- **Token-level fixes don't reach them.** Anything changed in `theme/tokens.ts` or in a shared
  component silently skips the app's two most important screens.
- **The copies have already diverged.** `DetailSewa`'s local `FuelGauge` takes `max = 8`;
  `Pengembalian`'s takes no `max` at all.
- It is the **parent** of v1.0.2 items 2.1 (`HutangScreen` chevron) and 2.3 (`SearchField` not
  adopted) — the same drift, one level up. Expect "minor UI inconsistency" to keep reappearing as a
  release item until this is fixed.

### Why this is not a quick win

> ⚠️ `DetailSewaScreen` is **tariff composition**. `PengembalianScreen` is **fuel adjustment and
> auto-debt creation**. That is the highest-risk code in the app, and `docs/02` §6 says the math must
> be correct.

A "just swap in the shared component" refactor here is how a safe OTA becomes a silent money bug —
especially given the copies have already drifted apart. This wants:

- its own release, not a ride-along in a polish pass;
- characterisation tests on the current math **before** anything moves;
- a `rental-math-reviewer` pass afterwards.

v1.0.2 takes only the one safe piece: extracting the 6 duplicate `showToast` copies (v1.0.2 item 5),
which has no math surface.

### What v1.0.4 added to this item (2026-07-23)

**The drift now spans the bottom-bar primitive too.** v1.0.4's PRD-5 work defined `btnLabel`
(`{ flexShrink: 1 }`) independently in **three** places — `DetailSewaScreen`, `PengembalianScreen`,
**and** `UserDetailScreen` — because all three carry a *local* bottom action bar rather than importing
the shared `components/form/BottomActionBar.tsx`. In the same release those same three bars each grew
their own copy of the system-inset logic (PRD-4).

That was the correct call for a P0 layout fix — the two rental-math screens were fenced *do not open* —
but it means this item's table above now understates the problem: the duplication reaches the one
primitive whose whole purpose was to stop it. **All three resolve when the local bars migrate onto the
shared `BottomActionBar`**, which is this item's own fenced, `rental-math-reviewer`-gated release, not
a ride-along.

See also **#15** — those two screens have zero automated coverage, which is exactly why this migration
needs characterisation tests first.

---

## 5. ~~Offline saves hang forever~~ — CLOSED in v1.0.3 (2026-07-21)

- **Status:** ✅ **struck.** A 30s `AbortController` timeout on the Supabase client's `fetch`
  (`app/services/supabase/client.ts`) shipped in v1.0.3. Every call through the client is now bounded:
  an unreachable save **fails** instead of hanging. Proven by a test simulating a never-resolving
  request, plus a no-regression pass over the existing rental / user / hutang paths.
- **First found:** noted alongside #2 in v1.0.1; stated separately here on 2026-07-12
- **Kept as a tombstone, not deleted**, because of the two notes below. Do not re-open the item; do
  not re-litigate the number.

React Native's `fetch` never times out — with no connection a save simply never returned. Mom tapped
"Simpan" and the app sat there indefinitely with no error and no indication anything was wrong.

### Do not tighten the 30s without reading this (Farrel, D-3 — v1.0.3 deviation 5)

The wrapper sits under **every** Supabase call, **including storage photo uploads**. It is a
wall-clock cap on the whole request, not a stall detector. A tighter value would abort a
slow-but-succeeding multi-photo upload on mobile data — killing work that was going to complete,
which for Mom is worse than the hang it replaced. 30s is the compromise, chosen knowingly.

**Residual to watch (not currently actionable):** the converse also holds — a genuinely slow upload
that would have finished at 40s is now killed at 30. Nobody has reported this. **If Mom ever reports
photos failing at handover, this is the first suspect**, and the honest fix is a per-operation budget
(uploads longer than RPCs) or an inactivity-based abort, not a bigger single constant.

### What #5 did *not* deliver — see #1

The timeout raises a real `Error` carrying a clear Indonesian message. **That message reaches Mom on
only a minority of paths.** 24 connectors still throw the raw postgrest object (#1), and some screens
toast a hardcoded string regardless — `PengembalianScreen.tsx:330` shows
`"Gagal menyimpan pengembalian"` on the return save, which is the save she taps most at handovers.

So the honest post-v1.0.3 statement is: **saves now fail fast everywhere; only some of them tell her
why.** The remainder is #1's, and #5 is what made #1 user-visible for the first time.

---

## 6. Lint is red on `master` — CRLF config noise + ~157 real pre-existing errors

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

---

## 7. Dead Ignite `services/api` demo folder — owned by the v1.1 backend swap, not now

- **Status:** open — **parked for v1.1** (PRD-3). Not scheduled; no user-facing or urgency backing.
- **First raised:** 2026-07-17, `/lead` advisory session (Farrel)

`app/services/api/` is stock Ignite boilerplate: the apisauce `Api` class fetching the React Native
Radio podcast RSS feed (`getEpisodes()`, `EpisodeItem`, `ApiFeedResponse`, `simplecast.com`). Its only
consumers live under `ignite/demo-files/`; **nothing in `app/` imports it.** The `apisauce` dependency
exists solely to feed this demo path.

It is *not* the same layer as `app/services/rentals/` — that is the **Supabase connector seam** (the
`docs/02` §3 contract), which every screen imports and which is deliberately organised per domain.
Folding the connectors into `services/api` was considered and **rejected**: it would put Supabase-client
code into an HTTP/apisauce-named folder, change ~15 screen imports for zero behaviour, and erode the
one boundary the architecture most wants to keep stable.

**Why v1.1 owns this, not now.** The v1.1 bespoke backend (PRD-3) will most likely be a **separate repo
or a sibling `apps/backend` workspace on its own deployment** — not code inside the mobile app. That
means the mobile app *will* need a real HTTP api-call service to reach it. So `services/api` is best
understood as the **empty skeleton of that future mobile HTTP client**, not a mislocated folder today.
When v1.1 lands, the connectors in `services/rentals` keep their signatures and call this HTTP client
underneath; until then the folder is inert.

**Decision (Farrel, this session):** leave it. When v1.1 starts, either delete `services/api` + drop
`apisauce` and build the client fresh, or repurpose the folder as that client. No action before then.

---

## 8. The `bensinKotak` write-boundary guard checks presence, not range

- **Status:** open — **defence-in-depth gap, not a live bug.** Not reachable through the UI.
- **First found:** v1.0.3 execution, 2026-07-21 (open thread carried out of the release)
- **Severity:** low today; the *field* it guards is high-consequence, which is why it is written down.

v1.0.3 closed a real hole: `(patch->…->>'bensinKotak')::int` yields NULL for **both** an absent key
and a JSON `null`, and `translators.ts:28` then read it back as `?? 4` — **silently substituting 4
kotak** for a value that was never sent. The new guard RAISEs instead of writing NULL.

**It only checks `IS NULL`.** A value of `-5` or `9999` still writes straight through.

- **Not reachable via the UI:** the edit control is a Stepper clamped 0–8 (`max = 8`, *derived* from
  `DetailSewaScreen`'s `Math.min(8, …)` — the control that created the value in the first place).
- **Reachable by anything that isn't that UI:** a future screen, a script, a hand-built patch, or a
  connector change that stops clamping. The server is the last boundary and it is currently only
  half-closed.
- **Why the field matters even though the gap doesn't yet:** `bensinKotak` is the **baseline for the
  fuel adjustment at return**. An out-of-range value does not produce a display glitch; it produces a
  wrong number on a customer's bill.

**Do not "fix" `translators.ts`'s `?? 4` fallback** — it is the correct defensive default for legacy
rows. The fix belongs at the write boundary, where the guard already is.

Fix shape (a server-side range check alongside the existing guard) is a **Lead** call, not specified
here. Note for whoever takes it: the 0–8 range currently lives in more than one place (the Stepper's
clamp, `DetailSewaScreen`'s `Math.min`, and the reader's `?? 4` default) — the coupling should be
acknowledged even if it is not consolidated. Cheapest folded into a release already opening a
migration; **do not** open a migration solely for this.

---

## 9. `CREATE OR REPLACE` body drift is unguarded for every RPC but one

- **Status:** open — **this class has already cost this project a real money defect once.** Partially
  mitigated in v1.0.3 (one function).
- **First found:** as a realized defect, v1.0.3 execution 2026-07-21; the drift itself shipped in `0015`.
- **Severity:** **high** — not because it is likely, but because its realized instance was invisible,
  long-lived, and financial.

Postgres has no partial edit of a function. **Every** change to an RPC rewrites the entire body, so
every migration touching a function is a full-body rewrite whose diff nobody sees unless someone
deliberately produces one. Reviewing the *new* body reads as correct; only old-vs-new reveals what was
dropped.

### The realized instance (keep this; it is the whole argument)

- `0014` added `AND deleted_at IS NULL` to `rpc_close_rental`'s payment sum, **deliberately**, with a
  comment saying so.
- `0015` `CREATE OR REPLACE`d the whole function to add **one `tujuan` line**, and silently dropped the
  filter. `0015`'s own header claims it only adds `tujuan`.
- Live from `0015` until 2026-07-21: the app screen showed the correct `sisa`, and the server would
  write a smaller hutang — or, when the deleted payment covered the bill, **none at all**. Nothing
  self-heals it; `recompute_rental_hutang` filters correctly but only runs if an admin later edits a
  payment on that rental.
- It was found **by accident**, while machine-diffing bodies for an unrelated security migration.

> **Realized damage: none.** A read-only audit on 2026-07-21 (after the fix) found **0 completed
> rentals, 0 payments, 0 hutang** in production — Mom had not yet entered real rentals, so the defect
> never fired against real money. This is luck, not a control, and does not lower the severity: the
> same latency window would have been catastrophic three months later.

### What exists today

- **One** body-invariance guard test, for `rpc_close_rental`
  (`apps/lavender-ops-mobile/test/closeRentalBodyInvariance.test.ts`). It is **index-aligned**, after a
  near-miss: the first version used a set-difference diff, which is order-blind — **hoisting a
  statement changes the money and produced an empty diff.** It was then verified non-vacuous by
  mutation (reverting the auth guard fails 2 tests; a pure reorder fails 1; dropping the filter fails
  3). Any future guard of this kind must be order-sensitive and mutation-verified, or it is decorative.
- Nothing at all for the other ~10 `SECURITY DEFINER` functions.

### The gap

There is no general control. The next `CREATE OR REPLACE` on any other RPC has exactly the protection
`0015` had: a header comment and a reviewer reading the new body.

**Interim rule — costs nothing, adopt immediately:**

> Any migration that `CREATE OR REPLACE`s an existing function must (a) state in its header **every**
> behavioural line it changes, and (b) be reviewed by diffing the **previous body against the new
> one**, never by reading the new body alone. A header that claims less than the diff shows is a
> **blocking** review finding.

The durable mechanism (snapshotting deployed bodies, generalized guard tests, a migration template
check — or something else) is a **Lead** call and is not specified here.

---

## 10. Two parallel theme systems — `theme/tokens.ts` vs `theme/typography.ts`

- **Status:** open — **explicitly logged out of v1.0.4** (discovery finding F-3). Resolving "which theme
  system is canonical" inside a P0 layout fix is debt #4's mistake wearing new clothes.
- **First found:** v1.0.4 discovery pass, 2026-07-22
- **Severity:** low — no defect and no money surface. This is a *decision that has never been made*.

`theme/tokens.ts` (what the screens import) and `theme/typography.ts` (the Ignite side) each define
**the same 8-entry M3 type scale, with the same numbers**, independently. Neither is wrong. But there is
no canonical lane, so every future "change type in one place" has two places it could land — and nothing
keeps the two in agreement.

Related, from the same pass (**F-4**): text *sizing* is actually well disciplined — only **1 of 88**
inline styles sets `fontSize` (`PilihKendaraanScreen.tsx:67`). What is undisciplined is the **import
path**: three screens hand-inline `fontFamily` + `fontSize: 40` instead of spreading
`textStyles.displayLg` (`HutangScreen.tsx:158`, `UserScreen.tsx:235`, `RentalScreen.tsx:182`).

**Fix shape:** pick one canonical scale, re-point the other at it, in a dedicated pass.

---

## 11. `Platform.select()` cannot be tested by reassigning `Platform.OS`

- **Status:** open as a **standing trap note.** Nothing to fix in product code — recorded so the
  diagnosis is not paid for a second time.
- **First found:** v1.0.4, dispatch ② (2026-07-22), at real cost.
- **Severity:** none to users; **high nuisance** — it silently lets an "Android" assertion pass against
  iOS behaviour.

jest-expo's preset sets `haste.defaultPlatform: 'ios'`, so the suite loads **`Platform.ios.js`**, whose
`select` is hardcoded to prefer `spec.ios` and **never reads `.OS` at all.** Dispatch is by *file
identity*, not runtime value — so assigning `Platform.OS = "android"` in a test changes nothing.

The only mock that works targets the platform-suffixed submodule by name:

```js
jest.mock("react-native/Libraries/Utilities/Platform.ios", () => ({
  __esModule: true,
  default: { OS: "android", select: (spec) => spec.android ?? spec.default },
}))
```

> ⚠️ **Do not** mock the whole package via `{...jest.requireActual("react-native"), Platform: …}`.
> Confirmed **by real failure**: spreading forces every lazy getter on RN's `index.js` to evaluate
> eagerly, and `DevMenu` throws under jest.

Invisible until v1.0.4 because no earlier test depended on `Platform.select` output. Note the wider
point: LAVENDER ships **Android-only**, so every `Platform.OS === "ios"` branch in the app is dead in
production as well as under test — including `KeyboardAvoidingView`'s `behavior` in both rental screens,
which is `undefined` on Android and therefore a no-op (F-7).

---

## 12. Two `docs/02` §6 ↔ rental-math divergences — which is wrong, the code or the spec?

- **Status:** open — **deliberately not taken into v1.0.4.** The rental-math freeze bound, both are
  cosmetic-or-equivalent, and neither is live harm.
- **First found:** v1.0.4 fence check, 2026-07-22. **Byte-identical to the v1.0.1-era code**, so outside
  v1.0.4's blame.
- **Severity:** **zero money impact today** — but it sits on the one document the project declares must
  be correct.

`docs/02` §6 is the authority that says this math must not be wrong, and a spec that disagrees with
shipped code is the condition under which someone eventually "fixes" the wrong one. **Both divergences
are in `PengembalianScreen`:**

| | What the code does | What `docs/02` §6 says | Money impact |
|---|---|---|---|
| 1 | `applyFuelSuggestion()` (`:306-313`) appends an extra fee line item `{description: "Bensin"}` | modify **Subtotal Sewa** — *"satu arah ke subtotal, **bukan baris terpisah**"* (`docs/02:124`), *"Menekan tombol mengubah nilai Subtotal Sewa"* (`:130`) | **None.** `computeReturnTotal` sums extras, so the total is arithmetically identical |
| 2 | the fuel-suggestion row renders `warningContainer`/`onWarningContainer` (amber) **unconditionally** (`:663-669`; styles `:1229,1237-1238`) | green when fuel is returned **in excess** (reduce), amber only when **short** (`:127-128`) | **None** — colour only |

> **State the question in this direction:** *which is wrong, the code or §6?* The code has been live and
> correct-in-total since v1.0.1; §6 may simply record an earlier intent. **Do not assume the code is the
> defect** and "fix" it into a real change to money.

---

## 13. `git diff` is blind to untracked files — and this project's new test files are untracked

- **Status:** the **specific instance is closed** (v1.0.4's `test(v1.0.4)` commit tracked all 14 files).
  Kept as a **standing note**, because the trap recurs for every newly-authored test file.
- **First found:** v1.0.4 execution, 2026-07-22 — hit **three separate times** in one release.
- **Severity:** process only — but it defeats scope-and-cleanliness proofs, which is how an unreviewed
  change ships.

`git diff` reports **nothing** for a file git has never tracked; it does not warn, it returns empty.
Three separate scope/cleanliness proofs in v1.0.4 had to fall back to file mtimes or the session's own
edit record, because the test files under review were untracked and `git diff` reported them clean.

**Check `git status --short` (or `git add -N` first) before trusting a `git diff` as a scope proof** —
especially when the work under review *creates* files, which every test-authoring dispatch does.

### It recurred in v1.0.5 (2026-07-29), including against the session that was documenting it

- A resuming Lead read the previous session's handoff as recording a **CLEAN** working tree. `git status`
  showed an **untracked handoff `.md`**. Harmless in substance — a document, no fence disturbed — but the
  claim was reached via a check structurally incapable of falsifying it.
- Dispatch ⑦ then created **11 untracked files** (10 test suites + one helper), every one invisible to
  every diff-based fence proof run against the release.

> **The mechanism, stated once so it stops surprising people:** `git diff` walks *tracked* paths. A file
> git has never hashed has **no index entry**, so there is no "before" side to diff against — it is not
> reported as changed because the diff machinery does not know it exists. Only `git status`, which walks
> the filesystem, sees it. **A subagent adding a new file under a fenced path would come back green from
> every diff-based fence proof ever run.** That is the failure this note exists to prevent, and it is why
> v1.0.5's fence proofs pair `--stat` with `git status --short` rather than trusting either alone.

---

## 14. ~~The `tester` role cannot persist its own artifacts~~ — the premise was FALSE. Closed 2026-07-29.

- **Status:** ✅ **struck.** **The `tester` role can write `.md` files.** v1.0.5 dispatch ⑦ was told to
  try it and report which was true; it wrote **both** `docs/reports/v1-0-5-visual-audit.md` and
  `docs/reports/v1-0-5-tests.md` **on the first attempt, with no failure.**
- **Kept as a tombstone**, because the *lesson* outlives the item and the item itself was wrong.

The original claim (v1.0.4, dispatch ⑤): the `tester` subagent cannot write `.md`, so v1.0.4's
visual-audit checklist existed **only inside a returned agent message** until Lead persisted it by hand.

**What actually happened is worse than a tool limitation and more useful to know:** the artifact nearly
evaporated in v1.0.4, someone inferred a capability boundary from that near-miss, and the inference was
written into the register as fact and believed for a full release — **while the role's own tool list said
otherwise the whole time.** Nobody tested it until a brief explicitly said *"try it and report which is
true."*

> **The durable lesson, and the reason this tombstone stays:** a debt item asserting that something
> *cannot* be done is a **claim**, and claims decay exactly like the documented-path class in #23b. When
> a register entry and a tool list disagree, **the register is the one that was written by inference.**

**The real obligation survives its false diagnosis:** *persisting any subagent artifact that exists only
in a returned message* is still a non-optional Lead step. The near-miss it came from was genuine — the
cause was simply never the tool.

---

## 15. `DetailSewaScreen` and `PengembalianScreen` have zero automated coverage

- **Status:** open — **PARTIALLY PAID by v1.0.5, and deliberately NOT struck** (delivered 2026-07-27).
  PRD-8 **BR-12** made a `PengembalianScreen` characterisation suite a *precondition* of the D-5
  migration rather than a ride-along, so that screen has its first-ever coverage: the AC-9 instrument
  (**46 tests** with `rentalMath.test.ts`) plus field-box, add-button and acceptance suites.
  🔴 **`DetailSewaScreen` remains at exactly zero test files of any kind**, which means *Simpan Rental*
  and tariff composition are still uncovered. **Not struck.**
  Pre-existing, not a v1.0.4 regression — both screens were fenced *do not open* in v1.0.4, so that
  release could not have addressed it.
- **First found:** stated plainly in v1.0.4 (2026-07-22); the condition itself is far older.
- **Severity:** **high** — the two highest-consequence screens in the app are the two with no tests.

The app's two biggest files (48KB / 50KB) have **no test of any kind** — not unit, not acceptance, not
smoke. Per debt #4 they are also the app's tariff-composition and fuel-adjustment/auto-debt code.

**What this cost v1.0.4 concretely:** *Simpan Rental* lives in `DetailSewaScreen`, so **PRD-4 AC-1's
automated coverage is exactly zero.** Everything standing behind the release's flagship criterion was a
read-only `rental-math-reviewer` fence check plus Farrel's device walk-through — both **load-bearing,
not ceremonial**.

This is also the strongest argument for giving debt #4 its own release: the characterisation tests that
item requires *before* any component moves are the same tests missing here.

---

## 16. `returnedAt` defaults to a confident guess, and cannot be corrected after close

- **Status:** open — **recorded, deliberately not scoped** (Farrel, 2026-07-25). Explicitly a non-goal
  of PRD-6; see that PRD's §Recorded, not scoped.
  ⚠️ **v1.0.5 styles this exact row and must not touch its value.** PRD-8 OQ-2 puts the *Kembali*
  date/time row in scope for the field-box treatment; `docs/releases/v1-0-5.md` guard 1 forbids
  re-seeding `returnedAt`. Styling the row is OTA-safe; fixing the default needs an RPC and a
  permission-matrix extension, which that release is forbidden to open (PRD-8 BR-9). **A prettier
  wrapper around a confident wrong answer is not progress on this item.**
  ✅ **v1.0.5 shipped and guard 1 held** — verified by two independent `rental-math-reviewer` passes:
  the value is untouched. **This item is entirely unaffected by that release except that the stakes on
  it went up** (see the correction below).
  🔗 **See #17**, the read-side `returnedAt` omission, closed in v1.0.5. **#17 was the *display*; #16 is
  the *value*.** Fixing the display makes this item **more** visible, not less — the screen now
  faithfully shows a number that may itself be a guess. Do not read #17's closure as progress here.
- **First found:** 2026-07-25, while verifying PRD-6's problem statement. **One rental is already
  affected** and was corrected by hand.
- **Severity:** **medium-high** — it is the only known defect in the app that has produced *wrong
  persisted data* with **no in-app path to fix it**.

`PengembalianScreen.tsx:175` seeds the return time with `useState<Date>(() => new Date())` — the moment
the screen opens, not the moment the vehicle came back. The *Kembali* row (`:422-436`) then renders a
fully-formatted, entirely plausible date and time. Mom accepted it. **Nothing marks the value as a
guess**, and a guess about the past is not the same kind of default as a guess about the present.

**This is a third failure mode, distinct from PRD-6 and PRD-8, and the remedies of both make it worse.**
The defect is in the **value**, not the affordance — which is why making the affordance louder or
quieter has never been progress on it.

> ⚠️ **CORRECTED 2026-07-29 — this paragraph used to say the opposite, and it is worth knowing why.**
> It previously read: *"The row is not unmarked — it carries an explicit `inlineEditBtn` (16px icon +
> `labelLg` "Edit", `:432-435`), making it more prominent than any control PRD-6 indicts."* **That
> control no longer exists.** Farrel removed it during v1.0.5 (finding **F-11**, ruled intentional:
> *"clicking the fieldbox already give interaction on editing"*), and the row now carries **only the
> field box**.
>
> 🔴 **The consequence runs the wrong way for this item.** The box is now the *only* signal on that row
> that the value can be corrected — and unlike every other boxed field it has no caret, no placeholder
> and no keyboard, just a formatted date inside a border. **So the one row in the app displaying a
> confident wrong answer is also the row whose "you can change this" signal is weakest.** v1.0.5's
> visual checklist makes this its highest-priority row, worded as a task rather than a look:
> *"Ask Mom to change the return time without showing her how."* **If she hesitates, that is a finding
> against this item as much as against PRD-8.**

**Second half — there is no way back.** `returned_at` is written only by `rpc_close_rental`
(`20260721150806_close_rental_exclude_deleted_payments.sql:84`) and appears in **no** edit path
afterwards. PRD-1's permission matrix does not list it at all: exit condition is ✋ no one on
COMPLETED, notes are admin-only, return time is simply absent. Correcting it needs direct database
access. **Fixing this half requires an RPC and a matrix extension** — which is why it was kept out of
presentation-only, OTA-safe PRD-6.

**Money reach, stated precisely:** `isLate` / `jamLambat` (`:244-245`) feed only the *Terlambat* warning
banner (`:492-499`); late fees are entered by hand as `extraFees`. So a wrong `returnedAt` **misinforms**
and corrupts `formatActualDuration` plus the permanent record of when the vehicle returned — it does
**not** silently recompute a charge. Do not argue it as if it were the fuel-baseline hazard.

⚠️ `PengembalianScreen` is also debt **#15** — zero automated coverage. Any fix here is verified by
reading and by device unless coverage is added first.

---

## 17. ~~`RentalDetailScreen` displayed the planned `dueAt` where the actual return time belonged~~ — CLOSED in v1.0.5

- **Status:** ✅ **struck on the day it was opened.** Fixed by v1.0.5 dispatch ⑩ (`f0a965e`).
- **Kept as a tombstone** only to carry the cross-reference below. Do not re-open.

A COMPLETED rental's detail screen rendered `rental.dueAt` — the *planned* return — in the row a reader
takes to be when the vehicle actually came back. The write side was correct all along:
`rpc_close_rental` has always persisted `returned_at`. **It was a read-side omission, and every other hop
was already right**, which is why the fix was a display change with no math and no payload surface
(certified by dispatch ⑪b: a predicate and two ternary *selections*, no arithmetic).

**Cross-reference, both directions — this is the reason the tombstone exists:**

> #17 was the **display** of `returnedAt`. **#16 is the *value* of `returnedAt`, and it is still open.**
> Fixing the display makes #16 *more* visible, not less: the screen now faithfully shows a number that
> may itself be a confident guess seeded at screen-open. **Do not read #17's closure as progress on #16.**

Covered by jest on both statuses plus the legacy null-`returnedAt` fallback (v1.0.5 **AC-13**). The
device round trip is a separate, still-pending verdict — see **#18**.

---

## 18. No test in this project crosses a screen boundary

- **Status:** open — **structural coverage gap**, confirmed twice (v1.0.5 21:17 session as "F-10",
  renumbered **F-13**; re-verified by grep in dispatch ⑦, 2026-07-29).
- **Severity:** medium — invisible while every screen is tested in isolation, and every screen is.

Every test in the suite mounts **exactly one** screen. Nothing mounts two and asserts that a value
written on the first appears on the second. The suite can therefore be 100% green while a hand-off
between screens is broken end to end.

**The concrete uncovered path, and it is the one this release cares about:** edit the return time in
`PengembalianScreen` → *Selesaikan Pengembalian* → `RentalDetailScreen` displays it. Both halves are
tested; the seam between them is proven by nothing automated. That is precisely why v1.0.5's **AC-13**
has a device half that jest cannot discharge.

**Why it is not simply "write one":** these are React Navigation screens with connector, theme and
navigation context, and the two ends of this particular path are `PengembalianScreen` (debt #15, 50KB,
rental math) and `RentalDetailScreen`. An integration harness that mounts a navigator is a genuine piece
of test infrastructure, not a test. It wants scoping, not a ride-along.

---

## 19. The field-box durability audits have three named blind spots

- **Status:** open — the audits **pass and are non-vacuous** (each mutation-verified in v1.0.5 dispatch
  ⑦); these are the gaps *around* what they assert, not defects in them.
- **First found:** v1.0.5 (F-10, F-15 during execution; the near-miss gap proven by ⑦, 2026-07-29).
- **Severity:** medium — each one lets a *future* convention violation ship unnoticed. None is a defect today.

PRD-8's whole proposition is that a box means "you can change this". AC-6/AC-7/AC-8 exist to keep that
true after everyone has forgotten why. All three pass. Three things they cannot see:

### a) AC-6 is blind to a **near-miss** duplicate `[proven by mutation]`

AC-6 is worded as *"the field-box style set (border colour + fill + radius + `minHeight`) is declared in
**exactly one** file"* — an **exact-token** audit, which is what it says and what it does. A style that
reads as a field box to the eye but matches on **no literal value** sails straight past.

**This is not hypothetical.** F-12 was a real rogue second field-box style — `PembayaranSheet`'s `dateRow`
— differing from `FieldBox` on *every* value: `surfaceContainerLowest` not `surface`, `outlineVariant`
not `outline`, radius **8** not 12, fixed `height: 56` not a `minHeight`. It was found by **Farrel on a
device**, not by any audit, and closed by dispatch ⑨.

> ⚠️ **A token-agnostic structural detector was tried and rejected, with evidence.** ⑦ built one
> (bordered + filled + rounded + fixed-height) and it immediately **false-positived on legitimate
> Controls already in the app** — `stepperBtn` and `methodChip`, both genuinely bordered/filled/rounded,
> neither a field box. **The root cause is that nothing machine-readable distinguishes a Field from a
> Control.** Today the only difference is the token choice itself (`outline` + radius 12 for Fields,
> `outlineVariant` + radius 10 for Controls, per BR-3/D-9), which is exactly what the detector would
> have to already know. **Any fix here is a product-code change introducing that distinction — not a
> test tweak.** Do not attempt it inside a release whose review surface is elsewhere.

### b) AC-7 is blind to date/time-picker Fields **by construction** (F-10)

AC-7 enumerates `<TextInput` tags. A picker Field renders no `TextInput` at all, so **no automated
criterion can catch a third one** being added unboxed. The two that exist (*Kembali*, and
`PembayaranSheet`'s *Tanggal*) are covered only by named rows on the v1.0.5 visual checklist.

### c) Height-based ancestor walks silently match the **wrong** node (F-15)

The project's `minHeight`-keyed ancestor-walk helper stops at the field's *own* inner style when that
style declares its own `minHeight` — `notesInput` sits below `FieldBox`'s `minHeight: 52`, so the walk
never reaches the box.

> 🔴 **It fails by finding *something* rather than by finding nothing — the dangerous kind.** The test
> goes green and proves nothing, and a green run cannot tell the author. Dispatch ⑨ hit it and worked
> around it with a `borderColor` predicate; ⑦'s layer-2 audit uses the same approach in
> `test/findBorderedAncestor.ts`. **Any future ancestor assertion keyed on height or `minHeight` is
> suspect and must be mutation-tested against removal of the box.**

---

## 20. Three jest/lint infrastructure traps confirmed in v1.0.5

- **Status:** open as **standing trap notes.** Nothing to fix in product code; recorded so the diagnosis
  is not paid for twice. Companion to #11 and #13.
- **First found:** v1.0.5 execution, 2026-07-26/27.

### F-7 · `datetimepicker` resolves to its **iOS** implementation under jest, whatever the `Platform` mock says

`@react-native-community/datetimepicker` loads its `.ios.js` file regardless of the debt-#11 mock. That
mock overrides `Platform.OS`'s **runtime value**; jest's **platform-suffixed file resolution** is a
separate mechanism and stays on iOS. **Debt #11 does not cover this** — knowing the trick does not make
picker tests Android-accurate. **Mom is on Android**, so every picker interaction the suite proves is
proven against an implementation she never runs.

### F-8 · A one-off flake on the AC-9 instrument — not reproduced, deliberately not closed

A single transient timeout under full-suite parallel load in
`PengembalianScreen.characterization.test.tsx` (*"deleting an existing payment"*). It did **not**
reproduce in **six** subsequent clean full-suite runs across two parties, and has not recurred in the
four further full-suite runs since (S5 and S6).

> **Recorded rather than dismissed, for a specific reason.** It lives in the **AC-9 characterisation
> suite**, whose governing instruction is *"any delta = STOP and report, never edit the test."* A test
> that fails once in N runs corrupts that instruction in both directions: it manufactures a false STOP,
> and — far worse — it teaches whoever meets it that **a red characterisation test can be waved off as
> flake.** That is the precise habit AC-9 exists to prevent. If this specific test fails, re-run it in
> isolation and **report either outcome** rather than deciding alone. No other characterisation failure
> gets that treatment; if it recurs it is a suite defect owed to a `tester`.

### F-9 · `react-native/sort-styles` compares case-**sensitively** and under-reports

It uses plain JS `<` / `>` — UTF-16, not case-insensitive alphabetical — so `infoRow` must precede
`inlineEditBtn` and `paySummary` must precede `paymentIcon` (uppercase `S` sorts before lowercase `m`).
**A "naturally" alphabetised block is still a violation.** And `checkIsSorted` returns on the **first**
violation per pass, so a clean-looking run *understates* how many pairs are actually out of order — the
count is a floor, not a total.

---

## 21. `PengembalianScreen` carries four pre-existing input defects, one of which is real money

- **Status:** open — **deliberately not fixed in v1.0.5** (guards 3 and 4 forbade touching any of them;
  none is a regression that release could introduce). **Routed to Product/PRD-6, not to a polish pass.**
- **First found:** v1.0.5 dispatch ③ (`rental-math-reviewer`), 2026-07-25.
- **Severity:** item 1 is **medium-high and financial**; the rest are junk-data and confusion risks.

1. 🔴 **`Terapkan` is repeatable and the suggestion row never dismisses — two taps double-charge.**
   `applyFuelSuggestion` (`:305-312`) appends **unconditionally**, and the row's render condition
   (`:663`) depends only on `bensinKembali` vs `kondisiKeluar.bensinKotak` — **never on whether a line
   was already added.** Two taps append two `Bensin` lines and charge the customer twice. **Distinct
   from #12's two items**, and it would exist under `docs/02` §6's reading too, so it is not a
   spec-vs-code question — it is a defect on either reading.
2. **An empty *Tambah Biaya* row is persisted.** `addExtraFee` (`:286-288`) creates
   `{description: "", rawAmount: ""}`, which reaches the payload as a junk line item if Mom taps the
   button and changes her mind.
3. **Clearing *Harga bensin / kotak* silently reverts to Rp 5.000.** `parseRupiahInput("") || 5000`
   (`:232`) — the field looks empty but still drives a 5.000-per-kotak suggestion.
4. **`parseRupiahInput` accepts `-` (`:46`)** but every `onChangeText` on this screen strips to digits,
   so the negative path is reachable only programmatically.

**Also on this screen, settled as pre-existing and out of scope:** `pendingPayments` has no edit/delete
affordance. **Do not add one** — it changes the `closeRental` payload and belongs to PRD-6.

> ⚠️ Line numbers above are as of v1.0.5's ③ pass and the D-5 migration has since moved this file
> substantially. **Re-locate before acting; do not trust the offsets.**

---

## 22. The `durationToPaket` reuse trap — the next "free" actual-duration will be wrong

- **Status:** open as a **standing trap note**, and it is **aimed at v1.0.6** — which is scoped to do
  exactly the thing that springs it (A-4a: Durasi shows actual elapsed time).
- **First found:** v1.0.5, 21:17 session (as "F-11", renumbered **F-14**).
- **Severity:** high *if taken* — it would silently overstate a duration in the vocabulary of a charge.

`formatPaket(...durationToPaket(startAt, returnedAt))` composes **two existing shared exports** into an
actual duration with zero new arithmetic. **It looks free. It is wrong.**

`durationToPaket` (`rentalMath.ts:33-40`) **snaps**: it is a **billing-package inference** function whose
job is rounding an interval **up to a saleable tier**. A vehicle gone 1 day 4 hours returns
`{hari: 1, jam: 6}` → **"1 Hari 6 Jam"** — **overstating reality by up to 5 hours, on the one row whose
entire purpose is truthfulness.** `formatPaket`'s signature forbids it anyway (`jam: 0 | 6 | 12`), and
widening that signature is a **rental-math edit**.

> **`rentalMath.ts` contains duration arithmetic, but not *this* duration arithmetic.** An actual-elapsed
> formatter is new code that needs its own home and its own tests. Recorded because the next person
> wanting an elapsed duration will find the same two exports and the same apparent freebie.

**Related v1.0.6 gate, do not inherit it silently:** Farrel accepted a *substitutive* return row knowing
in-app lateness becomes unreconstructable. **In v1.0.5 it is not** — Durasi still shows the booked
package and `dueAt` was computed from it, so the planned return stays derivable from Mulai + Durasi for
one release. **It becomes genuinely unrecoverable the moment A-4a flips Durasi.** v1.0.6 must
re-confirm that trade explicitly rather than inherit it.

---

## 23. Delivery-process debt carried out of v1.0.5

- **Status:** open — **process, not code.** Lands in `docs/agents/`, not the app.
- **First found:** v1.0.5 execution.

### a) 🔴 The release report is a **single-writer** artifact, and nothing enforces it

Two Lead sessions raced on `docs/reports/v1-0-5.md`. **Only luck prevented a clobber** — a ~3,700-line
document that is the sole record of the release, with no locking, no merge strategy, and an editing
model where the second writer silently wins.

> **The rule, adopt it immediately:** treat an unexplained *"file has been modified on disk"* warning on
> a release report as a **stop-and-check**, never as a prompt to re-read and append. And do not run two
> Lead sessions against one release report at all.

### b) The `C-5` class: a documented path that never existed

`app/utils/editLogic.ts` was referenced in planning documents through several sessions. **It has never
existed** — the real file is `app/screens/RentalDetailScreen.editLogic.ts`. Nobody caught it until an
agent went to open it. This is the seventh factual correction of the release and every one was caught by
**an agent reading a file**, never by a reviewer reading a document. Recorded as a class, not an
incident: **a path in a plan is a claim, and claims in plans are unverified until something opens them.**

### c) Noticed in v1.0.5, deliberately not acted on

Dispatch ⑨ flagged rather than silently absorbing: three pre-existing `no-unused-styles` errors;
`PembayaranSheet`'s remaining inline styles and its `rgba(0,0,0,0.4)` colour literal;
`HutangDetailScreen`'s unused `handleAddPayment`. Also outstanding from the same release: ⑥'s D-4 and
⑪'s stale **line-reference comments** inside the AC-9 characterisation instrument — comment text only,
pointing at offsets the D-5 migration has since moved. **The instrument's assertions are correct; its
comments lie about where things are.** Whoever legitimately opens that file next should fix them and
nobody should open it just for that.

---

## 24. `RentalDetailScreen.test.tsx` carries a dangling binding and probably-vacuous assertions

- **Status:** open — **owed by v1.0.6.** Accepted knowingly by Farrel on 2026-07-30 *after* v1.0.5 was
  already published (*"its published already so its a debt for next version"*).
- **First found:** v1.0.5 dispatch ⑫, 2026-07-30 — residue of a dispatch stopped mid-flight.
- **Severity:** low for users (**zero** — test files are not in the OTA bundle), **low-medium for the
  suite's honesty**, which is the part that matters.

v1.0.5 dispatch ⑫ changed `RentalDetailScreen`'s Waktu Sewa label from a state-discriminating ternary
(`showActualReturn ? "Dikembalikan" : "Kembali"`) to the **constant** `"Kembali"`. Two knock-on effects in
the test file, one closed and one open:

1. ✅ **Closed:** the `queryByText("Kembali")).toBeNull()` assertion became self-contradictory (that state
   now legitimately renders `"Kembali"`) and was correctly removed.
2. ❌ **Open — a dangling binding.** `RentalDetailScreen.test.tsx:441` destructures `queryByText` and no
   longer uses it. This is the **+1** in #6's breach ledger. One line to delete.
3. ❌ **Open — probably-vacuous assertions.** ⑫ reported two other tests (ACTIVE, and COMPLETED with a
   null `returnedAt`) still asserting that `"Dikembalikan"` is **absent**. **That string no longer exists
   anywhere in product code**, so those assertions cannot fail. ⑫ was killed while removing them.

> 🔴 **Item 3 is the one worth caring about, and it is not a lint problem.** An assertion that cannot fail
> reports coverage it does not provide. This project has already been bitten by exactly that — dispatch ③
> found a characterisation test that could not fail — and it is the same family as the F-15 ancestor-walk
> trap (**#19c**): **a test that passes for the wrong reason is more dangerous than a missing test,**
> because a green run cannot tell the author which it is.
>
> **The fix is not simply deleting them.** The *intent* behind "assert the other label is absent" was to
> prove the row was in the expected state. With one constant label that intent must be re-expressed
> against the **date**: when the actual return is shown, assert the `returnedAt`-derived text is present
> **and the `dueAt`-derived text is absent**, with fixtures whose two dates clearly differ.

### What is already proven, so v1.0.6 does not re-litigate it

**AC-13's guard survives.** Before it was stopped, ⑫ ran the mutation Lead asked for — re-pointing the
row from `returnedAt` back to `dueAt`, i.e. reintroducing the exact defect v1.0.5's dispatch ⑩ fixed — and
reported: **"the mutation is caught by existing date assertions."** So the planned-vs-actual distinction
**is** independently asserted; the label was belt and the date assertion braces. The vacuous assertions
above are redundant clutter, **not** the only guard. Do not read this item as "AC-13 is unguarded".

> ⚠️ **That mutation result is ⑫'s testimony, not Lead's measurement** — Lead cannot edit code and so
> could not re-run it. What Lead *did* verify is that the product file's diffstat was byte-identical to
> its pre-mutation state, proving no mutation residue shipped. **Whoever takes this item should re-run the
> mutation once**, since it is cheap and it converts the release's one remaining agent-reported claim into
> a measured one.

---

> **Note on `services/api` vs `services/rentals`:** these are two different layers, not a naming
> mistake. `rentals/` is the Supabase **connector seam** (stays); `api/` is dead demo scaffolding that
> becomes the mobile app's **HTTP client to the v1.1 backend** (see #7). Don't merge them.
