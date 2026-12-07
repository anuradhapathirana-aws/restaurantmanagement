# User manual: how it works and how to keep it up to date

The user manual is part of the product. Every client gets it inside the admin portal, under **Help → User manual** in the sidebar. It explains each feature step by step, with pictures of the real screens.

**Rule: a feature is not done until its manual chapter is written or updated and its screenshots are taken again** (CLAUDE.md, Workflow; `pos-feature` skill, step 6).

---

## 1. Where things are

| What | Where |
|---|---|
| Chapters (one Markdown file each) | `backend/resources/manual/<slug>.md` |
| Screenshots | `backend/public/manual/screens/*.png` |
| The shot list for the screenshot tool | `backend/resources/manual/screens.json` |
| The screenshot tool | `tools/manual-screens/capture.mjs` |
| Loading and rendering | `backend/app/Core/Manual/Manual.php`, `ManualChapter.php` |
| The page in the sidebar | `backend/app/Core/Filament/Pages/UserManual.php` + `resources/views/filament/pages/user-manual.blade.php` |
| Its look | `backend/public/css/admin.css`, section "User manual" |
| Tests (broken images, links, front matter, who sees what) | `backend/tests/Feature/Core/Admin/UserManualTest.php` |

The chapters live in `backend/`, so they ship with every client installation and work with no internet.

## 2. Who sees which chapter

A user sees a chapter only when **all** of these are true:
- its `module` (if any) is switched on and licensed: a Restaurant-edition client never sees the Rooms chapters;
- the user is an **admin** or has one of its `roles` (if any);
- the user can open its `screen` (if any): a manager doesn't see the Outlets chapter, because a manager can't open Outlets.

Opening a hidden chapter by its address gives "Not found".

## 3. Write a chapter

### 3.1 Front matter
Every chapter starts with flat front matter: `key: value`, a list as `[a, b]`. There's no nesting, because the server reads it without a YAML library (`symfony/yaml` is only a development package).

```markdown
---
title: Terminals and pairing a device
summary: Add each till, front desk, waiter tablet and kitchen screen, and connect its device.
part: Set up the system
order: 230
icon: heroicon-o-computer-desktop
roles: [admin, manager]
module: Rooms
feature: F0
screen: App\Core\Filament\Resources\Terminals\TerminalResource
---
```

| Key | Required | Meaning |
|---|---|---|
| `title` | yes | Chapter title (sidebar, card, page header) |
| `summary` | yes | One sentence, shown on the card and under the title |
| `part` | yes | The group of chapters (see 3.2) |
| `order` | yes | Reading order, unique. A part's chapters use one hundred (e.g. 200–299) |
| `icon` | yes | A Heroicon name, e.g. `heroicon-o-printer`. Use the same icon as the screen's menu item |
| `roles` | no | Who it's for: `admin`, `manager`, `cashier`, `waiter`, `reception`, `kitchen`, `bar`, `storekeeper`. Shown as "For …". Admins see every chapter; others need one of these roles. Empty = every panel user |
| `module` | no | Hide the chapter while this module is off: `Tables`, `Rooms`, `Kds`, `Aggregators`, `Inventory`, `Loyalty`, `Sync` |
| `feature` | no | The feature that last changed it (F0–F25). For developers; not shown |
| `screen` | no | The Filament page or resource class it explains. Adds **Open this screen**, and hides the chapter from users who can't open that screen |

### 3.2 Parts and order numbers
| Part | Orders | Chapters |
|---|---|---|
| Getting started | 100–199 | sign-in, the screen layout, lists and forms |
| Set up the system | 200–299 | POS settings, outlets, printers, terminals, scheduled changes; later menu (F2), tables (F3), staff (F1) |
| Daily work on the POS | 300–499 | taking orders, sending to the kitchen, bills and payment, order types (F4–F11) |
| Rooms and reservations | 500–599 | reservations, room booking, front desk (F12 and others) |
| Cash-up and reports | 600–699 | shifts, cash-up, Z reports, reports |
| Stock | 700–799 | inventory (F14–F17) |
| System | 900–999 | About this installation, licences, backups |

### 3.3 Writing style
The manual is for **hotel staff**, not developers. Write the way the screens do:
- **Plain words, short sentences**, the second person ("Click **Save**"). No code, table names or developer terms.
- **Use the exact wording on the screen**, in bold: buttons, menu items, field names, messages. Copy messages word for word from the code or the prototype.
- **Start each chapter** with one or two sentences: what it is, and where to open it ("Open it from the menu: **Settings → Printers**").
- **One task per `##` section**, named as the task: "Add a printer", "Pair a device", "Cancel a change". The sections are listed under the chapter in the contents.
- **Steps are a numbered list**, one action per step. Say what happens at the end (the message, what changes on screen).
- **Field tables**: `| Field | What to enter |` for forms with more than three fields.
- Explain **why** only where a mistake is costly (bill prefixes, tax, unpairing).
- Link other chapters by file name: `[Terminals](terminals.md)` or `[Pair a device](terminals.md#pair-a-device)`.

