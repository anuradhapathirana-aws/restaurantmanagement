# Restaurant POS: Technology & Architecture Plan

## Context
You are building a restaurant and hotel POS from scratch (the repo has only a README). It needs:
- Order types: Dine-in (with table selection), Buffet, Takeaway, Pickup, Delivery, PickMe, Uber Eats, Room service.
- Room booking, limited to rooms that are free.
- KOT/BOT tickets routed to kitchen and bar printers or screens over the LAN.
- Table merge and split.
- An Admin panel.
- **Full LAN operation when the internet is down.**

Team: PHP/Laravel and JS/TS. Devices: Windows touch POS, Android tablets, kitchen screen (KDS), and a bar screen or bar printer.

**The approved UI prototype is the build target.** [`docs/prototype/demo-bistro-pos.html`](prototype/demo-bistro-pos.html) shows every screen, and [`docs/prototype-spec.md`](prototype-spec.md) writes down every screen, rule, number and message from it, split into features F0–F13 (plus F14–F25, planned). The real POS must look and behave exactly like the prototype (§3.7).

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
| Building one prototype feature | `pos-feature` (project skill, root `.claude/skills/`) | Start each feature session with `/pos-feature F05`. It loads the spec section, the rules and the done checklist |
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
| Terminal database | **SQLite** in the Tauri app (`tauri-plugin-sql`); **IndexedDB (Dexie)** on browser and PWA devices | Menu and settings cache, the outbox of unsent actions, the bill sequence and the unsent cart. Survives a restart or power cut (§3.3a) |
| Testing | Pest, Vitest, Playwright | |
| Packaging | Linux server image / Docker for the local server (Windows bundle as a fallback) + backup scheduler | One-click client setup |

---

## 3. Architecture for future growth

### 3.1 Modular monolith
Layout: `app/Modules/<Module>/{Models,Actions,Http,Events,Policies,Database}`. Each module registers its own routes, migrations and permissions, and the license/config file can switch it on or off.

Modules:
- `Core/Licensing` (always on; lives in `app/Core/Licensing`, not in `app/Modules`, because every module check reads it)
- `Auth/Users/Roles` (PIN, shifts, cash-up)
- `Menu` (items, variants, modifiers, combos, price per order type, tax, **station routing**)
- `Orders` (`order_type`: dine_in | buffet | takeaway | pickup | delivery | pickme | ubereats | room_service)
  - **Pickup** is a takeaway collected later: name, phone and a pickup time.
  - **Buffet** is priced per guest by session (lunch or dinner, adult or child rates).
  - Buffet cover lines have no station, so they never create a KOT/BOT.
  - Extra drinks and à la carte dishes on the same bill are sent to the kitchen or bar as usual.
  - Service charge applies.
- `Tables` (floors, table map, status, **merge/split**)
- `Kitchen` (KOT/BOT tickets and their numbers; always on)
- `Kds` (optional: kitchen and bar screens, ticket status changes and their Reverb pushes; off = tickets only print)
- `Printing`
- `Billing` (bill split, discounts, service charge, multi-payment, voids/refunds with manager approval)
- `Rooms` (types, rooms, bookings, check-in/out, charge-to-room)
- `Aggregators` (Uber Eats / PickMe behind an `AggregatorDriver` interface)
- `Reports`
- `Sync` (only used with the optional cloud node)
- `Inventory` (optional add-on: stock items, locations and transfers, recipes, GRN, counts, stock taken on Send; [`inventory-plan.md`](inventory-plan.md), F14–F17)
- Later: `Loyalty`

