# Restaurant POS — Project Guide

Restaurant and hotel POS. Order types are Dine-in (with tables), Buffet, Takeaway, Pickup, Delivery, PickMe, Uber Eats and Room service. Other features: table reservations with an advance, room booking, KOT/BOT tickets to kitchen and bar printers or screens, table merge/split, cash-up, and a Filament admin panel. **The POS must keep working on the restaurant LAN with no internet.**

## Build exactly what the prototype shows
- The client approved the prototype `docs/prototype/demo-bistro-pos.html`. **The real POS must look and behave exactly like it.**
- `docs/prototype-spec.md` writes down every screen, rule, number and message, split into features **F0–F13** in build order, plus planned features F14–F25. Those marked **prototype first** are designed in the prototype, with the client's OK, before they are built.
- Where the spec and the prototype disagree, the prototype wins; fix the spec in the same branch.
- **One feature per branch** (`feature/fNN-short-name`), over one or more chat sessions.
  - **Start every feature session with the `pos-feature` skill** (for example `/pos-feature F05`).
  - The skill loads the right spec section and keeps the session log in `docs/features/fNN.md`, so the next session picks up where the last one stopped.
- **Copy, don't redesign:** layout, design tokens, touch sizes, flows, and the exact wording of buttons, toasts, hints and errors. If something seems wrong, ask; never improvise.
- The prototype's hard-coded values (prices, rates, limits, buffet sessions, tables, rooms, printers, branding, receipt address) become admin settings or seeded data. Skip anything marked **[demo only]**.
- **To change the design:** change the prototype and the spec first, with the user's OK, then the code.

## Deployment model (do not change)
- **Not SaaS.** Each client gets their **own server, own installation and own database**. There is no multi-tenancy and no `tenant_id`.
- The client's on-premise LAN server (`APP_MODE=edge`, Linux preferred in production) is the main system.
- An optional cloud node that the client owns (`APP_MODE=cloud`) can be added for remote reports and Uber/PickMe webhooks.
- One codebase for all clients. Per-client differences come from `config/pos.php` module flags, settings, or plugin modules. **Never fork the code per client.**
- **Two separate setting levels:**
  - The **installation profile** (edition Hotel / Restaurant / POS Lite, module flags, licence, install type) is set only by the IT company through the installer. It's the same standard keys for every client: `docs/installation-profile.md`.
  - **Client settings** are edited by the client's admin: `docs/configuration-plan.md`.
  - Never put an installation-profile key in the client settings, or the other way round.

## Stack
- `backend/`: Laravel 13 on PHP 8.5 (`config.platform.php` is pinned to 8.5.0 in `composer.json`). Pest 4 / PHPUnit 12. Move to PHP 8.6 only after Laravel 13 and Filament officially support it.
  - MySQL 8 (Laragon), database `restaurant_pos`
  - Sanctum: device tokens + cashier PIN
  - Reverb WebSockets on port 8080
  - Filament 5 admin panel at `/admin`
  - spatie/laravel-permission, spatie/laravel-activitylog
  - mike42/escpos-php for KOT/BOT/receipts over TCP 9100
- `pos-app/` (planned): React + TypeScript + Vite + Tailwind + shadcn/ui + TanStack Query + Zustand. One app for the POS, waiter tablet (PWA/Capacitor) and KDS/Bar screens (`/kds?station=kitchen|bar`).
- `desktop/` (planned): Tauri shell for the Windows touch POS.
- `installer/` (planned): client server setup, backups, updates.

## Backend conventions
- **Modular monolith.** Each feature lives in `backend/app/Modules/<Name>/`, using `Models/`, `Actions/`, `Http/Controllers/`, `Http/Requests/`, `Http/Resources/`, `Events/`, `Policies/`, `Database/Migrations/`, `Routes/api.php`, and an optional `<Name>ServiceProvider.php`.
  - `App\Core\Providers\ModuleServiceProvider` loads these automatically. Module routes are mounted under `/api`.
  - Optional modules (Tables, Rooms, Aggregators, Kds, Inventory, Loyalty, Sync) can be switched off in `config/pos.php` or `.env` (`POS_MODULE_*`). Any other module is core and always on.
  - A disabled module's routes and providers don't load, but **its migrations always run**, so switching it on later needs no database work. Gate code with the module flag and the licence, and never with a client name.
  - Modules: Auth, Menu, Orders, Tables, Kitchen, Kds, Printing, Billing, Rooms, Aggregators, Reports, Sync, Inventory (`docs/inventory-plan.md`).
    - **Kitchen** (always on) makes KOT/BOT tickets and their numbers. **Kds** (optional) holds the kitchen and bar screens' endpoints and ticket status changes; with it off, tickets only print.
    - Licensing and settings are not modules: they live in `app/Core/Licensing` and `app/Core/Settings`, because every module check reads them.
