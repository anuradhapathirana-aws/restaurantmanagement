# Restaurant POS: Technology & Architecture Plan

## Context
You are building a restaurant and hotel POS from scratch (the repo has only a README). It needs:
- Order types: Dine-in (with table selection), Takeaway, Delivery, PickMe, Uber Eats.
- Room booking, limited to rooms that are free.
- KOT/BOT tickets routed to kitchen and bar printers or screens over the LAN.
- Table merge and split.
- An Admin panel.
- **Full LAN operation when the internet is down.**

Team: PHP/Laravel and JS/TS. Devices: Windows touch POS, Android tablets, kitchen screen (KDS), and a bar screen or bar printer.

**Decision: this is not SaaS.** Each client gets their **own server and their own installation and database**. No client data is ever shared or stored with other clients.

---

## 0. Deployment model: one installation per client
```
 ┌──────────────── Client A premises (own server, own DB) ────────────────┐
 │  Local POS Server (mini PC, Linux preferred)                           │
 │  Laravel app · MySQL · Reverb WebSockets · Print service · Admin panel │
 │     ▲             ▲               ▲                  ▲                 │
 │  Windows POS   Android tablets   Kitchen KDS     KOT/BOT printers      │
 │  (Tauri app)   (PWA/Capacitor)   Bar screen      (ESC/POS :9100)       │
 └───────────────────────────────▲────────────────────────────────────────┘
                                 │ optional, only if client wants it
                 ┌───────────────┴──────────────────┐
                 │ Client A's OWN cloud VPS (opt.)  │  remote admin/reports,
                 │ same app, APP_MODE=cloud          │  Uber/PickMe webhooks,
                 └──────────────────────────────────┘  off-site backup
```
- **The local server is the main system.** Everything runs on the restaurant LAN, so it works with no internet.
- **Optional cloud node:** only for clients who want remote reports, an owner dashboard, or aggregator webhooks. It belongs to that client alone (their own VPS) and syncs with their local server only.
- **One codebase, many installations.** Never fork per client. Per-client differences come from:
  - a **license/config file per installation** that turns modules on or off (`rooms`, `aggregators`, `kds`, `inventory`, …)
  - **settings** (tax, service charge, receipt layout, printer routing)
  - optional **client plugin modules** for truly custom logic
- **Updates:** versioned releases (Git tags). Each client server pulls or installs the release, and the installer runs migrations and keeps a backup.
- There is no `tenant_id` and no tenant scoping, which keeps the design simpler. The data risk you're worried about can't happen.

---

## 1. Claude Code skills to use (the ones that actually exist in your setup)
| Need | Skill / tool | How to use it |
|---|---|---|
| Project memory/conventions | `/init` → **CLAUDE.md** | Write down the stack, folder layout and coding rules so every session follows them |
| Backend structure / code quality | `/code-review`, `/simplify` | Run on every feature branch before merging |
| Security | `/security-review` | Run on auth, payments, sync, webhooks and installer code |
| UI/UX mockups, explainers | `artifact-design`, `artifact-diagramming` | Prototype POS screens, table maps and flows before coding |
| Reports/dashboards | `dataviz` | Sales, item and shift report charts |
| Planning large features | Plan mode + Plan/Explore agents | One plan per module |
| Custom project skills | `skill-creator` | Build your own skills: `laravel-module` (scaffold a module the house way), `pos-print-template`, `client-release` (package and upgrade a client install) |
| Running/verifying | `/run` | Start the app and check changes |
| POS UI design | `frontend-design` (Anthropic) | Hierarchy, copy and layout for POS screens. Installed in the root `.claude/skills/` so it applies to `pos-app/` and `docs/prototype/` |
| React performance | `vercel-react-best-practices` (Vercel) | Re-renders, memoising, bundle size in `pos-app/` |
| Components | `shadcn` (shadcn/ui) | Correct shadcn + Tailwind usage once `pos-app/` uses shadcn |
| QA / security gate | `qa-security-reviewer` agent (`.claude/agents/`) | Dependency audit, static analysis, tests, OWASP + structure review before merge and release |
| Deeper security audits (optional) | Trail of Bits skills (`/plugin marketplace add trailofbits/skills`), an OWASP Top 10 / ASVS skill | Add later. Read each one first: a third-party scan flagged a prompt-injection risk in one Trail of Bits package |

Rules for third-party skills: read every `SKILL.md` and bundled script before installing, prefer official publishers, and skip animation-focused skills (a POS should feel instant, not animated).

---