### 3.4 Extras
| Write | Shows |
|---|---|
| `> [!NOTE]` + text on the next `>` line | a purple note box |
| `> [!TIP]` | a green tip box |
| `> [!IMPORTANT]` | an amber box |
| `> [!WARNING]` | a red caution box |
| `[[1]]`, `[[2]]` … | an orange numbered marker, matching the numbers drawn on a screenshot |
| `[[kbd:Ctrl+S]]` | a keyboard key |
| `![Caption](screens/file.png)` on its own line | a framed screenshot with the caption under it; click opens it full size |

Raw HTML is escaped, so it shows as text. Use the extras above instead.

## 4. Screenshots

All screenshots come from the **real screens**, taken by `tools/manual-screens/capture.mjs`. Never use a hand-edited image. Taking them again after a change keeps every picture current.

### 4.1 Add a shot
Add it to `backend/resources/manual/screens.json`:

```json
{
  "file": "terminals-list.png",
  "url": "/admin/terminals",
  "steps": [{ "click": "button:has-text(\"Add a terminal\")" }, { "waitFor": ".fi-modal-window input" }],
  "clip": ".fi-modal-window",
  "marks": [{ "at": ".fi-ta-records .fi-ta-row .fi-ta-cell-code", "n": 1, "place": "l" }]
}
```

| Field | Meaning |
|---|---|
| `file` | the file name in `public/manual/screens/`. Name it `<chapter>-<what>.png` |
| `url` | the page to open |
| `guest` | `true` = not signed in (the sign-in page) |
| `theme` | `light` (default) or `dark` |
| `steps` | done in order: `{ "click": sel }`, `{ "fill": sel, "value": "…" }`, `{ "hover": sel }`, `{ "press": "Tab" }`, `{ "waitFor": sel }`; any step can add `"wait": ms` |
| `marks` | numbered markers: `at` (selector), `n` (number), `place` (`tl` `tr` `bl` `br` `l` `r`, default `tl`), `box` (outline, default `true`), `dx` / `dy` (move the number) |
| `clip` | capture only this element (a pop-up: `.fi-modal-window`) |
| `fullPage` | `true` = the whole page, not just the 1366×768 window |

Selectors are Playwright selectors. Prefer Filament's `fi-*` classes and visible text (`:has-text("…")`). The tool stops with `FAIL` and the reason when a selector finds nothing.

Rules:
- Show the screen at **1366×768**, light theme (the default), with the seeded demo data.
- Don't take shots that **change data**: open the pop-up, but don't click its final button.
- Use **marks** whenever the text refers to parts of the screen, and refer to them with `[[n]]` in the same order.

### 4.2 Take the shots
The shots use a **separate, freshly seeded database**, so your own development data never shows and every run gives the same pictures:

```bash
# once: the database and the tool's packages
php -r '$p=new PDO("mysql:host=127.0.0.1","root",""); $p->exec("CREATE DATABASE IF NOT EXISTS restaurant_pos_manual");'
cd tools/manual-screens && npm install

# each time (from backend/): fresh demo data, then a server on port 8001 using it
DB_DATABASE=restaurant_pos_manual php artisan migrate:fresh --seed --force
DB_DATABASE=restaurant_pos_manual APP_URL=http://localhost:8001 php artisan serve --port=8001

# in a second terminal
cd tools/manual-screens
MANUAL_BASE_URL=http://localhost:8001 node capture.mjs              # every shot
MANUAL_BASE_URL=http://localhost:8001 node capture.mjs terminals    # only terminals-*.png
```

(PowerShell: `$env:DB_DATABASE='restaurant_pos_manual'` before the command, instead of the prefix.)

The tool uses the installed **Edge** (`MANUAL_BROWSER=chrome` for Chrome) and downloads nothing. It signs in as the seeded admin. Filament allows only a few sign-ins a minute, so wait a minute if a run stops with a sign-in timeout.

Look at every new picture before committing it.

## 5. Updating the manual

**The manual is not updated feature by feature.** The user decided (6 Dec 2026) to ask for the update once the system is finished. Until then, feature sessions add no chapters or screenshots; they only keep `UserManualTest` passing. When the user asks, go through every screen and task built since the last update:

1. **List what changed for users:** new screens, new buttons, changed wording, new rules or messages.
2. **Write or update the chapters:** new screen → a new chapter (front matter as in 3.1, part and order from 3.2); a changed screen → update its steps, fields table and messages.
3. **Add or update the shots** in `screens.json` and take them again (section 4). Take *all* shots again when a shared look changes (`admin.css`, `AdminPanelProvider`).
4. Run `php artisan test --filter=UserManual`: it fails on a missing screenshot, a broken link, a shot no chapter uses, or bad front matter.
5. Open **Help → User manual** and read the chapter as a user would, in light and dark.
6. Note in the session log which chapters changed.

POS screens (`pos-app/`, from F1 onward) get their chapters here too, with `roles` set to the staff they are for **plus `manager`** (for example `[manager, cashier, waiter]`). Until the POS has its own help screen, admins and managers read them in the admin portal and train staff from them. Use **Print** for paper copies.
