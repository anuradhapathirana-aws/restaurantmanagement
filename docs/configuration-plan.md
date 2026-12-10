# Restaurant POS: Configuration Plan (settings)

**Status:** approved design, Dec 2026. It is built in **F0** (Core).
**Related:** [`database-plan.md`](database-plan.md) (the `settings` table, §5.1), [`database/schema.dbml`](database/schema.dbml), [`prototype-spec.md`](prototype-spec.md) §0.6–0.7.

Each client's installation is configured here, not in code (`CLAUDE.md`: never fork per client). This file lists **every POS setting**, where it can be set, its default, and how the code reads it.

---

## 1. Decisions (Dec 2026)

| Topic | Decision |
|---|---|
| Storage | **Key/value with 3 levels**: installation → outlet → terminal. The lowest level that has a value wins. Every setting is declared once in code. |
| Rounding | **Configurable** money decimals and rounding mode, an optional **cash rounding** of the total, and tax rounded **per bill (per rate) or per line**. |
| Tax pricing | Setting `tax.prices_include_tax`, **default off** (VAT added on top, as in the prototype). |
| Touch / non-touch | Per-terminal setting `device.input_mode`. Only **touch** (the approved prototype) is built now. A **separate compact screen for non-touch terminals will be designed later** (prototype + spec first). The value `keyboard` is reserved for it. |
| Display rounding | Not a setting. Tiles and lists show whole rupees, and totals use `money.decimals` (spec §0.6). |

---

## 2. Storage

### 2.1 The `settings` table
| Column | Type | Notes |
|---|---|---|
| `id` | ulid | |
| `scope` | varchar(10) | `global` \| `outlet` \| `terminal` (PHP enum `SettingScope`) |
| `scope_ref` | char(26) | `''` for global, otherwise the outlet or terminal ULID |
| `group` | varchar(40) | `money`, `tax`, `device`… (§4) |
| `key` | varchar(60) | `decimals`, `cash_rounding.step`… |
| `value` | json | checked against the definition in code |
| `updated_by` | ulid → users | |
| `origin` | varchar(5) | `edge` \| `cloud`: where the last change was made (§3.1a) |
| timestamps | | |

- Unique index `(scope, scope_ref, group, key)`.
- **Only values that differ from the code default are stored.** An empty table = a working installation with the prototype's defaults.

### 2.1a Not here: the installation profile
The edition (Hotel / Restaurant / POS Lite), the module flags (`POS_MODULE_*`), the licence and the install type are **not client settings**.
- Only the IT company sets them, with the installer.
- The admin panel shows them read-only (Admin → About this installation).
- See [`installation-profile.md`](installation-profile.md).
- A setting that belongs to a module that's off (for example `rooms.*` with Rooms off) is hidden in the admin panel and keeps its default.

### 2.2 What is *not* a setting
Anything with its own relations or rows stays in its own table and is managed in Filament:

`tax_rates`, `stations`, `printers`, `payment_methods`, `reasons`, `buffet_sessions` (+ rates), `outlet_order_types` (enabled types + service charge rate), `document_sequences` (number prefixes), `floor_sections` / `dining_tables`, `room_types` / `rooms`.

### 2.3 Resolution
```
value(group.key, terminal) =
    terminal row   (if the key allows scope T)
 ?? outlet row     (terminal's outlet, if the key allows scope O)
 ?? global row
 ?? default declared in code
```
- The result is cached per terminal (`settings:{terminal_id}:{settings_version}`). Any change bumps `settings_version`, so old cache entries are simply not read again.

---

## 3. How the code uses it (built in F0)

```
backend/app/Core/Settings/
  SettingScope.php          enum: global|outlet|terminal
  SettingType.php           enum: int|decimal|money|bool|string|enum|time|list
  SettingDefinition.php     key, type, default, rules (min/max/allowed), scopes, visibility, label, help
  SettingsCatalogue.php     registry; each module adds its groups in its ServiceProvider
  Catalogue/MoneySettings.php, TaxSettings.php, DeviceSettings.php …   (one class per group)
  SettingsRepository.php    for(Terminal|Outlet|null) → resolved values, cached
  Actions/UpdateSetting.php validate → check scope → save → audit → bump version → broadcast after commit
  Events/SettingsChanged.php  Reverb broadcast (private channel per outlet)
```