### 3.2 Key domain rules
- **Room availability:** a booking is allowed only if no overlapping booking exists where `start < req_end AND end > req_start` and status is not cancelled. Run the check inside a transaction with a row lock so two cashiers can't double-book.
- **KOT/BOT:** when an order is fired, group new lines by the item's station and create one ticket per station, then print and/or push to KDS. Later additions create new tickets. Voids create a void ticket.
- **Table reservations with an advance** (Tables module):
  - **Booking details:** guest name and phone, date and time (30-minute slots), party size, and one or more tables whose seats cover the party.
  - A table is held from **2 hours before to 2 hours after** the booking time. The overlap check is the same as for rooms, inside a transaction with a row lock.
  - **Advance:**
    - Taken at booking by cash, card or bank transfer, with its own receipt number (`ADV-…`).
    - It is a **customer deposit (liability), not a sale**. Shift reports show it apart from sales.
    - Cash advances count in the drawer's expected cash.
  - Booked reservations appear under **Open orders → Reservations**, and today's bookings mark their tables *Reserved*.
  - **Guests arrive:**
    - *Seat* opens a dine-in order on the booked tables, carrying the guest's name, phone and note, with the advance attached.
    - The bill shows Total, *Advance paid* and **Balance due**. Payment and split use the balance.
    - When the bill is paid, the advance is recorded as "used" and the reservation is `completed`.
  - **Cancel:** refund the advance (needs a manager PIN, like every refund) or keep it as a cancellation fee.
  - **No-show:** the advance is kept.
  - **Walk-in:** a reserved table can be given to a walk-in. The booking then needs a new table (**Change tables**, same overlap check, excluding its own hold).
  - **Guest details:** name and phone are required; the booking is saved to the guest list only when the guest agrees (`guest_privacy` saved / not_saved, no anonymous bookings).
  - **Who:** `reservations.book` (book, cancel, no-show, change tables) for cashier and manager; `reservations.seat` (seat, walk-in) for every POS role.
  - If a seated reservation's order is cleared or voided, the booking goes back to *Reserved* with its advance.
  - Status is one of `booked | seated | completed | cancelled | no-show`, and every change is audited.
- **Table merge/split:** merge moves orders into one target order, with an audit trail. Split moves selected lines or quantities to a new order or table. Bill split is a separate feature.
- **Money:** `DECIMAL(12,2)`, never floats or integer cents. Snapshot price and tax onto order lines.

### 3.3 Offline and optional sync
- The local server works on its own, so being "offline" only means losing the internet. The LAN keeps working.
- Use ULID primary keys and keep an outbox table from day 1. Then adding the client's own cloud node later is easy: push transactions, pull menu and settings changes.
- Bill numbers: per-terminal prefix + sequence.
- **Hotel server unreachable** (power cut, hardware fault; rare). Screens and messages: prototype-spec §13.
  - **POS terminals keep selling** from their terminal database (§3.3a). Send and Pay go into the terminal outbox with their Idempotency-Key, and replay in order when the server is back.
  - **Kitchen tickets print straight away.** The Tauri POS prints KOT/BOT directly to the station printers (ESC/POS over TCP 9100, or USB for the POS Lite counter printer), so the kitchen keeps cooking. Kitchen screens get the tickets when the server is back. Browser and PWA tablets can't reach printers, so their tickets wait for the server.
  - **Paused:** charge to room, cash-up close, manager approvals (the PIN is checked by the server) and new sign-ins. PINs are never stored on terminals.
  - **Carry on without a PIN:** only the person signed in last on this terminal can carry on (after a lock or a restart), using the device's secure store. They get no manager approval rights until the server is back, and the server logs the session as "resumed offline".
  - **Reception is read-only:** room booking, check-in and advances need the server's row lock, so they're never done from a cache.
  - Protect the server with a UPS on the server and network switch, plus nightly backups (installer).
