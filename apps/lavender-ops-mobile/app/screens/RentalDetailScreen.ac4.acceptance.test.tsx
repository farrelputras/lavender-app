// Tester-authored (v1.0.5, dispatch ⑦) — PRD-8 AC-4a / AC-4c (release plan's AC-4 split, PRD-8
// Amendment A-1) + AC-7 layer 2 for this screen's two boxed tags.
//
// AC-4a: no `surfaceContainerLow` (the tint) single-value block remains — *Tujuan* and read-only
// *Catatan* keep rendering, as plain read-only rows.
// AC-4c: `kmEditInput` and `notesInput` DO render in the field box — they are live editable
// Fields under BR-4 today (D-1's sequencing; PRD-6 hasn't shipped yet, so this screen is NOT
// 100% read-only). AC-4b ("nothing on the screen renders in the box") is explicitly OUT of
// v1.0.5 — deferred to the release carrying PRD-6 — and this file does not test for it.
jest.mock("react-native-safe-area-context", () => ({
  ...jest.requireActual("react-native-safe-area-context"),
  useSafeAreaInsets: jest.fn(),
}))

jest.mock("@react-navigation/native", () => ({
  useFocusEffect: (cb: () => void | (() => void)) => {
    // eslint-disable-next-line @typescript-eslint/no-var-requires
    const { useEffect } = require("react")
    // eslint-disable-next-line react-hooks/exhaustive-deps
    useEffect(() => cb(), [])
  },
}))

jest.mock("@/services/auth/useSession", () => ({
  useSession: () => ({ role: "ops", session: null, loading: false }),
}))

const mockGetRental = jest.fn()
const mockGetUserSummary = jest.fn()
const mockGetVehicle = jest.fn()

jest.mock("@/services/rentals", () => ({
  getRental: (...args: unknown[]) => mockGetRental(...args),
  getUserSummary: (...args: unknown[]) => mockGetUserSummary(...args),
  getVehicle: (...args: unknown[]) => mockGetVehicle(...args),
  addPayment: jest.fn(),
  updatePayment: jest.fn(),
  deletePayment: jest.fn(),
  hardDeleteRental: jest.fn(),
  updateRental: jest.fn(),
}))

jest.mock("@/services/photos/capture", () => ({
  choosePhotoSource: jest.fn(),
}))

jest.mock("@/utils/showToast", () => ({
  showToast: jest.fn(),
}))

import { StyleSheet } from "react-native"
import { fireEvent, render, waitFor } from "@testing-library/react-native"

import type { Rental } from "@/services/rentals/types"
import { colors, borderRadius } from "@/theme/tokens"

import { RentalDetailScreen } from "./RentalDetailScreen"
import { findBorderedAncestor } from "../../test/findBorderedAncestor"
import { mockInsets, ZERO_INSETS } from "../../test/mockSafeAreaInsets"

function makeRental(overrides: Partial<Rental> = {}): Rental {
  return {
    id: "r1",
    userId: "u1",
    vehicleId: "v1",
    startAt: new Date("2026-07-01T00:00:00Z"),
    dueAt: new Date("2026-07-02T00:00:00Z"),
    returnedAt: null,
    status: "ACTIVE",
    tarif: 40000,
    addOn: { description: "", amount: 0 },
    discount: 0,
    totalBill: 40000,
    totalPaid: 0,
    payments: [],
    jaminan: { items: ["KTP"] },
    kondisiKeluar: { bensinKotak: 4, km: 1000, photos: [] },
    kondisiKembali: null,
    notes: "catatan lama",
    tujuan: "Kos Barat",
    paketHari: 1,
    paketJam: 0,
    ...overrides,
  } as Rental
}

// eslint-disable-next-line @typescript-eslint/no-explicit-any
const navigation = { reset: jest.fn(), navigate: jest.fn() } as any

async function renderScreen(rental: Rental) {
  mockGetRental.mockResolvedValue(rental)
  const utils = render(
    // eslint-disable-next-line @typescript-eslint/no-explicit-any
    <RentalDetailScreen navigation={navigation} route={{ params: { rentalId: rental.id } } as any} />,
  )
  await waitFor(() => expect(utils.getByText("Detail Rental")).toBeDefined())
  return utils
}

beforeEach(() => {
  mockInsets(ZERO_INSETS)
  mockGetRental.mockReset()
  mockGetUserSummary
    .mockReset()
    .mockResolvedValue({ id: "u1", name: "Budi", nickname: null, phone: "081234567890" })
  mockGetVehicle
    .mockReset()
    .mockResolvedValue({ id: "v1", name: "Vario", plate: "L 1234 AB", category: "MOTOR" })
})

