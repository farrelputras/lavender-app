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

## A-2 (2026-12-09) — wrap-up after v1.0.1 shipped

Bookkeeping pass by Product. Status moved to **shipped**: migration `20261209102217` applied
local = remote, live script sections A–F passed on production, browser click-through confirmed
(`docs/reports/admin-panel-v1-0-1.md`).

OQ resolutions, with the source each one actually got:

| OQ | Answer | Source |
|---|---|---|
| OQ-1 | Accepted the "—" — then **superseded by A-1**: it is a perpetual spinner; fix = v1.0.6, no debt entry | `docs/releases/admin-panel-v1-0-1.md` §Scope; D-31 |
| OQ-2 | *Keperluan* → existing `notes` | D-33 |
| OQ-3 | DP not capped; no guard added | not answered by Lead — left open, no code depends on it |

OQ-3 stays open deliberately: the panel sends typed numbers and `rpc_create_rental` does not validate DP
against `total_bill`, so an overpayment behaves exactly like one made on mobile. Nothing in v1.0.1 or
v1.0.2 needs an answer.
