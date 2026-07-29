// Tester-authored (v1.0.5, dispatch ⑦) — PRD-8 AC-1 (flagship) + AC-2, enumerated per PRD-8's own
// wording, not sampled.
//
// AC-1: "every field Mom enters or picks renders in the field box — Kembali time, Tujuan, Harga
// bensin/kotak, KM Kembali, Subtotal Sewa, and every extra-fee description and amount — and every
// read-only row renders plain: Mulai, Durasi, Total Tagihan, Sudah dibayar, Sisa, and the
// 'Saat keluar: …' captions."
//
// AC-2: "no field box declares a fixed height; every one declares minHeight >= 52." Closes the
// PRD-5 BR-1 gap at the pre-migration `:1203`/`:1221` (this file's line numbers have since moved —
// verified against the current source at the top of this dispatch's report, not re-cited here).
jest.mock("react-native-safe-area-context", () => ({
  ...jest.requireActual("react-native-safe-area-context"),
  useSafeAreaInsets: jest.fn(),
}))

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

jest.mock("@/services/photos/capture", () => ({ choosePhotoSource: jest.fn() }))
jest.mock("@/utils/showToast", () => ({ showToast: jest.fn() }))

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

// eslint-disable-next-line @typescript-eslint/no-explicit-any
const navigation = { navigate: jest.fn(), goBack: jest.fn(), replace: jest.fn() } as any

beforeEach(() => {
  mockInsets(ZERO_INSETS)
  mockGetRental.mockReset().mockResolvedValue(makeRental())
  mockGetUserSummary.mockReset().mockResolvedValue({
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
  } as UserSummary)
  mockGetVehicle.mockReset().mockResolvedValue({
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
  } as Vehicle)
})

async function renderReady() {
  const utils = render(
    // eslint-disable-next-line @typescript-eslint/no-explicit-any
    <PengembalianScreen navigation={navigation} route={{ params: { rentalId: "r1" } } as any} />,
  )
  await waitFor(() => expect(utils.getByText("Proses Pengembalian")).toBeDefined())
  return utils
}

function expectBoxed(node: unknown) {
  // eslint-disable-next-line @typescript-eslint/no-explicit-any
  const box = findBorderedAncestor(node as any)
  expect(box).not.toBeNull()
  const flat = StyleSheet.flatten(box!.props.style)
  expect(flat.borderColor).toBe(colors.outline)
  expect(flat.backgroundColor).toBe(colors.surface)
  expect(flat.borderRadius).toBe(borderRadius.default)
  // AC-2: no fixed height, minHeight >= 52 on every field box.
  expect(flat.height).toBeUndefined()
  expect(flat.minHeight).toBeGreaterThanOrEqual(52)
}

function expectPlain(node: unknown) {
  // eslint-disable-next-line @typescript-eslint/no-explicit-any
  expect(findBorderedAncestor(node as any)).toBeNull()
}

describe("AC-1 (flagship) — PengembalianScreen: every Field boxed, every read-only row plain", () => {
  it("Kembali time row is boxed (D-2, superseded second clause — box alone signals editability)", async () => {
    const utils = await renderReady()
    // The "Kembali" LABEL sits as a sibling BEFORE the FieldBox (not an ancestor of its content),
    // and a plain text-content selector risks matching the wrong "·"-separated row (Mulai's row
    // and the AppBar's subtitle both use the same "a · b" shape — confirmed the hard way: an
    // earlier version of this test selected the AppBar subtitle by accident and only caught it
    // because it actually ran red). Locating the row's own TouchableOpacity by its unique style
    // signature — `timeRow`'s `alignItems: "flex-start"` — is the same technique ⑧'s
    // characterisation-suite re-point already proved unambiguous on this exact screen (verified
    // there against every other TouchableOpacity: all others use `alignItems: "center"`).
    // eslint-disable-next-line @typescript-eslint/no-explicit-any
    const matches = utils.UNSAFE_getAllByType(require("react-native").TouchableOpacity).filter(
      // eslint-disable-next-line @typescript-eslint/no-explicit-any
      (node: any) => {
        const flat = StyleSheet.flatten(node.props.style) ?? {}
        return flat.alignItems === "flex-start" && flat.flexDirection === "row" && flat.gap !== undefined
      },
    )
    expect(matches).toHaveLength(1)
    expectBoxed(matches[0])
  })

  it("Tujuan, Harga bensin/kotak, KM Kembali, Subtotal Sewa are boxed", async () => {
    const utils = await renderReady()
    expectBoxed(utils.getByPlaceholderText("Contoh: Kos Barat, Pantai Kenjeran, dll."))
    expectBoxed(utils.getByPlaceholderText("5.000"))
    // KM Kembali's placeholder is the outbound km + 1, computed from the fixture's km: 1000.
    expectBoxed(utils.getByPlaceholderText("1001"))
    // Subtotal Sewa is the 4th TextInput in document order (index 3, per the characterisation
    // suite's own documented fallback — Tujuan(0), Harga bensin(1), KM(2), Subtotal(3)).
    const inputs = utils.UNSAFE_getAllByType(require("react-native").TextInput)
    expectBoxed(inputs[3])
  })

  it("every extra-fee description and amount is boxed (D-3: boxed, not underlined)", async () => {
    const utils = await renderReady()
    fireEvent.press(utils.getByText("Tambah Biaya"))
    expectBoxed(utils.getByPlaceholderText("Deskripsi biaya..."))
    // The extra-fee amount and Subtotal amount share the same placeholder ("0") — assert both
    // instances of it (Subtotal doesn't use "0" as placeholder; it's "0" only for the new fee
    // amount here) are boxed, without ambiguity.
    const amountInputs = utils.getAllByPlaceholderText("0")
    expect(amountInputs.length).toBeGreaterThanOrEqual(1)
    for (const input of amountInputs) expectBoxed(input)
  })

  it("Diskon is boxed once revealed", async () => {
    const utils = await renderReady()
    fireEvent.press(utils.getByText("Diskon"))
    const amountInputs = utils.getAllByPlaceholderText("0")
    expect(amountInputs.length).toBeGreaterThanOrEqual(1)
    for (const input of amountInputs) expectBoxed(input)
  })

  it("Catatan is boxed", async () => {
    const utils = await renderReady()
    expectBoxed(utils.getByPlaceholderText("Tambahkan catatan opsional..."))
  })

  it("every read-only row — Mulai, Durasi, Total Tagihan, Sudah dibayar, Sisa — renders plain (no FieldBox ancestor)", async () => {
    const utils = await renderReady()
    expectPlain(utils.getByText("Mulai"))
    expectPlain(utils.getByText("Durasi"))
    expectPlain(utils.getByText("Total Tagihan"))
    expectPlain(utils.getByText("Sudah dibayar:"))
    expectPlain(utils.getByText("Sisa:"))
  })

  it("both 'Saat keluar: …' captions render plain", async () => {
    const utils = await renderReady()
    expectPlain(utils.getByText("Saat keluar: 6 kotak"))
    expectPlain(utils.getByText("Saat keluar: 1.000 km"))
  })
})

describe("AC-2 — no field box on this screen declares a fixed height; every one is minHeight >= 52", () => {
  it("holds across all 8 boxed tags simultaneously (both optional rows revealed)", async () => {
    const utils = await renderReady()
    fireEvent.press(utils.getByText("Tambah Biaya"))
    fireEvent.press(utils.getByText("Diskon"))
    const inputs = utils.UNSAFE_getAllByType(require("react-native").TextInput)
    expect(inputs).toHaveLength(8)
    for (const input of inputs) expectBoxed(input)
  })
})