- **Domain models** extend `App\Core\Models\BaseModel`, which gives ULID keys, soft deletes and `$guarded = ['id']`. Migrations use `$table->ulid('id')->primary()`, `foreignUlid(...)`, `ulidMorphs(...)`, `timestamps()` and `softDeletes()`. **Never use auto-increment IDs or `morphs()` for domain data.**
  - `App\Models\User` also uses ULIDs (it stays in `app/Models` for Laravel auth).
- **Business logic goes in single-purpose Action classes** (e.g. `FireOrderToKitchen`, `MergeTables`, `BookRoom`). Controllers stay thin. Validate with Form Requests and return API Resources.
- **Money:** `decimal(12,2)` columns, never floats. Copy price and tax onto order lines at the time of sale.
- **Concurrency:** check room availability and change table state inside `DB::transaction` with `lockForUpdate()`.
- **Audit:** log voids, discounts, refunds, merges and price changes with activitylog. Manager PIN approval is needed for voids, discounts and refunds.
- **Permissions** use the format `module.action`, e.g. `orders.void`, `rooms.book`. Roles are admin, manager, cashier, waiter, reception, kitchen and bar (`RolesAndPermissionsSeeder`), plus storekeeper when Inventory is built (F14). Each role sees only its own screens: reception gets Rooms and its own front desk cash drawer and cash-up, and cashiers and waiters get the POS screens (`docs/prototype-spec.md` §0.7). Only admin and manager can open `/admin` (`User::canAccessPanel`); with Inventory on, the storekeeper can too, but sees only the Inventory group.
- Timezone comes from `APP_TIMEZONE` (default `Asia/Colombo`).

## Key domain rules
- **Inventory:** stock changes only through posted documents and the append-only `stock_movements` ledger; sales take stock on Send in a queued job, never blocking the POS (`docs/inventory-plan.md`).
- **Room availability:** an overlap exists when `start < requested_end AND end > requested_start` and status is not cancelled. Only free rooms can be booked.
- **KOT/BOT:** when an order is fired, group new lines by the menu item's `station` (kitchen/bar) and create one ticket per station. Print it and/or push it to KDS through Reverb. Items added later create new tickets. Voids print a void ticket.
- **Table merge:** move open orders into the target table's order, with an audit trail. **Table split:** move selected lines or quantities to a new order or table. Bill split is a separate feature.
- **Bill numbers:** per-terminal prefix + sequence, so they stay unique offline.

## Performance rules (busy-hour speed)
Full detail and budgets: `docs/architecture-plan.md` §3.6.
- **Local-first POS.** Menu, prices and tables are cached on the device. Adding items, quantities and modifiers never waits for the server; only Send, Bill, Pay and Void call it. Never build POS screens server-rendered (Blade/Livewire/Filament).
- **Queue every side effect.** Printing, sync and webhooks run as queued jobs. Never print or make HTTP calls inside a `DB::transaction`.
- **Queries:** `Model::preventLazyLoading()` outside production, eager-load in Resources, index every FK and hot filter, keep `lockForUpdate` short.
- **Idempotency:** POS writes (Send, Pay, Void, Merge) require an `Idempotency-Key` header; a repeat returns the stored first result.
- **Production:** Octane (FrankenPHP) + OPcache + Redis on a Linux server. Laragon is for development only.
- **Budgets:** tap < 50 ms, LAN API p95 < 100 ms, Send → KOT < 2 s. Run the k6 20-terminal load test before each release.

