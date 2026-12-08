# `KendaraanScreen` is dead code — there is no vehicle management


- **Status:** open — **excluded from v1.0.2** (not a UI bug; not user-visible)
- **First found:** v1.0.2 UI audit, 2026-07-12

`app/screens/KendaraanScreen.tsx` is a 25-line stub. It is:

- **commented out of `MainNavigator`** (so mom never sees it), yet
- **still typed in `navigationTypes.ts`** (`Kendaraan: undefined`), and
- **the only screen still on the pre-Stitch token system** (`typography.heading`, `colors.text`) —
  everything else migrated during Phase 7 Stage B.

The consequence is real, not cosmetic: **`hardDeleteVehicle` shipped in v1.0.1 as an RPC + connector
with no UI at all**, because there is no vehicle detail screen to hang it on. It is a one-screen
wire-up whenever that screen exists.

**Decide, don't drift:** either build vehicle management (and wire `hardDeleteVehicle` into it), or
delete the stub and its route type. Leaving it half-present is the current cost.
