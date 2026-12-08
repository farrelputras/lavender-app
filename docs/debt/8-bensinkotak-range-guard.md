# The `bensinKotak` write-boundary guard checks presence, not range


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
