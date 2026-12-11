# Restaurant POS: Inventory Plan

**Status:** agreed with the user on 6 Dec 2026, except bar tots (waiting for the client, §12).
**Module:** `Inventory` (optional, `POS_MODULE_INVENTORY`, licensed add-on for any edition; [`installation-profile.md`](installation-profile.md)).
**Columns:** [`database/schema.dbml`](database/schema.dbml), section INVENTORY. **ERD and table purposes:** [`database-plan.md`](database-plan.md) §5.12 and §7.7. **Settings:** [`configuration-plan.md`](configuration-plan.md) §4 `inventory`.

This file explains how stock works and why. The DBML file has the exact columns. Update both in the same branch.

---

## 1. Decisions (Dec 2026)

| Topic | Decision |
|---|---|
| Scope | **Both** retail stock and recipe costing, built in steps. **F14 (stock basics + retail items) ships first** (§10). |
| Locations | **Main store → kitchen / bar / pool bar** (and any other outlet store), with **transfers** between them. |
| When a sale takes stock | **On Send**: when an order line becomes `sent`. A queued job does it after commit, so Send stays fast. |
| Purchasing | **PO is optional.** A GRN (goods received note) can be made with or without a PO. **Accounts payable comes later.** |
| Hotel non-food stock | **Yes.** Amenities, linen, cleaning supplies and minibar refills are `consumable` items, given out with a **department issue** adjustment. |
| Running out | Automatic sold-out (86) when stock reaches zero is **off by default** (setting `inventory.auto_sold_out`). |
| Who | New role **storekeeper**. Touch screens for the storekeeper and kitchen come in **F17**. |
| Bar tots | **Waiting for the client** (§12 Q1). The schema works either way: spirits are kept in ml. |
| Costing | **Weighted average cost (WAC).** Batches and expiry are **off**; they can be switched on later per item (`stock_items.track_batches`) with no schema change. |
| Void after Send | **The void reason decides** (§6). Retail items always go back to stock. |
| Storekeeper access | **Into `/admin`, seeing only the Inventory group** (and nothing else) until the F17 touch screens. |
| Minibar | **One `MINIBAR` stock location** for all rooms. Refills are transfers from the main store; used items are room service sales charged to the room. |

---

## 2. Core ideas

1. **The ledger is the truth.** Every change in stock is one append-only row in `stock_movements`. A mistake is fixed with a reversing movement, never by editing a row. `stock_levels` is a cached balance per item and location, updated in the **same transaction** as the movement.
2. **One base unit per item.** Each stock item is kept in **g, ml or pcs**. Packs you buy or count in (25 kg sack, case of 24, 750 ml bottle) are `stock_item_units` with a conversion factor. Quantities are `DECIMAL(14,3)`.
3. **Every stock change comes from a document.** GRN, transfer, adjustment, count and production each have a header and lines, a status (`draft → posted`, or `cancelled`) and a number from `document_sequences`. Only **posting** writes movements. A posted document is never edited; it is reversed.
4. **The POS never waits for stock.** Deduction is a queued job. Negative stock is allowed by default (`inventory.allow_negative_stock`), so a sale is never blocked during service.
5. **Cost is copied at the time of each movement** (`unit_cost`, `total_cost`). Changing an item's cost later never changes old reports.

---

## 3. Master data

| Table | Purpose | Example |
|---|---|---|
| `units` | Base and display units, grouped by dimension. Seeded: g, kg, ml, l, pcs. | kg = 1000 g |
| `stock_categories` | Groups for reports and counts (one level of parent). | Vegetables, Meat, Spirits, Amenities |
| `stock_items` | Anything you keep stock of. `kind`: `ingredient`, `retail`, `prep`, `consumable`, `packaging`. | Chicken breast (g), Lion Lager 625ml (pcs), Shampoo 30ml (pcs) |
| `stock_item_units` | Packs: buy, count and scan in these. Each has a factor to the base unit and an optional barcode. | Lion Lager **Case 12** = 12 pcs |
| `stock_locations` | Where stock physically sits. `kind`: `store`, `kitchen`, `bar`, `outlet`, `minibar`, optional `outlet_id`. | MAIN-STORE, KITCHEN, BAR, POOL-BAR |
| `stock_item_locations` | Per item and location: par level, reorder level and quantity, shelf/bin, `is_stocked`. Drives low-stock alerts and reorder. | Lion Lager at BAR: reorder at 24, par 72 |
| `departments` | Who receives a department issue (cost centres). Admin list. | Housekeeping, Front office, Staff meals, Maintenance |
| `suppliers` | Suppliers (F14 basic, F16 full). | Keells Wholesale |

