# LAVENDER — mobile ops app

`apps/lavender-ops-mobile/` — the app Mom uses. Read this before any work under that directory.
Repo-wide rules live in the root `CLAUDE.md`; already-made mistakes live in `docs/traps.md`.

## Stack

- Expo SDK 55 (dev-client), React Native 0.83, **Ignite** (React Navigation — NOT Expo Router)
- TypeScript strict mode enabled
- Supabase (`@supabase/supabase-js` v2)
- EAS Build (APK), Expo Updates (OTA)

## Key Paths

| Path | What |
|------|------|
| `app/screens/` | All screen components |
| `app/components/form/` | Shared form primitives (**FieldBox**, SectionLabel, FieldCard, FuelGauge, Stepper, RupiahInput, PhotoRow, BottomActionBar) |
| `app/navigators/` | MainNavigator (bottom tabs) + stack navigators |
| `app/theme/` | Ignite theme — import via `useAppTheme()` hook; type screen styles with `ThemedStyle<ViewStyle>` |
| `app/services/rentals/` | Connector layer (async functions, types, seed data) |

Docs are indexed under *Where work lives* in the root `CLAUDE.md`.

## Commands

```powershell
cd apps/lavender-ops-mobile
pnpm run compile            # TypeScript check (npx tsc --noEmit also works)
pnpm run lint               # ESLint auto-fix
pnpm test                   # Jest unit tests
pnpm run start              # Expo dev server (requires dev-client APK on device)
pnpm run build:dev          # EAS cloud build — dev APK
pnpm run build:preview      # EAS cloud build — preview APK (for mom testing)
pnpm ota:publish --message "..."   # Publish an OTA JS update to mom (preview channel)
eas update:list --branch preview   # See published OTA updates
```

🔴 **Run tests from `apps/lavender-ops-mobile`, never the repo root** — a root jest run discovers
`.worktrees/` and reports stale suites. Details: `docs/traps.md`.

## Connector-Contract Rules (`docs/02` §3)

These are the most important rules in the project. They make the in-memory → Supabase
swap a connector-layer-only change.

1. **UI never touches raw data.** No data arrays in screen components. All reads/writes
   go through connector functions (`getRentals()`, `createRental()`, etc.).
2. **Connector signatures are locked.** Function name, parameters, and return type
   form the contract. Implementations may change; signatures must not.
3. **All connectors are `async` (return `Promise`).** Even the in-memory ones. If
   in-memory connectors were synchronous, every UI caller would need `await` added
   during migration — that's rewriting the UI, which the architecture exists to avoid.
4. **UI owns camelCase types.** Define UI types in camelCase; never let Postgres
   row shapes (snake_case) appear in screen code. The connector translates row ↔ UI type.

### ⚠️ Supabase errors are NOT `Error` instances

The client does not use `.throwOnError()`, so `supabase.rpc()` / `.from()` return `error` as a
**plain object** (`{message, details, hint, code}`). A connector that does `if (error) throw error`
throws that plain object — and any caller doing `e instanceof Error ? e.message : "…"` gets
**`false` every time** and silently discards the real Postgres message.

- When a connector's error message must reach the UI, throw a real Error:
  `if (error) throw new Error(error.message)`. The four `hardDelete*` connectors do this; the
  ~24 other `throw error` sites in `services/rentals/index.ts` still don't (logged as debt).
- **Never mock a Supabase failure as `new Error(...)` in tests.** Supabase never produces that
  shape, so the test proves your belief about the library rather than its behavior — this exact
  mock hid a real bug through two green reviews. Mock the plain-object shape.

## The Field-Box Convention (`docs/field-box-convention.md`)

Shipped by PRD-8 / v1.0.5. **One visual rule, defined once:** a value Mom can change sits in a **field
box**; a value that only displays information does not. Read `docs/field-box-convention.md` before
styling any field or control.

- **The one definition site is `app/components/form/FieldBox.tsx`.** Never declare a second field-box
  style anywhere. It supplies `colors.surface`, `colors.outline`, radius **12**, `minHeight` **52**, and
  it is `<View style={[styles.box, style]}>{children}</View>` — no `cloneElement`, no prop injection, so
  it structurally cannot alter what it wraps.
