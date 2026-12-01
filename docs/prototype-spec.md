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
| F0 | Shared foundation (§0) | Core, Licensing | `app/`, `components/ui`, `lib/`, `styles/` | – |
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
| F13 | Open orders, hold, offline indicator (§13) | Orders, Sync | `orders` | F2 |

---

## 0. Shared foundation

### 0.1 Target device and layout
- Built first for a **1366×768 touch terminal**. Nothing may scroll the page itself: every screen fits 1366×768, and only inner lists scroll.
- At **600px wide**, the screen must not scroll sideways.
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
  - Navigation: **Order**, **Tables** (badge: occupied tables), **Rooms**, **Kitchen** (badge: tickets not served), **Cash-up**. Cash-up is greyed for waiters; tapping it shows "Cash-up needs a cashier or a manager."
  - Spacer.
  - **Online/Offline** dot.
  - **Keys on/off** (on-screen keyboard toggle).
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
  - Tapping the backdrop or pressing Esc closes it.
  - Opening it focuses the primary button.
  - Sizes: normal, `wide` and `xwide` (reservation).
- **Manager approval dialog:**
  - A **reason** chip group plus a 4-dot PIN pad.
  - If the signed-in user is a manager, the pad is replaced by "You are signed in as a manager, so you can approve this yourself." with an **Approve as {name}** button.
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
- Times use 24-hour HH:MM. Dates look like "Mon 30 Nov".

### 0.7 Roles (server-enforced; the UI hides or disables)

| Role | Send / Print bill | Take payment | Drawer, Cash-up | Approve (PIN) |
|---|---|---|---|---|
| Waiter | yes | no ("Waiters send orders and print bills. A cashier takes payment.") | no | no |
| Cashier | yes | yes | yes | no |
| Manager | yes | yes | yes | yes |

- **Settings (admin panel, not hard-coded):**
  - Service charge **10%**: Dine-in, Buffet and Room service only.
  - VAT **18%**.
  - Cashier discount limit **10%**.
  - Opening-float quick amounts 5,000 / 10,000 / 15,000 / 20,000.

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
   - "All staff" back button, large photo, name, "{Role}. Enter your 4-digit PIN."
   - 4 dots + a big keypad.
   - Signs in automatically on the 4th digit.
   - A physical keyboard's digit keys also work.
   - Wrong PIN: "That PIN is not right. Try again."
3. **Open a shift**, only for a cashier or manager when no shift is open on this terminal:
   - "Count the cash in the drawer and enter it as the opening float."
   - Amount display, quick chips, keypad.
   - **Open shift with LKR 10,000** (green; disabled at 0). The default is 10,000.
   - Then the toast "Shift opened with a float of LKR 10,000."
   - Waiters skip this step.
- After sign-in, the app goes to the screen that was open before the lock (default Order), and shows the toast "Signed in as {name}."
- **Lock** (rail avatar) closes any dialog and the keyboard, signs the user out, and remembers the screen.

**Backend:** device token (Sanctum) + `POST /auth/pin` (staff id, PIN), throttled. Shift open and close belong to F11's `Shift` model.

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

---

## 4. Buffet (F4)

- The Buffet tab opens the **Buffet** category automatically.
- **Context bar:**
  - Session chips **Lunch** (12:00 to 15:30) / **Dinner** (19:00 to 22:30). The default is the current time: Lunch before 17:00.
  - **Adults − n +**, **Children − n +**.
  - A price note: "LKR 3,500 adult, LKR 1,800 child".
- **Cover lines:**
  - "Lunch buffet, adult × n" and "…, child × n" always sit **at the top** of the cart, adults first.
  - Their quantity always equals the guest counters.
  - Changing the session swaps the prices ("Dinner buffet prices applied.").
- **Tapping a buffet card** (adult or child) raises that counter, exactly like +. A card from the other session switches the session.
- Cover lines have **no station**: they never print a KOT/BOT, they show a "Buffet" chip, and Send stays disabled for them.
- Extra drinks and à la carte dishes on a buffet order work like any other line (sent to the bar or kitchen).
- Service charge applies. Removing a cover line sets that counter to 0.
- **Prices in the prototype:** lunch 3,500 / 1,800; dinner 4,500 / 2,200 (codes 801–804). The real prices are an admin setting **[to confirm with the client]**.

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
  - **Free** seats a new order (guests = min(2, seats)), with the toast "Table T4 opened. Order A-0120.", and goes to Order.
