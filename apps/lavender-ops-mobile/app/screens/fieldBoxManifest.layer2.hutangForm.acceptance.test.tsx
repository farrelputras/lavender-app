// Tester-authored (v1.0.5, dispatch ⑦) — PRD-8 AC-7 layer 2 / AC-3.
// Mounts HutangFormScreen and asserts its two FIELD `<TextInput` tags have a FieldBox ancestor —
// its own Catatan tag (1, HutangFormScreen.tsx) AND `RupiahInput`'s internal tag (1,
// RupiahInput.tsx), consumed for "Jumlah Awal". Layer 1 counts these as two separate manifest
// entries (different source files); mounting the screen renders both in one tree, which is
// exactly what layer 2 is for.
//
// A THIRD TextInput is also in the tree — `SearchField`'s ("Cari nama user...") — which is the
// Control exemption (BR-4), not a Field, and is asserted NOT boxed below (its shape, a pill,
// already declares interactivity; it filters, it does not record).
jest.mock("react-native-safe-area-context", () => ({
  ...jest.requireActual("react-native-safe-area-context"),
  useSafeAreaInsets: jest.fn(),
}))

const mockGetUserSummaries = jest.fn()
jest.mock("@/services/rentals", () => ({
  getUserSummaries: (...args: unknown[]) => mockGetUserSummaries(...args),
  createManualHutang: jest.fn(),
}))

import { StyleSheet } from "react-native"
import { render, waitFor } from "@testing-library/react-native"

import { colors, borderRadius } from "@/theme/tokens"

import { HutangFormScreen } from "./HutangFormScreen"
import { findBorderedAncestor } from "../../test/findBorderedAncestor"
import { mockInsets, ZERO_INSETS } from "../../test/mockSafeAreaInsets"

function renderScreen() {
  return render(
    <HutangFormScreen
      // eslint-disable-next-line @typescript-eslint/no-explicit-any -- minimal nav stub
      navigation={{ goBack: jest.fn(), replace: jest.fn() } as any}
      route={{ params: undefined, key: "k", name: "HutangForm" } as any}
    />,
  )
}

beforeEach(() => {
  mockInsets(ZERO_INSETS)
  mockGetUserSummaries.mockReset().mockResolvedValue([])
})

describe("AC-7 layer 2 / AC-3 — HutangFormScreen: every TextInput (own + RupiahInput's) has a FieldBox ancestor", () => {
  it("renders exactly 3 TextInput tags: SearchField (Control) + RupiahInput (Field) + Catatan (Field)", async () => {
    const utils = renderScreen()
    await waitFor(() => expect(mockGetUserSummaries).toHaveBeenCalled())
    expect(utils.UNSAFE_getAllByType(require("react-native").TextInput)).toHaveLength(3)
  })

  it("Jumlah Awal (RupiahInput) and Catatan are boxed", async () => {
    const utils = renderScreen()
    await waitFor(() => expect(mockGetUserSummaries).toHaveBeenCalled())

    for (const placeholder of ["0", "(opsional)"]) {
      const input = utils.getByPlaceholderText(placeholder)
      const box = findBorderedAncestor(input)
      expect(box).not.toBeNull()
      const flat = StyleSheet.flatten(box!.props.style)
      expect(flat.borderColor).toBe(colors.outline)
      expect(flat.backgroundColor).toBe(colors.surface)
      expect(flat.borderRadius).toBe(borderRadius.default)
      expect(flat.minHeight).toBe(52)
      expect(flat.height).toBeUndefined()
    }
  })

  it("SearchField's own TextInput ('Cari nama user...') is NOT boxed — it is a Control (BR-4), not a Field", async () => {
    const utils = renderScreen()
    await waitFor(() => expect(mockGetUserSummaries).toHaveBeenCalled())
    const search = utils.getByPlaceholderText("Cari nama user...")
    expect(findBorderedAncestor(search)).toBeNull()
  })
})