/** First ancestor whose flattened style declares a `backgroundColor` — used only to check AC-4a's
 * negative claim (no `surfaceContainerLow` tint container), never to find a FieldBox. */
// eslint-disable-next-line @typescript-eslint/no-explicit-any
function findBackgroundAncestor(start: any): any {
  let node = start.parent
  while (node) {
    const flat = StyleSheet.flatten(node.props?.style) ?? {}
    if (flat.backgroundColor !== undefined) return node
    node = node.parent
  }
  return null
}

describe("AC-4a — no surfaceContainerLow single-value block remains for Tujuan / read-only Catatan", () => {
  it("Tujuan's value sits in a plain (surfaceContainerLowest) container, never the tint", async () => {
    const rental = makeRental({ tujuan: "Kos Barat" })
    const { getByText } = await renderScreen(rental)
    const valueNode = getByText("Kos Barat")
    const container = findBackgroundAncestor(valueNode)
    expect(container).not.toBeNull()
    const flat = StyleSheet.flatten(container.props.style)
    expect(flat.backgroundColor).not.toBe(colors.surfaceContainerLow)
    expect(flat.backgroundColor).toBe(colors.surfaceContainerLowest)
  })

  it("read-only Catatan's value sits in a plain container, never the tint", async () => {
    const rental = makeRental({ notes: "catatan lama" })
    const { getByText } = await renderScreen(rental)
    const valueNode = getByText("catatan lama")
    const container = findBackgroundAncestor(valueNode)
    expect(container).not.toBeNull()
    const flat = StyleSheet.flatten(container.props.style)
    expect(flat.backgroundColor).not.toBe(colors.surfaceContainerLow)
    expect(flat.backgroundColor).toBe(colors.surfaceContainerLowest)
  })

  it("neither Tujuan nor read-only Catatan's value carries a FieldBox-shaped (bordered) ancestor either", async () => {
    const rental = makeRental({ tujuan: "Kos Barat", notes: "catatan lama" })
    const { getByText } = await renderScreen(rental)
    expect(findBorderedAncestor(getByText("Kos Barat"))).toBeNull()
    expect(findBorderedAncestor(getByText("catatan lama"))).toBeNull()
  })
})

describe("AC-4c — kmEditInput and notesInput DO render in the field box (transitional; AC-4b is deferred to PRD-6's release)", () => {
  it("kmEditInput (testID=kondisi-km-input) is boxed once Kondisi Keluar edit mode is entered", async () => {
    const rental = makeRental()
    const { getByTestId } = await renderScreen(rental)
    fireEvent.press(getByTestId("kondisi-edit-btn"))
    const input = getByTestId("kondisi-km-input")
    const box = findBorderedAncestor(input)
    expect(box).not.toBeNull()
    const flat = StyleSheet.flatten(box!.props.style)
    expect(flat.borderColor).toBe(colors.outline)
    expect(flat.backgroundColor).toBe(colors.surface)
    expect(flat.borderRadius).toBe(borderRadius.default)
    expect(flat.minHeight).toBe(52)
    expect(flat.height).toBeUndefined()
  })

  it("notesInput (testID=notes-input) is boxed once Catatan edit mode is entered", async () => {
    const rental = makeRental()
    const { getByTestId } = await renderScreen(rental)
    fireEvent.press(getByTestId("notes-edit-btn"))
    const input = getByTestId("notes-input")
    const box = findBorderedAncestor(input)
    expect(box).not.toBeNull()
    const flat = StyleSheet.flatten(box!.props.style)
    expect(flat.borderColor).toBe(colors.outline)
    expect(flat.backgroundColor).toBe(colors.surface)
    expect(flat.borderRadius).toBe(borderRadius.default)
    expect(flat.minHeight).toBe(52)
    expect(flat.height).toBeUndefined()
  })

  it("both tags render together — and match layer 1's manifest count (2) — when both edit modes are active simultaneously", async () => {
    const rental = makeRental()
    const { getByTestId } = await renderScreen(rental)
    fireEvent.press(getByTestId("kondisi-edit-btn"))
    fireEvent.press(getByTestId("notes-edit-btn"))

    const kmBox = findBorderedAncestor(getByTestId("kondisi-km-input"))
    const notesBox = findBorderedAncestor(getByTestId("notes-input"))
    expect(kmBox).not.toBeNull()
    expect(notesBox).not.toBeNull()
  })
})
