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
- `pos-app/`: React + TypeScript + Vite + Tailwind + shadcn/ui + TanStack Query + Zustand. One app for the POS, waiter tablet (PWA/Capacitor) and KDS/Bar screens (`/kds?station=kitchen|bar`).
- `desktop/` (planned): Tauri shell for the Windows touch POS.
- `installer/` (planned): client server setup, backups, updates.

## Backend conventions
- **Modular monolith.** Each feature lives in `backend/app/Modules/<Name>/`, using `Models/`, `Actions/`, `Http/Controllers/`, `Http/Requests/`, `Http/Resources/`, `Events/`, `Policies/`, `Filament/`, `Database/Migrations/`, `Routes/api.php`, and an optional `<Name>ServiceProvider.php`.
  - `App\Core\Providers\ModuleServiceProvider` loads these automatically. Module routes are mounted under `/api`.
  - Optional modules (Tables, Rooms, Aggregators, Kds, Inventory, Loyalty, Sync) can be switched off in `config/pos.php` or `.env` (`POS_MODULE_*`). Any other module is core and always on.
  - A disabled module's routes and providers don't load, but **its migrations always run**, so switching it on later needs no database work. Gate code with the module flag and the licence, and never with a client name.
  - Modules: Auth, Menu, Orders, Tables, Kitchen, Kds, Printing, Billing, Rooms, Aggregators, Reports, Sync, Inventory (`docs/inventory-plan.md`).
    - **Kitchen** (always on) makes KOT/BOT tickets and their numbers. **Kds** (optional) holds the kitchen and bar screens' endpoints and ticket status changes; with it off, tickets only print.
    - Licensing and settings are not modules: they live in `app/Core/Licensing` and `app/Core/Settings`, because every module check reads them.
  - **Admin screens (Filament):** core screens live in `app/Core/Filament/{Resources,Pages}` (discovered by `AdminPanelProvider`). A module's screens go in `app/Modules/<Name>/Filament/{Resources,Pages,Clusters}` (a cluster groups pages under one sidebar entry, e.g. Inventory → Reports); the panel discovers them only while the module is on, so a switched-off module shows none. Saves go through the same Actions as the API, never straight to the model.
- **Domain models** extend `App\Core\Models\BaseModel`, which gives ULID keys, soft deletes and `$guarded = ['id']`. Migrations use `$table->ulid('id')->primary()`, `foreignUlid(...)`, `ulidMorphs(...)`, `timestamps()` and `softDeletes()`. **Never use auto-increment IDs or `morphs()` for domain data.**
  - `App\Models\User` also uses ULIDs (it stays in `app/Models` for Laravel auth).
  - Money rows that are never deleted (orders and their lines) and menu link rows that are removed outright, never soft-deleted (`menu_item_outlet`, `menu_item_prices`; price removals are logged), extend `CoreModel` instead (ULIDs, no soft deletes). `tests/Arch` lists them by name.
- **Business logic goes in single-purpose Action classes** (e.g. `FireOrderToKitchen`, `MergeTables`, `BookRoom`). Controllers stay thin. Validate with Form Requests and return API Resources.
- **Money:** `decimal(12,2)` columns, never floats. Copy price and tax onto order lines at the time of sale.
- **Concurrency:** check room availability and change table state inside `DB::transaction` with `lockForUpdate()`.
- **Audit:** log voids, discounts, refunds, merges and price changes with activitylog. Manager PIN approval is needed for voids, discounts and refunds.
- **Permissions** use the format `module.action`, e.g. `orders.void`, `rooms.book`. Roles are admin, manager, cashier, waiter, reception, kitchen and bar (`RolesAndPermissionsSeeder`), plus storekeeper when Inventory is built (F14). Each role sees only its own screens: reception gets Rooms and its own front desk cash drawer and cash-up, and cashiers and waiters get the POS screens (`docs/prototype-spec.md` §0.7). Only admin and manager can open `/admin` (`User::canAccessPanel`); with Inventory on, the storekeeper can too, but sees only the Inventory group.
- Timezone comes from `APP_TIMEZONE` (default `Asia/Colombo`).

