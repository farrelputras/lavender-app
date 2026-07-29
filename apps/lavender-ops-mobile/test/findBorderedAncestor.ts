// Test-only helper (v1.0.5, Tester dispatch ⑦) — PRD-8 AC-7 layer 2.
//
// 🔴 F-15 — why this exists instead of reusing `findStyledAncestor` (height/minHeight based):
// dispatch ⑨ found that `findStyledAncestor` gives the WRONG answer whenever the wrapped field's
// OWN inner style also declares `height`/`minHeight` (e.g. `PengembalianScreen`'s `notesInput`,
// `RentalDetailScreen`'s `notesInput` — both `minHeight: 96`/`80` on the TextInput itself, one
// level BELOW `FieldBox`'s own `minHeight: 52`). RNTL's `.parent` walk includes BOTH host and
// COMPOSITE nodes (verified empirically — the characterisation suite's own comment on this, and
// `PengembalianScreen.fieldbox.test.tsx`'s local `findBorderedAncestor`, independently confirm
// it), and `@/components/AppText`'s `TextInput` is a `forwardRef` composite that mirrors the SAME
// `style` prop onto its own composite instance one hop below the real host node. A predicate
// keyed on height/minHeight therefore matches that composite wrapper FIRST — one hop too early —
// and never reaches `FieldBox`'s actual `<View>`. It fails by finding *something*, not by finding
// nothing — the dangerous kind: the test goes green and proves nothing.
//
// `borderColor` does not have this problem: no field's own inner style declares a border (every
// field-level style in this codebase — `tujuanInput`, `notesInput`, `kmEditInput`, `rupiahField`,
// `textInput`, etc. — is `color`/`padding`/sizing only), so the FIRST ancestor with a
// `borderColor` in its flattened style is, structurally, `FieldBox`'s own box.
import { StyleSheet } from "react-native"

// eslint-disable-next-line @typescript-eslint/no-explicit-any -- mirrors RNTL's own
// `ReactTestInstance.props: any` and this project's existing `findStyledAncestor` idiom.
type HostElement = { parent: HostElement | null; props: { style?: any } }

/** Walks up from `start` (NOT including `start` itself) and returns the first ancestor whose
 * flattened style declares a `borderColor` — i.e. a `FieldBox`. Returns `null` if none exists,
 * which is the honest "not boxed" answer a height-based walk cannot give. */
export function findBorderedAncestor(start: HostElement): HostElement | null {
  let node: HostElement | null = start.parent
  while (node) {
    const flat = StyleSheet.flatten(node.props?.style) ?? {}
    if (flat.borderColor !== undefined) return node
    node = node.parent
  }
  return null
}