- **Menu and settings changed from outside the hotel** (the owner at home):
  - **With the cloud node (recommended):** the owner edits in the cloud admin panel.
    1. The cloud stores the change with a sequence number.
    2. The hotel server **pulls** it every `sync.pull_interval_seconds` (10 s) while online, into `sync_inbox`.
    3. It applies each change once and in order, through the normal Actions (validation, audit with `origin = cloud`), and bumps `catalog_versions`.
    4. After commit it broadcasts `MenuChanged` / `SettingsChanged` over Reverb.
    5. Every terminal reloads its cached menu or settings and shows "Menu updated by Ruwan Silva from outside the hotel: 2 prices changed, 1 dish added…" with **See changes**.
    - With the internet down, the change waits in the cloud and arrives when the connection is back. The hotel keeps selling on the current menu.
  - **Without a cloud node:** the owner uses a VPN (Tailscale or WireGuard) to reach the hotel server's own `/admin`. Changes are live at once. The server is never opened directly to the internet.
  - **Rules:**
    - Lines already in an order keep their price and tax (copied at the time of sale). New prices apply to items added afterwards.
    - The server always prices from its own data. A terminal sends its `catalog_versions` number, so a stale cache is detected and refreshed.
    - Which copy wins:
      - menu and settings: the latest `updated_at`; on an exact tie, the cloud;
      - sales, payments, rooms and shifts: written only on the hotel server; the cloud gets a copy.
    - **Apply from:** any menu or setting change can be scheduled (`scheduled_changes`, for example new prices from 06:00 tomorrow). The hotel server's scheduler applies it on time even with no internet.
    - Pulling and applying run as queued jobs, never inside a request or an open transaction.
  - **Keeping every terminal current** (with or without the cloud node). There is no Refresh button on the order screen. Terminals update themselves in four ways:
    1. **Push:** `MenuChanged` / `SettingsChanged` over Reverb → reload in seconds.
    2. **Reconnect:** after any Reverb or LAN drop, the terminal compares its `catalog_versions` with the server's and downloads only what changed (`GET /api/terminal/catalog?since={version}`).
    3. **Every Send and Pay:** the request carries the terminal's version. The server always prices from its own data and, when the terminal is behind, answers with a "refresh" hint.
    4. **Timer:** every `device.version_check_minutes` (5).
  - **Manual reload, rarely needed:**
    - **On the terminal:** tap the connection dot → **Terminal status** (hotel server, internet, menu version and time, settings version, last check) → **Reload menu and settings**. The open order is never touched.
    - **Admin panel → Terminals:** each terminal shows its reported `menu_version` / `settings_version` ("Up to date" / "Behind") and last seen. **Refresh** (one terminal or all) broadcasts `TerminalRefreshRequested`; the terminal reloads and shows "{manager} refreshed this terminal from the admin panel…".
- **Editions** (one codebase, presets of module flags, set by the IT company; details in [`installation-profile.md`](installation-profile.md)):
  - **Hotel:** Tables, Rooms, KDS on.
  - **Restaurant:** no Rooms.
  - **POS Lite:** no Tables, Rooms or KDS, and one counter printer for receipts and kitchen tickets; usually a single PC.
  - Add-ons: Aggregators, Sync, Inventory and later Loyalty.
  - Every module's migrations always run, so an edition upgrade is a new licence plus `pos:edition`, with no data migration.
- **Install options:**
  - **Standard:** one server on the hotel LAN, plus terminals, printers and KDS screens on the same network. Wired or Wi-Fi both count.
  - **Single PC, no network:** server and POS on one Windows PC. The POS talks to `localhost`, and the receipt and kitchen printers connect by USB. There are no waiter tablets, KDS screens or second terminal (front desk), because each extra device needs a network, even a small Wi-Fi router with no internet.
- Aggregator orders: received through a webhook on the client's cloud node and pushed to the local server. Without a cloud node, staff enter them manually or use the aggregator tablet.

### 3.3a Terminal database (what each terminal keeps)
Laravel and MySQL on the hotel server stay the only source of truth. Each terminal keeps a small database of its own so a restart, power cut or server outage never loses work. It works the same way as Toast, Square and Oracle Simphony offline modes.

| Device | Storage | How it stays safe |
|---|---|---|
| Windows touch POS (Tauri) | **SQLite** file in the app data folder (`tauri-plugin-sql`) | WAL mode with `synchronous=FULL`: every outbox write is on disk before the screen says "Saved" |
| Waiter tablet, KDS (browser / PWA) | **IndexedDB (Dexie)** | Outbox writes use `durability: 'strict'`; the app asks for persistent storage (`navigator.storage.persist()`) so the browser never clears it |

