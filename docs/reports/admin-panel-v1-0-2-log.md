# Admin panel v1.0.2 — release log (detail file)

Detail file for `docs/reports/admin-panel-v1-0-2.md`. Appended, never rewritten.

## Pre-execution state (measured 2026-12-11, by running the commands)

| Fact | Value | How |
|---|---|---|
| Branch / HEAD | `master` · `00aad23 docs(admin): close v1.0.1 bookkeeping, scope v1.0.2 — PRD-11 + PRD-12` | `git log` |
| Working tree | **clean** | `git status --porcelain` → empty |
| Panel suite | **59 passed / 262 assertions**, 9.5 s | `php artisan test` in `apps/lavender-admin/` |
| Pint baseline | **not clean on one pre-existing file** — `bootstrap/providers.php`, 3 fixes (`fully_qualified_strict_types`, `line_ending`, `single_line_after_imports`) | `./vendor/bin/pint --test` |
| `pnpm run docs:check` | **green** — 12 files within budget, 14 grandfathered | repo root |
| Migration | none in this release. Latest applied recorded at v1.0.1: `20261209102217` — **not re-checked this session** (no schema work here) | — |
| `docs/status.md` | records PRD-9/PRD-10 delivered v1.0.1 and PRD-11/PRD-12 scheduled in v1.0.2 | read |
| PRD-11 status | `(A-1)` applied: BR-3/BR-5/AC-2/AC-10 all carry the 22-column widened template; status line points at this release and 59 tests | read |
| PRD-12 status | `(A-1)` in notes: status scheduled here, AC-11 restated 39 → 59 | read |
| Open decisions ①–② | **already closed by Product** in the PRD text. ③ was closed 2026-12-09. Nothing blocks the plan | read |
| `admin-panel.md:41` | still reads "All seven write RPCs return `VOID`" — the ride-along is real and still owed | read |

Commands run by the Lead were read-only (git, test suite, pint `--test`, docs check). No code file was
opened — per `docs/agents/lead.md`.

## Parallel session path: Caveman Mode active in this session

This session runs with the Ponytail skill (`full`) and a terse output register. It changes the Lead's
prose, not the gates: every artifact here is complete sentences where a misread would be expensive
(blockers, risks, approval). Recorded so the terseness is not mistaken for thin work.

## Dispatch briefs (verbatim, as dispatched in Phase 2)

### ① `developer-frontend` — PRD-12, close a sewa

```
component: admin-panel
```

Read, in order: `apps/lavender-admin/AGENTS.md` → `.agents/skills/filament-development/SKILL.md` →
`laravel-best-practices/SKILL.md` → `testing-best-practices/SKILL.md` → `docs/agents/components/admin-panel.md`
→ this log → `docs/prd/PRD-12-panel-return-process.md` (+`-notes.md`) →
`docs/superpowers/plans/2026-12-11-admin-panel-v1-0-2.md` Tasks 1–3.

Deliver: first action column + `button()` on the two existing actions; the return page; tests for
AC-1/AC-4/AC-7/AC-9; `docs/verification/admin-panel-v1-0-2.sql` sections A–F (close path).

Constraints that are gates, not preferences:
- zero PHP money arithmetic sent to the server (BR-6); the only money code is the display-only preview
  (BR-7). Verify the preview's inputs against `rpc_close_rental`'s body line by line.
- close payload keys exactly as brokered in the plan; verify each item key against the deployed body
  `supabase/migrations/20260721150806_close_rental_exclude_deleted_payments.sql:48-141`.
- no migration, no RPC, no `SupabaseClient` method, no Eloquent save.
- `v_rentals` is read with the existing `view()`; `rpc()` returns `void`, which is fine — do not read the body.
- refund/cancel/photo/bensin-suggestion work is out of scope.
Return: files, tests run (counts), anything the PRD left ambiguous, and the exact payload shape you sent.

### ② `developer-frontend` — PRD-11, import sewa

```
component: admin-panel
```

Same read order, plus `docs/prd/PRD-11-sewa-bulk-import.md` and this log; plan Tasks 4–6.

Deliver: `Impor sewa` header action, template download, modal with upload → preview → save, the parser +
validator class, tests for AC-3…AC-10, and the import section appended to
`docs/verification/admin-panel-v1-0-2.sql`.

Constraints that are gates:
- reuse the existing "Buat sewa" payload builder — AC-6 compares `total_bill` against a hand-entered
  rental; duplicated key strings will drift.