**Links into the existing schema** (the hooks):
- `menu_items.track_stock` (exists): sales of this item take stock. Turning it on for a `retail` item asks for its stock item, and the system creates its one-line recipe (§4).
- `stations.stock_location_id` (new): where a station's sales take stock from (Kitchen → KITCHEN, Bar → BAR, Pool bar → POOL-BAR).
- `outlets.default_stock_location_id` (new): for lines with **no station** (counter retail, room service minibar).
- `order_lines.cost_total` (new, nullable): the stock cost of the line, filled by the deduction job. Used for profit and food-cost reports.
- `reasons.stock_action` (new, nullable): for void reasons, whether a sent line's stock goes back (`return`) or is written off (`waste`) (§6).
- `menu_items.stock_unit` is **removed** from the plan. The recipe gives the unit. (No migration existed yet.)

---

## 4. Recipes

A **recipe** says what one sale of something uses. It belongs to (ulidMorphs `recipeable`):
- a **menu item**: Chicken Kottu uses 200 g roti, 120 g chicken, 30 g onion…
- a **modifier**: "Extra cheese" uses 30 g cheese; "Prawn" uses 120 g prawns. **Rule:** a dish's base recipe leaves out the part a required modifier replaces (the protein), and each choice carries its own ingredients.
- a **prep stock item**: "Curry sauce" (yield 2,000 ml) uses onions, coconut milk, spices. Used by **production** (§7).

| Table | Columns that matter |
|---|---|
| `recipes` | `recipeable`, `yield_qty` + `yield_unit_id` (1 portion for dishes), `version`, `is_active` |
| `recipe_lines` | `stock_item_id`, `quantity` + `unit_id`, `waste_percent` (peeling, trimming: 10% means 110% is taken) |

- One **active** recipe per owner. Editing makes a new version (the old one stays for audit). activitylog records who changed it.
- **Retail items** have a one-line recipe (1 pcs of the stock item). The admin never sees it as a recipe; it is made by the "Track stock" toggle.
- The recipe screen shows **cost per portion, selling price, food cost % and margin**, red when above `inventory.target_food_cost_percent`.
- **A dish takes stock exactly while it has an active recipe** (F15 D1): saving its first recipe switches `menu_items.track_stock` on, **Stop taking stock** switches the recipe and `track_stock` off. An option's recipe takes stock even when its dish has none (F15 D3). Recipes can't be made for bought-in items (their Track stock switch) or buffet covers.
- **Costing** (`RecipeCosting`): a line costs quantity × unit factor × (1 + waste %) × the item's average cost; a prep item nobody has produced yet is costed from its own recipe. Food cost % is on the price **before tax** (a tax-inclusive price is taken back with the dish's tax rate).
- Checks on save (`SaveRecipe`): each line's unit measures what the item is kept in (g/kg, ml/l, pcs), waste 0–99.99 %, a prep item can't go into its own recipe directly or through another prep item, a prep recipe says how much one batch makes. Saving the same recipe again makes no new version.

---

## 5. Documents (all header + lines, numbered, `draft → posted`)

| Document | Number | Movements when posted | Feature |
|---|---|---|---|
| **Opening stock** (an adjustment of type `opening`) | ADJ- | + at the location, at the entered cost | F14 |
| **GRN** `goods_receipts` (with or without a PO) | GRN- | `purchase` + at the receiving location; updates average cost | F14 |
| **Transfer** `stock_transfers` | TRF- | `transfer_out` − at the source when **sent**, `transfer_in` + at the target when **received**. A difference posts `transfer_variance`. | F14 |
| **Adjustment** `stock_adjustments`, types: `waste`, `staff_meal`, `damage`, `correction`, `department_issue`, `opening` | ADJ- | ± at the location; the reason is the note in F14 (F14 D6), reason chips from `reasons` with the F17 touch screens | F14 |
| **Stock count** `stock_counts` | CNT- | `count_variance` ± for each difference | F14 |
| **Purchase order** `purchase_orders` | PO- | none (a PO never moves stock) | F16 |
| **Production** `productions` | PRD- | `production_out` − ingredients, `production_in` + the prep item | F15 |
| **Supplier return** (later) | RTN- | `purchase_return` − | later |

**Transfers** also cover requests: a kitchen or bar asks the store (`requested`), the storekeeper sends (`sent`, may change quantities), the receiver confirms (`received`).

**Department issue:** an adjustment with `type = department_issue` and a `department_id`. It takes stock out at cost and reports by department (e.g. "Housekeeping used 41,200 of amenities in December").

**Stock count:**
- Scope: full location, a category, or chosen items. `blind` hides the expected quantity from the counter.
- Expected quantities are **frozen at `snapshot_at`**. Sales after the snapshot don't change the variance. Variance = counted − expected at snapshot.
- Posting a count whose total variance value is above `inventory.count_approval_threshold` needs a **manager PIN** (an `approvals` row, action `stock_count`).

---

## 6. Sales and voids

