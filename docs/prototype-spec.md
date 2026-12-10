# POS Prototype Specification

**Status:** approved by the client (Lavinia Bay Beach Hotel), Nov 2026.
**Source of truth:** [`docs/prototype/demo-bistro-pos.html`](prototype/demo-bistro-pos.html), published at https://claude.ai/artifact/4VVKY3BMyGavtDAiTmEck2.

The real POS (`pos-app/` + `backend/`) must look and behave **exactly like the prototype**. This file writes down every screen, rule and number in it, so each feature can be built in its own chat session.

**Rules for every feature session**
- Read **§0 Shared foundation** and the feature's own section before writing code.
- Open the prototype in a browser and click through that feature first.
- Where this file and the prototype disagree, **the prototype wins**. Fix this file in the same branch.
- Anything marked **[demo only]** exists only to make the prototype clickable. Don't build it.
- Business rules are enforced by the **server**. The UI copies the rule only to give fast feedback (CLAUDE.md, Frontend security).
- Keep the wording of buttons, toasts, hints and errors as written here. They were chosen with the client.

**Feature map.** One row = one feature = one or more chat sessions, built in this order.

| # | Feature (section) | Backend module | `pos-app/src/features/` | Depends on |
|---|---|---|---|---|
| F0 | Shared foundation (§0), settings, licence check, Admin → Terminals and About this installation | Core (incl. `app/Core/Licensing`, `app/Core/Settings`) | `app/`, `components/ui`, `lib/`, `styles/` | – |
| F1 | Sign-in, PIN and shift open (§1) | Auth | `auth` | F0 |
| F2 | Order screen and cart (§2) | Menu, Orders | `menu`, `orders` | F1 |
| F3 | Order types and customer details (§3) | Orders, Rooms | `orders` | F2 |
| F4 | Buffet (§4) | Orders | `orders/buffet` | F2 |
| F5 | Send to kitchen & bar, tickets, KDS (§5) | Kitchen, Printing | `kitchen` | F2 |
| F6 | Floor plan, merge, move items, move table (§6) | Tables | `tables` | F2 |
| F7 | Free-tables bar (§7) | Tables | `tables` | F6 |
| F8 | Table reservations with advance (§8) | Tables, Billing | `tables/reservations` | F6, F10 |
| F9 | Line edit, discounts, voids, manager approval (§9) | Orders, Billing | `billing` | F2 |
| F10 | Payment, split bill, receipts (§10) | Billing | `billing` | F9 |
| F11 | Cash-up, X and Z reports (§11) | Billing, Reports | `cashup` | F10 |
| F12 | Room booking (§12) | Rooms | `rooms` | F1 |
| F13 | Open orders, hold, offline indicator (§13) | Orders, Sync | `orders` | F2; F5 + F21 for printing straight to the printers while the server is unreachable |

- **F0 also covers:**
  - `lib/db.ts` with its IndexedDB (Dexie) side; F21 adds the SQLite side.
  - Admin → **Terminals**: register a device, its prefixes, last seen, menu and settings versions. F13 adds the **Refresh** button.
  - Admin → **About this installation**, with the signed licence checked offline (`installation-profile.md` §3).
  - **Pairing a terminal:** Admin → Terminals → **Pair a device** shows a one-time 6-digit code (10 minutes). The device sends it to `POST /api/terminal/pair` and gets its device token. The device's first-run **"Connect this terminal"** screen (server address + code) is **prototype first**: it is designed before F1. Until then, development uses `php artisan pos:terminal:token POS-01`.