- **Reading:** modules always use `SettingsRepository`, never raw rows. Example: `$settings->for($terminal)->money('reservations.advance_per_guest')`.
- **Module-owned settings:** an optional module (Rooms, Kds, Aggregators…) registers its own group in its ServiceProvider. When the module is off, its settings don't appear.
- **API:** `GET /api/terminal/config` returns `{ version, values }` for the calling terminal (only `pos`-visible keys).
  - `pos-app` keeps them in the terminal database (SQLite in Tauri, Dexie elsewhere; architecture-plan §3.3a) and reloads them when the `SettingsChanged` event arrives.
  - The POS never reads settings on each tap.
- **Filament:** a **POS settings** page.
  - One tab per group, with a scope switcher (Installation / Outlet ▾ / Terminal ▾).
  - Each field shows where its value comes from ("Set here", "Inherited from Outlet", "Default") and, when set at this level, has **Reset to inherited**.
  - Fields that a scope doesn't allow are hidden at that scope. Fields the user may not change at that scope are shown disabled.
  - **Save** writes only the fields that changed, all or nothing, so an unchanged inherited value is never copied down a level. With **Apply from** filled, the same changes become scheduled changes instead.
  - Managers open the page at the Outlet level (they can't change installation values).
  - Logos are uploads (`image` on the definition, stored on the public disk under `branding/`). Enum options show labels from the definition (`optionLabels`).
  - Built in F0: `app/Core/Filament/Pages/PosSettings.php`; who may change what is `App\Core\Settings\SettingsAccess`.
- **Money maths** on the server uses `brick/math` `BigDecimal` (already a Laravel dependency), with the rounding mode from settings. `lib/money.ts` uses `money.decimals` only to format.

### 3.1 Security
- Changing settings needs permission **`settings.manage`** (admin; manager only for outlet and terminal scopes of groups marked `manager_editable`).
- Every change is logged with activitylog (old → new, scope, user).
- Visibility per definition:
  - `pos`: sent to terminals;
  - `admin`: never leaves the server (e.g. future integration keys).
- **No secrets in settings.** API keys and webhook secrets stay in `.env` / encrypted config.
- Values are validated on the server against the definition (type, range, allowed list). Bad JSON never reaches the business code.

### 3.1a Changes from outside the hotel, and "Apply from"
- With the **cloud node** on, the owner can change settings and the menu in the **cloud** admin panel. The hotel server pulls the change (`sync.pull_interval_seconds`) and saves it through the same `UpdateSetting` / menu Actions. It's audited with the owner as `updated_by` and `origin = cloud`. Then it bumps the version and broadcasts `SettingsChanged` / `MenuChanged`, so the terminals reload. Architecture-plan §3.3 has the full flow.
- **Which copy wins** for settings and menu rows: the **latest change** (`updated_at`, servers on NTP time). On an exact tie, the cloud wins. Sales, payments, rooms and shifts are never edited in the cloud.
- **Apply from:** any setting or menu change can be saved with an **Apply from** date and time instead of "now". It's stored in `scheduled_changes` (database-plan §5.1). A scheduler job applies it at that time, for example "new prices from Sun 6 Dec, 06:00", so prices don't change in the middle of dinner service.
  - Filament shows **Scheduled changes** (what, when, who) with **Apply now** and **Cancel**.
  - A change scheduled while the internet is down is applied by the hotel server on time, because the scheduled row is already on the hotel server.
- Without a cloud node, the owner reaches the hotel server's own admin panel through a **VPN** (Tailscale or WireGuard). The server is never opened directly to the internet.

### 3.2 Adding a new setting
1. Add a `SettingDefinition` to the group class (key, type, default = current behaviour, scopes, visibility).
2. Read it through `SettingsRepository`. Don't create a migration; the table doesn't change.
3. Add it to the catalogue in §4 below, and to the spec if the UI shows it.
4. Write a Pest test for the default and for one override.

---

## 4. Settings catalogue

Scopes: **G** installation, **O** outlet, **T** terminal. The defaults are the prototype's values, so an empty table behaves like the prototype.

### business
| Key | Type | Default | Scope | Notes |
|---|---|---|---|---|
| `name` | string | "Restaurant POS" in code; the seeder stores "Lavinia Bay Beach Hotel" | G/O | rail, login, receipts |
| `legal_name` | string | – | G | printed on receipts if set |
| `address`, `phone`, `email` | string | **[from the client]** | G/O | receipts |
| `tax_reg_no` | string | – | G | VAT registration no. on receipts |
| `business_day_cutoff` | time | 04:00 | G | sales before this time count for the previous day (reports, Z) |
| `logo_emblem`, `logo_full` | file path | seeded assets | G/O | spec §0.5. The installation's emblem is also the admin panel's logo (sidebar and sign-in page). Clearing a logo at a level stores an empty value there (JSON null), which does not inherit. |
| `login_background` | file path | seeded `login-rooms.jpg` | G/O | F1: the photo that fills the POS sign-in screen (spec §1). Without one, the screen shows the plain rail colour. |

### locale
| Key | Type | Default | Scope |
|---|---|---|---|
| `currency_code` | string | LKR | G |
| `currency_symbol` | string | LKR | G |
| `symbol_position` | enum before/after | before | G |
| `thousand_separator` / `decimal_separator` | string | `,` / `.` | G |
| `date_format` | string | `ddd D MMM` ("Mon 30 Nov") | G |
| `time_format` | enum 24h/12h | 24h | G |
| `language` | string | en | G/T |

The timezone stays in `APP_TIMEZONE` (.env), because it must be known before the database is read.

### money (rounding)
| Key | Type | Default | Scope | Notes |
|---|---|---|---|---|
| `decimals` | int 0–2 | **2** | G | precision of every calculation step and of totals |
| `rounding_mode` | enum half_up / half_even / up / down | **half_up** | G | half_up = the prototype's `Math.round` |
| `cash_rounding.enabled` | bool | **false** | G/O | |
| `cash_rounding.step` | int: 1 / 5 / 10 | 1 | G/O | round to the nearest LKR 1, 5 or 10 (whole rupees, so stored as an int) |
| `cash_rounding.applies_to` | enum cash_only / all | cash_only | G/O | cash_only: only a cash payment is rounded; all: the bill total itself |
| `cash_rounding.method` | enum nearest / down | nearest | G/O | down = never charge the guest more |

### tax
| Key | Type | Default | Scope | Notes |
|---|---|---|---|---|
| `prices_include_tax` | bool | **false** | G | false = VAT added on top (prototype) |
| `rounding_level` | enum per_bill_rate / per_line | **per_bill_rate** | G | where tax is rounded (§5) |
| `service_charge_taxable` | bool | true | G | VAT on net + service (prototype) |
| ~~`default_tax_rate_id`~~ | – | – | – | **Not a setting** (F2): the default rate for new menu items is `tax_rates.is_default` (one row), edited in Admin → Settings → Tax rates. A setting would store the same thing twice |

The service charge rate is per outlet and order type, in `outlet_order_types` (not a setting).

### discounts
| Key | Type | Default | Scope |
|---|---|---|---|
| `cashier_limit_percent` | decimal | 10 | G/O |
| `require_reason` | bool | true | G/O |
| `allow_line_discount` | bool | true | G/O |

### orders
| Key | Type | Default | Scope |
|---|---|---|---|
| `default_guests` | int | 2 (capped at the table's seats) | G/O |
| `undo_seconds` | int | 6 | G/O |
| `buffet_grace_minutes` | int 0–240 | 90 | G/O |
| `after_send` | enum stay / clear / tables | **stay** | G/O/T |
| `after_bill` | enum stay / clear / tables | **stay** | G/O/T |
| `after_payment` | enum clear / tables | **clear** | G/O/T |

**Buffet default session** (`buffet_grace_minutes`, spec §4, F4 D1): a new buffet order starts with the session running now. After a session ends it stays the default this many minutes, for late guests; then the next session takes over. With Lunch ending 15:30 and 90 minutes, Dinner becomes the default at 17:00, as the prototype.

**What the cart does after Send, Print bill and payment** (`after_*`, spec §2.8):
- `stay` keeps the order on screen.
- `clear` empties the cart so the cashier can take the next order. Dine-in shows no order; other types open a new empty order of the same type.
- `tables` clears the cart and opens the floor plan. It applies to Dine-in only; other types behave like `clear`.

Rules:
- The order is never closed by this setting. It stays open on its table and under Open orders until it is paid.
- `after_payment` has no `stay`, because a paid order is finished.
- The cart clears only after the server confirms the Send or Print bill. If the call fails, the order stays on screen with the error, so nothing is lost.
- A partly paid split bill stays on screen until every part is paid, whatever `after_payment` says.
- These are terminal-level conveniences (scope T), so a busy counter terminal can clear after Send while a waiter tablet keeps the order. Typical setups:
  - counter cashier: `clear` after Send;
  - waiter tablet: `tables` after Send.

### reservations (module Tables)
| Key | Type | Default | Scope |
|---|---|---|---|
| `hold_hours` | decimal | 2 | O |
| `slot_minutes` | int | 30 | O |
| `first_slot` / `last_slot` | time | 11:00 / 22:30 | O |
| `default_time` | time | 20:00 | O |
| `max_guests` | int | 30 | O |
| `advance_per_guest` | money | 1,000 **[policy to confirm]** | O |
| `advance_quick_amounts` | list money | [5000, 10000] | O |
| `refund_cutoff_hours` | int | 24 | O |

- Built in F8 (`ReservationSettings`, registered by the Tables module, so it has no tab with Tables off; manager-editable; sent to terminals). `hold_hours` holds each table that long before and after the booking time; another booking clashes when its time falls inside the hold. The advance receipt prints "Cancel at least {refund_cutoff_hours} hours before for a full refund." No anonymous bookings (owner, F8 D1), so there is no privacy setting for them.

### rooms (module Rooms)
| Key | Type | Default | Scope |
|---|---|---|---|
| `check_in_time` / `check_out_time` | time | 14:00 / 12:00 | G |
| `advance_options` | list enum | [none, half, full] | G |
| `id_required` | bool | true | G |

### kitchen (module Kitchen)
| Key | Type | Default | Scope |
|---|---|---|---|
| `ticket_warn_minutes` | int 1–120 | 10 (amber) | G/O |
| `ticket_late_minutes` | int 1–180 | 15 (red) | G/O |
| `kot_copies` | int 1–3 | 1 | G/O |
| `print_void_ticket` | bool | true | G/O |
| `combine_station_tickets` | bool | false | O/T |

- Built in F5 (`KitchenSettings`, core group "Kitchen", manager-editable, sent to terminals). `combine_station_tickets` waits for the single-PC work (F21, F5 D7).

- `combine_station_tickets`: when kitchen and bar print on the **same printer** (POS Lite), print **one** slip with KITCHEN and BAR sections instead of one slip per station. Ticket numbers stay per station (KOT-0046, BOT-0016).
- Which printer each station uses is not a setting. It's the `stations.printer_id` row, which the installer seeds and the admin can change.

### inventory (module Inventory)
Not in the prototype; these defaults are proposed in [`inventory-plan.md`](inventory-plan.md) and confirmed with the client in F14.

| Key | Type | Default | Scope | Notes |
|---|---|---|---|---|
| `allow_negative_stock` | bool | true | G | A sale is never blocked by stock. Off only blocks posting documents that would go below zero. |
| `auto_sold_out` | bool | false | G/O | Mark a retail item sold out when its stock location reaches 0 (§6 of the inventory plan). **Added to Settings with F20**, which shows sold-out dishes on the POS; until then it doesn't exist (F14 D4). |
| `costing_method` | enum | `wac` | G | `wac` only (decided Dec 2026); `fifo` would need batches. |
| `purchase_tax_in_cost` | bool | false | G | Whether purchase VAT is part of stock cost. |
| `target_food_cost_percent` | rate | 35.00 | G/O | The recipe screen shows food cost above this in red. Added to Settings with F15 (Settings → Inventory, "Target food cost (%)"). |
| `adjustment_approval_threshold` | money | 10,000 | G | An adjustment (waste, correction…) worth more needs a manager PIN. |
| `count_approval_threshold` | money | 10,000 | G | A stock count whose total variance is worth more needs a manager PIN. |

### receipts
| Key | Type | Default | Scope |
|---|---|---|---|
| `header_lines` | list string | [] | O/T |
| `footer` | string | "Thank you. Come again!" | O/T |
| `show_logo` | bool | true | O/T |
| `auto_print` | bool | true | O/T |
| `copies` | int | 1 | O/T |

### cashup
| Key | Type | Default | Scope |
|---|---|---|---|
| `opening_float_default` | money | 10,000 | G/O |
| `float_quick_amounts` | list money | [5000, 10000, 15000, 20000] | G/O |
| `denominations` | list money | [5000, 2000, 1000, 500, 100, 50, 20, 10, 5, 2, 1] | G |
| `blind_count` | bool | false (expected cash is shown while counting, as in the prototype). Not used yet: a blind count has no design; it is drawn in the prototype first if the client wants it (F11 D8). | G/O |

### security
| Key | Type | Default | Scope |
|---|---|---|---|
| `pin_length` | int 4–6 | 4 | G |
| `pin_max_attempts` | int | 5 | G |
| `pin_lockout_minutes` | int | 5 | G |
| `auto_lock_idle_minutes` | int | 0 (off) | G/T |

### privacy
| Key | Type | Default | Scope | Notes |
|---|---|---|---|---|
| `unsaved_details_days` | int | 30 | G | |
| `phone_country_code` | int 1–999 | 94 | G | (F3) a local number (`077 123 4567`) is matched as `+94771234567`, so a saved guest is found however the number is typed |

### sync (module Sync, only with the cloud node)
| Key | Type | Default | Scope | Notes |
|---|---|---|---|---|
| `pull_interval_seconds` | int 5–300 | 10 | G | how often the hotel server asks the cloud for menu and settings changes while online |
| `push_batch_size` | int | 200 | G | outbox rows pushed per run |
| `notify_menu_changes` | bool | true | O/T | show the cashier "Menu updated by {name} from outside the hotel: …" with **See changes** (spec §13) |

### device (per terminal)
| Key | Type | Default | Scope | Notes |
|---|---|---|---|---|
| `input_mode` | enum touch / keyboard | **touch** | T | only `touch` is active. `keyboard` = the future compact non-touch screen, shown as "Planned" in Filament until it is designed and built |
| `onscreen_keyboard` | bool | true | T | the starting state of the rail's **Keys on/off** button |
| `theme` | enum system / light / dark | system | T | spec §0.2 |
| `sounds` | bool | true | T | |
| `offline_direct_print` | bool | true | G/T | hotel server unreachable: the Tauri POS prints KOT/BOT straight to the station printers so the kitchen keeps cooking. Off = tickets wait until the server is back. Browser tablets always wait. |
| `offline_resume` | bool | true | G | hotel server unreachable: the person signed in last on a terminal can carry on without a PIN check, with no manager approval rights until the server is back. Off = nobody can sign in until the server is back. |
| `version_check_minutes` | int 1–60 | 5 | G/T | safety net: the terminal compares its menu and settings versions with the hotel server this often, in case a `MenuChanged` / `SettingsChanged` message was missed. It works with or without the cloud node. |

---

## 5. Rounding and tax rules

These are the rules the server's `RecalculateOrder` follows. With the default settings they reproduce the prototype's `totals()` exactly (`demo-bistro-pos.html`, `totals()`).

Let `R(x)` = round x to `money.decimals` using `money.rounding_mode`.

1. `subtotal` = Σ (unit price incl. options × qty). Not rounded; it is already exact at 2 decimals.
2. `line_discount_total` = **R(Σ raw line discounts)**. Rounded **once on the sum**, like the prototype. Each line's `discount_amount` is stored for display, and the order total uses the rounded sum.
3. `order_discount` = percent: R((subtotal − line discounts) × % / 100). Amount: min(amount, what is left).
4. `net` = subtotal − R(line discounts + order discount).
5. `service` = R(net × service rate) when the order type has service.
6. **Tax**
   - `per_bill_rate` (default): for each tax rate, tax = R((that rate's share of net + its share of service) × rate). With one rate (all 18%) this equals the prototype's R((net + service) × 18%).
   - `per_line`: each line's tax is rounded, then summed.
   - `prices_include_tax = true`: prices already contain tax, so tax = R(gross × rate / (100 + rate)) and it is not added to the total.
7. `total` = R(net + service + tax).
8. **Cash rounding** (only when enabled):
   - `applies_to = all`: `orders.rounding_amount` = rounded total − total. The bill shows a **Rounding** line and the rounded total.
   - `applies_to = cash_only`: the bill total stays exact. A cash tender for the remaining amount is rounded, and the difference goes to `payments.rounding_amount`.
   - The Z report shows the "Rounding" total. Lines with 0 are never printed.
9. Closed orders keep their stored totals, so a setting change never alters a past bill. Open orders are recalculated with the new settings on their next change.

A Pest test (F2) runs the same sample orders through the prototype's `totals()` and through `RecalculateOrder` with default settings. The results must match to the cent. The sample orders cover line discounts, percent and amount order discounts, service and no-service types, and buffet.

---

## 6. Open items
- **Non-touch compact screen:** design it in the prototype and spec first (a later phase), then activate `device.input_mode = keyboard`.
- **Receipt address, phone, VAT no.:** still needed from the client (spec §10).
- **Advance per guest and buffet prices:** policy to confirm with the client.
