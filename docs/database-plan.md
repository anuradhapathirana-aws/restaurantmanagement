# Restaurant POS: Database Plan

**Status:** draft for review, Dec 2026.
**Column-level schema:** [`docs/database/schema.dbml`](database/schema.dbml). It has every column, type, index and note. Paste it into dbdiagram.io or drawdb.app for an interactive diagram.
**Related:** [`configuration-plan.md`](configuration-plan.md) (settings, rounding, device modes), [`architecture-plan.md`](architecture-plan.md) §3, [`prototype-spec.md`](prototype-spec.md) feature map (F0–F25), [`inventory-plan.md`](inventory-plan.md) (F14–F17), `CLAUDE.md` (backend conventions).

This file explains **why** the tables look the way they do, and gives the ERD. The DBML file is the exact column list. When a table changes, update both files in the same branch.

---

## 1. Decisions taken (Dec 2026)

| Topic | Decision |
|---|---|
| Outlets | **Added now.** One hotel can run several outlets (main restaurant, pool bar, room service), each with its own tables, stations, printers, terminals, shifts and reports. One default outlet is seeded. |
| Customers | **Shared `customers` table** (Option B). Orders, reservations and room bookings point to it with an optional `customer_id`, and still keep their own copy of the name and phone. |
| Guests who won't share details | **Three privacy levels on every guest-facing record** (§4). A bill can always be made without saving personal data. |
| Room booking | **One booking can hold several rooms, with a folio.** The room bill (nights, room service, payments) is settled at check-out in the POS (F18, prototype first). |
| Stations | **Configurable** (`stations` table; the admin panel calls them **Kitchen & bar**, one entry a "preparation area"): kitchen and bar are seeded, and more can be added (pastry, grill…), each with its own ticket prefix and printer. |
| Prices | **Price per order type and per outlet** (`menu_item_prices`, optional overrides). |
| Tax | **Tax rate per item** (`tax_rates`). VAT 18% is the seeded default. |
| Inventory | **Planned in [`inventory-plan.md`](inventory-plan.md)** (F14–F17, Dec 2026): main store → kitchen / bar / pool bar with transfers, an append-only stock ledger, recipes, stock taken **on Send**, PO optional, department issues for hotel consumables. Hooks on core tables: `menu_items.track_stock`, `stations.stock_location_id`, `outlets.default_stock_location_id`, `order_lines.cost_total`, `reasons.stock_action`. |
| Bought-in items | **Sell now, stock later.** `menu_items.kind = retail` (milk packet, bottled water, soft drinks), with an optional `cost_price` and an optional unique `barcode` for scanning. **One sellable unit per item** ("Water 500ml" and "Water 6-pack" are two items). Sold at the restaurant counter (no station, so no ticket), the bar (station Bar, so a BOT tells the barman to hand it out) and the room minibar (charged to the room). |
| Configuration | **Key/value `settings` with 3 levels** (installation → outlet → terminal), declared in code. Full catalogue in [`configuration-plan.md`](configuration-plan.md). |
| Rounding | Configurable money decimals and rounding mode, optional **cash rounding** (`orders.rounding_amount`, `payments.rounding_amount`), and tax rounded per bill (default) or per line. |
| Tax-inclusive prices | Setting `tax.prices_include_tax`, default **off** (as in the prototype). |
| Touch / non-touch | Per-terminal `device.input_mode`. Only touch is built. A compact non-touch screen will be designed later. |

---

## 2. Rules every table follows

1. **Keys.** ULID primary keys (`$table->ulid('id')->primary()`), `foreignUlid()->constrained()`, and `ulidMorphs()` for polymorphic links. **Never auto-increment IDs or `morphs()`.** Pure pivot tables use a composite primary key.
2. **Every foreign key and every hot filter is indexed** (order status, ticket station/status, booking dates, reservation hold window). These indexes are listed in the DBML.
3. **Enums are `VARCHAR` + a PHP backed enum** (`App\Modules\Orders\Enums\OrderStatus`…), never a MySQL `ENUM`. A new status means changing the PHP enum, with no `ALTER TABLE` on client servers.
4. **Admin-managed lists are tables**, not code: stations, payment methods, reasons, tax rates, buffet sessions, room types, order-type settings. Each client changes them in Filament, and the code is never forked.
5. **Money is `DECIMAL(12,2)` and rates are `DECIMAL(5,2)`.** No floats anywhere.
6. **Snapshots.** An order line copies the dish code, name, station, unit price, option names and prices, and the tax rate at the time of sale. Orders copy the service rate and guest details. A later menu or price change never alters an old bill.
7. **Money records are append-only.** `payments`, `receipts`, `advances`, `approvals`, `kitchen_tickets`, `room_folio_entries` and `shift_reports` have no soft delete and no update of amounts. Mistakes are fixed with a void, a reversal, a refund or an adjustment row.
8. **Soft deletes only on master data** (menu, tables, rooms, users, printers, customers), so history keeps its links.
9. **Delete rules.** `RESTRICT` by default. `CASCADE` only on rows owned by a parent: line modifiers, ticket lines, split parts, pivots, cash counts, tax lines.
10. **Who did it.** Business rows carry `opened_by`, `sent_by`, `received_by` and `approved_by` (FKs to `users`). activitylog records before/after changes. `approvals` records every manager PIN decision.
11. **Totals are calculated by the server.** `RecalculateOrder` rebuilds `orders.*_amount`, `order_tax_lines` and the split parts. Totals sent by the client are ignored.
12. **No outside work inside a transaction.** Printing, Reverb broadcasts, sync and webhooks happen after commit (queued jobs, `afterCommit`).

---

## 3. Security in the data layer