- **What it stores:** the menu, prices, modifiers, tables and settings cache (with `catalog_versions`), the **outbox** (Send, Pay and Void with their Idempotency-Key, in order), the per-terminal bill sequence, the unsent cart, and the last open-orders list.
- **Never stored:** PINs, card data, or a manager approval made on the terminal. A manager approval is always decided by the server (`POST /api/approvals`); the terminal keeps only the approval **id** it got back, with the cart line or order and in the Send outbox (F9), so a restart or a replayed Send keeps it. The id is valid only for that line or order and that value. The device token is kept in the OS secure store (Tauri), not in this database.
- **Save first, then confirm:** an action is written to the terminal database before the screen confirms it. The server answer then marks it done. A repeat after a crash is harmless because of the Idempotency-Key.
- **On start-up:** the app opens its database, tells the person what it kept ("This terminal restarted at 18:41. Nothing was lost: 1 ticket still waiting to upload…") and sends the outbox as soon as the server answers.
- **One interface:** `pos-app/src/lib/db.ts` hides the difference: SQLite under Tauri, Dexie elsewhere. Feature code never talks to either directly.
- Tickets printed directly while offline are flagged `printed_offline` in the outbox, so the server never prints them a second time.
- **Offline ticket numbers** carry the terminal's code (`terminals.ticket_prefix`, e.g. `KOT-P1-0001`), from the terminal's own sequence, so two terminals never print the same number during an outage. Bill numbers already work this way. A single-PC install keeps the normal sequence.

