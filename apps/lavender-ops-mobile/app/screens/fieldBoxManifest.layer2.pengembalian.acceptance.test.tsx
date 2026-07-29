// Tester-authored (v1.0.5, dispatch ⑦) — PRD-8 AC-7, LAYER 2 of 2 (RG-5's two-layer design).
// Render audit: mounts PengembalianScreen and asserts EVERY rendered `<TextInput` has a
// `FieldBox` ancestor. Layer 1 (fieldBoxManifest.layer1.acceptance.test.ts) proves the manifest
// of tags; this proves NESTING — a screen could pass layer 1 (right tag count) while still
// rendering one of those tags outside its FieldBox, and layer 1 cannot see that.
//
// 🔴 Deliberately uses `test/findBorderedAncestor.ts` (border-colour based), NOT
// `test/findStyledAncestor.ts` (height/minHeight based) — see F-15 in that file's header comment.
// `notesInput` on THIS screen has its own `minHeight: 96`, exactly the shape F-15 warns about.

jest.mock("react-native-safe-area-context", () => ({
  ...jest.requireActual("react-native-safe-area-context"),
  useSafeAreaInsets: jest.fn(),
}))

// jest-expo's default preset resolves Platform.select to iOS always (debt #11) —
// PengembalianScreen reads useBottomBarPadding()/useBottomSpace(), both Platform.select-driven.
jest.mock("react-native/Libraries/Utilities/Platform.ios", () => ({
  __esModule: true,
  default: {
    OS: "android",
    select: (spec: Record<string, unknown>) => spec.android ?? spec.default,
  },
}))

import { StyleSheet } from "react-native"
import { fireEvent, render, waitFor } from "@testing-library/react-native"

import type { Rental, UserSummary, Vehicle } from "@/services/rentals/types"
import { colors, borderRadius } from "@/theme/tokens"

import { PengembalianScreen } from "./PengembalianScreen"
import { findBorderedAncestor } from "../../test/findBorderedAncestor"
import { mockInsets, ZERO_INSETS } from "../../test/mockSafeAreaInsets"

const mockGetRental = jest.fn()
const mockGetUserSummary = jest.fn()
const mockGetVehicle = jest.fn()

jest.mock("@/services/rentals", () => ({
  getRental: (...args: unknown[]) => mockGetRental(...args),
  getUserSummary: (...args: unknown[]) => mockGetUserSummary(...args),
  getVehicle: (...args: unknown[]) => mockGetVehicle(...args),
  closeRental: jest.fn(),
  updatePayment: jest.fn(),
  deletePayment: jest.fn(),
}))

jest.mock("@/services/photos/capture", () => ({
  choosePhotoSource: jest.fn(),
}))

jest.mock("@/utils/showToast", () => ({
  showToast: jest.fn(),
}))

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
    totalBill: 999999,
    totalPaid: 0,
    payments: [],
    jaminan: { items: ["KTP"] },
    kondisiKeluar: { bensinKotak: 6, km: 1000, photos: [] },
    kondisiKembali: null,
    notes: "",
    tujuan: "Kos Barat",
    paketHari: 1,
    paketJam: 0,
    ...overrides,
  } as Rental
}

function makeUserSummary(): UserSummary {
  return {
    id: "u1",
    name: "Budi",
    nickname: null,
    phone: "081234567890",
    isMahasiswa: false,
    isVerified: false,
    verificationStatus: "BELUM_DIVERIFIKASI",
    namaPddikti: null,
    tahunMasuk: null,
    universitas: null,
    prodi: null,
    activeRentalsCount: 1,
    debtAmount: 0,
    profilPhoto: null,
  }
}

function makeVehicle(): Vehicle {
  return {
    id: "v1",
    name: "Vario",
    plate: "L 1234 AB",
    category: "MOTOR",
    rate6h: 20000,
    rate12h: 30000,
    rate24h: 45000,
    available: false,
    gps: null,
    imei: null,
  }
}

// eslint-disable-next-line @typescript-eslint/no-explicit-any -- test double
const navigation = { navigate: jest.fn(), goBack: jest.fn(), replace: jest.fn() } as any

beforeEach(() => {
  mockInsets(ZERO_INSETS)
  mockGetRental.mockReset().mockResolvedValue(makeRental())
  mockGetUserSummary.mockReset().mockResolvedValue(makeUserSummary())
  mockGetVehicle.mockReset().mockResolvedValue(makeVehicle())
})

function allTextInputs(utils: ReturnType<typeof render>) {
  return utils.UNSAFE_getAllByType(require("react-native").TextInput)
}

function expectBoxed(node: ReturnType<typeof allTextInputs>[number]) {
  const box = findBorderedAncestor(node)
  expect(box).not.toBeNull()
  const flat = StyleSheet.flatten(box!.props.style)
  expect(flat.borderColor).toBe(colors.outline)
  expect(flat.backgroundColor).toBe(colors.surface)
  expect(flat.borderRadius).toBe(borderRadius.default)
  expect(flat.minHeight).toBe(52)
  expect(flat.height).toBeUndefined()
}

describe("AC-7 layer 2 — PengembalianScreen: every rendered TextInput has a FieldBox ancestor", () => {
  it("all 8 tags — Tujuan, Harga bensin, KM, Subtotal, one extra-fee desc+amount, Diskon, Catatan — are boxed", async () => {
    const utils = render(
      <PengembalianScreen
        navigation={navigation}
        // eslint-disable-next-line @typescript-eslint/no-explicit-any
        route={{ params: { rentalId: "r1" } } as any}
      />,
    )
    await waitFor(() => expect(utils.getByText("Proses Pengembalian")).toBeDefined())

    // Reveal the two conditionally-rendered rows (extra fee + Diskon) so all 8 manifest tags are
    // in the tree at once — matching layer 1's PengembalianScreen count exactly.
    fireEvent.press(utils.getByText("Tambah Biaya"))
    fireEvent.press(utils.getByText("Diskon"))

    const inputs = allTextInputs(utils)
    expect(inputs).toHaveLength(8)
    for (const input of inputs) expectBoxed(input)
  })

  it("AC-1 negative half, restated for layer 2's own confidence: the plain read-only rows carry NO FieldBox-shaped ancestor", async () => {
    const utils = render(
      <PengembalianScreen
        navigation={navigation}
        // eslint-disable-next-line @typescript-eslint/no-explicit-any
        route={{ params: { rentalId: "r1" } } as any}
      />,
    )
    await waitFor(() => expect(utils.getByText("Proses Pengembalian")).toBeDefined())

    for (const label of ["Mulai", "Durasi", "Total Tagihan", "Sudah dibayar:"]) {
      const node = utils.getByText(label)
      const box = findBorderedAncestor(node)
      expect(box).toBeNull()
    }
  })
})
