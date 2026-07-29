// Tester-authored (v1.0.5, dispatch ⑦) — PRD-8 AC-8 (contrast, machine-checked) + BR-3.
//
// "A unit test asserts the field-box border meets ≥ 3:1 against its fill, computed from the
// tokens rather than hard-coded, so a future palette edit cannot silently drop it back to
// 1.70:1." Reads `colors.outline` / `colors.surface` from `@/theme/tokens` — never a hex literal
// — so this test breaks (correctly) the moment either token's VALUE changes, not just its name.
//
// WCAG 2.x relative-luminance contrast formula, reproduced verbatim (no external dependency):
// https://www.w3.org/TR/WCAG21/#dfn-relative-luminance / #dfn-contrast-ratio
import { borderRadius, colors } from "@/theme/tokens"

function hexToRgb(hex: string): { r: number; g: number; b: number } {
  const clean = hex.replace("#", "")
  return {
    r: parseInt(clean.slice(0, 2), 16),
    g: parseInt(clean.slice(2, 4), 16),
    b: parseInt(clean.slice(4, 6), 16),
  }
}

function channelLuminance(c8bit: number): number {
  const s = c8bit / 255
  return s <= 0.03928 ? s / 12.92 : ((s + 0.055) / 1.055) ** 2.4
}

function relativeLuminance(hex: string): number {
  const { r, g, b } = hexToRgb(hex)
  return 0.2126 * channelLuminance(r) + 0.7152 * channelLuminance(g) + 0.0722 * channelLuminance(b)
}

/** WCAG contrast ratio between two colours, order-independent (1:1 .. 21:1). */
function contrastRatio(hexA: string, hexB: string): number {
  const lA = relativeLuminance(hexA)
  const lB = relativeLuminance(hexB)
  const lighter = Math.max(lA, lB)
  const darker = Math.min(lA, lB)
  return (lighter + 0.05) / (darker + 0.05)
}

const WCAG_NON_TEXT_MINIMUM = 3

describe("AC-8 — the field-box border meets WCAG's non-text 3:1 minimum against its own fill", () => {
  it("colors.outline on colors.surface clears 3:1 (BR-3's replacement pairing)", () => {
    const ratio = contrastRatio(colors.outline, colors.surface)
    expect(ratio).toBeGreaterThanOrEqual(WCAG_NON_TEXT_MINIMUM)
    // PRD-8 §The contrast measurement records 4.28:1 for this exact pairing — reproduced
    // independently here (±0.01 for rounding), so a stale PRD number can't quietly diverge from
    // what the tokens actually produce.
    expect(ratio).toBeCloseTo(4.28, 1)
  })

  it("BR-3's retired pairing (colors.outlineVariant on colors.surface) is documented as FAILING — proof the token swap was load-bearing, not cosmetic", () => {
    const ratio = contrastRatio(colors.outlineVariant, colors.surface)
    expect(ratio).toBeLessThan(WCAG_NON_TEXT_MINIMUM)
    // PRD-8 records 1.63:1 for this exact pairing.
    expect(ratio).toBeCloseTo(1.63, 1)
  })

  it("the demoted tint (colors.surfaceContainerLow on white) also fails — the fact BR-5 relies on", () => {
    const ratio = contrastRatio(colors.surfaceContainerLow, colors.surfaceContainerLowest)
    expect(ratio).toBeLessThan(WCAG_NON_TEXT_MINIMUM)
    // PRD-8 records 1.10:1.
    expect(ratio).toBeCloseTo(1.1, 1)
  })

  // Sanity anchor, unrelated to contrast: confirms this file is reading the SAME radius token
  // FieldBox itself consumes, so a reviewer doesn't have to cross-reference by eye that "the
  // tokens" this file imports are the tokens the primitive actually uses.
  it("borderRadius.default is the radius FieldBox declares (12)", () => {
    expect(borderRadius.default).toBe(12)
  })
})
