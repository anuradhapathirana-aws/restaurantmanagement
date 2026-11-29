# Restaurant POS — Project Guide

Restaurant and hotel POS. Order types are Dine-in (with tables), Takeaway, Delivery, PickMe, Uber Eats and Room service. Other features: room booking, KOT/BOT tickets to kitchen and bar printers or screens, table merge/split, and a Filament admin panel. **The POS must keep working on the restaurant LAN with no internet.**

## Deployment model (do not change)
- **Not SaaS.** Each client gets their **own server, own installation and own database**. There is no multi-tenancy and no `tenant_id`.
- The client's on-premise LAN server (`APP_MODE=edge`) is the main system.
- An optional cloud node that the client owns (`APP_MODE=cloud`) can be added for remote reports and Uber/PickMe webhooks.
- One codebase for all clients. Per-client differences come from `config/pos.php` module flags, settings, or plugin modules. **Never fork the code per client.**

## Stack
- `backend/`: Laravel 12, currently on PHP 8.2. Upgrade to PHP 8.5 and Laravel 13 before the first real client install, because PHP 8.2 security support ends in Dec 2026.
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
  - Optional modules (Rooms, Aggregators, Kds, Inventory, Loyalty, Sync) can be switched off in `config/pos.php` or `.env` (`POS_MODULE_*`). Any other module is core and always on.
  - Modules: Auth, Menu, Orders, Tables, Kitchen, Printing, Billing, Rooms, Aggregators, Reports, Sync.
- **Domain models** extend `App\Core\Models\BaseModel`, which gives ULID keys, soft deletes and `$guarded = ['id']`. Migrations use `$table->ulid('id')->primary()`, `foreignUlid(...)`, `ulidMorphs(...)`, `timestamps()` and `softDeletes()`. **Never use auto-increment IDs or `morphs()` for domain data.**
  - `App\Models\User` also uses ULIDs (it stays in `app/Models` for Laravel auth).
- **Business logic goes in single-purpose Action classes** (e.g. `FireOrderToKitchen`, `MergeTables`, `BookRoom`). Controllers stay thin. Validate with Form Requests and return API Resources.
- **Money:** `decimal(12,2)` columns, never floats. Copy price and tax onto order lines at the time of sale.
- **Concurrency:** check room availability and change table state inside `DB::transaction` with `lockForUpdate()`.
- **Audit:** log voids, discounts, refunds, merges and price changes with activitylog. Manager PIN approval is needed for voids, discounts and refunds.
- **Permissions** use the format `module.action`, e.g. `orders.void`, `rooms.book`. Roles are admin, manager, cashier, waiter, kitchen and bar (`RolesAndPermissionsSeeder`). Only admin and manager can open `/admin` (`User::canAccessPanel`).
- Timezone comes from `APP_TIMEZONE` (default `Asia/Colombo`).

## Key domain rules
- **Room availability:** an overlap exists when `start < requested_end AND end > requested_start` and status is not cancelled. Only free rooms can be booked.
- **KOT/BOT:** when an order is fired, group new lines by the menu item's `station` (kitchen/bar) and create one ticket per station. Print it and/or push it to KDS through Reverb. Items added later create new tickets. Voids print a void ticket.
- **Table merge:** move open orders into the target table's order, with an audit trail. **Table split:** move selected lines or quantities to a new order or table. Bill split is a separate feature.
- **Bill numbers:** per-terminal prefix + sequence, so they stay unique offline.

## Commands (run from `backend/`)
```powershell
php artisan serve                 # API + admin at http://localhost:8000 (/admin)
php artisan reverb:start          # WebSockets on :8080
php artisan queue:work            # print jobs etc.
php artisan migrate:fresh --seed  # rebuild DB; local admin: admin@pos.local / password (PIN 1234)
php artisan test                  # run tests
vendor/bin/pint                   # code style
```

## Environment notes (Windows / Laragon)
- Composer sometimes fails with "Could not delete … vendor/composer/…" because antivirus or the search indexer locks files. Re-run `composer install` and it usually finishes on the next attempt.
- Drive C: was almost full during setup. Check free space before installing Node/Tauri tooling.
- Laragon's Apache is the old VS16 build. PHP 8.5 needs a VS17 Apache build.

## AI tooling (Laravel Boost)
- Laravel Boost (dev dependency) provides the `laravel-boost` MCP server. It is registered in the root `.mcp.json` (for sessions started at the repo root) and in `backend/.mcp.json` (for sessions started in `backend/`).
  - Before writing migrations or models, check the real tables with `database-schema` and `database-query`.
  - Check version-specific Laravel, Filament, Sanctum and Reverb APIs with `search-docs`.
- Boost's guidelines are in `backend/CLAUDE.md` and its skills are in `backend/.claude/skills/`. Do not hand-edit the generated `<laravel-boost-guidelines>` block. Run `php artisan boost:update` instead. Where Boost's generic advice conflicts with this file, this file wins (for example, deploy to client servers, never to Laravel Cloud).

## Workflow
- Write a plan for each module before building it.
- Write Pest/PHPUnit tests for domain rules (room overlap, merge/split, station splitting, money rounding, permissions).
- Run `/code-review` before merging and `/security-review` on auth, payment, sync and webhook code.
- The full architecture plan is in `docs/architecture-plan.md`.
- The clickable UI prototype shown to the client is `docs/prototype/demo-bistro-pos.html` (single file, open it in a browser).
