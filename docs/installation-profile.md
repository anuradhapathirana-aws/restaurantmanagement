# Installation profile (IT company settings)

What a client has **bought and had installed**: the edition, the modules and the install type. Only **the IT company** sets these, with the installer and a licence file. The client never sets them, and the client's admin panel only shows them, read-only.

The hotel's own choices (rounding, receipts, the after-Send behaviour and so on) are **client settings**. They live in [`configuration-plan.md`](configuration-plan.md) and the client's managers edit them in the admin panel.

The two levels are kept apart on purpose:

| | Installation profile (this document) | Client settings (configuration-plan.md) |
|---|---|---|
| Who changes it | The IT company only | The client's admin or manager |
| How | The installer: `php artisan pos:install` / `pos:edition`, plus a new licence file | Admin panel → POS settings |
| Stored in | `.env` (`POS_EDITION`, `POS_MODULE_*`, `APP_MODE`) and a signed `storage/app/licence.json` | The `settings` table |
| Same keys for every client | **Yes. This is the standard.** | Yes |
| Shown to the client | Admin → **About this installation** (read-only) | Admin → POS settings (editable) |
| Changes per client | Edition and module flags only, **never code** | Values only |

---

## 1. The standard keys

Every installation has exactly these keys. A new key is added here first, then to `config/pos.php`, and gets a safe default, so older installations keep working.

| Key (`config/pos.php`) | `.env` | Values | Default | Meaning |
|---|---|---|---|---|
| `edition` | `POS_EDITION` | `hotel` \| `restaurant` \| `lite` | `hotel` | The preset the installer used (§2). A label for support and the About page; the module flags below are what the code checks. |
| `modules.Tables` | `POS_MODULE_TABLES` | bool | true | Floor plan, table picker, merge/split/move, table reservations and advances |
| `modules.Rooms` | `POS_MODULE_ROOMS` | bool | true | Room booking, check-in, Room service tab, Charge to room, front desk drawer, Receptionist role |
| `modules.Kds` | `POS_MODULE_KDS` | bool | true | Kitchen and bar screens. Off = tickets only print. |
| `modules.Aggregators` | `POS_MODULE_AGGREGATORS` | bool | false | Uber Eats / PickMe import (needs the cloud node) |
| `modules.Sync` | `POS_MODULE_SYNC` | bool | false | The client's own cloud node: remote reports, remote menu changes |
| `modules.Inventory` | `POS_MODULE_INVENTORY` | bool | false | Stock, recipes, suppliers, GRN, transfers, counts, storekeeper role ([`inventory-plan.md`](inventory-plan.md), F14–F17) |
| `modules.Loyalty` | `POS_MODULE_LOYALTY` | bool | false | Planned |
| (app) | `APP_MODE` | `edge` \| `cloud` | `edge` | The hotel server, or the client's cloud node |
| (installer) | `POS_INSTALL_TYPE` | `single_pc` \| `lan` | `lan` | Single PC: server and POS on one computer, USB printer(s), no other devices |

**Core modules are always on:** Auth, Menu, Orders, Kitchen (tickets), Printing, Billing, Reports.

## 2. Editions (installer presets)

| Edition | For | Tables | Rooms | KDS | Printers (seeded) | Usual install |
|---|---|---|---|---|---|---|
| **Hotel** | Restaurant + rooms | on | on | on | Counter, kitchen and bar printers | `lan`: server, POS-01, FD-01 |
| **Restaurant** | Dine-in with a floor plan | on | off | on | Counter, kitchen and bar printers | `lan` |
| **POS Lite** | One cashier point, one printer | off | off | off | **One counter printer** for receipts and all KOT/BOT | `single_pc` |

- Add-ons (Aggregators, Sync, Inventory and later Loyalty) can be added to any edition.
- An edition is only a **preset**. The installer writes the module flags, and the IT company can still switch a single module on or off, for example "Restaurant + Kds off".

## 3. Licence file

- `storage/app/licence.json`: client name, installation ID, edition, licensed modules, number of terminals, and the support/updates expiry date.
- It's signed by the IT company's private key (Ed25519). The **public** key is in the code, and the private key never leaves the IT company.
- **A module runs only when its `.env` flag is on AND the licence includes it.** A client who edits `.env` can't switch on a module they haven't paid for.
- **No internet check.** The licence is verified offline, so the POS keeps working on the LAN with no internet (CLAUDE.md).
- When support expires, the system **keeps working**. Only updates stop, and the About page says "Support ended on …". The POS is never locked during service.
- **Decided later (user, 7 Dec 2026):** the licence install hardening is built with the installer, after the main system is done. Until then the F0 behaviour stays (D4 in `features/f00.md`). The open points are IT-company decisions:
  - Move the public key from `.env` / `config/pos.php` into the code as a constant, so a client can't swap in their own key.
  - Replace the `APP_ENV=local` "all modules allowed" rule with an explicit developer flag, so a server left on `APP_ENV=local` isn't fully unlocked.
  - How many terminals an installation allows with no licence (today: no limit).

## 4. What a client sees when a module is off

The full screen rules are in `prototype-spec.md` §0.8. In short:

- **Tables off:**
  - No Tables screen, floor plan, table picker, Move table, merge or split, and no table reservations.
  - **Dine-in** becomes a quick order with an optional "Table no. or name" field (e.g. "5" or "Kasun") and a Guests stepper. Its label is "Dine-in 5".
  - Pay-after-eating still works through **Open orders**.
- **Rooms off:**
  - No Rooms screen, **Room service** tab, **Charge to room** method, Receptionist sign-in or front desk drawer.
- **KDS off:**
  - No Kitchen screen. KOT/BOT only print, and View tickets has no "Open the kitchen screen" button.
- **One printer (POS Lite):**
  - The kitchen and bar stations both use the counter printer. Each KOT/BOT is still its own slip, with a big KITCHEN or BAR header and a cut.
  - The client setting `kitchen.combine_station_tickets` can print one combined slip instead.
- Opening a hidden screen by link gives the message "Tables is not part of this installation (POS Lite edition)." and goes back to the order screen.

## 5. Rules for developers

- **Database:** every module's migrations **always run**, even when the module is off. `ModuleServiceProvider` loads all migrations, but routes and service providers only for enabled modules. Upgrading POS Lite → Hotel is a new licence plus `pos:edition hotel`, with no data migration.
- **Backend:** check with `Modules::enabled('Tables')`, which reads the flag **and** the licence. A disabled module's routes don't exist (404), so the server enforces it, not only the UI.
- **Frontend:** `GET /api/terminal/config` returns `modules: {tables, rooms, kds, …}` and `edition`. The POS hides tabs, screens, payment methods and function keys from that. **Never** use `if (client === 'X')`.
- **Filament:** each optional module registers its own resources only when enabled. Admin → **About this installation** shows the edition, modules, licence holder, terminals used/allowed and support expiry. It's read-only.
- **Tests:** module-gated behaviour gets a Pest test with the module on and with it off.

## 6. Installer flow (IT company)

1. `php artisan pos:install --edition=lite --install-type=single_pc --client="Sea Breeze Café"`.
2. It writes `.env` (`POS_EDITION`, `POS_MODULE_*`, `POS_INSTALL_TYPE`, `APP_MODE=edge`) and copies the licence file.
3. It runs **all** migrations and seeds the edition's defaults: printers and stations (one counter printer for Lite), order types (Room service off without Rooms), and roles (no Receptionist without Rooms).
4. Later, `php artisan pos:edition hotel` with a new licence switches modules on, seeds what's missing, and clears caches. No data is lost.