| Data | How it is protected |
|---|---|
| Staff PIN | `users.pin` stores only a hash (already the case). `POST /auth/pin` is throttled. |
| NIC / passport (rooms) | `room_bookings.id_document_no` uses the `encrypted` cast (APP_KEY). It is never shown in lists or logs. |
| Card payments | Only the method and an optional reference are stored. **No card numbers, ever.** |
| Customer personal data | Stored only when the guest agrees (§4). `AnonymiseCustomer` blanks the personal fields on request and keeps the sales history. |
| Duplicate writes | `idempotency_keys` (unique per terminal + key). A repeated Send, Pay, Void or Merge returns the first result. |
| Number collisions offline | `document_sequences` with a per-terminal bill prefix (`B01-`), taken under a short row lock. |
| Device access | Sanctum device token per `terminals` row + the staff PIN. A lost tablet is blocked by deactivating its terminal. |
| Permissions | spatie roles/permissions (`orders.void`, `billing.refund`…). `approvals.approved_by` must hold the right permission, and the server checks it. |
| Audit | activitylog on voids, discounts, refunds, merges, price changes and settings. The `approvals` table can't be edited. |
| SQL injection / mass assignment | Eloquent only, `BaseModel::$guarded = ['id']`, and Form Requests whitelist fields. Money and totals are never taken from the request. |

---

## 4. Guests who don't want to share personal details

Every guest-facing record (`orders`, `table_reservations`, `room_bookings`) has a **`guest_privacy`** column:

| Value | What the cashier picks | What is stored |
|---|---|---|
| `saved` | "Save to guest list" (the guest agrees) | A `customers` row is found by phone or created. `customer_id` is set, and the name and phone are also copied onto the record. |
| `not_saved` | "Use for this order only" | The name, phone and address are kept **only on this record** (needed for delivery, or to call the guest). No `customers` row is created or linked. A nightly job blanks these fields after N days (`privacy.unsaved_details_days`, default 30). Amounts stay. |
| `anonymous` | "No details" | No name, phone or address. The record is shown by its number ("Guest RS-0012", "Takeaway A-0131"). The bill and receipt print **"Guest"**. |

**Where each level is allowed** (checked by the Form Request and the Action):

| Record | `saved` | `not_saved` | `anonymous` | Notes |
|---|---|---|---|---|
| Dine-in, Buffet | yes | yes | **default** | A table needs no guest details. |
| Takeaway, Pickup | yes | yes | yes | Pickup is collected by order number. |
| Delivery | yes | yes | no | The rider needs a phone and address. |
| PickMe, Uber Eats | – | – | always | Only `external_ref` is stored; the platform holds the guest data. |
| Room service | – | – | – | Linked to the room booking. |
| **Table reservation** | yes | yes | **yes (new)** | An anonymous booking has a non-personal `label` (e.g. "Party of 6") and is identified by **RS number + advance receipt**. Refunding its advance needs the printed `ADV-` receipt to be shown. |
| Room booking | yes | yes | **no** | Hotels usually must register their guests (police / tourism rules). **Confirm with the client.** |

**Example: a guest wants a table but won't give details.** The cashier picks "No details" and enters a label "Party of 4". They take the advance; the receipt `ADV-000232` prints for `RS-0013`, with no name and no phone. On arrival the guest shows the receipt, and the cashier seats `RS-0013`. The final bill says "Guest" and deducts the advance.

