// Tester-authored (v1.0.5, dispatch ⑦) — PRD-8 AC-7, LAYER 1 of 2 (RG-5's two-layer design).
// Source enumeration: every `<TextInput` JSX tag app-wide, grouped by containing file, must equal
// a FIXED manifest. This is what catches a NEW FILE introducing a bare `<TextInput` — it cannot
// see nesting (a `<TextInput>` inside vs. outside a `<FieldBox>`), which is layer 2's job
// (`fieldBoxManifest.layer2.acceptance.test.tsx`).
//
// The manifest below is FIXED at 33 production tags — measured by dispatch ① and re-measured
// independently here before writing a single assertion (both counts agree). Per the dispatch
// brief: "DO NOT re-derive it" as a moving target — but it IS re-verified against the live source
// tree on every run, which is the whole point of the test.
//
// Two lists, not one, per D-7 (`docs/reports/v1-0-5.md`):
//   - Control exemption (BR-4): not a Field at all — its shape already declares interactivity.
//   - Allow-list (AC-7): IS a Field, deliberately left unboxed this release, each with a reason.
//     "Any third entry is a scope breach, not a test detail" (release gate, verbatim).
//
// `AppText.tsx` contributes ZERO matches — by construction, not by omission. It renders
// `<RNTextInput` under an aliased import (`TextInput as RNTextInput`), which this regex cannot
// see. That is documented, deliberate, and must NOT be "fixed" by widening the regex (doing so
// would also start matching the type-only `<TextInput>` generic parameter of every
// `useRef<TextInput>(null)` call in the app, which is not a JSX tag at all).
import { readFileSync } from "node:fs"
import { join, relative, sep } from "node:path"

import { listAppSourceFiles } from "../../test/listAppSourceFiles"

const APP_DIR = join(__dirname, "..") // app/

// Matches a JSX opening tag (`<TextInput` followed by whitespace — a prop or a line break) and
// deliberately NOT a generic type instantiation (`useRef<TextInput>(null)`, `Ref<TextInput>`),
// where `TextInput` is immediately followed by `>` with no whitespace. Verified by hand against
// `PilihUserScreen.tsx:121` and `UserScreen.tsx:106` (both `useRef<TextInput>(null)`, both
// correctly excluded) and `SearchField.tsx:15` (`Ref<TextInput>`, also excluded).
const JSX_TAG = /<TextInput(?=\s)/g

function countTextInputTags(text: string): number {
  return (text.match(JSX_TAG) ?? []).length
}

// BOXED — every tag here must have a FieldBox ancestor (AC-7 layer 2's job to prove).
const BOXED: Record<string, number> = {
  "app\\screens\\PengembalianScreen.tsx": 8,
  "app\\screens\\UserFormScreen.tsx": 6,
  "app\\components\\PembayaranSheet.tsx": 3,
  "app\\screens\\RentalDetailScreen.tsx": 2,
  "app\\screens\\HutangFormScreen.tsx": 1,
  "app\\components\\form\\RupiahInput.tsx": 1,
}

// CONTROL EXEMPTION (BR-4) — not a Field: "its shape already declares interactivity; it filters,
// it does not record." Must never be styled as a read-only value OR wear the field box.
const CONTROL_EXEMPTION: Record<string, number> = {
  "app\\components\\form\\SearchField.tsx": 1,
}

// ALLOW-LIST (AC-7) — EXACTLY TWO. Each IS a Field, deliberately unboxed this release, each with
// a written reason (PRD-8 §Known exceptions, D-6/D-7).
const ALLOW_LIST: Record<string, number> = {
  "app\\screens\\DetailSewaScreen.tsx": 8, // D-6 — fenced tariff composition, debt #4
  "app\\screens\\LoginScreen.tsx": 2, // D-7 — not an operational data-entry surface
}

// EXCLUDED BY NAME, WITH REASON — dead Ignite scaffolding, zero consumers app-wide (independently
// re-confirmed below), but it DOES render a `<TextInput`, so ignoring it silently would be an
// unexplained gap rather than a documented one.
const EXCLUDED_BY_NAME: Record<string, number> = {
  "app\\components\\TextField.tsx": 1,
}

function toPosix(p: string): string {
  return p.split(sep).join("/")
}

// The app root — one level above app/ — so a relative path always starts with "app/...".
const REPO_MOBILE_ROOT = join(APP_DIR, "..")

function expectedManifest(): Record<string, number> {
  const merged: Record<string, number> = {}
  for (const table of [BOXED, CONTROL_EXEMPTION, ALLOW_LIST, EXCLUDED_BY_NAME]) {
    for (const [winPath, count] of Object.entries(table)) {
      merged[toPosix(winPath)] = count
    }
  }
  return merged
}

describe("AC-7 layer 1 — every `<TextInput` tag app-wide, by containing file, matches the fixed manifest", () => {
  it("the live enumeration equals the fixed 33-tag manifest exactly", () => {
    const files = listAppSourceFiles(APP_DIR)
    const live: Record<string, number> = {}
    for (const file of files) {
      if (/\.test\.[jt]sx?$/.test(file)) continue
      const text = readFileSync(file, "utf8")
      const n = countTextInputTags(text)
      if (n > 0) {
        // Normalize to a POSIX-style path relative to app/'s parent (e.g.
        // "app/screens/PengembalianScreen.tsx") so the manifest above (Windows-style literals,
        // matching how this repo is checked out) and the live walk agree regardless of the host
        // OS's path separator.
        live[toPosix(relative(REPO_MOBILE_ROOT, file))] = n
      }
    }
    expect(live).toEqual(expectedManifest())
  })

  it("the manifest totals exactly 33 production tags", () => {
    const total = [BOXED, CONTROL_EXEMPTION, ALLOW_LIST, EXCLUDED_BY_NAME]
      .flatMap((t) => Object.values(t))
      .reduce((a, b) => a + b, 0)
    expect(total).toBe(33)
  })

  it("AppText.tsx contributes zero matches — invisible to this regex BY CONSTRUCTION, not omission", () => {
    const text = readFileSync(join(APP_DIR, "components", "AppText.tsx"), "utf8")
    expect(countTextInputTags(text)).toBe(0)
    // It does render TextInput — under an aliased host import the regex cannot see.
    expect(text).toMatch(/<RNTextInput\b/)
  })

  it("TextField.tsx (excluded-by-name) genuinely has zero production consumers app-wide", () => {
    const files = listAppSourceFiles(APP_DIR)
    const consumers = files.filter((f) => {
      if (/\.test\.[jt]sx?$/.test(f)) return false
      if (f.endsWith(`${require("node:path").sep}TextField.tsx`)) return false
      const text = readFileSync(f, "utf8")
      return /from ["']@\/components\/TextField["']|from ["']\.\/TextField["']/.test(text)
    })
    expect(consumers).toEqual([])
  })
})
