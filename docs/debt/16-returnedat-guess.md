# `returnedAt` defaults to a confident guess, and cannot be corrected after close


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