> **Order types: designed and built in F3 (Dec 2026, owner's choice).** The prototype and spec §3.1 now show one **Save to guest list** chip on Takeaway, Pickup and Delivery: no details = `anonymous`, details typed = `not_saved`, chip on = `saved` (found by `phone_normalized`, or added). A phone that matches a saved guest offers their details. `ApplyOrderGuest` sets the level at Send (F5); `OrderGuestRules` holds the per-type fields and required details.
>
> **Reservations (F8, owner 9 Dec 2026):** the Reserve dialog gets the same **Save to guest list** chip (prototype and spec updated first). Name and phone stay required, so a booking is `saved` or `not_saved`; anonymous bookings are not offered for now.

---

## 5. Modules and their tables

Columns are in the DBML. This section gives the purpose and the rules that aren't obvious.

### 5.1 Core / system
- **`outlets`**: a selling point inside one hotel. It is *not* a tenant; all outlets share one database and one menu.
- **`settings`**: key/value JSON by `group` + `key`, at three levels (`scope` = global / outlet / terminal, `scope_ref` = '' or the ULID). The terminal value wins over the outlet's, which wins over the global one, which wins over the default in code. Only changed values are stored. Every setting, with its default, is listed in [`configuration-plan.md`](configuration-plan.md) §4.
- **`outlet_order_types`**: which order-type tabs an outlet shows, and the **service charge rate** for each (10% for dine-in, buffet and room service in the seed).
- **`terminals`**: POS-01, the front desk (FD-01, kind `desk`), waiter tablets and KDS screens. Owns the Sanctum device token and the `bill_prefix`.
  - **Pairing** (F0): Admin → Terminals → **Pair a device** makes a one-time 6-digit code (10 minutes, stored only as an HMAC). The device sends it once to `POST /api/terminal/pair` and gets its token; pairing again revokes the old token. The device's "Connect this terminal" screen is designed in the prototype first.
  - The front desk has **its own cash drawer, shift and cash-up**. Reception's room advances (and, later, check-out payments) go to the front desk shift, never the restaurant till.
- **`document_sequences`**: every human-readable number (A-0119, KOT-0038, B01-001087, ADV-000231, RS-0012, BK-0230, Z-0042).
- **`idempotency_keys`**, **`sync_outbox`**: see §3 and architecture-plan §3.3.
- **`sync_inbox`**: changes pulled **from** the cloud node (menu and settings edited by the owner from outside). Each row is applied once, in order (`cloud_seq`), through the normal Actions. Applied and skipped rows stay for audit.
- **`scheduled_changes`**: a menu or settings change with an **Apply from** time ("new prices from Sun 6 Dec, 06:00"). A scheduler job applies due rows, then broadcasts. Status `pending | applied | cancelled | failed`.
- **`catalog_versions`**: one counter per outlet and kind (`menu`, `settings`, `tables`). Any change bumps it. A terminal sends its version with each order, and the server knows whether the terminal's cached menu is current.
- **Which copy wins** for menu and settings rows (`menu_*`, `modifier_*`, `tax_rates`, `settings`…): the latest `updated_at` (servers on NTP time); on an exact tie, the cloud. These rows carry `updated_by` and `origin` (`edge | cloud`). Sales, payments, rooms and shifts are only ever written on the hotel server.

### 5.2 Staff, shifts and cash-up (F1, F11)
- `users` **already exists** (ULID, hashed `pin`). F1 adds `short_name`, `phone`, `photo_path` (private disk, uploaded with consent), `pin_lookup`, `pin_length` (the PIN pad checks at the person's own length) and `default_outlet_id`, and makes `email` optional (only admin and manager sign in to the admin panel).
  - `pin_lookup`: a keyed HMAC of the PIN (app key). Admin → Staff uses it to refuse a PIN another active person at the same outlet uses; F9 uses it to find the manager behind an approval PIN. Sign-in still checks the bcrypt `pin`.
- `outlet_user`: which outlets a person may sign in to.
- `staff_sessions` (F1): one row per PIN sign-in on a terminal. The POS sends `{id}|{secret}` in `X-Staff-Session` beside its device token; only the secret's SHA-256 is stored. One open session per terminal: the next sign-in ends the last (`replaced`). It also ends on Lock, when the person is switched off (`admin`), and after `pos.auth.session_max_hours` (16, `expired`). `resumed_offline_at` is for F13's Carry on.
- `shifts`: one open shift per terminal. **Expected cash** = opening float + cash payments − change + cash advances taken − cash advances refunded (all for this shift).
- `shift_cash_counts` (one row per denomination), `cash_drawer_events` (no-sale), `shift_reports` (frozen X/Z snapshot JSON, so a reprinted Z report never changes).
  - **Built in F11:** `CloseShift` locks the shift, needs a `close_shift` approval whose subject is the shift (`approvals.approvable_type = shift`), writes the count rows, `expected_cash`, `counted_cash`, `difference`, the Z number (global sequence) and the Z snapshot, and ends the terminal's staff sessions (`end_reason = shift_closed`). An X report has no number of its own (`number` null); its paper shows the Z number the shift will get. All three tables are append-only (`CoreModel`). The drawer comes from the terminal's kind (`desk` = front desk).

### 5.3 Customers
- `customers`: looked up by `phone_normalized` (unique). It is created only with `guest_privacy = saved`. Loyalty (phase 8) will add `loyalty_accounts` and `loyalty_transactions` on top, with no change here.

### 5.4 Menu (F2, F4)
- `menu_categories` → `menu_items` (unique 3-digit `code`; optional unique `barcode`).
- **Bought-in (retail) items** are ordinary menu items with `kind = retail`. They use the same price, tax and price-per-order-type rules as food.
  - Where they go is set per outlet in `menu_item_outlet.station_id`: none for the counter, where the cashier hands the item over, or Bar when the bar keeps the fridge.
  - **Minibar:** used items found at check-out or room cleaning are entered as a Room service order and paid with **Charge to room**, so they land on the folio. No new table is needed. The quick minibar entry screen is not in the prototype yet (open question 6).
  - `cost_price` is a simple reference cost for profit reports until Inventory is on. With Inventory, the real cost comes from stock (`order_lines.cost_total`).
- `menu_item_outlet`: whether a dish is **sold at an outlet**, which **station** makes it there, whether it is sold out, and its **Popular** position. Popular is not a category.
- `menu_item_prices`: optional overrides. Resolution order: (outlet + order type) → (order type) → (outlet) → `menu_items.base_price`.
- `modifier_groups` → `modifiers`, linked to dishes by `menu_item_modifier_group`.
- `tax_rates` per item. `is_default` marks the rate new dishes start with (exactly one; not a setting).
- **Built in F2:** every table above except `buffet_sessions` (built in F4). `stations.stock_location_id` is a plain indexed ULID until F14 adds its foreign key. The prototype's menu is seeded on every installation (`MenuSeeder`, decision F2 D7).
- `buffet_sessions` + `buffet_session_rates`: a session maps adult/child to a **cover menu item** (codes 801–804), so covers are ordinary order lines with no station.
- **Built in F4** (Menu module, beside the dishes they point at): `buffet_sessions` (with `updated_by` / `origin` like the other admin-managed menu rows) and `buffet_session_rates` (a link row, removed outright: `CoreModel`), plus the `orders.buffet_session_id` foreign key. Active sessions of one outlet may not overlap. `ApplyBuffetCovers` (Orders) turns an order's session and counters into its cover lines (`kind = buffet_cover`, `guest_kind`, the Buffet price and tax copied, no station); Send and Hold (F5, F13) call it. A cover that goes (a counter at 0, another session) is **voided**, never deleted, and logged (`activity('orders')`, event `buffet_covers_removed`, counts before and after). One active session per cover dish, and adult and child dishes differ. Seeded by `BuffetSessionSeeder`: Lunch 12:00–15:30 (801 / 802), Dinner 19:00–22:30 (803 / 804).

### 5.5 Tables and reservations (F6, F7, F8)
- **Module Tables is optional** (POS Lite has it off; `installation-profile.md`). Its tables are still always migrated, just left empty.
  - A Dine-in order with Tables off has no `order_tables` rows. Its optional "Table no. or name" goes in `orders.customer_name`, and its label is "Dine-in 5".
  - The same rule applies to Rooms: its tables always exist; with Rooms off they stay empty, and `orders.room_booking_room_id` is null.
- `floor_sections` → `dining_tables` (`shape`, `seats`, `status`).
- `dining_tables.status` stores only free / occupied / bill_printed. **"Reserved" is worked out** from today's `reservation_tables`, so it can never get out of step.
- `table_reservations` + `reservation_tables`. Each row holds that table's **hold window** (time ±2 h), indexed for the overlap check. A walk-in sets `released_at` on that table only.
- The advance is an `advances` row (morph to the reservation).
- **Built in F8:** a booking clashes with another when its time falls inside that one's hold (prototype `resConflict`); only `booked` reservations hold tables. Seating sets `advances.used_on_order_id` and `orders.advance_applied`, so the bill shows "Advance paid ADV-…" and **BALANCE LKR**; voiding or releasing that order clears both and the booking is `booked` again. An advance bigger than the bill: the bill is paid at 0.00 with no tenders, and `advances.returned_amount` records the rest, paid back by the advance's method (cash leaves the paying till's drawer; cash-up counts it as an advance refund; no manager PIN). Change tables and walk-ins set `released_at` on the old rows and add new ones, so the history stays. A refund is an approval (`refund_advance`, reasons of `reservation_cancel`) on the advance itself. Billing prints the advance receipt through the `HoldsAdvance` contract, so it never depends on the optional Tables module (room bookings, F12, implement it too).

### 5.6 Orders (F2, F3, F9, F13)
- `orders`: one row per bill, whatever the type. Type-specific fields are nullable columns, so they can be searched and indexed; there is no JSON blob.
- `order_tables`: the table history. **Merge** = several rows on the target order (the source orders' lines move over, and the source orders are closed as merged and audited). **Move table** = release one row, add another.
- `order_lines` (`pending` → `sent` → `voided`) with `order_line_modifiers`. **Held orders** save their pending lines, so Open orders can show "2 not sent" on any terminal.
- **Move items** moves or splits lines into another order and sets `moved_from_order_id`. Sent lines stay sent and nothing prints again.
- `order_tax_lines`: the tax breakdown per rate.
- **Built in F6:** `floor_sections`, `dining_tables`, `order_tables` (`CoreModel`: history, never deleted). `order_lines.ticket_number` (the KOT/BOT number copied at Send, so a split sent line keeps it) and `moved_from_order_id` (set by Move items and Merge). `OrderStatus` gains `merged` and `closed`. Every seat, move, merge and release locks the `dining_tables` rows in id order inside one transaction; Send on a dine-in order needs a seated order when Tables is on.
- **Built in F2:** `customers`, `orders`, `order_lines`, `order_line_modifiers`, `order_tax_lines` and `RecalculateOrder`. Nothing writes an order to the server before Send (F5) or Hold (F13). Links to tables that come later are plain indexed ULIDs until their feature adds the foreign key: `room_booking_room_id` (F12), `table_reservation_id` (F8), `buffet_session_id` (F4), the `*_approval_id` columns (F9). `order_tables` comes with F6.
- **Built in F3:** no new tables. `OrderGuestRules` (the guest fields each type keeps, and what Send requires), `ApplyOrderGuest` (sets `guest_privacy`, copies the snapshot fields, finds or adds the `customers` row by `phone_normalized` when the guest agrees), and `POST /api/customers/lookup` (one exact phone match, or `data: null`; 30/min per terminal, 200/hour per person). A saved guest's name and address are only filled in when empty, never overwritten; adds, restores and fill-ins are in the activity log.
- Orders, their lines and the menu link rows (`menu_item_outlet`, `menu_item_prices`) are never soft-deleted, so their models extend `CoreModel`. Orders are never deleted; a link row is removed outright when a dish stops being sold at an outlet or a price override is taken off (price removals are in the activity log). Saving a dish changes only the outlets on its form, so a switched-off outlet keeps its link.

**Total calculation** (matches spec §2.7 and the prototype's `totals()`): subtotal → − line discounts (**rounded once on the sum**) → − order discount (capped at what's left) → + service on the net → tax **per rate group** (default) or per line → total → optional cash rounding into `orders.rounding_amount`. Each step rounds with `money.decimals` and `money.rounding_mode`. The exact rules are in [`configuration-plan.md`](configuration-plan.md) §5. With the default settings and every item at 18%, this gives exactly the prototype's numbers. A Pest test pins this.

### 5.7 Kitchen and printing (F5)
- `kitchen_tickets`: one ticket per station per Send. A void prints a `kind = void` ticket. The status flow is new → preparing → ready → served (a void ticket goes new → acknowledged).
- `kitchen_ticket_lines` links a ticket to order lines, with a copied text.
- `printers` are referenced by `stations.printer_id` and `terminals.receipt_printer_id`.
- `printers.connection`: `network` (ESC/POS over TCP 9100) or `windows` (a printer installed on the Windows PC, for the POS Lite USB counter printer; `host` holds the Windows printer name).
- `print_jobs` (morph to whatever is printed) gives the retry, failure alert and "COPY" history.
- `kitchen_tickets.printed_offline_at`: the Tauri POS printed this ticket itself while the hotel server was unreachable. When it uploads, the server creates no print job for it (architecture-plan §3.3a).
- **Built in F5:** `kitchen_tickets` and `kitchen_ticket_lines` (Kitchen module, `CoreModel`: never deleted), `print_jobs` (Printing, `CoreModel`; `printable_type` uses the morph name `kitchen_ticket`).
  - `SendOrder` (Orders) makes the order on its first Send, with an id made on the terminal (F5 D2), and its number from `document_sequences`. It prices every line from the server's menu (`Menu\SellableItems`), voids unsent lines the terminal no longer has, applies the guest details and buffet covers, and calls `CreateTicketsForOrder` (Kitchen): one ticket per station, numbered per station (`KOT-0001`), lines marked sent. Then it recalculates the totals.
  - After the commit, `TicketsSent` queues one print job per ticket (`kitchen.kot_copies` slips) on the station's printer. A station with no printer, or with a switched-off one, prints nothing.
  - A station's ticket prefix is fixed once it has tickets: its sequence keeps the prefix.

### 5.7a Terminal database (on each device, not in MySQL)
Each terminal keeps a small local database: SQLite in the Tauri POS, IndexedDB on tablets and KDS screens (architecture-plan §3.3a). It is a **copy and a queue**, never a second source of truth.

| Local store | Holds | Cleared when |
|---|---|---|
| `catalog` | menu, prices, modifiers, tax rates, tables, settings, with their `catalog_versions` number | replaced on every reload |
| `outbox` | Send, Pay, Void, Merge in order, each with its Idempotency-Key and payload; `printed_offline` flag for tickets | the server confirms it |
| `sequences` | the per-terminal bill / receipt sequence, and the offline KOT/BOT sequence per station (`KOT-P1-0001`) | never (it only goes up) |
| `cart` | the unsent order on screen | it is sent, held or cleared |
| `session` | the last signed-in user and open shift id (for **Carry on**), the device token lives in the OS secure store | sign-out or shift close |

Never stored: PINs, card data, manager approvals.

### 5.8 Billing (F9, F10)
- `payment_methods`, `reasons` (chip lists for each dialog), `approvals` (manager PIN decisions).
- **Built in F9:** `reasons` (Admin → Settings → Void & discount reasons; seeded with the prototype's chips for discount, line void and order void) and `approvals`, plus the foreign keys of `orders` / `order_lines` `*_approval_id` and `shifts.close_approval_id`, and `orders.discount_reason_id`.
  - An approval names its order or line by the **terminal-made id** (`approvable_type` `order` / `order_line`, no foreign key), because a discount on an order not sent yet is approved before the order reaches the server. It is one decision: that action, that subject, that value (`details` holds a discount's type and value), that terminal. Using it again for the same thing (a retried Send) is accepted; for anything else it is refused.
  - **F14 D1:** `approvals.terminal_id` is nullable for the stock approvals (`stock_adjust`, `stock_count`) a manager gives with their PIN in the admin panel; they have no terminal and no shift.
  - `approvals.shift_id` (new) is the terminal's open shift, so cash-up (F11) can add up voids and discounts. A voided order keeps its totals (`RecalculateOrder` skips voided orders), so its total is the voided amount.
  - Within the cashier limit a discount needs no approval; a signed-in manager's discount above it needs none either (activitylog records who gave it). Every void has an approval.
- `bill_splits` → `bill_split_parts` → `bill_split_part_lines` (by item). An equal split has parts but no part-lines. **F10:** a split is saved with the payment of its first part and is locked from then on; until then it lives on the terminal (F10 D3).
- `payments`: one row per tender, with the `receipt_id` it is on (F10). A cash tender keeps `tendered` and `change_given`. A "charge to room" payment also writes a `room_folio_entries` row (with Rooms, F12; F10 seeds the method but the POS hides it until then).
- `receipts`: `B01-001087`, one per paid bill or split part (or per check-out), from the terminal's own sequence; `change_given` (F10) for Payment complete and reprints.
- `print_jobs.terminal_id` (F10): the terminal that asked for a bill or receipt. `document = drawer` is the cash drawer pulse after a cash payment.
- `advances`: deposits for table reservations **and** room bookings (`advanceable` morph). Status held → used / refunded / kept. They are **never counted as sales**. They appear in cash-up through `shift_id` (taken) and `settled_shift_id` (used, refunded or kept).

### 5.9 Rooms (F12)
- `room_types` → `rooms`.
- `room_bookings` (the guest and stay) → `room_booking_rooms` (one row per room, with its own dates and rate). The overlap check runs on `room_booking_rooms`, with `lockForUpdate` on the `rooms` rows.
- `room_folio_entries`: an append-only ledger. Room nights (+), room-service charges (+), advances (−) and payments (−). Check-out requires a balance of 0 and prints a receipt. The check-out screen is F18 (prototype first); F12 creates the table and posts nights and advances, F10 posts Charge to room.

### 5.10 Aggregators (optional)
- `aggregator_orders`: the raw webhook (signature verified), unique per `(provider, external_id)` so a retried webhook can't create a second order. It is linked to the `orders` row it created.

### 5.11 Existing package tables (keep as they are)
`users`, `sessions`, `password_reset_tokens`, `personal_access_tokens` (ULID morph), spatie `roles`, `permissions` and `model_has_*` (ULID morph key), `activity_log`, `jobs`, `job_batches`, `failed_jobs`, `cache`.

### 5.12 Inventory (optional module, F14–F17)
The rules (deduction on Send, costing, counts, voids) are in [`inventory-plan.md`](inventory-plan.md). In short:
- **Master data:** `units` (base g / ml / pcs), `stock_categories`, `stock_items` (kind ingredient / retail / prep / consumable / packaging, weighted `avg_cost`), `stock_item_units` (packs with barcodes), `stock_locations` (main store, kitchen, bar, pool bar, minibar), `stock_item_locations` (par and reorder levels), `departments`, `suppliers`, `supplier_items`.
- **Recipes:** `recipes` (morph to a menu item, a modifier or a prep stock item; versioned) → `recipe_lines`. A retail menu item has a one-line recipe.
- **Documents**, each `draft → posted` and numbered: `purchase_orders` (optional, never moves stock), `goods_receipts` (GRN), `stock_transfers`, `stock_adjustments` (opening, waste, staff meal, damage, correction, department issue), `stock_counts` (expected qty frozen at `snapshot_at`), `productions`. Each has its `_lines` table.
- **Ledger:** `stock_movements` is append-only, signed quantities in base units, cost copied at the time, `source` morph to the document line or the order line. Unique `(source_type, source_id, stock_item_id, type)` makes deduction and posting idempotent.
- **Balances:** `stock_levels` (item + location) is a cache of the ledger, updated in the same transaction. `stock_batches` is ready for expiry and FIFO.

### 5.12a Later modules (not built now)
- **Accounts payable:** supplier invoices and payments on top of `goods_receipts`.
- **Loyalty:** `loyalty_accounts` (customer_id), `loyalty_transactions`.

---

### 5.13 Why these tables exist (short answers)
| Table | Why it is needed | Example |
|---|---|---|
| `sync_outbox` | Changes made while the internet is down still reach the optional cloud node later. It is written in the same transaction as the change, and a job pushes it when online. It stays empty when Sync is off. | A payment at 20:15 offline appears on the owner's cloud report at 21:40. |
| `sync_inbox` | The owner changes the menu in the cloud admin panel while away from the hotel. The hotel server pulls it, applies it once, and keeps a record. | Ruwan raises Lion Lager to 1,300 from home at 18:05; POS-01 shows "Menu updated by Ruwan…" at 18:05:10. |
| `scheduled_changes` | Price or setting changes that must start at a set time, not during service. | New drink prices saved on Friday, applied Sunday 06:00. |
| `catalog_versions` | Lets the server and terminals see at once whether a terminal's cached menu or settings are out of date. | POS-01 sends menu version 41; the server is at 42, so it uses its own price and tells the terminal to refresh. |
| `shift_cash_counts` | Keeps the note-by-note count, not just the total, so a short or over drawer can be checked, and the Z report can print it. | 3 × 5000, 7 × 1000, 12 × 100, 4 × 10 = 23,240 against 23,500 expected. |
| `stations` | A station is **where food or drinks are made** (kitchen, bar, pizza oven), not a device. Each has its own ticket prefix, numbers, printer and KDS screen. Devices are `terminals`. | Kottu → KOT-0038 on the kitchen printer; beer → BOT-0015 on the bar printer. |
| `order_tax_lines` | Items can have different tax rates, and the receipt and VAT report need each rate's taxable amount and tax, rounded once and frozen. | 18% on 2,035.00 = 366.30; Exempt 150.00. |
| `reasons` | Admin-editable chip lists for the discount, void, refund and close-shift dialogs. | The client adds "Birthday offer" with no code change. |
| `approvals` | A permanent record of every manager-PIN decision: what, how much, why, who asked and who approved. It is the main control against fake voids and discounts. | "Ruwan approved 14 voids this month: 9 'Customer changed mind'…" |
| `room_folio_entries` | The room guest's running bill for the whole stay (nights, charge-to-room orders, advances, payments). The balance must be 0 to check out. | 3 nights + room service + dinner − advance − Visa = 0. |

---

## 6. Locks and transactions (concurrency)

| Action | Locked row(s) | Inside the transaction |
|---|---|---|
| Open a table / seat a reservation | `dining_tables` (one row each) | check status, create the order and `order_tables`, set status |
| Merge tables | the `dining_tables` involved, sorted by id (prevents deadlocks) | move lines, close source orders, audit |
| Book a table | the `dining_tables` picked, sorted | overlap check on `reservation_tables`, insert, take the advance |
| Book rooms | the `rooms` picked, sorted | overlap check on `room_booking_rooms`, insert |
| Send | `orders` row | create tickets and ticket lines, mark lines sent → **after commit:** print jobs + Reverb |
| Pay | `orders` row | payments, receipt, close order, free tables, use advance |
| Take a number | `document_sequences` row | increment (kept very short) |
| Open shift | `terminals` row | check no open shift, insert |
| Post a stock document / deduct a sale | the `stock_levels` rows involved, sorted by (item, location) | write movements, update levels and `stock_items.avg_cost`, mark posted. Deduction is a queued job after Send commits. |

---

## 7. ERD

GitHub renders these diagrams. In VS Code, install "Markdown Preview Mermaid Support". The full column view is the DBML file.

### 7.1 Overview (how the modules connect)

```mermaid
erDiagram
    OUTLETS ||--o{ TERMINALS : has
    OUTLETS ||--o{ FLOOR_SECTIONS : has
    OUTLETS ||--o{ STATIONS : has
    OUTLETS ||--o{ ORDERS : sells
    TERMINALS ||--o{ SHIFTS : runs
    USERS ||--o{ SHIFTS : opens
    SHIFTS ||--o{ PAYMENTS : collects
    CUSTOMERS |o--o{ ORDERS : "optional"
    CUSTOMERS |o--o{ TABLE_RESERVATIONS : "optional"
    CUSTOMERS |o--o{ ROOM_BOOKINGS : "optional"
    MENU_ITEMS ||--o{ ORDER_LINES : "copied into"
    ORDERS ||--|{ ORDER_LINES : contains
    ORDERS ||--o{ ORDER_TABLES : "sits at"
    DINING_TABLES ||--o{ ORDER_TABLES : ""
    ORDERS ||--o{ KITCHEN_TICKETS : fires
    STATIONS ||--o{ KITCHEN_TICKETS : receives
    ORDERS ||--o{ PAYMENTS : "paid by"
    ORDERS ||--o{ RECEIPTS : issues
    TABLE_RESERVATIONS ||--o{ ADVANCES : "deposit"
    ROOM_BOOKINGS ||--o{ ADVANCES : "deposit"
    ROOM_BOOKINGS ||--|{ ROOM_BOOKING_ROOMS : holds
    ROOMS ||--o{ ROOM_BOOKING_ROOMS : ""
    ROOM_BOOKINGS ||--o{ ROOM_FOLIO_ENTRIES : ledger
```

### 7.2 Core, staff and shifts

```mermaid
erDiagram
    OUTLETS ||--o{ SETTINGS : "overrides"
    OUTLETS ||--o{ OUTLET_ORDER_TYPES : enables
    OUTLETS ||--o{ TERMINALS : has
    OUTLETS ||--o{ OUTLET_USER : ""
    USERS ||--o{ OUTLET_USER : ""
    PRINTERS |o--o{ TERMINALS : "receipt printer"
    TERMINALS ||--o{ IDEMPOTENCY_KEYS : sends
    TERMINALS ||--o{ SHIFTS : runs
    USERS ||--o{ SHIFTS : "opens / closes"
    SHIFTS ||--o{ SHIFT_CASH_COUNTS : counted
    SHIFTS ||--o{ CASH_DRAWER_EVENTS : logs
    SHIFTS ||--o{ SHIFT_REPORTS : "X / Z"
    APPROVALS |o--o| SHIFTS : "close approved"
```

### 7.3 Menu

```mermaid
erDiagram
    MENU_CATEGORIES ||--o{ MENU_ITEMS : groups
    TAX_RATES ||--o{ MENU_ITEMS : taxes
    MENU_ITEMS ||--o{ MENU_ITEM_OUTLET : "sold at"
    OUTLETS ||--o{ MENU_ITEM_OUTLET : sells
    STATIONS |o--o{ MENU_ITEM_OUTLET : "made at"
    MENU_ITEMS ||--o{ MENU_ITEM_PRICES : "price overrides"
    OUTLETS |o--o{ MENU_ITEM_PRICES : ""
    MENU_ITEMS ||--o{ MENU_ITEM_MODIFIER_GROUP : ""
    MODIFIER_GROUPS ||--o{ MENU_ITEM_MODIFIER_GROUP : ""
    MODIFIER_GROUPS ||--|{ MODIFIERS : contains
    OUTLETS ||--o{ STATIONS : has
    PRINTERS |o--o{ STATIONS : prints
    OUTLETS ||--o{ BUFFET_SESSIONS : runs
    BUFFET_SESSIONS ||--|{ BUFFET_SESSION_RATES : "adult / child"
    MENU_ITEMS ||--o{ BUFFET_SESSION_RATES : "cover item"
```

### 7.4 Tables and reservations

```mermaid
erDiagram
    OUTLETS ||--o{ FLOOR_SECTIONS : has
    FLOOR_SECTIONS ||--o{ DINING_TABLES : contains
    TABLE_RESERVATIONS ||--|{ RESERVATION_TABLES : holds
    DINING_TABLES ||--o{ RESERVATION_TABLES : "held for"
    CUSTOMERS |o--o{ TABLE_RESERVATIONS : "if saved"
    USERS ||--o{ TABLE_RESERVATIONS : "booked by"
    REASONS |o--o{ TABLE_RESERVATIONS : "cancel reason"
    TABLE_RESERVATIONS |o--o| ORDERS : "seated as"
    TABLE_RESERVATIONS ||--o{ ADVANCES : "advance (morph)"
```

### 7.5 Orders, kitchen and billing

```mermaid
erDiagram
    ORDERS ||--|{ ORDER_LINES : contains
    ORDER_LINES ||--o{ ORDER_LINE_MODIFIERS : options
    MODIFIERS ||--o{ ORDER_LINE_MODIFIERS : "copied from"
    MENU_ITEMS ||--o{ ORDER_LINES : "copied from"
    ORDERS ||--o{ ORDER_TAX_LINES : "tax by rate"
    ORDERS ||--o{ ORDER_TABLES : "sits at"
    DINING_TABLES ||--o{ ORDER_TABLES : ""
    BUFFET_SESSIONS |o--o{ ORDERS : "buffet"
    ROOM_BOOKING_ROOMS |o--o{ ORDERS : "room service"
    ORDERS ||--o{ KITCHEN_TICKETS : fires
    STATIONS ||--o{ KITCHEN_TICKETS : receives
    KITCHEN_TICKETS ||--|{ KITCHEN_TICKET_LINES : lists
    ORDER_LINES ||--o{ KITCHEN_TICKET_LINES : "printed on"
    PRINTERS ||--o{ PRINT_JOBS : prints
    ORDERS ||--o{ BILL_SPLITS : "split"
    BILL_SPLITS ||--|{ BILL_SPLIT_PARTS : parts
    BILL_SPLIT_PARTS ||--o{ BILL_SPLIT_PART_LINES : "by item"
    ORDER_LINES ||--o{ BILL_SPLIT_PART_LINES : ""
    ORDERS ||--o{ PAYMENTS : "paid by"
    BILL_SPLIT_PARTS |o--o{ PAYMENTS : ""
    PAYMENT_METHODS ||--o{ PAYMENTS : ""
    SHIFTS ||--o{ PAYMENTS : ""
    ORDERS ||--o{ RECEIPTS : issues
    ORDERS |o--o{ ADVANCES : "advance used on"
    REASONS |o--o{ APPROVALS : ""
    USERS ||--o{ APPROVALS : "approved by"
    APPROVALS |o--o{ ORDER_LINES : "void / discount"
    APPROVALS |o--o{ ORDERS : "void / discount"
```

### 7.6 Rooms and folio

```mermaid
erDiagram
    ROOM_TYPES ||--o{ ROOMS : ""
    ROOMS ||--o{ ROOM_BOOKING_ROOMS : "booked as"
    ROOM_BOOKINGS ||--|{ ROOM_BOOKING_ROOMS : holds
    CUSTOMERS |o--o{ ROOM_BOOKINGS : "if saved"
    ROOM_BOOKINGS ||--o{ ROOM_FOLIO_ENTRIES : ledger
    ROOM_BOOKING_ROOMS |o--o{ ROOM_FOLIO_ENTRIES : "per room"
    ORDERS |o--o{ ROOM_FOLIO_ENTRIES : "charge to room"
    PAYMENTS |o--o{ ROOM_FOLIO_ENTRIES : "settles"
    ADVANCES |o--o{ ROOM_FOLIO_ENTRIES : "deposit"
    ROOM_BOOKINGS ||--o{ PAYMENTS : "charge / settle"
    ROOM_BOOKINGS ||--o{ ADVANCES : "advance (morph)"
```

### 7.7 Inventory

```mermaid
erDiagram
    UNITS ||--o{ STOCK_ITEMS : "base unit"
    STOCK_CATEGORIES ||--o{ STOCK_ITEMS : groups
    STOCK_ITEMS ||--o{ STOCK_ITEM_UNITS : packs
    STOCK_ITEMS ||--o{ STOCK_ITEM_LOCATIONS : "levels per location"
    STOCK_LOCATIONS ||--o{ STOCK_ITEM_LOCATIONS : ""
    OUTLETS |o--o{ STOCK_LOCATIONS : "outlet store"
    STOCK_LOCATIONS |o--o{ STATIONS : "station takes from"
    STOCK_LOCATIONS |o--o{ OUTLETS : "default for no-station lines"
    STOCK_ITEMS ||--o{ STOCK_LEVELS : ""
    STOCK_LOCATIONS ||--o{ STOCK_LEVELS : ""
    STOCK_ITEMS ||--o{ STOCK_MOVEMENTS : ledger
    STOCK_LOCATIONS ||--o{ STOCK_MOVEMENTS : ""
    STOCK_BATCHES |o--o{ STOCK_MOVEMENTS : ""
    DEPARTMENTS |o--o{ STOCK_MOVEMENTS : "department issue"
    RECIPES ||--|{ RECIPE_LINES : uses
    STOCK_ITEMS ||--o{ RECIPE_LINES : ""
    MENU_ITEMS ||--o{ RECIPES : "recipe (morph)"
    MODIFIERS ||--o{ RECIPES : "recipe (morph)"
    ORDER_LINES ||--o{ STOCK_MOVEMENTS : "sale (source morph)"
    SUPPLIERS ||--o{ SUPPLIER_ITEMS : sells
    STOCK_ITEMS ||--o{ SUPPLIER_ITEMS : ""
    SUPPLIERS ||--o{ PURCHASE_ORDERS : ""
    PURCHASE_ORDERS ||--|{ PURCHASE_ORDER_LINES : ""
    SUPPLIERS ||--o{ GOODS_RECEIPTS : delivers
    PURCHASE_ORDERS |o--o{ GOODS_RECEIPTS : "optional"
    GOODS_RECEIPTS ||--|{ GOODS_RECEIPT_LINES : ""
    GOODS_RECEIPT_LINES ||--o{ STOCK_MOVEMENTS : "purchase (source)"
    STOCK_TRANSFERS ||--|{ STOCK_TRANSFER_LINES : ""
    STOCK_ADJUSTMENTS ||--|{ STOCK_ADJUSTMENT_LINES : ""
    STOCK_COUNTS ||--|{ STOCK_COUNT_LINES : ""
    PRODUCTIONS ||--|{ PRODUCTION_LINES : ""
    RECIPES ||--o{ PRODUCTIONS : ""
```

---

## 8. Build order (which feature creates which tables)

Each feature creates its own migrations in its module's `Database/Migrations/` folder.

| Feature | Module | Tables created |
|---|---|---|
| F0 | Core | `outlets`, `settings`, `outlet_order_types`, `terminals`, `document_sequences`, `idempotency_keys`, `sync_outbox`, `catalog_versions`, `scheduled_changes`, `printers` |
| F1 | Auth, Billing | alter `users`; `outlet_user`; `staff_sessions`; `shifts` (all columns; only the open fields are written until F11) |
| F2 | Menu, Orders | `tax_rates`, `stations`, `menu_categories`, `menu_items`, `menu_item_outlet`, `menu_item_prices`, `modifier_groups`, `modifiers`, `menu_item_modifier_group`, `customers`, `orders`, `order_lines`, `order_line_modifiers`, `order_tax_lines` |
| F4 | Menu | `buffet_sessions`, `buffet_session_rates`; foreign key `orders.buffet_session_id` |
| F5 | Kitchen, Printing | `kitchen_tickets`, `kitchen_ticket_lines`, `print_jobs` |
| F6 | Tables | `floor_sections`, `dining_tables`, `order_tables` |
| F8 | Tables, Billing | `table_reservations`, `reservation_tables`, `advances` |
| F9 | Billing | `reasons`, `approvals` |
| F10 | Billing | `payment_methods`, `payments`, `receipts`, `bill_splits`, `bill_split_parts`, `bill_split_part_lines` |
| F11 | Billing, Reports | `shift_cash_counts`, `cash_drawer_events`, `shift_reports` |
| F12 | Rooms | `room_types`, `rooms`, `room_bookings`, `room_booking_rooms`, `room_folio_entries` |
| F14 | Inventory | `units`, `stock_categories`, `stock_items`, `stock_item_units`, `stock_locations`, `stock_item_locations`, `stock_levels`, `stock_batches`, `stock_movements`, `departments`, `suppliers`, `goods_receipts`, `goods_receipt_lines`, `stock_transfers`, `stock_transfer_lines`, `stock_adjustments`, `stock_adjustment_lines`, `stock_counts`, `stock_count_lines`, `recipes`, `recipe_lines`; alter `outlets`, `stations`, `order_lines` |
| F15 | Inventory | `productions`, `production_lines`; alter `reasons` (`stock_action`) |
| F16 | Inventory | `supplier_items`, `purchase_orders`, `purchase_order_lines`; FK `goods_receipts.purchase_order_id`, `goods_receipt_lines.purchase_order_line_id` |
| F18 | Rooms, Billing | none expected (uses `room_folio_entries`, `payments`, `receipts`); confirm when the screen is designed |
| F19 | Billing | to decide when the screen is designed: a refund `payments` row (negative, append-only) or a `refunds` table; `approvals.action = refund` already exists |
| F20 | Menu | none (`menu_item_outlet.is_available`) |
| F24 | Aggregators | `aggregator_orders` |
| F25 | Sync | `sync_inbox` (cloud node) |

Foreign keys that point to a table created **later** (for example `orders.room_booking_room_id` before F12, or `orders.void_approval_id` before F9) are added by the later feature's migration, using `Schema::table(...)->foreignUlid(...)`, so each feature migrates cleanly on its own.

---

## 9. Open questions

1. ~~Privacy UI~~: done. Order types in F3 (one Save to guest list chip, spec §3.1); reservations get the same chip in F8, with no anonymous bookings for now (§4).
2. **Room guests**: confirm with the client that room bookings must always record a name, phone and ID (no anonymous room bookings).
3. **Retention**: how many days to keep "this order only" details (default 30)?
4. ~~Outlets in reports~~: decided (F11 D9, Dec 2026). One Z report per terminal (drawer); outlet day totals and Z reprints come with F23 (Admin reports).
5. **Non-touch compact screen**: when is it designed? Until then `device.input_mode` only allows `touch`.
6. **Minibar entry**: is the Room service order screen enough for posting minibar items, or does housekeeping need its own quick screen (pick a room, tap the used items)? Either way it is designed in the prototype first.
7. ~~Barcode scanning~~: done. The prototype and spec §2.3 now show scanning and the unknown-barcode message (Dec 2026).
8. ~~Ticket numbers made offline~~: decided (Dec 2026). Offline tickets carry the terminal's code, `KOT-P1-0001` (`terminals.ticket_prefix`), from a per-terminal sequence in the terminal database, so `(station_id, number)` stays unique. Single-PC installs keep the normal sequence. Spec §13.
9. **Inventory:** bar tots (25/50 ml, how part bottles are counted) are waiting for the client, [`inventory-plan.md`](inventory-plan.md) §12. Costing (WAC), void stock actions, storekeeper access and the minibar were decided on 6 Dec 2026.
10. **Room check-out (F18), refunds of paid bills (F19) and sold-out dishes (F20)** have no screens in the approved prototype. Each is designed in the prototype first, with the client's OK (prototype-spec feature map).
11. **Removed menu link rows and sync (F25)**: `menu_item_outlet` and `menu_item_prices` rows are deleted outright, so "latest `updated_at` wins" has nothing to pass to the cloud copy, and a removed override could come back from it. Decide before F25: a tombstone table for synced deletes, or keep the rows with a switched-off flag.
