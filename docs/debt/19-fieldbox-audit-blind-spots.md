# The field-box durability audits have three named blind spots


- **Status:** open — the audits **pass and are non-vacuous** (each mutation-verified in v1.0.5 dispatch
  ⑦); these are the gaps *around* what they assert, not defects in them.
- **First found:** v1.0.5 (F-10, F-15 during execution; the near-miss gap proven by ⑦, 2026-07-29).
- **Severity:** medium — each one lets a *future* convention violation ship unnoticed. None is a defect today.

PRD-8's whole proposition is that a box means "you can change this". AC-6/AC-7/AC-8 exist to keep that
true after everyone has forgotten why. All three pass. Three things they cannot see:

### a) AC-6 is blind to a **near-miss** duplicate `[proven by mutation]`

AC-6 is worded as *"the field-box style set (border colour + fill + radius + `minHeight`) is declared in
**exactly one** file"* — an **exact-token** audit, which is what it says and what it does. A style that
reads as a field box to the eye but matches on **no literal value** sails straight past.

**This is not hypothetical.** F-12 was a real rogue second field-box style — `PembayaranSheet`'s `dateRow`
— differing from `FieldBox` on *every* value: `surfaceContainerLowest` not `surface`, `outlineVariant`
not `outline`, radius **8** not 12, fixed `height: 56` not a `minHeight`. It was found by **Farrel on a
device**, not by any audit, and closed by dispatch ⑨.

> ⚠️ **A token-agnostic structural detector was tried and rejected, with evidence.** ⑦ built one
> (bordered + filled + rounded + fixed-height) and it immediately **false-positived on legitimate
> Controls already in the app** — `stepperBtn` and `methodChip`, both genuinely bordered/filled/rounded,
> neither a field box. **The root cause is that nothing machine-readable distinguishes a Field from a
> Control.** Today the only difference is the token choice itself (`outline` + radius 12 for Fields,
> `outlineVariant` + radius 10 for Controls, per BR-3/D-9), which is exactly what the detector would
> have to already know. **Any fix here is a product-code change introducing that distinction — not a
> test tweak.** Do not attempt it inside a release whose review surface is elsewhere.

### b) AC-7 is blind to date/time-picker Fields **by construction** (F-10)

AC-7 enumerates `<TextInput` tags. A picker Field renders no `TextInput` at all, so **no automated
criterion can catch a third one** being added unboxed. The two that exist (*Kembali*, and
`PembayaranSheet`'s *Tanggal*) are covered only by named rows on the v1.0.5 visual checklist.

### c) Height-based ancestor walks silently match the **wrong** node (F-15)

The project's `minHeight`-keyed ancestor-walk helper stops at the field's *own* inner style when that
style declares its own `minHeight` — `notesInput` sits below `FieldBox`'s `minHeight: 52`, so the walk
never reaches the box.

> 🔴 **It fails by finding *something* rather than by finding nothing — the dangerous kind.** The test
> goes green and proves nothing, and a green run cannot tell the author. Dispatch ⑨ hit it and worked
> around it with a `borderColor` predicate; ⑦'s layer-2 audit uses the same approach in
> `test/findBorderedAncestor.ts`. **Any future ancestor assertion keyed on height or `minHeight` is
> suspect and must be mutation-tested against removal of the box.**