## Frontend conventions (`pos-app/`, planned)
- **Layout** (one app for POS, waiter tablet and KDS/Bar):
  ```
  pos-app/src/
    app/            routes, providers, layout shells (pos, waiter, kds)
    features/<name> one folder per domain, mirroring backend modules: orders, tables, menu, kitchen, billing, rooms
                    each holds components/, hooks/, api.ts (TanStack Query hooks), types.ts
    components/ui/  shadcn components (generated; style via tokens, don't fork per screen)
    lib/            api client (Sanctum token + Idempotency-Key), db.ts (terminal database: SQLite in Tauri, Dexie elsewhere), echo.ts (Reverb), money.ts
    stores/         Zustand stores for local-only state (cart, current terminal, UI)
    styles/         Tailwind @theme tokens taken from the prototype (compact density, light/dark)
  ```
- **State:** server data through TanStack Query, local working state (cart, open order) in Zustand, offline cache and outbox in the terminal database (`lib/db.ts`: SQLite in Tauri, IndexedDB/Dexie on browsers). Never keep the same data in two of these.
- **Terminal database:** save an action there before the screen confirms it, so a restart or power cut loses nothing. Never store PINs, card data or approvals in it (`docs/architecture-plan.md` §3.3a).
- **UI:** match the prototype exactly, using `docs/prototype-spec.md` §0 for tokens, layout and touch sizes:
  - 13px base font, IBM Plex Sans/Mono;
  - order-type tabs 52px, categories, Send and Pay 48px, keys 40px, inputs 36px, minor controls 32px;
  - 1366×768 first.
  - Also follow the UX rules in `docs/architecture-plan.md` §3.5.
- **Money:** show and add up money from the API's decimal strings (`lib/money.ts`). Never do float arithmetic for totals sent to the server; the server recalculates.
- **Security:**
  - The server enforces all permissions, PINs and discount limits. The UI only hides buttons.
  - Never store PINs or card data. Keep the device token out of `localStorage` where the shell allows (Tauri secure store).
  - Never put secrets in `VITE_*` variables. No `dangerouslySetInnerHTML` on user or menu text.

## Commands (run from `backend/`)
```powershell
php artisan serve                 # API + admin at http://localhost:8000 (/admin)
php artisan reverb:start          # WebSockets on :8080
php artisan queue:work            # print jobs etc.
php artisan migrate:fresh --seed  # rebuild DB; local admin: admin@pos.local / password (PIN 1234)
php artisan pos:terminal:token POS-01  # device token for a terminal (until the pairing screen exists)
php artisan test                  # run tests (Pest, incl. tests/Arch) on the separate restaurant_pos_testing DB
vendor/bin/pint                   # code style
vendor/bin/phpstan analyse        # static analysis (Larastan)
composer audit                    # known vulnerabilities in PHP packages
```

## Environment notes (Windows / Laragon)
- Composer sometimes fails with "Could not delete … vendor/composer/…" because antivirus or the search indexer locks files. Re-run `composer install` and it usually finishes on the next attempt.
- Drive C: was almost full during early setup (it had plenty of space by Nov 2026). Check free space before installing large tooling such as Tauri or CodeQL.
- PHP 8.5 lives at `C:\laragon\bin\php\php-8.5-nts-Win32-vs17-x64-latest`; use Apache `httpd-2.4.71…VS18` with it. Its `php.ini` must enable `zip` (Filament exports need it) and `sockets`.
- After switching PHP in Laragon, close **all** VS Code windows and reopen. Terminals keep the old PATH until then, and running `artisan` on the wrong PHP fails with "Composer detected issues in your platform".

## AI tooling (Laravel Boost)
- Laravel Boost (dev dependency) provides the `laravel-boost` MCP server. It is registered in the root `.mcp.json` (for sessions started at the repo root) and in `backend/.mcp.json` (for sessions started in `backend/`).
  - Before writing migrations or models, check the real tables with `database-schema` and `database-query`.
  - Check version-specific Laravel, Filament, Sanctum and Reverb APIs with `search-docs`.