- preview writes nothing; the validator is pure (AC-3/AC-8).
- 22-column template, no example row, `template-sewa.csv` (BR-3/AC-2).
- 500-row cap, reject 501 with a message (AC-9). No queue: 500 sequential RPCs in one request is the
  accepted ceiling (OQ-5).
- CSV from Excel: strip a UTF-8 BOM and trailing `\r`; do not split on `,` (BR-3 cut, real-file trap).
- no marker on imported rows (BR-12); no new dependency (BR-10).
Return: files, tests run, measured preview render time for a 100-row file (OQ-3), and the one thing you
would have got wrong without the PRD text.

### ③ `rental-math-reviewer` — close payload sign-off

Review the delivered close page against `docs/02-demo-development.md` §6 and
`rpc_close_rental`'s deployed body: confirm the panel sends only typed numbers (no `total_bill`, no
`sisa`, no `hutang`), that the `extraFees`/`newPayments` item keys match what the body reads, and that
the display-only `Sisa` preview reproduces the body's `total_bill`/`sisa` on the same inputs. Report
findings; do not edit product code.

### ④ `tester` — acceptance + suite

`component: admin-panel`. Build the AC matrix for PRD-11 and PRD-12 against the delivered code, run the
full panel suite and `pnpm run docs:check`, and correct `docs/agents/components/admin-panel.md:41`
(`rpc_close_rental` returns `jsonb`; the other six return `VOID`). Writes test files + that doc line only.
Report pass/fail per AC and list any gap that is a live/browser gate rather than a defect.

## Risks the Lead is carrying into Phase 2

1. 🔴 **Userless rentals are still a mobile spinner** (`docs/status.md:43-46`, PRD-10 A-1, fix is v1.0.6).
   PRD-11 makes it cheap to create dozens of them and PRD-12 closes them. The interim rule (do not use
   userless rentals for real borrowers until that OTA ships) now covers the import path too. No code
   guard is proposed — it is a run-sheet rule.
2. **AC-7 preview drift.** The seeded subtotal excludes `add_on`-only arithmetic that `total_bill`
   already folded in; any shortcut through `v_rentals.total_bill` discounts and counts charges twice.
   Reviewer gate ③ exists for this.
3. **500 RPCs in one HTTP request** (OQ-5) is an accepted ceiling with no queue and no timeout story.
   If a real 500-row file is ever imported, PHP's `max_execution_time` is the failure mode — not data loss
   (BR-7 is already non-atomic), but a partial import with a timeout message.
4. **`v_rental_list` has no `ORDER BY`** (PRD-9 OQ-2). The new first column inherits arbitrary row order.
5. **Pint baseline is dirty on `bootstrap/providers.php`** — pre-existing, outside scope, recorded so the
   `--dirty` gate is not read as "the release broke it".

## Model routing — resolved by Farrel (D-39)

| Role | Ladder | Dispatched on |
|---|---|---|
| lead (session) | Fable high → Opus xhigh | `9router/free-to-paid` — deviation accepted for admin-panel v0 (D-9) and v1.0.1 |
| developer-frontend ×2 | sonnet → **stop** | **`opencode-go/claude-haiku-5-5#high`** — no Sonnet exists in this session (`opencode.models` → 0 matches); Farrel authorised (D-39), not a silent substitution |
| tester | sonnet → higher model at medium/high | same, `opencode-go/claude-haiku-5-5#high` |
| rental-math-reviewer | default | same |

Farrel's ruling 2026-12-11: "gapapa pake model yang ada." Sonnet-unavailable is normally a
stop-and-hand-over (`docs/agents/lead.md:57-59`); the override is recorded so a later session does not
read this as routine.

## Dispatch ① — `developer-frontend`, PRD-12 close a sewa

**Dispatched** on `opencode/deepseek-v4.1-flash-free#max` after `opencode-go/claude-haiku-5-5#high`
failed immediately with "OpenCode Go requires an API key" (no key configured in this session). Second
routing deviation, same `[by-Farrel]` authorisation (D-39).

**Returned:** commit `c57ac52` — 7 files, +1253: `app/Filament/Pages/RentalReturn.php` (new, 329),
`resources/views/filament/pages/rental-return.blade.php` (new), `resources/views/filament/tables/columns/return-button.blade.php`
(new), `RentalsList.php` (+3 — first column + `->button()` on both row actions), `tests/Feature/RentalReturnTest.php`
(new, 8 tests / 49 assertions), `docs/verification/admin-panel-v1-0-2.sql` (new, 549 lines, sections A–F + Z),
`docs/verification/README.md` (+26).

