# `PengembalianScreen` carries four pre-existing input defects, one of which is real money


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