- Every data-entry `<TextInput>` belongs in one. The allow-list is **exactly two** files —
  `DetailSewaScreen` (fenced, debt #4) and `LoginScreen`. **A third entry is a scope breach, not a test
  detail.** Controls like `SearchField` are a separate exemption (they filter, they don't record).

🔴 The Control token set and the Field token set must stay distinct, and the automated audit will not
catch a near-miss. Both traps are in `docs/traps.md` — read them before touching either.

## Rental Math

The calculation logic in `docs/02` §6 **must be correct**. Consult it before touching
any code related to:
- Tariff composition (6h / 12h / 24h periods, multi-day combinations)
- Fuel adjustment (more fuel returned → suggest reducing subtotal; less → suggest adding)
- Payment: `Sisa = Total Tagihan − Σ payments`
- Auto-debt creation: when `Sisa > 0` at return, automatically create a Hutang record

## OTA model

> **OTA model:** mom runs the `preview` APK (channel `preview`). Ship JS/asset changes with
> `pnpm ota:publish` — applied on her next app launch. The `runtimeVersion` policy is
> `appVersion` (fingerprint computed differently Windows↔EAS, so it would have stranded OTA
> delivery), meaning OTA updates target the app `version`; when native deps change, bump
> `version` in app.json and ship a new APK. `expo-updates` is disabled in `dev` builds, so
> verify OTA behavior on a `preview` build, not via Metro.

⚠️ An OTA-only release must **not** bump `version` in `app.json` — doing so silently stops her
updates. Why, and what to change instead: `docs/traps.md`.

## Database Migrations

The project is linked to Supabase project `tuufzjxoprjsrrkagncz`. The schema and its migrations live
at the **repo root** in `supabase/` (moved out of this app on 2026-12-08), and the CLI is a devDependency
of the **root** workspace. Run everything from the repo root, always `npx supabase`:

```powershell
npx supabase migration list --linked      # Which migrations are applied? ALWAYS check first.
npx supabase migration new <name>           # Create a new migration file
npx supabase db push                        # Apply pending migrations to remote
npx supabase db query --linked -f x.sql     # Run a query (Management API — no DB password)
```

The CLI's link state (`supabase/.temp/`) is gitignored. On a fresh clone, run
`npx supabase link --project-ref tuufzjxoprjsrrkagncz` once from the repo root.

⚠️ `CREATE OR REPLACE` has no partial edit and has already shipped one money bug. Read
`docs/traps.md` before replacing any function.

- **Never hand-paste migration SQL into the web SQL editor.** That applies the schema without
  recording it in `supabase_migrations.schema_migrations`, so `migration list` and the console's
  Migrations page both go blind. Migrations 0001–0016 were applied that way and had to be
  back-filled with `migration repair`; migration 0016 was found never to have run at all.
- Versions are `0001`-style, not the Supabase-default 14-digit timestamp. The CLI accepts these
  fine (it sorts version strings lexicographically), but the console cannot parse them as dates,
  so its "Inserted at" column reads *Unknown* for them. Cosmetic only. New files from
  `migration new` will be timestamped and still sort after `0016`.
- `migration repair --status applied <v>` writes a history row **without executing the SQL**.
  Only ever use it for a migration you have confirmed is already in the database — otherwise
  `db push` skips it forever and the schema silently drifts.
- `seed.sql` lives at `supabase/seed.sql` (not in `migrations/`) and runs only on local `db reset`.
- `SECURITY DEFINER` only bypasses RLS for what runs inside the function — the client-side steps
  around it still need their own policy. Already shipped one silent failure: `docs/traps.md`.
- Verifying live DB behavior (RLS, RPC gates, cascades)? See `docs/verification/` — and note that
  session-level `set_config(..., false)` does **not** survive across statements against this project
  (pooled connections), so `auth.uid()` impersonation must happen atomically inside one function call.