- Boost's guidelines are in `backend/CLAUDE.md` and its skills are in `backend/.claude/skills/`. Do not hand-edit the generated `<laravel-boost-guidelines>` block. Run `php artisan boost:update` instead. Where Boost's generic advice conflicts with this file, this file wins (for example, deploy to client servers, never to Laravel Cloud).
- **Where skills live:** Claude Code loads skills in a nested `.claude/skills/` only when working on files under that folder. So Laravel skills stay in `backend/.claude/skills/` (Boost-managed), and skills for frontend, prototype or whole-repo work go in the root `.claude/skills/`. Install new ones from the repo root: `npx skills add <repo> --skill <name> --agent claude-code`.
- Frontend skills are tracked in the root `skills-lock.json`. Before adding any third-party skill, read its `SKILL.md` and scripts. Prefer official publishers; skip animation-focused skills.
- **QA agent:** `.claude/agents/qa-security-reviewer.md` checks dependency vulnerabilities, static analysis, tests, OWASP security (backend and frontend) and these conventions. It reports only and never edits.

### Which skill or tool to use (check at the start of every task)
| Task | Use |
|---|---|
| **Starting or continuing a feature (F0–F25)** | **`pos-feature` skill first**. It loads `docs/prototype-spec.md` for that feature and the session log |
| Planning any new module | Read `docs/architecture-plan.md` and the feature's section of `docs/prototype-spec.md`, then write the plan first (Workflow below) |
| Laravel code: models, migrations, Actions, controllers, jobs, policies | `laravel-best-practices` skill + Boost `search-docs`; check tables with `database-schema` |
| Backend tests (Pest) | `testing-best-practices` skill |
| Filament admin or Blade Tailwind | `tailwindcss-development` skill + Boost `search-docs` (Filament 5) |
| Prototype changes (the design itself) | `frontend-design` skill (keep compact density and §3.5 UX rules); update `docs/prototype-spec.md` in the same change |
| `pos-app/` React code | `vercel-react-best-practices` skill + Frontend conventions above |
| shadcn components, theming, Tailwind in `pos-app/` | `shadcn` skill |
| Before merge or release | `qa-security-reviewer` agent, `/code-review`; `/security-review` for auth, payment, sync, webhooks |

## Workflow
- Build in the order of the feature map in `docs/prototype-spec.md` (F0 → F13). Use one branch per feature, and one or more chat sessions per feature, each started with `/pos-feature FNN`.
- Write a plan for each feature before building it, in `docs/features/fNN.md`. The same file holds the session log, so the next chat session can continue.
- **Keep the planning documents up to date.** Whenever a chat session makes or changes a plan, or the code changes a design decision, update the affected documents in the same branch, so future sessions start from current information:
  - architecture: `docs/architecture-plan.md`
  - database: `docs/database-plan.md` and `docs/database/schema.dbml` (tables, columns, relationships, ERD)
  - configuration: `docs/configuration-plan.md` (every setting, its default and level, rounding rules)
  - installation profile: `docs/installation-profile.md` (editions, module flags, licence, installer; IT company only)
  - inventory: `docs/inventory-plan.md` (stock, recipes, purchasing; F14–F17)
  - testing: `docs/testing-plan.md` (test kinds, the separate test database, coverage per feature)
  - UI and rules: `docs/prototype-spec.md`
  - this `CLAUDE.md`, if a convention or command changes
  - any other document the change affects
- A feature is done when it passes the §14 acceptance checks in `docs/prototype-spec.md`, compared side by side with the prototype at 1366×768, light and dark.
- Write Pest/PHPUnit tests for domain rules (room overlap, merge/split, station splitting, money rounding, permissions).
- Run `/code-review` before merging and `/security-review` on auth, payment, sync and webhook code.
- Run the `qa-security-reviewer` agent before merging and before every client release.
- The full architecture plan is in `docs/architecture-plan.md`. Read it before planning a new module.
- The database plan (tables, relationships, ERD) is in `docs/database-plan.md`, with every column in `docs/database/schema.dbml`. Read both before writing migrations or models.
- POS settings (decimals, rounding, tax-inclusive prices, touch mode, receipts, shifts and so on) are listed in `docs/configuration-plan.md`. Never hard-code a value that is listed there; read it through `SettingsRepository`.
- The clickable UI prototype approved by the client is `docs/prototype/demo-bistro-pos.html` (single file, open it in a browser; images in `docs/prototype/assets/`). Its written spec is `docs/prototype-spec.md`.