- **Merge tables:**
  - The banner reads "Tap the tables to join. Their orders become one bill on the first occupied table."
  - Tapping a merged table selects all of its tables. A reserved, empty table is refused: "P1 is reserved. Seat the reservation first."
  - A bottom bar shows "Selected: T7, T8", **Clear**, and **Merge 2 tables**.
  - The result is one order, with lines and guests combined, tables sorted, and the split removed.
  - Toast: "Tables T7 + T8 merged. One bill: LKR x." Audit log.
- **Move items** (table split):
  - Tap an occupied table → a dialog with a stepper per line for how many to move, and a **Move to table** dropdown (free tables, or occupied ones "adds to its bill").
  - "Sent items stay sent and nothing is printed again."
  - A merged table also offers **Separate tables** (all items stay on the first table).
- **Move table** (context bar): pick a free table, then "Order A-0119 moved from T2 to T4."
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

- **Start:** **Reserve a table** (floor plan or Open orders) puts the floor plan in **reserve mode**.
  - Banner: "Reserve a table: tap one or more tables. A table can be booked for later even if it is busy now."
  - Picked tiles show a numbered check in the bottom-right corner.
  - The banner updates to "Reserving **T3 + T4**, 8 seats. Tap more tables…", with **Cancel** and **Continue with 2 tables**.
- **Reserve dialog** (`xwide`, two columns, **no scrolling**):
  - **Left column:**
    - Guest name, Phone.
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
    - **Charge to room:** a list of checked-in rooms; "The amount goes on the room bill and is settled at check-out". A Room service order defaults to its room.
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
  - With an advance, also "Advance paid ADV-…" and **BALANCE LKR**.
  - Split part, tenders and change.
  - "Thank you. Come again!"
  - The address and phone come from settings **[the real address is still needed from the client]**.

---

## 11. Cash-up, X and Z reports (F11)

- Rail → **Cash-up** (cashier and manager). With no shift open: "No shift is open" + **Lock terminal**.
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
- **Close shift** prints the **Z report**, closes the shift, signs everyone out, and the next cashier opens a new shift.
- **Report paper:**
  - Logo.
  - "Z REPORT, END OF SHIFT" or "X REPORT, MID-SHIFT", `Z-0042`.
  - Terminal, cashier, opened, closed/printed, receipts.
  - SALES BY PAYMENT, TOTAL.
  - Discounts, voids.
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
  - **Confirm booking**. Errors:
    - "Enter the guest name and phone number to confirm."
    - "Someone just booked this room for these dates. Choose another room." (overlap rule + row lock)
  - Toast: "Booking BK-0230 confirmed: room 202, Tue 1 Dec to Fri 4 Dec."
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
- **Connection dot** (rail):
  - Green **Online**: "Internet is back. Sales are syncing to the cloud copy."
  - Red **Offline**: "Internet is down. Orders, printing and kitchen screens keep working on the local network."
  - In the real app the dot reflects (a) the internet / cloud-sync state and (b) whether the LAN server can be reached.
  - **[demo only]** tapping the dot to simulate an outage.
- The offline-operation design (IndexedDB safety buffer when the LAN server is briefly unreachable) is still being planned. See `architecture-plan.md` §3.3.

---

## 14. Acceptance checks for every feature
- It matches the prototype side by side at 1366×768, in **light and dark**.
- The page never scrolls; only inner lists do. No sideways scroll at 600px.
- Every tap target meets §0.3. Everything works with **touch only** (on-screen keyboard and keypads).
- Every button, toast, hint and error text matches the prototype.
- Server tests (Pest) cover the feature's rules. Frontend tests (Vitest/Playwright) replay the prototype flow for that feature.
- No console errors. Performance budgets are met (tap < 50 ms).
- Run the `qa-security-reviewer` agent and `/code-review` before merging.
