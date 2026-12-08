# Three jest/lint infrastructure traps confirmed in v1.0.5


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
