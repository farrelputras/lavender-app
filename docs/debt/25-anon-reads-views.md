# `anon` can read three views with no JWT — and the views bypass RLS by design

- **Status:** open — **deferred by Farrel 2026-12-08** (`[by-Farrel]`), not because the exposure is
  disputed but because the fix's blast radius touches Mom's live app.
- **First found:** 2026-12-08, during the admin-panel G-1 probe
  (`docs/verification/admin-panel-v0-access.sql`).
- **Severity:** **high** — unauthenticated read of operational data, reachable with a key that ships
  inside the APK.

## What is exposed

`anon` holds `SELECT` on `v_rentals`, `v_vehicle_summaries`, `v_rentals_due_today`
(`v_user_summaries` is correctly closed). Confirmed **functionally, with no token**: `v_rentals` returned
10 rows, `v_vehicle_summaries` 30.

The anon key is bundled in `apps/lavender-ops-mobile`. `public` is the PostgREST-exposed schema, so
`GET /rest/v1/v_rentals` with only the `apikey` header returns renter names and phone numbers, plus
vehicle plate / gps / imei. No account needed.

## Why RLS does not stop it

All four views have `reloptions = NULL` → they are **not** `security_invoker`. Their owner is `postgres`
with `rolbypassrls = t`, so the owner's privileges are used and **base-table RLS is never evaluated**.
The only gate is the view's `relacl`.

This is the reason the exposure is invisible to every earlier "is RLS on?" check: RLS *is* on for the
base tables, and it is irrelevant to these reads.

## Where the grant came from

**Not from this repo.** No `GRANT … SELECT … TO anon` exists anywhere in
`apps/lavender-ops-mobile/supabase/migrations/`, and Postgres default privileges give `anon` only
`Dxtm` on new relations — never `r`. So `anon`'s `r` on these three views is live schema drift, most
plausibly a dashboard/manual grant. It therefore cannot be reverted by replaying migrations, and it will
not reappear if migrations are rebuilt — the drift is one-directional and already deployed.

## The fix, when it gets picked up

One migration:

```sql
REVOKE SELECT ON public.v_rentals, public.v_vehicle_summaries, public.v_rentals_due_today FROM anon;
```

Rollback is the inverse `GRANT`. The larger alternative is `ALTER VIEW … SET (security_invoker = true)`
plus read policies for `ops`/`admin` on the base tables — that changes the read model for the whole app
and should not be attempted as a quick fix.

## Why it was deferred

Unverified: whether the mobile app ever reads these views **before** the Supabase session exists. If it
does, the revoke surfaces `permission denied` on Mom's phone, and there is no way to test that from this
machine — it needs her device. Deferred until that question can be answered, not because the hole is
tolerable.

## Related defect

`0005_views_rpcs.sql:2` and `0011_view_grants.sql:5` both assert the views use `SECURITY INVOKER`
(described as the default). They do not — Postgres views are owner-privileged by default. Any future
migration that trusts those comments will mis-model who can read what.
