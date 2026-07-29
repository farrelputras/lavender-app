// Tester-authored (v1.0.5, dispatch ⑦) — PRD-8 AC-7 layer 2 / AC-3.
// Mounts UserFormScreen and asserts all 6 rendered `<TextInput` tags (Nama Lengkap, Panggilan,
// No. HP, Alamat, Kontak Darurat, Catatan) have a FieldBox ancestor — no bare treatment-#8 input
// remains. Uses the border-colour ancestor walk (F-15 — see test/findBorderedAncestor.ts), not
// the height/minHeight one.
jest.mock("react-native-safe-area-context", () => ({
  ...jest.requireActual("react-native-safe-area-context"),
  useSafeAreaInsets: jest.fn(),
}))

jest.mock("@/services/rentals", () => ({
  createUser: jest.fn(),
  getUser: jest.fn(),
  updateUser: jest.fn(),
}))

jest.mock("@/services/photos/capture", () => ({
  choosePhotoSource: jest.fn(),
}))

import { StyleSheet } from "react-native"
import { render } from "@testing-library/react-native"

import { colors, borderRadius } from "@/theme/tokens"

import { UserFormScreen } from "./UserFormScreen"
import { findBorderedAncestor } from "../../test/findBorderedAncestor"
import { mockInsets, ZERO_INSETS } from "../../test/mockSafeAreaInsets"

function renderScreen() {
  return render(
    <UserFormScreen
      // eslint-disable-next-line @typescript-eslint/no-explicit-any -- minimal nav stub
      navigation={{ goBack: jest.fn(), replace: jest.fn(), navigate: jest.fn() } as any}
      route={{ params: { mode: "create" }, key: "k", name: "UserForm" } as any}
    />,
  )
}

beforeEach(() => {
  mockInsets(ZERO_INSETS)
})

describe("AC-7 layer 2 / AC-3 — UserFormScreen: every TextInput has a FieldBox ancestor", () => {
  it("all 6 tags are boxed", () => {
    const utils = renderScreen()
    const inputs = utils.UNSAFE_getAllByType(require("react-native").TextInput)
    expect(inputs).toHaveLength(6)
    for (const input of inputs) {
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

  it("no bare (treatment-#8) input remains — every field label is followed by a boxed input, not a plain one", () => {
    const utils = renderScreen()
    for (const placeholder of [
      "Masukkan nama lengkap",
      "Masukkan nama panggilan",
      "Contoh: 08123456789",
      "Masukkan alamat lengkap",
      "Nama / No. HP",
      "Tambahkan catatan jika ada",
    ]) {
      const input = utils.getByPlaceholderText(placeholder)
      expect(findBorderedAncestor(input)).not.toBeNull()
    }
  })
})
