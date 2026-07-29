# v1.0.5 — Visual audit checklist

**Authored by:** `tester` (⑦), 2026-07-29 · **Release report:** `docs/reports/v1-0-5.md` ·
**Requirements:** `docs/prd/PRD-8-editable-vs-readonly.md` (as amended by
`docs/releases/v1-0-5.md`'s AC-4 split) · **Walked by:** *(not yet — outstanding, see § Sign-off)*

> **Why this document is the release's main artifact, same as v1.0.4's.** Jest can prove a `FieldBox`
> ancestor exists in the render tree; it cannot prove a border **reads as a signal** on a real screen, in
> daylight, at arm's length, to a 50-year-old primary user. AC-12 (Mom's sign-off) and the fixed-height/
> `minHeight` growth claims (AC-2, AC-10) are both device-only by construction. **A vague row is how a
> six-file audit silently becomes a two-file audit** — every row below names a specific control, label, or
> row on purpose, never "check the screen looks right."

**Setup:** walk every row twice — once at **default text scale**, once at **`fontScale` 1.5** (the app's
own clamp ceiling; Mom's own device measures ≈1.4, so 1.5 is the worst case worth walking, not a
hypothetical one). Where a row is marked "default scale only" or "1.5× only," walk it once, at that
scale.

**Six files are in scope** — the ones this release actually touched: `PengembalianScreen`,
`UserFormScreen`, `HutangFormScreen`, `RentalDetailScreen` (strip + 2 boxes), `UserDetailScreen`
(audit only), and `PembayaranSheet` (a shared component, opened from four screens — two of them,
`HutangDetailScreen` and `DetailSewaScreen`, are themselves out of scope for everything EXCEPT this row set;
see § C).

---

## A · The purest test of PRD-8's premise — a TASK, not a look

| # | Screen | Task | Pass condition |
|---|---|---|---|
| **A1** 🔴 | **`PengembalianScreen`**, *Kembali* row (Waktu Sewa card) | **"Ask Mom to change the return time without showing her how."** Hand her the phone already on this screen. Say only: *"Can you change this?"* Do not point, do not mention tapping, do not mention the box. | She taps the boxed row (there is nothing else on it to tap — the inline "Edit" control was removed 2026-07-26, ruled intentional: *"clicking the fieldbox already give interaction on editing"*) and the picker opens. **If she hesitates, looks for a button, or asks "how?", that is a FAIL of PRD-8's central premise on the exact row it is riskiest on** — this row also carries debt #16 (a confident-wrong default with no other in-app correction path), so a box that doesn't read as "changeable" here is the worst possible place for that to be true. |

> **Why phrased this way, verbatim.** After the inline Edit control's removal, **the box is the ONLY
> signal on this row that the value can be corrected** — every other boxed Field in the app also carries a
> caret, a placeholder, or a keyboard; this one holds a formatted date inside a border and nothing else.
> "Confirm the box is visible" tests the checklist author's eyesight. "Can she act on it, unprompted"
> tests PRD-8 itself.

## B · The two picker Fields — AC-7 is blind to these BY CONSTRUCTION (F-10)

AC-7's source audit matches `<TextInput` tags. A date/time picker row is a `TouchableOpacity`, not a
`TextInput` — it is a **Field under BR-4** (a recorded value Mom picks) that **no automated criterion in
this release can see**. Exactly two exist app-wide. **These two rows are the only net that catches a
third one going forward** — there is no test that will.

| # | Screen | Row | What to check |
|---|---|---|---|
| **B1** | `PengembalianScreen` | *Kembali* (same row as A1) | Reads as boxed/changeable at **both** scales; at 1.5× the date/time text does not crowd or touch the border. |
| **B2** | `PembayaranSheet` → *Tanggal* | Opened from `RentalDetailScreen` **and** `PengembalianScreen` (in-scope consumers) | Same: boxed, reads as changeable, and at 1.5× the date text + calendar icon do not collide or spill past the box. |

## C · `PembayaranSheet` — ALL FOUR consumer screens, including the two out-of-scope ones