## 2. Recommended stack
| Layer | Choice | Why |
|---|---|---|
| Backend | **Laravel 13 (PHP 8.5)**, REST API | Your team knows it. Queues, events, broadcasting and auth are built in |
| Database | **MySQL 8** | Fits Laragon and is reliable for one database per client |
| Real-time | **Laravel Reverb** (WebSockets) | Live table status, KDS and order push on the LAN, with no internet needed |
| App server | **Laravel Octane (FrankenPHP)** + OPcache | Keeps the app in memory: ~5–10ms per request instead of 30–80ms |
| Queue/cache | **Redis**: required in production; DB queue in development only | Print jobs, sync jobs, cache, sessions, Reverb scaling |
| POS front end | **React + TypeScript + Vite**, Tailwind, shadcn/ui, TanStack Query, Zustand | Fast touch UI. Your team knows JS/TS |
| Windows POS shell | **Tauri** (Electron is the alternative) | Kiosk mode, local printing, cash drawer, auto-update |
| Android tablets | Same React app as a **PWA**, or wrapped with **Capacitor** | One UI codebase |
| KDS / Bar screen | Same React app, `/kds?station=kitchen\|bar` | No separate app |
| Admin panel | **Filament 5** (Laravel) | Menus, users, rooms, printers, reports |
| Printing | Server print service using **ESC/POS** over TCP 9100 (`mike42/escpos-php`) | KOT/BOT sent to network printers by station |
| Auth | **Sanctum** device tokens + cashier PIN + `spatie/laravel-permission` | Fast cashier switching with control over who can do what |
| Terminal safety buffer | IndexedDB (Dexie) | Holds orders for a short time if the local server is briefly unreachable |
| Testing | Pest, Vitest, Playwright | |
| Packaging | Linux server image / Docker for the local server (Windows bundle as a fallback) + backup scheduler | One-click client setup |

---

## 3. Architecture for future growth

### 3.1 Modular monolith
Layout: `app/Modules/<Module>/{Models,Actions,Http,Events,Policies,Database}`. Each module registers its own routes, migrations and permissions, and the license/config file can switch it on or off.

Modules:
- `Licensing/Features`
- `Auth/Users/Roles` (PIN, shifts, cash-up)
- `Menu` (items, variants, modifiers, combos, price per order type, tax, **station routing**)
- `Orders` (`order_type`: dine_in | takeaway | delivery | pickme | ubereats | room_service)
- `Tables` (floors, table map, status, **merge/split**)
- `Kitchen` (KOT/BOT, KDS states)
- `Printing`
- `Billing` (bill split, discounts, service charge, multi-payment, voids/refunds with manager approval)
- `Rooms` (types, rooms, bookings, check-in/out, charge-to-room)
- `Aggregators` (Uber Eats / PickMe behind an `AggregatorDriver` interface)
- `Reports`
- `Sync` (only used with the optional cloud node)
- Later: `Inventory`, `Loyalty`

### 3.2 Key domain rules
- **Room availability:** a booking is allowed only if no overlapping booking exists where `start < req_end AND end > req_start` and status is not cancelled. Run the check inside a transaction with a row lock so two cashiers can't double-book.
- **KOT/BOT:** when an order is fired, group new lines by the item's station and create one ticket per station, then print and/or push to KDS. Later additions create new tickets. Voids create a void ticket.
- **Table merge/split:** merge moves orders into one target order, with an audit trail. Split moves selected lines or quantities to a new order or table. Bill split is a separate feature.
- **Money:** `DECIMAL(12,2)` or integer cents, never floats. Snapshot price and tax onto order lines.

### 3.3 Offline and optional sync
- The local server works on its own, so being "offline" only means losing the internet. The LAN keeps working.
- Use ULID primary keys and keep an outbox table from day 1. Then adding the client's own cloud node later is easy: push transactions, pull menu and settings changes.
- Bill numbers: per-terminal prefix + sequence.
- Aggregator orders: received through a webhook on the client's cloud node and pushed to the local server. Without a cloud node, staff enter them manually or use the aggregator tablet.