### 3.4 Security essentials
- Each client has an isolated server and database. A unique `APP_KEY` and DB credentials are generated at install time.
- HTTPS on the LAN (local CA installed by the installer). Device registration plus Sanctum tokens.
- Roles/permissions: admin, manager, cashier, waiter, **reception**, kitchen, bar. Each role sees only its screens (prototype-spec §0.7). Reception has Rooms and its own **front desk cash drawer, shift and cash-up** (a `desk` terminal, FD-01) for room advances and, later, check-out payments; cashiers and waiters have the POS screens and no Rooms. A cashier can still charge a bill to a checked-in room. Manager PIN for voids, discounts and refunds. Audit log (`spatie/laravel-activitylog`).
- Encrypted automatic backups (local disk + USB, or the client's own cloud storage).
- Verify webhook signatures. Rate limiting. Form Request validation. Signed license file.

### 3.5 POS UI/UX principles
- Touch-first but **compact**, so more features fit on the same POS screen later. Design for a 1366×768 touch terminal first, with a 13px base font.
  - Tap targets follow POS touch practice (Apple 44pt, Material 48dp minimum):
    - Top-level order-type tabs **52px**, with the icon above the label.
    - Categories, Send and Pay **48px**.
    - Item tiles 72px.
    - Function keys and keypad keys 40px.
    - Inputs 36px.
    - Minor controls (qty ±, remove, chips) at least **32px**.
    - Leave a gap between neighbouring targets.
  - KDS ticket item text stays larger (≥13.5px) because it is read from a distance.
- Flow: **order type → table/customer → items → fire KOT → pay**.
- The Order screen has a **function bar** grouped by job: Order (Hold, Reprint), Bill (Discount, Split, Void), Shift (Drawer, Cash-up, Customer, plus a free slot). New modules add their buttons there instead of changing the layout.
- Colour-coded floor plan; tap tables to select them, then merge. Modifier popups. Item search plus category grid.
- Every table shows its **style** (Rectangle, Round, U-shape, T-shape, Long/I-shape), set by the admin when the table is created, so the cashier knows what the guests will sit at.
  - The icon appears on floor-plan tiles, the free-tables bar and reservation chips.
  - The style name appears in the order context bar, the "table opened" message, reservation details and the Move items list.
  - Details are in `prototype-spec.md` §6.
- A server-connection indicator that is always visible.
- Friendly for busy hours and new staff:
  - **Send is non-blocking.** It shows a toast with *View tickets*, not a modal the cashier must close.
  - **Ready for the next guest:** a setting per outlet or terminal decides what the cart does after Send, Print bill and payment: keep the order, clear the cart, or clear and open the floor plan.
    - The order always stays open on its table and under Open orders until it is paid.
    - Details are in `prototype-spec.md` §2.8 and `configuration-plan.md` (orders).
  - **Undo instead of confirm** for removing or clearing items not yet sent (6 s, `orders.undo_seconds`). Sent items still need a manager PIN to void.
  - **Disabled buttons explain why** (helper line under the cart actions, tooltip on function keys).
  - A **step guide** in the cart (Type › Table/Customer › Items › Send › Pay) highlights the current step.
  - Item tiles show **how many are already in the order** ("2 in order", "2 sent + 1").
  - Search: `/` focuses it, Enter adds the item when exactly one matches, Esc clears it.
  - The cart **Total** is the largest number. Send (sapphire), Pay (green, the only green action) and Print bill (secondary) have distinct roles.
- Touch input without a physical keyboard:
  - **No permanent numpad on the order screen**, so the cart keeps its space for order lines. Numbers are keyed in pop-up keypads only when needed:
    - *Add by code*: the "123" button, or just type a digit. Key a 3-digit item code (PLU), see the dish name and price, choose the quantity, then *Add* or *Add & next*.
    - Line edit (✎): quantity, discount % and note.
    - Payment, PIN, opening float and cash count.
  - Lines that haven't been sent have − / + steppers. Tapping a dish tile again adds one more to the same line. The line flashes so the change is visible.
    - If that dish was already sent, the tap starts a new round under a "New, not sent yet" divider, and a toast explains it. The tile shows "2 sent + 1".
    - A dish with options opens its options dialog with the last unsent choices preselected, so confirming adds to that line.
    - Buffet adult/child tiles raise the guest counters.
- **The cart shows as many lines as fit.**
  - The list scrolls, with an always-visible scrollbar.
  - It opens at the latest items, and adding an item jumps to the end.
  - A bar under the list shows "N more items below". Tap it to scroll to the end.
  - The order note lives behind a Note button in the cart header. When set, it shows as the first row of the list.
  - An **on-screen keyboard** slides up when a text field is tapped (QWERTY, symbols, and a phone pad for phone fields). It shows the field name and value in its own bar, so a covered field is still readable. It can be turned off from the rail.
- Navigation is a **left rail** (Order, Tables, Rooms, Kitchen, Cash-up, network, keyboard toggle, current user/lock), which saves vertical space on 1366×768.
- **Sign-in:** staff tile + 4-digit PIN; a cashier, manager or receptionist whose cash drawer has no open shift opens one with an opening float (one shift per drawer: restaurant POS-01, front desk FD-01). Waiters can send and print bills but not take payment.
- **Billing tools:** order discount (% or amount), split bill (equal shares or by item, service and VAT shared proportionally), void order, and multi-method payment. Anything above the cashier limit asks for a manager PIN; a signed-in manager approves directly.
- **Cash-up:** count notes and coins, see expected vs counted with the difference, print an X report, and close the shift with a Z report (manager approval).
- Notifications never cover an open dialog, and at most two show at a time.

### 3.6 Performance (busy-hour speed)
The stack is fast enough. Rush-hour speed comes from these rules, built in from the start.
- **POS front end (local-first)**
  - Menu, prices, modifiers, tables and settings live in memory and the terminal database (SQLite in Tauri, IndexedDB elsewhere; §3.3a), refreshed by Reverb events.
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

### 3.7 Build the POS exactly like the prototype
- **Specification:** [`docs/prototype-spec.md`](prototype-spec.md). Each section is one feature (F0–F13), mapped to a backend module and a `pos-app/src/features/` folder, in build order.
- **Reference:** the prototype file itself. Where the spec and the prototype disagree, the prototype wins, and the spec is fixed in the same branch.
- **What gets copied exactly:**
  - Layout: 1366×768, rail + 136px categories + menu + 376px cart.
  - Design tokens (colours light/dark, IBM Plex fonts, radius) and touch sizes.
  - Every flow, and the wording of every button, toast, hint and error.
- **What becomes real:**
  - Prices, tax and service rates, the discount limit, buffet sessions, tables, rooms, printers, branding, and the receipt address become **admin settings** or **seeded data**. The prototype's values are the seed.
  - Items marked **[demo only]** in the spec are not built (demo PIN hints, outage simulation, "Fill with expected").
- **One feature per branch** (`feature/f05-kitchen-display`), built over one or more chat sessions with the `pos-feature` skill. A feature is done when it passes the spec's §14 acceptance checks.
- **Prototype changes** are made in the prototype and the spec first. Then the feature is built or updated to match.

### 3.8 Configuration (settings)
- Every per-client value lives in the `settings` table at three levels: **installation → outlet → terminal**. The lowest level that has a value wins.
- Each setting is declared once in code (type, default, allowed scopes), so adding one needs no migration, and an optional module brings its own settings group.
- Terminals get their settings through `GET /api/terminal/config`, cache them offline, and refresh them on a Reverb `SettingsChanged` event. The same response tells the terminal where to connect to Reverb (`realtime`: public app key, host, port, scheme; never the secret), because one `pos-app` build serves every client.
- Money uses configurable decimals and a rounding mode, an optional cash rounding, and tax rounded per bill or per line. Prices can be tax-exclusive (default) or tax-inclusive.
- **Touch and non-touch terminals:** `device.input_mode` is set per terminal. Only the touch screen from the approved prototype is built now. A separate **compact screen for non-touch (mouse and keyboard) terminals** will be designed later, in the prototype and spec first.
- Full catalogue and rules: [`configuration-plan.md`](configuration-plan.md).

---

## 4. Phased roadmap
Each phase is built as the features in the feature map of [`prototype-spec.md`](prototype-spec.md) (F0–F25), one feature per branch and chat session. Features marked **prototype first** are designed in the prototype, with the client's OK, before they are built.

| Phase | What | Prototype features |
|---|---|---|
| 1. Foundation | Laravel + React repo, module skeleton, auth/roles/PIN, license/feature flags, ULIDs, CI, design tokens and shared components | F0, F1 |
| 2. Menu + Orders + Tables | Order screen and cart, order types, buffet, floor plan with merge/split/move, free-tables bar, open orders and hold; sold-out dishes (prototype first) | F2, F3, F4, F6, F7, F13, F20 |
| 3. Kitchen | KOT/BOT, printing, KDS/Bar screen (Reverb); Windows desktop app with direct printing | F5, F21 |
| 4. Billing | Line edit, discounts, voids, approval, payment, split bill, receipts, reservations with advance, shifts and cash-up; then refunds of paid bills (prototype first) | F9, F10, F8, F11, F19 |
| 5. Rooms | Availability search, booking, check-in, charge-to-room; then check-out and the room bill (prototype first) | F12, F18 |
| 6. Installer | `pos:install` / `pos:edition`, backups and the update mechanism for client servers | F22 |
| 7. Reports and integrations | Admin reports, then the optional client cloud node + sync, then Aggregators | F23, F25, F24 |
| 8. Inventory | Stock basics and retail first, then recipes and food cost, purchasing, touch screens ([`inventory-plan.md`](inventory-plan.md)) | F14, F15, F16, F17 |
| 9. Later | Accounts payable, loyalty (the Customer key in F2), owner mobile app | – |

**Admin panel (Filament)** screens are built alongside each feature, for the data it needs:
- menu, categories, codes and options (F2);
- tables and sections, with each table's seats and **style** (Rectangle, Round, U-shape, T-shape, Long/I-shape) (F6);
- buffet sessions and prices (F4);
- settings: tax, service, discount limit, branding, receipt address (F0/F10);
- terminals (register, prefixes, versions, Refresh) and About this installation (F0, Refresh in F13);
- printers (F5);
- staff and photos (F1);
- rooms (F12);
- inventory: stock items, locations, suppliers, GRN, transfers, adjustments, counts, recipes (F14–F16).

## 5. Repo layout
```
restaurantmanagement/
  backend/     Laravel 13 (API + Filament admin + Reverb + print service)
  pos-app/     React+TS (POS, waiter tablet, KDS/Bar routes)
  desktop/     Tauri shell for Windows POS
  installer/   client server setup, backup, update scripts
  docs/        architecture-plan.md, prototype-spec.md, prototype/ (approved UI), ADRs
  CLAUDE.md
```

## Verification (during development)
- Pest tests: room overlap, merge/split, KOT station splitting, money rounding, permission checks.
- LAN drill: disconnect the internet and confirm ordering, KOT/BOT printing, KDS and billing all still work.
- Fresh-install test of the installer on a clean Windows machine. Upgrade test from the previous release with data kept.
- k6 peak load test (20 terminals) against the budgets in §3.6.
- Run the `qa-security-reviewer` agent and `/security-review` before each release.
