# The Phase-0 shared form library is barely used by the two rental screens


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
