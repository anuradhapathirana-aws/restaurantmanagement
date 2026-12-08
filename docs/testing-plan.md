# Restaurant POS: Testing Plan

**Status:** started in F0 (Dec 2026). Each feature adds its rows to §4 in its own branch.
**Related:** `CLAUDE.md` (Workflow), [`prototype-spec.md`](prototype-spec.md) §14 (acceptance checks), [`architecture-plan.md`](architecture-plan.md) §3.6 (performance budgets).

---

## 1. Kinds of test

| Kind | Tool | Where | What it covers |
|---|---|---|---|
| Unit | Pest | `backend/tests/Unit/` | Logic with no framework or database: licence signatures, the module gate, money maths |
| Feature | Pest | `backend/tests/Feature/` | Everything reachable through an Action or a request: domain rules, API endpoints, permissions, seeders |
| Architecture | Pest `arch()` | `backend/tests/Arch/` | `CLAUDE.md` conventions: ULID base models, thin controllers, final Actions, core never depends on a module |
| Frontend unit | Vitest + Testing Library | `pos-app/src/**/*.test.ts(x)` | `lib/money.ts`, keypad rules, stores, nav visibility, shared components (from F0) |
| Flow | Playwright | `pos-app/e2e/` | The prototype flow of each feature at 1366×768, light and dark (spec §14). Runs on the installed Edge, with the API mocked per test (`e2e/fixtures.ts`), so it needs no Laravel or database. Fails on any console error. |
| Load | k6 | `loadtest/` (planned) | 20 terminals at peak against the §3.6 budgets, before each release |

## 2. Rules
- **Feature tests run on their own MySQL database, `restaurant_pos_testing`** (`backend/phpunit.xml`), never on the development database. Tests use MySQL, not SQLite, so row locks (`lockForUpdate`) and unique indexes behave as in production.
  - Create it once: `CREATE DATABASE restaurant_pos_testing CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;`
  - Each test runs in a rolled-back transaction (`RefreshDatabase`, set in `tests/Pest.php`).
- Broadcasting is `null` in tests. Assert events with `Event::fake([...])`.
- Every domain rule gets a test: totals and rounding, room overlap, merge/split, station splitting, permissions, idempotency.
- Module-gated behaviour gets a test with the module on **and** off (installation-profile §5).
- Name tests by their result: `it('returns 428 when the Idempotency-Key header is missing')`.
- `UserManualTest` fails on a missing screenshot, broken link or bad front matter. Feature sessions keep it passing; the manual itself is updated at the end, when the user asks (`docs/user-manual.md` §5).
- Before merging a feature: `php artisan test`, `vendor/bin/pint`, `vendor/bin/phpstan analyse`; in `pos-app/`: `npm test`, `npm run e2e`, `npm run lint`, `npm run typecheck`; then the `qa-security-reviewer` agent and `/code-review`.

## 3. Static analysis
- Larastan level 5 (`backend/phpstan.neon`). It reads model columns from `database/migrations` **and** `app/Core/Database/Migrations`. Add each module's `Database/Migrations` folder there when the module gets its first migration.
- `parseModelCastsMethod: true`, because models declare casts in a `casts()` method.

## 4. What is covered, per feature

| Feature | Tests |
|---|---|
| F0 | Settings: prototype defaults, resolution terminal → outlet → installation, no leaks between outlets or terminals, scope and value validation, cache refresh, Reset to inherited, audit, `SettingsChanged` per outlet. Licence: valid, missing, tampered, wrong key, no key. Module gate: flag × licence × environment. Numbering: formats, per-terminal receipt prefix, rollback gives the number back. Idempotency: 428, 422, replay, 409, a key abandoned mid-request runs again after the timeout, per terminal, retry after failure, pruning. Terminal API: pairing (once, expiry, re-pairing revokes the old token, rate limit per address and for the whole server, every outstanding code cancelled after too many wrong codes, code never stored), `pos:terminal:token` (revokes old tokens, logged), config (401 cases, content, Room service hidden with Rooms off), settings 304 (not when the terminal holds the same version from another outlet). Broadcast channels (`/api/broadcasting/auth`): an outlet's channel only for its active terminals, a user's channel only for that user (not a terminal). Scheduled changes: on time, cancelled, failed with reason, validation, never applied after a Cancel or twice when Apply now and the job race. Seeders: Hotel, no Rooms, POS Lite, run twice; permissions per role. Arch rules for `app/Core`. **Admin panel (Livewire tests, `tests/Feature/Core/Admin`):** who opens which screen (admin all; manager POS settings, Terminals, About; other roles 403); POS settings saves only changed values, at the chosen level, all or nothing, with the server's range check on the field, Apply from, source text, Reset to inherited, fields hidden per level, a single space kept as a thousand separator (empty still refused), managers limited to manager-editable groups at outlet/terminal level even when the value is posted; Terminals: create (codes upper-cased), licence count, bill prefix fixed after a receipt, unused sequence moved to a new prefix, a terminal moved to another outlet told to reload its settings, pairing code, Unpair revokes the token, settings "Up to date / Behind / Never loaded"; Outlets: new outlet gets 8 order types; order types edited inside the outlet form and saved with Save changes, only changed rows audited, settings pushed; over 100% and more than 2 decimals refused with nothing saved; Room service left off with Rooms off; Scheduled changes: Apply now, Cancel, actions only on pending rows, filters (level, group, date range); Terminals filter by last seen; About shows "Unlicensed". Layout: lists have no search box and start with filters collapsed; the stylesheet, logo bar (emblem + "Admin Portal") and no top bar; default button icons; pop-up header icon and alignment. Live validation: a bad value is flagged as soon as it is entered (with the field's own message, without the scroll event), cleared once fixed, and database rules (code already in use) are checked too. Settings: a nullable setting cleared at a level stays empty (JSON null) instead of inheriting. **User manual (`UserManualTest`):** every chapter's front matter, screenshots that exist and are listed in `screens.json`, chapter links that resolve, every shot used, `screen` classes that exist; rendering of the short codes with raw HTML escaped; chapters hidden by module, role and screen access; 404 for a hidden or unknown chapter; every chapter renders. |
| F2 | **Pest:** `OrderTotals` matches the prototype's own `totals()` to the cent on 10 sample orders, plus tax per rate, `per_line`, tax-inclusive prices, untaxed service, cash rounding and every rounding mode; `RecalculateOrder` (paid and voided orders keep their totals); `GET /api/menu` (outlet filtering, stations, Popular order, prices per order type, ETag/304); Admin → Menu (access, saves through the Actions, code and barcode rules, filters). **Vitest:** the cart's `totals()` on the same samples as the Pest test (same numbers as the server), merge rules (same options and note, never into a sent or discounted line, new round, Buffet lines), the tile badges and the helper line; the barcode scanner's 35 ms rule; menu search and Popular order; `money.divide`. **Playwright** (light and dark, 1366×768, menu and API mocked): Dine-in without a table; Takeaway with repeat taps, the options dialog, Add by code (keypad and physical keys), search Enter, a scan and an unknown barcode, remove and Undo, the note, totals, a reload that keeps the cart, Clear order and Undo; Buffet service charge; the screen fits with the prototype's touch sizes and the later keys say so. |

**Not yet covered (known gaps):**
- Two terminals taking a number at the same instant. The lock is in place, but a real concurrency test needs two processes; it goes into the k6 load test.
- A disabled module's routes returning 404. The gate is tested, but switching a module off needs the app to boot again; add a booted-app test when the first optional module has routes (F6, Tables).