**Inventory features (planned, not in the prototype yet).** F14–F16 are back-office screens in the admin panel and need no prototype screens. **Build order (owner, 9 Dec 2026, at the client's request):** F14 is built after F11 and before F12; F15 follows straight after F14 (owner, 10 Dec 2026); then F12, F13, and F16 after F13. F17's touch screens must be added to the prototype and to this file, with the client's OK, before they are built. Plan: [`inventory-plan.md`](inventory-plan.md).

| # | Feature | Backend module | `pos-app/src/features/` | Depends on |
|---|---|---|---|---|
| F14 | Stock basics + retail items (admin panel) | Inventory | – | F2, F5, F9 |
| F15 | Recipes and food cost (admin panel) | Inventory | – | F14 |
| F16 | Purchasing (admin panel) | Inventory | – | F14 |
| F17 | Stock touch screens, batches (**prototype first**) | Inventory | `stock` | F14 |

**POS features still to design (planned, not in the prototype yet).** The plans need them, but the approved prototype has no screen for them. Each one is designed in the prototype and in this file first, with the client's OK, and only then built.

| # | Feature | Why it is needed | Backend module | `pos-app/src/features/` | Depends on |
|---|---|---|---|---|---|
| F18 | Room check-out and room bill (**prototype first**) | Charge to room (§10) and room advances (§12) post to the room bill (`room_folio_entries`), but nothing settles it yet. Check-out needs a balance of 0 and prints a receipt. Paid at the front desk drawer (§11). | Rooms, Billing | `rooms` | F10, F11, F12 |
| F19 | Refund a paid bill (**prototype first**) | Only reservation advances can be refunded today (§8). A paid bill has no refund or reversal. Needs manager approval (`billing.refund`) and its own place in cash-up. | Billing | `billing` | F10, F11 |
| F20 | Sold-out dishes (86) on the POS (**prototype first**) | `menu_item_outlet.is_available` exists and Inventory's auto sold-out uses it, but the prototype doesn't show how a sold-out dish looks or who can switch it. | Menu | `menu` | F2 |

**Platform and back-office features (no prototype screens).** Their design is in [`architecture-plan.md`](architecture-plan.md) and [`installation-profile.md`](installation-profile.md). Admin screens follow Filament's standard look.

| # | Feature | Contents | Depends on |
|---|---|---|---|
| F21 | Windows desktop app (Tauri, `desktop/`) | Kiosk shell, SQLite side of `lib/db.ts`, device token in the OS secure store, printing straight to the station printers when the server is unreachable (TCP 9100, USB for POS Lite), cash drawer, auto-update (architecture-plan §3.3, §3.3a) | F0, F5 |
| F22 | Installer, backups and updates (`installer/`) | `pos:install`, `pos:edition`, licence file, seeding per edition, nightly encrypted backups, release update with backup first (installation-profile §6) | F0 |
| F23 | Admin reports | Sales, items, payments, voids and discounts, tax, advances, by day / outlet / terminal (Filament, `dataviz` for charts) | F11 |
| F24 | Aggregators (Uber Eats, PickMe) | Signed webhooks on the cloud node, `aggregator_orders`, import into PickMe / Uber Eats orders (architecture-plan §3.3) | F3, F25 |
| F25 | Cloud node and sync | `APP_MODE=cloud`, `sync_outbox` push, `sync_inbox` pull of menu and settings changes, remote reports (architecture-plan §3.3) | F0, F2 |

---

## 0. Shared foundation

### 0.1 Target device and layout
- Built first for a **1366×768 touch terminal**. Nothing may scroll the page itself: every screen fits 1366×768, and only inner lists scroll.
- At **600px wide**, the screen must not scroll sideways.
- This touch layout is the only one built now (`device.input_mode = touch`). A compact screen for non-touch terminals will be designed later, here and in the prototype first ([`configuration-plan.md`](configuration-plan.md)).
- **App shell:**
  - Grid of a 78px **left rail** + main area, 6px gaps and 6px outer padding (respect `safe-area-inset`).
  - On the sign-in screen the rail is hidden and the padding is 0.
- **Order screen:** three columns, **136px categories | flexible menu | 376px cart**.

### 0.2 Design tokens (copy exactly into `styles/` as Tailwind `@theme` tokens)
- **Fonts:**
  - UI font **IBM Plex Sans**, figures and codes **IBM Plex Mono**.
  - Body text is 13px with line-height 1.35.
- **Radius:** 8px for cards and panes, 6px for small controls.
- **Light theme colours:**

  | Token | Light | Use |
  |---|---|---|
  | `bg` / `surface` / `surface-2` / `surface-3` | `#ECEFF3` / `#FFFFFF` / `#F4F6F9` / `#E2E7EE` | page, panes, inputs |
  | `line` / `line-strong` | `#CCD4DE` / `#97A3B4` | borders, scrollbar |
  | `fg` / `muted` / `faint` | `#0F1828` / `#3F4C5E` / `#5F6B7C` | text |
  | `primary` (sapphire) + `primary-soft` | `#1C4F8D` / `#E1EAF6` | Send, selected, main actions |
  | `go` (green) + `go-soft` | `#127A4B` / `#DBF0E4` | **Pay and Complete only**, Free tables |
  | `warn` + `warn-soft` | `#A65A08` / `#FBEBD6` | Not sent, warnings |
  | `billed` + soft | `#5A3FB3` / `#ECE7FA` | Bill printed |
  | `reserved` + soft | `#566173` / `#E5E9EF` | Reserved |
  | `danger` + soft | `#B3261C` / `#FAE2DF` | Void, refund, errors |
  | `rail`, `rail-hover`, `rail-active` | `#14243B`, `#1E3352`, `#2B4A75` | left rail |
  | `paper` / `ink` | `#FFFEF7` / `#161616` | printed-paper previews |

- **Category colours** (shown as a 4px left border on category buttons and dish tiles):

  | Category | Light | Dark |
  |---|---|---|
  | Popular | `#B7821B` | `#E2AE4A` |
  | Sri Lankan | `#BF5F1A` | `#E58C4C` |
  | Western | `#2E6CAD` | `#6EA4DE` |
  | Chinese | `#B3372D` | `#E5736A` |
  | Desserts | `#9E4A7E` | `#D38AB7` |
  | Tea & coffee | `#76502F` | `#C0956E` |
  | Juices | `#218656` | `#4FC287` |
  | Bar | `#4F46B3` | `#958FEF` |
  | Buffet | `#0E7C86` | `#4FC3CC` |

- **Dark theme:** follows the system setting, and can be forced with `data-theme`. Values are in the prototype's `@media (prefers-color-scheme: dark)` block, for example `bg #0A0F18`, `surface #111A28`, `primary #6AA5F2` and `go #40C182`. Copy the whole block.

### 0.3 Touch sizes (POS standard, never smaller)

| Control | Height |
|---|---|
| Order-type tabs (icon above label) | **52px** |
| Category buttons, Send, Print bill, Pay, cart actions | **48px** |
| Free-tables section tabs | 44px |
| Dish tiles | 72px minimum, grid `auto-fill, minmax(128px, 1fr)`, 5px gap |
| Function keys, keypad keys | 40px |
| Inputs | 36px |
| Qty −/+, line edit and remove, chips | **32px minimum** |
| Floor-plan table tiles | 80px |

### 0.4 Shared components (build once in F0, reuse everywhere)
- **Left rail**, from top to bottom:
  - Hotel emblem logo.
  - Navigation: **Order**, **Tables** (badge: occupied tables), **Rooms**, **Kitchen** (badge: tickets not served), **Cash-up**.
    - Each role sees **only its own screens** (§0.7); the others are hidden, not greyed. For example, a cashier has no Rooms button and a receptionist sees only Rooms.
    - Opening a hidden screen by link goes to the role's first screen, with a toast:
      - "The order screens are for cashiers, waiters and managers."
      - "Room booking is for reception and managers."
      - "Cash-up needs a cashier, a receptionist or a manager."
  - The Setup button **[demo only]** is shown only to roles with the order screens.
  - Spacer.
  - **Connection** dot: Online / Offline / No server. Tapping it opens **Terminal status** (§13).
  - **Keys on/off** (on-screen keyboard toggle).
  - **Setup** **[demo only]**: tries the "after Send / Print bill / payment" settings (§2.8). It's not built in the real POS; those are admin settings.
  - Current user: avatar + short name. Tapping it **locks** the terminal and goes to sign-in.
  - Clock (HH:MM, 24-hour, refreshes every 15 s).
- **Pop-up keypad:**
  - Keys 1–9, then `C`, `0`, `⌫`. Money keypads use `00`, `0`, `⌫` instead.
  - A **display box** above the keys shows the value and a small unit (pcs, %, LKR, code).
  - Typing replaces leading zeros.
  - Maximum length per use: code 3 digits, quantity 3 (max 99), discount % max 100, money 7.
- **Dialog (modal):**
  - Title + one-line subtitle + × close at the top.
  - The body, then a footer: secondary buttons on the left, primary on the right.
  - Tapping the backdrop or pressing Esc closes it. A backdrop tap counts only when it **starts** on the backdrop, so a tap that slides off a button never closes the dialog.
  - Opening it focuses the primary button.
  - Sizes: normal, `wide` and `xwide` (reservation).
- **Manager approval dialog:**
  - A **reason** chip group plus a 4-dot PIN pad.
  - If the signed-in user is a manager, the pad is replaced by "You are signed in as a manager, so you can approve this yourself." with an **Approve as {name}** button.
  - Under the pad: "Ask a manager to enter their PIN."
  - A wrong PIN shows "That PIN is not right. Try again." and clears the dots.
- **Toasts:**
  - Bottom centre, at most **2 at once**, and they never cover an open dialog.
  - They don't catch taps, except on their action button.
  - They disappear after 3.8 s, or 5.5 s when they have an action (Undo, View tickets).
- **On-screen keyboard:**
  - Slides up when a text field gets focus, if **Keys on**.
  - Layouts:
    - QWERTY: number row, Shift, `?123`, `,`, Space, `.`, Done.
    - Symbols.
    - A **phone pad** for `tel` fields: 1–9, `:`, `0`, `+`, ⌫, ABC, Done.
  - A bar on top of the keys shows the field name and its current value, so a covered field is still readable.
  - When a tap moves focus out of the field, for example onto a dialog's **Check in** or **Confirm** button, the keyboard closes only **after** the tap ends. Closing it mid-tap moves the dialog, and the tap would miss its button.
  - Esc or Done closes it. Done in menu search behaves like Enter.
- **Printed-paper preview:**
  - Every print (KOT/BOT, bill, receipt, advance receipt, X/Z report) is shown in a dialog as an 80mm paper slip, using the `paper`/`ink` colours and a monospace font.
  - Receipts and reports carry the hotel's full logo in greyscale.
- **Empty states** always say what to do next. Examples: "Tap a dish, or use 123 to add one by its code."; "No dish matches “x”. Try part of the name or the 3-digit code." with **Clear search**.
- **Disabled buttons explain why:** a tooltip, or the helper line under the cart.

### 0.5 Branding
- Product name on screen: **Lavinia Bay Beach Hotel**, terminal label "POS-01, front counter".
- Rail and login use the gold emblem `assets/logo-emblem.png`. Bills and reports use the full logo `assets/logo-full.png`.
- These come from **settings** in the admin panel, per installation. Never hard-code them; the same build serves every client.

### 0.6 Money and numbers
- Currency **LKR**.
  - Tiles and lists show whole rupees (`LKR 1,650`).
  - Totals, payments and reports show 2 decimals (`LKR 12,084.38`).
- Money arrives from the API as decimal strings. `lib/money.ts` adds them up, and the server recalculates every total.
- Currency, separators, decimal places, rounding mode, cash rounding and tax-inclusive pricing are **settings**. The values above are their defaults. See [`configuration-plan.md`](configuration-plan.md) §4–5.
- Times use 24-hour HH:MM. Dates look like "Mon 30 Nov".

### 0.7 Roles (server-enforced; the UI hides or disables)

**Screens per role.** The rail shows only these; the server rejects API calls from other roles.

| Role | Screens (lands on the first) | Permission |
|---|---|---|
| Cashier | Order, Tables, Kitchen, Cash-up | `pos.use`, `cashup.close` |
| Waiter | Order, Tables, Kitchen | `pos.use` |
| Receptionist | Rooms, Cash-up (front desk drawer, §11) | `rooms.book`, `rooms.checkin`, `cashup.close` |
| Manager | all | all |

**Actions per role.**

| Role | Send / Print bill | Take payment | Drawer, Cash-up | Approve (PIN) | Book rooms, check in |
|---|---|---|---|---|---|
| Waiter | yes | no ("Waiters send orders and print bills. A cashier takes payment.") | no | no | no |
| Cashier | yes | yes | yes | no | no |
| Receptionist | no | no | yes (front desk drawer) | no | yes |
| Manager | yes | yes | yes | yes | yes |

- **Table reservations** (§8): cashiers and managers book, cancel, mark no-shows and change tables; waiters only open a reservation, seat the guests and give a table to a walk-in.
- A cashier can still **charge a bill to a checked-in room** (§10). It reads the in-house guest list but can't open Rooms.
- Kitchen and Bar roles use the KDS screens only (`/kds`).
- The admin sets each user's role in the admin panel. Permissions are `module.action` (spatie/laravel-permission).

- **Settings (admin panel, not hard-coded):**
  - Service charge **10%**: Dine-in, Buffet and Room service only.
  - VAT **18%**.
  - Cashier discount limit **10%**.
  - Opening-float quick amounts 5,000 / 10,000 / 15,000 / 20,000.
  - Every setting, its default and its level (installation, outlet or terminal) is listed in [`configuration-plan.md`](configuration-plan.md) §4. Service charge rates are per outlet and order type.

### 0.8 Editions and optional modules (set by the IT company)
The edition and module flags come from the **installation profile** ([`installation-profile.md`](installation-profile.md)), not from client settings. The POS reads `modules` from `/api/terminal/config` and hides what's off. A screen of a module that's off is **hidden, not greyed**.

| Edition | Tables | Rooms | KDS | Printing |
|---|---|---|---|---|
| Hotel | on | on | on | Counter, kitchen and bar printers |
| Restaurant | on | off | on | Counter, kitchen and bar printers |
| POS Lite | off | off | off | One **Counter printer** for receipts and all tickets |

- **Tables off:**
  - Rail: no **Tables**. The order screen has no free-tables bar, Select table or Move table.
  - **Dine-in** opens a new order straight away, like Takeaway. The context row has a **Table no. or name** field (placeholder "e.g. 5 or Kasun") and a **Guests** stepper.
  - The cart title is "Dine-in 5", or "Dine-in A-0127" with no name. The steps read Type → **Customer** → Items → Send → Pay.
  - No table reservations: Open orders lists orders only.
  - After payment the cart opens a new Dine-in order. Payment says "Paid. Ready for the next order." The "Clear and open the floor plan" options of §2.8 are hidden.
  - The sign-in status line drops ", N tables in use".
- **Rooms off:**
  - No **Rooms** in the rail, no **Room service** tab, and no **Charge to room** in payment.
  - The Receptionist isn't on the sign-in screen, and there's no front desk drawer.
- **KDS off:**
  - No **Kitchen** in the rail. Send only prints.
  - View tickets has no "Open the kitchen screen" button, and its subtitle drops "and shown on the kitchen and bar screens".
- **One printer:**
  - Each ticket prints "Printed on Counter printer".
  - The View tickets subtitle is "Printed on the counter printer, one slip per station. Hand each slip to the kitchen or the bar."
  - A combined slip is optional (`kitchen.combine_station_tickets`).
- **Opening a hidden screen by link:** "Tables is not part of this installation (POS Lite edition)." It then goes to the role's first screen.
- **[demo only]** Setup → "Edition (set by the IT company at install, not by the hotel)": **Hotel / Restaurant / POS Lite**, with a one-line note.
  - Toast: "Edition: POS Lite. Tables, Rooms, kitchen screens are off. Kitchen tickets print on the counter printer."
  - The Setup dialog is now titled "Demo setup" / "Try what the real system sets elsewhere: the edition in the installer, the rest in the admin panel."

---

## 1. Sign-in, PIN and shift open (F1)

**Layout**
- The full-screen background photo is the lobby wall with the logo and room photos (`assets/login-rooms.jpg`), with soft dark gradients.
- **Left column:**
  - Emblem + "Lavinia Bay Beach Hotel / POS-01, front counter".
  - A status list with coloured dots:
    - Online and synced (or "Internet down. The local network keeps working.").
    - Kitchen and bar printers ready.
    - "N open orders, N tables in use".
    - "Shift open since HH:MM (name)", or "No shift open on this terminal" with an amber dot.
- **Right column:** a nearly transparent glass card (24px radius, 1px white border, light blur).
  - At the top: a large clock (48px) with the full date **under** it (for example "Monday 30 November 2026"), and a divider.
  - Then the current step.

**Steps**
1. **Who is using this terminal?** "Tap your name, then enter your PIN."
   - A staff tile has the photo (round), full name, and role. The shift owner also shows "Cashier, on shift since 15:20".
   - Tiles have a darker frosted background so the text stays readable over the photo.
2. **PIN:**
   - "All staff" back button, large photo, name, "{Role}. Enter your 4-digit PIN." (the number of digits is `security.pin_length`, default 4).
   - 4 dots + a big keypad.
   - Signs in automatically on the 4th digit.
   - A physical keyboard's digit keys also work.
   - Wrong PIN: "That PIN is not right. Try again."
3. **Open a shift**, for a cashier, manager or receptionist (roles with a cash drawer) when their drawer has no open shift. Waiters go straight in. Reception sees "No shift is open at the front desk. Count the cash in the front desk drawer and enter it as the opening float."
   - Everyone else:
   - "No shift is open on this terminal. Count the cash in the drawer and enter it as the opening float."
   - Amount display, quick chips, keypad.
   - **Open shift with LKR 10,000** (green; disabled at 0). The default is 10,000.
   - Then the toast "Shift opened with a float of LKR 10,000."
   - Waiters skip this step.
- After sign-in, the app goes to the screen that was open before the lock (default Order), and shows the toast "Signed in as {name}."
- **Lock** (rail avatar) closes any dialog and the keyboard, signs the user out, and remembers the screen.

**Backend:** device token (Sanctum) + `POST /auth/pin` (staff id, PIN), throttled, with a per-person lockout: "Too many wrong PINs. Try again in 5 minutes, or ask a manager." (`security.pin_max_attempts`, `security.pin_lockout_minutes`). The sign-in starts a staff session sent as `X-Staff-Session`. F1 opens the shift (`POST /shifts`); F11 closes it. A shift someone else already opened on this terminal skips step 3.

**[demo only]**
- "Demo terminal. Every PIN is 1234." and "Demo PIN for everyone: 1234".
- Sample staff photos. Real photos are uploaded in the admin panel, with the person's consent.

**Done when:** every step works with touch only, and a wrong PIN or a waiter sign-in behaves as described.

---

## 2. Order screen and cart (F2)

### 2.1 Menu column (left 136px)
- One button per category (48px), showing its name and the count of dishes, with the category colour as a left border.
- Categories: Popular, Buffet, Sri Lankan, Western, Chinese, Desserts, Tea & coffee, Juices & mocktails, Beer & cocktails.
- **Popular** is a curated list (an admin setting). Every other category comes from the menu.

### 2.2 Middle column, from top to bottom
1. **Order-type tabs** (52px, icon above label): Dine-in, Buffet, Takeaway, Pickup, Delivery, PickMe, Uber Eats, Room service. Covered in §3.
2. **Context bar** for the chosen type (§3).
3. **Search row:**
   - A search box: "Search dishes by name or code", with a × clear button.
   - A **123** button (Add by code).
   - **[demo only]** A **Test scan** button (§2.3).
   - A legend: kitchen icon "Kitchen", bar icon "Bar".
4. **Dish grid**, scrollable. Each tile shows:
   - Top line: the 3-digit **code**. On the right, either a station icon (kitchen or bar) or a badge:
     - "**N in order**"
     - "**N sent + M**" when the order has both sent and unsent lines of that dish.
     - A tile already in the order gets a primary outline.
   - The name, up to 2 lines.
   - Bottom line: **price** (`LKR 1,650`), plus an "**Options**" tag when the dish has options.
5. **Free-tables bar**, Dine-in only (§7).
6. **Function bar**: keys grouped by job, with a gap between groups.
   - **Order:** Hold, Reprint.
   - **Bill:** Discount, Split, Void.
   - **Shift:** Drawer, Cash-up, Customer, and a "+" free slot.
   - Customer is planned for Loyalty, phase 8: it shows a dot and the toast "Customer is planned for Loyalty (phase 8). Its button is already in place."
   - The "+" slot is for future modules: "Free slot. New modules can add their buttons here without changing the layout."
   - Disabled keys explain why in a tooltip: "Add a dish first", "Nothing sent yet", or "Waiters can't do this".
   - **Rule:** new modules add keys to a group or take the free slot. They never change the layout.

### 2.3 Dish codes (PLU)
- Each dish has a 3-digit code: the first digit is its category (1xx Sri Lankan, 2xx Western, 3xx Chinese, 4xx Desserts, 5xx Tea & coffee, 6xx Juices, 7xx Bar, 8xx Buffet).
- Codes are set in the admin panel and are unique.
- **Add by code** dialog: opened with the 123 button, or by pressing any digit on a physical keyboard.
  - "Add by item code. Key the 3-digit code printed on the menu, e.g. 101 or 701."
  - A code display + a live preview: the dish name and price, "has options", or "No dish has the code 999."
  - Keypad, and a Quantity stepper (1–99).
  - Buttons: **Done**, **Add & next** (stays open and shows "Added: 2 × Ceylon Tea"), and **Add 2 × {name}**.
  - Physical Enter = Add, Backspace = delete.
  - A dish with options opens the options dialog instead.
- **Barcode scan** (added Dec 2026):
  - Bought-in items (sold as they are) can have an optional barcode, set in the admin panel.
    - Prototype seed in Juices & mocktails, sent to the bar: **606 Bottled water (500 ml)** LKR 200, **607 Cola can (330 ml)** LKR 350, **608 Fresh milk packet (180 ml)** LKR 180.
    - Their demo barcodes are 4792024000105, 4792024000211 and 4796004520031.
  - A USB or Bluetooth scanner types the digits a few ms apart and then Enter.
    - **8 or more digits, each within 35 ms of the last, ending with Enter = a scan.** Slower typing is a person, so the digits go to Add by code as before.
    - A scan works on the Order screen with no dialog open, or while Add by code is open (that dialog closes).
    - If the search box has focus, an Enter on 8 or more digits is also treated as a scan.
  - A scan **adds 1 of the item exactly like a tile tap**: the same repeat-tap rules (§2.4), flash, and "Select a table first" for Dine-in. There is no toast on success.
  - **Unknown barcode:** the toast "No item has the barcode 4790000000017. Add it with 123 and its item code, or ask a manager to add this barcode." with the action **Add by code**.
  - **[demo only]** A dashed **Test scan** button after **123** acts as if the next sample barcode was scanned, and the 4th tap is the unknown one. The real POS has no button; the scanner works on its own.

### 2.4 Adding dishes: the repeat-tap rules (important)
- **Tap a tile = add 1.** Tapping the same tile again **adds to the same line**. The quantity goes up; no new line.
- A tap merges into an existing line only when that line:
  - is **not sent** yet (or is a buffet line, §4);
  - has **no line discount**;
  - has the **same options and the same note**.
- **The dish was already sent:**
  - The sent line can't change. The tap starts a **new line** (a new round), placed under a divider **"New, not sent yet"**.
  - The toast reads "{Dish} × 2 already sent. Added × 1 as a new round."
  - Further taps raise the new line's quantity.
  - The divider shows only when the order has both sent and unsent lines.
- **Dish with options:**
  - Every tap opens the options dialog.
  - When an unsent line of that dish exists, the dialog **opens with that line's options and note already chosen**, so tapping Add raises that line's quantity.
  - Choosing different options makes a separate line.
- **Feedback:** the line that changed **flashes** briefly (no flash under reduced-motion) and scrolls into view.
- **Dine-in with no table yet:** a tap shows "Select a table first, then add dishes." and opens the floor plan to pick one.
- **Other types:** the first tap creates a draft order of that type.
- **Search:**
  - Filters by name, or by the beginning of the code, while typing.
  - `/` focuses search. **Enter** adds the dish when exactly one matches, otherwise it shows "N dishes match. Tap the one you want."
  - Esc clears the search.

### 2.5 Options dialog
- Title is the dish name; the subtitle reads "LKR 1,650, goes to the kitchen".
- One group per option set. **Single-choice** groups default to their first option; **multi-choice** groups are marked "(choose any)".
- Each option chip shows its price change (`+350`, `−150`).
- A "Note for the kitchen" textarea ("e.g. no onion, extra gravy").
- Footer: a quantity stepper, **Cancel**, and **Add to order, LKR 2,000**. The amount is live.
- **Option sets in the prototype** (to seed the database):
  - Kottu: Protein (Chicken 0, Egg −150, Cheese & chicken +350, Vegetable −250) + Spice.
  - Rice & curry: Spice + Extras (multi: Papadam +100, Boiled egg +150, Extra curry +250).
  - Noodles: Protein (Chicken, Seafood +450, Vegetable −200) + Spice.
  - Burger: Add-ons (multi: Cheese +250, Bacon +400, Fried egg +150) + Side (Fries, Salad, Sweet potato fries +300).
  - Tea: Style (Plain, Milk, Ginger +50) + Sugar (Normal, Less, No).
  - Coffee: Size (Regular, Large +200) + Milk (Full cream, Oat +250).
  - Ice: Regular / Less / No.
  - Spice: Mild / Medium / Hot.

### 2.6 Cart (right 376px), from top to bottom
1. **Step guide:** Type › Table (or Customer) › Items › Send › Pay. Done steps show ✓, and the current one is highlighted.
2. **Header:**
   - A small label "{Type}, order A-0119" and a large title (`Table T2`, `Takeaway Kasun`, …).
   - **The order number comes from the server** when the order is first saved: Send, Hold, Print bill, or opening a table. Until then the label reads "{Type}, new order" and the title has no number (`Takeaway`, `Takeaway Kasun`). Numbers stay unique even when several terminals take orders at once (decision D1, F2).
   - A **Note** icon button, with a dot when a note exists.
   - **Open orders (N)**, where N counts open orders plus upcoming reservations.
3. **Status note** when the bill is printed: "Bill printed at 20:14. Waiting for payment."
4. **Lines list:** shows as many lines as fit, then scrolls.
   - If the order has a note, the first row is “note” in italics; tapping it opens the note editor.
   - **Each line:**
     - Name.
     - Sub-line: code, a chip (**ticket no.** in green such as `KOT-0038`, or amber **Not sent**), `−10%` when discounted, the options, and the note in quotes.
     - Quantity:
       - **unsent:** − n + steppers;
       - **sent:** `× n`, which can't change.
     - Line amount.
     - ✎ edit and × remove.
   - **Scrolling:**
     - An always-visible thin scrollbar.
     - The list opens at the **latest** items, and adding jumps to the end.
     - When lines are hidden below, a full-width bar shows "**N more items below ↓**"; tapping it scrolls to the end.
     - A soft top fade appears once the list is scrolled.
5. **Totals:**
   - Subtotal, Service 10% (`–` when the type has none), Discount (label shows "Discount (10%)" or "Discount (LKR 500)"), VAT 18%.
   - Then the **Total**: the largest number on screen, e.g. `LKR 12,084.38`.
   - With an advance (§8): Total, "Advance ADV-000231 −5,000.00", then **Balance due**.
   - Links: **Clear order** (no lines sent yet) or **Release table** (an empty Dine-in).
6. **Split parts** (§10), when the bill is split.
7. **Actions:**
   - **Send to kitchen & bar** (sapphire; a count badge of unsent lines; disabled when nothing is new).
   - **Print bill** (Dine-in only, secondary).
   - **Pay LKR x** (green, the only green action; full width when there's no Print bill).
8. **Helper line** under the actions, which always says what's next:
   - "Add a dish to send it to the kitchen or bar."
   - "2 new items not sent yet. Send before taking payment."
   - "Bill printed. Take payment when the guest is ready."
   - "Everything is sent. Print the bill or take payment."
   - For a waiter: "Waiters send orders and print bills. A cashier takes payment."

### 2.7 Cart rules
- **Totals:**
  - Sum the line amounts (unit price incl. options × qty).
  - Subtract **line discounts** first.
  - Subtract the **order discount** from what is left (a % or a fixed amount, never more than what is left).
  - **Service charge** on the net, **VAT on net + service**.
  - Round each step to 2 decimals.
  - **The server computes the official numbers.**
- **Removing an unsent line** (× or − to 0) is instant, with the toast "{Dish} removed." + **Undo** for about 6 s. No confirm dialog.
- **Removing a sent line** = a **void** (§9).
- **Clear order** removes every unsent line + Undo. For Dine-in with nothing sent, it also releases the table.
- **Order note:**
  - Dialog "Order note. Printed on every kitchen and bar ticket for this order."
  - Buttons: Save note / Clear note.
  - Toasts: "Order note saved." / "Order note cleared."
- Lines, quantities, options and notes change **locally and instantly**. Only Send, Bill, Pay and Void call the server (performance rules).

### 2.8 What the cart does after Send, Print bill and payment (setting)
- **Settings:** `orders.after_send`, `orders.after_bill` and `orders.after_payment` (`configuration-plan.md`, orders). They can be set per outlet or per terminal.

  | Value | Label in admin | What happens |
  |---|---|---|
  | `stay` | Keep the order on screen | The order stays in the cart |
  | `clear` | Clear the cart | Dine-in shows no order. Other types open a new empty order of the same type |
  | `tables` | Clear and open the floor plan | Clears, then opens the floor plan. Dine-in only; other types just clear |

- **Defaults** are the prototype's behaviour: Send = stay, Print bill = stay, payment = clear.
- **The order is never lost.** It stays open on its table (Occupied, or Bill printed) and under **Open orders** until it is paid. Tapping the table or the Open orders entry brings it back.
- **After Send with clear:** the Send toast ends with "Table T2 is under Open orders." and keeps its **View tickets** button.
- **After Print bill with clear:** the bill dialog's subtitle ends the same way.
  - Its **Take payment** button reopens that order and starts payment, even though the cart was cleared.
- **After payment:** no `stay` option, because a paid order is finished. A partly paid split bill stays until every part is paid.
- The real POS clears only after the server confirms the Send or Print bill. On an error the order stays on screen with the message.
- **[demo only]** The rail's **Setup** button opens "What the cart does next" to try the three settings. In the real POS they are set in the admin panel (Filament, POS settings, Orders tab).

---

## 3. Order types and customer details (F3)

| Type | Context bar | Cart title | Service charge |
|---|---|---|---|
| **Dine-in** | Table no. (+ merged tables), "Indoor, 4 seats, merged, opened 15:53", **Guests − n +**, **Move table**. With no table: "No table yet. Dine-in orders start from a table." + **Select table** | `Table T7 + T8` | yes |
| **Buffet** | §4 | `Lunch buffet {name or order no.}` | yes |
| **Takeaway** | Name, Phone | `Takeaway {name}` | no |
| **Pickup** | Name, Phone, Pickup at (time) | `Pickup {name} at 20:15` | no |
| **Delivery** | Name, Phone, Address (wide) | `Delivery {name}` | no |
| **PickMe** | PickMe order no. (`PM-00000`), Rider note; note "Imports automatically when the integration is on" | `PickMe PM-58213` | no |
| **Uber Eats** | Uber Eats order no. (`UE-XXXX`), Rider note; same note | `Uber Eats UE-7F3K` | no |
| **Room service** | "Deliver to": chips of **checked-in rooms only** ("Room 201, S. Fernando"); "Checked-in rooms only. The bill can go on the room account." | `Room 201, S. Fernando` | yes |

- Changing the type tab keeps the current order if it's already of that type. Otherwise:
  - Dine-in clears the active order; the cashier picks a table.
  - Other types open (or reuse) an empty draft of that type.
- Field edits update the cart title as the cashier types.
- Each order keeps its own details, so switching tabs and coming back shows them again.

### 3.1 Guest details and privacy (added with F3, Dec 2026; `database-plan.md` §4)
- **Save to guest list** chip at the end of the Takeaway, Pickup and Delivery bars, off by default.
  - Disabled (faded, as a disabled button) until a name and a phone (9+ digits) are typed: tooltip "Enter a name and phone first."
  - Enabled tooltip: "Only when the guest agrees. Their name and phone are kept for next time."
  - Changing the phone turns it off: a new number is a new guest, who must agree again.
  - Send never overwrites a saved guest's name or address; it only fills in what is empty. The order keeps what was typed.
  - What is stored: no details typed = **anonymous** (shown by its number, the bill says "Guest"); details typed with the chip off = **this order only**; chip on = **saved** (found by phone or added to the guest list).
- **Saved guest:** when the phone matches a saved guest (exact match, hotel server only), a row under the fields shows "Saved guest: {name}." with **Use these details**. It fills the name and address and turns the chip on. With no match or no server, nothing shows.
- **Details needed at Send** (checked by the server; the POS shows the same message as a toast):
  - Delivery without a phone or address: "Enter a phone number and address for the rider."
  - PickMe without an order no.: "Enter the PickMe order no."; Uber Eats: "Enter the Uber Eats order no."
  - A pickup time that can't be read: "Enter the pickup time as hours and minutes, e.g. 20:15." Pickup at is stored as today at that time, or tomorrow if the time has passed.
  - Takeaway and Pickup need no details.
- Phone numbers are matched in international form (`07X XXX XXXX` → `+947X XXX XXXX`, country code from `privacy.phone_country_code`).
- Room service chips list the checked-in rooms from the hotel server (Rooms module, F12). With none, the bar shows "Deliver to" and the note only, and the cart title says "Room service".

---

## 4. Buffet (F4)

- The Buffet tab opens the **Buffet** category automatically and clears the search.
- **Context bar:**
  - Session chips **Lunch** (12:00 to 15:30) / **Dinner** (19:00 to 22:30), from Admin → Menu → Buffet sessions; the hours show as the chip's tooltip.
  - The default is the session running now. A session stays the default for `orders.buffet_grace_minutes` (90) after it ends, then the next one to start takes over; before the first session of the day, the first one. With the seeded sessions that is the prototype's "Lunch before 17:00" (F4 decision D1).
  - **Adults − n +**, **Children − n +**.
  - A price note: "LKR 3,500 adult, LKR 1,800 child".
- **Cover lines:**
  - "Lunch buffet, adult × n" and "…, child × n" always sit **at the top** of the cart, adults first.
  - Their quantity always equals the guest counters.
  - Changing the session swaps the prices ("Dinner buffet prices applied.").
- **Tapping a buffet card** (adult or child) raises that counter, exactly like +. A card from the other session switches the session.
- Cover lines have **no station**: they never print a KOT/BOT, they show a "Buffet" chip, and Send stays disabled for them.
- Extra drinks and à la carte dishes on a buffet order work like any other line (sent to the bar or kitchen).
- Service charge applies. Removing a cover line sets that counter to 0 ("{name} removed.", no Undo).
- **Prices:** each session points at an adult and a child **cover dish**; the price is that dish's Buffet price (Admin → Menu → Dishes, codes 801–804), so prices per order type, tax and the price-change log work as for any dish (F4 decision D2). Seeded as the prototype: lunch 3,500 / 1,800; dinner 4,500 / 2,200.
- On other order types a cover card is an ordinary "Buffet" line with no counters (F4 decision D4).
- **Admin → Menu → Buffet sessions** (not in the prototype; the server's rules, F4 review): active sessions of one outlet may not overlap ("These hours overlap {name} ({hours})."); a session needs two different cover dishes ("Pick a different dish for children."), and a cover dish belongs to one active session only ("{code} {name} is already a cover of {session}."), so a cover line always says which session it was sold for. *To confirm with the owner.*

---

## 5. Send, tickets and the kitchen/bar display (F5)

- **Send:**
  - Groups the unsent lines by station and creates **one ticket per station**: `KOT-0038` for the kitchen, `BOT-0015` for the bar, each numbered in its own sequence.
  - Marks those lines with the ticket number.
  - Sending re-opens a "bill printed" order.
- **Send never blocks the cashier.** It shows the toast "Sent: KOT-0038 to the kitchen, BOT-0015 to the bar." + **View tickets**.
- **View tickets** shows the paper tickets and **Open the kitchen screen**. Offline subtitle: "The internet is down, but the tickets still printed over the local network."
- **KOT/BOT paper:**
  - "KITCHEN ORDER TICKET" / "BAR ORDER TICKET", the ticket no. (large), `*** VOID ***` when it is a void.
  - Order label (+ section), type, guests, "Order A-0119, POS-01, {user}", date and time.
  - Lines: `2 x Name`, then `- option` and `* note`.
  - `NOTE: {order note}`.
  - "N item(s)", and "Printed on Kitchen printer, 192.168.1.51".
- **Reprint** (function bar, needs something sent): shows all tickets for the order. "Reprints are marked COPY and logged." → **Reprint all** → "Copies sent to the kitchen and bar printers."
- **Kitchen display** (rail → Kitchen; on the KDS device it is `/kds?station=kitchen|bar`):
  - Title "Kitchen display" / "Bar display", with "Tickets appear as soon as they are sent. A copy prints on the kitchen printer."
  - A **Kitchen n / Bar n** switch, plus printer chips (name + IP).
  - Three columns: **New**, **Preparing**, **Ready to serve**, oldest first.
  - **Ticket card:**
    - The no., the age in minutes. Amber from 10 min, red from 15 min.
    - Source ("Table T2, Dine-in, 3 guests").
    - Items: `2×` + name, then options and note in small text. Items are at least 13.5px.
    - One button: **Start preparing → Mark ready → Served**. A void card shows **Acknowledge**.
  - Marking ready shows the toast "KOT-0038 is ready for Table T2."
  - Updates are live over Reverb.
- **Printing** runs as a queued job over ESC/POS TCP 9100. A failed print retries and raises an alert.

---

## 6. Floor plan, merge, move items, move table (F6)

- **Toolbar:**
  - "Floor plan" with "12 occupied, 6 free, 1 waiting to pay, 2 reserved".
  - Legend: Free (green), Occupied (sapphire), Bill printed (purple), Reserved (grey).
  - Buttons: **Reserve a table** (primary), **Merge tables**, **Move items**.
- **Sections:** Indoor (T1–T8), Terrace (P1–P6), Bar counter (B1–B4). Each pane shows "N of M in use". Tables are set in the admin panel.
- **Table style (shape).** The admin sets each table's style when creating it, so the cashier knows what the guests will sit at.

  | Style | Label | Short label |
  |---|---|---|
  | Rectangle | Rectangle | Rect |
  | Round | Round | O |
  | U-shape | U-shape (curved) | U |
  | T-shape | T-shape | T |
  | Long | Long (I-shape) | I |

  - Each style has a top-view outline icon, lightly filled.
  - The toolbar has a second legend line: "Rectangle, Round (O), U-shape, T-shape, I-shape".
  - The style is shown wherever a table is picked or opened:
    - floor-plan tile;
    - the order screen context bar ("Indoor, U-shape (curved) table, 6 seats, opened 10:05");
    - the table-opened toast ("Table T4 opened: U-shape (curved) table, 6 seats. Order A-0127.");
    - free-tables bar buttons (icon);
    - reservation table chips (icon), the reservation tables legend ("P5, U-shape (curved), seats 6");
    - the reservation details ("Table P5, U-shape (curved)");
    - the Move items destination list ("T4, Indoor, U-shape (curved), 6 seats, free").
  - Merged tables list each style once: "Round + Rectangle tables, merged".
  - Prototype seed:
    - Indoor: T1 Rect, T2 Round, T3 Rect, T4 U, T5 Round, T6 Rect, T7 Long, T8 T.
    - Terrace: P1 Round, P2 Round, P3 Rect, P4 Rect, P5 U, P6 Round.
    - Bar counter: B1–B4 Long.
- **Tile** (80px; tables with 6+ seats are double width):
  - Name with the **style icon** next to it, "4 seats", and a status pill.
  - Wide tiles also show the full style name next to the pill ("U-shape (curved)").
  - The full style name is in the tile's tooltip and screen-reader text.
  - The status pill never wraps.
  - Middle text by status:
    - **Occupied:** "3 guests, 24 min", the **total**, and "Merged with T8".
    - **Reserved:** "19:30, Perera" and "4 guests, advance 5,000".
    - **Free:** "Ready for guests".
- **Tap a tile:**
  - **Occupied** opens its order.
  - **Reserved** opens the reservation (§8).
  - **Free** seats a new order (guests = `orders.default_guests`, 2, capped at the seats), with the toast "Table T4 opened: U-shape (curved) table, 6 seats. Order A-0120.", and goes to Order.
- **Merge tables:**
  - The banner reads "Tap the tables to join. Their orders become one bill on the first occupied table."
  - Tapping a merged table selects all of its tables. A reserved, empty table is refused: "P1 is reserved. Seat the reservation first."
  - A bottom bar shows "Selected: T7, T8", **Clear**, and **Merge 2 tables**.
  - The result is one order, with lines and guests combined, tables sorted, and the split removed.
  - Toast: "Tables T7 + T8 merged. One bill: LKR x." Audit log.
- **Move items** (table split):
  - Tap an occupied table → a dialog with a stepper per line for how many to move, and a **Move to table** dropdown ("T4, Indoor, U-shape (curved), 6 seats, free", or "… occupied (adds to its bill)").
  - "Sent items stay sent and nothing is printed again."
  - A merged table also offers **Separate tables** (all items stay on the first table).
- **Move table** (context bar): pick a free table, then "Order A-0119 moved from T2 to T4."
- **Clear on a table's order** (prototype clear): with nothing sent, **Clear order** removes the dishes and frees the table: "Order cleared and table T4 released." with Undo. An order with no dishes shows **Release table** instead: "Table T4 released."
- **Concurrency:** table state changes happen inside `DB::transaction` + `lockForUpdate` (CLAUDE.md).

---

## 7. Free-tables bar (F7)

- Shown at the bottom of the menu column, **Dine-in only**.
- Layout:
  - The label "Free tables".
  - Section tabs **Indoor 3 | Terrace 4 | Bar counter 3** (44px), each with its free count. It opens on the first section that has a free table.
  - A horizontal row of green table buttons: the table number with its **style icon**, then "2 seats". The tooltip gives the full style name.
- Only **free, not reserved** tables are listed, so a busy table can't be picked by mistake.
- Tapping one opens a new dine-in order on it straight away. If the previous dine-in order had items, the toast says "{Table} stays open under Open orders."
- If someone took the table meanwhile: "Table T4 is no longer free."
- Empty section: "No free tables in Terrace."

---

## 8. Table reservations with advance (F8)

Domain rules are in `architecture-plan.md` §3.2. This section covers the screens.

- **Who:** cashiers and managers book, cancel, mark no-shows and change tables (`reservations.book`; the advance needs a cash drawer). Waiters don't see **Reserve a table**, **Change tables**, **Cancel booking** or **No-show**; they can open a reservation, reprint its advance receipt, seat the guests and give a table to a walk-in (`reservations.seat`). Added Dec 2026 (owner).
- **Start:** **Reserve a table** (floor plan or Open orders) puts the floor plan in **reserve mode**.
  - Banner: "Reserve a table: tap one or more tables. A table can be booked for later even if it is busy now."
  - Picked tiles show a numbered check in the bottom-right corner.
  - The banner updates to "Reserving **T3 + T4**, 8 seats. Tap more tables…", with **Cancel** and **Continue with 2 tables**.
- **Reserve dialog** (`xwide`, two columns, **no scrolling**):
  - **Left column:**
    - Guest name, Phone.
    - **Save to guest list** chip under them, with the same rules and tooltips as §3.1: off by default; disabled until a name and a phone (9+ digits) are typed ("Enter a name and phone first."); "Only when the guest agrees. Their name and phone are kept for next time."; changing the phone turns it off. A phone that matches a saved guest shows "Saved guest: {name}." with **Use these details** (fills the name, turns the chip on). Chip off = kept for this booking only; on = saved. Name and phone are always required, so there are no anonymous bookings. Added Dec 2026 (owner, `database-plan.md` §4).
    - Date (today or later), Time (30-min slots 11:00–22:30, default 20:00), Guests stepper (1–30; default = seats picked).
    - **Tables** chips (all tables, each with its style icon and seat count). The picked ones are on; more can be added to merge. Tables already reserved within 2 hours are disabled.
    - The tables legend says "T3 + T4, seats 8" or "Seats 4, 6 guests: add a table", plus "Held 2 hours either side."
    - Note ("e.g. birthday, high chair, window seat").
    - An error line.
  - **Right column:**
    - "Advance": the amount display.
    - Quick chips: 1,000 × guests, 5,000, 10,000.
    - Money keypad.
    - "Paid by": Cash / Visa / Mastercard / Bank transfer.
  - Footer: **Cancel**, **Take LKR 4,000 and reserve** (green).
  - Default advance = **LKR 1,000 per guest** [policy to confirm with the client].
- **Validation**, shown in this order:
  - "Enter the guest name."
  - "Enter a phone number so the guest can be reached." (at least 9 digits)
  - "Choose a table."
  - "The selected tables seat 4. Add a table for 6 guests."
  - "A selected table is already reserved around this time."
  - "That time has already passed today."
  - "Enter the advance amount."
  - Changing the date or time drops tables that now clash.
- **After booking:**
  - The advance receipt prints: "ADVANCE RECEIPT", `ADV-000231`, reservation, guest, phone, date, time, guests, table, ADVANCE LKR, paid by.
  - It says "The advance is deducted from your final bill. Cancel at least 24 hours before for a full refund."
  - Toast: "Advance of LKR 4,000 taken. RS-0012 is under Open orders."
- **Where reservations show:**
  - **Open orders → Reservations** (above Orders): "Today 19:30, Perera, 4 guests / Table P1, RS-0001, advance LKR 5,000 by cash" + a Reserved chip.
  - Today's bookings mark their tables **Reserved** on the floor plan.
- **Reservation dialog** (opened from Open orders or by tapping a reserved tile):
  - Shows table, phone, advance (amount, method, receipt), note, "Booked by Nimali, 16:40".
  - **Change tables** (small button beside the table; added Dec 2026, owner) opens "Change tables for RS-0012" (sub as the reservation's): the same table chips and legend as the Reserve dialog, tables clashing with *other* bookings disabled; error line; **Back** (to the reservation) and **Save tables** (primary).
    - Errors: "Choose a table.", "The selected tables seat 4. Add a table for 6 guests.", "A selected table is already reserved around this time."
    - Saved: back to the reservation dialog; toast "RS-0012 is now at T5 + T6. Reprint the advance receipt if the guest needs it."
    - This is how a booking that gave its table to a walk-in gets a new one, and how it moves off a table that is still occupied.
  - **Buttons:**
    - **Cancel booking**
    - **No-show** (today only)
    - **Advance receipt** (reprint)
    - **Give table to a walk-in** (only when opened from a tile)
    - **Guests arrived, seat them** (primary; only today, and only when its tables are free)
  - **Hints:**
    - "Table T3 is occupied right now. Seat the guests when it is free, or move the booking to another table."
    - "This booking is for another day. Seat the guests on the day."
- **Outcomes:**
  - **Seat:** opens a dine-in order on the booked tables with the name, phone, note and advance. The cart shows **Balance due**.
    - An advance bigger than the bill: Balance due is LKR 0.00 and **Complete payment** closes the bill with no tenders. The rest goes back to the guest by the advance's method (cash leaves this till's drawer, which opens) and the receipt shows "Advance returned 3,312.60". Cash-up counts it as an advance refund. No manager PIN: the guest is owed it.
  - **No-show:** the advance is kept, and the table becomes free.
  - **Cancel:** a choice between **Keep advance** and **Refund LKR x**. A refund needs manager approval, with the reasons Cancelled in time / Hotel cancelled / Goodwill.
  - **Walk-in:** the table goes to a new order. The booking loses that table and must get a new one.
  - **Clearing or voiding a seated reservation's order** puts it back to Reserved with its advance.
- **Money:** see §11 for how advances appear in cash-up. An advance is never counted as a sale.

---

## 9. Line edit, discounts, voids, manager approval (F9)

- **Line edit (✎):**
  - Title is the dish; the subtitle reads "Code 101, LKR 1,650 each, already sent on KOT-0038".
  - Field chips **Quantity** and **Discount %**. Quantity is hidden for sent lines.
  - The display and keypad edit the chosen field. The first digit typed replaces the value.
  - Note field, locked for sent lines.
  - Hints: "Cashiers can give up to 10%. A bigger discount needs a manager." / "The quantity is locked because this item was already sent. Remove it to void it."
  - **Apply**. Quantity 0 removes the line.
- **Order discount** (function bar):
  - A switch **Percent off / Amount off (LKR)**, display, keypad.
  - Reason chips: Regular guest / Service complaint / Staff meal / Manager offer.
  - A live "New total".
  - Above the limit it says "This is above the cashier limit of 10%. A manager will need to approve it."
  - Buttons: **Remove discount** (when one exists), **Apply discount**.
  - Toast: "Discount applied: 10% off, approved by Ruwan. New total LKR x."
  - Changing the discount removes any bill split.
- **Discount limit:**
  - Over 10% (or an amount above 10% of the order) asks for manager approval.
  - A manager signed in approves directly.
  - The server checks the limit again.
- **Void a sent line:**
  - Approval titled "Manager approval needed": "“Chicken Kottu” was already sent on KOT-0038. Voiding it prints a VOID ticket at the kitchen."
  - Reasons: Customer changed mind / Wrong item entered / Out of stock.
  - Result: a VOID ticket prints, and the toast says "Void approved by Ruwan. KOT-0040 printed at the kitchen."
- **Void the whole order** (function bar):
  - Lists every line with its sent or Not-sent chip.
  - "Items already sent print a VOID ticket at the kitchen or bar. The table is freed. The void is logged with the reason and the manager's name."
  - Reasons: Customer left / Entered by mistake / Kitchen could not make it.
  - **Void order** (red) → approval → VOID tickets per station, table freed.
  - Toast: "Order A-0119 voided, approved by Ruwan. KOT-0041 printed."
- Every void, discount and refund is **audit-logged** with the reason and the approver. Voids and discounts add up in the shift totals.

---

## 10. Payment, split bill, receipts (F10)

- **Pay** (cart) sends any unsent lines first, then opens the payment dialog (`wide`, two columns).
  - **Left column:**
    - "Amount due" (large).
    - The tenders list (method, reference, amount, × remove). With none yet, it says "One method for the full amount: choose it and tap Complete. To pay with two methods, add each part first."
    - A running line: **Still to pay** / **Change to give** / **Fully paid**.
  - **Right column:**
    - Method chips: Cash, Visa, Mastercard, AMEX, Bank transfer, Cheque, Voucher, Charge to room.
    - **Cash:** amount display, quick chips (**Exact**, next 1,000, next 5,000, 20,000), money keypad.
    - **Cards:** "Ask the guest to tap or insert their card on the card machine."
    - **Bank, cheque, voucher:** a reference field (Transfer reference / Cheque number and bank / Voucher code).
    - **Charge to room:** a list of **checked-in** rooms ("Room 103, N. de Silva / Checked in, leaves Mon 7 Dec"). A Room service order defaults to its room.
      - Hint: "The amount goes on the room bill and is settled at check-out. Room not listed? Reception must check the guest in first; it then appears here."
      - With nobody in house: "No guest is checked in right now."
      - Example: a dine-in guest books a room after dinner. Reception books and checks in the room (§12), then the cashier opens the table → Pay → Charge to room → that room.
    - **Add LKR x as cash** adds a part payment.
  - Footer: **Cancel**, **Complete payment** (green).
- **Rules:**
  - Only cash can be more than what's left, which gives change.
  - Complete with no tenders = one method for the full amount.
  - Receipt no. `B01-001087`: per-terminal prefix + sequence, unique offline.
- **After paying:**
  - The "Payment complete" dialog shows "Change to give: LKR x" or "Paid by cash and visa", plus the receipt.
  - **Next order** button.
  - Toast: "Paid. Table T2 is free again." / "Paid. Ready for the next order."
  - Dine-in clears the cart; other types open a new draft of the same type.
- **Print bill** (Dine-in):
  - Sends unsent lines, marks the order **Bill printed** (purple on the floor plan), shows the bill.
  - Offers **Take payment** to cashiers.
- **Split bill** (function bar):
  - **Equal shares** or **By item**; "Number of guests paying" 2–8 (default = guests).
  - By item: each line gets G1…Gn chips. "Service charge and VAT are shared in proportion to each guest's items."
  - It previews each guest's amount. Errors: "2 items not given to a guest yet." / "Every guest needs at least one item, or lower the number of guests."
  - **Split into 3 bills.** Rounding leftovers go to the last guest.
  - The cart then shows the parts with **Pay** buttons (disabled while items are unsent), and **Undo split**.
  - **After a part is paid**, the split is locked: no discount, void or item change ("Part of this bill is already paid…").
  - **Before any payment**, changing items removes the split, with a toast.
- **Bill / receipt paper:**
  - Full logo, address, phone.
  - "Receipt B01-…" or "Bill, order A-…", time, order label + guests, "Cashier: Nimali, POS-01".
  - Lines with options and line discounts.
  - Subtotal, item discounts, order discount, service charge 10%, VAT 18%, **TOTAL LKR**.
  - **Rounding** line, only when cash rounding is switched on and the amount is not zero (off by default, so the prototype shows none).
  - With an advance, also "Advance paid ADV-…" and **BALANCE LKR**.
  - An advance bigger than the bill: BALANCE LKR 0.00, then "Advance returned 3,312.60" (§8).
  - Split part, tenders and change.
  - "Thank you. Come again!"
  - The address and phone come from settings **[the real address is still needed from the client]**.

---

## 11. Cash-up, X and Z reports (F11)

- Rail → **Cash-up** (cashier, receptionist and manager). With no shift open: "No shift is open", "Lock the terminal and sign in as a cashier to open a new shift." + **Lock terminal**.
- **Which drawer** (F11 D2): the terminal decides. A `desk` terminal (FD-01) shows the front desk drawer; any other till the restaurant drawer, whoever is signed in.
- **Two drawers, each with its own shift, float, count and Z report:**

  | Drawer | Terminal | Who opens the shift | What goes in |
  |---|---|---|---|
  | Restaurant drawer | POS-01 | cashier (or manager) | sales, table advances |
  | Front desk drawer | FD-01 | receptionist | room advances; later, room bills paid at check-out (F18) |

  - Charge to room is not cash: it shows on the restaurant shift as "Charged to rooms", and the guest pays it at the front desk at check-out.
  - The sign-in screen's status line shows the shift of **this terminal's** drawer.
  - In the prototype, both drawers live on one demo terminal; reception's sign-in uses the front desk drawer.
- **Front desk variant of the right pane:** "Front desk shift" / "Sachini, opened 11:24, 1 room advance".
  - Opening float, "Cash room advances, net", ("Cash from room bills" once check-out exists, F18), **Expected in drawer**, Counted, Difference.
  - **Room advances taken (n)**, then one row each for Cash, Visa, Mastercard, Bank transfer.
  - "Room bills paid at check-out".
  - Hint: "Room advances are money held for guests. They come off the room bill at check-out."
  - X/Z paper: Terminal **FD-01**, "Receptionist", and **ROOM ADVANCES** (taken, by method) instead of TABLE ADVANCES.
  - Until room advances are built (F12), the front desk figures read 0.
  - Close shift message: "Z report N printed. The next receptionist opens a new shift."
- **Left pane, Count the drawer:** "Tap a note or coin, then key how many. Or use − and +."
  - One row per denomination: 5000, 2000, 1000, 500, 100, 50, 20 (notes), then 10, 5, 2, 1 (coins).
  - Each row shows the value, a −/+ stepper, and the amount.
  - A side keypad: "How many notes of 5,000?", display, keypad, **Next denomination**.
  - **Clear all**.
  - "Counted in drawer" total.
- **Right pane, Shift summary:** "Nimali, opened 13:30, 13 receipts".
  - Opening float, Cash sales, "Cash table advances, net".
  - **Expected in drawer** = float + cash sales + net cash advances.
  - **Counted**, and the **Difference** chip: Balanced (green), Short LKR x (red), Over LKR x (amber).
  - Card (Visa, Mastercard, AMEX), Bank, cheque and vouchers, Charged to rooms, **All sales**.
  - Table advances taken (n), Advances used on bills, Advances refunded, Advances kept (cancelled, no-show).
  - Discounts given, Voids (n), Orders still open (n).
  - "Open orders stay open and move to the next shift."
  - **Print X report**, and **Close shift** (needs a count; manager approval with the reasons End of day / Shift change / Drawer swap).
- **Close shift** prints the **Z report**, closes the shift, signs everyone out **of this terminal** (F11 D7), and the next cashier opens a new shift. It needs the hotel server: "Closing a shift needs the hotel server. Count again when it's back."
- **What the summary counts** (F11 D5): Orders still open = the outlet's open and bill-printed orders with items; Discounts given = discounts on the bills this shift finished paying; Voids = voids approved on this shift and carried out. Advances count as refunded when refunded, and for what a used advance returned over the bill (F8 D5).
- **Report paper:**
  - Logo.
  - "Z REPORT, END OF SHIFT" or "X REPORT, MID-SHIFT", `Z-0042`. The X report carries the number this shift's Z will get (`X-0042`, F11 D4; the prototype prints the last Z number).
  - Terminal, cashier, opened, closed/printed, receipts.
  - SALES BY PAYMENT, TOTAL.
  - Discounts, voids.
  - Rounding total, only when cash rounding is on and the total is not zero.
  - TABLE ADVANCES (taken, used, refunded, kept).
  - Float, cash sales, cash advances net, expected, counted, difference.
  - "Closed with approval of Ruwan".
- **Drawer** key: opens the drawer and logs a no-sale ("Cash drawer opened. No-sale logged for Nimali.").
- **[demo only]** "Fill with expected (demo)".

---

## 12. Room booking (F12)

- **Toolbar:**
  - "Room booking" with "6 of 8 rooms free from Mon 30 Nov to Wed 2 Dec, 2 nights, 2 guests".
  - Search fields: Check-in (today or later), Check-out (after check-in), Guests 1–5, Room type (All / Standard Double / Standard Twin / Deluxe Garden View / Family Suite), and a **Free rooms only** checkbox.
- Only **Receptionist** and **Manager** roles see this screen (§0.7).
- **Arriving today** panel, under the toolbar:
  - Heading "Arriving today" with "N to check in", or "Everyone booked for today is checked in."
  - One row per **confirmed** booking starting today: "**Room 103**, N. de Silva / BK-0238, 2 nights, leaves Mon 7 Dec", and a **Check in** button (primary, small).
- **Check-in dialog** ("Check in N. de Silva" / "Room 103, Standard Twin, booking BK-0238"):
  - Arrives, Leaves ("by 12:00"), Nights.
  - **NIC or passport no.** (prefilled if taken at booking). Hint: "Check the guest's ID card or passport. After check-in the POS can charge meals and drinks to room 103."
  - **Cancel** / **Check in**. Errors:
    - "Enter the NIC or passport number to check the guest in."
    - "This booking is no longer waiting for check-in."
  - Toast: "Room 103 checked in for N. de Silva until Mon 7 Dec. The POS can now charge to this room."
  - The server sets `status = checked_in` and `checked_in_at` and stores the ID number encrypted (database-plan §2). It's audited.
- **Room cards:**
  - Number, status pill, type, beds, "up to N guests", the rate "LKR 18,000 per night".
  - States:
    - **Available**: the only state that can be tapped.
    - **Booked**: "Booked Tue 1 Dec to Fri 4 Dec".
    - **Too small**: "Fits up to 2 guests".
  - Rooms of another type are hidden.
  - Empty: "No room is free for these dates. Try other dates or fewer guests."
- **Next 14 days** timeline:
  - One row per room, day columns starting today.
  - Bars: checked in (dark), confirmed, booked just now (highlighted), with your chosen dates shaded.
  - Legend, and sideways scroll inside the pane.
- **Book dialog:**
  - Check-in "from 14:00", Check-out "by 12:00", guests, rate × nights, total.
  - Guest name, Phone, NIC or passport no., Advance payment (None / 50% now / Full amount now).
  - When **Advance payment** is not None: "Advance of LKR 18,000, paid by" with method chips **Cash / Visa / Mastercard / Bank transfer** (Cash by default). 50% = half of rate × nights.
    - The advance goes into the shift of the person taking it (the front desk drawer for reception), with an `ADV-000234` receipt.
    - With no shift open: "Open a shift before taking an advance. Lock the terminal and sign in again."
    - The toast ends with "Advance LKR 18,000 by cash, receipt ADV-000234."
  - **Check in now**, only when the stay starts today: a checkbox row "Guest is here: check in now / The room can take charges from the POS straight away, for example a dinner bill. Needs the NIC or passport number." It's **ticked by default**, because a same-day booking at the desk is usually a walk-in. Unticking keeps the typed fields.
  - Button: **Book and check in** when ticked, otherwise **Confirm booking**. Errors:
    - "Enter the guest name and phone number to confirm."
    - "Enter the NIC or passport number to check the guest in." (ticked only)
    - "Someone just booked this room for these dates. Choose another room." (overlap rule + row lock)
  - Toasts:
    - "Booking BK-0230 confirmed: room 202, Tue 1 Dec to Fri 4 Dec."
    - "Booking BK-0239 confirmed and room 102 checked in for P. Gamage until Mon 7 Dec. The POS can now charge to this room."
- Checked-in rooms feed Room service (§3) and Charge to room (§10).

---

## 13. Open orders, hold, connection status (F13)

- **Open orders** dialog: "{n} orders not yet paid, {m} table reservations".
  - The **Reservations** list comes first (§8).
  - Then **Orders**: label + type, "Order A-0119, opened 15:53, bill printed, 2 not sent", the total. The active order is highlighted.
  - Tapping an order opens it on the Order screen, in its type.
  - Footer: **Close**, **Reserve a table**.
- **Hold:**
  - Parks the current order (it stays open), and the cashier starts another.
  - Dine-in clears the cart; other types open a new draft.
  - Toast: "Takeaway Kasun held with 2 items not sent. Find it under Open orders."
- **Connection dot** (rail). It has three states, from two checks: can the terminal reach the **hotel server** over the LAN, and can the server reach the **internet**?

  | State | Dot, label | What works |
  |---|---|---|
  | Online | green, **Online** | everything |
  | Internet down | grey, **Offline** | everything on the LAN: orders, KOT/BOT, KDS, payments, rooms, cash-up. Only the cloud copy, Uber/PickMe and remote reports wait. |
  | Server unreachable | red, **No server**, with a badge of saved tickets | the cashier keeps working from the terminal cache; reception is read-only (below) |

  - Toasts:
    - "Internet is down. Orders, printing and kitchen screens keep working on the local network."
    - Cashier: "Can't reach the hotel server. Keep taking orders: tickets print straight to the printers and are saved on this terminal."
    - Reception: "Can't reach the hotel server. Rooms are read-only until it's back."
    - Back: "The hotel server is back. 2 saved tickets uploaded: KOT-P1-0001, BOT-P1-0001. Kitchen screens show them now." (the last sentence only with KDS on) or "The hotel server is back. Everything is up to date."
  - **[demo only]** the Terminal status dialog has "Demo only: simulate an outage" chips: **All working / Internet down / Hotel server down / Restart this PC**. With no server on the sign-in screen: "Bring the server back (demo)".
- **Terminal status** dialog (tap the connection dot), "Terminal status" / "POS-01, front counter":
  - Rows:
    - Hotel server: Connected / Can't reach it.
    - Internet: "Online, synced to the cloud copy" / "Down. The local network keeps working."
    - Menu: "Version 42, updated 12:40". Settings: "Version 17, updated Fri 4 Dec, 06:40". A date is shown when it's not today.
    - Last check: "12:40. Checks on its own every 5 minutes." (`device.version_check_minutes`).
    - Terminal database: "Saved on this PC's disk. Kept if the PC restarts or the power goes."
    - Waiting to upload: "2 tickets, already printed. Uploads when the server is back.", only when some are waiting.
  - Hint: "Menu and settings changes arrive on their own within seconds. Reload only if something looks out of date. Your open order stays as it is."
  - Footer: **Reload menu and settings** (secondary, left; disabled with no server) and **Done**.
  - Reload toast: "Menu and settings reloaded: menu version 42, settings version 17. Your open order is unchanged."
  - With no server: "Reloading needs the hotel server. Try again when it's back."
  - There is deliberately **no Refresh button on the order screen**; terminals update by push, on reconnect, on every Send/Pay and every 5 minutes (architecture-plan §3.3).
- **Refresh from the admin panel** (Admin → Terminals → **Refresh**, one or all): the terminal reloads and shows "Ruwan Silva refreshed this terminal from the admin panel. Menu and settings reloaded: …". **[demo only]** Setup → "Manager refreshes all terminals".
- **Server unreachable, cashier (order screens):**
  - The menu, prices, tables and settings come from the **terminal database** (SQLite on the Tauri POS, IndexedDB on tablets; architecture-plan §3.3a), so adding items works as normal.
  - **Send** prints the tickets **straight to the station printers** and saves them in the terminal's outbox (with the Idempotency-Key), so the kitchen keeps cooking: "Printed straight to the printer: KOT-0046 on the kitchen printer. Saved on this terminal until the hotel server is back (1 waiting)." There's no View tickets action. Kitchen screens get the tickets when the server is back, and the server never prints them again.
    - A browser or PWA tablet can't reach the printers: its tickets wait in its outbox and print when the server is back.
    - **Ticket numbers made offline** carry the terminal's code, so two terminals printing during the same outage never share a number: **KOT-P1-0001**, KOT-P1-0002, BOT-P1-0001 (P1 = POS-01, P2 = POS-02; `terminals.ticket_prefix`). Each terminal keeps its own offline sequence per station in its terminal database; it never resets. Once the server is back, numbering continues from the server's sequence (KOT-0046…). Uploaded tickets keep their offline number and their original time on the kitchen screen.
    - A **single-PC** install (`POS_INSTALL_TYPE=single_pc`) has only one terminal, so it keeps the normal sequence.
  - **Pay** works for cash, card, bank, cheque and voucher. Receipt numbers use the per-terminal prefix, so they stay unique; the payment syncs when the server is back.
  - **Charge to room is paused**: "It needs the hotel server to check the guest is in-house. Take another payment method, or keep the bill open until the server is back." Room service orders, which default to their room, can't be completed either.
  - **Close shift**: "Closing a shift needs the hotel server. Count again when it's back."
  - **Manager approvals** (voids, discounts above the limit, refunds) are paused, because the server checks the manager PIN: "Can't reach the hotel server to check the manager PIN. Try again when it's back."
  - **Sign-in:** PINs are checked by the server and never stored on the terminal, so nobody new can sign in: "Can't reach the hotel server to check your PIN. Try again when it's back. Only Nimali, signed in here last, can carry on." With nobody signed in here before, the status line reads "Can't reach the hotel server. Sign-in needs it to check PINs."
  - **Carry on without a PIN:** the person signed in last on this terminal (after a lock or a restart) can carry on, from the device's secure store. Setting `device.offline_resume` (default on).
    - Sign-in screen, above "Who is using this terminal?": a note with their photo, "**The hotel server can't check PINs right now.** Nimali was signed in here last and can carry on. Everything is recorded under Nimali's name." and a green **Carry on as Nimali** button.
    - The status line reads "Can't reach the hotel server. Only Nimali, signed in here last, can carry on without a PIN."
    - Toast: "Carrying on as Nimali without a PIN check. Manager approvals, cash-up and room changes wait for the hotel server."
    - Until the server is back, this person has **no manager approval rights**, even a manager: approvals go to the manager PIN pad, which needs the server. The server logs the session as "resumed offline".
- **After a restart** (power cut or Windows update), the terminal reads its database and the sign-in screen shows: "**This terminal restarted at 18:41. Nothing was lost.** 1 ticket still waiting to upload, and the unsent order (2 items) is kept." (or "No tickets waiting to upload"). It goes away after the next sign-in. Waiting tickets upload, and the unsent order is back in the cart.
- **Server unreachable, reception (Rooms):** read-only.
  - A red notice under the toolbar: "**Can't reach the hotel server. Rooms are read-only.** Showing rooms as of 11:43. Booking, check-in and advances are paused so no room is booked twice. They come back on their own when the server is back."
  - Room cards can't be tapped, and the **Check in** buttons are disabled. The timeline still shows the last known bookings.
  - A booking or check-in dialog that was already open shows "Can't reach the hotel server. The booking was not saved. Try again when it's back." (or "…The guest is not checked in yet…").
  - Why: only the server holds the row lock that stops two people booking the same room (overlap rule), so rooms are never booked from a cache.
- **Menu or settings changed from outside the hotel** (owner in the cloud admin panel, or over VPN):
  - The terminal refreshes its cached menu in the background. The open cart stays as it is, and **lines already in an order keep their price**.
  - Toast (with action **See changes**): "Menu updated by Ruwan Silva from outside the hotel: 2 prices changed, 1 dish added. Dishes already in orders keep their price."
  - **See changes** dialog, "Menu changes" / "Made by Ruwan Silva in the admin panel, applied at 18:05":
    - One row per change: "Lion Lager (625 ml): LKR 1,200 → LKR 1,300" and "New: Devilled Prawns: Chinese, LKR 2,800, code 306".
    - Hint: "New prices apply to dishes added from now on. Dishes already in an order keep the price they were added at."
    - **Done**.
  - The setting `sync.notify_menu_changes` (configuration-plan §4) turns the toast off.
  - Scheduled changes ("Apply from") show the same toast when they are applied.
  - **[demo only]** Setup → "Change made from outside the hotel" → **Owner changes the menu now**. While Offline or with No server, the button shows "Waiting in the cloud…" with the toast "The owner's menu change is waiting in the cloud. It reaches this hotel when the internet and the hotel server are back." The change applies when the dot is back to Online.
- Detail: `architecture-plan.md` §3.3.

---

## 14. Acceptance checks for every feature
- It matches the prototype side by side at 1366×768, in **light and dark**.
- The page never scrolls; only inner lists do. No sideways scroll at 600px.
- Every tap target meets §0.3. Everything works with **touch only** (on-screen keyboard and keypads).
- Every button, toast, hint and error text matches the prototype.
- Server tests (Pest) cover the feature's rules. Frontend tests (Vitest/Playwright) replay the prototype flow for that feature.
- No console errors. Performance budgets are met (tap < 50 ms).
- Run the `qa-security-reviewer` agent and `/code-review` before merging.