**Lead re-ran, not quoted:**

| Claim | Measured |
|---|---|
| tests 67 / 311 | ✅ `php artisan test` → 67 passed / 311 assertions (5.0 s) |
| pint `--dirty` clean | ✅ `pint --dirty --test` → ok |
| 7 files, +1253 | ✅ `git show --stat c57ac52` |
| `methodDescription` is the body's key | ✅ `20260721150806_…sql:116` reads `v_payment->>'methodDescription'` |
| body clamps `total_bill` at 0 | ✅ `:106 v_total_bill := GREATEST(0, v_subtotal + v_charges_sum - v_discount)` |

### Corrections the dispatch produced

- **The brokered key `description` was wrong; the body reads `methodDescription`.** The plan's table is
  corrected. The developer found it by reading the body instead of the table — which is exactly the
  instruction, and it is why the table says "the body is the authority".
- **BR-7's written formula omits the RPC's `GREATEST(0, …)`.** The preview clamps the tagihan total
  before subtracting payments, so an over-discount shows 0 rather than a negative Sisa — matching `:106`
  and matching the DB (`v_sisa := v_total_bill - v_total_paid`, `:125`, unclamped on the sisa side).
  Referred to ③ for independent verification; if it holds, PRD-12 BR-7 needs a Product amendment.
- **Filament 5 trap:** `$isDiscovered = false` unregisters the route, so the button would 404. The page
  hides itself with `$shouldRegisterNavigation = false` instead.
- **Unverified by ①, by construction:** the `?rental=` query-string open path (tests pass a mount param),
  the browser render, and the verification script itself — it has never been executed.

### Handoff notes ① left

- Import section of `docs/verification/admin-panel-v1-0-2.sql` must go **before** section Z (the
  self-clean/restore section).
- Tester's click-through list: ACTIVE-only button, labelled row buttons + unchanged delete confirmation,
  the query-string open path, double-click save disabled, a forced failure keeping the page open with the
  Postgres message, then the SQL script against production (Farrel).

## Dispatch ③ — `rental-math-reviewer`, close payload

**Verdict: approve-with-notes.** No CRITICAL, no HIGH.

| Question | Verdict |
|---|---|
| BR-6 — any money computed and sent? | **pass** — `closePayload()` emits typed numbers only; the preview is a Blade-only computed property. The one PHP-computed number is the AC-3 prefill seed `tarif + add_on.amount`, editable, never a sent total |
| Payload keys vs the deployed body | **pass, exact match both ways** — `methodDescription` included, lands as SQL NULL for non-`LAINNYA` |
| AC-7 — preview vs DB | **matches, including the clamp** — the clamp sits on the `total_bill` subexpression only (mirrors `:106`), not on Sisa (`:125`); existing charges counted exactly once because `subtotal_sewa` is NULL while ACTIVE so the seed cannot be `v_rentals.total_bill` |
| AC-4 — hutang iff Sisa > 0 | **pass** — the panel neither creates nor suppresses one; success text claims nothing |
| Prefill parity + bensin 0–8 | values match AC-3; the bound exists on the return form |
| RPC-gate bypass | **none** — reads two views, one `rpc_close_rental`; no direct `rentals` write |

Reviewer's side note worth keeping: `v_rentals.total_bill` for an ACTIVE row excludes existing charges
(`0014:48`), so the list's *Tagihan* can read below the preview. Unreachable today because only
`rpc_close_rental` inserts charges — it stops being unreachable the day anything else can.

### Follow-ups and where they went

| # | Finding | Sev | Action |
|---|---|---|---|
| F1 | `RentalsList.php:73` — "Buat sewa" has `minValue(0)` but no `maxValue(8)` on `bensin_kotak`; the return page caps at 8, so a panel-created 9-kotak rental cannot be closed without understating the reading (mobile caps at 8 too) | MEDIUM | **Escalated to Farrel** — the fix edits PRD-10's create form, which PRD-11 BR-13 freezes |
| F2 | `tests/Feature/RentalReturnTest.php:88` — AC-4's *Sisa ≤ 0 → zero hutang* half and AC-7's *DB == preview* are unproven: the feature test mocks the RPC and the only live close always produces a hutang | MEDIUM | → dispatch ④ (tester): one self-cleaning live close whose `newPayments` clears the bill, asserting no hutang |
| F3 | `RentalReturn.php:247` — blank `tujuan` sent as `""`, so the body's `COALESCE` turns a SQL NULL into `''` | LOW | → ① follow-up, with a test pinning JSON null (mirrors v1.0.1 D-28) |
| — | success label does not distinguish "hutang" vs "lunas" | LOW | **Lead call, accepted:** PRD-12 BR-9 deliberately replaces that label with the preview. No change |

