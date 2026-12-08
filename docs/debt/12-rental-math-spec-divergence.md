# Two `docs/02` §6 ↔ rental-math divergences — which is wrong, the code or the spec?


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
