# Two parallel theme systems — `theme/tokens.ts` vs `theme/typography.ts`


- **Status:** open — **explicitly logged out of v1.0.4** (discovery finding F-3). Resolving "which theme
  system is canonical" inside a P0 layout fix is debt #4's mistake wearing new clothes.
- **First found:** v1.0.4 discovery pass, 2026-07-22
- **Severity:** low — no defect and no money surface. This is a *decision that has never been made*.

`theme/tokens.ts` (what the screens import) and `theme/typography.ts` (the Ignite side) each define
**the same 8-entry M3 type scale, with the same numbers**, independently. Neither is wrong. But there is
no canonical lane, so every future "change type in one place" has two places it could land — and nothing
keeps the two in agreement.

Related, from the same pass (**F-4**): text *sizing* is actually well disciplined — only **1 of 88**
inline styles sets `fontSize` (`PilihKendaraanScreen.tsx:67`). What is undisciplined is the **import
path**: three screens hand-inline `fontFamily` + `fontSize: 40` instead of spreading
`textStyles.displayLg` (`HutangScreen.tsx:158`, `UserScreen.tsx:235`, `RentalScreen.tsx:182`).

**Fix shape:** pick one canonical scale, re-point the other at it, in a dedicated pass.