### 3.4 Security essentials
- Each client has an isolated server and database. A unique `APP_KEY` and DB credentials are generated at install time.
- HTTPS on the LAN (local CA installed by the installer). Device registration plus Sanctum tokens.
- Roles/permissions. Manager PIN for voids, discounts and refunds. Audit log (`spatie/laravel-activitylog`).
- Encrypted automatic backups (local disk + USB, or the client's own cloud storage).
- Verify webhook signatures. Rate limiting. Form Request validation. Signed license file.

### 3.5 POS UI/UX principles
- Touch-first but **compact**, so more features fit on the same POS screen later. Design for a 1366×768 touch terminal first, with a 13px base font.
  - Tap targets: main actions (Send, Pay, item tiles, categories, keypads) at least **40px**; tabs and inputs 36px; minor controls (qty ±, remove, chips, function bar) at least **32px**.
  - KDS ticket item text stays larger (≥13.5px) because it is read from a distance.
- Flow: **order type → table/customer → items → fire KOT → pay**.
- The Order screen has a **function bar** (Hold, Reprint KOT/BOT, Open drawer, Discount, Split bill, Void order, Customer, Cash-up, plus free slots). New modules add their buttons there instead of changing the layout.
- Colour-coded floor plan with drag-to-merge. Modifier popups. Item search plus category grid.
- A server-connection indicator that is always visible.
- Friendly for busy hours and new staff:
  - **Send is non-blocking.** It shows a toast with *View tickets*, not a modal the cashier must close.
  - **Undo instead of confirm** for removing or clearing items not yet sent (5 s). Sent items still need a manager PIN to void.
  - **Disabled buttons explain why** (helper line under the cart actions, tooltip on function keys).
  - A **step guide** in the cart (Type › Table/Customer › Items › Send › Pay) highlights the current step.
  - Item tiles show **how many are already in the order**. A **quick-qty** strip (×2 ×3 ×5) sets the next tap.
  - Search: `/` focuses it, Enter adds the item when exactly one matches, Esc clears it.
  - The cart **Total** is the largest number. Send (accent), Pay (primary) and Print bill (secondary) have distinct roles.

### 3.6 Performance (busy-hour speed)
The stack is fast enough. Rush-hour speed comes from these rules, built in from the start.
- **POS front end (local-first)**
  - Menu, prices, modifiers, tables and settings live in memory and IndexedDB (Dexie), refreshed by Reverb events.
  - Adding items, quantities, modifiers and notes are instant local changes. Only Send, Bill, Pay and Void call the server.
  - Optimistic updates (TanStack Query), rolled back if the server rejects.
  - The POS screen is never server-rendered (Blade, Livewire or Filament). Filament is for admin only.
- **API and server**
  - Laravel Octane (FrankenPHP) with OPcache in production.
  - Redis for queue, cache, sessions and Reverb scaling. The DB queue is for development only.
  - Production client servers run Linux (Ubuntu mini PC or Docker). Windows/Laragon is for development.
- **Database**
  - `Model::preventLazyLoading()` outside production. Eager-load in API Resources.
  - Index every foreign key and hot filter: order status/table, booking dates, ticket station/status.
  - Keep `lockForUpdate` short and on a single row. No printing or HTTP calls inside a transaction.
- **Printing and side effects**
  - KOT/BOT, receipts, sync and webhooks run as queued jobs, so the cashier never waits for a printer.
  - Failed prints retry with backoff and raise an alert on the POS and KDS.
- **Safety under load**
  - Every terminal write (Send, Pay, Void, Merge) carries an `Idempotency-Key` header (a ULID made on the device). The server stores the key with its result, so a double-tap or retry returns the first result instead of creating a duplicate.
- **Budgets (tested before each release)**
  - Tap to screen update < 50 ms.
  - LAN API p95 < 100 ms.
  - Send to KOT printed or on the KDS < 2 s.
  - k6 load test simulating 20 terminals at peak.

---

## 4. Phased roadmap
1. **Foundation:** Laravel + React repo, CLAUDE.md, module skeleton, auth/roles/PIN, license/feature flags, ULIDs, CI.
2. **Menu + Orders + Tables** (incl. merge/split).
3. **KOT/BOT + Printing + KDS/Bar screen** (Reverb).
4. **Billing, payments, shifts, receipts.**
5. **Rooms:** availability search, booking, charge-to-room.
6. **Installer + backups + update mechanism** for client servers.
7. **Admin reports**, then **Aggregators** and the optional client cloud node + sync.
8. Later: inventory/recipes, loyalty, owner mobile app.

## 5. Repo layout
```
restaurantmanagement/
  backend/     Laravel 12 (API + Filament admin + Reverb + print service)
  pos-app/     React+TS (POS, waiter tablet, KDS/Bar routes)
  desktop/     Tauri shell for Windows POS
  installer/   client server setup, backup, update scripts
  docs/        architecture, ADRs
  CLAUDE.md
```

## Verification (during development)
- Pest tests: room overlap, merge/split, KOT station splitting, money rounding, permission checks.
- LAN drill: disconnect the internet and confirm ordering, KOT/BOT printing, KDS and billing all still work.
- Fresh-install test of the installer on a clean Windows machine. Upgrade test from the previous release with data kept.
- k6 peak load test (20 terminals) against the budgets in §3.6.
- Run the `qa-security-reviewer` agent and `/security-review` before each release.