`PembayaranSheet` is a **shared component**. Boxing its three Fields changes appearance on **all four**
screens that open it — including `HutangDetailScreen` and `DetailSewaScreen`, whose own **source changed
by zero lines** (debt #4's fence stands; only the shared component they import changed). **An
out-of-scope screen whose look changes is exactly the row a checklist author skips** — named here so it
isn't.

| # | Consumer | In PRD-8 scope? | What to check |
|---|---|---|---|
| **C1** | `RentalDetailScreen` → "Tambah Pembayaran" | ✅ in scope | *Jumlah*, *Tanggal*, *Catatan* all boxed; sheet opens and submits normally. |
| **C2** | `PengembalianScreen` → "Tambah Pembayaran" | ✅ in scope | Same three fields, same check. |
| **C3** | `HutangDetailScreen` → its payment entry point | ❌ out of scope (D-7) — **appearance changes anyway** | Same sheet, same three fields — confirm it looks and behaves identically to C1/C2. This is the only verification this screen's sheet usage gets this release (debt #15 stays open for `HutangDetailScreen` itself). |
| **C4** | `DetailSewaScreen` → its payment entry point | ❌ out of scope (D-6, fenced tariff screen) — **appearance changes anyway** | Same check. `DetailSewaScreen` has **zero automated coverage** (debt #15, only partially closed this release) — this walk is the ONLY verification its sheet appearance gets, full stop. |
| **C5** 🔴 | All four, **at `fontScale` 1.5 specifically** | — | ***Tanggal* must GROW, not clip.** It used to be a fixed `height: 56` (finding F-12, the rogue `dateRow` style — wrong border token, wrong radius, fixed height) and is now a `minHeight` box. Confirm the row visibly gets taller at 1.5× rather than the date text crowding or overflowing a fixed-size pill. |

## D · The three "add" buttons — one named by number, not by vibe

| # | Screen | Button(s) | What to check |
|---|---|---|---|
| **D1** | `PengembalianScreen` | *Tambah Biaya*, *Diskon*, *Tambah Pembayaran* | All three now match at `minHeight: 48` (Farrel's ruling — align them, corrected to a real 48dp floor rather than propagating the old fixed `height: 44`). At 1.5× none clips its label; all three read as siblings, not as "two pills + one bare row." |
| **D2** 🔴 | `PengembalianScreen`, *Tambah Biaya* / *Diskon* specifically | `addLineBtn`'s `paddingVertical: spacing.sm` (**8px**) | **Named explicitly, not closed silently.** This is a defensible-but-arbitrary number sitting on the exact axis v1.0.4 spent an entire release fixing (text touching a border at large `fontScale`) — dispatch ⑨ flagged its own choice rather than picking a number and moving on. At 1.5×, confirm the label text has visible clearance from the button's top/bottom border, not just technically inside `minHeight: 48`. If it looks tight, that is a legitimate follow-up, not a release blocker on its own — but it must be SEEN, not assumed safe because `minHeight` exists. |
| **D3** | Same three buttons | Distinguishable-from-`FieldBox` check | *Tambah Biaya*/*Diskon* keep `outlineVariant` + radius 10 (deliberately NOT `FieldBox`'s `outline` + radius 12) — confirm by eye that these buttons do **not** look like editable Fields. This is a Control/Field visual-language check, not a sizing one. |

## E · The extra-fee row — AC-10, horizontal room at 1.5×

| # | Screen | Row | What to check |
|---|---|---|---|
| **E1** 🔴 | `PengembalianScreen`, an added extra-fee row (press *Tambah Biaya* first) | Description box (`flex: 1`) + amount box (`minWidth: 140`) + trash icon, **all on one line** | At 1.5× specifically: two ≥52pt boxes plus a trash icon competing for width on a single row. Confirm the row does not visually break (icon pushed off-screen, boxes overlapping, text unreadable) — flagged by the `rental-math-reviewer` pass as the one AC-10 question that is a device question, not a source question. |

## F · Boxed *Catatan* — multiline growth, three screens

| # | Screen | Field | What to check |
|---|---|---|---|
| **F1** | `PengembalianScreen` → Catatan | `minHeight: 96` inner + box's own 52 floor | Type a genuinely long note (4+ lines) at 1.5×. The box **grows** to hold it — text never crowds or crosses the border, never gets clipped. |
| **F2** | `RentalDetailScreen` → Catatan Rental (tap "Edit" to reach `notesInput`) | `minHeight: 80` inner | Same check. |
| **F3** | `PembayaranSheet` → Catatan (all four consumers per § C) | `minHeight: 80` inner | Same check, from at least one in-scope consumer (`RentalDetailScreen` or `PengembalianScreen`). |

## G · Per-screen general pass — every touched file, both scales

| # | Screen | Specific thing | Overlaps v1.0.4 row |
|---|---|---|---|
| **G1** | `PengembalianScreen` | Every Field box (Tujuan, Harga bensin/kotak, KM Kembali, Subtotal Sewa) reads as changeable; every read-only row (Mulai, Durasi, Total Tagihan, Sudah dibayar, Sisa, both "Saat keluar: …" captions) reads as plain, not tappable. | **B3** (payment-summary row separation), **C3** (`Selesaikan & Buat Hutang` label), **F2** (keyboard/bottom-bar behavior) — same screen, different claims; one walk can close all four. |
| **G2** | `UserFormScreen` | All 6 fields (Nama Lengkap, Panggilan, No. HP, Alamat, Kontak Darurat, Catatan) boxed; no bare treatment-#8 input remains anywhere. | — |
| **G3** | `HutangFormScreen` | *Jumlah Awal* (`RupiahInput`, now consuming `FieldBox`) and *Catatan* boxed; the `SearchField` above them stays a pill, unboxed (Control, not a Field — confirm it does NOT look like a Field). | **I6** (Rp input row inside `FieldCard`), **J2** (Rp input grows-to-fit) |
| **G4** | `RentalDetailScreen` | *Tujuan* and read-only *Catatan* are now **plain rows** (AC-4a — the tint is gone; confirm the VALUE still reads clearly, just without the blue tint). `kmEditInput`/`notesInput` boxed once their Edit buttons are pressed (AC-4c). | **B4** (payment-summary row), **D1** (wrap alignment at XL), **I8** (pinned bottom bars) |
| **G5** | `UserDetailScreen` | Confirm the audit's claim by eye: literally nothing on this screen looks boxed — every value (Alamat, Kontak Darurat, Catatan, PDDikti fields) is a plain label/value pair. | **C5** (three action buttons), **I7** (stat cards / photo row) |
| **G6** | `PembayaranSheet` | See § C for the four-consumer breakdown. | — |

---

## Sign-off

**Not yet walked.** Per OQ-5's resolution, this walk rides the **combined visit** with v1.0.4's still-
outstanding PRD-4/PRD-5 AC-8 rows — one visit to Mom, **two separately-recorded verdicts**. Record here,
when it happens:

- **Walker:** _______________
- **Date:** _______________
- **Her words (unprompted, for row A1 especially):** _______________
- **Per-row pass/fail table**, filled at the walk.

**AC-12 is PENDING until this happens — not passed, not assumed.** See the dispatch report's coverage-gaps
section for why no test can substitute for it.
