# PRD-10 — notes

## A-1 (2026-12-09) — BR-13's "—" is actually a perpetual spinner

Traced by the v1.0.1 pass; full trace in `docs/reports/admin-panel-v1-0-1-log.md` ("Finding — the mobile
null-`userId` path").

`translators.ts:58` casts `row.user_id` to `string`; `getUserSummary(null)` (`services/rentals/index.ts:92-109`)
sends `id=eq.null` → 400 → `throw`; `RentalDetailScreen.tsx:137-162` and `PengembalianScreen.tsx:207-225`
await it in `Promise.all` with no `catch`, so `setLoading(false)` never runs and `if (loading)` renders
forever. The `—` / "tidak ditemukan" branches are therefore **unreachable** for a null-`user_id` rental,
and Mom cannot close a panel-created rental until mobile handles null. The fix is mobile-only (`eq()` →
`is()`, or skip the lookup) and belongs to a v1.0.6-class release — nothing in this migration can fix it.
`[by-Farrel]` 2026-12-09: the 400 is inferred from postgrest-js, not observed live (no null row existed).
