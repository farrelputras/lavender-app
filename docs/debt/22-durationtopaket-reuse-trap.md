# The `durationToPaket` reuse trap — the next "free" actual-duration will be wrong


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
