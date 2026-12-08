# No test in this project crosses a screen boundary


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
