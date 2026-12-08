# 24 connectors still throw postgrest's raw error object


- **Status:** open — **excluded from v1.0.2** (blast radius too wide for a polish release) and
  **explicitly declined again in v1.0.3** (Farrel, scope discipline: it looked newly urgent precisely
  *because* that release was standing in the error path — scope creep wearing a disguise).
  **Priority raised in v1.0.3**: it now has a reachable user-visible symptom, which it did not have
  before. The *count* did not grow; the *inconsistency* sharpened.
- **First found:** v1.0.1, item 6
- **Counted exactly 2026-07-21** (not "~"): **24** `throw error` sites in
  `app/services/rentals/index.ts`, versus **5** that surface the real message —
  `updateRental` (`:389`) and the four `hardDelete*` (`:564`, `:570`, `:576`, `:582`).

The Supabase client is not configured with `.throwOnError()`, so `supabase.rpc()` and `.from()`
return `error` as a **plain object** (`{message, details, hint, code}`), not an `Error`.

A connector doing `if (error) throw error` therefore throws that plain object — and any caller doing
`e instanceof Error ? e.message : "…"` gets **`false` every time** and silently discards the real
Postgres message.

v1.0.1 fixed this in the four `hardDelete*` connectors only. **Every other `if (error) throw error`
site in `app/services/rentals/index.ts` still has the bug** (~24 of them). Nothing is visibly broken
today, because those paths rarely error and their callers mostly don't branch on the message — but
the moment one does, the operator sees a generic string instead of the reason.

**Two ways to fix:**

| | |
|---|---|
| Sweep | Change every site to `throw new Error(error.message)`. Mechanical, safe, tedious. |
| Root fix | Enable `.throwOnError()` on the client in `app/services/supabase/client.ts` so postgrest wraps errors in a real `PostgrestError` itself, and drop the manual throws. Cleaner — but it changes error behaviour in **every connector at once** and needs its own review. |

> ⚠️ **Never mock a Supabase failure as `new Error(...)` in tests.** Supabase never produces that
> shape, so the test proves your belief about the library rather than its behaviour. This exact mock
> hid the original bug through two green reviews. Mock the plain-object shape.
> (A *`fetch`* rejection genuinely **is** an `Error` — know which layer you are mocking.)

### What changed in v1.0.3

1. **The inconsistency sharpened.** v1.0.3's new `updateRental` connector throws
   `new Error(error.message)` by its own constraint. With the four `hardDelete*` connectors that makes
   **5** connectors that surface the real reason against **24** that discard it. The same class of
   failure now produces a real message on the edit-rental path and a generic one everywhere else —
   non-uniformly wrong is harder to reason about than uniformly wrong.
2. **#5 gave it a live symptom.** v1.0.3's new fetch timeout raises a real `Error` with a clear
   Indonesian message. On the 24 raw-throw paths that message is discarded; and on
   `PengembalianScreen` the toast is a hardcoded `"Gagal menyimpan pengembalian"` regardless
   (`PengembalianScreen.tsx:330`). Mom's most frequent handover save therefore fails honestly but
   **anonymously** — she is told it failed, never that her connection is the reason, which is the one
   thing she could act on.

   > **Lead to confirm the exact hop** before planning a fix: whether a `fetch` rejection is *thrown*
   > by `supabase-js` or returned as an `error` object determines whether the fix belongs at the
   > connector, the screen, or both. Do not plan from this paragraph alone.

**New constraint on the root fix:** enabling `.throwOnError()` now interacts with `fetchWithTimeout`
in the same file. The two must be reviewed together, not sequentially.

**Scoping note:** this is a client-wide error-behaviour change touching every connector. It does
**not** belong as a ride-along in a release whose review surface is elsewhere — it was correctly kept
out of both v1.0.2 and v1.0.3. It wants a small release of its own, or a seat in a release already
opening the client.
