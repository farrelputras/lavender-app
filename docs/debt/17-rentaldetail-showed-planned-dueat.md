# ~~`RentalDetailScreen` displayed the planned `dueAt` where the actual return time belonged~~ — CLOSED in v1.0.5


- **Status:** ✅ **struck on the day it was opened.** Fixed by v1.0.5 dispatch ⑩ (`f0a965e`).
- **Kept as a tombstone** only to carry the cross-reference below. Do not re-open.

A COMPLETED rental's detail screen rendered `rental.dueAt` — the *planned* return — in the row a reader
takes to be when the vehicle actually came back. The write side was correct all along:
`rpc_close_rental` has always persisted `returned_at`. **It was a read-side omission, and every other hop
was already right**, which is why the fix was a display change with no math and no payload surface
(certified by dispatch ⑪b: a predicate and two ternary *selections*, no arithmetic).

**Cross-reference, both directions — this is the reason the tombstone exists:**

> #17 was the **display** of `returnedAt`. **#16 is the *value* of `returnedAt`, and it is still open.**
> Fixing the display makes #16 *more* visible, not less: the screen now faithfully shows a number that
> may itself be a confident guess seeded at screen-open. **Do not read #17's closure as progress on #16.**

Covered by jest on both statuses plus the legacy null-`returnedAt` fallback (v1.0.5 **AC-13**). The
device round trip is a separate, still-pending verdict — see **#18**.