**Deduction on Send** (`DeductStockForOrderLines`, queued, `afterCommit` of Send):
1. For each line that just became `sent` and whose menu item has `track_stock`, **or** that has an option with an active recipe (F15 D3):
2. Take the item's active recipe (when it tracks stock) **plus** the recipes of the line's options (`order_line_modifiers.modifier_id`), × line quantity. Add up per stock item.
3. Location: `stations.stock_location_id` of the line's station, else `outlets.default_stock_location_id` of the order's outlet. If neither is set, log a warning, skip the line, and show it on the Inventory dashboard ("12 sales not deducted: no stock location").
4. Write one `sale` movement per stock item (`source` = the order line), at the current average cost. Set `order_lines.cost_total`.
- **Idempotent:** unique index `(source_type, source_id, stock_item_id, type)`. A retried job does nothing new.
- Lines sent while the server was unreachable are deducted when the outbox reaches the server; the movement's `occurred_at` is the line's `sent_at`.
- Buffet covers are never tracked (`track_stock` off). Buffet food is taken with **production** or **adjustments** (type `waste` / `correction`), not per guest.
- **Move items, Merge and Move table** don't change stock (the line is already deducted).

**Void of a sent line:**
- `retail` items: always **returned** (`sale_reversal` +), since the bottle comes back unopened.
- Other items: the void reason's `stock_action` decides (the reason of the void's approval). Seeded (agreed 6 Dec 2026): "Wrong item entered" → `return`, "Out of stock" → `return`, "Customer changed mind" → `waste`; order voids (F15 D7): "Entered by mistake" and "Kitchen could not make it" → `return`, "Customer left" → `waste`. The admin changes it per reason in Admin → Reasons (**Stock of a sent item**: Back to stock / Written off, shown only with Inventory on). A reason without one writes it off (F15 D2).
- A `waste` void writes no reversal; the sale movement stays and the waste report lists it from the void.

**Auto sold-out** (`inventory.auto_sold_out`, off by default): when a `retail` item's stock at a location reaches 0, the menu item is set sold out (`menu_item_outlet.is_available = false`) for outlets using that location, and the POS gets the normal `catalog_versions` update. It turns back on when stock comes in. For dishes, only stock items marked `is_critical` on the recipe line can trigger it (later).

---

## 7. Costing

- **Weighted average cost (WAC)**, per item across all locations (agreed 6 Dec 2026):
  `new_avg = (on_hand_value + received_qty × received_cost) / (on_hand_qty + received_qty)`.
  If stock on hand is zero or negative before the receipt, `new_avg = received_cost`.
- Every movement stores `unit_cost` and `total_cost` at the time. Reports never recalculate history.
- Transfers move stock at the current average cost, so they don't change it.
- **Production:** the prep item's cost = the cost of the ingredients taken ÷ the output quantity.
- **Purchase tax:** GRN lines store `tax_rate_id` and `tax_amount`. Whether input VAT is part of stock cost is `inventory.purchase_tax_in_cost` (default false: cost excludes recoverable VAT).
- **FIFO and batches** can come later without a schema change: `stock_batches` already exists and movements carry an optional `stock_batch_id`.

---

## 8. Concurrency and performance

| Action | Locked rows | Inside the transaction |
|---|---|---|
| Post any stock document | the `stock_levels` rows involved, **sorted by (stock_item_id, stock_location_id)** to prevent deadlocks; the document row | write movements, update levels and average cost, set `posted` |
| Deduct a sale | the `stock_levels` rows for the line's stock items, sorted | insert movements (idempotent), update levels, set `order_lines.cost_total` |
| Take a document number | `document_sequences` row | increment |

- Deduction runs on its own queue (`inventory`) so it never delays print jobs. Workers take `default` first: `queue:work --queue=default,inventory`.
- No stock data goes to the POS terminals' local database. Only the sold-out flag reaches them, through the menu.
- Stock is written only on the hotel server (`APP_MODE=edge`). The cloud node gets stock reports through `sync_outbox` when Sync is on.
- **Nightly check:** `inventory:check-levels` (scheduled 03:30 by the Inventory module) compares every `stock_levels` row with the sum of its movements, and also finds movements with no level row. It logs each difference as an error and exits 1; it never repairs, so someone finds out what wrote outside `StockLedger`.

---

## 9. Screens

