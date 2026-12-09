# LAVENDER

Internal vehicle-rental operations tool for Farrel's mom's business.

**Users:** Mom (primary, ~50yo) + Farrel (admin). Not on the Play Store — APK sideloaded.

---

## Where things stand

- **Mobile:** v1.0.5 and v1.0.4 are published over OTA and ⏳ **awaiting Mom's sign-off** — not shipped.
- **Admin panel:** v1.0.1 delivered, local dev only. Its migration push and the first browser
  click-through are still owed.
- **Everything open** — owed acceptance checks, coverage holes, deferred work — lives in
  **`docs/status.md`**. It is the only file that tracks current state; don't restate it here.

---

## The two apps

| App | Who | What |
|---|---|---|
| `apps/lavender-ops-mobile/` | Mom (primary) | The shipping ops app. Expo SDK 55 + React Native 0.83 on the **Ignite** stack (React Navigation), Supabase for auth/data, EAS for APK + OTA delivery. |
| `apps/lavender-admin/` | Farrel | **Laravel 13 + Filament 5** panel over the **live** Supabase data — GoTrue login → JWT → PostgREST. Reads the views, writes only through RPCs. Does **not** replace Supabase. **Local dev only, not hosted.** |

One Supabase project behind both. The mobile app reaches it only through its connector layer, and the
money rules in `docs/02-demo-development.md` §6 (`Sisa`, tariff composition, auto-debt) must hold — so
any write the panel makes to payments, rentals or debts has to preserve them too. That is a constraint
on the panel, not a settled design.

**Schema ownership:** the repo-root `supabase/` is the only owner of the Supabase schema. Migrations
are created and pushed from the repo root (`npx supabase`) and nowhere else.
`apps/lavender-admin/database/migrations/` holds Laravel's own sqlite tables — never point it at
Supabase Postgres.

> An earlier `apps/mobile/` prototype (Expo Router) was fully migrated into
> `apps/lavender-ops-mobile/` and then removed. The migration record — with a file-by-file source →
> destination mapping — lives in `docs/superpowers/plans/2026-05-25-ignite-migration.md`, and the
> old app is recoverable from git history if ever needed.

---

## Getting started — mobile app

```powershell
cd apps/lavender-ops-mobile
pnpm install
pnpm run compile   # TypeScript check
pnpm test          # Jest unit tests
pnpm run start     # Expo dev server (requires the dev-client APK on device)
```

Copy `.env.example` → `.env.local` and fill in the Supabase keys
(Supabase dashboard → **Settings → API**):

```
EXPO_PUBLIC_SUPABASE_URL=https://<project>.supabase.co
EXPO_PUBLIC_SUPABASE_ANON_KEY=<anon-key>
```

---

## Build & ship

```powershell
cd apps/lavender-ops-mobile
pnpm run build:preview             # EAS cloud APK for mom's phone
pnpm ota:publish --message "..."   # JS/asset OTA to the preview channel
```

Mom runs the `preview` APK and picks up OTA updates on launch. When native deps change, bump
`version` in `app.json` and ship a fresh APK; JS-only changes go out over OTA.

See **`apps/lavender-ops-mobile/CLAUDE.md`** for the full operational guide — the connector-contract
rules, rental math, the OTA / `runtimeVersion` model, and the database-migration workflow. The root
`CLAUDE.md` holds the repo-wide rules and points at each app's own instruction file.

---

## Getting started — admin panel

```powershell
cd apps/lavender-admin
composer setup     # install PHP + JS deps, create .env, key:generate, migrate, npm run build
composer dev       # serve the app (php artisan dev + vite)
composer test      # PHPUnit
```

Requires **PHP 8.3+** and **Composer** (`php -v`, `composer -V`). The panel reads live Supabase, so
after `composer setup` put these in `apps/lavender-admin/.env` — the panel logs in with the admin
credentials, not with a local user table:

```
SUPABASE_URL=https://<project>.supabase.co
SUPABASE_ANON_KEY=<anon-key>
SUPABASE_ADMIN_EMAIL=<admin email>
SUPABASE_ADMIN_PASSWORD=<admin password>
```

Laravel Boost guidelines for this app live in `apps/lavender-admin/AGENTS.md` — read them before
touching any file under that directory.

---

## Commands — repo root

Needs **Node 22+**.

```powershell
pnpm run docs:check                   # doc line budgets (docs/doc-conventions.md). Manual, not a hook.
npx supabase migration list --linked  # schema + migrations live in supabase/ here
npx supabase db push                  # apply a locally created migration
npx supabase db query --linked -f docs/verification/<script>.sql
```

Root dependencies install with **npm** (root has `package-lock.json`); the mobile app is its own
**pnpm** workspace.

---

## Repo layout

```
lavender-app/
├── apps/
│   ├── lavender-ops-mobile/   ← the shipping app (Ignite / React Navigation)
│   └── lavender-admin/        ← Filament panel over live Supabase data (local dev only)
├── packages/
│   └── shared/                ← placeholder package — package.json only, no code yet
├── supabase/                  ← the ONLY owner of the Supabase schema + migrations
├── scripts/                   ← check-doc-budgets.mjs (docs:check)
├── ui-reference/              ← mobile screen design references
├── docs/                      ← see the docs map below
├── CLAUDE.md                  ← repo-wide rules + which file to read per app
└── README.md
```

---

## Docs map — read before writing

| Read | When |
|---|---|
| `docs/status.md` | Anything about what is open right now — published-not-shipped releases, owed checks, coverage holes |
| `docs/traps.md` | Before touching an area with a known way to get it wrong — one entry per mistake already made |
| `docs/doc-conventions.md` | Writing or restructuring any doc — the Two-File Rule and line budgets (`pnpm run docs:check` enforces) |
| `docs/field-box-convention.md` | Styling any field or control in the mobile app — the normative editable-vs-readonly rule |
| `docs/releases/README.md` | Release history, update groups, test counts |
| `docs/verification/README.md` | Before writing a SQL script that verifies live DB behaviour |

---

## Windows notes

- **Developer Mode** must be on — required for workspace symlinks
  (Settings → For Developers → Developer Mode)
- **Long paths**: if 260-char errors appear, run as Administrator:
  `reg add "HKLM\SYSTEM\CurrentControlSet\Control\FileSystem" /v LongPathsEnabled /t REG_DWORD /d 1 /f`
- Save `.env` files as **UTF-8**, not UTF-16 LE (use VS Code, not Notepad)
- **Watchman** isn't available on Windows — Metro uses fs polling (slightly slower; no config needed)
- **Lockfiles don't mix**: the root uses `package-lock.json` (npm); `apps/lavender-ops-mobile/` is its
  own pnpm workspace (`pnpm-lock.yaml`). Install in the right directory — the wrong one corrupts the tree.
