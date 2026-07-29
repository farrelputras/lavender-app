// Tester-authored (v1.0.5, dispatch ⑦) — PRD-8 AC-5.
// "On UserDetailScreen, nothing renders in the field box, and every value row is the plain
// read-only rendering." An audit that finds nothing to fix is a pass, not a failure to
// contribute — this file exists to make that pass provable and durable, not to change anything.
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

const mockGetUser = jest.fn()
const mockGetUserSummary = jest.fn()
jest.mock("@/services/rentals", () => ({
  getUser: (...args: unknown[]) => mockGetUser(...args),
  getUserSummary: (...args: unknown[]) => mockGetUserSummary(...args),
  softDeleteUser: jest.fn(),
  hardDeleteUser: jest.fn(),
}))

import { render, waitFor } from "@testing-library/react-native"

import type { User, UserSummary } from "@/services/rentals/types"

import { UserDetailScreen } from "./UserDetailScreen"
import { findBorderedAncestor } from "../../test/findBorderedAncestor"
import { mockInsets, ZERO_INSETS } from "../../test/mockSafeAreaInsets"

function makeUser(overrides: Partial<User> = {}): User {
  return {
    id: "u1",
    name: "Budi Santoso",
    nickname: "Budi",
    phone: "081234567890",
    isMahasiswa: true,
    verificationStatus: "BELUM_DIVERIFIKASI",
    alamat: "Jl. Mawar No. 1",
    kontakDarurat: "Ibu Budi - 08111",
    notes: "Catatan tentang Budi",
    namaPddikti: null,
    universitas: null,
    prodi: null,
    profilPhoto: null,
    ktpPhoto: null,
    ktmPhoto: null,
    ...overrides,
  } as User
}

function makeSummary(): UserSummary {
  return {
    id: "u1",
    name: "Budi Santoso",
    nickname: "Budi",
    phone: "081234567890",
    isMahasiswa: true,
    isVerified: false,
    verificationStatus: "BELUM_DIVERIFIKASI",
    namaPddikti: null,
    tahunMasuk: null,
    universitas: null,
    prodi: null,
    activeRentalsCount: 0,
    debtAmount: 0,
    profilPhoto: null,
  }
}

async function renderScreen() {
  const utils = render(
    <UserDetailScreen
      // eslint-disable-next-line @typescript-eslint/no-explicit-any
      navigation={{ goBack: jest.fn(), navigate: jest.fn() } as any}
      route={{ params: { userId: "u1" }, key: "k", name: "UserDetail" } as any}
    />,
  )
  await waitFor(() => expect(utils.getByText("Detail User")).toBeDefined())
  return utils
}

beforeEach(() => {
  mockInsets(ZERO_INSETS)
  mockGetUser.mockReset().mockResolvedValue(makeUser())
  mockGetUserSummary.mockReset().mockResolvedValue(makeSummary())
})

describe("AC-5 — UserDetailScreen: nothing renders in the field box", () => {
  it("has zero <TextInput> tags at all — it is a pure display screen", async () => {
    const utils = await renderScreen()
    expect(utils.queryAllByPlaceholderText(/.*/)).toHaveLength(0)
  })

  it.each(["Jl. Mawar No. 1", "Ibu Budi - 08111", "Catatan tentang Budi"])(
    "value row %s carries no FieldBox-shaped (bordered) ancestor",
    async (value) => {
      const utils = await renderScreen()
      const node = utils.getByText(value)
      expect(findBorderedAncestor(node)).toBeNull()
    },
  )

  it("source-level companion: FieldBox is not imported by UserDetailScreen.tsx", () => {
    const { readFileSync } = require("node:fs")
    const { join } = require("node:path")
    const text = readFileSync(join(__dirname, "UserDetailScreen.tsx"), "utf8")
    expect(text).not.toMatch(/FieldBox/)
  })
})
