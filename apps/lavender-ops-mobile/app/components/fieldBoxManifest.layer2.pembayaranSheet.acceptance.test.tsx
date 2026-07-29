// Tester-authored (v1.0.5, dispatch ⑦) — PRD-8 AC-7 layer 2 (PembayaranSheet, PRD-8 Amendment
// A-2). Mounts PembayaranSheet directly (a component, not a screen — it is a shared component
// consumed by 4 screens, 2 in scope this release) and asserts all 3 rendered `<TextInput` tags —
// Jumlah, the "Lainnya" method description, and Notes — have a FieldBox ancestor.
//
// Does NOT assert the *Tanggal* row here — it is a `TouchableOpacity`, not a `<TextInput`, so
// AC-7 (a TextInput-keyed audit) is blind to it BY CONSTRUCTION (finding F-10). That row is
// separately confirmed boxed by the developer's own PembayaranSheet.test.tsx and is carried on
// the visual checklist as one of exactly two picker-Field rows no automated criterion can catch a
// third of.
import { StyleSheet } from "react-native"
import { fireEvent, render } from "@testing-library/react-native"

import { colors, borderRadius } from "@/theme/tokens"

import PembayaranSheet from "./PembayaranSheet"
import { findBorderedAncestor } from "../../test/findBorderedAncestor"

// eslint-disable-next-line @typescript-eslint/no-explicit-any -- RNTL's own ReactTestInstance
function expectBoxed(node: any) {
  const box = findBorderedAncestor(node)
  expect(box).not.toBeNull()
  const flat = StyleSheet.flatten(box!.props.style)
  expect(flat.borderColor).toBe(colors.outline)
  expect(flat.backgroundColor).toBe(colors.surface)
  expect(flat.borderRadius).toBe(borderRadius.default)
  expect(flat.minHeight).toBe(52)
  expect(flat.height).toBeUndefined()
}

describe("AC-7 layer 2 — PembayaranSheet: every rendered TextInput has a FieldBox ancestor", () => {
  it("Jumlah and Notes (the 2 tags visible by default, method=CASH) are boxed", () => {
    const utils = render(<PembayaranSheet visible onClose={jest.fn()} onSubmit={jest.fn()} />)
    const inputs = utils.UNSAFE_getAllByType(require("react-native").TextInput)
    expect(inputs).toHaveLength(2)
    for (const input of inputs) expectBoxed(input)
  })

  it("all 3 tags — Jumlah, the 'Lainnya' description, and Notes — are boxed once method=LAINNYA is selected", () => {
    const utils = render(<PembayaranSheet visible onClose={jest.fn()} onSubmit={jest.fn()} />)
    fireEvent.press(utils.getByText("Lainnya"))
    const inputs = utils.UNSAFE_getAllByType(require("react-native").TextInput)
    expect(inputs).toHaveLength(3)
    for (const input of inputs) expectBoxed(input)
  })
})
