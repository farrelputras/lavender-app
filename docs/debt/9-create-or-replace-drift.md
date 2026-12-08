# `CREATE OR REPLACE` body drift is unguarded for every RPC but one


- **Status:** open — **this class has already cost this project a real money defect once.** Partially
  mitigated in v1.0.3 (one function).
- **First found:** as a realized defect, v1.0.3 execution 2026-07-21; the drift itself shipped in `0015`.
- **Severity:** **high** — not because it is likely, but because its realized instance was invisible,
  long-lived, and financial.

Postgres has no partial edit of a function. **Every** change to an RPC rewrites the entire body, so
every migration touching a function is a full-body rewrite whose diff nobody sees unless someone
deliberately produces one. Reviewing the *new* body reads as correct; only old-vs-new reveals what was
dropped.

### The realized instance (keep this; it is the whole argument)

- `0014` added `AND deleted_at IS NULL` to `rpc_close_rental`'s payment sum, **deliberately**, with a
  comment saying so.
- `0015` `CREATE OR REPLACE`d the whole function to add **one `tujuan` line**, and silently dropped the
  filter. `0015`'s own header claims it only adds `tujuan`.
- Live from `0015` until 2026-07-21: the app screen showed the correct `sisa`, and the server would
  write a smaller hutang — or, when the deleted payment covered the bill, **none at all**. Nothing
  self-heals it; `recompute_rental_hutang` filters correctly but only runs if an admin later edits a
  payment on that rental.
- It was found **by accident**, while machine-diffing bodies for an unrelated security migration.

> **Realized damage: none.** A read-only audit on 2026-07-21 (after the fix) found **0 completed
> rentals, 0 payments, 0 hutang** in production — Mom had not yet entered real rentals, so the defect
> never fired against real money. This is luck, not a control, and does not lower the severity: the
> same latency window would have been catastrophic three months later.

### What exists today

- **One** body-invariance guard test, for `rpc_close_rental`
  (`apps/lavender-ops-mobile/test/closeRentalBodyInvariance.test.ts`). It is **index-aligned**, after a
  near-miss: the first version used a set-difference diff, which is order-blind — **hoisting a
  statement changes the money and produced an empty diff.** It was then verified non-vacuous by
  mutation (reverting the auth guard fails 2 tests; a pure reorder fails 1; dropping the filter fails
  3). Any future guard of this kind must be order-sensitive and mutation-verified, or it is decorative.
- Nothing at all for the other ~10 `SECURITY DEFINER` functions.

### The gap

There is no general control. The next `CREATE OR REPLACE` on any other RPC has exactly the protection
`0015` had: a header comment and a reviewer reading the new body.

**Interim rule — costs nothing, adopt immediately:**

> Any migration that `CREATE OR REPLACE`s an existing function must (a) state in its header **every**
> behavioural line it changes, and (b) be reviewed by diffing the **previous body against the new
> one**, never by reading the new body alone. A header that claims less than the diff shows is a
> **blocking** review finding.

The durable mechanism (snapshotting deployed bodies, generalized guard tests, a migration template
check — or something else) is a **Lead** call and is not specified here.
