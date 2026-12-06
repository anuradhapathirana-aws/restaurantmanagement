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
| Frontend unit | Vitest | `pos-app/src/**/*.test.ts` | `lib/money.ts`, keypad rules, stores, nav visibility (from F0 session 3) |
| Flow | Playwright | `pos-app/e2e/` | The prototype flow of each feature at 1366×768, light and dark (spec §14) |
| Load | k6 | `loadtest/` (planned) | 20 terminals at peak against the §3.6 budgets, before each release |

## 2. Rules
- **Feature tests run on their own MySQL database, `restaurant_pos_testing`** (`backend/phpunit.xml`), never on the development database. Tests use MySQL, not SQLite, so row locks (`lockForUpdate`) and unique indexes behave as in production.
  - Create it once: `CREATE DATABASE restaurant_pos_testing CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;`
  - Each test runs in a rolled-back transaction (`RefreshDatabase`, set in `tests/Pest.php`).
- Broadcasting is `null` in tests. Assert events with `Event::fake([...])`.
- Every domain rule gets a test: totals and rounding, room overlap, merge/split, station splitting, permissions, idempotency.
- Module-gated behaviour gets a test with the module on **and** off (installation-profile §5).
- Name tests by their result: `it('returns 428 when the Idempotency-Key header is missing')`.
- Before merging a feature: `php artisan test`, `vendor/bin/pint`, `vendor/bin/phpstan analyse`, then the `qa-security-reviewer` agent and `/code-review`.

## 3. Static analysis
- Larastan level 5 (`backend/phpstan.neon`). It reads model columns from `database/migrations` **and** `app/Core/Database/Migrations`. Add each module's `Database/Migrations` folder there when the module gets its first migration.
- `parseModelCastsMethod: true`, because models declare casts in a `casts()` method.

## 4. What is covered, per feature

| Feature | Tests |
|---|---|
| F0 | Settings: prototype defaults, resolution terminal → outlet → installation, no leaks between outlets or terminals, scope and value validation, cache refresh, Reset to inherited, audit, `SettingsChanged` per outlet. Licence: valid, missing, tampered, wrong key, no key. Module gate: flag × licence × environment. Numbering: formats, per-terminal receipt prefix, rollback gives the number back. Idempotency: 428, 422, replay, 409, per terminal, retry after failure, pruning. Terminal API: pairing (once, expiry, re-pairing revokes the old token, rate limit, code never stored), config (401 cases, content, Room service hidden with Rooms off), settings 304. Scheduled changes: on time, cancelled, failed with reason, validation. Seeders: Hotel, no Rooms, POS Lite, run twice; permissions per role. Arch rules for `app/Core`. |

**Not yet covered (known gaps):**
- Two terminals taking a number at the same instant. The lock is in place, but a real concurrency test needs two processes; it goes into the k6 load test.
- A disabled module's routes returning 404. The gate is tested, but switching a module off needs the app to boot again; add a booted-app test when the first optional module has routes (F6, Tables).
