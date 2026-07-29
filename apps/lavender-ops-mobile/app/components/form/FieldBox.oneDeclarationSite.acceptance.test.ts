// Tester-authored (v1.0.5, dispatch ⑦) — PRD-8 AC-6/BR-6 durability layer. Modeled on
// `app/components/AppText.clampAudit.acceptance.test.ts` (the project's precedent for an
// app-wide source audit): reads the real source tree as text rather than rendering a component,
// so it holds even on screens with zero render coverage (PRD-8's own verification note).
//
// BR-6: "the field box is defined ONCE, in app/components/form/, and consumed everywhere. No
// screen re-declares the border-colour / fill / radius / minHeight set." AC-6: "A source audit
// proves the field-box style set ... is declared in exactly one file under app/ ... it must fail
// if a second declaration appears."
//
// ⚠️ Mutation-verified by hand (not committed as a permanent red test — see the dispatch report):
//   1. An EXACT duplicate of FieldBox's style block, pasted into a second file, turns this test
//      RED (catches the duplicate BR-6 forbids).
//   2. A NEAR-MISS duplicate — same shape (border + fill + radius + a height-ish key) but every
//      token different, mirroring finding F-12's real `PembayaranSheet.dateRow` (surface
//      Container-Lowest / outlineVariant / radius 8 / fixed height: 56) — does NOT turn this test
//      red. That is a real, load-bearing gap in this audit's reach, reported plainly in the
//      dispatch report rather than papered over with a looser regex (a looser, "any bordered/
//      filled/rounded/sized block" match was tried by hand first and immediately false-positived
//      on legitimate Controls already in this codebase — `stepperBtn`, `methodChip`,
//      `jaminanChip` — which are bordered, filled, rounded AND fixed-height by design, and are
//      not field boxes at all under BR-4). An exact-token audit is the only version of this test
//      that doesn't also fail the app's legitimate Controls.
import { readFileSync } from "node:fs"
import { join } from "node:path"

import { listAppSourceFiles } from "../../../test/listAppSourceFiles"

const APP_DIR = join(__dirname, "..", "..") // app/

// The exact field-box style set FieldBox.tsx:52-61 declares together (D-1's fill, BR-3's
// corrected border token, BR-6's radius, BR-8's minHeight). Each pattern is anchored so it does
// NOT match BR-3's own retired neighbour — `\b` after `outline`/`surface` already fails to match
// across "outlineVariant"/"surfaceVariant"/"surfaceContainer*" (both sides of the boundary are
// word characters there, so no `\b` exists), which is exactly the distinction BR-3 draws.
const BORDER = /borderColor:\s*colors\.outline\b/
const FILL = /backgroundColor:\s*colors\.surface\b/
const RADIUS = /borderRadius:\s*borderRadius\.default\b/
const MIN_HEIGHT = /minHeight:\s*52\b/

function matchPositions(pattern: RegExp, text: string): number[] {
  const re = new RegExp(pattern.source, "g")
  const positions: number[] = []
  let m: RegExpExecArray | null
  while ((m = re.exec(text))) positions.push(m.index)
  return positions
}

// A proximity window, not a brace-parser: a first attempt extracted only `key: { ... }` object
// LITERAL properties (the shape every real `StyleSheet.create` block uses) — that version was
// mutation-verified against an exact duplicate declared the SAME way and correctly went red, but
// was blind to a duplicate declared as a bare `const x = { ...four tokens... }` (no colon before
// the brace), because that is a different syntactic shape carrying the identical risk BR-6
// forbids. A window-based proximity check catches both shapes identically, since it does not care
// how the four tokens are packaged — only that they co-occur. 400 characters comfortably spans
// FieldBox's own 9-line style object (its border/fill/radius/minHeight sit within ~160 chars of
// each other) with wide margin, and does not fire on any of the app's real, unrelated style
// blocks (verified against the current source tree below).
const WINDOW = 400

function declaresFieldBoxSet(text: string): boolean {
  const borders = matchPositions(BORDER, text)
  const fills = matchPositions(FILL, text)
  const radii = matchPositions(RADIUS, text)
  const heights = matchPositions(MIN_HEIGHT, text)
  const within = (target: number, candidates: number[]) =>
    candidates.some((c) => Math.abs(c - target) <= WINDOW)
  return borders.some((b) => within(b, fills) && within(b, radii) && within(b, heights))
}

describe("FieldBox's style set — exactly one declaration site app-wide (PRD-8 AC-6/BR-6)", () => {
  it("the {border: outline, fill: surface, radius: default, minHeight: 52} combination co-occurs in exactly one file: FieldBox.tsx", () => {
    const files = listAppSourceFiles(APP_DIR)
    const sites: string[] = []
    for (const file of files) {
      if (/\.test\.[jt]sx?$/.test(file)) continue
      const text = readFileSync(file, "utf8")
      if (declaresFieldBoxSet(text)) sites.push(file)
    }
    expect(sites).toEqual([join(__dirname, "FieldBox.tsx")])
  })

  // Deliberately NOT asserted: "no file other than FieldBox.tsx ever writes
  // `borderColor: colors.outline`". That was tried and immediately false-positived on legitimate,
  // unrelated uses of the SAME border token for non-field-box shapes — `BerandaScreen.tsx`'s
  // `actionBtnOutlined` (an outlined action button) and `PilihKendaraanScreen.tsx`'s `chip`
  // (a status chip) both draw a 1px `colors.outline` border with no fill/radius/minHeight anywhere
  // near it. BR-6 forbids redeclaring the field-box's SET of four tokens together, not any single
  // token in isolation, and asserting the latter would fail the release on two components that
  // have nothing to do with PRD-8.
})
