---
name: pos-feature
description: Start, continue or finish building one Restaurant POS feature (F0–F25) exactly as the approved prototype and the plans describe it. Use at the start of every feature chat session, when the user names a feature such as "F05", "kitchen display", "reservations" or "cash-up", or asks to build, continue or check a POS screen against the prototype.
---

# Build one POS feature exactly like the prototype

The client approved the clickable prototype `docs/prototype/demo-bistro-pos.html`. The real POS (`backend/` + `pos-app/`) must look and behave exactly like it. `docs/prototype-spec.md` writes it down as features F0–F13, and its feature map lists the planned features F14–F25. Work on **one feature per branch**; a feature may take several chat sessions.

**Three kinds of feature** (see the feature map):
- **F0–F13:** in the prototype. Build them exactly as it shows.
- **Prototype first** (F17–F20): not designed yet. Don't write code. Design the screens in the prototype and the spec with the `frontend-design` skill, get the user's (and the client's) OK, then build.
- **No prototype screens** (F14–F16 admin, F21–F25 platform): the design is in `architecture-plan.md`, `installation-profile.md` and `inventory-plan.md`. Load those instead of a spec section; admin screens follow Filament's standard look.

## 1. Find the feature and its state
1. Map the user's request to one row of the feature map at the top of `docs/prototype-spec.md`.
   - If none was named, list the features with their state (step 2) and ask which one to work on.
2. Check its state:
   - `git branch -a` and look for `feature/fNN-*`;
   - read `docs/features/fNN.md` (the session log), if it exists;
   - check what exists under `backend/app/Modules/<Module>/` and `pos-app/src/features/<name>/`.
3. If the feature's "Depends on" features aren't done, say so and suggest building those first.

## 2. Load only what this feature needs
- `docs/prototype-spec.md` **§0 Shared foundation** + the feature's own section + §14 acceptance checks.
- The matching parts of `docs/architecture-plan.md` (§3.1 module, §3.2 domain rules, §3.5 UX, §3.6 performance).
- The prototype source for this feature: search `demo-bistro-pos.html` for the view, dialog and action names the spec mentions (for example `cashupView`, `resvHTML`, `'resv-do'`). Read that code; it is the exact behaviour.
- `CLAUDE.md` conventions. Then use the skill from its "Which skill or tool to use" table for each part:
  - `laravel-best-practices` + Boost `search-docs` / `database-schema` for backend;
  - `testing-best-practices` for Pest;
  - `vercel-react-best-practices` + `shadcn` for `pos-app/`;
  - `frontend-design` for any visual question.

## 3. Plan before code (first session of a feature)
Write `docs/features/fNN.md` with:
- **Scope:** the spec bullets this feature covers, and what is out of scope.
- **Backend:** migrations, models, Actions, endpoints (with `Idempotency-Key` on writes), events, jobs, policies and permissions (`module.action`), Filament admin screens, seeders that copy the prototype's sample data.
- **Frontend:** routes, components, stores and queries, keeping the prototype's DOM structure and text.
- **Tests:** the Pest tests for each domain rule, and one Playwright test that replays the prototype flow.
- **User manual:** the chapters to add or change in `backend/resources/manual/`, and their screenshots (`docs/user-manual.md`).
- **Session log:** a dated line per session (done / next / open questions).

Show the plan to the user and get approval before writing code.

## 4. Build rules (don't break these)
- **Copy, don't redesign:**
  - Layout, tokens, touch sizes, flows, and the **exact wording** of every button, toast, hint and error come from the spec and the prototype.
  - If something seems wrong or missing, ask the user. Never improvise a different design.
- **Make the prototype's hard-coded values real** (prices, rates, limits, sessions, tables, rooms, printers, branding, address): admin settings or seeded data. Never hard-code them.
- Skip anything marked **[demo only]**.
- **The server owns the rules:**
  - totals, discount limits, PIN approval, permissions, overlaps (`lockForUpdate`), bill numbers;
  - the UI mirrors a rule only for instant feedback.
- **Local-first:** taps change local state instantly; only Send, Bill, Pay, Void and similar writes call the API (CLAUDE.md, Performance rules).
- **Money** goes through `decimal(12,2)` and `lib/money.ts` strings, never floats.
- **Audit log** voids, discounts, refunds, merges, moves and price changes.
- If the prototype must change, change it **and** `docs/prototype-spec.md` first, with the user's OK, then build to match.

## 5. Check against the prototype
- Run the backend tests (`php artisan test`), Larastan, Pint, and the frontend tests.
- Open the prototype and the real screen side by side at **1366×768**, light and dark:
  - Compare the layout, sizes, text and each step of the flow.
  - Screenshot both, when a browser tool is available.
- Go through the spec's **§14 acceptance checks** one by one, and report each as pass or fail.

## 5a. Update the user manual (every feature)
The manual in the admin portal (**Help → User manual**) is part of the feature. Follow `docs/user-manual.md`:
- **List what changed for users:** new screens, buttons, fields, rules and messages.
- **Write or update the chapters** in `backend/resources/manual/`:
  - a new screen or task gets a new chapter; a changed one gets its steps, field table and messages updated;
  - use plain words for hotel staff and numbered steps, with the exact on-screen wording in bold;
  - set `roles`, `module` and `screen` in the front matter, so each user sees only their chapters.
- **Take the screenshots** with `tools/manual-screens/capture.mjs`: add the shots to `screens.json`, run the tool against the seeded `restaurant_pos_manual` database, and look at every picture.
- Run `php artisan test --filter=UserManual`, then read the chapter in the portal, in light and dark.
- Plan the chapters in `docs/features/fNN.md` with the rest of the feature (step 3), under **User manual**.

## 6. End of every session
- Add a line to the session log in `docs/features/fNN.md`: what was done (including the manual chapters changed), what's next, any open questions for the client.
- Don't call the feature done while its user manual chapters or screenshots are out of date (step 5a).
- Commit to the feature branch only when the user asks.
- Before merging: run the `qa-security-reviewer` agent and `/code-review`. Also run `/security-review` for auth, payment, sync or webhook code.
