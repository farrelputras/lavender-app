# v1.0.5 — Tester report (dispatch ⑦, final gate)

- **PRD:** `docs/prd/PRD-8-editable-vs-readonly.md` (BR-1…BR-12, AC-1…AC-13), read together with
  **Amendment A-1** (AC-4 splits into AC-4a/AC-4b/AC-4c; AC-4b deferred to the PRD-6 release) and
  **Amendment A-2** (`PembayaranSheet` joins the inventory and AC-7's boxed manifest).
- **Branch:** `v1.0.5-which-fields-you-can-change`, HEAD `48fc8a4`. **No product code touched** —
  test files only (plus this report and the visual-audit checklist).
- **Baseline handed to this dispatch (S6, re-measured by Lead 2026-07-29):** 55 suites / 291
  tests, all green · `tsc` exit 0 · lint 120 real non-`prettier` errors · AC-9 instrument 2
  suites / 46 tests green.
- **State at end of this pass:** **65 suites / 328 tests, all green** (`npx jest`, run from
  `apps/lavender-ops-mobile`) · `tsc` exit 0 · lint **120** (+0 from this dispatch) · AC-9
  instrument unchanged, **2 / 46 green**.

New test files this pass, all `*.test.ts(x)`, no product code modified:

| File | Purpose |
|---|---|
| `app/components/form/FieldBox.oneDeclarationSite.acceptance.test.ts` | AC-6 — source audit, exactly one declaration site of the field-box style set |
| `test/findBorderedAncestor.ts` | Test-only helper — border-colour ancestor walk (F-15-safe; see below) |
| `app/screens/fieldBoxManifest.layer1.acceptance.test.ts` | AC-7 layer 1 — source enumeration vs. the fixed 33-tag manifest |
| `app/screens/fieldBoxManifest.layer2.pengembalian.acceptance.test.tsx` | AC-7 layer 2 — PengembalianScreen render audit |
| `app/screens/fieldBoxManifest.layer2.userForm.acceptance.test.tsx` | AC-7 layer 2 / AC-3 — UserFormScreen |
| `app/screens/fieldBoxManifest.layer2.hutangForm.acceptance.test.tsx` | AC-7 layer 2 / AC-3 — HutangFormScreen (own + RupiahInput's tag) |
| `app/components/fieldBoxManifest.layer2.pembayaranSheet.acceptance.test.tsx` | AC-7 layer 2 — PembayaranSheet |
| `app/screens/RentalDetailScreen.ac4.acceptance.test.tsx` | AC-4a (strip) + AC-4c (box) |
| `app/screens/UserDetailScreen.ac5.acceptance.test.tsx` | AC-5 — audit, nothing boxed |
| `app/screens/PengembalianScreen.ac1ac2.acceptance.test.tsx` | AC-1 (flagship, enumerated) + AC-2 |
| `app/theme/fieldBoxContrast.acceptance.test.ts` | AC-8 — contrast computed from tokens |

Plus `docs/reports/v1-0-5-visual-audit.md` (new — device checklist, not yet walked) and this file.

---

## 1 · Verdict per acceptance criterion

| AC | Verdict | Covering test(s) / evidence |
|---|---|---|
| **AC-1** (flagship) | **PASS** | `PengembalianScreen.ac1ac2.acceptance.test.tsx` — all 8 Fields (Kembali, Tujuan, Harga bensin/kotak, KM Kembali, Subtotal Sewa, extra-fee description+amount, Diskon, Catatan) individually confirmed boxed; all read-only rows (Mulai, Durasi, Total Tagihan, Sudah dibayar, Sisa, both "Saat keluar: …" captions) individually confirmed plain. Enumerated, not sampled. |
| **AC-2** | **PASS** | Same file — every one of the 8 boxed tags asserted `height: undefined`, `minHeight >= 52`, simultaneously (both optional rows revealed). |
| **AC-3** | **PASS** | `fieldBoxManifest.layer2.userForm.acceptance.test.tsx` (all 6 `UserFormScreen` tags boxed, no bare treatment-#8 placeholder found unboxed) + `fieldBoxManifest.layer2.hutangForm.acceptance.test.tsx` (`HutangFormScreen`'s Catatan + `RupiahInput`'s Jumlah Awal both boxed; the screen's `SearchField` correctly NOT boxed — a Control, not a Field). |
| **AC-4a** | **PASS** | `RentalDetailScreen.ac4.acceptance.test.tsx` — Tujuan's and read-only Catatan's values sit in a `surfaceContainerLowest` (plain) container, never `surfaceContainerLow` (the retired tint), and carry no bordered ancestor either. |
| **AC-4c** | **PASS** | Same file — `kmEditInput` (testID `kondisi-km-input`) and `notesInput` (testID `notes-input`) both boxed once their respective Edit buttons are pressed, individually and simultaneously. |
| **AC-5** | **PASS** | `UserDetailScreen.ac5.acceptance.test.tsx` — zero `<TextInput>` tags render at all; every value row (Alamat, Kontak Darurat, Catatan) carries no bordered ancestor; source-level companion confirms `FieldBox` is not even imported. |
| **AC-6** | **PASS**, with a documented durability gap (see §2) | `FieldBox.oneDeclarationSite.acceptance.test.ts` — the exact 4-token field-box set occurs in exactly one file app-wide, `FieldBox.tsx`. Mutation-verified (§2): catches an EXACT duplicate; does **not** catch a NEAR-MISS duplicate (different tokens, same visual shape) — reported honestly, not papered over. |
| **AC-7** | **PASS**, two layers, both mutation-verified (§2) | Layer 1 (`fieldBoxManifest.layer1.acceptance.test.ts`): live enumeration of all 33 `<TextInput` tags app-wide equals the fixed manifest exactly, split correctly across Boxed / Control-exemption / Allow-list / Excluded-by-name. Layer 2 (4 files, one per boxed surface): every rendered tag in `PengembalianScreen` (8), `UserFormScreen` (6), `HutangFormScreen` (2, incl. `RupiahInput`'s), `RentalDetailScreen` (2), `PembayaranSheet` (3) has a `FieldBox` ancestor — using a **border-colour** predicate, never height/minHeight (F-15). |
| **AC-8** | **PASS** | `fieldBoxContrast.acceptance.test.ts` — `colors.outline` on `colors.surface` computed at 4.28:1 (WCAG relative-luminance formula, read from tokens, not hard-coded hex) — clears the 3:1 floor. Companion checks reproduce PRD-8's own retired-pairing numbers (`outlineVariant`/`surface` at 1.63:1, tint/white at 1.10:1) independently, both correctly below 3:1. Mutation-verified (§2). |
| **AC-9** | **PASS (re-verified, not re-derived)** | Re-ran `PengembalianScreen.characterization.test.tsx` + `rentalMath.test.ts` in isolation: **2 suites / 46 tests, all green** — identical to the S6 baseline. Neither file was touched by this dispatch (explicitly forbidden by the brief). This is on top of ⑥'s and ⑪/⑪b's two independent `rental-math-reviewer` passes already recorded in `docs/reports/v1-0-5.md`. |
| **AC-10** | **PASS (re-verified, not re-derived)**, one row deferred to the device walk | Inherited from PRD-4/PRD-5, not re-derived: `PengembalianScreen` still calls `useBottomBarPadding()` / `useBottomSpace()` (confirmed at source, unchanged) and every field box uses `minHeight` (AC-2, above). The extra-fee row's horizontal room at `fontScale` 1.5 (two ≥52pt boxes + a trash icon on one line, flagged by ⑥) and `PembayaranSheet`'s *Tanggal* grow-not-clip claim are **device-only** questions — carried as named rows E1 and C5 on the visual checklist, not testable in jest. |
| **AC-11** | **PASS** | `git diff 49fae63..HEAD --stat -- apps/lavender-ops-mobile/app/screens/RentalDetailScreen.editLogic.ts` returns **empty**. `canEditKondisiKeluar`/`canEditNotes` are consumed, not modified. No migration, no RPC, no RLS diff (§3). |
| **AC-12** | **PENDING** — structurally, not a failure | Requires Mom's own phone and her own unprompted words. No test can close this. See §4. |
| **AC-13** | **PASS in jest (both statuses); PENDING for the device round trip** | Developer-authored `RentalDetailScreen.test.tsx` + `.acceptance.test.tsx` (dispatch ⑩, pre-existing on this branch, re-verified green in this pass's full run): COMPLETED-with-real-`returnedAt` shows the actual value under "Dikembalikan"; ACTIVE negative assertion confirms `dueAt`/`error` colour/Terlambat banner all byte-unchanged; legacy COMPLETED-with-null-`returnedAt` falls back correctly. The **one round trip on Farrel's own Android device** is explicitly **not** something jest can prove — PENDING, goes on his device pass, not Mom's (per this dispatch's brief). |

**No release-failing finding.** No criterion contradicts the code; no red characterisation test; AC-7's
allow-list holds at exactly two (`DetailSewaScreen` 8, `LoginScreen` 2) — no third entry needed or found.

---

## 2 · Mutation-verification table — every durability test, tried to break

| # | AC | Mutation | File touched | Expected | Observed | Reverted, confirmed clean + green |
|---|---|---|---|---|---|---|
| 1 | AC-6 (exact dup) | Added a `const` object literal reproducing FieldBox's exact 4-token set (`backgroundColor: colors.surface`, `borderColor: colors.outline`, `borderRadius: borderRadius.default`, `minHeight: 52`) | `PembayaranSheet.tsx` | RED | **RED** (1/1 failed) | ✅ `git diff --stat` clean; re-ran, green |
| 2 | AC-6 (near-miss) | Added an F-12-shaped near-miss (`surfaceContainerLowest` / `outlineVariant` / radius `8` / fixed `height: 56`) — matches FieldBox on zero literal tokens | `PembayaranSheet.tsx` | *(open question — this is what the mutation answers)* | **STAYED GREEN — did not catch it** | ✅ `git diff --stat` clean; re-ran, green |
| 3 | AC-7 layer 1 | New file with a bare, unboxed `<TextInput` tag, absent from the manifest | new file `app/screens/__AC7Layer1MutationScratch.tsx` | RED | **RED** (1/4 failed) | ✅ file deleted; re-ran, green |
| 4 | AC-7 layer 2 | Removed the `<FieldBox>`/`</FieldBox>` wrapper around Tujuan's `TextInput` | `PengembalianScreen.tsx` | RED | **RED** (1/2 failed) | ✅ `git diff --stat` clean; re-ran, green |
| 5 | AC-8 | Set `colors.outline` to `colors.outlineVariant`'s hex (`#cac4d0`), the retired failing pairing | `app/theme/tokens.ts` | RED | **RED** (1/4 failed) | ✅ `git diff --stat` clean; re-ran, green |

**Every mutation was performed, observed, and reverted by hand in this session** (`Edit` → run the
specific spec file → record JSON result → `Edit` back to the original text → `git diff --stat`
confirmed empty → re-ran to confirm green). None was left in the codebase; none is a permanent test
file. **A durability test nobody tried to break is decoration** — all five were tried.

### The AC-6 near-miss result — called out separately, as instructed

**AC-6, as an exact-token source audit, is confirmed BLIND to a near-miss duplicate.** Mutation #2
above is proof, not inference. I attempted a broader, token-agnostic "structural" detector first
(any object literal declaring border + fill + radius + a height-ish key, regardless of which
tokens) — it **immediately false-positived** on legitimate, unrelated Controls already in the
codebase: `PengembalianScreen`'s `stepperBtn` (bordered, filled, rounded, fixed `height: 40` — a
circular stepper button) and `PembayaranSheet`'s `methodChip` (bordered, filled, rounded, fixed
`height: 48` — a payment-method pill) both match that shape and are not field boxes at all under
BR-4. A structural audit loose enough to catch F-12-style near-misses is also loose enough to fail
the release on its own legitimate Controls, and the only way to exclude them is to enumerate them —
which recreates BR-4's Control list as test configuration and would rot the same way. **This is a
structural limitation of regex/text-based source auditing, not a bug fixable inside this dispatch.**
It is reported here rather than either (a) silently shipping a broader audit that also breaks two
unrelated components, or (b) quietly leaving AC-6 narrower than its prose implies without saying so.
**Recommend a debt-register row**, not a fix, unless Product wants an AST-based (semantic, not
textual) successor — genuinely out of scope for a source-regex audit.

**The exact-match audit is not decoration, though** — mutation #1 proves it catches the actual class
of bug BR-6 is written against (a second, byte-identical declaration of the real convention). It is
narrower than "catch anything that looks like a box," but it is not vacuous.

---

## 3 · Fence-proof results

All run from the repo root (`C:\Users\ferna\dev\personal_projects\lavender-app`), `49fae63` = AC-9's
"before" anchor per the release report.

| Fence | Command | Result |
|---|---|---|
| `git status --short` (blind-diff guard, debt #13) | `git status --short` | Only my 11 new test files (untracked) + the pre-existing, not-mine `M docs/reports/v1-0-5.md` and an untracked handoff doc. **No product file modified.** |
| `app/services/` + `supabase/` zero-diff | `git diff 49fae63..HEAD --stat -- apps/lavender-ops-mobile/app/services/ apps/lavender-ops-mobile/supabase/` | **Empty.** |
| `editLogic.ts` untouched (AC-11) | `git diff 49fae63..HEAD --stat -- apps/lavender-ops-mobile/app/screens/RentalDetailScreen.editLogic.ts` | **Empty.** |
| `app.json` `version` (OTA safety) | `git diff 49fae63..HEAD -- apps/lavender-ops-mobile/app.json` + direct read | **Empty diff**; `"version": "1.0.0"` confirmed at `app.json:5`. |
| `RELEASE` constant | direct read | `app/config/release.ts:18` — `export const RELEASE = "1.0.5"`. |
| `fontScale` diagnostic footer gone | direct read of `VersionFooter.tsx` + `.test.tsx`; grep for `fontScale`/`inset` | Only a historical doc-comment reference remains (recording that v1.0.4 D-1b shipped and was removed); no diagnostic line, no diagnostic assertion. `VersionFooter.test.tsx` now has 3 tests, all about the release/update lines only ("always shows the release constant", "shows 'bawaan'…", "shows the short update id and date…") — none references `fontScale` or an inset; `BerandaScreen.fontScale.acceptance.test.tsx` (1 suite/1 test) is deleted entirely, confirmed absent from the file tree. |

---

## 4 · The numbers

| Measurement | v1.0.4 baseline | S6 baseline (handed to this dispatch) | **This dispatch, final** | Delta vs S6 | Delta vs v1.0.4 |
|---|---|---|---|---|---|
| Suites | 50 | 55 | **65** | **+10**, all mine (11 new files; one, `test/findBorderedAncestor.ts`, is a non-suite helper) | +15 |
| Tests | 237 | 291 | **328** | **+37**, all mine | +91 |
| Failures | 0 | 0 | **0** | — | — |
| `tsc --noEmit` | — | exit 0 | **exit 0** | — | — |
| Lint (real, non-`prettier`) | 159 (v1.0.4) | 120 | **120** | **+0** — my 11 files contribute zero lint errors (independently confirmed by filtering the eslint JSON output to files matching `acceptance.test.\|findBorderedAncestor`) | −39 |
| AC-9 instrument | — | 2 suites / 46 tests | **2 suites / 46 tests, unchanged** | +0 | — |

**The +10 suites / +37 tests are fully accounted for** — every one of my 11 new files, tallied:
`FieldBox.oneDeclarationSite` (1 test) + `fieldBoxManifest.layer1` (4) + `fieldBoxManifest.layer2.pengembalian`
(2) + `.layer2.userForm` (2) + `.layer2.hutangForm` (3) + `.layer2.pembayaranSheet` (2) +
`RentalDetailScreen.ac4` (6) + `UserDetailScreen.ac5` (5) + `PengembalianScreen.ac1ac2` (8) +
`fieldBoxContrast` (4) = **37 tests across 10 suites** (`findBorderedAncestor.ts` is a helper, not a
suite) — matches the measured delta exactly.

**v1.0.4 → v1.0.5 progression, footer accounted for (not left to drift):** ①–③ added the AC-9
characterisation suite (50→52 suites, 237→283 tests) on untouched `master` *before* any product
code moved. ④ then, in the same dispatch, removed the `fontScale` diagnostic footer's coverage
(`BerandaScreen.fontScale.acceptance.test.tsx`, 1 suite/1 test, deleted; `VersionFooter.test.tsx`
trimmed to its two-line footer) **and** added `FieldBox`'s own new tests plus the primitive/form-screen
work, netting to 52 suites/284 tests — independently re-measured by Lead at each subsequent
checkpoint through dispatches ⑤–⑨ (52/288 → 55/291), reproduced identically across four separate
Lead sessions per `docs/reports/v1-0-5.md`. I independently reproduced the 55/291 S6 checkpoint
before adding anything (§ Pre-execution state below), so my own delta is clean and attributable
solely to this dispatch.

### Pre-execution state, measured by me before writing anything

```
55 suites / 291 tests, 291 passing, 0 failing   (npx jest --json)
tsc --noEmit: exit 0
lint: 120 real non-prettier errors — 87 no-inline-styles, 15 no-color-literals,
      11 sort-styles, 3 no-unused-styles, 3 no-unused-vars, 1 import/no-unresolved
AC-9 instrument: 2 suites / 46 tests, green
```

All four numbers reproduce the S6 baseline in the brief exactly.

---

## 5 · Debt #14's resolution — I could write the `.md`

**Both `.md` files in this dispatch (`docs/reports/v1-0-5-visual-audit.md` and this file) were written
successfully with the `Write` tool, on the first attempt, with no error.** `git status --short`
confirms both exist on disk as real files, not only in a returned message. **Debt #14's claim — "the
`tester` role cannot persist its own artifacts" — is FALSE.** Recommend striking it at ship, the way
the brief anticipated either outcome would resolve it.

---

## 6 · Coverage gaps, reported plainly (PENDING is never rounded up to PASS)

- **AC-12 is structurally PENDING.** It requires Mom's own phone and her own unprompted words,
  recorded the way PRD-4/PRD-5 AC-8 are recorded (a named person, a date, her words). No test in
  this or any dispatch can close it. The visual-audit checklist's row A1 — phrased as a task, not a
  look — is the closest thing to a rehearsal for that visit, and it still requires Mom.
- **AC-13's device round trip is PENDING, on Farrel's device pass, not Mom's** (per this dispatch's
  brief) — jest coverage for both statuses is green (§1), but the one check that actually crosses
  the screen boundary is a real Android device, not a test.
- **F-13, confirmed still open: no test in this project crosses a screen boundary.** I searched for
  any test file that imports/mounts both `PengembalianScreen` and `RentalDetailScreen`
  (`grep -rl "PengembalianScreen" app --include="*.test.*" | xargs grep -l "RentalDetailScreen"`) —
  the only two hits are a manifest file that merely *mentions* both screen names in prose comments,
  and the characterisation suite, which mentions `RentalDetailScreen.test.tsx` only in a comment
  about shared mocking conventions. **Neither actually mounts both screens together or routes a
  value between them.** The specific uncovered path named in the brief — edit the return time in
  `PengembalianScreen` → *Selesaikan Pengembalian* → `RentalDetailScreen` displays it — is proven
  by nothing automated. (⑩'s own bugfix for the *display* half is unit-tested per-screen, which is
  necessary but not the same claim; the *connector round trip* between the two screens remains
  simulated by two independently-mocked `getRental`/`closeRental` returns, never a real
  hand-off.) This is the same gap debt #18 already names; I did not attempt to close it — writing
  a genuine cross-screen integration test was out of this dispatch's scope (durability layer +
  acceptance ACs + visual checklist), and forcing one in under time pressure risks producing a
  false sense of closure on the exact gap that let ⑩'s bug ship undetected for 8 dispatches.
- **`DetailSewaScreen` and `PengembalianScreen` carry known, partially-paid coverage debt (#15, #4)
  — NOT struck.** `PengembalianScreen` gained its first-ever automated coverage this release (the
  characterisation suite plus every file in this dispatch's own AC-1/AC-2/AC-7 tests). `DetailSewaScreen`
  remains at **zero** automated coverage — confirmed by grep (`find app -iname "DetailSewaScreen*.test*"`
  returns nothing) — so its sheet appearance (row C4 on the visual checklist) is verified by the
  device walk alone, and its own local `TextInput`s (8, allow-listed) are untested by anything.
  Recording both as **partially** closed, exactly as the release report already states, so neither
  reads as fully closed in a future pass.
- **AC-6's near-miss blindness** (§2) is a coverage gap in the durability layer itself, not in the
  acceptance criteria — recorded there rather than duplicated here.

---

## 7 · Visual-audit checklist

Written to `docs/reports/v1-0-5-visual-audit.md` (confirmed on disk, §5). Rows required by the
brief, all present: the *Kembali* row as a verbatim task (row A1); both picker Fields, *Kembali*
and `PembayaranSheet`'s *Tanggal* (§ B); `PembayaranSheet` walked from **all four** consumer
screens, including the two out-of-scope ones whose appearance changes anyway (§ C, with `DetailSewaScreen`
named explicitly as the only verification its sheet gets); the three "add" buttons with
`addLineBtn`'s `paddingVertical: spacing.sm` (8) named specifically (row D2); the extra-fee row's
horizontal room at 1.5× (row E1); boxed *Catatan* on all three screens that carry it (§ F); and each
row that overlaps an outstanding v1.0.4 row says which one, by ID (§ G's table). **Not yet walked —
sign-off is blank**, correctly, pending the combined visit with v1.0.4's outstanding rows (OQ-5).