## Admin panel UI (Filament, always follow)
The POS screens copy the prototype. The admin panel has no prototype, so these rules (set by the client's IT owner) apply to **every admin screen in the whole application**: core screens and every module's `Filament/` screens in all features (F0–F25).
- Most rules come for free from three places, so a new screen gets them without any code of its own:
  - `AdminPanelProvider`: the panel settings, and in `boot()` the global defaults for tables (`Table::configureUsing`), sections, buttons and pop-ups (`Action`, `CreateAction`, `EditAction`), forms (`Form`), dropdowns (`Select`) and live validation (text, select and date fields);
  - `App\Core\Filament\LiveValidation`: checking each field as the user leaves it;
  - `public/css/admin.css`: the look.
- New screens must not override them per screen.
- A new look-and-feel or behaviour change for all screens goes into those places and into this section, never into one screen.
- **Fit the screen (1366×768 first) and keep scrolling to a minimum.**
  - Full content width (`AdminPanelProvider`).
  - **No Filament top bar** (`topbar(false)`) and **no global search** (`globalSearch(false)`). The dark espresso-brown sidebar runs full height:
    - its logo bar shows the hotel's emblem (`business.logo_emblem`) and the words "ADMIN PORTAL" (never the business name) on the left, and the collapse button at its end;
    - the user menu sits in its footer.
    - Collapsed, it shows icons only. Filament remembers the choice.
  - **Header bar:** each page's header is a white bar, sticky at the top, beside the logo bar and the same height (3.75rem). It holds the title, breadcrumbs under it, and the page buttons on the right.
  - Tight spacing: 1rem page padding and gaps, shorter table rows, compact sections (set for every section in `AdminPanelProvider::boot()`).
  - Breadcrumbs sit in small text (12px) just under the page title.
  - No long single-column forms.
- **Filters sit in their own card above the table, at the top of the page.**
  - The card is closed when the page loads. Its header bar ("Filters" as plain text, not a button, with the count of active filters right after it) opens and closes it on a click (`FiltersLayout::AboveContentCollapsible`).
  - Reset sits at the end of the card, bottom right (`FiltersResetActionPosition::Footer`).
  - Every table gets this from the global `Table::configureUsing`. The same call sets:
    - filters in up to 6 columns, applied as you pick them;
    - striped rows, 10 rows per page (10/25/50);
    - filters kept in the session.
  - **No search box on lists:** don't make columns `searchable()`. Filters narrow a list instead.
  - Table rows are dense (about 36px).
  - Give each list a filter for every field people narrow it by:
    - outlet, kind or purpose, status, active;
    - yes/no states such as paired, has errors or cash drawer;
    - who did it;
    - a date range (from / until, `columnSpan(2)`) for dated rows.
  - Default a filter only when one view is clearly the common one (for example, Pending for scheduled changes).
  - Lists that never pass about 10 rows (order types) get no filters.
- **Look and spacing come from `public/css/admin.css`:**
  - It is a plain CSS file, loaded by a `HEAD_END` render hook, with no Node build step, so client servers need no npm build.
  - It styles, using Filament's `fi-*` classes only: spacing, the sidebar and logo bar, the header bar and breadcrumbs, the filter card, table rows and sub text, buttons, the pop-up header and footer bands, and validation errors. The one exception is the user manual page, which has its own markup and `pos-manual-*` classes (section "User manual").
  - Never hide Filament controls or change its markup. Attributes (such as `novalidate`) are set only through Filament's own API in `AdminPanelProvider`.
  - Never add a Vite theme.
- **Fields sized to their content.**
  - Forms use a 4- or 6-column grid, with `columnSpan` set by how long the value is: codes and numbers 1 column, names 2, addresses and notes full width.
  - Keep Filament's standard input height; don't stretch short fields across the page.
  - Every dropdown (`Select`) has a search box inside it (global `Select::configureUsing` in `AdminPanelProvider::boot()`); don't call `searchable()` per screen.
  - Modals are `2xl` or `3xl`, never full screen, for short forms.
- **Pop-ups (modals) get a header band and a footer band:**
  - header: a 3px copper accent line on top, a soft copper wash, and a copper line under it;
  - the button's own icon in a filled tile (copper, or the pop-up's colour, such as red for danger) with a white icon, then a bold 16px title and any description;
  - the close button centred in the header band;
  - footer: the buttons sit in their own grey band (page colour) with a line above it, so they are set apart from the fields.
  - The body and buttons start at the window edge, laid out from the start.
  - This comes from `Action::configureUsing` (`modalIcon` = the action's icon, `modalAlignment(Alignment::Start)`) and `admin.css`. Set `modalIcon()` on an action only when the pop-up needs a different icon.
- **Validation shows as you go:**
  - every text, select and date field is checked as soon as the user leaves it or picks a value, with the same rules and messages as Save; the error clears once the value is fixed;
  - the error is small red text (11px) under the field, and the field gets a red outline and a light red fill.
  - On Save the same messages show under every failing field: forms carry `novalidate`, so the browser's own "Please fill out this field" bubble never stops the submit.
  - This comes from `App\Core\Filament\LiveValidation` (applied in `AdminPanelProvider::boot()`) and `admin.css`. Screens only declare rules on their fields; don't add `live()` or validation hooks per screen.
  - Rules that need other data (licence counts, a locked bill prefix) stay in the Action and show on Save.
- **Help goes in a tooltip** (`hintIcon(Heroicon::OutlinedInformationCircle, '…')`), not in helper text under the field. Use helper text only for something that blocks the user, such as a locked bill prefix.
- **Long settings pages:**
  - Save (Ctrl+S) and Undo changes go in the page header.
  - The level and target pickers sit in one row.
  - Groups are vertical tabs, with fields in 1 / 2 / 3 columns by screen width.
- **Small child lists** (an outlet's order types and the like) go **inside the parent's form**, as a table `Repeater` (`->table([...])`, no add, delete or reorder) in its own section above the form buttons. They save with the parent's "Save changes", through the parent's Action, which calls the child's Action for each changed row.
  - Never use auto-saving inline columns (`ToggleColumn` / `TextInputColumn`) or a relation manager below the form buttons: users don't see what is saved, and a bad value silently reverts.
- **Make it easy to read at a glance:**
  - colour-coded badges with icons for kind, status and state;
  - sub text under the main column (`->description()`, e.g. an outlet's code under its name) instead of extra columns, shown small (12px) and grey;
  - copyable codes and addresses;
  - tooltips for long values;
  - dashboard stat cards that link to their list.
- **Colours come from the hotel logo:**
  - primary is the logo's copper `#D69C6C`, as the hand-set `AdminPanelProvider::COPPER` palette;
  - gray is Stone (warm greys);
  - the sidebar is espresso brown `#241B15`, with copper for the active item.
  - No blue.
  - The status colours stay the POS prototype's: success `#127A4B`, warning `#A65A08`, danger `#B3261C`, info `#5A3FB3`.
  - Use Filament's colour names (`primary`, `success`…), never raw hex in screens.
- **Buttons:**
  - Bold text, and every button has an icon.
  - Filled buttons get a soft top light, a shadow and a 1px lift on hover. White buttons get a copper icon. Row actions are bold links with their icon.
  - Default icons come from `AdminPanelProvider::boot()`:
    - Add (`CreateAction`): plus-circle;
    - Edit: pencil-square;
    - Save / Create / submit: check-circle;
    - Cancel: x-circle.
  - Any other action sets an icon that says what it does: for example bolt for Apply now, link for Pair, link-slash for Unpair, arrow-uturn-left for Undo.
- Wording: short, plain labels, with the action as a verb ("Add a terminal", "Pair a device"). Nothing is deleted; rows are switched off.
- **Plain names, not code names** (the owner's decision, 11 Dec 2026): menus, page titles and field labels use words hotel staff already know, never the database or code name. For example, the `stations` screen is **Kitchen & bar** (one entry is a "preparation area"), `modifier_groups` are **Add-ons & choices**, a `kind` field is "Outlet type" or "Device type". Every field whose meaning is not obvious from its label gets a one-sentence tooltip (`hintIcon`) saying what it does, with an example; plain fields (Name, Active) get none. Names the approved prototype uses (such as "Terminals") stay as the prototype says.

## User manual (updated at the end, when the user asks)
- The product ships with a step-by-step user manual, in the admin portal's sidebar under **Help → User manual** (`App\Core\Filament\Pages\UserManual`). How it works, the writing style and the screenshot tool: `docs/user-manual.md`.
  - One Markdown chapter per screen or task in `backend/resources/manual/<slug>.md`, with flat front matter (title, summary, part, order, icon, roles, module, feature, screen).
  - Pictures of the real screens in `backend/public/manual/screens/`, taken by `tools/manual-screens/capture.mjs` from the shot list `backend/resources/manual/screens.json`, with numbered markers that match `[[1]]`, `[[2]]` in the text.
  - Each user sees only the chapters for their role, the screens they can open and the modules that are on; admins see all.
- **Don't update the manual during feature work** (the user's decision, 6 Dec 2026). The user will ask for the manual update once the system is finished. Until then, features add no chapters or screenshots and don't retake shots; they only keep `UserManualTest` passing (for example, when a screen class a chapter names is renamed). The F0 chapters stay as they are.
- When the user asks for the update, cover every screen and task built since the last one:
  - a new screen or task → a new chapter; a changed screen, button, field, rule or message → update the chapter, word for word as the screen says it;
  - add or update its shots in `screens.json`, take them again from the separate seeded `restaurant_pos_manual` database, and look at each picture;
  - a change to the shared admin look (`admin.css`, `AdminPanelProvider`) → take all shots again;
  - POS screens (`pos-app/`) get chapters too, with `roles` set to the staff they're for plus `manager`.
- Write for hotel staff, not developers: plain words, numbered steps, the exact button and message wording in bold, one task per section. No code or table names.
- `UserManualTest` fails on a missing screenshot, a broken chapter link, an unused shot or bad front matter.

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

## Frontend conventions (`pos-app/`)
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
php artisan queue:work --queue=default,inventory  # print jobs first, then stock taken on Send (Inventory)
php artisan migrate:fresh --seed  # rebuild DB; local admin: admin@pos.local / password (PIN 1234)
#   local POS staff PINs: Nimali 1111, Dilani 2222, Kasun 3333, Sachini 4444, Ruwan 5555 (ruwan@pos.local / password)
#   local storekeeper (admin panel, Inventory only; needs POS_MODULE_INVENTORY=true): store@pos.local / password
php artisan pos:terminal:token POS-01  # device token for a terminal (until the pairing screen exists)
php artisan test                  # run tests (Pest, incl. tests/Arch) on the separate restaurant_pos_testing DB
vendor/bin/pint                   # code style
vendor/bin/phpstan analyse        # static analysis (Larastan)
composer audit                    # known vulnerabilities in PHP packages
```
```powershell
# pos-app/ (run from pos-app/)
npm run dev                       # POS at http://localhost:5173 (proxies /api to :8000)
#   connect it once: php artisan pos:terminal:token POS-01, then in the browser console posDev.connect("<token>")
npm test                          # Vitest
npm run e2e                       # Playwright on the installed Edge (API mocked; starts Vite on :5174)
#   shared components, dev only: http://localhost:5173/__gallery
npm run lint; npm run typecheck   # oxlint, TypeScript
npm run build; npm audit
```
```powershell
# user manual screenshots: docs/user-manual.md §4.2 (seeded restaurant_pos_manual DB on :8001, then)
#   cd ../tools/manual-screens; node capture.mjs [file-prefix]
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
| Filament admin screens | Boost `search-docs` (Filament 5) + "Admin panel UI" above; the look lives in `public/css/admin.css` (the backend has no Node or Tailwind build) |
| Prototype changes (the design itself) | `frontend-design` skill (keep compact density and §3.5 UX rules); update `docs/prototype-spec.md` in the same change |
| `pos-app/` React code | `vercel-react-best-practices` skill + Frontend conventions above |
| shadcn components, theming, Tailwind in `pos-app/` | `shadcn` skill |
| Writing or updating the user manual (only when the user asks, at the end) | `docs/user-manual.md`; screenshots with `tools/manual-screens/capture.mjs` |
| At the end of the project, and before every client release | `qa-security-reviewer` agent, `/code-review`; `/security-review` for auth, payment, sync, webhooks |

## Workflow
- Build in the order of the feature map in `docs/prototype-spec.md` (F0 → F13), with one exception the owner decided on 9 Dec 2026 at the client's request: **F14 (stock basics) is built after F11 and before F12**; on 10 Dec 2026 the owner also brought **F15 (recipes and food cost)** forward, straight after F14. Then F12, F13, and F16 after F13. Use one branch per feature, and one or more chat sessions per feature, each started with `/pos-feature FNN`.
- Write a plan for each feature before building it, in `docs/features/fNN.md`. The same file holds the session log, so the next chat session can continue.
- **Keep the planning documents up to date.** Whenever a chat session makes or changes a plan, or the code changes a design decision, update the affected documents in the same branch, so future sessions start from current information:
  - architecture: `docs/architecture-plan.md`
  - database: `docs/database-plan.md` and `docs/database/schema.dbml` (tables, columns, relationships, ERD)
  - configuration: `docs/configuration-plan.md` (every setting, its default and level, rounding rules)
  - installation profile: `docs/installation-profile.md` (editions, module flags, licence, installer; IT company only)
  - inventory: `docs/inventory-plan.md` (stock, recipes, purchasing; F14–F17)
  - testing: `docs/testing-plan.md` (test kinds, the separate test database, coverage per feature)
  - user manual: not during features; only when the user asks (`docs/user-manual.md` §5)
  - UI and rules: `docs/prototype-spec.md`
  - this `CLAUDE.md`, if a convention or command changes
  - any other document the change affects
- A feature is done when it passes the §14 acceptance checks in `docs/prototype-spec.md`, compared side by side with the prototype at 1366×768, light and dark. The user manual is not part of this check: it is updated at the end, when the user asks (`docs/user-manual.md` §5).
- Write Pest/PHPUnit tests for domain rules (room overlap, merge/split, station splitting, money rounding, permissions).
- **Reviews wait for the end of the project** (the owner's decision, 8 Dec 2026, to save time and tokens):
  - Feature branches are merged without the `qa-security-reviewer` agent, `/code-review` or `/security-review`.
  - Each feature still runs its tests, Pint, PHPStan, typecheck and lint, and is merged only when they pass.
  - Whenever a feature raises an architectural or security question, ask the owner then; don't save it for the review.
  - Once the system is finished, and before every client release, run all three (`/security-review` on auth, payment, sync and webhook code).
- The full architecture plan is in `docs/architecture-plan.md`. Read it before planning a new module.
- The database plan (tables, relationships, ERD) is in `docs/database-plan.md`, with every column in `docs/database/schema.dbml`. Read both before writing migrations or models.
- POS settings (decimals, rounding, tax-inclusive prices, touch mode, receipts, shifts and so on) are listed in `docs/configuration-plan.md`. Never hard-code a value that is listed there; read it through `SettingsRepository`.
- The clickable UI prototype approved by the client is `docs/prototype/demo-bistro-pos.html` (single file, open it in a browser; images in `docs/prototype/assets/`). Its written spec is `docs/prototype-spec.md`.
