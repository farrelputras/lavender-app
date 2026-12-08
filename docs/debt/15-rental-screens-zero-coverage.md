# `DetailSewaScreen` and `PengembalianScreen` have zero automated coverage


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
