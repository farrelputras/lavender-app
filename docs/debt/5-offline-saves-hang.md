# ~~Offline saves hang forever~~ — CLOSED in v1.0.3 (2026-07-21)


- **Status:** ✅ **struck.** A 30s `AbortController` timeout on the Supabase client's `fetch`
  (`app/services/supabase/client.ts`) shipped in v1.0.3. Every call through the client is now bounded:
  an unreachable save **fails** instead of hanging. Proven by a test simulating a never-resolving
  request, plus a no-regression pass over the existing rental / user / hutang paths.
- **First found:** noted alongside #2 in v1.0.1; stated separately here on 2026-07-12
- **Kept as a tombstone, not deleted**, because of the two notes below. Do not re-open the item; do
  not re-litigate the number.

React Native's `fetch` never times out — with no connection a save simply never returned. Mom tapped
"Simpan" and the app sat there indefinitely with no error and no indication anything was wrong.

### Do not tighten the 30s without reading this (Farrel, D-3 — v1.0.3 deviation 5)

The wrapper sits under **every** Supabase call, **including storage photo uploads**. It is a
wall-clock cap on the whole request, not a stall detector. A tighter value would abort a
slow-but-succeeding multi-photo upload on mobile data — killing work that was going to complete,
which for Mom is worse than the hang it replaced. 30s is the compromise, chosen knowingly.

**Residual to watch (not currently actionable):** the converse also holds — a genuinely slow upload
that would have finished at 40s is now killed at 30. Nobody has reported this. **If Mom ever reports
photos failing at handover, this is the first suspect**, and the honest fix is a per-operation budget
(uploads longer than RPCs) or an inactivity-based abort, not a bigger single constant.

### What #5 did *not* deliver — see #1

The timeout raises a real `Error` carrying a clear Indonesian message. **That message reaches Mom on
only a minority of paths.** 24 connectors still throw the raw postgrest object (#1), and some screens
toast a hardcoded string regardless — `PengembalianScreen.tsx:330` shows
`"Gagal menyimpan pengembalian"` on the return save, which is the save she taps most at handovers.

So the honest post-v1.0.3 statement is: **saves now fail fast everywhere; only some of them tell her
why.** The remainder is #1's, and #5 is what made #1 user-visible for the first time.