## ① follow-up (F3 + open path) — commit `608b132`

**Lead re-ran:** `php artisan test` → **70 passed / 319 assertions** · `pint --dirty` ok · 2 files.

- `tujuan` blank → JSON null (one line + comment, mirrors `nullableText()`); test pins it.
- The `?rental=` open path was **real, not unreachable**: two full-page GET tests (`assertOk` +
  `assertSee` of the borrower name for ACTIVE; redirect to the list for COMPLETED) go through the same URL
  the column button emits. Branch closed.
- **Consequence, recorded not hidden:** with the null rule, an operator who *clears* a non-blank `tujuan`
  now keeps the stored value instead of blanking it, because the body does
  `COALESCE(payload->>'tujuan', tujuan)`. Only a deployed-body change could clear it, which this release
  forbids (debt #9 / BR-12). `notes` still travels as `''` because the body replaces it unconditionally —
  correct there.
- Verification SQL still **never executed**; unchanged by this fix.

## F1 decision — Farrel, 2026-12-11

`[by-Farrel]`: **add `->maxValue(8)` to the "Buat sewa" `bensin_kotak` field now.** It edits PRD-10's
create form, which PRD-11 BR-13 freezes — the deviation is his call and is recorded here rather than
smuggled into the scope. Rationale: 0–8 is a domain invariant the mobile app also enforces
(`DetailSewaScreen.tsx:588`), and without it the panel can mint a rental its own return page refuses to
close. **Held until dispatch ② returns** — ② owns `RentalsList.php` right now; a second writer on the
same file is how a one-line fix becomes a merge.

## Dispatch ② — first attempt died, resumed

**First attempt** on `opencode/deepseek-v4.1-flash-free#max` returned
`Free usage limit reached … switch models` mid-work. It left **uncommitted** work behind:
`RentalsList.php` +216, untracked `app/Support/SewaImport.php`, `tests/Feature/SewaImportTest.php`,
`tests/Feature/PreviewBenchTest.php`, and two scratch artifacts (`scratch-bench.json` 208 B,
`scratch-modal.html` 1.0 MB — an OQ-3 render dump).

**Lead measured the partial state before re-dispatching:** `php artisan test` → **84 passed / 370
assertions, 1 risky**. The partial work is coherent; it is not half a feature that would have to be
thrown away. A risky test is a gate failure and was handed to the resumed dispatch as one.

**Resumed** on `9router/free-to-paid#high` (the only remaining provider in this session) with an explicit
brief: finish the partial work, do not restart, resolve the risky test, record the 100-row OQ-3
measurement, delete its own scratch artifacts, append the import section of the verification SQL before
section Z.

### 🔴 Working-tree contamination — not this release's

While the second attempt was running, `git status` showed **11 modified tracked files outside any
dispatch's brief**:

- `.claude/skills/{lead,pm,product}/SKILL.md`
- `docs/agents/{README,developer-backend,developer-frontend,lead,pm,product,tester}.md`

The diff **removes the model column, the fallback ladder and the `## Model routing` section** from every
role playbook and strips "set the session model" from `docs/agents/README.md`. That is a coherent
editorial change across eight documents — not something a developer subagent does, and not in any brief.
**None of our dispatches touched those files.** Treated as Farrel's concurrent work (the v1.0.1 precedent:
`admin-panel-v1-0-1.md:70`, "docs written concurrently by Farrel are his"), left untouched, and excluded
from every dispatch commit. Flagged to Farrel in-session. Consequence if it lands: the model-routing
discipline this Lead had to deviate from twice (D-39) disappears from the playbooks, so a future Lead
will not know the ladder existed.

## Dispatch ② resumed — commit `4aef34a`

