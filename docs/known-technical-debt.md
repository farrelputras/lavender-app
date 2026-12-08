# Known Technical Debt

Living register of debt that outlives any single release. Split out of
`docs/feedback-and-improvements.md` on 2026-07-12, because debt is not a historical record — it is a
standing list that each release triages against.

**Each release doc should pull candidates from here, and add to it whatever it knowingly leaves
behind.** Nothing here is scheduled; if an item gets picked up, move it into that release's doc and
strike it from this file when it ships.

> **Struck items are kept as tombstones** only when a decision inside them must not be re-litigated
> (see #5's 30s timeout). Otherwise a shipped item is removed outright.


Each item's prose — evidence, decisions, and the argument for its status — lives in
`docs/debt/<n>-<slug>.md`. This file is the index: what is open, and who owes it.

| # | Item | Status | Owed by | Detail |
|---|---|---|---|---|
| 1 | 24 connectors still throw postgrest's raw error object | open | — | [detail](debt/1-connectors-throw-raw-postgrest-error.md) |
| 2 | No re-entrancy guard / in-flight state on destructive actions | open | — | [detail](debt/2-no-reentrancy-guard.md) |
| 3 | `KendaraanScreen` is dead code — there is no vehicle management | open | — | [detail](debt/3-kendaraanscreen-dead-code.md) |
| 4 | The Phase-0 shared form library is barely used by the two rental screens | partially paid | — | [detail](debt/4-form-library-unused.md) |
| 5 | ~~Offline saves hang forever~~ — CLOSED in v1.0.3 (2026-07-21) | ✅ struck | — | [detail](debt/5-offline-saves-hang.md) |
| 6 | Lint is red on `master` — CRLF config noise + ~157 real pre-existing errors | open | — | [detail](debt/6-lint-red-on-master.md) |
| 7 | Dead Ignite `services/api` demo folder — owned by the v1.1 backend swap, not now | open | v1.1 | [detail](debt/7-dead-ignite-api-folder.md) |
| 8 | The `bensinKotak` write-boundary guard checks presence, not range | open | — | [detail](debt/8-bensinkotak-range-guard.md) |
| 9 | `CREATE OR REPLACE` body drift is unguarded for every RPC but one | open | — | [detail](debt/9-create-or-replace-drift.md) |
| 10 | Two parallel theme systems — `theme/tokens.ts` vs `theme/typography.ts` | open | — | [detail](debt/10-two-theme-systems.md) |
| 11 | `Platform.select()` cannot be tested by reassigning `Platform.OS` | open | — | [detail](debt/11-platform-select-untestable.md) |
| 12 | Two `docs/02` §6 ↔ rental-math divergences — which is wrong, the code or the spec? | open | — | [detail](debt/12-rental-math-spec-divergence.md) |
| 13 | `git diff` is blind to untracked files — and this project's new test files are untracked | open | — | [detail](debt/13-git-diff-untracked.md) |
| 14 | ~~The `tester` role cannot persist its own artifacts~~ — the premise was FALSE. Closed 2026-07-29. | ✅ struck | — | [detail](debt/14-tester-artifact-premise-false.md) |
| 15 | `DetailSewaScreen` and `PengembalianScreen` have zero automated coverage | partially paid | — | [detail](debt/15-rental-screens-zero-coverage.md) |
| 16 | `returnedAt` defaults to a confident guess, and cannot be corrected after close | open | — | [detail](debt/16-returnedat-guess.md) |
| 17 | ~~`RentalDetailScreen` displayed the planned `dueAt` where the actual return time belonged~~ — CLOSED in v1.0.5 | ✅ struck | — | [detail](debt/17-rentaldetail-showed-planned-dueat.md) |
| 18 | No test in this project crosses a screen boundary | open | — | [detail](debt/18-no-cross-screen-tests.md) |
| 19 | The field-box durability audits have three named blind spots | open | — | [detail](debt/19-fieldbox-audit-blind-spots.md) |
| 20 | Three jest/lint infrastructure traps confirmed in v1.0.5 | open | — | [detail](debt/20-jest-lint-infra-traps.md) |
| 21 | `PengembalianScreen` carries four pre-existing input defects, one of which is real money | open | — | [detail](debt/21-pengembalian-input-defects.md) |
| 22 | The `durationToPaket` reuse trap — the next "free" actual-duration will be wrong | open | v1.0.6 | [detail](debt/22-durationtopaket-reuse-trap.md) |
| 23 | Delivery-process debt carried out of v1.0.5 | open | — | [detail](debt/23-delivery-process-debt.md) |
| 24 | `RentalDetailScreen.test.tsx` carries a dangling binding and probably-vacuous assertions | open | v1.0.6 | [detail](debt/24-rentaldetail-test-dangling-binding.md) |
| 25 | `anon` can read three views with no JWT — views are owner-privileged, so RLS never applies | open — **deferred by Farrel** | — | [detail](debt/25-anon-reads-views.md) |
