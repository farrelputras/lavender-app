# `Platform.select()` cannot be tested by reassigning `Platform.OS`


- **Status:** open as a **standing trap note.** Nothing to fix in product code — recorded so the
  diagnosis is not paid for a second time.
- **First found:** v1.0.4, dispatch ② (2026-07-22), at real cost.
- **Severity:** none to users; **high nuisance** — it silently lets an "Android" assertion pass against
  iOS behaviour.

jest-expo's preset sets `haste.defaultPlatform: 'ios'`, so the suite loads **`Platform.ios.js`**, whose
`select` is hardcoded to prefer `spec.ios` and **never reads `.OS` at all.** Dispatch is by *file
identity*, not runtime value — so assigning `Platform.OS = "android"` in a test changes nothing.

The only mock that works targets the platform-suffixed submodule by name:

```js
jest.mock("react-native/Libraries/Utilities/Platform.ios", () => ({
  __esModule: true,
  default: { OS: "android", select: (spec) => spec.android ?? spec.default },
}))
```

> ⚠️ **Do not** mock the whole package via `{...jest.requireActual("react-native"), Platform: …}`.
> Confirmed **by real failure**: spreading forces every lazy getter on RN's `index.js` to evaluate
> eagerly, and `DevMenu` throws under jest.

Invisible until v1.0.4 because no earlier test depended on `Platform.select` output. Note the wider
point: LAVENDER ships **Android-only**, so every `Platform.OS === "ios"` branch in the app is dead in
production as well as under test — including `KeyboardAvoidingView`'s `behavior` in both rental screens,
which is `undefined` on Android and therefore a no-op (F-7).