**Lead re-ran, not quoted:** `php artisan test` → **83 passed / 370 assertions, 0 risky** · `pint --dirty`
ok · `git show --stat` → exactly 4 files (+1130/−5): `RentalsList.php` (+216), `app/Support/SewaImport.php`
(new, 295), `tests/Feature/SewaImportTest.php` (new, 442, 13 tests), `docs/verification/admin-panel-v1-0-2.sql`
(+182: section G + section Z's DELETE lists extended to the new fixture ids).
**Working tree after the commit:** only the three untracked report/plan docs written by the Lead.
Farrel's `docs/agents/**` + `.claude/**` edits remain uncommitted and untouched — the dispatch was told to
keep them out and did.

**Kept vs rewrote:** the resumed dispatch kept the dead attempt's partial work wholesale and fixed
nothing in it. What it changed: appended section G before Z, extended Z's explicit fixture-id `DELETE`s
(the old Z used `IN (...)`, so unlisted ids would have leaked), recorded the OQ-3 numbers, then deleted
`PreviewBenchTest.php` + both scratch artifacts.

### OQ-3 answered — 100-row preview

| Measure | Value |
|---|---|
| Page mount, 100 rows | 310.2 ms |
| Upload → parse → validate → preview render | 150.8 ms |
| Modal HTML | ≈ 1.0 MB |
| Component | `RepeatableEntry` holds at 100 rows (~0.15 s) |

The 1 MB Livewire payload is the real cost, and it is acceptable for a modal that only appears on demand.
Re-measure if the 500-row ceiling ever rises — at 500 rows the payload is the thing that will hurt first,
not the parse.

### Risky test — cause and fix

`PreviewBenchTest::test_bench_100_rows` asserted nothing; it wrote two scratch files. Under the strict
config that is a risky test, i.e. a gate failure. Numbers recorded above, stub and artifacts deleted.
A measurement stub is not a test and does not belong in the suite.

### Import decisions `[by-agent]` worth keeping

- Template line ending `\r\n` (Excel-friendly); the test pins "one header line, exact 22 columns, no BOM".
- Blank `paket_jam` → 0 (the create form's own default); not on AC-10's required list, so not rejected.
- **Duplicate-plate scope:** only a row that would actually create a rental claims a plate. A first
  occurrence invalid for another reason does not block a later valid row — that is what BR-6's rationale
  ("the first row will make it DISEWA") actually means.
- `km` may be negative (the create form has no `minValue` on it); every other numeric is ≥ 0.
- Preview persists display fields only and the save re-parses + re-validates against freshly fetched
  vehicles, so a stale preview cannot write. Good pattern — this is the "preview writes nothing" gate
  held structurally, not by discipline.
- Save calls `rpc()` directly rather than `callRpc()` to avoid one success toast per row; one summary
  notification at the end.
- **The one thing the PRD saved:** without BR-4's after-PRD-10 branch, the implementer's instinct is to
  match `penyewa` against `users.name` — the pre-PRD-10 rule. Free text is correct now.

### Still unexecuted after ② (gates, not defects)

- The verification SQL has **never been run** — no linked DB in a subagent session (sections A–G + Z).
- No browser: the template's 22 Excel columns, the preview rendering, the 501 rejection, and a real
  mid-file RPC failure are all unproven outside Livewire + `Http::fake`.
- OQ-5's ceiling: 500 sequential RPCs in one request. Failure mode is PHP `max_execution_time`, untested.

## F1 fix — commit `b5e1c78`

`[by-Farrel]` decision, one line + one test. **Lead re-ran:** 84 passed / 378 assertions, pint ok, 2 files
(+14/−1). TDD followed: test red (`Component has no errors`, 5 assertions) → `maxValue(8)` → green. The
test also asserts no RPC was sent. Carried risk, by decision: a pre-existing rental with >8 boxes still
cannot be closed without understating — no workaround was added to the return page.

## Dispatch ④ — `tester`, AC matrix + suite

Dispatched **with no model parameter** (D-44), inheriting the session. **Verdict: pass-with-gaps.**

**Lead re-ran, not quoted:** `php artisan test` → **87 passed / 393 assertions, 0 risky** · `pint --dirty` ok
· `pnpm run docs:check` green · `git show --stat c82426a` → 4 files (+161/−3: 3 test files + the one
`admin-panel.md:41` line) · **scope guard** `git diff 00aad23..HEAD -- supabase/ app/Services/ apps/lavender-ops-mobile/`
→ **empty**.

- **F2 closed with a live test, not a mock** — `test_a_close_that_clears_the_bill_creates_no_hutang_and_matches_the_preview`:
  subtotal 100000 + fee 25000 → one payment 125000 → `hutangForRental($id) === []`, DB `total_bill 125000`,
  `total_paid 125000`, and the preview shows Rp 0 on the same inputs. Self-cleaning via the existing
  `TEST_V0T` sweep. **Written, never executed** — `LIVE_ACCEPTANCE=1` + real env is the gate.
- **AC-6 premise proved structurally:** one `RentalsList::createPayload()` (`:455`), two call sites — `:139`
  ("Buat sewa") and `:317` (`saveImport()`). `SewaImport` emits form-state keys only, never payload keys.
  A payload-identity test pins it. No HIGH finding.
- **AC matrix:** PRD-12 — 8 ACs pass at the panel surface, AC-4/5/6/7 lean on the live gates; PRD-11 — every
  AC passes at the panel surface, AC-3/6/8's DB half leans on the SQL. Gaps are the gates, not defects.
- **Doc line:** `admin-panel.md:41` now reads "Six of the seven write RPCs return `VOID`; `rpc_close_rental`
  returns `jsonb` `{rentalId, hutangId}`, which the panel's `rpc()` discards — for all seven, any 2xx is
  success."

## Docs pass at ship time

Updated: `docs/releases/admin-panel-v1-0-2.md` (status, gates, closed open-decisions, implementation
outcome), `docs/status.md` (v1.0.2 delivered + the four live gates + the import half of the interim rule),
`PRD-11` and `PRD-12` status lines, `admin-panel.md:41`. `pnpm run docs:check` green.

### Checker gap found while doing it

`scripts/check-doc-budgets.mjs:20` budgets `docs/reports` only for `^v[\d-]+\.md$`, so **`admin-panel-*.md`
decision reports are never budget-checked** (v1.0.1's report sits at 123 lines against an 80-line budget and
the checker calls it green). This report was trimmed to the 80-line budget by hand. Fix the regex
(`^(admin-panel-)?v[\d-]+\.md$`) or the convention is only aspirational for the panel. Not fixed here —
a docs-tooling change outside this release's scope.

### Working-tree note

Farrel's `c934628 docs(agents): drop model routing rules from playbooks and skill wrappers` landed while
this release ran; the 11 contaminated files were his and are committed by him. Nothing from this release
touched them. Per D-44 that edit also removes the ladder this Lead had to deviate from twice — future
Leads will dispatch on the session model by default, which is what actually worked.

## Live browser click-through — Lead, 2026-12-11 (Chrome DevTools, `php artisan serve --port=8123`)

Real panel, real Supabase, real JWT. **Nothing was saved**: no rental was created or closed, no file was
imported. Every check below is a read or a render.

| Check | Result |
|---|---|
| Sewa list, first column | `""` header first, then Penyewa/… — the return button sits in column 1; **ACTIVE rows only**, COMPLETED rows render it empty (screenshot) |
| Header actions | `Buat sewa` and `Impor sewa` side by side; no third header button |
| Old row actions | `Ubah catatan` + `Hapus` render as labelled buttons with icons |
| Return page via the button | `?rental=…` resolves; context block shows penyewa · kendaraan/plat · mulai · jatuh tempo · bensin keluar 1 kotak; waktu kembali = now (2026-12-11 22:08); bensin kembali prefilled **1**, max 8; KM empty; subtotal **30000** = tarif + add_on; diskon 0; *Sisa (pratinjau): Rp 30.000* with the "not sent to server" caption; `Batal` + `Simpan pengembalian` |
| AC-9 direct URL | `?rental=` of a COMPLETED rental → redirected to the Sewa list, no form rendered |
| Import modal | `Impor sewa` opens a dialog with helper text, `Unduh template`, CSV field, dropzone, `Simpan 0 baris` **disabled** |
| Template download (AC-2) | Real download: `template-sewa.csv`, **22 columns in BR-3 order**, exactly **1 line**, CRLF |
| 3-row valid preview (AC-3) | `3 baris · 3 valid · 0 tidak valid`, rows listed, `Simpan 3 baris` enabled |
| **Preview writes nothing (AC-3/AC-8)** | DB counts before = after = `rentals 10 · payments 7 · hutang 1 · charges 5 · vehicles TERSEDIA 22`. Both the 3-row and the 500-row preview |
| 501 rows (AC-9) | Refused with *"File berisi lebih dari 500 baris data. Maksimal 500 baris per impor — pecah filenya."*, `Simpan 0 baris` disabled, **zero RPC** |
| 500 rows (AC-9 + OQ-3 at ceiling) | Accepted: `500 baris · 0 valid · 500 tidak valid` rendered in **≈ 13.3 s** including upload. Every row carried its own reason (`kendaraan N 9999 ZZ1 tidak ditemukan`) |
| Console | **zero errors** across the whole run |

**OQ-3 answered again, at the ceiling instead of 100 rows:** the preview is usable at 500 rows but the
wait is 13 s, not 0.15 s — the cost scales far worse than linearly (the 1 MB payload the ② dispatch measured
at 100 rows). At the current 500 cap that is tolerable; it is the number to watch if the cap ever rises.

**Still owed, and both write fixtures to production:** the verification SQL (A–G + Z) and the
`LIVE_ACCEPTANCE=1` no-hutang close test. Neither was run — they need Farrel's explicit go-ahead, not a
silent execution. Also noted: `supabase db query` in CLI v3.5 uses `--remote`, not the `--linked` this repo's
verification README documented; README corrected.

**Served with `php artisan serve --port=8123`** (background, local). The server is still up; kill it before
committing anything that assumes port freedom.

## Live gates — both closed 2026-12-11 by Farrel's run + a Lead re-run with correct shell syntax

### `docs/verification/admin-panel-v1-0-2.sql` — **all sections passed on production**

Run by Farrel: `npx supabase db query --remote -f docs/verification/admin-panel-v1-0-2.sql`
(target `lavender-app-supabase` / `tuufzjxoprjsrrkagncz`).

| Section | Observed |
|---|---|
| A | `COMPLETED`, `returned_at` 2026-12-10 08:30:00, `subtotal` 120000, `discount` 15000, `kondisi_kembali` exact `{"km":12345,"photos":[],"bensinKotak":5}`, one charge 25000, one CASH payment 50000, `total_bill` 130000 / paid 50000 / sisa 80000, **one userless hutang 80000 AKTIF**, vehicle `TERSEDIA` |
| B | fully paid → **hutang rows 0**; `LAINNYA` payment stored `method_description = "Tunai kantor"` — direct proof the body reads `methodDescription`, not `description` (D-40) |
| C | `GREATEST(0, …)`: 10000 − 50000 → `total_bill 0`, sisa 0, zero hutang |
| D | re-close RAISEs `Rental d1020000-… not found or not ACTIVE`; status/charges/payments/hutang/notes unchanged |
| E | pre-existing charge + DP counted **exactly once**: 2 charges / 30000, `total_bill` 130000, paid 70000, hutang 60000 |
| F | hutang iff sisa>0 across four fixtures: `2` hutang, `0` sisa>0 without, `0` sisa=0 with |
| G | preview wrote nothing (4/4/3/2 unchanged); 3 imported + 1 hand-entered; **AC-6 `match=1` at `total_bill` 390000, paid 100000**; 4 vehicles `DISEWA`; post-import +4 rentals / +2 payments |
| Z | sweep all zero, `TEST_V102` tagged rows 0, helpers 0 |

**Lead confirmed independently after the run:** production counts back to `rentals 10 · payments 7 · hutang 1 ·
charges 5 · vehicles TERSEDIA 22`, `TEST_V10%` tagged rentals 0.

### `LIVE_ACCEPTANCE=1` suite — **9 tests / 78 assertions passed** (46.9 s)

Farrel's first attempt used PowerShell syntax (`$env:LIVE_ACCEPTANCE="1"`) inside **bash**, so the var never
reached PHPUnit and all 9 live tests skipped with `bash: :LIVE_ACCEPTANCE=1: command not found`. The correct
invocation is POSIX — env assignment on the same line:

```
LIVE_ACCEPTANCE=1 ./vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php tests/Live/LiveRpcAcceptanceTest.php
```

Lead re-ran it that way: **9 passed, 78 assertions**, including the new
`test_a_close_that_clears_the_bill_creates_no_hutang_and_matches_the_preview`. Production counts verified
back to baseline afterwards.

**Lesson worth keeping:** the test file's own docblock already gave the POSIX form; the Lead's earlier answer
translated it to PowerShell without saying which shell it targeted, and the shell won.