### 9.1 Back office (Filament, `/admin` → **Inventory** group): F14–F16
Office work, built with Filament like the other admin screens.
- **Overview** (first screen of the group; a storekeeper lands here): cards for stock value, low stock (at or below the reorder level), sales not deducted (last 7 days), waste this week (waste and damage since Monday), open transfers; open POs (F16), food cost % (F15), expiring soon (if batches) join later. Below: stock value by location.
- **Stock items:** tabs General / Packs & barcodes / Locations & levels (Suppliers with F16). Above each item: **Details** and **Stock card** (the item's ledger, newest first, with the running balance at each location; filters don't change the balance).
- **Recipes** (F15): dish on the left, ingredient lines with live cost on the right, footer with cost · price · food cost % · margin.
- **GRN, Transfers, Adjustments, Stock counts** (count review: variance table sorted by value; post with PIN), **Production** (F15), **Purchase orders** with "Suggest reorder" (F16).
- **Masters:** units, categories, locations, departments, suppliers.
- **Reports** (one sidebar entry, tabs along the top; each with **Download CSV** of the filtered rows): stock on hand (with value at average cost: the valuation), movement summary (opening, received, transfers, sold, waste and issues, counts and corrections, closing, over business days), waste and issues (waste, damage, staff meals, department issues), reorder list (the reorder quantity, else up to par); theoretical vs actual usage (F15), COGS and food cost by category (F15), supplier price history (F16). The stock card is on each item.

### 9.2 Touch screens (`pos-app`, `/stock`): F17
For people standing at the shelf or the delivery door. **They are new design: they go into the prototype and `prototype-spec.md` first, with the user's OK, before any code.**
- **Receive delivery:** pick a PO or supplier, scan or tap items, keypad quantities.
- **Count sheet:** in shelf order, large +/− and keypad, "not found".
- **Waste entry:** item → quantity → reason chip. Also reachable from the KDS.
- **Request from store:** the kitchen or bar creates a transfer in `requested`.

### 9.3 POS changes
None in F14–F16. The sold-out flag uses `menu_item_outlet.is_available`; how a sold-out dish shows on the POS, and who can switch it, is **F20** (prototype first), so `inventory.auto_sold_out` needs F20 before it can be switched on. Any visible POS change (a stock badge on retail items, "Return to stock?" on void) is design work for the prototype first.

---

## 10. Feature split and build order

Built after F0–F13 (or after F2 + F5 + F9 at the earliest, since deduction needs Send and void reasons). **Decided 9 Dec 2026 (client request): F14 is built after F11, before F12 and F13. Decided 10 Dec 2026 (owner): F15 follows straight after F14; F16 comes after F13.**

| # | Feature | Contents | Depends on |
|---|---|---|---|
| **F14** | **Stock basics + retail** | units, categories, stock items, packs, locations, levels, departments, suppliers (basic), ledger, opening stock, GRN without PO, transfers, adjustments (incl. department issue), stock counts, retail deduction on Send and void return, auto sold-out setting, storekeeper role, basic reports | F2, F5, F9 |
| F15 | Recipes and food cost | recipes for dishes, modifiers and prep items; dish deduction; void stock actions; production; `order_lines.cost_total`; food cost and usage reports | F14 |
| F16 | Purchasing | purchase orders, supplier items and prices, PO → GRN, reorder suggestions, supplier price history | F14 |
| F17 | Touch screens and batches | `/stock` screens in `pos-app` (prototype first), KDS waste button, batches and expiry if chosen | F14, prototype approval |

---

## 11. Permissions and roles

Permissions (`module.action`):
`inventory.view`, `inventory.items` (master data), `inventory.receive` (GRN), `inventory.transfer`, `inventory.transfer_receive`, `inventory.adjust`, `inventory.count`, `inventory.count_post`, `inventory.recipes`, `inventory.production`, `inventory.purchase` (PO), `inventory.reports`, `inventory.approve` (manager PIN for large counts and adjustments).

| Role | Gets |
|---|---|
| **storekeeper** (new) | view, items, receive, transfer, transfer_receive, adjust, count, production, purchase, reports. **Not** count_post above the threshold, not recipes. |
| manager / admin | all |
| kitchen / bar | (F17) transfer request, transfer_receive, adjust (waste), count at their own location |

**Storekeeper and the admin panel:** `User::canAccessPanel` lets the storekeeper into `/admin`, but every non-Inventory resource, page and widget is hidden from them, and the policies refuse them on the server. A Pest test checks that a storekeeper gets 403 on a non-Inventory admin page. With Inventory off, the storekeeper can't sign in to `/admin` at all.

---

## 12. Open questions

1. **Bar tots (waiting for the client).** Does the bar sell spirits by the tot (25 / 50 ml) from 750 ml bottles? If yes, are partly used bottles counted in **tenths** of a bottle or **by weight**? The schema already supports it: arrack is kept in ml, a tot's recipe is 25 ml, and the count screen converts tenths or grams to ml.
2. ~~Batches and costing~~: decided 6 Dec 2026. WAC, batches off (§1, §7).
3. ~~Void stock action~~: decided 6 Dec 2026 (§6).
4. ~~Storekeeper access before F17~~: decided 6 Dec 2026. Into `/admin`, Inventory group only (§11).
5. ~~Minibar~~: decided 6 Dec 2026. One `MINIBAR` location (§1).
