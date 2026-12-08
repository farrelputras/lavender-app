# `RentalDetailScreen.test.tsx` carries a dangling binding and probably-vacuous assertions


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
